<?php
include "./config/db.php";
include "./config/session.php";
require_once "./config/challan_date_rules.php";
include "./config/globals.php";
include "./config/challan_functions.php";

// session messages
$alert_message = '';
$alert_type = '';

if (isset($_SESSION['alert_message'])) {
    $alert_message = htmlspecialchars($_SESSION['alert_message']);
    $alert_type = $_SESSION['alert_type'];
    unset($_SESSION['alert_message'], $_SESSION['alert_type']);
}

/**
 * Reusable challan-number generator (same helper as challan_entry_for_materials.php).
 * Format: <PREFIX>/<FY-START>-<FY-END>/<sequence, zero-padded to 3 digits>, e.g. WC/26-27/001
 * Shares the numbering series across all challan types (materials, glass, site work, others)
 * since it matches against the whole `challans` table regardless of challan_for type.
 */
function generate_challan_no($conn, $prefix = 'WC') {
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

    $stmt = $conn->prepare("SELECT challan_no FROM challans WHERE challan_no LIKE ? ORDER BY challan_id DESC LIMIT 1");
    $like = $full_prefix . '%';
    $stmt->bind_param("s", $like);
    $stmt->execute();
    $last = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $next_number = 1;
    if ($last && !empty($last['challan_no'])) {
        $parts = explode('/', $last['challan_no']);
        $last_number = (int) end($parts);
        $next_number = $last_number + 1;
    }

    return $full_prefix . str_pad((string) $next_number, 3, '0', STR_PAD_LEFT);
}

if (isset($_POST['submit'])) {
    try {
        $conn->begin_transaction();

        // Sanitize and prepare challan data
        $challan_no = trim($_POST['challan_no']);
        $challan_date = $_POST['challan_date'];
        $client_id = (int)$_POST['client_id'];
        $site_id = (int)$_POST['site_id'];
        $work_order_id = (int)$_POST['work_order_id'];
        // challan date: not before the linked work order date (future dates allowed)
        validate_challan_date($conn, $challan_date, $work_order_id);
        $challan_for_id = (int)$_POST['challan_for_id'];

        // Authoritative check: this challan type must have a billing term on this
        // work order. The UI dropdown already hides ineligible options, but that
        // alone is bypassable (stale page, direct POST), so it must be re-verified here.
        $active_stages = get_active_challan_stages($conn, $work_order_id);
        if (!in_array($challan_for_id, $active_stages, true)) {
            throw new Exception("This challan type has no billing term on the selected work order and cannot be used.");
        }

        // Vehicle is optional - stored as NULL when not selected.
        $vehicle_id = $_POST['vehicle_id'] === '' ? null : (int)$_POST['vehicle_id'];
        $total_this_challan = (float)$_POST['total_this_challan'];
        $grand_total_glass_qty = (float)$_POST['grand_total_glass_qty'];
        $grand_total_area_sqft = (float)$_POST['grand_total_area_sqft'];
        $total_frame = 0.0; // Not tracked for glass challans
        $total_shutter = 0.0; // Not tracked for glass challans
        $grand_total_frame_shutter = 0.0; // Not tracked for glass challans
        $grand_total_frame_shutter_qty = 0.0; // Not tracked for glass challans
        $eway_bill_value = (float)$_POST['eway_bill_value'];

        // INSERT CHALLAN
        $stmt = $conn->prepare("
            INSERT INTO challans (
                challan_no, challan_date, client_id, site_id, work_order_id,
                challan_for_id, vehicle_id, total_this_challan, grand_total_area_sqft,
                total_frame, total_shutter, grand_total_frame_shutter,
                grand_total_frame_shutter_qty, grand_total_glass_qty, eway_bill_value, created_at, updated_at
            ) VALUES (
                ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW()
            )");

        $stmt->bind_param(
            "ssiiiiidddddddd",
            $challan_no,
            $challan_date,
            $client_id,
            $site_id,
            $work_order_id,
            $challan_for_id,
            $vehicle_id,
            $total_this_challan,
            $grand_total_area_sqft,
            $total_frame,
            $total_shutter,
            $grand_total_frame_shutter,
            $grand_total_frame_shutter_qty,
            $grand_total_glass_qty,
            $eway_bill_value
        );
        $stmt->execute();

        $challan_id = $conn->insert_id;

        // INSERT CHALLAN DETAILS
        $stmt_details = $conn->prepare("
            INSERT INTO challan_details (
                challan_id, work_order_detail_id, glass_type_id, window_no, this_challan, pending_qty,
                pcs_for_window, remarks, total_area_sqft, total_glass_qty
            ) VALUES (
                ?, ?, ?, ?, ?, ?, ?, ?, ?, ?
            )");

        foreach ($_POST['window_no'] as $index => $window_no) {
            $window_no = trim($window_no);
            $work_order_detail_id = (int)$_POST['work_order_detail_id'][$index];
            if (!$work_order_detail_id) {
                throw new Exception("Missing work_order_detail_id for window_no: $window_no");
            }
            $glass_type_id = (int)$_POST['glass_type_id'][$index];
            $this_challan = (float)$_POST['this_challan'][$index];
            $pcs_for_window = (float)$_POST['pcs_for_window'][$index];
            $remarks = trim($_POST['remarks'][$index]);
            $total_area_sqft = (float)$_POST['total_area_sqft'][$index];
            $total_glass_qty = (float)$_POST['total_glass_qty'][$index];

            $stmt_pending = $conn->prepare("
                SELECT frame_pending, shutter_pending, glass_pending,
                    erection_pending, glassfixing_pending, completion_pending,
                    frame_dispatched, shutter_dispatched, glass_dispatched,
                    erection_dispatched, glassfixing_dispatched, completion_dispatched
                FROM work_order_details WHERE work_order_detail_id = ?
            ");
            $pending_detail_id = wo_current_detail_id($conn, $work_order_detail_id);   // figures live on the current version
            $stmt_pending->bind_param("i", $pending_detail_id);
            $stmt_pending->execute();
            $pending_row = $stmt_pending->get_result()->fetch_assoc();
            $stmt_pending->close();
            $pending_qty = get_pending_for_challan($pending_row, $challan_for_id, $active_stages);

            if ($this_challan > $pending_qty || $this_challan < 0) {
                throw new Exception("This Challan quantity for window \"$window_no\" ($this_challan) exceeds the available pending quantity ($pending_qty).");
            }

            $stmt_details->bind_param(
                "iiisdddsdd",
                $challan_id,
                $work_order_detail_id,
                $glass_type_id,
                $window_no,
                $this_challan,
                $pending_qty,
                $pcs_for_window,
                $remarks,
                $total_area_sqft,
                $total_glass_qty
            );
            $stmt_details->execute();
            update_dispatch_tracking($conn, $work_order_detail_id, $challan_for_id, $this_challan, 0);
        }

        // INSERT CHALLAN PACKING NOTES (optional - HSN is optional per row, and rows entirely blank are skipped)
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
                    $challan_id,
                    $note,
                    $hsn
                );
                $stmt_packing->execute();
            }
        }

        $conn->commit();
        $_SESSION['alert_message'] = "Challan created successfully.";
        $_SESSION['alert_type'] = "success";
        header("Location: challan_details_glass.php?id=" . $challan_id);
        exit;

    } catch (Exception $e) {
        app_log_exception($e);
        $conn->rollback();
        $alert_message = "Error: " . htmlspecialchars($e->getMessage());
        $alert_type = "danger";
    } finally {
        if (isset($stmt)) $stmt->close();
        if (isset($stmt_details)) $stmt_details->close();
        if (isset($stmt_packing)) $stmt_packing->close();
    }
}

// Preserve what the user typed if this render is the result of a failed submit; otherwise auto-generate the next challan no.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['challan_no']) && $alert_type === 'danger') {
    $auto_challan_no = trim($_POST['challan_no']);
} else {
    $auto_challan_no = generate_challan_no($conn, 'WC');
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>Challan Entry For Glass</title>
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
        /* TYPE OF GLASS + LOCATION headers left-aligned (overrides the generic centered th rule) */
        #challanDetailsTable thead th:nth-child(2),
        #challanDetailsTable thead th:nth-child(7) {
            text-align: left !important;
        }
        /* Column alignment for Challan Details table body cells (header text is always centered) */
        #challanDetailsTable tbody td:nth-child(1)  { text-align: center !important; }
        #challanDetailsTable tbody td:nth-child(2)  { text-align: left   !important; }
        #challanDetailsTable tbody td:nth-child(3)  { text-align: left   !important; }
        #challanDetailsTable tbody td:nth-child(4)  { text-align: center !important; }
        #challanDetailsTable tbody td:nth-child(5)  { text-align: center !important; }
        #challanDetailsTable tbody td:nth-child(6)  { text-align: center !important; }
        #challanDetailsTable tbody td:nth-child(7)  { text-align: left   !important; }
        #challanDetailsTable tbody td:nth-child(8)  { text-align: center !important; }
        #challanDetailsTable tbody td:nth-child(9)  { text-align: center !important; }
        #challanDetailsTable tbody td:nth-child(10) { text-align: center !important; }
        #challanDetailsTable tbody td:nth-child(11) { text-align: center !important; }
        #challanDetailsTable tbody td:nth-child(12) { text-align: left   !important; }
        #challanDetailsTable tbody td:nth-child(13) { text-align: right  !important; }
        #challanDetailsTable tbody td:nth-child(14) { text-align: right  !important; }
        #challanDetailsTable tbody td:nth-child(15) { text-align: center !important; overflow: visible !important; }
        /* Footer total alignment */
        #challanDetailsTable tfoot #total_this_challan     { text-align: center !important; }
        #challanDetailsTable tfoot #grand_total_area_sqft  { text-align: right  !important; }
        #challanDetailsTable tfoot #grand_total_glass_qty  { text-align: right  !important; }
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

        /* Row drag-to-reorder via the # column */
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

        /* Small in-row remove buttons (icon-only, matches Materials Challan Entry style) */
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

        /* Main action buttons: Create Challan, Add Row, Add Note */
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

        /* Header info table (Challan No / Date / Client / Site / Work Order / Challan For / Vehicle) */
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

        /* Eway Bill Calculation section (display-only; simple two-tile summary; matches challan_details_materials.php) */
        .eway-bill-section {
            border: 1px solid #e3e7ec;
            border-radius: 8px;
            background: #fafbfc;
        }
        .eway-bill-section .eway-heading {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 15px;
            font-weight: 700;
            color: #344255;
            margin-bottom: 2px;
        }
        .eway-bill-section .eway-heading i {
            color: #507596;
        }
        .eway-bill-section .eway-note {
            font-size: 12px;
            color: #8a93a2;
            margin-bottom: 14px;
        }
        .eway-bill-tiles {
            display: flex;
            gap: 14px;
            flex-wrap: wrap;
        }
        .eway-tile {
            flex: 1 1 200px;
            background: #ffffff;
            border: 1px solid #e3e7ec;
            border-radius: 6px;
            padding: 10px 14px;
        }
        .eway-tile .eway-tile-label {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .04em;
            color: #8a93a2;
            margin-bottom: 4px;
        }
        .eway-tile .eway-tile-value {
            font-size: 20px;
            font-weight: 700;
            color: #212529;
        }
        .eway-tile.eway-tile-highlight {
            background: #eef4fb;
            border-color: #bcd4ea;
        }
        .eway-tile.eway-tile-highlight .eway-tile-value {
            color: #2a5f8a;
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
                            <div class="card">
                                <div class="card-body">
                                    <form id="challanForm" method="POST" action="" class="bg-secondary-subtle p-3">

                                        <!-- Header info: Row1[Challan No, Client, Challan For]
                                             Row2[Challan Date, Site, Vehicle]
                                             Row3[(empty), Work Order, Work Order Date] -->
                                        <table class="header-info-table mb-2">
                                            <tbody>
                                                <tr>
                                                    <td class="label-cell">Challan No <span class="text-danger">*</span></td>
                                                    <td class="input-cell"><input type="text" class="form-control form-control-sm" id="challan_no" name="challan_no" value="<?php echo $auto_challan_no; ?>" autocomplete="off" required></td>
                                                    <td class="label-cell">Client <span class="text-danger">*</span></td>
                                                    <td class="input-cell">
                                                        <select class="form-select form-select-sm" id="client_id" name="client_id" required>
                                                            <option value="">Select Client</option>
                                                            <?php
                                                            $stmt = $conn->prepare("SELECT client_id, name FROM client_master");
                                                            $stmt->execute();
                                                            $result = $stmt->get_result();
                                                            while ($row = $result->fetch_assoc()) {
                                                                echo "<option value='" . htmlspecialchars($row['client_id']) . "'>" . htmlspecialchars($row['name']) . "</option>";
                                                            }
                                                            $stmt->close();
                                                            ?>
                                                        </select>
                                                    </td>
                                                    <td class="label-cell">Challan For <span class="text-danger">*</span></td>
                                                    <td class="input-cell">
                                                        <select class="form-select form-select-sm" id="challan_for_id" name="challan_for_id" required>
                                                            <option value="">Select Challan For</option>
                                                            <?php
                                                            $stmt = $conn->prepare("SELECT challan_for_id, challan_for FROM challan_for_master WHERE challan_related_to = 'GLASS'");
                                                            $stmt->execute();
                                                            $result = $stmt->get_result();
                                                            while ($row = $result->fetch_assoc()) {
                                                                $challan_for = html_entity_decode($row['challan_for'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                                                                echo "<option value='" . htmlspecialchars($row['challan_for_id']) . "'>" . $challan_for . "</option>";
                                                            }
                                                            $stmt->close();
                                                            ?>
                                                        </select>
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td class="label-cell">Challan Date <span class="text-danger">*</span></td>
                                                    <td class="input-cell"><input type="date" autocomplete="off" class="form-control form-control-sm text-start" id="challan_date" name="challan_date" value="<?php echo challan_today(); ?>" required></td>
                                                    <td class="label-cell">Site <span class="text-danger">*</span></td>
                                                    <td class="input-cell">
                                                        <select class="form-select form-select-sm" id="site_id" name="site_id" required>
                                                            <option value="">Select Site</option>
                                                        </select>
                                                    </td>
                                                    <td class="label-cell">Vehicle</td>
                                                    <td class="input-cell">
                                                        <select class="form-select form-select-sm" id="vehicle_id" name="vehicle_id">
                                                            <option value="">Select Vehicle</option>
                                                            <?php
                                                            $stmt = $conn->prepare("SELECT vehicle_id, registration_no FROM vehicle_master WHERE is_active = 1");
                                                            $stmt->execute();
                                                            $result = $stmt->get_result();
                                                            while ($row = $result->fetch_assoc()) {
                                                                $registration_no = html_entity_decode($row['registration_no'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                                                                echo "<option value='" . htmlspecialchars($row['vehicle_id']) . "'>" . $registration_no . "</option>";
                                                            }
                                                            $stmt->close();
                                                            ?>
                                                        </select>
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td class="label-cell empty"></td>
                                                    <td class="input-cell empty"></td>
                                                    <td class="label-cell">Work Order <span class="text-danger">*</span></td>
                                                    <td class="input-cell">
                                                        <select class="form-select form-select-sm" id="work_order_id" name="work_order_id" required>
                                                            <option value="">Select Work Order</option>
                                                        </select>
                                                    </td>
                                                    <td class="label-cell">Work Order Date</td>
                                                    <td class="input-cell">
                                                        <!-- Auto-fetched (readonly) when a Work Order is selected, displayed using the
                                                             dd/mm/yyyy format via formatDateForDisplay(), same as the
                                                             Materials challan pages. Expects get_work_orders.php to include a
                                                             work_order_date field per item. -->
                                                        <input type="text" class="form-control form-control-sm text-start" id="work_order_date_display" readonly>
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>

                                        <h5>Challan Details <small class="text-muted" style="font-size:12px;">(max 16 rows)</small></h5>
                                        <div class="table-container">
                                            <table id="challanDetailsTable">
                                                <colgroup>
                                                    <col style="width:2.5%">
                                                    <col style="width:18%">
                                                    <col style="width:6.5%">
                                                    <col style="width:5%">
                                                    <col style="width:2%">
                                                    <col style="width:5%">
                                                    <col style="width:8%">
                                                    <col style="width:5.5%">
                                                    <col style="width:6%">
                                                    <col style="width:6.5%">
                                                    <col style="width:7%">
                                                    <col style="width:11%">
                                                    <col style="width:6.5%">
                                                    <col style="width:6.5%">
                                                    <col style="width:3.5%">
                                                </colgroup>
                                                <thead>
                                                    <tr>
                                                        <th>#</th>
                                                        <th>TYPE OF GLASS</th>
                                                        <th>WINDOW NO</th>
                                                        <th>WIDTH (mm)</th>
                                                        <th>X</th>
                                                        <th>HEIGHT (mm)</th>
                                                        <th>LOCATION</th>
                                                        <th>ORDER QTY</th>
                                                        <th>PENDING QTY</th>
                                                        <th>THIS CHALLAN</th>
                                                        <th>GLASS PCS PER WINDOW</th>
                                                        <th>REMARKS</th>
                                                        <th>TOTAL AREA (sqft)</th>
                                                        <th>TOTAL GLASS QTY (pcs)</th>
                                                        <th></th>
                                                    </tr>
                                                </thead>
                                                <tbody id="dynamicRows">
                                                    <tr class="dynamic-row" draggable="true">
                                                        <td class="row-number" title="Drag to reorder">1</td>
                                                        <td>
                                                            <select name="glass_type_id[]" class="glass_type_id" required>
                                                                <option value="">Select Glass Type</option>
                                                                <?php
                                                                $stmt = $conn->prepare("SELECT glass_type_id, glass_type FROM glass_type_master");
                                                                $stmt->execute();
                                                                $result = $stmt->get_result();
                                                                while ($row = $result->fetch_assoc()) {
                                                                    echo "<option value='" . htmlspecialchars($row['glass_type_id']) . "'>" . htmlspecialchars($row['glass_type']) . "</option>";
                                                                }
                                                                $stmt->close();
                                                                ?>
                                                            </select>
                                                        </td>
                                                        <td>
                                                            <select name="window_no[]" class="window_no" required>
                                                                <option value=""></option>
                                                            </select>
                                                            <input type="hidden" name="work_order_detail_id[]" class="work_order_detail_id">
                                                        </td>
                                                        <td><input type="text" class="width" name="width[]" readonly></td>
                                                        <td>X</td>
                                                        <td><input type="text" class="height" name="height[]" readonly></td>
                                                        <td><input type="text" class="location" name="location[]" readonly></td>
                                                        <td><input type="text" class="order_qty" name="order_qty[]" readonly></td>
                                                        <td><input type="text" class="pending_qty" name="pending_qty[]" readonly></td>
                                                        <td><input type="text" class="this_challan" name="this_challan[]" oninput="check_decimal(this);" maxlength="10" autocomplete="off" required></td>
                                                        <td><input type="text" class="pcs_for_window" name="pcs_for_window[]" oninput="check_decimal(this);" required></td>
                                                        <td><input type="text" class="remarks" name="remarks[]"></td>
                                                        <td><input type="text" step="0.001" class="total_area_sqft" name="total_area_sqft[]" readonly></td>
                                                        <td><input type="text" class="total_glass_qty" name="total_glass_qty[]" readonly></td>
                                                        <td class="text-center">
                                                            <button type="button" class="btn-remove" title="Remove row"><i class="fa-regular fa-trash-can"></i></button>
                                                        </td>
                                                    </tr>
                                                </tbody>
                                                <tfoot>
                                                    <tr class="grand-total">
                                                        <td colspan="9" style="text-align:right !important;">Total</td>
                                                        <td><input type="text" id="total_this_challan" name="total_this_challan" readonly></td>
                                                        <td></td>
                                                        <td></td>
                                                        <td><input type="text" step="0.001" id="grand_total_area_sqft" name="grand_total_area_sqft" readonly></td>
                                                        <td><input type="text" id="grand_total_glass_qty" name="grand_total_glass_qty" readonly></td>
                                                        <td></td>
                                                    </tr>
                                                </tfoot>
                                            </table>
                                        </div>
                                        <div class="text-end mt-2 mb-2 mr-2">
                                            <button type="button" id="addRow" class="btn btn-add action-btn"><i class="fa-solid fa-plus"></i> Add Row</button>
                                        </div>
                                        <div class="row">
                                            <div class="col-md-8">
                                                <div class="card" style="max-width: 738px;"><!-- packing notes: sized for an 80-character note -->
                                                    <div class="card-body">
                                                        <h5>Packing Notes - HSN <small class="text-muted" style="font-size:12px;">(max 10 rows, both fields optional)</small></h5>
                                                        <table id="packingNoteTable" style="width: 100% !important; table-layout: fixed;"><!-- HSN and delete columns fixed (a 20-character HSN shows in full); the note box takes the rest -->
                                                            <thead>
                                                                <tr>
                                                                    <th>Packing/Note</th>
                                                                    <th style="width: 155px !important;">HSN</th>
                                                                    <th style="width: 45px !important;"></th>
                                                                </tr>
                                                            </thead>
                                                            <tbody id="packingNoteRows">
                                                                <tr class="packing-note-row">
                                                                    <td><input type="text" style="font-size:14px !important;" name="note[]" class="note form-control form-control-sm" maxlength="80"></td>
                                                                    <td><input type="text" style="font-size:14px !important;" name="hsn[]" class="hsn form-control form-control-sm" maxlength="20"></td>
                                                                    <td class="text-center">
                                                                        <button type="button" class="btn-remove" title="Remove row"><i class="fa-regular fa-trash-can"></i></button>
                                                                    </td>
                                                                </tr>
                                                            </tbody>
                                                        </table>
                                                        <div class="text-end mt-2">
                                                            <button type="button" id="copyPackingNotes" class="btn btn-warning btn-copy-paste action-btn"><i class="fa-solid fa-copy"></i> Copy</button>
                                                            <button type="button" id="pastePackingNotes" class="btn btn-primary btn-copy-paste action-btn"><i class="fa-solid fa-paste"></i> Paste</button>
                                                            <button type="button" id="addPackingNoteRow" class="btn btn-add action-btn"><i class="fa-solid fa-plus"></i> Add Note</button>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Eway Bill Calculation (display-only reference) -->
                                        <div class="card mb-2 mt-3">
                                            <div class="card-body eway-bill-section">
                                                <div class="eway-heading"><i class="fa-solid fa-file-invoice"></i> Eway Bill Calculation</div>
                                                <p class="eway-note">
                                                    <strong>Unit Rate (from work order) &times; Applicable Billing Term % &times; This Challan Qty.</strong>
                                                </p>
                                                <div class="eway-bill-tiles">
                                                    <div class="eway-tile">
                                                        <div class="eway-tile-label">Applicable Billing Term %</div>
                                                        <div class="eway-tile-value" id="applicable_billing_percentage_display">0.00%</div>
                                                    </div>
                                                    <div class="eway-tile eway-tile-highlight">
                                                        <div class="eway-tile-label">Total Eway Bill Value</div>
                                                        <div class="eway-tile-value" id="eway_bill_value_display">&#8377; 0</div>
                                                    </div>
                                                </div>
                                                <input type="hidden" id="applicable_billing_percentage" value="0.00">
                                                <input type="hidden" id="eway_bill_value" name="eway_bill_value" value="0.00">
                                            </div>
                                        </div>

                                        <div class="form-footer-actions mt-2 mb-2">
                                            <button type="button" id="createChallanBtn" class="btn btn-success action-btn">Create Challan</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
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
                var MAX_DETAIL_ROWS = 16;
                var MAX_PACKING_ROWS = 10;

                // Tab / Shift+Tab skips readonly/disabled fields in the details table
                enableTabSkipReadonly('#challanDetailsTable');

                // Auto-dismiss alerts after 5 seconds
                setTimeout(function() {
                    $('.alert').alert('close');
                }, 5000);

                // ---------- Focus / full-screen mode (hides sidebar) ----------

                // ---------- Work Order Date: render using the browser/OS's own locale format ----------
                // W.O. date always shown as dd/mm/yyyy (value comes as yyyy-mm-dd)
                function formatDateForDisplay(dateStr) {
                    if (!dateStr) return '';
                    var m = String(dateStr).match(/^(\d{4})-(\d{2})-(\d{2})/);
                    return m ? m[3] + '/' + m[2] + '/' + m[1] : dateStr;
                }

                // Client change event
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
                            $('#work_order_id').html('<option value="">Select Work Order</option>');
                            $('#work_order_date_display').val('');
                            $('.window_no').html('<option value=""></option>');
                        },
                        error: function(xhr, status, error) {
                            console.error('Client AJAX error:', error);
                        }
                    });
                });

                // Site change event
                $('#site_id').change(function() {
                    var site_id = $(this).val();
                    var client_id = $('#client_id').val();
                    $.ajax({
                        url: 'get_work_orders.php',
                        type: 'POST',
                        data: { site_id: site_id, client_id: client_id },
                        dataType: 'json',
                        success: function(data) {
                            $('#work_order_id').html('<option value="">Select Work Order</option>');
                            $.each(data, function(index, work_order) {
                                // data-date assumes get_work_orders.php returns a work_order_date field per item.
                                $('#work_order_id').append(
                                    '<option value="' + work_order.work_order_id + '" data-date="' + (work_order.work_order_date || '') + '">' +
                                    work_order.work_order_no +
                                    '</option>'
                                );
                            });
                            $('#work_order_date_display').val('');
                            $('.window_no').html('<option value=""></option>');
                        },
                        error: function(xhr, status, error) {
                            console.error('Site AJAX error:', error);
                        }
                    });
                });

                $('#challan_for_id').change(function() {
                    fetchBillingPercentage();
                    $('#work_order_id').trigger('change');
                });

                // Only lets the user pick a "Challan For" stage that actually has a billing
                // term on the selected work order (see get_active_challan_stages() in
                // config/challan_functions.php). If the current selection becomes invalid
                // for the newly picked work order, it's cleared with a message rather than
                // silently left in place.
                function refreshChallanForOptionsForWorkOrder(work_order_id) {
                    var $challanFor = $('#challan_for_id');
                    if (!work_order_id) {
                        $challanFor.find('option').prop('disabled', false);
                        return;
                    }
                    $.ajax({
                        url: 'get_active_challan_stages.php',
                        type: 'POST',
                        data: { work_order_id: work_order_id },
                        dataType: 'json',
                        success: function(data) {
                            var activeStages = (data && data.active_stages) ? data.active_stages.map(String) : [];
                            var currentVal = $challanFor.val();
                            var currentStillValid = currentVal === '' || activeStages.indexOf(currentVal) !== -1;

                            $challanFor.find('option').each(function() {
                                var optVal = $(this).val();
                                if (optVal === '') return;
                                $(this).prop('disabled', activeStages.indexOf(optVal) === -1);
                            });

                            if (!currentStillValid) {
                                $challanFor.val('');
                                alert('The previously selected "Challan For" type has no billing term on this work order and has been cleared. Please choose one of the available types.');
                                $challanFor.trigger('change');
                            }
                        },
                        error: function(xhr, status, error) {
                            console.error('Active challan stages AJAX error:', error);
                        }
                    });
                }

                // Work order change event
                $('#work_order_id').change(function() {
                    var work_order_id = $(this).val();
                    var selectedDate = $(this).find('option:selected').data('date') || '';
                    $('#work_order_date_display').val(formatDateForDisplay(selectedDate));
                    refreshChallanForOptionsForWorkOrder(work_order_id);
                    fetchBillingPercentage();
                    if (work_order_id) {
                        $.ajax({
                            url: 'get_work_order_details.php',
                            type: 'POST',
                            data: { work_order_id: work_order_id, challan_for_id: $('#challan_for_id').val() },
                            dataType: 'json',
                            success: function(data) {
                                $('.window_no').each(function() {
                                    var $select = $(this);
                                    $select.html('<option value=""></option>');
                                    $.each(data, function(index, detail) {
                                        // Defensive: skip inactive rows if the endpoint ever includes them.
                                        if (detail.is_active !== undefined && !parseInt(detail.is_active)) {
                                            return;
                                        }
                                        var pendingQty = detail.pending_qty !== undefined && detail.pending_qty !== null ? detail.pending_qty : 0;
                                        var orderQty = detail.order_qty !== undefined && detail.order_qty !== null ? detail.order_qty : 0;
                                        $select.append(
                                            '<option value="' + detail.window_no + '" ' +
                                            'data-work-order-detail-id="' + (detail.work_order_detail_id || '') + '" ' +
                                            'data-width="' + (detail.width || 0) + '" ' +
                                            'data-height="' + (detail.height || 0) + '" ' +
                                            'data-location="' + (detail.location || '') + '" ' +
                                            'data-order_qty="' + orderQty + '" ' +
                                            'data-pending_qty="' + pendingQty + '" ' +
                                            'data-unit-rate="' + (detail.unit_rate || 0) + '">' +
                                            detail.window_no +
                                            '</option>'
                                        );
                                    });
                                });
                                refreshWindowOptionVisibility();
                            }
                        });
                    } else {
                        $('.window_no').html('<option value=""></option>');
                    }
                });

                // Hides (rather than just rejecting on submit) any window number that's already
                // selected in another row, so a window can't even be picked twice in the first
                // place. Each row's own current selection stays visible in its own dropdown.
                function refreshWindowOptionVisibility() {
                    var selectedElsewhere = {};
                    $('.window_no').each(function() {
                        var val = $(this).val();
                        if (val) selectedElsewhere[val] = true;
                    });
                    $('.window_no').each(function() {
                        var $select = $(this);
                        var ownValue = $select.val();
                        $select.find('option').each(function() {
                            var optVal = $(this).val();
                            if (!optVal) return;
                            var takenByAnotherRow = selectedElsewhere[optVal] && optVal !== ownValue;
                            $(this).prop('disabled', takenByAnotherRow).toggle(!takenByAnotherRow);
                        });
                    });
                }

                // Window number change event
                $(document).on('change', '.window_no', function() {
                    var currentWindowNo = $(this).val();
                    var currentSelect = $(this);
                    var isDuplicate = false;
                    $('.window_no').each(function() {
                        if ($(this).is(currentSelect)) return;
                        if ($(this).val() === currentWindowNo && currentWindowNo !== '') {
                            isDuplicate = true;
                            return false;
                        }
                    });
                    if (isDuplicate) {
                        Swal.fire({
                            icon: 'warning',
                            title: 'Duplicate window',
                            text: 'Window number "' + currentWindowNo + '" is already selected. Please choose a unique window number.'
                        });
                        currentSelect.val('');
                    } else {
                        var row = $(this).closest('.dynamic-row');
                        var selectedOption = $(this).find('option:selected');
                        var workOrderDetailId = selectedOption.data('work-order-detail-id') || '';
                        if (!workOrderDetailId) {
                            Swal.fire({
                                icon: 'error',
                                title: 'Missing data',
                                text: 'No work_order_detail_id for window ' + currentWindowNo
                            });
                            currentSelect.val('');
                            return;
                        }
                        row.find('.work_order_detail_id').val(workOrderDetailId);
                        row.find('.width').val(parseFloat(selectedOption.data('width')) || '');
                        row.find('.height').val(parseFloat(selectedOption.data('height')) || '');
                        row.find('.location').val(selectedOption.data('location') || '');
                        row.find('.order_qty').val((parseFloat(selectedOption.data('order_qty')) || 0).toFixed(2));
                        row.find('.pending_qty').val((parseFloat(selectedOption.data('pending_qty')) || 0).toFixed(2));
                        row.find('.this_challan').val('');
                        row.find('.pcs_for_window').val('');
                        row.find('.total_glass_qty').val('');
                        row.find('.total_area_sqft').val('');
                        updateTotals();
                    }
                    refreshWindowOptionVisibility();
                });

                // This challan or pcs per window input event
                $(document).on('input', '.this_challan, .pcs_for_window', function() {
                    var row = $(this).closest('.dynamic-row');
                    var selectedOption = row.find('.window_no').find('option:selected');
                    var thisChallan = parseInt(row.find('.this_challan').val()) || 0;
                    var pcsForWindow = parseInt(row.find('.pcs_for_window').val()) || 0;
                    var pendingQty = parseInt(selectedOption.data('pending_qty')) || 0;
                    var width = parseFloat(selectedOption.data('width')) || 0;
                    var height = parseFloat(selectedOption.data('height')) || 0;

                    if (thisChallan > pendingQty || thisChallan < 0) {
                        Swal.fire({
                            icon: 'warning',
                            title: 'Quantity exceeded',
                            text: 'This Challan quantity cannot exceed ' + pendingQty + ' or be negative for window ' + selectedOption.val()
                        });
                        row.find('.this_challan').val('');
                        row.find('.total_glass_qty').val('');
                        row.find('.total_area_sqft').val('');
                    } else {
                        // Calculate total glass quantity (pcs) = this_challan * pcs_for_window
                        row.find('.total_glass_qty').val((thisChallan * pcsForWindow) || '');
                        // Calculate total area (sqft) = width * height * this_challan * conversion factor
                        row.find('.total_area_sqft').val((width * height * thisChallan * 0.0000107639).toFixed(3) || '');
                    }
                    updateTotals();
                });

                // Display formatting: order/pending/this-challan/pcs-per-window shown as 0.00 once the user leaves the field
                function formatFixed(el, decimals) {
                    var raw = $(el).val();
                    if (raw === '' || raw === null) return;
                    var val = parseFloat(raw);
                    if (!isNaN(val)) {
                        $(el).val(val.toFixed(decimals));
                    }
                }
                $(document).on('blur', '.this_challan', function() { formatFixed(this, 2); });
                $(document).on('blur', '.pcs_for_window', function() { formatFixed(this, 2); });

                // Update row numbers
                function updateRowNumbers() {
                    $('.dynamic-row').each(function(index) {
                        $(this).find('.row-number').text(index + 1);
                    });
                }

                // Drag-to-reorder rows via the # column
                enableRowDragReorder({
                    tbodySelector: '#dynamicRows',
                    rowSelector: '.dynamic-row',
                    onReorder: function() {
                        updateRowNumbers();
                        updateTotals();
                    }
                });

                function cloneBlankRow() {
                    var row = $('.dynamic-row').first().clone();
                    row.find('select, input, textarea').val('');
                    row.find('.width, .height, .location, .order_qty, .pending_qty, .total_glass_qty, .total_area_sqft').prop('readonly', true);
                    return row;
                }

                function populateRowWindowOptions(row) {
                    var work_order_id = $('#work_order_id').val();
                    if (!work_order_id) return;
                    $.ajax({
                        url: 'get_work_order_details.php',
                        type: 'POST',
                        data: { work_order_id: work_order_id, challan_for_id: $('#challan_for_id').val() },
                        dataType: 'json',
                        success: function(data) {
                            row.find('.window_no').html('<option value=""></option>');
                            $.each(data, function(index, detail) {
                                if (detail.is_active !== undefined && !parseInt(detail.is_active)) {
                                    return;
                                }
                                var pendingQty = detail.pending_qty !== undefined && detail.pending_qty !== null ? detail.pending_qty : 0;
                                var orderQty = detail.order_qty !== undefined && detail.order_qty !== null ? detail.order_qty : 0;
                                row.find('.window_no').append(
                                    '<option value="' + detail.window_no + '" ' +
                                    'data-work-order-detail-id="' + (detail.work_order_detail_id || '') + '" ' +
                                    'data-width="' + (detail.width || 0) + '" ' +
                                    'data-height="' + (detail.height || 0) + '" ' +
                                    'data-location="' + (detail.location || '') + '" ' +
                                    'data-order_qty="' + orderQty + '" ' +
                                    'data-pending_qty="' + pendingQty + '" ' +
                                    'data-unit-rate="' + (detail.unit_rate || 0) + '">' +
                                    detail.window_no +
                                    '</option>'
                                );
                            });
                            refreshWindowOptionVisibility();
                        },
                        error: function(xhr, status, error) {
                            console.error('Add row AJAX error:', error);
                        }
                    });
                }

                // Add row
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
                    populateRowWindowOptions(row);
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
                    refreshWindowOptionVisibility();
                });

                // Add packing note row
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

                // Remove packing note row: same reset-if-last-row convention
                $(document).on('click', '#packingNoteTable .btn-remove', function() {
                    var currentRow = $(this).closest('.packing-note-row');
                    if ($('.packing-note-row').length > 1) {
                        currentRow.remove();
                    } else {
                        currentRow.find('input').val('');
                    }
                });

                // Total % (from work_order_billing_terms) tied to the currently selected
                // work order + challan-for combination. Refreshed via AJAX whenever either changes.
                // NOTE: this is the raw stored percentage value (e.g. 23 means 23, NOT 0.23).
                var currentBillingPercentage = 0;

                function fetchBillingPercentage() {
                    var work_order_id = $('#work_order_id').val();
                    var challan_for_id = $('#challan_for_id').val();

                    if (!work_order_id || !challan_for_id) {
                        currentBillingPercentage = 0;
                        $('#applicable_billing_percentage').val('0.00');
                        $('#applicable_billing_percentage_display').text('0.00%');
                        updateTotals();
                        return;
                    }

                    $.ajax({
                        url: 'get_billing_percentage.php',
                        type: 'POST',
                        data: { work_order_id: work_order_id, challan_for_id: challan_for_id },
                        dataType: 'json',
                        success: function(data) {
                            currentBillingPercentage = parseFloat(data.percentage) || 0;
                            $('#applicable_billing_percentage').val(currentBillingPercentage.toFixed(2));
                            $('#applicable_billing_percentage_display').text(currentBillingPercentage.toFixed(2) + '%');
                            updateTotals();
                        },
                        error: function(xhr, status, error) {
                            console.error('Billing percentage AJAX error:', error);
                            currentBillingPercentage = 0;
                            $('#applicable_billing_percentage').val('0.00');
                            $('#applicable_billing_percentage_display').text('0.00%');
                            updateTotals();
                        }
                    });
                }

                // Formula: unit_rate (from work order) * (billing_percentage / 100) * this_challan_qty
                // billing_percentage is stored/fetched as a raw percentage (e.g. 23 for 23%).
                function calcRowEwayBillValue(row) {
                    var selectedOption = row.find('.window_no').find('option:selected');
                    var unitRate = parseFloat(selectedOption.data('unit-rate')) || 0;
                    var thisChallan = parseInt(row.find('.this_challan').val()) || 0;
                    return unitRate * (currentBillingPercentage / 100) * thisChallan;
                }

                // Update totals
                function updateTotals() {
                    var total_this_challan = 0, grand_total_glass_qty = 0, grand_total_area_sqft = 0;
                    var total_eway_bill_value = 0;

                    $('.dynamic-row').each(function() {
                        var row = $(this);
                        total_this_challan += parseInt(row.find('.this_challan').val()) || 0;
                        grand_total_glass_qty += parseFloat(row.find('.total_glass_qty').val()) || 0;
                        grand_total_area_sqft += parseFloat(row.find('.total_area_sqft').val()) || 0;
                        total_eway_bill_value += calcRowEwayBillValue(row);
                    });

                    $('#total_this_challan').val(total_this_challan.toFixed(2));
                    $('#grand_total_glass_qty').val(grand_total_glass_qty.toFixed(2));
                    $('#grand_total_area_sqft').val(grand_total_area_sqft.toFixed(3));
                    $('#eway_bill_value').val(total_eway_bill_value.toFixed(2));
                    $('#eway_bill_value_display').html('&#8377; ' + total_eway_bill_value.toLocaleString('en-IN', { maximumFractionDigits: 0 }));
                }

                updateRowNumbers();
                updateTotals();


                $('#createChallanBtn').on('click', function() {
                    var formEl = document.getElementById('challanForm');

                    if (!formReportInvalid(formEl)) {
                        return;
                    }

                    Swal.fire({
                        title: 'Save this challan?',
                        text: 'Please confirm the details are correct before saving.',
                        icon: 'question',
                        showCancelButton: true,
                        confirmButtonText: 'Yes, save',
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
            });
        </script>
    </div>
</body>
</html>