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

$from_date = isset($_GET['from_date']) ? $_GET['from_date'] : '';
$to_date = isset($_GET['to_date']) ? $_GET['to_date'] : '';
$client_id = isset($_GET['client_id']) ? (int)$_GET['client_id'] : '';
$site_id = isset($_GET['site_id']) ? (int)$_GET['site_id'] : '';
// 'direct' means "Direct billing, no work order"; a numeric value is a real work_order_id;
// empty means no filter applied. Matches the same convention as challan_report.php.
$work_order_id = isset($_GET['work_order_id']) ? trim($_GET['work_order_id']) : '';
$bill_no = isset($_GET['bill_no']) ? htmlspecialchars(trim($_GET['bill_no'])) : '';
$bill_through = isset($_GET['bill_through']) ? htmlspecialchars(trim($_GET['bill_through'])) : '';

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
                be.bill_no,
                be.bill_date,
                be.bill_through,
                be.direct_order_no,
                be.subtotal_value,
                be.taxable_value_for_gst,
                be.cgst_value,
                be.sgst_value,
                be.igst_value,
                be.utgst_value,
                be.work_order_id,
                w.work_order_no,
                cm.name AS client_name,
                sm.site_name
            FROM bill_entries be
            LEFT JOIN work_orders w ON be.work_order_id = w.work_order_id
            LEFT JOIN client_master cm ON be.client_id = cm.client_id
            LEFT JOIN site_master sm ON be.site_id = sm.site_id
            WHERE 1=1";

    $params = [];
    $types = '';

    if ($from_date) {
        $sql .= " AND be.bill_date >= ?";
        $params[] = $from_date;
        $types .= 's';
    }
    if ($to_date) {
        $sql .= " AND be.bill_date <= ?";
        $params[] = $to_date;
        $types .= 's';
    }
    if ($client_id) {
        $sql .= " AND be.client_id = ?";
        $params[] = $client_id;
        $types .= 'i';
    }
    if ($site_id) {
        $sql .= " AND be.site_id = ?";
        $params[] = $site_id;
        $types .= 'i';
    }
    if ($work_order_id === 'direct') {
        $sql .= " AND be.work_order_id IS NULL";
    } elseif ($work_order_id !== '') {
        $sql .= " AND be.work_order_id = ?";
        $params[] = (int)$work_order_id;
        $types .= 'i';
    }
    if ($bill_no) {
        $sql .= " AND (be.bill_no = ? OR be.direct_order_no = ?)";
        $params[] = $bill_no;
        $params[] = $bill_no;
        $types .= 'ss';
    }
    if ($bill_through) {
        $sql .= " AND be.bill_through = ?";
        $params[] = $bill_through;
        $types .= 's';
    }
    $sql .= " ORDER BY be.bill_date {$sort_dir}, be.bill_entry_id {$sort_dir}";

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

// Distinct bill numbers (WORK ORDER's bill_no and DIRECT's direct_order_no share one
// dropdown, matching the LIKE-search this field used to run against both columns).
$bill_no_options = [];
$bill_no_stmt = $conn->prepare("
    SELECT DISTINCT COALESCE(bill_no, direct_order_no) AS bill_no
    FROM bill_entries
    WHERE bill_no IS NOT NULL OR direct_order_no IS NOT NULL
    ORDER BY bill_no
");
$bill_no_stmt->execute();
$bill_no_options = array_column($bill_no_stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'bill_no');
$bill_no_stmt->close();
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
                                                            <option value="">Select Client</option>
                                                            <?php
                                                            $client_stmt = $conn->prepare("SELECT client_id, name FROM client_master");
                                                            $client_stmt->execute();
                                                            $client_result = $client_stmt->get_result();
                                                            while ($row = $client_result->fetch_assoc()) {
                                                                $selected = $client_id == $row['client_id'] ? 'selected' : '';
                                                                echo "<option value='{$row['client_id']}' $selected>" . htmlspecialchars($row['name']) . "</option>";
                                                            }
                                                            $client_stmt->close();
                                                            ?>
                                                        </select>
                                                    </td>
                                                    <td class="label-cell">Date/Period</td>
                                                    <td class="input-cell">
                                                        <div class="date-range-cell">
                                                            <input type="date" class="form-control" name="from_date" value="<?php echo htmlspecialchars($from_date); ?>">
                                                            <span>-</span>
                                                            <input type="date" class="form-control" name="to_date" value="<?php echo htmlspecialchars($to_date); ?>">
                                                        </div>
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td class="label-cell">Site</td>
                                                    <td class="input-cell">
                                                        <select class="form-select" name="site_id" id="site_id">
                                                            <option value="">Select Site</option>
                                                            <?php
                                                            $site_stmt = $conn->prepare("SELECT site_id, site_name FROM site_master WHERE client_id = ? OR ? = ''");
                                                            $site_stmt->bind_param("ii", $client_id, $client_id);
                                                            $site_stmt->execute();
                                                            $site_result = $site_stmt->get_result();
                                                            while ($row = $site_result->fetch_assoc()) {
                                                                $selected = $site_id == $row['site_id'] ? 'selected' : '';
                                                                echo "<option value='{$row['site_id']}' $selected>" . htmlspecialchars($row['site_name']) . "</option>";
                                                            }
                                                            $site_stmt->close();
                                                            ?>
                                                        </select>
                                                    </td>
                                                    <td class="label-cell">Bill Type</td>
                                                    <td class="input-cell">
                                                        <select class="form-select" name="bill_through" id="bill_through">
                                                            <option value="">All</option>
                                                            <option value="WORK ORDER" <?php echo $bill_through === 'WORK ORDER' ? 'selected' : ''; ?>>Work Order</option>
                                                            <option value="DIRECT" <?php echo $bill_through === 'DIRECT' ? 'selected' : ''; ?>>Direct</option>
                                                        </select>
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td class="label-cell">Work Order No</td>
                                                    <td class="input-cell">
                                                        <select class="form-select" name="work_order_id" id="work_order_id">
                                                            <option value="">Select Work Order</option>
                                                            <option value="direct" <?php echo $work_order_id === 'direct' ? 'selected' : ''; ?>>Direct (no work order)</option>
                                                            <?php
                                                            $wo_stmt = $conn->prepare("
                                                                SELECT work_order_id, work_order_no
                                                                FROM work_orders
                                                                WHERE (site_id = ? OR ? = '')
                                                                ORDER BY work_order_date DESC
                                                            ");
                                                            $wo_stmt->bind_param("ii", $site_id, $site_id);
                                                            $wo_stmt->execute();
                                                            $wo_result = $wo_stmt->get_result();
                                                            while ($row = $wo_result->fetch_assoc()) {
                                                                $selected = ((string)$work_order_id === (string)$row['work_order_id']) ? 'selected' : '';
                                                                echo "<option value='{$row['work_order_id']}' $selected>" . htmlspecialchars($row['work_order_no']) . "</option>";
                                                            }
                                                            $wo_stmt->close();
                                                            ?>
                                                        </select>
                                                    </td>
                                                    <td class="label-cell">Bill No</td>
                                                    <td class="input-cell">
                                                        <select class="form-select" name="bill_no">
                                                            <option value="">All</option>
                                                            <?php foreach ($bill_no_options as $option): ?>
                                                                <option value="<?php echo htmlspecialchars($option); ?>" <?php echo $bill_no === $option ? 'selected' : ''; ?>><?php echo htmlspecialchars($option); ?></option>
                                                            <?php endforeach; ?>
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
                                                <th>Bill No</th>
                                                <th>
                                                    <a href="<?php echo htmlspecialchars(bill_register_sort_link($sort_dir)); ?>" class="text-decoration-none text-white" title="Sort by Bill Date">
                                                        Bill Date
                                                        <i class="fa-solid <?php echo $sort_dir === 'ASC' ? 'fa-arrow-up' : 'fa-arrow-down'; ?>"></i>
                                                    </a>
                                                </th>
                                                <th>WC Basic Value</th>
                                                <th>Tax Total</th>
                                                <th>Bill Value</th>
                                                <th>Bill Type</th>
                                                <th>WO No</th>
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
                                                $total_basic += (float)$row['subtotal_value'];
                                                $total_tax += $tax_total;
                                                $total_bill_value += $bill_value;

                                                $is_direct = $row['bill_through'] === 'DIRECT';
                                                $back_suffix = "&back=" . urlencode($report_query_string);
                                                $bill_link = $is_direct
                                                    ? "direct_bill_details.php?id={$row['bill_entry_id']}{$back_suffix}"
                                                    : "wo_bill_details.php?id={$row['bill_entry_id']}{$back_suffix}";
                                                $bill_no_display = $is_direct ? ($row['direct_order_no'] ?: $row['bill_no']) : $row['bill_no'];

                                                $wo_link = $row['work_order_id']
                                                    ? "<a href='work_order_details.php?id={$row['work_order_id']}' class='text-decoration-none text-primary'>" . htmlspecialchars($row['work_order_no']) . "</a>"
                                                    : "<span class='text-muted'>DIRECT</span>";

                                                $bill_through_badge = $is_direct ? 'DIRECT' : 'WORK ORDER';

                                                echo "<tr>
                                                    <td>{$i}</td>
                                                    <td><a href='{$bill_link}' class='text-decoration-none text-primary' target='_blank'>" . htmlspecialchars($bill_no_display) . "</a></td>
                                                    <td>" . ($row['bill_date'] ? date('d/m/Y', strtotime($row['bill_date'])) : 'N/A') . "</td>
                                                    <td class='text-end'>" . number_format((float)$row['subtotal_value'], 2, '.', '') . "</td>
                                                    <td class='text-end'>" . number_format($tax_total, 2, '.', '') . "</td>
                                                    <td class='text-end'>" . number_format($bill_value, 2, '.', '') . "</td>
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
                                                <td class="text-end"><?php echo number_format($total_basic, 2, '.', ''); ?></td>
                                                <td class="text-end"><?php echo number_format($total_tax, 2, '.', ''); ?></td>
                                                <td class="text-end"><?php echo number_format($total_bill_value, 2, '.', ''); ?></td>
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

                $('#client_id').change(function() {
                    var client_id = $(this).val();
                    $.ajax({
                        url: 'get_sites.php',
                        type: 'POST',
                        data: { client_id: client_id },
                        dataType: 'json',
                        success: function(data) {
                            $('#site_id').html('<option value="">Select Site</option>');
                            $.each(data, function(index, site) {
                                $('#site_id').append('<option value="' + site.site_id + '">' + site.site_name + '</option>');
                            });
                            $('#work_order_id').html('<option value="">Select Work Order</option><option value="direct">Direct (no work order)</option>');
                        }
                    });
                });

                $('#site_id').change(function() {
                    var site_id = $(this).val();
                    var client_id = $('#client_id').val();
                    $('#work_order_id').html('<option value="">Select Work Order</option><option value="direct">Direct (no work order)</option>');
                    if (!site_id) return;
                    $.ajax({
                        url: 'get_work_orders.php',
                        type: 'POST',
                        data: { site_id: site_id, client_id: client_id },
                        dataType: 'json',
                        success: function(data) {
                            $.each(data, function(index, work_order) {
                                $('#work_order_id').append('<option value="' + work_order.work_order_id + '">' + work_order.work_order_no + '</option>');
                            });
                        }
                    });
                });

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
