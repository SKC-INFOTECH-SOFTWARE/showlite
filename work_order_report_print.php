<?php
date_default_timezone_set('Asia/Kolkata');

include "./config/db.php";
include "./config/session.php";
require_once "./config/format_helpers.php";   // inr_format(): Indian comma grouping for the W.O. Amount

$from_date     = $_GET['from_date'] ?? '';
$to_date       = $_GET['to_date'] ?? '';
require_once "./config/date_range.php"; [$from_date, $to_date] = report_date_range($from_date, $to_date);  // valid dates only, reversed range swapped
$work_order_no = trim($_GET['work_order_no'] ?? '');
$client_id     = (int)($_GET['client_id'] ?? 0);
$site_id       = (int)($_GET['site_id'] ?? 0);

/*---------------- Company Details ----------------*/
$company = [];
$companyQry = $conn->query("SELECT company_name, email, phone_no FROM company_details_master LIMIT 1");

if ($companyQry && $companyQry->num_rows) {
    $company = $companyQry->fetch_assoc();
}

/*---------------- Fetch Dynamic Names for Applied Filters ----------------*/
$filter_client_name = '';
$filter_site_name = '';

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

/*---------------- Report Query ----------------*/
$sql = "SELECT wo.work_order_no, wo.work_order_date, wo.grand_total_amount, wo.total_qty, wo.total_area_sft, cm.name AS client_name, sm.site_name FROM work_orders wo JOIN client_master cm ON wo.client_id=cm.client_id JOIN site_master sm ON wo.site_id=sm.site_id WHERE 1=1";
$params = [];
$types = '';

if ($from_date != '') {
    $sql .= " AND wo.work_order_date>=?";
    $params[] = $from_date;
    $types .= "s";
}

if ($to_date != '') {
    $sql .= " AND wo.work_order_date<=?";
    $params[] = $to_date;
    $types .= "s";
}

if ($work_order_no != '') {
    $sql .= " AND wo.work_order_no = ?";
    $params[] = $work_order_no;
    $types .= "s";
}

if ($client_id) {
    $sql .= " AND wo.client_id=?";
    $params[] = $client_id;
    $types .= "i";
}

if ($site_id) {
    $sql .= " AND wo.site_id=?";
    $params[] = $site_id;
    $types .= "i";
}

// Same W.O. Date order as the report screen (date_order comes in the URL; default newest first)
$date_order = (isset($_GET['date_order']) && strtolower($_GET['date_order']) === 'asc') ? 'ASC' : 'DESC';
$sql .= " ORDER BY wo.work_order_date " . $date_order . ", wo.work_order_id " . $date_order;
$stmt = $conn->prepare($sql);

if (count($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$result = $stmt->get_result();

// Pulled into an array (rather than streamed row-by-row) since the client-side
// paginator needs every row available up front to lay out pages.
$rows = [];
$total = 0;
$total_qty = 0;
$total_area_sft = 0;
while ($row = $result->fetch_assoc()) {
    $rows[] = $row;
    $total += (float)$row['grand_total_amount'];
    $total_qty += (float)$row['total_qty'];
    $total_area_sft += (float)$row['total_area_sft'];
}

$has_filters = ($from_date != '' || $to_date != '' || $work_order_no != '' || $client_id > 0 || $site_id > 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Work Order Report</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style id="pageSizeStyle">
        @page { size: A4 portrait; margin: 6mm; }
    </style>
    <style>
        /* Real A4 Screen Live Preview Styles */
        html, body {
            margin: 0;
            padding: 0;
            background-color: #212529; /* Dark workspace background */
        }

        .workspace-container {
            display: flex;
            flex-direction: column;
            align-items: center;
            padding: 40px 0;
        }

        .print-btn-container {
            margin-bottom: 20px;
            width: 210mm;
            display: flex;
            justify-content: flex-end;
            gap: 10px;
        }
        body.landscape .print-btn-container {
            width: 297mm;
        }

        .print-btn-container button {
            color: white;
            border: none;
            padding: 10px 20px;
            font-size: 13px;
            font-weight: 600;
            border-radius: 6px;
            cursor: pointer;
            transition: background-color 0.2s;
            box-shadow: 0 4px 6px rgba(0,0,0,0.3);
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        #printBtn { background-color: #0056b3; }
        #printBtn:hover { background-color: #004085; }

        #toggleColsBtn { background-color: #495057; }
        #toggleColsBtn:hover { background-color: #343a40; }
        #toggleColsBtn.active { background-color: #6f42c1; }
        #toggleColsBtn.active:hover { background-color: #5a349c; }

        /* Simulated A4 Sheet Layout -- one .a4-page per printed page */
        .a4-page {
            width: 210mm;
            min-height: 297mm;
            min-width: 0;
            padding: 6mm;
            margin: 0 auto 20px auto;
            background-color: #ffffff;
            box-shadow: 0 0 20px rgba(0, 0, 0, 0.6);
            box-sizing: border-box;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 12px;
            color: #000000;
            line-height: 1.4;
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }
        body.landscape .a4-page {
            width: 297mm;
            min-height: 210mm;
        }

        .page-body { flex: 1 0 auto; min-width: 0; }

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

        /* Standard Ledger Grid Layout: normal outer border, light thin internal grid lines */
        .data-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
            table-layout: fixed;
            border: 1px solid #000000;
        }

        .data-table th, .data-table td {
            border: 1px solid #ccc;
            padding: 6px 8px;
            vertical-align: middle;
            overflow-wrap: break-word;
            word-break: break-word;
            font-size: 12px;
        }

        .data-table th {
            background-color: #ffffff;
            font-weight: bold;
            text-transform: uppercase;
            border-bottom: 1px solid #000000;
        }

        /* Column alignment: SL.NO & W.O. DATE centered, W.O./CLIENT/SITE left,
           QTY / AMOUNT / AREA right. */
        .data-table td:nth-child(1), .data-table th:nth-child(1) { text-align: center; }
        .data-table td:nth-child(2), .data-table th:nth-child(2) { text-align: center; }
        .data-table td:nth-child(3), .data-table th:nth-child(3) { text-align: left; }
        .data-table td:nth-child(4), .data-table th:nth-child(4) { text-align: left; }
        .data-table td:nth-child(5), .data-table th:nth-child(5) { text-align: left; }
        .data-table td:nth-child(6), .data-table th:nth-child(6) { text-align: right; }
        .data-table td:nth-child(7), .data-table th:nth-child(7) { text-align: right; }
        .data-table td:nth-child(8), .data-table th:nth-child(8) { text-align: right; }

        /* Optional QTY / AREA columns -- hidden unless toggled on */
        .opt-col { display: none; }
        body.show-qty-area .opt-col { display: table-cell; }

        .data-table tfoot th {
            font-weight: bold;
            font-size: 12px;
            border: 1px solid #ccc;
            border-top: 1px solid #000000;
        }

        /* Page number line at the bottom of every sheet */
        .page-footer {
            margin-top: 12px;
            padding-top: 6px;
            border-top: 1px solid #999;
            text-align: center;
            font-size: 10px;
            color: #444;
        }

        /* Perfect Print Rules override */
        @media print {
            html, body {
                background-color: #ffffff;
            }
            .workspace-container {
                padding: 0;
            }
            .print-btn-container {
                display: none;
            }
            .a4-page {
                width: 100%;
                min-height: 285mm; /* portrait: 297mm page minus 2 x 6mm @page margin */
                padding: 0;
                margin: 0;
                box-shadow: none;
                page-break-after: always;
            }
            body.landscape .a4-page {
                min-height: 198mm; /* landscape: 210mm page minus 2 x 6mm @page margin */
            }
            .a4-page:last-child {
                page-break-after: auto;
            }
            .data-table th {
                font-size: 11px;
            }
            tr { page-break-inside: avoid; }
        }

        @media print{
            html, body { 
                background-color: #ffffff;
                width: 100%;
            }
            .workspace-container { 
                padding: 0; 
                width: 100%;
            }
            .print-btn-container { 
                display: none; 
            }
            .a4-page { 
                width: 100% !important; 
                max-width: 100% !important;
                min-height: 285mm; 
                padding: 0; 
                margin: 0; 
                box-shadow: none; 
                page-break-after: always; 
                box-sizing: border-box;
            } 
            body.landscape .a4-page { 
                min-height: 198mm; 
                width: 100% !important;
            }
            .a4-page:last-child { 
                page-break-after: auto; 
            }
            .data-table {
                width: 100% !important;
                table-layout: fixed;
            }
            .data-table th, .data-table td { 
                font-size: 10px; 
                padding: 4px 5px;
            }
            tr { 
                page-break-inside: avoid; 
            }
        }
    </style>
</head>
<body>

    <div class="workspace-container">

        <!-- Interactive Actions View Bar -->
        <div class="print-btn-container">
            <button type="button" id="toggleColsBtn"><i class="fa-solid fa-table-columns"></i> Show Qty &amp; Area</button>
            <button type="button" id="printBtn"><i class="fa-solid fa-print"></i> PRINT REPORT</button>
        </div>

        <!-- Pages are generated here by JS (paginate()), one .a4-page per sheet -->
        <div id="pagesContainer"></div>

    </div>

    <!-- ---------- Templates used by the JS paginator (never rendered directly) ---------- -->

    <template id="pageHeaderTemplate">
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
                        <strong>Work Order Report</strong><br>
                        <?php echo date("d/m/Y h:i A"); ?>
                    </div>
                </td>
            </tr>
        </table>
    </template>

    <?php if ($has_filters): ?>
    <template id="filterSectionTemplate">
        <div class="filter-section">
            <div class="filter-grid">
                <div class="filter-row">
                    <?php if ($from_date != ''): ?>
                        <div class="filter-item"><strong>From:</strong> <?php echo date('d-m-Y', strtotime($from_date)); ?></div>
                    <?php endif; ?>
                    <?php if ($to_date != ''): ?>
                        <div class="filter-item"><strong>To:</strong> <?php echo date('d-m-Y', strtotime($to_date)); ?></div>
                    <?php endif; ?>
                    <?php if ($work_order_no != ''): ?>
                        <div class="filter-item"><strong>W.O. No.:</strong> <?php echo htmlspecialchars($work_order_no); ?></div>
                    <?php endif; ?>
                    <?php if ($client_id > 0 && !empty($filter_client_name)): ?>
                        <div class="filter-item"><strong>Client:</strong> <?php echo htmlspecialchars($filter_client_name); ?></div>
                    <?php endif; ?>
                    <?php if ($site_id > 0 && !empty($filter_site_name)): ?>
                        <div class="filter-item"><strong>Site:</strong> <?php echo htmlspecialchars($filter_site_name); ?></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </template>
    <?php endif; ?>

    <template id="tableHeadTemplatePortrait">
        <thead>
            <tr>
                <th style="width:5%; white-space:nowrap;">SL.NO.</th>
                <th style="width:12%">W.O. DATE <?php echo $date_order === 'ASC' ? '&uarr;' : '&darr;'; ?></th>
                <th style="width:15%">W.O. NO.</th>
                <th style="width:26%">CLIENT NAME</th>
                <th style="width:22%">SITE NAME</th>
                <th style="width:20%">AMOUNT (Rs.)</th>
            </tr>
        </thead>
    </template>

    <template id="tableHeadTemplateLandscape">
        <thead>
            <tr>
            <th style="width:4%; white-space:nowrap;">SL.NO.</th>
            <th style="width:10%">W.O. DATE <?php echo $date_order === 'ASC' ? '&uarr;' : '&darr;'; ?></th>
            <th style="width:14%">W.O. NO.</th>
            <th style="width:21%">CLIENT NAME</th>
            <th style="width:18%">SITE NAME</th>
            <th style="width:11%" class="opt-col">W.O. QTY (Nos.)</th>
            <th style="width:12%">AMOUNT (Rs.)</th>
            <th style="width:11%" class="opt-col">AREA (sqft)</th>
            </tr>
        </thead>
    </template>

    <!-- One <tr> per work order; consumed and cloned row-by-row by the paginator -->
    <table id="masterRows" style="display:none">
        <tbody>
            <?php $i = 1; foreach ($rows as $row): ?>
                <tr>
                    <td><?php echo $i++; ?></td>
                    <td><?php echo date('d/m/Y', strtotime($row['work_order_date'])); ?></td>
                    <td><?php echo htmlspecialchars($row['work_order_no']); ?></td>
                    <td><?php echo htmlspecialchars($row['client_name']); ?></td>
                    <td><?php echo htmlspecialchars($row['site_name']); ?></td>
                    <td class="opt-col"><?php echo number_format($row['total_qty'], 2); ?></td>
                    <td><?php echo inr_format($row['grand_total_amount'], 2); ?></td>
                    <td class="opt-col"><?php echo number_format($row['total_area_sft'], 3); ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($rows)): ?>
                <tr><td colspan="8" style="padding: 20px;">No matching records found for the selected timeline.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>

    <template id="tableFootTemplate">
    <tfoot>
        <tr>
        <th colspan="5" style="text-align:right">TOTAL</th>
        <th class="opt-col" style="text-align:right"><?php echo number_format($total_qty, 2); ?></th>
        <th style="text-align:right"><?php echo inr_format($total, 2); ?></th>
        <th class="opt-col" style="text-align:right"><?php echo number_format($total_area_sft, 3); ?></th>
        </tr>
    </tfoot>
    </template>

    <script>
        (function() {
            var MM_TO_PX = 96 / 25.4; // CSS px per mm at the standard 96dpi reference
            var PAGE_PADDING_MM = 6; // matches .a4-page padding: 6mm (all sides)
            var FOOTER_RESERVE_PX = 70; // space for the page-number line + its margin/border
            var SAFETY_FACTOR = 0.92; // headroom against drift between our on-screen estimate
                                       // and how the real print engine actually rasterizes text

            var pagesContainer = document.getElementById('pagesContainer');
            var masterRowsBody = document.querySelector('#masterRows tbody');
            var allRows = Array.prototype.slice.call(masterRowsBody.querySelectorAll('tr'));
            var hasNoDataRow = allRows.length === 1 && allRows[0].children.length === 1;

            var pageHeaderHTML = document.getElementById('pageHeaderTemplate').innerHTML;
            var filterTpl = document.getElementById('filterSectionTemplate');
            var filterSectionHTML = filterTpl ? filterTpl.innerHTML : '';
            var tableHeadHTMLPortrait = document.getElementById('tableHeadTemplatePortrait').innerHTML;
            var tableHeadHTMLLandscape = document.getElementById('tableHeadTemplateLandscape').innerHTML;
            var tableHeadHTML = tableHeadHTMLPortrait; // updated at the top of paginate() per current orientation
            var tableFootHTML = document.getElementById('tableFootTemplate').innerHTML;

            function pageContentHeightPx(landscape) {
                var pageHeightMm = landscape ? 210 : 297;
                var usableMm = pageHeightMm - (PAGE_PADDING_MM * 2);
                return ((usableMm * MM_TO_PX) - FOOTER_RESERVE_PX) * SAFETY_FACTOR;
            }

            // Builds one offscreen page (not attached to pagesContainer) used purely to
            // measure how many rows fit before overflowing the page height.
            //
            // IMPORTANT: the real .a4-page has `min-height: 297mm` + a flex column layout
            // (so the page-footer can sit pinned to the bottom of a page that has less
            // content than a full sheet). If we measured THAT element's scrollHeight, it
            // would always report at least a full page's height regardless of how little
            // content is on it -- which made every page look "full" after just one row.
            // The measurement clone below strips min-height/flex so scrollHeight reflects
            // only the actual stacked content (header + optional filter box + table).
            function buildMeasurePage(isFirstPage) {
                var page = document.createElement('div');
                page.className = 'a4-page';
                page.style.position = 'absolute';
                page.style.visibility = 'hidden';
                page.style.left = '-9999px';
                page.style.top = '0';
                page.style.minHeight = '0';
                page.style.display = 'block';

                var body = document.createElement('div');
                body.className = 'page-body';
                body.innerHTML = pageHeaderHTML + (isFirstPage && filterSectionHTML ? filterSectionHTML : '');

                var table = document.createElement('table');
                table.className = 'data-table';
                table.innerHTML = tableHeadHTML;
                var tbody = document.createElement('tbody');
                table.appendChild(tbody);
                body.appendChild(table);
                page.appendChild(body);

                document.body.appendChild(page);
                return { page: page, tbody: tbody };
            }

            function appendRows(tbody, rows, fromIdx, toIdx) {
                var frag = document.createDocumentFragment();
                for (var i = fromIdx; i < toIdx; i++) {
                    frag.appendChild(rows[i].cloneNode(true));
                }
                tbody.appendChild(frag);
            }

            // Figures out how many of rowsLeft[0..] fit on one page, without measuring
            // row-by-row (which would mean thousands of forced layout reflows on a large
            // report). Instead: append a batch, measure once, extrapolate an estimated
            // row count from the average, jump straight there, then fine-tune by a small
            // number of individual add/remove steps to correct for rows whose height
            // differs from the average (e.g. wrapped long text).
            function countRowsForPage(rowsLeft, isFirstPage, maxHeight) {
                var total = rowsLeft.length;
                var measured = buildMeasurePage(isFirstPage);
                var BATCH = 100;
                var sampleSize = Math.min(BATCH, total);

                var baseHeight = measured.page.scrollHeight;
                appendRows(measured.tbody, rowsLeft, 0, sampleSize);
                var sampleHeight = measured.page.scrollHeight;
                var perRow = (sampleHeight - baseHeight) / sampleSize;
                if (!isFinite(perRow) || perRow <= 0) perRow = 16; // sane fallback

                var count = sampleSize;

                if (measured.page.scrollHeight <= maxHeight && sampleSize < total) {
                    // The sample itself still fits -- jump to the estimated total count.
                    var estimate = Math.max(sampleSize, Math.floor((maxHeight - baseHeight) / perRow));
                    estimate = Math.min(estimate, total);
                    if (estimate > count) {
                        appendRows(measured.tbody, rowsLeft, count, estimate);
                        count = estimate;
                    }
                }

                // Fine-tune: add rows one at a time while there's still room left...
                while (count < total && measured.page.scrollHeight <= maxHeight) {
                    appendRows(measured.tbody, rowsLeft, count, count + 1);
                    count++;
                }
                // ...then back off one at a time if the last jump overshot.
                while (count > 1 && measured.page.scrollHeight > maxHeight) {
                    measured.tbody.removeChild(measured.tbody.lastElementChild);
                    count--;
                }

                document.body.removeChild(measured.page);
                // Always place at least one row per page, even if it alone overflows the
                // estimated height, so a single very tall row can't stall pagination.
                return Math.max(count, 1);
            }

            // Measures a candidate last page with the TOTAL row actually attached
            // (matching what will really be rendered), unlike countRowsForPage() above
            // which only ever measures data rows.
            function lastPageFitsWithTotals(rows, isFirstPage, maxHeight) {
                var measured = buildMeasurePage(isFirstPage);
                appendRows(measured.tbody, rows, 0, rows.length);
                measured.tbody.parentElement.insertAdjacentHTML('beforeend', tableFootHTML);
                var fits = measured.page.scrollHeight <= maxHeight;
                document.body.removeChild(measured.page);
                return fits;
            }

            function paginate() {
                pagesContainer.innerHTML = '';
                var landscape = document.body.classList.contains('landscape');
                var maxHeight = pageContentHeightPx(landscape);
                tableHeadHTML = landscape ? tableHeadHTMLLandscape : tableHeadHTMLPortrait;

                var pagesOfRows = [];
                var rowsLeft = hasNoDataRow ? [] : allRows.slice();

                if (hasNoDataRow) {
                    pagesOfRows.push([allRows[0]]);
                } else {
                    while (rowsLeft.length > 0) {
                        var isFirstPage = pagesOfRows.length === 0;
                        var fitCount = countRowsForPage(rowsLeft, isFirstPage, maxHeight);
                        pagesOfRows.push(rowsLeft.slice(0, fitCount));
                        rowsLeft = rowsLeft.slice(fitCount);
                    }
                }

                // The TOTAL row only gets attached to whichever page ends up last, AFTER
                // the row-fit decisions above were made -- so a last page whose rows just
                // barely fit can overflow once that row is added, spilling onto a blank
                // extra physical page when actually printed. Verify the real last page
                // (rows + TOTAL row) still fits, and bump rows onto a fresh final page
                // until it does.
                if (!hasNoDataRow && pagesOfRows.length > 0) {
                    var lastIdx = pagesOfRows.length - 1;
                    while (pagesOfRows[lastIdx].length > 1 &&
                           !lastPageFitsWithTotals(pagesOfRows[lastIdx], lastIdx === 0, maxHeight)) {
                        var overflowRow = pagesOfRows[lastIdx].pop();
                        pagesOfRows.push([overflowRow]);
                        lastIdx = pagesOfRows.length - 1;
                    }
                }

                var totalPages = pagesOfRows.length;

                pagesOfRows.forEach(function(rowsForPage, pageIndex) {
                    var isFirstPage = pageIndex === 0;
                    var isLastPage = pageIndex === totalPages - 1;

                    var page = document.createElement('div');
                    page.className = 'a4-page';

                    var body = document.createElement('div');
                    body.className = 'page-body';
                    body.innerHTML = pageHeaderHTML + (isFirstPage && filterSectionHTML ? filterSectionHTML : '');

                    var table = document.createElement('table');
                    table.className = 'data-table';
                    table.innerHTML = tableHeadHTML;
                    var tbody = document.createElement('tbody');
                    appendRows(tbody, rowsForPage, 0, rowsForPage.length);
                    table.appendChild(tbody);
                    if (isLastPage && !hasNoDataRow) {
                        table.insertAdjacentHTML('beforeend', tableFootHTML);
                    }
                    body.appendChild(table);
                    page.appendChild(body);

                    var footer = document.createElement('div');
                    footer.className = 'page-footer';
                    footer.textContent = 'Page ' + (pageIndex + 1) + ' of ' + totalPages;
                    page.appendChild(footer);

                    pagesContainer.appendChild(page);
                });
            }

            function setPageSizeStyle() {
                var landscape = document.body.classList.contains('landscape');
                document.getElementById('pageSizeStyle').textContent =
                    '@page { size: A4 ' + (landscape ? 'landscape' : 'portrait') + '; margin: 6mm; }';
            }

            document.getElementById('toggleColsBtn').addEventListener('click', function() {
                var showing = document.body.classList.toggle('show-qty-area');
                document.body.classList.toggle('landscape', showing);
                this.classList.toggle('active', showing);
                this.innerHTML = showing
                    ? '<i class="fa-solid fa-table-columns"></i> Hide Qty &amp; Area'
                    : '<i class="fa-solid fa-table-columns"></i> Show Qty &amp; Area';
                setPageSizeStyle();
                paginate();
            });

            document.getElementById('printBtn').addEventListener('click', function() {
                window.print();
            });

            setPageSizeStyle();
            paginate();
            window.addEventListener('resize', paginate);

            window.addEventListener('beforeprint', function() {
                setPageSizeStyle();
                paginate();
            });
        })();
    </script>
</body>
</html>