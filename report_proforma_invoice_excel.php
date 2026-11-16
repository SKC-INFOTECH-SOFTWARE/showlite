<?php
date_default_timezone_set('Asia/Kolkata');

include "./config/db.php";
include "./config/session.php";

// Same filters as report_proforma_invoice.php
$proforma_sl_no           = trim($_GET['proforma_sl_no'] ?? '');
$proforma_invoice_date    = $_GET['proforma_invoice_date'] ?? '';     // from
$proforma_invoice_date_to = $_GET['proforma_invoice_date_to'] ?? '';  // to
require_once "./config/date_range.php"; [$proforma_invoice_date, $proforma_invoice_date_to] = report_date_range($proforma_invoice_date, $proforma_invoice_date_to);  // valid dates only, reversed range swapped
$client_id                = (int)($_GET['client_id'] ?? 0);
$site_id                  = (int)($_GET['site_id'] ?? 0);

// Company details for the header block (matches report_proforma_invoice_print.php)
$company = [];
$companyQry = $conn->query("SELECT company_name, email, phone_no FROM company_details_master LIMIT 1");
if ($companyQry && $companyQry->num_rows) {
    $company = $companyQry->fetch_assoc();
}

$sql = "SELECT pi.proforma_invoice_id, pi.proforma_sl_no, pi.proforma_invoice_date, pi.grand_total_amount,
               qcm.client_name, sm.site_name
        FROM proforma_invoice pi
        LEFT JOIN quotation_client_master qcm ON pi.client_id = qcm.client_id
        LEFT JOIN quotation_site_master sm ON pi.site_id = sm.site_id
        WHERE 1=1";

$params = [];
$types  = '';

if ($proforma_sl_no !== '') {
    // Invoice numbers are stored HTML-escaped, so search the escaped form.
    $sql .= " AND pi.proforma_sl_no LIKE ?";
    $params[] = "%" . htmlspecialchars($proforma_sl_no) . "%";
    $types   .= 's';
}

if ($proforma_invoice_date) {
    $sql .= " AND pi.proforma_invoice_date >= ?";
    $params[] = $proforma_invoice_date;
    $types   .= 's';
}

if ($proforma_invoice_date_to) {
    $sql .= " AND pi.proforma_invoice_date <= ?";
    $params[] = $proforma_invoice_date_to;
    $types   .= 's';
}

if ($client_id) {
    $sql .= " AND pi.client_id = ?";
    $params[] = $client_id;
    $types   .= 'i';
}

if ($site_id) {
    $sql .= " AND pi.site_id = ?";
    $params[] = $site_id;
    $types   .= 'i';
}

$sql .= " ORDER BY pi.proforma_invoice_date ASC, pi.proforma_invoice_id ASC";

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

// Text is stored HTML-escaped; output it as typed (escaped once).
$h = fn($v) => htmlspecialchars(html_entity_decode((string)$v, ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8');

// Build filename based on the date range filter
$filename = "proforma_invoice_report";
if ($proforma_invoice_date && $proforma_invoice_date_to) {
    $filename .= "_" . date('d-m-Y', strtotime($proforma_invoice_date)) . "_to_" . date('d-m-Y', strtotime($proforma_invoice_date_to));
} elseif ($proforma_invoice_date) {
    $filename .= "_from_" . date('d-m-Y', strtotime($proforma_invoice_date));
} elseif ($proforma_invoice_date_to) {
    $filename .= "_upto_" . date('d-m-Y', strtotime($proforma_invoice_date_to));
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
        <td colspan="2" align="right" style="font-size:12px; font-weight:bold;">Proforma Invoice Report<br><span style="font-weight:normal;"><?php echo date("d/m/Y h:i A"); ?></span></td>
    </tr>
    <tr><td colspan="6" style="font-size:6px;">&nbsp;</td></tr>
</table>
<table border="1" style="font-size:12px; font-family:Arial, Helvetica, sans-serif; border-collapse:collapse;">
    <thead>
        <tr style="font-weight:bold;">
            <th style="font-size:12px; background-color:#dfe6ec;">SL.NO.</th>
            <th style="font-size:12px; background-color:#dfe6ec;">INVOICE NO.</th>
            <th style="font-size:12px; background-color:#dfe6ec;">INVOICE DATE</th>
            <th style="font-size:12px; background-color:#dfe6ec;">CLIENT NAME</th>
            <th style="font-size:12px; background-color:#dfe6ec;">SITE NAME</th>
            <th style="font-size:12px; background-color:#dfe6ec;">GRAND TOTAL(Rs.)</th>
        </tr>
    </thead>
    <tbody>
        <?php
        $i = 0;
        $total = 0;

        while ($row = $result->fetch_assoc()) {
            $i++;
            $total += (float)$row['grand_total_amount'];
            $date = ($row['proforma_invoice_date'] && $row['proforma_invoice_date'] !== '0000-00-00') ? date('d/m/Y', strtotime($row['proforma_invoice_date'])) : '';

            echo "<tr>
                <td align='center' style='font-size:12px;'>{$i}</td>
                <td style='font-size:12px;'>" . htmlspecialchars((string)$row['proforma_sl_no']) . "</td>
                <td style='font-size:12px;'>{$date}</td>
                <td style='font-size:12px;'>" . htmlspecialchars((string)$row['client_name']) . "</td>
                <td style='font-size:12px;'>" . htmlspecialchars((string)$row['site_name']) . "</td>
                <td align='right' style='font-size:12px;'>" . number_format((float)$row['grand_total_amount'], 2, '.', '') . "</td>
            </tr>";
        }
        $stmt->close();
        ?>
    </tbody>
    <tfoot>
        <tr style="font-weight:bold;">
            <td colspan="5" align="right" style="font-size:12px; background-color:#f1f3f5;">TOTAL</td>
            <td align="right" style="font-size:12px; background-color:#f1f3f5;"><?php echo number_format($total, 2, '.', ''); ?></td>
        </tr>
    </tfoot>
</table>
