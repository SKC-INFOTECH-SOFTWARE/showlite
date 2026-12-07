<?php
date_default_timezone_set('Asia/Kolkata');

include "./config/db.php";
include "./config/session.php";

$from_date     = isset($_GET['from_date'])     ? $_GET['from_date']     : '';
$to_date       = isset($_GET['to_date'])       ? $_GET['to_date']       : '';
require_once "./config/date_range.php"; [$from_date, $to_date] = report_date_range($from_date, $to_date);  // valid dates only, reversed range swapped
$client_id     = isset($_GET['client_id'])     ? (int)$_GET['client_id']   : 0;
$site_id       = isset($_GET['site_id'])       ? (int)$_GET['site_id']     : 0;
$work_order_id = isset($_GET['work_order_id']) ? (int)$_GET['work_order_id'] : 0;

if (!$client_id || !$site_id || !$work_order_id) {
    die("Error: Client, Site, and Work Order are mandatory parameters to generate this report.");
}

$company = [];
$companyQry = $conn->query("SELECT company_name, email, phone_no FROM company_details_master LIMIT 1");
if ($companyQry && $companyQry->num_rows) {
    $company = $companyQry->fetch_assoc();
}

$client_name = '';
$site_name   = '';
$work_order_no = '';

$tmp = $conn->prepare("SELECT name FROM client_master WHERE client_id = ?");
$tmp->bind_param("i", $client_id);
$tmp->execute();
$row = $tmp->get_result()->fetch_assoc();
$client_name = $row['name'] ?? '';
$tmp->close();

$tmp = $conn->prepare("SELECT site_name FROM site_master WHERE site_id = ?");
$tmp->bind_param("i", $site_id);
$tmp->execute();
$row = $tmp->get_result()->fetch_assoc();
$site_name = $row['site_name'] ?? '';
$tmp->close();

$tmp = $conn->prepare("SELECT work_order_no FROM work_orders WHERE work_order_id = ?");
$tmp->bind_param("i", $work_order_id);
$tmp->execute();
$row = $tmp->get_result()->fetch_assoc();
$work_order_no = $row['work_order_no'] ?? '';
$tmp->close();

if (!empty($from_date) || !empty($to_date)) {
    // either date may be given on its own: dispatch is counted from / up to that day
    $date_cond = ''; $date_types = ''; $date_params = [];
    if (!empty($from_date)) { $date_cond .= ' AND c.challan_date >= ?'; $date_types .= 's'; $date_params[] = $from_date; }
    if (!empty($to_date))   { $date_cond .= ' AND c.challan_date <= ?'; $date_types .= 's'; $date_params[] = $to_date; }
    $sql = "SELECT
                wod.window_no,
                wod.width,
                wod.height,
                wod.description,
                wod.quantity AS order_qty,
                COALESCE(SUM(CASE WHEN c.challan_for_id IN (1,3) THEN cd.this_challan ELSE 0 END), 0) AS frame,
                COALESCE(SUM(CASE WHEN c.challan_for_id IN (2,3) THEN cd.this_challan ELSE 0 END), 0) AS shutter,
                COALESCE(SUM(CASE WHEN c.challan_for_id IN (4,6) THEN cd.this_challan ELSE 0 END), 0) AS glass,
                COALESCE(SUM(CASE WHEN c.challan_for_id = 31     THEN cd.this_challan ELSE 0 END), 0) AS erection,
                COALESCE(SUM(CASE WHEN c.challan_for_id = 32     THEN cd.this_challan ELSE 0 END), 0) AS glazing,
                COALESCE(SUM(CASE WHEN c.challan_for_id = 33     THEN cd.this_challan ELSE 0 END), 0) AS completion
            FROM work_order_details wod
            LEFT JOIN work_order_details wod_lineage
                ON wod_lineage.parent_detail_id = wod.parent_detail_id
            LEFT JOIN challan_details cd ON cd.work_order_detail_id = wod_lineage.work_order_detail_id
            LEFT JOIN challans c ON cd.challan_id = c.challan_id
                {$date_cond}
            WHERE wod.work_order_id = ?
            AND wod.is_active = 1
            AND wod.row_type = 'ITEM'
            GROUP BY wod.work_order_detail_id, wod.window_no, wod.width, wod.height, wod.description, wod.quantity
            ORDER BY wod.work_order_detail_id ASC";
    $param_types = $date_types . "i";
    $params = array_merge($date_params, [$work_order_id]);
} else {
    $sql = "SELECT
                wod.window_no,
                wod.width,
                wod.height,
                wod.description,
                wod.quantity AS order_qty,
                wod.frame_dispatched       AS frame,
                wod.shutter_dispatched     AS shutter,
                wod.glass_dispatched       AS glass,
                wod.erection_dispatched    AS erection,
                wod.glassfixing_dispatched AS glazing,
                wod.completion_dispatched  AS completion
            FROM work_order_details wod
            WHERE wod.work_order_id = ?
            AND wod.is_active = 1
            AND wod.row_type = 'ITEM'
            ORDER BY wod.work_order_detail_id ASC";
    $param_types = "i";
    $params = [$work_order_id];
}

$stmt = $conn->prepare($sql);
$stmt->bind_param($param_types, ...$params);
$stmt->execute();
$result = $stmt->get_result();
$rows = $result->fetch_all(MYSQLI_ASSOC);

// Completion comes straight from Site Work / Completion challans (challan_for_id = 33)
// via the query above - it is not derived from erection/glazing.

$filename = "summary_of_work_done_" . preg_replace('/[^A-Za-z0-9_-]/', '_', $work_order_no);
$period_part = report_period_file_part($from_date, $to_date);
if ($period_part !== '') {
    $filename .= "_" . $period_part;
}
$filename .= ".xls";

header("Content-Disposition: attachment; filename=\"$filename\"");
header("Content-Type: application/vnd.ms-excel");
header("Pragma: no-cache");
header("Expires: 0");
?>
<table border="0" style="font-size:12px; font-family:Arial, Helvetica, sans-serif; border-collapse:collapse;">
    <tr>
        <td colspan="6" style="font-size:16px; font-weight:bold;"><?php echo htmlspecialchars($company['company_name'] ?? 'COMPANY NAME'); ?></td>
        <td colspan="7" align="right" style="font-size:12px; font-weight:bold;">Summary of Work Done<br><span style="font-weight:normal;"><?php echo date("d/m/Y h:i A"); ?></span></td>
    </tr>
    <tr>
        <td colspan="13" style="font-size:11px;">
            Client: <?php echo htmlspecialchars($client_name); ?> &nbsp;&nbsp;
            Site: <?php echo htmlspecialchars($site_name); ?> &nbsp;&nbsp;
            Work Order No: <?php echo htmlspecialchars($work_order_no); ?>
            <?php if (!empty($from_date) || !empty($to_date)): ?>
                &nbsp;&nbsp; Timeline: <?php echo report_period_text($from_date, $to_date); ?>
            <?php endif; ?>
        </td>
    </tr>
    <tr><td colspan="13" style="font-size:6px;">&nbsp;</td></tr>
</table>
<table border="1" style="font-size:12px; font-family:Arial, Helvetica, sans-serif; border-collapse:collapse;">
    <colgroup><col width="35"><col width="90"><col width="70"><col width="25"><col width="70"><col width="320"><col width="80"><col width="80"><col width="80"><col width="80"><col width="80"><col width="80"><col width="90"></colgroup>
    <thead>
        <tr style="font-weight:bold; text-align:center;">
            <th colspan="6" style="background-color:#8a92a0; color:#ffffff; font-size:12px;"></th>
            <th colspan="1" style="background-color:#6ea8fe; color:#000000; font-size:12px;">ORDER</th>
            <th colspan="1" style="background-color:#e08a8f; color:#000000; font-size:12px;">FRAME</th>
            <th colspan="1" style="background-color:#e08a8f; color:#000000; font-size:12px;">SHUTTER</th>
            <th colspan="1" style="background-color:#e08a8f; color:#000000; font-size:12px;">GLASS</th>
            <th colspan="1" style="background-color:#7cc4a0; color:#000000; font-size:12px;">ERECTION</th>
            <th colspan="1" style="background-color:#7cc4a0; color:#000000; font-size:12px;">GLAZING</th>
            <th colspan="1" style="background-color:#7cc4a0; color:#000000; font-size:12px;">COMPLETION</th>
        </tr>
        <tr style="font-weight:bold; text-align:center;">
            <th style="background-color:#a3a9b4; color:#000000; font-size:12px;">NO.</th>
            <th style="background-color:#a3a9b4; color:#000000; font-size:12px;">WINDOW NO</th>
            <th style="background-color:#a3a9b4; color:#000000; font-size:12px;">WIDTH<br style="mso-data-placement:same-cell;">(mm)</th>
            <th style="background-color:#a3a9b4; color:#000000; font-size:12px;">X</th>
            <th style="background-color:#a3a9b4; color:#000000; font-size:12px;">HEIGHT<br style="mso-data-placement:same-cell;">(mm)</th>
            <th style="background-color:#a3a9b4; color:#000000; font-size:12px;">DESCRIPTION</th>
            <th style="background-color:#9ec5fe; color:#000000; font-size:12px;">QTY</th>
            <th style="background-color:#eaacaf; color:#000000; font-size:12px;">DLVD.</th>
            <th style="background-color:#eaacaf; color:#000000; font-size:12px;">DLVD.</th>
            <th style="background-color:#eaacaf; color:#000000; font-size:12px;">DLVD.</th>
            <th style="background-color:#a3d7bb; color:#000000; font-size:12px;">DONE</th>
            <th style="background-color:#a3d7bb; color:#000000; font-size:12px;">DONE</th>
            <th style="background-color:#a3d7bb; color:#000000; font-size:12px;">DONE</th>
        </tr>
    </thead>
    <tbody>
        <?php
        $no = 1;
        $total_order_qty = $total_frame = $total_shutter = $total_glass = 0;
        $total_erection  = $total_glazing = $total_completion = 0;

        foreach ($rows as $row):
            $total_order_qty  += (float)$row['order_qty'];
            $total_frame      += (float)$row['frame'];
            $total_shutter    += (float)$row['shutter'];
            $total_glass      += (float)$row['glass'];
            $total_erection   += (float)$row['erection'];
            $total_glazing    += (float)$row['glazing'];
            $total_completion += (float)$row['completion'];
        ?>
        <tr>
            <td align="center" style="background-color:#f2f2f2; font-size:12px;"><?php echo $no++; ?></td>
            <td align="center" style="background-color:#f2f2f2; font-size:12px;"><?php echo htmlspecialchars($row['window_no']); ?></td>
            <td align="center" style="background-color:#f2f2f2; font-size:12px;"><?php echo (int)$row['width']; ?></td>
            <td align="center" style="background-color:#f2f2f2; font-size:12px;">X</td>
            <td align="center" style="background-color:#f2f2f2; font-size:12px;"><?php echo (int)$row['height']; ?></td>
            <td style="background-color:#f2f2f2; font-size:12px;"><?php echo htmlspecialchars($row['description']); ?></td>
            <td align="center" style="background-color:#e7f0ff; font-size:12px;"><?php echo number_format((float)$row['order_qty'], 2, '.', ''); ?></td>
            <td align="center" style="background-color:#fcebec; font-size:12px;"><?php echo number_format((float)$row['frame'], 2, '.', ''); ?></td>
            <td align="center" style="background-color:#fcebec; font-size:12px;"><?php echo number_format((float)$row['shutter'], 2, '.', ''); ?></td>
            <td align="center" style="background-color:#fcebec; font-size:12px;"><?php echo number_format((float)$row['glass'], 2, '.', ''); ?></td>
            <td align="center" style="background-color:#e6f4ec; font-size:12px;"><?php echo number_format((float)$row['erection'], 2, '.', ''); ?></td>
            <td align="center" style="background-color:#e6f4ec; font-size:12px;"><?php echo number_format((float)$row['glazing'], 2, '.', ''); ?></td>
            <td align="center" style="background-color:#e6f4ec; font-size:12px;"><?php echo number_format((float)$row['completion'], 2, '.', ''); ?></td>
        </tr>
        <?php endforeach; ?>
    </tbody>
    <tfoot>
        <tr style="font-weight:bold;">
            <td colspan="6" align="right" style="background-color:#f2f2f2; font-size:12px;">TOTAL</td>
            <td align="center" style="background-color:#e7f0ff; font-size:12px;"><?php echo number_format($total_order_qty, 2, '.', ''); ?></td>
            <td align="center" style="background-color:#fcebec; font-size:12px;"><?php echo number_format($total_frame, 2, '.', ''); ?></td>
            <td align="center" style="background-color:#fcebec; font-size:12px;"><?php echo number_format($total_shutter, 2, '.', ''); ?></td>
            <td align="center" style="background-color:#fcebec; font-size:12px;"><?php echo number_format($total_glass, 2, '.', ''); ?></td>
            <td align="center" style="background-color:#e6f4ec; font-size:12px;"><?php echo number_format($total_erection, 2, '.', ''); ?></td>
            <td align="center" style="background-color:#e6f4ec; font-size:12px;"><?php echo number_format($total_glazing, 2, '.', ''); ?></td>
            <td align="center" style="background-color:#e6f4ec; font-size:12px;"><?php echo number_format($total_completion, 2, '.', ''); ?></td>
        </tr>
    </tfoot>
</table>
<?php
$stmt->close();
$conn->close();
?>
