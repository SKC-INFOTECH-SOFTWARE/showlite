<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

$alert_message = '';
$alert_type = '';

if (isset($_SESSION['alert_message'])) {
    $alert_message = htmlspecialchars($_SESSION['alert_message']);
    $alert_type = $_SESSION['alert_type'];
    unset($_SESSION['alert_message'], $_SESSION['alert_type']);
}

// Fetch proforma invoice details based on ID
$proforma_invoice_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$proforma_data = [];
$proforma_details = [];
$note_details = '';

if ($proforma_invoice_id > 0) {
    // Fetch proforma invoice master
    $stmt = $conn->prepare("SELECT * FROM proforma_invoice WHERE proforma_invoice_id = ?");
    $stmt->bind_param("i", $proforma_invoice_id);
    $stmt->execute();
    $proforma_data = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    // Fetch proforma invoice details
    $stmt = $conn->prepare("SELECT * FROM proforma_invoice_details WHERE proforma_invoice_id = ? ORDER BY sl_no");
    $stmt->bind_param("i", $proforma_invoice_id);
    $stmt->execute();
    $proforma_details = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    // Fetch note details
    $stmt = $conn->prepare("SELECT note FROM proforma_invoice WHERE proforma_invoice_id = ?");
    $stmt->bind_param("i", $proforma_invoice_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $note_details = $row['note'];
    }
    $stmt->close();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Proforma Invoice</title>
    <?php include "./plugins/header_links.php"; ?>
    <link href="https://cdn.quilljs.com/1.3.6/quill.snow.css" rel="stylesheet">
    <style>
        body { margin: 0; }
        table { width: 100%; border-collapse: collapse; }
        td { border: 1px solid #000 !important; text-align: left; font-size: 12px !important; vertical-align: middle; }
        th { border: 1px solid #000 !important; text-align: center; font-size: 12px !important; background-color: rgb(0, 102, 255) !important; color: white !important; }
        tbody tr:nth-child(even) { background-color: rgba(0, 0, 0, 0.1) !important; }
        tbody tr:hover { background-color: rgba(0, 0, 0, 0.2) !important; }
        .grand-total { font-weight: bold !important; background-color: rgb(216, 215, 215) !important; }
        button { font-size: 14px !important; padding: 1px 3px !important; margin: 0 !important; border: none !important; cursor: pointer !important; border-radius: 2px !important; }
        .btn-add { background-color: #0d6efd !important; color: white !important; box-shadow: 0 2px 4px rgba(0, 0, 0, 0.5) !important; }
        .btn-remove { background-color: #c82333 !important; color: white !important; box-shadow: 0 2px 4px rgba(0, 0, 0, 0.5) !important; }
        input, textarea, select { width: 100% !important; box-sizing: border-box !important; border: none !important; font-size: 10px !important; padding: 1px !important; }
        .form-control, .form-select { font-size: 14px !important; padding: 5px !important; }
        .card-body { padding: 5px !important; }
        .app-content { padding: 5px !important; }
        .form-label { font-size: 12px !important; margin-bottom: 1px !important; font-weight: 600 !important; }
        .mb-2 { margin-bottom: 5px !important; }
        h5 { font-size: 14px !important; margin: 5px 0 !important; font-weight: 600 !important; }
        .btn-success { background-color: rgb(0, 185, 62) !important; color: white !important; padding: 5px 10px !important; box-shadow: 0 2px 4px rgba(0, 0, 0, 0.5) !important; }
        .btn-success:hover { background-color: rgb(2, 126, 53) !important; color: white !important; }
        .btn-primary { background-color: rgb(0, 123, 255) !important; color: white !important; padding: 5px 10px !important; }
        .btn-primary:hover { background-color: rgb(0, 86, 179) !important; color: white !important; }
        input[readonly], textarea[readonly], select[disabled] { background-color: #e9ecef !important; color: #6c757d !important; }
        .table-container { height: 300px !important; overflow-y: scroll !important; scrollbar-width: none !important; background-color: white !important; box-shadow: 0 0 15px rgba(0, 0, 0, 0.3) !important; }
        thead tr { position: sticky; top: 0; z-index: 2; }
        tfoot td { position: sticky; bottom: 0; z-index: 2; background-color: rgb(35, 122, 252) !important; color: white !important; }
        .alert { position: relative; z-index: 1000; }
        .error-message { color: #c82333; font-size: 12px; display: none; text-align: right; }
        .ql-container { background: #ffffff; border: 1px solid #ced4da; height: 200px; }
        .ql-editor { height: 200px; }
        .ql-toolbar { display: none !important; }
    </style>
    <script>
        function convert_data_to_upper(x) {
            x.value = x.value.toUpperCase();
        }

        function check_numeric(x) {
            var validChars = "-0123456789.";
            var i = 0;
            var numberOfDecimalPoints = 0;
            while (i < x.value.length) {
                if (validChars.indexOf(x.value.charAt(i)) == -1) {
                    x.value = x.value.substring(0, i);
                    return false;
                }
                if (".".indexOf(x.value.charAt(i)) != -1) {
                    numberOfDecimalPoints++;
                    if (numberOfDecimalPoints > 1) {
                        x.value = x.value.substring(0, i);
                        return false;
                    }
                }
                i++;
            }
        }

        function check_decimal(x) {
            var validChars = "0123456789.";
            var i = 0;
            var numberOfDecimalPoints = 0;
            while (i < x.value.length) {
                if (validChars.indexOf(x.value.charAt(i)) == -1) {
                    x.value = x.value.substring(0, i);
                    return false;
                }
                if (".".indexOf(x.value.charAt(i)) != -1) {
                    numberOfDecimalPoints++;
                    if (numberOfDecimalPoints > 1) {
                        x.value = x.value.substring(0, i);
                        return false;
                    }
                }
                i++;
            }
        }
    </script>
</head>
<body class="layout-fixed sidebar-expand-lg sidebar-mini bg-body-tertiary">
    <div class="app-wrapper">
        <?php include "./includes/sidebar.php"; ?>
        <?php include "./includes/navbar.php"; ?>
        <main class="app-main">
            <div class="app-content-header">
                <h4 class="text-primary">Create Proforma Invoice</h4>
            </div>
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
                                    <form id="proformaInvoiceForm" class="p-1">
                                        <div class="row mb-2">
                                            <div class="col-md-2 mb-3">
                                                <label for="proforma_sl_no" class="form-label">Proforma Invoice No <span class="text-danger">*</span></label>
                                                <input type="text" class="form-control form-control-sm" id="proforma_sl_no" name="proforma_sl_no" value="<?php echo htmlspecialchars($proforma_data['proforma_sl_no'] ?? ''); ?>" readonly>
                                            </div>
                                            <div class="col-md-2 mb-3">
                                                <label for="proforma_invoice_date" class="form-label">Invoice Date <span class="text-danger">*</span></label>
                                                <input type="date" class="form-control form-control-sm text-center" id="proforma_invoice_date" name="proforma_invoice_date" value="<?php echo $proforma_data['proforma_invoice_date'] ?? date('Y-m-d'); ?>" readonly>
                                            </div>
                                            <div class="col-md-4 mb-3">
                                                <label for="client_id" class="form-label">Client <span class="text-danger">*</span></label>
                                                <select class="form-select form-select-sm" id="client_id" name="client_id" disabled>
                                                    <option value="">Select Client</option>
                                                    <?php
                                                    $stmt = $conn->prepare("SELECT client_id, client_name FROM quotation_client_master");
                                                    $stmt->execute();
                                                    $result = $stmt->get_result();
                                                    while ($row = $result->fetch_assoc()) {
                                                        $selected = ($row['client_id'] == ($proforma_data['client_id'] ?? '')) ? 'selected' : '';
                                                        echo "<option value='" . htmlspecialchars($row['client_id']) . "' $selected>" . htmlspecialchars($row['client_name']) . "</option>";
                                                    }
                                                    $stmt->close();
                                                    ?>
                                                </select>
                                            </div>
                                            <div class="col-md-4 mb-3">
                                                <label for="site_id" class="form-label">Site <span class="text-danger">*</span></label>
                                                <select class="form-select form-select-sm" id="site_id" name="site_id" disabled>
                                                    <option value="">Select Site</option>
                                                    <?php
                                                    if ($proforma_data['client_id'] ?? false) {
                                                        $stmt = $conn->prepare("SELECT site_id, site_name FROM quotation_site_master WHERE client_id = ?");
                                                        $stmt->bind_param("i", $proforma_data['client_id']);
                                                        $stmt->execute();
                                                        $result = $stmt->get_result();
                                                        while ($row = $result->fetch_assoc()) {
                                                            $selected = ($row['site_id'] == ($proforma_data['site_id'] ?? '')) ? 'selected' : '';
                                                            echo "<option value='" . htmlspecialchars($row['site_id']) . "' $selected>" . htmlspecialchars($row['site_name']) . "</option>";
                                                        }
                                                        $stmt->close();
                                                    }
                                                    ?>
                                                </select>
                                            </div>
                                            <div class="col-md-3 mb-3">
                                                <label for="client_state_name" class="form-label">Client State Name</label>
                                                <input type="text" class="form-control form-control-sm" id="client_state_name" name="client_state_name" value="<?php echo htmlspecialchars($proforma_data['client_state_name'] ?? ''); ?>" readonly>
                                            </div>
                                            <div class="col-md-3 mb-3">
                                                <label for="client_state_code" class="form-label">Client State Code</label>
                                                <input type="text" class="form-control form-control-sm" id="client_state_code" name="client_state_code" value="<?php echo htmlspecialchars($proforma_data['client_state_code'] ?? ''); ?>" readonly>
                                            </div>
                                            <div class="col-md-3 mb-3">
                                                <label for="client_gstin" class="form-label">Client GSTIN</label>
                                                <input type="text" class="form-control form-control-sm" id="client_gstin" name="client_gstin" value="<?php echo htmlspecialchars($proforma_data['client_gstin'] ?? ''); ?>" readonly>
                                            </div>
                                            <div class="col-md-3 mb-3">
                                                <label for="our_quotation_dated" class="form-label">Quotation Dated</label>
                                                <input type="date" class="form-control form-control-sm text-center" id="our_quotation_dated" name="our_quotation_dated" value="<?php echo $proforma_data['our_quotation_dated'] ?? ''; ?>" readonly>
                                            </div>
                                            <div class="col-md-3 mb-3">
                                                <label for="work_order_no" class="form-label">Work Order No</label>
                                                <input type="text" class="form-control form-control-sm" id="work_order_no" name="work_order_no" value="<?php echo htmlspecialchars($proforma_data['work_order_no'] ?? ''); ?>" readonly>
                                            </div>
                                            <div class="col-md-3 mb-3">
                                                <label for="work_order_date" class="form-label">Work Order Date</label>
                                                <input type="date" class="form-control form-control-sm text-center" id="work_order_date" name="work_order_date" value="<?php echo $proforma_data['work_order_date'] ?? ''; ?>" readonly>
                                            </div>
                                            <div class="col-md-3 mb-3">
                                                <label for="bank_master_id" class="form-label">Bank Details</label>
                                                <select class="form-select form-select-sm" id="bank_master_id" name="bank_master_id" disabled>
                                                    <option value="">Select Bank</option>
                                                    <?php
                                                    $stmt = $conn->prepare("SELECT bank_master_id, bank_name FROM bank_master");
                                                    $stmt->execute();
                                                    $result = $stmt->get_result();
                                                    while ($row = $result->fetch_assoc()) {
                                                        $selected = ($row['bank_master_id'] == ($proforma_data['bank_master_id'] ?? '')) ? 'selected' : '';
                                                        echo "<option value='" . htmlspecialchars($row['bank_master_id']) . "' $selected>" . htmlspecialchars($row['bank_name']) . "</option>";
                                                    }
                                                    $stmt->close();
                                                    ?>
                                                </select>
                                            </div>
                                            <div class="col-md-3 mb-3">
                                                <label for="request_advance" class="form-label">Request Advance</label>
                                                <input type="text" class="form-control form-control-sm" id="request_advance" name="request_advance" value="<?php echo htmlspecialchars($proforma_data['request_advance'] ?? ''); ?>" readonly>
                                            </div>
                                        </div>
                                        <h5>Invoice Details</h5>
                                        <div class="table-container">
                                            <table id="invoiceDetailsTable">
                                                <thead>
                                                    <tr>
                                                        <th style="width:5% !important;">#</th>
                                                        <th style="width:15% !important;">HSN Code</th>
                                                        <th style="width:50% !important;">Description of Service</th>
                                                        <th style="width:30% !important;">Amount</th>
                                                    </tr>
                                                </thead>
                                                <tbody id="dynamicRows">
                                                    <?php foreach ($proforma_details as $index => $detail): ?>
                                                        <tr class="dynamic-row">
                                                            <td class="row-number text-center"><?php echo $index + 1; ?></td>
                                                            <td><input type="text" style="font-size:11.5px !important; text-align:center;" class="hsn_code" name="hsn_code[]" value="<?php echo htmlspecialchars($detail['hsn_code']); ?>" readonly></td>
                                                            <td><input type="text" style="font-size:11.5px !important;" class="description_of_service" name="description_of_service[]" value="<?php echo htmlspecialchars($detail['description_of_service']); ?>" readonly></td>
                                                            <td><input type="text" style="font-size:11.5px !important; text-align:right;" step="0.01" class="amount" name="amount[]" value="<?php echo htmlspecialchars($detail['amount']); ?>" readonly></td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                    <?php if (empty($proforma_details)): ?>
                                                        <tr class="dynamic-row">
                                                            <td class="row-number text-center">1</td>
                                                            <td><input type="text" style="font-size:11.5px !important;" class="hsn_code" name="hsn_code[]" readonly></td>
                                                            <td><input type="text" style="font-size:11.5px !important;" class="description_of_service" name="description_of_service[]" readonly></td>
                                                            <td><input type="text" style="font-size:11.5px !important; text-align:right;" step="0.01" class="amount" name="amount[]" readonly></td>
                                                        </tr>
                                                    <?php endif; ?>
                                                </tbody>
                                                <tbody>
                                                    <tr class="grand-total">
                                                        <td colspan="3" style="font-size:14px !important; text-align:right !important;">Total</td>
                                                        <td><input type="text" style="font-size:11px !important; text-align:right;" step="0.01" id="total_amount" name="total_amount" value="<?php echo htmlspecialchars($proforma_data['grand_total_amount'] ?? '0.00'); ?>" readonly></td>
                                                    </tr>
                                                    <tr>
                                                        <td colspan="3" style="font-size:14px !important; text-align:right !important;">SGST</td>
                                                        <td class="d-flex">
                                                            <input type="text" style="width:30%;font-size:11px !important; text-align:right;" step="0.01" id="sgst_persentage" name="sgst_persentage" value="<?php echo htmlspecialchars($proforma_data['sgst_persentage'] ?? '0.00'); ?>" readonly>
                                                            <span style="padding: 2px 5px;">%</span>
                                                            <input type="text" style="font-size:11px !important; text-align:right;" step="0.01" id="sgst_amount" name="sgst_amount" value="<?php echo htmlspecialchars($proforma_data['sgst_amount'] ?? '0.00'); ?>" readonly>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td colspan="3" style="font-size:14px !important; text-align:right !important;">CGST</td>
                                                        <td class="d-flex">
                                                            <input type="text" style="width:30%;font-size:11px !important; text-align:right;" step="0.01" id="cgst_persentage" name="cgst_persentage" value="<?php echo htmlspecialchars($proforma_data['cgst_persentage'] ?? '0.00'); ?>" readonly>
                                                            <span style="padding: 2px 5px;">%</span>
                                                            <input type="text" style="font-size:11px !important; text-align:right;" step="0.01" id="cgst_amount" name="cgst_amount" value="<?php echo htmlspecialchars($proforma_data['cgst_amount'] ?? '0.00'); ?>" readonly>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td colspan="3" style="font-size:14px !important; text-align:right !important;">IGST</td>
                                                        <td class="d-flex">
                                                            <input type="text" style="width:30%;font-size:11px !important; text-align:right;" step="0.01" id="igst_persentage" name="igst_persentage" value="<?php echo htmlspecialchars($proforma_data['igst_persentage'] ?? '0.00'); ?>" readonly>
                                                            <span style="padding: 2px 5px;">%</span>
                                                            <input type="text" style="font-size:11px !important; text-align:right;" step="0.01" id="igst_amount" name="igst_amount" value="<?php echo htmlspecialchars($proforma_data['igst_amount'] ?? '0.00'); ?>" readonly>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td colspan="3" style="font-size:14px !important; text-align:right !important;">ITDS</td>
                                                        <td class="d-flex">
                                                            <input type="text" style="width:30%;font-size:11px !important; text-align:right;" step="0.01" id="itds_persentage" name="itds_persentage" value="<?php echo htmlspecialchars($proforma_data['itds_persentage'] ?? '0.00'); ?>" readonly>
                                                            <span style="padding: 2px 5px;">%</span>
                                                            <input type="text" style="font-size:11px !important; text-align:right;" step="0.01" id="itds_applicable" name="itds_applicable" value="<?php echo htmlspecialchars($proforma_data['itds_applicable'] ?? '0.00'); ?>" readonly>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td colspan="3" style="font-size:14px !important; text-align:right !important;">Grand Total</td>
                                                        <td><input type="text" style="font-size:11px !important; text-align:right;" step="0.01" id="grand_total_amount" name="grand_total_amount" value="<?php echo htmlspecialchars($proforma_data['grand_total_amount'] ?? '0.00'); ?>" readonly></td>
                                                    </tr>
                                                </tbody>
                                            </table>
                                        </div>
                                        <div id="note_description">
                                            <label for="note" class="form-label">Important Notes: <span class="text-danger">*</span></label>
                                            <div class="row note-row">
                                                <div class="col-md-12 mb-3">
                                                    <div id="notes_editor" class="form-control form-control-sm"></div>
                                                    <textarea class="form-control form-control-sm note required" name="note" id="note" style="display:none;" readonly><?php echo htmlspecialchars($note_details); ?></textarea>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="d-flex justify-content-center">
                                            <a href="proforma_invoice_update.php?id=<?= $proforma_invoice_id; ?>" class="btn btn-warning text-center">Update</a>
                                             
                                            <a href="proforma_invoice_print.php?id=<?= $proforma_invoice_id; ?>" target="_blank" class="btn btn-warning text-center">Print</a>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </main>
        </div>
        <?php include "./plugins/footer_links.php"; ?>
        <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
        <script src="https://cdn.quilljs.com/1.3.6/quill.min.js"></script>
        <script>
            $(document).ready(function() {
                // Initialize Quill for notes (read-only)
                var notesQuill = new Quill('#notes_editor', {
                    theme: 'snow',
                    modules: {
                        toolbar: false
                    },
                    readOnly: true
                });
                // Set initial content
                var notesContent = $('#note').val();
                if (notesContent) {
                    notesQuill.root.innerHTML = notesContent;
                }

                // Auto-dismiss alerts after 5 seconds
                setTimeout(function() {
                    $('.alert').alert('close');
                }, 5000);
            });
        </script>
</body>
</html>