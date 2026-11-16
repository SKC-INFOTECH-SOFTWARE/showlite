<?php
date_default_timezone_set('Asia/Kolkata');

include "./config/db.php";
include "./config/session.php";
require_once "./config/format_helpers.php";

// Same filters as report_proforma_invoice.php
$proforma_sl_no           = trim($_GET['proforma_sl_no'] ?? '');
$proforma_invoice_date    = $_GET['proforma_invoice_date'] ?? '';     // from
$proforma_invoice_date_to = $_GET['proforma_invoice_date_to'] ?? '';  // to
require_once "./config/date_range.php"; [$proforma_invoice_date, $proforma_invoice_date_to] = report_date_range($proforma_invoice_date, $proforma_invoice_date_to);  // valid dates only, reversed range swapped
$client_id                = (int)($_GET['client_id'] ?? 0);
$site_id                  = (int)($_GET['site_id'] ?? 0);

/*---------------- Company Details ----------------*/
$company = [];
$companyQry = $conn->query("SELECT company_name, email, phone_no FROM company_details_master LIMIT 1");

if ($companyQry && $companyQry->num_rows) {
    $company = $companyQry->fetch_assoc();
}

/*---------------- Names for the applied filters ----------------*/
$filter_client_name = '';
$filter_site_name = '';

if ($client_id > 0) {
    $cStmt = $conn->prepare("SELECT client_name FROM quotation_client_master WHERE client_id = ?");
    $cStmt->bind_param("i", $client_id);
    $cStmt->execute();
    $filter_client_name = $cStmt->get_result()->fetch_assoc()['client_name'] ?? '';
    $cStmt->close();
}

if ($site_id > 0) {
    $sStmt = $conn->prepare("SELECT site_name FROM quotation_site_master WHERE site_id = ?");
    $sStmt->bind_param("i", $site_id);
    $sStmt->execute();
    $filter_site_name = $sStmt->get_result()->fetch_assoc()['site_name'] ?? '';
    $sStmt->close();
}

/*---------------- Report Query ----------------*/
$sql = "SELECT pi.proforma_invoice_id, pi.proforma_sl_no, pi.proforma_invoice_date, pi.grand_total_amount,
               qcm.client_name, sm.site_name
        FROM proforma_invoice pi
        LEFT JOIN quotation_client_master qcm ON pi.client_id = qcm.client_id
        LEFT JOIN quotation_site_master sm ON pi.site_id = sm.site_id
        WHERE 1=1";
$params = [];
$types = '';

if ($proforma_sl_no != '') {
    // Invoice numbers are stored HTML-escaped, so search the escaped form.
    $sql .= " AND pi.proforma_sl_no LIKE ?";
    $params[] = "%" . htmlspecialchars($proforma_sl_no) . "%";
    $types .= "s";
}

if ($proforma_invoice_date != '') {
    $sql .= " AND pi.proforma_invoice_date >= ?";
    $params[] = $proforma_invoice_date;
    $types .= "s";
}

if ($proforma_invoice_date_to != '') {
    $sql .= " AND pi.proforma_invoice_date <= ?";
    $params[] = $proforma_invoice_date_to;
    $types .= "s";
}

if ($client_id) {
    $sql .= " AND pi.client_id = ?";
    $params[] = $client_id;
    $types .= "i";
}

if ($site_id) {
    $sql .= " AND pi.site_id = ?";
    $params[] = $site_id;
    $types .= "i";
}

$sql .= " ORDER BY pi.proforma_invoice_date, pi.proforma_invoice_id";
$stmt = $conn->prepare($sql);

if (count($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$result = $stmt->get_result();

// Text is stored HTML-escaped; decode first so it isn't escaped twice.
$h = fn($v) => htmlspecialchars(html_entity_decode((string)$v, ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8');

// Pulled into an array (rather than streamed row-by-row) since the client-side
// paginator needs every row available up front to lay out pages.
$rows = [];
$total = 0;
while ($row = $result->fetch_assoc()) {
    $rows[] = $row;
    $total += (float)$row['grand_total_amount'];
}
$stmt->close();

$has_filters = ($proforma_sl_no != '' || $proforma_invoice_date != '' || $proforma_invoice_date_to != '' || $client_id > 0 || $site_id > 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Proforma Invoice Report</title>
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

        /* Column alignment: SL.NO & DATE centered, names left, GRAND TOTAL right. */
        .data-table td:nth-child(1), .data-table th:nth-child(1) { text-align: center; }
        .data-table td:nth-child(2), .data-table th:nth-child(2) { text-align: left; white-space: nowrap; }
        .data-table td:nth-child(3), .data-table th:nth-child(3) { text-align: center; }
        .data-table td:nth-child(4), .data-table th:nth-child(4) { text-align: left; }
        .data-table td:nth-child(5), .data-table th:nth-child(5) { text-align: left; }
        .data-table td:nth-child(6), .data-table th:nth-child(6) { text-align: right; }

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
                        <strong>Proforma Invoice Report</strong><br>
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
                    <?php if ($proforma_invoice_date != ''): ?>
                        <div class="filter-item"><strong>From:</strong> <?php echo date('d-m-Y', strtotime($proforma_invoice_date)); ?></div>
                    <?php endif; ?>
                    <?php if ($proforma_invoice_date_to != ''): ?>
                        <div class="filter-item"><strong>To:</strong> <?php echo date('d-m-Y', strtotime($proforma_invoice_date_to)); ?></div>
                    <?php endif; ?>
                    <?php if ($proforma_sl_no != ''): ?>
                        <div class="filter-item"><strong>Invoice No.:</strong> <?php echo htmlspecialchars($proforma_sl_no); ?></div>
                    <?php endif; ?>
                    <?php if ($client_id > 0 && $filter_client_name !== ''): ?>
                        <div class="filter-item"><strong>Client:</strong> <?php echo htmlspecialchars($filter_client_name); ?></div>
                    <?php endif; ?>
                    <?php if ($site_id > 0 && $filter_site_name !== ''): ?>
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
                <th style="width:7%; white-space:nowrap;">SL.NO.</th>
                <th style="width:16%">INVOICE NO.</th>
                <th style="width:12%">INVOICE DATE</th>
                <th style="width:26%">CLIENT NAME</th>
                <th style="width:23%">SITE NAME</th>
                <th style="width:16%">GRAND TOTAL (Rs.)</th>
            </tr>
        </thead>
    </template>

    <!-- One <tr> per invoice; consumed and cloned row-by-row by the paginator -->
    <table id="masterRows" style="display:none">
        <tbody>
            <?php $i = 1; foreach ($rows as $row): ?>
                <tr>
                    <td><?php echo $i++; ?></td>
                    <td><?php echo htmlspecialchars((string)$row['proforma_sl_no']); ?></td>
                    <td><?php echo ($row['proforma_invoice_date'] && $row['proforma_invoice_date'] !== '0000-00-00') ? date('d/m/Y', strtotime($row['proforma_invoice_date'])) : ''; ?></td>
                    <td><?php echo htmlspecialchars((string)$row['client_name']); ?></td>
                    <td><?php echo htmlspecialchars((string)$row['site_name']); ?></td>
                    <td><?php echo inr_format($row['grand_total_amount'], 2); ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($rows)): ?>
                <tr><td colspan="6" style="padding: 20px;">No matching records found for the selected timeline.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>

    <template id="tableFootTemplate">
    <tfoot>
        <tr>
        <th colspan="5" style="text-align:right">TOTAL</th>
        <th style="text-align:right"><?php echo inr_format($total, 2); ?></th>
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
            var tableHeadHTML = document.getElementById('tableHeadTemplatePortrait').innerHTML;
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
