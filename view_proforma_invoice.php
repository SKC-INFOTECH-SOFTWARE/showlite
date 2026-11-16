<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";
include "./config/format_helpers.php";

$alert_message = '';
$alert_type = '';

if (isset($_SESSION['alert_message'])) {
    $alert_message = htmlspecialchars($_SESSION['alert_message']);
    $alert_type = $_SESSION['alert_type'];
    unset($_SESSION['alert_message'], $_SESSION['alert_type']);
}

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    $_SESSION['alert_message'] = "Invalid invoice ID.";
    $_SESSION['alert_type'] = "danger";
    header("Location: report_proforma_invoice.php");
    exit;
}

$proforma_invoice_id = (int)$_GET['id'];

// Handle delete request
if (isset($_POST['delete'])) {
    try {
        $conn->begin_transaction();

        // Delete from proforma_invoice_details
        $stmt = $conn->prepare("DELETE FROM proforma_invoice_details WHERE proforma_invoice_id = ?");
        $stmt->bind_param("i", $proforma_invoice_id);
        if (!$stmt->execute()) {
            throw new Exception("Failed to delete proforma invoice details: " . $conn->error);
        }
        $stmt->close();

        // Delete from proforma_invoice
        $stmt = $conn->prepare("DELETE FROM proforma_invoice WHERE proforma_invoice_id = ?");
        $stmt->bind_param("i", $proforma_invoice_id);
        if (!$stmt->execute()) {
            throw new Exception("Failed to delete proforma invoice: " . $conn->error);
        }
        $stmt->close();

        $conn->commit();
        $_SESSION['alert_message'] = "Proforma invoice deleted successfully!";
        $_SESSION['alert_type'] = "success";
        header("Location: report_proforma_invoice.php");
        exit;
    } catch (Throwable $e) {
        app_log_exception($e);
        $conn->rollback();
        $alert_message = "The proforma invoice could not be deleted. Please try again.";
        $alert_type = "danger";
    }
}

$stmt = $conn->prepare("
    SELECT pi.*, qcm.client_name, qcm.contact_person_name, qcm.contact_no, qcm.address,
           sm.site_name, CONCAT('Address 1: ', sm.site_address_line1, ', Address 2:  ', sm.site_address_line2) AS site_address,
           bm.bank_name
    FROM proforma_invoice pi
    LEFT JOIN quotation_client_master qcm ON pi.client_id = qcm.client_id
    LEFT JOIN quotation_site_master sm ON pi.site_id = sm.site_id
    LEFT JOIN bank_master bm ON pi.bank_master_id = bm.bank_master_id
    WHERE pi.proforma_invoice_id = ?
");
$stmt->bind_param("i", $proforma_invoice_id);
$stmt->execute();
$invoice = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$invoice) {
    $_SESSION['alert_message'] = "Proforma invoice not found.";
    $_SESSION['alert_type'] = "danger";
    header("Location: report_proforma_invoice.php");
    exit;
}

$stmt = $conn->prepare("
    SELECT sl_no, hsn_code, description_of_service, amount
    FROM proforma_invoice_details
    WHERE proforma_invoice_id = ?
    ORDER BY sl_no
");
$stmt->bind_param("i", $proforma_invoice_id);
$stmt->execute();
$details = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Text is stored HTML-escaped by the entry page; decode first so it isn't escaped twice.
$h = function ($v) {
    return htmlspecialchars(html_entity_decode((string)$v, ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8');
};
// dd/mm/yyyy, blank for empty or zero dates
$d = function ($v) {
    return ($v && $v !== '0000-00-00') ? date('d/m/Y', strtotime($v)) : '';
};
$n2 = function ($v) {
    return number_format((float)$v, 2, '.', '');
};

$sub_total = array_sum(array_column($details, 'amount'));
$itds_persentage = (float)$invoice['itds_persentage'];
$itds_applicable = $sub_total * $itds_persentage / 100;
$grand_total_amount = (float)$invoice['grand_total_amount'];
$request_advance_rs = $grand_total_amount - $itds_applicable;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Proforma Invoice</title>
    <?php include "./plugins/header_links.php"; ?>
    <link rel="stylesheet" href="./dist/css/proforma_invoice.css?v=<?= filemtime(__DIR__ . '/dist/css/proforma_invoice.css') ?>">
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
                                    <div class="bg-secondary-subtle p-2">

                                        <!-- Invoice / client / site details -->
                                        <table class="header-info-table mb-2">
                                            <tbody>
                                                <tr>
                                                    <td class="label-cell">Proforma Invoice No</td>
                                                    <td class="input-cell"><input type="text" class="form-control form-control-sm" value="<?php echo htmlspecialchars((string)$invoice['proforma_sl_no']); ?>" readonly></td>
                                                    <td class="label-cell">Client</td>
                                                    <td class="input-cell"><input type="text" class="form-control form-control-sm" value="<?php echo htmlspecialchars((string)$invoice['client_name']); ?>" readonly></td>
                                                    <td class="label-cell">Contact Person</td>
                                                    <td class="input-cell"><input type="text" class="form-control form-control-sm" value="<?php echo htmlspecialchars((string)$invoice['contact_person_name']); ?>" readonly></td>
                                                </tr>
                                                <tr>
                                                    <td class="label-cell">Invoice Date</td>
                                                    <td class="input-cell"><input type="text" class="form-control form-control-sm" value="<?php echo $d($invoice['proforma_invoice_date']); ?>" readonly></td>
                                                    <td class="label-cell">Site</td>
                                                    <td class="input-cell"><input type="text" class="form-control form-control-sm" value="<?php echo htmlspecialchars((string)$invoice['site_name']); ?>" readonly></td>
                                                    <td class="label-cell">Contact No</td>
                                                    <td class="input-cell"><input type="text" class="form-control form-control-sm" value="<?php echo htmlspecialchars((string)$invoice['contact_no']); ?>" readonly></td>
                                                </tr>
                                                <tr>
                                                    <td class="label-cell">Work Order No</td>
                                                    <td class="input-cell"><input type="text" class="form-control form-control-sm" value="<?php echo htmlspecialchars((string)$invoice['work_order_no']); ?>" readonly></td>
                                                    <td class="label-cell">Client GSTIN</td>
                                                    <td class="input-cell"><input type="text" class="form-control form-control-sm" value="<?php echo htmlspecialchars((string)$invoice['client_gstin']); ?>" readonly></td>
                                                    <td class="label-cell">Client State</td>
                                                    <td class="input-cell"><input type="text" class="form-control form-control-sm" value="<?php echo htmlspecialchars((string)$invoice['client_state_name']); ?>" readonly></td>
                                                </tr>
                                                <tr>
                                                    <td class="label-cell">Work Order Date</td>
                                                    <td class="input-cell"><input type="text" class="form-control form-control-sm" value="<?php echo $d($invoice['work_order_date']); ?>" readonly></td>
                                                    <td class="label-cell">Quotation Dated</td>
                                                    <td class="input-cell"><input type="text" class="form-control form-control-sm" value="<?php echo $d($invoice['our_quotation_dated']); ?>" readonly></td>
                                                    <td class="label-cell">State Code</td>
                                                    <td class="input-cell"><input type="text" class="form-control form-control-sm" value="<?php echo htmlspecialchars((string)$invoice['client_state_code']); ?>" readonly></td>
                                                </tr>
                                                <tr>
                                                    <td class="label-cell">Bank Details</td>
                                                    <td class="input-cell"><input type="text" class="form-control form-control-sm" value="<?php echo htmlspecialchars((string)$invoice['bank_name']); ?>" readonly></td>
                                                    <td class="label-cell">Client Address</td>
                                                    <td class="input-cell" colspan="3"><input type="text" class="form-control form-control-sm" value="<?php echo htmlspecialchars((string)$invoice['address']); ?>" readonly></td>
                                                </tr>
                                                <tr>
                                                    <td class="blank-cell"></td>
                                                    <td class="blank-cell"></td>
                                                    <td class="label-cell">Site Address</td>
                                                    <td class="input-cell" colspan="3"><input type="text" class="form-control form-control-sm" value="<?php echo htmlspecialchars((string)$invoice['site_address']); ?>" readonly></td>
                                                </tr>
                                            </tbody>
                                        </table>

                                        <!-- Details -->
                                        <h5>Proforma Invoice Details</h5>
                                        <div class="table-container mb-3">
                                            <table id="invoiceDetailsTable">
                                                <thead>
                                                    <tr>
                                                        <th style="width:5%;">#</th>
                                                        <th style="width:15%;">HSN Code</th>
                                                        <th style="width:58%;">Description of Service</th>
                                                        <th style="width:22%;">Amount (Rs.)</th>
                                                    </tr>
                                                </thead>
                                                <tbody id="dynamicRows">
                                                    <?php foreach ($details as $i => $detail): ?>
                                                        <tr>
                                                            <td class="text-center"><?php echo $i + 1; ?></td>
                                                            <td><input type="text" class="text-center" value="<?php echo htmlspecialchars((string)$detail['hsn_code']); ?>" readonly></td>
                                                            <td><input type="text" value="<?php echo htmlspecialchars((string)$detail['description_of_service']); ?>" readonly></td>
                                                            <td><input type="text" class="num" value="<?php echo $n2($detail['amount']); ?>" readonly></td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                    <?php if (!$details): ?>
                                                        <tr><td colspan="4" class="text-center text-muted fst-italic">No line items</td></tr>
                                                    <?php endif; ?>
                                                </tbody>
                                                <tbody>
                                                    <tr>
                                                        <td colspan="3" class="summary-label">Total</td>
                                                        <td><input type="text" class="num" value="<?php echo $n2($sub_total); ?>" readonly></td>
                                                    </tr>
                                                    <?php foreach (['sgst' => 'SGST', 'cgst' => 'CGST', 'igst' => 'IGST'] as $tax => $label): ?>
                                                        <tr>
                                                            <td colspan="3" class="gst-label">
                                                                <span class="gst-inline-label">
                                                                    <input type="text" value="<?php echo $n2($invoice[$tax . '_persentage']); ?>" readonly>
                                                                    <span class="gst-suffix">% <?= $label ?></span>
                                                                </span>
                                                            </td>
                                                            <td><input type="text" class="num" value="<?php echo $n2($invoice[$tax . '_amount']); ?>" readonly></td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                    <tr class="grand-total">
                                                        <td colspan="3" style="text-align:right !important;">GRAND TOTAL</td>
                                                        <td><input type="text" class="num" value="<?php echo $n2($grand_total_amount); ?>" readonly></td>
                                                    </tr>
                                                    <tr>
                                                        <td colspan="3" class="words-cell"><input type="text" value="<?php echo htmlspecialchars((string)$invoice['grand_total_amount_word']); ?>" readonly></td>
                                                        <td style="text-align:right; font-size:13px !important; font-weight:600;">E &amp; O.E.</td>
                                                    </tr>
                                                </tbody>
                                            </table>
                                        </div>

                                        <!-- ITDS / advance request -->
                                        <div class="col-md-12 mb-3 bg-white p-2 border rounded">
                                            <label class="form-label">ITDS &amp; Advance Request</label>
                                            <table class="itds-table">
                                                <tbody>
                                                    <tr>
                                                        <td class="label-cell" style="width:22%;">ITDS applicable is Rs.</td>
                                                        <td style="width:16%;"><input type="text" id="itds_applicable" value="<?php echo $n2($itds_applicable); ?>" readonly></td>
                                                        <td class="unit">/-&nbsp; i.e. @</td>
                                                        <td style="width:9%;"><input type="text" id="itds_persentage" value="<?php echo $n2($itds_persentage); ?>" readonly></td>
                                                        <td class="unit">% on Rs.</td>
                                                        <td style="width:16%;"><input type="text" id="itds_amount" value="<?php echo $n2($sub_total); ?>" readonly></td>
                                                        <td></td>
                                                    </tr>
                                                    <tr>
                                                        <td class="label-cell">Request for Advance vide RTGS / Cheque for Rs.</td>
                                                        <td><input type="text" id="request_advance_rs" value="<?php echo $n2($request_advance_rs); ?>" readonly></td>
                                                        <td class="unit">/-&nbsp; after ITDS Rs.</td>
                                                        <td colspan="2"><input type="text" id="request_advance_itds" value="<?php echo $n2($itds_applicable); ?>" readonly></td>
                                                        <td class="unit" colspan="2">/-</td>
                                                    </tr>
                                                </tbody>
                                            </table>
                                        </div>

                                        <!-- Notes -->
                                        <div class="col-md-12 mb-2 bg-white p-2 border rounded">
                                            <label class="form-label">Notes</label>
                                            <div class="note-viewer">
                                                <?php echo trim(strip_tags((string)$invoice['note'])) !== '' ? $invoice['note'] : '<span class="empty">No notes</span>'; ?>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Fixed footer: totals + actions (same bar as work_order_details.php) -->
                                    <div class="form-footer-actions mt-2 mb-2">
                                        <div class="grand-total-summary">
                                            <span>Grand Total (Rs.): <span class="value"><?php echo inr_format($grand_total_amount); ?></span></span>
                                            <span>Total Items: <span class="value"><?php echo count($details); ?></span></span>
                                            <span>Taxable Value (Rs.): <span class="value"><?php echo inr_format($sub_total); ?></span></span>
                                        </div>
                                        <div class="form-footer-buttons">
                                            <a href="report_proforma_invoice.php" class="btn btn-secondary action-btn"><i class="fa-solid fa-arrow-left"></i> Back to Report</a>
                                            <a href="print_proforma_invoice.php?id=<?= $proforma_invoice_id ?>" target="_blank" class="btn btn-primary action-btn"><i class="fa-solid fa-print"></i> Print</a>
                                            <a href="update_proforma_invoice.php?id=<?= $proforma_invoice_id ?>" class="btn btn-warning action-btn"><i class="fa-regular fa-pen-to-square"></i> Edit</a>
                                            <form id="deleteForm" method="POST" action="">
                                                <input type="hidden" name="delete" value="1">
                                                <button type="button" id="deleteBtn" name="delete" class="btn btn-danger action-btn deleteBtn"><i class="fa-regular fa-trash-can"></i> Delete</button>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
        <?php include "./plugins/footer_links.php"; ?>
        <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
        <script>
            $(document).ready(function() {
                // Auto-dismiss alerts after 5 seconds
                setTimeout(function() {
                    $('.alert').alert('close');
                }, 5000);

                $('#deleteBtn').on('click', function() {
                    Swal.fire({
                        title: 'Delete this proforma invoice?',
                        text: <?php echo json_encode(html_entity_decode((string)$invoice['proforma_sl_no'], ENT_QUOTES, 'UTF-8') . ' will be removed permanently. This cannot be undone.'); ?>,
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonColor: '#d33',
                        confirmButtonText: 'Yes, delete it',
                        cancelButtonText: 'Cancel'
                    }).then(function(result) {
                        if (result.isConfirmed) {
                            $('#deleteForm').submit();
                        }
                    });
                });
            });
        </script>
</body>
</html>
