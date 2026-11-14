<?php
date_default_timezone_set('Asia/Kolkata');

include "./config/db.php";
include "./config/session.php";
require_once "./config/format_helpers.php";

// Same filters as report_money_receipt.php
$start_date           = $_GET['start_date'] ?? '';
$end_date             = $_GET['end_date'] ?? '';
require_once "./config/date_range.php"; [$start_date, $end_date] = report_date_range($start_date, $end_date);  // valid dates only, reversed range swapped
$received_from_search = trim($_GET['received_from_search'] ?? '');

/*---------------- Company Details ----------------*/
$company = [];
$companyQry = $conn->query("SELECT company_name, email, phone_no FROM company_details_master LIMIT 1");

if ($companyQry && $companyQry->num_rows) {
    $company = $companyQry->fetch_assoc();
}

/*---------------- Report Query ----------------*/
$sql = "SELECT id, received_from, sum_of_rupees, draft_cheque_no, receipt_date, drawn_on_bank, branch, on_account_of, rupees FROM money_receipt WHERE 1=1";
$params = [];
$types = '';

if ($start_date != '') {
    $sql .= " AND receipt_date >= ?";
    $params[] = $start_date;
    $types .= "s";
}

if ($end_date != '') {
    $sql .= " AND receipt_date <= ?";
    $params[] = $end_date;
    $types .= "s";
}

if ($received_from_search != '') {
    // Names are stored HTML-escaped, so search the escaped form.
    $sql .= " AND received_from LIKE ?";
    $params[] = "%" . htmlspecialchars($received_from_search) . "%";
    $types .= "s";
}

$sql .= " ORDER BY receipt_date, id";
$stmt = $conn->prepare($sql);

if (count($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$result = $stmt->get_result();

// Values were saved HTML-escaped; show them as typed (escaped once for output).
$mr_text = fn($v) => htmlspecialchars(htmlspecialchars_decode((string)$v, ENT_QUOTES));

// Pulled into an array (rather than streamed row-by-row) since the client-side
// paginator needs every row available up front to lay out pages.
$rows = [];
$total = 0;
while ($row = $result->fetch_assoc()) {
    $amount = str_replace(',', '', htmlspecialchars_decode((string)$row['rupees'], ENT_QUOTES));
    $row['amount'] = is_numeric($amount) ? (float)$amount : null;
    $total += $row['amount'] ?? 0;
    $rows[] = $row;
}
$stmt->close();

$has_filters = ($start_date != '' || $end_date != '' || $received_from_search != '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Money Receipt Report</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style id="pageSizeStyle">
        @page { size: A4 portrait; margin: 6mm; }
    </style>
    <style>
        /* Same A4 live preview as work_order_report_print.php */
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

        /* Column alignment: SL.NO, DATE & CHEQUE NO centered, names left, AMOUNT right.
           The optional AMOUNT IN WORDS column is last, so nth-child targeting stays
           safe whether it is shown or hidden. */
        .data-table td:nth-child(1), .data-table th:nth-child(1) { text-align: center; }
        .data-table td:nth-child(2), .data-table th:nth-child(2) { text-align: center; }
        .data-table td:nth-child(3), .data-table th:nth-child(3) { text-align: left; }
        .data-table td:nth-child(4), .data-table th:nth-child(4) { text-align: center; }
        .data-table td:nth-child(5), .data-table th:nth-child(5) { text-align: left; }
        .data-table td:nth-child(6), .data-table th:nth-child(6) { text-align: left; }
        .data-table td:nth-child(7), .data-table th:nth-child(7) { text-align: right; }
        .data-table td:nth-child(8), .data-table th:nth-child(8) { text-align: left; }
        .data-table .sub { color: #555; font-size: 11px; }

        /* Optional AMOUNT IN WORDS column -- hidden unless toggled on */
        .opt-col { display: none; }
        body.show-words .opt-col { display: table-cell; }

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

        @media print {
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
                min-height: 285mm; /* portrait: 297mm page minus 2 x 6mm @page margin */
                padding: 0;
                margin: 0;
                box-shadow: none;
                page-break-after: always;
                box-sizing: border-box;
            }
            body.landscape .a4-page {
                min-height: 198mm; /* landscape: 210mm page minus 2 x 6mm @page margin */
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
            <button type="button" id="toggleColsBtn"><i class="fa-solid fa-table-columns"></i> Show Amount in Words</button>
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
                        <strong>Money Receipt Report</strong><br>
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
                    <?php if ($start_date != ''): ?>
                        <div class="filter-item"><strong>From:</strong> <?php echo date('d-m-Y', strtotime($start_date)); ?></div>
                    <?php endif; ?>
                    <?php if ($end_date != ''): ?>
                        <div class="filter-item"><strong>To:</strong> <?php echo date('d-m-Y', strtotime($end_date)); ?></div>
                    <?php endif; ?>
                    <?php if ($received_from_search != ''): ?>
                        <div class="filter-item"><strong>Received From:</strong> <?php echo htmlspecialchars($received_from_search); ?></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </template>
    <?php endif; ?>

    <template id="tableHeadTemplatePortrait">
        <thead>
            <tr>
                <th style="width:7%; white-space:nowrap;">SL.NO.</th>
                <th style="width:11%">RECEIPT DATE</th>
                <th style="width:22%">RECEIVED FROM</th>
                <th style="width:12%">DRAFT / CHEQUE NO.</th>
                <th style="width:18%">DRAWN ON BANK / BRANCH</th>
                <th style="width:16%">ON ACCOUNT OF</th>
                <th style="width:14%">AMOUNT (Rs.)</th>
            </tr>
        </thead>
    </template>

    <template id="tableHeadTemplateLandscape">
        <thead>
            <tr>
                <th style="width:5%; white-space:nowrap;">SL.NO.</th>
                <th style="width:9%">RECEIPT DATE</th>
                <th style="width:16%">RECEIVED FROM</th>
                <th style="width:10%">DRAFT / CHEQUE NO.</th>
                <th style="width:14%">DRAWN ON BANK / BRANCH</th>
                <th style="width:13%">ON ACCOUNT OF</th>
                <th style="width:10%">AMOUNT (Rs.)</th>
                <th style="width:23%" class="opt-col">AMOUNT IN WORDS</th>
            </tr>
        </thead>
    </template>

    <!-- One <tr> per receipt; consumed and cloned row-by-row by the paginator -->
    <table id="masterRows" style="display:none">
        <tbody>
            <?php $i = 1; foreach ($rows as $row): ?>
                <tr>
                    <td><?php echo $i++; ?></td>
                    <td><?php echo $row['receipt_date'] ? date('d/m/Y', strtotime($row['receipt_date'])) : ''; ?></td>
                    <td><?php echo $mr_text($row['received_from']); ?></td>
                    <td><?php echo $mr_text($row['draft_cheque_no']); ?></td>
                    <td><?php echo $mr_text($row['drawn_on_bank']); ?><?php if (trim((string)$row['branch']) !== ''): ?><br><span class="sub"><?php echo $mr_text($row['branch']); ?></span><?php endif; ?></td>
                    <td><?php echo $mr_text($row['on_account_of']); ?></td>
                    <td><?php echo $row['amount'] !== null ? inr_format($row['amount'], 2) : $mr_text($row['rupees']); ?></td>
                    <td class="opt-col"><?php echo $mr_text($row['sum_of_rupees']); ?></td>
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
        <th colspan="6" style="text-align:right">TOTAL</th>
        <th style="text-align:right"><?php echo inr_format($total, 2); ?></th>
        <th class="opt-col"></th>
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

            // Builds one offscreen page used purely to measure how many rows fit. The
            // measurement clone strips min-height/flex so scrollHeight reflects only the
            // stacked content (see work_order_report_print.php for the full explanation).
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

            // How many of rowsLeft[0..] fit on one page: measure a batch, extrapolate,
            // then fine-tune one row at a time.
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
                    var estimate = Math.max(sampleSize, Math.floor((maxHeight - baseHeight) / perRow));
                    estimate = Math.min(estimate, total);
                    if (estimate > count) {
                        appendRows(measured.tbody, rowsLeft, count, estimate);
                        count = estimate;
                    }
                }

                while (count < total && measured.page.scrollHeight <= maxHeight) {
                    appendRows(measured.tbody, rowsLeft, count, count + 1);
                    count++;
                }
                while (count > 1 && measured.page.scrollHeight > maxHeight) {
                    measured.tbody.removeChild(measured.tbody.lastElementChild);
                    count--;
                }

                document.body.removeChild(measured.page);
                return Math.max(count, 1);
            }

            // Measures a candidate last page with the TOTAL row attached.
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

                // Make sure the last page still fits once the TOTAL row is added.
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

            // The amount-in-words column is wide, so showing it switches to landscape.
            document.getElementById('toggleColsBtn').addEventListener('click', function() {
                var showing = document.body.classList.toggle('show-words');
                document.body.classList.toggle('landscape', showing);
                this.classList.toggle('active', showing);
                this.innerHTML = showing
                    ? '<i class="fa-solid fa-table-columns"></i> Hide Amount in Words'
                    : '<i class="fa-solid fa-table-columns"></i> Show Amount in Words';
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
