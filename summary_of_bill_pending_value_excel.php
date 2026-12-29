<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";
include "./config/format_helpers.php";
require_once "./config/summary_billing_report.php";

$client_id     = (int)($_GET['client_id'] ?? 0);
$site_id       = (int)($_GET['site_id'] ?? 0);
$work_order_id = (int)($_GET['work_order_id'] ?? 0);
$from_date     = $_GET['from_date'] ?? '';
$to_date       = $_GET['to_date'] ?? '';
require_once "./config/date_range.php"; [$from_date, $to_date] = report_date_range($from_date, $to_date);  // valid dates only, reversed range swapped

/*---------------- Company Details ----------------*/
$company = [];
$companyQry = $conn->query("SELECT company_name FROM company_details_master LIMIT 1");
if ($companyQry && $companyQry->num_rows) {
    $company = $companyQry->fetch_assoc();
}

/*---------------- Filter labels ----------------*/
$filter_client_name = '';
$filter_site_name = '';
$filter_work_order_no = '';

if ($client_id > 0) {
    $cStmt = $conn->prepare("SELECT name FROM client_master WHERE client_id = ?");
    $cStmt->bind_param("i", $client_id);
    $cStmt->execute();
    $cRes = $cStmt->get_result()->fetch_assoc();
    $filter_client_name = $cRes['name'] ?? '';
}
if ($site_id > 0) {
    $sStmt = $conn->prepare("SELECT site_name FROM site_master WHERE site_id = ?");
    $sStmt->bind_param("i", $site_id);
    $sStmt->execute();
    $sRes = $sStmt->get_result()->fetch_assoc();
    $filter_site_name = $sRes['site_name'] ?? '';
}
if ($work_order_id > 0) {
    $wStmt = $conn->prepare("SELECT work_order_no FROM work_orders WHERE work_order_id = ?");
    $wStmt->bind_param("i", $work_order_id);
    $wStmt->execute();
    $wRes = $wStmt->get_result()->fetch_assoc();
    $filter_work_order_no = $wRes['work_order_no'] ?? '';
}

$applied_filters = [];
if ($filter_client_name !== '') $applied_filters[] = "Client: " . $filter_client_name;
if ($filter_site_name !== '') $applied_filters[] = "Site: " . $filter_site_name;
if ($filter_work_order_no !== '') $applied_filters[] = "Work Order: " . $filter_work_order_no;
if ($from_date !== '') $applied_filters[] = "From: " . date('d-m-Y', strtotime($from_date));
if ($to_date !== '') $applied_filters[] = "To: " . date('d-m-Y', strtotime($to_date));

/*---------------- Columns and lines: one shared calculation, the same one behind the report page ---------------*/
// One line per window, shown as its latest version with everything billed on any version of it added in; ALUMINIUM is
// folded into FRAMES / SHUTTERS when the work order has them, else it gets a column of its own
// (config/summary_billing_report.php).
$report = $work_order_id > 0 ? sbr_load($conn, $work_order_id, $from_date, $to_date) : ['columns' => [], 'rows' => [], 'totals' => []];
$billing_terms = $report['columns'];
$rows = $report['rows'];

$filename = "bill_summary_pending_value";
if ($filter_work_order_no !== '') $filename .= "_" . preg_replace('/[^A-Za-z0-9]+/', '_', $filter_work_order_no);
$filename .= ".xls";

header("Content-Disposition: attachment; filename=\"$filename\"");
header("Content-Type: application/vnd.ms-excel");
header("Pragma: no-cache");
header("Expires: 0");

$col_count = 10 + count($billing_terms);
?>
<table border="1" cellspacing="0" cellpadding="4">
    <thead>
        <tr>
            <td colspan="<?php echo $col_count; ?>" align="center" style="font-size:16px; font-weight:bold;">
                <?php echo htmlspecialchars($company['company_name'] ?? 'COMPANY NAME'); ?>
            </td>
        </tr>
        <tr>
            <td colspan="<?php echo $col_count; ?>" align="center" style="font-size:13px; font-weight:bold;">
                Bill Summary - Pending Value
            </td>
        </tr>
        <tr>
            <td colspan="<?php echo $col_count; ?>" align="center" style="font-size:11px;">
                Exported: <?php echo date('d-m-Y h:i:s A'); ?>
            </td>
        </tr>
        <?php if (!empty($applied_filters)): ?>
        <tr>
            <td colspan="<?php echo $col_count; ?>" align="left" style="font-size:11px;">
                <?php echo htmlspecialchars(implode('   |   ', $applied_filters)); ?>
            </td>
        </tr>
        <?php endif; ?>
        <tr>
            <td colspan="<?php echo $col_count; ?>">&nbsp;</td>
        </tr>
        <tr>
            <th style="background-color:#dfe6ec; font-weight:bold; text-align:center;" align="center">No.</th>
            <th style="background-color:#dfe6ec; font-weight:bold; text-align:center;" align="center">W.No.</th>
            <th style="background-color:#dfe6ec; font-weight:bold; text-align:center;" align="center">Width (mm)</th>
            <th style="background-color:#dfe6ec; font-weight:bold; text-align:center;" align="center">X</th>
            <th style="background-color:#dfe6ec; font-weight:bold; text-align:center;" align="center">Height (mm)</th>
            <th style="background-color:#dfe6ec; font-weight:bold; text-align:left;" align="left">Description</th>
            <th style="background-color:#dfe6ec; font-weight:bold; text-align:right;" align="right">Rate (Rs.)</th>
            <th style="background-color:#dfe6ec; font-weight:bold; text-align:right;" align="right">Qty (Nos.)</th>
            <th style="background-color:#dfe6ec; font-weight:bold; text-align:right;" align="right">Value (Rs.)</th>
            <?php foreach ($billing_terms as $term): ?>
                <th style="background-color:#ecd9c4; font-weight:bold; text-align:right;" align="right"><?php echo htmlspecialchars(strtoupper($term['short_form'])); ?></th>
            <?php endforeach; ?>
            <th style="background-color:#dfe6ec; font-weight:bold; text-align:right;" align="right">Total</th>
        </tr>
    </thead>
    <tbody>
        <?php if (!empty($rows)): ?>
            <?php $i = 1; foreach ($rows as $row): ?>
                <tr>
                    <td align="center" style="text-align:center;"><?php echo $i++; ?></td>
                    <td align="center" style="text-align:center;"><?php echo htmlspecialchars($row['window_no']); ?></td>
                    <td align="center" style="text-align:center;"><?php echo (int)$row['width']; ?></td>
                    <td align="center" style="text-align:center;">X</td>
                    <td align="center" style="text-align:center;"><?php echo (int)$row['height']; ?></td>
                    <td align="left" style="text-align:left;"><?php echo htmlspecialchars($row['description']); ?></td>
                    <td align="right" style="text-align:right; mso-number-format:'\@';"><?php echo inr_format($row['rate']); ?></td>
                    <td align="right" style="text-align:right; mso-number-format:'0\.00';"><?php echo number_format($row['ordered'], 2, '.', ''); ?></td>
                    <td align="right" style="text-align:right; mso-number-format:'\@';"><?php echo inr_format($row['order_value']); ?></td>
                    <?php foreach ($billing_terms as $term): ?>
                        <td align="right" style="text-align:right; mso-number-format:'\@';"><?php echo inr_format($row['pending'][$term['id']] ?? 0, 0); ?></td>
                    <?php endforeach; ?>
                    <td align="right" style="text-align:right; mso-number-format:'\@';"><?php echo inr_format($row['pending_total'], 0); ?></td>
                </tr>
            <?php endforeach; ?>
            <tr>
                <td colspan="6" align="right" style="text-align:right; font-weight:bold; background-color:#f1f3f5;">Total</td>
                <td align="right" style="text-align:right; font-weight:bold; background-color:#f1f3f5;"></td>
                <td align="right" style="text-align:right; font-weight:bold; background-color:#f1f3f5; mso-number-format:'0\.00';"><?php echo number_format($report['totals']['ordered'], 2, '.', ''); ?></td>
                <td align="right" style="text-align:right; font-weight:bold; background-color:#f1f3f5; mso-number-format:'\@';"><?php echo inr_format($report['totals']['order_value']); ?></td>
                <?php foreach ($billing_terms as $term): ?>
                    <td align="right" style="text-align:right; font-weight:bold; background-color:#f1f3f5; mso-number-format:'\@';"><?php echo inr_format($report['totals']['pending'][$term['id']], 0); ?></td>
                <?php endforeach; ?>
                <td align="right" style="text-align:right; font-weight:bold; background-color:#f1f3f5; mso-number-format:'\@';"><?php echo inr_format($report['totals']['pending_total'], 0); ?></td>
            </tr>
        <?php else: ?>
            <tr>
                <td colspan="<?php echo $col_count; ?>" align="center">No work order selected or no data found.</td>
            </tr>
        <?php endif; ?>
    </tbody>
</table>
