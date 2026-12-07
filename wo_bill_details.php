<?php
include "./config/db.php";
include "./config/session.php";
include_once "./config/format_helpers.php";
include_once "./config/bill_advance.php";
include "./config/globals.php";
include "./config/challan_functions.php";
include "./config/bill_draft.php";
include "./config/bill_chain_sheet.php";

$alert_message = '';
$alert_type = '';

$alert_message_raw = '';
if (isset($_SESSION['alert_message'])) {
    $alert_message_raw = (string)$_SESSION['alert_message'];
    $alert_message = htmlspecialchars($alert_message_raw);
    $alert_type = $_SESSION['alert_type'];
    unset($_SESSION['alert_message'], $_SESSION['alert_type']);
}

// This page only ever views/edits an EXISTING bill (reached via ?id=X from the bill
// registers) -- unlike wo_bill_entry.php, there's no "new bill" flow here, the bill_entries row
// always already exists. It DOES share wo_bill_entry.php's session-draft mechanism for staging
// new Order Summary Sheet rows (ADD SUMMARY SHEET button, #addSummaryModal, add_summary_to_draft.php)
// and WO-level Additional Charge / Discount rows (ADD CHARGES / DISCOUNT button,
// #addChargesModal, add_charge_to_draft.php) though -- both are flushed into the database below,
// right after $bill_entry_id is confirmed valid, since (unlike wo_bill_entry.php) there's no
// separate "Submit" step for them.
$bill_entry_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if (!$bill_entry_id) {
    header("Location: bill_register_report.php");
    exit;
}

// Read-only by default; ?edit=true switches every field to editable, matching
// work_order_details.php's view/edit toggle convention.
$edit_mode = isset($_GET['edit']) && $_GET['edit'] === 'true';

$bill_entry = [];
$stmt = $conn->prepare("SELECT bill_no, bill_date, client_id, site_id, bill_through, work_order_id, bill_header_id, note_line_1, note_line_2, note_line_3, advance_description, advance_amount, taxable_value_for_gst, cgst_value, sgst_value, igst_value, utgst_value FROM bill_entries WHERE bill_entry_id = ?");
$stmt->bind_param("i", $bill_entry_id);
$stmt->execute();
$bill_entry = $stmt->get_result()->fetch_assoc() ?? [];
$stmt->close();
// Legacy rows were saved HTML-encoded (&amp;); show them as typed.
foreach (['bill_no', 'note_line_1', 'note_line_2', 'note_line_3'] as $_k) {
    if (isset($bill_entry[$_k])) {
        $bill_entry[$_k] = html_entity_decode($bill_entry[$_k], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}

if (!$bill_entry) {
    $_SESSION['alert_message'] = "Bill not found.";
    $_SESSION['alert_type'] = "danger";
    header("Location: bill_register_report.php");
    exit;
}

$auto_bill_no = $bill_entry['bill_no'] ?? '';

// Every bill of a work order can be edited. Only the latest bill can be deleted (see bill_latest_blocker()).
// Editing an older bill refreshes Previous on the later bills (config/bill_chain.php).
$later_bill_no = bill_latest_blocker($conn, $bill_entry_id);
$is_latest_bill = ($later_bill_no === null);
// The bill date must stay between the previous and the next bill of this work order (see bill_validate_date_window()).
$bill_neighbours = bill_neighbour_bills($conn, $bill_entry_id);
$bill_date_min = $bill_neighbours['prev']['bill_date'] ?? '';
$bill_date_max = $bill_neighbours['next']['bill_date'] ?? '';
// ...and never before the work order's own date (a future date is allowed).
$stmt = $conn->prepare("SELECT work_order_date FROM work_orders WHERE work_order_id = ?");
$stmt->bind_param("i", $bill_entry['work_order_id']);
$stmt->execute();
$wo_date_for_limit = (string)($stmt->get_result()->fetch_assoc()['work_order_date'] ?? '');
$stmt->close();
if ($wo_date_for_limit !== '' && $wo_date_for_limit > $bill_date_min) $bill_date_min = $wo_date_for_limit;

// Flush any Order Summary Sheet rows staged via the ADD SUMMARY SHEET modal since the last page
// load. Scoped to this bill's own work_order_id so a draft left over from a different work order
// (e.g. an abandoned wo_bill_entry.php session, or switching between bills) is never picked up
// here -- bill_draft_get_or_start() already resets the draft the moment work_order_id changes,
// but this is a second, defensive check at the point of committing real money to the database.
$draft = bill_draft_get();
$draft_has_content = $draft && ((!empty($draft['summaries'])) || (!empty($draft['charges'])));
// Only a draft staged FOR THIS BILL (target_bill_entry_id) is flushed: a half-built new bill, or sheets
// staged for another bill, are left alone however this page is opened.
if ($draft_has_content
    && (int)$draft['work_order_id'] === (int)$bill_entry['work_order_id']
    && bill_draft_target($draft) === (int)$bill_entry_id) {
    $conn->begin_transaction();
    try {
        // Edits of one work order's bills run one after the other.
        bill_lock_work_order($conn, (int) $bill_entry['work_order_id']);
        // Re-check each staged summary's billing term and % against the work order right before they become permanent.
        bill_validate_staged_percentages($conn, (int) $bill_entry['work_order_id'], $draft['summaries']);
        bill_validate_combined_challans($conn, (int) $bill_entry['work_order_id'], $draft['summaries'], $bill_entry_id);

        // Same re-check for staged WO-level Additional Charge / Discount rows: the source
        // work_order_details row could have been edited, deleted, or already billed on a
        // different bill (e.g. a concurrent submit) since it was staged into this draft.
        $draft_charges = $draft['charges'] ?? [];
        if (!empty($draft_charges)) {
            $charge_wod_ids = array_values(array_unique(array_map(
                fn($c) => (int)$c['work_order_detail_id'],
                $draft_charges
            )));
            $cplaceholders = implode(',', array_fill(0, count($charge_wod_ids), '?'));
            $ctypes = str_repeat('i', count($charge_wod_ids));
            $stmt_check_charges = $conn->prepare("
                SELECT work_order_detail_id, description, unit_rate, row_type, billed_bill_entry_id, is_active
                FROM work_order_details
                WHERE work_order_id = ? AND work_order_detail_id IN ($cplaceholders)
            ");
            $stmt_check_charges->bind_param("i" . $ctypes, $bill_entry['work_order_id'], ...$charge_wod_ids);
            $stmt_check_charges->execute();
            $current_charge_rows = [];
            foreach ($stmt_check_charges->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
                $current_charge_rows[(int)$row['work_order_detail_id']] = $row;
            }
            $stmt_check_charges->close();

            foreach ($draft_charges as $charge) {
                $wod_id = (int)$charge['work_order_detail_id'];
                $current = $current_charge_rows[$wod_id] ?? null;
                if (!$current || (int)$current['is_active'] !== 1 || !in_array($current['row_type'], ['ADDITIONAL_CHARGE', 'DISCOUNT'], true)) {
                    throw new Exception("\"{$charge['description']}\" is no longer available on this work order (it may have been removed while this bill was being prepared). Remove it from this bill and try again.");
                }
                if ($current['billed_bill_entry_id'] !== null) {
                    throw new Exception("\"{$charge['description']}\" has already been billed on another bill for this work order in the meantime. Remove it from this bill.");
                }
            }
        }

        bill_commit_summaries($conn, $bill_entry_id, $draft['summaries']);

        // WO-level Additional Charge / Discount rows staged from work_order_details: write
        // straight to bill_entry_details (no bill_summary_of_work_order_challan/bill_summary_details
        // row -- these have no challan or billing term) and mark the source row billed so it can
        // never be pulled into a second bill for this work order.
        $stmt_charge_details = $conn->prepare("
            INSERT INTO bill_entry_details (bill_entry_id, description, quantity, value, row_type)
            VALUES (?, ?, 1, ?, ?)
        ");
        $stmt_mark_billed = $conn->prepare("
            UPDATE work_order_details SET billed_bill_entry_id = ? WHERE work_order_detail_id = ?
        ");
        foreach ($draft_charges as $charge) {
            $stmt_charge_details->bind_param(
                "isds",
                $bill_entry_id,
                $charge['description'],
                $charge['amount'],
                $charge['row_type']
            );
            $stmt_charge_details->execute();

            $wod_id = (int)$charge['work_order_detail_id'];
            $stmt_mark_billed->bind_param("ii", $bill_entry_id, $wod_id);
            $stmt_mark_billed->execute();
        }
        $stmt_charge_details->close();
        $stmt_mark_billed->close();

        // Later bills of this work order: Previous follows; this bill's value lines and totals follow its sheets.
        bill_recalc_previous_for_work_order($conn, (int) $bill_entry['work_order_id']);
        bill_resync_totals($conn, $bill_entry_id);
        bill_log_edit($conn, $bill_entry_id, 'sheets_added', json_encode([
            'sheets' => count($draft['summaries']),
            'charges' => count($draft_charges),
        ]));

        $conn->commit();
        bill_draft_clear();
        // show the totals just saved
        $stmt_t = $conn->prepare("SELECT taxable_value_for_gst, cgst_value, sgst_value, igst_value, utgst_value FROM bill_entries WHERE bill_entry_id = ?");
        $stmt_t->bind_param("i", $bill_entry_id);
        $stmt_t->execute();
        $bill_entry = array_merge($bill_entry, $stmt_t->get_result()->fetch_assoc() ?: []);
        $stmt_t->close();
    } catch (Exception $e) {
        app_log_exception($e);
        $conn->rollback();
        error_log($e->getMessage());
        $_SESSION['alert_message'] = "Error saving order summary: " . $e->getMessage();
        $_SESSION['alert_type'] = "danger";

        // Show the message in this same response (the session was already read at the top).
        $alert_message_raw = $_SESSION['alert_message'];
        $alert_message = htmlspecialchars($alert_message_raw);
        $alert_type = 'danger';
        unset($_SESSION['alert_message'], $_SESSION['alert_type']);
    }
}

$bill_summaries = [];
if ($bill_entry_id) {
    $stmt = $conn->prepare("
        SELECT bs.*, bs.bill_for_percentage_value AS bill_for_parcentage_value, (bs.total_previous + bs.total_this_bill) AS total_qty_all, bt.description AS billing_term_description, bt.billing_term AS billing_term_name, bt.short_form AS billing_term_short_form,
               (SELECT GROUP_CONCAT(bsc.challan_no ORDER BY bsc.challan_no SEPARATOR ', ') FROM bill_summary_challan bsc WHERE bsc.bill_summary_id = bs.bill_summary_id) AS challan_no, bt.billing_term AS challan_for_name, bt.short_form AS challan_for_short_form
        FROM bill_summary bs
        LEFT JOIN billing_terms_master bt ON bs.billing_terms_id = bt.billing_terms_id
        WHERE bs.bill_entry_id = ?
    ");
    $stmt->bind_param("i", $bill_entry_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $bill_summaries[] = $row;
    }
    $stmt->close();
}

$bill_charge_rows = [];
if ($bill_entry_id) {
    // Already-committed WO-level Additional Charge / Discount rows for this bill (see
    // config/bill_draft.php's 'charges' array for how these get here).
    $stmt = $conn->prepare("
        SELECT bill_entry_details_id, description, quantity, value, row_type
        FROM bill_entry_details
        WHERE bill_entry_id = ? AND row_type IN ('ADDITIONAL_CHARGE', 'DISCOUNT')
    ");
    $stmt->bind_param("i", $bill_entry_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $row['description'] = html_entity_decode($row['description'] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $bill_charge_rows[] = $row;
    }
    $stmt->close();
}

$clients = $sites = $work_orders = $bill_headers = [];
$stmt = $conn->prepare("SELECT client_id, name, state_code FROM client_master WHERE 1");
$stmt->execute();
$clients = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

if (!empty($bill_entry['client_id'])) {
    $stmt = $conn->prepare("SELECT site_id, site_name FROM site_master WHERE client_id = ?");
    $stmt->bind_param("i", $bill_entry['client_id']);
    $stmt->execute();
    $sites = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

if (!empty($bill_entry['site_id'])) {
    $stmt = $conn->prepare("SELECT work_order_id, work_order_no, work_order_date FROM work_orders WHERE site_id = ? AND client_id = ?");
    $stmt->bind_param("ii", $bill_entry['site_id'], $bill_entry['client_id']);
    $stmt->execute();
    $work_orders = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

$stmt = $conn->prepare("SELECT bill_header_id, bill_header FROM bill_header_master WHERE 1");
$stmt->execute();
$bill_headers = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// This page only ever edits an EXISTING bill's header fields (same path
// wo_bill_entry.php already used for $bill_entry_id -- the new-bill/session-draft path
// doesn't apply here, since this page always opens with a real bill_entry_id).
if ($edit_mode && isset($_POST['submit'])) {
    try {
        $conn->begin_transaction();

        // Edits of one work order's bills run one after the other.
        bill_lock_work_order($conn, (int) $bill_entry['work_order_id']);

        // What can change on a saved bill's header: the date, the notes. Bill No, Client, Site, Work Order and the
        // bill header are fixed once a bill is saved, whatever the browser posts.
        $bill_date = trim($_POST['bill_date']);
        // The date must keep the bill's place between the previous and the next bill of this work order: the
        // order behind every Previous figure.
        bill_validate_date_window($conn, $bill_entry_id, $bill_date);
        $note_line_1 = trim($_POST['note_line_1']);
        $note_line_2 = trim($_POST['note_line_2']);
        $note_line_3 = trim($_POST['note_line_3']);
        // Advance line: description + amount, stored as typed; nothing is calculated from them.
        [$advance_description, $advance_amount] = bill_clean_advance($_POST['advance_description'] ?? '', $_POST['advance_amount'] ?? '');

        $stmt = $conn->prepare("
            UPDATE bill_entries
            SET bill_date = ?, note_line_1 = ?, note_line_2 = ?, note_line_3 = ?,
                advance_description = ?, advance_amount = ?
            WHERE bill_entry_id = ?
        ");
        $stmt->bind_param("sssssdi", $bill_date, $note_line_1, $note_line_2, $note_line_3, $advance_description, $advance_amount, $bill_entry_id);
        $stmt->execute();
        $stmt->close();

        // The value lines and totals follow the bill's sheets (not the browser's rows).
        bill_recalc_previous_for_work_order($conn, (int) $bill_entry['work_order_id']);
        bill_resync_totals($conn, $bill_entry_id);
        bill_log_edit($conn, $bill_entry_id, 'header_saved', json_encode([
            'bill_date' => [$bill_entry['bill_date'], $bill_date],
        ]));

        $conn->commit();
        $_SESSION['alert_message'] = "Bill entry successfully updated!";
        $_SESSION['alert_type'] = "success";
        header("Location: wo_bill_details.php?id=" . $bill_entry_id);
        exit;
    } catch (Exception $e) {
        app_log_exception($e);
        $conn->rollback();
        error_log($e->getMessage());
        $_SESSION['alert_message'] = $e->getMessage();
        $_SESSION['alert_type'] = "danger";

        // Show the message in this same response (the session was already read at the top).
        $alert_message_raw = $_SESSION['alert_message'];
        $alert_message = htmlspecialchars($alert_message_raw);
        $alert_type = 'danger';
        unset($_SESSION['alert_message'], $_SESSION['alert_type']);
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Work Order Billing Entry</title>
    <?php include "./plugins/header_links.php"; ?>
    <style>
        body {
            margin: 0;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            border: 1px solid #9da0a3;
        }

        td {
            border: 1px solid #9da0a3 !important;
            text-align: left;
            font-size: 15px !important;
            vertical-align: middle;
        }

        th {
            border: 1px solid #9da0a3 !important;
            text-align: center;
            font-size: 15px !important;
            background-color: #507596 !important;
            color: white !important;
        }

        tbody tr:nth-child(even) {
            background-color: rgba(0, 0, 0, 0.05) !important;
        }

        tbody tr:hover {
            background-color: rgba(0, 0, 0, 0.1) !important;
        }

        .grand-total {
            font-weight: bold !important;
            background-color: #507596 !important;
            color: white !important;
        }

        button:not(.swal2-styled):not(.action-btn):not(.btn-close) {
            font-size: 15px !important;
            padding: 1px 3px !important;
            margin: 0 !important;
            border: none !important;
            cursor: pointer !important;
            border-radius: 2px !important;
        }

        .btn-add {
            background-color: rgb(0, 185, 62) !important;
            color: white !important;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.5) !important;
        }

        .btn-add:hover {
            background-color: rgb(2, 126, 53) !important;
            color: white !important;
        }

        .btn-charges.action-btn { background-color: #6f42c1 !important; color: white !important; box-shadow: 0 2px 4px rgba(0, 0, 0, 0.5) !important; }
        .btn-charges.action-btn:hover { background-color: #5a349c !important; color: white !important; }
        #workDetailsTable tr.additional-charge-row td { background-color: #f1eafc !important; }
        #workDetailsTable tr.discount-row td { background-color: #fceaec !important; }
        #workDetailsTable tr.additional-charge-row .description,
        #workDetailsTable tr.discount-row .description { font-style: italic; }

        .btn-remove {
            background-color: transparent !important;
            color: #c82333 !important;
            box-shadow: none !important;
        }

        .btn-remove:hover {
            background-color: rgba(200, 35, 51, 0.1) !important;
            color: #8f1420 !important;
        }

        .form-control,
        .form-select {
            font-size: 15px !important;
            padding: 5px !important;
        }

        .card-body {
            padding: 5px !important;
        }

        .app-content {
            padding: 5px !important;
        }

        .form-label {
            font-size: 15px !important;
            margin-bottom: 1px !important;
            font-weight: 700 !important;
        }

        .mb-2 {
            margin-bottom: 5px !important;
        }

        h5 {
            font-size: 16px !important;
            margin: 5px 0 !important;
            font-weight: 600 !important;
        }

        .btn-success {
            background-color: rgb(0, 185, 62) !important;
            color: white !important;
            padding: 5px 10px !important;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.5) !important;
        }

        .btn-success:hover {
            background-color: rgb(2, 126, 53) !important;
            color: white !important;
        }

        .btn-success:disabled {
            background-color: #9ec9ab !important;
            color: #eee !important;
            cursor: not-allowed !important;
            box-shadow: none !important;
        }

        .btn-primary {
            background-color: #507596 !important;
            color: white !important;
            padding: 5px 10px !important;
        }

        .btn-primary:hover {
            background-color: #3d5a75 !important;
            color: white !important;
        }

        /* Print button on the view-mode toolbar: real Bootstrap primary blue, distinct from the
           page-wide steel-blue .btn-primary override above (which the modal's own "Print Final
           Bill" button and other page buttons still use). */
        .btn-print-final {
            background-color: #0d6efd !important;
            border-color: #0d6efd !important;
            color: white !important;
            padding: 5px 10px !important;
        }

        .btn-print-final:hover {
            background-color: #0b5ed7 !important;
            border-color: #0a58ca !important;
            color: white !important;
        }

        .btn-danger {
            background-color: rgb(243, 3, 27) !important;
            color: white !important;
            padding: 5px 10px !important;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.5) !important;
        }

        .btn-danger:hover {
            background-color: rgb(218, 1, 8) !important;
            color: white !important;
        }

        input:focus,
        select:focus,
        textarea:focus {
            border-color: #507596 !important;
            box-shadow: 0 0 0 2px rgba(80, 117, 150, 0.25) !important;
        }

        /* read-only fields look like normal fields: white, full-contrast text */
        input[readonly],
        textarea[readonly] {
            background-color: #fff !important;
            color: #212529 !important;
            opacity: 1 !important;
        }
        /* description text that opens the summary modal reads as a link */
        #dynamicRows td textarea.description {
            color: #0d6efd !important;
            text-decoration: none !important;
            cursor: pointer !important;
            font-weight: 500 !important;
        }
        #dynamicRows td textarea.description:hover { color: #0a58ca !important; }
        /* charge / discount descriptions are plain text: they open nothing */
        #dynamicRows tr.additional-charge-row td textarea.description,
        #dynamicRows tr.discount-row td textarea.description { color: #212529 !important; cursor: default !important; font-weight: 400 !important; }
        #dynamicRows td input.quantity { border: none !important; background: transparent !important; }
        /* VALUE column: the rows and the totals below share one box (3px cell padding + 1px border + 8px padding),
           so every number ends at the same distance from the right edge. */
        #workDetailsTable td:last-child { padding: 3px !important; }
        #dynamicRows td input.value-show, .value-summary-table .value-cell input {
            box-sizing: border-box !important; width: 100% !important; text-align: right !important;
            padding: 4px 8px !important; border: 1px solid #9da0a3 !important;
        }
        #dynamicRows td input.value-show { border-color: transparent !important; background: transparent !important; }

        /* Description column textarea in the summary rows table: kill the default UA
           textarea padding/border/margin so it sits flush inside its td, matching the
           tight look of the Qty/Value <input> cells beside it. */
        #dynamicRows td textarea.description {
            box-sizing: border-box !important;
            display: block !important;
            width: 100% !important;
            margin: 0 !important;
            padding: 4px 6px !important;
            border: none !important;
            resize: none !important;
        }

        .table-container {
            max-height: 260px !important;
            overflow-y: scroll !important;
            scrollbar-width: none !important;
        }

        /* the bill's item table shows every row - no inner scroll box */
        .table-container:has(> #workDetailsTable) {
            max-height: none !important;
            overflow-y: visible !important;
        }

        thead tr {
            position: sticky;
            top: 0;
            z-index: 2;
        }

        tfoot td {
            position: sticky;
            bottom: 0;
            z-index: 2;
            background-color: #507596 !important;
            color: white !important;
        }

        .alert {
            position: relative;
            z-index: 1000;
        }

        .modal-fullscreen .modal-dialog {
            max-width: 100%;
            margin: 0;
            width: 100%;
            height: 100%;
        }

        .modal-fullscreen .modal-content {
            height: 100%;
            border: none;
            border-radius: 0;
        }

        .modal-fullscreen .modal-body {
            overflow-y: auto;
        }

        .cursor-pointer {
            cursor: pointer;
        }

        .modal-table-container {
            max-height: 400px !important;
            overflow-y: auto !important;
        }

        /* Header info table (Bill No / Date / Client / Site / WO), matches work_order_entry.php pattern */
        .header-info-table td {
            padding: 4px 8px !important;
            vertical-align: middle !important;
        }

        .header-info-table .label-cell {
            background-color: #f1f3f5 !important;
            font-weight: 700;
            font-size: 14px !important;
            white-space: nowrap;
        }

        /* Taxable Value/GST/This Bill Value summary table */
        .value-summary-table .value-label {
            font-size: 15px !important;
            font-weight: 600 !important;
            text-align: right !important;
            padding: 5px 10px !important;
        }
        /* Advance line (description + amount): typed in, nothing is calculated from it. A slightly different
           shade from the totals above it; not sticky like the rows of the totals table. */
        .value-summary-table tfoot tr.advance-row td,
        .value-summary-table tfoot tr.advance-row td.value-label,
        .value-summary-table tfoot tr.advance-row td.value-cell {
            position: static !important;
            background-color: #e4edf5 !important;
            color: #212529 !important;
        }
        .value-summary-table tr.advance-row td.value-label {
            text-align: left !important;
        }
        .value-summary-table tr.advance-row td.value-label input {
            width: 100% !important;
            font-size: 15px !important;
            font-weight: 600 !important;
            text-align: left !important;
            padding: 4px 8px !important;
        }
        /* Advance description: pick-or-type box (Select2) styled like the other boxes of this row */
        .value-summary-table tr.advance-row td.value-label .select2-container { width: 100% !important; }
        .value-summary-table tr.advance-row td.value-label .select2-container .select2-selection--single {
            height: 32px !important;
            border: 1px solid #9da0a3 !important;
            border-radius: 3px !important;
            background-color: #fff !important;
        }
        .value-summary-table tr.advance-row td.value-label .select2-container .select2-selection__rendered {
            line-height: 30px !important;
            padding-left: 8px !important;
            padding-right: 30px !important;
            font-size: 15px !important;
            font-weight: 600 !important;
            text-align: left !important;
            color: #212529 !important;
        }
        .value-summary-table tr.advance-row td.value-label .select2-container .select2-selection__placeholder { color: #6c757d !important; font-weight: 400 !important; }
        .value-summary-table tr.advance-row td.value-label .select2-container .select2-selection__arrow { height: 30px !important; }
        .value-summary-table tr.advance-row td.value-label .select2-container .select2-selection__clear { margin-right: 22px !important; }
        /* the list that opens under it is attached to <body> */
        .select2-container--open .select2-results__option { font-size: 15px; }
        .select2-container--open .select2-search--dropdown .select2-search__field {
            width: 100% !important; border: 1px solid #9da0a3 !important; border-radius: 3px !important; padding: 4px 8px !important; font-size: 15px !important; box-sizing: border-box !important;
        }
        .value-summary-table .value-cell {
            padding: 3px !important;
        }
        .value-summary-table .value-cell input {
            width: 100% !important;
            font-size: 15px !important;
            font-weight: 700 !important;
            text-align: right !important;
            padding: 4px 8px !important;
        }
        /* Taxable Value for GST / This Bill Value: steel-blue rows, white text/label,
           value box stays white so it reads like the grand-total pattern elsewhere in the app */
        .value-summary-table tr.grand-total td.value-label {
            background-color: #507596 !important;
            color: #ffffff !important;
        }
        .value-summary-table tr.grand-total td.value-cell input {
            background-color: #fff !important;
            color: #000 !important;
        }
        /* CGST / SGST / IGST: plain rows, dark text */
        .value-summary-table tr:not(.grand-total) td.value-label {
            color: #212529 !important;
            background-color: #fff !important;
        }

        /* Main action buttons (Add Summary / Submit), matches work_order_entry.php pattern */
        .action-btn {
            font-size: 15px !important;
            padding: 8px 18px !important;
            border: none !important;
            border-radius: 5px !important;
            cursor: pointer !important;
            display: inline-flex !important;
            align-items: center !important;
            gap: 8px !important;
        }
        /* .action-btn's display:inline-flex!important beats a plain inline style (an
           !important rule always wins over inline styles, regardless of specificity), so
           jQuery's .hide()/.show() on an .action-btn element has no visible effect. Toggle
           this class instead of relying on .hide()/.show() for any .action-btn button. */
        .action-btn.js-hidden {
            display: none !important;
        }

        /* Add Order Summary modal: read-only computed values shown as plain table cells
           (Client/Site/Work Order/Bill No/Bill Date/Billing Description/% of W.O. Value/
           Bill For Value) inside .header-info-table, matching the main page's dense
           label-cell/value convention instead of a separate card layout. */
        .header-info-table td.as-readonly-value {
            font-weight: 700;
            color: #212529;
        }

        /* Add Order Summary modal: "Work Order Details" section title as a colored band,
           matching the app's standard steel-blue (#507596) used for every grand-total band
           on the main page and elsewhere -- no separate modal color theme. */
        #addSummaryModal h5.as-section-title {
            background-color: #507596 !important;
            color: #ffffff !important;
            padding: 5px 10px !important;
            border-radius: 0 !important;
        }

        /* Add Order Summary modal: Billing Description / % / Value row -- no fill color, just
           a dark border and dark bold text so it stands out from the plain grey label-cell/
           white value rows above it without introducing a colored band. Overrides the plain
           grey label-cell and dark readonly-value colors that would otherwise win by
           selector specificity. Prefixed with #addSummaryModal (not just .header-info-table)
           so this stays ahead of the ID-scoped label-cell/readonly-value polish rules below
           it, which would otherwise win on specificity regardless of source order. */
        #addSummaryModal .header-info-table tr.as-billing-summary-row td.label-cell,
        #addSummaryModal .header-info-table tr.as-billing-summary-row td.as-readonly-value {
            background-color: #ffffff !important;
            color: #212529 !important;
            border: 2px solid #495057 !important;
            font-weight: 700 !important;
        }

        /* Billing Description value cell: its siblings (% of W.O. Value, Bill For Value) have
           fixed widths, but this cell doesn't -- a long description would otherwise force the
           table wider (table-layout: auto lets a column grow to fit unbroken content) and push
           those fixed columns out of their intended proportions. Capping max-width and wrapping
           keeps a long description on multiple lines within its own cell instead of breaking
           the row's column layout. */
        #addSummaryModal .header-info-table tr.as-billing-summary-row td#as_billing_term_desc {
            max-width: 1px;
            white-space: normal !important;
            overflow-wrap: break-word;
            word-break: break-word;
        }

        /* =====================================================================
           Add Order Summary modal: modern polish pass. Scoped entirely to
           #addSummaryModal so the rest of the app's plain table/modal look is
           untouched -- structure (dense header-info-table rows) stays exactly as
           it was, this only softens corners/borders/spacing and adds depth.
           Full-screen: no floating card corners/shadow (there's no backdrop
           visible around it), so .as-modal-content just stays edge-to-edge.
           ===================================================================== */
        #addSummaryModal.modal-fullscreen .as-modal-content {
            border: none !important;
            border-radius: 0 !important;
            box-shadow: none !important;
        }

        #addSummaryModal .as-modal-header {
            background-color: #507596 !important;
            border-bottom: none !important;
            padding: 14px 20px !important;
        }

        #addSummaryModal .as-modal-header .modal-title {
            color: #ffffff !important;
            font-size: 16px !important;
            font-weight: 700 !important;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        #addSummaryModal .modal-body {
            padding: 18px 20px !important;
            background-color: #fbfcfd !important;
        }

        #addSummaryModal .modal-footer {
            padding: 12px 20px !important;
            background-color: #fbfcfd !important;
            border-top: 1px solid #e9ecef !important;
        }

        /* Bordered tables -- header-info-table (context/pickers, billing summary) and
           asDetailsTable (line items) both get the same treatment. Border and label-cell
           tones match the app's own standard palette (#9da0a3 borders, #f1f3f5 label-cell
           background, same as .header-info-table elsewhere) -- plain square borders, no
           rounded corners, no custom color theme. */
        #addSummaryModal .header-info-table,
        #addSummaryModal #asDetailsTable {
            border: 1px solid #9da0a3 !important;
            border-radius: 0 !important;
        }

        #addSummaryModal .header-info-table td,
        #addSummaryModal #asDetailsTable th,
        #addSummaryModal #asDetailsTable td {
            border-color: #9da0a3 !important;
        }

        #addSummaryModal .header-info-table .label-cell {
            background-color: #f1f3f5 !important;
            color: #212529 !important;
            font-weight: 700 !important;
        }

        #addSummaryModal .header-info-table .as-readonly-value {
            background-color: #ffffff !important;
        }

        #addSummaryModal .table-container {
            border: 1px solid #9da0a3 !important;
            border-radius: 0 !important;
            overflow-y: scroll !important;
        }

        #addSummaryModal .table-container #asDetailsTable {
            border: none !important;
            border-radius: 0 !important;
        }

        /* Item table header + Total footer row: no override needed -- both already inherit
           the app's standard steel-blue (#507596) from the page's global th / .grand-total
           rules, same as every other table on this page. */

        #addSummaryModal #as_dynamicRows tr:hover {
            background-color: rgba(80, 117, 150, 0.08) !important;
        }

        #addSummaryModal .as-section-title {
            letter-spacing: 0.02em;
        }

        #addSummaryModal .header-info-table tr.as-billing-summary-row td {
            border-radius: 0 !important;
        }

        #addSummaryModal .form-select,
        #addSummaryModal .form-control,
        #addSummaryModal .as-this-challan {
            border-radius: 0 !important;
            border: 1px solid #9da0a3 !important;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }

        #addSummaryModal select:disabled,
        #addSummaryModal input:disabled {
            background-color: #eef1f4 !important;
            cursor: not-allowed;
        }

        #addSummaryModal .action-btn {
            border-radius: 0 !important;
        }

        /* Add Order Summary modal: item-table totals footer, matches the "TOTAL" row
           convention on the main page (white number box on the steel-blue grand-total row) */
        #asDetailsTable tfoot td.footer-value-cell,
        #asDetailsTable tfoot th.footer-value-cell {
            background-color: #fff !important;
            padding: 2px 4px !important;
        }
        #asDetailsTable tfoot .footer-value-cell input {
            width: 100% !important;
            font-size: 12px !important;
            font-weight: 700 !important;
            text-align: right !important;
            color: #000 !important;
            background-color: #fff !important;
            border: none !important;
        }

        /* Add Order Summary modal: ORDERED / PREVIOUS / THIS BILL / TOTAL / RATE / TOTAL (Rs.)
           columns are all numeric, so both the header cells and the body cells right-align. */
        #asDetailsTable th.as-col-num,
        #asDetailsTable td.as-order-qty,
        #asDetailsTable td.as-previous-qty,
        #asDetailsTable td.as-total-qty,
        #asDetailsTable td.as-rate,
        #asDetailsTable td.as-total-amount {
            text-align: right !important;
        }
        #asDetailsTable td .as-this-challan {
            text-align: right !important;
        }

        /* =====================================================================
           Bill Summary Details modal (#summaryModal): exact copy of #addSummaryModal's
           CSS from wo_bill_entry.php, ID-swapped, so the two render identically.
           ===================================================================== */
        #summaryModal h5.as-section-title {
            background-color: #507596 !important;
            color: #ffffff !important;
            padding: 5px 10px !important;
            border-radius: 0 !important;
        }

        #summaryModal .header-info-table tr.as-billing-summary-row td.label-cell,
        #summaryModal .header-info-table tr.as-billing-summary-row td.as-readonly-value {
            background-color: #ffffff !important;
            color: #212529 !important;
            border: 2px solid #495057 !important;
            font-weight: 700 !important;
        }

        #summaryModal .header-info-table tr.as-billing-summary-row td#modal_billing_term_desc {
            max-width: 1px;
            white-space: normal !important;
            overflow-wrap: break-word;
            word-break: break-word;
        }

        #summaryModal.modal-fullscreen .as-modal-content {
            border: none !important;
            border-radius: 0 !important;
            box-shadow: none !important;
        }

        #summaryModal .as-modal-header {
            background-color: #507596 !important;
            border-bottom: none !important;
            padding: 14px 20px !important;
        }

        #summaryModal .as-modal-header .modal-title {
            color: #ffffff !important;
            font-size: 16px !important;
            font-weight: 700 !important;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        #summaryModal .modal-body {
            padding: 18px 20px !important;
            background-color: #fbfcfd !important;
        }

        #summaryModal .modal-footer {
            padding: 12px 20px !important;
            background-color: #fbfcfd !important;
            border-top: 1px solid #e9ecef !important;
        }

        #summaryModal .header-info-table,
        #summaryModal #asDetailsTable {
            border: 1px solid #9da0a3 !important;
            border-radius: 0 !important;
        }

        #summaryModal .header-info-table td,
        #summaryModal #asDetailsTable th,
        #summaryModal #asDetailsTable td {
            border-color: #9da0a3 !important;
        }

        #summaryModal .header-info-table .label-cell {
            background-color: #f1f3f5 !important;
            color: #212529 !important;
            font-weight: 700 !important;
        }

        #summaryModal .header-info-table .as-readonly-value {
            background-color: #ffffff !important;
        }

        #summaryModal .table-container {
            border: 1px solid #9da0a3 !important;
            border-radius: 0 !important;
            overflow-y: scroll !important;
        }

        #summaryModal .table-container #asDetailsTable {
            border: none !important;
            border-radius: 0 !important;
        }

        #summaryModal #modal_details_table tr:hover {
            background-color: rgba(80, 117, 150, 0.08) !important;
        }

        #summaryModal .as-section-title {
            letter-spacing: 0.02em;
        }

        #summaryModal .header-info-table tr.as-billing-summary-row td {
            border-radius: 0 !important;
        }

        #summaryModal .form-select,
        #summaryModal .form-control,
        #summaryModal .this-challan {
            border-radius: 0 !important;
            border: 1px solid #9da0a3 !important;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }

        #summaryModal select:disabled,
        #summaryModal input:disabled,
        #summaryModal input[readonly] {
            background-color: #eef1f4 !important;
            cursor: not-allowed;
        }

        #summaryModal .action-btn {
            border-radius: 0 !important;
        }

        #summaryModal #asDetailsTable tfoot td.footer-value-cell,
        #summaryModal #asDetailsTable tfoot th.footer-value-cell {
            background-color: #fff !important;
            padding: 2px 4px !important;
        }
        #summaryModal #asDetailsTable tfoot .footer-value-cell input {
            width: 100% !important;
            font-size: 12px !important;
            font-weight: 700 !important;
            text-align: right !important;
            color: #000 !important;
            background-color: #fff !important;
            border: none !important;
        }

        #summaryModal #asDetailsTable th.as-col-num,
        #summaryModal #asDetailsTable td.as-order-qty,
        #summaryModal #asDetailsTable td.as-previous-qty,
        #summaryModal #asDetailsTable td.as-total-qty,
        #summaryModal #asDetailsTable td.as-rate,
        #summaryModal #asDetailsTable td.as-total-amount {
            text-align: right !important;
        }
        #summaryModal #asDetailsTable td .this-challan {
            text-align: right !important;
        }

        /* Order Summary popup (Add + saved-sheet): alignment polish.
           - Width / Height cells are centred; Location is narrower and Description wider.
           - Numeric cells and the Total row share the same right padding, so every total sits
             exactly under the numbers above it.
           - The table is no longer wrapped in a forced-scroll box (that reserved a scrollbar
             gutter and made it narrower than the Billing Description / Bill For Value row below
             it); the popup itself scrolls, and both tables now end at the same right edge. */
        .table-container:has(> #asDetailsTable) {
            max-height: none !important;
            overflow: visible !important;
        }
        #asDetailsTable td.as-order-qty,
        #asDetailsTable td.as-previous-qty,
        #asDetailsTable td.as-total-qty,
        #asDetailsTable td.as-rate,
        #asDetailsTable td.as-total-amount {
            padding-right: 6px !important;
        }
        #asDetailsTable td .as-this-challan {
            padding: 0 4px !important;
        }
        #asDetailsTable tfoot th.footer-value-cell {
            padding: 2px 6px 2px 2px !important;
        }
        #asDetailsTable tfoot .footer-value-cell input {
            padding: 0 !important;
            margin: 0 !important;
            text-align: right !important;
        }
        #as_wo_value_percentage,
        #as_bill_for_parcentage_value,
        #modal_wo_value_percentage,
        #modal_bill_for_parcentage_value {
            text-align: right !important;
            padding-right: 8px !important;
        }
        /* The Billing Description row has 2px collapsed borders that spill 1px past the table box;
           pull the table in by that pixel so its right border lines up with the item table's. */
        .modal-body > .header-info-table.mt-3 {
            width: calc(100% - 1px) !important;
        }
        /* Billing Description label and its value both sit right-aligned. */
        .as-billing-summary-row td.label-cell:nth-child(1) { text-align: right !important; padding-right: 8px !important; }
        /* Billing Description text (and its value cells) sit right-aligned. */
        .as-billing-summary-row td#modal_billing_term_desc,
        .as-billing-summary-row td#as_billing_term_desc {
            text-align: right !important;
            padding-right: 8px !important;
        }
        /* Billing Description row: the "% of W.O. Value" and "Bill For Value (Rs.)" labels sit right-aligned,
           next to their right-aligned values. */
        .as-billing-summary-row td.label-cell:nth-child(3),
        .as-billing-summary-row td.label-cell:nth-child(5) {
            text-align: right !important;
            padding-right: 8px !important;
        }

        /* Fixed column widths for the Order Summary item table (see its <colgroup>): the TOTAL (Rs.) column is
           exactly 10% wide, and the Bill For Value box below is also 10% wide, so the border between
           "Bill For Value (Rs.)" and its value lines up with the RATE | TOTAL (Rs.) border above it. */
        #asDetailsTable {
            table-layout: fixed !important;
        }
        #asDetailsTable td {
            overflow-wrap: anywhere;
        }

        /* The THIS BILL box must fill only its own cell (fixed column widths no longer stretch the column
           to the box's default width), so it can't spill into the TOTAL column. */
        #asDetailsTable td input.as-this-challan,
        #asDetailsTable td input.this-challan {
            width: 100% !important;
            min-width: 0 !important;
            box-sizing: border-box !important;
        }

        /* Saved-sheet popup (edit mode): Bill For dropdown + challan checklist */
        #summaryModal .as-challan-list {
            max-height: 110px;
            overflow-y: auto;
            border: 1px solid #ced4da;
            background: #fff;
            padding: 4px 8px;
        }
        #summaryModal .as-challan-list label {
            display: block;
            margin: 0;
            font-size: 14px;
            font-weight: 400;
            cursor: pointer;
        }
        #summaryModal #modal_billing_terms_id {
            font-size: 15px;
        }
        /* THIS BILL in the Add Order Summary popup is filled in automatically (what is still billable on
           the selected challans) and cannot be changed: shown as plain text like the neighbouring cells. */
        #asDetailsTable td input.as-this-challan,
        #asDetailsTable td input.this-challan {
            border: 0 !important;
            background: transparent !important;
            box-shadow: none !important;
            outline: none !important;
            pointer-events: none;
            text-align: right !important;
            padding: 0 6px 0 0 !important;
            font: inherit !important;
            color: #212529 !important;
            -webkit-text-fill-color: #212529;
        }

        /* Focus / full-screen mode: hides the sidebar so the form gets full width */
        body.wo-full-screen .app-sidebar {
            display: none !important;
        }
        body.wo-full-screen .app-main {
            margin-left: 0 !important;
        }
        body.wo-full-screen .app-header {
            margin-left: 0 !important;
        }
    </style>
    <script src="./includes/common.js"></script>
</head>

<body class="layout-fixed sidebar-expand-lg sidebar-mini bg-body-tertiary">
    <div class="app-wrapper">
        <?php include "./includes/sidebar.php"; ?>
        <?php include "./includes/navbar.php"; ?>
        <main class="app-main pt-3">
            <div class="app-content">
                <div class="container-fluid">
                    <div class="row">
                        <div class="col-md-12">
                            <form id="bill_form" method="POST" action="" enctype="multipart/form-data">
                                <?php if ($alert_message): ?>
                                    <script>
                                        // Server messages (validation errors, success) are shown as a SweetAlert popup.
                                        window.addEventListener('load', function () {
                                            var ok = <?php echo json_encode($alert_type === 'success'); ?>;
                                            var msg = <?php echo json_encode($alert_message_raw); ?>;
                                            if (ok) {
                                                Swal.fire({ icon: 'success', title: msg, timer: 2000, showConfirmButton: false });
                                            } else {
                                                Swal.fire({ icon: 'error', title: "Cannot save changes", text: msg, confirmButtonText: 'OK' });
                                            }
                                        });
                                    </script>
                                <?php endif; ?>
                                <?php if ($edit_mode && !$is_latest_bill): ?>
                                    <div class="alert alert-info py-2 mb-2" style="font-size:15px;">
                                        This is not the latest bill of this work order (later bill: <b><?php echo htmlspecialchars($later_bill_no); ?></b>).
                                        Changes here update the <b>Previous</b> figures of the later bills automatically.
                                    </div>
                                <?php endif; ?>
                                <div class="card mb-2">
                                    <div class="card-body">
                                        <table class="header-info-table mb-2">
                                            <tbody>
                                                <tr>
                                                    <td class="label-cell" style="width:9%;">Bill No. <span class="text-danger">*</span></td>
                                                    <td style="width:24%;"><input style="font-size: 15px !important;" type="text" class="form-control form-control-sm" id="bill_no" name="bill_no" value="<?php echo htmlspecialchars($auto_bill_no); ?>" autocomplete="off" readonly required></td>
                                                    <td class="label-cell" style="width:9%;">Client <span class="text-danger">*</span></td>
                                                    <td style="width:24%;">
                                                        <select class="form-select form-select-sm" id="client_id" name="client_id" disabled required>
                                                            <option value="">Select Client</option>
                                                            <?php foreach ($clients as $client): ?>
                                                                <option value="<?php echo htmlspecialchars($client['client_id']); ?>" <?php echo ($bill_entry['client_id'] ?? '') == $client['client_id'] ? 'selected' : ''; ?>>
                                                                    <?php echo htmlspecialchars($client['name']); ?>
                                                                </option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </td>
                                                    <td class="label-cell" style="width:12%;">Description On Bill <span class="text-danger">*</span></td>
                                                    <td rowspan="2" style="vertical-align: top;">
                                                        <textarea class="form-control form-control-sm" id="bill_header_id1" name="bill_header_id1" rows="3" readonly style="resize: none;"><?php echo htmlspecialchars($bill_entry['bill_header_id'] ? ($bill_headers[array_search($bill_entry['bill_header_id'], array_column($bill_headers, 'bill_header_id'))]['bill_header'] ?? 'WORK ORDER BILL') : 'WORK ORDER BILL'); ?></textarea>
                                                        <input type="hidden" class="form-control form-control-sm" id="bill_header_id" name="bill_header_id" value="<?php echo htmlspecialchars($bill_entry['bill_header_id'] ?? '1'); ?>">
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td class="label-cell">Bill Date <span class="text-danger">*</span></td>
                                                    <td><input style="font-size: 15px !important;" type="date" class="form-control form-control-sm text-start" id="bill_date" name="bill_date" value="<?php echo htmlspecialchars($bill_entry['bill_date'] ?? date('Y-m-d')); ?>" <?php echo $edit_mode ? ($bill_date_min !== '' ? 'min="' . htmlspecialchars($bill_date_min) . '"' : '') . ' ' . ($bill_date_max !== '' ? 'max="' . htmlspecialchars($bill_date_max) . '"' : '') : 'readonly'; ?> required></td>
                                                    <td class="label-cell">Site <span class="text-danger">*</span></td>
                                                    <td>
                                                        <select class="form-select form-select-sm" id="site_id" name="site_id" disabled required>
                                                            <option value="">Select Site</option>
                                                            <?php foreach ($sites as $site): ?>
                                                                <option value="<?php echo htmlspecialchars($site['site_id']); ?>" <?php echo ($bill_entry['site_id'] ?? '') == $site['site_id'] ? 'selected' : ''; ?>>
                                                                    <?php echo htmlspecialchars($site['site_name']); ?>
                                                                </option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </td>
                                                    <td class="label-cell"></td>
                                                </tr>
                                                <tr>
                                                    <td class="label-cell">Bill Through <span class="text-danger">*</span></td>
                                                    <td><input style="font-size: 15px !important;" type="text" class="form-control form-control-sm" id="bill_through" name="bill_through" value="<?php echo htmlspecialchars($bill_entry['bill_through'] ?? 'WORK ORDER'); ?>" readonly></td>
                                                    <td class="label-cell">Work Order No. <span class="text-danger">*</span></td>
                                                    <td>
                                                        <select class="form-select form-select-sm" id="work_order_id" name="work_order_id" disabled required>
                                                            <option value="">Select Work Order</option>
                                                            <?php foreach ($work_orders as $work_order): ?>
                                                                <option value="<?php echo htmlspecialchars($work_order['work_order_id']); ?>" data-date="<?php echo htmlspecialchars($work_order['work_order_date']); ?>" <?php echo ($bill_entry['work_order_id'] ?? '') == $work_order['work_order_id'] ? 'selected' : ''; ?>>
                                                                    <?php echo htmlspecialchars($work_order['work_order_no']); ?>
                                                                </option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </td>
                                                    <td class="label-cell">Work Order Date</td>
                                                    <td>
                                                        <input type="text" class="form-control form-control-sm text-center" id="work_order_date" value="<?php $wod_raw = ($bill_entry['work_order_id'] ? ($work_orders[array_search($bill_entry['work_order_id'], array_column($work_orders, 'work_order_id'))]['work_order_date'] ?? '') : ''); echo $wod_raw ? htmlspecialchars(date('d/m/Y', strtotime($wod_raw))) : ''; ?>" readonly>
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>
                                        <?php if ($edit_mode): ?>
                                        <div class="text-end mb-2">
                                            <button type="button" id="add-charges-btn" class="btn btn-charges action-btn" <?php echo ($bill_entry['work_order_id'] ?? '') ? '' : 'disabled'; ?>><i class="fa-solid fa-plus"></i> ADD CHARGES / DISCOUNT</button>
                                            <button type="button" id="add-summary-btn" class="btn btn-primary action-btn" <?php echo ($bill_entry['work_order_id'] ?? '') ? '' : 'disabled'; ?>><i class="fa-solid fa-file-invoice"></i> ADD SUMMARY SHEET</button>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="card-body">
                                        <div class="table-container">
                                            <table id="workDetailsTable">
                                                <thead>
                                                    <tr>
                                                        <th style="width:5%;">#</th>
                                                        <th style="width:55%; text-align:left; padding-left:8px;">DESCRIPTION</th>
                                                        <th style="width:20%; text-align:center;">QTY (Sets)</th>
                                                        <th style="width:20%; text-align:right; padding-right:8px;">VALUE (Rs.)</th>
                                                    </tr>
                                                </thead>
                                                <tbody id="dynamicRows">
                                                    <?php
                                                    $row_number = 1;
                                                    foreach ($bill_summaries as $summary):
                                                    ?>
                                                        <tr class="dynamic-row" data-bill-entry-id="<?php echo htmlspecialchars($summary['bill_entry_id']); ?>" data-billing-terms-id="<?php echo htmlspecialchars($summary['billing_terms_id']); ?>" data-bill-summary-id="<?php echo htmlspecialchars($summary['bill_summary_id']); ?>">
                                                            <td class="row-number text-center"><?php echo $row_number; ?></td>
                                                            <td><textarea style="width: 100% !important; font-size:15px !important;" class="description cursor-pointer" name="description[]" rows="1" readonly><?php echo htmlspecialchars($summary['billing_term_description']); ?></textarea></td>
                                                            <td><input type="text" style="width: 100% !important; font-size:15px !important; text-align:center !important;" class="quantity" name="quantity[]" value="<?php echo number_format((float)($summary['total_this_bill']), 2, '.', ''); ?>" readonly></td>
                                                            <td><input type="text" style="width: 100% !important; font-size:15px !important; text-align:right !important;" class="value-show" value="<?php echo inr_format((float)($summary['bill_for_parcentage_value']), 0); ?>" readonly tabindex="-1"><input type="hidden" class="value" name="value[]" value="<?php echo $summary['bill_for_parcentage_value']; ?>">
                                                                <input type="hidden" name="row_type[]" value="ITEM"></td>
                                                        </tr>
                                                    <?php
                                                        $row_number++;
                                                    endforeach;
                                                    // Already-committed WO-level Additional Charge / Discount rows for this bill.
                                                    foreach ($bill_charge_rows as $charge):
                                                    ?>
                                                        <tr class="dynamic-row <?php echo $charge['row_type'] === 'DISCOUNT' ? 'discount-row' : 'additional-charge-row'; ?>" data-bill-entry-details-id="<?php echo htmlspecialchars($charge['bill_entry_details_id']); ?>">
                                                            <td class="row-number text-center"><?php echo $row_number; ?></td>
                                                            <td><textarea style="width: 100% !important; font-size:15px !important;" class="description cursor-pointer" name="description[]" rows="1" readonly><?php echo htmlspecialchars($charge['description']); ?></textarea></td>
                                                            <td><input type="text" style="width: 100% !important; font-size:15px !important; text-align:center !important;" class="quantity" name="quantity[]" value="<?php echo number_format((float)($charge['quantity']), 2, '.', ''); ?>" readonly></td>
                                                            <td><input type="text" style="width: 100% !important; font-size:15px !important; text-align:right !important;" class="value-show" value="<?php echo inr_format((float)($charge['value']), 0); ?>" readonly tabindex="-1"><input type="hidden" class="value" name="value[]" value="<?php echo $charge['value']; ?>">
                                                                <input type="hidden" name="row_type[]" value="<?php echo htmlspecialchars($charge['row_type']); ?>"></td>
                                                        </tr>
                                                    <?php
                                                        $row_number++;
                                                    endforeach;
                                                    ?>
                                                </tbody>
                                            </table>
                                        </div>
                                        <table class="value-summary-table">
                                            <colgroup>
                                                <col style="width:5%">
                                                <col style="width:60%">
                                                <col style="width:15%">
                                                <col style="width:20%">
                                            </colgroup>
                                            <tbody>
                                                <tr class="grand-total">
                                                    <td colspan="3" class="value-label">Taxable Value for GST</td>
                                                    <td class="value-cell"><input type="text" id="taxable_value_for_gst_show" value="<?php echo inr_format((float)($bill_entry['taxable_value_for_gst'] ?? 0), 0); ?>" readonly tabindex="-1"><input type="hidden" id="taxable_value_for_gst" name="taxable_value_for_gst" value="<?php echo $bill_entry['taxable_value_for_gst'] ?? 0; ?>"></td>
                                                </tr>
                                                <?php
                                                $sql_bill_tax = "SELECT bill_header_tax_id, cgst, cgst_desc, sgst, sgst_desc, igst, igst_desc, utgst, utgst_desc FROM bill_header_tax_master WHERE is_active=1";
                                                $result_bill_tax = mysqli_query($conn, $sql_bill_tax);
                                                $row_bill_tax = mysqli_fetch_array($result_bill_tax);
                                                $cgst = $row_bill_tax['cgst'];
                                                $cgst_desc = $row_bill_tax['cgst_desc'];
                                                $sgst = $row_bill_tax['sgst'];
                                                $sgst_desc = $row_bill_tax['sgst_desc'];
                                                $igst = $row_bill_tax['igst'];
                                                $igst_desc = $row_bill_tax['igst_desc'];
                                                $bill_client_id = $bill_entry['client_id'] ?? 0;
                                                $gst_rule = bill_gst_rates_for_client($conn, $bill_client_id);
                                                $is_intra = $gst_rule['intra'];
                                                $igst_rate = $gst_rule['igst_rate'];
                                                $igst_desc = $gst_rule['igst_desc'];
                                                $bill_client_state_codes = array_column($clients, 'state_code', 'client_id');
                                                ?>
                                                <tr id="cgst_row" style="display: <?php echo ($cgst !== null && $is_intra) ? 'table-row' : 'none'; ?>;">
                                                    <td colspan="3" class="value-label"><?php echo htmlspecialchars($cgst_desc); ?></td>
                                                    <td class="value-cell"><input type="text" id="cgst_value_show" value="<?php echo inr_format((float)($bill_entry['cgst_value'] ?? 0), 0); ?>" readonly tabindex="-1"><input type="hidden" id="cgst_value" name="cgst_value" value="<?php echo $bill_entry['cgst_value'] ?? 0; ?>"></td>
                                                </tr>
                                                <tr id="sgst_row" style="display: <?php echo ($sgst !== null && $is_intra) ? 'table-row' : 'none'; ?>;">
                                                    <td colspan="3" class="value-label"><?php echo htmlspecialchars($sgst_desc); ?></td>
                                                    <td class="value-cell"><input type="text" id="sgst_value_show" value="<?php echo inr_format((float)($bill_entry['sgst_value'] ?? 0), 0); ?>" readonly tabindex="-1"><input type="hidden" id="sgst_value" name="sgst_value" value="<?php echo $bill_entry['sgst_value'] ?? 0; ?>"></td>
                                                </tr>
                                                <tr id="igst_row" style="display: <?php echo !$is_intra ? 'table-row' : 'none'; ?>;">
                                                    <td colspan="3" class="value-label"><?php echo htmlspecialchars($igst_desc); ?></td>
                                                    <td class="value-cell"><input type="text" id="igst_value_show" value="<?php echo inr_format((float)($bill_entry['igst_value'] ?? 0), 0); ?>" readonly tabindex="-1"><input type="hidden" id="igst_value" name="igst_value" value="<?php echo $bill_entry['igst_value'] ?? 0; ?>"></td>
                                                </tr>
                                            </tbody>
                                            <tfoot>
                                                <tr class="grand-total">
                                                    <td colspan="3" class="value-label">This Bill Value</td>
                                                    <td class="value-cell"><input type="text" id="this_bill_value_show" value="<?php echo inr_format((float)(number_format((float)(($bill_entry['taxable_value_for_gst'] ?? 0) + ($bill_entry['cgst_value'] ?? 0) + ($bill_entry['sgst_value'] ?? 0) + ($bill_entry['igst_value'] ?? 0)), 2, '.', '')), 0); ?>" readonly tabindex="-1"><input type="hidden" id="this_bill_value" name="this_bill_value" value="<?php echo number_format((float)(($bill_entry['taxable_value_for_gst'] ?? 0) + ($bill_entry['cgst_value'] ?? 0) + ($bill_entry['sgst_value'] ?? 0) + ($bill_entry['igst_value'] ?? 0)), 2, '.', ''); ?>"></td>
                                                </tr>
                                                <tr class="advance-row">
                                                    <td colspan="3" class="value-label"><?php if ($edit_mode): echo bill_advance_select_html(bill_advance_options($conn), $bill_entry['advance_description'] ?? ''); else: ?><input type="text" id="advance_description" name="advance_description" maxlength="255" placeholder="Advance description" autocomplete="off" value="<?php echo htmlspecialchars($bill_entry['advance_description'] ?? ''); ?>" readonly><?php endif; ?></td>
                                                    <td class="value-cell"><input type="text" id="advance_amount" name="advance_amount" placeholder="Advance amount" inputmode="decimal" autocomplete="off" oninput="check_decimal(this);" value="<?php $adv_amt = $bill_entry['advance_amount'] ?? ''; echo ($adv_amt === '' || (float)$adv_amt == 0) ? '' : htmlspecialchars($adv_amt); ?>" <?php echo $edit_mode ? '' : 'readonly'; ?>></td>
                                                </tr>
                                            </tfoot>
                                        </table>
                                    </div>
                                </div>
                                <div class="card">
                                    <div class="card-body">
                                        <div class="row pt-2">
                                            <div class="col-md-1"><label for="note_line_1"><b>LINE 1 :</b></label></div>
                                            <div class="col-md-11"><input type="text" class="form-control form-control-sm" id="note_line_1" name="note_line_1" maxlength="90" value="<?php echo htmlspecialchars($bill_entry['note_line_1'] ?? ''); ?>" <?php echo $edit_mode ? '' : 'readonly'; ?>></div>
                                        </div>
                                        <div class="row pt-2">
                                            <div class="col-md-1"><label for="note_line_2"><b>LINE 2 :</b></label></div>
                                            <div class="col-md-11"><input type="text" class="form-control form-control-sm" id="note_line_2" name="note_line_2" maxlength="90" value="<?php echo htmlspecialchars($bill_entry['note_line_2'] ?? ''); ?>" <?php echo $edit_mode ? '' : 'readonly'; ?>></div>
                                        </div>
                                        <div class="row pt-2">
                                            <div class="col-md-1"><label for="note_line_3"><b>LINE 3 :</b></label></div>
                                            <div class="col-md-11"><input type="text" class="form-control form-control-sm" id="note_line_3" name="note_line_3" maxlength="90" value="<?php echo htmlspecialchars($bill_entry['note_line_3'] ?? ''); ?>" <?php echo $edit_mode ? '' : 'readonly'; ?>></div>
                                        </div>
                                    </div>
                                </div>
                                <div class="row pt-3">
                                    <div class="text-end">
                                        <?php if ($edit_mode): ?>
                                            <a href="?id=<?php echo $bill_entry_id; ?>" class="btn btn-secondary action-btn"><i class="fa-solid fa-xmark"></i> Cancel</a>
                                            <button type="button" class="btn btn-success action-btn" id="submit_btn"><i class="fa-solid fa-check"></i> Update Bill</button>
                                        <?php else: ?>
                                            <button type="button" class="btn btn-print-final action-btn" data-bs-toggle="modal" data-bs-target="#printOptionsModal"><i class="fa-solid fa-print"></i> Print</button>
                                            <?php if ($is_latest_bill): ?>
                                            <button type="button" class="btn btn-danger action-btn" id="delete_bill_btn" data-bill-no="<?php echo htmlspecialchars($auto_bill_no); ?>"><i class="fa-regular fa-trash-can"></i> Delete</button>
                                            <?php endif; ?>
                                            <a href="?id=<?php echo $bill_entry_id; ?>&edit=true" class="btn btn-warning action-btn"><i class="fa-regular fa-pen-to-square"></i> Edit</a>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <!-- Print Options modal: main bill print + one Order Summary print
                                     per challan-linked summary row (a bill can have multiple summaries). -->
                                <div class="modal fade" id="printOptionsModal" tabindex="-1" aria-labelledby="printOptionsModalLabel" aria-hidden="true">
                                    <div class="modal-dialog modal-lg">
                                        <div class="modal-content">
                                            <div class="modal-header">
                                                <h5 class="modal-title" id="printOptionsModalLabel">Print Options</h5>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                            </div>
                                            <div class="modal-body d-flex flex-column gap-2">
                                                <a href="tax_invoice_print.php?bill_entry_id=<?php echo $bill_entry_id; ?>" class="btn btn-primary" target="_blank">Print Final Bill</a>
                                                <?php if (empty($bill_summaries)): ?>
                                                    <span class="text-muted" style="font-size:14px;">No Order Summary sheets on this bill.</span>
                                                <?php elseif (count($bill_summaries) === 1): ?>
                                                    <a href="summary_sheet_print.php?bill_entry_id=<?php echo $bill_entry_id; ?>&bill_summary_id=<?php echo $bill_summaries[0]['bill_summary_id']; ?>" class="btn btn-success" target="_blank">Print Summary Sheet</a>
                                                <?php else: ?>
                                                    <a href="summary_sheet_print.php?bill_entry_id=<?php echo $bill_entry_id; ?>" class="btn btn-success" target="_blank">Print All Summary Sheets (<?php echo count($bill_summaries); ?>)</a>
                                                    <span class="text-muted" style="font-size:12px; margin-top:4px;">Or print one at a time:</span>
                                                    <?php foreach ($bill_summaries as $summary): ?>
                                                        <a href="summary_sheet_print.php?bill_entry_id=<?php echo $bill_entry_id; ?>&bill_summary_id=<?php echo $summary['bill_summary_id']; ?>" class="btn btn-outline-success text-start d-flex flex-column align-items-start" target="_blank" style="line-height:1.3;">
                                                            <span style="font-weight:600;"><?php echo htmlspecialchars($summary['challan_for_short_form'] ?? $summary['challan_for_name'] ?? ''); ?></span>
                                                            <span style="font-size:12px;"><?php echo htmlspecialchars($summary['billing_term_description'] ?? ''); ?></span>
                                                            <span style="font-size:12px;">Challan(s) <?php echo htmlspecialchars($summary['challan_no'] ?? ''); ?></span>
                                                        </a>
                                                    <?php endforeach; ?>
                                                <?php endif; ?>
                                            </div>
                                            <div class="modal-footer">
                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </main>

        <!-- Modal: pick unbilled Additional Charge / Discount rows from this work order -->
        <div class="modal fade" id="addChargesModal" tabindex="-1" aria-labelledby="addChargesModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-lg">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="addChargesModalLabel"><i class="fa-solid fa-plus"></i> Add Charges / Discount</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p class="text-muted small mb-2">Additional Charge / Discount rows added on this work order (via Work Order Entry) that have not yet been billed. Each row can only be added to one bill.</p>
                        <table class="table table-bordered table-sm" id="chargesPickerTable">
                            <thead>
                                <tr>
                                    <th>Type</th>
                                    <th>Description</th>
                                    <th class="text-end">Amount</th>
                                    <th style="width:80px;"></th>
                                </tr>
                            </thead>
                            <tbody id="chargesPickerRows">
                                <tr><td colspan="4" class="text-center text-muted">Select a work order first.</td></tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal for displaying and editing an already-committed bill's summary row.
             Exact copy of #addSummaryModal's markup/design from wo_bill_entry.php (same
             header-info-table layout, same asDetailsTable-style item grid, same billing
             summary row) so the two look identical. Kept as its own modal/id since its
             behavior (edit a committed DB row via update_summary_details.php) differs
             from the new-row staging flow in #addSummaryModal -- but in VIEW mode (not
             $edit_mode) its inputs are set readonly/disabled and the Save button is
             hidden via JS (see asApplySummaryModalMode()), since there's nothing to
             change or submit. -->
        <div class="modal fade modal-fullscreen" id="summaryModal" tabindex="-1" aria-labelledby="summaryModalLabel" aria-hidden="true">
            <div class="modal-dialog as-modal-dialog">
                <div class="modal-content as-modal-content">
                    <div class="modal-header as-modal-header">
                        <h5 class="modal-title" id="summaryModalLabel"><i class="fa-solid fa-file-invoice"></i> Bill Summary Details</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" id="modal_bill_summary_id">

                        <table class="header-info-table mb-2">
                            <tbody>
                                <tr>
                                    <td class="label-cell" style="width:8%;">Bill No.</td>
                                    <td class="as-readonly-value" style="width:12%;" id="modal_bill_no">—</td>
                                    <td class="label-cell" style="width:8%;">Client</td>
                                    <td class="as-readonly-value" style="width:20%;" id="modal_ctx_client">—</td>
                                    <td class="label-cell" style="width:10%;">Bill For</td>
                                    <td class="as-readonly-value"><span id="modal_billing_term">—</span><select class="form-select form-select-sm d-none" id="modal_billing_terms_id"></select></td>
                                </tr>
                                <tr>
                                    <td class="label-cell">Bill Date</td>
                                    <td class="as-readonly-value" id="modal_ctx_bill_date">—</td>
                                    <td class="label-cell">Site</td>
                                    <td class="as-readonly-value" id="modal_ctx_site">—</td>
                                    <td class="label-cell">Challan No.</td>
                                    <td class="as-readonly-value"><span id="modal_challan_no">—</span><div class="as-challan-list d-none" id="modal_challan_list"></div><div class="text-danger small d-none" id="modal_sheet_msg"></div></td>
                                </tr>
                                <tr>
                                    <td class="label-cell"></td>
                                    <td class="as-readonly-value"></td>
                                    <td class="label-cell">Work Order</td>
                                    <td class="as-readonly-value" id="modal_ctx_work_order">—</td>
                                    <td class="label-cell"></td>
                                    <td></td>
                                </tr>
                            </tbody>
                        </table>

                        <h5 class="as-section-title">Work Order Details</h5>
                        <div class="table-container">
                            <table id="asDetailsTable">
                                <colgroup><col style="width:2%"><col style="width:6%"><col style="width:7%"><col style="width:2%"><col style="width:7%"><col style="width:10%"><col style="width:21%"><col style="width:6%"><col style="width:6%"><col style="width:8%"><col style="width:8%"><col style="width:7%"><col style="width:10%"></colgroup>
                                <thead>
                                    <tr>
                                        <th rowspan="2" style="width:1% !important;">#</th>
                                        <th rowspan="2" style="width:6% !important;">W. NO</th>
                                        <th rowspan="2" style="width:7% !important;">WIDTH <span style="text-transform:none;">(mm)</span></th>
                                        <th rowspan="2" style="width:1% !important;">X</th>
                                        <th rowspan="2" style="width:7% !important;">HEIGHT <span style="text-transform:none;">(mm)</span></th>
                                        <th rowspan="2" style="width:10% !important;">LOCATION</th>
                                        <th rowspan="2" style="width:23% !important;">DESCRIPTION</th>
                                        <th colspan="4">QUANTITY (NOS.)</th>
                                        <th class="as-col-num" rowspan="2" style="width:7% !important;">RATE (Rs.)</th>
                                        <th class="as-col-num" rowspan="2" style="width:10% !important;">TOTAL (Rs.)</th>
                                    </tr>
                                    <tr>
                                        <th class="as-col-num" style="width:6% !important;">ORDERED</th>
                                        <th class="as-col-num" style="width:6% !important;">PREVIOUS</th>
                                        <th class="as-col-num" style="width:6% !important;">THIS BILL</th>
                                        <th class="as-col-num" style="width:10% !important;">TOTAL</th>
                                    </tr>
                                </thead>
                                <tbody id="modal_details_table"></tbody>
                                <tfoot>
                                    <tr class="grand-total">
                                        <th colspan="7" style="text-align:end !important;">Total</th>
                                        <th class="footer-value-cell"><input type="text" id="modal_total_ordered" readonly></th>
                                        <th class="footer-value-cell"><input type="text" id="modal_total_previous" readonly></th>
                                        <th class="footer-value-cell"><input type="text" id="modal_total_this_bill" readonly></th>
                                        <th class="footer-value-cell"><input type="text" id="modal_total_qty_all" readonly></th>
                                        <th class="footer-value-cell"></th>
                                        <th class="footer-value-cell"><input type="text" id="modal_total_amount_all" readonly></th>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>

                        <table class="header-info-table mt-3">
                            <tbody>
                                <tr class="grand-total as-billing-summary-row">
                                    <td class="label-cell" style="width:12%;">Billing Description</td>
                                    <td class="as-readonly-value" id="modal_billing_term_desc">N/A</td>
                                    <td class="label-cell" style="width:12%;">% of W.O. Value</td>
                                    <td class="as-readonly-value text-end" style="width:10%;" id="modal_wo_value_percentage">0.00</td>
                                    <td class="label-cell" style="width:12%;">Bill For Value (Rs.)</td>
                                    <td class="as-readonly-value text-end" style="width:10%;" id="modal_bill_for_parcentage_value">0</td>
                                </tr>
                                <tr>
                                    <td class="label-cell">Narration</td>
                                    <td colspan="5"><textarea class="form-control form-control-sm" id="modal_narration" maxlength="120" rows="1"></textarea></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-danger action-btn me-auto js-hidden" id="remove_summary_btn"><i class="fa-regular fa-trash-can"></i> Remove</button>
                        <button type="button" class="btn btn-secondary action-btn" id="cancel_summary_btn" data-bs-dismiss="modal"><i class="fa-solid fa-xmark"></i> <span>Close</span></button>
                        <button type="button" class="btn btn-primary action-btn" id="save_summary_btn"><i class="fa-solid fa-floppy-disk"></i> Save</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Add Order Summary modal (new bills only): pick a Challan + Bill For, fill THIS BILL
             per line item, and stage it into the session draft. Nothing here writes to the
             database until the bill's final Submit. -->
        <div class="modal fade modal-fullscreen" id="addSummaryModal" tabindex="-1" aria-labelledby="addSummaryModalLabel" aria-hidden="true">
            <div class="modal-dialog as-modal-dialog">
                <div class="modal-content as-modal-content">
                    <div class="modal-header as-modal-header">
                        <h5 class="modal-title" id="addSummaryModalLabel"><i class="fa-solid fa-file-invoice"></i> Add Order Summary</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" id="as_temp_id" value="">

                        <table class="header-info-table mb-2">
                            <tbody>
                                <tr>
                                    <td class="label-cell" style="width:8%;">Bill No.</td>
                                    <td class="as-readonly-value" style="width:12%;" id="as_ctx_bill_no">—</td>
                                    <td class="label-cell" style="width:8%;">Client</td>
                                    <td class="as-readonly-value" style="width:20%;" id="as_ctx_client">—</td>
                                    <td class="label-cell" style="width:10%;">Bill For <span class="text-danger">*</span></td>
                                    <td>
                                        <select class="form-select form-select-sm" id="as_billing_terms_id" required>
                                            <option value="">Select Bill For</option>
                                        </select>
                                    </td>
                                </tr>
                                <tr>
                                    <td class="label-cell">Bill Date</td>
                                    <td class="as-readonly-value" id="as_ctx_bill_date">—</td>
                                    <td class="label-cell">Site</td>
                                    <td class="as-readonly-value" id="as_ctx_site">—</td>
                                    <td class="label-cell">Challan No. <span class="text-danger">*</span></td>
                                    <td>
                                        <select class="form-select form-select-sm" id="as_challan_id" required disabled>
                                            <option value="">Select Bill For first</option>
                                        </select>
                                    </td>
                                </tr>
                                <tr>
                                    <td class="label-cell"></td>
                                    <td class="as-readonly-value"></td>
                                    <td class="label-cell">Work Order</td>
                                    <td class="as-readonly-value" id="as_ctx_work_order">—</td>
                                    <td class="label-cell"></td>
                                    <td></td>
                                </tr>
                            </tbody>
                        </table>

                        <h5 class="as-section-title">Work Order Details</h5>
                        <div class="table-container">
                            <table id="asDetailsTable">
                                <colgroup><col style="width:2%"><col style="width:6%"><col style="width:7%"><col style="width:2%"><col style="width:7%"><col style="width:10%"><col style="width:21%"><col style="width:6%"><col style="width:6%"><col style="width:8%"><col style="width:8%"><col style="width:7%"><col style="width:10%"></colgroup>
                                <thead>
                                    <tr>
                                        <th rowspan="2" style="width:1% !important;">#</th>
                                        <th rowspan="2" style="width:6% !important;">W. NO</th>
                                        <th rowspan="2" style="width:7% !important;">WIDTH <span style="text-transform:none;">(mm)</span></th>
                                        <th rowspan="2" style="width:1% !important;">X</th>
                                        <th rowspan="2" style="width:7% !important;">HEIGHT <span style="text-transform:none;">(mm)</span></th>
                                        <th rowspan="2" style="width:10% !important;">LOCATION</th>
                                        <th rowspan="2" style="width:23% !important;">DESCRIPTION</th>
                                        <th colspan="4">QUANTITY (NOS.)</th>
                                        <th class="as-col-num" rowspan="2" style="width:7% !important;">RATE (Rs.)</th>
                                        <th class="as-col-num" rowspan="2" style="width:10% !important;">TOTAL (Rs.)</th>
                                    </tr>
                                    <tr>
                                        <th class="as-col-num" style="width:6% !important;">ORDERED</th>
                                        <th class="as-col-num" style="width:6% !important;">PREVIOUS</th>
                                        <th class="as-col-num" style="width:6% !important;">THIS BILL</th>
                                        <th class="as-col-num" style="width:10% !important;">TOTAL</th>
                                    </tr>
                                </thead>
                                <tbody id="as_dynamicRows"></tbody>
                                <tfoot>
                                    <tr class="grand-total">
                                        <th colspan="7" style="text-align:end !important;">Total</th>
                                        <th class="footer-value-cell"><input type="text" id="as_total_ordered" readonly></th>
                                        <th class="footer-value-cell"><input type="text" id="as_total_previous" readonly></th>
                                        <th class="footer-value-cell"><input type="text" id="as_total_this_bill" readonly></th>
                                        <th class="footer-value-cell"><input type="text" id="as_total_qty_all" readonly></th>
                                        <th class="footer-value-cell"></th>
                                        <th class="footer-value-cell"><input type="text" id="as_total_amount_all" readonly></th>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>

                        <table class="header-info-table mt-3">
                            <tbody>
                                <tr class="grand-total as-billing-summary-row">
                                    <td class="label-cell" style="width:12%;">Billing Description</td>
                                    <td class="as-readonly-value" id="as_billing_term_desc">N/A</td>
                                    <td class="label-cell" style="width:12%;">% of W.O. Value</td>
                                    <td class="as-readonly-value text-end" style="width:10%;" id="as_wo_value_percentage">0.00</td>
                                    <td class="label-cell" style="width:12%;">Bill For Value (Rs.)</td>
                                    <td class="as-readonly-value text-end" style="width:10%;" id="as_bill_for_parcentage_value">0</td>
                                </tr>
                                <tr>
                                    <td class="label-cell">Narration</td>
                                    <td colspan="5"><textarea class="form-control form-control-sm" id="as_narration" maxlength="120" rows="1"></textarea></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-danger action-btn js-hidden" id="as_remove_btn"><i class="fa-regular fa-trash-can"></i> Remove from Bill</button>
                        <button type="button" class="btn btn-secondary action-btn" data-bs-dismiss="modal">Close</button>
                        <button type="button" class="btn btn-success action-btn" id="as_save_btn"><i class="fa-solid fa-floppy-disk"></i> Add to Bill</button>
                    </div>
                </div>
            </div>
        </div>

        <?php include "./includes/footer.php"; ?>
    </div>

    <?php include "./plugins/footer_links.php"; ?>
    <script src="includes/form_invalid_fields.js"></script>
    <script src="./includes/bill_advance_select.js"></script>
    <script>
        $(document).ready(function() {
            setTimeout(function() {
                $('.alert').alert('close');
            }, 5000);

            // ---------- Focus / full-screen mode (hides sidebar) ----------

            function toggleSubmitButton() {
                var hasDescription = $('.dynamic-row').length > 0 && $('.description').filter(function() {
                    return $(this).val().trim() !== '';
                }).length > 0;
                $('#submit_btn').prop('disabled', !hasDescription);
            }

            var isEditMode = <?php echo $bill_entry_id ? 'true' : 'false'; ?>;

            // New-bill mode only: stage a header field into the session draft as it changes,
            // so the draft (and the work-order scope the Add Order Summary modal reads from)
            // survives a page refresh. Editing an existing bill writes directly on Submit, unchanged.
            function syncDraftHeader(field, value) {
                if (isEditMode) return;
                $.post('sync_bill_draft_header.php', { field: field, value: value });
            }

            $('#bill_no').on('input', function() { syncDraftHeader('bill_no', $(this).val()); });
            // Advance description (edit mode): pick a Billing Advance Master wording or type your own.
            initAdvanceSelect($('select#advance_description'));
            $('#bill_date').on('change', function() {
                var v = $(this).val(), mn = $(this).attr('min') || '', mx = $(this).attr('max') || '';
                if (v && ((mn && v < mn) || (mx && v > mx))) {
                    var dm = function (d) { return d.split('-').reverse().join('/'); };
                    Swal.fire({ icon: 'warning', title: 'Invalid bill date', text: mn && mx ? 'The bill date must be between ' + dm(mn) + ' and ' + dm(mx) + '.' : (mn ? 'The bill date cannot be earlier than ' + dm(mn) + '.' : 'The bill date cannot be later than ' + dm(mx) + '.') });
                    $(this).val(mx && v > mx ? mx : mn);
                }
                syncDraftHeader('bill_date', $(this).val());
            });
            $('#note_line_1, #note_line_2, #note_line_3').on('input', function() {
                syncDraftHeader(this.id, $(this).val());
            });

            $('#client_id').change(function() {
                var client_id = $(this).val();
                syncDraftHeader('client_id', client_id);
                $.ajax({
                    url: 'get_sites.php',
                    type: 'POST',
                    data: { client_id: client_id },
                    dataType: 'json',
                    success: function(data) {
                        $('#site_id').html('<option value="">Select Site</option>');
                        $.each(data, function(index, site) {
                            $('#site_id').append('<option value="' + site.site_id + '">' + site.site_name + '</option>');
                        });
                        $('#work_order_id').html('<option value="">Select Work Order</option>');
                        $('#work_order_date').val('');
                        toggleSubmitButton();
                    },
                    error: function(xhr, status, error) {
                        Swal.fire({ icon: 'error', title: 'Failed to load sites', text: 'Please try again.' });
                    }
                });
            });

            $('#site_id').change(function() {
                var site_id = $(this).val();
                var client_id = $('#client_id').val();
                syncDraftHeader('site_id', site_id);
                $.ajax({
                    url: 'get_work_orders.php',
                    type: 'POST',
                    data: { site_id: site_id, client_id: client_id },
                    dataType: 'json',
                    success: function(data) {
                        $('#work_order_id').html('<option value="">Select Work Order</option>');
                        $('#work_order_date').val('');
                        $.each(data, function(index, work_order) {
                            $('#work_order_id').append('<option value="' + work_order.work_order_id + '" data-date="' + work_order.work_order_date + '">' + work_order.work_order_no + '</option>');
                        });
                        toggleSubmitButton();
                    },
                    error: function(xhr, status, error) {
                        Swal.fire({ icon: 'error', title: 'Failed to load work orders', text: 'Please try again.' });
                    }
                });
            });

            $('#work_order_id').change(function() {
                var selectedDate = $(this).find('option:selected').data('date') || '';
                $('#work_order_date').val(selectedDate ? selectedDate.split('-').reverse().join('/') : '');
                var work_order_id = $(this).val();

                // work_order_id is what actually creates the session draft (see
                // sync_bill_draft_header.php) — wait for it to land before staging anything
                // else, otherwise a parallel request can arrive first and silently no-op
                // against a draft that doesn't exist yet.
                if (!isEditMode && work_order_id) {
                    $.post('sync_bill_draft_header.php', { field: 'work_order_id', value: work_order_id }, function() {
                        // Stage the already-generated Bill No and any other header fields
                        // filled in before this point — otherwise a reload before typing
                        // into those fields would lose them.
                        syncDraftHeader('bill_no', $('#bill_no').val());
                        syncDraftHeader('bill_date', $('#bill_date').val());
                        syncDraftHeader('client_id', $('#client_id').val());
                        syncDraftHeader('site_id', $('#site_id').val());
                    });
                } else {
                    syncDraftHeader('work_order_id', work_order_id);
                }

                $.ajax({
                    url: 'get_work_orders.php',
                    type: 'GET',
                    data: { work_order_id: work_order_id },
                    dataType: 'json',
                    success: function(data) {
                        $('#bill_header_id1').val(data.bill_header || '');
                        $('#bill_header_id').val(data.bill_header_id || '');
                        syncDraftHeader('bill_header_id', data.bill_header_id || '');
                        $('#add-summary-btn').prop('disabled', !work_order_id);
                        $('#add-charges-btn').prop('disabled', !work_order_id);
                        toggleSubmitButton();
                    },
                    error: function(xhr, status, error) {
                        console.log('AJAX Error:', xhr.status, status, error, xhr.responseText);
                        Swal.fire({ icon: 'error', title: 'Failed to load', text: 'Please try again.' });
                    }
                });
            });

            // VALUE (Rs.) column shows whole rupees; the exact amount stays in the hidden .value field.
            // Indian comma grouping (12,34,567), display only; the exact figure stays in the hidden field.
            function inrFmt2(v) { return (parseFloat(v) || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
            function inrFmt(v) { var r = Math.round(Math.abs(v)); return (v < 0 && r > 0 ? -r : r).toLocaleString('en-IN'); }

            function syncTotalDisplays() {
                ['taxable_value_for_gst', 'cgst_value', 'sgst_value', 'igst_value', 'this_bill_value'].forEach(function(id) {
                    var v = parseFloat($('#' + id).val()) || 0;
                    $('#' + id + '_show').val(inrFmt(v));
                });
            }

            function syncValueDisplays() {
                $('.dynamic-row').each(function() {
                    var v = parseFloat($(this).find('input.value').val()) || 0;
                    $(this).find('input.value-show').val(inrFmt(v));
                });
            }

            function updateTotals() {
                syncValueDisplays();
                var taxable_value = 0;
                $('.dynamic-row').each(function() {
                    var value = parseFloat($(this).find('.value').val()) || 0;
                    taxable_value += value;
                });
                $('#taxable_value_for_gst').val(taxable_value.toFixed(2));

                // GST split by the client's state code: 19 => CGST + SGST, any other state => IGST.
                var stateCodes = <?php echo json_encode($bill_client_state_codes); ?>;
                var sel_state = String(stateCodes[$('#client_id').val()] || '').trim();
                var isIntra = (sel_state === '' || sel_state === '19');
                var cgst = isIntra ? (<?php echo json_encode($cgst); ?> || 0) : 0;
                var sgst = isIntra ? (<?php echo json_encode($sgst); ?> || 0) : 0;
                var igst = isIntra ? 0 : (<?php echo json_encode($igst_rate); ?> || 0);
                $('#cgst_row, #sgst_row').toggle(isIntra && <?php echo ($cgst !== null) ? 'true' : 'false'; ?>);
                $('#igst_row').toggle(!isIntra);

                var cgst_value = taxable_value * (cgst / 100);
                var sgst_value = taxable_value * (sgst / 100);
                var igst_value = taxable_value * (igst / 100);

                $('#cgst_value').val(cgst_value.toFixed(2));
                $('#sgst_value').val(sgst_value.toFixed(2));
                $('#igst_value').val(igst_value.toFixed(2));

                var this_bill_value = taxable_value + cgst_value + sgst_value + igst_value;
                $('#this_bill_value').val(this_bill_value.toFixed(2));
                syncTotalDisplays();

                toggleSubmitButton();
            }

            $(document).on('change', '#client_id', function() { updateTotals(); });
            // View mode (page's own $edit_mode PHP flag, i.e. ?edit=true -- NOT the JS
            // isEditMode var above, which means something different: "existing bill, not a
            // new-bill session draft" and is always true on this page): lock the summary
            // modal's editable fields down to readonly and hide the Save button, since
            // there's nothing to change or submit -- fields stay visible, just not editable,
            // mirroring the rest of the page's view-vs-edit convention.
            var isPageEditMode = <?php echo $edit_mode ? 'true' : 'false'; ?>;
            var summaryBillId = <?php echo (int)$bill_entry_id; ?>;
            var summarySheetId = 0;

            function asApplySummaryModalMode() {
                $('#modal_narration').prop('readonly', !isPageEditMode);
                // THIS BILL is never typed: it is worked out from the chosen challans.
                $('#modal_details_table .this-challan').prop('readonly', true).attr('tabindex', '-1');
                $('#save_summary_btn, #remove_summary_btn').toggleClass('js-hidden', !isPageEditMode);
                $('#cancel_summary_btn span').text(isPageEditMode ? 'Cancel' : 'Close');
                $('#modal_billing_term, #modal_challan_no').toggleClass('d-none', isPageEditMode);
                $('#modal_billing_terms_id, #modal_challan_list').toggleClass('d-none', !isPageEditMode);
            }

            // What the sheet looked like when the modal opened; Save is only possible once something differs.
            var summaryInitial = null;
            var summaryForceClose = false;

            function summaryIsDirty() {
                if (!summaryInitial) return false;
                return String($('#modal_billing_terms_id').val() || '') !== summaryInitial.term
                    || JSON.stringify(summarySelectedChallans().map(String).sort()) !== JSON.stringify(summaryInitial.ids)
                    || String($('#modal_narration').val() || '') !== summaryInitial.narration;
            }

            function summaryRefreshSave() {
                var hasMsg = !$('#modal_sheet_msg').hasClass('d-none');
                $('#save_summary_btn').prop('disabled', hasMsg || !summaryIsDirty());
            }

            function summaryShowMessage(msg) {
                $('#modal_sheet_msg').text(msg || '').toggleClass('d-none', !msg);
                summaryRefreshSave();
            }

            $(document).on('input', '#modal_narration', summaryRefreshSave);

            // Cancel / X / backdrop / Esc: ask first when there are unsaved changes.
            $('#summaryModal').on('hide.bs.modal', function(e) {
                if (!isPageEditMode || summaryForceClose || !summaryIsDirty()) return;
                e.preventDefault();
                Swal.fire({
                    title: 'Discard changes?',
                    text: 'This summary sheet has changes that are not saved.',
                    icon: 'warning',
                    showCancelButton: true,
                    reverseButtons: true,
                    confirmButtonText: 'Yes, discard',
                    confirmButtonColor: '#dc3545',
                    cancelButtonText: 'Keep editing'
                }).then(function(result) {
                    if (result.isConfirmed) {
                        summaryForceClose = true;
                        $('#summaryModal').modal('hide');
                    }
                });
            });

            // Remove: takes this whole sheet off the saved bill.
            $(document).on('click', '#remove_summary_btn', function() {
                var sheetId = summarySheetId;
                var label = $('#modal_billing_term_desc').text().trim();
                Swal.fire({
                    title: 'Remove this summary sheet?',
                    html: '<b>' + $('<div>').text(label).html() + '</b><br>It will be removed from this bill and Previous will be recalculated on the work order\'s bills.',
                    icon: 'warning',
                    showCancelButton: true,
                    reverseButtons: true,
                    confirmButtonText: 'Yes, remove',
                    confirmButtonColor: '#dc3545',
                    cancelButtonText: 'Cancel'
                }).then(function(result) {
                    if (!result.isConfirmed) return;
                    $.ajax({
                        url: 'remove_summary_sheet.php',
                        type: 'POST',
                        data: JSON.stringify({ bill_summary_id: sheetId }),
                        contentType: 'application/json',
                        dataType: 'json',
                        success: function(response) {
                            if (!response.success) {
                                Swal.fire({ icon: 'error', title: 'Could not remove the sheet', text: response.message });
                                return;
                            }
                            summaryForceClose = true;
                            $('#summaryModal').modal('hide');
                            $('.dynamic-row[data-bill-summary-id="' + sheetId + '"]').remove();
                            $('#dynamicRows .dynamic-row').each(function(i) { $(this).find('.row-number').text(i + 1); });
                            updateTotals();
                            Swal.fire({ icon: 'success', title: 'Summary sheet removed', timer: 1500, showConfirmButton: false });
                        },
                        error: function(xhr, status, error) {
                            console.log('AJAX Error:', xhr.status, status, error, xhr.responseText);
                            Swal.fire({ icon: 'error', title: 'Could not remove the sheet', text: 'Please try again.' });
                        }
                    });
                });
            });

            // quantities, rates and amounts all show with 2 decimals (0.00)
            function sq(n) { return (parseFloat(n) || 0).toFixed(2); }
            function sm(n) { return (parseFloat(n) || 0).toFixed(2); }

            function summaryRenderRows(details) {
                $('#modal_details_table').empty();
                details.forEach(function(detail, index) {
                    $('#modal_details_table').append(`
                        <tr data-bill-summary-details-id="${detail.bill_summary_details_id || ''}">
                            <td class="text-center">${index + 1}</td>
                            <td>${detail.window_no || ''}</td>
                            <td class="text-center">${detail.width || ''}</td>
                            <td class="text-center">X</td>
                            <td class="text-center">${detail.height || ''}</td>
                            <td>${detail.location || ''}</td>
                            <td>${detail.description || ''}</td>
                            <td class="as-order-qty">${sq(detail.order_qty)}</td>
                            <td class="as-previous-qty">${sq(detail.previous_qty)}</td>
                            <td><input type="text" class="this-challan" value="${sq(detail.this_bill_qty)}" readonly tabindex="-1" data-rate="${detail.rate || 0}"></td>
                            <td class="as-total-qty">${sq(detail.total_qty)}</td>
                            <td class="as-rate">${sm(detail.rate)}</td>
                            <td class="as-total-amount">${inrFmt2(detail.total_amount)}</td>
                        </tr>`);
                });
            }

            function summarySetTotals(s) {
                $('#modal_total_ordered').val(sq(s.total_ordered));
                $('#modal_total_previous').val(sq(s.total_previous));
                $('#modal_total_this_bill').val(sq(s.total_this_bill));
                $('#modal_total_qty_all').val(sq(s.total_qty_all));
                $('#modal_total_amount_all').val(inrFmt(s.total_amount_all));
                $('#modal_wo_value_percentage').text(sm(s.wo_value_percentage));
                $('#modal_bill_for_parcentage_value').text(inrFmt(s.bill_for_parcentage_value));
            }

            function summarySelectedChallans() {
                return $('#modal_challan_list input:checked').map(function() { return this.value; }).get();
            }

            // Edit mode: what the sheet would look like with the chosen Bill For / challans (nothing is saved).
            function summaryPreview() {
                var ids = summarySelectedChallans(), term = $('#modal_billing_terms_id').val();
                if (!term || !ids.length) {
                    summaryShowMessage('Select a Bill For and at least one challan.');
                    return;
                }
                $.getJSON('get_bill_sheet_preview.php', {
                    bill_entry_id: summaryBillId, bill_summary_id: summarySheetId, billing_terms_id: term, challan_id: ids
                }).done(function(r) {
                    if (!r.success) { summaryShowMessage(r.message || 'This combination cannot be billed.'); return; }
                    summaryShowMessage('');
                    summaryRenderRows(r.details || []);
                    summarySetTotals(r);
                    $('#modal_billing_term_desc').text(r.billing_term_description || 'N/A');
                    asApplySummaryModalMode();
                }).fail(function() { summaryShowMessage('Could not check this selection. Please try again.'); });
            }

            function summaryLoadTerms(currentTerm) {
                return $.getJSON('get_available_billing_terms_for_draft.php', {
                    work_order_id: $('#work_order_id').val(), bill_entry_id: summaryBillId, exclude_bill_summary_id: summarySheetId
                }).done(function(terms) {
                    var $sel = $('#modal_billing_terms_id').empty();
                    terms.forEach(function(t) { $sel.append($('<option>').val(t.billing_terms_id).text(t.billing_term)); });
                    $sel.val(String(currentTerm));
                });
            }

            function summaryLoadChallans(tick) {
                tick = (tick || []).map(String);
                return $.getJSON('get_available_challans_for_draft.php', {
                    work_order_id: $('#work_order_id').val(), billing_terms_id: $('#modal_billing_terms_id').val(), exclude_bill_summary_id: summarySheetId
                }).done(function(list) {
                    var $box = $('#modal_challan_list').empty();
                    if (!list.length) { $box.text('No challan available for this Bill For.'); return; }
                    list.forEach(function(c) {
                        var label = c.challan_no + ' — ' + c.challan_date_formatted + ' — ' + (c.challan_for || '');
                        var $cb = $('<input type="checkbox">').val(c.challan_id).prop('checked', tick.indexOf(String(c.challan_id)) !== -1);
                        $box.append($('<label>').append($cb).append(' ').append(document.createTextNode(label)));
                    });
                });
            }

            $(document).on('change', '#modal_billing_terms_id', function() {
                var keep = summarySelectedChallans();
                summaryLoadChallans(keep).done(summaryPreview);
            });
            $(document).on('change', '#modal_challan_list input', summaryPreview);

            // Handle description click to open modal
            $(document).on('click', '.description', function() {
                // Additional Charge / Discount lines have no sheet to open.
                if ($(this).closest('.dynamic-row').is('.additional-charge-row, .discount-row')) return;
                var row = $(this).closest('.dynamic-row');
                var tempId = row.data('temp-id');

                // New-bill / session-draft row: reopen the Add Order Summary modal, not the
                // DB-backed edit modal below (which only applies to already-submitted bills).
                if (tempId) {
                    asEditDraftRow(tempId);
                    return;
                }

                var billEntryId = row.data('bill-entry-id');
                var challanId = row.data('challan-id');
                var billingTermsId = row.data('billing-terms-id');
                var billSummaryId = row.data('bill-summary-id');

                $.ajax({
                    url: 'get_summary_details.php',
                    type: 'GET',
                    data: {
                        bill_entry_id: billEntryId,
                        bill_summary_id: billSummaryId
                    },
                    dataType: 'json',
                    success: function(response) {
                        // Populate modal with summary data
                        asFillSummaryModalContextBar();
                        $('#modal_bill_summary_id').val(billSummaryId);
                        $('#modal_bill_no').text(response.summary.bill_no || 'N/A');
                        $('#modal_challan_no').text(response.summary.challan_no || 'N/A');
                        $('#modal_billing_term').text(response.summary.billing_term_description || 'N/A');
                        $('#modal_billing_term_desc').text(response.summary.billing_term_description || 'N/A');
                        $('#modal_narration').val(response.summary.narration || '');
                        summarySetTotals(response.summary);

                        // Populate details table
                        summarySheetId = parseInt(billSummaryId, 10) || 0;
                        summaryForceClose = false;
                        summaryInitial = {
                            term: String(response.summary.billing_terms_id || ''),
                            ids: (response.summary.challan_ids || []).map(String).sort(),
                            narration: String(response.summary.narration || '')
                        };
                        summaryRenderRows(response.details || []);
                        asApplySummaryModalMode();
                        summaryShowMessage('');
                        if (isPageEditMode) {
                            // Bill For and challans can be changed; THIS BILL follows them automatically.
                            summaryLoadTerms(response.summary.billing_terms_id).done(function() {
                                summaryLoadChallans(response.summary.challan_ids || []).done(summaryPreview);
                            });
                        }
                        $('#summaryModal').modal('show');
                    },
                    error: function(xhr, status, error) {
                        console.log('AJAX Error:', xhr.status, status, error, xhr.responseText);
                        Swal.fire({ icon: 'error', title: 'Failed to load summary details', text: 'Please try again.' });
                    }
                });
            });

            // Handle save button click: Bill For, challans and narration are sent; THIS BILL is worked out on the server.
            $(document).on('click', '#save_summary_btn', function() {
                var ids = summarySelectedChallans(), term = $('#modal_billing_terms_id').val();
                if (!term || !ids.length) {
                    summaryShowMessage('Select a Bill For and at least one challan.');
                    return;
                }
                var $btn = $(this).prop('disabled', true);
                $.ajax({
                    url: 'update_summary_details.php',
                    type: 'POST',
                    data: JSON.stringify({
                        bill_summary_id: summarySheetId,
                        billing_terms_id: term,
                        challan_ids: ids,
                        narration: $('#modal_narration').val()
                    }),
                    contentType: 'application/json',
                    dataType: 'json',
                    success: function(response) {
                        $btn.prop('disabled', false);
                        if (!response.success) {
                            Swal.fire({ icon: 'error', title: 'Failed to update summary', text: response.message });
                            return;
                        }
                        summaryForceClose = true;
                        $('#summaryModal').modal('hide');
                        // Show the saved sheet (and any Frame & Shutter partner sheet that followed) in the main table.
                        var row = $('.dynamic-row[data-bill-summary-id="' + summarySheetId + '"]');
                        row.attr('data-billing-terms-id', term).data('billing-terms-id', term);
                        row.find('.description').val(response.billing_term_description);
                        row.find('.quantity').val((parseFloat(response.total_this_bill) || 0).toFixed(2));
                        row.find('.value').val(response.bill_for_parcentage_value);
                        var synced = response.synced || [];
                        synced.forEach(function(p) {
                            var prow = $('.dynamic-row[data-bill-summary-id="' + p.bill_summary_id + '"]');
                            prow.find('.quantity').val((parseFloat(p.total_this_bill) || 0).toFixed(2));
                            prow.find('.value').val(p.bill_for_parcentage_value);
                        });
                        updateTotals();
                        if (synced.length) {
                            Swal.fire({
                                icon: 'info',
                                title: 'Summary updated',
                                html: 'A Frame &amp; Shutter challan is billed with the same sets on both sheets, so the <b>' +
                                    synced.map(function(p) { return $('<div>').text(p.billing_term_description).html(); }).join(', ') +
                                    '</b> sheet was updated to match.',
                                confirmButtonText: 'OK'
                            });
                        } else {
                            Swal.fire({ icon: 'success', title: 'Summary updated', timer: 1500, showConfirmButton: false });
                        }
                    },
                    error: function(xhr, status, error) {
                        $btn.prop('disabled', false);
                        console.log('AJAX Error:', xhr.status, status, error, xhr.responseText);
                        Swal.fire({ icon: 'error', title: 'Failed to update summary', text: 'Please try again.' });
                    }
                });
            });

            // Recalculate totals in modal
            $(document).on('input', '.this-challan', function() {
                var totalThisBill = 0;
                var totalQtyAll = 0;
                var totalAmountAll = 0;

                $('#modal_details_table tr').each(function() {
                    var thisChallan = parseFloat($(this).find('.this-challan').val()) || 0;
                    var rate = parseFloat($(this).find('.this-challan').data('rate')) || 0;
                    var totalQty = thisChallan + (parseFloat($(this).find('td:eq(7)').text()) || 0);
                    var totalAmount = thisChallan * rate;

                    $(this).find('td:eq(9)').text(totalQty.toFixed(2));
                    $(this).find('td:eq(11)').text(totalAmount.toFixed(2));

                    totalThisBill += thisChallan;
                    totalQtyAll += thisChallan;
                    totalAmountAll += totalAmount;
                });

                $('#modal_total_this_bill').text(totalThisBill.toFixed(2));
                $('#modal_total_qty_all').text(totalQtyAll.toFixed(2));
                $('#modal_total_amount_all').text(inrFmt(totalAmountAll));
                $('#modal_bill_for_parcentage_value').text(inrFmt(totalAmountAll)); // Adjust based on your logic
            });

            // ---------- Add Order Summary modal (new bills only) ----------
            function asResetModal() {
                $('#as_temp_id').val('');
                $('#as_challan_id').html('<option value="">Select Bill For first</option>').prop('disabled', true);
                $('#as_billing_terms_id').val('');
                $('#as_narration').val('');
                asRenderRows([]);
                $('#as_billing_term_desc').text('N/A');
                $('#as_wo_value_percentage').text((0).toFixed(2)).data('pct', 0);
                asRecalcTotals();
                // New (not-yet-staged) row: no Remove action, "Add to Bill" is the only save path.
                $('#as_remove_btn').addClass('js-hidden');
                $('#as_save_btn').removeClass('js-hidden');
                $('#addSummaryModalLabel').text('Add Order Summary Sheet');
            }

            function asFillContextBar() {
                $('#as_ctx_bill_no').text($('#bill_no').val().trim() || '—');
                $('#as_ctx_bill_date').text($('#bill_date').val().trim() || '—');
                $('#as_ctx_client').text($('#client_id option:selected').text().trim() || '—');
                $('#as_ctx_site').text($('#site_id option:selected').text().trim() || '—');
                $('#as_ctx_work_order').text($('#work_order_id option:selected').text().trim() || '—');
            }

            // Same context fields, for the #summaryModal (Bill Summary Details) copy of this table.
            function asFillSummaryModalContextBar() {
                $('#modal_ctx_bill_date').text($('#bill_date').val().trim() || '—');
                $('#modal_ctx_client').text($('#client_id option:selected').text().trim() || '—');
                $('#modal_ctx_site').text($('#site_id option:selected').text().trim() || '—');
                $('#modal_ctx_work_order').text($('#work_order_id option:selected').text().trim() || '—');
            }

            // Challan No. options depend on which Bill For (billing term) is selected, since
            // each billing term is only for a specific challan_for_id (materials/glass scope).
            function asLoadChallanOptions() {
                var work_order_id = $('#work_order_id').val();
                var billing_terms_id = $('#as_billing_terms_id').val();
                var $sel = $('#as_challan_id');

                if (!billing_terms_id) {
                    $sel.html('<option value="">Select Bill For first</option>').prop('disabled', true);
                    return $.Deferred().resolve().promise();
                }

                var current = $sel.val();
                return $.ajax({
                    url: 'get_available_challans_for_draft.php',
                    type: 'GET',
                    data: { work_order_id: work_order_id, billing_terms_id: billing_terms_id, exclude_temp_id: $('#as_temp_id').val() },
                    dataType: 'json',
                    success: function(data) {
                        $sel.prop('disabled', false).html('<option value="">Select Challan No</option>');
                        $.each(data, function(i, c) {
                            var label = c.challan_no + ' — ' + c.challan_date_formatted + ' — ' + (c.challan_for || 'N/A');
                            $sel.append('<option value="' + c.challan_id + '">' + label + '</option>');
                        });
                        if (current) $sel.val(current);
                    }
                });
            }

            function asLoadBillingTermOptions() {
                var work_order_id = $('#work_order_id').val();
                return $.ajax({
                    url: 'get_available_billing_terms_for_draft.php',
                    type: 'GET',
                    data: { work_order_id: work_order_id, exclude_temp_id: $('#as_temp_id').val(), bill_entry_id: <?php echo (int)$bill_entry_id; ?> },
                    dataType: 'json',
                    success: function(data) {
                        var $sel = $('#as_billing_terms_id');
                        var current = $sel.val();
                        $sel.html('<option value="">' + (data.length ? 'Select Bill For' : 'No Bill For available') + '</option>');
                        $.each(data, function(i, t) {
                            $sel.append('<option value="' + t.billing_terms_id + '">' + t.billing_term + '</option>');
                        });
                        if (current) $sel.val(current);
                    }
                });
            }

            // The lines of the sheet, exactly as the server builds them for the ticked challans
            // (get_challan_window_qty_for_draft.php): one line per work-order row the challans used, so a window that
            // was edited after dispatch shows the row each challan was raised on. Nothing is typed here -- THIS BILL
            // is worked out on the server.
            function asEsc(s) { return $('<div>').text(s == null ? '' : String(s)).html(); }

            function asRenderRows(details, message) {
                var $body = $('#as_dynamicRows').empty();
                if (!details || !details.length) {
                    $body.append('<tr class="as-empty-row"><td colspan="13" class="text-center text-muted">' + asEsc(message || 'Select Bill For and Challan No(s) to see the work order lines to be billed.') + '</td></tr>');
                    asRecalcTotals();
                    return;
                }
                $.each(details, function(i, d) {
                    var orderQty = parseFloat(d.order_qty) || 0;
                    var previousQty = parseFloat(d.previous_qty) || 0;
                    var thisBill = parseFloat(d.this_bill_qty) || 0;
                    var rate = parseFloat(d.rate) || 0;
                    $body.append(
                        '<tr data-wod-id="' + parseInt(d.work_order_detail_id, 10) + '" data-count-ordered="' + (String(d.count_ordered) === '0' ? 0 : 1) + '">' +
                        '<td class="text-center">' + (i + 1) + '</td>' +
                        '<td>' + asEsc(d.window_no || '') + '</td>' +
                        '<td class="text-center">' + asEsc(d.width || '') + '</td>' +
                        '<td class="text-center">X</td>' +
                        '<td class="text-center">' + asEsc(d.height || '') + '</td>' +
                        '<td>' + asEsc(d.location || '') + '</td>' +
                        '<td>' + asEsc(d.description || '') + '</td>' +
                        '<td class="as-order-qty">' + orderQty.toFixed(2) + '</td>' +
                        '<td class="as-previous-qty">' + previousQty.toFixed(2) + '</td>' +
                        '<td><input type="text" class="as-this-challan" value="' + thisBill.toFixed(2) + '" readonly tabindex="-1" data-rate="' + rate + '"></td>' +
                        '<td class="as-total-qty">0.00</td>' +
                        '<td class="as-rate">' + rate.toFixed(2) + '</td>' +
                        '<td class="as-total-amount">0.00</td>' +
                        '</tr>'
                    );
                });
                asRecalcTotals();
            }

            function asRecalcTotals() {
                var totalOrdered = 0, totalPrevious = 0, totalThisBill = 0, totalQtyAll = 0, totalAmountAll = 0;
                $('#as_dynamicRows tr[data-wod-id]').each(function() {
                    var orderQty = parseFloat($(this).find('.as-order-qty').text()) || 0;
                    var previousQty = parseFloat($(this).find('.as-previous-qty').text()) || 0;
                    var thisChallan = parseFloat($(this).find('.as-this-challan').val()) || 0;
                    var rate = parseFloat($(this).find('.as-this-challan').data('rate')) || 0;
                    var totalQty = previousQty + thisChallan;
                    var totalAmount = thisChallan * rate;

                    $(this).find('.as-total-qty').text(totalQty.toFixed(2));
                    $(this).find('.as-total-amount').text(inrFmt2(totalAmount));

                    // A window counts once in Ordered, even when the sheet holds two versions of it.
                    if ($(this).attr('data-count-ordered') !== '0') totalOrdered += orderQty;
                    totalPrevious += previousQty;
                    totalThisBill += thisChallan;
                    totalQtyAll += totalQty;
                    totalAmountAll += totalAmount;
                });

                $('#as_total_ordered').val(totalOrdered.toFixed(2));
                $('#as_total_previous').val(totalPrevious.toFixed(2));
                $('#as_total_this_bill').val(totalThisBill.toFixed(2));
                $('#as_total_qty_all').val(totalQtyAll.toFixed(2));
                $('#as_total_amount_all').val(inrFmt(totalAmountAll));

                var woPct = parseFloat($('#as_wo_value_percentage').data('pct')) || 0;
                $('#as_bill_for_parcentage_value').text(inrFmt(totalAmountAll * woPct / 100));
            }

            $('#as_billing_terms_id').change(function() {
                var billing_terms_id = $(this).val();
                var work_order_id = $('#work_order_id').val();

                // Challan No. is scoped to the chosen billing term's challan_for_id, so it
                // always reloads (and resets) when Bill For changes.
                $('#as_challan_id').val('');
                asRenderRows([]);
                asLoadChallanOptions();

                if (!billing_terms_id) {
                    $('#as_billing_term_desc').text('N/A');
                    $('#as_wo_value_percentage').text((0).toFixed(2)).data('pct', 0);
                    asRecalcTotals();
                    return;
                }
                $.ajax({
                    url: 'get_billing_term.php',
                    type: 'GET',
                    data: { billing_terms_id: billing_terms_id, workorder_id: work_order_id },
                    success: function(response) {
                        var pct = parseFloat(response.wo_value_percentage) || 0;
                        $('#as_billing_term_desc').text(response.billing_term_description || '');
                        $('#as_wo_value_percentage').text(pct.toFixed(2)).data('pct', pct);
                        asRecalcTotals();
                    }
                });
            });

            // The chosen challan decides the lines: the server builds the sheet it would make under the chosen Bill For
            // (get_challan_window_qty_for_draft.php), with the work-order rows that challan used. The grid stays empty
            // until a challan is chosen.
            var asPreviewSeq = 0;
            function asLoadSheetPreview() {
                var work_order_id = $('#work_order_id').val();
                var billing_terms_id = $('#as_billing_terms_id').val();
                var challan_id = $('#as_challan_id').val();
                var seq = ++asPreviewSeq;

                if (!challan_id || !billing_terms_id) {
                    asRenderRows([]);
                    return $.Deferred().resolve().promise();
                }
                return $.ajax({
                    url: 'get_challan_window_qty_for_draft.php',
                    type: 'GET',
                    data: { work_order_id: work_order_id, billing_terms_id: billing_terms_id, challan_id: [challan_id], exclude_temp_id: $('#as_temp_id').val(), bill_entry_id: <?php echo (int)$bill_entry_id; ?> },
                    dataType: 'json',
                    success: function(response) {
                        if (seq !== asPreviewSeq) return; // a newer choice already replaced this answer
                        if (!response.success) {
                            asRenderRows([], response.message);
                            return;
                        }
                        var pct = parseFloat(response.pct) || 0;
                        $('#as_wo_value_percentage').text(pct.toFixed(2)).data('pct', pct);
                        asRenderRows(response.summary ? response.summary.details : [], response.summary_message);
                    }
                });
            }

            $('#as_challan_id').change(function() { asLoadSheetPreview(); });

            $('#add-summary-btn').on('click', function() {
                var work_order_id = $('#work_order_id').val();
                if (!work_order_id) {
                    Swal.fire({ icon: 'warning', title: 'Work Order required', text: 'Select a Work Order first.' });
                    return;
                }
                asResetModal();
                asFillContextBar();
                asLoadBillingTermOptions();
                $('#addSummaryModal').modal('show');
            });

            // ---------- Add Charges / Discount picker ----------
            // Same mechanism as wo_bill_entry.php's own picker: lists this work order's
            // not-yet-billed Additional Charge / Discount rows, stages a pick into the session
            // draft, then reloads -- the draft-flush block at the top of this file (PHP) commits
            // it into bill_entry_details and marks the source work_order_details row billed.
            $('#add-charges-btn').on('click', function() {
                var work_order_id = $('#work_order_id').val();
                if (!work_order_id) {
                    Swal.fire({ icon: 'warning', title: 'Work Order required', text: 'Select a Work Order first.' });
                    return;
                }
                loadChargesPicker(work_order_id);
                $('#addChargesModal').modal('show');
            });

            function loadChargesPicker(work_order_id) {
                $('#chargesPickerRows').html('<tr><td colspan="4" class="text-center text-muted">Loading...</td></tr>');
                $.ajax({
                    url: 'get_wo_charges_for_bill.php',
                    type: 'GET',
                    data: { work_order_id: work_order_id },
                    dataType: 'json',
                    success: function(rows) {
                        if (!rows || rows.length === 0) {
                            $('#chargesPickerRows').html('<tr><td colspan="4" class="text-center text-muted">No unbilled Additional Charge / Discount rows on this work order.</td></tr>');
                            return;
                        }
                        var html = '';
                        rows.forEach(function(row) {
                            var isDiscount = row.row_type === 'DISCOUNT';
                            var typeLabel = isDiscount
                                ? '<span class="badge bg-danger">DISCOUNT</span>'
                                : '<span class="badge" style="background-color:#6f42c1;">CHARGE</span>';
                            html += '<tr>' +
                                '<td>' + typeLabel + '</td>' +
                                '<td>' + $('<div>').text(row.description).html() + '</td>' +
                                '<td class="text-end">' + parseFloat(row.amount).toFixed(2) + '</td>' +
                                '<td class="text-center"><button type="button" class="btn btn-sm btn-success add-charge-row-btn" data-wod-id="' + row.work_order_detail_id + '">Add</button></td>' +
                                '</tr>';
                        });
                        $('#chargesPickerRows').html(html);
                    },
                    error: function() {
                        $('#chargesPickerRows').html('<tr><td colspan="4" class="text-center text-danger">Failed to load. Please try again.</td></tr>');
                    }
                });
            }

            $(document).on('click', '.add-charge-row-btn', function() {
                var $btn = $(this).prop('disabled', true);
                var work_order_id = $('#work_order_id').val();
                var work_order_detail_id = $(this).data('wod-id');
                $.ajax({
                    url: 'add_charge_to_draft.php',
                    type: 'POST',
                    data: { work_order_id: work_order_id, work_order_detail_id: work_order_detail_id, bill_entry_id: <?php echo (int)$bill_entry_id; ?> },
                    dataType: 'json',
                    success: function(response) {
                        if (!response.success) {
                            $btn.prop('disabled', false);
                            Swal.fire({ icon: 'error', title: 'Failed to add', text: response.message || 'Please try again.' });
                            return;
                        }
                        $('#addChargesModal').modal('hide');
                        location.reload();
                    },
                    error: function() {
                        $btn.prop('disabled', false);
                        Swal.fire({ icon: 'error', title: 'Failed to add', text: 'Please try again.' });
                    }
                });
            });

            // Edit an already-staged draft row: reopen the modal pre-filled.
            function asEditDraftRow(tempId) {
                $.ajax({
                    url: 'get_draft_summary.php',
                    type: 'GET',
                    data: { temp_id: tempId },
                    dataType: 'json',
                    success: function(response) {
                        if (!response.success) {
                            Swal.fire({ icon: 'error', title: 'Failed to load', text: response.message || 'Failed to load this summary row.' });
                            return;
                        }
                        var summary = response.summary;

                        asResetModal();
                        $('#as_temp_id').val(tempId);
                        $('#as_narration').val(summary.narration || '');
                        asFillContextBar();

                        // Already staged in the draft: only Remove is offered here, not
                        // re-adding/updating in place.
                        $('#as_save_btn').addClass('js-hidden');
                        $('#as_remove_btn').removeClass('js-hidden');
                        $('#addSummaryModalLabel').text('Edit Order Summary Sheet');

                        // Load Bill For options (with this row excluded from the "already used"
                        // filter so its own term still appears), select it directly (no .change()
                        // trigger, so the handler's own AJAX calls don't race these), then load
                        // the matching Challan No. options for that term ourselves.
                        var pct = parseFloat(summary.wo_value_percentage) || 0;
                        $('#as_billing_term_desc').text(summary.billing_term_description || '');
                        $('#as_wo_value_percentage').text(pct.toFixed(2)).data('pct', pct);
                        // Show the staged lines exactly as staged.
                        asRenderRows(summary.details || []);
                        asLoadBillingTermOptions().done(function() {
                            $('#as_billing_terms_id').val(summary.billing_terms_id);
                            asLoadChallanOptions().done(function() {
                                $('#as_challan_id').val((summary.challan_ids || [])[0] || '');
                            });
                        });

                        $('#addSummaryModal').modal('show');
                    },
                    error: function() {
                        Swal.fire({ icon: 'error', title: 'Failed to load', text: 'Failed to load this summary row. Please try again.' });
                    }
                });
            }

            $('#as_remove_btn').on('click', function() {
                var tempId = $('#as_temp_id').val();
                var $btn = $(this);
                Swal.fire({
                    title: 'Remove this summary row?',
                    text: 'It will be removed from the bill.',
                    icon: 'warning',
                    showCancelButton: true,
                    reverseButtons: true,
                    confirmButtonText: 'Yes, remove',
                    confirmButtonColor: "#dc3545",
                    cancelButtonText: 'Cancel'
                }).then((result) => {
                    if (!result.isConfirmed) return;

                    $btn.prop('disabled', true);
                    $.ajax({
                        url: 'remove_summary_from_draft.php',
                        type: 'POST',
                        data: { temp_id: tempId },
                        dataType: 'json',
                        success: function(response) {
                            $btn.prop('disabled', false);
                            if (!response.success) {
                                Swal.fire({ icon: 'error', title: 'Failed to remove', text: response.message || 'Row not found in draft.' });
                                return;
                            }
                            $('#addSummaryModal').modal('hide');
                            location.reload();
                        },
                        error: function() {
                            $btn.prop('disabled', false);
                            Swal.fire({ icon: 'error', title: 'Failed to remove', text: 'Please try again.' });
                        }
                    });
                });
            });

            $('#as_save_btn').prop('disabled', false).on('click', function() {
                var $btn = $(this).prop('disabled', true);
                var work_order_id = $('#work_order_id').val();
                var challan_id = $('#as_challan_id').val();
                var billing_terms_id = $('#as_billing_terms_id').val();
                var temp_id = $('#as_temp_id').val();

                if (!challan_id || !billing_terms_id) {
                    Swal.fire({ icon: 'warning', title: 'Missing information', text: 'Challan No. and Bill For are required.' });
                    $btn.prop('disabled', false);
                    return;
                }

                $.ajax({
                    url: 'add_summary_to_draft.php',
                    type: 'POST',
                    data: {
                        work_order_id: work_order_id,
                        challan_id: challan_id,
                        billing_terms_id: billing_terms_id,
                        narration: $('#as_narration').val(),
                        bill_entry_id: <?php echo (int)$bill_entry_id; ?>,
                        temp_id: temp_id
                    },
                    dataType: 'json',
                    success: function(response) {
                        $btn.prop('disabled', false);
                        if (!response.success) {
                            Swal.fire({ icon: 'error', title: 'Failed to add summary', text: response.message || 'Failed to add summary.' });
                            return;
                        }
                        $('#addSummaryModal').modal('hide');
                        location.reload();
                    },
                    error: function() {
                        $btn.prop('disabled', false);
                        Swal.fire({ icon: 'error', title: 'Failed to add summary', text: 'Please try again.' });
                    }
                });
            });

            // Submit is type="button" on purpose: run native validity checks, confirm via
            // SweetAlert (matches challan_entry_for_materials.php's convention), then submit
            // the form with the "submit" flag PHP checks for.
            // Pre-submit check: run the bill rules first (e.g. a Frame & Shutter challan on the Frames
            // sheet must also be on the Shutters sheet) and explain a block in a popup, before the
            // normal confirm dialog (billConfirmAndSubmit) below.
            $('#submit_btn').on('click', function() {
                var $btn = $(this);
                var formEl = document.getElementById('bill_form');
                if (!formReportInvalid(formEl)) {
                    return;
                }
                $btn.prop('disabled', true);
                $.ajax({
                    url: 'check_bill_submit.php',
                    type: 'POST',
                    data: { work_order_id: $('#work_order_id').val(), bill_entry_id: <?php echo (int)$bill_entry_id; ?> },
                    dataType: 'json',
                    success: function(res) {
                        $btn.prop('disabled', false);
                        if (res && res.success === false) {
                            Swal.fire({ icon: 'warning', title: 'Cannot submit this bill', text: res.message || 'Please check the order summaries.', confirmButtonText: 'OK' });
                            return;
                        }
                        billConfirmAndSubmit();
                    },
                    error: function() {
                        $btn.prop('disabled', false);
                        Swal.fire({ icon: 'error', title: 'Could not check the bill', text: 'Please try again.' });
                    }
                });
            });

            // Confirm dialog, then post the form (same pattern as the challan entry pages).
            function billConfirmAndSubmit() {
                var formEl = document.getElementById('bill_form');
                if (!formReportInvalid(formEl)) {
                    return;
                }
                Swal.fire({
                    title: 'Submit this bill?',
                    text: 'Please confirm the details are correct before submitting.',
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonText: 'Yes, submit',
                    reverseButtons: true,
                    confirmButtonColor: "#357ddc",
                    cancelButtonText: 'Cancel'
                }).then((result) => {
                    if (result.isConfirmed) {
                        if (!$(formEl).find('input[name="submit"]').length) {
                            $('<input>').attr({ type: 'hidden', name: 'submit', value: '1' }).appendTo(formEl);
                        }
                        $('#submit_btn').prop('disabled', true);
                        HTMLFormElement.prototype.submit.call(formEl);
                    }
                });
            }

            // Reset: clears the whole in-progress draft (header + every staged summary row)
            // and starts a fresh bill. New bills only.
            $('#reset_draft_btn').on('click', function() {
                var $btn = $(this);
                Swal.fire({
                    title: "Reset this bill?",
                    text: "Everything entered so far (header details and every added summary row) will be cleared. This cannot be undone.",
                    icon: "warning",
                    showCancelButton: true,
                    reverseButtons: true,
                    confirmButtonText: "Yes, reset",
                    confirmButtonColor: "#dc3545",
                    cancelButtonText: "Cancel"
                }).then((result) => {
                    if (!result.isConfirmed) return;

                    $btn.prop('disabled', true);
                    $.ajax({
                        url: 'reset_bill_draft.php',
                        type: 'POST',
                        dataType: 'json',
                        success: function() {
                            window.location.href = 'wo_bill_entry.php';
                        },
                        error: function() {
                            $btn.prop('disabled', false);
                            Swal.fire({
                                icon: 'error',
                                title: 'Failed to reset',
                                text: 'Please try again.'
                            });
                        }
                    });
                });
            });

            // Hard delete: permanently removes this bill and every child row (summary sheets,
            // line items, direct-challan rows, payment records). Requires the user to type the
            // exact Bill No. into the confirm prompt -- a plain Yes/No is not enough for a
            // financial-record hard delete. Server re-validates the typed value against the DB
            // (delete_wo_bill.php) before deleting anything.
            $('#delete_bill_btn').on('click', function() {
                var billNo = $(this).data('bill-no');

                Swal.fire({
                    title: 'Delete this bill?',
                    html: 'This will permanently delete bill <strong>' + billNo + '</strong> and all its summary sheets, line items, and payment records. This cannot be undone.<br><br>Type the Bill No. <strong>' + billNo + '</strong> below to confirm:',
                    icon: 'warning',
                    input: 'text',
                    inputPlaceholder: billNo,
                    showCancelButton: true,
                    reverseButtons: true,
                    confirmButtonText: 'Yes, delete permanently',
                    confirmButtonColor: '#dc3545',
                    cancelButtonText: 'Cancel',
                    preConfirm: function(value) {
                        if (value !== billNo) {
                            Swal.showValidationMessage('Bill No. does not match. Type it exactly as shown to confirm.');
                            return false;
                        }
                        return value;
                    }
                }).then((result) => {
                    if (!result.isConfirmed) return;

                    $.ajax({
                        url: 'delete_wo_bill.php',
                        type: 'POST',
                        data: {
                            bill_entry_id: <?php echo (int)$bill_entry_id; ?>,
                            confirm_bill_no: result.value
                        },
                        dataType: 'json',
                        success: function(response) {
                            if (response.success) {
                                Swal.fire({
                                    icon: 'success',
                                    title: 'Deleted',
                                    text: response.message,
                                    timer: 1500,
                                    showConfirmButton: false
                                }).then(() => {
                                    window.location.href = 'bill_register_report.php';
                                });
                            } else {
                                Swal.fire({ icon: 'error', title: 'Delete failed', text: response.message });
                            }
                        },
                        error: function() {
                            Swal.fire({ icon: 'error', title: 'Delete failed', text: 'Please try again.' });
                        }
                    });
                });
            });

            updateTotals();

            if (!isEditMode) {
                $('#add-summary-btn').prop('disabled', !$('#work_order_id').val());
                $('#add-charges-btn').prop('disabled', !$('#work_order_id').val());
            }
        });
    </script>
</body>

</html>