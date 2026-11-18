<?php
// Set timezone to Indian Standard Time
date_default_timezone_set('Asia/Kolkata');

include "./config/db.php";
include "./config/session.php";
include "./config/format_helpers.php";

// Filters: cleaned and shared with the report page (config/bill_register_filters.php).
require_once "./config/bill_register_filters.php";
$filters = bill_register_filters_from_request($_GET);
$from_date     = $filters['from_date'];
$to_date       = $filters['to_date'];
$client_id     = $filters['client_id'];
$site_id       = $filters['site_id'];
$work_order_id = $filters['work_order_id'];
$direct_order_no = $filters['direct_order_no'];
$bill_no       = $filters['bill_no'];
$bill_through  = $filters['bill_through'];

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
    $wo_id_int = (int)$work_order_id;
    $wStmt = $conn->prepare("SELECT work_order_no FROM work_orders WHERE work_order_id = ?");
    $wStmt->bind_param("i", $wo_id_int);
    $wStmt->execute();
    $wRes = $wStmt->get_result()->fetch_assoc();
    $filter_work_order_no = $wRes['work_order_no'] ?? '';
}

/*---------------- Report Query ----------------*/
$sql = "SELECT
            be.bill_entry_id,
            be.bill_no,
            be.bill_date,
            be.bill_through,
            be.direct_order_no,
            be.taxable_value_for_gst,
            be.cgst_value,
            be.sgst_value,
            be.igst_value,
            be.utgst_value,
            be.work_order_id,
            w.work_order_no,
            cm.name AS client_name,
            sm.site_name
        FROM " . bill_register_source_sql() . " be
        LEFT JOIN work_orders w ON be.work_order_id = w.work_order_id
        LEFT JOIN client_master cm ON be.client_id = cm.client_id
        LEFT JOIN site_master sm ON be.site_id = sm.site_id
        WHERE 1=1";

$params = [];
$types = '';

[$where_sql, $where_types, $where_params] = bill_register_where($filters);
$sql .= $where_sql;
$types .= $where_types;
$params = array_merge($params, $where_params);

$sql .= " ORDER BY be.bill_date DESC, be.bill_entry_id DESC, be.bill_no DESC";

$stmt = $conn->prepare($sql);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$result = $stmt->get_result();

// Grand totals, computed while rendering rows below.
$total_basic = 0.0;
$total_tax = 0.0;
$total_bill_value = 0.0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Bill Register</title>
    <style>
        /* ---------- On-screen preview: black background, white A4-landscape "page" ---------- */
        html, body {
            margin: 0;
            padding: 0;
        }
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

        /* Layout Structure */
        .header-table {
            width: 100%;
            border-collapse: collapse;
            border: none;
            margin-bottom: 20px;
        }

        .header-table td {
            border: none;
            padding: 0;
            vertical-align: top;
        }

        .company-title {
            font-size: 16px;
            font-weight: bold;
            margin: 0 0 5px 0;
            text-transform: uppercase;
        }

        .company-info {
            font-size: 12px;
            margin: 0;
        }

        .report-meta-box {
            text-align: right;
        }

        /* High Contrast Filter Criteria Box */
        .filter-section {
            border: 1px double #000000;
            padding: 10px;
            margin-bottom: 20px;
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
            padding: 3px 15px 3px 0;
            font-size: 12px;
        }

        /* Standard Ledger Grid Layout */
        .data-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }

        .data-table th,
        .data-table td {
            border: 1px solid #000000;
            padding: 6px 8px;
            text-align: left;
            vertical-align: middle;
        }

        .data-table th {
            background-color: #ffffff;
            font-weight: bold;
            text-transform: uppercase;
            font-size: 11px;
        }

        .data-table tfoot td {
            font-weight: bold;
            background-color: #f1f3f5;
        }

        /* Structural Alignment Modifiers. Scoped to the table so they outrank ".data-table th/td { text-align:left }"
           above: a header is aligned like the values under it (numbers right, text left, codes/dates centred). */
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .text-left { text-align: left; }
        .data-table th.text-center, .data-table td.text-center { text-align: center; }
        .data-table th.text-right, .data-table td.text-right { text-align: right; }
        .data-table th.text-left, .data-table td.text-left { text-align: left; }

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
            transition: background-color 0.2s;
        }
        .print-toolbar button:hover {
            background-color: #004085;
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
            body {
                background-color: #ffffff !important;
                font-size: 11px;
            }
            .a4-page {
                width: auto;
                min-height: auto;
                margin: 0;
                padding: 0;
                box-shadow: none;
            }
            .print-toolbar {
                display: none;
            }
            .data-table th {
                font-size: 11px;
            }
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

    <!-- Header Block Layout -->
<table class="page-frame"><thead><tr><td>
    <table class="header-table">
        <tr>
            <td>
                <div class="company-title">
                    <img src="./dist/assets/img/logo.jpg" alt="Company Logo" style="height: 30px; vertical-align: middle; margin-right: 10px;" >
                    <?php echo htmlspecialchars($company['company_name'] ?? 'SHOWLITE ALUMINIUM INDUSTRIES (P) LTD.'); ?>
                </div>
            </td>
            <td class="report-meta-box">
                <div class="company-info">
                    <strong>Bill Register</strong><br>
                    <?php echo date("d-m-Y h:i:s A"); ?>
                </div>
            </td>
        </tr>
    </table>

</td></tr></thead>
<tbody><tr><td>

    <!-- Conditional Active Filter Header block -->
    <?php if ($from_date != '' || $to_date != '' || $client_id > 0 || $site_id > 0 || $work_order_id != '' || $bill_no != '' || $bill_through != ''): ?>
    <div class="filter-section">
        <div class="filter-grid">
            <div class="filter-row">
                <?php if ($from_date != ''): ?>
                    <div class="filter-item"><strong>From:</strong> <?php echo date('d-m-Y', strtotime($from_date)); ?></div>
                <?php endif; ?>

                <?php if ($to_date != ''): ?>
                    <div class="filter-item"><strong>To:</strong> <?php echo date('d-m-Y', strtotime($to_date)); ?></div>
                <?php endif; ?>

                <?php if ($client_id > 0 && !empty($filter_client_name)): ?>
                    <div class="filter-item"><strong>Client:</strong> <?php echo htmlspecialchars($filter_client_name); ?></div>
                <?php endif; ?>

                <?php if ($site_id > 0 && !empty($filter_site_name)): ?>
                    <div class="filter-item"><strong>Site:</strong> <?php echo htmlspecialchars($filter_site_name); ?></div>
                <?php endif; ?>

                <?php if ($work_order_id === 'direct'): ?>
                    <div class="filter-item"><strong>Work Order:</strong> Direct (no work order)</div>
                <?php elseif ($work_order_id != '' && !empty($filter_work_order_no)): ?>
                    <div class="filter-item"><strong>Work Order:</strong> <?php echo htmlspecialchars($filter_work_order_no); ?></div>
                <?php endif; ?>

                <?php if ($direct_order_no !== ''): ?>
                    <div class="filter-item"><strong>Direct Order No.:</strong> <?php echo htmlspecialchars($direct_order_no); ?></div>
                <?php endif; ?>

                <?php if ($bill_no != ''): ?>
                    <div class="filter-item"><strong>Bill No.:</strong> <?php echo htmlspecialchars($bill_no); ?></div>
                <?php endif; ?>

                <?php if ($bill_through != ''): ?>
                    <div class="filter-item"><strong>Bill Type:</strong> <?php echo htmlspecialchars($bill_through); ?></div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Data Matrix Grid -->
    <table class="data-table">
        <thead>
            <tr>
                <th width="4%" class="text-center">Sr.</th>
                <th width="11%" class="text-center" style="white-space:nowrap;">Bill No.</th>
                <th width="8%" class="text-center">Bill Date</th>
                <th width="11%" class="text-right">WC Basic Value (Rs.)</th>
                <th width="9%" class="text-right">Tax Total (Rs.)</th>
                <th width="11%" class="text-right">Bill Value (Rs.)</th>
                <th width="8%" class="text-center">Bill Type</th>
                <th width="13%" class="text-left">WO No.</th>
                <th width="14%" class="text-left">Client</th>
                <th width="11%" class="text-left">Site</th>
            </tr>
        </thead>
        <tbody>
            <?php
            $i = 1;
            if ($result && $result->num_rows > 0) {
                while ($row = $result->fetch_assoc()) {
                    $tax_total = (float)$row['cgst_value'] + (float)$row['sgst_value'] + (float)$row['igst_value'] + (float)$row['utgst_value'];
                    $bill_value = (float)$row['taxable_value_for_gst'] + $tax_total;
                    $total_basic += (float)$row['taxable_value_for_gst'];
                    $total_tax += $tax_total;
                    $total_bill_value += $bill_value;

                    $is_direct = $row['bill_through'] === 'DIRECT';
                    $bill_no_display = $row['bill_no'];
                    // A direct bill has no work order: this column shows its Direct Order No. instead.
                    $wo_no_display = $row['work_order_id'] ? $row['work_order_no'] : ($row['bill_through'] === 'SCRAP' ? 'SCRAP' : ($row['direct_order_no'] ?: 'DIRECT'));
            ?>
                <tr>
                    <td class="text-center"><?php echo $i++; ?></td>
                    <td class="text-center" style="white-space:nowrap;"><?php echo htmlspecialchars($bill_no_display); ?></td>
                    <td class="text-center"><?php echo ($row['bill_date'] ? date('d/m/Y', strtotime($row['bill_date'])) : 'N/A'); ?></td>
                    <td class="text-right"><?php echo inr_format($row['taxable_value_for_gst']); ?></td>
                    <td class="text-right"><?php echo inr_format($tax_total); ?></td>
                    <td class="text-right"><?php echo inr_format($bill_value); ?></td>
                    <td class="text-center"><?php echo htmlspecialchars($row['bill_through']); ?></td>
                    <td class="text-left"><?php echo htmlspecialchars($wo_no_display); ?></td>
                    <td class="text-left"><?php echo htmlspecialchars($row['client_name'] ?? ''); ?></td>
                    <td class="text-left"><?php echo htmlspecialchars($row['site_name'] ?? ''); ?></td>
                </tr>
            <?php
                }
            } else {
            ?>
                <tr>
                    <td colspan="10" class="text-center" style="padding: 20px;">No matching records found for the selected timeframe filters.</td>
                </tr>
            <?php } ?>
        </tbody>
        <?php if ($i > 1): ?>
        <tfoot>
            <tr>
                <td colspan="3" class="text-right">TOTAL</td>
                <td class="text-right"><?php echo inr_format($total_basic); ?></td>
                <td class="text-right"><?php echo inr_format($total_tax); ?></td>
                <td class="text-right"><?php echo inr_format($total_bill_value); ?></td>
                <td colspan="4"></td>
            </tr>
        </tfoot>
        <?php endif; ?>
    </table>

</td></tr></tbody></table>

    </div>
</body>
</html>
