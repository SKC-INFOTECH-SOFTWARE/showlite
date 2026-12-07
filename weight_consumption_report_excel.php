<?php
date_default_timezone_set('Asia/Kolkata');

include "./config/db.php";
include "./config/session.php";

$from_date     = isset($_GET['from_date'])     ? $_GET['from_date']         : '';
$to_date       = isset($_GET['to_date'])       ? $_GET['to_date']           : '';
require_once "./config/date_range.php"; [$from_date, $to_date] = report_date_range($from_date, $to_date);  // valid dates only, reversed range swapped
$client_id     = isset($_GET['client_id'])     ? (int)$_GET['client_id']     : 0;
$site_id       = isset($_GET['site_id'])       ? (int)$_GET['site_id']       : 0;
$work_order_id = isset($_GET['work_order_id']) ? (int)$_GET['work_order_id'] : 0;
// Same Challan No sort as the report screen (sort_dir comes in the URL)
$sort_dir = (isset($_GET['sort_dir']) && strtolower($_GET['sort_dir']) === 'desc') ? 'DESC' : 'ASC';

$hide_client = $client_id > 0;
$hide_site   = $site_id > 0;
$hide_wo     = $work_order_id > 0;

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

$sql_where = "WHERE cfm.challan_related_to = 'MATERIALS' AND c.challan_for_id NOT IN (4,6)";
$params    = [];
$types     = "";

if ($client_id) {
    $sql_where .= " AND c.client_id = ?";
    $params[]   = $client_id; $types .= "i";
}
if ($site_id) {
    $sql_where .= " AND c.site_id = ?";
    $params[]   = $site_id; $types .= "i";
}
if ($work_order_id) {
    $sql_where .= " AND c.work_order_id = ?";
    $params[]   = $work_order_id; $types .= "i";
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
$stmt = $conn->prepare($sql);
if ($stmt) {
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res) {
        $rows = $res->fetch_all(MYSQLI_ASSOC);
    }
    $stmt->close();
}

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

$company = [];
$companyQry = $conn->query("SELECT company_name, email, phone_no FROM company_details_master LIMIT 1");
if ($companyQry && $companyQry->num_rows) {
    $company = $companyQry->fetch_assoc();
}

$filename = "weight_consumption_report";
$period_part = report_period_file_part($from_date, $to_date);
if ($period_part !== '') {
    $filename .= "_" . $period_part;
} else {
    $filename .= "_" . date('d-m-Y');
}
$filename .= ".xls";

header("Content-Disposition: attachment; filename=\"$filename\"");
header("Content-Type: application/vnd.ms-excel");
header("Pragma: no-cache");
header("Expires: 0");
?>
<table border="0" style="font-size:12px; font-family:Arial, Helvetica, sans-serif; border-collapse:collapse;">
    <tr>
        <td colspan="4" style="font-size:16px; font-weight:bold;"><?php echo htmlspecialchars($company['company_name'] ?? 'COMPANY NAME'); ?></td>
        <td colspan="5" align="right" style="font-size:12px; font-weight:bold;">Weight Consumption Report<br><span style="font-weight:normal;"><?php echo date("d/m/Y h:i A"); ?></span></td>
    </tr>
    <tr>
        <td colspan="9" style="font-size:11px;">
            Client: <?php echo htmlspecialchars($client_name ?: 'All'); ?> &nbsp;&nbsp;
            Site: <?php echo htmlspecialchars($site_name ?: 'All'); ?> &nbsp;&nbsp;
            Work Order No: <?php echo htmlspecialchars($work_order_no ?: 'All'); ?>
            <?php if (!empty($from_date) || !empty($to_date)): ?>
                &nbsp;&nbsp; Period: <?php echo report_period_text($from_date, $to_date); ?>
            <?php endif; ?>
        </td>
    </tr>
    <tr><td colspan="9" style="font-size:6px;">&nbsp;</td></tr>
</table>
<table border="1" style="font-size:12px; font-family:Arial, Helvetica, sans-serif; border-collapse:collapse;">
    <thead>
        <tr style="font-weight:bold;">
            <th style="font-size:12px; background-color:#e8edf5;">#</th>
            <?php if (!$hide_client): ?><th style="font-size:12px; background-color:#e8edf5;">CLIENT</th><?php endif; ?>
            <?php if (!$hide_site):   ?><th style="font-size:12px; background-color:#e8edf5;">SITE</th><?php endif; ?>
            <?php if (!$hide_wo):     ?><th style="font-size:12px; background-color:#e8edf5;">W.O. NO</th><?php endif; ?>
            <th style="font-size:12px; background-color:#d0e4f7;">CHALLAN NO <?php echo $sort_dir === 'ASC' ? '&uarr;' : '&darr;'; ?></th>
            <th style="font-size:12px; background-color:#d0e4f7;">DATE</th>
            <th style="font-size:12px; background-color:#d0e4f7;">CHALLAN FOR</th>
            <th style="font-size:12px; background-color:#fde5cc;">FR (KG)</th>
            <th style="font-size:12px; background-color:#fde5cc;">SH (KG)</th>
            <th style="font-size:12px; background-color:#fde5cc;">FR+SH (KG)</th>
            <th style="font-size:12px; background-color:#fde5cc;">TOTAL (KG)</th>
        </tr>
    </thead>
    <tbody>
        <?php if (is_array($rows)) { $i = 0; foreach ($rows as $row): $i++; ?>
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
                <td align="center" style="font-size:12px; background-color:#f0f3f9;"><?php echo $i; ?></td>
                <?php if (!$hide_client): ?><td style="font-size:12px; background-color:#f0f3f9;"><?php echo htmlspecialchars($row['client_name'] ?? ''); ?></td><?php endif; ?>
                <?php if (!$hide_site):   ?><td style="font-size:12px; background-color:#f0f3f9;"><?php echo htmlspecialchars($row['site_name'] ?? ''); ?></td><?php endif; ?>
                <?php if (!$hide_wo):     ?><td style="font-size:12px; background-color:#f0f3f9;"><?php echo htmlspecialchars($row['work_order_no'] ?? ''); ?></td><?php endif; ?>
                <td style="font-size:12px; background-color:#eaf3fc;"><?php echo htmlspecialchars($row['challan_no'] ?? ''); ?></td>
                <td style="font-size:12px; background-color:#eaf3fc;"><?php echo isset($row['challan_date']) ? date('d/m/Y', strtotime($row['challan_date'])) : ''; ?></td>
                <td style="font-size:12px; background-color:#eaf3fc;"><?php echo htmlspecialchars($row['short_form'] ?? ''); ?></td>
                <td align="right" style="font-size:12px; background-color:#fef3e8;"><?php echo number_format((float)$fr_r_disp, 3, '.', ''); ?></td>
                <td align="right" style="font-size:12px; background-color:#fef3e8;"><?php echo number_format((float)$sh_r_disp, 3, '.', ''); ?></td>
                <td align="right" style="font-size:12px; background-color:#fef3e8;"><?php echo number_format((float)$frsh_r_disp, 3, '.', ''); ?></td>
                <td align="right" style="font-size:12px; background-color:#fef3e8;"><?php echo number_format((float)$tot_r_disp, 3, '.', ''); ?></td>
            </tr>
        <?php endforeach; } ?>
    </tbody>
    <tfoot>
        <tr style="font-weight:bold;">
            <?php
            $scope_cols = ($hide_client ? 0 : 1) + ($hide_site ? 0 : 1) + ($hide_wo ? 0 : 1);
            $lead_cols  = 1 + $scope_cols + 2 + 1; // # + scope + challan no/date + challan for
            ?>
            <td colspan="<?php echo $lead_cols; ?>" align="right" style="font-size:12px; font-weight:bold; background-color:#e8edf5;">TOTAL</td>
            <td align="right" style="font-size:12px; font-weight:bold; background-color:#fde5cc;"><?php echo number_format($t['fr_weight'], 3, '.', ''); ?></td>
            <td align="right" style="font-size:12px; font-weight:bold; background-color:#fde5cc;"><?php echo number_format($t['sh_weight'], 3, '.', ''); ?></td>
            <td align="right" style="font-size:12px; font-weight:bold; background-color:#fde5cc;"><?php echo number_format($t['frsh_weight'], 3, '.', ''); ?></td>
            <td align="right" style="font-size:12px; font-weight:bold; background-color:#fde5cc;"><?php echo number_format($t['total_weight'], 3, '.', ''); ?></td>
        </tr>
    </tfoot>
</table>
<?php
$conn->close();
?>
