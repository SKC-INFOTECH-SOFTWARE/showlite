<?php
include "./config/db.php";
include "./config/session.php";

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
$quotation_no = isset($_GET['quotation_no']) ? htmlspecialchars(trim($_GET['quotation_no'])) : '';
$client_id = isset($_GET['client_id']) && $_GET['client_id'] !== '' ? (int)$_GET['client_id'] : '';
$site_id = isset($_GET['site_id']) && $_GET['site_id'] !== '' ? (int)$_GET['site_id'] : '';
$quotation_type = isset($_GET['quotation_type']) ? htmlspecialchars(trim($_GET['quotation_type'])) : '';
$search_by = isset($_GET['search_by']) ? htmlspecialchars(trim($_GET['search_by'])) : 'description';
$search_text = isset($_GET['search_text']) ? htmlspecialchars(trim($_GET['search_text'])) : '';

$report_query_string = $_SERVER['QUERY_STRING'] ?? '';

// Date column sorting (toggled via the arrow in the table header)
$date_order = (isset($_GET['date_order']) && strtolower($_GET['date_order']) === 'asc') ? 'ASC' : 'DESC';
$next_date_order = ($date_order === 'ASC') ? 'desc' : 'asc';
$date_sort_params = $_GET;
$date_sort_params['date_order'] = $next_date_order;
$date_sort_link = 'quotation_report.php?' . http_build_query($date_sort_params);

$result = null;
$stmt = null;
$total_amount = 0;
$total_quotations = 0;

// Only run the search once the filter form has actually been submitted
// (i.e. Search was clicked), not on a bare first visit to the page.
if ($_SERVER['REQUEST_METHOD'] === 'GET' && !empty($_GET)) {

$sql = "SELECT DISTINCT
            qm.quotation_id, 
            qm.quotation_no, 
            qm.quotation_date, 
            qm.grand_total_amount, 
            qm.quotation_type, 
            cm.client_name, 
            sm.site_name 
        FROM quotation_master qm
        JOIN quotation_client_master cm ON qm.client_id = cm.client_id
        JOIN quotation_site_master sm ON qm.site_id = sm.site_id
        LEFT JOIN quotation_details qd ON qm.quotation_id = qd.quotation_id
        WHERE 1=1";

$params = [];
$types = '';

if ($from_date) {
    $sql .= " AND qm.quotation_date >= ?";
    $params[] = $from_date;
    $types .= 's';
}

if ($to_date) {
    $sql .= " AND qm.quotation_date <= ?";
    $params[] = $to_date;
    $types .= 's';
}

if ($quotation_no) {
    $sql .= " AND qm.quotation_no LIKE ?";
    $params[] = "%$quotation_no%";
    $types .= 's';
}

if ($client_id !== '') {
    $sql .= " AND qm.client_id = ?";
    $params[] = $client_id;
    $types .= 'i';
}

if ($site_id !== '') {
    $sql .= " AND qm.site_id = ?";
    $params[] = $site_id;
    $types .= 'i';
}

if ($quotation_type) {
    $sql .= " AND qm.quotation_type = ?";
    $params[] = $quotation_type;
    $types .= 's';
}

if ($search_text) {
    if ($search_by === 'location') {
        $sql .= " AND qd.location LIKE ?";
    } elseif ($search_by === 'infill_material') {
        $sql .= " AND qd.in_fill_material LIKE ?";
    } else {
        $sql .= " AND qd.type LIKE ?";
    }
    $params[] = "%$search_text%";
    $types .= 's';
}

$sql .= " ORDER BY qm.quotation_date " . $date_order . ", qm.quotation_id " . $date_order;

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
    <title>Quotation Report</title>
    <?php include "./plugins/header_links.php"; ?>
    <style>
        .filter-table { width: 100%; border-collapse: collapse; border: 1px solid #dee2e6; }
        .filter-table td { padding: 4px 8px; vertical-align: middle; border: 1px solid #dee2e6; }
        .filter-table .label-cell { width: 1%; background-color: #f1f3f5; font-weight: 600; font-size: 15px; white-space: nowrap; }
        .filter-table .input-cell { width: auto; }
        .filter-table .form-control, .filter-table .form-select { padding: 5px 9px; font-size: 15px; height: auto; }
        .filter-table .date-range-cell { display: flex; align-items: center; gap: 4px; }
        .filter-table .date-range-cell input { flex: 1; }
        #reportTable th {
            background-color: #507596 !important;
            color: #fff !important;
            text-align: center;
            text-transform: uppercase;
            font-size: 14px;
        }
        #reportTable tfoot tr { background-color: #e9ecef; font-weight: bold; }
        #reportTable tfoot td { border-top: 2px solid #0d6efd; }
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
                                        <div class="row">
                                            <div class="col-md-6">
                                                <table class="filter-table mb-2">
                                                    <tbody>
                                                        <tr>
                                                            <td class="label-cell">Client</td>
                                                            <td class="input-cell">
                                                                <select class="form-select" name="client_id" id="client_id">
                                                                    <option value="">All Clients</option>
                                                                    <?php
                                                                    $client_stmt = $conn->prepare("SELECT client_id, client_name FROM quotation_client_master ORDER BY client_name");
                                                                    $client_stmt->execute();
                                                                    $client_result = $client_stmt->get_result();
                                                                    while ($row = $client_result->fetch_assoc()) {
                                                                        $selected = ($client_id === (int)$row['client_id']) ? 'selected' : '';
                                                                        echo "<option value='{$row['client_id']}' $selected>" . htmlspecialchars($row['client_name']) . "</option>";
                                                                    }
                                                                    $client_stmt->close();
                                                                    ?>
                                                                </select>
                                                            </td>
                                                        </tr>
                                                        <tr>
                                                            <td class="label-cell">Site</td>
                                                            <td class="input-cell">
                                                                <select class="form-select" name="site_id" id="site_id">
                                                                    <option value="">All Sites</option>
                                                                    <?php
                                                                    if ($client_id !== '') {
                                                                        $site_stmt = $conn->prepare("SELECT site_id, site_name FROM quotation_site_master WHERE client_id = ? ORDER BY site_name");
                                                                        $site_stmt->bind_param("i", $client_id);
                                                                    } else {
                                                                        $site_stmt = $conn->prepare("SELECT site_id, site_name FROM quotation_site_master ORDER BY site_name");
                                                                    }
                                                                    $site_stmt->execute();
                                                                    $site_result = $site_stmt->get_result();
                                                                    while ($row = $site_result->fetch_assoc()) {
                                                                        $selected = ($site_id === (int)$row['site_id']) ? 'selected' : '';
                                                                        echo "<option value='{$row['site_id']}' $selected>" . htmlspecialchars($row['site_name']) . "</option>";
                                                                    }
                                                                    $site_stmt->close();
                                                                    ?>
                                                                </select>
                                                            </td>
                                                        </tr>
                                                        <tr>
                                                            <td class="label-cell">Date/Period</td>
                                                            <td class="input-cell">
                                                                <div class="date-range-cell">
                                                                    <input type="date" class="form-control" name="from_date" value="<?php echo htmlspecialchars($from_date); ?>">
                                                                    <span>-</span>
                                                                    <input type="date" class="form-control" name="to_date" value="<?php echo htmlspecialchars($to_date); ?>">
                                                                </div>
                                                            </td>
                                                        </tr>
                                                    </tbody>
                                                </table>
                                            </div>
                                            <div class="col-md-6">
                                                <table class="filter-table mb-2">
                                                    <tbody>
                                                        <tr>
                                                            <td class="label-cell">Quotation No</td>
                                                            <td class="input-cell">
                                                                <input type="text" class="form-control" name="quotation_no" value="<?php echo htmlspecialchars($quotation_no); ?>">
                                                            </td>
                                                        </tr>
                                                        <tr>
                                                            <td class="label-cell">Quotation Type</td>
                                                            <td class="input-cell">
                                                                <select class="form-select" name="quotation_type">
                                                                    <option value="">All Types</option>
                                                                    <option value="LONG" <?php echo $quotation_type === 'LONG' ? 'selected' : ''; ?>>Long</option>
                                                                    <option value="SHORT" <?php echo $quotation_type === 'SHORT' ? 'selected' : ''; ?>>Short</option>
                                                                </select>
                                                            </td>
                                                        </tr>
                                                        <tr>
                                                            <td class="label-cell">Search Item</td>
                                                            <td class="input-cell">
                                                                <div class="input-group">
                                                                    <select class="form-select" name="search_by" style="max-width: 160px;">
                                                                        <option value="description" <?php echo $search_by === 'description' ? 'selected' : ''; ?>>Description</option>
                                                                        <option value="location" <?php echo $search_by === 'location' ? 'selected' : ''; ?>>Location</option>
                                                                        <option value="infill_material" <?php echo $search_by === 'infill_material' ? 'selected' : ''; ?>>Infill Material</option>
                                                                    </select>
                                                                    <input type="text" class="form-control" name="search_text" value="<?php echo htmlspecialchars($search_text); ?>" placeholder="Search keyword...">
                                                                </div>
                                                            </td>
                                                        </tr>
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                        <div class="text-end d-flex justify-content-end gap-2">
                                            <button type="button" id="exportPdfBtn" class="btn btn-sm btn-primary"><i class="fa-solid fa-print"></i> Print</button>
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
                                                <a href="<?php echo htmlspecialchars($date_sort_link); ?>" class="text-decoration-none text-white" title="Sort by Date">
                                                    Date
                                                    <i class="fa-solid <?php echo $date_order === 'ASC' ? 'fa-arrow-up' : 'fa-arrow-down'; ?>"></i>
                                                </a>
                                            </th>
                                            <th>Quotation No</th>
                                            <th class="text-end">Quotation Amount</th>
                                            <th>Type</th>
                                            <th class="text-start">Client Name</th>
                                            <th class="text-start">Site Name</th>
                                            <th>Print Quotation</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        if ($result && $result->num_rows > 0) {
                                            $i = 0;
                                            while ($row = $result->fetch_assoc()) {
                                                $total_amount += (float)$row['grand_total_amount'];
                                                $total_quotations++;
                                                $i++;

                                                $details_page = ($row['quotation_type'] === 'LONG') ? 'quotation_long_details.php' : 'quotation_short_details.php';
                                                $print_page = ($row['quotation_type'] === 'LONG') ? 'multiple_page_quotation.php' : 'single_page_quotation.php';

                                                $details_url = "{$details_page}?id={$row['quotation_id']}&back=" . urlencode($report_query_string);
                                                $print_url = "{$print_page}?id={$row['quotation_id']}";

                                                echo "<tr>
                                                    <td class='text-center'>{$i}</td>
                                                    <td class='text-center'>" . date('d/m/Y', strtotime($row['quotation_date'])) . "</td>
                                                    <td class='text-center'><a href='{$details_url}'>" . htmlspecialchars($row['quotation_no']) . "</a></td>
                                                    <td class='text-end'>" . number_format($row['grand_total_amount'], 2) . "</td>
                                                    <td class='text-center'>" . htmlspecialchars($row['quotation_type']) . "</td>
                                                    <td>" . htmlspecialchars($row['client_name']) . "</td>
                                                    <td>" . htmlspecialchars($row['site_name']) . "</td>
                                                    <td class='text-center'>
                                                        <a href='{$print_url}' target='_blank' class='btn btn-primary btn-sm' title='Print Quotation'><i class='fa-solid fa-print'></i></a>
                                                    </td>
                                                </tr>";
                                            }
                                        } else {
                                            echo "<tr><td colspan='8' class='text-center text-muted'>No quotations found matching your criteria.</td></tr>";
                                        }
                                        if ($stmt) { $stmt->close(); }
                                        ?>
                                    </tbody>
                                    <tfoot>
                                        <tr>
                                            <td colspan="3" class="text-end">Total</td>
                                            <td class="text-end"><?php echo number_format($total_amount, 2); ?></td>
                                            <td colspan="4"></td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </main>
        <?php include "./plugins/footer_links.php"; ?>
        <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
        <script>
            $(document).ready(function() {
                $('#client_id').change(function() {
                    var client_id = $(this).val();
                    $.ajax({
                        url: 'quotation_get_sites.php',
                        type: 'POST',
                        data: { client_id: client_id },
                        dataType: 'json',
                        success: function(data) {
                            $('#site_id').html('<option value="">All Sites</option>');
                            $.each(data, function(index, site) {
                                $('#site_id').append('<option value="' + site.site_id + '">' + site.site_name + '</option>');
                            });
                        }
                    });
                });

                $('#exportExcelBtn').on('click', function() {
                    window.open('quotation_report_excel.php' + window.location.search, '_blank');
                });
                $('#exportPdfBtn').on('click', function() {
                    window.open('quotation_report_pdf.php' + window.location.search, '_blank');
                });
            });
        </script>
    </div>
</body>
</html>