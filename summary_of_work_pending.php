<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";
include "./config/challan_functions.php";

$alert_message = '';
$alert_type = '';
if (isset($_SESSION['alert_message'])) {
    $alert_message = htmlspecialchars($_SESSION['alert_message']);
    $alert_type = $_SESSION['alert_type'];
    unset($_SESSION['alert_message'], $_SESSION['alert_type']);
}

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
    $sql = "SELECT
                wod.window_no, wod.width, wod.height, wod.description,
                wod.quantity               AS order_qty,
                wod.frame_dispatched       AS frame_del,
                wod.frame_pending          AS frame_pen,
                wod.shutter_dispatched     AS shutter_del,
                wod.shutter_pending        AS shutter_pen,
                wod.glass_dispatched       AS glass_del,
                wod.glass_pending          AS glass_pen,
                wod.erection_dispatched    AS erection_done,
                wod.erection_pending       AS erection_pen,
                wod.glassfixing_dispatched AS glazing_done,
                wod.glassfixing_pending    AS glazing_pen,
                wod.completion_dispatched  AS completion_done,
                wod.completion_pending     AS completion_pen
            FROM work_order_details wod
            WHERE wod.work_order_id = ? AND wod.is_active = 1 AND wod.row_type = 'ITEM'
            ORDER BY wod.work_order_detail_id ASC";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $work_order_id);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    // completion_done / completion_pen come straight from wod.completion_dispatched /
    // wod.completion_pending above - i.e. from actual Site Work / Completion challans
    // (challan_for_id = 33), not derived from erection/glazing.
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>Summary of Work Pending</title>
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
        .filter-table .form-control,
        .filter-table .form-select {
            padding: 5px 9px;
            font-size: 15px;
            height: auto;
        }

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
           cells below and summary_of_work_done.php / summary_of_work_pending_print.php,
           instead of a distinct hue per column. Kept light/soft so header text stays legible. */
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

        /* Body cell coloring matches summary_of_work_done.php / summary_of_work_pending_print.php's
           group bands: gray = identity columns, blue = order qty, red = delivered materials
           (frame/shutter/glass), green = work done/pending (erection/glazing/completion). */
        #summaryTable tbody td:nth-child(1),
        #summaryTable tbody td:nth-child(2),
        #summaryTable tbody td:nth-child(3),
        #summaryTable tbody td:nth-child(4),
        #summaryTable tbody td:nth-child(5),
        #summaryTable tbody td:nth-child(6)  { background-color: #f2f2f2 !important; }
        #summaryTable tbody td:nth-child(7)  { background-color: #e7f0ff !important; }
        #summaryTable tbody td:nth-child(8),
        #summaryTable tbody td:nth-child(9)  { background-color: #fcebec !important; }
        #summaryTable tbody td:nth-child(10),
        #summaryTable tbody td:nth-child(11) { background-color: #fcebec !important; }
        #summaryTable tbody td:nth-child(12),
        #summaryTable tbody td:nth-child(13) { background-color: #fcebec !important; }
        #summaryTable tbody td:nth-child(14),
        #summaryTable tbody td:nth-child(15) { background-color: #e6f4ec !important; }
        #summaryTable tbody td:nth-child(16),
        #summaryTable tbody td:nth-child(17) { background-color: #e6f4ec !important; }
        #summaryTable tbody td:nth-child(18),
        #summaryTable tbody td:nth-child(19) { background-color: #e6f4ec !important; }

        #summaryTable tfoot td {
            font-weight: bold !important;
            text-align: center !important;
            border: 1px solid #555 !important;
            font-size: 13px !important;
            padding: 3px 2px !important;
        }
        #summaryTable tfoot td:nth-child(1)  { background-color: #f2f2f2 !important; text-align: right !important; }
        #summaryTable tfoot td:nth-child(2)  { background-color: #e7f0ff !important; }
        #summaryTable tfoot td:nth-child(3),
        #summaryTable tfoot td:nth-child(4)  { background-color: #fcebec !important; }
        #summaryTable tfoot td:nth-child(5),
        #summaryTable tfoot td:nth-child(6)  { background-color: #fcebec !important; }
        #summaryTable tfoot td:nth-child(7),
        #summaryTable tfoot td:nth-child(8)  { background-color: #fcebec !important; }
        #summaryTable tfoot td:nth-child(9),
        #summaryTable tfoot td:nth-child(10) { background-color: #e6f4ec !important; }
        #summaryTable tfoot td:nth-child(11),
        #summaryTable tfoot td:nth-child(12) { background-color: #e6f4ec !important; }
        #summaryTable tfoot td:nth-child(13),
        #summaryTable tfoot td:nth-child(14) { background-color: #e6f4ec !important; }

        #summaryTable tbody tr:nth-child(even) td { filter: brightness(0.95); }
        #summaryTable tbody tr:hover td           { filter: brightness(0.88) !important; }

        .table-container {
            height: 420px !important;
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
                                                    <td class="label-cell" style="width:1%;">Client <span class="text-danger">*</span></td>
                                                    <td class="input-cell" style="width:50%;">
                                                        <select class="form-select" id="client_id" name="client_id" required>
                                                            <option value="">Select Client</option>
                                                            <?php foreach ($clients_list as $row):
                                                                $sel = $client_id == $row['client_id'] ? 'selected' : ''; ?>
                                                                <option value="<?php echo $row['client_id']; ?>" <?php echo $sel; ?>><?php echo htmlspecialchars($row['name']); ?></option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </td>
                                                    <td class="label-cell" rowspan="3" style="width:1%;"></td>
                                                    <td class="input-cell" rowspan="3" style="width:50%;"></td>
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
                                                </tr>
                                            </tbody>
                                        </table>
                                        <div class="text-end d-flex justify-content-end gap-2">
                                            <?php if ($client_id && $site_id && $work_order_id): ?>
                                                <button type="button" id="printPendingBtn" class="btn btn-sm btn-primary">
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
                                        <?php if (empty($rows)): ?>
                                            <div class="alert alert-warning">No records found.</div>
                                        <?php else: ?>
                                            <?php
                                            $t = [
                                                'order_qty'=>0,
                                                'frame_del'=>0,'frame_pen'=>0,
                                                'shutter_del'=>0,'shutter_pen'=>0,
                                                'glass_del'=>0,'glass_pen'=>0,
                                                'erection_done'=>0,'erection_pen'=>0,
                                                'glazing_done'=>0,'glazing_pen'=>0,
                                                'completion_done'=>0,'completion_pen'=>0,
                                            ];
                                            foreach ($rows as $row) {
                                                foreach ($t as $k => &$v) $v += (float)($row[$k] ?? 0); unset($v);
                                            }
                                            ?>
                                            <div class="table-container">
                                                <table id="summaryTable">
                                                    <colgroup>
                                                        <col style="width:3%">
                                                        <col style="width:7%">
                                                        <col style="width:4%">
                                                        <col style="width:2%">
                                                        <col style="width:4%">
                                                        <col style="width:18%">
                                                        <col style="width:5%">
                                                        <col style="width:4.1%"><col style="width:4.1%">
                                                        <col style="width:4.1%"><col style="width:4.1%">
                                                        <col style="width:4.1%"><col style="width:4.1%">
                                                        <col style="width:4.1%"><col style="width:4.1%">
                                                        <col style="width:4.1%"><col style="width:4.1%">
                                                        <col style="width:4.1%"><col style="width:4.1%">
                                                    </colgroup>
                                                    <thead>
                                                        <tr>
                                                            <th colspan="6" class="grp-info"></th>
                                                            <th colspan="1" class="grp-order">ORDER</th>
                                                            <th colspan="2" class="grp-frame">FRAME</th>
                                                            <th colspan="2" class="grp-shutter">SHUTTER</th>
                                                            <th colspan="2" class="grp-glass">GLASS</th>
                                                            <th colspan="2" class="grp-erect">ERECTION</th>
                                                            <th colspan="2" class="grp-glaze">GLAZING</th>
                                                            <th colspan="2" class="grp-comp">COMPLETION</th>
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
                                                            <th class="sub-frame">PENDING</th>
                                                            <th class="sub-shutter">DLVD.</th>
                                                            <th class="sub-shutter">PENDING</th>
                                                            <th class="sub-glass">DLVD.</th>
                                                            <th class="sub-glass">PENDING</th>
                                                            <th class="sub-erect">DONE</th>
                                                            <th class="sub-erect">PENDING</th>
                                                            <th class="sub-glaze">DONE</th>
                                                            <th class="sub-glaze">PENDING</th>
                                                            <th class="sub-comp">DONE</th>
                                                            <th class="sub-comp">PENDING</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <?php $no = 1; foreach ($rows as $row): ?>
                                                            <tr>
                                                                <td><?php echo $no++; ?></td>
                                                                <td><?php echo htmlspecialchars($row['window_no']); ?></td>
                                                                <td><?php echo (int)$row['width']; ?></td>
                                                                <td>X</td>
                                                                <td><?php echo (int)$row['height']; ?></td>
                                                                <td><?php echo htmlspecialchars($row['description']); ?></td>
                                                                <td><?php echo number_format((float)$row['order_qty'], 2, '.', ''); ?></td>
                                                                <td><?php echo number_format((float)$row['frame_del'], 2, '.', ''); ?></td>
                                                                <td><?php echo number_format((float)$row['frame_pen'], 2, '.', ''); ?></td>
                                                                <td><?php echo number_format((float)$row['shutter_del'], 2, '.', ''); ?></td>
                                                                <td><?php echo number_format((float)$row['shutter_pen'], 2, '.', ''); ?></td>
                                                                <td><?php echo number_format((float)$row['glass_del'], 2, '.', ''); ?></td>
                                                                <td><?php echo number_format((float)$row['glass_pen'], 2, '.', ''); ?></td>
                                                                <td><?php echo number_format((float)$row['erection_done'], 2, '.', ''); ?></td>
                                                                <td><?php echo number_format((float)$row['erection_pen'], 2, '.', ''); ?></td>
                                                                <td><?php echo number_format((float)$row['glazing_done'], 2, '.', ''); ?></td>
                                                                <td><?php echo number_format((float)$row['glazing_pen'], 2, '.', ''); ?></td>
                                                                <td><?php echo number_format((float)$row['completion_done'], 2, '.', ''); ?></td>
                                                                <td><?php echo number_format((float)$row['completion_pen'], 2, '.', ''); ?></td>
                                                            </tr>
                                                        <?php endforeach; ?>
                                                    </tbody>
                                                    <tfoot>
                                                        <tr>
                                                            <td colspan="6">TOTAL</td>
                                                            <td><?php echo number_format($t['order_qty'], 2, '.', ''); ?></td>
                                                            <td><?php echo number_format($t['frame_del'], 2, '.', ''); ?></td>
                                                            <td><?php echo number_format($t['frame_pen'], 2, '.', ''); ?></td>
                                                            <td><?php echo number_format($t['shutter_del'], 2, '.', ''); ?></td>
                                                            <td><?php echo number_format($t['shutter_pen'], 2, '.', ''); ?></td>
                                                            <td><?php echo number_format($t['glass_del'], 2, '.', ''); ?></td>
                                                            <td><?php echo number_format($t['glass_pen'], 2, '.', ''); ?></td>
                                                            <td><?php echo number_format($t['erection_done'], 2, '.', ''); ?></td>
                                                            <td><?php echo number_format($t['erection_pen'], 2, '.', ''); ?></td>
                                                            <td><?php echo number_format($t['glazing_done'], 2, '.', ''); ?></td>
                                                            <td><?php echo number_format($t['glazing_pen'], 2, '.', ''); ?></td>
                                                            <td><?php echo number_format($t['completion_done'], 2, '.', ''); ?></td>
                                                            <td><?php echo number_format($t['completion_pen'], 2, '.', ''); ?></td>
                                                        </tr>
                                                    </tfoot>
                                                </table>
                                            </div>
                                        <?php endif; ?>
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

                $('#printPendingBtn').on('click', function() {
                    window.open('summary_of_work_pending_print.php' + window.location.search, '_blank');
                });
                $('#exportExcelBtn').on('click', function() {
                    window.open('summary_of_work_pending_excel.php' + window.location.search, '_blank');
                });
            });
        </script>
    </div>
</body>
</html>