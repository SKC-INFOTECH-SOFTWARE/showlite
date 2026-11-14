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
require_once "./config/date_range.php"; [$from_date, $to_date] = report_date_range($from_date, $to_date);  // valid dates only, reversed range swapped
// 'direct' means "no work order" (challans not tied to any work order); a numeric
// value is a real work_order_id; empty means no filter applied.
$work_order_id = isset($_GET['work_order_id']) ? trim($_GET['work_order_id']) : '';
$client_id = isset($_GET['client_id']) ? (int)$_GET['client_id'] : '';
$site_id = isset($_GET['site_id']) ? (int)$_GET['site_id'] : '';
$challan_related_to = isset($_GET['challan_related_to']) ? htmlspecialchars(trim($_GET['challan_related_to'])) : '';
$challan_for_id = isset($_GET['challan_for_id']) ? (int)$_GET['challan_for_id'] : '';

// Sortable columns: Challan Date and W.O. Date, toggled independently via the arrow
// icons in the table header. Only one column drives the ORDER BY at a time; selecting
// a column resets to DESC first, then flips on each subsequent click.
$sort_col = (isset($_GET['sort']) && $_GET['sort'] === 'work_order_date') ? 'work_order_date' : 'challan_date';
$sort_dir = (isset($_GET['sort_dir']) && strtolower($_GET['sort_dir']) === 'asc') ? 'ASC' : 'DESC';

function sort_link($column, $current_sort_col, $current_sort_dir) {
    $next_dir = ($current_sort_col === $column && $current_sort_dir === 'ASC') ? 'desc' : (($current_sort_col === $column) ? 'asc' : 'desc');
    $params = $_GET;
    $params['sort'] = $column;
    $params['sort_dir'] = $next_dir;
    return 'challan_report.php?' . http_build_query($params);
}

// The report's own query string, carried along on every challan-no link (as `back=`)
// so a details page's "Back to Report" can restore these exact filters instead of
// dropping you back onto a blank, unfiltered report. Matches the same convention
// already used on work_order_report.php.
$report_query_string = $_SERVER['QUERY_STRING'] ?? '';

/**
 * Maps a challan row to its type-specific details page, carrying the report's own
 * filter state along via `back=` so "Back to Report" restores it. Kept as one helper
 * so new challan types only need one line added here.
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

$result = null;
if ($_SERVER['REQUEST_METHOD'] === 'GET' && !empty($_GET)) {
    $sql = "SELECT
                c.challan_id,
                c.challan_date,
                c.challan_no,
                c.work_order_id,
                w.work_order_date,
                COALESCE(w.work_order_no, 'Direct') AS work_order_no,
                c.manual_wo_reference,
                cm.name AS client_name,
                sm.site_name,
                cfm.challan_related_to,
                cfm.short_form,
                CASE WHEN cfm.short_form = 'SC' THEN NULL ELSE w.work_order_date END AS sort_wo_date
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
    } elseif ($work_order_id !== '' && ctype_digit($work_order_id)) {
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

    if ($sort_col === 'work_order_date') {
        $sql .= " ORDER BY sort_wo_date $sort_dir, c.challan_date $sort_dir";
    } else {
        $sql .= " ORDER BY c.challan_date $sort_dir, c.challan_no $sort_dir";
    }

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
    <title>Challan Report</title>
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
                                                            <input type="date" autocomplete="off" class="form-control" name="from_date" value="<?php echo $from_date; ?>">
                                                            <span>-</span>
                                                            <input type="date" autocomplete="off" class="form-control" name="to_date" value="<?php echo $to_date; ?>">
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
                                                    <td class="label-cell">Challan Related To</td>
                                                    <td class="input-cell">
                                                        <select class="form-select" name="challan_related_to" id="challan_related_to">
                                                            <option value="">Select Type</option>
                                                            <?php
                                                            $types_list = ['MATERIALS', 'GLASS', 'SITE WORK', 'OTHERS'];
                                                            foreach ($types_list as $type) {
                                                                $selected = $challan_related_to == $type ? 'selected' : '';
                                                                echo "<option value='$type' $selected>$type</option>";
                                                            }
                                                            ?>
                                                        </select>
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td class="label-cell">Work Order</td>
                                                    <td class="input-cell">
                                                        <select class="form-select" name="work_order_id" id="work_order_id">
                                                            <option value="">Select Work Order</option>
                                                            <option value="direct" <?php echo $work_order_id === 'direct' ? 'selected' : ''; ?>>Direct (no work order)</option>
                                                            <?php
                                                            // Pre-populated server-side using whatever client/site is currently
                                                            // selected, same pattern as Site above; refreshed via AJAX on change.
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
                                                    <td class="label-cell">Challan For</td>
                                                    <td class="input-cell">
                                                        <select class="form-select" name="challan_for_id" id="challan_for_id">
                                                            <option value="">Select Challan For</option>
                                                            <?php
                                                            $challan_for_stmt = $conn->prepare("SELECT challan_for_id, challan_for FROM challan_for_master WHERE challan_related_to = ? OR ? = ''");
                                                            $challan_for_stmt->bind_param("ss", $challan_related_to, $challan_related_to);
                                                            $challan_for_stmt->execute();
                                                            $challan_for_result = $challan_for_stmt->get_result();
                                                            while ($row = $challan_for_result->fetch_assoc()) {
                                                                $selected = $challan_for_id == $row['challan_for_id'] ? 'selected' : '';
                                                                echo "<option value='{$row['challan_for_id']}' $selected>" . htmlspecialchars($row['challan_for']) . "</option>";
                                                            }
                                                            $challan_for_stmt->close();
                                                            ?>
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
                                                    <a href="<?php echo htmlspecialchars(sort_link('challan_date', $sort_col, $sort_dir)); ?>" class="text-decoration-none text-white" title="Sort by Challan Date">
                                                        Challan Date
                                                        <i class="fa-solid <?php echo ($sort_col === 'challan_date' && $sort_dir === 'ASC') ? 'fa-arrow-up' : 'fa-arrow-down'; ?>"></i>
                                                    </a>
                                                </th>
                                                <th>Challan No</th>
                                                <th>Related To</th>
                                                <th>Challan For</th>
                                                <th>
                                                    <a href="<?php echo htmlspecialchars(sort_link('work_order_date', $sort_col, $sort_dir)); ?>" class="text-decoration-none text-white" title="Sort by W.O. Date">
                                                        W.O. Date
                                                        <i class="fa-solid <?php echo ($sort_col === 'work_order_date' && $sort_dir === 'ASC') ? 'fa-arrow-up' : 'fa-arrow-down'; ?>"></i>
                                                    </a>
                                                </th>
                                                <th>W.O. No</th>
                                                <th class="text-start">Client Name</th>
                                                <th class="text-start">Site Name</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php
                                            $i = 0;
                                            while ($row = $result->fetch_assoc()) {
                                                $i++;
                                                $details_url = challan_details_url($row['challan_related_to'], $row['short_form'], $row['challan_id'], $report_query_string);

                                                $is_scrap = $row['short_form'] === 'SC';

                                                if ($is_scrap) {
                                                    // Scrap challans no longer link to a real work order - W.O. No shows the
                                                    // freeform manual reference instead, and W.O. Date is not applicable.
                                                    $wo_date_display = 'N/A';
                                                    $wo_link = htmlspecialchars($row['manual_wo_reference'] ?: 'N/A');
                                                } else {
                                                    $wo_date_display = $row['work_order_date'] ? date('d/m/Y', strtotime($row['work_order_date'])) : 'N/A';
                                                    $wo_link = $row['work_order_id']
                                                        ? "<a href='work_order_details.php?id={$row['work_order_id']}' class='text-decoration-none text-primary'>" . htmlspecialchars($row['work_order_no']) . "</a>"
                                                        : htmlspecialchars($row['work_order_no']);
                                                }

                                                echo "<tr>
                                                    <td>{$i}</td>
                                                    <td>" . date('d/m/Y', strtotime($row['challan_date'])) . "</td>
                                                    <td><a href='{$details_url}' class='text-decoration-none text-primary'>" . htmlspecialchars($row['challan_no']) . "</a></td>
                                                    <td>" . htmlspecialchars($row['challan_related_to']) . "</td>
                                                    <td>" . htmlspecialchars($row['short_form']) . "</td>
                                                    <td>{$wo_date_display}</td>
                                                    <td>{$wo_link}</td>
                                                    <td class='text-start'>" . htmlspecialchars($row['client_name']) . "</td>
                                                    <td class='text-start'>" . htmlspecialchars($row['site_name']) . "</td>
                                                </tr>";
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

                $('#challan_related_to').change(function() {
                    var challan_related_to = $(this).val();
                    $.ajax({
                        url: 'get_challan_for.php',
                        type: 'POST',
                        data: { challan_related_to: challan_related_to },
                        dataType: 'json',
                        success: function(data) {
                            $('#challan_for_id').html('<option value="">Select Challan For</option>');
                            $.each(data, function(index, challan_for) {
                                $('#challan_for_id').append('<option value="' + challan_for.challan_for_id + '">' + challan_for.challan_for + '</option>');
                            });
                        }
                    });
                });

                $('#printReportBtn').on('click', function() {
                    window.open('challan_report_print.php' + window.location.search, '_blank');
                });

                $('#exportExcelBtn').on('click', function() {
                    window.open('challan_report_excel.php' + window.location.search, '_blank');
                });
            });
        </script>
    </div>
</body>
</html>