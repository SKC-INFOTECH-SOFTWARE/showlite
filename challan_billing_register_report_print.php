<?php
// Set timezone to Indian Standard Time
date_default_timezone_set('Asia/Kolkata');

include "./config/db.php";
include "./config/session.php";

// Filters: cleaned and shared with the report page (config/challan_register_filters.php).
require_once "./config/challan_register_filters.php";
$filters = challan_register_filters_from_request($_GET);
$from_date       = $filters['from_date'];
$to_date         = $filters['to_date'];
$client_id       = $filters['client_id'];
$site_id         = $filters['site_id'];
$work_order_id   = $filters['work_order_id'];
$direct_order_no = $filters['direct_order_no'];
$challan_for_id  = $filters['challan_for_id'];
$challan_no      = $filters['challan_no'];
$bill_no         = $filters['bill_no'];
$status_filter   = $filters['status'];
$sort_dir        = (isset($_GET['sort_dir']) && strtolower($_GET['sort_dir']) === 'asc') ? 'ASC' : 'DESC';

/*---------------- Company Details ----------------*/
$company = [];
$companyQry = $conn->query("SELECT company_name, email, phone_no FROM company_details_master LIMIT 1");
if ($companyQry && $companyQry->num_rows) {
    $company = $companyQry->fetch_assoc();
}

/*---------------- Fetch Dynamic Names for Applied Filters ----------------*/
$filter_client_name = '';
$filter_site_name = '';
$filter_challan_for_name = '';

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

if ($challan_for_id > 0) {
    $fStmt = $conn->prepare("SELECT short_form FROM challan_for_master WHERE challan_for_id = ?");
    $fStmt->bind_param("i", $challan_for_id);
    $fStmt->execute();
    $fRes = $fStmt->get_result()->fetch_assoc();
    $filter_challan_for_name = $fRes['short_form'] ?? '';
}

$filter_work_order_name = '';
if ($work_order_id === 'direct') {
    $filter_work_order_name = 'Direct challans (no work order)';
} elseif ($work_order_id !== '') {
    $wo_id_int = (int)$work_order_id;
    $wStmt = $conn->prepare("SELECT work_order_no FROM work_orders WHERE work_order_id = ?");
    $wStmt->bind_param("i", $wo_id_int);
    $wStmt->execute();
    $wRes = $wStmt->get_result()->fetch_assoc();
    $filter_work_order_name = $wRes['work_order_no'] ?? '';
}
/**
 * Same mapping as challan_report.php / challan_billing_register_report.php - kept in sync so
 * links behave identically across all three.
 */
function challan_details_url($related_to, $short_form, $challan_id) {
    switch ($related_to) {
        case 'MATERIALS':
            return "challan_details_materials.php?id={$challan_id}";
        case 'GLASS':
            return "challan_details_glass.php?id={$challan_id}";
        case 'SITE WORK':
            return "challan_details_site_work.php?id={$challan_id}";
        case 'OTHERS':
            if ($short_form === 'SC') {
                return "challan_details_scrap.php?id={$challan_id}";
            }
            return "challan_details_others.php?id={$challan_id}";
        default:
            return "#";
    }
}

/*---------------- Report Query ----------------*/
[$sql, $types, $params] = challan_register_report_query($filters, $sort_dir);
$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Challan Billing Report</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style id="pageSizeStyle">
        @page { size: A4 portrait; margin: 6mm; }
    </style>
    <style>
        /* On-screen view = the printed pages: one white A4 sheet per printed page (built by the script below),
           same size, same font size and same rows per page as the print preview. */
        html, body { margin: 0; padding: 0; background-color: #212529; }

        .workspace-container { display: flex; flex-direction: column; align-items: center; padding: 40px 0; }

        .print-btn-container { margin-bottom: 20px; width: 210mm; display: flex; justify-content: flex-end; gap: 10px; }
        body.landscape .print-btn-container { width: 297mm; }
        .print-btn-container button {
            color: white; border: none; padding: 10px 20px; font-size: 13px; font-weight: 600;
            border-radius: 6px; cursor: pointer; transition: background-color 0.2s;
            box-shadow: 0 4px 6px rgba(0,0,0,0.3); display: inline-flex; align-items: center; gap: 6px;
        }
        #printBtn { background-color: #0056b3; }
        #printBtn:hover { background-color: #004085; }
        #orientBtn { background-color: #495057; }
        #orientBtn:hover { background-color: #343a40; }

        .a4-page {
            width: 210mm; min-height: 297mm; min-width: 0; padding: 6mm; margin: 0 auto 20px auto;
            background-color: #ffffff; box-shadow: 0 0 20px rgba(0, 0, 0, 0.6); box-sizing: border-box;
            font-family: Arial, Helvetica, sans-serif; font-size: 11px; color: #000000; line-height: 1.4;
            display: flex; flex-direction: column; overflow: hidden;
        }
        body.landscape .a4-page { width: 297mm; min-height: 210mm; }
        .page-body { flex: 1 0 auto; min-width: 0; }

        .header-table { width: 100%; border-collapse: collapse; border: none; margin-bottom: 14px; }
        .header-table td { border: none; padding: 0; vertical-align: top; }
        .company-title { font-size: 16px; font-weight: bold; margin: 0 0 5px 0; text-transform: uppercase; }
        .company-info { font-size: 12px; margin: 0; }
        .report-meta-box { text-align: right; }

        .filter-section { border: 1px double #000000; padding: 8px 10px; margin-bottom: 12px; }
        .filter-grid { display: table; width: 100%; }
        .filter-row { display: table-row; }
        .filter-item { display: table-cell; padding: 3px 15px 3px 0; font-size: 11px; }

        .data-table { width: 100%; border-collapse: collapse; margin-top: 6px; table-layout: fixed; border: 1px solid #000000; }
        .data-table th, .data-table td {
            border: 1px solid #999; padding: 5px 6px; vertical-align: middle; text-align: left;
            overflow-wrap: break-word; word-break: break-word; font-size: 11px;
        }
        .data-table th { background-color: #ffffff; font-weight: bold; text-transform: uppercase; border-bottom: 1px solid #000000; font-size: 10px; padding: 5px 4px; }
        .data-table th.text-center, .data-table td.text-center { text-align: center; }
        .data-table th.text-left, .data-table td.text-left { text-align: left; }

        .page-footer { margin-top: 12px; padding-top: 6px; border-top: 1px solid #999; text-align: center; font-size: 10px; color: #444; }

        @media print {
            html, body { background-color: #ffffff; width: 100%; }
            .workspace-container { padding: 0; width: 100%; }
            .print-btn-container { display: none; }
            .a4-page {
                width: 100% !important; max-width: 100% !important; min-height: 285mm; padding: 0; margin: 0;
                box-shadow: none; page-break-after: always; break-after: page; box-sizing: border-box;
            }
            body.landscape .a4-page { min-height: 198mm; }
            .a4-page:last-child { page-break-after: auto; break-after: auto; }
            .data-table th, .data-table td { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            tr { page-break-inside: avoid; }
        }
    </style>
</head>
<body class="portrait">

    <div class="workspace-container">

        <div class="print-btn-container">
            <button type="button" id="orientBtn"><i class="fa-solid fa-rotate"></i> <span id="orientLabel">Landscape</span></button>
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
                        <strong>Challan Billing Report</strong><br>
                        <?php echo date("d-m-Y h:i:s A"); ?>
                    </div>
                </td>
            </tr>
        </table>
    </template>

    <template id="filterSectionTemplate">
    <?php if ($from_date != '' || $to_date != '' || $client_id > 0 || $site_id > 0 || $filter_work_order_name !== '' || $direct_order_no !== '' || $status_filter !== 'all' || $challan_for_id > 0 || $challan_no != '' || $bill_no != ''): ?>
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
                <?php if ($filter_work_order_name !== ''): ?>
                    <div class="filter-item"><strong>Work Order:</strong> <?php echo htmlspecialchars($filter_work_order_name); ?></div>
                <?php endif; ?>
                <?php if ($direct_order_no !== ''): ?>
                    <div class="filter-item"><strong>Direct Order No.:</strong> <?php echo htmlspecialchars($direct_order_no); ?></div>
                <?php endif; ?>
                <?php if ($challan_for_id > 0 && !empty($filter_challan_for_name)): ?>
                    <div class="filter-item"><strong>Challan For:</strong> <?php echo htmlspecialchars($filter_challan_for_name); ?></div>
                <?php endif; ?>
                <?php if ($challan_no != ''): ?>
                    <div class="filter-item"><strong>Challan No.:</strong> <?php echo htmlspecialchars($challan_no); ?></div>
                <?php endif; ?>
                <?php if ($bill_no != ''): ?>
                    <div class="filter-item"><strong>Bill No.:</strong> <?php echo htmlspecialchars($bill_no); ?></div>
                <?php endif; ?>
                <?php if ($status_filter !== 'all'): ?>
                    <div class="filter-item"><strong>Status:</strong> <?php echo $status_filter === 'done' ? 'Done (billed)' : 'Pending (not billed)'; ?></div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>
    </template>

    <template id="tableHeadTemplate">
        <colgroup>
            <col style="width:5%"><col style="width:9%"><col style="width:11%"><col style="width:9%"><col style="width:10%">
            <col style="width:9%"><col style="width:9%"><col style="width:10%"><col style="width:14%"><col style="width:14%">
        </colgroup>
        <thead>
            <tr>
                <th class="text-center">Sr.</th>
                <th class="text-center">Challan Date</th>
                <th class="text-center">Challan No.</th>
                <th class="text-center">Challan Type</th>
                <th class="text-center">Bill Through</th>
                <th class="text-center">Bill No.</th>
                <th class="text-center">Bill Date</th>
                <th class="text-left">WO No.</th>
                <th class="text-left">Client</th>
                <th class="text-left">Site</th>
            </tr>
        </thead>
    </template>

    <!-- One <tr> per challan; cloned row-by-row by the paginator -->
    <table id="masterRows" style="display:none">
        <tbody>
            <?php
            $i = 1;
            if ($result && $result->num_rows > 0) {
                while ($row = $result->fetch_assoc()) {
                    $bill_no_display = challan_register_bill_text($row);
                    $wo_no_display = challan_register_wo_text($row);
            ?>
                <tr>
                    <td class="text-center"><?php echo $i++; ?></td>
                    <td class="text-center"><?php echo date('d/m/Y', strtotime($row['challan_date'])); ?></td>
                    <td class="text-center"><?php echo htmlspecialchars($row['challan_no']); ?></td>
                    <td class="text-center"><?php echo htmlspecialchars($row['type']); ?></td>
                    <td class="text-center"><?php echo $row['bill_through'] ? htmlspecialchars($row['bill_through']) : 'N/A'; ?></td>
                    <td class="text-center"><?php echo htmlspecialchars($bill_no_display); ?></td>
                    <td class="text-center"><?php echo $row['bill_date'] ? date('d/m/Y', strtotime($row['bill_date'])) : 'N/A'; ?></td>
                    <td class="text-left"><?php echo htmlspecialchars($wo_no_display); ?></td>
                    <td class="text-left"><?php echo htmlspecialchars($row['client_name'] ?? ''); ?></td>
                    <td class="text-left"><?php echo htmlspecialchars($row['site_name'] ?? ''); ?></td>
                </tr>
            <?php
                }
            } else {
            ?>
                <tr>
                    <td colspan="10" class="text-center" style="padding: 20px;">No matching records found for the selected filters.</td>
                </tr>
            <?php } ?>
        </tbody>
    </table>

    <script>
        (function() {
            var MM_TO_PX = 96 / 25.4;   // CSS px per mm at the standard 96dpi reference
            var PAGE_PADDING_MM = 6;    // matches .a4-page padding: 6mm (all sides)
            var FOOTER_RESERVE_PX = 70; // space for the page-number line + its margin/border
            var SAFETY_FACTOR = 0.92;   // headroom between the on-screen estimate and the real print engine

            var pagesContainer = document.getElementById('pagesContainer');
            var allRows = Array.prototype.slice.call(document.querySelectorAll('#masterRows tbody tr'));
            var hasNoDataRow = allRows.length === 1 && allRows[0].children.length === 1;

            var pageHeaderHTML = document.getElementById('pageHeaderTemplate').innerHTML;
            var filterTpl = document.getElementById('filterSectionTemplate');
            var filterSectionHTML = filterTpl ? filterTpl.innerHTML.trim() : '';
            var tableHeadHTML = document.getElementById('tableHeadTemplate').innerHTML;

            function isLandscape() { return document.body.classList.contains('landscape'); }

            function pageContentHeightPx() {
                var usableMm = (isLandscape() ? 210 : 297) - (PAGE_PADDING_MM * 2);
                return ((usableMm * MM_TO_PX) - FOOTER_RESERVE_PX) * SAFETY_FACTOR;
            }

            // Offscreen copy of a page (no min-height / flex) used only to measure how many rows fit.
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
                body.innerHTML = pageHeaderHTML + (isFirstPage ? filterSectionHTML : '');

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
                for (var i = fromIdx; i < toIdx; i++) frag.appendChild(rows[i].cloneNode(true));
                tbody.appendChild(frag);
            }

            // How many of rowsLeft fit on one page: measure a batch, extrapolate, then fine-tune row by row.
            function countRowsForPage(rowsLeft, isFirstPage, maxHeight) {
                var total = rowsLeft.length;
                var measured = buildMeasurePage(isFirstPage);
                var sampleSize = Math.min(100, total);

                var baseHeight = measured.page.scrollHeight;
                appendRows(measured.tbody, rowsLeft, 0, sampleSize);
                var perRow = (measured.page.scrollHeight - baseHeight) / sampleSize;
                if (!isFinite(perRow) || perRow <= 0) perRow = 16;

                var count = sampleSize;
                if (measured.page.scrollHeight <= maxHeight && sampleSize < total) {
                    var estimate = Math.min(total, Math.max(sampleSize, Math.floor((maxHeight - baseHeight) / perRow)));
                    if (estimate > count) { appendRows(measured.tbody, rowsLeft, count, estimate); count = estimate; }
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
                return Math.max(count, 1); // at least one row per page, so one very tall row can't stall pagination
            }

            function paginate() {
                pagesContainer.innerHTML = '';
                var maxHeight = pageContentHeightPx();

                var pagesOfRows = [];
                var rowsLeft = hasNoDataRow ? [] : allRows.slice();
                if (hasNoDataRow) {
                    pagesOfRows.push([allRows[0]]);
                } else {
                    while (rowsLeft.length > 0) {
                        var fitCount = countRowsForPage(rowsLeft, pagesOfRows.length === 0, maxHeight);
                        pagesOfRows.push(rowsLeft.slice(0, fitCount));
                        rowsLeft = rowsLeft.slice(fitCount);
                    }
                }

                var totalPages = pagesOfRows.length;
                pagesOfRows.forEach(function(rowsForPage, pageIndex) {
                    var page = document.createElement('div');
                    page.className = 'a4-page';

                    var body = document.createElement('div');
                    body.className = 'page-body';
                    body.innerHTML = pageHeaderHTML + (pageIndex === 0 ? filterSectionHTML : '');

                    var table = document.createElement('table');
                    table.className = 'data-table';
                    table.innerHTML = tableHeadHTML;
                    var tbody = document.createElement('tbody');
                    appendRows(tbody, rowsForPage, 0, rowsForPage.length);
                    table.appendChild(tbody);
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
                document.getElementById('pageSizeStyle').textContent =
                    '@page { size: A4 ' + (isLandscape() ? 'landscape' : 'portrait') + '; margin: 6mm; }';
                document.getElementById('orientLabel').textContent = isLandscape() ? 'Portrait' : 'Landscape';
            }

            document.getElementById('orientBtn').addEventListener('click', function() {
                document.body.classList.toggle('landscape');
                setPageSizeStyle();
                paginate();
            });
            document.getElementById('printBtn').addEventListener('click', function() { window.print(); });

            setPageSizeStyle();
            paginate();
            window.addEventListener('resize', paginate);
            window.addEventListener('beforeprint', function() { setPageSizeStyle(); paginate(); });
        })();
    </script>
</body>
</html>
