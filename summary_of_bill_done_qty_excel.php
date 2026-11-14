<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";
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

$applied_filters = [];
if ($filter_client_name !== '') $applied_filters[] = "Client: " . $filter_client_name;
if ($filter_site_name !== '') $applied_filters[] = "Site: " . $filter_site_name;
if ($filter_work_order_no !== '') $applied_filters[] = "Work Order: " . $filter_work_order_no;
if ($from_date !== '') $applied_filters[] = "From: " . date('d-m-Y', strtotime($from_date));
if ($to_date !== '') $applied_filters[] = "To: " . date('d-m-Y', strtotime($to_date));

/*---------------- Billing terms for this work order (ALUMINIUM merges into FRAMES/SHUTTERS) ---------------*/
$billing_terms = [];
$aluminium_billing_terms_id = null;
$frames_col_index = null;
$shutters_col_index = null;
if ($work_order_id > 0) {
    $btStmt = $conn->prepare("SELECT bt.billing_terms_id, bm.short_form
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

/*---------------- Row data ----------------*/
$rows = [];
$total_quantity = 0;
$total_billing_quantities = array_fill_keys(array_column($billing_terms, 'billing_terms_id'), 0);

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
                    WHEN be.bill_entry_id IS NOT NULL THEN CONCAT(bs.billing_terms_id, ':', bsd.this_bill_qty)
                    ELSE NULL
                END
                ORDER BY bs.billing_terms_id
            ) AS billing_term_quantities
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
        $total_quantity += floatval($row['quantity']);

        $quantities = [];
        $aluminium_qty = 0.0;
        if ($row['billing_term_quantities']) {
            foreach (explode(',', $row['billing_term_quantities']) as $qty_pair) {
                if ($qty_pair) {
                    list($billing_terms_id, $qty) = explode(':', $qty_pair);
                    if ($aluminium_billing_terms_id !== null && $billing_terms_id == $aluminium_billing_terms_id) {
                        $aluminium_qty += floatval($qty);
                        continue;
                    }
                    $quantities[$billing_terms_id] = (isset($quantities[$billing_terms_id]) ? $quantities[$billing_terms_id] : 0) + floatval($qty); // a window billed in several bills adds up
                    $total_billing_quantities[$billing_terms_id] += floatval($qty);
                }
            }
        }
        if ($aluminium_qty > 0) {
            if ($frames_col_index !== null) {
                $frames_id = $billing_terms[$frames_col_index]['billing_terms_id'];
                $quantities[$frames_id] = (isset($quantities[$frames_id]) ? $quantities[$frames_id] : 0) + $aluminium_qty;
                $total_billing_quantities[$frames_id] += $aluminium_qty;
            }
            if ($shutters_col_index !== null) {
                $shutters_id = $billing_terms[$shutters_col_index]['billing_terms_id'];
                $quantities[$shutters_id] = (isset($quantities[$shutters_id]) ? $quantities[$shutters_id] : 0) + $aluminium_qty;
                $total_billing_quantities[$shutters_id] += $aluminium_qty;
            }
        }

        $row['quantities'] = $quantities;
        $rows[] = $row;
    }
    $stmt->close();
}

$filename = "bill_summary_qty";
if ($filter_work_order_no !== '') $filename .= "_" . preg_replace('/[^A-Za-z0-9]+/', '_', $filter_work_order_no);
$filename .= ".xls";

header("Content-Disposition: attachment; filename=\"$filename\"");
header("Content-Type: application/vnd.ms-excel");
header("Pragma: no-cache");
header("Expires: 0");

$col_count = 8 + count($billing_terms);
?>
<table border="1" cellspacing="0" cellpadding="4">
    <thead>
        <tr>
            <td colspan="<?php echo $col_count; ?>" align="center" style="font-size:16px; font-weight:bold;">
                <?php echo htmlspecialchars($company['company_name'] ?? 'COMPANY NAME'); ?>
            </td>
        </tr>
        <tr>
            <td colspan="<?php echo $col_count; ?>" align="center" style="font-size:13px; font-weight:bold;">
                Bill Summary - QTY
            </td>
        </tr>
        <tr>
            <td colspan="<?php echo $col_count; ?>" align="center" style="font-size:11px;">
                Exported: <?php echo date('d-m-Y h:i:s A'); ?>
            </td>
        </tr>
        <?php if (!empty($applied_filters)): ?>
        <tr>
            <td colspan="<?php echo $col_count; ?>" align="left" style="font-size:11px;">
                <?php echo htmlspecialchars(implode('   |   ', $applied_filters)); ?>
            </td>
        </tr>
        <?php endif; ?>
        <tr>
            <td colspan="<?php echo $col_count; ?>">&nbsp;</td>
        </tr>
        <tr>
            <th style="background-color:#dfe6ec; font-weight:bold; text-align:center;" align="center">No.</th>
            <th style="background-color:#dfe6ec; font-weight:bold; text-align:center;" align="center">W.No.</th>
            <th style="background-color:#dfe6ec; font-weight:bold; text-align:center;" align="center">Width (mm)</th>
            <th style="background-color:#dfe6ec; font-weight:bold; text-align:center;" align="center">X</th>
            <th style="background-color:#dfe6ec; font-weight:bold; text-align:center;" align="center">Height (mm)</th>
            <th style="background-color:#dfe6ec; font-weight:bold; text-align:left;" align="left">Description</th>
            <th style="background-color:#dfe6ec; font-weight:bold; text-align:right;" align="right">Rate</th>
            <th style="background-color:#dfe6ec; font-weight:bold; text-align:right;" align="right">Qty</th>
            <?php foreach ($billing_terms as $term): ?>
                <th style="background-color:#ecd9c4; font-weight:bold; text-align:right;" align="right"><?php echo htmlspecialchars(strtoupper($term['short_form'])); ?></th>
            <?php endforeach; ?>
        </tr>
    </thead>
    <tbody>
        <?php if (!empty($rows)): ?>
            <?php $i = 1; foreach ($rows as $row): ?>
                <tr>
                    <td align="center" style="text-align:center;"><?php echo $i++; ?></td>
                    <td align="center" style="text-align:center;"><?php echo htmlspecialchars($row['window_no']); ?></td>
                    <td align="center" style="text-align:center;"><?php echo (int)$row['width']; ?></td>
                    <td align="center" style="text-align:center;">X</td>
                    <td align="center" style="text-align:center;"><?php echo (int)$row['height']; ?></td>
                    <td align="left" style="text-align:left;"><?php echo htmlspecialchars($row['description']); ?></td>
                    <td align="right" style="text-align:right; mso-number-format:'\@';"><?php echo inr_format($row['unit_rate']); ?></td>
                    <td align="right" style="text-align:right; mso-number-format:'0\.00';"><?php echo number_format((float)$row['quantity'], 2, '.', ''); ?></td>
                    <?php foreach ($billing_terms as $term): ?>
                        <td align="right" style="text-align:right; mso-number-format:'0\.00';"><?php echo number_format((float)($row['quantities'][$term['billing_terms_id']] ?? 0), 2, '.', ''); ?></td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
            <tr>
                <td colspan="6" align="right" style="text-align:right; font-weight:bold; background-color:#f1f3f5;">Total</td>
                <td align="right" style="text-align:right; font-weight:bold; background-color:#f1f3f5;"></td>
                <td align="right" style="text-align:right; font-weight:bold; background-color:#f1f3f5; mso-number-format:'0\.00';"><?php echo number_format($total_quantity, 2, '.', ''); ?></td>
                <?php foreach ($billing_terms as $term): ?>
                    <td align="right" style="text-align:right; font-weight:bold; background-color:#f1f3f5; mso-number-format:'0\.00';"><?php echo number_format($total_billing_quantities[$term['billing_terms_id']], 2, '.', ''); ?></td>
                <?php endforeach; ?>
            </tr>
        <?php else: ?>
            <tr>
                <td colspan="<?php echo $col_count; ?>" align="center">No work order selected or no data found.</td>
            </tr>
        <?php endif; ?>
    </tbody>
</table>
