<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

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
        $grand_total_value = (float)$_POST['grand_total_value'];
        $subtotal_value = (float)$_POST['subtotal_value'];
        $subtract_value = (float)$_POST['subtract_value'];
        $taxable_value_for_gst = (float)$_POST['taxable_value_for_gst'];
        $cgst_value = (float)$_POST['cgst_value'];
        $sgst_value = (float)$_POST['sgst_value'];
        $igst_value = (float)$_POST['igst_value'];
        $utgst_value = (float)$_POST['utgst_value'];

        $stmt = $conn->prepare("UPDATE bill_entries SET bill_date=?, client_id=?, site_id=?, direct_order_no=?, bill_header_id=?, note_line_1=?, note_line_2=?, note_line_3=?, grand_total_value=?, subtotal_value=?, subtract_value=?, taxable_value_for_gst=?, cgst_value=?, sgst_value=?, igst_value=?, utgst_value=? WHERE bill_entry_id=?");
        $stmt->bind_param(
            "siisisssddddddddi",
            $bill_date,
            $client_id,
            $site_id,
            $direct_order_no,
            $bill_header_id,
            $note_line_1,
            $note_line_2,
            $note_line_3,
            $grand_total_value,
            $subtotal_value,
            $subtract_value,
            $taxable_value_for_gst,
            $cgst_value,
            $sgst_value,
            $igst_value,
            $utgst_value,
            $bill_entry_id
        );
        $stmt->execute();
        $stmt->close();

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

            $width = (int)($_POST['width'][$index] ?? 0);
            $height = (int)($_POST['height'][$index] ?? 0);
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
                $width = 0;
                $height = 0;
                $quantity = 1;
                $unit_rate = 0;
                $value = $row_type === 'DISCOUNT' ? -abs($value) : abs($value);
            }

            $stmt_details->bind_param(
                "iddsddds",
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
        td { border: 1px solid #9da0a3 !important; text-align: left; font-size: 14px !important; vertical-align: middle; }
        th { border: 1px solid #9da0a3 !important; text-align: center; font-size: 14px !important; background-color: #507596 !important; color: white !important; }
        tbody tr:nth-child(even) { background-color: rgba(0, 0, 0, 0.05) !important; }
        tbody tr:hover { background-color: rgba(0, 0, 0, 0.1) !important; }
        .grand-total { font-weight: bold !important; background-color: #507596 !important; color: white !important; }
        button:not(.swal2-styled):not(.action-btn):not(.btn-close) { font-size: 14px !important; padding: 1px 3px !important; margin: 0 !important; border: none !important; cursor: pointer !important; border-radius: 2px !important; }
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
        .btn-charges.action-btn { background-color: #6f42c1 !important; color: white !important; box-shadow: 0 2px 4px rgba(0, 0, 0, 0.5) !important; padding: 8px 18px !important; font-size: 14px !important; }
        .btn-charges.action-btn:hover { background-color: #5a349c !important; color: white !important; }
        .btn-discount.action-btn { background-color: #c82333 !important; color: white !important; box-shadow: 0 2px 4px rgba(0, 0, 0, 0.5) !important; padding: 8px 18px !important; font-size: 14px !important; }
        .btn-discount.action-btn:hover { background-color: #a51c2a !important; color: white !important; }
        #workDetailsTable tbody tr.additional-charge-row td:last-child,
        #workDetailsTable tbody tr.discount-row td:last-child { text-align: center !important; }
        #workDetailsTable tr.additional-charge-row td.ac-merged-cell,
        #workDetailsTable tr.discount-row td.ac-merged-cell {
            background-color: #eef1f4 !important; text-align: center !important; color: #8a8f96 !important; font-size: 12px !important; font-style: italic !important;
        }
        #workDetailsTable tr.additional-charge-row td.ac-label-cell,
        #workDetailsTable tr.discount-row td.ac-label-cell { text-align: center !important; font-weight: 700 !important; font-size: 13px !important; }
        #workDetailsTable tr.additional-charge-row td.ac-label-cell { background-color: #f1eafc !important; color: #6f42c1 !important; }
        #workDetailsTable tr.discount-row td.ac-label-cell { background-color: #fceaec !important; color: #c82333 !important; }
        #workDetailsTable tr.additional-charge-row .charge_description,
        #workDetailsTable tr.discount-row .charge_description { background-color: #fff !important; text-align: left !important; }
        #workDetailsTable tr.additional-charge-row .value,
        #workDetailsTable tr.discount-row .charge_value { background-color: #fff !important; }
        .form-control, .form-select { font-size: 14px !important; padding: 5px !important; }
        .card-body { padding: 5px !important; }
        .app-content { padding: 5px !important; }
        .form-label { font-size: 14px !important; margin-bottom: 1px !important; font-weight: 700 !important; }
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
        thead tr { position: sticky; top: 0; z-index: 2; }
        tfoot td { position: sticky; bottom: 0; z-index: 2; background-color: #507596 !important; color: white !important; }
        .alert { position: relative; z-index: 1000; }
        .modal-table-container { max-height: 300px !important; overflow-y: auto !important; }
        .modal-table-container thead th { position: sticky; top: 0; z-index: 2; }
        .modal-table-container tfoot td { position: sticky; bottom: 0; z-index: 2; background-color: #507596 !important; color: white !important; }

        /* Header info table (Bill No / Date / Client / Site / Direct Order), matches wo_bill_entry.php pattern */
        .header-info-table td { padding: 4px 8px !important; vertical-align: middle !important; }
        .header-info-table .label-cell { background-color: #f1f3f5 !important; font-weight: 700; font-size: 13px !important; white-space: nowrap; }

        /* Basic/Subtract/Subtotal/GST/This Bill Value summary table, matches wo_bill_entry.php pattern */
        .value-summary-table .value-label { font-size: 14px !important; font-weight: 600 !important; text-align: right !important; padding: 5px 10px !important; }
        .value-summary-table .value-cell { padding: 3px !important; }
        .value-summary-table .value-cell input { width: 100% !important; font-size: 14px !important; font-weight: 700 !important; text-align: right !important; padding: 4px 8px !important; }
        .value-summary-table tr.grand-total td.value-label { background-color: #507596 !important; color: #ffffff !important; }
        .value-summary-table tr.grand-total td.value-cell input { background-color: #fff !important; color: #000 !important; }
        .value-summary-table tr:not(.grand-total) td.value-label { color: #212529 !important; background-color: #fff !important; }

        /* Main action buttons (Add Row / Submit / Reset), matches wo_bill_entry.php pattern */
        .action-btn { font-size: 14px !important; padding: 8px 18px !important; border: none !important; border-radius: 5px !important; cursor: pointer !important; display: inline-flex !important; align-items: center !important; gap: 8px !important; }

        /* Direct Challan modal: read-only Client/Site context strip */
        .dc-context-bar { display: flex; gap: 12px; flex-wrap: wrap; background-color: #507596; border-radius: 8px; padding: 10px 16px; }
        .dc-context-item { display: flex; flex-direction: column; gap: 2px; min-width: 140px; }
        .dc-context-label { font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.04em; color: rgba(255, 255, 255, 0.75); }
        .dc-context-value { font-size: 14px; font-weight: 700; color: #ffffff; }

        /* Direct Challan modal: Select Challan picker card */
        .dc-picker-card { display: flex; gap: 16px; flex-wrap: wrap; background-color: #f7f9fa; border: 1px solid #dfe3e8; border-radius: 8px; padding: 14px 16px; }
        .dc-picker-field { flex: 1 1 260px; min-width: 220px; }
        .dc-picker-label { display: block; font-size: 12px; font-weight: 700; color: #495057; margin-bottom: 4px; }

        /* Direct Challan modal: challan table - matches the main item table's look
           (blue header, bordered cells) instead of rendering unstyled. */
        #challanDetailsTable { width: 100% !important; border-collapse: collapse !important; }
        #challanDetailsTable th, #challanDetailsTable td { border: 1px solid #dee2e6 !important; padding: 6px 8px !important; font-size: 13px !important; }
        #challanDetailsTable th.text-center, #challanDetailsTable td.text-center { text-align: center !important; }
        #challanDetailsTable th.text-start, #challanDetailsTable td.text-start { text-align: left !important; }
        #challanDetailsTable th.text-end, #challanDetailsTable td.text-end { text-align: right !important; }
        #challanDetailsTable thead th { background-color: #507596 !important; color: #ffffff !important; font-size: 13px !important; }
        #challanDetailsTable tbody tr:nth-child(even) { background-color: #f8f9fa; }
        #challanDetailsTable input { border: none !important; background: transparent !important; width: 100% !important; }
        #challanDetailsTable .btn-remove { border: none !important; background: transparent !important; color: #dc3545 !important; cursor: pointer !important; }
        #challanDetailsTable .empty-row td {
            text-align: center !important;
            color: #6c757d;
            font-style: italic;
            padding: 18px 8px !important;
        }
        #challanDetailsTable tfoot td { background-color: #507596 !important; color: #ffffff !important; }
        #challanDetailsTable tfoot td.value-label { text-align: right !important; font-size: 14px !important; }
        #challanDetailsTable tfoot td input { background-color: #ffffff !important; color: #000 !important; padding: 4px 8px !important; border-radius: 4px !important; text-align: right !important; font-weight: 700 !important; }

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
                                                    <td style="width:16%;"><input style="font-size: 14px !important;" type="text" class="form-control form-control-sm" id="bill_no" name="bill_no" value="<?php echo htmlspecialchars($auto_bill_no); ?>" autocomplete="off" <?php echo $view_mode ? 'readonly' : 'required'; ?>></td>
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
                                                    <td><input style="font-size: 14px !important;" type="date" class="form-control form-control-sm text-start" id="bill_date" name="bill_date" value="<?php echo htmlspecialchars($bill_entry_data['bill_date'] ?? ''); ?>" <?php echo $view_mode ? 'readonly' : 'required'; ?>></td>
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
                                                    <td><input style="font-size: 14px !important;" type="text" class="form-control form-control-sm" id="bill_through" name="bill_through" value="DIRECT" readonly></td>
                                                    <td class="label-cell">Direct Order No. <span class="text-danger">*</span></td>
                                                    <td><input style="font-size: 14px !important;" type="text" class="form-control form-control-sm" id="direct_order_no" name="direct_order_no" value="<?php echo htmlspecialchars($bill_entry_data['direct_order_no'] ?? ''); ?>" autocomplete="off" <?php echo $view_mode ? 'readonly' : 'required'; ?>></td>
                                                    <td colspan="2">
                                                        <button type="button" id="direct_challan_btn" class="btn btn-primary action-btn w-100 justify-content-center" disabled><i class="fa-solid fa-truck"></i> DIRECT CHALLAN</button>
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                    <div class="card-body">
                                        <?php if ($edit_mode): ?>
                                            <div class="d-flex gap-2 mb-2">
                                                <button type="button" id="addChargeRow" class="btn btn-charges action-btn"><i class="fa-solid fa-plus"></i> Additional Charges</button>
                                                <button type="button" id="addDiscountRow" class="btn btn-discount action-btn"><i class="fa-solid fa-minus"></i> Discount</button>
                                            </div>
                                        <?php endif; ?>
                                        <div class="table-container">
                                            <table id="workDetailsTable">
                                                <thead>
                                                    <tr>
                                                        <th style="width:3%;">#</th>
                                                        <th style="width:12%;">WIDTH (MM)</th>
                                                        <th style="width:3%;">X</th>
                                                        <th style="width:12%;">HEIGHT (MM)</th>
                                                        <th style="width:30%;">DESCRIPTION</th>
                                                        <th style="width:12%;">RATE (Rs.)</th>
                                                        <th style="width:12%;">QTY (Sets)</th>
                                                        <th style="width:13%;">VALUE (Rs.)</th>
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
                                                            <td><textarea style="width: 100% !important; font-size:14px !important;" class="description charge_description" name="description[]" rows="1" placeholder="<?php echo $is_discount ? 'Enter discount description' : 'Enter charge description'; ?>" <?php echo $view_mode ? 'readonly' : 'required'; ?>><?php echo htmlspecialchars($detail['description']); ?></textarea></td>
                                                            <td colspan="2" class="ac-merged-cell">n/a
                                                                <input type="hidden" class="unit_rate" name="unit_rate[]" value="0">
                                                                <input type="hidden" class="quantity" name="quantity[]" value="1">
                                                            </td>
                                                            <?php if ($is_discount): ?>
                                                                <td><input type="text" style="width: 100% !important; font-size:14px !important; text-align:right !important;" step="0.01" class="charge_value" placeholder="Amount" value="<?php echo number_format(abs($row_value), 2, '.', ''); ?>" <?php echo $view_mode ? 'readonly' : 'oninput="check_decimal(this);" required'; ?>>
                                                                    <input type="hidden" class="value" name="value[]" value="<?php echo number_format(-abs($row_value), 2, '.', ''); ?>"></td>
                                                            <?php else: ?>
                                                                <td><input type="text" style="width: 100% !important; font-size:14px !important; text-align:right !important;" step="0.01" class="value" name="value[]" placeholder="Amount" value="<?php echo number_format(abs($row_value), 2, '.', ''); ?>" <?php echo $view_mode ? 'readonly' : 'oninput="check_decimal(this);" required'; ?>></td>
                                                            <?php endif; ?>
                                                            <td class="text-center">
                                                                <input type="hidden" class="row_type" name="row_type[]" value="<?php echo $row_type; ?>">
                                                                <?php if ($edit_mode): ?><button type="button" class="btn-remove" title="Remove row"><i class="fa-regular fa-trash-can"></i></button><?php endif; ?>
                                                            </td>
                                                        </tr>
                                                        <?php else: ?>
                                                        <tr class="dynamic-row item-row">
                                                            <td class="row-number text-center"><?php echo $index + 1; ?></td>
                                                            <td><input type="text" style="width: 100% !important; font-size:14px !important;" class="width" name="width[]" value="<?php echo htmlspecialchars($detail['width']); ?>" maxlength="10" <?php echo $view_mode ? 'readonly' : 'oninput="check_integer(this);" required'; ?>></td>
                                                            <td class="text-center">X</td>
                                                            <td><input type="text" style="width: 100% !important; font-size:14px !important;" class="height" name="height[]" value="<?php echo htmlspecialchars($detail['height']); ?>" maxlength="10" <?php echo $view_mode ? 'readonly' : 'oninput="check_integer(this);" required'; ?>></td>
                                                            <td><textarea style="width: 100% !important; font-size:14px !important;" class="description" name="description[]" rows="1" <?php echo $view_mode ? 'readonly' : ''; ?>><?php echo htmlspecialchars($detail['description']); ?></textarea></td>
                                                            <td><input type="text" style="width: 100% !important; font-size:14px !important; text-align:right !important;" step="0.01" class="unit_rate" name="unit_rate[]" value="<?php echo htmlspecialchars($detail['unit_rate']); ?>" maxlength="10" <?php echo $view_mode ? 'readonly' : 'oninput="check_decimal(this);" required'; ?>></td>
                                                            <td><input type="text" style="width: 100% !important; font-size:14px !important; text-align:right !important;" class="quantity" name="quantity[]" value="<?php echo htmlspecialchars($detail['quantity']); ?>" maxlength="10" <?php echo $view_mode ? 'readonly' : 'oninput="check_decimal(this);" required'; ?>></td>
                                                            <td><input type="text" style="width: 100% !important; font-size:14px !important; text-align:right !important;" step="0.01" class="value" name="value[]" value="<?php echo htmlspecialchars($detail['value']); ?>" <?php echo $view_mode ? 'readonly' : 'oninput="check_decimal(this);" required'; ?>></td>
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
                                                <col style="width:12%">
                                                <col style="width:3%">
                                                <col style="width:12%">
                                                <col style="width:30%">
                                                <col style="width:12%">
                                                <col style="width:12%">
                                                <col style="width:13%">
                                                <col style="width:3%">
                                            </colgroup>
                                            <tbody>
                                                <tr class="grand-total">
                                                    <td colspan="7" class="value-label">Basic Value</td>
                                                    <td class="value-cell"><input type="text" id="grand_total_value" name="grand_total_value" value="<?php echo number_format((float)($bill_entry_data['grand_total_value'] ?? 0), 2, '.', ''); ?>" readonly></td>
                                                    <td></td>
                                                </tr>
                                                <tr>
                                                    <td colspan="7" class="value-label">Subtract Value</td>
                                                    <td class="value-cell"><input type="text" id="subtract_value" name="subtract_value" value="<?php echo number_format((float)($bill_entry_data['subtract_value'] ?? 0), 2, '.', ''); ?>" <?php echo $view_mode ? 'readonly' : 'oninput="check_decimal(this); updateTotals();"'; ?>></td>
                                                    <td></td>
                                                </tr>
                                                <tr>
                                                    <td colspan="7" class="value-label">Subtotal</td>
                                                    <td class="value-cell"><input type="text" id="subtotal_value" name="subtotal_value" value="<?php echo number_format((float)($bill_entry_data['subtotal_value'] ?? 0), 2, '.', ''); ?>" readonly></td>
                                                    <td></td>
                                                </tr>
                                                <tr class="grand-total">
                                                    <td colspan="7" class="value-label">Taxable Value for GST</td>
                                                    <td class="value-cell"><input type="text" id="taxable_value_for_gst" name="taxable_value_for_gst" value="<?php echo number_format((float)($bill_entry_data['taxable_value_for_gst'] ?? 0), 2, '.', ''); ?>" readonly></td>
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
                                                <tr id="cgst_row" style="display: <?php echo $cgst ? 'table-row' : 'none'; ?>;">
                                                    <td colspan="7" class="value-label"><?php echo htmlspecialchars($cgst_desc); ?></td>
                                                    <td class="value-cell"><input type="text" id="cgst_value" name="cgst_value" value="<?php echo number_format((float)($bill_entry_data['cgst_value'] ?? 0), 2, '.', ''); ?>" readonly></td>
                                                    <td></td>
                                                </tr>
                                                <tr id="sgst_row" style="display: <?php echo $sgst ? 'table-row' : 'none'; ?>;">
                                                    <td colspan="7" class="value-label"><?php echo htmlspecialchars($sgst_desc); ?></td>
                                                    <td class="value-cell"><input type="text" id="sgst_value" name="sgst_value" value="<?php echo number_format((float)($bill_entry_data['sgst_value'] ?? 0), 2, '.', ''); ?>" readonly></td>
                                                    <td></td>
                                                </tr>
                                                <tr id="igst_row" style="display: <?php echo $igst ? 'table-row' : 'none'; ?>;">
                                                    <td colspan="7" class="value-label"><?php echo htmlspecialchars($igst_desc); ?></td>
                                                    <td class="value-cell"><input type="text" id="igst_value" name="igst_value" value="<?php echo number_format((float)($bill_entry_data['igst_value'] ?? 0), 2, '.', ''); ?>" readonly></td>
                                                    <td></td>
                                                </tr>
                                                <tr id="utgst_row" style="display: <?php echo $utgst ? 'table-row' : 'none'; ?>;">
                                                    <td colspan="7" class="value-label"><?php echo htmlspecialchars($utgst_desc); ?></td>
                                                    <td class="value-cell"><input type="text" id="utgst_value" name="utgst_value" value="<?php echo number_format((float)($bill_entry_data['utgst_value'] ?? 0), 2, '.', ''); ?>" readonly></td>
                                                    <td></td>
                                                </tr>
                                            </tbody>
                                            <tfoot>
                                                <tr class="grand-total">
                                                    <td colspan="7" class="value-label">This Bill Value</td>
                                                    <td class="value-cell"><input type="text" id="this_bill_value" name="this_bill_value" value="<?php echo number_format((float)($bill_entry_data['grand_total_value'] ?? 0), 2, '.', ''); ?>" readonly></td>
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
                                    <div class="modal-dialog modal-lg">
                                        <div class="modal-content">
                                            <div class="modal-header">
                                                <h5 class="modal-title" id="challanModalLabel">Select Direct Challans</h5>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                            </div>
                                            <div class="modal-body">
                                                <div class="dc-context-bar mb-2">
                                                    <div class="dc-context-item">
                                                        <span class="dc-context-label">Client</span>
                                                        <span class="dc-context-value" id="dc_ctx_client">—</span>
                                                    </div>
                                                    <div class="dc-context-item">
                                                        <span class="dc-context-label">Site</span>
                                                        <span class="dc-context-value" id="dc_ctx_site">—</span>
                                                    </div>
                                                </div>
                                                <div class="dc-picker-card mb-2">
                                                    <div class="dc-picker-field">
                                                        <label class="dc-picker-label" for="challan_select">Select Challan</label>
                                                        <select class="form-select form-select-sm" id="challan_select" disabled>
                                                            <option value="">Select Challan</option>
                                                        </select>
                                                    </div>
                                                </div>
                                                <div class="modal-table-container">
                                                    <table id="challanDetailsTable">
                                                        <thead>
                                                            <tr>
                                                                <th class="text-center" style="width:5%;">#</th>
                                                                <th class="text-start" style="width:35%;">Challan No</th>
                                                                <th class="text-center" style="width:30%;">Date</th>
                                                                <th class="text-end" style="width:20%;">This Challan</th>
                                                                <th class="text-center" style="width:10%;"></th>
                                                            </tr>
                                                        </thead>
                                                        <tbody id="challanDynamicRows">
                                                            <?php if (!empty($challan_data)): ?>
                                                                <?php foreach ($challan_data as $index => $challan): ?>
                                                                    <tr class="challan-dynamic-row">
                                                                        <td class="challan-row-number text-center"><?php echo $index + 1; ?></td>
                                                                        <td class="text-start"><input type="text" style="width: 100% !important; font-size:14px !important;" class="challan_no" name="challan_no[]" value="<?php echo htmlspecialchars($challan['challan_no']); ?>" readonly></td>
                                                                        <td class="text-center"><input type="date" style="width: 100% !important; font-size:14px !important;" class="challan_date" name="challan_date[]" value="<?php echo htmlspecialchars($challan['challan_date']); ?>" readonly></td>
                                                                        <td class="text-end"><input type="text" style="width: 100% !important; font-size:14px !important; text-align:right !important;" class="this_challan" name="challan_sets[]" value="<?php echo htmlspecialchars(number_format($challan['challan_sets'], 2)); ?>" readonly></td>
                                                                        <td class="text-center"></td>
                                                                        <td style="display:none;"><input type="hidden" class="challan_id" name="challan_id[]" value="<?php echo htmlspecialchars($challan['challan_id']); ?>"></td>
                                                                    </tr>
                                                                <?php endforeach; ?>
                                                            <?php else: ?>
                                                                <tr class="empty-row">
                                                                    <td colspan="5">No challans added yet — pick one above to add it here.</td>
                                                                </tr>
                                                            <?php endif; ?>
                                                        </tbody>
                                                        <tfoot>
                                                            <tr class="grand-total">
                                                                <td colspan="3" class="value-label">Total This Challan</td>
                                                                <td><input type="text" style="width: 100% !important; font-size:14px !important; text-align:right !important; color:#000 !important; background-color:#fff !important;" id="challan_total_sets" name="challan_total_sets" value="<?php echo htmlspecialchars(number_format($bill_entry_data['direct_challan_total_sets'] ?? 0, 2)); ?>" readonly></td>
                                                                <td></td>
                                                            </tr>
                                                        </tfoot>
                                                    </table>
                                                </div>
                                            </div>
                                            <div class="modal-footer">
                                                <button type="button" class="btn btn-secondary action-btn" data-bs-dismiss="modal">Close</button>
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
    <script>
        $(document).ready(function() {
            setTimeout(function() { $('.alert').alert('close'); }, 5000);

            // ---------- Focus / full-screen mode (hides sidebar) ----------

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
                $('#direct_challan_btn').click(function() {
                    var client_id = $('#client_id').val();
                    var site_id = $('#site_id').val();
                    if (!client_id || !site_id) {
                        Swal.fire({
                            icon: 'warning',
                            title: 'Client and Site required',
                            text: 'Please select Client and Site before selecting challans.'
                        });
                        return;
                    }
                    fillDirectChallanContextBar();
                    $('#challanModal').modal('show');
                    $.ajax({
                        url: 'get_direct_challans.php',
                        type: 'POST',
                        data: { client_id: client_id, site_id: site_id },
                        dataType: 'json',
                        success: function(data) {
                            $('#challan_select').html('<option value="">Select Challan</option>');
                            // Exclude challans already staged in this session's challan table
                            // (session-restored on page load, or added earlier this session)
                            // so the same challan can't be added twice.
                            var alreadyStaged = $('.challan_id').map(function() { return $(this).val(); }).get();
                            var eligible = data.filter(function(challan) {
                                return !alreadyStaged.includes(challan.challan_id.toString());
                            });
                            if (eligible.length === 0) {
                                $('#challan_select').append('<option value="">No eligible challans found</option>');
                            } else {
                                $.each(eligible, function(index, challan) {
                                    $('#challan_select').append('<option value="' + challan.challan_id + '" data-no="' + challan.challan_no + '" data-date="' + challan.challan_date + '" data-this-challan="' + challan.this_challan + '">' + challan.challan_no + ' (' + challan.challan_date + ')</option>');
                                });
                            }
                        },
                        error: function(xhr, status, error) {
                            Swal.fire({
                                icon: 'error',
                                title: 'Failed to load challans',
                                text: error
                            });
                        }
                    });
                });

                $('#challan_select').change(function() {
                    var selected = $(this).find('option:selected');
                    var challan_id = $(this).val();
                    if (!challan_id) return;
                    var challan_no = selected.data('no');
                    var challan_date = selected.data('date');
                    var this_challan = parseFloat(selected.data('this-challan') || 0).toFixed(2);
                    var rowCount = $('.challan-dynamic-row').length + 1;

                    var isDuplicate = false;
                    $('.challan-dynamic-row').each(function() {
                        if ($(this).find('.challan_id').val() === challan_id.toString()) {
                            isDuplicate = true;
                        }
                    });
                    if (isDuplicate) {
                        Swal.fire({
                            icon: 'warning',
                            title: 'Already added',
                            text: 'Challan ' + challan_no + ' is already added.'
                        });
                        $(this).val('');
                        return;
                    }

                    $('#challanDynamicRows .empty-row').remove();
                    $('#challanDynamicRows').append(
                        '<tr class="challan-dynamic-row">' +
                        '<td class="challan-row-number text-center">' + rowCount + '</td>' +
                        '<td class="text-start"><input type="text" style="width: 100% !important; font-size:14px !important;" class="challan_no" name="challan_no[]" value="' + challan_no + '" readonly></td>' +
                        '<td class="text-center"><input type="date" style="width: 100% !important; font-size:14px !important;" class="challan_date" name="challan_date[]" value="' + challan_date + '" readonly></td>' +
                        '<td class="text-end"><input type="text" style="width: 100% !important; font-size:14px !important; text-align:right !important;" class="this_challan" name="challan_sets[]" value="' + this_challan + '" readonly></td>' +
                        '<td class="text-center"><button type="button" class="btn-remove" title="Remove row"><i class="fa-regular fa-trash-can"></i></button></td>' +
                        '<td style="display:none;"><input type="hidden" class="challan_id" name="challan_id[]" value="' + challan_id + '"></td>' +
                        '</tr>'
                    );
                    updateChallanTotal();
                    $(this).val('');
                    $(this).find('option[value="' + challan_id + '"]').remove();
                });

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
                        ? '<td><input type="text" style="width: 100% !important; font-size:14px !important; text-align:right !important;" step="0.01" class="charge_value" placeholder="Amount" oninput="check_decimal(this);" required>' +
                            '<input type="hidden" class="value" name="value[]" value="0"></td>'
                        : '<td><input type="text" style="width: 100% !important; font-size:14px !important; text-align:right !important;" step="0.01" class="value" name="value[]" placeholder="Amount" oninput="check_decimal(this);" required></td>';
                    return '' +
                        '<tr class="dynamic-row ' + rowClass + '">' +
                            '<td class="row-number text-center"></td>' +
                            '<td colspan="3" class="ac-label-cell">' + label +
                                '<input type="hidden" class="width" name="width[]" value="0">' +
                                '<input type="hidden" class="height" name="height[]" value="0">' +
                            '</td>' +
                            '<td><textarea style="width: 100% !important; font-size:14px !important;" class="description charge_description" name="description[]" rows="1" placeholder="' + placeholder + '" required></textarea></td>' +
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

                $(document).on('click', '.challan-dynamic-row .btn-remove', function() {
                    $(this).closest('.challan-dynamic-row').remove();
                    updateChallanRowNumbers();
                    updateChallanTotal();
                    if ($('.challan-dynamic-row').length === 0) {
                        $('#challanDynamicRows').html('<tr class="empty-row"><td colspan="5">No challans added yet — pick one above to add it here.</td></tr>');
                    }
                    var client_id = $('#client_id').val();
                    var site_id = $('#site_id').val();
                    if (client_id && site_id) {
                        $.ajax({
                            url: 'get_direct_challans.php',
                            type: 'POST',
                            data: { client_id: client_id, site_id: site_id },
                            dataType: 'json',
                            success: function(data) {
                                $('#challan_select').html('<option value="">Select Challan</option>');
                                if (data.length === 0) {
                                    $('#challan_select').append('<option value="">No eligible challans found</option>');
                                } else {
                                    var selectedChallans = $('.challan_id').map(function() { return $(this).val(); }).get();
                                    $.each(data, function(index, challan) {
                                        if (!selectedChallans.includes(challan.challan_id.toString())) {
                                            $('#challan_select').append('<option value="' + challan.challan_id + '" data-no="' + challan.challan_no + '" data-date="' + challan.challan_date + '" data-this-challan="' + challan.this_challan + '">' + challan.challan_no + ' (' + challan.challan_date + ')</option>');
                                        }
                                    });
                                }
                            },
                            error: function(xhr, status, error) {
                                Swal.fire({
                                    icon: 'error',
                                    title: 'Failed to load challans',
                                    text: error
                                });
                            }
                        });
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

                $(document).on('input', '.value, #subtract_value', function() {
                    updateTotals();
                });

                $('#saveChallan').click(function(e) {
                    e.preventDefault();
                    var $btn = $(this).prop('disabled', true);
                    var challan_data = {
                        challan_ids: [],
                        challan_no: [],
                        challan_date: [],
                        challan_sets: []
                    };
                    $('.challan-dynamic-row').each(function() {
                        challan_data.challan_ids.push($(this).find('.challan_id').val());
                        challan_data.challan_no.push($(this).find('.challan_no').val());
                        challan_data.challan_date.push($(this).find('.challan_date').val());
                        challan_data.challan_sets.push($(this).find('.this_challan').val());
                    });
                    $.ajax({
                        url: 'save_challan_temp.php',
                        type: 'POST',
                        data: { challan_data: JSON.stringify(challan_data) },
                        dataType: 'json',
                        success: function(response) {
                            $btn.prop('disabled', false);
                            if (response.success) {
                                updateChallanTotal();
                                $('#challanModal').modal('hide');
                                Swal.fire({
                                    icon: 'success',
                                    title: 'Saved',
                                    text: response.message,
                                    timer: 1500,
                                    showConfirmButton: false
                                });
                            } else {
                                Swal.fire({
                                    icon: 'error',
                                    title: 'Failed to save',
                                    text: response.message
                                });
                            }
                        },
                        error: function(xhr, status, error) {
                            $btn.prop('disabled', false);
                            Swal.fire({
                                icon: 'error',
                                title: 'Error saving challan data',
                                text: error
                            });
                        }
                    });
                });

                // Submit is type="button" on purpose: run native validity checks, confirm via
                // SweetAlert, then submit the form with the "submit" flag PHP checks for.
                $('#submit_btn').on('click', function() {
                    var formEl = document.getElementById('bill_form');
                    if (!formEl.reportValidity()) {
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

            function updateTotals() {
                var basic_value = 0;
                $('.dynamic-row').each(function() {
                    var value = parseFloat($(this).find('.value').val()) || 0;
                    basic_value += value;
                });
                $('#grand_total_value').val(basic_value.toFixed(2));

                var subtract_value = parseFloat($('#subtract_value').val()) || 0;
                if (subtract_value > basic_value) {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Invalid Subtract Value',
                        text: 'Subtract value cannot exceed basic value.'
                    });
                    $('#subtract_value').val('');
                    subtract_value = 0;
                }
                var subtotal_value = basic_value - subtract_value;
                $('#subtotal_value').val(subtotal_value.toFixed(2));

                var taxable_value = subtotal_value;
                $('#taxable_value_for_gst').val(taxable_value.toFixed(2));

                var cgst = <?php echo json_encode($cgst); ?> || 0;
                var sgst = <?php echo json_encode($sgst); ?> || 0;
                var igst = <?php echo json_encode($igst); ?> || 0;
                var utgst = <?php echo json_encode($utgst); ?> || 0;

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
            }

            function updateChallanTotal() {
                var total_sets = 0;
                $('.challan-dynamic-row').each(function() {
                    total_sets += parseFloat($(this).find('.this_challan').val()) || 0;
                });
                $('#challan_total_sets').val(total_sets.toFixed(2));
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

            updateTotals();
            <?php if (!empty($challan_data)): ?>
                updateChallanTotal();
            <?php endif; ?>
        });
    </script>
</body>
</html>