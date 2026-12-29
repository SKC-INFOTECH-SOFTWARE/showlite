<?php
// Set timezone to Indian Standard Time
date_default_timezone_set('Asia/Kolkata');

include "./config/db.php";
include "./config/session.php";

$from_date          = $_GET['from_date'] ?? '';
$to_date            = $_GET['to_date'] ?? '';
require_once "./config/date_range.php"; [$from_date, $to_date] = report_date_range($from_date, $to_date);  // valid dates only, reversed range swapped
// Same values as the Work Order box on challan_report.php: a work_order_id, 'direct' (no work order) or '' (all).
$work_order_id = isset($_GET['work_order_id']) ? trim($_GET['work_order_id']) : '';
if ($work_order_id !== 'direct' && !ctype_digit($work_order_id)) $work_order_id = '';
$client_id          = (int)($_GET['client_id'] ?? 0);
$site_id            = (int)($_GET['site_id'] ?? 0);
$challan_related_to = trim($_GET['challan_related_to'] ?? '');
$challan_for_id     = (int)($_GET['challan_for_id'] ?? 0);
$sort_dir = (isset($_GET['sort_dir']) && strtolower($_GET['sort_dir']) === 'asc') ? 'ASC' : 'DESC';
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

$filter_work_order_no = '';
if ($work_order_id === 'direct') {
    $filter_work_order_no = 'Direct (no work order)';
} elseif ($work_order_id !== '') {
    $wo_id = (int)$work_order_id;
    $wStmt = $conn->prepare("SELECT work_order_no FROM work_orders WHERE work_order_id = ?");
    $wStmt->bind_param("i", $wo_id);
    $wStmt->execute();
    $wRes = $wStmt->get_result()->fetch_assoc();
    $filter_work_order_no = $wRes['work_order_no'] ?? '';
}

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
    $fStmt = $conn->prepare("SELECT challan_for FROM challan_for_master WHERE challan_for_id = ?");
    $fStmt->bind_param("i", $challan_for_id);
    $fStmt->execute();
    $fRes = $fStmt->get_result()->fetch_assoc();
    $filter_challan_for_name = $fRes['challan_for'] ?? '';
}

/*---------------- Report Query ----------------*/
$sql = "SELECT 
            c.challan_id,
            c.challan_date,
            c.challan_no,
            c.work_order_id,
            w.work_order_date,
            COALESCE(w.work_order_no, 'Direct') AS work_order_no,
            cm.name AS client_name,
            sm.site_name,
            cfm.challan_related_to,
            cfm.short_form
        FROM 
            challans c
            LEFT JOIN client_master cm ON c.client_id = cm.client_id
            LEFT JOIN site_master sm ON c.site_id = sm.site_id
            LEFT JOIN work_orders w ON c.work_order_id = w.work_order_id
            LEFT JOIN challan_for_master cfm ON c.challan_for_id = cfm.challan_for_id
        WHERE 1=1";

$params = [];
$types = '';

if ($from_date) {
    $sql .= " AND c.challan_date >= ?";
    $params[] = $from_date;
    $types .= 's';
}

if ($to_date) {
    $sql .= " AND c.challan_date <= ?";
    $params[] = $to_date;
    $types .= 's';
}

if ($work_order_id === 'direct') {
    $sql .= " AND c.work_order_id IS NULL";
} elseif ($work_order_id !== '') {
    $sql .= " AND c.work_order_id = ?";
    $params[] = (int)$work_order_id;
    $types .= 'i';
}

if ($client_id) {
    $sql .= " AND c.client_id = ?";
    $params[] = $client_id;
    $types .= 'i';
}

if ($site_id) {
    $sql .= " AND c.site_id = ?";
    $params[] = $site_id;
    $types .= 'i';
}

if ($challan_related_to) {
    $sql .= " AND cfm.challan_related_to = ?";
    $params[] = $challan_related_to;
    $types .= 's';
}

if ($challan_for_id) {
    $sql .= " AND c.challan_for_id = ?";
    $params[] = $challan_for_id;
    $types .= 'i';
}

$sql .= " ORDER BY c.challan_date $sort_dir, c.challan_no $sort_dir";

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
    <title>Challan Report</title>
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

        /* The visible "sheet of paper" - sized like an A4 landscape page for on-screen
           preview. On actual print, @page below takes over the real page dimensions and
           this just becomes a plain white content box (no shadow, no fixed size). */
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

        /* Structural Alignment Modifiers */
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .text-left { text-align: left; }

        /* Print button toolbar - sits OUTSIDE the white page preview, on the black
           background, so it's visually separate from the printable content. It's
           still hidden entirely when actually printing (see @media print below). */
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

        /* Perfect Print Rules */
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

<table class="page-frame"><thead><tr><td>
    <!-- Header Block Layout -->
    <table class="header-table">
        <tr>
            <td>
                <div class="company-title">
                    <img src="./dist/assets/img/logo.jpg" alt="Company Logo" style="height: 30px; vertical-align: middle; margin-right: 10px;" >    
                    <?php echo htmlspecialchars($company['company_name'] ?? 'COMPANY NAME'); ?>
                </div>
            </td>
            <td class="report-meta-box">
                <div class="company-info">
                    <strong>Challan Report</strong><br>
                    <?php echo date("d-m-Y h:i:s A"); ?>
                </div>
            </td>
        </tr>
    </table>

</td></tr></thead>
<tbody><tr><td>

    <!-- Conditional Active Filter Header block -->
    <?php if ($from_date != '' || $to_date != '' || $filter_work_order_no != '' || $client_id > 0 || $site_id > 0 || $challan_related_to != '' || $challan_for_id > 0): ?>
    <div class="filter-section">
        <div class="filter-grid">
            <div class="filter-row">
                <?php if ($from_date != ''): ?>
                    <div class="filter-item"><strong>From:</strong> <?php echo date('d-m-Y', strtotime($from_date)); ?></div>
                <?php endif; ?>
                
                <?php if ($to_date != ''): ?>
                    <div class="filter-item"><strong>To:</strong> <?php echo date('d-m-Y', strtotime($to_date)); ?></div>
                <?php endif; ?>

                <?php if ($challan_related_to != ''): ?>
                    <div class="filter-item"><strong>Related To:</strong> <?php echo htmlspecialchars($challan_related_to); ?></div>
                <?php endif; ?>

                <?php if ($challan_for_id > 0 && !empty($filter_challan_for_name)): ?>
                    <div class="filter-item"><strong>Challan For:</strong> <?php echo htmlspecialchars($filter_challan_for_name); ?></div>
                <?php endif; ?>
                
                <?php if ($filter_work_order_no != ''): ?>
                    <div class="filter-item"><strong>W.O. No:</strong> <?php echo htmlspecialchars($filter_work_order_no); ?></div>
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
    <?php endif; ?>

    <!-- Data Matrix Grid -->
    <table class="data-table">
        <thead>
            <tr>
                <th width="4%" class="text-center">Sr.</th>
                <th width="11%" class="text-center">Challan Date</th>
                <th width="12%" class="text-center">Challan No</th>
                <th width="12%" class="text-left">Related To</th>
                <th width="10%" class="text-center">Challan For</th>
                <th width="11%" class="text-center">W.O. Date</th>
                <th width="12%" class="text-left">W.O. No</th>
                <th width="14%" class="text-left">Client Name</th>
                <th width="14%" class="text-left">Site Name</th>
            </tr>
        </thead>
        <tbody>
            <?php
            $i = 1;
            if ($result && $result->num_rows > 0) {
                while ($row = $result->fetch_assoc()) {
            ?>
                <tr>
                    <td class="text-center"><?php echo $i++; ?></td>
                    <td class="text-center"><?php echo date('d/m/Y', strtotime($row['challan_date'])); ?></td>
                    <td class="text-center"><?php echo htmlspecialchars($row['challan_no']); ?></td>
                    <td class="text-left"><?php echo htmlspecialchars($row['challan_related_to']); ?></td>
                    <td class="text-center"><?php echo htmlspecialchars($row['short_form']); ?></td>
                    <td class="text-center"><?php echo ($row['work_order_date'] ? date('d/m/Y', strtotime($row['work_order_date'])) : 'N/A'); ?></td>
                    <td class="text-left"><?php echo htmlspecialchars($row['work_order_no']); ?></td>
                    <td class="text-left"><?php echo htmlspecialchars($row['client_name']); ?></td>
                    <td class="text-left"><?php echo htmlspecialchars($row['site_name']); ?></td>
                </tr>
            <?php 
                }
            } else {
            ?>
                <tr>
                    <td colspan="9" class="text-center" style="padding: 20px;">No matching records found for the selected timeframe filters.</td>
                </tr>
            <?php } ?>
        </tbody>
    </table>

</td></tr></tbody></table>

    </div>
</body>
</html>