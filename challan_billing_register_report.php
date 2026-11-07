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

// Filter variables
$from_date = isset($_GET['from_date']) ? $_GET['from_date'] : date('Y-m-01');
$to_date = isset($_GET['to_date']) ? $_GET['to_date'] : date('Y-m-d');
$client_id = isset($_GET['client_id']) ? (int)$_GET['client_id'] : '';
$site_id = isset($_GET['site_id']) ? (int)$_GET['site_id'] : '';
$work_order_no = isset($_GET['work_order_no']) ? htmlspecialchars(trim($_GET['work_order_no'])) : '';
$challan_for_id = isset($_GET['challan_for_id']) ? (int)$_GET['challan_for_id'] : '';
$challan_no = isset($_GET['challan_no']) ? htmlspecialchars(trim($_GET['challan_no'])) : '';
$bill_no = isset($_GET['bill_no']) ? htmlspecialchars(trim($_GET['bill_no'])) : '';
$status_filter = isset($_GET['status']) && in_array($_GET['status'], ['done', 'pending'], true) ? $_GET['status'] : 'all';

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
if ($_SERVER['REQUEST_METHOD'] === 'GET' && !empty($_GET)) {
    $sql = "SELECT
                c.challan_id,
                c.challan_no,
                c.challan_date,
                cfm.challan_related_to,
                cfm.short_form,
                CASE
                    WHEN cfm.challan_related_to = 'OTHERS' AND cfm.short_form = 'SC' THEN 'OTHERS/SCRAP'
                    ELSE cfm.challan_related_to
                END AS type,
                be.bill_through,
                be.bill_entry_id,
                be.bill_no,
                be.direct_order_no,
                be.bill_date,
                COALESCE(w.work_order_no, 'Direct') AS work_order_no,
                cm.name AS client_name,
                sm.site_name,
                w.work_order_id,
                bedc.challan_no AS direct_challan_no
            FROM
                challans c
                LEFT JOIN client_master cm ON c.client_id = cm.client_id
                LEFT JOIN site_master sm ON c.site_id = sm.site_id
                LEFT JOIN work_orders w ON c.work_order_id = w.work_order_id
                LEFT JOIN challan_for_master cfm ON c.challan_for_id = cfm.challan_for_id
                LEFT JOIN bill_summary_challan bsc ON c.challan_id = bsc.challan_id
                LEFT JOIN bill_summary bswoc ON bswoc.bill_summary_id = bsc.bill_summary_id
                LEFT JOIN bill_entry_direct_challan bedc ON c.challan_no = bedc.challan_no
                LEFT JOIN bill_entries be ON (bswoc.bill_entry_id = be.bill_entry_id OR bedc.bill_entry_id = be.bill_entry_id)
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
    if ($work_order_no === 'direct') {
        $sql .= " AND c.work_order_id IS NULL";
    } elseif ($work_order_no) {
        $sql .= " AND w.work_order_no = ?";
        $params[] = $work_order_no;
        $types .= 's';
    }
    if ($challan_for_id) {
        $sql .= " AND c.challan_for_id = ?";
        $params[] = $challan_for_id;
        $types .= 'i';
    }
    if ($challan_no) {
        $sql .= " AND c.challan_no = ?";
        $params[] = $challan_no;
        $types .= 's';
    }
    if ($bill_no) {
        $sql .= " AND (be.bill_no = ? OR be.direct_order_no = ?)";
        $params[] = $bill_no;
        $params[] = $bill_no;
        $types .= 'ss';
    }
    if ($status_filter === 'done') {
        $sql .= " AND (be.bill_no IS NOT NULL OR be.direct_order_no IS NOT NULL)";
    } elseif ($status_filter === 'pending') {
        $sql .= " AND be.bill_no IS NULL AND be.direct_order_no IS NULL AND bedc.challan_no IS NULL";
    }

    $sql .= " ORDER BY c.challan_date {$sort_dir}, c.challan_no {$sort_dir}";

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

// Distinct challan numbers for the Challan No dropdown.
$challan_no_stmt = $conn->prepare("SELECT DISTINCT challan_no FROM challans WHERE challan_no IS NOT NULL ORDER BY challan_no");
$challan_no_stmt->execute();
$challan_no_options = array_column($challan_no_stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'challan_no');
$challan_no_stmt->close();

// Distinct work order numbers for the Work Order No dropdown.
$work_order_no_stmt = $conn->prepare("SELECT DISTINCT work_order_no FROM work_orders WHERE work_order_no IS NOT NULL ORDER BY work_order_no");
$work_order_no_stmt->execute();
$work_order_no_options = array_column($work_order_no_stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'work_order_no');
$work_order_no_stmt->close();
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
        .btn-print { padding: 3px 7px; font-size: 12px; }
        .modal-body {
            display: flex;
            flex-direction: column;
            gap: 10px;
            align-items: center;
        }
        .modal-body .btn { width: 200px; }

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
                                                    <td class="label-cell">Challan For</td>
                                                    <td class="input-cell">
                                                        <select class="form-select" name="challan_for_id">
                                                            <option value="">Select Challan For</option>
                                                            <?php
                                                            $challan_for_stmt = $conn->prepare("SELECT challan_for_id, short_form FROM challan_for_master");
                                                            $challan_for_stmt->execute();
                                                            $challan_for_result = $challan_for_stmt->get_result();
                                                            while ($row = $challan_for_result->fetch_assoc()) {
                                                                $selected = $challan_for_id == $row['challan_for_id'] ? 'selected' : '';
                                                                echo "<option value='{$row['challan_for_id']}' $selected>" . htmlspecialchars($row['short_form']) . "</option>";
                                                            }
                                                            $challan_for_stmt->close();
                                                            ?>
                                                        </select>
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td class="label-cell">Work Order No</td>
                                                    <td class="input-cell">
                                                        <select class="form-select" name="work_order_no">
                                                            <option value="">All</option>
                                                            <option value="direct" <?php echo $work_order_no === 'direct' ? 'selected' : ''; ?>>Direct (no work order)</option>
                                                            <?php foreach ($work_order_no_options as $option): ?>
                                                                <option value="<?php echo htmlspecialchars($option); ?>" <?php echo $work_order_no === $option ? 'selected' : ''; ?>><?php echo htmlspecialchars($option); ?></option>
                                                            <?php endforeach; ?>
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
                                                <tr>
                                                    <td class="label-cell">Challan No</td>
                                                    <td class="input-cell">
                                                        <select class="form-select" name="challan_no">
                                                            <option value="">All</option>
                                                            <?php foreach ($challan_no_options as $option): ?>
                                                                <option value="<?php echo htmlspecialchars($option); ?>" <?php echo $challan_no === $option ? 'selected' : ''; ?>><?php echo htmlspecialchars($option); ?></option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </td>
                                                    <td class="label-cell">Status</td>
                                                    <td class="input-cell">
                                                        <select class="form-select" name="status">
                                                            <option value="all" <?php echo $status_filter === 'all' ? 'selected' : ''; ?>>All</option>
                                                            <option value="done" <?php echo $status_filter === 'done' ? 'selected' : ''; ?>>Done</option>
                                                            <option value="pending" <?php echo $status_filter === 'pending' ? 'selected' : ''; ?>>Pending</option>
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
                                                <th>Challan No</th>
                                                <th>Challan Type</th>
                                                <th>Bill Through</th>
                                                <th>Bill No</th>
                                                <th>Bill Date</th>
                                                <th>WO No</th>
                                                <th class="text-start">Client</th>
                                                <th class="text-start">Site</th>
                                                <th>Action</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php
                                            $i = 0;
                                            while ($row = $result->fetch_assoc()) {
                                                $i++;
                                                $has_bill = !empty($row['bill_no']) || !empty($row['direct_order_no']);
                                                $is_pending = !$has_bill;
                                                $is_direct = $row['bill_through'] === 'DIRECT';

                                                $row_class = $is_pending ? " class='pending-row'" : "";

                                                $challan_link = challan_details_url($row['challan_related_to'], $row['short_form'], $row['challan_id'], $report_query_string);

                                                $back_suffix = "&from=challan_register&back=" . urlencode($report_query_string);
                                                if ($is_direct && $row['direct_challan_no'] && $has_bill) {
                                                    $bill_link = "direct_bill_details.php?id={$row['bill_entry_id']}{$back_suffix}";
                                                    $bill_no_display = htmlspecialchars($row['direct_order_no']);
                                                } elseif ($has_bill) {
                                                    $bill_link = "wo_bill_details.php?id={$row['bill_entry_id']}{$back_suffix}";
                                                    $bill_no_display = htmlspecialchars($row['bill_no']);
                                                } else {
                                                    $bill_link = '';
                                                    $bill_no_display = 'Pending';
                                                }

                                                $bill_through_badge = $row['bill_through']
                                                    ? ($is_direct ? 'DIRECT' : 'WORK ORDER')
                                                    : 'N/A';

                                                $wo_link = $row['work_order_id']
                                                    ? "<a href='work_order_details.php?id={$row['work_order_id']}' class='text-decoration-none text-primary' target='_blank'>" . htmlspecialchars($row['work_order_no']) . "</a>"
                                                    : "<span class='text-muted'>DIRECT</span>";
                                            ?>
                                                <tr<?php echo $row_class; ?>>
                                                    <td><?php echo $i; ?></td>
                                                    <td><?php echo date('d/m/Y', strtotime($row['challan_date'])); ?></td>
                                                    <td>
                                                        <a href="<?php echo htmlspecialchars($challan_link); ?>" class="text-decoration-none text-primary" target="_blank">
                                                            <?php echo htmlspecialchars($row['challan_no']); ?>
                                                        </a>
                                                    </td>
                                                    <td><?php echo htmlspecialchars($row['type']); ?></td>
                                                    <td><?php echo $bill_through_badge; ?></td>
                                                    <td>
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
                                                    <td>
                                                        <?php if ($has_bill): ?>
                                                            <?php if ($is_direct): ?>
                                                                <a href="direct_bill_print.php?bill_entry_id=<?php echo $row['bill_entry_id']; ?>&challan_id=<?php echo $row['challan_id']; ?>" class="btn btn-outline-danger btn-print" target="_blank">
                                                                    <i class="fa-solid fa-print"></i>
                                                                </a>
                                                            <?php else: ?>
                                                                <button class="btn btn-outline-danger btn-print"
                                                                        data-bs-toggle="modal"
                                                                        data-bs-target="#printModal"
                                                                        data-bill-entry-id="<?php echo $row['bill_entry_id']; ?>"
                                                                        data-challan-id="<?php echo $row['challan_id']; ?>">
                                                                    <i class="fa-solid fa-print"></i>
                                                                </button>
                                                            <?php endif; ?>
                                                        <?php endif; ?>
                                                    </td>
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
                                            $stmt->close();
                                            ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Print Modal -->
            <div class="modal fade" id="printModal" tabindex="-1" aria-labelledby="printModalLabel" aria-hidden="true">
                <div class="modal-dialog modal-sm">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title" id="printModalLabel">Print Options</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <a id="printBillLink" class="btn btn-primary" target="_blank">Print Bill</a>
                            <a id="printSummaryLink" class="btn btn-success" target="_blank">Print Summary Sheet</a>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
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

                // Dynamic site dropdown based on client selection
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
                                $('#site_id').append(`<option value="${site.site_id}">${site.site_name}</option>`);
                            });
                        },
                        error: function(xhr, status, error) {
                            console.error('Failed to load sites:', error);
                        }
                    });
                });

                // Populate print modal links
                $('.btn-print[data-bs-toggle="modal"]').click(function() {
                    const billEntryId = $(this).data('bill-entry-id');
                    const challanId = $(this).data('challan-id');
                    $('#printBillLink').attr('href', `tax_invoice_print.php?bill_entry_id=${billEntryId}`);
                    $('#printSummaryLink').attr('href', `summary_sheet_print.php?bill_entry_id=${billEntryId}&challan_id=${challanId}`);
                });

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
