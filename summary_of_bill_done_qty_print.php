<?php
date_default_timezone_set('Asia/Kolkata');

include "./config/db.php";
include "./config/session.php";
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

/*---------------- Columns and lines: one shared calculation, the same one behind the report page ---------------*/
// One line per window, shown as its latest version with everything billed on any version of it added in; ALUMINIUM is
// folded into FRAMES / SHUTTERS when the work order has them, else it gets a column of its own
// (config/summary_billing_report.php).
$report = $work_order_id > 0 ? sbr_load($conn, $work_order_id, $from_date, $to_date) : ['columns' => [], 'rows' => [], 'totals' => []];
$billing_terms = $report['columns'];
$rows = $report['rows'];

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Bill Summary QTY</title>
    <style>
        html, body { margin: 0; padding: 0; }
        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 12px;
            color: #000000;
            background-color: #000000;
            line-height: 1.4;
        }
        .a4-page {
            width: 297mm;
            min-height: 210mm;
            margin: 10mm auto;
            padding: 12mm 15mm;
            background-color: #ffffff;
            box-shadow: 0 0 12px rgba(255, 255, 255, 0.25);
            box-sizing: border-box;
            position: relative;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
            border: none;
            margin-bottom: 20px;
        }
        .header-table td { border: none; padding: 0; vertical-align: top; }
        .company-title {
            font-size: 16px;
            font-weight: bold;
            margin: 0 0 5px 0;
            text-transform: uppercase;
        }
        .company-info { font-size: 12px; margin: 0; }
        .report-meta-box { text-align: right; }
        .filter-section {
            border: 1px double #000000;
            padding: 10px;
            margin-bottom: 20px;
        }
        .filter-grid { display: table; width: 100%; }
        .filter-row { display: table-row; }
        .filter-item { display: table-cell; padding: 3px 15px 3px 0; font-size: 12px; }
        .data-table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        .data-table th,
        .data-table td {
            border: 1px solid #000000;
            padding: 5px 6px;
            text-align: center;
            vertical-align: middle;
        }
        .data-table th {
            background-color: #dfe6ec;
            font-weight: bold;
            text-transform: uppercase;
            font-size: 11px;
        }
        .data-table th.billing-term-col {
            background-color: #ecd9c4;
        }
        /* A header is aligned like the values under it: numbers right, text left, codes centred. These outrank the
           table-wide "text-align:center" above (a plain .text-left would lose to it). */
        .data-table th.text-left, .data-table td.text-left { text-align: left; }
        .data-table th.num, .data-table td.num { text-align: right; }
        .data-table th.ctr, .data-table td.ctr { text-align: center; }
        .data-table tfoot td {
            font-weight: bold;
            background-color: #f1f3f5;
        }
        .print-toolbar {
            width: 297mm;
            margin: 10mm auto 0 auto;
            text-align: right;
        }
        .print-toolbar button {
            background-color: #0056b3;
            color: white;
            border: none;
            padding: 8px 16px;
            font-size: 13px;
            font-weight: 600;
            border-radius: 6px;
            cursor: pointer;
            margin-left: 8px;
        }
        .print-toolbar button:hover { background-color: #004085; }
        .print-toolbar button.toggle-rate-btn {
            background-color: #6c757d;
        }
        .print-toolbar button.toggle-rate-btn:hover { background-color: #565e64; }
        /* Toggled via the Hide/Show Rate button - hides the RATE column both on
           screen and in the printed output. */
        .data-table.rate-hidden .rate-col {
            display: none;
        }
        @page {
            size: A4 landscape;
            margin: 12mm;
            @bottom-center {
                content: "Page " counter(page);
                font-size: 10px;
                color: #000000;
            }
        }
        @media print {
            body { background-color: #ffffff !important; font-size: 11px; }
            .a4-page { width: auto; min-height: auto; margin: 0; padding: 0; box-shadow: none; }
            .print-toolbar { display: none; }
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
    <div class="print-toolbar">
        <button type="button" class="toggle-rate-btn" id="toggleRateBtn">Hide Rate</button>
        <button onclick="window.print()">PRINT REPORT</button>
    </div>
    <div class="a4-page">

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
                <div class="company-info">
                    <strong>Bill Summary - QTY</strong><br>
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
                <div class="filter-item"><strong>Client:</strong> <?php echo htmlspecialchars($filter_client_name); ?></div>
                <div class="filter-item"><strong>Site:</strong> <?php echo htmlspecialchars($filter_site_name); ?></div>
                <div class="filter-item"><strong>Work Order:</strong> <?php echo htmlspecialchars($filter_work_order_no); ?></div>
                <?php if ($from_date != ''): ?>
                    <div class="filter-item"><strong>From:</strong> <?php echo date('d-m-Y', strtotime($from_date)); ?></div>
                <?php endif; ?>
                <?php if ($to_date != ''): ?>
                    <div class="filter-item"><strong>To:</strong> <?php echo date('d-m-Y', strtotime($to_date)); ?></div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <table class="data-table" id="reportDataTable">
        <thead>
            <tr>
                <th class="ctr">No.</th>
                <th class="ctr">W.No.</th>
                <th class="ctr">WIDTH <span style="text-transform:none;">(mm)</span></th>
                <th class="ctr">X</th>
                <th class="ctr">HEIGHT <span style="text-transform:none;">(mm)</span></th>
                <th class="text-left">DESCRIPTION</th>
                <th class="rate-col num">RATE <span style="text-transform:none;">(Rs.)</span></th>
                <th class="num">QTY <span style="text-transform:none;">(Nos.)</span></th>
                <?php foreach ($billing_terms as $term): ?>
                    <th class="billing-term-col num"><?php echo strtoupper(htmlspecialchars($term['short_form'])); ?></th>
                <?php endforeach; ?>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($rows)): ?>
                <?php $i = 1; foreach ($rows as $row): ?>
                    <tr>
                        <td><?php echo $i++; ?></td>
                        <td><?php echo htmlspecialchars($row['window_no']); ?></td>
                        <td><?php echo (int)$row['width']; ?></td>
                        <td>X</td>
                        <td><?php echo (int)$row['height']; ?></td>
                        <td class="text-left"><?php echo htmlspecialchars($row['description']); ?></td>
                        <td class="rate-col num"><?php echo inr_format($row['rate']); ?></td>
                        <td class="num"><?php echo number_format($row['ordered'], 2); ?></td>
                        <?php foreach ($billing_terms as $term): ?>
                            <td class="num"><?php echo number_format((float)($row['qty'][$term['id']] ?? 0), 2); ?></td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="<?php echo 8 + count($billing_terms); ?>">No work order selected or no data found.</td>
                </tr>
            <?php endif; ?>
        </tbody>
        <?php if (!empty($rows)): ?>
        <tfoot>
            <tr>
                <td colspan="6" class="num">Total</td>
                <td class="rate-col num"></td>
                <td class="num"><?php echo number_format($report['totals']['ordered'], 2); ?></td>
                <?php foreach ($billing_terms as $term): ?>
                    <td class="num"><?php echo number_format($report['totals']['qty'][$term['id']], 2); ?></td>
                <?php endforeach; ?>
            </tr>
        </tfoot>
        <?php endif; ?>
    </table>

</td></tr></tbody></table>

    </div>
    <script>
        document.getElementById('toggleRateBtn').addEventListener('click', function() {
            var table = document.getElementById('reportDataTable');
            table.classList.toggle('rate-hidden');
            var isHidden = table.classList.contains('rate-hidden');
            this.textContent = isHidden ? 'Show Rate' : 'Hide Rate';
        });
    </script>
</body>
</html>
