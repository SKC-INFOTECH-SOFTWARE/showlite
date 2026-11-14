<?php
date_default_timezone_set('Asia/Kolkata');

include "./config/db.php";
include "./config/session.php";

// Same filters as report_money_receipt.php
$start_date           = $_GET['start_date'] ?? '';
$end_date             = $_GET['end_date'] ?? '';
require_once "./config/date_range.php"; [$start_date, $end_date] = report_date_range($start_date, $end_date);  // valid dates only, reversed range swapped
$received_from_search = trim($_GET['received_from_search'] ?? '');

// Company details for the header block (matches report_money_receipt_print.php)
$company = [];
$companyQry = $conn->query("SELECT company_name, email, phone_no FROM company_details_master LIMIT 1");
if ($companyQry && $companyQry->num_rows) {
    $company = $companyQry->fetch_assoc();
}

$sql = "SELECT id, received_from, sum_of_rupees, draft_cheque_no, receipt_date, drawn_on_bank, branch, on_account_of, rupees
        FROM money_receipt
        WHERE 1=1";

$params = [];
$types  = '';

if ($start_date) {
    $sql .= " AND receipt_date >= ?";
    $params[] = $start_date;
    $types   .= 's';
}

if ($end_date) {
    $sql .= " AND receipt_date <= ?";
    $params[] = $end_date;
    $types   .= 's';
}

if ($received_from_search !== '') {
    // Names are stored HTML-escaped, so search the escaped form.
    $sql .= " AND received_from LIKE ?";
    $params[] = "%" . htmlspecialchars($received_from_search) . "%";
    $types   .= 's';
}

$sql .= " ORDER BY receipt_date ASC, id ASC";

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

// Values were saved HTML-escaped; output them as typed (escaped once).
$mr_text = fn($v) => htmlspecialchars(htmlspecialchars_decode((string)$v, ENT_QUOTES));

// Build filename based on the date range filter
$filename = "money_receipt_report";
if ($start_date && $end_date) {
    $filename .= "_" . date('d-m-Y', strtotime($start_date)) . "_to_" . date('d-m-Y', strtotime($end_date));
} elseif ($start_date) {
    $filename .= "_from_" . date('d-m-Y', strtotime($start_date));
} elseif ($end_date) {
    $filename .= "_upto_" . date('d-m-Y', strtotime($end_date));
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
        <td colspan="4" align="right" style="font-size:12px; font-weight:bold;">Money Receipt Report<br><span style="font-weight:normal;"><?php echo date("d/m/Y h:i A"); ?></span></td>
    </tr>
    <tr><td colspan="10" style="font-size:6px;">&nbsp;</td></tr>
</table>
<table border="1" style="font-size:12px; font-family:Arial, Helvetica, sans-serif; border-collapse:collapse;">
    <thead>
        <tr style="font-weight:bold;">
            <th style="font-size:12px; background-color:#dfe6ec;">SL.NO.</th>
            <th style="font-size:12px; background-color:#dfe6ec;">RECEIPT ID</th>
            <th style="font-size:12px; background-color:#dfe6ec;">RECEIPT DATE</th>
            <th style="font-size:12px; background-color:#dfe6ec;">RECEIVED FROM</th>
            <th style="font-size:12px; background-color:#dfe6ec;">SUM OF RUPEES</th>
            <th style="font-size:12px; background-color:#dfe6ec;">DRAFT/CHEQUE NO</th>
            <th style="font-size:12px; background-color:#dfe6ec;">DRAWN ON BANK</th>
            <th style="font-size:12px; background-color:#dfe6ec;">BRANCH</th>
            <th style="font-size:12px; background-color:#dfe6ec;">ON ACCOUNT OF</th>
            <th style="font-size:12px; background-color:#dfe6ec;">AMOUNT(Rs.)</th>
        </tr>
    </thead>
    <tbody>
        <?php
        $i = 0;
        $total = 0;

        while ($row = $result->fetch_assoc()) {
            $i++;
            $amount = str_replace(',', '', htmlspecialchars_decode((string)$row['rupees'], ENT_QUOTES));
            $is_num = is_numeric($amount);
            $total += $is_num ? (float)$amount : 0;

            // Cheque numbers as text, so Excel keeps leading zeros
            echo "<tr>
                <td align='center' style='font-size:12px;'>{$i}</td>
                <td align='center' style='font-size:12px;'>" . (int)$row['id'] . "</td>
                <td style='font-size:12px;'>" . ($row['receipt_date'] ? date('d/m/Y', strtotime($row['receipt_date'])) : '') . "</td>
                <td style='font-size:12px;'>" . $mr_text($row['received_from']) . "</td>
                <td style='font-size:12px;'>" . $mr_text($row['sum_of_rupees']) . "</td>
                <td style='font-size:12px; mso-number-format:\"\\@\";'>" . $mr_text($row['draft_cheque_no']) . "</td>
                <td style='font-size:12px;'>" . $mr_text($row['drawn_on_bank']) . "</td>
                <td style='font-size:12px;'>" . $mr_text($row['branch']) . "</td>
                <td style='font-size:12px;'>" . $mr_text($row['on_account_of']) . "</td>
                <td align='right' style='font-size:12px;'>" . ($is_num ? number_format((float)$amount, 2, '.', '') : $mr_text($row['rupees'])) . "</td>
            </tr>";
        }
        $stmt->close();
        ?>
    </tbody>
    <tfoot>
        <tr style="font-weight:bold;">
            <td colspan="9" align="right" style="font-size:12px; background-color:#f1f3f5;">TOTAL</td>
            <td align="right" style="font-size:12px; background-color:#f1f3f5;"><?php echo number_format($total, 2, '.', ''); ?></td>
        </tr>
    </tfoot>
</table>
