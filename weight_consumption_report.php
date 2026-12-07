<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

$alert_message = '';
$alert_type = '';
if (isset($_SESSION['alert_message'])) {
    $alert_message = htmlspecialchars($_SESSION['alert_message']);
    $alert_type    = $_SESSION['alert_type'];
    unset($_SESSION['alert_message'], $_SESSION['alert_type']);
}

$from_date     = isset($_GET['from_date'])     ? $_GET['from_date']           : '';
$to_date       = isset($_GET['to_date'])       ? $_GET['to_date']             : '';
require_once "./config/date_range.php"; [$from_date, $to_date] = report_date_range($from_date, $to_date);  // valid dates only, reversed range swapped
$client_id     = isset($_GET['client_id'])     ? (int)$_GET['client_id']     : 0;
$site_id       = isset($_GET['site_id'])       ? (int)$_GET['site_id']       : 0;
$work_order_id = isset($_GET['work_order_id']) ? (int)$_GET['work_order_id'] : 0;

// Challan No sort, toggled by the arrow in the CHALLAN NO header (default ascending).
// Print and Excel get the same sort_dir through the page URL.
$sort_dir = (isset($_GET['sort_dir']) && strtolower($_GET['sort_dir']) === 'desc') ? 'DESC' : 'ASC';

function weight_report_sort_link($current_sort_dir) {
    $params = $_GET;
    $params['sort_dir'] = ($current_sort_dir === 'ASC') ? 'desc' : 'asc';
    return 'weight_consumption_report.php?' . http_build_query($params);
}

// Which columns are hidden because a filter is selected for them
$hide_client = $client_id > 0;
$hide_site   = $site_id > 0;
$hide_wo     = $work_order_id > 0;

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

// Fetch all dropdown data BEFORE running the main query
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
} else {
    $stmt_si = $conn->prepare("SELECT site_id, site_name FROM site_master ORDER BY site_name");
    $stmt_si->execute();
    $sites_list = $stmt_si->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt_si->close();
}

$wo_list = [];
if ($client_id && $site_id) {
    $stmt_wo = $conn->prepare("SELECT work_order_id, work_order_no FROM work_orders WHERE client_id = ? AND site_id = ? ORDER BY work_order_no");
    $stmt_wo->bind_param("ii", $client_id, $site_id); $stmt_wo->execute();
} elseif ($client_id) {
    $stmt_wo = $conn->prepare("SELECT work_order_id, work_order_no FROM work_orders WHERE client_id = ? ORDER BY work_order_no");
    $stmt_wo->bind_param("i", $client_id); $stmt_wo->execute();
} elseif ($site_id) {
    $stmt_wo = $conn->prepare("SELECT work_order_id, work_order_no FROM work_orders WHERE site_id = ? ORDER BY work_order_no");
    $stmt_wo->bind_param("i", $site_id); $stmt_wo->execute();
} else {
    $stmt_wo = $conn->prepare("SELECT work_order_id, work_order_no FROM work_orders ORDER BY work_order_no");
    $stmt_wo->execute();
}
$wo_list = $stmt_wo->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt_wo->close();
$searched = isset($_GET['search_submitted']);
// Main query — always runs, filtered only by what is set
$sql_where = "WHERE cfm.challan_related_to = 'MATERIALS' AND c.challan_for_id NOT IN (4,6)";
$params    = [];
$types     = "";

if ($client_id) {
    $sql_where .= " AND c.client_id = ?";
    $params[]   = $client_id;
    $types     .= "i";
}
if ($site_id) {
    $sql_where .= " AND c.site_id = ?";
    $params[]   = $site_id;
    $types     .= "i";
}
if ($work_order_id) {
    $sql_where .= " AND c.work_order_id = ?";
    $params[]   = $work_order_id;
    $types     .= "i";
}
if (!empty($from_date)) {
    $sql_where .= " AND c.challan_date >= ?";
    $params[]   = $from_date;
    $types     .= "s";
}
if (!empty($to_date)) {
    $sql_where .= " AND c.challan_date <= ?";
    $params[]   = $to_date;
    $types     .= "s";
}

$sql = "SELECT
            c.challan_id,
            c.work_order_id,
            c.challan_for_id,
            cfm.short_form,
            cm.name            AS client_name,
            sm.site_name,
            wo.work_order_no,
            wo.work_order_date,
            c.challan_no,
            c.challan_date,
            SUM(cd.frame)                    AS fr_weight,
            SUM(cd.shutter)                  AS sh_weight,
            SUM(cd.frame_shutter)            AS frsh_weight,
            SUM(cd.total_frame_shutter_qty)  AS total_weight
        FROM challans c
        JOIN challan_details cd     ON c.challan_id = cd.challan_id
        JOIN work_order_details wod ON cd.work_order_detail_id = wod.work_order_detail_id
        JOIN challan_for_master cfm ON c.challan_for_id = cfm.challan_for_id
        JOIN client_master cm      ON c.client_id = cm.client_id
        JOIN site_master sm        ON c.site_id = sm.site_id
        JOIN work_orders wo        ON c.work_order_id = wo.work_order_id
        $sql_where
        GROUP BY c.challan_id, c.work_order_id, c.challan_for_id, cfm.short_form, cm.name, sm.site_name, wo.work_order_no, wo.work_order_date, c.challan_no, c.challan_date
        ORDER BY SUBSTRING_INDEX(c.challan_no, '/', 2) $sort_dir,
                 CAST(SUBSTRING_INDEX(c.challan_no, '/', -1) AS UNSIGNED) $sort_dir,
                 c.challan_id $sort_dir";

if ($searched) {
    if (!empty($params)) {
        $stmt = $conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    } else {
        $result = $conn->query($sql);
        $rows   = $result->fetch_all(MYSQLI_ASSOC);
    }
}

// Build heading cards from active filters, each labeled ("Client: xyz", "Site: xxx", ...)
// so the active filter set reads clearly instead of a bare run of dash-joined values.
// Icon is a bootstrap-icons class used on the small summary card. 4th element (optional)
// is a URL that makes the whole card a link, e.g. Work Order -> that work order's page.
$heading_chips = [];
if ($client_name)   $heading_chips[] = ['Client', $client_name, 'bi-person-badge', null];
if ($site_name)     $heading_chips[] = ['Site', $site_name, 'bi-geo-alt', null];
if ($work_order_no) {
    $wo_value = $work_order_no;
    if ($work_order_date) {
        $wo_value .= ' (' . date('d-m-Y', strtotime($work_order_date)) . ')';
    }
    $wo_link = $work_order_id ? 'work_order_details.php?id=' . (int)$work_order_id : null;
    $heading_chips[] = ['Work Order', $wo_value, 'bi-file-earmark-text', $wo_link];
}
$period_text = report_period_text($from_date, $to_date);
if ($period_text !== '') {
    $heading_chips[] = ['Period', $period_text, 'bi-calendar-range', null];
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>Weight Consumption Report</title>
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
        .filter-table .input-cell { width: auto; }
        .filter-table .date-cell  { width: 220px; white-space: nowrap; }
        .filter-table .form-control,
        .filter-table .form-select { padding: 5px 9px; font-size: 15px; height: auto; }
        .date-range-wrap { display: flex; align-items: center; gap: 4px; }
        .date-range-wrap input { flex: 1; min-width: 0; }

        /* ── Data table ── */
        #reportTable {
            width: 100%;
            border-collapse: collapse;
            table-layout: auto;
        }
        #reportTable th {
            border: 1px solid #aaa !important;
            text-align: center !important;
            font-size: 13px !important;
            color: #000 !important;
            padding: 3px 4px !important;
        }
        tr{
            color: #000 !important;
        }
        #reportTable thead tr:nth-child(1) > th { position: sticky; top: 0; z-index: 3; }
        #reportTable thead tr:nth-child(2) > th { position: sticky; top: 24px; z-index: 2; }

        /* Group header colours — light */
        #reportTable thead th.grp-scope   { background-color: #e8edf5 !important; }
        #reportTable thead th.grp-challan { background-color: #d0e4f7 !important; }
        #reportTable thead th.grp-window  { background-color: #d4edda !important; }
        #reportTable thead th.grp-area    { background-color: #c8ece8 !important; }
        #reportTable thead th.grp-weight  { background-color: #fde5cc !important; }

        /* Sub header */
        #reportTable thead tr:nth-child(2) th.sub-scope   { background-color: #d5dced !important; }
        #reportTable thead tr:nth-child(2) th.sub-challan { background-color: #b8d4ed !important; }
        #reportTable thead tr:nth-child(2) th.sub-window  { background-color: #b8dfc4 !important; }
        #reportTable thead tr:nth-child(2) th.sub-area    { background-color: #a8dcd6 !important; }
        #reportTable thead tr:nth-child(2) th.sub-weight  { background-color: #f9cda8 !important; text-align: right !important; }
        #reportTable thead th .sort-link { color: inherit; white-space: nowrap; }
        #reportTable thead th .sort-link i { font-size: 11px; margin-left: 3px; }

        #reportTable td {
            border: 1px solid #ccc !important;
            font-size: 13px !important;
            vertical-align: middle;
            padding: 3px 4px !important;
            text-align: center !important;
            white-space: nowrap;
        }
        #reportTable tbody td.desc-cell { text-align: left !important; white-space: normal; }
        #reportTable td.bg-weight,
        #reportTable td.bg-total-wt { text-align: right !important; padding-right: 8px !important; }

        /* Body colours per section — will be applied via JS based on visible cols */
        .bg-scope   { background-color: #f0f3f9 !important; }
        .bg-challan { background-color: #eaf3fc !important; }
        .bg-window  { background-color: #edf7f0 !important; }
        .bg-area    { background-color: #e4f5f3 !important; }
        .bg-weight  { background-color: #fef3e8 !important; }

        /* Footer */
        #reportTable tfoot td {
            font-weight: bold !important;
            text-align: center !important;
            border: 1px solid #aaa !important;
            font-size: 13px !important;
            padding: 3px 4px !important;
        }
        #reportTable tfoot td.bg-total-label { background-color: #eaf3fc !important; text-align: right !important; }
        .bg-total-area  { background-color: #e4f5f3 !important; }
        .bg-total-wt    { background-color: #fef3e8 !important; }

        #reportTable tbody tr:nth-child(even) td { filter: brightness(0.97); }
        #reportTable tbody tr:hover td           { filter: brightness(0.92) !important; }

        .table-container {
            height: 420px !important;
            overflow-y: auto !important;
            overflow-x: auto !important;
            scrollbar-width: thin !important;
            background-color: white !important;
            box-shadow: 0 0 15px rgba(0,0,0,0.15) !important;
        }

        .card-body   { padding: 5px !important; }
        .app-content { padding: 5px !important; }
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
        .report-link {
            color: #1f6feb;
            text-decoration: none;
            font-weight: 600;
        }
        .report-link:hover {
            text-decoration: underline;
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
                                                    <td class="label-cell">Client</td>
                                                    <td class="input-cell">
                                                        <select class="form-select" id="client_id" name="client_id">
                                                            <option value="">All Clients</option>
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
                                                    <td class="label-cell">Site</td>
                                                    <td class="input-cell">
                                                        <select class="form-select" id="site_id" name="site_id">
                                                            <option value="">All Sites</option>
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
                                                    <td class="label-cell">Work Order</td>
                                                    <td class="input-cell">
                                                        <select class="form-select" id="work_order_id" name="work_order_id">
                                                            <option value="">All Work Orders</option>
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
                                            <?php if (!empty($rows)): ?>
                                                <button type="button" id="printReportBtn" class="btn btn-sm btn-primary">
                                                    <i class="bi bi-printer"></i> Print
                                                </button>
                                                <button type="button" id="exportExcelBtn" class="btn btn-sm btn-outline-success">
                                                    <i class="bi bi-file-earmark-excel"></i> Export to Excel
                                                </button>
                                            <?php endif; ?>
                                            <input type="hidden" name="search_submitted" value="1">
                                            <input type="hidden" name="sort_dir" value="<?php echo strtolower($sort_dir); ?>">
                                            <button type="submit" class="btn btn-sm btn-success">
                                                <i class="bi bi-search"></i> Search
                                            </button>
                                        </div>
                                    </form>

                                    <?php if ($searched && empty($rows)): ?>
                                        <div class="alert alert-warning">No records found for the selected filters.</div>
                                    <?php elseif ($searched): ?>
                                        <?php
                                        $t = ['fr_weight'=>0,'sh_weight'=>0,'frsh_weight'=>0,'total_weight'=>0];
                                        foreach ($rows as $row) {
                                            $cfid  = (int)($row['challan_for_id'] ?? 0);
                                            $totw  = (float)($row['total_weight'] ?? 0);
                                            $frshw = (float)($row['frsh_weight'] ?? 0);
                                            if ($cfid == 1) {
                                                // FR challan: total_weight is the actual delivered FR weight
                                                $t['fr_weight']    += $totw;
                                                $t['total_weight'] += $totw;
                                            } elseif ($cfid == 2) {
                                                // SH challan: total_weight is the actual delivered SH weight
                                                $t['sh_weight']    += $totw;
                                                $t['total_weight'] += $totw;
                                            } elseif ($cfid == 3) {
                                                // FR/SH challan: total_weight is the actual delivered weight
                                                $t['frsh_weight']  += $totw;
                                                $t['total_weight'] += $totw;
                                            } else {
                                                $t['fr_weight']    += (float)($row['fr_weight'] ?? 0);
                                                $t['sh_weight']    += (float)($row['sh_weight'] ?? 0);
                                                $t['frsh_weight']  += $frshw;
                                                $t['total_weight'] += $totw;
                                            }
                                        }
                                        // Count visible scope columns
                                        $scope_cols = 0;
                                        if (!$hide_client) $scope_cols++;
                                        if (!$hide_site)   $scope_cols++;
                                        if (!$hide_wo)     $scope_cols++;
                                        // Total cols before weight: scope + 2 challan (no, date) + challan for
                                        $before_weight = $scope_cols + 2 + 1;
                                        ?>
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
                                            <table id="reportTable">
                                                <thead>
                                                <tr>
                                                    <?php if ($scope_cols > 0): ?>
                                                        <th colspan="<?php echo $scope_cols; ?>" class="grp-scope">CLIENT DETAILS</th>
                                                    <?php endif; ?>
                                                    <th colspan="3" class="grp-challan">CHALLAN DETAILS</th>
                                                    <th colspan="4" class="grp-weight">WEIGHT (KG)</th>
                                                </tr>
                                                <tr>
                                                    <?php if (!$hide_client): ?><th class="sub-scope">CLIENT</th><?php endif; ?>
                                                    <?php if (!$hide_site):   ?><th class="sub-scope">SITE</th><?php endif; ?>
                                                    <?php if (!$hide_wo):     ?><th class="sub-scope">W.O. NO</th><?php endif; ?>
                                                    <th class="sub-challan">
                                                        <a href="<?php echo htmlspecialchars(weight_report_sort_link($sort_dir)); ?>" class="text-decoration-none sort-link" title="Sort by Challan No">
                                                            CHALLAN NO
                                                            <i class="fa-solid <?php echo $sort_dir === 'ASC' ? 'fa-arrow-up' : 'fa-arrow-down'; ?>"></i>
                                                        </a>
                                                    </th>
                                                    <th class="sub-challan">DATE</th>
                                                    <th class="sub-challan">CHALLAN FOR</th>
                                                    <th class="sub-weight">FR</th>
                                                    <th class="sub-weight">SH</th>
                                                    <th class="sub-weight">FR+SH</th>
                                                    <th class="sub-weight">TOTAL</th>
                                                </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach ($rows as $row): ?>
                                                        <?php
                                                        $cfid_r  = (int)($row['challan_for_id'] ?? 0);
                                                        $frsh_r  = (float)($row['frsh_weight'] ?? 0);
                                                        $tot_r   = (float)($row['total_weight'] ?? 0);
                                                        if ($cfid_r == 1) {
                                                            // FR challan: FR column = total delivered weight; SH and FR+SH = 0
                                                            $fr_r_disp   = $tot_r;
                                                            $sh_r_disp   = 0;
                                                            $frsh_r_disp = 0;
                                                            $tot_r_disp  = $tot_r;
                                                        } elseif ($cfid_r == 2) {
                                                            // SH challan: SH column = total delivered weight; FR and FR+SH = 0
                                                            $fr_r_disp   = 0;
                                                            $sh_r_disp   = $tot_r;
                                                            $frsh_r_disp = 0;
                                                            $tot_r_disp  = $tot_r;
                                                        } elseif ($cfid_r == 3) {
                                                            // FR/SH challan: both FR+SH and TOTAL columns show total_weight
                                                            $fr_r_disp   = 0;
                                                            $sh_r_disp   = 0;
                                                            $frsh_r_disp = $tot_r;
                                                            $tot_r_disp  = $tot_r;
                                                        } else {
                                                            $fr_r_disp   = (float)($row['fr_weight'] ?? 0);
                                                            $sh_r_disp   = (float)($row['sh_weight'] ?? 0);
                                                            $frsh_r_disp = $frsh_r;
                                                            $tot_r_disp  = $tot_r;
                                                        }
                                                        ?>
                                                        <tr>
                                                            <?php if (!$hide_client): ?><td class="bg-scope"><?php echo htmlspecialchars($row['client_name']); ?></td><?php endif; ?>
                                                            <?php if (!$hide_site):   ?><td class="bg-scope"><?php echo htmlspecialchars($row['site_name']); ?></td><?php endif; ?>
                                                            <?php if (!$hide_wo):     ?><td class="bg-scope"><a class="report-link" href="work_order_details.php?id=<?php echo (int)$row['work_order_id']; ?>" target="_blank" rel="noopener"><?php echo htmlspecialchars($row['work_order_no']); ?></a></td><?php endif; ?>
                                                            <td class="bg-challan"><a class="report-link" href="challan_details_materials.php?id=<?php echo (int)$row['challan_id']; ?>" target="_blank" rel="noopener"><?php echo htmlspecialchars($row['challan_no']); ?></a></td>
                                                            <td class="bg-challan"><?php echo date('d-m-Y', strtotime($row['challan_date'])); ?></td>
                                                            <td class="bg-challan"><?php echo htmlspecialchars($row['short_form'] ?? ''); ?></td>
                                                            <td class="bg-weight"><?php echo number_format((float)$fr_r_disp, 3, '.', ''); ?></td>
                                                            <td class="bg-weight"><?php echo number_format((float)$sh_r_disp, 3, '.', ''); ?></td>
                                                            <td class="bg-weight"><?php echo number_format((float)$frsh_r_disp, 3, '.', ''); ?></td>
                                                            <td class="bg-weight"><?php echo number_format((float)$tot_r_disp, 3, '.', ''); ?></td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                                <tfoot>
                                                    <tr>
                                                        <td colspan="<?php echo $before_weight; ?>" class="bg-total-label text-right">TOTAL</td>
                                                        <td class="bg-total-wt"><?php echo number_format($t['fr_weight'], 3, '.', ''); ?></td>
                                                        <td class="bg-total-wt"><?php echo number_format($t['sh_weight'], 3, '.', ''); ?></td>
                                                        <td class="bg-total-wt"><?php echo number_format($t['frsh_weight'], 3, '.', ''); ?></td>
                                                        <td class="bg-total-wt"><?php echo number_format($t['total_weight'], 3, '.', ''); ?></td>
                                                    </tr>
                                                </tfoot>
                                            </table>
                                        </div>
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
                    $('#site_id').html('<option value="">All Sites</option>');
                    $('#work_order_id').html('<option value="">All Work Orders</option>');
                    if (!client_id) {
                        // Load all sites if no client
                        $.ajax({ url: 'get_sites.php', type: 'POST', data: { client_id: '' }, dataType: 'json',
                            success: function(data) {
                                $.each(data, function(i, s) {
                                    $('#site_id').append('<option value="' + s.site_id + '">' + s.site_name + '</option>');
                                });
                            }
                        });
                        $.ajax({ url: 'get_work_orders.php', type: 'POST', data: { client_id: '' }, dataType: 'json',
                            success: function(data) {
                                $.each(data, function(i, wo) {
                                    $('#work_order_id').append('<option value="' + wo.work_order_id + '">' + wo.work_order_no + '</option>');
                                });
                            }
                        });
                        return;
                    }
                    $.ajax({ url: 'get_sites.php', type: 'POST', data: { client_id: client_id }, dataType: 'json',
                        success: function(data) {
                            $.each(data, function(i, s) {
                                $('#site_id').append('<option value="' + s.site_id + '">' + s.site_name + '</option>');
                            });
                        }
                    });
                    $.ajax({ url: 'get_work_orders.php', type: 'POST', data: { client_id: client_id }, dataType: 'json',
                        success: function(data) {
                            $.each(data, function(i, wo) {
                                $('#work_order_id').append('<option value="' + wo.work_order_id + '">' + wo.work_order_no + '</option>');
                            });
                        }
                    });
                });

                $('#site_id').change(function() {
                    var site_id = $(this).val(), client_id = $('#client_id').val();
                    $('#work_order_id').html('<option value="">All Work Orders</option>');
                    $.ajax({ url: 'get_work_orders.php', type: 'POST', data: { site_id: site_id, client_id: client_id }, dataType: 'json',
                        success: function(data) {
                            $.each(data, function(i, wo) {
                                $('#work_order_id').append('<option value="' + wo.work_order_id + '">' + wo.work_order_no + '</option>');
                            });
                        }
                    });
                });

                $('#printReportBtn').on('click', function() {
                    window.open('weight_consumption_report_print.php' + window.location.search, '_blank');
                });
                $('#exportExcelBtn').on('click', function() {
                    window.open('weight_consumption_report_excel.php' + window.location.search, '_blank');
                });
            });
        </script>
    </div>
</body>
</html>
