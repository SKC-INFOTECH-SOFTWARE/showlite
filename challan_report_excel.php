<?php
// Set timezone to Indian Standard Time (the "Exported" time below)
date_default_timezone_set('Asia/Kolkata');

include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

$from_date           = isset($_GET['from_date']) ? $_GET['from_date'] : '';
$to_date             = isset($_GET['to_date']) ? $_GET['to_date'] : '';
require_once "./config/date_range.php"; [$from_date, $to_date] = report_date_range($from_date, $to_date);  // valid dates only, reversed range swapped
// Same values as the Work Order box on challan_report.php: a work_order_id, 'direct' (no work order) or '' (all).
$work_order_id = isset($_GET['work_order_id']) ? trim($_GET['work_order_id']) : '';
if ($work_order_id !== 'direct' && !ctype_digit($work_order_id)) $work_order_id = '';
$client_id           = isset($_GET['client_id']) ? (int)$_GET['client_id'] : '';
$site_id             = isset($_GET['site_id']) ? (int)$_GET['site_id'] : '';
$challan_related_to  = isset($_GET['challan_related_to']) ? trim($_GET['challan_related_to']) : '';
$challan_for_id      = isset($_GET['challan_for_id']) ? (int)$_GET['challan_for_id'] : '';
$sort_dir = (isset($_GET['sort_dir']) && strtolower($_GET['sort_dir']) === 'asc') ? 'ASC' : 'DESC';
/*---------------- Company Details ----------------*/
$company = [];
$companyQry = $conn->query("SELECT company_name FROM company_details_master LIMIT 1");
if ($companyQry && $companyQry->num_rows) {
    $company = $companyQry->fetch_assoc();
}

/*---------------- Fetch Dynamic Names for Applied Filters ----------------*/
$filter_client_name = '';
$filter_site_name = '';
$filter_challan_for_name = '';

$filter_work_order_no = '';
if ($work_order_id === 'direct') {
    $filter_work_order_no = 'Direct (no work order)';
} elseif ($work_order_id !== '') {
    $wo_id = (int)$work_order_id;
    $wStmt = $conn->prepare("SELECT work_order_no FROM work_orders WHERE work_order_id = ?");
    $wStmt->bind_param("i", $wo_id);
    $wStmt->execute();
    $wRes = $wStmt->get_result()->fetch_assoc();
    $filter_work_order_no = $wRes['work_order_no'] ?? '';
}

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

if ($challan_for_id > 0) {
    $fStmt = $conn->prepare("SELECT challan_for FROM challan_for_master WHERE challan_for_id = ?");
    $fStmt->bind_param("i", $challan_for_id);
    $fStmt->execute();
    $fRes = $fStmt->get_result()->fetch_assoc();
    $filter_challan_for_name = $fRes['challan_for'] ?? '';
}

/*---------------- Build the "Applied Filters" line (skipped entirely if none active) ----------------*/
$applied_filters = [];
if ($from_date !== '') $applied_filters[] = "From: " . date('d-m-Y', strtotime($from_date));
if ($to_date !== '') $applied_filters[] = "To: " . date('d-m-Y', strtotime($to_date));
if ($challan_related_to !== '') $applied_filters[] = "Related To: " . $challan_related_to;
if ($challan_for_id > 0 && $filter_challan_for_name !== '') $applied_filters[] = "Challan For: " . $filter_challan_for_name;
if ($filter_work_order_no !== '') $applied_filters[] = "W.O. No: " . $filter_work_order_no;
if ($client_id > 0 && $filter_client_name !== '') $applied_filters[] = "Client: " . $filter_client_name;
if ($site_id > 0 && $filter_site_name !== '') $applied_filters[] = "Site: " . $filter_site_name;

/*---------------- Report Query ----------------*/
$sql = "SELECT 
            c.challan_id,
            c.challan_date,
            c.challan_no,
            c.work_order_id,
            w.work_order_date,
            COALESCE(w.work_order_no, 'Direct') AS work_order_no,
            cm.name AS client_name,
            sm.site_name,
            cfm.challan_related_to,
            cfm.short_form
        FROM 
            challans c
            LEFT JOIN client_master cm ON c.client_id = cm.client_id
            LEFT JOIN site_master sm ON c.site_id = sm.site_id
            LEFT JOIN work_orders w ON c.work_order_id = w.work_order_id
            LEFT JOIN challan_for_master cfm ON c.challan_for_id = cfm.challan_for_id
        WHERE 1=1";

$params = [];
$types = '';

if ($from_date) {
    $sql .= " AND c.challan_date >= ?";
    $params[] = $from_date;
    $types .= 's';
}

if ($to_date) {
    $sql .= " AND c.challan_date <= ?";
    $params[] = $to_date;
    $types .= 's';
}

if ($work_order_id === 'direct') {
    $sql .= " AND c.work_order_id IS NULL";
} elseif ($work_order_id !== '') {
    $sql .= " AND c.work_order_id = ?";
    $params[] = (int)$work_order_id;
    $types .= 'i';
}

if ($client_id) {
    $sql .= " AND c.client_id = ?";
    $params[] = $client_id;
    $types .= 'i';
}

if ($site_id) {
    $sql .= " AND c.site_id = ?";
    $params[] = $site_id;
    $types .= 'i';
}

if ($challan_related_to) {
    $sql .= " AND cfm.challan_related_to = ?";
    $params[] = $challan_related_to;
    $types .= 's';
}

if ($challan_for_id) {
    $sql .= " AND c.challan_for_id = ?";
    $params[] = $challan_for_id;
    $types .= 'i';
}

$sql .= " ORDER BY c.challan_date $sort_dir, c.challan_no $sort_dir";

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

// Build filename based on the date range filter
$filename = "challan_report";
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
$col_count = 9;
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
                Challan Report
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
            <th style="background-color:#dfe6ec; font-weight:bold;" align="center">Challan Date</th>
            <th style="background-color:#dfe6ec; font-weight:bold;" align="center">Challan No</th>
            <th style="background-color:#dfe6ec; font-weight:bold;" align="left">Related To</th>
            <th style="background-color:#dfe6ec; font-weight:bold;" align="center">Challan For</th>
            <th style="background-color:#dfe6ec; font-weight:bold;" align="center">W.O. Date</th>
            <th style="background-color:#dfe6ec; font-weight:bold;" align="left">W.O. No</th>
            <th style="background-color:#dfe6ec; font-weight:bold;" align="left">Client Name</th>
            <th style="background-color:#dfe6ec; font-weight:bold;" align="left">Site Name</th>
        </tr>
    </thead>
    <tbody>
        <?php
        $i = 0;
        while ($row = $result->fetch_assoc()) {
            $i++;
            echo "<tr>
                <td align='center'>{$i}</td>
                <td align='center'>" . date('d/m/Y', strtotime($row['challan_date'])) . "</td>
                <td align='center'>" . htmlspecialchars($row['challan_no']) . "</td>
                <td align='left'>" . htmlspecialchars($row['challan_related_to']) . "</td>
                <td align='center'>" . htmlspecialchars($row['short_form']) . "</td>
                <td align='center'>" . ($row['work_order_date'] ? date('d/m/Y', strtotime($row['work_order_date'])) : 'N/A') . "</td>
                <td align='left'>" . htmlspecialchars($row['work_order_no']) . "</td>
                <td align='left'>" . htmlspecialchars($row['client_name']) . "</td>
                <td align='left'>" . htmlspecialchars($row['site_name']) . "</td>
            </tr>";
        }
        $stmt->close();
        ?>
    </tbody>
</table>