<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

// Session messages
$alert_message = '';
$alert_type = '';

if (isset($_SESSION['alert_message'])) {
    $alert_message = htmlspecialchars($_SESSION['alert_message']);
    $alert_type = $_SESSION['alert_type'];
    unset($_SESSION['alert_message'], $_SESSION['alert_type']);
}

// Filter variables
$from_date = isset($_GET['from_date']) ? $_GET['from_date'] : '';
$to_date = isset($_GET['to_date']) ? $_GET['to_date'] : '';
require_once "./config/date_range.php"; [$from_date, $to_date] = report_date_range($from_date, $to_date);  // valid dates only, reversed range swapped
$client_id = isset($_GET['client_id']) ? (int)$_GET['client_id'] : '';
$site_id = isset($_GET['site_id']) ? (int)$_GET['site_id'] : '';
$work_order_no = isset($_GET['work_order_no']) ? htmlspecialchars(trim($_GET['work_order_no'])) : '';
$bill_no = isset($_GET['bill_no']) ? htmlspecialchars(trim($_GET['bill_no'])) : '';

// Query for summary of bill by value.
//
// Grain is one row per bill_summary_details row (one window line item within one
// bill's billing-term summary). bill_for_parcentage_value lives on the PARENT
// bill_summary_of_work_order_challan row (one value for the whole summary, which can
// cover many windows) - so it is allocated back down to each detail row in proportion
// to that row's own total_amount share of the summary (bsd.total_amount / summary's
// SUM(total_amount)), the same technique used when these rows are first created
// (add_summary_to_draft.php). Selecting bswoc.billing_terms_id directly (rather than
// summing into fixed Frame/Shutter/Glass/... buckets here) lets the columns be built
// dynamically in PHP from whatever billing terms actually appear in the result set,
// with ALUMINIUM's share folded into FRAMES and SHUTTERS below.
$result = null;
$billing_terms_columns = []; // billing_terms_id => ['label' => short_form, ...] in display_order
$rows = [];
if ($_SERVER['REQUEST_METHOD'] === 'GET' && !empty($_GET)) {
    $sql = "SELECT
                bsd.bill_summary_details_id,
                bsd.window_no,
                bsd.width,
                bsd.height,
                bsd.description,
                bsd.rate,
                bsd.total_qty AS qty,
                bsd.total_amount AS value,
                cm.name AS client_name,
                sm.site_name,
                w.work_order_no,
                be.bill_no,
                bswoc.billing_terms_id,
                btm.short_form AS billing_term_short_form,
                btm.display_order,
                bswoc.bill_for_percentage_value * (bsd.total_amount / NULLIF(summary_totals.sum_total_amount, 0)) AS term_value
            FROM
                bill_summary_details bsd
                JOIN bill_summary bswoc ON bsd.bill_summary_id = bswoc.bill_summary_id
                JOIN billing_terms_master btm ON bswoc.billing_terms_id = btm.billing_terms_id
                JOIN bill_entries be ON bswoc.bill_entry_id = be.bill_entry_id
                JOIN work_orders w ON be.work_order_id = w.work_order_id
                JOIN client_master cm ON be.client_id = cm.client_id
                JOIN site_master sm ON be.site_id = sm.site_id
                JOIN (
                    SELECT bill_summary_id, SUM(total_amount) AS sum_total_amount
                    FROM bill_summary_details
                    GROUP BY bill_summary_id
                ) summary_totals ON summary_totals.bill_summary_id = bsd.bill_summary_id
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

    if ($work_order_no) {
        $sql .= " AND w.work_order_no LIKE ?";
        $params[] = "%$work_order_no%";
        $types .= 's';
    }

    if ($bill_no) {
        $sql .= " AND be.bill_no LIKE ?";
        $params[] = "%$bill_no%";
        $types .= 's';
    }

    $sql .= " ORDER BY be.bill_date DESC, be.bill_no, bsd.bill_summary_details_id";

    $stmt = $conn->prepare($sql);

    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }

    $stmt->execute();
    $result = $stmt->get_result();

    // ALUMINIUM (short_form 'ALUMINIUM') covers FRAMES & SHUTTERS together and is not
    // given its own column - its value is added into BOTH the Frames and Shutters
    // columns, matching the convention used in summary_of_bill_done_value.php etc.
    $frames_id = null;
    $shutters_id = null;
    $term_meta = $conn->query("SELECT billing_terms_id, short_form, display_order FROM billing_terms_master ORDER BY display_order, billing_terms_id")->fetch_all(MYSQLI_ASSOC);
    foreach ($term_meta as $term) {
        $sf = strtoupper($term['short_form']);
        if ($sf === 'FRAMES') $frames_id = (int)$term['billing_terms_id'];
        if ($sf === 'SHUTTERS') $shutters_id = (int)$term['billing_terms_id'];
    }

    // Group raw rows by bill_summary_details_id (one output row per window line item),
    // collecting each billing term's allocated value onto that row, with ALUMINIUM
    // merged into Frames/Shutters as it's read.
    $rows_by_detail = [];
    while ($raw = $result->fetch_assoc()) {
        $detail_id = $raw['bill_summary_details_id'];
        if (!isset($rows_by_detail[$detail_id])) {
            $rows_by_detail[$detail_id] = [
                'window_no' => $raw['window_no'],
                'width' => $raw['width'],
                'height' => $raw['height'],
                'description' => $raw['description'],
                'rate' => $raw['rate'],
                'qty' => $raw['qty'],
                'value' => $raw['value'],
                'terms' => [],
            ];
        }

        $billing_terms_id = (int)$raw['billing_terms_id'];
        $term_value = (float)$raw['term_value'];
        $short_form = strtoupper($raw['billing_term_short_form']);

        if ($short_form === 'ALUMINIUM') {
            if ($frames_id !== null) {
                $rows_by_detail[$detail_id]['terms'][$frames_id] = ($rows_by_detail[$detail_id]['terms'][$frames_id] ?? 0) + $term_value;
            }
            if ($shutters_id !== null) {
                $rows_by_detail[$detail_id]['terms'][$shutters_id] = ($rows_by_detail[$detail_id]['terms'][$shutters_id] ?? 0) + $term_value;
            }
        } else {
            $rows_by_detail[$detail_id]['terms'][$billing_terms_id] = ($rows_by_detail[$detail_id]['terms'][$billing_terms_id] ?? 0) + $term_value;
            if (!isset($billing_terms_columns[$billing_terms_id])) {
                $billing_terms_columns[$billing_terms_id] = [
                    'label' => $raw['billing_term_short_form'],
                    'display_order' => (int)$raw['display_order'],
                ];
            }
        }
    }
    uasort($billing_terms_columns, function ($a, $b) {
        return $a['display_order'] <=> $b['display_order'];
    });
    $rows = array_values($rows_by_detail);
}
?>

<!doctype html>
<html lang="en">

<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>Summary of Bill by Value</title>
    <?php include "./plugins/header_links.php"; ?>
    <style>
        body {
            margin: 0;
            font-family: Arial, sans-serif;
        }

        .table-responsive {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th, td {
            border: 1px solid #000;
            padding: 8px;
            text-align: left;
            font-size: 12px;
        }

        th {
            background-color: rgb(0, 102, 255);
            color: white;
            text-align: center;
        }

        tbody tr:nth-child(even) {
            background-color: rgba(0, 0, 0, 0.1);
        }

        tbody tr:hover {
            background-color: rgba(0, 0, 0, 0.2);
        }

        .form-label {
            font-size: 12px;
            margin-bottom: 2px;
            font-weight: 600;
        }

        .form-control, .form-select {
            font-size: 14px;
            padding: 5px;
        }

        .card-body {
            padding: 10px;
        }

        .btn-primary {
            background-color: rgb(0, 123, 255);
            color: white;
            padding: 5px 10px;
            border: none;
            border-radius: 4px;
        }

        .btn-primary:hover {
            background-color: rgb(0, 86, 179);
        }

        .alert {
            position: relative;
            z-index: 1000;
        }

        tfoot td {
            background-color: rgb(35, 122, 252);
            color: white;
            font-weight: bold;
        }
    </style>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
</head>

<body class="layout-fixed sidebar-expand-lg sidebar-mini bg-body-tertiary">
    <div class="app-wrapper">
        <?php include "./includes/sidebar.php"; ?>
        <?php include "./includes/navbar.php"; ?>
        <main class="app-main pt-2">
            <div class="app-content">
                <div class="container-fluid">
                    <div class="row">
                        <div class="col-12">
                            <?php if ($alert_message): ?>
                                <div class="alert alert-<?php echo $alert_type; ?> alert-dismissible fade show" role="alert">
                                    <?php echo $alert_message; ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                                </div>
                            <?php endif; ?>
                            <div class="card">
                                <div class="card-body">
                                    <form method="GET" action="">
                                        <div class="row">
                                            <div class="col-md-2">
                                                <label class="form-label">From Date</label>
                                                <input type="date" class="form-control" name="from_date" value="<?php echo $from_date ? $from_date : (empty($_GET) ? date('Y-m-01') : ''); ?>">
                                            </div>
                                            <div class="col-md-2">
                                                <label class="form-label">To Date</label>
                                                <input type="date" class="form-control" name="to_date" value="<?php echo $to_date ? $to_date : (empty($_GET) ? date('Y-m-d') : ''); ?>">
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label">Client</label>
                                                <select class="form-select" name="client_id" id="client_id">
                                                    <option value="">Select Client</option>
                                                    <?php
                                                    $client_stmt = $conn->prepare("SELECT client_id, name FROM client_master");
                                                    $client_stmt->execute();
                                                    $client_result = $client_stmt->get_result();
                                                    while ($row = $client_result->fetch_assoc()) {
                                                        $selected = $client_id == $row['client_id'] ? 'selected' : '';
                                                        echo "<option value='{$row['client_id']}' $selected>" . htmlspecialchars_decode($row['name']) . "</option>";
                                                    }
                                                    $client_stmt->close();
                                                    ?>
                                                </select>
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label">Site</label>
                                                <select class="form-select" name="site_id" id="site_id">
                                                    <option value="">Select Site</option>
                                                    <?php
                                                    $site_stmt = $conn->prepare("SELECT site_id, site_name FROM site_master WHERE client_id = ? OR ? = ''");
                                                    $site_stmt->bind_param("ii", $client_id, $client_id);
                                                    $site_stmt->execute();
                                                    $site_result = $site_stmt->get_result();
                                                    while ($row = $site_result->fetch_assoc()) {
                                                        $selected = $site_id == $row['site_id'] ? 'selected' : '';
                                                        echo "<option value='{$row['site_id']}' $selected>" . htmlspecialchars_decode($row['site_name']) . "</option>";
                                                    }
                                                    $site_stmt->close();
                                                    ?>
                                                </select>
                                            </div>
                                            <div class="col-md-2">
                                                <label class="form-label">Work Order No</label>
                                                <input type="text" class="form-control" name="work_order_no" value="<?php echo $work_order_no; ?>">
                                            </div>
                                            <div class="col-md-2">
                                                <label class="form-label">Bill No</label>
                                                <input type="text" class="form-control" name="bill_no" value="<?php echo $bill_no; ?>">
                                            </div>
                                            <div class="col-md-2">
                                                <label class="form-label">&nbsp;</label>
                                                <div>
                                                    <button type="submit" class="btn btn-primary">Search</button>
                                                </div>
                                            </div>
                                        </div>
                                    </form>
                                    <?php if ($result): ?>
                                        <div class="table-responsive mt-3">
                                            <table class="table table-bordered table-striped">
                                                <thead>
                                                    <tr class="bg-primary text-white">
                                                        <th>No.</th>
                                                        <th>Window No</th>
                                                        <th>Width</th>
                                                        <th>X</th>
                                                        <th>Height</th>
                                                        <th>Description</th>
                                                        <th>Rate</th>
                                                        <th>Qty</th>
                                                        <th>Value</th>
                                                        <?php foreach ($billing_terms_columns as $col): ?>
                                                            <th><?php echo htmlspecialchars_decode($col['label']); ?></th>
                                                        <?php endforeach; ?>
                                                        <th>Total</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php
                                                    $row_number = 1;
                                                    $total_qty = 0;
                                                    $total_value = 0;
                                                    $column_totals = array_fill_keys(array_keys($billing_terms_columns), 0.0);
                                                    $total_total = 0;

                                                    foreach ($rows as $row) {
                                                        $row_total = array_sum($row['terms']);
                                                        $total_qty += $row['qty'];
                                                        $total_value += $row['value'];
                                                        foreach ($billing_terms_columns as $billing_terms_id => $col) {
                                                            $column_totals[$billing_terms_id] += $row['terms'][$billing_terms_id] ?? 0;
                                                        }
                                                        $total_total += $row_total;
                                                    ?>
                                                        <tr>
                                                            <td><?php echo $row_number; ?></td>
                                                            <td><?php echo htmlspecialchars_decode($row['window_no']); ?></td>
                                                            <td><?php echo (int)$row['width']; ?></td>
                                                            <td>X</td>
                                                            <td><?php echo (int)$row['height']; ?></td>
                                                            <td><?php echo htmlspecialchars_decode($row['description']); ?></td>
                                                            <td><?php echo number_format($row['rate'], 2); ?></td>
                                                            <td><?php echo number_format($row['qty'], 3); ?></td>
                                                            <td><?php echo number_format($row['value'], 2); ?></td>
                                                            <?php foreach ($billing_terms_columns as $billing_terms_id => $col): ?>
                                                                <td><?php echo number_format($row['terms'][$billing_terms_id] ?? 0, 2); ?></td>
                                                            <?php endforeach; ?>
                                                            <td><?php echo number_format($row_total, 2); ?></td>
                                                        </tr>
                                                    <?php
                                                        $row_number++;
                                                    }
                                                    ?>
                                                </tbody>
                                                <tfoot>
                                                    <tr>
                                                        <td colspan="7">Total</td>
                                                        <td><?php echo number_format($total_qty, 3); ?></td>
                                                        <td><?php echo number_format($total_value, 2); ?></td>
                                                        <?php foreach ($billing_terms_columns as $billing_terms_id => $col): ?>
                                                            <td><?php echo number_format($column_totals[$billing_terms_id], 2); ?></td>
                                                        <?php endforeach; ?>
                                                        <td><?php echo number_format($total_total, 2); ?></td>
                                                    </tr>
                                                </tfoot>
                                            </table>
                                        </div>
                                    <?php endif; ?>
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
                setTimeout(function() {
                    $('.alert').alert('close');
                }, 5000);

                $('#client_id').change(function() {
                    var client_id = $(this).val();
                    $.ajax({
                        url: 'get_sites.php',
                        type: 'POST',
                        data: {
                            client_id: client_id
                        },
                        dataType: 'json',
                        success: function(data) {
                            $('#site_id').html('<option value="">Select Site</option>');
                            $.each(data, function(index, site) {
                                $('#site_id').append('<option value="' + site.site_id + '">' + site.site_name + '</option>');
                            });
                        },
                        error: function(xhr, status, error) {
                            console.error('Error fetching sites:', error);
                        }
                    });
                });
            });
        </script>
    </div>
</body>
</html>