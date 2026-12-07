<?php
include "./config/db.php";
include "./config/session.php";
require_once "./config/challan_date_rules.php";
include "./config/globals.php";

$alert_message = '';
$alert_type = '';

if (isset($_SESSION['alert_message'])) {
    $alert_message = htmlspecialchars($_SESSION['alert_message']);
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

include "./config/challan_functions.php";

$challan_data = null;
$challan_details = [];
$has_inactive_detail = false;

if ($challan_id) {
    $stmt = $conn->prepare("
        SELECT c.challan_id, c.challan_no, c.challan_date, c.client_id, c.site_id, c.work_order_id, 
               c.challan_for_id, c.total_this_challan, c.total_frame, 
               c.total_shutter, c.grand_total_frame_shutter, c.grand_total_frame_shutter_qty, 
               c.grand_total_glass_qty, c.created_at, c.updated_at, 
               cm.name AS client_name, sm.site_name, w.work_order_no, w.work_order_date, cfm.challan_for
        FROM challans c
        LEFT JOIN client_master cm ON c.client_id = cm.client_id
        LEFT JOIN site_master sm ON c.site_id = sm.site_id
        LEFT JOIN work_orders w ON c.work_order_id = w.work_order_id
        JOIN challan_for_master cfm ON c.challan_for_id = cfm.challan_for_id
        WHERE c.challan_id = ? AND cfm.challan_related_to = 'SITE WORK'
    ");
    $stmt->bind_param("i", $challan_id);
    $stmt->execute();
    $challan_data = $stmt->get_result()->fetch_assoc();
    // Legacy rows were saved HTML-encoded (&amp;); decode so output escaping doesn't double-encode.
    if (is_array($challan_data)) { $challan_data = array_map(fn($v) => is_string($v) ? html_entity_decode($v, ENT_QUOTES | ENT_HTML5, 'UTF-8') : $v, $challan_data); }
    $stmt->close();

    if ($challan_data) {
        // NOTE: intentionally NOT filtered by wod.is_active here - this must always
        // fetch every challan_details row tied to this challan (full history), even
        // if the underlying work_order_details row has since been superseded/deactivated.
        //
        // pending_qty is read directly from the stored snapshot column (cd.pending_qty,
        // included via cd.*) rather than recomputed live - it reflects exactly what was
        // pending at the moment this row was saved, and never drifts afterward.
        $stmt = $conn->prepare("
            SELECT 
                cd.*, 
                wod.width, 
                wod.height, 
                wod.location, 
                wod.description, 
                wod.quantity AS order_qty,
                wod.is_active AS wod_is_active
            FROM challan_details cd
            JOIN work_order_details wod ON cd.work_order_detail_id = wod.work_order_detail_id
            WHERE cd.challan_id = ?
        ");
        $stmt->bind_param("i", $challan_id);
        $stmt->execute();
        $challan_details = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $challan_details = array_map(fn($row) => array_map(fn($v) => is_string($v) ? html_entity_decode($v, ENT_QUOTES | ENT_HTML5, 'UTF-8') : $v, $row), $challan_details);
        $stmt->close();

        foreach ($challan_details as $detail) {
            if ((int)$detail['wod_is_active'] === 0) {
                $has_inactive_detail = true;
                break;
            }
        }
    }
}

// Active billing-term-backed challan stages for this work order -- gates which
// "Challan For" options are selectable and which dependency caps apply (see
// get_active_challan_stages() / get_pending_for_challan() in config/challan_functions.php).
$active_stages = [];
if ($challan_data && $challan_data['work_order_id']) {
    $active_stages = get_active_challan_stages($conn, (int)$challan_data['work_order_id']);
}

// Editing (and deleting) is only allowed on the LATEST challan of its own Challan For
// (Erection, Glass Fixing, Completion) on the work order - see challan_newer_same_type()
// in config/challan_functions.php.
$is_latest_challan = false;
$newer_same_type = null;
if ($challan_data) {
    $newer_same_type = challan_newer_same_type($conn, $challan_id, $challan_data['work_order_id'], $challan_data['challan_for_id']);
    $is_latest_challan = ($newer_same_type === null);
}

// A challan that has already been pulled into a submitted bill must never be edited -
// see the identical rule and rationale in challan_details_materials.php.
$is_billed = false;
if ($challan_data) {
    $stmt = $conn->prepare("
        SELECT 1
        FROM bill_summary_challan bsc
        JOIN bill_summary bs ON bs.bill_summary_id = bsc.bill_summary_id
        JOIN bill_entries be ON be.bill_entry_id = bs.bill_entry_id
        WHERE bsc.challan_id = ?
        LIMIT 1
    ");
    $stmt->bind_param("i", $challan_id);
    $stmt->execute();
    $is_billed = (bool)$stmt->get_result()->fetch_assoc();
    $stmt->close();
}

// Server-side enforcement: even if someone forces ?edit=true in the URL (or replays a
// stale edit form), editing is refused if (a) any referenced work order detail is
// inactive, (b) a newer challan has since been created against this work order, or
// (c) this challan has already been included in a submitted bill.
if ($edit_mode && ($has_inactive_detail || !$is_latest_challan || $is_billed)) {
    $edit_mode = false;
    if ($has_inactive_detail) {
        $alert_message = "This challan cannot be edited because one or more of its window/item rows reference an inactive work order detail (likely superseded by a work order revision).";
    } elseif ($is_billed) {
        $alert_message = "This challan cannot be edited because it has already been included in a submitted bill. Cancel/adjust that bill first if a correction is needed.";
    } else {
        $alert_message = "This challan cannot be edited. " . challan_newer_same_type_message($newer_same_type, 'edited');
    }
    $alert_type = "warning";
}

if (isset($_POST['submit']) && $edit_mode) {
    // The finally block below closes $stmt. Start from null so a statement left over from the page's
    // loading queries (already closed) is never closed twice when the save fails early - that used to
    // throw inside finally and swallow the error message.
    $stmt = null;
    try {
        $conn->begin_transaction();

        // Captured before the UPDATE below overwrites challans.challan_for_id - the old
        // dispatch rows below must be reversed against the type they were ORIGINALLY
        // dispatched under, not whatever type this edit changes the challan to.
        $old_challan_for_id = (int)$challan_data['challan_for_id'];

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
        $post_active_stages = get_active_challan_stages($conn, $work_order_id);
        if (!in_array($challan_for_id, $post_active_stages, true)) {
            throw new Exception("This challan type has no billing term on the selected work order and cannot be used.");
        }

        // Changing the work order or Challan For is allowed only if this challan would also be the
        // latest of the NEW work order + Challan For (no challan of that pair created after it).
        if ($work_order_id !== (int)$challan_data['work_order_id'] || $challan_for_id !== $old_challan_for_id) {
            $newer_new_type = challan_newer_same_type($conn, $challan_id, $work_order_id, $challan_for_id);
            if ($newer_new_type) {
                throw new Exception("This challan cannot be changed to that work order / Challan For: challan " . $newer_new_type['challan_no'] . " of that type was created after this one. Only the latest challan of each Challan For can be edited.");
            }
        }

        // Later-stage guard: remember how the windows this challan touches stand now, so e.g.
        // reducing erection can't leave completion ahead of it.
        $stage_old_ids = array_map('intval', array_column($conn->query("SELECT work_order_detail_id FROM challan_details WHERE challan_id = " . (int)$challan_id)->fetch_all(MYSQLI_ASSOC), 'work_order_detail_id'));
        $stage_before = challan_stage_excess($conn, $stage_old_ids);

        $total_this_challan = (float)$_POST['total_this_challan'];
        $total_frame = 0.0;
        $total_shutter = 0.0;
        $grand_total_frame_shutter = 0.0;
        $grand_total_frame_shutter_qty = 0.0;
        $grand_total_glass_qty = 0.0;

        $stmt = $conn->prepare("
            UPDATE challans SET
                challan_no = ?, challan_date = ?, client_id = ?, site_id = ?,
                work_order_id = ?, challan_for_id = ?, 
                total_this_challan = ?, total_frame = ?, total_shutter = ?, 
                grand_total_frame_shutter = ?, grand_total_frame_shutter_qty = ?, 
                grand_total_glass_qty = ?, updated_at = NOW()
            WHERE challan_id = ?
        ");
        $stmt->bind_param(
            "ssiiiiddddddi",
            $challan_no, $challan_date, $client_id, $site_id, $work_order_id,
            $challan_for_id, $total_this_challan, $total_frame, $total_shutter,
            $grand_total_frame_shutter, $grand_total_frame_shutter_qty,
            $grand_total_glass_qty, $challan_id
        );
        if (!$stmt->execute()) {
            throw new Exception("Failed to update challan: " . $conn->error);
        }

        $old_rows = $conn->query("
            SELECT work_order_detail_id, this_challan 
            FROM challan_details WHERE challan_id = $challan_id
        ")->fetch_all(MYSQLI_ASSOC);
        foreach ($old_rows as $old) {
            update_dispatch_tracking($conn, $old['work_order_detail_id'], $old_challan_for_id, 0, $old['this_challan']);
        }
        $stmt = $conn->prepare("DELETE FROM challan_details WHERE challan_id = ?");
        $stmt->bind_param("i", $challan_id);
        $stmt->execute();

        $stmt_details = $conn->prepare("
            INSERT INTO challan_details (
                challan_id, work_order_detail_id, window_no, this_challan, pending_qty, remarks
            ) VALUES (?, ?, ?, ?, ?, ?)
        ");
        foreach ($_POST['window_no'] as $index => $window_no) {
            $window_no = trim($window_no);
            $work_order_detail_id = (int)$_POST['work_order_detail_id'][$index];
            $this_challan = (float)$_POST['this_challan'][$index];
            $remarks = trim($_POST['remarks'][$index]);
            if (!$work_order_detail_id) {
                throw new Exception("Missing work_order_detail_id for window_no: $window_no");
            }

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
            $pending_qty = get_pending_for_challan($pending_row, $challan_for_id, $post_active_stages);

            if ($this_challan > $pending_qty || $this_challan < 0) {
                throw new Exception("This Challan quantity for window \"$window_no\" ($this_challan) exceeds the available pending quantity ($pending_qty).");
            }

            $stmt_details->bind_param(
                "iisdds",
                $challan_id, $work_order_detail_id, $window_no, $this_challan, $pending_qty, $remarks
            );
            if (!$stmt_details->execute()) {
                throw new Exception("Failed to insert challan details: " . $conn->error);
            }
            update_dispatch_tracking($conn, $work_order_detail_id, $challan_for_id, $this_challan, 0);
        }

        // Later-stage guard (see above): throws, and the catch below rolls everything back.
        challan_assert_no_new_stage_excess($conn, $stage_before, array_merge($stage_old_ids, array_map('intval', $_POST['work_order_detail_id'] ?? [])));

        $conn->commit();
        $_SESSION['alert_message'] = "Challan updated successfully!";
        $_SESSION['alert_type'] = "success";
        header("Location: challan_details_site_work.php?id=$challan_id");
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
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>Site Work Challan Details</title>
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
        /* DESCRIPTION header left-aligned (overrides the generic centered th rule) */
        #challanDetailsTable thead th:nth-child(7) {
            text-align: left !important;
        }
        /* Column alignment for Challan Details table body cells (header text is always centered) */
        #challanDetailsTable tbody td:nth-child(1)  { text-align: center !important; }
        #challanDetailsTable tbody td:nth-child(2)  { text-align: left   !important; }
        #challanDetailsTable tbody td:nth-child(3)  { text-align: center !important; }
        #challanDetailsTable tbody td:nth-child(4)  { text-align: center !important; }
        #challanDetailsTable tbody td:nth-child(5)  { text-align: center !important; }
        #challanDetailsTable tbody td:nth-child(6)  { text-align: center !important; }
        #challanDetailsTable tbody td:nth-child(7)  { text-align: left   !important; }
        #challanDetailsTable tbody td:nth-child(8)  { text-align: center !important; }
        #challanDetailsTable tbody td:nth-child(9)  { text-align: center !important; }
        #challanDetailsTable tbody td:nth-child(10) { text-align: center !important; }
        #challanDetailsTable tbody td:nth-child(11) { text-align: left   !important; }
        #challanDetailsTable tbody td:nth-child(12) { text-align: center !important; overflow: visible !important; }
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

        /* Small in-row remove buttons (icon-only, matches Materials / Glass Challan pages) */
        #challanDetailsTable tbody td:last-child {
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

        /* Header info table (Challan No / Date / Client / Site / Work Order / Challan For) */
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

        .inactive-detail-banner {
            font-size: 13px;
            color: #664d03;
            background-color: #fff3cd;
            border: 1px solid #ffecb5;
            border-radius: 4px;
            padding: 8px 12px;
            margin-bottom: 8px;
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
                                        <?php if (!$edit_mode && ($has_inactive_detail || !$is_latest_challan || $is_billed)): ?>
                                            <div class="inactive-detail-banner">
                                                <i class="fa-solid fa-triangle-exclamation"></i>
                                                <?php if ($has_inactive_detail): ?>
                                                    This challan references an inactive work order detail and can no longer be edited.
                                                <?php elseif ($is_billed): ?>
                                                    This challan has already been included in a submitted bill and can no longer be edited.
                                                <?php else: ?>
                                                    <?php echo htmlspecialchars(challan_newer_same_type_message($newer_same_type, 'edited')); ?>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                        <form id="challanForm" method="POST" action="" class="bg-secondary-subtle p-3">

                                            <!-- Header info: Row1[Challan No, Client, Challan For]
                                                 Row2[Challan Date, Site, (empty)]
                                                 Row3[(empty), Work Order, Work Order Date] -->
                                            <table class="header-info-table mb-2">
                                                <tbody>
                                                    <tr>
                                                        <td class="label-cell">Challan No <span class="text-danger">*</span></td>
                                                        <td class="input-cell"><input type="text" class="form-control form-control-sm" name="challan_no" value="<?php echo htmlspecialchars($challan_data['challan_no']); ?>" autocomplete="off" <?php echo $edit_mode ? 'required' : 'readonly'; ?>></td>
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
                                                                        echo "<option value='{$row['client_id']}' $selected>" . htmlspecialchars($row['name']) . "</option>";
                                                                    }
                                                                    $stmt->close();
                                                                    ?>
                                                                </select>
                                                            <?php else: ?>
                                                                <input type="text" class="form-control form-control-sm" value="<?php echo htmlspecialchars($challan_data['client_name']); ?>" readonly>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td class="label-cell">Challan For <span class="text-danger">*</span></td>
                                                        <td class="input-cell">
                                                            <?php if ($edit_mode): ?>
                                                                <select class="form-select form-select-sm" id="challan_for_id" name="challan_for_id" required>
                                                                    <option value="">Select Challan For</option>
                                                                    <?php
                                                                    $stmt = $conn->prepare("SELECT challan_for_id, challan_for FROM challan_for_master WHERE challan_related_to = 'SITE WORK'");
                                                                    $stmt->execute();
                                                                    $result = $stmt->get_result();
                                                                    while ($row = $result->fetch_assoc()) {
                                                                        // Stages with no billing term on the currently loaded work order are
                                                                        // left out entirely (not just disabled) -- the JS work_order_id change
                                                                        // handler re-filters this live if the user switches work orders.
                                                                        $is_option_active = in_array((int)$row['challan_for_id'], $active_stages, true);
                                                                        if (!$is_option_active && $challan_data['challan_for_id'] != $row['challan_for_id']) {
                                                                            continue;
                                                                        }
                                                                        $selected = $challan_data['challan_for_id'] == $row['challan_for_id'] ? 'selected' : '';
                                                                        $challan_for = html_entity_decode($row['challan_for'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                                                                        echo "<option value='{$row['challan_for_id']}' $selected>" . htmlspecialchars($challan_for) . "</option>";
                                                                    }
                                                                    $stmt->close();
                                                                    ?>
                                                                </select>
                                                            <?php else: ?>
                                                                <input type="text" class="form-control form-control-sm" value="<?php echo htmlspecialchars($challan_data['challan_for']); ?>" readonly>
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
                                                                        echo "<option value='{$row['site_id']}' $selected>" . htmlspecialchars($row['site_name']) . "</option>";
                                                                    }
                                                                    $stmt->close();
                                                                    ?>
                                                                </select>
                                                            <?php else: ?>
                                                                <input type="text" class="form-control form-control-sm" value="<?php echo htmlspecialchars($challan_data['site_name']); ?>" readonly>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td class="label-cell empty"></td>
                                                        <td class="input-cell empty"></td>
                                                    </tr>
                                                    <tr>
                                                        <td class="label-cell empty"></td>
                                                        <td class="input-cell empty"></td>
                                                        <td class="label-cell">Work Order <span class="text-danger">*</span></td>
                                                        <td class="input-cell">
                                                            <?php if ($edit_mode): ?>
                                                                <select class="form-select form-select-sm" name="work_order_id" id="work_order_id" required>
                                                                    <option value="">Select Work Order</option>
                                                                    <?php
                                                                    $stmt = $conn->prepare("SELECT work_order_id, work_order_no, work_order_date FROM work_orders WHERE site_id = ?");
                                                                    $stmt->bind_param("i", $challan_data['site_id']);
                                                                    $stmt->execute();
                                                                    $result = $stmt->get_result();
                                                                    while ($row = $result->fetch_assoc()) {
                                                                        $selected = $challan_data['work_order_id'] == $row['work_order_id'] ? 'selected' : '';
                                                                        $wo_date = htmlspecialchars($row['work_order_date']);
                                                                        echo "<option value='{$row['work_order_id']}' data-date='{$wo_date}' $selected>" . htmlspecialchars($row['work_order_no']) . "</option>";
                                                                    }
                                                                    $stmt->close();
                                                                    ?>
                                                                </select>
                                                            <?php else: ?>
                                                                <input type="text" class="form-control form-control-sm" value="<?php echo htmlspecialchars($challan_data['work_order_no'] ?: 'N/A'); ?>" readonly>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td class="label-cell">Work Order Date</td>
                                                        <td class="input-cell">
                                                            <!-- Displayed using the dd/mm/yyyy format via formatDateForDisplay(). -->
                                                            <input type="text" class="form-control form-control-sm text-start" id="work_order_date_display" data-raw="<?php echo htmlspecialchars($challan_data['work_order_date'] ?? ''); ?>" readonly>
                                                        </td>
                                                    </tr>
                                                </tbody>
                                            </table>

                                            <h5>Challan Details</h5>
                                            <div class="table-container">
                                                <table id="challanDetailsTable">
                                                    <colgroup>
                                                        <col style="width:3%">
                                                        <col style="width:9%">
                                                        <col style="width:7%">
                                                        <col style="width:2%">
                                                        <col style="width:7%">
                                                        <col style="width:7%">
                                                        <col style="width:30%">
                                                        <col style="width:7%">
                                                        <col style="width:7%">
                                                        <col style="width:8%">
                                                        <col style="width:9%">
                                                        <col style="width:4%">
                                                    </colgroup>
                                                    <thead>
                                                        <tr>
                                                            <th>#</th>
                                                            <th>WINDOW NO</th>
                                                            <th>WIDTH (mm)</th>
                                                            <th>X</th>
                                                            <th>HEIGHT (mm)</th>
                                                            <th>LOCATION</th>
                                                            <th>DESCRIPTION</th>
                                                            <th>ORDER QTY</th>
                                                            <th>PENDING QTY</th>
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
                                                                    <td>
                                                                        <?php if ($edit_mode): ?>
                                                                            <select name="window_no[]" class="window_no" required>
                                                                                <option value=""></option>
                                                                                <?php
                                                                                $stmt = $conn->prepare("
                                                                                    SELECT wod.work_order_detail_id, wod.window_no, wod.width, wod.height, wod.location,
                                                                                        wod.description, wod.quantity AS order_qty,
                                                                                        wod.erection_pending, wod.glassfixing_pending, wod.completion_pending,
                                                                                        wod.frame_dispatched, wod.shutter_dispatched, wod.glass_dispatched, wod.erection_dispatched,
                                                                                        wod.glassfixing_dispatched, wod.completion_dispatched
                                                                                    FROM work_order_details wod
                                                                                    WHERE wod.work_order_id = ?
                                                                                    AND wod.row_type = 'ITEM'
                                                                                    AND (wod.is_active = 1 OR wod.work_order_detail_id = ?)
                                                                                ");
                                                                                $stmt->bind_param("ii", $challan_data['work_order_id'], $detail['work_order_detail_id']);
                                                                                $stmt->execute();
                                                                                $result = $stmt->get_result();
                                                                                $cfid = (int)$challan_data['challan_for_id'];
                                                                                while ($row = $result->fetch_assoc()) {
                                                                                    if ($row['work_order_detail_id'] == $detail['work_order_detail_id']) {
                                                                                        // Editing this same row: this challan's own prior contribution was
                                                                                        // already subtracted from pending/dispatched, so add it back to both
                                                                                        // before computing the cap (matches update_dispatch_tracking's model).
                                                                                        $own_qty = (float)$detail['this_challan'];
                                                                                        $track_map = [31 => 'erection', 32 => 'glassfixing', 33 => 'completion'];
                                                                                        if (isset($track_map[$cfid])) {
                                                                                            $row[$track_map[$cfid] . '_pending'] += $own_qty;
                                                                                            $row[$track_map[$cfid] . '_dispatched'] -= $own_qty;
                                                                                        }
                                                                                    }
                                                                                    $pq = $cfid ? get_pending_for_challan($row, $cfid, $active_stages) : (float)$row['order_qty'];
                                                                                    // Display only: for Completion (33), show the raw "ordered - completed so far"
                                                                                    // (work_order_details.completion_pending) rather than the upstream-dependency-capped
                                                                                    // value above. Validation ($pq, submitted via data-pending_qty) is untouched.
                                                                                    $display_pq = $cfid === 33 ? (float)$row['completion_pending'] : $pq;
                                                                                    $selected = $detail['window_no'] == $row['window_no'] ? 'selected' : '';
                                                                                    echo "<option value='{$row['window_no']}' data-work-order-detail-id='{$row['work_order_detail_id']}' data-width='{$row['width']}' data-height='{$row['height']}' data-location='{$row['location']}' data-description='{$row['description']}' data-order_qty='{$row['order_qty']}' data-pending_qty='{$pq}' data-display_pending_qty='{$display_pq}' $selected>" . htmlspecialchars($row['window_no']) . "</option>";
                                                                                }
                                                                                $stmt->close();
                                                                                ?>
                                                                            </select>
                                                                            <input type="hidden" name="work_order_detail_id[]" class="work_order_detail_id" value="<?php echo $detail['work_order_detail_id']; ?>">
                                                                        <?php else: ?>
                                                                            <input type="text" value="<?php echo htmlspecialchars($detail['window_no']); ?>" readonly>
                                                                        <?php endif; ?>
                                                                    </td>
                                                                    <td><input type="text" class="width" name="width[]" value="<?php echo $detail['width']; ?>" readonly></td>
                                                                    <td>X</td>
                                                                    <td><input type="text" class="height" name="height[]" value="<?php echo $detail['height']; ?>" readonly></td>
                                                                    <td><input type="text" class="location" name="location[]" value="<?php echo htmlspecialchars($detail['location']); ?>" readonly></td>
                                                                    <td><input type="text" class="description" name="description[]" value="<?php echo htmlspecialchars($detail['description']); ?>" readonly></td>
                                                                    <td><input type="text" class="order_qty" name="order_qty[]" value="<?php echo number_format((float)$detail['order_qty'], 2, '.', ''); ?>" readonly></td>
                                                                    <td><input type="text" class="pending_qty" name="pending_qty[]" value="<?php echo number_format((float)$detail['pending_qty'], 2, '.', ''); ?>" readonly></td>
                                                                    <td><input type="text" class="this_challan" name="this_challan[]" oninput="check_decimal(this);" value="<?php echo number_format((float)$detail['this_challan'], 2, '.', ''); ?>" <?php echo $edit_mode ? 'required' : 'readonly'; ?> maxlength="10" autocomplete="off"></td>
                                                                    <td><input type="text" class="remarks" name="remarks[]" value="<?php echo htmlspecialchars($detail['remarks']); ?>" <?php echo $edit_mode ? '' : 'readonly'; ?>></td>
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
                                                                <td>
                                                                    <?php if ($edit_mode): ?>
                                                                        <select name="window_no[]" class="window_no" required>
                                                                            <option value=""></option>
                                                                            <?php
                                                                            $stmt = $conn->prepare("
                                                                                SELECT wod.work_order_detail_id, wod.window_no, wod.width, wod.height, wod.location,
                                                                                    wod.description, wod.quantity AS order_qty,
                                                                                    wod.erection_pending, wod.glassfixing_pending, wod.completion_pending,
                                                                                    wod.frame_dispatched, wod.shutter_dispatched, wod.glass_dispatched, wod.erection_dispatched,
                                                                                    wod.glassfixing_dispatched, wod.completion_dispatched
                                                                                FROM work_order_details wod
                                                                                WHERE wod.work_order_id = ?
                                                                                AND wod.row_type = 'ITEM'
                                                                                AND wod.is_active = 1
                                                                            ");
                                                                            $stmt->bind_param("i", $challan_data['work_order_id']);
                                                                            $stmt->execute();
                                                                            $result = $stmt->get_result();
                                                                            $cfid = (int)$challan_data['challan_for_id'];
                                                                            while ($row = $result->fetch_assoc()) {
                                                                                $pq = $cfid ? get_pending_for_challan($row, $cfid, $active_stages) : (float)$row['order_qty'];
                                                                                // Display only: for Completion (33), show the raw "ordered - completed so far"
                                                                                // rather than the upstream-dependency-capped value above.
                                                                                $display_pq = $cfid === 33 ? (float)$row['completion_pending'] : $pq;
                                                                                echo "<option value='{$row['window_no']}' data-work-order-detail-id='{$row['work_order_detail_id']}' data-width='{$row['width']}' data-height='{$row['height']}' data-location='{$row['location']}' data-description='{$row['description']}' data-order_qty='{$row['order_qty']}' data-pending_qty='{$pq}' data-display_pending_qty='{$display_pq}'>" . htmlspecialchars($row['window_no']) . "</option>";
                                                                            }
                                                                            $stmt->close();
                                                                            ?>
                                                                        </select>
                                                                        <input type="hidden" name="work_order_detail_id[]" class="work_order_detail_id">
                                                                    <?php else: ?>
                                                                        <input type="text" value="" readonly>
                                                                    <?php endif; ?>
                                                                </td>
                                                                <td><input type="text" class="width" name="width[]" readonly></td>
                                                                <td>X</td>
                                                                <td><input type="text" class="height" name="height[]" readonly></td>
                                                                <td><input type="text" class="location" name="location[]" readonly></td>
                                                                <td><input type="text" class="description" name="description[]" readonly></td>
                                                                <td><input type="text" class="order_qty" name="order_qty[]" readonly></td>
                                                                <td><input type="text" class="pending_qty" name="pending_qty[]" readonly></td>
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
                                                            <td colspan="9" style="text-align:right !important;">Total</td>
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

                                            <!-- All action buttons grouped together below the form -->
                                            <div class="form-footer-actions mt-2 mb-2">
                                                <?php if (!$edit_mode): ?>
                                                    <?php if ($report_flag): ?>
                                                        <a href="<?php echo htmlspecialchars($report_back_url); ?>" class="btn btn-secondary action-btn"><i class="fa-solid fa-arrow-left"></i> Back to Report</a>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                                <?php if (!$edit_mode): ?>
                                                    <?php if ($is_latest_challan && can('challan_site_work', 'delete')): ?>
                                                        <button type="button" class="btn btn-danger action-btn" id="delete_challan_btn" data-challan-no="<?php echo htmlspecialchars($challan_data['challan_no']); ?>"><i class="fa-regular fa-trash-can"></i> Delete</button>
                                                    <?php endif; ?>
                                                    <?php if (!$has_inactive_detail && $is_latest_challan): ?>
                                                        <a href="challan_details_site_work.php?id=<?php echo $challan_id; ?>&edit=true<?php echo $report_flag ? '&report=true' : ''; ?>" class="btn btn-warning action-btn"><i class="fa-regular fa-pen-to-square"></i> Edit Challan</a>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <a href="challan_details_site_work.php?id=<?php echo $challan_id; ?><?php echo $report_flag ? '&report=true' : ''; ?>" class="btn btn-secondary action-btn"><i class="fa-solid fa-xmark"></i> Cancel</a>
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

                <?php if ($edit_mode): ?>
                    var MAX_DETAIL_ROWS = 15;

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
                                $('.work_order_detail_id, .width, .height, .location, .description, .order_qty, .pending_qty, .this_challan, .remarks').val('');
                                updateTotals();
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
                                    $('#work_order_id').append(
                                        '<option value="' + work_order.work_order_id + '" data-date="' + (work_order.work_order_date || '') + '">' +
                                        work_order.work_order_no +
                                        '</option>'
                                    );
                                });
                                $('#work_order_date_display').val('');
                                $('.window_no').html('<option value=""></option>');
                                $('.work_order_detail_id, .width, .height, .location, .description, .order_qty, .pending_qty, .this_challan, .remarks').val('');
                                updateTotals();
                            },
                            error: function(xhr, status, error) {
                                console.error('Site AJAX error:', error);
                            }
                        });
                    });

                    // Work order change event
                    // Only lets the user pick a "Challan For" stage that actually has a billing
                    // term on the selected work order (see get_active_challan_stages() in
                    // config/challan_functions.php). If the current selection becomes invalid
                    // for the newly picked work order, it's cleared with a message rather than
                    // silently left in place.
                    function refreshChallanForOptionsForWorkOrder(work_order_id) {
                        var $challanFor = $('#challan_for_id');
                        if (!$challanFor.length) return;
                        if (!work_order_id) {
                            $challanFor.find('option').prop('disabled', false).show();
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
                                    var isActive = activeStages.indexOf(optVal) !== -1;
                                    $(this).prop('disabled', !isActive).toggle(isActive);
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

                    $('#work_order_id').change(function() {
                        var work_order_id = $(this).val();
                        var selectedDate = $(this).find('option:selected').data('date') || '';
                        $('#work_order_date_display').val(formatDateForDisplay(selectedDate));
                        refreshChallanForOptionsForWorkOrder(work_order_id);
                        if (work_order_id) {
                            $.ajax({
                                url: 'get_work_order_details.php',
                                type: 'POST',
                                data: { work_order_id: work_order_id, challan_id: <?php echo $challan_id; ?>, challan_for_id: <?php echo (int)$challan_data['challan_for_id']; ?> },
                                dataType: 'json',
                                success: function(data) {
                                    $('.window_no').each(function() {
                                        var $select = $(this);
                                        $select.html('<option value=""></option>');
                                        $.each(data, function(index, detail) {
                                            if (detail.is_active !== undefined && !parseInt(detail.is_active)) {
                                                return;
                                            }
                                            var pendingQty = detail.pending_qty !== undefined && detail.pending_qty !== null ? detail.pending_qty : 0;
                                            var displayPendingQty = detail.display_pending_qty !== undefined && detail.display_pending_qty !== null ? detail.display_pending_qty : pendingQty;
                                            $select.append(
                                                '<option value="' + detail.window_no + '" ' +
                                                'data-work-order-detail-id="' + (detail.work_order_detail_id || '') + '" ' +
                                                'data-width="' + (detail.width || 0) + '" ' +
                                                'data-height="' + (detail.height || 0) + '" ' +
                                                'data-location="' + (detail.location || '') + '" ' +
                                                'data-description="' + (detail.description || '') + '" ' +
                                                'data-order_qty="' + (detail.order_qty || 0) + '" ' +
                                                'data-pending_qty="' + pendingQty + '" ' +
                                                'data-display_pending_qty="' + displayPendingQty + '">' +
                                                detail.window_no +
                                                '</option>'
                                            );
                                        });
                                    });
                                    $('.work_order_detail_id, .width, .height, .location, .description, .order_qty, .pending_qty, .this_challan, .remarks').val('');
                                    updateTotals();
                                    refreshWindowOptionVisibility();
                                },
                                error: function(xhr, status, error) {
                                    console.error('Work order AJAX error:', error);
                                    $('.window_no').html('<option value=""></option>');
                                    $('.work_order_detail_id, .width, .height, .location, .description, .order_qty, .pending_qty, .this_challan, .remarks').val('');
                                    updateTotals();
                                }
                            });
                        } else {
                            $('.window_no').html('<option value=""></option>');
                            $('.work_order_detail_id, .width, .height, .location, .description, .order_qty, .pending_qty, .this_challan, .remarks').val('');
                            updateTotals();
                        }
                    });

                    // Hides (rather than just rejecting on submit) any window number that's
                    // already selected in another row, so a window can't even be picked twice
                    // in the first place. Each row's own current selection stays visible.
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
                                text: 'Window number "' + currentWindowNo + '" is already selected.'
                            });
                            currentSelect.val('');
                            var row = currentSelect.closest('.dynamic-row');
                            row.find('.work_order_detail_id, .width, .height, .location, .description, .order_qty, .pending_qty, .this_challan, .remarks').val('');
                        } else {
                            var row = $(this).closest('.dynamic-row');
                            var selectedOption = $(this).find('option:selected');
                            row.find('.work_order_detail_id').val(selectedOption.data('work-order-detail-id') || '');
                            row.find('.width').val(parseFloat(selectedOption.data('width')) || '');
                            row.find('.height').val(parseFloat(selectedOption.data('height')) || '');
                            row.find('.location').val(selectedOption.data('location') || '');
                            row.find('.description').val(selectedOption.data('description') || '');
                            row.find('.order_qty').val((parseFloat(selectedOption.data('order_qty')) || 0).toFixed(2));
                            // Display only: for Completion this shows "ordered - completed so far",
                            // not the upstream-dependency-capped value. Validation below still uses
                            // data-pending_qty, untouched.
                            row.find('.pending_qty').val((parseFloat(selectedOption.data('display_pending_qty')) || 0).toFixed(2));
                            row.find('.this_challan').val('');
                            row.find('.remarks').val('');
                        }
                        updateTotals();
                        refreshWindowOptionVisibility();
                    });

                    // This challan input event
                    $(document).on('input', '.this_challan', function() {
                        var row = $(this).closest('.dynamic-row');
                        var selectedOption = row.find('.window_no').find('option:selected');
                        var thisChallan = parseFloat(row.find('.this_challan').val()) || 0;
                        var pendingQty = parseInt(selectedOption.data('pending_qty')) || 0;

                        if (thisChallan > pendingQty || thisChallan < 0) {
                            Swal.fire({
                                icon: 'warning',
                                title: 'Quantity exceeded',
                                text: 'This Challan quantity cannot exceed ' + pendingQty + ' or be negative for window ' + selectedOption.val()
                            });
                            row.find('.this_challan').val('');
                        }
                        updateTotals();
                    });

                    // Display formatting: order/pending/this-challan qty shown as 0.00 once the user leaves the field
                    function formatFixed(el, decimals) {
                        var raw = $(el).val();
                        if (raw === '' || raw === null) return;
                        var val = parseFloat(raw);
                        if (!isNaN(val)) {
                            $(el).val(val.toFixed(decimals));
                        }
                    }
                    $(document).on('blur', '.this_challan', function() { formatFixed(this, 2); });

                    function cloneBlankRow() {
                        var row = $('.dynamic-row').first().clone();
                        row.find('select, input, textarea').val('');
                        row.find('.width, .height, .location, .description, .order_qty, .pending_qty').prop('readonly', true);
                        return row;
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
                        var work_order_id = $('#work_order_id').val();
                        if (work_order_id) {
                            $.ajax({
                                url: 'get_work_order_details.php',
                                type: 'POST',
                                data: { work_order_id: work_order_id, challan_id: <?php echo $challan_id; ?>, challan_for_id: <?php echo (int)$challan_data['challan_for_id']; ?> },
                                dataType: 'json',
                                success: function(data) {
                                    row.find('.window_no').html('<option value=""></option>');
                                    $.each(data, function(index, detail) {
                                        if (detail.is_active !== undefined && !parseInt(detail.is_active)) {
                                            return;
                                        }
                                        var pendingQty = detail.pending_qty !== undefined && detail.pending_qty !== null ? detail.pending_qty : 0;
                                        var displayPendingQty = detail.display_pending_qty !== undefined && detail.display_pending_qty !== null ? detail.display_pending_qty : pendingQty;
                                        row.find('.window_no').append(
                                            '<option value="' + detail.window_no + '" ' +
                                            'data-work-order-detail-id="' + (detail.work_order_detail_id || '') + '" ' +
                                            'data-width="' + (detail.width || 0) + '" ' +
                                            'data-height="' + (detail.height || 0) + '" ' +
                                            'data-location="' + (detail.location || '') + '" ' +
                                            'data-description="' + (detail.description || '') + '" ' +
                                            'data-order_qty="' + (detail.order_qty || 0) + '" ' +
                                            'data-pending_qty="' + pendingQty + '" ' +
                                            'data-display_pending_qty="' + displayPendingQty + '">' +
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

                    // Update row numbers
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

                    // Update totals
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

                    // Initial pass so windows already selected on page load (existing
                    // challan rows) are hidden from each other's dropdowns immediately.
                    refreshWindowOptionVisibility();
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