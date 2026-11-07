<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";
include "./config/bill_draft.php";

$alert_message = '';
$alert_type = '';

$alert_message_raw = '';
if (isset($_SESSION['alert_message'])) {
    $alert_message_raw = (string)$_SESSION['alert_message'];
    $alert_message = htmlspecialchars($alert_message_raw);
    $alert_type = $_SESSION['alert_type'];
    unset($_SESSION['alert_message'], $_SESSION['alert_type']);
}

// Bill No format: WC/<financial year range>/<3-digit sequence>, e.g. WC/26-27/001
// Financial year runs Apr-Mar, matching generate_challan_no() in the challan entry pages.
function generate_bill_no($conn, $prefix = 'WC') {
    $month = (int) date('n');
    $year = (int) date('Y');

    if ($month >= 4) {
        $fy_start = $year;
        $fy_end = $year + 1;
    } else {
        $fy_start = $year - 1;
        $fy_end = $year;
    }

    $fy_range = substr((string) $fy_start, -2) . '-' . substr((string) $fy_end, -2);
    $full_prefix = $prefix . '/' . $fy_range . '/';

    $stmt = $conn->prepare("SELECT bill_no FROM bill_entries WHERE bill_no LIKE ? ORDER BY bill_entry_id DESC LIMIT 1");
    $like = $full_prefix . '%';
    $stmt->bind_param("s", $like);
    $stmt->execute();
    $last = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $next_number = 1;
    if ($last && !empty($last['bill_no'])) {
        $parts = explode('/', $last['bill_no']);
        $last_number = (int) end($parts);
        $next_number = $last_number + 1;
    }

    return $full_prefix . str_pad((string) $next_number, 3, '0', STR_PAD_LEFT);
}

$bill_entry_id = $_GET['bill_entry_id'] ?? null;
$bill_entry = [];
if ($bill_entry_id) {
    $stmt = $conn->prepare("SELECT bill_no, bill_date, client_id, site_id, bill_through, work_order_id, bill_header_id, note_line_1, note_line_2, note_line_3, grand_total_value, subtotal_value, subtract_value, taxable_value_for_gst, cgst_value, sgst_value, igst_value, utgst_value FROM bill_entries WHERE bill_entry_id = ?");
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
}

// New bill: repopulate the header fields (Client/Site/Work Order/Bill No/notes) from the
// session draft, since nothing has been written to bill_entries yet. Without this, a page
// reload (e.g. right after Add to Bill) would blank the Client/Site/Work Order dropdowns
// and mint a new Bill No every reload, even though the draft still has them staged.
if (!$bill_entry_id) {
    $draft_for_header = bill_draft_get();
    // A draft staged for a SAVED bill (wo_bill_details.php) is not this new bill's draft: drop it.
    if ($draft_for_header && bill_draft_target($draft_for_header) !== 0) {
        bill_draft_clear();
        $draft_for_header = null;
    }
    if ($draft_for_header) {
        $bill_entry = array_merge($bill_entry, $draft_for_header['header'] ?? []);
    }
}

// Auto-generate Bill No for a new entry. On a failed submission of a new entry, re-echo
// the posted value instead of regenerating so the sequence doesn't skip a number.
if ($bill_entry_id) {
    $auto_bill_no = $bill_entry['bill_no'] ?? '';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bill_no']) && $alert_type === 'danger') {
    $auto_bill_no = trim($_POST['bill_no']);
} elseif (!empty($bill_entry['bill_no'])) {
    // Already staged in the session draft from an earlier load of this same new bill.
    $auto_bill_no = $bill_entry['bill_no'];
} else {
    $auto_bill_no = generate_bill_no($conn, 'WC');
}

$bill_summaries = [];
$bill_charge_rows = [];
if ($bill_entry_id) {
    $stmt = $conn->prepare("
        SELECT bs.*, bs.bill_for_percentage_value AS bill_for_parcentage_value, (bs.total_previous + bs.total_this_bill) AS total_qty_all, bt.description AS billing_term_description, (SELECT GROUP_CONCAT(bsc.challan_no ORDER BY bsc.challan_no SEPARATOR ', ') FROM bill_summary_challan bsc WHERE bsc.bill_summary_id = bs.bill_summary_id) AS challan_no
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

    // Already-committed WO-level Additional Charge / Discount rows for this bill (see
    // config/bill_draft.php's 'charges' array for how these get here on a new bill).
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

if (isset($_POST['submit'])) {
    // A duplicate bill_no (two users' auto-generated numbers colliding when they submit at
    // nearly the same moment — bill_entries.bill_no is UNIQUE) is retried once with a freshly
    // generated number rather than surfacing a raw SQL "Duplicate entry" error. The session
    // draft is untouched by any failed attempt, so the retry always has the full draft to
    // work from, and a still-failed final attempt still leaves the draft recoverable.
    $max_attempts = 2;
    $bill_entry_id_before_submit = $bill_entry_id;
    for ($attempt = 1; $attempt <= $max_attempts; $attempt++) {
        $is_duplicate_bill_no = false;
        // A failed attempt must not leave the id of a rolled-back new bill behind: the page would
        // then render as if an existing bill were being edited.
        $bill_entry_id = $bill_entry_id_before_submit;
    try {
        $conn->begin_transaction();

        $bill_no = trim($_POST['bill_no']);
        $bill_date = trim($_POST['bill_date']);
        $client_id = (int) $_POST['client_id'];
        $site_id = (int) $_POST['site_id'];
        $bill_through = "WORK ORDER";
        $work_order_id = (int) $_POST['work_order_id'];
        $bill_header_id = (int) $_POST['bill_header_id'];
        $note_line_1 = trim($_POST['note_line_1']);
        $note_line_2 = trim($_POST['note_line_2']);
        $note_line_3 = trim($_POST['note_line_3']);
        $grand_total_value = (float) $_POST['grand_total_value'];
        $subtotal_value = (float) $_POST['subtotal_value'];
        $subtract_value = (float) $_POST['subtract_value'];
        $taxable_value_for_gst = (float) $_POST['taxable_value_for_gst'];
        $cgst_value = (float) $_POST['cgst_value'];
        $sgst_value = (float) $_POST['sgst_value'];
        $igst_value = (float) $_POST['igst_value'];
        $utgst_value = (float) $_POST['utgst_value'];

        // GST split is decided here from the client's state code (19 => CGST + SGST, any other
        // state => IGST), not trusted from the browser.
        $gst = bill_gst_rates_for_client($conn, $client_id);
        $cgst_value = round($taxable_value_for_gst * $gst['cgst'] / 100, 2);
        $sgst_value = round($taxable_value_for_gst * $gst['sgst'] / 100, 2);
        $igst_value = round($taxable_value_for_gst * $gst['igst'] / 100, 2);
        $utgst_value = round($taxable_value_for_gst * $gst['utgst'] / 100, 2);

        if ($bill_entry_id) {
            // Editing an already-submitted bill: unchanged direct-DB path -- but only the latest bill of
            // this client + site + work order may be edited (see bill_latest_blocker()).
            $later_bill_no = bill_latest_blocker($conn, (int)$bill_entry_id);
            if ($later_bill_no !== null) {
                throw new Exception('This bill cannot be edited: bill ' . $later_bill_no . ' is later for the same client, site and work order. Only the latest bill can be edited.');
            }
            $stmt = $conn->prepare("
                UPDATE bill_entries
                SET bill_no = ?, bill_date = ?, client_id = ?, site_id = ?,
                    bill_through = ?, work_order_id = ?, bill_header_id = ?,
                    note_line_1 = ?, note_line_2 = ?, note_line_3 = ?,
                    grand_total_value = ?, subtotal_value = ?, subtract_value = ?,
                    taxable_value_for_gst = ?, cgst_value = ?, sgst_value = ?,
                    igst_value = ?, utgst_value = ?
                WHERE bill_entry_id = ?
            ");
            $stmt->bind_param(
                "ssiisiisssddddddddi",
                $bill_no, $bill_date, $client_id, $site_id, $bill_through,
                $work_order_id, $bill_header_id, $note_line_1, $note_line_2,
                $note_line_3, $grand_total_value, $subtotal_value, $subtract_value,
                $taxable_value_for_gst, $cgst_value, $sgst_value, $igst_value,
                $utgst_value, $bill_entry_id
            );
            $stmt->execute();
            $stmt->close();

            $stmt_delete = $conn->prepare("DELETE FROM bill_entry_details WHERE bill_entry_id = ?");
            $stmt_delete->bind_param("i", $bill_entry_id);
            $stmt_delete->execute();
            $stmt_delete->close();

            $stmt_details = $conn->prepare("
                INSERT INTO bill_entry_details (bill_entry_id, description, quantity, value, row_type)
                VALUES (?, ?, ?, ?, ?)
            ");
            $posted_row_types = $_POST['row_type'] ?? [];
            foreach ($_POST['description'] as $index => $description) {
                $description = trim($description ?? '');
                $quantity = (float) ($_POST['quantity'][$index] ?? 0);
                $value = (float) ($_POST['value'][$index] ?? 0);
                $row_type = in_array($posted_row_types[$index] ?? '', ['ADDITIONAL_CHARGE', 'DISCOUNT'], true)
                    ? $posted_row_types[$index]
                    : 'ITEM';
                if ($description !== '') {
                    $stmt_details->bind_param("isdds", $bill_entry_id, $description, $quantity, $value, $row_type);
                    $stmt_details->execute();
                }
            }
            $stmt_details->close();

            $conn->commit();
            $_SESSION['alert_message'] = "Bill entry successfully updated!";
            $_SESSION['alert_type'] = "success";
            header("Location: wo_bill_details.php?id=" . $bill_entry_id);
            exit;
        }

        // New bill: everything staged in the session draft gets committed here, in one
        // transaction, for the first time. Nothing above this point has touched
        // bill_entries / bill_summary_of_work_order_challan / bill_summary_details /
        // bill_entry_details for a new bill until now.
        $draft = bill_draft_get();
        if (!$draft || bill_draft_target($draft) !== 0 || empty($draft['summaries'])) {
            throw new Exception("Add at least one order summary before submitting.");
        }
        if ((int)$draft['work_order_id'] !== (int)$work_order_id) {
            throw new Exception("The staged order summaries belong to a different work order than the one selected. Reset the draft and add the order summaries again.");
        }

        // Re-check each staged summary's billing term and % against the work order right before they become permanent.
        bill_validate_staged_percentages($conn, (int) $work_order_id, $draft['summaries']);
        bill_validate_combined_challans($conn, (int) $work_order_id, $draft['summaries']);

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
            $stmt_check_charges->bind_param("i" . $ctypes, $work_order_id, ...$charge_wod_ids);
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

        $stmt = $conn->prepare("
            INSERT INTO bill_entries (bill_no, bill_date, client_id, site_id,
                bill_through, work_order_id, bill_header_id, note_line_1,
                note_line_2, note_line_3, grand_total_value, subtotal_value,
                subtract_value, taxable_value_for_gst, cgst_value, sgst_value,
                igst_value, utgst_value)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->bind_param(
            "ssiisiisssdddddddd",
            $bill_no, $bill_date, $client_id, $site_id, $bill_through,
            $work_order_id, $bill_header_id, $note_line_1, $note_line_2,
            $note_line_3, $grand_total_value, $subtotal_value, $subtract_value,
            $taxable_value_for_gst, $cgst_value, $sgst_value, $igst_value,
            $utgst_value
        );
        try {
            $stmt->execute();
        } catch (mysqli_sql_exception $e) {
            app_log_exception($e);
            if ($e->getCode() == 1062 && $attempt < $max_attempts) {
                // Someone else's submit took this exact bill_no between page-load and now.
                // Mint a fresh one and retry — the whole draft is still intact for the retry.
                $is_duplicate_bill_no = true;
                throw $e;
            }
            throw $e;
        }
        $bill_entry_id = $conn->insert_id;
        $stmt->close();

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


        $conn->commit();
        bill_draft_clear();
        $_SESSION['alert_message'] = "Bill entry successfully created!";
        $_SESSION['alert_type'] = "success";
        header("Location: wo_bill_details.php?id=" . $bill_entry_id);
        exit;
    } catch (Exception $e) {
        app_log_exception($e);
        $conn->rollback();
        $bill_entry_id = $bill_entry_id_before_submit;

        if ($is_duplicate_bill_no) {
            // Someone else grabbed this bill_no first; mint a fresh one and retry silently —
            // the draft (all summary rows, header fields) is untouched, nothing to redo.
            $_POST['bill_no'] = generate_bill_no($conn, 'WC');
            continue;
        }

        error_log($e->getMessage());
        $_SESSION['alert_message'] = $e->getMessage();
        $_SESSION['alert_type'] = "danger";

        // Show the message in this same response (the session was already read at the top).
        $alert_message_raw = $_SESSION['alert_message'];
        $alert_message = htmlspecialchars($alert_message_raw);
        $alert_type = 'danger';
        unset($_SESSION['alert_message'], $_SESSION['alert_type']);
    }
    break;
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
            font-size: 14px !important;
            vertical-align: middle;
        }

        th {
            border: 1px solid #9da0a3 !important;
            text-align: center;
            font-size: 14px !important;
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
            font-size: 14px !important;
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
            font-size: 14px !important;
            padding: 5px !important;
        }

        .card-body {
            padding: 5px !important;
        }

        .app-content {
            padding: 5px !important;
        }

        .form-label {
            font-size: 14px !important;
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

        input[readonly],
        textarea[readonly] {
            background-color: #eef1f4 !important;
            color: #6c757d !important;
        }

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
            font-size: 13px !important;
            white-space: nowrap;
        }

        /* Basic/Subtract/Subtotal/GST/This Bill Value summary table */
        .value-summary-table .value-label {
            font-size: 14px !important;
            font-weight: 600 !important;
            text-align: right !important;
            padding: 5px 10px !important;
        }
        .value-summary-table .value-cell {
            padding: 3px !important;
        }
        .value-summary-table .value-cell input {
            width: 100% !important;
            font-size: 14px !important;
            font-weight: 700 !important;
            text-align: right !important;
            padding: 4px 8px !important;
        }
        /* Basic Value / Taxable Value for GST / This Bill Value: steel-blue rows, white text/label,
           value box stays white so it reads like the grand-total pattern elsewhere in the app */
        .value-summary-table tr.grand-total td.value-label {
            background-color: #507596 !important;
            color: #ffffff !important;
        }
        .value-summary-table tr.grand-total td.value-cell input {
            background-color: #fff !important;
            color: #000 !important;
        }
        /* Subtract Value / Subtotal / CGST / SGST / IGST / UTGST: plain rows, dark text */
        .value-summary-table tr:not(.grand-total) td.value-label {
            color: #212529 !important;
            background-color: #fff !important;
        }

        /* Main action buttons (Add Summary / Submit), matches work_order_entry.php pattern */
        .action-btn {
            font-size: 14px !important;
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

        #addSummaryModal .as-challan-list {
            max-height: 96px;
            overflow-y: auto;
            border: 1px solid #ced4da;
            border-radius: 4px;
            background: #fff;
            padding: 4px 8px;
            font-size: 14px;
        }
        #addSummaryModal .as-challan-list label {
            display: flex;
            align-items: center;
            gap: 8px;
            margin: 0;
            padding: 1px 0;
            font-weight: 500;
            cursor: pointer;
        }
        #addSummaryModal .as-challan-list input {
            margin: 0;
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
                                                Swal.fire({ icon: 'error', title: "Cannot submit this bill", text: msg, confirmButtonText: 'OK' });
                                            }
                                        });
                                    </script>
                                <?php endif; ?>
                                <div class="card mb-2">
                                    <div class="card-body">
                                        <table class="header-info-table mb-2">
                                            <tbody>
                                                <tr>
                                                    <td class="label-cell" style="width:9%;">Bill No <span class="text-danger">*</span></td>
                                                    <td style="width:24%;"><input style="font-size: 14px !important;" type="text" class="form-control form-control-sm" id="bill_no" name="bill_no" value="<?php echo htmlspecialchars($auto_bill_no); ?>" autocomplete="off" required></td>
                                                    <td class="label-cell" style="width:9%;">Client <span class="text-danger">*</span></td>
                                                    <td style="width:24%;">
                                                        <select class="form-select form-select-sm" id="client_id" name="client_id" required>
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
                                                        <textarea class="form-control form-control-sm" id="bill_header_id1" name="bill_header_id1" rows="3" readonly style="resize: none;"><?php echo htmlspecialchars(!empty($bill_entry['bill_header_id']) ? ($bill_headers[array_search($bill_entry['bill_header_id'], array_column($bill_headers, 'bill_header_id'))]['bill_header'] ?? 'WORK ORDER BILL') : 'WORK ORDER BILL'); ?></textarea>
                                                        <input type="hidden" class="form-control form-control-sm" id="bill_header_id" name="bill_header_id" value="<?php echo htmlspecialchars($bill_entry['bill_header_id'] ?? '1'); ?>">
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td class="label-cell">Bill Date <span class="text-danger">*</span></td>
                                                    <td><input style="font-size: 14px !important;" type="date" class="form-control form-control-sm text-start" id="bill_date" name="bill_date" value="<?php echo htmlspecialchars($bill_entry['bill_date'] ?? date('Y-m-d')); ?>" required></td>
                                                    <td class="label-cell">Site <span class="text-danger">*</span></td>
                                                    <td>
                                                        <select class="form-select form-select-sm" id="site_id" name="site_id" required>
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
                                                    <td><input style="font-size: 14px !important;" type="text" class="form-control form-control-sm" id="bill_through" name="bill_through" value="<?php echo htmlspecialchars($bill_entry['bill_through'] ?? 'WORK ORDER'); ?>" readonly></td>
                                                    <td class="label-cell">Work Order No. <span class="text-danger">*</span></td>
                                                    <td>
                                                        <select class="form-select form-select-sm" id="work_order_id" name="work_order_id" required>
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
                                                        <input type="text" class="form-control form-control-sm text-center" id="work_order_date" value="<?php echo htmlspecialchars(!empty($bill_entry['work_order_id']) ? ($work_orders[array_search($bill_entry['work_order_id'], array_column($work_orders, 'work_order_id'))]['work_order_date'] ?? '') : ''); ?>" readonly>
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>
                                        <div class="text-end mb-2">
                                            <button type="button" id="add-charges-btn" class="btn btn-charges action-btn" <?php echo $bill_entry_id ? 'disabled title="Edit mode: use the row editor below to change existing rows."' : ''; ?>><i class="fa-solid fa-plus"></i> ADD CHARGES / DISCOUNT</button>
                                            <button type="button" id="add-summary-btn" class="btn btn-primary action-btn" <?php echo $bill_entry_id ? 'disabled title="Edit mode: use the row editor below to change existing summaries."' : ''; ?>><i class="fa-solid fa-file-invoice"></i> ADD SUMMARY SHEET</button>
                                        </div>
                                    </div>
                                    <div class="card-body">
                                        <div class="table-container">
                                            <table id="workDetailsTable">
                                                <thead>
                                                    <tr>
                                                        <th style="width:5%;">#</th>
                                                        <th style="width:55%; text-align:left; padding-left:8px;">DESCRIPTION</th>
                                                        <th style="width:20%; text-align:right; padding-right:8px;">QTY (Sets)</th>
                                                        <th style="width:20%; text-align:right; padding-right:8px;">VALUE (Rs.)</th>
                                                    </tr>
                                                </thead>
                                                <tbody id="dynamicRows">
                                                    <?php
                                                    $row_number = 1;
                                                    if ($bill_entry_id):
                                                        // Editing an already-submitted bill: rows come straight from the DB, unchanged.
                                                        foreach ($bill_summaries as $summary):
                                                    ?>
                                                        <tr class="dynamic-row" data-bill-entry-id="<?php echo htmlspecialchars($summary['bill_entry_id']); ?>" data-billing-terms-id="<?php echo htmlspecialchars($summary['billing_terms_id']); ?>" data-bill-summary-id="<?php echo htmlspecialchars($summary['bill_summary_id']); ?>">
                                                            <td class="row-number text-center"><?php echo $row_number; ?></td>
                                                            <td><textarea style="width: 100% !important; font-size:14px !important;" class="description cursor-pointer" name="description[]" rows="1" readonly><?php echo htmlspecialchars($summary['billing_term_description']); ?></textarea></td>
                                                            <td><input type="text" style="width: 100% !important; font-size:14px !important; text-align:right !important;" class="quantity" name="quantity[]" value="<?php echo $summary['total_this_bill']; ?>" readonly></td>
                                                            <td><input type="text" style="width: 100% !important; font-size:14px !important; text-align:right !important;" class="value" name="value[]" value="<?php echo $summary['bill_for_parcentage_value']; ?>" readonly>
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
                                                            <td><textarea style="width: 100% !important; font-size:14px !important;" class="description cursor-pointer" name="description[]" rows="1" readonly><?php echo htmlspecialchars($charge['description']); ?></textarea></td>
                                                            <td><input type="text" style="width: 100% !important; font-size:14px !important; text-align:right !important;" class="quantity" name="quantity[]" value="<?php echo $charge['quantity']; ?>" readonly></td>
                                                            <td><input type="text" style="width: 100% !important; font-size:14px !important; text-align:right !important;" class="value" name="value[]" value="<?php echo $charge['value']; ?>" readonly>
                                                                <input type="hidden" name="row_type[]" value="<?php echo htmlspecialchars($charge['row_type']); ?>"></td>
                                                        </tr>
                                                    <?php
                                                            $row_number++;
                                                        endforeach;
                                                    else:
                                                        // New bill: rows come from the session draft, staged via the Add Order Summary modal.
                                                        $draft = bill_draft_get();
                                                        $draft_summaries = $draft['summaries'] ?? [];
                                                        foreach ($draft_summaries as $temp_id => $summary):
                                                    ?>
                                                        <tr class="dynamic-row" data-temp-id="<?php echo htmlspecialchars($temp_id); ?>" data-billing-terms-id="<?php echo htmlspecialchars($summary['billing_terms_id']); ?>">
                                                            <td class="row-number text-center"><?php echo $row_number; ?></td>
                                                            <td><textarea style="width: 100% !important; font-size:14px !important;" class="description cursor-pointer" name="description[]" rows="1" readonly><?php echo htmlspecialchars($summary['billing_term_description']); ?></textarea></td>
                                                            <td><input type="text" style="width: 100% !important; font-size:14px !important; text-align:right !important;" class="quantity" name="quantity[]" value="<?php echo $summary['total_this_bill']; ?>" readonly></td>
                                                            <td><input type="text" style="width: 100% !important; font-size:14px !important; text-align:right !important;" class="value" name="value[]" value="<?php echo $summary['bill_for_parcentage_value']; ?>" readonly></td>
                                                        </tr>
                                                    <?php
                                                            $row_number++;
                                                        endforeach;
                                                        // WO-level Additional Charge / Discount rows staged via the ADD CHARGES / DISCOUNT
                                                        // picker (add_charge_to_draft.php). No challan/billing-term data -- just
                                                        // description + signed amount straight from work_order_details.
                                                        $draft_charges = $draft['charges'] ?? [];
                                                        foreach ($draft_charges as $temp_id => $charge):
                                                    ?>
                                                        <tr class="dynamic-row <?php echo $charge['row_type'] === 'DISCOUNT' ? 'discount-row' : 'additional-charge-row'; ?>" data-charge-temp-id="<?php echo htmlspecialchars($temp_id); ?>">
                                                            <td class="row-number text-center"><?php echo $row_number; ?></td>
                                                            <td><textarea style="width: 100% !important; font-size:14px !important;" class="description cursor-pointer" name="description[]" rows="1" readonly><?php echo htmlspecialchars($charge['description']); ?></textarea></td>
                                                            <td><input type="text" style="width: 100% !important; font-size:14px !important; text-align:right !important;" class="quantity" name="quantity[]" value="1" readonly></td>
                                                            <td><input type="text" style="width: 100% !important; font-size:14px !important; text-align:right !important;" class="value" name="value[]" value="<?php echo $charge['amount']; ?>" readonly></td>
                                                        </tr>
                                                    <?php
                                                            $row_number++;
                                                        endforeach;
                                                    endif;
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
                                                    <td colspan="3" class="value-label">Basic Value</td>
                                                    <td class="value-cell"><input type="text" id="grand_total_value" name="grand_total_value" value="<?php echo $bill_entry['grand_total_value'] ?? 0; ?>" readonly></td>
                                                </tr>
                                                <tr>
                                                    <td colspan="3" class="value-label">Subtract Value</td>
                                                    <td class="value-cell"><input type="text" id="subtract_value" name="subtract_value" value="<?php echo $bill_entry['subtract_value'] ?? 0; ?>" oninput="check_decimal(this); updateTotals();"></td>
                                                </tr>
                                                <tr>
                                                    <td colspan="3" class="value-label">Subtotal</td>
                                                    <td class="value-cell"><input type="text" id="subtotal_value" name="subtotal_value" value="<?php echo $bill_entry['subtotal_value'] ?? 0; ?>" readonly></td>
                                                </tr>
                                                <tr class="grand-total">
                                                    <td colspan="3" class="value-label">Taxable Value for GST</td>
                                                    <td class="value-cell"><input type="text" id="taxable_value_for_gst" name="taxable_value_for_gst" value="<?php echo $bill_entry['taxable_value_for_gst'] ?? 0; ?>" readonly></td>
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
                                                $utgst = $row_bill_tax['utgst'];
                                                $utgst_desc = $row_bill_tax['utgst_desc'];
                                                $bill_client_id = $bill_entry['client_id'] ?? 0;
                                                $gst_rule = bill_gst_rates_for_client($conn, $bill_client_id);
                                                $is_intra = $gst_rule['intra'];
                                                $igst_rate = $gst_rule['igst_rate'];
                                                $igst_desc = $gst_rule['igst_desc'];
                                                $bill_client_state_codes = array_column($clients, 'state_code', 'client_id');
                                                ?>
                                                <tr id="cgst_row" style="display: <?php echo ($cgst !== null && $is_intra) ? 'table-row' : 'none'; ?>;">
                                                    <td colspan="3" class="value-label"><?php echo htmlspecialchars($cgst_desc); ?></td>
                                                    <td class="value-cell"><input type="text" id="cgst_value" name="cgst_value" value="<?php echo $bill_entry['cgst_value'] ?? 0; ?>" readonly></td>
                                                </tr>
                                                <tr id="sgst_row" style="display: <?php echo ($sgst !== null && $is_intra) ? 'table-row' : 'none'; ?>;">
                                                    <td colspan="3" class="value-label"><?php echo htmlspecialchars($sgst_desc); ?></td>
                                                    <td class="value-cell"><input type="text" id="sgst_value" name="sgst_value" value="<?php echo $bill_entry['sgst_value'] ?? 0; ?>" readonly></td>
                                                </tr>
                                                <tr id="igst_row" style="display: <?php echo !$is_intra ? 'table-row' : 'none'; ?>;">
                                                    <td colspan="3" class="value-label"><?php echo htmlspecialchars($igst_desc); ?></td>
                                                    <td class="value-cell"><input type="text" id="igst_value" name="igst_value" value="<?php echo $bill_entry['igst_value'] ?? 0; ?>" readonly></td>
                                                </tr>
                                                <tr id="utgst_row" style="display: <?php echo $utgst !== null ? 'table-row' : 'none'; ?>;">
                                                    <td colspan="3" class="value-label"><?php echo htmlspecialchars($utgst_desc); ?></td>
                                                    <td class="value-cell"><input type="text" id="utgst_value" name="utgst_value" value="<?php echo $bill_entry['utgst_value'] ?? 0; ?>" readonly></td>
                                                </tr>
                                            </tbody>
                                            <tfoot>
                                                <tr class="grand-total">
                                                    <td colspan="3" class="value-label">This Bill Value</td>
                                                    <td class="value-cell"><input type="text" id="this_bill_value" name="this_bill_value" value="<?php echo number_format((float)(($bill_entry['taxable_value_for_gst'] ?? 0) + ($bill_entry['cgst_value'] ?? 0) + ($bill_entry['sgst_value'] ?? 0) + ($bill_entry['igst_value'] ?? 0) + ($bill_entry['utgst_value'] ?? 0)), 2, '.', ''); ?>" readonly></td>
                                                </tr>
                                            </tfoot>
                                        </table>
                                    </div>
                                </div>
                                <div class="card">
                                    <div class="card-body">
                                        <div class="d-flex justify-content-end">
                                            <button type="button" class="btn btn-warning action-btn" id="fetch_prev_notes_btn" title="Fill lines 1-3 from the last bill of this client, site and work order"><i class="fa-solid fa-clock-rotate-left"></i> Fetch from previous bill</button>
                                        </div>
                                        <div class="row pt-2">
                                            <div class="col-md-1"><label for="note_line_1"><b>LINE 1 :</b></label></div>
                                            <div class="col-md-11"><input type="text" class="form-control form-control-sm" id="note_line_1" name="note_line_1" maxlength="90" value="<?php echo htmlspecialchars($bill_entry['note_line_1'] ?? ''); ?>"></div>
                                        </div>
                                        <div class="row pt-2">
                                            <div class="col-md-1"><label for="note_line_2"><b>LINE 2 :</b></label></div>
                                            <div class="col-md-11"><input type="text" class="form-control form-control-sm" id="note_line_2" name="note_line_2" maxlength="90" value="<?php echo htmlspecialchars($bill_entry['note_line_2'] ?? ''); ?>"></div>
                                        </div>
                                        <div class="row pt-2">
                                            <div class="col-md-1"><label for="note_line_3"><b>LINE 3 :</b></label></div>
                                            <div class="col-md-11"><input type="text" class="form-control form-control-sm" id="note_line_3" name="note_line_3" maxlength="90" value="<?php echo htmlspecialchars($bill_entry['note_line_3'] ?? ''); ?>"></div>
                                        </div>
                                    </div>
                                </div>
                                <div class="row pt-3">
                                    <div class="text-end">
                                        <?php if (!$bill_entry_id): ?>
                                            <button type="button" id="reset_draft_btn" class="btn btn-danger action-btn"><i class="fa-solid fa-rotate-left"></i> Reset</button>
                                        <?php endif; ?>
                                        <button type="button" class="btn btn-success action-btn" id="submit_btn" disabled><i class="fa-solid fa-check"></i> Submit</button>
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

        <!-- Modal for displaying and editing summary details -->
        <div class="modal fade" id="summaryModal" tabindex="-1" aria-labelledby="summaryModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-xl">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="summaryModalLabel">Bill Summary Details</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <form id="summaryForm">
                            <input type="hidden" id="modal_bill_summary_id">
                            <div class="row mb-3">
                                <div class="col-md-3"><strong>Bill No:</strong> <span id="modal_bill_no"></span></div>
                                <div class="col-md-3"><strong>Challan No:</strong> <span id="modal_challan_no"></span></div>
                                <div class="col-md-6"><strong>Billing Term:</strong> <span id="modal_billing_term"></span></div>
                            </div>
                            <div class="row mb-3">
                                <div class="col-md-12">
                                    <strong>Narration:</strong>
                                    <textarea class="form-control" id="modal_narration" name="narration" rows="3"></textarea>
                                </div>
                            </div>
                            <div class="row mb-3">
                                <div class="col-md-3"><strong>Total Ordered:</strong> <span id="modal_total_ordered"></span></div>
                                <div class="col-md-3"><strong>Total Previous:</strong> <span id="modal_total_previous"></span></div>
                                <div class="col-md-3"><strong>Total This Bill:</strong> <span id="modal_total_this_bill"></span></div>
                                <div class="col-md-3"><strong>Total Qty All:</strong> <span id="modal_total_qty_all"></span></div>
                            </div>
                            <div class="row mb-3">
                                <div class="col-md-3"><strong>Total Amount All:</strong> <span id="modal_total_amount_all"></span></div>
                                <div class="col-md-3"><strong>WO Value %:</strong> <span id="modal_wo_value_percentage"></span></div>
                                <div class="col-md-6"><strong>Bill for Percentage Value:</strong> <span id="modal_bill_for_parcentage_value"></span></div>
                            </div>
                            <div class="modal-table-container">
                                <table class="table table-bordered">
                                    <thead>
                                        <tr>
                                            <th>#</th>
                                            <th>Window No</th>
                                            <th>Width</th>
                                            <th>Height</th>
                                            <th>Location</th>
                                            <th>Description</th>
                                            <th>Order Qty</th>
                                            <th>Previous Qty</th>
                                            <th>This Challan</th>
                                            <th>Total Qty</th>
                                            <th>Rate (Rs.)</th>
                                            <th>Total Amount (Rs.)</th>
                                        </tr>
                                    </thead>
                                    <tbody id="modal_details_table">
                                    </tbody>
                                </table>
                            </div>
                        </form>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary action-btn" data-bs-dismiss="modal">Close</button>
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
                                    <td class="label-cell" style="width:8%;">Bill No</td>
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
                                    <td class="label-cell">Challan No(s). <span class="text-danger">*</span></td>
                                    <td>
                                        <div id="as_challan_list" class="as-challan-list"><span class="text-muted">Select Bill For first</span></div>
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
                                    <td class="as-readonly-value text-end" style="width:10%;" id="as_bill_for_parcentage_value">0.00</td>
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
            $('#bill_date').on('change', function() { syncDraftHeader('bill_date', $(this).val()); });
            $('#note_line_1, #note_line_2, #note_line_3').on('input', function() {
                syncDraftHeader(this.id, $(this).val());
            });

            // Fill LINE 1-3 from the most recently inserted bill of the same client + site + work order.
            $('#fetch_prev_notes_btn').on('click', function() {
                var client_id = $('#client_id').val();
                var site_id = $('#site_id').val();
                var work_order_id = $('#work_order_id').val();
                if (!client_id || !site_id || !work_order_id) {
                    Swal.fire({ icon: 'warning', title: 'Select Client, Site and Work Order', text: 'The previous bill is looked up by client, site and work order.' });
                    return;
                }
                var $btn = $(this).prop('disabled', true);
                $.ajax({
                    url: 'get_previous_bill_notes.php',
                    type: 'GET',
                    data: { client_id: client_id, site_id: site_id, work_order_id: work_order_id, exclude_bill_entry_id: <?php echo (int)$bill_entry_id; ?> },
                    dataType: 'json',
                    success: function(res) {
                        $btn.prop('disabled', false);
                        if (!res.success) {
                            Swal.fire({ icon: 'info', title: 'Nothing to fetch', text: res.message || 'No previous bill found.' });
                            return;
                        }
                        var apply = function() {
                            [1, 2, 3].forEach(function(n) {
                                $('#note_line_' + n).val((res['note_line_' + n] || '').substring(0, 90)).trigger('input');
                            });
                        };
                        var hasText = [1, 2, 3].some(function(n) { return $('#note_line_' + n).val().trim() !== ''; });
                        if (!hasText) {
                            apply();
                            return;
                        }
                        Swal.fire({
                            title: 'Replace the current lines?',
                            text: 'Lines 1-3 will be replaced with those from bill ' + res.bill_no + '.',
                            icon: 'question',
                            showCancelButton: true,
                            reverseButtons: true,
                            confirmButtonText: 'Yes, replace',
                            confirmButtonColor: '#357ddc',
                            cancelButtonText: 'Cancel'
                        }).then(function(r) { if (r.isConfirmed) apply(); });
                    },
                    error: function() {
                        $btn.prop('disabled', false);
                        Swal.fire({ icon: 'error', title: 'Failed to fetch', text: 'Please try again.' });
                    }
                });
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
                $('#work_order_date').val(selectedDate);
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
                        <?php if (!$bill_entry_id): ?>
                        $('#add-summary-btn').prop('disabled', !work_order_id);
                        $('#add-charges-btn').prop('disabled', !work_order_id);
                        <?php endif; ?>
                        toggleSubmitButton();
                    },
                    error: function(xhr, status, error) {
                        console.log('AJAX Error:', xhr.status, status, error, xhr.responseText);
                        Swal.fire({ icon: 'error', title: 'Failed to load', text: 'Please try again.' });
                    }
                });
            });

            function updateTotals() {
                var basic_value = 0;
                $('.dynamic-row').each(function() {
                    var value = parseFloat($(this).find('.value').val()) || 0;
                    basic_value += value;
                });
                $('#grand_total_value').val(basic_value.toFixed(2));

                var subtract_value = parseFloat($('#subtract_value').val()) || 0;
                if (subtract_value > basic_value) {
                    Swal.fire({ icon: 'warning', title: 'Invalid Subtract Value', text: 'Subtract value cannot exceed basic value.' });
                    $('#subtract_value').val('');
                    subtract_value = 0;
                }
                var subtotal_value = basic_value - subtract_value;
                $('#subtotal_value').val(subtotal_value.toFixed(2));

                var taxable_value = subtotal_value;
                $('#taxable_value_for_gst').val(taxable_value.toFixed(2));

                // GST split by the client's state code: 19 => CGST + SGST, any other state => IGST.
                var stateCodes = <?php echo json_encode($bill_client_state_codes); ?>;
                var sel_state = String(stateCodes[$('#client_id').val()] || '').trim();
                var isIntra = (sel_state === '' || sel_state === '19');
                var cgst = isIntra ? (<?php echo json_encode($cgst); ?> || 0) : 0;
                var sgst = isIntra ? (<?php echo json_encode($sgst); ?> || 0) : 0;
                var igst = isIntra ? 0 : (<?php echo json_encode($igst_rate); ?> || 0);
                var utgst = isIntra ? (<?php echo json_encode($utgst); ?> || 0) : 0;
                $('#cgst_row, #sgst_row').toggle(isIntra && <?php echo ($cgst !== null) ? 'true' : 'false'; ?>);
                $('#igst_row').toggle(!isIntra);
                $('#utgst_row').toggle(isIntra && <?php echo ($utgst !== null) ? 'true' : 'false'; ?>);

                var cgst_value = taxable_value * (cgst / 100);
                var sgst_value = taxable_value * (sgst / 100);
                var igst_value = taxable_value * (igst / 100);
                var utgst_value = taxable_value * (utgst / 100);

                $('#cgst_value').val(cgst_value.toFixed(2));
                $('#sgst_value').val(sgst_value.toFixed(2));
                $('#igst_value').val(igst_value.toFixed(2));
                $('#utgst_value').val(utgst_value.toFixed(2));

                var this_bill_value = taxable_value + cgst_value + sgst_value + igst_value + utgst_value;
                $('#this_bill_value').val(this_bill_value.toFixed(2));

                toggleSubmitButton();
            }

            $(document).on('change', '#client_id', function() { updateTotals(); });
            $(document).on('input', '#subtract_value', function() {
                updateTotals();
            });

            // Handle description click to open modal
            $(document).on('click', '.description', function() {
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
                        $('#modal_bill_summary_id').val(billSummaryId);
                        $('#modal_bill_no').text(response.summary.bill_no || 'N/A');
                        $('#modal_challan_no').text(response.summary.challan_no || 'N/A');
                        $('#modal_billing_term').text(response.summary.billing_term_description || 'N/A');
                        $('#modal_narration').val(response.summary.narration || '');
                        $('#modal_total_ordered').text(response.summary.total_ordered || 0);
                        $('#modal_total_previous').text(response.summary.total_previous || 0);
                        $('#modal_total_this_bill').text(response.summary.total_this_bill || 0);
                        $('#modal_total_qty_all').text(response.summary.total_qty_all || 0);
                        $('#modal_total_amount_all').text(response.summary.total_amount_all || 0);
                        $('#modal_wo_value_percentage').text(response.summary.wo_value_percentage || 0);
                        $('#modal_bill_for_parcentage_value').text(response.summary.bill_for_parcentage_value || 0);

                        // Populate details table
                        $('#modal_details_table').empty();
                        response.details.forEach(function(detail, index) {
                            var row = `
                                <tr data-bill-summary-details-id="${detail.bill_summary_details_id}">
                                    <td>${index + 1}</td>
                                    <td>${detail.window_no || ''}</td>
                                    <td class="text-center">${detail.width || ''}</td>
                                    <td class="text-center">${detail.height || ''}</td>
                                    <td>${detail.location || ''}</td>
                                    <td>${detail.description || ''}</td>
                                    <td>${detail.order_qty || 0}</td>
                                    <td>${detail.previous_qty || 0}</td>
                                    <td><input type="number" class="form-control this-challan" name="this_challan[]" value="${detail.this_bill_qty || 0}" data-max="${detail.order_qty - detail.previous_qty}" data-rate="${detail.rate || 0}"></td>
                                    <td>${detail.total_qty || 0}</td>
                                    <td>${detail.rate || 0}</td>
                                    <td>${detail.total_amount || 0}</td>
                                </tr>`;
                            $('#modal_details_table').append(row);
                        });

                        $('#summaryModal').modal('show');
                    },
                    error: function(xhr, status, error) {
                        console.log('AJAX Error:', xhr.status, status, error, xhr.responseText);
                        Swal.fire({ icon: 'error', title: 'Failed to load summary details', text: 'Please try again.' });
                    }
                });
            });

            // Handle save button click
            $(document).on('click', '#save_summary_btn', function() {
                var billSummaryId = $('#modal_bill_summary_id').val();
                var narration = $('#modal_narration').val();
                var details = [];
                var totalThisBill = 0;
                var totalQtyAll = 0;
                var totalAmountAll = 0;
                var hasError = false;

                $('#modal_details_table tr').each(function() {
                    var billSummaryDetailsId = $(this).data('bill-summary-details-id');
                    var thisChallan = parseFloat($(this).find('.this-challan').val()) || 0;
                    var maxChallan = parseFloat($(this).find('.this-challan').data('max')) || 0;
                    var rate = parseFloat($(this).find('.this-challan').data('rate')) || 0;

                    if (thisChallan > maxChallan) {
                        Swal.fire({ icon: 'warning', title: 'Quantity exceeded', text: 'This Challan cannot exceed ' + maxChallan + ' for this item.' });
                        hasError = true;
                        return false;
                    }

                    totalThisBill += thisChallan;
                    totalQtyAll += thisChallan;
                    totalAmountAll += thisChallan * rate;

                    details.push({
                        bill_summary_details_id: billSummaryDetailsId,
                        this_challan: thisChallan
                    });
                });

                if (hasError) {
                    return;
                }

                if (totalThisBill === 0) {
                    Swal.fire({ icon: 'warning', title: 'No quantity entered', text: 'Please enter valid quantities.' });
                    return;
                }

                // total_qty_all / total_amount_all / bill_for_parcentage_value are all
                // recomputed server-side from the DB (rate, previous_qty, wo_value_percentage)
                // rather than trusted from the client - only this_challan per row is sent.
                $.ajax({
                    url: 'update_summary_details.php',
                    type: 'POST',
                    data: JSON.stringify({
                        bill_summary_id: billSummaryId,
                        narration: narration,
                        details: details
                    }),
                    contentType: 'application/json',
                    dataType: 'json',
                    success: function(response) {
                        if (response.success) {
                            $('#summaryModal').modal('hide');
                            // Update the main table row using the server-computed totals
                            var row = $(`.dynamic-row[data-bill-summary-id="${billSummaryId}"]`);
                            row.find('.quantity').val(response.total_this_bill);
                            row.find('.value').val(response.bill_for_parcentage_value);
                            updateTotals();
                            Swal.fire({ icon: 'success', title: 'Summary updated', timer: 1500, showConfirmButton: false });
                        } else {
                            Swal.fire({ icon: 'error', title: 'Failed to update summary', text: response.message });
                        }
                    },
                    error: function(xhr, status, error) {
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
                $('#modal_total_amount_all').text(totalAmountAll.toFixed(2));
                $('#modal_bill_for_parcentage_value').text(totalAmountAll.toFixed(2)); // Adjust based on your logic
            });

            // ---------- Add Order Summary modal (new bills only) ----------
            var asRateByWod = {};

            function asResetModal() {
                $('#as_temp_id').val('');
                $('#as_challan_list').html('<span class="text-muted">Select Bill For first</span>');
                $('#as_billing_terms_id').val('');
                $('#as_narration').val('');
                $('#as_dynamicRows').empty();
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

            // Challan No. options depend on which Bill For (billing term) is selected, since
            // each billing term is only for a specific challan_for_id (materials/glass scope).
            function asLoadChallanOptions() {
                var work_order_id = $('#work_order_id').val();
                var billing_terms_id = $('#as_billing_terms_id').val();
                var $list = $('#as_challan_list');

                if (!billing_terms_id) {
                    $list.html('<span class="text-muted">Select Bill For first</span>');
                    return $.Deferred().resolve().promise();
                }

                var checked = asSelectedChallanIds();
                return $.ajax({
                    url: 'get_available_challans_for_draft.php',
                    type: 'GET',
                    data: { work_order_id: work_order_id, billing_terms_id: billing_terms_id, exclude_temp_id: $('#as_temp_id').val() },
                    dataType: 'json',
                    success: function(data) {
                        $list.empty();
                        if (!data.length) {
                            $list.html('<span class="text-muted">No challans left to bill for this Bill For</span>');
                            return;
                        }
                        $.each(data, function(i, c) {
                            var label = c.challan_no + ' — ' + c.challan_date_formatted + ' — ' + (c.challan_for || 'N/A');
                            var $cb = $('<input type="checkbox" class="as-challan-cb">').val(c.challan_id);
                            if (checked.indexOf(String(c.challan_id)) !== -1) $cb.prop('checked', true);
                            $list.append($('<label>').append($cb).append($('<span>').text(label)));
                        });
                    }
                });
            }

            function asSelectedChallanIds() {
                return $('#as_challan_list .as-challan-cb:checked').map(function() { return String($(this).val()); }).get();
            }

            // Fetches, for the ticked challans, how much of each window can still be billed
            // (summed across the challans) plus the % they're billed at, and fills THIS BILL.
            // keepValues (edit mode) leaves the staged THIS BILL numbers in place and only
            // refreshes the allowed maximum.
            function asLoadChallanQuantities(keepValues) {
                var ids = asSelectedChallanIds();
                var work_order_id = $('#work_order_id').val();
                var billing_terms_id = $('#as_billing_terms_id').val();

                if (!ids.length) {
                    $('#as_dynamicRows tr .as-this-challan').val((0).toFixed(2)).data('max', 0);
                    asRecalcTotals();
                    return $.Deferred().resolve().promise();
                }
                return $.ajax({
                    url: 'get_challan_window_qty_for_draft.php',
                    type: 'GET',
                    data: { work_order_id: work_order_id, billing_terms_id: billing_terms_id, challan_id: ids, exclude_temp_id: $('#as_temp_id').val() },
                    dataType: 'json',
                    success: function(response) {
                        if (!response.success) {
                            Swal.fire({ icon: 'warning', title: 'Cannot merge these challans', text: response.message || 'Please try again.' });
                            return;
                        }
                        var pct = parseFloat(response.pct) || 0;
                        $('#as_wo_value_percentage').text(pct.toFixed(2)).data('pct', pct);
                        $('#as_dynamicRows tr').each(function() {
                            var wid = $(this).data('wod-id');
                            var qty = parseFloat((response.quantities || {})[wid]) || 0;
                            var $in = $(this).find('.as-this-challan');
                            $in.data('max', qty);
                            if (!keepValues) $in.val(qty.toFixed(2));
                        });
                        asRecalcTotals();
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

            function asLoadWorkOrderDetails() {
                var work_order_id = $('#work_order_id').val();
                var temp_id = $('#as_temp_id').val();
                return $.ajax({
                    url: 'get_work_order_details_for_draft.php',
                    type: 'GET',
                    data: { work_order_id: work_order_id, exclude_temp_id: temp_id, bill_entry_id: <?php echo (int)$bill_entry_id; ?> },
                    dataType: 'json',
                    success: function(data) {
                        $('#as_dynamicRows').empty();
                        asRateByWod = {};
                        $.each(data, function(i, wod) {
                            asRateByWod[wod.work_order_detail_id] = wod;
                            var orderQty = parseFloat(wod.quantity) || 0;
                            var previousQty = parseFloat(wod.previous_qty) || 0;
                            var rate = parseFloat(wod.unit_rate) || 0;
                            var maxAllowed = 0; // set from the ticked challans (asLoadChallanQuantities)
                            var row = $(
                                '<tr data-wod-id="' + wod.work_order_detail_id + '">' +
                                '<td class="text-center">' + (i + 1) + '</td>' +
                                '<td>' + (wod.window_no || '') + '</td>' +
                                '<td class="text-center">' + (wod.width || '') + '</td>' +
                                '<td class="text-center">X</td>' +
                                '<td class="text-center">' + (wod.height || '') + '</td>' +
                                '<td>' + (wod.location || '') + '</td>' +
                                '<td>' + (wod.description || '') + '</td>' +
                                '<td class="as-order-qty">' + orderQty.toFixed(2) + '</td>' +
                                '<td class="as-previous-qty">' + previousQty.toFixed(2) + '</td>' +
                                '<td><input type="text" class="as-this-challan" value="0.00" data-max="' + maxAllowed + '" data-rate="' + rate + '"></td>' +
                                '<td class="as-total-qty">0.00</td>' +
                                '<td class="as-rate">' + rate.toFixed(2) + '</td>' +
                                '<td class="as-total-amount">0.00</td>' +
                                '</tr>'
                            );
                            $('#as_dynamicRows').append(row);
                        });
                        asRecalcTotals();
                    }
                });
            }

            function asRecalcTotals() {
                var totalOrdered = 0, totalPrevious = 0, totalThisBill = 0, totalQtyAll = 0, totalAmountAll = 0;
                $('#as_dynamicRows tr').each(function() {
                    var orderQty = parseFloat($(this).find('.as-order-qty').text()) || 0;
                    var previousQty = parseFloat($(this).find('.as-previous-qty').text()) || 0;
                    var thisChallan = parseFloat($(this).find('.as-this-challan').val()) || 0;
                    var rate = parseFloat($(this).find('.as-this-challan').data('rate')) || 0;
                    var totalQty = previousQty + thisChallan;
                    var totalAmount = thisChallan * rate;

                    $(this).find('.as-total-qty').text(totalQty.toFixed(2));
                    $(this).find('.as-total-amount').text(totalAmount.toFixed(2));

                    totalOrdered += orderQty;
                    totalPrevious += previousQty;
                    totalThisBill += thisChallan;
                    totalQtyAll += totalQty;
                    totalAmountAll += totalAmount;
                });

                $('#as_total_ordered').val(totalOrdered.toFixed(2));
                $('#as_total_previous').val(totalPrevious.toFixed(2));
                $('#as_total_this_bill').val(totalThisBill.toFixed(2));
                $('#as_total_qty_all').val(totalQtyAll.toFixed(2));
                $('#as_total_amount_all').val(totalAmountAll.toFixed(2));

                var woPct = parseFloat($('#as_wo_value_percentage').data('pct')) || 0;
                $('#as_bill_for_parcentage_value').text((totalAmountAll * woPct / 100).toFixed(2));
            }

            $(document).on('input', '.as-this-challan', function() {
                var max = parseFloat($(this).data('max')) || 0;
                var val = parseFloat($(this).val()) || 0;
                if (val > max) {
                    Swal.fire({ icon: 'warning', title: 'Quantity exceeded', text: 'This Bill (' + val.toFixed(2) + ') cannot exceed the remaining allowed quantity (' + max.toFixed(2) + ').' });
                    $(this).val(max.toFixed(2));
                }
                asRecalcTotals();
            });

            $('#as_billing_terms_id').change(function() {
                var billing_terms_id = $(this).val();
                var work_order_id = $('#work_order_id').val();

                // Challan No. is scoped to the chosen billing term's challan_for_id, so it
                // always reloads (and resets) when Bill For changes.
                $('#as_challan_list').empty();
                $('#as_dynamicRows tr .as-this-challan').val((0).toFixed(2)).data('max', 0);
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

            // Ticking / unticking a challan re-merges every ticked challan's window quantities.
            $(document).on('change', '.as-challan-cb', function() {
                var $cb = $(this);
                asLoadChallanQuantities(false).done(function(response) {
                    if (response && response.success === false) {
                        $cb.prop('checked', false); // that challan can't be merged with the others
                        asLoadChallanQuantities(false);
                    }
                });
            });

            $('#add-summary-btn').on('click', function() {
                var work_order_id = $('#work_order_id').val();
                if (!work_order_id) {
                    Swal.fire({ icon: 'warning', title: 'Work Order required', text: 'Select a Work Order first.' });
                    return;
                }
                asResetModal();
                asFillContextBar();
                asLoadBillingTermOptions();
                asLoadWorkOrderDetails();
                $('#addSummaryModal').modal('show');
            });

            // ---------- Add Charges / Discount picker ----------
            // Lists this work order's not-yet-billed Additional Charge / Discount rows
            // (work_order_details.row_type, added via work_order_entry.php) and lets the user
            // stage any of them into this bill's session draft. Reuses the exact same
            // location.reload() pattern as the ADD SUMMARY SHEET flow above -- these rows are
            // server-rendered into #dynamicRows on page load, no client-side row-building needed.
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
                    data: { work_order_id: work_order_id, work_order_detail_id: work_order_detail_id },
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
                        var stagedChallanIds = (summary.challan_ids || []).map(String);
                        var stagedPct = parseFloat(summary.wo_value_percentage) || 0;
                        $('#as_billing_term_desc').text(summary.billing_term_description || '');
                        $('#as_wo_value_percentage').text(stagedPct.toFixed(2)).data('pct', stagedPct);

                        // Load the line-item rows (previous-qty already correctly excludes this
                        // row's own staged quantities), then tick this summary's challans (they
                        // stay listed because this row is excluded from the "already used"
                        // filter) and fill THIS BILL from the staged merged quantities.
                        $.when(asLoadWorkOrderDetails(), asLoadBillingTermOptions()).done(function() {
                            $('#as_billing_terms_id').val(summary.billing_terms_id);
                            asLoadChallanOptions().done(function() {
                                $('#as_challan_list .as-challan-cb').each(function() {
                                    $(this).prop('checked', stagedChallanIds.indexOf(String($(this).val())) !== -1);
                                });
                                asLoadChallanQuantities(true).done(function() {
                                    (summary.details || []).forEach(function(detail) {
                                        var $row = $('#as_dynamicRows tr[data-wod-id="' + detail.work_order_detail_id + '"]');
                                        $row.find('.as-this-challan').val((parseFloat(detail.this_bill_qty) || 0).toFixed(2));
                                    });
                                    asRecalcTotals();
                                });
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
                var challan_ids = asSelectedChallanIds();
                var billing_terms_id = $('#as_billing_terms_id').val();
                var temp_id = $('#as_temp_id').val();

                if (!challan_ids.length || !billing_terms_id) {
                    Swal.fire({ icon: 'warning', title: 'Missing information', text: 'Select Bill For and at least one Challan No.' });
                    $btn.prop('disabled', false);
                    return;
                }

                var wod_ids = [];
                var this_challans = [];
                $('#as_dynamicRows tr').each(function() {
                    wod_ids.push($(this).data('wod-id'));
                    this_challans.push($(this).find('.as-this-challan').val());
                });

                $.ajax({
                    url: 'add_summary_to_draft.php',
                    type: 'POST',
                    data: {
                        work_order_id: work_order_id,
                        challan_id: challan_ids,
                        billing_terms_id: billing_terms_id,
                        narration: $('#as_narration').val(),
                        bill_entry_id: <?php echo (int)$bill_entry_id; ?>,
                        temp_id: temp_id,
                        work_order_detail_id: wod_ids,
                        this_bill_qty: this_challans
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
                if (!formEl.reportValidity()) {
                    return;
                }
                $btn.prop('disabled', true);
                $.ajax({
                    url: 'check_bill_submit.php',
                    type: 'POST',
                    data: { work_order_id: $('#work_order_id').val(), bill_entry_id: null },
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
                if (!formEl.reportValidity()) {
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

            updateTotals();

            if (!isEditMode) {
                $('#add-summary-btn').prop('disabled', !$('#work_order_id').val());
                $('#add-charges-btn').prop('disabled', !$('#work_order_id').val());
            }
        });
    </script>
</body>

</html>