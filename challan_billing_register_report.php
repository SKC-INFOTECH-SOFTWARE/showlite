<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

// session messages
$alert_message = '';
$alert_type = '';

if (isset($_SESSION['alert_message'])) {
    $alert_message = htmlspecialchars($_SESSION['alert_message']);
    $alert_type = $_SESSION['alert_type'];
    unset($_SESSION['alert_message'], $_SESSION['alert_type']);
}

// Filters: cleaned and shared with the print/Excel and the AJAX endpoint (config/challan_register_filters.php).
require_once "./config/challan_register_filters.php";
$request = $_GET;
$filters = challan_register_filters_from_request($request);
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
$sort_dir = (isset($_GET['sort_dir']) && strtolower($_GET['sort_dir']) === 'asc') ? 'ASC' : 'DESC';

function challan_billing_sort_link($current_sort_dir) {
    $next_dir = ($current_sort_dir === 'ASC') ? 'desc' : 'asc';
    $params = $_GET;
    $params['sort_dir'] = $next_dir;
    return 'challan_billing_register_report.php?' . http_build_query($params);
}

// Carried along on every Challan No / Bill No link (as `back=`) so a details page's
// "Back to Report" can restore these exact filters. Matches the convention used by
// challan_report.php and bill_register_report.php.
$report_query_string = $_SERVER['QUERY_STRING'] ?? '';

/**
 * Maps a challan row to its type-specific details page, carrying the report's own
 * filter state along via `back=`. Same helper as challan_report.php so new challan
 * types only need one line added here.
 */
function challan_details_url($related_to, $short_form, $challan_id, $back_query_string) {
    $suffix = "&report=true&back=" . urlencode($back_query_string);
    switch ($related_to) {
        case 'MATERIALS':
            return "challan_details_materials.php?id={$challan_id}{$suffix}";
        case 'GLASS':
            return "challan_details_glass.php?id={$challan_id}{$suffix}";
        case 'SITE WORK':
            return "challan_details_site_work.php?id={$challan_id}{$suffix}";
        case 'OTHERS':
            if ($short_form === 'SC') {
                return "challan_details_scrap.php?id={$challan_id}{$suffix}";
            }
            return "challan_details_others.php?id={$challan_id}{$suffix}";
        default:
            return "#";
    }
}

// Query for challan billing report
$result = null;
$stmt = null;
if ($_SERVER['REQUEST_METHOD'] === 'GET' && !empty($_GET)) {
    [$sql, $types, $params] = challan_register_report_query($filters, $sort_dir);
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

// Options of every dropdown for the current choices (the same function the AJAX endpoint uses).
$opts = challan_register_resolve($conn, $filters);
$sel = $opts['resolved'];
$order_ref = $sel['work_order_id'] === 'direct' ? 'direct'
    : ($sel['work_order_id'] !== '' ? 'wo:' . $sel['work_order_id']
    : ($sel['direct_order_no'] !== '' ? 'do:' . $sel['direct_order_no'] : ''));
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Challan Billing Report</title>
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
            vertical-align: middle;
        }
        /* Challan and bill numbers stay on one line */
        #reportTable td.no-wrap { white-space: nowrap; }
        #reportTable td.text-start {
            text-align: left !important;
        }
        .pending-row { background-color: #fae9b0 !important; }
        .pending-row td { text-decoration: none !important; }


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
        .badge-pill-done {
            color: #16a34a;
            border-color: #86efac;
            background-color: #f0fdf4;
        }
        .badge-pill-pending {
            color: #b45309;
            border-color: #fcd34d;
            background-color: #fffbeb;
        }
        .badge-pill-cancelled {
            color: #dc2626;
            border-color: #fca5a5;
            background-color: #fef2f2;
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
                                            <tbody>
                                                <tr>
                                                    <td class="label-cell">Client</td>
                                                    <td class="input-cell">
                                                        <select class="form-select" name="client_id" id="client_id"></select>
                                                    </td>
                                                    <td class="label-cell">Challan No</td>
                                                    <td class="input-cell">
                                                        <select class="form-select" name="challan_no" id="challan_no"></select>
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td class="label-cell">Site</td>
                                                    <td class="input-cell">
                                                        <select class="form-select" name="site_id" id="site_id"></select>
                                                    </td>
                                                    <td class="label-cell">Challan For</td>
                                                    <td class="input-cell">
                                                        <select class="form-select" name="challan_for_id" id="challan_for_id"></select>
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td class="label-cell">Work Order No</td>
                                                    <td class="input-cell">
                                                        <!-- one dropdown for work orders and direct orders; split into the two fields below -->
                                                        <select class="form-select" id="order_ref"></select>
                                                        <input type="hidden" name="work_order_id" id="work_order_id" value="<?php echo htmlspecialchars($sel['work_order_id']); ?>">
                                                        <input type="hidden" name="direct_order_no" id="direct_order_no" value="<?php echo htmlspecialchars($sel['direct_order_no']); ?>">
                                                    </td>
                                                    <td class="label-cell">Challan Date/Period</td>
                                                    <td class="input-cell">
                                                        <div class="date-range-cell">
                                                            <input type="date" class="form-control" name="from_date" id="from_date" value="<?php echo htmlspecialchars($from_date); ?>">
                                                            <span>-</span>
                                                            <input type="date" class="form-control" name="to_date" id="to_date" value="<?php echo htmlspecialchars($to_date); ?>">
                                                        </div>
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td class="label-cell">Bill No</td>
                                                    <td class="input-cell">
                                                        <select class="form-select" name="bill_no" id="bill_no"></select>
                                                    </td>
                                                    <td class="label-cell">Status</td>
                                                    <td class="input-cell">
                                                        <select class="form-select" name="status" id="status">
                                                            <option value="all" <?php echo $status_filter === 'all' ? 'selected' : ''; ?>>All</option>
                                                            <option value="done" <?php echo $status_filter === 'done' ? 'selected' : ''; ?>>Done (billed)</option>
                                                            <option value="pending" <?php echo $status_filter === 'pending' ? 'selected' : ''; ?>>Pending (not billed)</option>
                                                        </select>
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
                                                <th>
                                                    <a href="<?php echo htmlspecialchars(challan_billing_sort_link($sort_dir)); ?>" class="text-decoration-none text-white" title="Sort by Challan Date">
                                                        Challan Date
                                                        <i class="fa-solid <?php echo $sort_dir === 'ASC' ? 'fa-arrow-up' : 'fa-arrow-down'; ?>"></i>
                                                    </a>
                                                </th>
                                                <th>Challan No.</th>
                                                <th>Challan Type</th>
                                                <th>Bill Through</th>
                                                <th>Bill No.</th>
                                                <th>Bill Date</th>
                                                <th>WO No.</th>
                                                <th class="text-start">Client</th>
                                                <th class="text-start">Site</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php
                                            $i = 0;
                                            while ($row = $result->fetch_assoc()) {
                                                $i++;
                                                $has_bill = challan_register_has_bill($row);
                                                $is_pending = !$has_bill;
                                                $is_direct = $row['bill_through'] === 'DIRECT';
                                                $is_scrap_bill = !empty($row['scrap_bill_id']);

                                                $row_class = $is_pending ? " class='pending-row'" : "";

                                                $challan_link = challan_details_url($row['challan_related_to'], $row['short_form'], $row['challan_id'], $report_query_string);

                                                // Bill No is always the bill number; a direct bill opens its own details page.
                                                $back_suffix = "&from=challan_register&back=" . urlencode($report_query_string);
                                                if ($is_scrap_bill) {
                                                    $bill_link = "scrap_bill_details.php?id=" . (int)$row['scrap_bill_id'];
                                                } elseif ($has_bill) {
                                                    $bill_link = ($is_direct ? "direct_bill_details.php" : "wo_bill_details.php") . "?id={$row['bill_entry_id']}{$back_suffix}";
                                                } else {
                                                    $bill_link = '';
                                                }
                                                $bill_no_display = htmlspecialchars(challan_register_bill_text($row));

                                                $bill_through_badge = $row['bill_through']
                                                    ? ($is_scrap_bill ? 'SCRAP' : ($is_direct ? 'DIRECT' : 'WORK ORDER'))
                                                    : 'N/A';

                                                $wo_link = $row['work_order_id']
                                                    ? "<a href='work_order_details.php?id={$row['work_order_id']}' class='text-decoration-none text-primary' target='_blank'>" . htmlspecialchars($row['work_order_no']) . "</a>"
                                                    : "<span class='text-muted'>" . htmlspecialchars(challan_register_wo_text($row)) . "</span>";
                                            ?>
                                                <tr<?php echo $row_class; ?>>
                                                    <td><?php echo $i; ?></td>
                                                    <td><?php echo date('d/m/Y', strtotime($row['challan_date'])); ?></td>
                                                    <td class="no-wrap">
                                                        <a href="<?php echo htmlspecialchars($challan_link); ?>" class="text-decoration-none text-primary" target="_blank">
                                                            <?php echo htmlspecialchars($row['challan_no']); ?>
                                                        </a>
                                                    </td>
                                                    <td><?php echo htmlspecialchars($row['type']); ?></td>
                                                    <td><?php echo $bill_through_badge; ?></td>
                                                    <td class="no-wrap">
                                                        <?php if ($bill_link): ?>
                                                            <a href="<?php echo htmlspecialchars($bill_link); ?>" class="text-decoration-none text-primary" target="_blank"><?php echo $bill_no_display; ?></a>
                                                        <?php else: ?>
                                                            <?php echo $bill_no_display; ?>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td><?php echo $row['bill_date'] ? date('d/m/Y', strtotime($row['bill_date'])) : 'N/A'; ?></td>
                                                    <td><?php echo $wo_link; ?></td>
                                                    <td class="text-start"><?php echo htmlspecialchars($row['client_name'] ?? ''); ?></td>
                                                    <td class="text-start"><?php echo htmlspecialchars($row['site_name'] ?? ''); ?></td>
                                                </tr>
                                            <?php
                                            }
                                            if ($i === 0) {
                                            ?>
                                                <tr>
                                                    <td colspan="10" class="text-center py-3">No matching records found for the selected filters.</td>
                                                </tr>
                                            <?php
                                            }
                                            if ($stmt) $stmt->close();
                                            ?>
                                        </tbody>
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
                // Auto-dismiss alerts
                setTimeout(() => $('.alert').alert('close'), 5000);

                // ---------- Focus / full-screen mode (hides sidebar) ----------

                // ---------- Filters ----------
                // Client -> Site -> Work Order / Direct Order narrow each other; Challan For, Challan No and Bill No
                // narrow each other and everything before them (get_challan_register_filters.php). Whenever a choice
                // changes the other dropdowns are re-filled with only what fits, and a choice that no longer fits is cleared.
                var initialOptions = <?php echo json_encode($opts, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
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
                    if (d.direct_count > 0) {
                        $o.append($('<option>').val('direct').text('Direct challans (no work order) — ' + d.direct_count + (d.direct_count === 1 ? ' challan' : ' challans')));
                    }
                    if (d.work_orders.length) {
                        var $g = $('<optgroup label="Work Orders">');
                        d.work_orders.forEach(function(w) { $g.append($('<option>').val('wo:' + w.id).text(w.label)); });
                        $o.append($g);
                    }
                    if (d.direct_orders.length) {
                        var $g2 = $('<optgroup label="Direct Orders (from direct bills)">');
                        d.direct_orders.forEach(function(n) { $g2.append($('<option>').val('do:' + n.no).text(n.label)); });
                        $o.append($g2);
                    }
                    var ref = r.work_order_id === 'direct' ? 'direct' : (r.work_order_id ? 'wo:' + r.work_order_id : (r.direct_order_no ? 'do:' + r.direct_order_no : ''));
                    $o.val(ref);
                    if ($o.val() === null) $o.val('');
                    orderHidden();

                    fillSelect($('#challan_for_id'), 'All Challan For', d.challan_fors.map(function(o) { return { value: o.id, text: o.label }; }), r.challan_for_id || '');
                    fillSelect($('#challan_no'), 'All Challans', d.challans.map(function(o) { return { value: o.no, text: o.label }; }), r.challan_no || '');
                    fillSelect($('#bill_no'), 'All Bills', d.bills.map(function(b) { return { value: b.bill_no, text: b.label }; }), r.bill_no || '');
                }

                function refreshFilters(changed) {
                    orderHidden();
                    var seq = ++filterSeq;
                    $.ajax({
                        url: 'get_challan_register_filters.php',
                        type: 'GET',
                        dataType: 'json',
                        data: {
                            client_id: $('#client_id').val(),
                            site_id: $('#site_id').val(),
                            work_order_id: $('#work_order_id').val(),
                            direct_order_no: $('#direct_order_no').val(),
                            challan_for_id: $('#challan_for_id').val(),
                            challan_no: $('#challan_no').val(),
                            bill_no: $('#bill_no').val(),
                            status: $('#status').val(),
                            changed: changed || '',
                            from_date: $('#from_date').val(),
                            to_date: $('#to_date').val()
                        },
                        success: function(d) {
                            if (seq !== filterSeq) return; // a newer change is already on its way
                            applyFilterOptions(d);
                        },
                        error: function(xhr, status, error) {
                            console.error('Failed to load filter options:', error);
                        }
                    });
                }

                applyFilterOptions(initialOptions);

                // A change in a higher dropdown clears the ones below it before they are re-filled.
                $('#client_id').on('change', function() { $('#site_id').val(''); $('#order_ref').val(''); $('#challan_for_id, #challan_no, #bill_no').val(''); refreshFilters(); });
                $('#site_id').on('change', function() { $('#order_ref').val(''); $('#challan_for_id, #challan_no, #bill_no').val(''); refreshFilters(); });
                $('#order_ref').on('change', function() { $('#challan_for_id, #challan_no, #bill_no').val(''); refreshFilters(); });
                $('#challan_for_id, #challan_no, #bill_no').on('change', function() { refreshFilters(this.id); });
                $('#status, #from_date, #to_date').on('change', function() { refreshFilters(); });
                $('#reportFilterForm').on('submit', orderHidden);

                $('#printReportBtn').on('click', function() {
                    window.open('challan_billing_register_report_print.php' + window.location.search, '_blank');
                });

                $('#exportExcelBtn').on('click', function() {
                    window.open('challan_billing_register_report_excel.php' + window.location.search, '_blank');
                });
            });
        </script>
    </div>
</body>
</html>
