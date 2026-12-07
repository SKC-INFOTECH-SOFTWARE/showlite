<?php
// Set timezone to Indian Standard Time
date_default_timezone_set('Asia/Kolkata');

include "./config/db.php";
include "./config/session.php";

// Filter variables
$from_date     = isset($_GET['from_date'])     ? $_GET['from_date']     : '';
$to_date       = isset($_GET['to_date'])       ? $_GET['to_date']       : '';
require_once "./config/date_range.php"; [$from_date, $to_date] = report_date_range($from_date, $to_date);  // valid dates only, reversed range swapped
$client_id     = isset($_GET['client_id'])     ? (int)$_GET['client_id']   : 0;
$site_id       = isset($_GET['site_id'])       ? (int)$_GET['site_id']     : 0;
$work_order_id = isset($_GET['work_order_id']) ? (int)$_GET['work_order_id'] : 0;

// Redirect or kill if direct required keys are missing
if (!$client_id || !$site_id || !$work_order_id) {
    die("Error: Client, Site, and Work Order are mandatory parameters to generate this printable report matrix.");
}

/*---------------- Company Info Lookup ----------------*/
$company = [];
$companyQry = $conn->query("SELECT company_name, email, phone_no FROM company_details_master LIMIT 1");
if ($companyQry && $companyQry->num_rows) {
    $company = $companyQry->fetch_assoc();
}

/*---------------- Filter Descriptions Lookup ----------------*/
$client_name = '';
$site_name   = '';
$work_order_no = '';

$tmp = $conn->prepare("SELECT name FROM client_master WHERE client_id = ?");
$tmp->bind_param("i", $client_id);
$tmp->execute();
$row = $tmp->get_result()->fetch_assoc();
$client_name = $row['name'] ?? '';
$tmp->close();

$tmp = $conn->prepare("SELECT site_name FROM site_master WHERE site_id = ?");
$tmp->bind_param("i", $site_id);
$tmp->execute();
$row = $tmp->get_result()->fetch_assoc();
$site_name = $row['site_name'] ?? '';
$tmp->close();

$tmp = $conn->prepare("SELECT work_order_no FROM work_orders WHERE work_order_id = ?");
$tmp->bind_param("i", $work_order_id);
$tmp->execute();
$row = $tmp->get_result()->fetch_assoc();
$work_order_no = $row['work_order_no'] ?? '';
$tmp->close();

// FR/SH column is removed to match summary_of_work_done.php:
// FRAME = pure FR (id=1) + FR/SH (id=3).
// SHUTTER = pure SH (id=2) + FR/SH (id=3).
if (!empty($from_date) || !empty($to_date)) {
    // either date may be given on its own: dispatch is counted from / up to that day
    $date_cond = ''; $date_types = ''; $date_params = [];
    if (!empty($from_date)) { $date_cond .= ' AND c.challan_date >= ?'; $date_types .= 's'; $date_params[] = $from_date; }
    if (!empty($to_date))   { $date_cond .= ' AND c.challan_date <= ?'; $date_types .= 's'; $date_params[] = $to_date; }
    $sql = "SELECT
                wod.window_no,
                wod.width,
                wod.height,
                wod.description,
                wod.quantity AS order_qty,
                COALESCE(SUM(CASE WHEN c.challan_for_id IN (1,3) THEN cd.this_challan ELSE 0 END), 0) AS frame,
                COALESCE(SUM(CASE WHEN c.challan_for_id IN (2,3) THEN cd.this_challan ELSE 0 END), 0) AS shutter,
                COALESCE(SUM(CASE WHEN c.challan_for_id IN (4,6) THEN cd.this_challan ELSE 0 END), 0) AS glass,
                COALESCE(SUM(CASE WHEN c.challan_for_id = 31     THEN cd.this_challan ELSE 0 END), 0) AS erection,
                COALESCE(SUM(CASE WHEN c.challan_for_id = 32     THEN cd.this_challan ELSE 0 END), 0) AS glazing,
                COALESCE(SUM(CASE WHEN c.challan_for_id = 33     THEN cd.this_challan ELSE 0 END), 0) AS completion
            FROM work_order_details wod
            LEFT JOIN work_order_details wod_lineage
                ON wod_lineage.parent_detail_id = wod.parent_detail_id
            LEFT JOIN challan_details cd ON cd.work_order_detail_id = wod_lineage.work_order_detail_id
            LEFT JOIN challans c ON cd.challan_id = c.challan_id
                {$date_cond}
            WHERE wod.work_order_id = ?
            AND wod.is_active = 1
            AND wod.row_type = 'ITEM'
            GROUP BY wod.work_order_detail_id, wod.window_no, wod.width, wod.height, wod.description, wod.quantity
            ORDER BY wod.work_order_detail_id ASC";
    $param_types = $date_types . "i";
    $params = array_merge($date_params, [$work_order_id]);
} else {
    // No date filter: read from stored tracking columns directly.
    $sql = "SELECT
                wod.window_no,
                wod.width,
                wod.height,
                wod.description,
                wod.quantity AS order_qty,
                wod.frame_dispatched       AS frame,
                wod.shutter_dispatched     AS shutter,
                wod.glass_dispatched       AS glass,
                wod.erection_dispatched    AS erection,
                wod.glassfixing_dispatched AS glazing,
                wod.completion_dispatched  AS completion
            FROM work_order_details wod
            WHERE wod.work_order_id = ?
            AND wod.is_active = 1
            AND wod.row_type = 'ITEM'
            ORDER BY wod.work_order_detail_id ASC";
    $param_types = "i";
    $params = [$work_order_id];
}

$stmt = $conn->prepare($sql);
$stmt->bind_param($param_types, ...$params);
$stmt->execute();
$result = $stmt->get_result();
$rows = $result->fetch_all(MYSQLI_ASSOC);

// Completion comes straight from Site Work / Completion challans (challan_for_id = 33)
// via the query above - it is not derived from erection/glazing.
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Summary of Work Done Print Summary</title>
    <style>
        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 11px;
            color: #000;
            background-color: #fff;
            margin: 20px;
            line-height: 1.3;
        }

        /* Top Meta Blocks */
        .header-table {
            width: 100%;
            border-collapse: collapse;
            border: none;
            margin-bottom: 15px;
        }
        .header-table td {
            border: none;
            padding: 0;
            vertical-align: top;
        }
        .company-title {
            font-size: 15px;
            font-weight: bold;
            text-transform: uppercase;
            margin: 0 0 4px 0;
        }
        .company-info {
            font-size: 11px;
            color: #222;
        }
        .report-meta-box {
            text-align: right;
        }
        .print-btn-container {
            margin-bottom: 8px;
        }
        .print-btn-container button {
            background-color: #0d6efd;
            color: #fff;
            border: 1px solid #0d6efd;
            padding: 6px 14px;
            font-size: 12px;
            font-weight: bold;
            border-radius: 4px;
            cursor: pointer;
        }
        .print-btn-container button:hover {
            background-color: #0b5ed7;
        }

        /* Filter Summary Context Box */
        .filter-section {
            border: 1px double #000;
            padding: 8px;
            margin-bottom: 15px;
            background-color: #fafafa;
        }
        .filter-section-title {
            font-size: 10px;
            font-weight: bold;
            text-transform: uppercase;
            margin: 0 0 6px 0;
            border-bottom: 1px solid #000;
            padding-bottom: 2px;
        }
        .filter-grid {
            display: table;
            width: 100%;
        }
        .filter-row {
            display: table-row;
        }
        .filter-item {
            display: table-cell;
            padding-right: 15px;
            font-size: 11px;
        }

        /* Print Report Summary Layout Matrix */
        .data-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }
        .data-table th, 
        .data-table td {
            border: 1px solid #aaa;
            padding: 3px 2px;
            font-size: 11px;
            vertical-align: middle;
        }
        .data-table th {
            border: 1px solid #ccc !important;
            font-weight: bold;
            text-align: center;
            font-size: 10px;
            text-transform: uppercase;
            color: #000 !important;
        }

        /* Top header row colors */
        .data-table thead th.grp-info    { background-color: #8a92a0 !important; color: #fff !important; }
        .data-table thead th.grp-order   { background-color: #6ea8fe !important; }
        .data-table thead th.grp-frame   { background-color: #e08a8f !important; }
        .data-table thead th.grp-shutter { background-color: #e08a8f !important; }
        .data-table thead th.grp-glass   { background-color: #e08a8f !important; }
        .data-table thead th.grp-erect   { background-color: #7cc4a0 !important; }
        .data-table thead th.grp-glaze   { background-color: #7cc4a0 !important; }
        .data-table thead th.grp-comp    { background-color: #7cc4a0 !important; }

        /* Second header row colors */
        .data-table thead th.sub-info    { background-color: #a3a9b4 !important; }
        .data-table thead th.sub-order   { background-color: #9ec5fe !important; }
        .data-table thead th.sub-frame   { background-color: #eaacaf !important; }
        .data-table thead th.sub-shutter { background-color: #eaacaf !important; }
        .data-table thead th.sub-glass   { background-color: #eaacaf !important; }
        .data-table thead th.sub-erect   { background-color: #a3d7bb !important; }
        .data-table thead th.sub-glaze   { background-color: #a3d7bb !important; }
        .data-table thead th.sub-comp    { background-color: #a3d7bb !important; }

        .data-table tbody tr:nth-child(even) td { filter: brightness(0.95); }

        /* Group Colors matching summary_of_work_done.php */
        .bg-gray  { background-color: #f2f2f2 !important; }
        .bg-blue  { background-color: #e7f0ff !important; }
        .bg-red   { background-color: #fcebec !important; }
        .bg-green { background-color: #e6f4ec !important; }

        /* Alignment styles */
        .text-center { text-align: center !important; }
        .text-left   { text-align: left !important; }
        .text-right  { text-align: right !important; }
        .fw-bold     { font-weight: bold !important; }

        /* Document Output Directives */
        @media print {
            body { margin: 0; }
            .print-btn-container { display: none; }
            .filter-section { background-color: #fff; }
            /* Force exact background render rules across layout printing */
            th, td { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }

        /* Company name / report name / time block: it is the <thead> of this wrapper table, so the browser
           repeats it at the top of every printed page (the report itself sits in the <tbody>). */
        .page-frame { width: 100%; border-collapse: collapse; border: none; }
        .page-frame > thead > tr > td,
        .page-frame > tbody > tr > td { border: none; padding: 0; vertical-align: top; text-align: left; background: none; }
        .page-frame > tbody > tr { page-break-inside: auto; break-inside: auto; }
    </style>
</head>
<body>

<table class="page-frame"><thead><tr><td>
    <table class="header-table">
        <tr>
            <td>
                <div class="company-title">
                    <img src="./dist/assets/img/logo.jpg" alt="Company Logo" style="height: 30px; vertical-align: middle; margin-right: 10px;">
                    <?php echo htmlspecialchars($company['company_name'] ?? 'COMPANY NAME'); ?>
                </div>
            </td>
            <td class="report-meta-box">
                <div class="print-btn-container">
                    <button onclick="window.print()">PRINT</button>
                </div>
                <div class="company-info">
                    <strong>Summary of Work Done</strong>
                    <br>
                    <?php echo date("d-m-Y h:i:s A"); ?>
                </div>
            </td>
        </tr>
    </table>

</td></tr></thead>
<tbody><tr><td>

    <div class="filter-section">
        <div class="filter-grid">
            <div class="filter-row">
                <div class="filter-item"><strong>Client:</strong> <?php echo htmlspecialchars($client_name); ?></div>
                <div class="filter-item"><strong>Site:</strong> <?php echo htmlspecialchars($site_name); ?></div>
                <div class="filter-item"><strong>Work Order No:</strong> <?php echo htmlspecialchars($work_order_no); ?></div>
                <?php if (!empty($from_date) || !empty($to_date)): ?>
                    <div class="filter-item"><strong>Timeline Range:</strong> <?php echo report_period_text($from_date, $to_date); ?></div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <table class="data-table">
        <colgroup>
            <col style="width:3%">
            <col style="width:8%">
            <col style="width:5%">
            <col style="width:2%">
            <col style="width:5%">
            <col style="width:27%">
            <col style="width:7%">
            <col style="width:7%">
            <col style="width:7%">
            <col style="width:7%">
            <col style="width:7%">
            <col style="width:7%">
            <col style="width:7%">
        </colgroup>
        <thead>
            <tr>
                <th colspan="6" class="grp-info"></th>
                <th colspan="1" class="grp-order">ORDER</th>
                <th colspan="1" class="grp-frame">FRAME</th>
                <th colspan="1" class="grp-shutter">SHUTTER</th>
                <th colspan="1" class="grp-glass">GLASS</th>
                <th colspan="1" class="grp-erect">ERECTION</th>
                <th colspan="1" class="grp-glaze">GLAZING</th>
                <th colspan="1" class="grp-comp">COMPLETION</th>
            </tr>
            <tr>
                <th class="sub-info">NO.</th>
                <th class="sub-info">WINDOW NO</th>
                <th class="sub-info">WIDTH<br><span style="text-transform:none">(mm)</span></th>
                <th class="sub-info">X</th>
                <th class="sub-info">HEIGHT<br><span style="text-transform:none">(mm)</span></th>
                <th class="sub-info">DESCRIPTION</th>
                <th class="sub-order">QTY</th>
                <th class="sub-frame">DLVD.</th>
                <th class="sub-shutter">DLVD.</th>
                <th class="sub-glass">DLVD.</th>
                <th class="sub-erect">DONE</th>
                <th class="sub-glaze">DONE</th>
                <th class="sub-comp">DONE</th>
            </tr>
        </thead>
        <tbody>
            <?php
            $no = 1;
            $total_order_qty = $total_frame = $total_shutter = $total_glass = 0;
            $total_erection  = $total_glazing = $total_completion = 0;

            if (empty($rows)): 
            ?>
                <tr>
                    <td colspan="13" class="text-center" style="padding: 15px;">No structural work summary transaction details matched the criteria.</td>
                </tr>
            <?php 
            else:
                foreach ($rows as $row):
                    $total_order_qty     += (float)$row['order_qty'];
                    $total_frame         += (float)$row['frame'];
                    $total_shutter       += (float)$row['shutter'];
                    $total_glass         += (float)$row['glass'];
                    $total_erection      += (float)$row['erection'];
                    $total_glazing       += (float)$row['glazing'];
                    $total_completion    += (float)$row['completion'];
            ?>
                <tr>
                    <td class="text-center bg-gray"><?php echo $no++; ?></td>
                    <td class="text-center bg-gray"><?php echo htmlspecialchars($row['window_no']); ?></td>
                    <td class="text-center bg-gray"><?php echo (int)$row['width']; ?></td>
                    <td class="text-center bg-gray">X</td>
                    <td class="text-center bg-gray"><?php echo (int)$row['height']; ?></td>
                    <td class="text-left bg-gray"><?php echo htmlspecialchars($row['description']); ?></td>
                    
                    <td class="text-center bg-blue"><?php echo number_format((float)$row['order_qty'], 2, '.', ''); ?></td>
                    
                    <td class="text-center bg-red"><?php echo number_format((float)$row['frame'], 2, '.', ''); ?></td>
                    <td class="text-center bg-red"><?php echo number_format((float)$row['shutter'], 2, '.', ''); ?></td>
                    <td class="text-center bg-red"><?php echo number_format((float)$row['glass'], 2, '.', ''); ?></td>
                    
                    <td class="text-center bg-green"><?php echo number_format((float)$row['erection'], 2, '.', ''); ?></td>
                    <td class="text-center bg-green"><?php echo number_format((float)$row['glazing'], 2, '.', ''); ?></td>
                    <td class="text-center bg-green"><?php echo number_format((float)$row['completion'], 2, '.', ''); ?></td>
                </tr>
            <?php 
                endforeach; 
            endif; 
            ?>
        </tbody>
        <tfoot>
            <tr class="fw-bold">
                <td colspan="6" class="text-right bg-gray">TOTAL</td>
                <td class="text-center bg-blue"><?php echo number_format($total_order_qty, 2, '.', ''); ?></td>
                <td class="text-center bg-red"><?php echo number_format($total_frame, 2, '.', ''); ?></td>
                <td class="text-center bg-red"><?php echo number_format($total_shutter, 2, '.', ''); ?></td>
                <td class="text-center bg-red"><?php echo number_format($total_glass, 2, '.', ''); ?></td>
                <td class="text-center bg-green"><?php echo number_format($total_erection, 2, '.', ''); ?></td>
                <td class="text-center bg-green"><?php echo number_format($total_glazing, 2, '.', ''); ?></td>
                <td class="text-center bg-green"><?php echo number_format($total_completion, 2, '.', ''); ?></td>
            </tr>
        </tfoot>
    </table>
</td></tr></tbody></table>


</body>
</html>
<?php 
if (isset($stmt)) $stmt->close();
$conn->close();
?>