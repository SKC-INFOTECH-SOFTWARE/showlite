<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

$alert_message = '';
$alert_type = '';
if (isset($_SESSION['alert_message'])) {
    $alert_message = htmlspecialchars($_SESSION['alert_message']);
    $alert_type = $_SESSION['alert_type'];
    unset($_SESSION['alert_message'], $_SESSION['alert_type']);
}

$from_date     = isset($_GET['from_date'])     ? $_GET['from_date']           : '';
$to_date       = isset($_GET['to_date'])       ? $_GET['to_date']             : '';
require_once "./config/date_range.php"; [$from_date, $to_date] = report_date_range($from_date, $to_date);  // valid dates only, reversed range swapped
$client_id     = isset($_GET['client_id'])     ? (int)$_GET['client_id']     : 0;
$site_id       = isset($_GET['site_id'])       ? (int)$_GET['site_id']       : 0;
$work_order_id = isset($_GET['work_order_id']) ? (int)$_GET['work_order_id'] : 0;

$client_name = ''; $site_name = ''; $work_order_no = ''; $work_order_date = '';

if ($client_id) {
    $tmp = $conn->prepare("SELECT name FROM client_master WHERE client_id = ?");
    $tmp->bind_param("i", $client_id); $tmp->execute();
    $client_name = $tmp->get_result()->fetch_assoc()['name'] ?? ''; $tmp->close();
}
if ($site_id) {
    $tmp = $conn->prepare("SELECT site_name FROM site_master WHERE site_id = ?");
    $tmp->bind_param("i", $site_id); $tmp->execute();
    $site_name = $tmp->get_result()->fetch_assoc()['site_name'] ?? ''; $tmp->close();
}
if ($work_order_id) {
    $tmp = $conn->prepare("SELECT work_order_no, work_order_date FROM work_orders WHERE work_order_id = ?");
    $tmp->bind_param("i", $work_order_id); $tmp->execute();
    $wo_row = $tmp->get_result()->fetch_assoc();
    $work_order_no   = $wo_row['work_order_no'] ?? '';
    $work_order_date = $wo_row['work_order_date'] ?? '';
    $tmp->close();
}

// Build heading cards, matching the design used on weight_consumption_report.php.
// Icon is a bootstrap-icons class; 4th element (optional) is a URL that makes the
// whole card a link, e.g. Work Order -> that work order's page.
$heading_chips = [];
if ($client_name) $heading_chips[] = ['Client', $client_name, 'bi-person-badge', null];
if ($site_name)   $heading_chips[] = ['Site', $site_name, 'bi-geo-alt', null];
if ($work_order_no) {
    $wo_value = $work_order_no;
    if ($work_order_date) {
        $wo_value .= ' (' . date('d-m-Y', strtotime($work_order_date)) . ')';
    }
    $wo_link = $work_order_id ? 'work_order_details.php?id=' . (int)$work_order_id : null;
    $heading_chips[] = ['Work Order', $wo_value, 'bi-file-earmark-text', $wo_link];
}

// Fetch all dropdown data BEFORE running the main query
// to avoid "Commands out of sync" error on the same connection.
$stmt_cl = $conn->prepare("SELECT client_id, name FROM client_master ORDER BY name");
$stmt_cl->execute();
$clients_list = $stmt_cl->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt_cl->close();

$sites_list = [];
if ($client_id) {
    $stmt_si = $conn->prepare("SELECT site_id, site_name FROM site_master WHERE client_id = ? ORDER BY site_name");
    $stmt_si->bind_param("i", $client_id); $stmt_si->execute();
    $sites_list = $stmt_si->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt_si->close();
}

$wo_list = [];
if ($client_id && $site_id) {
    $stmt_wo = $conn->prepare("SELECT work_order_id, work_order_no FROM work_orders WHERE client_id = ? AND site_id = ? ORDER BY work_order_no");
    $stmt_wo->bind_param("ii", $client_id, $site_id); $stmt_wo->execute();
    $wo_list = $stmt_wo->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt_wo->close();
}

// Main data query — runs after all dropdown queries are closed
$rows = [];
if ($client_id && $site_id && $work_order_id) {
    if (!empty($from_date) || !empty($to_date)) {
        // either date may be given on its own: dispatch is counted from / up to that day
        $date_cond = ''; $date_types = ''; $date_params = [];
        if (!empty($from_date)) { $date_cond .= ' AND c.challan_date >= ?'; $date_types .= 's'; $date_params[] = $from_date; }
        if (!empty($to_date))   { $date_cond .= ' AND c.challan_date <= ?'; $date_types .= 's'; $date_params[] = $to_date; }
        $sql = "SELECT
                    wod.window_no, wod.width, wod.height, wod.description,
                    wod.quantity AS order_qty,
                    COALESCE(SUM(CASE WHEN c.challan_for_id IN (1,3) THEN cd.this_challan ELSE 0 END), 0) AS frame,
                    COALESCE(SUM(CASE WHEN c.challan_for_id IN (2,3) THEN cd.this_challan ELSE 0 END), 0) AS shutter,
                    COALESCE(SUM(CASE WHEN c.challan_for_id IN (4,6) THEN cd.this_challan ELSE 0 END), 0) AS glass,
                    COALESCE(SUM(CASE WHEN c.challan_for_id = 31     THEN cd.this_challan ELSE 0 END), 0) AS erection,
                    COALESCE(SUM(CASE WHEN c.challan_for_id = 32     THEN cd.this_challan ELSE 0 END), 0) AS glazing,
                    COALESCE(SUM(CASE WHEN c.challan_for_id = 33     THEN cd.this_challan ELSE 0 END), 0) AS completion
                FROM work_order_details wod
                LEFT JOIN work_order_details wod_lineage ON wod_lineage.parent_detail_id = wod.parent_detail_id
                LEFT JOIN challan_details cd ON cd.work_order_detail_id = wod_lineage.work_order_detail_id
                LEFT JOIN challans c ON cd.challan_id = c.challan_id {$date_cond}
                WHERE wod.work_order_id = ? AND wod.is_active = 1 AND wod.row_type = 'ITEM'
                GROUP BY wod.work_order_detail_id, wod.window_no, wod.width, wod.height, wod.description, wod.quantity
                ORDER BY wod.work_order_detail_id ASC";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param($date_types . "i", ...array_merge($date_params, [$work_order_id]));
    } else {
        $sql = "SELECT
                    wod.window_no, wod.width, wod.height, wod.description,
                    wod.quantity           AS order_qty,
                    wod.frame_dispatched   AS frame,
                    wod.shutter_dispatched AS shutter,
                    wod.glass_dispatched   AS glass,
                    wod.erection_dispatched    AS erection,
                    wod.glassfixing_dispatched AS glazing,
                    wod.completion_dispatched  AS completion
                FROM work_order_details wod
                WHERE wod.work_order_id = ? AND wod.is_active = 1 AND wod.row_type = 'ITEM'
                ORDER BY wod.work_order_detail_id ASC";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $work_order_id);
    }
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    // Completion comes straight from Site Work / Completion challans (challan_for_id = 33)
    // via the query above (either the direct SUM in the date-filtered branch, or
    // wod.completion_dispatched otherwise) - it is not derived from erection/glazing.
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>Summary of Work Done</title>
    <?php include "./plugins/header_links.php"; ?>
    <style>
        body { margin: 0; }

        .filter-table {
            width: 100%;
            border-collapse: collapse;
            border: 1px solid #dee2e6;
        }
        .filter-table td {
            padding: 4px 8px;
            vertical-align: middle;
            border: 1px solid #dee2e6;
        }
        .filter-table .label-cell {
            width: 1%;
            background-color: #f1f3f5;
            font-weight: 600;
            font-size: 15px;
            white-space: nowrap;
        }
        .filter-table .input-cell {
            width: auto;
        }
        .filter-table .date-cell  { white-space: nowrap; }
        .filter-table .form-control,
        .filter-table .form-select {
            padding: 5px 9px;
            font-size: 15px;
            height: auto;
        }
        .date-range-wrap { display: flex; align-items: center; gap: 4px; }
        .date-range-wrap input { flex: 1; min-width: 0; }

        #summaryTable {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }
        #summaryTable th {
            border: 1px solid #ccc !important;
            text-align: center !important;
            font-size: 13px !important;
            color: #000 !important;
            padding: 3px 2px !important;
        }
        tr{
            color: #000 !important;
        }
        #summaryTable thead tr:nth-child(1) > th { position: sticky; top: 0; z-index: 3; }
        #summaryTable thead tr:nth-child(2) > th { position: sticky; top: 24px; z-index: 2; }

        /* Header group colors follow the same gray/blue/red/green families as the body
           cells below and summary_of_work_done_print.php, instead of a distinct hue per column.
           Kept light/soft so the white header text stays easy on the eye. */
        #summaryTable thead th.grp-info    { background-color: #8a92a0 !important; }
        #summaryTable thead th.grp-order   { background-color: #6ea8fe !important; }
        #summaryTable thead th.grp-frame   { background-color: #e08a8f !important; }
        #summaryTable thead th.grp-shutter { background-color: #e08a8f !important; }
        #summaryTable thead th.grp-glass   { background-color: #e08a8f !important; }
        #summaryTable thead th.grp-erect   { background-color: #7cc4a0 !important; }
        #summaryTable thead th.grp-glaze   { background-color: #7cc4a0 !important; }
        #summaryTable thead th.grp-comp    { background-color: #7cc4a0 !important; }

        #summaryTable thead tr:nth-child(2) th.sub-info    { background-color: #a3a9b4 !important; }
        #summaryTable thead tr:nth-child(2) th.sub-order   { background-color: #9ec5fe !important; }
        #summaryTable thead tr:nth-child(2) th.sub-frame   { background-color: #eaacaf !important; }
        #summaryTable thead tr:nth-child(2) th.sub-shutter { background-color: #eaacaf !important; }
        #summaryTable thead tr:nth-child(2) th.sub-glass   { background-color: #eaacaf !important; }
        #summaryTable thead tr:nth-child(2) th.sub-erect   { background-color: #a3d7bb !important; }
        #summaryTable thead tr:nth-child(2) th.sub-glaze   { background-color: #a3d7bb !important; }
        #summaryTable thead tr:nth-child(2) th.sub-comp    { background-color: #a3d7bb !important; }

        #summaryTable td {
            border: 1px solid #aaa !important;
            font-size: 13px !important;
            vertical-align: middle;
            padding: 3px 2px !important;
            text-align: center !important;
        }
        #summaryTable tbody td:nth-child(6) { text-align: left !important; padding-left: 4px !important; }

        /* Body cell coloring matches summary_of_work_done_print.php's group bands:
           gray = identity columns, blue = order qty, red = delivered materials
           (frame/shutter/glass), green = work done (erection/glazing/completion). */
        #summaryTable tbody td:nth-child(1),
        #summaryTable tbody td:nth-child(2),
        #summaryTable tbody td:nth-child(3),
        #summaryTable tbody td:nth-child(4),
        #summaryTable tbody td:nth-child(5),
        #summaryTable tbody td:nth-child(6)  { background-color: #f2f2f2 !important; }
        #summaryTable tbody td:nth-child(7)  { background-color: #e7f0ff !important; }
        #summaryTable tbody td:nth-child(8)  { background-color: #fcebec !important; }
        #summaryTable tbody td:nth-child(9)  { background-color: #fcebec !important; }
        #summaryTable tbody td:nth-child(10) { background-color: #fcebec !important; }
        #summaryTable tbody td:nth-child(11) { background-color: #e6f4ec !important; }
        #summaryTable tbody td:nth-child(12) { background-color: #e6f4ec !important; }
        #summaryTable tbody td:nth-child(13) { background-color: #e6f4ec !important; }

        #summaryTable tfoot td {
            font-weight: bold !important;
            text-align: center !important;
            border: 1px solid #555 !important;
            font-size: 13px !important;
            padding: 3px 2px !important;
        }
        #summaryTable tfoot td:nth-child(1)  { background-color: #f2f2f2 !important; text-align: right !important; }
        #summaryTable tfoot td:nth-child(2)  { background-color: #e7f0ff !important; }
        #summaryTable tfoot td:nth-child(3)  { background-color: #fcebec !important; }
        #summaryTable tfoot td:nth-child(4)  { background-color: #fcebec !important; }
        #summaryTable tfoot td:nth-child(5)  { background-color: #fcebec !important; }
        #summaryTable tfoot td:nth-child(6)  { background-color: #e6f4ec !important; }
        #summaryTable tfoot td:nth-child(7)  { background-color: #e6f4ec !important; }
        #summaryTable tfoot td:nth-child(8)  { background-color: #e6f4ec !important; }

        #summaryTable tbody tr:nth-child(even) td { filter: brightness(0.95); }
        #summaryTable tbody tr:hover td           { filter: brightness(0.88) !important; }

        .table-container {
            height: 380px !important;
            overflow-y: auto !important;
            overflow-x: hidden !important;
            scrollbar-width: thin !important;
            background-color: white !important;
            box-shadow: 0 0 15px rgba(0,0,0,0.3) !important;
        }

        .card-body   { padding: 5px !important; }
        .app-content { padding: 5px !important; }
        .table-heading { font-size: 13px; font-weight: 600; padding: 4px 2px; color: #333; }
        .filter-summary {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
            gap: 10px;
            padding: 2px 2px 12px;
            margin-top: 16px;
            margin-bottom: 10px;
        }
        .filter-chip {
            display: flex;
            align-items: center;
            gap: 10px;
            background-color: #ffffff;
            border: 1px solid #e3e7ec;
            border-radius: 10px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.06);
            padding: 8px 12px;
            min-width: 0;
            text-decoration: none;
        }
        a.filter-chip-link {
            cursor: pointer;
            transition: border-color .15s ease, box-shadow .15s ease;
        }
        a.filter-chip-link:hover,
        a.filter-chip-link:focus-visible {
            border-color: #1f6feb;
            box-shadow: 0 2px 8px rgba(31,111,235,0.18);
        }
        a.filter-chip-link .filter-chip-value {
            color: #1f6feb;
        }
        a.filter-chip-link:hover .filter-chip-value {
            text-decoration: none;
        }
        .filter-chip .filter-chip-icon {
            width: 30px;
            height: 30px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 13px;
            flex-shrink: 0;
            background-color: #eef4fb;
            color: #2a5f8a;
        }
        .filter-chip .filter-chip-body {
            min-width: 0;
            flex: 1 1 auto;
            overflow: hidden;
        }
        .filter-chip .filter-chip-label {
            font-weight: 700;
            color: #8a93a2;
            text-transform: uppercase;
            font-size: 10px;
            letter-spacing: .04em;
            line-height: 1.2;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .filter-chip .filter-chip-value {
            display: block;
            font-weight: 700;
            color: #1f2d3d;
            font-size: 13px;
            line-height: 1.3;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .alert { position: relative; z-index: 1000; }

        body.wo-full-screen .app-sidebar  { display: none !important; }
        body.wo-full-screen .app-main     { margin-left: 0 !important; }
        body.wo-full-screen .app-header   { margin-left: 0 !important; }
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
                                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                                </div>
                            <?php endif; ?>
                            <div class="card mb-3">
                                <div class="card-body">

                                    <form method="GET" action="" id="reportFilterForm">
                                        <table class="filter-table mb-2">
                                            <tbody>
                                                <tr>
                                                    <td class="label-cell">Client <span class="text-danger">*</span></td>
                                                    <td class="input-cell">
                                                        <select class="form-select" id="client_id" name="client_id" required>
                                                            <option value="">Select Client</option>
                                                            <?php foreach ($clients_list as $row):
                                                                $sel = $client_id == $row['client_id'] ? 'selected' : ''; ?>
                                                                <option value="<?php echo $row['client_id']; ?>" <?php echo $sel; ?>><?php echo htmlspecialchars($row['name']); ?></option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </td>
                                                    <td class="label-cell">Date / Period</td>
                                                    <td class="date-cell">
                                                        <div class="date-range-wrap">
                                                            <input type="date" autocomplete="off" class="form-control" name="from_date" value="<?php echo htmlspecialchars($from_date); ?>">
                                                            <span>–</span>
                                                            <input type="date" autocomplete="off" class="form-control" name="to_date" value="<?php echo htmlspecialchars($to_date); ?>">
                                                        </div>
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td class="label-cell">Site <span class="text-danger">*</span></td>
                                                    <td class="input-cell">
                                                        <select class="form-select" id="site_id" name="site_id" required>
                                                            <option value="">Select Site</option>
                                                            <?php foreach ($sites_list as $row):
                                                                $sel = $site_id == $row['site_id'] ? 'selected' : ''; ?>
                                                                <option value="<?php echo $row['site_id']; ?>" <?php echo $sel; ?>><?php echo htmlspecialchars($row['site_name']); ?></option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </td>
                                                    <td class="label-cell"></td>
                                                    <td class="date-cell"></td>
                                                </tr>
                                                <tr>
                                                    <td class="label-cell">Work Order <span class="text-danger">*</span></td>
                                                    <td class="input-cell">
                                                        <select class="form-select" id="work_order_id" name="work_order_id" required>
                                                            <option value="">Select Work Order</option>
                                                            <?php foreach ($wo_list as $row):
                                                                $sel = $work_order_id == $row['work_order_id'] ? 'selected' : ''; ?>
                                                                <option value="<?php echo $row['work_order_id']; ?>" <?php echo $sel; ?>><?php echo htmlspecialchars($row['work_order_no']); ?></option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </td>
                                                    <td class="label-cell"></td>
                                                    <td class="date-cell"></td>
                                                </tr>
                                            </tbody>
                                        </table>
                                        <div class="text-end d-flex justify-content-end gap-2">
                                            <?php if ($client_id && $site_id && $work_order_id): ?>
                                                <button type="button" id="printReportBtn" class="btn btn-sm btn-primary">
                                                    <i class="bi bi-printer"></i> Print
                                                </button>
                                                <button type="button" id="exportExcelBtn" class="btn btn-sm btn-outline-success">
                                                    <i class="bi bi-file-earmark-excel"></i> Export to Excel
                                                </button>
                                            <?php endif; ?>
                                            <button type="submit" class="btn btn-sm btn-success">
                                                <i class="bi bi-search"></i> Search
                                            </button>
                                        </div>
                                    </form>

                                    <?php if ($client_id && $site_id && $work_order_id): ?>
                                        <?php if ($heading_chips): ?>
                                            <div class="filter-summary">
                                                <?php foreach ($heading_chips as [$label, $value, $icon, $link]): ?>
                                                    <?php $tag = $link ? 'a' : 'span'; ?>
                                                    <<?php echo $tag; ?> class="filter-chip<?php echo $link ? ' filter-chip-link' : ''; ?>"<?php echo $link ? ' href="' . htmlspecialchars($link) . '" target="_blank" rel="noopener" title="Open ' . htmlspecialchars($value) . '"' : ''; ?>>
                                                        <span class="filter-chip-icon"><i class="bi <?php echo htmlspecialchars($icon); ?>"></i></span>
                                                        <span class="filter-chip-body">
                                                            <span class="filter-chip-label"><?php echo htmlspecialchars($label); ?></span>
                                                            <span class="filter-chip-value"<?php echo $link ? '' : ' title="' . htmlspecialchars($value) . '"'; ?>><?php echo htmlspecialchars($value); ?></span>
                                                        </span>
                                                    </<?php echo $tag; ?>>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>
                                        <div class="table-container">
                                            <table id="summaryTable">
                                                <colgroup>
                                                    <col style="width:3%">
                                                    <col style="width:8%">
                                                    <col style="width:5%">
                                                    <col style="width:2%">
                                                    <col style="width:5%">
                                                    <col style="width:27%">
                                                    <col style="width:7%">
                                                    <col style="width:7%">
                                                    <col style="width:7%">
                                                    <col style="width:7%">
                                                    <col style="width:7%">
                                                    <col style="width:7%">
                                                    <col style="width:7%">
                                                </colgroup>
                                                <thead>
                                                    <tr>
                                                        <th colspan="6" class="grp-info"></th>
                                                        <th colspan="1" class="grp-order">ORDER</th>
                                                        <th colspan="1" class="grp-frame">FRAME</th>
                                                        <th colspan="1" class="grp-shutter">SHUTTER</th>
                                                        <th colspan="1" class="grp-glass">GLASS</th>
                                                        <th colspan="1" class="grp-erect">ERECTION</th>
                                                        <th colspan="1" class="grp-glaze">GLAZING</th>
                                                        <th colspan="1" class="grp-comp">COMPLETION</th>
                                                    </tr>
                                                    <tr>
                                                        <th class="sub-info">NO.</th>
                                                        <th class="sub-info">WINDOW NO</th>
                                                        <th class="sub-info">WIDTH<br>(mm)</th>
                                                        <th class="sub-info">X</th>
                                                        <th class="sub-info">HEIGHT<br>(mm)</th>
                                                        <th class="sub-info">DESCRIPTION</th>
                                                        <th class="sub-order">QTY</th>
                                                        <th class="sub-frame">DLVD.</th>
                                                        <th class="sub-shutter">DLVD.</th>
                                                        <th class="sub-glass">DLVD.</th>
                                                        <th class="sub-erect">DONE</th>
                                                        <th class="sub-glaze">DONE</th>
                                                        <th class="sub-comp">DONE</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php
                                                    $no = 1;
                                                    $t  = ['order_qty'=>0,'frame'=>0,'shutter'=>0,'glass'=>0,'erection'=>0,'glazing'=>0,'completion'=>0];
                                                    if (empty($rows)): ?>
                                                        <tr><td colspan="13" class="text-center text-muted py-3">No data found.</td></tr>
                                                    <?php else:
                                                        foreach ($rows as $row):
                                                            foreach ($t as $k => &$v) $v += (float)($row[$k] ?? 0); unset($v);
                                                    ?>
                                                        <tr>
                                                            <td><?php echo $no++; ?></td>
                                                            <td><?php echo htmlspecialchars($row['window_no']); ?></td>
                                                            <td><?php echo (int)$row['width']; ?></td>
                                                            <td>X</td>
                                                            <td><?php echo (int)$row['height']; ?></td>
                                                            <td><?php echo htmlspecialchars($row['description']); ?></td>
                                                            <td><?php echo number_format((float)$row['order_qty'], 2, '.', ''); ?></td>
                                                            <td><?php echo number_format((float)$row['frame'], 2, '.', ''); ?></td>
                                                            <td><?php echo number_format((float)$row['shutter'], 2, '.', ''); ?></td>
                                                            <td><?php echo number_format((float)$row['glass'], 2, '.', ''); ?></td>
                                                            <td><?php echo number_format((float)$row['erection'], 2, '.', ''); ?></td>
                                                            <td><?php echo number_format((float)$row['glazing'], 2, '.', ''); ?></td>
                                                            <td><?php echo number_format((float)$row['completion'], 2, '.', ''); ?></td>
                                                        </tr>
                                                    <?php endforeach; endif; ?>
                                                </tbody>
                                                <tfoot>
                                                    <tr>
                                                        <td colspan="6">TOTAL</td>
                                                        <td><?php echo number_format($t['order_qty'], 2, '.', ''); ?></td>
                                                        <td><?php echo number_format($t['frame'], 2, '.', ''); ?></td>
                                                        <td><?php echo number_format($t['shutter'], 2, '.', ''); ?></td>
                                                        <td><?php echo number_format($t['glass'], 2, '.', ''); ?></td>
                                                        <td><?php echo number_format($t['erection'], 2, '.', ''); ?></td>
                                                        <td><?php echo number_format($t['glazing'], 2, '.', ''); ?></td>
                                                        <td><?php echo number_format($t['completion'], 2, '.', ''); ?></td>
                                                    </tr>
                                                </tfoot>
                                            </table>
                                        </div>
                                    <?php elseif ($_SERVER['REQUEST_METHOD'] === 'GET' && !empty($_GET)): ?>
                                        <div class="alert alert-warning">Please select Client, Site, and Work Order.</div>
                                    <?php endif; ?>

                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
        <?php include "./includes/footer.php"; ?>
        <?php include "./plugins/footer_links.php"; ?>
        <script>
            $(document).ready(function() {

                $('#client_id').change(function() {
                    var client_id = $(this).val();
                    $('#site_id').html('<option value="">Select Site</option>');
                    $('#work_order_id').html('<option value="">Select Work Order</option>');
                    if (!client_id) return;
                    $.ajax({ url: 'get_sites.php', type: 'POST', data: { client_id: client_id }, dataType: 'json',
                        success: function(data) {
                            $.each(data, function(i, s) {
                                $('#site_id').append('<option value="' + s.site_id + '">' + s.site_name + '</option>');
                            });
                        }
                    });
                });

                $('#site_id').change(function() {
                    var site_id = $(this).val(), client_id = $('#client_id').val();
                    $('#work_order_id').html('<option value="">Select Work Order</option>');
                    if (!site_id) return;
                    $.ajax({ url: 'get_work_orders.php', type: 'POST', data: { site_id: site_id, client_id: client_id }, dataType: 'json',
                        success: function(data) {
                            $.each(data, function(i, wo) {
                                $('#work_order_id').append('<option value="' + wo.work_order_id + '">' + wo.work_order_no + '</option>');
                            });
                        }
                    });
                });

                $('#printReportBtn').on('click', function() {
                    window.open('summary_of_work_done_print.php' + window.location.search, '_blank');
                });
                $('#exportExcelBtn').on('click', function() {
                    window.open('summary_of_work_done_excel.php' + window.location.search, '_blank');
                });
            });
        </script>
    </div>
</body>
</html>