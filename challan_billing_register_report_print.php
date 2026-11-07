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
    <style>
        /* ---------- On-screen preview: black background, white A4-landscape "page" ---------- */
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

        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .text-left { text-align: left; }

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
            .data-table th { font-size: 11px; }
        }
    </style>
</head>
<body>
    <div class="print-toolbar">
        <button onclick="window.print()">PRINT REPORT</button>
    </div>
    <div class="a4-page">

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

    <table class="data-table">
        <thead>
            <tr>
                <th width="4%" class="text-center">Sr.</th>
                <th width="9%" class="text-center">Challan Date</th>
                <th width="10%" class="text-center">Challan No.</th>
                <th width="10%" class="text-center">Challan Type</th>
                <th width="9%" class="text-center">Bill Through</th>
                <th width="10%" class="text-center">Bill No.</th>
                <th width="9%" class="text-center">Bill Date</th>
                <th width="10%" class="text-left">WO No.</th>
                <th width="10%" class="text-left">Client</th>
                <th width="10%" class="text-left">Site</th>
            </tr>
        </thead>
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

    </div>
</body>
</html>
