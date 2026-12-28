<?php
include "./config/db.php";
include "./config/session.php";
require_once "./config/challan_date_rules.php";
require_once "./config/challan_functions.php";
include "./config/globals.php";

$alert_message = '';
$alert_type = '';

if (isset($_SESSION['alert_message'])) {
    $alert_message = htmlspecialchars($_SESSION['alert_message'] ?? '');
    $alert_type = $_SESSION['alert_type'];
    unset($_SESSION['alert_message'], $_SESSION['alert_type']);
}

$challan_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$edit_mode = isset($_GET['edit']) && $_GET['edit'] == 'true';

// "Back to Report" is only shown when this page was reached from the report page.
$report_flag = isset($_GET['report']) && $_GET['report'] === 'true';

// If we arrived here from the report page, `back` carries that report's own filter
// query string (see challan_report.php's challan_details_url() helper) so "Back to
// Report" restores those exact filters instead of dropping back to a blank report.
$report_back_query = isset($_GET['back']) ? $_GET['back'] : '';
$report_back_url = 'challan_report.php' . ($report_back_query !== '' ? ('?' . $report_back_query) : '');

$challan_data = null;
$challan_details = [];
$packing_notes = [];

if ($challan_id) {
    $stmt = $conn->prepare("
        SELECT c.challan_id, c.challan_no, c.challan_date, c.client_id, c.site_id, c.work_order_id, 
               c.challan_for_id, c.vehicle_id, c.total_this_challan, c.created_at, c.updated_at, 
               cm.name AS client_name, sm.site_name, w.work_order_no, w.work_order_date, cfm.challan_for, vm.registration_no
        FROM challans c
        LEFT JOIN client_master cm ON c.client_id = cm.client_id
        LEFT JOIN site_master sm ON c.site_id = sm.site_id
        LEFT JOIN work_orders w ON c.work_order_id = w.work_order_id
        JOIN challan_for_master cfm ON c.challan_for_id = cfm.challan_for_id
        LEFT JOIN vehicle_master vm ON c.vehicle_id = vm.vehicle_id
        WHERE c.challan_id = ? AND cfm.challan_related_to = 'OTHERS' AND cfm.challan_for != 'ALUMINIUM SCRAP'
    ");
    $stmt->bind_param("i", $challan_id);
    $stmt->execute();
    $challan_data = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($challan_data) {
        $challan_data = array_map(fn($v) => is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES | ENT_HTML5) : $v, $challan_data);
    }

    if ($challan_data) {
        $stmt = $conn->prepare("
            SELECT cd.challan_id, cd.location, cd.description, cd.this_challan, cd.remarks
            FROM challan_details cd
            WHERE cd.challan_id = ?
        ");
        $stmt->bind_param("i", $challan_id);
        $stmt->execute();
        $challan_details = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        $challan_details = array_map(fn($row) => array_map(fn($v) => is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES | ENT_HTML5) : $v, $row), $challan_details);

        $stmt = $conn->prepare("
            SELECT note, hsn
            FROM challan_packing_note
            WHERE challan_id = ?
        ");
        $stmt->bind_param("i", $challan_id);
        $stmt->execute();
        $packing_notes = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        $packing_notes = array_map(fn($row) => array_map(fn($v) => is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES | ENT_HTML5) : $v, $row), $packing_notes);
    }
}

// Only the LATEST challan of its own Challan For on the work order can be edited or deleted
// (see challan_newer_same_type() in config/challan_functions.php). Direct challans (no
// work_order_id) are always editable.
$is_latest_challan = false;
$newer_same_type = null;
if ($challan_data) {
    $newer_same_type = challan_newer_same_type($conn, $challan_id, $challan_data['work_order_id'], $challan_data['challan_for_id']);
    $is_latest_challan = ($newer_same_type === null);
}

// Block edit if not the latest challan of its Challan For
if ($edit_mode && !$is_latest_challan) {
    $edit_mode = false;
    $alert_message = "This challan cannot be edited. " . challan_newer_same_type_message($newer_same_type, 'edited');
    $alert_type = "warning";
}

if (isset($_POST['submit']) && $edit_mode) {
    // The finally block below closes $stmt. Start from null so a statement left over from the page's
    // loading queries (already closed) is never closed twice when the save fails early - that used to
    // throw inside finally and swallow the error message.
    $stmt = null;
    try {
        $conn->begin_transaction();

        $challan_no = trim($_POST['challan_no']);
        $challan_date = $_POST['challan_date'];
        $client_id = (int)$_POST['client_id'];
        $site_id = (int)$_POST['site_id'];
        $work_order_id = $_POST['work_order_id'] === 'direct' ? null : (int)$_POST['work_order_id'];
        // challan date: not before the linked work order date (future dates allowed)
        validate_challan_date($conn, $challan_date, $work_order_id);
        $challan_for_id = (int)$_POST['challan_for_id'];

        // Changing the work order or Challan For is allowed only if this challan would also be the
        // latest of the NEW work order + Challan For (no challan of that pair created after it).
        if ((int)$work_order_id !== (int)$challan_data['work_order_id'] || $challan_for_id !== (int)$challan_data['challan_for_id']) {
            $newer_new_type = challan_newer_same_type($conn, $challan_id, $work_order_id, $challan_for_id);
            if ($newer_new_type) {
                throw new Exception("This challan cannot be changed to that work order / Challan For: challan " . $newer_new_type['challan_no'] . " of that type was created after this one. Only the latest challan of each Challan For can be edited.");
            }
        }

        // Vehicle Reg No is optional for "Others" challans - stored as NULL when not selected.
        $vehicle_id = $_POST['vehicle_id'] === '' ? null : (int)$_POST['vehicle_id'];
        $total_this_challan = (float)$_POST['total_this_challan'];

        $stmt = $conn->prepare("
            UPDATE challans SET
                challan_no = ?, challan_date = ?, client_id = ?, site_id = ?,
                work_order_id = ?, challan_for_id = ?, vehicle_id = ?, 
                total_this_challan = ?, updated_at = NOW()
            WHERE challan_id = ?
        ");
        $stmt->bind_param(
            "ssiiiiidi",
            $challan_no, $challan_date, $client_id, $site_id, $work_order_id,
            $challan_for_id, $vehicle_id, $total_this_challan, $challan_id
        );
        if (!$stmt->execute()) {
            throw new Exception("Failed to update challan: " . $conn->error);
        }

        $stmt = $conn->prepare("DELETE FROM challan_details WHERE challan_id = ?");
        $stmt->bind_param("i", $challan_id);
        $stmt->execute();

        $stmt_details = $conn->prepare("
            INSERT INTO challan_details (
                challan_id, location, description, this_challan, remarks
            ) VALUES (?, ?, ?, ?, ?)
        ");
        foreach ($_POST['location'] as $index => $location) {
            $location = trim($location);
            $description = trim($_POST['description'][$index]);
            $this_challan = (float)$_POST['this_challan'][$index];
            $remarks = trim($_POST['remarks'][$index]);
            $stmt_details->bind_param(
                "issds",
                $challan_id, $location, $description, $this_challan, $remarks
            );
            if (!$stmt_details->execute()) {
                throw new Exception("Failed to insert challan details: " . $conn->error);
            }
        }

        $stmt = $conn->prepare("DELETE FROM challan_packing_note WHERE challan_id = ?");
        $stmt->bind_param("i", $challan_id);
        $stmt->execute();

        // Packing notes are optional; HSN is optional per row, and entirely blank rows are skipped.
        if (!empty($_POST['note'])) {
            $stmt_packing = $conn->prepare("
                INSERT INTO challan_packing_note (challan_id, note, hsn) 
                VALUES (?, ?, ?)
            ");
            foreach ($_POST['note'] as $index => $note) {
                $note = trim($note);
                $hsn = trim($_POST['hsn'][$index] ?? '');

                if ($note === '' && $hsn === '') {
                    continue;
                }

                $stmt_packing->bind_param(
                    "iss",
                    $challan_id, $note, $hsn
                );
                if (!$stmt_packing->execute()) {
                    throw new Exception("Failed to insert packing note: " . $conn->error);
                }
            }
        }

        $conn->commit();
        $_SESSION['alert_message'] = "Challan updated successfully!";
        $_SESSION['alert_type'] = "success";
        header("Location: challan_details_others.php?id=$challan_id");
        exit;
    } catch (Exception $e) {
        app_log_exception($e);
        $conn->rollback();
        // Show the error on THIS page render (the form is re-drawn right here, not redirected),
        // instead of leaving it in the session for whichever page is opened next.
        $alert_message = "Error: " . htmlspecialchars($e->getMessage());
        $alert_type = "danger";
    } finally {
        if (isset($stmt)) $stmt->close();
        if (isset($stmt_details)) $stmt_details->close();
        if (isset($stmt_packing)) $stmt_packing->close();
    }
}
?>

<!doctype html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>Others Challan Details</title>
    <?php include "./plugins/header_links.php"; ?>
    <script src="./includes/common.js"></script>
    <style>
        body { margin: 0; }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        td {
            border: 1px solid #000 !important;
            vertical-align: middle;
        }
        th {
            border: 1px solid #000 !important;
            background-color: #507596 !important;
            color: white !important;
            text-align: center !important;
        }
        #challanDetailsTable {
            table-layout: fixed;
            width: 100%;
        }
        #challanDetailsTable th {
            font-size: 14px !important;
            padding: 3px 2px !important;
        }
        #challanDetailsTable td {
            font-size: 14px !important;
            padding: 3px 2px !important;
        }
        /* LOCATION + DESCRIPTION headers left-aligned (overrides the generic centered th rule) */
        #challanDetailsTable thead th:nth-child(2),
        #challanDetailsTable thead th:nth-child(3) {
            text-align: left !important;
        }
        /* Column alignment for Challan Details table body cells (header text is always centered) */
        #challanDetailsTable tbody td:nth-child(1) { text-align: center !important; }
        #challanDetailsTable tbody td:nth-child(2) { text-align: left   !important; }
        #challanDetailsTable tbody td:nth-child(3) { text-align: left   !important; }
        #challanDetailsTable tbody td:nth-child(4) { text-align: center !important; }
        #challanDetailsTable tbody td:nth-child(5) { text-align: left   !important; }
        #challanDetailsTable tbody td:nth-child(6) { text-align: center !important; overflow: visible !important; }
        /* Footer total alignment */
        #challanDetailsTable tfoot #total_this_challan { text-align: center !important; }
        #challanDetailsTable td input,
        #challanDetailsTable td select,
        #challanDetailsTable td textarea {
            text-align: inherit !important;
            width: 100% !important;
            box-sizing: border-box !important;
            font-size: 14px !important;
            padding: 0 !important;
            margin: 0 !important;
            background-color: #fff !important;
            border: 1px solid #ccd0d5 !important;
            border-radius: 2px !important;
            outline: none !important;
            box-shadow: none !important;
        }
        #challanDetailsTable td input,
        #challanDetailsTable td select {
            height: 24px !important;
            line-height: 22px !important;
        }
        #challanDetailsTable td textarea {
            height: 24px !important;
            line-height: 1.2 !important;
            padding: 2px 4px !important;
            resize: none !important;
            overflow: hidden !important;
        }
        #challanDetailsTable td input:focus,
        #challanDetailsTable td select:focus,
        #challanDetailsTable td textarea:focus {
            border-color: #507596 !important;
            box-shadow: 0 0 0 2px rgba(80, 117, 150, 0.25) !important;
        }
        #challanDetailsTable td input[readonly],
        #challanDetailsTable td textarea[readonly] {
            background-color: #eef1f4 !important;
            border-color: #dfe3e8 !important;
            color: #6c757d !important;
        }
        tbody tr:nth-child(even) { background-color: rgba(0, 0, 0, 0.05) !important; }
        tbody tr:hover { background-color: rgba(0, 0, 0, 0.1) !important; }

        /* Row drag-to-reorder via the # column (edit mode only) */
        #challanDetailsTable tbody .row-number {
            cursor: grab;
        }
        #challanDetailsTable tbody .row-number:active {
            cursor: grabbing;
        }
        #challanDetailsTable tbody tr.dragging {
            opacity: 0.5;
        }
        #challanDetailsTable tbody tr.drag-over-top {
            box-shadow: inset 0 2px 0 0 #507596 !important;
        }
        #challanDetailsTable tbody tr.drag-over-bottom {
            box-shadow: inset 0 -2px 0 0 #507596 !important;
        }

        /* ---------- Footer / grand-total row ---------- */
        .grand-total {
            font-weight: bold !important;
            background-color: #507596 !important;
            color: white !important;
        }
        #challanDetailsTable tfoot tr.grand-total {
            height: 40px !important;
        }
        #challanDetailsTable tfoot tr.grand-total td {
            font-size: 16px !important;
            font-weight: 800 !important;
            text-transform: uppercase !important;
            padding: 8px 4px !important;
        }
        /* Footer inputs match the exact same box dimensions/style as the body row inputs above them */
        #challanDetailsTable tfoot tr.grand-total input {
            width: 100% !important;
            height: 24px !important;
            line-height: 22px !important;
            font-size: 14px !important;
            font-weight: 700 !important;
            text-transform: none !important;
            box-sizing: border-box !important;
            padding: 0 !important;
            margin: 0 !important;
            background-color: #fff !important;
            color: #000 !important;
            border: 1px solid #ccd0d5 !important;
            border-radius: 2px !important;
        }

        /* Small in-row remove buttons (icon-only, matches the other Challan pages) */
        #challanDetailsTable tbody td:last-child,
        #packingNoteTable tbody td:last-child {
            background-color: #fff !important;
        }
        .btn-remove {
            background: transparent !important;
            color: #c82333 !important;
            border: none !important;
            border-radius: 4px !important;
            box-shadow: none !important;
            font-size: 16px !important;
            line-height: 1 !important;
            cursor: pointer !important;
            padding: 4px !important;
            margin: 0 !important;
        }
        .btn-remove:hover {
            background-color: rgba(200, 35, 51, 0.1) !important;
            color: #8f1420 !important;
        }

        .action-btn {
            font-size: 15px !important;
            padding: 9px 22px !important;
            border: none !important;
            border-radius: 5px !important;
            cursor: pointer !important;
            display: inline-flex !important;
            align-items: center !important;
            gap: 8px !important;
            text-decoration: none !important;
        }
        .btn-copy-paste.action-btn {
            padding: 8px 18px !important;
            font-size: 14px !important;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.5) !important;
        }
        .btn-add.action-btn {
            background-color: rgb(0, 185, 62) !important;
            color: white !important;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.5) !important;
            padding: 8px 18px !important;
            font-size: 14px !important;
        }
        .btn-add.action-btn:hover {
            background-color: rgb(2, 126, 53) !important;
            color: white !important;
        }
        .form-footer-actions {
            display: flex;
            justify-content: flex-end;
            align-items: center;
            gap: 14px;
            flex-wrap: wrap;
        }
        input, textarea, select {
            width: 100% !important;
            box-sizing: border-box !important;
            border: none !important;
            font-size: 13px !important;
            padding: 2px 3px !important;
        }
        .form-control, .form-select {
            font-size: 15px !important;
            padding: 5px !important;
        }
        .card-body { padding: 5px !important; }
        .app-content { padding: 5px !important; }
        .form-label { font-size: 13px !important; margin-bottom: 1px !important; font-weight: 600 !important; }
        .mb-2 { margin-bottom: 5px !important; }
        h5 { font-size: 16px !important; margin: 5px 0 !important; font-weight: 600 !important; }
        /* Action button color scheme: Back/Cancel = secondary, Print = primary, Edit = warning, Update = success */
        .btn-secondary.action-btn {
            background-color: #6c757d !important;
            color: #fff !important;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.5) !important;
        }
        .btn-secondary.action-btn:hover {
            background-color: #565e64 !important;
        }
        .btn-primary.action-btn {
            background-color: rgb(0, 123, 255) !important;
            color: white !important;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.5) !important;
        }
        .btn-primary.action-btn:hover {
            background-color: rgb(0, 86, 179) !important;
            color: white !important;
        }
        .btn-warning.action-btn {
            background-color: #ffc107 !important;
            color: #212529 !important;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.5) !important;
        }
        .btn-warning.action-btn:hover {
            background-color: #e0a800 !important;
        }
        .btn-success.action-btn {
            background-color: rgb(0, 185, 62) !important;
            color: white !important;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.5) !important;
        }
        .btn-success.action-btn:hover {
            background-color: rgb(2, 126, 53) !important;
            color: white !important;
        }
        input[readonly], textarea[readonly] {
            background-color: #e9ecef !important;
            color: #6c757d !important;
        }
        .table-container {
            height: 380px !important;
            overflow-y: auto !important;
            overflow-x: hidden !important;
            scrollbar-width: thin !important;
            background-color: white !important;
            box-shadow: 0 0 15px rgba(0, 0, 0, 0.3) !important;
        }
        #challanDetailsTable thead tr > th {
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

        /* Header info table (Challan No / Date / Client / Site / Order No / Challan For / Vehicle) */
        .header-info-table {
            font-size: 16px;
        }
        .header-info-table td {
            padding: 4px 8px !important;
            vertical-align: middle !important;
        }
        .header-info-table .label-cell {
            width: 1%;
            background-color: #f1f3f5 !important;
            font-weight: 600;
            font-size: 15px !important;
            white-space: nowrap;
        }
        .header-info-table .input-cell {
            width: auto;
        }
        .header-info-table .input-cell.empty {
            background-color: #fafafa !important;
        }
        .header-info-table input.form-control,
        .header-info-table select.form-select {
            font-size: 16px !important;
            padding: 4px 8px !important;
        }
        .header-info-table input.text-start {
            text-align: left !important;
        }
        .header-info-table input:disabled,
        .header-info-table input[readonly],
        .header-info-table select:disabled {
            background-color: #eef1f4 !important;
            color: #6c757d !important;
        }

        /* Focus / full-screen mode: hides the sidebar so the challan table gets full width */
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
</head>
<body class="layout-fixed sidebar-expand-lg sidebar-mini bg-body-tertiary">
    <div class="app-wrapper">
        <?php include "./includes/sidebar.php"; ?>
        <?php include "./includes/navbar.php"; ?>
        <main class="app-main pt-2">
            <div class="app-content">
                <div class="container-fluid">
                    <div class="row">
                        <div class="col-12">
                            <?php if ($alert_message): ?>
                                <div class="alert alert-<?php echo $alert_type; ?> alert-dismissible fade show" role="alert">
                                    <?php echo $alert_message; ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                                </div>
                            <?php endif; ?>
                            <?php if (!$challan_data): ?>
                                <div class="alert alert-danger">Challan not found or invalid type.</div>
                                <?php if ($report_flag): ?>
                                    <a href="<?php echo htmlspecialchars($report_back_url); ?>" class="btn btn-secondary action-btn"><i class="fa-solid fa-arrow-left"></i> Back to Report</a>
                                <?php endif; ?>
                            <?php else: ?>
                                <div class="card">
                                    <div class="card-body">
                                        <form id="challanForm" method="POST" action="" class="bg-secondary-subtle p-3">

                                            <!-- Header info: Row1[Challan No, Client, Challan For]
                                                 Row2[Challan Date, Site, Vehicle Reg No]
                                                 Row3[(empty), Work Order, Work Order Date] -->
                                            <table class="header-info-table mb-2">
                                                <tbody>
                                                    <tr>
                                                        <td class="label-cell">Challan No <span class="text-danger">*</span></td>
                                                        <td class="input-cell"><input type="text" class="form-control form-control-sm" name="challan_no" value="<?php echo htmlspecialchars($challan_data['challan_no'] ?? ''); ?>" autocomplete="off" <?php echo $edit_mode ? 'required' : 'readonly'; ?>></td>
                                                        <td class="label-cell">Client <span class="text-danger">*</span></td>
                                                        <td class="input-cell">
                                                            <?php if ($edit_mode): ?>
                                                                <select class="form-select form-select-sm" name="client_id" id="client_id" required>
                                                                    <option value="">Select Client</option>
                                                                    <?php
                                                                    $stmt = $conn->prepare("SELECT client_id, name FROM client_master");
                                                                    $stmt->execute();
                                                                    $result = $stmt->get_result();
                                                                    while ($row = $result->fetch_assoc()) {
                                                                        $selected = $challan_data['client_id'] == $row['client_id'] ? 'selected' : '';
                                                                        echo "<option value='{$row['client_id']}' $selected>" . htmlspecialchars($row['name'] ?? '') . "</option>";
                                                                    }
                                                                    $stmt->close();
                                                                    ?>
                                                                </select>
                                                            <?php else: ?>
                                                                <input type="text" class="form-control form-control-sm" value="<?php echo htmlspecialchars($challan_data['client_name'] ?? ''); ?>" readonly>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td class="label-cell">Challan For <span class="text-danger">*</span></td>
                                                        <td class="input-cell">
                                                            <?php if ($edit_mode): ?>
                                                                <select class="form-select form-select-sm" name="challan_for_id" required>
                                                                    <option value="">Select Challan For</option>
                                                                    <?php
                                                                    $stmt = $conn->prepare("SELECT challan_for_id, challan_for FROM challan_for_master WHERE challan_related_to = 'OTHERS' AND challan_for != 'ALUMINIUM SCRAP'");
                                                                    $stmt->execute();
                                                                    $result = $stmt->get_result();
                                                                    while ($row = $result->fetch_assoc()) {
                                                                        $selected = $challan_data['challan_for_id'] == $row['challan_for_id'] ? 'selected' : '';
                                                                        $challan_for = html_entity_decode($row['challan_for'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                                                                        echo "<option value='{$row['challan_for_id']}' $selected>" . htmlspecialchars($challan_for) . "</option>";
                                                                    }
                                                                    $stmt->close();
                                                                    ?>
                                                                </select>
                                                            <?php else: ?>
                                                                <input type="text" class="form-control form-control-sm" value="<?php echo htmlspecialchars($challan_data['challan_for'] ?? ''); ?>" readonly>
                                                            <?php endif; ?>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td class="label-cell">Challan Date <span class="text-danger">*</span></td>
                                                        <td class="input-cell"><input type="date" autocomplete="off" class="form-control form-control-sm text-start" name="challan_date" value="<?php echo $challan_data['challan_date']; ?>" <?php echo $edit_mode ? 'required' : 'readonly'; ?>></td>
                                                        <td class="label-cell">Site <span class="text-danger">*</span></td>
                                                        <td class="input-cell">
                                                            <?php if ($edit_mode): ?>
                                                                <select class="form-select form-select-sm" name="site_id" id="site_id" required>
                                                                    <option value="">Select Site</option>
                                                                    <?php
                                                                    $stmt = $conn->prepare("SELECT site_id, site_name FROM site_master WHERE client_id = ?");
                                                                    $stmt->bind_param("i", $challan_data['client_id']);
                                                                    $stmt->execute();
                                                                    $result = $stmt->get_result();
                                                                    while ($row = $result->fetch_assoc()) {
                                                                        $selected = $challan_data['site_id'] == $row['site_id'] ? 'selected' : '';
                                                                        echo "<option value='{$row['site_id']}' $selected>" . htmlspecialchars($row['site_name'] ?? '') . "</option>";
                                                                    }
                                                                    $stmt->close();
                                                                    ?>
                                                                </select>
                                                            <?php else: ?>
                                                                <input type="text" class="form-control form-control-sm" value="<?php echo htmlspecialchars($challan_data['site_name'] ?? ''); ?>" readonly>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td class="label-cell">Vehicle Reg No</td>
                                                        <td class="input-cell">
                                                            <?php if ($edit_mode): ?>
                                                                <select class="form-select form-select-sm" name="vehicle_id">
                                                                    <option value="">Select Vehicle</option>
                                                                    <?php
                                                                    $stmt = $conn->prepare("SELECT vehicle_id, registration_no FROM vehicle_master WHERE is_active = 1");
                                                                    $stmt->execute();
                                                                    $result = $stmt->get_result();
                                                                    while ($row = $result->fetch_assoc()) {
                                                                        $selected = $challan_data['vehicle_id'] == $row['vehicle_id'] ? 'selected' : '';
                                                                        $registration_no = html_entity_decode($row['registration_no'] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
                                                                        echo "<option value='{$row['vehicle_id']}' $selected>" . htmlspecialchars($registration_no) . "</option>";
                                                                    }
                                                                    $stmt->close();
                                                                    ?>
                                                                </select>
                                                            <?php else: ?>
                                                                <input type="text" class="form-control form-control-sm" value="<?php echo htmlspecialchars($challan_data['registration_no'] ?? ''); ?>" readonly>
                                                            <?php endif; ?>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td class="label-cell empty"></td>
                                                        <td class="input-cell empty"></td>
                                                        <td class="label-cell">Work Order <span class="text-danger">*</span></td>
                                                        <td class="input-cell">
                                                            <?php if ($edit_mode): ?>
                                                                <select class="form-select form-select-sm" name="work_order_id" id="work_order_id" required>
                                                                    <option value="">Select Order No</option>
                                                                    <option value="direct" <?php echo is_null($challan_data['work_order_id']) ? 'selected' : ''; ?>>DIRECT</option>
                                                                    <?php
                                                                    $stmt = $conn->prepare("SELECT work_order_id, work_order_no, work_order_date FROM work_orders WHERE site_id = ?");
                                                                    $stmt->bind_param("i", $challan_data['site_id']);
                                                                    $stmt->execute();
                                                                    $result = $stmt->get_result();
                                                                    while ($row = $result->fetch_assoc()) {
                                                                        $selected = $challan_data['work_order_id'] == $row['work_order_id'] ? 'selected' : '';
                                                                        $wo_date = htmlspecialchars($row['work_order_date'] ?? '');
                                                                        echo "<option value='{$row['work_order_id']}' data-date='{$wo_date}' $selected>" . htmlspecialchars($row['work_order_no'] ?? '') . "</option>";
                                                                    }
                                                                    $stmt->close();
                                                                    ?>
                                                                </select>
                                                            <?php else: ?>
                                                                <input type="text" class="form-control form-control-sm" value="<?php echo htmlspecialchars($challan_data['work_order_no'] ?: 'Direct'); ?>" readonly>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td class="label-cell">Work Order Date</td>
                                                        <td class="input-cell">
                                                            <!-- Displayed using the dd/mm/yyyy format via formatDateForDisplay().
                                                                 Blank when the challan is "Direct" (no underlying work order to fetch a date from). -->
                                                            <input type="text" class="form-control form-control-sm text-start" id="work_order_date_display" data-raw="<?php echo htmlspecialchars($challan_data['work_order_date'] ?? ''); ?>" readonly>
                                                        </td>
                                                    </tr>
                                                </tbody>
                                            </table>

                                            <h5>Challan Details</h5>
                                            <div class="table-container">
                                                <table id="challanDetailsTable">
                                                    <colgroup>
                                                        <col style="width:4%">
                                                        <col style="width:13%">
                                                        <col style="width:46%">
                                                        <col style="width:10%">
                                                        <col style="width:23%">
                                                        <col style="width:4%">
                                                    </colgroup>
                                                    <thead>
                                                        <tr>
                                                            <th>#</th>
                                                            <th>LOCATION</th>
                                                            <th>DESCRIPTION</th>
                                                            <th>THIS CHALLAN</th>
                                                            <th>REMARKS</th>
                                                            <th></th>
                                                        </tr>
                                                    </thead>
                                                    <tbody id="dynamicRows">
                                                        <?php if (!empty($challan_details)): ?>
                                                            <?php foreach ($challan_details as $index => $detail): ?>
                                                                <tr class="dynamic-row"<?php echo $edit_mode ? ' draggable="true"' : ''; ?>>
                                                                    <td class="row-number"<?php echo $edit_mode ? ' title="Drag to reorder"' : ''; ?>><?php echo $index + 1; ?></td>
                                                                    <td><input type="text" class="location" name="location[]" value="<?php echo htmlspecialchars($detail['location'] ?? ''); ?>" <?php echo $edit_mode ? 'required' : 'readonly'; ?>></td>
                                                                    <td><input type="text" class="description" name="description[]" value="<?php echo htmlspecialchars($detail['description'] ?? ''); ?>" <?php echo $edit_mode ? 'required' : 'readonly'; ?>></td>
                                                                    <td><input type="text" class="this_challan" name="this_challan[]" value="<?php echo number_format((float)$detail['this_challan'], 2, '.', ''); ?>" oninput="check_decimal(this);" maxlength="10" autocomplete="off" <?php echo $edit_mode ? 'required' : 'readonly'; ?>></td>
                                                                    <td><input type="text" class="remarks" name="remarks[]" value="<?php echo htmlspecialchars($detail['remarks'] ?? ''); ?>" <?php echo $edit_mode ? '' : 'readonly'; ?>></td>
                                                                    <td class="text-center">
                                                                        <?php if ($edit_mode): ?>
                                                                            <button type="button" class="btn-remove" title="Remove row"><i class="fa-regular fa-trash-can"></i></button>
                                                                        <?php endif; ?>
                                                                    </td>
                                                                </tr>
                                                            <?php endforeach; ?>
                                                        <?php else: ?>
                                                            <tr class="dynamic-row"<?php echo $edit_mode ? ' draggable="true"' : ''; ?>>
                                                                <td class="row-number"<?php echo $edit_mode ? ' title="Drag to reorder"' : ''; ?>>1</td>
                                                                <td><input type="text" class="location" name="location[]" <?php echo $edit_mode ? 'required' : 'readonly'; ?>></td>
                                                                <td><input type="text" class="description" name="description[]" <?php echo $edit_mode ? 'required' : 'readonly'; ?>></td>
                                                                <td><input type="text" class="this_challan" name="this_challan[]" oninput="check_decimal(this);" maxlength="10" autocomplete="off" <?php echo $edit_mode ? 'required' : 'readonly'; ?>></td>
                                                                <td><input type="text" class="remarks" name="remarks[]" <?php echo $edit_mode ? '' : 'readonly'; ?>></td>
                                                                <td class="text-center">
                                                                    <?php if ($edit_mode): ?>
                                                                        <button type="button" class="btn-remove" title="Remove row"><i class="fa-regular fa-trash-can"></i></button>
                                                                    <?php endif; ?>
                                                                </td>
                                                            </tr>
                                                        <?php endif; ?>
                                                    </tbody>
                                                    <tfoot>
                                                        <tr class="grand-total">
                                                            <td colspan="3" style="text-align:right !important;">Total</td>
                                                            <td><input type="text" id="total_this_challan" name="total_this_challan" value="<?php echo number_format((float)$challan_data['total_this_challan'], 2, '.', ''); ?>" readonly></td>
                                                            <td></td>
                                                            <td></td>
                                                        </tr>
                                                    </tfoot>
                                                </table>
                                            </div>
                                            <?php if ($edit_mode): ?>
                                                <div class="text-end mt-2 mb-2 mr-2">
                                                    <button type="button" id="addRow" class="btn btn-add action-btn"><i class="fa-solid fa-plus"></i> Add Row</button>
                                                </div>
                                            <?php endif; ?>
                                            <div class="row mt-3">
                                                <div class="col-md-8">
                                                    <div class="card" style="max-width: 738px;"><!-- packing notes: sized for an 80-character note -->
                                                        <div class="card-body">
                                                            <h5>Packing Notes - HSN <small class="text-muted" style="font-size:12px;">(both fields optional)</small></h5>
                                                            <table id="packingNoteTable" style="width: 100% !important; table-layout: fixed;"><!-- HSN and delete columns fixed (a 20-character HSN shows in full); the note box takes the rest -->
                                                                <thead>
                                                                    <tr>
                                                                        <th>Packing/Note</th>
                                                                        <th style="width: 155px !important;">HSN</th>
                                                                        <th style="width: 45px !important;"></th>
                                                                    </tr>
                                                                </thead>
                                                                <tbody id="packingNoteRows">
                                                                    <?php if (!empty($packing_notes)): ?>
                                                                        <?php foreach ($packing_notes as $index => $note): ?>
                                                                            <tr class="packing-note-row">
                                                                                <td><input type="text" style="font-size:14px !important;" name="note[]" class="note form-control form-control-sm" value="<?php echo htmlspecialchars($note['note'] ?? ''); ?>" maxlength="80" <?php echo $edit_mode ? '' : 'readonly'; ?>></td>
                                                                                <td><input type="text" style="font-size:14px !important;" name="hsn[]" class="hsn form-control form-control-sm" value="<?php echo htmlspecialchars($note['hsn'] ?? ''); ?>" maxlength="20" <?php echo $edit_mode ? '' : 'readonly'; ?>></td>
                                                                                <td class="text-center">
                                                                                    <?php if ($edit_mode): ?>
                                                                                        <button type="button" class="btn-remove" title="Remove row"><i class="fa-regular fa-trash-can"></i></button>
                                                                                    <?php endif; ?>
                                                                                </td>
                                                                            </tr>
                                                                        <?php endforeach; ?>
                                                                    <?php else: ?>
                                                                        <tr class="packing-note-row">
                                                                            <td><input type="text" style="font-size:14px !important;" name="note[]" class="note form-control form-control-sm" maxlength="80" <?php echo $edit_mode ? '' : 'readonly'; ?>></td>
                                                                            <td><input type="text" style="font-size:14px !important;" name="hsn[]" class="hsn form-control form-control-sm" maxlength="20" <?php echo $edit_mode ? '' : 'readonly'; ?>></td>
                                                                            <td class="text-center">
                                                                                <?php if ($edit_mode): ?>
                                                                                    <button type="button" class="btn-remove" title="Remove row"><i class="fa-regular fa-trash-can"></i></button>
                                                                                <?php endif; ?>
                                                                            </td>
                                                                        </tr>
                                                                    <?php endif; ?>
                                                                </tbody>
                                                            </table>
                                                            <?php if (true): ?>
                                                                <div class="text-end mt-2">
                                                                    <button type="button" id="copyPackingNotes" class="btn btn-warning btn-copy-paste action-btn"><i class="fa-solid fa-copy"></i> Copy</button>
                                                                    <?php if ($edit_mode): ?>
                                                                    <button type="button" id="pastePackingNotes" class="btn btn-primary btn-copy-paste action-btn"><i class="fa-solid fa-paste"></i> Paste</button>
                                                                    <button type="button" id="addPackingNoteRow" class="btn btn-add action-btn"><i class="fa-solid fa-plus"></i> Add Note</button>
                                                                    <?php endif; ?>
                                                                </div>
                                                            <?php endif; ?>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>

                                            <!-- All action buttons grouped together below the form -->
                                            <div class="form-footer-actions mt-2 mb-2">
                                                <?php if (!$edit_mode): ?>
                                                    <?php if ($report_flag): ?>
                                                        <a href="<?php echo htmlspecialchars($report_back_url); ?>" class="btn btn-secondary action-btn"><i class="fa-solid fa-arrow-left"></i> Back to Report</a>
                                                    <?php endif; ?>
                                                    <a href="challan_print_others.php?challan_id=<?php echo $challan_id; ?>" target="_blank" rel="noopener" class="btn btn-primary action-btn"><i class="fa-solid fa-print"></i> Print</a>
                                                    <?php if ($is_latest_challan && can('challan_others', 'delete')): ?>
                                                        <button type="button" class="btn btn-danger action-btn" id="delete_challan_btn" data-challan-no="<?php echo htmlspecialchars($challan_data['challan_no'] ?? ''); ?>"><i class="fa-regular fa-trash-can"></i> Delete</button>
                                                    <?php endif; ?>
                                                    <?php if ($is_latest_challan): ?>
                                                        <a href="challan_details_others.php?id=<?php echo $challan_id; ?>&edit=true<?php echo $report_flag ? '&report=true' : ''; ?>" class="btn btn-warning action-btn"><i class="fa-regular fa-pen-to-square"></i> Edit Challan</a>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <a href="challan_details_others.php?id=<?php echo $challan_id; ?><?php echo $report_flag ? '&report=true' : ''; ?>" class="btn btn-secondary action-btn"><i class="fa-solid fa-xmark"></i> Cancel</a>
                                                    <button type="button" id="updateChallanBtn" class="btn btn-success action-btn">Update Challan</button>
                                                <?php endif; ?>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </main>
        <?php include "./includes/footer.php"; ?>
        <?php include "./plugins/footer_links.php"; ?>
        <script src="includes/challan_date_limit.js"></script>
        <script src="includes/form_invalid_fields.js"></script>
        <script>
            $(document).ready(function() {
                setTimeout(function() { $('.alert').alert('close'); }, 5000);

                // Tab / Shift+Tab skips readonly/disabled fields in the details table
                enableTabSkipReadonly('#challanDetailsTable');

                // ---------- Focus / full-screen mode (hides sidebar) ----------

                // ---------- Work Order Date: render using the browser/OS's own locale format ----------
                // W.O. date always shown as dd/mm/yyyy (value comes as yyyy-mm-dd)
                function formatDateForDisplay(dateStr) {
                    if (!dateStr) return '';
                    var m = String(dateStr).match(/^(\d{4})-(\d{2})-(\d{2})/);
                    return m ? m[3] + '/' + m[2] + '/' + m[1] : dateStr;
                }
                (function() {
                    var $dateField = $('#work_order_date_display');
                    $dateField.val(formatDateForDisplay($dateField.data('raw')));
                })();

// ---------- Copy / Paste packing notes ----------

                    $('#copyPackingNotes').click(function() {

                        var rows = [];

                        $('.packing-note-row').each(function() {

                            var note = ($(this).find('.note').val() || '').trim();

                            var hsn = ($(this).find('.hsn').val() || '').trim();

                            if (note || hsn) rows.push({ note: note, hsn: hsn });

                        });

                        if (!rows.length) {

                            Swal.fire({ icon: 'info', title: 'Nothing to copy', text: 'There are no packing notes to copy.', timer: 1500, showConfirmButton: false });

                            return;

                        }

                        if (!navigator.clipboard || !navigator.clipboard.writeText) {

                            alert('Clipboard access is not available in this browser.');

                            return;

                        }

                        // JSON payload (same approach as Work Order Copy/Paste) so it round-trips exactly.

                        var payload = JSON.stringify({ type: 'challan_packing_notes', rows: rows });

                        navigator.clipboard.writeText(payload).then(function() {

                            Swal.fire({ icon: 'success', title: 'Copied', text: rows.length + ' packing note(s) copied to clipboard.', timer: 1500, showConfirmButton: false });

                        }).catch(function() {

                            alert('Could not copy to clipboard. Please check browser permissions.');

                        });

                    });


                                    <?php if ($edit_mode): ?>
                    var MAX_DETAIL_ROWS = 15;
                    var MAX_PACKING_ROWS = 10;

                    $('#client_id').change(function() {
                        var client_id = $(this).val();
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
                                $('#work_order_id').html('<option value="">Select Order No</option><option value="direct">DIRECT</option>');
                                $('#work_order_date_display').val('');
                                updateTotals();
                            },
                            error: function(xhr, status, error) {
                                console.error('Client AJAX error:', error);
                            }
                        });
                    });

                    $('#site_id').change(function() {
                        var site_id = $(this).val();
                        var client_id = $('#client_id').val();
                        $.ajax({
                            url: 'get_work_orders.php',
                            type: 'POST',
                            data: { site_id: site_id, client_id: client_id },
                            dataType: 'json',
                            success: function(data) {
                                $('#work_order_id').html('<option value="">Select Order No</option><option value="direct">DIRECT</option>');
                                $.each(data, function(index, work_order) {
                                    $('#work_order_id').append(
                                        '<option value="' + work_order.work_order_id + '" data-date="' + (work_order.work_order_date || '') + '">' +
                                        work_order.work_order_no +
                                        '</option>'
                                    );
                                });
                                $('#work_order_date_display').val('');
                                updateTotals();
                            },
                            error: function(xhr, status, error) {
                                console.error('Site AJAX error:', error);
                            }
                        });
                    });

                    // "Direct" has no underlying work order, so there's simply nothing to fetch -
                    // just clear the date field. Any real order shows its date immediately.
                    $('#work_order_id').change(function() {
                        var selectedValue = $(this).val();
                        if (!selectedValue || selectedValue === 'direct') {
                            $('#work_order_date_display').val('');
                            return;
                        }
                        var selectedDate = $(this).find('option:selected').data('date') || '';
                        $('#work_order_date_display').val(formatDateForDisplay(selectedDate));
                    });

                    // Display formatting: this-challan qty shown as 0.00 once the user leaves the field
                    function formatFixed(el, decimals) {
                        var raw = $(el).val();
                        if (raw === '' || raw === null) return;
                        var val = parseFloat(raw);
                        if (!isNaN(val)) {
                            $(el).val(val.toFixed(decimals));
                        }
                    }
                    $(document).on('blur', '.this_challan', function() { formatFixed(this, 2); });

                    $(document).on('input', '.this_challan', function() {
                        updateTotals();
                    });

                    function cloneBlankRow() {
                        var row = $('.dynamic-row').first().clone();
                        row.find('input, textarea').val('');
                        return row;
                    }

                    $('#addRow').click(function() {
                        if ($('.dynamic-row').length >= MAX_DETAIL_ROWS) {
                            Swal.fire({
                                icon: 'warning',
                                title: 'Row limit reached',
                                text: 'You can add a maximum of ' + MAX_DETAIL_ROWS + ' rows in Challan Details.'
                            });
                            return;
                        }
                        var row = cloneBlankRow();
                        row.find('.row-number').text($('.dynamic-row').length + 1);
                        $('#dynamicRows').append(row);
                        updateRowNumbers();
                        updateTotals();
                    });

                    // Remove row: if multiple rows exist -> remove this row; if it's the only row -> reset it to blank instead.
                    $(document).on('click', '#challanDetailsTable .btn-remove', function() {
                        var currentRow = $(this).closest('.dynamic-row');
                        if ($('.dynamic-row').length > 1) {
                            currentRow.remove();
                        } else {
                            currentRow.replaceWith(cloneBlankRow());
                        }
                        updateRowNumbers();
                        updateTotals();
                    });

                    $('#pastePackingNotes').click(function() {

                        if (!navigator.clipboard || !navigator.clipboard.readText) {

                            alert('Clipboard access is not available in this browser.');

                            return;

                        }

                        navigator.clipboard.readText().then(function(text) {

                            var rows = [];

                            try {

                                var payload = JSON.parse(text);

                                if (payload && payload.type === 'challan_packing_notes' && Array.isArray(payload.rows)) {

                                    rows = payload.rows;

                                }

                            } catch (e) {

                                // Not our JSON: treat as plain text, one note per line, optional TAB then HSN (e.g. copied from Excel).

                                rows = String(text).split(/\r?\n/).map(function(line) {
                                    var parts = line.split('\t');
                                    return { note: (parts[0] || '').trim(), hsn: (parts[1] || '').trim() };

                                });

                            }

                            rows = rows.filter(function(r) { return r && ((r.note || '').trim() || (r.hsn || '').trim()); });

                            if (!rows.length) {

                                Swal.fire('Invalid Data', 'Clipboard does not contain any packing notes.', 'error');

                                return;

                            }


                            // Remove existing blank rows so pasted data doesn't sit among empty ones.

                            $('.packing-note-row').each(function() {

                                var empty = !($(this).find('.note').val() || '').trim() && !($(this).find('.hsn').val() || '').trim();

                                if (empty && $('.packing-note-row').length > 1) $(this).remove();

                            });


                            var added = 0, skipped = 0;

                            rows.forEach(function(r) {

                                var $rows = $('.packing-note-row');

                                var $last = $rows.last();

                                var lastEmpty = !($last.find('.note').val() || '').trim() && !($last.find('.hsn').val() || '').trim();

                                var $target;

                                if (lastEmpty) {

                                    $target = $last;

                                } else if ($rows.length >= MAX_PACKING_ROWS) {

                                    skipped++;

                                    return;

                                } else {

                                    $target = $rows.first().clone();

                                    $target.find('input').val('');

                                    $('#packingNoteRows').append($target);

                                }

                                $target.find('.note').val(String(r.note || '').trim().substring(0, 80));

                                $target.find('.hsn').val(String(r.hsn || '').trim().substring(0, 20));

                                added++;

                            });


                            Swal.fire({

                                icon: skipped ? 'warning' : 'success',

                                title: 'Pasted',

                                text: added + ' packing note(s) added' + (skipped ? ', ' + skipped + ' skipped (maximum ' + MAX_PACKING_ROWS + ' rows).' : '.'),

                                timer: 2200,

                                showConfirmButton: false

                            });

                        }).catch(function() {

                            alert('Could not read from clipboard. Please check browser permissions.');

                        });

                    });


                    $('#addPackingNoteRow').click(function() {
                        if ($('.packing-note-row').length >= MAX_PACKING_ROWS) {
                            Swal.fire({
                                icon: 'warning',
                                title: 'Note limit reached',
                                text: 'You can add a maximum of ' + MAX_PACKING_ROWS + ' packing notes.'
                            });
                            return;
                        }
                        var row = $('.packing-note-row').first().clone();
                        row.find('input').val('');
                        $('#packingNoteRows').append(row);
                    });

                    // Same remove convention for Packing Notes rows
                    $(document).on('click', '#packingNoteTable .btn-remove', function() {
                        var currentRow = $(this).closest('.packing-note-row');
                        if ($('.packing-note-row').length > 1) {
                            currentRow.remove();
                        } else {
                            currentRow.find('input').val('');
                        }
                    });

                    function updateRowNumbers() {
                        $('.dynamic-row').each(function(index) {
                            $(this).find('.row-number').text(index + 1);
                        });
                    }

                    // Drag-to-reorder rows via the # column (edit mode only)
                    enableRowDragReorder({
                        tbodySelector: '#dynamicRows',
                        rowSelector: '.dynamic-row',
                        onReorder: function() {
                            updateRowNumbers();
                            updateTotals();
                        }
                    });

                    function updateTotals() {
                        var total_this_challan = 0;
                        $('.dynamic-row').each(function() {
                            var thisChallan = parseFloat($(this).find('.this_challan').val()) || 0;
                            total_this_challan += thisChallan;
                        });
                        $('#total_this_challan').val(total_this_challan.toFixed(2));
                    }

                    updateRowNumbers();
                    updateTotals();

                    // ---------- Save confirmation: click Update Challan -> confirm -> submits immediately ----------
                    $('#updateChallanBtn').on('click', function() {
                        var formEl = document.getElementById('challanForm');

                        if (!formReportInvalid(formEl)) {
                            return;
                        }

                        Swal.fire({
                            title: 'Update this challan?',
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
                                HTMLFormElement.prototype.submit.call(formEl);
                            }
                        });
                    });
                <?php endif; ?>

                // Delete challan
                $('#delete_challan_btn').on('click', function() {
                    var challanNo = $(this).data('challan-no');
                    Swal.fire({
                        title: 'Delete this challan?',
                        html: 'This will permanently delete challan <strong>' + challanNo + '</strong> and all its details. This cannot be undone.<br><br>Type the Challan No. <strong>' + challanNo + '</strong> below to confirm:',
                        icon: 'warning',
                        input: 'text',
                        inputPlaceholder: challanNo,
                        showCancelButton: true,
                        reverseButtons: true,
                        confirmButtonText: 'Yes, delete permanently',
                        confirmButtonColor: '#dc3545',
                        cancelButtonText: 'Cancel',
                        preConfirm: function(value) {
                            if (value !== challanNo) {
                                Swal.showValidationMessage('Challan No. does not match. Type it exactly as shown to confirm.');
                                return false;
                            }
                            return value;
                        }
                    }).then((result) => {
                        if (!result.isConfirmed) return;
                        $.ajax({
                            url: 'delete_challan.php',
                            type: 'POST',
                            data: {
                                challan_id: <?php echo (int)$challan_id; ?>,
                                confirm_challan_no: result.value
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
                                        window.location.href = 'challan_report.php';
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
            });
        </script>
    </div>
</body>
</html>