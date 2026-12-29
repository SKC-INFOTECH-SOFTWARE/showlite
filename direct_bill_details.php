<?php
include "./config/db.php";
include "./config/session.php";
include_once "./config/format_helpers.php";
include "./config/globals.php";
include "./config/direct_bill_helpers.php";

$alert_message = '';
$alert_type = '';
$bill_entry_data = null;
$bill_details_data = [];
$challan_data = [];

if (isset($_SESSION['alert_message'])) {
    $alert_message = htmlspecialchars($_SESSION['alert_message']);
    $alert_type = $_SESSION['alert_type'];
    unset($_SESSION['alert_message'], $_SESSION['alert_type']);
}

$bill_entry_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$edit_mode = isset($_GET['edit']) && $_GET['edit'] === 'true';

if (!$bill_entry_id) {
    header("Location: bill_register_report.php");
    exit;
}

$stmt = $conn->prepare("SELECT * FROM bill_entries WHERE bill_entry_id = ? AND bill_through = 'DIRECT'");
$stmt->bind_param("i", $bill_entry_id);
$stmt->execute();
$bill_entry_data = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$bill_entry_data) {
    header("Location: bill_register_report.php");
    exit;
}

$stmt = $conn->prepare("SELECT * FROM bill_entry_details WHERE bill_entry_id = ?");
$stmt->bind_param("i", $bill_entry_id);
$stmt->execute();
$bill_details_data = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$stmt = $conn->prepare("SELECT bill_entry_direct_challan_id, bill_entry_id, challan_id, challan_no, challan_date, challan_sets FROM bill_entry_direct_challan WHERE bill_entry_id = ?");
$stmt->bind_param("i", $bill_entry_id);
$stmt->execute();
$challan_data = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// What each connected challan is (its type) and what it is linked to, read live from the challan.
$challan_info = direct_bill_challan_info($conn, array_column($challan_data, 'challan_id'));
foreach ($challan_data as &$cd) {
    $info = $challan_info[(int)$cd['challan_id']] ?? [];
    $cd['challan_for'] = $info['challan_for'] ?? '';
    $cd['link_text'] = direct_bill_challan_link_text($info);
}
unset($cd);

// GST switch: a bill with IGST saved shows IGST; one with CGST/SGST shows CGST + SGST; a bill with no
// tax yet follows its client's state code (19 = CGST + SGST, anything else IGST).
$client_state_codes = direct_bill_client_state_codes($conn);
if ((float)($bill_entry_data['igst_value'] ?? 0) > 0 && (float)($bill_entry_data['cgst_value'] ?? 0) + (float)($bill_entry_data['sgst_value'] ?? 0) == 0) {
    $gst_inter_initial = true;
} elseif ((float)($bill_entry_data['cgst_value'] ?? 0) + (float)($bill_entry_data['sgst_value'] ?? 0) + (float)($bill_entry_data['utgst_value'] ?? 0) > 0) {
    $gst_inter_initial = false;
} else {
    $sc = $client_state_codes[(int)($bill_entry_data['client_id'] ?? 0)] ?? '';
    $gst_inter_initial = !($sc === '' || $sc === '19');
}

$auto_bill_no = $bill_entry_data['bill_no'] ?? '';
$view_mode = !$edit_mode;

if ($edit_mode && isset($_POST['submit'])) {
    try {
        $conn->begin_transaction();
        $bill_date = htmlspecialchars($_POST['bill_date']);
        $client_id = (int)$_POST['client_id'];
        $site_id = (int)$_POST['site_id'];
        $direct_order_no = htmlspecialchars($_POST['direct_order_no']);
        $bill_header_id = (int)$_POST['bill_header_id'];
        $note_line_1 = htmlspecialchars($_POST['note_line_1']);
        $note_line_2 = htmlspecialchars($_POST['note_line_2']);
        $note_line_3 = htmlspecialchars($_POST['note_line_3']);
        $taxable_value_for_gst = (float)$_POST['taxable_value_for_gst'];
        $cgst_value = (float)$_POST['cgst_value'];
        $sgst_value = (float)$_POST['sgst_value'];
        $igst_value = (float)$_POST['igst_value'];
        $utgst_value = (float)$_POST['utgst_value'];

        // GST split is decided by the GST switch (CGST + SGST, or IGST) and worked out here from the
        // taxable value, not trusted from the browser.
        $gst_rates = direct_bill_gst_rates($conn, ($_POST['gst_mode'] ?? '') === 'INTER');
        $cgst_value = round($taxable_value_for_gst * $gst_rates['cgst'] / 100, 2);
        $sgst_value = round($taxable_value_for_gst * $gst_rates['sgst'] / 100, 2);
        $igst_value = round($taxable_value_for_gst * $gst_rates['igst'] / 100, 2);
        $utgst_value = round($taxable_value_for_gst * $gst_rates['utgst'] / 100, 2);

        // The bill's challans travel with the form (challan_id[]). They are checked against the database
        // here -- right client and site, direct-billable, not on another bill -- and replace the saved list.
        // (Without the marker field the challan list is left exactly as it is.)
        $challan_rows = null;
        $direct_challan_total_sets = (float)($bill_entry_data['direct_challan_total_sets'] ?? 0);
        if (isset($_POST['challans_posted'])) {
            $posted_challan_ids = isset($_POST['challan_id']) && is_array($_POST['challan_id']) ? $_POST['challan_id'] : [];
            $challan_rows = direct_bill_validate_challans($conn, $client_id, $site_id, $posted_challan_ids, $bill_entry_id);
            $direct_challan_total_sets = 0.0;
            foreach ($challan_rows as $cr) {
                $direct_challan_total_sets += $cr['sets'];
            }
        }

        $stmt = $conn->prepare("UPDATE bill_entries SET bill_date=?, client_id=?, site_id=?, direct_order_no=?, bill_header_id=?, note_line_1=?, note_line_2=?, note_line_3=?, taxable_value_for_gst=?, cgst_value=?, sgst_value=?, igst_value=?, utgst_value=?, direct_challan_total_sets=? WHERE bill_entry_id=?");
        $stmt->bind_param(
            "siisisssddddddi",
            $bill_date,
            $client_id,
            $site_id,
            $direct_order_no,
            $bill_header_id,
            $note_line_1,
            $note_line_2,
            $note_line_3,
            $taxable_value_for_gst,
            $cgst_value,
            $sgst_value,
            $igst_value,
            $utgst_value,
            $direct_challan_total_sets,
            $bill_entry_id
        );
        $stmt->execute();
        $stmt->close();

        if ($challan_rows !== null) {
            $stmt = $conn->prepare("DELETE FROM bill_entry_direct_challan WHERE bill_entry_id = ?");
            $stmt->bind_param("i", $bill_entry_id);
            $stmt->execute();
            $stmt->close();
            $stmt = $conn->prepare("INSERT INTO bill_entry_direct_challan (bill_entry_id, challan_id, challan_no, challan_date, challan_sets) VALUES (?, ?, ?, ?, ?)");
            foreach ($challan_rows as $cr) {
                $stmt->bind_param("iissd", $bill_entry_id, $cr['challan_id'], $cr['challan_no'], $cr['challan_date'], $cr['sets']);
                $stmt->execute();
            }
            $stmt->close();
        }

        $stmt = $conn->prepare("DELETE FROM bill_entry_details WHERE bill_entry_id = ?");
        $stmt->bind_param("i", $bill_entry_id);
        $stmt->execute();
        $stmt->close();

        $stmt_details = $conn->prepare("INSERT INTO `bill_entry_details` (`bill_entry_id`, `width`, `height`, `description`, `unit_rate`, `quantity`, `value`, `row_type`) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $row_types = $_POST['row_type'] ?? [];
        $non_item_row_types = ['ADDITIONAL_CHARGE', 'DISCOUNT'];
        foreach ($_POST['value'] as $index => $value) {
            $row_type = isset($row_types[$index]) && in_array($row_types[$index], $non_item_row_types, true)
                ? $row_types[$index]
                : 'ITEM';

            // Width / height are free text (numbers, letters) and may be blank.
            $width = direct_bill_clean_dim($_POST['width'][$index] ?? '');
            $height = direct_bill_clean_dim($_POST['height'][$index] ?? '');
            $description = htmlspecialchars($_POST['description'][$index] ?? '');
            $unit_rate = (float)($_POST['unit_rate'][$index] ?? 0);
            $quantity = (float)($_POST['quantity'][$index] ?? 0);
            $value = (float)($_POST['value'][$index] ?? 0);

            // Additional-charge/discount rows only ever collect description + amount from the
            // user; enforce the rest server-side regardless of what the (hidden) client fields
            // say, and re-derive the sign from row_type rather than trusting the client's sign.
            // Same rules as direct_bill_entry.php.
            if (in_array($row_type, $non_item_row_types, true)) {
                if ($description === '') {
                    $label = $row_type === 'DISCOUNT' ? 'Discount' : 'Additional charge';
                    throw new Exception("{$label} row #" . ($index + 1) . " is missing a description.");
                }
                $width = '';
                $height = '';
                $quantity = 1;
                $unit_rate = 0;
                $value = $row_type === 'DISCOUNT' ? -abs($value) : abs($value);
            }

            $stmt_details->bind_param(
                "isssddds",
                $bill_entry_id,
                $width,
                $height,
                $description,
                $unit_rate,
                $quantity,
                $value,
                $row_type
            );
            $stmt_details->execute();
        }
        $stmt_details->close();

        $conn->commit();
        $_SESSION['alert_message'] = "Bill entry successfully updated!";
        $_SESSION['alert_type'] = "success";
        header("Location: direct_bill_details.php?id=" . $bill_entry_id);
        exit;
    } catch (Exception $e) {
        app_log_exception($e);
        $conn->rollback();
        error_log("Error: " . $e->getMessage() . " | SQL Error: " . $conn->error);
        $_SESSION['alert_message'] = "Error: " . htmlspecialchars($e->getMessage());
        $_SESSION['alert_type'] = "danger";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Direct Bill Details</title>
    <?php include "./plugins/header_links.php"; ?>
    <style>
        body { margin: 0; }
        table { width: 100%; border-collapse: collapse; border: 1px solid #9da0a3; }
        td { border: 1px solid #9da0a3 !important; text-align: left; font-size: 15px !important; vertical-align: middle; }
        th { border: 1px solid #9da0a3 !important; text-align: center; font-size: 15px !important; background-color: #507596 !important; color: white !important; }
        tbody tr:nth-child(even) { background-color: rgba(0, 0, 0, 0.05) !important; }
        tbody tr:hover { background-color: rgba(0, 0, 0, 0.1) !important; }
        .grand-total { font-weight: bold !important; background-color: #507596 !important; color: white !important; }
        button:not(.swal2-styled):not(.action-btn):not(.btn-close) { font-size: 15px !important; padding: 1px 3px !important; margin: 0 !important; border: none !important; cursor: pointer !important; border-radius: 2px !important; }
        .btn-add { background-color: rgb(0, 185, 62) !important; color: white !important; box-shadow: 0 2px 4px rgba(0, 0, 0, 0.5) !important; }
        .btn-add:hover { background-color: rgb(2, 126, 53) !important; color: white !important; }
        #workDetailsTable thead th:last-child { padding: 0 !important; }
        #workDetailsTable thead th:last-child .btn-add {
            width: 100% !important;
            height: 100% !important;
            min-height: 24px !important;
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
            border-radius: 0 !important;
        }
        .btn-remove { background-color: transparent !important; color: #c82333 !important; box-shadow: none !important; }
        .btn-remove:hover { background-color: rgba(200, 35, 51, 0.1) !important; color: #8f1420 !important; }
        /* ---------- Additional Charges / Discount rows, same as direct_bill_entry.php ---------- */
        .btn-charges.action-btn { background-color: #6f42c1 !important; color: white !important; box-shadow: 0 2px 4px rgba(0, 0, 0, 0.5) !important; padding: 8px 18px !important; font-size: 15px !important; }
        .btn-charges.action-btn:hover { background-color: #5a349c !important; color: white !important; }
        .btn-discount.action-btn { background-color: #c82333 !important; color: white !important; box-shadow: 0 2px 4px rgba(0, 0, 0, 0.5) !important; padding: 8px 18px !important; font-size: 15px !important; }
        .btn-discount.action-btn:hover { background-color: #a51c2a !important; color: white !important; }
        #workDetailsTable tbody tr.additional-charge-row td:last-child,
        #workDetailsTable tbody tr.discount-row td:last-child { text-align: center !important; }
        #workDetailsTable tr.additional-charge-row td.ac-merged-cell,
        #workDetailsTable tr.discount-row td.ac-merged-cell {
            background-color: #eef1f4 !important; text-align: center !important; color: #8a8f96 !important; font-size: 12px !important; font-style: italic !important;
        }
        #workDetailsTable tr.additional-charge-row td.ac-label-cell,
        #workDetailsTable tr.discount-row td.ac-label-cell { text-align: center !important; font-weight: 700 !important; font-size: 14px !important; }
        #workDetailsTable tr.additional-charge-row td.ac-label-cell { background-color: #f1eafc !important; color: #6f42c1 !important; }
        #workDetailsTable tr.discount-row td.ac-label-cell { background-color: #fceaec !important; color: #c82333 !important; }
        #workDetailsTable tr.additional-charge-row .charge_description,
        #workDetailsTable tr.discount-row .charge_description { background-color: #fff !important; text-align: left !important; }
        #workDetailsTable tr.additional-charge-row .value,
        #workDetailsTable tr.discount-row .charge_value { background-color: #fff !important; }
        .form-control, .form-select { font-size: 15px !important; padding: 5px !important; }
        .card-body { padding: 5px !important; }
        .app-content { padding: 5px !important; }
        .form-label { font-size: 15px !important; margin-bottom: 1px !important; font-weight: 700 !important; }
        .mb-2 { margin-bottom: 5px !important; }
        h5 { font-size: 16px !important; margin: 5px 0 !important; font-weight: 600 !important; }
        .btn-success { background-color: rgb(0, 185, 62) !important; color: white !important; padding: 5px 10px !important; box-shadow: 0 2px 4px rgba(0, 0, 0, 0.5) !important; }
        .btn-success:hover { background-color: rgb(2, 126, 53) !important; color: white !important; }
        .btn-success:disabled { background-color: #9ec9ab !important; color: #eee !important; cursor: not-allowed !important; box-shadow: none !important; }
        .btn-primary { background-color: #507596 !important; color: white !important; padding: 5px 10px !important; }
        .btn-primary:hover { background-color: #3d5a75 !important; color: white !important; }
        /* Print button on the view-mode toolbar: real Bootstrap primary blue, distinct from the
           page-wide steel-blue .btn-primary override above. Matches wo_bill_details.php. */
        .btn-print-final { background-color: #0d6efd !important; border-color: #0d6efd !important; color: white !important; padding: 5px 10px !important; }
        .btn-print-final:hover { background-color: #0b5ed7 !important; border-color: #0a58ca !important; color: white !important; }
        .btn-danger { background-color: rgb(243, 3, 27) !important; color: white !important; padding: 5px 10px !important; box-shadow: 0 2px 4px rgba(0, 0, 0, 0.5) !important; }
        .btn-danger:hover { background-color: rgb(218, 1, 8) !important; color: white !important; }
        input:focus, select:focus, textarea:focus { border-color: #507596 !important; box-shadow: 0 0 0 2px rgba(80, 117, 150, 0.25) !important; }
        input[readonly], textarea[readonly], select[readonly] { background-color: #eef1f4 !important; color: #6c757d !important; }

        /* Description column textarea in the item table: kill the default UA textarea
           padding/border/margin so it sits flush inside its td, matching the tight look
           of the Width/Height/Rate/Qty/Value <input> cells beside it. */
        #dynamicRows td textarea.description {
            box-sizing: border-box !important;
            display: block !important;
            width: 100% !important;
            margin: 0 !important;
            padding: 4px 6px !important;
            border: none !important;
            resize: none !important;
        }
        .table-container { max-height: 260px !important; overflow-y: scroll !important; scrollbar-width: none !important; }
        /* the bill's item table shows every row - no inner scroll box */
        .table-container:has(> #workDetailsTable) { max-height: none !important; overflow-y: visible !important; }
        thead tr { position: sticky; top: 0; z-index: 2; }
        tfoot td { position: sticky; bottom: 0; z-index: 2; background-color: #507596 !important; color: white !important; }
        .alert { position: relative; z-index: 1000; }
        .modal-table-container { max-height: 300px !important; overflow-y: auto !important; }
        .modal-table-container thead th { position: sticky; top: 0; z-index: 2; }
        .modal-table-container tfoot td { position: sticky; bottom: 0; z-index: 2; background-color: #507596 !important; color: white !important; }

        /* Header info table (Bill No / Date / Client / Site / Direct Order), matches wo_bill_entry.php pattern */
        .header-info-table td { padding: 4px 8px !important; vertical-align: middle !important; }
        .header-info-table .label-cell { background-color: #f1f3f5 !important; font-weight: 700; font-size: 14px !important; white-space: nowrap; }

        /* Taxable Value/GST/This Bill Value summary table, matches wo_bill_entry.php pattern */
        .value-summary-table .value-label { font-size: 15px !important; font-weight: 600 !important; text-align: right !important; padding: 5px 10px !important; }
        .value-summary-table .value-cell { padding: 3px !important; }
        .value-summary-table .value-cell input { width: 100% !important; font-size: 15px !important; font-weight: 700 !important; text-align: right !important; padding: 4px 8px !important; }
        .value-summary-table tr.grand-total td.value-label { background-color: #507596 !important; color: #ffffff !important; }
        .value-summary-table tr.grand-total td.value-cell input { background-color: #fff !important; color: #000 !important; }
        .value-summary-table tr:not(.grand-total) td.value-label { color: #212529 !important; background-color: #fff !important; }

        /* Main action buttons (Add Row / Submit / Reset), matches wo_bill_entry.php pattern */
        .action-btn { font-size: 15px !important; padding: 8px 18px !important; border: none !important; border-radius: 5px !important; cursor: pointer !important; display: inline-flex !important; align-items: center !important; gap: 8px !important; }

        /* ---------- Item table + summary table: one shared column grid ---------- */
        /* Both tables use a fixed layout with the same column widths, and every number input in the
           RATE / QTY / VALUE columns (items, charges, discounts, totals, taxes) has the same cell
           padding, border and inner padding, so all figures end at exactly the same right edge. */
        #workDetailsTable, .value-summary-table { table-layout: fixed !important; }
        #workDetailsTable thead th.th-right { text-align: right !important; padding-right: 11px !important; }
        #workDetailsTable thead th { padding-top: 4px; padding-bottom: 4px; }
        #workDetailsTable tbody td { padding: 3px !important; }
        #workDetailsTable tbody td.row-number { padding: 3px 0 !important; }
        #dynamicRows td input[type="text"],
        .value-summary-table .value-cell input {
            box-sizing: border-box !important;
            width: 100% !important;
            height: 30px !important;
            border: 1px solid #9da0a3 !important;
            border-radius: 3px !important;
            padding: 4px 8px !important;
            margin: 0 !important;
            background-clip: padding-box;
        }
        #dynamicRows td input.unit_rate,
        #dynamicRows td input.quantity,
        #dynamicRows td input.value,
        #dynamicRows td input.value-show,
        #dynamicRows td input.charge_value,
        .value-summary-table .value-cell input { text-align: right !important; }
        .value-summary-table .value-cell { padding: 3px !important; }
        .value-summary-table .value-label { vertical-align: middle; }

        /* GST switch: CGST + SGST  <->  IGST */
        .gst-switch-wrap { display: inline-flex; align-items: center; gap: 10px; }
        .gst-switch-wrap .gst-opt { font-size: 14px; font-weight: 600; color: #8a8f96; }
        .gst-switch-wrap .gst-opt.active { color: #507596; font-weight: 700; }
        .gst-switch-wrap .form-switch { padding: 0 !important; margin: 0 !important; min-height: 0; display: inline-flex; }
        .gst-switch-wrap .form-check-input { float: none !important; margin: 0 !important; width: 2.6em; height: 1.3em; cursor: pointer; }
        .gst-switch-wrap .form-check-input:checked { background-color: #507596 !important; border-color: #507596 !important; }
        .gst-switch-wrap .form-check-input:disabled { cursor: not-allowed; opacity: .7; }

        /* Challan numbers are links to the challan: no underline, ever. */
        a.challan-link, a.challan-link:hover, a.challan-link:focus, a.challan-link:visited { text-decoration: none !important; }
        a.challan-link { color: #0d6efd; font-weight: 600; }
        a.challan-link:hover { color: #0a58ca; }

        /* ---------- Direct Challan modal: same theme as the order-summary modals ---------- */
        #challanModal .modal-content { border: none !important; border-radius: 6px !important; box-shadow: 0 8px 30px rgba(0, 0, 0, 0.25) !important; overflow: visible; }
        #challanModal .modal-header { border-radius: 6px 6px 0 0 !important; }
        #challanModal .modal-footer { border-radius: 0 0 6px 6px !important; }
        /* Select Challan: dropdown with a tick box per challan; it stays open while ticking */
        #challanModal .dc-picker .dc-toggle { width: 100% !important; text-align: left !important; font-size: 15px !important; padding: 5px 32px 5px 8px !important; border: 1px solid #9da0a3 !important; border-radius: 4px !important; background-color: #fff; }
        #challanModal .dc-picker .dc-toggle:focus { border-color: #507596 !important; box-shadow: 0 0 0 2px rgba(80, 117, 150, 0.25) !important; }
        #challanModal .dc-picker .dc-menu { width: 100%; max-height: 260px; overflow-y: auto; padding: 0; margin: 0; border: 1px solid #9da0a3; border-radius: 4px; box-shadow: 0 6px 18px rgba(0, 0, 0, 0.2); }
        #challanModal .dc-picker .dc-option { display: flex; align-items: flex-start; gap: 10px; margin: 0; padding: 7px 10px; font-size: 15px; cursor: pointer; border-bottom: 1px solid #e9ecef; }
        #challanModal .dc-picker .dc-option:last-child { border-bottom: none; }
        #challanModal .dc-picker .dc-option:hover { background-color: #eef1f4; }
        #challanModal .dc-picker .dc-option:has(input:checked) { background-color: #e3ebf2; font-weight: 600; }
        #challanModal .dc-picker .dc-option input { flex: none; width: 17px; height: 17px; margin: 3px 0 0 0; cursor: pointer; accent-color: #507596; }
        #challanModal .dc-picker .dc-msg { padding: 10px; font-size: 14px; color: #6c757d; font-style: italic; }
        #challanModal .modal-header { background-color: #507596 !important; border-bottom: none !important; padding: 14px 20px !important; }
        #challanModal .modal-title { color: #ffffff !important; font-size: 16px !important; font-weight: 700 !important; display: flex; align-items: center; gap: 8px; margin: 0 !important; }
        #challanModal .modal-body { padding: 18px 20px !important; background-color: #fbfcfd !important; }
        #challanModal .modal-footer { padding: 12px 20px !important; background-color: #fbfcfd !important; border-top: 1px solid #e9ecef !important; }
        #challanModal .header-info-table { width: 100%; border: 1px solid #9da0a3 !important; table-layout: fixed; }
        #challanModal .header-info-table td { border: 1px solid #9da0a3 !important; padding: 5px 8px !important; font-size: 15px !important; }
        #challanModal .header-info-table td.label-cell { background-color: #f1f3f5 !important; font-weight: 700; font-size: 14px !important; }
        #challanModal .header-info-table td.dc-value { background-color: #ffffff !important; font-weight: 600; }
        #challanModal .dc-hint { font-size: 12px; color: #6c757d; margin: 6px 0 0 0; }
        #challanModal .dc-section-title { font-size: 14px; font-weight: 700; color: #507596; margin: 14px 0 6px 0; text-transform: uppercase; letter-spacing: .03em; }
        #challanDetailsTable { width: 100% !important; table-layout: fixed !important; border-collapse: collapse !important; border: 1px solid #9da0a3 !important; }
        #challanDetailsTable th, #challanDetailsTable td { border: 1px solid #9da0a3 !important; padding: 6px 8px !important; font-size: 14px !important; vertical-align: middle; overflow-wrap: anywhere; }
        #challanDetailsTable thead th { background-color: #507596 !important; color: #ffffff !important; text-align: center; }
        #challanDetailsTable th.text-end, #challanDetailsTable td.text-end { text-align: right !important; }
        #challanDetailsTable th.text-start, #challanDetailsTable td.text-start { text-align: left !important; }
        #challanDetailsTable th.text-center, #challanDetailsTable td.text-center { text-align: center !important; }
        #challanDetailsTable tbody tr:nth-child(even) { background-color: rgba(0, 0, 0, 0.05); }
        #challanDetailsTable tbody tr:hover { background-color: rgba(0, 0, 0, 0.1); }
        #challanDetailsTable input.this_challan { border: none !important; background: transparent !important; width: 100% !important; text-align: right !important; padding: 0 !important; }
        #challanDetailsTable .btn-remove { border: none !important; background: transparent !important; color: #dc3545 !important; cursor: pointer !important; }
        #challanDetailsTable .empty-row td { text-align: center !important; color: #6c757d; font-style: italic; padding: 18px 8px !important; }
        #challanDetailsTable tfoot td { background-color: #507596 !important; color: #ffffff !important; }
        #challanDetailsTable tfoot td.value-label { text-align: right !important; font-size: 15px !important; font-weight: 700; }
        #challanDetailsTable tfoot td input { background-color: #ffffff !important; color: #000 !important; padding: 4px 8px !important; border: 1px solid #9da0a3 !important; border-radius: 3px !important; text-align: right !important; font-weight: 700 !important; width: 100% !important; box-sizing: border-box; }

        /* Connected challans card (direct_bill_details.php) */
        #connectedChallansTable { width: 100%; table-layout: fixed; border-collapse: collapse; border: 1px solid #9da0a3; }
        #connectedChallansTable th, #connectedChallansTable td { border: 1px solid #9da0a3 !important; padding: 6px 8px !important; font-size: 15px !important; overflow-wrap: anywhere; }
        #connectedChallansTable thead th { background-color: #507596 !important; color: #fff !important; text-align: center; }
        #connectedChallansTable tfoot td { background-color: #507596 !important; color: #fff !important; font-weight: 700; }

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
        /* This Challan (Sets): row numbers and the Total share one right edge (8px cell + 1px border + 8px padding) */
        #connectedChallansTable td.text-end, #connectedChallansTable tfoot td:last-child { padding-right: 17px !important; }
        #challanDetailsTable input.this_challan { padding: 0 9px 0 0 !important; }
        #dynamicRows td input.value-show { background-color: #fff !important; color: #212529 !important; }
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
                                <?php if ($edit_mode): ?><input type="hidden" name="challans_posted" value="1"><?php endif; ?>
                                <?php if ($alert_message): ?>
                                    <div class="alert alert-<?php echo $alert_type; ?> alert-dismissible fade show d-flex align-items-center justify-content-between" role="alert" style="padding-right: 2.5rem;">
                                        <div><?php echo $alert_message; ?></div>
                                        <button type="button" class="btn-close ms-2" data-bs-dismiss="alert" aria-label="Close"></button>
                                    </div>
                                <?php endif; ?>
                                <div class="card mb-2">
                                    <div class="card-body">
                                        <table class="header-info-table mb-2">
                                            <tbody>
                                                <tr>
                                                    <td class="label-cell" style="width:9%;">Bill No <span class="text-danger">*</span></td>
                                                    <td style="width:16%;"><input style="font-size: 15px !important;" type="text" class="form-control form-control-sm" id="bill_no" name="bill_no" value="<?php echo htmlspecialchars($auto_bill_no); ?>" autocomplete="off" <?php echo $view_mode ? 'readonly' : 'required'; ?>></td>
                                                    <td class="label-cell" style="width:9%;">Client <span class="text-danger">*</span></td>
                                                    <td style="width:22%;">
                                                        <select class="form-select form-select-sm" id="client_id" name="client_id" <?php echo $view_mode ? 'disabled' : 'required'; ?>>
                                                            <option value="">Select Client</option>
                                                            <?php
                                                            $stmt = $conn->prepare("SELECT * FROM client_master WHERE 1");
                                                            $stmt->execute();
                                                            $result = $stmt->get_result();
                                                            while ($row = $result->fetch_assoc()) {
                                                                $selected = $bill_entry_data['client_id'] == $row['client_id'] ? 'selected' : '';
                                                                echo "<option value='" . htmlspecialchars($row['client_id']) . "' $selected>" . htmlspecialchars($row['name']) . "</option>";
                                                            }
                                                            $stmt->close();
                                                            ?>
                                                        </select>
                                                    </td>
                                                    <td class="label-cell" style="width:12%;">Description On Bill <span class="text-danger">*</span></td>
                                                    <td>
                                                        <select class="form-select form-select-sm" id="bill_header_id" name="bill_header_id" <?php echo $view_mode ? 'disabled' : 'required'; ?>>
                                                            <option value="">Select Description</option>
                                                            <?php
                                                            $stmt = $conn->prepare("SELECT * FROM bill_header_master WHERE 1");
                                                            $stmt->execute();
                                                            $result = $stmt->get_result();
                                                            while ($row = $result->fetch_assoc()) {
                                                                $selected = $bill_entry_data['bill_header_id'] == $row['bill_header_id'] ? 'selected' : '';
                                                                echo "<option value='" . htmlspecialchars($row['bill_header_id']) . "' $selected>" . htmlspecialchars($row['bill_header']) . "</option>";
                                                            }
                                                            $stmt->close();
                                                            ?>
                                                        </select>
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td class="label-cell">Bill Date <span class="text-danger">*</span></td>
                                                    <td><input style="font-size: 15px !important;" type="date" class="form-control form-control-sm text-start" id="bill_date" name="bill_date" value="<?php echo htmlspecialchars($bill_entry_data['bill_date'] ?? ''); ?>" <?php echo $view_mode ? 'readonly' : 'required'; ?>></td>
                                                    <td class="label-cell">Site <span class="text-danger">*</span></td>
                                                    <td>
                                                        <select class="form-select form-select-sm" id="site_id" name="site_id" <?php echo $view_mode ? 'disabled' : 'required'; ?>>
                                                            <option value="">Select Site</option>
                                                            <?php
                                                            $stmt = $conn->prepare("SELECT * FROM site_master WHERE client_id = ?");
                                                            $stmt->bind_param("i", $bill_entry_data['client_id']);
                                                            $stmt->execute();
                                                            $result = $stmt->get_result();
                                                            while ($row = $result->fetch_assoc()) {
                                                                $selected = $bill_entry_data['site_id'] == $row['site_id'] ? 'selected' : '';
                                                                echo "<option value='" . htmlspecialchars($row['site_id']) . "' $selected>" . htmlspecialchars($row['site_name']) . "</option>";
                                                            }
                                                            $stmt->close();
                                                            ?>
                                                        </select>
                                                    </td>
                                                    <td class="label-cell"></td>
                                                    <td></td>
                                                </tr>
                                                <tr>
                                                    <td class="label-cell">Bill Through <span class="text-danger">*</span></td>
                                                    <td><input style="font-size: 15px !important;" type="text" class="form-control form-control-sm" id="bill_through" name="bill_through" value="DIRECT" readonly></td>
                                                    <td class="label-cell">Direct Order No. <span class="text-danger">*</span></td>
                                                    <td><input style="font-size: 15px !important;" type="text" class="form-control form-control-sm" id="direct_order_no" name="direct_order_no" value="<?php echo htmlspecialchars($bill_entry_data['direct_order_no'] ?? ''); ?>" autocomplete="off" <?php echo $view_mode ? 'readonly' : 'required'; ?>></td>
                                                    <td colspan="2">
                                                        <button type="button" id="direct_challan_btn" class="btn btn-primary action-btn w-100 justify-content-center"><i class="fa-solid fa-truck"></i> DIRECT CHALLAN CONNECTED IN THIS BILL <span class="badge bg-light text-dark" id="dc_count"><?php echo count($challan_data); ?></span></button>
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                    <div class="card-body">
                                        <div id="connectedChallansCard" class="mb-2">
                                            <h5><i class="fa-solid fa-truck"></i> Connected Challans</h5>
                                            <table id="connectedChallansTable">
                                                <colgroup>
                                                    <col style="width:5%">
                                                    <col style="width:20%">
                                                    <col style="width:12%">
                                                    <col style="width:27%">
                                                    <col style="width:24%">
                                                    <col style="width:12%">
                                                </colgroup>
                                                <thead>
                                                    <tr>
                                                        <th>#</th>
                                                        <th style="text-align:left !important;">Challan No</th>
                                                        <th>Date</th>
                                                        <th style="text-align:left !important;">Challan For</th>
                                                        <th style="text-align:left !important;">Reference / Linked To</th>
                                                        <th style="text-align:right !important;">Sets</th>
                                                    </tr>
                                                </thead>
                                                <tbody id="connectedChallansBody">
                                                    <?php $cc_total = 0.0; ?>
                                                    <?php if (!empty($challan_data)): ?>
                                                        <?php foreach ($challan_data as $i => $challan): $cc_total += (float)$challan['challan_sets']; ?>
                                                            <tr>
                                                                <td class="text-center"><?php echo $i + 1; ?></td>
                                                                <td><a class="challan-link" href="challan_details.php?id=<?php echo (int)$challan['challan_id']; ?>" target="_blank" rel="noopener"><?php echo htmlspecialchars($challan['challan_no']); ?></a></td>
                                                                <td class="text-center"><?php echo $challan['challan_date'] ? date('d/m/Y', strtotime($challan['challan_date'])) : ''; ?></td>
                                                                <td><?php echo htmlspecialchars($challan['challan_for'] ?: '—'); ?></td>
                                                                <td><?php echo htmlspecialchars($challan['link_text'] ?: '—'); ?></td>
                                                                <td class="text-end"><?php echo number_format((float)$challan['challan_sets'], 2); ?></td>
                                                            </tr>
                                                        <?php endforeach; ?>
                                                    <?php else: ?>
                                                        <tr class="cc-empty"><td colspan="6" class="text-center text-muted fst-italic" style="padding:14px 8px !important;">No challans are connected to this bill.</td></tr>
                                                    <?php endif; ?>
                                                </tbody>
                                                <tfoot>
                                                    <tr>
                                                        <td colspan="5" style="text-align:right;">Total Sets</td>
                                                        <td style="text-align:right;" id="cc_total"><?php echo number_format($cc_total, 2); ?></td>
                                                    </tr>
                                                </tfoot>
                                            </table>
                                            <?php if ($edit_mode): ?>
                                                <p class="text-muted mb-0 mt-1" style="font-size:12px;">To add or remove challans, use <b>DIRECT CHALLAN CONNECTED IN THIS BILL</b> above. The change is saved with <b>Update Bill</b>.</p>
                                            <?php endif; ?>
                                        </div>
                                        <?php if ($edit_mode): ?>
                                            <div class="d-flex gap-2 mb-2 justify-content-end">
                                                <button type="button" id="addChargeRow" class="btn btn-charges action-btn"><i class="fa-solid fa-plus"></i> Additional Charges</button>
                                                <button type="button" id="addDiscountRow" class="btn btn-discount action-btn"><i class="fa-solid fa-minus"></i> Discount</button>
                                            </div>
                                        <?php endif; ?>
                                        <div class="table-container">
                                            <table id="workDetailsTable">
                                                <thead>
                                                    <tr>
                                                        <th style="width:3%;">#</th>
                                                        <th style="width:8%;">WIDTH <span style="text-transform:none;">(mm)</span></th>
                                                        <th style="width:3%;">X</th>
                                                        <th style="width:8%;">HEIGHT <span style="text-transform:none;">(mm)</span></th>
                                                        <th style="width:38%;">DESCRIPTION</th>
                                                        <th class="th-right" style="width:12%;">RATE (Rs.)</th>
                                                        <th class="th-right" style="width:12%;">QTY (Sets)</th>
                                                        <th class="th-right" style="width:13%;">VALUE (Rs.)</th>
                                                        <th style="width:3%;">
                                                            <?php if ($edit_mode): ?>
                                                                <button type="button" id="addRow" class="btn-add" title="Add row"><i class="fa-solid fa-plus"></i></button>
                                                            <?php endif; ?>
                                                        </th>
                                                    </tr>
                                                </thead>
                                                <tbody id="dynamicRows">
                                                    <?php foreach ($bill_details_data as $index => $detail): ?>
                                                        <?php
                                                        $row_type = $detail['row_type'] ?? 'ITEM';
                                                        if ($row_type === 'ADDITIONAL_CHARGE' || $row_type === 'DISCOUNT'):
                                                            // Same markup as buildChargeRowHtml() in direct_bill_entry.php, pre-filled.
                                                            $is_discount = $row_type === 'DISCOUNT';
                                                            $row_value = (float)$detail['value'];
                                                        ?>
                                                        <tr class="dynamic-row <?php echo $is_discount ? 'discount-row' : 'additional-charge-row'; ?>">
                                                            <td class="row-number text-center"><?php echo $index + 1; ?></td>
                                                            <td colspan="3" class="ac-label-cell"><?php echo $is_discount ? 'DISCOUNT' : 'ADDITIONAL CHARGE'; ?>
                                                                <input type="hidden" class="width" name="width[]" value="0">
                                                                <input type="hidden" class="height" name="height[]" value="0">
                                                            </td>
                                                            <td><textarea style="width: 100% !important; font-size:15px !important;" class="description charge_description" name="description[]" rows="1" placeholder="<?php echo $is_discount ? 'Enter discount description' : 'Enter charge description'; ?>" <?php echo $view_mode ? 'readonly' : 'required'; ?>><?php echo htmlspecialchars($detail['description']); ?></textarea></td>
                                                            <td colspan="2" class="ac-merged-cell">n/a
                                                                <input type="hidden" class="unit_rate" name="unit_rate[]" value="0">
                                                                <input type="hidden" class="quantity" name="quantity[]" value="1">
                                                            </td>
                                                            <?php if ($is_discount): ?>
                                                                <td><input type="text" style="width: 100% !important; font-size:15px !important; text-align:right !important;" step="0.01" class="charge_value" placeholder="Amount" value="<?php echo $view_mode ? inr_format(abs($row_value), 0) : number_format(abs($row_value), 2, '.', ''); ?>" <?php echo $view_mode ? 'readonly' : 'oninput="check_decimal(this);" required'; ?>>
                                                                    <input type="hidden" class="value" name="value[]" value="<?php echo number_format(-abs($row_value), 2, '.', ''); ?>"></td>
                                                            <?php else: ?>
                                                                <td><input type="text" style="width: 100% !important; font-size:15px !important; text-align:right !important;" step="0.01" class="value" name="value[]" placeholder="Amount" value="<?php echo $view_mode ? inr_format(abs($row_value), 0) : number_format(abs($row_value), 2, '.', ''); ?>" <?php echo $view_mode ? 'readonly' : 'oninput="check_decimal(this);" required'; ?>></td>
                                                            <?php endif; ?>
                                                            <td class="text-center">
                                                                <input type="hidden" class="row_type" name="row_type[]" value="<?php echo $row_type; ?>">
                                                                <?php if ($edit_mode): ?><button type="button" class="btn-remove" title="Remove row"><i class="fa-regular fa-trash-can"></i></button><?php endif; ?>
                                                            </td>
                                                        </tr>
                                                        <?php else: ?>
                                                        <tr class="dynamic-row item-row">
                                                            <td class="row-number text-center"><?php echo $index + 1; ?></td>
                                                            <td><input type="text" style="width: 100% !important; font-size:15px !important;" class="width" name="width[]" value="<?php echo htmlspecialchars(((string)$detail['width'] === '0') ? '' : $detail['width']); ?>" maxlength="20" autocomplete="off" <?php echo $view_mode ? 'readonly' : ''; ?>></td>
                                                            <td class="text-center">X</td>
                                                            <td><input type="text" style="width: 100% !important; font-size:15px !important;" class="height" name="height[]" value="<?php echo htmlspecialchars(((string)$detail['height'] === '0') ? '' : $detail['height']); ?>" maxlength="20" autocomplete="off" <?php echo $view_mode ? 'readonly' : ''; ?>></td>
                                                            <td><textarea style="width: 100% !important; font-size:15px !important;" class="description" name="description[]" rows="1" <?php echo $view_mode ? 'readonly' : ''; ?>><?php echo htmlspecialchars($detail['description']); ?></textarea></td>
                                                            <td><input type="text" style="width: 100% !important; font-size:15px !important; text-align:right !important;" step="0.01" class="unit_rate" name="unit_rate[]" value="<?php echo htmlspecialchars($detail['unit_rate']); ?>" maxlength="10" <?php echo $view_mode ? 'readonly' : 'oninput="check_decimal(this);" required'; ?>></td>
                                                            <td><input type="text" style="width: 100% !important; font-size:15px !important; text-align:right !important;" class="quantity" name="quantity[]" value="<?php echo htmlspecialchars($detail['quantity']); ?>" maxlength="10" <?php echo $view_mode ? 'readonly' : 'oninput="check_decimal(this);" required'; ?>></td>
                                                            <td><input type="text" style="width: 100% !important; font-size:15px !important; text-align:right !important;" class="value-show" value="<?php echo inr_format((float)$detail['value'], 0); ?>" readonly tabindex="-1"><input type="hidden" class="value" name="value[]" value="<?php echo htmlspecialchars($detail['value']); ?>"></td>
                                                            <td class="text-center">
                                                                <input type="hidden" class="row_type" name="row_type[]" value="ITEM">
                                                                <?php if ($edit_mode): ?><button type="button" class="btn-remove" title="Remove row"><i class="fa-regular fa-trash-can"></i></button><?php endif; ?>
                                                            </td>
                                                        </tr>
                                                        <?php endif; ?>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                        <table class="value-summary-table">
                                            <colgroup>
                                                <col style="width:3%">
                                                <col style="width:8%">
                                                <col style="width:3%">
                                                <col style="width:8%">
                                                <col style="width:38%">
                                                <col style="width:12%">
                                                <col style="width:12%">
                                                <col style="width:13%">
                                                <col style="width:3%">
                                            </colgroup>
                                            <tbody>
                                                <tr class="grand-total">
                                                    <td colspan="7" class="value-label">Taxable Value for GST</td>
                                                    <td class="value-cell"><input type="text" id="taxable_value_for_gst_show" value="<?php echo inr_format((float)(number_format((float)($bill_entry_data['taxable_value_for_gst'] ?? 0), 2, '.', '')), 0); ?>" readonly tabindex="-1"><input type="hidden" id="taxable_value_for_gst" name="taxable_value_for_gst" value="<?php echo number_format((float)($bill_entry_data['taxable_value_for_gst'] ?? 0), 2, '.', ''); ?>"></td>
                                                    <td></td>
                                                </tr>
                                                <?php
                                                $sql_bill_tax = "SELECT bill_header_tax_id, cgst, cgst_desc, sgst, sgst_desc, igst, igst_desc, utgst, utgst_desc FROM bill_header_tax_master WHERE is_active=1";
                                                $result_bill_tax = mysqli_query($conn, $sql_bill_tax);
                                                $row_bill_tax = mysqli_fetch_array($result_bill_tax);
                                                $cgst = $row_bill_tax['cgst'] ?? 0;
                                                $cgst_desc = $row_bill_tax['cgst_desc'] ?? '';
                                                $sgst = $row_bill_tax['sgst'] ?? 0;
                                                $sgst_desc = $row_bill_tax['sgst_desc'] ?? '';
                                                $igst = $row_bill_tax['igst'] ?? 0;
                                                $igst_desc = $row_bill_tax['igst_desc'] ?? '';
                                                $utgst = $row_bill_tax['utgst'] ?? 0;
                                                $utgst_desc = $row_bill_tax['utgst_desc'] ?? '';
                                                ?>
                                                <tr id="gst_switch_row">
                                                    <td colspan="7" class="value-label">
                                                        <span class="gst-switch-wrap">
                                                            <span>GST Type :</span>
                                                            <span class="gst-opt" id="gst_opt_intra">CGST + SGST</span>
                                                            <span class="form-check form-switch">
                                                                <input class="form-check-input" type="checkbox" role="switch" id="gst_switch" aria-label="Switch between CGST + SGST and IGST" <?php echo $view_mode ? 'disabled' : ''; ?> <?php echo $gst_inter_initial ? 'checked' : ''; ?>>
                                                            </span>
                                                            <span class="gst-opt" id="gst_opt_inter">IGST</span>
                                                        </span>
                                                        <input type="hidden" name="gst_mode" id="gst_mode" value="INTRA">
                                                    </td>
                                                    <td></td>
                                                    <td></td>
                                                </tr>
                                                <tr id="cgst_row" style="display: <?php echo $cgst ? 'table-row' : 'none'; ?>;">
                                                    <td colspan="7" class="value-label"><?php echo htmlspecialchars($cgst_desc); ?></td>
                                                    <td class="value-cell"><input type="text" id="cgst_value_show" value="<?php echo inr_format((float)(number_format((float)($bill_entry_data['cgst_value'] ?? 0), 2, '.', '')), 0); ?>" readonly tabindex="-1"><input type="hidden" id="cgst_value" name="cgst_value" value="<?php echo number_format((float)($bill_entry_data['cgst_value'] ?? 0), 2, '.', ''); ?>"></td>
                                                    <td></td>
                                                </tr>
                                                <tr id="sgst_row" style="display: <?php echo $sgst ? 'table-row' : 'none'; ?>;">
                                                    <td colspan="7" class="value-label"><?php echo htmlspecialchars($sgst_desc); ?></td>
                                                    <td class="value-cell"><input type="text" id="sgst_value_show" value="<?php echo inr_format((float)(number_format((float)($bill_entry_data['sgst_value'] ?? 0), 2, '.', '')), 0); ?>" readonly tabindex="-1"><input type="hidden" id="sgst_value" name="sgst_value" value="<?php echo number_format((float)($bill_entry_data['sgst_value'] ?? 0), 2, '.', ''); ?>"></td>
                                                    <td></td>
                                                </tr>
                                                <tr id="igst_row" style="display: <?php echo $igst ? 'table-row' : 'none'; ?>;">
                                                    <td colspan="7" class="value-label"><?php echo htmlspecialchars($igst_desc); ?></td>
                                                    <td class="value-cell"><input type="text" id="igst_value_show" value="<?php echo inr_format((float)(number_format((float)($bill_entry_data['igst_value'] ?? 0), 2, '.', '')), 0); ?>" readonly tabindex="-1"><input type="hidden" id="igst_value" name="igst_value" value="<?php echo number_format((float)($bill_entry_data['igst_value'] ?? 0), 2, '.', ''); ?>"></td>
                                                    <td></td>
                                                </tr>
                                                <tr id="utgst_row" style="display: <?php echo $utgst ? 'table-row' : 'none'; ?>;">
                                                    <td colspan="7" class="value-label"><?php echo htmlspecialchars($utgst_desc); ?></td>
                                                    <td class="value-cell"><input type="text" id="utgst_value_show" value="<?php echo inr_format((float)(number_format((float)($bill_entry_data['utgst_value'] ?? 0), 2, '.', '')), 0); ?>" readonly tabindex="-1"><input type="hidden" id="utgst_value" name="utgst_value" value="<?php echo number_format((float)($bill_entry_data['utgst_value'] ?? 0), 2, '.', ''); ?>"></td>
                                                    <td></td>
                                                </tr>
                                            </tbody>
                                            <tfoot>
                                                <tr class="grand-total">
                                                    <td colspan="7" class="value-label">This Bill Value</td>
                                                    <td class="value-cell"><input type="text" id="this_bill_value_show" value="<?php echo inr_format(round((float)($bill_entry_data['taxable_value_for_gst'] ?? 0)) + ($gst_inter_initial ? round((float)($bill_entry_data['igst_value'] ?? 0)) : round((float)($bill_entry_data['cgst_value'] ?? 0)) + round((float)($bill_entry_data['sgst_value'] ?? 0)) + round((float)($bill_entry_data['utgst_value'] ?? 0))), 0); ?>" readonly tabindex="-1"><input type="hidden" id="this_bill_value" name="this_bill_value" value="<?php echo number_format((float)($bill_entry_data['taxable_value_for_gst'] ?? 0) + ($gst_inter_initial ? (float)($bill_entry_data['igst_value'] ?? 0) : (float)($bill_entry_data['cgst_value'] ?? 0) + (float)($bill_entry_data['sgst_value'] ?? 0) + (float)($bill_entry_data['utgst_value'] ?? 0)), 2, '.', ''); ?>"></td>
                                                    <td></td>
                                                </tr>
                                            </tfoot>
                                        </table>
                                    </div>
                                </div>
                                <div class="card">
                                    <div class="card-body">
                                        <div class="row pt-2">
                                            <div class="col-md-1"><label for="note_line_1"><b>LINE 1 :</b></label></div>
                                            <div class="col-md-11"><input type="text" class="form-control form-control-sm" id="note_line_1" name="note_line_1" maxlength="90" value="<?php echo htmlspecialchars($bill_entry_data['note_line_1'] ?? ''); ?>" <?php echo $view_mode ? 'readonly' : ''; ?>></div>
                                        </div>
                                        <div class="row pt-2">
                                            <div class="col-md-1"><label for="note_line_2"><b>LINE 2 :</b></label></div>
                                            <div class="col-md-11"><input type="text" class="form-control form-control-sm" id="note_line_2" name="note_line_2" maxlength="90" value="<?php echo htmlspecialchars($bill_entry_data['note_line_2'] ?? ''); ?>" <?php echo $view_mode ? 'readonly' : ''; ?>></div>
                                        </div>
                                        <div class="row pt-2">
                                            <div class="col-md-1"><label for="note_line_3"><b>LINE 3 :</b></label></div>
                                            <div class="col-md-11"><input type="text" class="form-control form-control-sm" id="note_line_3" name="note_line_3" maxlength="90" value="<?php echo htmlspecialchars($bill_entry_data['note_line_3'] ?? ''); ?>" <?php echo $view_mode ? 'readonly' : ''; ?>></div>
                                        </div>
                                    </div>
                                </div>
                                <div class="row pt-3">
                                    <div class="text-end">
                                        <?php if ($view_mode): ?>
                                            <a href="direct_bill_print.php?bill_entry_id=<?php echo $bill_entry_id; ?><?php echo !empty($challan_data[0]['challan_id']) ? '&challan_id=' . (int)$challan_data[0]['challan_id'] : ''; ?>" class="btn btn-print-final action-btn" target="_blank"><i class="fa-solid fa-print"></i> Print</a>
                                            <button type="button" class="btn btn-danger action-btn" id="delete_bill_btn" data-bill-no="<?php echo htmlspecialchars($auto_bill_no); ?>"><i class="fa-regular fa-trash-can"></i> Delete</button>
                                            <a href="direct_bill_details.php?id=<?php echo $bill_entry_id; ?>&edit=true" class="btn btn-warning action-btn"><i class="fa-solid fa-pen"></i> Edit</a>
                                        <?php else: ?>
                                            <a href="direct_bill_details.php?id=<?php echo $bill_entry_id; ?>" class="btn btn-secondary action-btn"><i class="fa-solid fa-xmark"></i> Cancel</a>
                                            <button type="button" class="btn btn-success action-btn" id="submit_btn"><i class="fa-solid fa-check"></i> Update Bill</button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="modal fade" id="challanModal" tabindex="-1" aria-labelledby="challanModalLabel" aria-hidden="true">
                                    <div class="modal-dialog modal-xl">
                                        <div class="modal-content">
                                            <div class="modal-header">
                                                <h5 class="modal-title" id="challanModalLabel"><i class="fa-solid fa-truck"></i> <?php echo $edit_mode ? 'Select Direct Challans' : 'Direct Challans of this Bill'; ?></h5>
                                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                            </div>
                                            <div class="modal-body">
                                                <table class="header-info-table mb-2">
                                                    <tbody>
                                                        <tr>
                                                            <td class="label-cell" style="width:10%;">Client</td>
                                                            <td class="dc-value" style="width:40%;" id="dc_ctx_client">—</td>
                                                            <td class="label-cell" style="width:10%;">Site</td>
                                                            <td class="dc-value" id="dc_ctx_site">—</td>
                                                        </tr>
                                                        <?php if ($edit_mode): ?>
                                                        <tr>
                                                            <td class="label-cell">Select Challan</td>
                                                            <td colspan="3">
                                                                <div class="dropdown dc-picker">
                                                                    <button type="button" class="form-select dc-toggle" id="challan_picker_btn" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">Select Challan</button>
                                                                    <div class="dropdown-menu dc-menu" id="challan_picker_list"></div>
                                                                </div>
                                                            </td>
                                                        </tr>
                                                        <?php endif; ?>
                                                    </tbody>
                                                </table>
                                                <?php if ($edit_mode): ?>
                                                    <p class="dc-hint">Tick one or more challans to add them below; untick to remove. The list has the challans of this client and site that are not billed yet. Each line shows: Challan No — Date — what the challan is for — reference / linked work order — sets. Removing a challan here makes it available for other bills once you click <b>Update Bill</b>.</p>
                                                <?php endif; ?>
                                                <div class="dc-section-title">Connected challans</div>
                                                <div class="modal-table-container">
                                                    <table id="challanDetailsTable">
                                                        <colgroup>
                                                            <?php if ($edit_mode): ?>
                                                            <col style="width:4%">
                                                            <col style="width:17%">
                                                            <col style="width:11%">
                                                            <col style="width:26%">
                                                            <col style="width:22%">
                                                            <col style="width:12%">
                                                            <col style="width:8%">
                                                            <?php else: ?>
                                                            <col style="width:5%">
                                                            <col style="width:19%">
                                                            <col style="width:12%">
                                                            <col style="width:27%">
                                                            <col style="width:25%">
                                                            <col style="width:12%">
                                                            <?php endif; ?>
                                                        </colgroup>
                                                        <thead>
                                                            <tr>
                                                                <th class="text-center">#</th>
                                                                <th class="text-start">Challan No</th>
                                                                <th class="text-center">Date</th>
                                                                <th class="text-start">Challan For</th>
                                                                <th class="text-start">Reference / Linked To</th>
                                                                <th class="text-end"><?php echo $edit_mode ? 'This Challan (Sets)' : 'Sets'; ?></th>
                                                                <?php if ($edit_mode): ?><th class="text-center">Action</th><?php endif; ?>
                                                            </tr>
                                                        </thead>
                                                        <tbody id="challanDynamicRows">
                                                            <?php if (!empty($challan_data)): ?>
                                                                <?php foreach ($challan_data as $index => $challan): ?>
                                                                    <tr class="challan-dynamic-row">
                                                                        <td class="challan-row-number text-center"><?php echo $index + 1; ?></td>
                                                                        <td class="text-start">
                                                                            <a class="challan-link" href="challan_details.php?id=<?php echo (int)$challan['challan_id']; ?>" target="_blank" rel="noopener"><?php echo htmlspecialchars($challan['challan_no']); ?></a>
                                                                            <input type="hidden" class="challan_no" value="<?php echo htmlspecialchars($challan['challan_no']); ?>">
                                                                        </td>
                                                                        <td class="text-center"><?php echo $challan['challan_date'] ? date('d/m/Y', strtotime($challan['challan_date'])) : ''; ?><input type="hidden" class="challan_date" value="<?php echo htmlspecialchars($challan['challan_date']); ?>"></td>
                                                                        <td class="text-start"><?php echo htmlspecialchars($challan['challan_for'] ?: '—'); ?></td>
                                                                        <td class="text-start"><?php echo htmlspecialchars($challan['link_text'] ?: '—'); ?></td>
                                                                        <td class="text-end"><input type="text" class="this_challan" value="<?php echo htmlspecialchars(number_format((float)$challan['challan_sets'], 2, '.', '')); ?>" readonly></td>
                                                                        <?php if ($edit_mode): ?>
                                                                        <td class="text-center"><button type="button" class="btn-remove" title="Remove challan"><i class="fa-regular fa-trash-can"></i></button><input type="hidden" class="challan_id" name="challan_id[]" value="<?php echo (int)$challan['challan_id']; ?>"></td>
                                                                        <?php else: ?>
                                                                        <?php echo ''; ?>
                                                                        <?php endif; ?>
                                                                    </tr>
                                                                <?php endforeach; ?>
                                                            <?php else: ?>
                                                                <tr class="empty-row">
                                                                    <td colspan="<?php echo $edit_mode ? 7 : 6; ?>">No challans are connected to this bill.</td>
                                                                </tr>
                                                            <?php endif; ?>
                                                        </tbody>
                                                        <tfoot>
                                                            <tr>
                                                                <td colspan="5" class="value-label">Total Sets</td>
                                                                <td><input type="text" id="challan_total_sets" value="<?php echo htmlspecialchars(number_format((float)($bill_entry_data['direct_challan_total_sets'] ?? 0), 2, '.', '')); ?>" readonly></td>
                                                                <?php if ($edit_mode): ?><td></td><?php endif; ?>
                                                            </tr>
                                                        </tfoot>
                                                    </table>
                                                </div>
                                            </div>
                                            <div class="modal-footer">
                                                <?php if ($edit_mode): ?>
                                                    <span class="text-muted me-auto" style="font-size:12px;">Changes are saved when you click <b>Update Bill</b>.</span>
                                                    <button type="button" class="btn btn-success action-btn" data-bs-dismiss="modal"><i class="fa-solid fa-check"></i> Done</button>
                                                <?php else: ?>
                                                    <button type="button" class="btn btn-secondary action-btn" data-bs-dismiss="modal">Close</button>
                                                <?php endif; ?>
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
        <?php include "./includes/footer.php"; ?>
    </div>
    <?php include "./plugins/footer_links.php"; ?>
    <script src="includes/form_invalid_fields.js"></script>
    <script>
        $(document).ready(function() {
            setTimeout(function() { $('.alert').alert('close'); }, 5000);

            // ---------- Focus / full-screen mode (hides sidebar) ----------

            // ---------- Challan picker helpers ----------
            function dcFormatDate(d) {
                if (!d) return '';
                var p = String(d).split('-');
                return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : d;
            }
            // "WC/26-27/030 — 04/11/2026 — <what it is> — Ref: .. | W.O.: .. — 5.00 sets"
            function dcOptionLabel(c) {
                var parts = [c.challan_no, c.challan_date_formatted || dcFormatDate(c.challan_date)];
                if (c.challan_for) parts.push(c.challan_for);
                if (c.link_text) parts.push(c.link_text);
                parts.push(parseFloat(c.this_challan || 0).toFixed(2) + ' sets');
                return parts.join(' — ');
            }
            // One line of the picker: a tick box with the challan's details.
            function dcBuildOption(c) {
                return $('<label class="dc-option">').append(
                    $('<input type="checkbox" class="dc-check">').val(c.challan_id).data('challan', c),
                    $('<span>').text(dcOptionLabel(c))
                );
            }
            function dcPickerMessage(text) {
                $('#challan_picker_list').empty().append($('<div class="dc-msg">').text(text));
            }
            // Keeps the tick boxes and the text on the closed dropdown in step with the table below.
            function dcSyncPicker() {
                var added = $('.challan-dynamic-row .challan_id').map(function() { return String($(this).val()); }).get();
                $('#challan_picker_list .dc-check').each(function() {
                    $(this).prop('checked', added.indexOf(String($(this).val())) !== -1);
                });
                $('#challan_picker_btn').text(added.length ? added.length + (added.length === 1 ? ' challan' : ' challans') + ' selected' : 'Select Challan');
            }
            // One row of the "selected challans" table. The challan number is a link (new tab) to the challan.
            function dcBuildRow(c) {
                var $tr = $('<tr class="challan-dynamic-row">');
                $tr.append($('<td class="challan-row-number text-center">'));
                $tr.append($('<td class="text-start">').append(
                    $('<a class="challan-link" target="_blank" rel="noopener">').attr('href', 'challan_details.php?id=' + encodeURIComponent(c.challan_id)).text(c.challan_no),
                    $('<input type="hidden" class="challan_no" name="challan_no[]">').val(c.challan_no)
                ));
                $tr.append($('<td class="text-center">').text(dcFormatDate(c.challan_date)).append(
                    $('<input type="hidden" class="challan_date" name="challan_date[]">').val(c.challan_date)
                ));
                $tr.append($('<td class="text-start">').text(c.challan_for || '—'));
                $tr.append($('<td class="text-start">').text(c.link_text || '—'));
                $tr.append($('<td class="text-end">').append(
                    $('<input type="text" class="this_challan" name="challan_sets[]" readonly>').val(parseFloat(c.this_challan || 0).toFixed(2))
                ));
                $tr.append($('<td class="text-center">').append(
                    $('<button type="button" class="btn-remove" title="Remove challan"><i class="fa-regular fa-trash-can"></i></button>'),
                    $('<input type="hidden" class="challan_id" name="challan_id[]">').val(c.challan_id)
                ));
                return $tr;
            }
            function dcEmptyRow() {
                return '<tr class="empty-row"><td colspan="7">No challans added yet — tick them in the list above.</td></tr>';
            }
            function dcRefreshCount() {
                $('#dc_count').text($('.challan-dynamic-row').length);
                dcSyncPicker();
            }
            // Re-draws the "Connected Challans" card from the rows in the challan popup, so it follows
            // adds / removes straight away (they are saved with Update Bill).
            function refreshConnectedCard() {
                var $body = $('#connectedChallansBody').empty();
                var total = 0;
                $('.challan-dynamic-row').each(function(i) {
                    var $r = $(this);
                    var $a = $r.find('a.challan-link').first();
                    var sets = parseFloat($r.find('.this_challan').val()) || 0;
                    total += sets;
                    var $tr = $('<tr>');
                    $tr.append($('<td class="text-center">').text(i + 1));
                    $tr.append($('<td>').append($('<a class="challan-link" target="_blank" rel="noopener">').attr('href', $a.attr('href')).text($a.text())));
                    $tr.append($('<td class="text-center">').text($r.children('td').eq(2).clone().children().remove().end().text().trim()));
                    $tr.append($('<td>').text($r.children('td').eq(3).text().trim()));
                    $tr.append($('<td>').text($r.children('td').eq(4).text().trim()));
                    $tr.append($('<td class="text-end">').text(sets.toFixed(2)));
                    $body.append($tr);
                });
                if (!$body.children().length) {
                    $body.append('<tr class="cc-empty"><td colspan="6" class="text-center text-muted fst-italic" style="padding:14px 8px !important;">No challans are connected to this bill.</td></tr>');
                }
                $('#cc_total').text(total.toFixed(2));
            }

            $('#direct_challan_btn').click(function() {
                <?php if ($edit_mode): ?>
                if (!$('#client_id').val() || !$('#site_id').val()) {
                    Swal.fire({ icon: 'warning', title: 'Client and Site required', text: 'Please select Client and Site before selecting challans.' });
                    return;
                }
                fillDirectChallanContextBar();
                $('#challanModal').modal('show');
                loadEligibleChallans();
                <?php else: ?>
                fillDirectChallanContextBar();
                $('#challanModal').modal('show');
                <?php endif; ?>
            });

            <?php if ($edit_mode): ?>
            // Challans of this client + site that can be added: not billed on any other bill. This bill's
            // own challans are listed too (ticked), so one just removed can be added again.
            function loadEligibleChallans() {
                var client_id = $('#client_id').val();
                var site_id = $('#site_id').val();
                if (!client_id || !site_id) return;
                dcPickerMessage('Loading challans…');
                $.ajax({
                    url: 'get_direct_challans.php',
                    type: 'POST',
                    data: { client_id: client_id, site_id: site_id, exclude_bill_entry_id: <?php echo (int)$bill_entry_id; ?> },
                    dataType: 'json',
                    success: function(data) {
                        var challans = (data || []).filter(function(c) { return c && c.challan_id; });
                        if (!challans.length) {
                            dcPickerMessage('No eligible challans found');
                            return;
                        }
                        var $list = $('#challan_picker_list').empty();
                        challans.forEach(function(c) { $list.append(dcBuildOption(c)); });
                        dcSyncPicker();
                    },
                    error: function(xhr, status, error) {
                        dcPickerMessage('Could not load the challans');
                        Swal.fire({ icon: 'error', title: 'Failed to load challans', text: error });
                    }
                });
            }

            // Tick = add the challan to the table below, untick = take it out. The list stays open.
            $('#challan_picker_list').on('change', '.dc-check', function() {
                var id = String($(this).val());
                var $row = $('.challan-dynamic-row').filter(function() { return String($(this).find('.challan_id').val()) === id; });
                if (this.checked && !$row.length) {
                    $('#challanDynamicRows .empty-row').remove();
                    $('#challanDynamicRows').append(dcBuildRow($(this).data('challan')));
                } else if (!this.checked) {
                    $row.remove();
                    if (!$('.challan-dynamic-row').length) $('#challanDynamicRows').html(dcEmptyRow());
                }
                updateChallanRowNumbers();
                updateChallanTotal();
            });

            $(document).on('click', '.challan-dynamic-row .btn-remove', function() {
                $(this).closest('.challan-dynamic-row').remove();
                updateChallanRowNumbers();
                updateChallanTotal();
                if ($('.challan-dynamic-row').length === 0) {
                    $('#challanDynamicRows').html(dcEmptyRow());
                }
            });
            <?php endif; ?>
            // DIRECT CHALLAN only makes sense once both Client and Site are picked
            // (challans are looked up by that pair) - keep the button disabled until
            // then instead of only warning after the click.
            function toggleDirectChallanBtn() {
                var hasClientAndSite = !!$('#client_id').val() && !!$('#site_id').val();
                $('#direct_challan_btn').prop('disabled', !hasClientAndSite);
            }
            toggleDirectChallanBtn();

            $('#client_id, #site_id').change(function() {
                toggleDirectChallanBtn();
                var client_id = $('#client_id').val();
                var site_id = $('#site_id').val();
                if (client_id) {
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
                            if (site_id) {
                                $('#site_id').val(site_id);
                            }
                            toggleDirectChallanBtn();
                        },
                        error: function(xhr, status, error) {
                            Swal.fire({
                                icon: 'error',
                                title: 'Failed to load sites',
                                text: error
                            });
                        }
                    });
                }
            });

            function fillDirectChallanContextBar() {
                $('#dc_ctx_client').text($('#client_id option:selected').text().trim() || '—');
                $('#dc_ctx_site').text($('#site_id option:selected').text().trim() || '—');
            }

            <?php if ($edit_mode): ?>
                $('#addRow').click(function() {
                    var row = $('.dynamic-row.item-row').first().clone();
                    row.find('input, textarea').not('.row_type').val('');
                    row.find('.row_type').val('ITEM');
                    row.find('.row-number').text($('.dynamic-row').length + 1);
                    $('#dynamicRows').append(row);
                    updateRowNumbers();
                    updateTotals();
                });

                // ---------- Additional Charges / Discount rows ----------
                // Same as direct_bill_entry.php: reuses the item table's real, already-summed
                // field (.value, name="value[]") with width/height/rate/qty hidden and fixed, so
                // updateTotals() picks these up unchanged. Discount rows show a plain positive
                // amount in a visible .charge_value input and mirror its negated amount into the
                // hidden real .value field on every input.
                function buildChargeRowHtml(isDiscount) {
                    var rowType = isDiscount ? 'DISCOUNT' : 'ADDITIONAL_CHARGE';
                    var rowClass = isDiscount ? 'discount-row' : 'additional-charge-row';
                    var label = isDiscount ? 'DISCOUNT' : 'ADDITIONAL CHARGE';
                    var placeholder = isDiscount ? 'Enter discount description' : 'Enter charge description';
                    var valueCell = isDiscount
                        ? '<td><input type="text" style="width: 100% !important; font-size:15px !important; text-align:right !important;" step="0.01" class="charge_value" placeholder="Amount" oninput="check_decimal(this);" required>' +
                            '<input type="hidden" class="value" name="value[]" value="0"></td>'
                        : '<td><input type="text" style="width: 100% !important; font-size:15px !important; text-align:right !important;" step="0.01" class="value" name="value[]" placeholder="Amount" oninput="check_decimal(this);" required></td>';
                    return '' +
                        '<tr class="dynamic-row ' + rowClass + '">' +
                            '<td class="row-number text-center"></td>' +
                            '<td colspan="3" class="ac-label-cell">' + label +
                                '<input type="hidden" class="width" name="width[]" value="0">' +
                                '<input type="hidden" class="height" name="height[]" value="0">' +
                            '</td>' +
                            '<td><textarea style="width: 100% !important; font-size:15px !important;" class="description charge_description" name="description[]" rows="1" placeholder="' + placeholder + '" required></textarea></td>' +
                            '<td colspan="2" class="ac-merged-cell">n/a' +
                                '<input type="hidden" class="unit_rate" name="unit_rate[]" value="0">' +
                                '<input type="hidden" class="quantity" name="quantity[]" value="1">' +
                            '</td>' +
                            valueCell +
                            '<td class="text-center">' +
                                '<input type="hidden" class="row_type" name="row_type[]" value="' + rowType + '">' +
                                '<button type="button" class="btn-remove" title="Remove row"><i class="fa-regular fa-trash-can"></i></button>' +
                            '</td>' +
                        '</tr>';
                }

                $('#addChargeRow').click(function() {
                    var row = $(buildChargeRowHtml(false));
                    row.find('.row-number').text($('.dynamic-row').length + 1);
                    $('#dynamicRows').append(row);
                    updateRowNumbers();
                    updateTotals();
                });

                $('#addDiscountRow').click(function() {
                    var row = $(buildChargeRowHtml(true));
                    row.find('.row-number').text($('.dynamic-row').length + 1);
                    $('#dynamicRows').append(row);
                    updateRowNumbers();
                    updateTotals();
                });

                $(document).on('input', '.discount-row .charge_value', function() {
                    var amount = Math.abs(parseFloat($(this).val()) || 0);
                    $(this).closest('.dynamic-row').find('.value').val((-amount).toFixed(2));
                    updateTotals();
                });

                $(document).on('click', '.btn-remove', function() {
                    if ($('.dynamic-row').length > 1) {
                        $(this).closest('.dynamic-row').remove();
                        updateRowNumbers();
                        updateTotals();
                    }
                });

                $(document).on('input', '.quantity, .unit_rate', function() {
                    var row = $(this).closest('.dynamic-row');
                    var quantity = parseFloat(row.find('.quantity').val()) || 0;
                    var unit_rate = parseFloat(row.find('.unit_rate').val()) || 0;
                    var value = quantity * unit_rate;
                    row.find('.value').val(value.toFixed(2));
                    updateTotals();
                });

                $(document).on('input', '.value', function() {
                    updateTotals();
                });

                // Submit is type="button" on purpose: run native validity checks, confirm via
                // SweetAlert, then submit the form with the "submit" flag PHP checks for.
                $('#submit_btn').on('click', function() {
                    var formEl = document.getElementById('bill_form');
                    if (!formReportInvalid(formEl)) {
                        return;
                    }
                    Swal.fire({
                        title: 'Update this bill?',
                        text: 'Please confirm the details are correct before updating.',
                        icon: 'question',
                        showCancelButton: true,
                        confirmButtonText: 'Yes, update',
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
                });
            <?php endif; ?>

            function updateRowNumbers() {
                $('.dynamic-row').each(function(index) {
                    $(this).find('.row-number').text(index + 1);
                });
            }

            function updateChallanRowNumbers() {
                $('.challan-dynamic-row').each(function(index) {
                    $(this).find('.challan-row-number').text(index + 1);
                });
            }

            // Totals show whole rupees; the exact amounts stay in the hidden fields that are saved.
            // Indian comma grouping (12,34,567), display only; the exact figure stays in the hidden field.
            function inrFmt(v) { var r = Math.round(Math.abs(v)); return (v < 0 && r > 0 ? -r : r).toLocaleString('en-IN'); }

            function syncTotalDisplays() {
                // This Bill Value shown = the sum of the rounded figures shown above it, as on the printed bill.
                var shownTotal = 0;
                ['taxable_value_for_gst', 'cgst_value', 'sgst_value', 'igst_value', 'utgst_value'].forEach(function(id) {
                    var v = parseFloat($('#' + id).val()) || 0;
                    $('#' + id + '_show').val(inrFmt(v));
                    shownTotal += Math.round(v);
                });
                $('#this_bill_value_show').val(inrFmt(shownTotal));
            }

            function updateTotals() {
                $('.dynamic-row.item-row').each(function() {
                    var v = parseFloat($(this).find('input.value').val()) || 0;
                    $(this).find('input.value-show').val($(this).find('input.value').val() === '' ? '' : inrFmt(v));
                });
                var taxable_value = 0;
                $('.dynamic-row').each(function() {
                    var value = parseFloat($(this).find('.value').val()) || 0;
                    taxable_value += value;
                });
                $('#taxable_value_for_gst').val(taxable_value.toFixed(2));

                var inter = gstIsInter();
                var igstRate = taxMaster.igst > 0 ? taxMaster.igst : (taxMaster.cgst + taxMaster.sgst);
                var cgst = inter ? 0 : taxMaster.cgst;
                var sgst = inter ? 0 : taxMaster.sgst;
                var igst = inter ? igstRate : 0;
                var utgst = inter ? 0 : taxMaster.utgst;
                applyGstSwitchUi();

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
                syncTotalDisplays();
            }

            function updateChallanTotal() {
                var total_sets = 0;
                $('.challan-dynamic-row').each(function() {
                    total_sets += parseFloat($(this).find('.this_challan').val()) || 0;
                });
                $('#challan_total_sets').val(total_sets.toFixed(2));
                dcRefreshCount();
                refreshConnectedCard();
            }

            // Hard delete: permanently removes this bill, its line items, direct-challan rows
            // (freeing those challans for re-billing) and payment records. Requires the user to
            // type the exact Bill No. -- delete_wo_bill.php re-validates it server side and
            // handles direct bills too.
            $('#delete_bill_btn').on('click', function() {
                var billNo = String($(this).data('bill-no'));

                Swal.fire({
                    title: 'Delete this bill?',
                    html: 'This will permanently delete bill <strong>' + $('<div>').text(billNo).html() + '</strong> and all its line items, direct challans, and payment records. This cannot be undone.<br><br>Type the Bill No. <strong>' + $('<div>').text(billNo).html() + '</strong> below to confirm:',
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

            // ---------- GST switch: CGST + SGST  <->  IGST ----------
            var gstStates = <?php echo json_encode($client_state_codes ?: new stdClass()); ?>;
            var taxMaster = {
                cgst: parseFloat(<?php echo json_encode((float)$cgst); ?>) || 0,
                sgst: parseFloat(<?php echo json_encode((float)$sgst); ?>) || 0,
                igst: parseFloat(<?php echo json_encode((float)$igst); ?>) || 0,
                utgst: parseFloat(<?php echo json_encode((float)$utgst); ?>) || 0
            };
            function gstIsInter() { return $('#gst_switch').is(':checked'); }
            function gstDefaultInterForClient() {
                var sc = String(gstStates[$('#client_id').val()] || '').trim();
                return !(sc === '' || sc === '19');
            }
            // Shows only the tax rows that apply and keeps the hidden mode field in step with the switch.
            function applyGstSwitchUi() {
                var inter = gstIsInter();
                $('#gst_mode').val(inter ? 'INTER' : 'INTRA');
                $('#gst_opt_intra').toggleClass('active', !inter);
                $('#gst_opt_inter').toggleClass('active', inter);
                var igstRate = taxMaster.igst > 0 ? taxMaster.igst : (taxMaster.cgst + taxMaster.sgst);
                $('#cgst_row').toggle(!inter && taxMaster.cgst > 0);
                $('#sgst_row').toggle(!inter && taxMaster.sgst > 0);
                $('#igst_row').toggle(inter && igstRate > 0);
                $('#utgst_row').toggle(!inter && taxMaster.utgst > 0);
            }
            $('#gst_switch').on('change', function() { applyGstSwitchUi(); updateTotals(); });
            // A different client can mean a different GST type: re-pick the default (still switchable by hand).
            $('#client_id').on('change', function() {
                if (!$('#gst_switch').prop('disabled')) {
                    $('#gst_switch').prop('checked', gstDefaultInterForClient());
                    updateTotals();
                }
            });

            <?php if ($edit_mode): ?>
                updateTotals();
            <?php else: ?>
                // View mode shows the saved figures as they are: only pick which tax rows to show.
                applyGstSwitchUi();
            <?php endif; ?>
            <?php if (!empty($challan_data)): ?>
                updateChallanTotal();
            <?php endif; ?>
        });
    </script>
</body>
</html>