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

$filename = "bill_summary_value";
if ($filter_work_order_no !== '') $filename .= "_" . preg_replace('/[^A-Za-z0-9]+/', '_', $filter_work_order_no);
$filename .= ".xls";

header("Content-Disposition: attachment; filename=\"$filename\"");
header("Content-Type: application/vnd.ms-excel");
header("Pragma: no-cache");
header("Expires: 0");

$col_count = 10 + count($billing_terms);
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
                Bill Summary - Value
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
            <th style="background-color:#dfe6ec; font-weight:bold; text-align:right;" align="right">Value</th>
            <?php foreach ($billing_terms as $term): ?>
                <th style="background-color:#ecd9c4; font-weight:bold; text-align:right;" align="right"><?php echo htmlspecialchars(strtoupper($term['short_form'])); ?></th>
            <?php endforeach; ?>
            <th style="background-color:#dfe6ec; font-weight:bold; text-align:right;" align="right">Total</th>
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
                    <td align="right" style="text-align:right; mso-number-format:'\@';"><?php echo inr_format($row['row_value']); ?></td>
                    <?php foreach ($billing_terms as $term): ?>
                        <td align="right" style="text-align:right; mso-number-format:'\@';"><?php echo inr_format($row['billing_values'][$term['billing_terms_id']] ?? 0); ?></td>
                    <?php endforeach; ?>
                    <td align="right" style="text-align:right; mso-number-format:'\@';"><?php echo inr_format($row['row_billing_total']); ?></td>
                </tr>
            <?php endforeach; ?>
            <tr>
                <td colspan="6" align="right" style="text-align:right; font-weight:bold; background-color:#f1f3f5;">Total</td>
                <td align="right" style="text-align:right; font-weight:bold; background-color:#f1f3f5;"></td>
                <td align="right" style="text-align:right; font-weight:bold; background-color:#f1f3f5; mso-number-format:'0\.00';"><?php echo number_format($total_quantity, 2, '.', ''); ?></td>
                <td align="right" style="text-align:right; font-weight:bold; background-color:#f1f3f5; mso-number-format:'\@';"><?php echo inr_format($total_value); ?></td>
                <?php foreach ($billing_terms as $term): ?>
                    <td align="right" style="text-align:right; font-weight:bold; background-color:#f1f3f5; mso-number-format:'\@';"><?php echo inr_format($total_billing_values[$term['billing_terms_id']]); ?></td>
                <?php endforeach; ?>
                <td align="right" style="text-align:right; font-weight:bold; background-color:#f1f3f5; mso-number-format:'\@';"><?php echo inr_format($grand_total_billing_value); ?></td>
            </tr>
        <?php else: ?>
            <tr>
                <td colspan="<?php echo $col_count; ?>" align="center">No work order selected or no data found.</td>
            </tr>
        <?php endif; ?>
    </tbody>
</table>
