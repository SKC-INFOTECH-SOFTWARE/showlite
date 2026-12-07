<?php
error_reporting(0);
ini_set('display_errors', 0);
date_default_timezone_set('Asia/Kolkata');
include "./config/db.php";
include "./config/session.php";

$from_date     = isset($_GET['from_date'])     ? $_GET['from_date']           : '';
$to_date       = isset($_GET['to_date'])       ? $_GET['to_date']             : '';
require_once "./config/date_range.php"; [$from_date, $to_date] = report_date_range($from_date, $to_date);  // valid dates only, reversed range swapped
$client_id     = isset($_GET['client_id'])     ? (int)$_GET['client_id']     : 0;
$site_id       = isset($_GET['site_id'])       ? (int)$_GET['site_id']       : 0;
$work_order_id = isset($_GET['work_order_id']) ? (int)$_GET['work_order_id'] : 0;
// Same Challan No sort as the report screen (sort_dir comes in the URL)
$sort_dir = (isset($_GET['sort_dir']) && strtolower($_GET['sort_dir']) === 'desc') ? 'DESC' : 'ASC';

$hide_client = $client_id > 0;
$hide_site   = $site_id   > 0;
$hide_wo     = $work_order_id > 0;

$company = [];
$cq = $conn->query("SELECT company_name, phone_no, email FROM company_details_master LIMIT 1");
if ($cq && $cq->num_rows) $company = $cq->fetch_assoc();

$client_name = ''; $site_name = ''; $work_order_no = '';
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
    $tmp = $conn->prepare("SELECT work_order_no FROM work_orders WHERE work_order_id = ?");
    $tmp->bind_param("i", $work_order_id); $tmp->execute();
    $work_order_no = $tmp->get_result()->fetch_assoc()['work_order_no'] ?? ''; $tmp->close();
}

// Build heading
$heading_parts = [];
if ($client_name)   $heading_parts[] = $client_name;
if ($site_name)     $heading_parts[] = $site_name;
if ($work_order_no) $heading_parts[] = $work_order_no;
if (report_period_text($from_date, $to_date) !== '') $heading_parts[] = report_period_text($from_date, $to_date);
$heading = implode(' — ', $heading_parts) ?: 'All Data';

// Build query
$sql_where = "WHERE cfm.challan_related_to = 'MATERIALS' AND c.challan_for_id NOT IN (4,6)";
$params    = array();
$types     = "";

if ((int)$client_id > 0) {
    $sql_where .= " AND c.client_id = ?";
    $params[]   = (int)$client_id; $types .= "i";
}
if ((int)$site_id > 0) {
    $sql_where .= " AND c.site_id = ?";
    $params[]   = (int)$site_id; $types .= "i";
}
if ((int)$work_order_id > 0) {
    $sql_where .= " AND c.work_order_id = ?";
    $params[]   = (int)$work_order_id; $types .= "i";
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
            c.challan_no,
            c.challan_date,
            SUM(COALESCE(cd.frame,0))                    AS fr_weight,
            SUM(COALESCE(cd.shutter,0))                  AS sh_weight,
            SUM(COALESCE(cd.frame_shutter,0))            AS frsh_weight,
            SUM(COALESCE(cd.total_frame_shutter_qty,0))  AS total_weight
        FROM challans c
        JOIN challan_details cd     ON c.challan_id = cd.challan_id
        JOIN work_order_details wod ON cd.work_order_detail_id = wod.work_order_detail_id
        JOIN challan_for_master cfm ON c.challan_for_id = cfm.challan_for_id
        JOIN client_master cm       ON c.client_id = cm.client_id
        JOIN site_master sm         ON c.site_id = sm.site_id
        JOIN work_orders wo         ON c.work_order_id = wo.work_order_id
        $sql_where
        GROUP BY c.challan_id, c.work_order_id, c.challan_for_id, cfm.short_form, cm.name, sm.site_name, wo.work_order_no, c.challan_no, c.challan_date
        ORDER BY SUBSTRING_INDEX(c.challan_no, '/', 2) $sort_dir,
                 CAST(SUBSTRING_INDEX(c.challan_no, '/', -1) AS UNSIGNED) $sort_dir,
                 c.challan_id $sort_dir";

$rows = array();
if (!empty($params)) {
    $stmt2 = @$conn->prepare($sql);
    if ($stmt2 && is_object($stmt2)) {
        if (!empty($params)) {
            $bind_names = array($types);
            for ($i=0; $i<count($params); $i++) {
                $bind_names[] = &$params[$i];
            }
            @ call_user_func_array(array($stmt2, 'bind_param'), $bind_names);
        }
        @ $stmt2->execute();
        $res = @$stmt2->get_result();
        if ($res) {
            $rows = $res->fetch_all(MYSQLI_ASSOC);
        }
        @ $stmt2->close();
        unset($stmt2);
    }
} else {
    $result = @$conn->query($sql);
    if ($result) {
        $rows = $result->fetch_all(MYSQLI_ASSOC);
    }
}

// Totals
$t = ['fr_weight'=>0,'sh_weight'=>0,'frsh_weight'=>0,'total_weight'=>0];
if (is_array($rows)) {
    foreach ($rows as $row) {
        $cfid = isset($row['challan_for_id']) ? (int)$row['challan_for_id'] : 0;
        $totw = isset($row['total_weight']) ? (float)$row['total_weight'] : 0;
        if ($cfid == 1) {
            $t['fr_weight']    += $totw;
            $t['total_weight'] += $totw;
        } elseif ($cfid == 2) {
            $t['sh_weight']    += $totw;
            $t['total_weight'] += $totw;
        } elseif ($cfid == 3) {
            $t['frsh_weight']  += $totw;
            $t['total_weight'] += $totw;
        } else {
            $t['fr_weight']    += isset($row['fr_weight'])   ? (float)$row['fr_weight']   : 0;
            $t['sh_weight']    += isset($row['sh_weight'])   ? (float)$row['sh_weight']   : 0;
            $t['frsh_weight']  += isset($row['frsh_weight']) ? (float)$row['frsh_weight'] : 0;
            $t['total_weight'] += $totw;
        }
    }
}

// Dynamic colspan for footer TOTAL label
$scope_cols    = (!$hide_client ? 1 : 0) + (!$hide_site ? 1 : 0) + (!$hide_wo ? 1 : 0);
$before_weight = $scope_cols + 2 + 1; // scope + challan no/date + challan for
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Weight Consumption Report — Print</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 10px;
            color: #000;
            background: #fff;
            padding: 12px 15px;
            line-height: 1.3;
        }

        /* ── Header ── */
        .doc-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            border-bottom: 2px solid #000;
            padding-bottom: 6px;
            margin-bottom: 8px;
        }
        .company-block .company-name {
            font-size: 15px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .company-block .company-sub {
            font-size: 9px;
            color: #444;
            margin-top: 2px;
        }
        .report-block { text-align: right; }
        .report-block .report-title {
            font-size: 13px;
            font-weight: bold;
            text-transform: uppercase;
            color: #333;
        }
        .report-block .report-meta {
            font-size: 9px;
            color: #555;
            margin-top: 3px;
        }

        /* ── Print button ── */
        .print-btn {
            display: inline-block;
            background: #0d6efd;
            color: #fff;
            border: none;
            padding: 4px 12px;
            font-size: 10px;
            font-weight: bold;
            border-radius: 3px;
            cursor: pointer;
            margin-bottom: 4px;
        }

        /* ── Filter context bar ── */
        .filter-bar {
            background: #f5f7fa;
            border: 1px solid #ccc;
            border-left: 4px solid #4a6fa5;
            padding: 5px 10px;
            margin-bottom: 10px;
            font-size: 9.5px;
            display: flex;
            flex-wrap: wrap;
            gap: 16px;
        }
        .filter-bar .filter-item strong { color: #333; }

        /* ── Data table ── */
        .data-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: auto;
        }
        .data-table th, .data-table td {
            border: 1px solid #999;
            padding: 2px 3px;
            font-size: 9px;
            vertical-align: middle;
            text-align: center;
        }

        /* Group header row */
        .data-table thead tr:first-child th {
            font-weight: bold;
            font-size: 9px;
            border-bottom: 1px solid #666;
        }
        /* Sub header row */
        .data-table thead tr:last-child th {
            font-weight: bold;
            font-size: 8.5px;
        }

        /* Group colours — light pastels matching the main page */
        .grp-scope   { background-color: #e8edf5 !important; color: #333; }
        .grp-challan { background-color: #d0e4f7 !important; color: #333; }
        .grp-window  { background-color: #d4edda !important; color: #333; }
        .grp-area    { background-color: #c8ece8 !important; color: #333; }
        .grp-weight  { background-color: #fde5cc !important; color: #333; }

        .sub-scope   { background-color: #d5dced !important; }
        .sub-challan { background-color: #b8d4ed !important; }
        .sub-window  { background-color: #b8dfc4 !important; }
        .sub-area    { background-color: #a8dcd6 !important; }
        .sub-weight  { background-color: #f9cda8 !important; }

        /* Body */
        .bg-scope   { background-color: #f0f3f9 !important; }
        .bg-challan { background-color: #eaf3fc !important; }
        .bg-window  { background-color: #edf7f0 !important; }
        .bg-area    { background-color: #e4f5f3 !important; }
        .bg-weight  { background-color: #fef3e8 !important; }
        .desc-cell  { text-align: left !important; }
        .bg-weight, .bg-total-wt { text-align: right !important; padding-right: 6px !important; }

        .data-table tbody tr:nth-child(even) td { filter: brightness(0.96); }

        /* Footer */
        .data-table tfoot td {
            font-weight: bold;
            border-top: 2px solid #555;
        }
        .bg-total-label { background-color: #e8edf5 !important; text-align: right !important; }
        .bg-total-area  { background-color: #e4f5f3 !important; }
        .bg-total-wt    { background-color: #fef3e8 !important; }

        /* ── No records ── */
        .no-records {
            text-align: center;
            padding: 20px;
            color: #888;
            font-style: italic;
        }

        /* ── Signature row ── */
        .sig-row {
            display: flex;
            justify-content: space-between;
            margin-top: 30px;
            padding-top: 6px;
            border-top: 1px solid #ccc;
            font-size: 9px;
        }
        .sig-box { text-align: center; width: 28%; }
        .sig-box .sig-line {
            border-top: 1px solid #000;
            margin-bottom: 3px;
            margin-top: 18px;
        }

        @media print {
            body { padding: 5px 8px; }
            .print-btn { display: none !important; }
            th, td {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }

        /* Company name / report name / time block: it is the <thead> of this wrapper table, so the browser
           repeats it at the top of every printed page (the report itself sits in the <tbody>). */
        .page-frame { width: 100%; border-collapse: collapse; border: none; }
        .page-frame > thead > tr > td,
        .page-frame > tbody > tr > td { border: none; padding: 0; vertical-align: top; text-align: left; background: none; }
        .page-frame > tbody > tr { page-break-inside: auto; break-inside: auto; }
    </style>
</head>
<body>

<table class="page-frame"><thead><tr><td>
    <!-- Header -->
    <div class="doc-header">
        <div class="company-block">
            <div class="company-name">
                <img src="./dist/assets/img/logo.jpg" alt="Company Logo" style="height: 30px; vertical-align: middle; margin-right: 10px;">
                <?php echo htmlspecialchars($company['company_name'] ?? 'COMPANY NAME'); ?>
            </div>
            <!-- <div class="company-sub">
                <?php if (!empty($company['address'])): ?>
                    <?php echo htmlspecialchars($company['address']); ?><br>
                <?php endif; ?>
                <?php if (!empty($company['phone_no'])): ?>
                    <strong>Ph:</strong> <?php echo htmlspecialchars($company['phone_no']); ?>
                <?php endif; ?>
                <?php if (!empty($company['email'])): ?>
                    &nbsp;|&nbsp; <strong>Email:</strong> <?php echo htmlspecialchars($company['email']); ?>
                <?php endif; ?>
            </div> -->
        </div>
        <div class="report-block">
            <button class="print-btn" onclick="window.print()">&#128438; PRINT</button>
            <div class="report-title">Weight Consumption Report</div>
            <div class="report-meta">
                <?php echo date('d-m-Y h:i:s A'); ?>
            </div>
        </div>
    </div>


</td></tr></thead>
<tbody><tr><td>
    <!-- Filter context bar -->
    <div class="filter-bar">
        <div class="filter-item"><strong>Client:</strong> <?php echo $client_name ?: 'All'; ?></div>
        <div class="filter-item"><strong>Site:</strong> <?php echo $site_name ?: 'All'; ?></div>
        <div class="filter-item"><strong>Work Order:</strong> <?php echo $work_order_no ?: 'All'; ?></div>
        <div class="filter-item">
            <strong>Period:</strong>
            <?php echo report_period_text($from_date, $to_date) ?: 'All'; ?>
        </div>
    </div>

    <?php if (empty($rows)): ?>
        <div class="no-records">No records found for the selected filters.</div>
    <?php else: ?>
        <table class="data-table">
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
                    <th class="sub-challan">CHALLAN NO <?php echo $sort_dir === 'ASC' ? '&uarr;' : '&darr;'; ?></th>
                    <th class="sub-challan">DATE</th>
                    <th class="sub-challan">CHALLAN FOR</th>
                    <th class="sub-weight">FR</th>
                    <th class="sub-weight">SH</th>
                    <th class="sub-weight">FR+SH</th>
                    <th class="sub-weight">TOTAL</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($rows) && is_array($rows)) { foreach ($rows as $row): ?>
                    <?php
                    $cfid_r = isset($row['challan_for_id']) ? (int)$row['challan_for_id'] : 0;
                    $tot_r  = isset($row['total_weight']) ? (float)$row['total_weight'] : 0;
                    if ($cfid_r == 1) {
                        $fr_r_disp = $tot_r; $sh_r_disp = 0; $frsh_r_disp = 0; $tot_r_disp = $tot_r;
                    } elseif ($cfid_r == 2) {
                        $fr_r_disp = 0; $sh_r_disp = $tot_r; $frsh_r_disp = 0; $tot_r_disp = $tot_r;
                    } elseif ($cfid_r == 3) {
                        $fr_r_disp = 0; $sh_r_disp = 0; $frsh_r_disp = $tot_r; $tot_r_disp = $tot_r;
                    } else {
                        $fr_r_disp   = isset($row['fr_weight'])   ? (float)$row['fr_weight']   : 0;
                        $sh_r_disp   = isset($row['sh_weight'])   ? (float)$row['sh_weight']   : 0;
                        $frsh_r_disp = isset($row['frsh_weight']) ? (float)$row['frsh_weight'] : 0;
                        $tot_r_disp  = $tot_r;
                    }
                    ?>
                    <tr>
                        <?php if (!$hide_client): ?><td class="bg-scope"><?php echo htmlspecialchars(isset($row['client_name']) ? $row['client_name'] : ''); ?></td><?php endif; ?>
                        <?php if (!$hide_site):   ?><td class="bg-scope"><?php echo htmlspecialchars(isset($row['site_name']) ? $row['site_name'] : ''); ?></td><?php endif; ?>
                        <?php if (!$hide_wo):     ?><td class="bg-scope"><?php echo htmlspecialchars(isset($row['work_order_no']) ? $row['work_order_no'] : ''); ?></td><?php endif; ?>
                        <td class="bg-challan"><?php echo htmlspecialchars(isset($row['challan_no']) ? $row['challan_no'] : ''); ?></td>
                        <td class="bg-challan"><?php echo isset($row['challan_date']) ? date('d-m-Y', strtotime($row['challan_date'])) : ''; ?></td>
                        <td class="bg-challan"><?php echo htmlspecialchars(isset($row['short_form']) ? $row['short_form'] : ''); ?></td>
                        <td class="bg-weight"><?php echo number_format((float)$fr_r_disp, 3, '.', ''); ?></td>
                        <td class="bg-weight"><?php echo number_format((float)$sh_r_disp, 3, '.', ''); ?></td>
                        <td class="bg-weight"><?php echo number_format((float)$frsh_r_disp, 3, '.', ''); ?></td>
                        <td class="bg-weight"><?php echo number_format((float)$tot_r_disp, 3, '.', ''); ?></td>
                    </tr>
                <?php endforeach; } ?>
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
    <?php endif; ?>
</td></tr></tbody></table>


</body>
</html>
<?php
@$conn->close();
?>