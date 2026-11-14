<?php
date_default_timezone_set('Asia/Kolkata');

include "./config/db.php";
include "./config/session.php";
include "./config/format_helpers.php";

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

/*---------------- Billing terms for this work order (ALUMINIUM merges into FRAMES/SHUTTERS) ---------------*/
// Each term's billed value is (qty x rate) scaled by that term's own
// wo_value_percentage (work_order_billing_terms) - matches how
// add_order_summary_bill.php computes bill_for_parcentage_value; ALUMINIUM
// keeps its own percentage even after its value is merged into FRAMES/SHUTTERS.
$billing_terms = [];
$aluminium_billing_terms_id = null;
$aluminium_percentage = 0;
$frames_col_index = null;
$shutters_col_index = null;
if ($work_order_id > 0) {
    $btStmt = $conn->prepare("SELECT bt.billing_terms_id, bt.wo_value_percentage, bm.short_form
                               FROM work_order_billing_terms bt
                               JOIN billing_terms_master bm ON bt.billing_terms_id = bm.billing_terms_id
                               WHERE bt.work_order_id = ?
                               ORDER BY bm.display_order, bt.billing_terms_id");
    $btStmt->bind_param("i", $work_order_id);
    $btStmt->execute();
    $btResult = $btStmt->get_result();
    while ($row = $btResult->fetch_assoc()) {
        $short_form_upper = strtoupper(trim($row['short_form']));
        if ($short_form_upper === 'ALUMINIUM') {
            $aluminium_billing_terms_id = $row['billing_terms_id'];
            $aluminium_percentage = (float)$row['wo_value_percentage'];
            continue;
        }
        if ($short_form_upper === 'FRAMES') {
            $frames_col_index = count($billing_terms);
        } elseif ($short_form_upper === 'SHUTTERS') {
            $shutters_col_index = count($billing_terms);
        }
        $billing_terms[] = $row;
    }
    $btStmt->close();
}
$term_percentage_by_id = array_column($billing_terms, 'wo_value_percentage', 'billing_terms_id');

/*---------------- Row data ----------------*/
$rows = [];
$total_quantity = 0;
$total_value = 0;
$grand_total_billing_value = 0;
$total_billing_values = array_fill_keys(array_column($billing_terms, 'billing_terms_id'), 0);

if ($work_order_id > 0) {
    $date_join_sql = '';
    $date_params = [];
    $date_types = '';
    if ($from_date) {
        $date_join_sql .= " AND be.bill_date >= ?";
        $date_params[] = $from_date;
        $date_types .= 's';
    }
    if ($to_date) {
        $date_join_sql .= " AND be.bill_date <= ?";
        $date_params[] = $to_date;
        $date_types .= 's';
    }

    $query = "
        SELECT
            wod.work_order_detail_id,
            wod.window_no,
            wod.width,
            wod.height,
            wod.description,
            wod.unit_rate,
            wod.quantity,
            GROUP_CONCAT(
                CASE
                    WHEN be.bill_entry_id IS NOT NULL THEN CONCAT(bs.billing_terms_id, ':', bsd.this_bill_qty, ':', bsd.rate)
                    ELSE NULL
                END
                ORDER BY bs.billing_terms_id
            ) AS billing_term_data
        FROM work_order_details wod
        LEFT JOIN bill_summary_details bsd ON bsd.work_order_detail_id = wod.work_order_detail_id
        LEFT JOIN bill_summary bs ON bs.bill_summary_id = bsd.bill_summary_id
        LEFT JOIN bill_entries be ON be.bill_entry_id = bs.bill_entry_id AND be.work_order_id = ?{$date_join_sql}
        WHERE wod.work_order_id = ?
            AND (wod.row_type = 'ITEM' OR wod.row_type IS NULL)
        GROUP BY wod.work_order_detail_id, wod.window_no
    ";
    $stmt = $conn->prepare($query);
    $types = 'i' . $date_types . 'i';
    $params = array_merge([$work_order_id], $date_params, [$work_order_id]);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $row_value = $row['unit_rate'] * $row['quantity'];
        $total_quantity += floatval($row['quantity']);
        $total_value += $row_value;

        $billing_values = [];
        $aluminium_value = 0.0;
        if ($row['billing_term_data']) {
            foreach (explode(',', $row['billing_term_data']) as $data_pair) {
                if ($data_pair) {
                    list($billing_terms_id, $qty, $rate) = explode(':', $data_pair);
                    if ($aluminium_billing_terms_id !== null && $billing_terms_id == $aluminium_billing_terms_id) {
                        $aluminium_value += floatval($qty) * floatval($rate) * $aluminium_percentage / 100;
                        continue;
                    }
                    $term_percentage = $term_percentage_by_id[$billing_terms_id] ?? 0;
                    $value = floatval($qty) * floatval($rate) * $term_percentage / 100;
                    $billing_values[$billing_terms_id] = (isset($billing_values[$billing_terms_id]) ? $billing_values[$billing_terms_id] : 0) + $value; // a window billed in several bills adds up
                    $total_billing_values[$billing_terms_id] += $value;
                }
            }
        }
        if ($aluminium_value > 0) {
            if ($frames_col_index !== null) {
                $frames_id = $billing_terms[$frames_col_index]['billing_terms_id'];
                $billing_values[$frames_id] = (isset($billing_values[$frames_id]) ? $billing_values[$frames_id] : 0) + $aluminium_value;
                $total_billing_values[$frames_id] += $aluminium_value;
            }
            if ($shutters_col_index !== null) {
                $shutters_id = $billing_terms[$shutters_col_index]['billing_terms_id'];
                $billing_values[$shutters_id] = (isset($billing_values[$shutters_id]) ? $billing_values[$shutters_id] : 0) + $aluminium_value;
                $total_billing_values[$shutters_id] += $aluminium_value;
            }
        }

        $row_billing_total = array_sum($billing_values);
        $grand_total_billing_value += $row_billing_total;

        $row['row_value'] = $row_value;
        $row['billing_values'] = $billing_values;
        $row['row_billing_total'] = $row_billing_total;
        $rows[] = $row;
    }
    $stmt->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Bill Summary Value</title>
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
        .data-table th.text-left { width: 20%; } /* DESCRIPTION: keep it readable next to the money columns */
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
        }
        .print-toolbar button:hover { background-color: #004085; }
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
                    <strong>Bill Summary - Value</strong><br>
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

    <table class="data-table">
        <thead>
            <tr>
                <th class="ctr">No.</th>
                <th class="ctr">W.No.</th>
                <th class="ctr">WIDTH <span style="text-transform:none;">(mm)</span></th>
                <th class="ctr">X</th>
                <th class="ctr">HEIGHT <span style="text-transform:none;">(mm)</span></th>
                <th class="text-left">DESCRIPTION</th>
                <th class="num">RATE</th>
                <th class="num">QTY</th>
                <th class="num">VALUE</th>
                <?php foreach ($billing_terms as $term): ?>
                    <th class="billing-term-col num"><?php echo strtoupper(htmlspecialchars($term['short_form'])); ?></th>
                <?php endforeach; ?>
                <th class="num">TOTAL</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($rows)): ?>
                <?php $i = 1; foreach ($rows as $row): ?>
                    <tr>
                        <td class="ctr"><?php echo $i++; ?></td>
                        <td class="ctr"><?php echo htmlspecialchars($row['window_no']); ?></td>
                        <td class="ctr"><?php echo (int)$row['width']; ?></td>
                        <td class="ctr">X</td>
                        <td class="ctr"><?php echo (int)$row['height']; ?></td>
                        <td class="text-left"><?php echo htmlspecialchars($row['description']); ?></td>
                        <td class="num"><?php echo inr_format($row['unit_rate']); ?></td>
                        <td class="num"><?php echo number_format((float)$row['quantity'], 2); ?></td>
                        <td class="num"><?php echo inr_format($row['row_value']); ?></td>
                        <?php foreach ($billing_terms as $term): ?>
                            <td class="num"><?php echo inr_format($row['billing_values'][$term['billing_terms_id']] ?? 0); ?></td>
                        <?php endforeach; ?>
                        <td class="num"><?php echo inr_format($row['row_billing_total']); ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="<?php echo 10 + count($billing_terms); ?>">No work order selected or no data found.</td>
                </tr>
            <?php endif; ?>
        </tbody>
        <?php if (!empty($rows)): ?>
        <tfoot>
            <tr>
                <td colspan="6" class="num">Total</td>
                <td class="num"></td>
                <td class="num"><?php echo number_format($total_quantity, 2); ?></td>
                <td class="num"><?php echo inr_format($total_value); ?></td>
                <?php foreach ($billing_terms as $term): ?>
                    <td class="num"><?php echo inr_format($total_billing_values[$term['billing_terms_id']]); ?></td>
                <?php endforeach; ?>
                <td class="num"><?php echo inr_format($grand_total_billing_value); ?></td>
            </tr>
        </tfoot>
        <?php endif; ?>
    </table>

</td></tr></tbody></table>

    </div>
</body>
</html>
