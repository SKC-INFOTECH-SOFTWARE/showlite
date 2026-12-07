<?php
include "./config/db.php";
include "./config/session.php";
require_once "./config/format_helpers.php";   // inr_format(): Indian comma grouping for the W.O. Amount
include "./config/work_order_report_filters.php";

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
require_once "./config/date_range.php"; [$from_date, $to_date] = report_date_range($from_date, $to_date);  // valid dates only, reversed range swapped
$work_order_no = isset($_GET['work_order_no']) ? trim((string)$_GET['work_order_no']) : '';
$client_id = isset($_GET['client_id']) ? (int)$_GET['client_id'] : '';
$site_id = isset($_GET['site_id']) ? (int)$_GET['site_id'] : '';

// Dropdown options for the Client -> Site -> Work Order No chain (an open choice keeps the lists below it open).
$filter_opts = wo_report_options($conn, (int)$client_id, (int)$site_id, $work_order_no);

// The report's own query string, carried along on the W.O. No link so that
// work_order_details.php can build a "back to report" link that restores
// these exact filters instead of losing them.
$report_query_string = $_SERVER['QUERY_STRING'] ?? '';

// W.O. Date column sorting (toggled via the arrow in the table header)
$date_order = (isset($_GET['date_order']) && strtolower($_GET['date_order']) === 'asc') ? 'ASC' : 'DESC';
$next_date_order = ($date_order === 'ASC') ? 'desc' : 'asc';
$date_sort_params = $_GET;
$date_sort_params['date_order'] = $next_date_order;
$date_sort_link = 'work_order_report.php?' . http_build_query($date_sort_params);

$result = null;
$total_amount = 0;
$total_qty = 0;
$total_area_sft = 0;

if ($_SERVER['REQUEST_METHOD'] === 'GET' && !empty($_GET)) {
    $sql = "SELECT 
                wo.work_order_id, 
                wo.work_order_no, 
                wo.work_order_date, 
                wo.total_qty,
                wo.grand_total_amount, 
                wo.total_area_sft,
                wo.w_o_copy_file,
                cm.name AS client_name, 
                sm.site_name 
            FROM 
                work_orders wo
                JOIN client_master cm ON wo.client_id = cm.client_id
                JOIN site_master sm ON wo.site_id = sm.site_id
            WHERE 1=1";

    $params = [];
    $types = '';

    if ($from_date) {
        $sql .= " AND wo.work_order_date >= ?";
        $params[] = $from_date;
        $types .= 's';
    }

    if ($to_date) {
        $sql .= " AND wo.work_order_date <= ?";
        $params[] = $to_date;
        $types .= 's';
    }

    if ($work_order_no) {
        $sql .= " AND wo.work_order_no = ?";
        $params[] = $work_order_no;
        $types .= 's';
    }

    if ($client_id) {
        $sql .= " AND wo.client_id = ?";
        $params[] = $client_id;
        $types .= 'i';
    }

    if ($site_id) {
        $sql .= " AND wo.site_id = ?";
        $params[] = $site_id;
        $types .= 'i';
    }

    // W.O.s of the same date: by entry order, so Print / Excel list them the same way
    $sql .= " ORDER BY wo.work_order_date " . $date_order . ", wo.work_order_id " . $date_order;

    $stmt = $conn->prepare($sql);

    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }

    $stmt->execute();
    $result = $stmt->get_result();
}
?>

<!doctype html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>Work Order Report</title>
    <?php include "./plugins/header_links.php"; ?>
    <style>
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
            font-size: 17px;
            white-space: nowrap;
        }
        .filter-table .input-cell {
            width: 49%;
        }
        .filter-table .empty-cell {
            background-color: #fafafa;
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
        #reportTable thead th {
            font-size: 15px;
        }
        #reportTable tfoot tr {
            background-color: #e9ecef;
            font-weight: bold;
        }
        #reportTable tfoot td {
            border-top: 2px solid #343a40;
            font-weight: 700 !important;
            font-size: 15px !important;
            text-transform: uppercase;
        }
        /* Column alignment for report table body cells */
        #reportTable tbody td:nth-child(1) { text-align: center !important; } /* # */
        #reportTable tbody td:nth-child(2) { text-align: center !important; } /* W.O. Date */
        #reportTable tbody td:nth-child(3) { text-align: left   !important; } /* W.O. No */
        #reportTable tbody td:nth-child(4) { text-align: center !important; } /* W.O. Qty */
        #reportTable tbody td:nth-child(5) { text-align: right  !important; } /* W.O. Amount */
        #reportTable tbody td:nth-child(6) { text-align: right  !important; } /* Area (sqft) */
        #reportTable tbody td:nth-child(7) { text-align: left   !important; } /* Client Name */
        #reportTable tbody td:nth-child(8) { text-align: left   !important; } /* Site Name */
        #reportTable tbody td:nth-child(9) { text-align: center !important; } /* W.O. File */
    </style>
</head>
<body class="layout-fixed sidebar-expand-lg sidebar-mini bg-body-tertiary">
    <div class="app-wrapper">
        <?php include "./includes/sidebar.php"; ?>
        <?php include "./includes/navbar.php"; ?>
        <main class="app-main">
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
                                                            <?php
                                                            $client_stmt = $conn->prepare("SELECT client_id, name FROM client_master ORDER BY name");
                                                            $client_stmt->execute();
                                                            $client_result = $client_stmt->get_result();
                                                            while ($row = $client_result->fetch_assoc()) {
                                                                $selected = (int)$filter_opts['resolved']['client_id'] === (int)$row['client_id'] ? 'selected' : '';
                                                                echo "<option value='{$row['client_id']}' $selected>" . htmlspecialchars($row['name']) . "</option>";
                                                            }
                                                            $client_stmt->close();
                                                            ?>
                                                        </select>
                                                    </td>
                                                    <td class="label-cell">Date/Period</td>
                                                    <td class="input-cell">
                                                        <div class="date-range-cell">
                                                            <input type="date" autocomplete="off" class="form-control" name="from_date" value="<?php echo htmlspecialchars($from_date); ?>">
                                                            <span>-</span>
                                                            <input type="date" autocomplete="off" class="form-control" name="to_date" value="<?php echo htmlspecialchars($to_date); ?>">
                                                        </div>
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td class="label-cell">Site</td>
                                                    <td class="input-cell">
                                                        <select class="form-select" name="site_id" id="site_id">
                                                            <option value="">All Sites</option>
                                                            <?php foreach ($filter_opts['sites'] as $site_opt): ?>
                                                                <option value="<?php echo (int)$site_opt['site_id']; ?>" <?php echo ((int)$filter_opts['resolved']['site_id'] === $site_opt['site_id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($site_opt['site_name']); ?></option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </td>
                                                    <td colspan="2" rowspan="2" class="empty-cell"></td>
                                                </tr>
                                                <tr>
                                                    <td class="label-cell">Work Order No</td>
                                                    <td class="input-cell">
                                                        <select class="form-select" name="work_order_no" id="work_order_no">
                                                            <option value="">All Work Orders</option>
                                                            <?php foreach ($filter_opts['work_orders'] as $wo_opt): ?>
                                                                <option value="<?php echo htmlspecialchars($wo_opt); ?>" <?php echo ($filter_opts['resolved']['work_order_no'] === $wo_opt) ? 'selected' : ''; ?>><?php echo htmlspecialchars($wo_opt); ?></option>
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
                                            <tr style="background-color: #cccccc !important; color: black !important;" class="text-center text-uppercase">
                                                <th style="background-color: #cccccc !important; color: black !important;">#</th>
                                                <th style="background-color: #cccccc !important; color: black !important;">
                                                    <a href="<?php echo htmlspecialchars($date_sort_link); ?>" style="color: black; text-decoration: none;" title="Sort by W.O. Date">
                                                        W.O. Date
                                                        <i class="fa-solid <?php echo $date_order === 'ASC' ? 'fa-arrow-up' : 'fa-arrow-down'; ?>"></i>
                                                    </a>
                                                </th>
                                                <th style="background-color: #cccccc !important; color: black !important;" class="text-start">W.O. No</th>
                                                <th style="background-color: #cccccc !important; color: black !important;">W.O. Qty (Nos.)</th>
                                                <th style="background-color: #cccccc !important; color: black !important;" class="text-end">W.O. Amount (Rs.)</th>
                                                <th style="background-color: #cccccc !important; color: black !important;" class="text-end">Area (sqft)</th>
                                                <th style="background-color: #cccccc !important; color: black !important;" class="text-start">Client Name</th>
                                                <th style="background-color: #cccccc !important; color: black !important;" class="text-start">Site Name</th>
                                                <th style="background-color: #cccccc !important; color: black !important;">W.O. File</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php
                                            $i = 0;
                                            while ($row = $result->fetch_assoc()) {
                                                $total_amount += (float)$row['grand_total_amount'];
                                                $total_qty += (float)$row['total_qty'];
                                                $total_area_sft += (float)$row['total_area_sft'];

                                                if (!empty($row['w_o_copy_file'])) {
                                                    $file_url = "Uploads/bill_files/" . rawurlencode($row['w_o_copy_file']);
                                                    $file_link = "<a href='{$file_url}' target='_blank' rel='noopener' class='btn btn-outline-primary btn-sm'><i class='fa-solid fa-file-lines'></i> View</a>";
                                                } else {
                                                    $file_link = "<span class='text-muted'>—</span>";
                                                }
                                                $i++;
                                                // Carry the report's own filters along so work_order_details.php
                                                // can build a "back to report" link without losing them.
                                                $details_url = "work_order_details.php?id={$row['work_order_id']}&back=" . urlencode($report_query_string) . "&report=true";
                                                echo "<tr>
                                                    <td>{$i}</td>
                                                    <td>" . date('d/m/Y', strtotime($row['work_order_date'])) . "</td>
                                                    <td><a href='{$details_url}'>" . htmlspecialchars($row['work_order_no']) . "</a></td>
                                                    <td>" . number_format($row['total_qty'], 2) . "</td>
                                                    <td>" . inr_format($row['grand_total_amount'], 2) . "</td>
                                                    <td>" . number_format($row['total_area_sft'], 3) . "</td>
                                                    <td>" . htmlspecialchars($row['client_name']) . "</td>
                                                    <td>" . htmlspecialchars($row['site_name']) . "</td>
                                                    <td>{$file_link}</td>
                                                </tr>";
                                            }
                                            $stmt->close();
                                            ?>
                                        </tbody>
                                        <tfoot>
                                            <tr>
                                                <td colspan="3" class="text-end">Total</td>
                                                <td class="text-center"><?php echo number_format($total_qty, 2); ?></td>
                                                <td class="text-end"><?php echo inr_format($total_amount, 2); ?></td>
                                                <td class="text-end"><?php echo number_format($total_area_sft, 3); ?></td>
                                                <td colspan="3"></td>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </main>
            <?php include "./includes/footer.php"; ?>
            <?php include "./plugins/footer_links.php"; ?>
            <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
            <script>
                $(document).ready(function() {
                    setTimeout(function() {
                        $('.alert').alert('close');
                    }, 5000);

                    // Client -> Site -> Work Order No, linked both ways: each list is refreshed from what is chosen above it, and
                    // a chosen Site / Work Order fills in the Client / Site it belongs to. Choosing "All" keeps the lists open.
                    function loadFilterOptions(keepSite, keepWo) {
                        $.ajax({
                            url: 'get_work_order_report_filters.php',
                            type: 'GET',
                            data: {
                                client_id: $('#client_id').val(),
                                site_id: keepSite ? $('#site_id').val() : '',
                                work_order_no: keepWo ? $('#work_order_no').val() : ''
                            },
                            dataType: 'json',
                            success: function(data) {
                                $('#client_id').val(data.resolved.client_id ? String(data.resolved.client_id) : '');
                                var $site = $('#site_id').empty().append($('<option>').val('').text('All Sites'));
                                $.each(data.sites, function(i, s) {
                                    $site.append($('<option>').val(s.site_id).text(s.site_name));
                                });
                                $site.val(data.resolved.site_id ? String(data.resolved.site_id) : '');

                                var $wo = $('#work_order_no').empty().append($('<option>').val('').text('All Work Orders'));
                                $.each(data.work_orders, function(i, no) {
                                    $wo.append($('<option>').val(no).text(no));
                                });
                                $wo.val(data.resolved.work_order_no);
                            }
                        });
                    }

                    $('#client_id').on('change', function() { loadFilterOptions(false, false); }); // new client: site + W.O. start open
                    $('#site_id').on('change', function() { loadFilterOptions(true, false); });    // new site: fills its client, W.O. starts open
                    $('#work_order_no').on('change', function() { loadFilterOptions(true, true); }); // a W.O. fills its client + site

                    $('#printReportBtn').on('click', function() {
                        window.open('work_order_report_print.php' + window.location.search, '_blank');
                    });
                    $('#exportExcelBtn').on('click', function() {
                        window.open('work_order_report_excel.php' + window.location.search, '_blank');
                    });
                });
            </script>
        </div>
    </body>
</html>