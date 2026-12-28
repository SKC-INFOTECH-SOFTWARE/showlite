<?php
include "./config/db.php";
include "./config/session.php";
require_once "./config/challan_date_rules.php";
include "./config/globals.php";

// session messages
$alert_message = '';
$alert_type = '';

if (isset($_SESSION['alert_message'])) {
    $alert_message = htmlspecialchars($_SESSION['alert_message']);
    $alert_type = $_SESSION['alert_type'];
    unset($_SESSION['alert_message'], $_SESSION['alert_type']);
}

/**
 * Reusable challan-number generator (same helper as the other challan entry pages).
 * Format: <PREFIX>/<FY-START>-<FY-END>/<sequence, zero-padded to 3 digits>, e.g. WC/26-27/001
 * Shares the numbering series across all challan types since it matches the whole `challans` table.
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
        // "Direct" means this challan isn't tied to any specific work order - stored as NULL.
        $work_order_id = $_POST['work_order_id'] === 'direct' ? null : (int)$_POST['work_order_id'];
        // challan date: not before the linked work order date (future dates allowed)
        validate_challan_date($conn, $challan_date, $work_order_id);
        $challan_for_id = (int)$_POST['challan_for_id'];
        // Vehicle Reg No is optional for "Others" challans - stored as NULL when not selected.
        $vehicle_id = $_POST['vehicle_id'] === '' ? null : (int)$_POST['vehicle_id'];
        $total_this_challan = (float)$_POST['total_this_challan'];

        // INSERT CHALLAN
        $stmt = $conn->prepare("
            INSERT INTO challans (
                challan_no, challan_date, client_id, site_id, work_order_id, 
                challan_for_id, vehicle_id, total_this_challan, created_at, updated_at
            ) VALUES (
                ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW()
            )");
        $stmt->bind_param(
            "ssiiiiid",
            $challan_no,
            $challan_date,
            $client_id,
            $site_id,
            $work_order_id,
            $challan_for_id,
            $vehicle_id,
            $total_this_challan
        );
        $stmt->execute();
        $challan_id = $conn->insert_id;

        // INSERT CHALLAN DETAILS (free-text location/description rows - not tied to a
        // specific work_order_detail_id, so there's no pending-quantity concept here)
        $stmt_details = $conn->prepare("
            INSERT INTO challan_details (
                challan_id, location, description, this_challan, remarks
            ) VALUES (
                ?, ?, ?, ?, ?
            )");
        foreach ($_POST['location'] as $index => $location) {
            $location = trim($location);
            $description = trim($_POST['description'][$index]);
            $this_challan = (float)$_POST['this_challan'][$index];
            $remarks = trim($_POST['remarks'][$index]);
            $stmt_details->bind_param(
                "issds",
                $challan_id,
                $location,
                $description,
                $this_challan,
                $remarks
            );
            $stmt_details->execute();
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
        header("Location: challan_details_others.php?id=" . $challan_id);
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
    <title>Challan Entry For Others</title>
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

        /* Small in-row remove buttons (icon-only, matches the other Challan Entry pages) */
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
                                             Row2[Challan Date, Site, Vehicle Reg No]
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
                                                            $stmt = $conn->prepare("SELECT challan_for_id, challan_for FROM challan_for_master WHERE challan_related_to = 'OTHERS' AND challan_for != 'SCRAP'");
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
                                                    <td class="label-cell">Vehicle Reg No</td>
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
                                                            <option value="">Select Order No</option>
                                                            <option value="direct">DIRECT</option>
                                                        </select>
                                                    </td>
                                                    <td class="label-cell">Work Order Date</td>
                                                    <td class="input-cell">
                                                        <!-- Auto-fetched (readonly) when a real Work Order is selected, displayed using the
                                                             dd/mm/yyyy format via formatDateForDisplay(). Left blank when
                                                             "Direct" is selected, since there's no work order to fetch a date from. -->
                                                        <input type="text" class="form-control form-control-sm text-start" id="work_order_date_display" readonly>
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>

                                        <h5>Challan Details <small class="text-muted" style="font-size:12px;">(max 15 rows)</small></h5>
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
                                                    <tr class="dynamic-row" draggable="true">
                                                        <td class="row-number" title="Drag to reorder">1</td>
                                                        <td><input type="text" class="location" name="location[]" required></td>
                                                        <td><input type="text" class="description" name="description[]" required></td>
                                                        <td><input type="text" class="this_challan" name="this_challan[]" oninput="check_decimal(this);" maxlength="10" autocomplete="off" required></td>
                                                        <td><input type="text" class="remarks" name="remarks[]"></td>
                                                        <td class="text-center">
                                                            <button type="button" class="btn-remove" title="Remove row"><i class="fa-regular fa-trash-can"></i></button>
                                                        </td>
                                                    </tr>
                                                </tbody>
                                                <tfoot>
                                                    <tr class="grand-total">
                                                        <td colspan="3" style="text-align:right !important;">Total</td>
                                                        <td><input type="text" id="total_this_challan" name="total_this_challan" readonly></td>
                                                        <td></td>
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
            var MAX_DETAIL_ROWS = 15;
            var MAX_PACKING_ROWS = 10;

            // Tab / Shift+Tab skips readonly/disabled fields in the details table
            enableTabSkipReadonly('#challanDetailsTable');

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
                        $('#work_order_id').html('<option value="">Select Order No</option><option value="direct">Direct</option>');
                        $('#work_order_date_display').val('');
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
                        $('#work_order_id').html('<option value="">Select Order No</option><option value="direct">Direct</option>');
                        $.each(data, function(index, work_order) {
                            // data-date assumes get_work_orders.php returns a work_order_date field per item.
                            $('#work_order_id').append(
                                '<option value="' + work_order.work_order_id + '" data-date="' + (work_order.work_order_date || '') + '">' +
                                work_order.work_order_no +
                                '</option>'
                            );
                        });
                        $('#work_order_date_display').val('');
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

            // Same remove convention for Packing Notes rows
            $(document).on('click', '#packingNoteTable .btn-remove', function() {
                var currentRow = $(this).closest('.packing-note-row');
                if ($('.packing-note-row').length > 1) {
                    currentRow.remove();
                } else {
                    currentRow.find('input').val('');
                }
            });

            function updateTotals() {
                var total_this_challan = 0;
                $('.dynamic-row').each(function() {
                    total_this_challan += parseFloat($(this).find('.this_challan').val()) || 0;
                });
                $('#total_this_challan').val(total_this_challan.toFixed(2));
            }

            updateRowNumbers();
            updateTotals();

            // ---------- Save confirmation: click Create Challan -> confirm -> submits immediately ----------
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