<?php
date_default_timezone_set('Asia/Kolkata');

include "./config/db.php";
include "./config/session.php";
include "./config/challan_functions.php";

$client_id     = isset($_GET['client_id'])     ? (int)$_GET['client_id']     : 0;
$site_id       = isset($_GET['site_id'])       ? (int)$_GET['site_id']       : 0;
$work_order_id = isset($_GET['work_order_id']) ? (int)$_GET['work_order_id'] : 0;

if (!$client_id || !$site_id || !$work_order_id) {
    die("Error: Client, Site, and Work Order parameters are mandatory to generate this document.");
}

$company = [];
$companyQry = $conn->query("SELECT company_name, email, phone_no FROM company_details_master LIMIT 1");
if ($companyQry && $companyQry->num_rows) {
    $company = $companyQry->fetch_assoc();
}

$client_name = ''; $site_name = ''; $work_order_no = '';

$tmp = $conn->prepare("SELECT name FROM client_master WHERE client_id = ?");
$tmp->bind_param("i", $client_id); $tmp->execute();
$client_name = $tmp->get_result()->fetch_assoc()['name'] ?? ''; $tmp->close();

$tmp = $conn->prepare("SELECT site_name FROM site_master WHERE site_id = ?");
$tmp->bind_param("i", $site_id); $tmp->execute();
$site_name = $tmp->get_result()->fetch_assoc()['site_name'] ?? ''; $tmp->close();

$tmp = $conn->prepare("SELECT work_order_no FROM work_orders WHERE work_order_id = ?");
$tmp->bind_param("i", $work_order_id); $tmp->execute();
$work_order_no = $tmp->get_result()->fetch_assoc()['work_order_no'] ?? ''; $tmp->close();

// Read directly from stored tracking columns — no subquery, no short_form matching.
// Only active rows (is_active = 1) — current version of each window only.
$sql = "SELECT
            wod.window_no,
            wod.width,
            wod.height,
            wod.description,
            wod.quantity          AS order_qty,
            wod.frame_dispatched       AS frame_del,
            wod.frame_pending          AS frame_pen,
            wod.shutter_dispatched     AS shutter_del,
            wod.shutter_pending        AS shutter_pen,
            wod.glass_dispatched       AS glass_del,
            wod.glass_pending          AS glass_pen,
            wod.erection_dispatched    AS erection_done,
            wod.erection_pending       AS erection_pen,
            wod.glassfixing_dispatched AS glazing_done,
            wod.glassfixing_pending    AS glazing_pen,
            wod.completion_dispatched  AS completion_done,
            wod.completion_pending     AS completion_pen
        FROM work_order_details wod
        WHERE wod.work_order_id = ?
        AND wod.is_active = 1
            AND wod.row_type = 'ITEM'
        ORDER BY wod.work_order_detail_id ASC";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $work_order_id);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// completion_done / completion_pen come straight from wod.completion_dispatched /
// wod.completion_pending above - i.e. from actual Site Work / Completion challans
// (challan_for_id = 33), not derived from erection/glazing.
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Summary of Work Pending — Print</title>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 10px;
            color: #000;
            background-color: #fff;
            margin: 15px;
            line-height: 1.2;
        }

        /* ── Header ── */
        .header-table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .header-table td { border: none; padding: 0; vertical-align: top; }
        .company-title { font-size: 14px; font-weight: bold; text-transform: uppercase; margin-bottom: 2px; }
        .company-info  { font-size: 10px; color: #222; }
        .report-meta-box { text-align: right; }
        .print-btn-container button {
            background-color: #0d6efd; color: #fff; border: 1px solid #0d6efd;
            padding: 5px 12px; font-size: 11px; font-weight: bold;
            border-radius: 4px; cursor: pointer; margin-bottom: 4px;
        }
        .print-btn-container button:hover { background-color: #0b5ed7; }

        /* ── Filter bar ── */
        .filter-section {
            border: 1px double #000; padding: 5px 8px;
            margin-bottom: 10px; background-color: #fafafa;
        }
        .filter-section-title {
            font-size: 9px; font-weight: bold; text-transform: uppercase;
            margin-bottom: 3px; border-bottom: 1px solid #000; padding-bottom: 2px;
        }
        .filter-grid { display: flex; gap: 30px; flex-wrap: wrap; }
        .filter-item { font-size: 10px; }

        /* ── Data table ── */
        .data-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }
        .data-table th, .data-table td {
            border: 1px solid #555;
            padding: 3px 2px;
            font-size: 9px;
            vertical-align: middle;
            text-align: center;
        }
        .data-table td.text-left { text-align: left !important; padding-left: 3px; }
        .data-table td.text-right { text-align: right !important; }

        /* Group/sub/body colors follow the same light gray/blue/red/green families as
           summary_of_work_done_print.php and summary_of_work_pending.php, instead of a
           distinct hue per column. */
        .data-table thead th { color: #2c2c2c !important; font-weight: bold; }
        .grp-info    { background-color: #8a92a0 !important; }
        .grp-order   { background-color: #6ea8fe !important; }
        .grp-frame   { background-color: #e08a8f !important; }
        .grp-shutter { background-color: #e08a8f !important; }
        .grp-glass   { background-color: #e08a8f !important; }
        .grp-erect   { background-color: #7cc4a0 !important; }
        .grp-glaze   { background-color: #7cc4a0 !important; }
        .grp-comp    { background-color: #7cc4a0 !important; }

        /* ── Sub-header colours (row 2) ── */
        .sub-info    { background-color: #a3a9b4 !important; color: #2c2c2c !important; }
        .sub-order   { background-color: #9ec5fe !important; color: #2c2c2c !important; }
        .sub-frame   { background-color: #eaacaf !important; color: #2c2c2c !important; }
        .sub-shutter { background-color: #eaacaf !important; color: #2c2c2c !important; }
        .sub-glass   { background-color: #eaacaf !important; color: #2c2c2c !important; }
        .sub-erect   { background-color: #a3d7bb !important; color: #2c2c2c !important; }
        .sub-glaze   { background-color: #a3d7bb !important; color: #2c2c2c !important; }
        .sub-comp    { background-color: #a3d7bb !important; color: #2c2c2c !important; }

        /* ── Body cell colours ── */
        .bg-info    { background-color: #f2f2f2 !important; }
        .bg-order   { background-color: #e7f0ff !important; }
        .bg-frame   { background-color: #fcebec !important; }
        .bg-shutter { background-color: #fcebec !important; }
        .bg-glass   { background-color: #fcebec !important; }
        .bg-erect   { background-color: #e6f4ec !important; }
        .bg-glaze   { background-color: #e6f4ec !important; }
        .bg-comp    { background-color: #e6f4ec !important; }

        /* ── Footer ── */
        .data-table tfoot td {
            font-weight: bold !important;
            border: 1px solid #333 !important;
        }

        /* ── Alternating rows ── */
        .data-table tbody tr:nth-child(even) td { filter: brightness(0.95); }

        @media print {
            body { margin: 5px; }
            .print-btn-container { display: none !important; }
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
<!-- Company Header -->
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
                <button onclick="window.print()">&#128438; PRINT</button>
            </div>
            <div class="company-info">
                <strong>Summary of Work Pending</strong>
                <br>
                <?php echo date("d-m-Y h:i:s A"); ?>
            </div>
        </td>
    </tr>
</table>

</td></tr></thead>
<tbody><tr><td>

<!-- Filter Context -->
<div class="filter-section">
    <div class="filter-grid">
        <div class="filter-item"><strong>Client:</strong> <?php echo htmlspecialchars($client_name); ?></div>
        <div class="filter-item"><strong>Site:</strong> <?php echo htmlspecialchars($site_name); ?></div>
        <div class="filter-item"><strong>Work Order No:</strong> <?php echo htmlspecialchars($work_order_no); ?></div>
    </div>
</div>

<!-- Data Table -->
<table class="data-table">
    <colgroup>
        <col style="width:3%">
        <col style="width:7%">
        <col style="width:4%">
        <col style="width:2%">
        <col style="width:4%">
        <col style="width:17%">
        <col style="width:5%">
        <col style="width:4.2%"><col style="width:4.2%">
        <col style="width:4.2%"><col style="width:4.2%">
        <col style="width:4.2%"><col style="width:4.2%">
        <col style="width:4.2%"><col style="width:4.2%">
        <col style="width:4.2%"><col style="width:4.2%">
        <col style="width:4.2%"><col style="width:4.2%">
    </colgroup>
    <thead>
        <tr>
            <th colspan="6" class="grp-info"></th>
            <th colspan="1" class="grp-order">ORDER</th>
            <th colspan="2" class="grp-frame">FRAME</th>
            <th colspan="2" class="grp-shutter">SHUTTER</th>
            <th colspan="2" class="grp-glass">GLASS</th>
            <th colspan="2" class="grp-erect">ERECTION</th>
            <th colspan="2" class="grp-glaze">GLAZING</th>
            <th colspan="2" class="grp-comp">COMPLETION</th>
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
            <th class="sub-frame">PENDING</th>
            <th class="sub-shutter">DLVD.</th>
            <th class="sub-shutter">PENDING</th>
            <th class="sub-glass">DLVD.</th>
            <th class="sub-glass">PENDING</th>
            <th class="sub-erect">DONE</th>
            <th class="sub-erect">PENDING</th>
            <th class="sub-glaze">DONE</th>
            <th class="sub-glaze">PENDING</th>
            <th class="sub-comp">DONE</th>
            <th class="sub-comp">PENDING</th>
        </tr>
    </thead>
    <tbody>
        <?php
        $no = 1;
        $t = [
            'order_qty'       => 0,
            'frame_del'       => 0, 'frame_pen'       => 0,
            'shutter_del'     => 0, 'shutter_pen'     => 0,
            'glass_del'       => 0, 'glass_pen'       => 0,
            'erection_done'   => 0, 'erection_pen'    => 0,
            'glazing_done'    => 0, 'glazing_pen'     => 0,
            'completion_done' => 0, 'completion_pen'  => 0,
        ];

        if (empty($rows)): ?>
            <tr><td colspan="19" style="padding:10px;text-align:center;">No records found.</td></tr>
        <?php else:
            foreach ($rows as $row):
                foreach ($t as $k => &$v) $v += (float)($row[$k] ?? 0);
                unset($v);
        ?>
            <tr>
                <td class="bg-info"><?php echo $no++; ?></td>
                <td class="bg-info"><?php echo htmlspecialchars($row['window_no']); ?></td>
                <td class="bg-info"><?php echo (int)$row['width']; ?></td>
                <td class="bg-info">X</td>
                <td class="bg-info"><?php echo (int)$row['height']; ?></td>
                <td class="bg-info text-left"><?php echo htmlspecialchars($row['description']); ?></td>
                <td class="bg-order"><?php echo number_format((float)$row['order_qty'], 2, '.', ''); ?></td>
                <td class="bg-frame"><?php echo number_format((float)$row['frame_del'], 2, '.', ''); ?></td>
                <td class="bg-frame"><?php echo number_format((float)$row['frame_pen'], 2, '.', ''); ?></td>
                <td class="bg-shutter"><?php echo number_format((float)$row['shutter_del'], 2, '.', ''); ?></td>
                <td class="bg-shutter"><?php echo number_format((float)$row['shutter_pen'], 2, '.', ''); ?></td>
                <td class="bg-glass"><?php echo number_format((float)$row['glass_del'], 2, '.', ''); ?></td>
                <td class="bg-glass"><?php echo number_format((float)$row['glass_pen'], 2, '.', ''); ?></td>
                <td class="bg-erect"><?php echo number_format((float)$row['erection_done'], 2, '.', ''); ?></td>
                <td class="bg-erect"><?php echo number_format((float)$row['erection_pen'], 2, '.', ''); ?></td>
                <td class="bg-glaze"><?php echo number_format((float)$row['glazing_done'], 2, '.', ''); ?></td>
                <td class="bg-glaze"><?php echo number_format((float)$row['glazing_pen'], 2, '.', ''); ?></td>
                <td class="bg-comp"><?php echo number_format((float)$row['completion_done'], 2, '.', ''); ?></td>
                <td class="bg-comp"><?php echo number_format((float)$row['completion_pen'], 2, '.', ''); ?></td>
            </tr>
        <?php endforeach; endif; ?>
    </tbody>
    <tfoot>
        <tr>
            <td colspan="6" class="bg-info text-right">TOTAL</td>
            <td class="bg-order"><?php echo number_format($t['order_qty'], 2, '.', ''); ?></td>
            <td class="bg-frame"><?php echo number_format($t['frame_del'], 2, '.', ''); ?></td>
            <td class="bg-frame"><?php echo number_format($t['frame_pen'], 2, '.', ''); ?></td>
            <td class="bg-shutter"><?php echo number_format($t['shutter_del'], 2, '.', ''); ?></td>
            <td class="bg-shutter"><?php echo number_format($t['shutter_pen'], 2, '.', ''); ?></td>
            <td class="bg-glass"><?php echo number_format($t['glass_del'], 2, '.', ''); ?></td>
            <td class="bg-glass"><?php echo number_format($t['glass_pen'], 2, '.', ''); ?></td>
            <td class="bg-erect"><?php echo number_format($t['erection_done'], 2, '.', ''); ?></td>
            <td class="bg-erect"><?php echo number_format($t['erection_pen'], 2, '.', ''); ?></td>
            <td class="bg-glaze"><?php echo number_format($t['glazing_done'], 2, '.', ''); ?></td>
            <td class="bg-glaze"><?php echo number_format($t['glazing_pen'], 2, '.', ''); ?></td>
            <td class="bg-comp"><?php echo number_format($t['completion_done'], 2, '.', ''); ?></td>
            <td class="bg-comp"><?php echo number_format($t['completion_pen'], 2, '.', ''); ?></td>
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