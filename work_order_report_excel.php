<?php
date_default_timezone_set('Asia/Kolkata');

include "./config/db.php";
include "./config/session.php";
require_once "./config/format_helpers.php";   // inr_format(): Indian comma grouping for the W.O. Amount

$from_date      = isset($_GET['from_date']) ? $_GET['from_date'] : '';
$to_date        = isset($_GET['to_date']) ? $_GET['to_date'] : '';
require_once "./config/date_range.php"; [$from_date, $to_date] = report_date_range($from_date, $to_date);  // valid dates only, reversed range swapped
$work_order_no  = isset($_GET['work_order_no']) ? trim($_GET['work_order_no']) : '';
$client_id      = isset($_GET['client_id']) ? (int)$_GET['client_id'] : '';
$site_id        = isset($_GET['site_id']) ? (int)$_GET['site_id'] : '';

// Company details for the header block (matches work_order_report_print.php)
$company = [];
$companyQry = $conn->query("SELECT company_name, email, phone_no FROM company_details_master LIMIT 1");
if ($companyQry && $companyQry->num_rows) {
    $company = $companyQry->fetch_assoc();
}

// Updated query to fetch total_qty and total_area_sft matching the main report layout
$sql = "SELECT 
            wo.work_order_id, 
            wo.work_order_no, 
            wo.work_order_date, 
            wo.grand_total_amount, 
            wo.total_qty,
            wo.total_area_sft,
            cm.name AS client_name, 
            sm.site_name 
        FROM 
            work_orders wo
            JOIN client_master cm ON wo.client_id = cm.client_id
            JOIN site_master sm ON wo.site_id = sm.site_id
        WHERE 1=1";

$params = [];
$types  = '';

if ($from_date) {
    $sql .= " AND wo.work_order_date >= ?";
    $params[] = $from_date;
    $types   .= 's';
}

if ($to_date) {
    $sql .= " AND wo.work_order_date <= ?";
    $params[] = $to_date;
    $types   .= 's';
}

if ($work_order_no) {
    $sql .= " AND wo.work_order_no = ?";
    $params[] = $work_order_no;
    $types   .= 's';
}

if ($client_id) {
    $sql .= " AND wo.client_id = ?";
    $params[] = $client_id;
    $types   .= 'i';
}

if ($site_id) {
    $sql .= " AND wo.site_id = ?";
    $params[] = $site_id;
    $types   .= 'i';
}

// Same W.O. Date order as the report screen (date_order comes in the URL; default newest first)
$date_order = (isset($_GET['date_order']) && strtolower($_GET['date_order']) === 'asc') ? 'ASC' : 'DESC';
$sql .= " ORDER BY wo.work_order_date " . $date_order . ", wo.work_order_id " . $date_order;

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

// Build filename based on the date range filter
$filename = "work_order_report";
if ($from_date && $to_date) {
    $filename .= "_" . date('d-m-Y', strtotime($from_date)) . "_to_" . date('d-m-Y', strtotime($to_date));
} elseif ($from_date) {
    $filename .= "_from_" . date('d-m-Y', strtotime($from_date));
} elseif ($to_date) {
    $filename .= "_upto_" . date('d-m-Y', strtotime($to_date));
}
$filename .= ".xls";

header("Content-Disposition: attachment; filename=\"$filename\"");
header("Content-Type: application/vnd.ms-excel");
header("Pragma: no-cache");
header("Expires: 0");
?>
<table border="0" style="font-size:12px; font-family:Arial, Helvetica, sans-serif; border-collapse:collapse;">
    <tr>
        <td colspan="5" style="font-size:16px; font-weight:bold;"><?php echo htmlspecialchars($company['company_name'] ?? 'COMPANY NAME'); ?></td>
        <td colspan="3" align="right" style="font-size:12px; font-weight:bold;">Work Order Report<br><span style="font-weight:normal;"><?php echo date("d/m/Y h:i A"); ?></span></td>
    </tr>
    <tr><td colspan="8" style="font-size:6px;">&nbsp;</td></tr>
</table>
<table border="1" style="font-size:12px; font-family:Arial, Helvetica, sans-serif; border-collapse:collapse;">
    <thead>
        <tr style="font-weight:bold;">
            <th style="font-size:12px; background-color:#dfe6ec;">SL.NO.</th>
            <th style="font-size:12px; background-color:#dfe6ec;">W.O. DATE <?php echo $date_order === 'ASC' ? '&uarr;' : '&darr;'; ?></th>
            <th style="font-size:12px; background-color:#dfe6ec;">W.O. NUMBER</th>
            <th style="font-size:12px; background-color:#dfe6ec;">CLIENT NAME</th>
            <th style="font-size:12px; background-color:#dfe6ec;">SITE NAME</th>
            <th style="font-size:12px; background-color:#dfe6ec;">AMOUNT(Rs.)</th>
            <th style="font-size:12px; background-color:#dfe6ec;">W.O. QTY (Nos.)</th>
            <th style="font-size:12px; background-color:#dfe6ec;">AREA(sqft)</th>
        </tr>
    </thead>
    <tbody>
        <?php
        $i = 0;
        $total_amount = 0;
        $total_qty = 0;
        $total_area_sft = 0;

        while ($row = $result->fetch_assoc()) {
            $i++;
            $total_amount += (float)$row['grand_total_amount'];
            $total_qty += (float)$row['total_qty'];
            $total_area_sft += (float)$row['total_area_sft'];

            echo "<tr>
                <td align='center' style='font-size:12px;'>{$i}</td>
                <td style='font-size:12px;'>" . date('d/m/Y', strtotime($row['work_order_date'])) . "</td>
                <td style='font-size:12px;'>" . htmlspecialchars($row['work_order_no']) . "</td>
                <td style='font-size:12px;'>" . htmlspecialchars($row['client_name']) . "</td>
                <td style='font-size:12px;'>" . htmlspecialchars($row['site_name']) . "</td>
                <td align='right' style='font-size:12px; mso-number-format:\"\@\";'>" . inr_format($row['grand_total_amount'], 2) . "</td>
                <td align='right' style='font-size:12px;'>" . number_format($row['total_qty'], 2, '.', '') . "</td>
                <td align='right' style='font-size:12px;'>" . number_format($row['total_area_sft'], 3, '.', '') . "</td>
            </tr>";
        }
        $stmt->close();
        ?>
    </tbody>
    <tfoot>
        <tr style="font-weight:bold;">
            <td colspan="5" align="right" style="font-size:12px; background-color:#f1f3f5;">TOTAL</td>
            <td align="right" style="font-size:12px; background-color:#f1f3f5; mso-number-format:'\@';"><?php echo inr_format($total_amount, 2); ?></td>
            <td align="right" style="font-size:12px; background-color:#f1f3f5;"><?php echo number_format($total_qty, 2, '.', ''); ?></td>
            <td align="right" style="font-size:12px; background-color:#f1f3f5;"><?php echo number_format($total_area_sft, 3, '.', ''); ?></td>
        </tr>
    </tfoot>
</table>