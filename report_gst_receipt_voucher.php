<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";
require_once "./config/format_helpers.php";

// Handle AJAX requests
if (isset($_POST['action'])) {
    header('Content-Type: application/json');

    // Fetch (unchanged, kept for reference but not used since edit redirects)
    if ($_POST['action'] == 'fetch') {
        $gst_receipt_voucher_id = (int)$_POST['gst_receipt_voucher_id'];
        $stmt = $conn->prepare("
            SELECT pi.*, qcm.contact_person_name, qcm.contact_no, qcm.address,
                   CONCAT(sm.site_address_line1, ' ', sm.site_address_line2) AS site_address
            FROM gst_receipt_voucher pi
            LEFT JOIN quotation_client_master qcm ON pi.client_id = qcm.client_id
            LEFT JOIN quotation_site_master sm ON pi.site_id = sm.site_id
            WHERE pi.gst_receipt_voucher_id = ?
        ");
        $stmt->bind_param("i", $gst_receipt_voucher_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $invoice = $result->fetch_assoc();
        $stmt->close();

        if ($invoice) {
            $stmt = $conn->prepare("
                SELECT sl_no, hsn_code, description_of_service, amount
                FROM gst_receipt_voucher_details
                WHERE gst_receipt_voucher_id = ?
                ORDER BY sl_no
            ");
            $stmt->bind_param("i", $gst_receipt_voucher_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $details = $result->fetch_all(MYSQLI_ASSOC);
            $stmt->close();

            echo json_encode(['status' => 'success', 'data' => array_merge($invoice, ['details' => $details])]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'GST Receipt Voucher not found']);
        }
        exit();
    }
}

// session messages (e.g. "deleted" after a delete on the view page)
$alert_message = '';
$alert_type = '';
if (isset($_SESSION['alert_message'])) {
    $alert_message = htmlspecialchars($_SESSION['alert_message']);
    $alert_type = $_SESSION['alert_type'];
    unset($_SESSION['alert_message'], $_SESSION['alert_type']);
}

// Filters (bound as parameters below, so no real_escape_string)
$gst_receipt_sl_no = trim($_GET['gst_receipt_sl_no'] ?? '');
$gst_receipt_date = $_GET['gst_receipt_date'] ?? '';        // from
$gst_receipt_date_to = $_GET['gst_receipt_date_to'] ?? '';  // to
require_once "./config/date_range.php"; [$gst_receipt_date, $gst_receipt_date_to] = report_date_range($gst_receipt_date, $gst_receipt_date_to);  // valid dates only, reversed range swapped
$client_id = isset($_GET['client_id']) ? (int)$_GET['client_id'] : 0;
$site_id = isset($_GET['site_id']) ? (int)$_GET['site_id'] : 0;

$sql = "
    SELECT pi.gst_receipt_voucher_id, pi.gst_receipt_sl_no, pi.gst_receipt_date,
           pi.client_id, qcm.client_name,
           pi.site_id, sm.site_name,
           pi.grand_total_amount
    FROM gst_receipt_voucher pi
    LEFT JOIN quotation_client_master qcm ON pi.client_id = qcm.client_id
    LEFT JOIN quotation_site_master sm ON pi.site_id = sm.site_id
    WHERE 1=1
";
$params = [];
$types = "";

if ($gst_receipt_sl_no !== '') {
    // Receipt numbers are stored HTML-escaped, so search the escaped form.
    $sql .= " AND pi.gst_receipt_sl_no LIKE ?";
    $params[] = "%" . htmlspecialchars($gst_receipt_sl_no) . "%";
    $types .= "s";
}
if (!empty($gst_receipt_date)) {
    $sql .= " AND pi.gst_receipt_date >= ?";
    $params[] = $gst_receipt_date;
    $types .= "s";
}
if (!empty($gst_receipt_date_to)) {
    $sql .= " AND pi.gst_receipt_date <= ?";
    $params[] = $gst_receipt_date_to;
    $types .= "s";
}
if (!empty($client_id)) {
    $sql .= " AND pi.client_id = ?";
    $params[] = $client_id;
    $types .= "i";
}
if (!empty($site_id)) {
    $sql .= " AND pi.site_id = ?";
    $params[] = $site_id;
    $types .= "i";
}

$sql .= " ORDER BY pi.gst_receipt_date DESC, pi.gst_receipt_voucher_id DESC";

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();
$invoices = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Text is stored HTML-escaped; decode first so it isn't escaped twice.
$h = fn($v) => htmlspecialchars(html_entity_decode((string)$v, ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8');
$has_filters = $gst_receipt_sl_no !== '' || $gst_receipt_date || $gst_receipt_date_to || $client_id || $site_id;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GST Receipt Voucher Report</title>
    <?php include "./plugins/header_links.php"; ?>
    <style>
        /* Filter box: same look as work_order_report.php / report_money_receipt.php */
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

        /* Report table */
        #voucherTable thead th {
            font-size: 15px;
            background-color: #cccccc !important;
            color: black !important;
            text-transform: uppercase;
            vertical-align: middle;
            white-space: nowrap;
        }
        #voucherTable td {
            vertical-align: middle;
        }
        #voucherTable tfoot tr {
            background-color: #e9ecef;
            font-weight: bold;
        }
        #voucherTable tfoot td {
            border-top: 2px solid #343a40;
            font-weight: 700 !important;
            font-size: 15px !important;
            text-transform: uppercase;
        }
        /* Column alignment for report table body cells */
        #voucherTable tbody td:nth-child(1)  { text-align: center !important; } /* # */
        #voucherTable tbody td:nth-child(2)  { text-align: left   !important; white-space: nowrap; } /* Receipt No */
        #voucherTable tbody td:nth-child(3)  { text-align: center !important; white-space: nowrap; } /* Receipt Date */
        #voucherTable tbody td:nth-child(6)  { text-align: right  !important; white-space: nowrap; } /* Grand Total */
        #voucherTable .voucher-link { font-weight: 600; text-decoration: none; }
        #voucherTable .voucher-link:hover { text-decoration: underline; }
    </style>
    <script src="./includes/common.js"></script>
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
                                <div class="alert alert-<?php echo htmlspecialchars($alert_type); ?> alert-dismissible fade show" role="alert">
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
                                                        <select class="form-select" id="client_id" name="client_id">
                                                            <option value="">All Clients</option>
                                                            <?php
                                                            $stmt = $conn->prepare("SELECT client_id, client_name FROM quotation_client_master ORDER BY client_name");
                                                            $stmt->execute();
                                                            $result = $stmt->get_result();
                                                            while ($row = $result->fetch_assoc()) {
                                                                echo "<option value='" . htmlspecialchars($row['client_id']) . "'" . ($client_id == $row['client_id'] ? ' selected' : '') . ">" . htmlspecialchars($row['client_name']) . "</option>";
                                                            }
                                                            $stmt->close();
                                                            ?>
                                                        </select>
                                                    </td>
                                                    <td class="label-cell">Site</td>
                                                    <td class="input-cell">
                                                        <select class="form-select" id="site_id" name="site_id">
                                                            <option value="">All Sites</option>
                                                            <?php
                                                            $sql = "SELECT site_id, site_name FROM quotation_site_master";
                                                            if (!empty($client_id)) {
                                                                $sql .= " WHERE client_id = ?";
                                                                $stmt = $conn->prepare($sql);
                                                                $stmt->bind_param("i", $client_id);
                                                            } else {
                                                                $stmt = $conn->prepare($sql);
                                                            }
                                                            $stmt->execute();
                                                            $result = $stmt->get_result();
                                                            while ($row = $result->fetch_assoc()) {
                                                                echo "<option value='" . htmlspecialchars($row['site_id']) . "'" . ($site_id == $row['site_id'] ? ' selected' : '') . ">" . htmlspecialchars($row['site_name']) . "</option>";
                                                            }
                                                            $stmt->close();
                                                            ?>
                                                        </select>
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td class="label-cell">Date/Period</td>
                                                    <td class="input-cell">
                                                        <div class="date-range-cell">
                                                            <input type="date" autocomplete="off" class="form-control" id="gst_receipt_date" name="gst_receipt_date" value="<?php echo htmlspecialchars($gst_receipt_date); ?>">
                                                            <span>-</span>
                                                            <input type="date" autocomplete="off" class="form-control" id="gst_receipt_date_to" name="gst_receipt_date_to" value="<?php echo htmlspecialchars($gst_receipt_date_to); ?>">
                                                        </div>
                                                    </td>
                                                    <td class="label-cell">Receipt Serial No</td>
                                                    <td class="input-cell">
                                                        <input type="text" autocomplete="off" class="form-control" id="gst_receipt_sl_no" name="gst_receipt_sl_no" placeholder="e.g. RV 001 26-27" value="<?php echo htmlspecialchars($gst_receipt_sl_no); ?>">
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>
                                        <div class="text-end d-flex justify-content-end gap-2">
                                            <button type="button" id="printReportBtn" class="btn btn-sm btn-primary"><i class="fa-solid fa-print"></i> Print</button>
                                            <button type="button" id="exportExcelBtn" class="btn btn-sm btn-outline-success"><i class="fa-solid fa-file-excel"></i> Export to Excel</button>
                                            <button type="button" id="clearFilters" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-xmark"></i> Clear</button>
                                            <button type="submit" class="btn btn-sm btn-success"><i class="fa-solid fa-search"></i> Search</button>
                                        </div>
                                    </form>
                                </div>
                            </div>

                            <div class="table-responsive">
                                <table class="table table-bordered table-striped" id="voucherTable">
                                    <thead>
                                        <tr class="text-center">
                                            <th>#</th>
                                            <th class="text-start">Receipt No</th>
                                            <th>Receipt Date</th>
                                            <th class="text-start">Client Name</th>
                                            <th class="text-start">Site Name</th>
                                            <th class="text-end">Grand Total</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php $grand_total = 0; ?>
                                        <?php foreach ($invoices as $index => $invoice): ?>
                                            <?php $grand_total += (float)$invoice['grand_total_amount']; ?>
                                            <tr>
                                                <td><?= $index + 1 ?></td>
                                                <!-- The number opens the voucher; Print / Edit / Delete are on that page -->
                                                <td><a class="voucher-link" href="view_gst_receipt_voucher.php?id=<?= (int)$invoice['gst_receipt_voucher_id'] ?>" title="Open this GST receipt voucher"><?= htmlspecialchars((string)$invoice['gst_receipt_sl_no']) ?></a></td>
                                                <td><?= ($invoice['gst_receipt_date'] && $invoice['gst_receipt_date'] !== '0000-00-00') ? date('d/m/Y', strtotime($invoice['gst_receipt_date'])) : '' ?></td>
                                                <td><?= htmlspecialchars((string)$invoice['client_name']) ?></td>
                                                <td><?= htmlspecialchars((string)$invoice['site_name']) ?></td>
                                                <td><?= inr_format($invoice['grand_total_amount'], 2) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                        <?php if (!$invoices): ?>
                                            <tr><td colspan="6" class="text-center text-muted py-4">No GST receipt vouchers found<?= $has_filters ? ' for these filters' : '' ?>.</td></tr>
                                        <?php endif; ?>
                                    </tbody>
                                    <?php if ($invoices): ?>
                                        <tfoot>
                                            <tr>
                                                <td colspan="5" class="text-end">Total (<?= count($invoices) ?> voucher<?= count($invoices) === 1 ? '' : 's' ?>)</td>
                                                <td class="text-end" style="white-space: nowrap;"><?= inr_format($grand_total, 2) ?></td>
                                            </tr>
                                        </tfoot>
                                    <?php endif; ?>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
        <?php include "./includes/footer.php"; ?>
    </div>

    <?php include "./plugins/footer_links.php"; ?>
    <script>
        $(function() {
            setTimeout(function() {
                $('.alert').alert('close');
            }, 5000);

            // Clear filters
            $("#clearFilters").on("click", function() {
                window.location.href = "report_gst_receipt_voucher.php";
            });

            // Print / Excel use the same filters as the screen (as on work_order_report.php)
            $('#printReportBtn').on('click', function() {
                window.open('report_gst_receipt_voucher_print.php' + window.location.search, '_blank');
            });
            $('#exportExcelBtn').on('click', function() {
                window.open('report_gst_receipt_voucher_excel.php' + window.location.search, '_blank');
            });

            // Fetch sites for filter form based on client selection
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
                            $('#site_id').append($('<option>').val(site.site_id).text(site.site_name));
                        });
                    },
                    error: function() {
                        $('#site_id').html('<option value="">All Sites</option>');
                    }
                });
            });
        });
    </script>
</body>
</html>
