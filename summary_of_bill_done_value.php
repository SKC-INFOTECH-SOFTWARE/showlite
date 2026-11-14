<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";
include "./config/format_helpers.php";

// Session messages
$alert_message = isset($_SESSION['alert_message']) ? htmlspecialchars($_SESSION['alert_message']) : '';
$alert_type = isset($_SESSION['alert_type']) ? $_SESSION['alert_type'] : '';
unset($_SESSION['alert_message'], $_SESSION['alert_type']);

// Initialize filters from GET parameters
$filters = [
    'client_id' => isset($_GET['client_id']) ? intval($_GET['client_id']) : '',
    'site_id' => isset($_GET['site_id']) ? intval($_GET['site_id']) : '',
    'work_order_id' => isset($_GET['work_order_id']) ? intval($_GET['work_order_id']) : '',
    'from_date' => isset($_GET['from_date']) ? $_GET['from_date'] : '',
    'to_date' => isset($_GET['to_date']) ? $_GET['to_date'] : ''
];
require_once "./config/date_range.php"; [$filters['from_date'], $filters['to_date']] = report_date_range($filters['from_date'], $filters['to_date']);  // valid dates only, reversed range swapped

// Fetch work orders based on filters
$work_orders = [];
if ($filters['client_id'] && $filters['site_id']) {
    $wo_stmt = $conn->prepare("SELECT work_order_id, work_order_no, work_order_date FROM work_orders WHERE client_id = ? AND site_id = ?");
    $wo_stmt->bind_param("ii", $filters['client_id'], $filters['site_id']);
    $wo_stmt->execute();
    $wo_result = $wo_stmt->get_result();
    while ($row = $wo_result->fetch_assoc()) {
        $work_orders[] = $row;
    }
    $wo_stmt->close();
}

// Initialize bill_entry for selected work order
$bill_entry = ['work_order_id' => $filters['work_order_id']];

// Client / Site / Work Order cards shown under the filters (same cards as summary_of_work_done.php).
$heading_chips = [];
if ($filters['client_id'] && $filters['site_id'] && $filters['work_order_id']) {
    $chip_stmt = $conn->prepare("
        SELECT cm.name AS client_name, sm.site_name, w.work_order_no, w.work_order_date
        FROM work_orders w
        LEFT JOIN client_master cm ON cm.client_id = w.client_id
        LEFT JOIN site_master sm ON sm.site_id = w.site_id
        WHERE w.work_order_id = ? AND w.client_id = ? AND w.site_id = ?
    ");
    $chip_stmt->bind_param('iii', $filters['work_order_id'], $filters['client_id'], $filters['site_id']);
    $chip_stmt->execute();
    $chip = $chip_stmt->get_result()->fetch_assoc();
    $chip_stmt->close();
    if ($chip) {
        $wo_value = $chip['work_order_no'];
        if (!empty($chip['work_order_date'])) $wo_value .= ' (' . date('d-m-Y', strtotime($chip['work_order_date'])) . ')';
        $heading_chips[] = ['Client', $chip['client_name'] ?? '', 'bi-person-badge', null];
        $heading_chips[] = ['Site', $chip['site_name'] ?? '', 'bi-geo-alt', null];
        $heading_chips[] = ['Work Order', $wo_value, 'bi-file-earmark-text', 'work_order_details.php?id=' . (int)$filters['work_order_id']];
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bill Summary Value</title>
    <?php include "./plugins/header_links.php"; ?>
    <style>
        body { margin: 0; }
        .filter-table {
            width: 100%;
            border-collapse: collapse;
            border: 1px solid #dee2e6;
        }
        .filter-table td {
            padding: 4px 8px;
            vertical-align: middle;
            border: 1px solid #dee2e6;
        }
        .filter-table .label-cell {
            width: 1%;
            background-color: #f1f3f5;
            font-weight: 600;
            font-size: 15px;
            white-space: nowrap;
        }
        .filter-table .input-cell {
            width: auto;
        }
        .filter-table .date-cell { white-space: nowrap; }
        .filter-table .form-control,
        .filter-table .form-select {
            padding: 5px 9px;
            font-size: 15px;
            height: auto;
        }
        .date-range-wrap { display: flex; align-items: center; gap: 4px; }
        .date-range-wrap input { flex: 1; min-width: 0; }
        #reportTable th {
            background-color: #507596 !important;
            color: #fff !important;
            text-align: center;
            text-transform: uppercase;
            font-size: 14px;
        }
        /* Billing-term columns (dynamic, fetched per work order) get a distinct
           header color so they stand out from the fixed W.No./WIDTH/.../VALUE columns. */
        #reportTable th.billing-term-col {
            background-color: #a15c1f !important;
        }
        #reportTable td {
            text-align: center;
            font-size: 14px;
            vertical-align: middle;
        }
        #reportTable tbody tr:nth-child(even) {
            background-color: #f2f2f2;
        }
        #reportTable tbody tr:hover {
            background-color: #e9ecef;
        }
        .total-row {
            background-color: #e0e0e0 !important;
            font-weight: bold;
        }
        #reportTable td:nth-child(6),
        #reportTable th:nth-child(6) {
            text-align: left;
        }
        /* RATE, QTY, VALUE, and every billing-term column hold numbers -- right align
           from column 7 onward regardless of how many billing-term columns exist. */
        #reportTable td:nth-child(n+7),
        #reportTable th:nth-child(n+7) {
            text-align: right;
        }
        #reportTable .total-row td {
            text-align: right;
        }
        /* Values that open the bill list look like links all the time, not only on hover. The id selector
           is needed to outrank the table's own cell colour. */
        #reportTable td.clickable {
            cursor: pointer;
            color: #0d6efd;
            font-weight: 600;
            text-decoration: none;
        }
        #reportTable td.clickable:hover {
            color: #0a58ca;
            text-decoration: none;
        }
        /* Bill Details popup: bill numbers are links without underline; a header is aligned like its values. */
        a.bill-link, a.bill-link:hover, a.bill-link:focus { text-decoration: none; }
        a.bill-link { color: #0d6efd; font-weight: 600; }
        a.bill-link:hover { color: #0a58ca; }
        #billDetailsTable { table-layout: fixed; width: 100%; }
        #billDetailsTable th { background-color: #507596; color: #fff; font-size: 14px; vertical-align: middle; }
        #billDetailsTable td, #billDetailsTable tfoot th { font-size: 14px; vertical-align: middle; }
        #billDetailsTable tfoot th { background-color: #e0e0e0; color: #000; }
        #billDetailsTable .col-bill { text-align: left; white-space: nowrap; }
        #billDetailsTable .col-date { text-align: center; }
        #billDetailsTable .col-num { text-align: right; padding-right: 14px; }
        #billDetailsTable .empty-cell { text-align: center; color: #6c757d; font-style: italic; }
        .modal-body .table {
            margin-bottom: 0;
        }

        /* Client / Site / Work Order cards (same look as summary_of_work_done.php) */
        .filter-summary {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
            gap: 10px;
            padding: 2px 2px 4px;
            margin-top: 12px;
        }
        .filter-chip {
            display: flex;
            align-items: center;
            gap: 10px;
            background-color: #ffffff;
            border: 1px solid #e3e7ec;
            border-radius: 10px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.06);
            padding: 8px 12px;
            min-width: 0;
            text-decoration: none;
        }
        a.filter-chip-link { cursor: pointer; transition: border-color .15s ease, box-shadow .15s ease; }
        a.filter-chip-link:hover, a.filter-chip-link:focus-visible { border-color: #1f6feb; box-shadow: 0 2px 8px rgba(31,111,235,0.18); }
        a.filter-chip-link .filter-chip-value { color: #1f6feb; }
        a.filter-chip-link:hover .filter-chip-value { text-decoration: none; }
        .filter-chip .filter-chip-icon {
            width: 30px; height: 30px; border-radius: 8px;
            display: flex; align-items: center; justify-content: center;
            font-size: 13px; flex-shrink: 0;
            background-color: #eef4fb; color: #2a5f8a;
        }
        .filter-chip .filter-chip-body { min-width: 0; flex: 1 1 auto; overflow: hidden; }
        .filter-chip .filter-chip-label {
            font-weight: 700; color: #8a93a2; text-transform: uppercase;
            font-size: 10px; letter-spacing: .04em; line-height: 1.2;
            white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
        }
        .filter-chip .filter-chip-value {
            display: block; font-weight: 700; color: #1f2d3d;
            font-size: 13px; line-height: 1.3;
            white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
        }


        /* Focus / full-screen mode: hides the sidebar so the report table gets full width */
        body.wo-full-screen .app-sidebar { display: none !important; }
        body.wo-full-screen .app-main { margin-left: 0 !important; }
        body.wo-full-screen .app-header { margin-left: 0 !important; }
    </style>
</head>
<body class="layout-fixed sidebar-expand-lg sidebar-mini bg-body-tertiary">
    <div class="app-wrapper">
        <?php include "./includes/sidebar.php"; ?>
        <?php include "./includes/navbar.php"; ?>
        <main class="app-main pt-2">
            <div class="app-content pt-3">
                <div class="container-fluid">
                    <div class="row">
                        <div class="col-12">
                            <?php if ($alert_message): ?>
                                <div class="alert alert-<?php echo $alert_type; ?> alert-dismissible fade show" role="alert">
                                    <?php echo $alert_message; ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                                </div>
                            <?php endif; ?>
                            <div class="card mb-3">
                                <div class="card-body">
                                    <form method="GET" action="" id="reportFilterForm">
                                        <table class="filter-table mb-2">
                                            <colgroup>
                                                <col style="width:12%">
                                                <col style="width:38%">
                                                <col style="width:12%">
                                                <col style="width:38%">
                                            </colgroup>
                                            <tbody>
                                                <tr>
                                                    <td class="label-cell">Client <span class="text-danger">*</span></td>
                                                    <td class="input-cell">
                                                        <select class="form-select" name="client_id" id="client_id" required>
                                                            <option value="">Select Client</option>
                                                            <?php
                                                            $client_stmt = $conn->prepare("SELECT client_id, name FROM client_master");
                                                            $client_stmt->execute();
                                                            $client_result = $client_stmt->get_result();
                                                            while ($row = $client_result->fetch_assoc()) {
                                                                $selected = $filters['client_id'] == $row['client_id'] ? 'selected' : '';
                                                                echo "<option value='{$row['client_id']}' $selected>" . htmlspecialchars($row['name']) . "</option>";
                                                            }
                                                            $client_stmt->close();
                                                            ?>
                                                        </select>
                                                    </td>
                                                    <td class="label-cell">Date/Period</td>
                                                    <td class="date-cell">
                                                        <div class="date-range-wrap">
                                                            <input type="date" class="form-control" name="from_date" value="<?php echo htmlspecialchars($filters['from_date']); ?>">
                                                            <span>&ndash;</span>
                                                            <input type="date" class="form-control" name="to_date" value="<?php echo htmlspecialchars($filters['to_date']); ?>">
                                                        </div>
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td class="label-cell">Site <span class="text-danger">*</span></td>
                                                    <td class="input-cell">
                                                        <select class="form-select" name="site_id" id="site_id" required>
                                                            <option value="">Select Site</option>
                                                            <?php
                                                            $site_stmt = $conn->prepare("SELECT site_id, site_name FROM site_master WHERE client_id = ? OR ? = ''");
                                                            $site_stmt->bind_param("ii", $filters['client_id'], $filters['client_id']);
                                                            $site_stmt->execute();
                                                            $site_result = $site_stmt->get_result();
                                                            while ($row = $site_result->fetch_assoc()) {
                                                                $selected = $filters['site_id'] == $row['site_id'] ? 'selected' : '';
                                                                echo "<option value='{$row['site_id']}' $selected>" . htmlspecialchars($row['site_name']) . "</option>";
                                                            }
                                                            $site_stmt->close();
                                                            ?>
                                                        </select>
                                                    </td>
                                                    <td class="label-cell"></td>
                                                    <td class="date-cell"></td>
                                                </tr>
                                                <tr>
                                                    <td class="label-cell">Work Order <span class="text-danger">*</span></td>
                                                    <td class="input-cell">
                                                        <select class="form-select" id="work_order_id" name="work_order_id" required>
                                                            <option value="">Select Work Order</option>
                                                            <?php foreach ($work_orders as $work_order): ?>
                                                                <option value="<?php echo htmlspecialchars($work_order['work_order_id']); ?>" data-date="<?php echo htmlspecialchars($work_order['work_order_date']); ?>" <?php echo ($bill_entry['work_order_id'] ?? '') == $work_order['work_order_id'] ? 'selected' : ''; ?>>
                                                                    <?php echo htmlspecialchars($work_order['work_order_no']); ?>
                                                                </option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </td>
                                                    <td class="label-cell"></td>
                                                    <td class="date-cell"></td>
                                                </tr>
                                            </tbody>
                                        </table>
                                        <div class="text-end d-flex justify-content-end gap-2">
                                            <?php if ($filters['client_id'] && $filters['site_id'] && $filters['work_order_id']): ?>
                                                <button type="button" id="printReportBtn" class="btn btn-sm btn-primary"><i class="fa-solid fa-print"></i> Print</button>
                                                <button type="button" id="exportExcelBtn" class="btn btn-sm btn-outline-success"><i class="fa-solid fa-file-excel"></i> Export to Excel</button>
                                            <?php endif; ?>
                                            <button type="submit" class="btn btn-sm btn-success"><i class="fa-solid fa-search"></i> Search</button>
                                        </div>
                                    </form>

                                    <?php if ($heading_chips): ?>
                                        <div class="filter-summary">
                                            <?php foreach ($heading_chips as [$chip_label, $chip_value, $chip_icon, $chip_link]): ?>
                                                <?php $chip_tag = $chip_link ? 'a' : 'span'; ?>
                                                <<?php echo $chip_tag; ?> class="filter-chip<?php echo $chip_link ? ' filter-chip-link' : ''; ?>"<?php echo $chip_link ? ' href="' . htmlspecialchars($chip_link) . '" target="_blank" rel="noopener" title="Open ' . htmlspecialchars($chip_value) . '"' : ''; ?>>
                                                    <span class="filter-chip-icon"><i class="bi <?php echo htmlspecialchars($chip_icon); ?>"></i></span>
                                                    <span class="filter-chip-body">
                                                        <span class="filter-chip-label"><?php echo htmlspecialchars($chip_label); ?></span>
                                                        <span class="filter-chip-value"<?php echo $chip_link ? '' : ' title="' . htmlspecialchars($chip_value) . '"'; ?>><?php echo htmlspecialchars($chip_value); ?></span>
                                                    </span>
                                                </<?php echo $chip_tag; ?>>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="card">
                                <div class="card-body">
                                    <div class="table-responsive">
                                        <table class="table table-bordered" id="reportTable">
                                            <thead>
                                                <tr>
                                                    <th>No.</th>
                                                    <th>W.No.</th>
                                                    <th>WIDTH <span style="text-transform:none;">(mm)</span></th>
                                                    <th>X</th>
                                                    <th>HEIGHT <span style="text-transform:none;">(mm)</span></th>
                                                    <th>DESCRIPTION</th>
                                                    <th>RATE</th>
                                                    <th>QTY</th>
                                                    <th>VALUE</th>
                                                    <?php
                                                    // ALUMINIUM billing (challan for "FRAMES & SHUTTERS") covers raw material
                                                    // for both frame and shutter, so its recorded value is folded into the
                                                    // existing FRAMES and SHUTTERS columns instead of showing its own column -
                                                    // it never gets a column of its own. Each term's billed value is its
                                                    // (this_challan x rate) scaled by that term's own wo_value_percentage
                                                    // (work_order_billing_terms) - matches how add_order_summary_bill.php
                                                    // computes bill_for_parcentage_value; ALUMINIUM keeps its own percentage
                                                    // even after its value is merged into FRAMES/SHUTTERS.
                                                    $billing_terms = [];
                                                    $aluminium_billing_terms_id = null;
                                                    $aluminium_percentage = 0;
                                                    $frames_col_index = null;
                                                    $shutters_col_index = null;
                                                    if (isset($_GET['work_order_id'])) {
                                                        $workOrderId = intval($_GET['work_order_id']);
                                                        $query = "SELECT bt.billing_terms_id, bt.wo_value_percentage, bm.short_form
                                                                  FROM work_order_billing_terms bt
                                                                  JOIN billing_terms_master bm ON bt.billing_terms_id = bm.billing_terms_id
                                                                  WHERE bt.work_order_id = ?
                                                                  ORDER BY bm.display_order, bt.billing_terms_id";
                                                        $stmt = $conn->prepare($query);
                                                        $stmt->bind_param("i", $workOrderId);
                                                        $stmt->execute();
                                                        $result = $stmt->get_result();
                                                        while ($row = $result->fetch_assoc()) {
                                                            $short_form_upper = strtoupper(trim($row['short_form']));
                                                            if ($short_form_upper === 'ALUMINIUM') {
                                                                $aluminium_billing_terms_id = $row['billing_terms_id'];
                                                                $aluminium_percentage = (float)$row['wo_value_percentage'];
                                                                continue; // No column of its own - merged into FRAMES/SHUTTERS below.
                                                            }
                                                            if ($short_form_upper === 'FRAMES') {
                                                                $frames_col_index = count($billing_terms);
                                                            } elseif ($short_form_upper === 'SHUTTERS') {
                                                                $shutters_col_index = count($billing_terms);
                                                            }
                                                            $billing_terms[] = $row;
                                                            echo "<th class='billing-term-col'>" . strtoupper(htmlspecialchars($row['short_form'])) . "</th>";
                                                        }
                                                        $stmt->close();
                                                    }
                                                    ?>
                                                    <th>TOTAL</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php
                                                if (isset($_GET['work_order_id']) && !empty($_GET['work_order_id'])) {
                                                    $workOrderId = intval($_GET['work_order_id']);

                                                    // Date/Period filters which bills count toward the totals below (by
                                                    // bill_entries.bill_date) - kept in the JOIN condition, not WHERE, so a
                                                    // window with no bill in range still shows its row with zero values
                                                    // instead of disappearing.
                                                    $date_join_sql = '';
                                                    $date_params = [];
                                                    $date_types = '';
                                                    if ($filters['from_date']) {
                                                        $date_join_sql .= " AND be.bill_date >= ?";
                                                        $date_params[] = $filters['from_date'];
                                                        $date_types .= 's';
                                                    }
                                                    if ($filters['to_date']) {
                                                        $date_join_sql .= " AND be.bill_date <= ?";
                                                        $date_params[] = $filters['to_date'];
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
                                                    $params = array_merge([$workOrderId], $date_params, [$workOrderId]);
                                                    $stmt->bind_param($types, ...$params);
                                                    $stmt->execute();
                                                    $result = $stmt->get_result();

                                                    $row_count = 1;
                                                    $total_quantity = 0;
                                                    $total_value = 0;
                                                    $grand_total_billing_value = 0;
                                                    $total_billing_values = array_fill_keys(array_column($billing_terms, 'billing_terms_id'), 0);
                                                    $term_percentage_by_id = array_column($billing_terms, 'wo_value_percentage', 'billing_terms_id');

                                                    while ($row = $result->fetch_assoc()) {
                                                        echo "<tr>";
                                                        echo "<td>" . $row_count++ . "</td>";
                                                        echo "<td>" . htmlspecialchars($row['window_no']) . "</td>";
                                                        echo "<td>" . (int)$row['width'] . "</td>";
                                                        echo "<td>X</td>";
                                                        echo "<td>" . (int)$row['height'] . "</td>";
                                                        echo "<td>" . htmlspecialchars($row['description']) . "</td>";
                                                        echo "<td>" . inr_format($row['unit_rate']) . "</td>";
                                                        echo "<td>" . number_format((float)$row['quantity'], 2) . "</td>";
                                                        $row_value = $row['unit_rate'] * $row['quantity'];
                                                        echo "<td>" . inr_format($row_value) . "</td>";

                                                        // Sum for total row
                                                        $total_quantity += floatval($row['quantity']);
                                                        $total_value += $row_value;

                                                        // Parse billing term data (quantity and rate). Each term's billed
                                                        // value is (qty x rate) scaled by that term's own wo_value_percentage -
                                                        // ALUMINIUM's value is not kept under its own id - it's added directly
                                                        // onto the FRAMES and SHUTTERS entries (still at ALUMINIUM's own
                                                        // percentage), since ALUMINIUM (challan for "FRAMES & SHUTTERS")
                                                        // delivers stock for both at once.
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

                                                        // Display values for each billing term with clickable class.
                                                        // FRAMES/SHUTTERS also drill down into ALUMINIUM's bills since its
                                                        // value is merged into those two totals above.
                                                        $row_billing_total = 0;
                                                        foreach ($billing_terms as $term_index => $term) {
                                                            $term_value = isset($billing_values[$term['billing_terms_id']]) ? $billing_values[$term['billing_terms_id']] : 0;
                                                            $row_billing_total += $term_value;
                                                            $value = inr_format($term_value);
                                                            $drill_ids = [$term['billing_terms_id']];
                                                            if ($aluminium_billing_terms_id !== null && ($term_index === $frames_col_index || $term_index === $shutters_col_index)) {
                                                                $drill_ids[] = $aluminium_billing_terms_id;
                                                            }
                                                            if (round($term_value, 2) > 0) {
                                                                echo "<td class='clickable' data-billing-terms-ids='" . implode(',', $drill_ids) . "' data-window-no='{$row['window_no']}' data-work-order-id='{$workOrderId}'>" . htmlspecialchars($value) . "</td>";
                                                            } else {
                                                                echo "<td>" . htmlspecialchars($value) . "</td>";
                                                            }
                                                        }
                                                        $grand_total_billing_value += $row_billing_total;
                                                        echo "<td>" . inr_format($row_billing_total) . "</td>";
                                                        echo "</tr>";
                                                    }
                                                    $stmt->close();

                                                    // Total row
                                                    echo "<tr class='total-row'>";
                                                    echo "<td colspan='6'>Total</td>";
                                                    echo "<td></td>"; // no total for a rate
                                                    echo "<td>" . number_format($total_quantity, 2) . "</td>";
                                                    echo "<td>" . inr_format($total_value) . "</td>";
                                                    foreach ($billing_terms as $term) {
                                                        echo "<td>" . inr_format($total_billing_values[$term['billing_terms_id']]) . "</td>";
                                                    }
                                                    echo "<td>" . inr_format($grand_total_billing_value) . "</td>";
                                                    echo "</tr>";
                                                } else {
                                                    $colspan = 10 + count($billing_terms);
                                                    echo "<tr><td colspan='$colspan' class='text-center py-3'>No work order selected.</td></tr>";
                                                }
                                                ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>

                            <!-- Modal for Bill Details -->
                            <div class="modal fade" id="challanModal" tabindex="-1" aria-labelledby="challanModalLabel" aria-hidden="true">
                                <div class="modal-dialog">
                                    <div class="modal-content">
                                        <div class="modal-header">
                                            <h5 class="modal-title" id="challanModalLabel">Bill Details</h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                        </div>
                                        <div class="modal-body">
                                            <table class="table table-bordered" id="billDetailsTable">
                                                <colgroup>
                                                    <col style="width:34%">
                                                    <col style="width:22%">
                                                    <col style="width:18%">
                                                    <col style="width:26%">
                                                </colgroup>
                                                <thead>
                                                    <tr>
                                                        <th class="col-bill">Bill No.</th>
                                                        <th class="col-date">Bill Date</th>
                                                        <th class="col-num">Quantity</th>
                                                        <th class="col-num">Value (Rs.)</th>
                                                    </tr>
                                                </thead>
                                                <tbody id="challan-details"></tbody>
                                                <tfoot id="challan-total"></tfoot>
                                            </table>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
        <?php include "./includes/footer.php"; ?>
        <?php include "./plugins/footer_links.php"; ?>
        <script>
            $(document).ready(function() {
                setTimeout(() => $('.alert').alert('close'), 5000);

                // ---------- Focus / full-screen mode (hides sidebar) ----------

                $('#printReportBtn').on('click', function() {
                    window.open('summary_of_bill_done_value_print.php' + window.location.search, '_blank');
                });

                $('#exportExcelBtn').on('click', function() {
                    window.open('summary_of_bill_done_value_excel.php' + window.location.search, '_blank');
                });

                // Trigger site dropdown population if client_id is set
                if ($('#client_id').val()) {
                    $('#client_id').trigger('change');
                }

                // Trigger work order dropdown population if site_id is set
                if ($('#site_id').val()) {
                    $('#site_id').trigger('change');
                }

                $('#client_id').change(function() {
                    const client_id = $(this).val();
                    $.ajax({
                        url: 'get_sites.php',
                        type: 'POST',
                        data: { client_id },
                        dataType: 'json',
                        success: function(data) {
                            $('#site_id').html('<option value="">Select Site</option>');
                            data.forEach(site => {
                                $('#site_id').append(`<option value="${site.site_id}" ${site.site_id == '<?php echo $filters['site_id']; ?>' ? 'selected' : ''}>${site.site_name}</option>`);
                            });
                            if ($('#site_id').val()) {
                                $('#site_id').trigger('change');
                            }
                        },
                        error: function(xhr, status, error) {
                            console.error('Failed to load sites:', error);
                        }
                    });
                });

                $('#site_id').change(function() {
                    const site_id = $(this).val();
                    const client_id = $('#client_id').val();
                    $.ajax({
                        url: 'get_work_orders.php',
                        type: 'POST',
                        data: { site_id, client_id },
                        dataType: 'json',
                        success: function(data) {
                            $('#work_order_id').html('<option value="">Select Work Order</option>');
                            data.forEach(work_order => {
                                $('#work_order_id').append(`<option value="${work_order.work_order_id}" data-date="${work_order.work_order_date}" ${work_order.work_order_id == '<?php echo $filters['work_order_id']; ?>' ? 'selected' : ''}>${work_order.work_order_no}</option>`);
                            });
                        },
                        error: function(xhr, status, error) {
                            alert('Failed to load work orders. Please try again.');
                        }
                    });
                });

                // Click handler for billing term values
                $('#reportTable').on('click', '.clickable', function() {
                    const billing_terms_ids = $(this).data('billing-terms-ids');
                    const window_no = $(this).data('window-no');
                    const work_order_id = $(this).data('work-order-id');

                    $.ajax({
                        url: 'get_challan_details_for_bill_summary.php',
                        type: 'POST',
                        data: { billing_terms_ids, window_no, work_order_id, from_date: <?php echo json_encode($filters['from_date']); ?>, to_date: <?php echo json_encode($filters['to_date']); ?> },
                        dataType: 'json',
                        success: function(data) {
                            let html = '';
                            let footer = '';
                            const esc = s => $('<div>').text(s == null ? '' : String(s)).html();
                            const inr = n => (parseFloat(n) || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                            if (data.length > 0) {
                                let totalQty = 0, totalValue = 0;
                                data.forEach(item => {
                                    const page = item.bill_through === 'DIRECT' ? 'direct_bill_details.php' : 'wo_bill_details.php';
                                    const billLink = '<a class="bill-link" href="' + page + '?id=' + encodeURIComponent(item.bill_entry_id) + '" target="_blank" rel="noopener">' + esc(item.bill_no) + '</a>';
                                    const d = String(item.bill_date || '').split('-');
                                    const billDate = d.length === 3 ? d[2] + '/' + d[1] + '/' + d[0] : esc(item.bill_date);
                                    totalQty += parseFloat(item.quantity) || 0;
                                    totalValue += parseFloat(item.bill_value) || 0;
                                    html += '<tr><td class="col-bill">' + billLink + '</td><td class="col-date">' + billDate + '</td><td class="col-num">' + (parseFloat(item.quantity) || 0).toFixed(2) + '</td><td class="col-num">' + inr(item.bill_value) + '</td></tr>';
                                });
                                footer = '<tr><th class="col-bill" colspan="2">Total</th><th class="col-num">' + totalQty.toFixed(2) + '</th><th class="col-num">' + inr(totalValue) + '</th></tr>';
                            } else {
                                html = '<tr><td colspan="4" class="empty-cell">No bill details found.</td></tr>';
                            }
                            $('#challan-details').html(html);
                            $('#challan-total').html(footer);
                            $('#challanModal').modal('show');
                        },
                        error: function(xhr, status, error) {
                            console.error('Failed to load bill details:', error);
                            $('#challan-details').html('<tr><td colspan="4" class="empty-cell">Error loading bill details.</td></tr>');
                            $('#challan-total').html('');
                            $('#challanModal').modal('show');
                        }
                    });
                });
            });
        </script>
    </div>
</body>
</html>
