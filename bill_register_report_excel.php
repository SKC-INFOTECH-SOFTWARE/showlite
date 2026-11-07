<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

$from_date     = isset($_GET['from_date']) ? $_GET['from_date'] : '';
$to_date       = isset($_GET['to_date']) ? $_GET['to_date'] : '';
$client_id     = isset($_GET['client_id']) ? (int)$_GET['client_id'] : '';
$site_id       = isset($_GET['site_id']) ? (int)$_GET['site_id'] : '';
$work_order_id = isset($_GET['work_order_id']) ? trim($_GET['work_order_id']) : '';
$bill_no       = isset($_GET['bill_no']) ? trim($_GET['bill_no']) : '';
$bill_through  = isset($_GET['bill_through']) ? trim($_GET['bill_through']) : '';

/*---------------- Company Details ----------------*/
$company = [];
$companyQry = $conn->query("SELECT company_name FROM company_details_master LIMIT 1");
if ($companyQry && $companyQry->num_rows) {
    $company = $companyQry->fetch_assoc();
}

/*---------------- Fetch Dynamic Names for Applied Filters ----------------*/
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

if ($work_order_id !== '' && $work_order_id !== 'direct') {
    $wStmt = $conn->prepare("SELECT work_order_no FROM work_orders WHERE work_order_id = ?");
    $wStmt->bind_param("i", (int)$work_order_id);
    $wStmt->execute();
    $wRes = $wStmt->get_result()->fetch_assoc();
    $filter_work_order_no = $wRes['work_order_no'] ?? '';
}

/*---------------- Build the "Applied Filters" line ----------------*/
$applied_filters = [];
if ($from_date !== '') $applied_filters[] = "From: " . date('d-m-Y', strtotime($from_date));
if ($to_date !== '') $applied_filters[] = "To: " . date('d-m-Y', strtotime($to_date));
if ($client_id > 0 && $filter_client_name !== '') $applied_filters[] = "Client: " . $filter_client_name;
if ($site_id > 0 && $filter_site_name !== '') $applied_filters[] = "Site: " . $filter_site_name;
if ($work_order_id === 'direct') $applied_filters[] = "Work Order: Direct (no work order)";
elseif ($work_order_id !== '' && $filter_work_order_no !== '') $applied_filters[] = "Work Order: " . $filter_work_order_no;
if ($bill_no !== '') $applied_filters[] = "Bill No: " . $bill_no;
if ($bill_through !== '') $applied_filters[] = "Bill Type: " . $bill_through;

/*---------------- Report Query ----------------*/
$sql = "SELECT
            be.bill_entry_id,
            be.bill_no,
            be.bill_date,
            be.bill_through,
            be.direct_order_no,
            be.subtotal_value,
            be.taxable_value_for_gst,
            be.cgst_value,
            be.sgst_value,
            be.igst_value,
            be.utgst_value,
            be.work_order_id,
            w.work_order_no,
            cm.name AS client_name,
            sm.site_name
        FROM bill_entries be
        LEFT JOIN work_orders w ON be.work_order_id = w.work_order_id
        LEFT JOIN client_master cm ON be.client_id = cm.client_id
        LEFT JOIN site_master sm ON be.site_id = sm.site_id
        WHERE 1=1";

$params = [];
$types = '';

if ($from_date) {
    $sql .= " AND be.bill_date >= ?";
    $params[] = $from_date;
    $types .= 's';
}
if ($to_date) {
    $sql .= " AND be.bill_date <= ?";
    $params[] = $to_date;
    $types .= 's';
}
if ($client_id) {
    $sql .= " AND be.client_id = ?";
    $params[] = $client_id;
    $types .= 'i';
}
if ($site_id) {
    $sql .= " AND be.site_id = ?";
    $params[] = $site_id;
    $types .= 'i';
}
if ($work_order_id === 'direct') {
    $sql .= " AND be.work_order_id IS NULL";
} elseif ($work_order_id !== '') {
    $sql .= " AND be.work_order_id = ?";
    $params[] = (int)$work_order_id;
    $types .= 'i';
}
if ($bill_no) {
    $sql .= " AND (be.bill_no LIKE ? OR be.direct_order_no LIKE ?)";
    $params[] = "%$bill_no%";
    $params[] = "%$bill_no%";
    $types .= 'ss';
}
if ($bill_through) {
    $sql .= " AND be.bill_through = ?";
    $params[] = $bill_through;
    $types .= 's';
}
$sql .= " ORDER BY be.bill_date DESC, be.bill_entry_id DESC";

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

// Build filename based on the date range filter
$filename = "bill_register_report";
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
                Bill Register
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
            <th style="background-color:#507596; color:#ffffff; font-weight:bold;" align="center">#</th>
            <th style="background-color:#507596; color:#ffffff; font-weight:bold;" align="center">Bill No</th>
            <th style="background-color:#507596; color:#ffffff; font-weight:bold;" align="center">Bill Date</th>
            <th style="background-color:#507596; color:#ffffff; font-weight:bold;" align="right">WC Basic Value</th>
            <th style="background-color:#507596; color:#ffffff; font-weight:bold;" align="right">Tax Total</th>
            <th style="background-color:#507596; color:#ffffff; font-weight:bold;" align="right">Bill Value</th>
            <th style="background-color:#507596; color:#ffffff; font-weight:bold;" align="center">Bill Type</th>
            <th style="background-color:#507596; color:#ffffff; font-weight:bold;" align="left">WO No</th>
            <th style="background-color:#507596; color:#ffffff; font-weight:bold;" align="left">Client</th>
            <th style="background-color:#507596; color:#ffffff; font-weight:bold;" align="left">Site</th>
        </tr>
    </thead>
    <tbody>
        <?php
        $i = 0;
        $total_basic = 0.0;
        $total_tax = 0.0;
        $total_bill_value = 0.0;
        while ($row = $result->fetch_assoc()) {
            $i++;
            $tax_total = (float)$row['cgst_value'] + (float)$row['sgst_value'] + (float)$row['igst_value'] + (float)$row['utgst_value'];
            $bill_value = (float)$row['taxable_value_for_gst'] + $tax_total;
            $total_basic += (float)$row['subtotal_value'];
            $total_tax += $tax_total;
            $total_bill_value += $bill_value;

            $is_direct = $row['bill_through'] === 'DIRECT';
            $bill_no_display = $is_direct ? ($row['direct_order_no'] ?: $row['bill_no']) : $row['bill_no'];
            $wo_no_display = $row['work_order_id'] ? $row['work_order_no'] : 'DIRECT';

            echo "<tr>
                <td align='center'>{$i}</td>
                <td align='center'>" . htmlspecialchars($bill_no_display) . "</td>
                <td align='center'>" . ($row['bill_date'] ? date('d/m/Y', strtotime($row['bill_date'])) : 'N/A') . "</td>
                <td align='right'>" . number_format((float)$row['subtotal_value'], 2, '.', '') . "</td>
                <td align='right'>" . number_format($tax_total, 2, '.', '') . "</td>
                <td align='right'>" . number_format($bill_value, 2, '.', '') . "</td>
                <td align='center'>" . htmlspecialchars($row['bill_through']) . "</td>
                <td align='left'>" . htmlspecialchars($wo_no_display) . "</td>
                <td align='left'>" . htmlspecialchars($row['client_name'] ?? '') . "</td>
                <td align='left'>" . htmlspecialchars($row['site_name'] ?? '') . "</td>
            </tr>";
        }
        $stmt->close();
        ?>
        <?php if ($i > 0): ?>
        <tr>
            <td colspan="3" align="right" style="font-weight:bold; background-color:#f1f3f5;">TOTAL</td>
            <td align="right" style="font-weight:bold; background-color:#f1f3f5;"><?php echo number_format($total_basic, 2, '.', ''); ?></td>
            <td align="right" style="font-weight:bold; background-color:#f1f3f5;"><?php echo number_format($total_tax, 2, '.', ''); ?></td>
            <td align="right" style="font-weight:bold; background-color:#f1f3f5;"><?php echo number_format($total_bill_value, 2, '.', ''); ?></td>
            <td colspan="4" style="background-color:#f1f3f5;"></td>
        </tr>
        <?php endif; ?>
    </tbody>
</table>
