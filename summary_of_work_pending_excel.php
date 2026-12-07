<?php
date_default_timezone_set('Asia/Kolkata');

include "./config/db.php";
include "./config/session.php";
include "./config/challan_functions.php";

$client_id     = isset($_GET['client_id'])     ? (int)$_GET['client_id']     : 0;
$site_id       = isset($_GET['site_id'])       ? (int)$_GET['site_id']       : 0;
$work_order_id = isset($_GET['work_order_id']) ? (int)$_GET['work_order_id'] : 0;

if (!$client_id || !$site_id || !$work_order_id) {
    die("Error: Client, Site, and Work Order parameters are mandatory to generate this report.");
}

$company = [];
$companyQry = $conn->query("SELECT company_name, email, phone_no FROM company_details_master LIMIT 1");
if ($companyQry && $companyQry->num_rows) {
    $company = $companyQry->fetch_assoc();
}

$client_name = ''; $site_name = ''; $work_order_no = '';

$tmp = $conn->prepare("SELECT name FROM client_master WHERE client_id = ?");
$tmp->bind_param("i", $client_id); $tmp->execute();
$client_name = $tmp->get_result()->fetch_assoc()['name'] ?? ''; $tmp->close();

$tmp = $conn->prepare("SELECT site_name FROM site_master WHERE site_id = ?");
$tmp->bind_param("i", $site_id); $tmp->execute();
$site_name = $tmp->get_result()->fetch_assoc()['site_name'] ?? ''; $tmp->close();

$tmp = $conn->prepare("SELECT work_order_no FROM work_orders WHERE work_order_id = ?");
$tmp->bind_param("i", $work_order_id); $tmp->execute();
$work_order_no = $tmp->get_result()->fetch_assoc()['work_order_no'] ?? ''; $tmp->close();

$sql = "SELECT
            wod.window_no,
            wod.width,
            wod.height,
            wod.description,
            wod.quantity          AS order_qty,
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
        WHERE wod.work_order_id = ?
        AND wod.is_active = 1
            AND wod.row_type = 'ITEM'
        ORDER BY wod.work_order_detail_id ASC";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $work_order_id);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// completion_done / completion_pen come straight from wod.completion_dispatched /
// wod.completion_pending above - i.e. from actual Site Work / Completion challans
// (challan_for_id = 33), not derived from erection/glazing.

$filename = "summary_of_work_pending_" . preg_replace('/[^A-Za-z0-9_-]/', '_', $work_order_no) . ".xls";

header("Content-Disposition: attachment; filename=\"$filename\"");
header("Content-Type: application/vnd.ms-excel");
header("Pragma: no-cache");
header("Expires: 0");
?>
<table border="0" style="font-size:12px; font-family:Arial, Helvetica, sans-serif; border-collapse:collapse;">
    <tr>
        <td colspan="10" style="font-size:16px; font-weight:bold;"><?php echo htmlspecialchars($company['company_name'] ?? 'COMPANY NAME'); ?></td>
        <td colspan="10" align="right" style="font-size:12px; font-weight:bold;">Summary of Work Pending<br><span style="font-weight:normal;"><?php echo date("d/m/Y h:i A"); ?></span></td>
    </tr>
    <tr>
        <td colspan="20" style="font-size:11px;">
            Client: <?php echo htmlspecialchars($client_name); ?> &nbsp;&nbsp;
            Site: <?php echo htmlspecialchars($site_name); ?> &nbsp;&nbsp;
            Work Order No: <?php echo htmlspecialchars($work_order_no); ?>
        </td>
    </tr>
    <tr><td colspan="20" style="font-size:6px;">&nbsp;</td></tr>
</table>
<table border="1" style="font-size:12px; font-family:Arial, Helvetica, sans-serif; border-collapse:collapse;">
    <colgroup><col width="35"><col width="90"><col width="70"><col width="25"><col width="70"><col width="320"><col width="70"><col width="70"><col width="70"><col width="70"><col width="70"><col width="70"><col width="70"><col width="70"><col width="70"><col width="70"><col width="70"><col width="70"><col width="70"></colgroup>
    <thead>
        <tr style="font-weight:bold; text-align:center;">
            <th rowspan="2" style="font-size:12px; background-color:#8a92a0; color:#fff;">NO.</th>
            <th rowspan="2" style="font-size:12px; background-color:#8a92a0; color:#fff;">WINDOW NO</th>
            <th rowspan="2" style="font-size:12px; background-color:#8a92a0; color:#fff;">WIDTH<br style="mso-data-placement:same-cell;">(mm)</th>
            <th rowspan="2" style="font-size:12px; background-color:#8a92a0; color:#fff;">X</th>
            <th rowspan="2" style="font-size:12px; background-color:#8a92a0; color:#fff;">HEIGHT<br style="mso-data-placement:same-cell;">(mm)</th>
            <th rowspan="2" style="font-size:12px; background-color:#8a92a0; color:#fff;">DESCRIPTION</th>
            <th rowspan="2" style="font-size:12px; background-color:#6ea8fe;">ORDER QTY</th>
            <th colspan="2" style="font-size:12px; background-color:#e08a8f;">FRAME</th>
            <th colspan="2" style="font-size:12px; background-color:#e08a8f;">SHUTTER</th>
            <th colspan="2" style="font-size:12px; background-color:#e08a8f;">GLASS</th>
            <th colspan="2" style="font-size:12px; background-color:#7cc4a0;">ERECTION</th>
            <th colspan="2" style="font-size:12px; background-color:#7cc4a0;">GLAZING</th>
            <th colspan="2" style="font-size:12px; background-color:#7cc4a0;">COMPLETION</th>
        </tr>
        <tr style="font-weight:bold; text-align:center;">
            <th style="font-size:12px; background-color:#eaacaf;">DLVD.</th><th style="font-size:12px; background-color:#eaacaf;">PENDING</th>
            <th style="font-size:12px; background-color:#eaacaf;">DLVD.</th><th style="font-size:12px; background-color:#eaacaf;">PENDING</th>
            <th style="font-size:12px; background-color:#eaacaf;">DLVD.</th><th style="font-size:12px; background-color:#eaacaf;">PENDING</th>
            <th style="font-size:12px; background-color:#a3d7bb;">DONE</th><th style="font-size:12px; background-color:#a3d7bb;">PENDING</th>
            <th style="font-size:12px; background-color:#a3d7bb;">DONE</th><th style="font-size:12px; background-color:#a3d7bb;">PENDING</th>
            <th style="font-size:12px; background-color:#a3d7bb;">DONE</th><th style="font-size:12px; background-color:#a3d7bb;">PENDING</th>
        </tr>
    </thead>
    <tbody>
        <?php
        $no = 1;
        $t = [
            'order_qty'       => 0,
            'frame_del'       => 0, 'frame_pen'       => 0,
            'shutter_del'     => 0, 'shutter_pen'     => 0,
            'glass_del'       => 0, 'glass_pen'       => 0,
            'erection_done'   => 0, 'erection_pen'    => 0,
            'glazing_done'    => 0, 'glazing_pen'     => 0,
            'completion_done' => 0, 'completion_pen'  => 0,
        ];
        foreach ($rows as $row):
            foreach ($t as $k => &$v) $v += (float)($row[$k] ?? 0);
            unset($v);
        ?>
        <tr>
            <td align="center" style="font-size:12px; background-color:#f2f2f2;"><?php echo $no++; ?></td>
            <td align="center" style="font-size:12px; background-color:#f2f2f2;"><?php echo htmlspecialchars($row['window_no']); ?></td>
            <td align="center" style="font-size:12px; background-color:#f2f2f2;"><?php echo (int)$row['width']; ?></td>
            <td align="center" style="font-size:12px; background-color:#f2f2f2;">X</td>
            <td align="center" style="font-size:12px; background-color:#f2f2f2;"><?php echo (int)$row['height']; ?></td>
            <td style="font-size:12px; background-color:#f2f2f2;"><?php echo htmlspecialchars($row['description']); ?></td>
            <td align="center" style="font-size:12px; background-color:#e7f0ff;"><?php echo htmlspecialchars($row['order_qty']); ?></td>
            <td align="center" style="font-size:12px; background-color:#fcebec;"><?php echo number_format((float)$row['frame_del'], 2, '.', ''); ?></td>
            <td align="center" style="font-size:12px; background-color:#fcebec;"><?php echo number_format((float)$row['frame_pen'], 2, '.', ''); ?></td>
            <td align="center" style="font-size:12px; background-color:#fcebec;"><?php echo number_format((float)$row['shutter_del'], 2, '.', ''); ?></td>
            <td align="center" style="font-size:12px; background-color:#fcebec;"><?php echo number_format((float)$row['shutter_pen'], 2, '.', ''); ?></td>
            <td align="center" style="font-size:12px; background-color:#fcebec;"><?php echo number_format((float)$row['glass_del'], 2, '.', ''); ?></td>
            <td align="center" style="font-size:12px; background-color:#fcebec;"><?php echo number_format((float)$row['glass_pen'], 2, '.', ''); ?></td>
            <td align="center" style="font-size:12px; background-color:#e6f4ec;"><?php echo number_format((float)$row['erection_done'], 2, '.', ''); ?></td>
            <td align="center" style="font-size:12px; background-color:#e6f4ec;"><?php echo number_format((float)$row['erection_pen'], 2, '.', ''); ?></td>
            <td align="center" style="font-size:12px; background-color:#e6f4ec;"><?php echo number_format((float)$row['glazing_done'], 2, '.', ''); ?></td>
            <td align="center" style="font-size:12px; background-color:#e6f4ec;"><?php echo number_format((float)$row['glazing_pen'], 2, '.', ''); ?></td>
            <td align="center" style="font-size:12px; background-color:#e6f4ec;"><?php echo number_format((float)$row['completion_done'], 2, '.', ''); ?></td>
            <td align="center" style="font-size:12px; background-color:#e6f4ec;"><?php echo number_format((float)$row['completion_pen'], 2, '.', ''); ?></td>
        </tr>
        <?php endforeach; ?>
    </tbody>
    <tfoot>
        <tr style="font-weight:bold;">
            <td colspan="6" align="right" style="font-size:12px; font-weight:bold; background-color:#f2f2f2;">TOTAL</td>
            <td align="center" style="font-size:12px; font-weight:bold; background-color:#e7f0ff;"><?php echo number_format($t['order_qty'], 2, '.', ''); ?></td>
            <td align="center" style="font-size:12px; font-weight:bold; background-color:#fcebec;"><?php echo number_format($t['frame_del'], 2, '.', ''); ?></td>
            <td align="center" style="font-size:12px; font-weight:bold; background-color:#fcebec;"><?php echo number_format($t['frame_pen'], 2, '.', ''); ?></td>
            <td align="center" style="font-size:12px; font-weight:bold; background-color:#fcebec;"><?php echo number_format($t['shutter_del'], 2, '.', ''); ?></td>
            <td align="center" style="font-size:12px; font-weight:bold; background-color:#fcebec;"><?php echo number_format($t['shutter_pen'], 2, '.', ''); ?></td>
            <td align="center" style="font-size:12px; font-weight:bold; background-color:#fcebec;"><?php echo number_format($t['glass_del'], 2, '.', ''); ?></td>
            <td align="center" style="font-size:12px; font-weight:bold; background-color:#fcebec;"><?php echo number_format($t['glass_pen'], 2, '.', ''); ?></td>
            <td align="center" style="font-size:12px; font-weight:bold; background-color:#e6f4ec;"><?php echo number_format($t['erection_done'], 2, '.', ''); ?></td>
            <td align="center" style="font-size:12px; font-weight:bold; background-color:#e6f4ec;"><?php echo number_format($t['erection_pen'], 2, '.', ''); ?></td>
            <td align="center" style="font-size:12px; font-weight:bold; background-color:#e6f4ec;"><?php echo number_format($t['glazing_done'], 2, '.', ''); ?></td>
            <td align="center" style="font-size:12px; font-weight:bold; background-color:#e6f4ec;"><?php echo number_format($t['glazing_pen'], 2, '.', ''); ?></td>
            <td align="center" style="font-size:12px; font-weight:bold; background-color:#e6f4ec;"><?php echo number_format($t['completion_done'], 2, '.', ''); ?></td>
            <td align="center" style="font-size:12px; font-weight:bold; background-color:#e6f4ec;"><?php echo number_format($t['completion_pen'], 2, '.', ''); ?></td>
        </tr>
    </tfoot>
</table>
<?php
$stmt->close();
$conn->close();
?>
