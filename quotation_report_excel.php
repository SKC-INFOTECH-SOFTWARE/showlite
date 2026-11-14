<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

$from_date      = isset($_GET['from_date']) ? $_GET['from_date'] : '';
$to_date        = isset($_GET['to_date']) ? $_GET['to_date'] : '';
require_once "./config/date_range.php"; [$from_date, $to_date] = report_date_range($from_date, $to_date);  // valid dates only, reversed range swapped
$quotation_no   = isset($_GET['quotation_no']) ? trim($_GET['quotation_no']) : '';
$client_id      = isset($_GET['client_id']) && $_GET['client_id'] !== '' ? (int)$_GET['client_id'] : '';
$site_id        = isset($_GET['site_id']) && $_GET['site_id'] !== '' ? (int)$_GET['site_id'] : '';
$quotation_type = isset($_GET['quotation_type']) ? trim($_GET['quotation_type']) : '';
$search_by      = isset($_GET['search_by']) ? trim($_GET['search_by']) : 'description';
$search_text    = isset($_GET['search_text']) ? trim($_GET['search_text']) : '';

/*---------------- Company Details ----------------*/
$company = [];
$companyQry = $conn->query("SELECT company_name FROM quotation_company_master LIMIT 1");
if ($companyQry && $companyQry->num_rows) {
    $company = $companyQry->fetch_assoc();
}

/*---------------- Fetch Dynamic Names for Applied Filters ----------------*/
$filter_client_name = '';
$filter_site_name = '';

if ($client_id > 0) {
    $cStmt = $conn->prepare("SELECT client_name FROM quotation_client_master WHERE client_id = ?");
    $cStmt->bind_param("i", $client_id);
    $cStmt->execute();
    $cRes = $cStmt->get_result()->fetch_assoc();
    $filter_client_name = $cRes['client_name'] ?? '';
}

if ($site_id > 0) {
    $sStmt = $conn->prepare("SELECT site_name FROM quotation_site_master WHERE site_id = ?");
    $sStmt->bind_param("i", $site_id);
    $sStmt->execute();
    $sRes = $sStmt->get_result()->fetch_assoc();
    $filter_site_name = $sRes['site_name'] ?? '';
}

$search_by_label_map = [
    'description'     => 'Description',
    'location'        => 'Location',
    'infill_material' => 'Infill Material',
];
$filter_search_by_label = $search_by_label_map[$search_by] ?? 'Description';

/*---------------- Build the "Applied Filters" line (skipped entirely if none active) ----------------*/
$applied_filters = [];
if ($from_date !== '') $applied_filters[] = "From: " . date('d-m-Y', strtotime($from_date));
if ($to_date !== '') $applied_filters[] = "To: " . date('d-m-Y', strtotime($to_date));
if ($quotation_no !== '') $applied_filters[] = "Quotation No: " . $quotation_no;
if ($client_id > 0 && $filter_client_name !== '') $applied_filters[] = "Client: " . $filter_client_name;
if ($site_id > 0 && $filter_site_name !== '') $applied_filters[] = "Site: " . $filter_site_name;
if ($quotation_type !== '') $applied_filters[] = "Type: " . ucfirst(strtolower($quotation_type));
if ($search_text !== '') $applied_filters[] = $filter_search_by_label . ": " . $search_text;

/*---------------- Report Query ----------------*/
$sql = "SELECT DISTINCT
            qm.quotation_id,
            qm.quotation_no,
            qm.quotation_date,
            qm.grand_total_amount,
            qm.quotation_type,
            cm.client_name,
            sm.site_name
        FROM quotation_master qm
        JOIN quotation_client_master cm ON qm.client_id = cm.client_id
        JOIN quotation_site_master sm ON qm.site_id = sm.site_id
        LEFT JOIN quotation_details qd ON qm.quotation_id = qd.quotation_id
        WHERE 1=1";

$params = [];
$types = '';

if ($from_date) {
    $sql .= " AND qm.quotation_date >= ?";
    $params[] = $from_date;
    $types .= 's';
}
if ($to_date) {
    $sql .= " AND qm.quotation_date <= ?";
    $params[] = $to_date;
    $types .= 's';
}
if ($quotation_no) {
    $sql .= " AND qm.quotation_no LIKE ?";
    $params[] = "%$quotation_no%";
    $types .= 's';
}
if ($client_id !== '') {
    $sql .= " AND qm.client_id = ?";
    $params[] = $client_id;
    $types .= 'i';
}
if ($site_id !== '') {
    $sql .= " AND qm.site_id = ?";
    $params[] = $site_id;
    $types .= 'i';
}
if ($quotation_type) {
    $sql .= " AND qm.quotation_type = ?";
    $params[] = $quotation_type;
    $types .= 's';
}
if ($search_text) {
    if ($search_by === 'location') {
        $sql .= " AND qd.location LIKE ?";
    } elseif ($search_by === 'infill_material') {
        $sql .= " AND qd.in_fill_material LIKE ?";
    } else {
        $sql .= " AND qd.type LIKE ?";
    }
    $params[] = "%$search_text%";
    $types .= 's';
}

$sql .= " ORDER BY qm.quotation_date DESC, qm.quotation_id DESC";

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

// Build filename based on the date range filter
$filename = "quotation_report";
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

// Total column count of the data table below - used to span the report-header rows
// across the full width so they read as a proper header block, not stray cells.
$col_count = 7;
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
                Quotation Report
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
            <th style="background-color:#dfe6ec; font-weight:bold;" align="center">#</th>
            <th style="background-color:#dfe6ec; font-weight:bold;" align="center">Date</th>
            <th style="background-color:#dfe6ec; font-weight:bold;" align="left">Quotation No</th>
            <th style="background-color:#dfe6ec; font-weight:bold;" align="right">Quotation Amount</th>
            <th style="background-color:#dfe6ec; font-weight:bold;" align="center">Type</th>
            <th style="background-color:#dfe6ec; font-weight:bold;" align="left">Client Name</th>
            <th style="background-color:#dfe6ec; font-weight:bold;" align="left">Site Name</th>
        </tr>
    </thead>
    <tbody>
        <?php
        $i = 0;
        $total_amount = 0;
        while ($row = $result->fetch_assoc()) {
            $i++;
            $total_amount += (float)$row['grand_total_amount'];
            echo "<tr>
                <td align='center'>{$i}</td>
                <td align='center'>" . date('d/m/Y', strtotime($row['quotation_date'])) . "</td>
                <td align='left'>" . htmlspecialchars($row['quotation_no']) . "</td>
                <td align='right'>" . number_format((float)$row['grand_total_amount'], 2) . "</td>
                <td align='center'>" . htmlspecialchars($row['quotation_type']) . "</td>
                <td align='left'>" . htmlspecialchars($row['client_name']) . "</td>
                <td align='left'>" . htmlspecialchars($row['site_name']) . "</td>
            </tr>";
        }
        $stmt->close();
        ?>
    </tbody>
    <tfoot>
        <tr>
            <td colspan="3" align="right" style="font-weight:bold; background-color:#f1f3f5;">Total</td>
            <td align="right" style="font-weight:bold; background-color:#f1f3f5;"><?php echo number_format($total_amount, 2); ?></td>
            <td colspan="3" style="background-color:#f1f3f5;"></td>
        </tr>
    </tfoot>
</table>
