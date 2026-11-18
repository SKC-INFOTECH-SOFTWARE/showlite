<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";
include "./config/format_helpers.php";
include "./config/bill_register_filters.php";

// session messages
$alert_message = '';
$alert_type = '';

if (isset($_SESSION['alert_message'])) {
    $alert_message = htmlspecialchars($_SESSION['alert_message']);
    $alert_type = $_SESSION['alert_type'];
    unset($_SESSION['alert_message'], $_SESSION['alert_type']);
}

// Chain: Client -> Site -> Work Order No / Direct Order No -> Bill No (+ Bill Type, dates). Cleaned and
// shared with the print and Excel exports in config/bill_register_filters.php.
$filters = bill_register_filters_from_request($_GET);
$from_date = $filters['from_date'];
$to_date = $filters['to_date'];
$client_id = $filters['client_id'];
$site_id = $filters['site_id'];
// A work order id, or 'direct' (every direct bill: kept for older links).
$work_order_id = $filters['work_order_id'];
$direct_order_no = $filters['direct_order_no'];
$bill_no = $filters['bill_no'];
$bill_through = $filters['bill_through'];
$sort_dir = (isset($_GET['sort_dir']) && strtolower($_GET['sort_dir']) === 'asc') ? 'ASC' : 'DESC';

function bill_register_sort_link($current_sort_dir) {
    $next_dir = ($current_sort_dir === 'ASC') ? 'desc' : 'asc';
    $params = $_GET;
    $params['sort_dir'] = $next_dir;
    return 'bill_register_report.php?' . http_build_query($params);
}

// Carried along on every Bill No link (as `back=`) so a details page's "Back to Report"
// can restore these exact filters instead of dropping you back onto a blank report.
$report_query_string = $_SERVER['QUERY_STRING'] ?? '';

$result = null;
if ($_SERVER['REQUEST_METHOD'] === 'GET' && !empty($_GET)) {
    $sql = "SELECT
                be.bill_entry_id,
                be.scrap_bill_id,
                be.bill_no,
                be.bill_date,
                be.bill_through,
                be.direct_order_no,
                be.taxable_value_for_gst,
                be.cgst_value,
                be.sgst_value,
                be.igst_value,
                be.utgst_value,
                be.work_order_id,
                w.work_order_no,
                cm.name AS client_name,
                sm.site_name
            FROM " . bill_register_source_sql() . " be
            LEFT JOIN work_orders w ON be.work_order_id = w.work_order_id
            LEFT JOIN client_master cm ON be.client_id = cm.client_id
            LEFT JOIN site_master sm ON be.site_id = sm.site_id
            WHERE 1=1";

    [$where_sql, $types, $params] = bill_register_where($filters);
    $sql .= $where_sql;
    $sql .= " ORDER BY be.bill_date {$sort_dir}, be.bill_entry_id {$sort_dir}, be.bill_no {$sort_dir}";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        error_log("Prepare failed: " . $conn->error);
    } else {
        if (!empty($params)) {
            $stmt->bind_param($types, ...$params);
        }
        if ($stmt->execute()) {
            $result = $stmt->get_result();
        } else {
            error_log("Query Error: " . $conn->error);
        }
    }
}

// Options of every dropdown, narrowed by the choices before it (the same logic the AJAX refresh uses).
$filter_opts = bill_register_resolve($conn, $filters);
$sel = $filter_opts['resolved'];
?>
<!doctype html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>Bill Register</title>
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
        .filter-table .form-control,
        .filter-table .form-select {
            padding: 5px 9px;
            font-size: 15px;
            height: auto;
        }
        .filter-table .date-range-cell {
            display: flex;
            align-items: center;
            gap: 4px;
        }
        .filter-table .date-range-cell input {
            flex: 1;
        }
        #reportTable th {
            background-color: #507596 !important;
            color: #fff !important;
            text-align: center;
            text-transform: uppercase;
            font-size: 14px;
        }
        #reportTable td {
            text-align: center;
            font-size: 14px;
        }
        /* The bill number stays on one line (the column grows to fit it). */
        #reportTable th.bill-no-col, #reportTable td.bill-no-col { white-space: nowrap; }
        #reportTable td.text-start {
            text-align: left !important;
        }
        #reportTable td.text-end {
            text-align: right !important;
        }
        #reportTable tfoot td {
            background-color: #507596 !important;
            color: #fff !important;
            font-weight: bold;
            text-align: right;
        }
        /* Outlined pill status badges - matches client_master.php's Active/Inactive design */
        .badge-pill-custom {
            display: inline-block;
            padding: 4px 14px;
            border-radius: 50px;
            font-size: 12px;
            font-weight: 600;
            line-height: 1.4;
            border: 1px solid transparent;
            white-space: nowrap;
        }
        .badge-pill-active {
            color: #16a34a;
            border-color: #86efac;
            background-color: #f0fdf4;
        }
        .badge-pill-cancelled {
            color: #dc2626;
            border-color: #fca5a5;
            background-color: #fef2f2;
        }
        tr.cancelled-row { opacity: 0.6; }
        tr.cancelled-row td { text-decoration: line-through; }
        tr.cancelled-row td .badge-pill-custom,
        tr.cancelled-row td a { text-decoration: none; }

        /* Focus / full-screen mode: hides the sidebar so the report table gets full width */
        body.wo-full-screen .app-sidebar {
            display: none !important;
        }
        body.wo-full-screen .app-main {
            margin-left: 0 !important;
        }
        body.wo-full-screen .app-header {
            margin-left: 0 !important;
        }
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
                                            <tbody>
                                                <tr>
                                                    <td class="label-cell">Client</td>
                                                    <td class="input-cell">
                                                        <select class="form-select" name="client_id" id="client_id">
                                                            <option value="">All Clients</option>
                                                            <?php foreach ($filter_opts['clients'] as $o): ?>
                                                                <option value="<?php echo (int)$o['id']; ?>" <?php echo $sel['client_id'] === (int)$o['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($o['name']); ?></option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </td>
                                                    <td class="label-cell">Bill No.</td>
                                                    <td class="input-cell">
                                                        <select class="form-select" name="bill_no" id="bill_no">
                                                            <option value="">All Bills</option>
                                                            <?php foreach ($filter_opts['bills'] as $o): ?>
                                                                <option value="<?php echo htmlspecialchars($o['bill_no']); ?>" <?php echo $sel['bill_no'] === $o['bill_no'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($o['label']); ?></option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td class="label-cell">Site</td>
                                                    <td class="input-cell">
                                                        <select class="form-select" name="site_id" id="site_id">
                                                            <option value="">All Sites</option>
                                                            <?php foreach ($filter_opts['sites'] as $o): ?>
                                                                <option value="<?php echo (int)$o['id']; ?>" <?php echo $sel['site_id'] === (int)$o['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($o['name']); ?></option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </td>
                                                    <td class="label-cell">Bill Type</td>
                                                    <td class="input-cell">
                                                        <select class="form-select" name="bill_through" id="bill_through">
                                                            <option value="">All</option>
                                                            <option value="WORK ORDER" <?php echo $bill_through === 'WORK ORDER' ? 'selected' : ''; ?>>Work Order</option>
                                                            <option value="DIRECT" <?php echo $bill_through === 'DIRECT' ? 'selected' : ''; ?>>Direct</option>
                                                            <option value="SCRAP" <?php echo $bill_through === 'SCRAP' ? 'selected' : ''; ?>>Scrap</option>
                                                        </select>
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td class="label-cell">Work Order No. / Direct Order No.</td>
                                                    <td class="input-cell">
                                                        <?php
                                                        // One dropdown for both kinds of order; the two hidden fields are what is submitted
                                                        // (work_order_id for a work order, direct_order_no for a direct order).
                                                        $order_ref = $sel['work_order_id'] === 'direct' ? 'direct'
                                                            : ($sel['work_order_id'] !== '' ? 'wo:' . $sel['work_order_id']
                                                            : ($sel['direct_order_no'] !== '' ? 'do:' . $sel['direct_order_no'] : ''));
                                                        ?>
                                                        <select class="form-select" id="order_ref">
                                                            <option value="">All Work Orders / Direct Orders</option>
                                                            <?php if ($sel['work_order_id'] === 'direct'): ?>
                                                                <option value="direct" selected>All direct bills</option>
                                                            <?php endif; ?>
                                                            <?php if (!empty($filter_opts['work_orders'])): ?>
                                                                <optgroup label="Work Orders">
                                                                    <?php foreach ($filter_opts['work_orders'] as $o): ?>
                                                                        <option value="wo:<?php echo (int)$o['id']; ?>" <?php echo $order_ref === 'wo:' . $o['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($o['no']); ?></option>
                                                                    <?php endforeach; ?>
                                                                </optgroup>
                                                            <?php endif; ?>
                                                            <?php if (!empty($filter_opts['direct_orders'])): ?>
                                                                <optgroup label="Direct Orders">
                                                                    <?php foreach ($filter_opts['direct_orders'] as $o): ?>
                                                                        <option value="do:<?php echo htmlspecialchars($o); ?>" <?php echo $order_ref === 'do:' . $o ? 'selected' : ''; ?>><?php echo htmlspecialchars($o); ?></option>
                                                                    <?php endforeach; ?>
                                                                </optgroup>
                                                            <?php endif; ?>
                                                        </select>
                                                        <input type="hidden" name="work_order_id" id="work_order_id" value="<?php echo htmlspecialchars($sel['work_order_id']); ?>">
                                                        <input type="hidden" name="direct_order_no" id="direct_order_no" value="<?php echo htmlspecialchars($sel['direct_order_no']); ?>">
                                                    </td>
                                                    <td class="label-cell">Date/Period</td>
                                                    <td class="input-cell">
                                                        <div class="date-range-cell">
                                                            <input type="date" class="form-control" name="from_date" id="from_date" value="<?php echo htmlspecialchars($from_date); ?>">
                                                            <span>-</span>
                                                            <input type="date" class="form-control" name="to_date" id="to_date" value="<?php echo htmlspecialchars($to_date); ?>">
                                                        </div>
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>
                                        <div class="text-end d-flex justify-content-end gap-2">
                                            <button type="button" id="printReportBtn" class="btn btn-sm btn-primary"><i class="fa-solid fa-print"></i> Print</button>
                                            <button type="button" id="exportExcelBtn" class="btn btn-sm btn-outline-success"><i class="fa-solid fa-file-excel"></i> Export to Excel</button>
                                            <button type="submit" class="btn btn-sm btn-success"><i class="fa-solid fa-search"></i> Search</button>
                                        </div>
                                    </form>
                                </div>
                            </div>

                            <?php if ($result): ?>
                                <div class="table-responsive">
                                    <table class="table table-bordered table-striped" id="reportTable">
                                        <thead>
                                            <tr>
                                                <th>#</th>
                                                <th class="bill-no-col">Bill No.</th>
                                                <th>
                                                    <a href="<?php echo htmlspecialchars(bill_register_sort_link($sort_dir)); ?>" class="text-decoration-none text-white" title="Sort by Bill Date">
                                                        Bill Date
                                                        <i class="fa-solid <?php echo $sort_dir === 'ASC' ? 'fa-arrow-up' : 'fa-arrow-down'; ?>"></i>
                                                    </a>
                                                </th>
                                                <th>WC Basic Value (Rs.)</th>
                                                <th>Tax Total (Rs.)</th>
                                                <th>Bill Value (Rs.)</th>
                                                <th>Bill Type</th>
                                                <th>WO No.</th>
                                                <th class="text-start">Client</th>
                                                <th class="text-start">Site</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php
                                            $i = 0;
                                            $total_basic = 0.0;
                                            $total_tax = 0.0;
                                            $total_bill_value = 0.0;
                                            while ($row = $result->fetch_assoc()) {
                                                $i++;
                                                $tax_total = (float)$row['cgst_value'] + (float)$row['sgst_value'] + (float)$row['igst_value'] + (float)$row['utgst_value'];
                                                $bill_value = (float)$row['taxable_value_for_gst'] + $tax_total;
                                                $total_basic += (float)$row['taxable_value_for_gst'];
                                                $total_tax += $tax_total;
                                                $total_bill_value += $bill_value;

                                                $is_direct = $row['bill_through'] === 'DIRECT';
                                                $is_scrap = $row['bill_through'] === 'SCRAP';
                                                $back_suffix = "&back=" . urlencode($report_query_string);
                                                if ($is_scrap) {
                                                    $bill_link = "scrap_bill_details.php?id=" . (int)$row['scrap_bill_id'];
                                                } else {
                                                    $bill_link = $is_direct
                                                        ? "direct_bill_details.php?id={$row['bill_entry_id']}{$back_suffix}"
                                                        : "wo_bill_details.php?id={$row['bill_entry_id']}{$back_suffix}";
                                                }
                                                $bill_no_display = $row['bill_no'];

                                                $wo_link = $row['work_order_id']
                                                    ? "<a href='work_order_details.php?id={$row['work_order_id']}' class='text-decoration-none text-primary'>" . htmlspecialchars($row['work_order_no']) . "</a>"
                                                    : htmlspecialchars($is_scrap ? 'SCRAP' : ($row['direct_order_no'] ?: 'DIRECT'));

                                                $bill_through_badge = $is_scrap ? 'SCRAP' : ($is_direct ? 'DIRECT' : 'WORK ORDER');

                                                echo "<tr>
                                                    <td>{$i}</td>
                                                    <td class='bill-no-col'><a href='{$bill_link}' class='text-decoration-none text-primary' target='_blank'>" . htmlspecialchars($bill_no_display) . "</a></td>
                                                    <td>" . ($row['bill_date'] ? date('d/m/Y', strtotime($row['bill_date'])) : 'N/A') . "</td>
                                                    <td class='text-end'>" . inr_format($row['taxable_value_for_gst']) . "</td>
                                                    <td class='text-end'>" . inr_format($tax_total) . "</td>
                                                    <td class='text-end'>" . inr_format($bill_value) . "</td>
                                                    <td>{$bill_through_badge}</td>
                                                    <td>{$wo_link}</td>
                                                    <td class='text-start'>" . htmlspecialchars($row['client_name'] ?? '') . "</td>
                                                    <td class='text-start'>" . htmlspecialchars($row['site_name'] ?? '') . "</td>
                                                </tr>";
                                            }
                                            $stmt->close();
                                            ?>
                                        </tbody>
                                        <?php if ($i > 0): ?>
                                        <tfoot>
                                            <tr>
                                                <td colspan="3">TOTAL</td>
                                                <td class="text-end"><?php echo inr_format($total_basic); ?></td>
                                                <td class="text-end"><?php echo inr_format($total_tax); ?></td>
                                                <td class="text-end"><?php echo inr_format($total_bill_value); ?></td>
                                                <td colspan="4"></td>
                                            </tr>
                                        </tfoot>
                                        <?php endif; ?>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </main>
        <?php include "./includes/footer.php"; ?>
        <?php include "./plugins/footer_links.php"; ?>
        <script>
            $(document).ready(function() {
                setTimeout(function() {
                    $('.alert').alert('close');
                }, 5000);

                // ---------- Focus / full-screen mode (hides sidebar) ----------

                // ---------- Filters: Client -> Site -> Work Order / Direct Order -> Bill No ----------
                // Whenever a choice changes, the dropdowns after it are re-filled with only what has bills under
                // the choices made (get_bill_register_filters.php), and any choice that no longer fits is cleared.
                var filterSeq = 0;

                function orderHidden() {
                    var v = $('#order_ref').val() || '';
                    var wo = '', dno = '';
                    if (v.indexOf('wo:') === 0) wo = v.slice(3);
                    else if (v === 'direct') wo = 'direct';
                    else if (v.indexOf('do:') === 0) dno = v.slice(3);
                    $('#work_order_id').val(wo);
                    $('#direct_order_no').val(dno);
                }

                function fillSelect($sel, placeholder, items, selected) {
                    $sel.empty().append($('<option>').val('').text(placeholder));
                    items.forEach(function(it) {
                        $sel.append($('<option>').val(it.value).text(it.text));
                    });
                    $sel.val(String(selected));
                    if ($sel.val() === null) $sel.val('');
                }

                function applyFilterOptions(d) {
                    var r = d.resolved;
                    fillSelect($('#client_id'), 'All Clients', d.clients.map(function(o) { return { value: o.id, text: o.name }; }), r.client_id || '');
                    fillSelect($('#site_id'), 'All Sites', d.sites.map(function(o) { return { value: o.id, text: o.name }; }), r.site_id || '');

                    var $o = $('#order_ref').empty().append($('<option>').val('').text('All Work Orders / Direct Orders'));
                    if (r.work_order_id === 'direct') $o.append($('<option>').val('direct').text('All direct bills'));
                    if (d.work_orders.length) {
                        var $g = $('<optgroup label="Work Orders">');
                        d.work_orders.forEach(function(w) { $g.append($('<option>').val('wo:' + w.id).text(w.no)); });
                        $o.append($g);
                    }
                    if (d.direct_orders.length) {
                        var $g2 = $('<optgroup label="Direct Orders">');
                        d.direct_orders.forEach(function(n) { $g2.append($('<option>').val('do:' + n).text(n)); });
                        $o.append($g2);
                    }
                    var ref = r.work_order_id === 'direct' ? 'direct' : (r.work_order_id ? 'wo:' + r.work_order_id : (r.direct_order_no ? 'do:' + r.direct_order_no : ''));
                    $o.val(ref);
                    if ($o.val() === null) $o.val('');
                    orderHidden();

                    fillSelect($('#bill_no'), 'All Bills', d.bills.map(function(b) { return { value: b.bill_no, text: b.label }; }), r.bill_no || '');
                }

                function refreshFilters() {
                    orderHidden();
                    var seq = ++filterSeq;
                    $.ajax({
                        url: 'get_bill_register_filters.php',
                        type: 'GET',
                        dataType: 'json',
                        data: {
                            client_id: $('#client_id').val(),
                            site_id: $('#site_id').val(),
                            work_order_id: $('#work_order_id').val(),
                            direct_order_no: $('#direct_order_no').val(),
                            bill_no: $('#bill_no').val(),
                            bill_through: $('#bill_through').val(),
                            from_date: $('#from_date').val(),
                            to_date: $('#to_date').val()
                        },
                        success: function(d) {
                            if (seq !== filterSeq) return; // a newer change is already on its way
                            applyFilterOptions(d);
                        }
                    });
                }

                // A change in a higher dropdown clears the lower ones before re-filling them.
                $('#client_id').on('change', function() { $('#site_id').val(''); $('#order_ref').val(''); $('#bill_no').val(''); refreshFilters(); });
                $('#site_id').on('change', function() { $('#order_ref').val(''); $('#bill_no').val(''); refreshFilters(); });
                $('#order_ref').on('change', function() { $('#bill_no').val(''); refreshFilters(); });
                $('#bill_through, #from_date, #to_date').on('change', refreshFilters);
                $('#reportFilterForm').on('submit', orderHidden);
                $('#printReportBtn').on('click', function() {
                    window.open('bill_register_report_print.php' + window.location.search, '_blank');
                });

                $('#exportExcelBtn').on('click', function() {
                    window.open('bill_register_report_excel.php' + window.location.search, '_blank');
                });
            });
        </script>
    </div>
</body>
</html>
