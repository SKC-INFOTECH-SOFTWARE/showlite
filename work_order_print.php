<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";
include "./config/format_helpers.php";

$work_order_id = isset($_GET["id"]) ? (int)$_GET["id"] : 0;

define('WO_COLUMNS', 15);

// Renders a number as two spans so the decimal point aligns across all rows.
function decimal_align($formatted) {
    $pos = strrpos($formatted, '.');
    if ($pos === false) {
        return '<span class="da-int">' . $formatted . '</span><span class="da-dec"></span>';
    }
    return '<span class="da-int">' . substr($formatted, 0, $pos) . '</span>'
         . '<span class="da-dec">' . substr($formatted, $pos) . '</span>';
}

// Natural number display: whole numbers show with no decimals (36, not 36.00),
// fractional values keep only as many decimals as needed (36.5, not 36.50).
function natural_number($number) {
    $number = (float)$number;
    if ($number == (int)$number) {
        return (string)(int)$number;
    }
    return rtrim(rtrim(number_format($number, 3, '.', ''), '0'), '.');
}

// company details ================================================
$query = "SELECT * FROM company_details_master";
$stmt = $conn->prepare($query);
$stmt->execute();
$result = $stmt->get_result();
$company_details = $result->fetch_assoc();

// work order ================================================
$wo_stmt = $conn->prepare("SELECT * FROM work_orders WHERE work_order_id = ?");
$wo_stmt->bind_param("i", $work_order_id);
$wo_stmt->execute();
$work_order = $wo_stmt->get_result()->fetch_assoc();
$wo_stmt->close();

if (!$work_order) {
    die("Work order not found.");
}

// client ================================================
$client_stmt = $conn->prepare("SELECT * FROM client_master WHERE client_id = ?");
$client_stmt->bind_param("i", $work_order['client_id']);
$client_stmt->execute();
$client = $client_stmt->get_result()->fetch_assoc();
$client_stmt->close();

// site ================================================
$site_stmt = $conn->prepare("SELECT * FROM site_master WHERE site_id = ?");
$site_stmt->bind_param("i", $work_order['site_id']);
$site_stmt->execute();
$site = $site_stmt->get_result()->fetch_assoc();
$site_stmt->close();

// work order details ================================================
$details_stmt = $conn->prepare("SELECT * FROM work_order_details WHERE work_order_id = ? AND row_type = 'ITEM' AND is_active = 1 ORDER BY display_order, work_order_detail_id");
$details_stmt->bind_param("i", $work_order_id);
$details_stmt->execute();
$details_result = $details_stmt->get_result();
$work_order_details = $details_result->fetch_all(MYSQLI_ASSOC);
$details_stmt->close();

// additional charge / discount rows ================================================
// Same rows work_order_details.php lets the user add via [+ Additional Charges] /
// [- Discount]. description holds the label text, total_amount holds the amount
// (already stored negative for DISCOUNT), so summing total_amount is enough.
$charges_stmt = $conn->prepare("SELECT * FROM work_order_details WHERE work_order_id = ? AND row_type IN ('ADDITIONAL_CHARGE', 'DISCOUNT') AND is_active = 1 ORDER BY display_order, work_order_detail_id");
$charges_stmt->bind_param("i", $work_order_id);
$charges_stmt->execute();
$charge_rows = $charges_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$charges_stmt->close();

// running totals for the footer row
$total_qty = 0;
$total_area = 0;
$total_amount = 0;
$total_fs_qty = 0;
foreach ($work_order_details as $d) {
    $total_qty += (float)$d['quantity'];
    $total_area += (float)$d['area_sft'];
    $total_amount += (float)$d['total_amount'];
    $total_fs_qty += (float)$d['total_frame_shutter_qty'];
}
foreach ($charge_rows as $c) {
    $total_amount += (float)$c['total_amount'];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>WORK ORDER</title>
    <style id="wo-page-size-style">
        @page { size: A4 portrait; margin: 1cm; }
    </style>
    <style>
        * {
            box-sizing: border-box;
        }
        html, body {
            margin: 0;
            padding: 0;
        }
        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 12px;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
            background-color: #3a3a3a;
            display: flex;
            flex-direction: column;
            align-items: center;
            padding: 40px 0;
            min-height: 100vh;
        }

        .print_page {
            width: 21cm;
            min-height: 29.7cm;
            padding: 1cm;
            background-color: white;
            box-shadow: 0 0 18px rgba(0, 0, 0, 0.45);
            margin-bottom: 40px;
        }
        .print_page:last-child {
            margin-bottom: 0;
        }
        body.landscape .print_page {
            width: 29.7cm;
            min-height: 21cm;
        }
        /* Portrait (weight hidden): right margin 0.5cm instead of 1cm; the extra 0.5cm goes to WINDOW NO.
           Keep in step with @page in setPageOrientation() and with .wo-measure below. */
        body.hide-weight .print_page {
            padding-right: 0.5cm;
        }

        @media print {
            body {
                background: none;
                display: block;
                padding: 0;
                min-height: 0;
            }
            .print_page,
            body.hide-weight .print_page,
            body.landscape .print_page {
                width: auto;
                min-height: 0;
                padding: 0;
                box-shadow: none;
                margin-bottom: 0;
            }
            .print_page.wo-page-break {
                page-break-after: always;
            }
            .wo-details-table tr {
                page-break-inside: avoid;
            }
            .no-print,
            .wo-measure {
                display: none !important;
            }
        }

        /* ---- Weight section show/hide toggle ---- */
        .toggle-weight-btn {
            position: fixed;
            top: 24px;
            right: 160px;
            z-index: 1000;
            padding: 10px 22px;
            background-color: #6f42c1;
            color: #ffffff;
            border: none;
            border-radius: 6px;
            font-size: 14px;
            font-weight: 700;
            font-family: Arial, Helvetica, sans-serif;
            cursor: pointer;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.4);
        }
        .toggle-weight-btn:hover {
            background-color: #5a349c;
        }
        body.hide-weight .weight-col {
            display: none;
        }

        p {
            margin: 0;
            padding: 0;
            font-size: 12px;
        }

        .print-btn {
            position: fixed;
            top: 24px;
            right: 24px;
            z-index: 1000;
            padding: 10px 22px;
            background-color: #1f6feb;
            color: #ffffff;
            border: none;
            border-radius: 6px;
            font-size: 14px;
            font-weight: 700;
            font-family: Arial, Helvetica, sans-serif;
            cursor: pointer;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.4);
        }
        .print-btn:hover {
            background-color: #1a5fc9;
        }

        /* Off-screen area used only to measure real rendered heights.
           Same content width (19cm = 21cm page - 2x1cm padding) as the
           final printed page, so wrapping/heights match exactly.
           Widened to 27.7cm (29.7cm landscape page - 2x1cm padding) when
           the weight columns are shown and the page switches to landscape. */
        .wo-measure {
            position: absolute;
            left: -99999px;
            top: 0;
            width: 19cm;
            visibility: hidden;
        }
        body.landscape .wo-measure {
            width: 27.7cm;
        }
        body.hide-weight .wo-measure {
            width: 19.5cm; /* 21cm page - 1cm left - 0.5cm right */
        }

        .wo-page-height-probe {
            width: 1cm;
            height: 0;
            position: absolute;
            visibility: hidden;
        }

        .wo-loading-note {
            color: #cccccc;
            text-align: center;
            font-size: 13px;
        }

        /* ---- Header: logo / title / WO no & date ---- */
        .wo-top-row {
            display: flex;
            align-items: flex-start;
        }
        .wo-top-row .wo-logo {
            width: 33.33%;
        }
        .wo-top-row .wo-title {
            width: 33.33%;
            font-size: 16px;
            font-weight: 700;
            text-align: center;
            font-family: 'Times New Roman', Times, serif;
        }
        .wo-top-row .wo-meta {
            width: 33.33%;
            text-align: right;
        }
        .wo-top-row .wo-meta div {
            margin-bottom: 2px;
        }

        .wo-company-name {
            font-size: 18px;
            font-weight: 700;
            text-align: left;
            font-family: 'Times New Roman', Times, serif;
            margin-top: 4px;
        }

        .wo-section-heading {
            width: 100%;
            margin-top: 12px;
            font-size: 12px;
        }
        .wo-detail-row {
            display: flex;
            margin-top: 2px;
        }
        .wo-detail-row .wo-detail-label {
            width: 88px;
            flex-shrink: 0;
            font-size: 12px;
        }
        .wo-detail-row .wo-detail-colon {
            width: 12px;
            flex-shrink: 0;
        }
        .wo-detail-row .wo-detail-value {
            flex: 1;
        }

        .wo-contd-label {
            font-size: 12px;
            font-weight: 700;
            margin-bottom: 6px;
        }

        .wo-notes {
            margin-top: 10px;
        }
        .wo-notes-heading {
            font-size: 12px;
            font-weight: 700;
            text-decoration: underline;
            margin-bottom: 4px;
        }
        .wo-notes-body {
            font-size: 11px;
            white-space: normal;
            overflow-wrap: break-word;
            word-break: break-word;
        }

        /* ---- Work order details table ----
               table-layout: fixed + a shared colgroup means every
               table (measurement AND final printed pages) computes
               IDENTICAL column widths regardless of which rows it
               holds. That's what makes a row's measured height a
               reliable prediction of its printed height. */
        .wo-details-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin-top: 12px;
            border: 1.5px solid #595959;
        }
        .wo-details-table th,
        .wo-details-table td {
            border: 1px solid #c2c2c2;
            padding: 4px 4px;
            font-size: 10.5px;
            text-align: center;
            vertical-align: middle;
        }
        .wo-details-table th {
            font-weight: 700;
            text-transform: uppercase;
            font-size: 9.5px;
        }
        .wo-details-table th small {
            display: block;
            font-size: 8px;
            font-weight: 600;
            text-transform: uppercase;
            line-height: 1.2;
        }
        .wo-details-table th.wo-th-blank {
            border: none;
            background: none;
        }
        /* Outer edge of the whole grid stays a normal-weight border;
           only the inner grid lines between cells are light. */
        .wo-details-table tr:first-child th {
            border-top: 1.5px solid #595959;
        }
        .wo-details-table tr:last-child td {
            border-bottom: 1.5px solid #595959;
        }
        .wo-details-table th:first-child,
        .wo-details-table td:first-child {
            border-left: 1.5px solid #595959;
        }
        .wo-details-table th:last-child,
        .wo-details-table td:last-child {
            border-right: 1.5px solid #595959;
        }
        .wo-details-table td.text-left {
            text-align: left;
            overflow-wrap: break-word;
            word-break: break-word;
        }
        .wo-details-table td.text-right {
            text-align: right;
            padding-right: 6px;
        }
        .wo-details-table td.decimal-align {
            padding-right: 4px;
            text-align: right;
        }
        .wo-details-table td.decimal-align > span {
            display: inline-block;
            font-variant-numeric: tabular-nums;
        }
        .wo-details-table td.decimal-align .da-int {
            text-align: right;
        }
        .wo-details-table td.decimal-align .da-dec {
            text-align: left;
            min-width: 2.5ch;
        }
        .wo-details-table td.nowrap {
            white-space: nowrap;
        }
        .wo-details-table td.wrap {
            overflow-wrap: break-word;
            word-break: break-word;
            white-space: normal;
        }
        .wo-details-table tbody td {
            height: 20px;
        }
        /* Location a little smaller than the other cells so words like STAIRCASE fit the column */
        .wo-details-table td.loc-cell {
            font-size: 9.5px;
        }
        .wo-details-table tfoot td {
            font-weight: 700;
            font-size: 11px;
            border: 1px solid #c2c2c2;
            border-top: 2px solid #595959;
            border-bottom: 1.5px solid #595959;
        }
        /* First and last cells keep the outer dark border on their sides */
        .wo-details-table tfoot td:first-child {
            border-left: 1.5px solid #595959;
        }
        .wo-details-table tfoot td:last-child {
            border-right: 1.5px solid #595959;
        }

        .col-sl      { width: 3%; }
        .col-window  { width: 6%; }   /* was 5%: "FRAME-1" wrapped; 1% taken from Description */
        .col-width   { width: 5%; }
        .col-x       { width: 2%; }
        .col-height  { width: 5%; }
        .col-loc     { width: 7%; }
        .col-desc    { width: 18.4%; }
        .col-area    { width: 7%; }
        .col-qty     { width: 5%; }
        .col-rate    { width: 7%; }
        .col-amount  { width: 8.6%; }
        .col-fr      { width: 6%; }
        .col-sh      { width: 6%; }
        .col-frsh    { width: 6%; }
        .col-frshqty { width: 8%; }

        /* Weight columns hidden -> the remaining 11 columns are widened to
           fill the freed-up width instead of leaving blank space on the right.
           WINDOW NO. is wide enough for names like FRAME-21 / FRAMES-31 on one line. */
        body.hide-weight .col-sl      { width: 3.99%; }
        body.hide-weight .col-window  { width: 9.58%; }
        body.hide-weight .col-width   { width: 6.63%; }
        body.hide-weight .col-x       { width: 2.63%; }
        body.hide-weight .col-height  { width: 6.63%; }
        body.hide-weight .col-loc     { width: 9.26%; }
        body.hide-weight .col-desc    { width: 24.25%; }
        body.hide-weight .col-area    { width: 8.77%; }
        body.hide-weight .col-qty     { width: 6.63%; }
        body.hide-weight .col-rate    { width: 9.65%; }
        body.hide-weight .col-amount  { width: 11.98%; }
    </style>
</head>
<body>
    <button type="button" id="toggleWeightBtn" class="toggle-weight-btn no-print">⚖ Hide Weight Details</button>
    <button type="button" class="print-btn no-print" onclick="window.print()">🖨 Print</button>

    <!-- ===== Off-screen templates used only to measure real heights ===== -->
    <div class="wo-measure" id="wo-measure">

        <div id="wo-measure-header">
            <div class="wo-top-row">
                <div class="wo-logo">
                    <img src="./dist/assets/img/logo.jpg" width="55px" alt="logo">
                </div>
                <div class="wo-title">WORK ORDER</div>
                <div class="wo-meta">
                    <div>Work Order No : <b><?php echo htmlspecialchars($work_order['work_order_no']); ?></b></div>
                    <div>Work Order Date : <?php echo $work_order['work_order_date'] ? date('d/m/Y', strtotime($work_order['work_order_date'])) : ''; ?></div>
                </div>
            </div>

            <div class="wo-company-name">
                <?php echo htmlspecialchars($company_details['company_name'] ?? 'SHOWLITE ALUMINIUM INDUSTRIES (P) LTD.'); ?>
            </div>

            <div class="wo-section-heading"><b><u>Client &amp; Site Details :</u></b></div>
            <div class="wo-detail-row">
                <div class="wo-detail-label">Client Name</div>
                <div class="wo-detail-colon">:</div>
                <div class="wo-detail-value"><b><?php echo htmlspecialchars($client['name'] ?? ''); ?></b></div>
            </div>
            <div class="wo-detail-row">
                <div class="wo-detail-label">Client Address</div>
                <div class="wo-detail-colon">:</div>
                <div class="wo-detail-value"><?php echo htmlspecialchars($client['address'] ?? ''); ?></div>
            </div>
            <div class="wo-detail-row">
                <div class="wo-detail-label">Site Name</div>
                <div class="wo-detail-colon">:</div>
                <div class="wo-detail-value"><?php echo htmlspecialchars($site['site_name'] ?? ''); ?></div>
            </div>
            <div class="wo-detail-row">
                <div class="wo-detail-label">Site Address</div>
                <div class="wo-detail-colon">:</div>
                <div class="wo-detail-value"><?php echo htmlspecialchars($site['site_address'] ?? ''); ?></div>
            </div>
        </div>

        <div class="wo-contd-label" id="wo-measure-contd">
            Work Order No : <?php echo htmlspecialchars($work_order['work_order_no']); ?> (Continued)
        </div>

        <table class="wo-details-table" id="wo-measure-thead-table">
            <colgroup>
                <col class="col-sl"><col class="col-window"><col class="col-width"><col class="col-x">
                <col class="col-height"><col class="col-loc"><col class="col-desc"><col class="col-area">
                <col class="col-qty"><col class="col-rate"><col class="col-amount"><col class="col-fr weight-col">
                <col class="col-sh weight-col"><col class="col-frsh weight-col"><col class="col-frshqty weight-col">
            </colgroup>
            <thead>
                <tr class="weight-col">
                    <th colspan="11" class="wo-th-blank"></th>
                    <th colspan="4">WEIGHT (KG.)</th>
                </tr>
                <tr>
                    <th>SL. NO.</th>
                    <th>WINDOW NO.</th>
                    <th>WIDTH <small style="text-transform:none;">(mm)</small></th>
                    <th>X</th>
                    <th>HEIGHT <small style="text-transform:none;">(mm)</small></th>
                    <th style="text-align:left;">LOCATION</th>
                    <th style="text-align:left;">DESCRIPTION</th>
                    <th style="text-align:right; padding-right:6px;">AREA <small>(SQFT)</small></th>
                    <th style="text-align:right; padding-right:6px;">QTY <small>(NO.)</small></th>
                    <th style="text-align:right; padding-right:6px;">UNIT RATE (Rs.)</th>
                    <th style="text-align:right; padding-right:6px;">AMOUNT (Rs.)</th>
                    <th class="weight-col" style="text-align:right; padding-right:6px;">FR <small>(EACH)</small></th>
                    <th class="weight-col" style="text-align:right; padding-right:6px;">SH <small>(EACH)</small></th>
                    <th class="weight-col" style="text-align:right; padding-right:6px;">FR+SH <small>(EACH)</small></th>
                    <th class="weight-col" style="text-align:right; padding-right:6px;">(FR + SH) x QTY</th>
                </tr>
            </thead>
        </table>

        <table class="wo-details-table" id="wo-measure-tfoot-table">
            <colgroup>
                <col class="col-sl"><col class="col-window"><col class="col-width"><col class="col-x">
                <col class="col-height"><col class="col-loc"><col class="col-desc"><col class="col-area">
                <col class="col-qty"><col class="col-rate"><col class="col-amount"><col class="col-fr weight-col">
                <col class="col-sh weight-col"><col class="col-frsh weight-col"><col class="col-frshqty weight-col">
            </colgroup>
            <tfoot>
                <tr>
                    <td colspan="7" class="text-right">TOTAL</td>
                    <td class="text-right"><?php echo number_format($total_area, 3, '.', ''); ?></td>
                    <td class="text-right"><?php echo number_format($total_qty, 2, '.', ''); ?></td>
                    <td></td>
                    <td class="text-right"><?php echo inr_format($total_amount); ?></td>
                    <td colspan="3" class="weight-col"></td>
                    <td class="text-right weight-col"><?php echo number_format($total_fs_qty, 3, '.', ''); ?></td>
                </tr>
            </tfoot>
        </table>

        <!-- All real data rows, unpaginated. JS measures each row's
             actual rendered height, then buckets them into pages. -->
        <table class="wo-details-table" id="wo-master-table">
            <colgroup>
                <col class="col-sl"><col class="col-window"><col class="col-width"><col class="col-x">
                <col class="col-height"><col class="col-loc"><col class="col-desc"><col class="col-area">
                <col class="col-qty"><col class="col-rate"><col class="col-amount"><col class="col-fr weight-col">
                <col class="col-sh weight-col"><col class="col-frsh weight-col"><col class="col-frshqty weight-col">
            </colgroup>
            <tbody id="wo-master-tbody">
                <?php if (empty($work_order_details)): ?>
                    <tr>
                        <td colspan="<?php echo WO_COLUMNS; ?>">No details found for this work order.</td>
                    </tr>
                <?php else: ?>
                    <?php $sl = 1; foreach ($work_order_details as $d): ?>
                        <tr>
                            <td class="nowrap"><?php echo $sl++; ?></td>
                            <td class="wrap"><?php echo htmlspecialchars($d['window_no']); ?></td>
                            <td class="nowrap"><?php echo natural_number($d['width']); ?></td>
                            <td class="nowrap">X</td>
                            <td class="nowrap"><?php echo natural_number($d['height']); ?></td>
                            <td class="text-left loc-cell"><?php echo htmlspecialchars($d['location']); ?></td>
                            <td class="text-left"><?php echo htmlspecialchars($d['description']); ?></td>
                            <td class="text-right nowrap"><?php echo number_format($d['area_sft'], 3, '.', ''); ?></td>
                            <td class="text-right nowrap"><?php echo number_format($d['quantity'], 2, '.', ''); ?></td>
                            <td class="decimal-align nowrap"><?php echo decimal_align(inr_format($d['unit_rate'])); ?></td>
                            <td class="text-right nowrap"><?php echo inr_format($d['total_amount']); ?></td>
                            <td class="text-right nowrap weight-col"><?php echo number_format($d['frame'], 3, '.', ''); ?></td>
                            <td class="text-right nowrap weight-col"><?php echo number_format($d['shutter'], 3, '.', ''); ?></td>
                            <td class="text-right nowrap weight-col"><?php echo number_format($d['frame_shutter'], 3, '.', ''); ?></td>
                            <td class="text-right nowrap weight-col"><?php echo number_format($d['total_frame_shutter_qty'], 3, '.', ''); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                <?php $sl = isset($sl) ? $sl : 1; ?>
                <?php foreach ($charge_rows as $c): ?>
                    <?php $is_discount = $c['row_type'] === 'DISCOUNT'; ?>
                    <tr>
                        <td class="nowrap"><?php echo $sl++; ?></td>
                        <td colspan="6" class="text-left"><b><?php echo $is_discount ? 'DISCOUNT' : 'ADDITIONAL CHARGE'; ?>:</b> <?php echo htmlspecialchars($c['description']); ?></td>
                        <td></td>
                        <td></td>
                        <td></td>
                        <td class="text-right nowrap"><?php echo inr_format($c['total_amount']); ?></td>
                        <td class="weight-col"></td>
                        <td class="weight-col"></td>
                        <td class="weight-col"></td>
                        <td class="weight-col"></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <?php if (trim((string)($work_order['work_order_notes'] ?? '')) !== ''): ?>
            <div class="wo-notes" id="wo-measure-notes">
                <div class="wo-notes-heading">Notes :</div>
                <div class="wo-notes-body"><?php echo nl2br(htmlspecialchars($work_order['work_order_notes'])); ?></div>
            </div>
        <?php endif; ?>
    </div>

    <div class="wo-page-height-probe" id="wo-page-height-probe"></div>

    <!-- Final, paginated pages get built in here by JS -->
    <div id="wo-pages">
        <p class="wo-loading-note no-print">Preparing preview…</p>
    </div>

    <script>
    (function () {
        function whenReady(cb) {
            if (document.readyState === 'complete') {
                cb();
            } else {
                window.addEventListener('load', cb);
            }
        }

        whenReady(function () {
            setPageOrientation(true); // weight columns shown by default -> landscape
            try {
                buildPages();
            } catch (err) {
                console.error('Work order pagination failed, showing fallback view:', err);
                var measure = document.getElementById('wo-measure');
                var pagesEl = document.getElementById('wo-pages');
                if (measure && pagesEl) {
                    measure.classList.remove('wo-measure');
                    measure.style.position = 'static';
                    measure.style.left = '0';
                    measure.style.visibility = 'visible';
                    measure.style.width = 'auto';
                    var wrap = document.createElement('section');
                    wrap.className = 'print_page';
                    wrap.appendChild(measure);
                    pagesEl.innerHTML = '';
                    pagesEl.appendChild(wrap);
                }
            }
        });

        function buildPages() {
            var measure = document.getElementById('wo-measure');
            var pagesEl = document.getElementById('wo-pages');
            var probe = document.getElementById('wo-page-height-probe');

            var pxPerCm = probe.getBoundingClientRect().width;
            var SAFETY_MARGIN_CM = 1.2;
            var isLandscape = document.body.classList.contains('landscape');
            var PAGE_HEIGHT_CM = isLandscape ? 19.7 : 27.7; // page height minus 2x1cm padding
            var PAGE_CONTENT_HEIGHT = pxPerCm * (PAGE_HEIGHT_CM - SAFETY_MARGIN_CM);

            var headerEl = document.getElementById('wo-measure-header');
            var contdEl = document.getElementById('wo-measure-contd');
            var theadEl = document.querySelector('#wo-measure-thead-table thead');
            var tfootEl = document.querySelector('#wo-measure-tfoot-table tfoot');
            var notesEl = document.getElementById('wo-measure-notes');
            var colgroupSource = document.querySelector('#wo-master-table colgroup');
            var masterRows = Array.prototype.slice.call(
                document.querySelectorAll('#wo-master-tbody > tr')
            );

            var headerHeight = headerEl.getBoundingClientRect().height;
            var contdHeight = contdEl.getBoundingClientRect().height;
            var theadHeight = theadEl.getBoundingClientRect().height;
            var tfootHeight = tfootEl.getBoundingClientRect().height;
            var notesHeight = notesEl ? notesEl.getBoundingClientRect().height : 0;

            // ---- Bucket rows into pages by REAL measured height ----
            // A 1-line row and a 4-line-description row are treated
            // identically here: whatever doesn't fit the remaining
            // budget spills onto a fresh page automatically. The TOTAL
            // row (and the Notes block right after it) always land on
            // the last page, right after the last data row, so their
            // height must be reserved on that page too.
            var pages = [];
            var current = [];
            var isFirst = true;
            var used = 0;
            var budget = PAGE_CONTENT_HEIGHT - headerHeight - theadHeight;

            masterRows.forEach(function (row, idx) {
                var h = row.getBoundingClientRect().height;
                var isLastRow = idx === masterRows.length - 1;
                var neededBudget = isLastRow ? budget - tfootHeight - notesHeight : budget;
                if (used + h > neededBudget && current.length > 0) {
                    pages.push({ rows: current, first: isFirst });
                    current = [];
                    isFirst = false;
                    used = 0;
                    budget = PAGE_CONTENT_HEIGHT - contdHeight - theadHeight;
                }
                current.push(row);
                used += h;
            });
            pages.push({ rows: current, first: isFirst });

            // ---- Render final pages ----
            pagesEl.innerHTML = '';
            pages.forEach(function (page, idx) {
                var isLast = idx === pages.length - 1;

                var section = document.createElement('section');
                section.className = 'print_page' + (isLast ? '' : ' wo-page-break');

                if (page.first) {
                    section.appendChild(headerEl.cloneNode(true));
                } else {
                    section.appendChild(contdEl.cloneNode(true));
                }

                var table = document.createElement('table');
                table.className = 'wo-details-table';
                table.appendChild(colgroupSource.cloneNode(true));
                table.appendChild(theadEl.cloneNode(true));

                var tbody = document.createElement('tbody');
                page.rows.forEach(function (row) {
                    tbody.appendChild(row.cloneNode(true)); // clone — keep the original in #wo-measure so buildPages() can re-run on toggle
                });
                table.appendChild(tbody);

                if (isLast) {
                    table.appendChild(tfootEl.cloneNode(true));
                }

                section.appendChild(table);

                if (isLast && notesEl) {
                    section.appendChild(notesEl.cloneNode(true));
                }

                pagesEl.appendChild(section);
            });
        }

        function setPageOrientation(landscape) {
            document.body.classList.toggle('landscape', landscape);
            document.getElementById('wo-page-size-style').textContent =
                '@page { size: A4 ' + (landscape ? 'landscape; margin: 1cm' : 'portrait; margin: 1cm 0.5cm 1cm 1cm') + '; }';
        }

        document.getElementById('toggleWeightBtn').addEventListener('click', function () {
            var hiding = document.body.classList.toggle('hide-weight');
            setPageOrientation(!hiding);
            this.textContent = hiding ? '⚖ Show Weight Details' : '⚖ Hide Weight Details';
            try {
                buildPages();
            } catch (err) {
                console.error('Work order pagination failed on toggle:', err);
            }
        });
    })();
    </script>
</body>
</html>