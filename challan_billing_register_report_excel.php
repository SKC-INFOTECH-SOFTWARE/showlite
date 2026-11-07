<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

// Filters: cleaned and shared with the report page (config/challan_register_filters.php).
require_once "./config/challan_register_filters.php";
$filters = challan_register_filters_from_request($_GET);
$from_date       = $filters['from_date'];
$to_date         = $filters['to_date'];
$client_id       = $filters['client_id'];
$site_id         = $filters['site_id'];
$work_order_id   = $filters['work_order_id'];
$direct_order_no = $filters['direct_order_no'];
$challan_for_id  = $filters['challan_for_id'];
$challan_no      = $filters['challan_no'];
$bill_no         = $filters['bill_no'];
$status_filter   = $filters['status'];
$sort_dir        = (isset($_GET['sort_dir']) && strtolower($_GET['sort_dir']) === 'asc') ? 'ASC' : 'DESC';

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
    $fStmt = $conn->prepare("SELECT short_form FROM challan_for_master WHERE challan_for_id = ?");
    $fStmt->bind_param("i", $challan_for_id);
    $fStmt->execute();
    $fRes = $fStmt->get_result()->fetch_assoc();
    $filter_challan_for_name = $fRes['short_form'] ?? '';
}

$filter_work_order_name = '';
if ($work_order_id === 'direct') {
    $filter_work_order_name = 'Direct challans (no work order)';
} elseif ($work_order_id !== '') {
    $wo_id_int = (int)$work_order_id;
    $wStmt = $conn->prepare("SELECT work_order_no FROM work_orders WHERE work_order_id = ?");
    $wStmt->bind_param("i", $wo_id_int);
    $wStmt->execute();
    $wRes = $wStmt->get_result()->fetch_assoc();
    $filter_work_order_name = $wRes['work_order_no'] ?? '';
}
/*---------------- Build the "Applied Filters" line ----------------*/
$applied_filters = [];
if ($from_date !== '') $applied_filters[] = "From: " . date('d-m-Y', strtotime($from_date));
if ($to_date !== '') $applied_filters[] = "To: " . date('d-m-Y', strtotime($to_date));
if ($client_id > 0 && $filter_client_name !== '') $applied_filters[] = "Client: " . $filter_client_name;
if ($site_id > 0 && $filter_site_name !== '') $applied_filters[] = "Site: " . $filter_site_name;
if ($filter_work_order_name !== '') $applied_filters[] = "Work Order: " . $filter_work_order_name;
if ($direct_order_no !== '') $applied_filters[] = "Direct Order No.: " . $direct_order_no;
if ($challan_for_id > 0 && $filter_challan_for_name !== '') $applied_filters[] = "Challan For: " . $filter_challan_for_name;
if ($challan_no !== '') $applied_filters[] = "Challan No.: " . $challan_no;
if ($bill_no !== '') $applied_filters[] = "Bill No.: " . $bill_no;
if ($status_filter !== 'all') $applied_filters[] = "Status: " . ($status_filter === 'done' ? 'Done (billed)' : 'Pending (not billed)');

/*---------------- Report Query ----------------*/
[$sql, $types, $params] = challan_register_report_query($filters, $sort_dir);
$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

// Build filename based on the date range filter
$filename = "challan_billing_register_report";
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
$col_count = 10;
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
                Challan Billing Report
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
            <th style="background-color:#dfe6ec; font-weight:bold;" align="center">Challan No.</th>
            <th style="background-color:#dfe6ec; font-weight:bold;" align="center">Challan Type</th>
            <th style="background-color:#dfe6ec; font-weight:bold;" align="center">Bill Through</th>
            <th style="background-color:#dfe6ec; font-weight:bold;" align="center">Bill No.</th>
            <th style="background-color:#dfe6ec; font-weight:bold;" align="center">Bill Date</th>
            <th style="background-color:#dfe6ec; font-weight:bold;" align="left">WO No.</th>
            <th style="background-color:#dfe6ec; font-weight:bold;" align="left">Client</th>
            <th style="background-color:#dfe6ec; font-weight:bold;" align="left">Site</th>
        </tr>
    </thead>
    <tbody>
        <?php
        $i = 0;
        while ($row = $result->fetch_assoc()) {
            $i++;
            $bill_no_display = challan_register_bill_text($row);
            $wo_no_display = challan_register_wo_text($row);

            echo "<tr>
                <td align='center'>{$i}</td>
                <td align='center'>" . date('d/m/Y', strtotime($row['challan_date'])) . "</td>
                <td align='center'>" . htmlspecialchars($row['challan_no']) . "</td>
                <td align='center'>" . htmlspecialchars($row['type']) . "</td>
                <td align='center'>" . ($row['bill_through'] ? htmlspecialchars($row['bill_through']) : 'N/A') . "</td>
                <td align='center'>" . htmlspecialchars($bill_no_display) . "</td>
                <td align='center'>" . ($row['bill_date'] ? date('d/m/Y', strtotime($row['bill_date'])) : 'N/A') . "</td>
                <td align='left'>" . htmlspecialchars($wo_no_display) . "</td>
                <td align='left'>" . htmlspecialchars($row['client_name'] ?? '') . "</td>
                <td align='left'>" . htmlspecialchars($row['site_name'] ?? '') . "</td>
            </tr>";
        }
        $stmt->close();
        ?>
    </tbody>
</table>
