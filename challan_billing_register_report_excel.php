<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

$from_date          = isset($_GET['from_date']) ? $_GET['from_date'] : '';
$to_date            = isset($_GET['to_date']) ? $_GET['to_date'] : '';
$client_id          = isset($_GET['client_id']) ? (int)$_GET['client_id'] : '';
$site_id            = isset($_GET['site_id']) ? (int)$_GET['site_id'] : '';
$work_order_no      = isset($_GET['work_order_no']) ? trim($_GET['work_order_no']) : '';
$challan_for_id     = isset($_GET['challan_for_id']) ? (int)$_GET['challan_for_id'] : '';
$challan_no         = isset($_GET['challan_no']) ? trim($_GET['challan_no']) : '';
$bill_no            = isset($_GET['bill_no']) ? trim($_GET['bill_no']) : '';
$status_filter      = in_array($_GET['status'] ?? '', ['done', 'pending'], true) ? $_GET['status'] : 'all';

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

/*---------------- Build the "Applied Filters" line ----------------*/
$applied_filters = [];
if ($from_date !== '') $applied_filters[] = "From: " . date('d-m-Y', strtotime($from_date));
if ($to_date !== '') $applied_filters[] = "To: " . date('d-m-Y', strtotime($to_date));
if ($client_id > 0 && $filter_client_name !== '') $applied_filters[] = "Client: " . $filter_client_name;
if ($site_id > 0 && $filter_site_name !== '') $applied_filters[] = "Site: " . $filter_site_name;
if ($work_order_no !== '') $applied_filters[] = "Work Order: " . $work_order_no;
if ($challan_for_id > 0 && $filter_challan_for_name !== '') $applied_filters[] = "Challan For: " . $filter_challan_for_name;
if ($challan_no !== '') $applied_filters[] = "Challan No: " . $challan_no;
if ($bill_no !== '') $applied_filters[] = "Bill No: " . $bill_no;

/*---------------- Report Query ----------------*/
$sql = "SELECT
            c.challan_id,
            c.challan_no,
            c.challan_date,
            cfm.challan_related_to,
            cfm.short_form,
            CASE
                WHEN cfm.challan_related_to = 'OTHERS' AND cfm.short_form = 'SC' THEN 'OTHERS/SCRAP'
                ELSE cfm.challan_related_to
            END AS type,
            be.bill_through,
            be.bill_entry_id,
            be.bill_no,
            be.direct_order_no,
            be.bill_date,
            COALESCE(w.work_order_no, 'Direct') AS work_order_no,
            cm.name AS client_name,
            sm.site_name,
            w.work_order_id,
            bedc.challan_no AS direct_challan_no
        FROM
            challans c
            LEFT JOIN client_master cm ON c.client_id = cm.client_id
            LEFT JOIN site_master sm ON c.site_id = sm.site_id
            LEFT JOIN work_orders w ON c.work_order_id = w.work_order_id
            LEFT JOIN challan_for_master cfm ON c.challan_for_id = cfm.challan_for_id
            LEFT JOIN bill_summary_challan bsc ON c.challan_id = bsc.challan_id
                LEFT JOIN bill_summary bswoc ON bswoc.bill_summary_id = bsc.bill_summary_id
            LEFT JOIN bill_entry_direct_challan bedc ON c.challan_no = bedc.challan_no
            LEFT JOIN bill_entries be ON (bswoc.bill_entry_id = be.bill_entry_id OR bedc.bill_entry_id = be.bill_entry_id)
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
if ($work_order_no) {
    $sql .= " AND (w.work_order_no LIKE ? OR (c.work_order_id IS NULL AND ? = 'Direct'))";
    $params[] = "%$work_order_no%";
    $params[] = $work_order_no;
    $types .= 'ss';
}
if ($challan_for_id) {
    $sql .= " AND c.challan_for_id = ?";
    $params[] = $challan_for_id;
    $types .= 'i';
}
if ($challan_no) {
    $sql .= " AND c.challan_no LIKE ?";
    $params[] = "%$challan_no%";
    $types .= 's';
}
if ($bill_no) {
    $sql .= " AND (be.bill_no LIKE ? OR be.direct_order_no LIKE ?)";
    $params[] = "%$bill_no%";
    $params[] = "%$bill_no%";
    $types .= 'ss';
}
if ($status_filter === 'done') {
    $sql .= " AND (be.bill_no IS NOT NULL OR be.direct_order_no IS NOT NULL)";
} elseif ($status_filter === 'pending') {
    $sql .= " AND be.bill_no IS NULL AND be.direct_order_no IS NULL AND bedc.challan_no IS NULL";
}
$sql .= " ORDER BY c.challan_date, c.challan_no DESC";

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
            <th style="background-color:#dfe6ec; font-weight:bold;" align="center">Challan No</th>
            <th style="background-color:#dfe6ec; font-weight:bold;" align="center">Challan Type</th>
            <th style="background-color:#dfe6ec; font-weight:bold;" align="center">Bill Through</th>
            <th style="background-color:#dfe6ec; font-weight:bold;" align="center">Bill No</th>
            <th style="background-color:#dfe6ec; font-weight:bold;" align="center">Bill Date</th>
            <th style="background-color:#dfe6ec; font-weight:bold;" align="left">WO No</th>
            <th style="background-color:#dfe6ec; font-weight:bold;" align="left">Client</th>
            <th style="background-color:#dfe6ec; font-weight:bold;" align="left">Site</th>
        </tr>
    </thead>
    <tbody>
        <?php
        $i = 0;
        while ($row = $result->fetch_assoc()) {
            $i++;
            $has_bill = !empty($row['bill_no']) || !empty($row['direct_order_no']);
            $is_direct = $row['bill_through'] === 'DIRECT';
            $bill_no_display = $has_bill ? ($is_direct ? $row['direct_order_no'] : $row['bill_no']) : 'Pending';
            $wo_no_display = $row['work_order_id'] ? $row['work_order_no'] : 'DIRECT';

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
