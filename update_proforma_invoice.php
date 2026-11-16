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

// Get proforma_invoice_id from query parameter
$proforma_invoice_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$invoice = null;
$details = [];

if ($proforma_invoice_id > 0) {
    // Fetch invoice data. State / GSTIN come from the invoice itself (pi.*), as saved.
    $stmt = $conn->prepare("
        SELECT pi.*, qcm.client_name, qcm.contact_person_name, qcm.contact_no, qcm.address,
               sm.site_name, CONCAT('Address 1: ', sm.site_address_line1, ', Address 2:  ', sm.site_address_line2) AS site_address
        FROM proforma_invoice pi
        LEFT JOIN quotation_client_master qcm ON pi.client_id = qcm.client_id
        LEFT JOIN quotation_site_master sm ON pi.site_id = sm.site_id
        WHERE pi.proforma_invoice_id = ?
    ");
    $stmt->bind_param("i", $proforma_invoice_id);
    $stmt->execute();
    $invoice = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($invoice) {
        // Fetch invoice details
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
    } else {
        $_SESSION['alert_message'] = "Proforma invoice not found.";
        $_SESSION['alert_type'] = "danger";
        header("Location: report_proforma_invoice.php");
        exit;
    }
} else {
    $_SESSION['alert_message'] = "Invalid proforma invoice ID.";
    $_SESSION['alert_type'] = "danger";
    header("Location: report_proforma_invoice.php");
    exit;
}

if (isset($_POST['submit'])) {
    // Values go through prepared statements, so they are not run through real_escape_string
    // (that stored a literal backslash before every quote, e.g. in the notes HTML).
    try {
        $conn->begin_transaction();

        $proforma_sl_no = htmlspecialchars(trim($_POST['proforma_sl_no']));
        $proforma_invoice_date = $_POST['proforma_invoice_date'];
        $client_id = (int)$_POST['client_id'];
        $site_id = (int)$_POST['site_id'];
        $client_state_name = htmlspecialchars(trim($_POST['client_state_name']));
        $client_state_code = htmlspecialchars(trim($_POST['client_state_code']));
        $client_gstin = htmlspecialchars(trim($_POST['client_gstin']));
        $our_quotation_dated = $_POST['our_quotation_dated'];
        $work_order_no = htmlspecialchars(trim($_POST['work_order_no']));
        $work_order_date = $_POST['work_order_date'];
        $sgst_persentage = (float)$_POST['sgst_persentage'];
        $sgst_amount = (float)$_POST['sgst_amount'];
        $cgst_persentage = (float)$_POST['cgst_persentage'];
        $cgst_amount = (float)$_POST['cgst_amount'];
        $igst_persentage = (float)$_POST['igst_persentage'];
        $igst_amount = (float)$_POST['igst_amount'];
        $itds_persentage = (float)$_POST['itds_persentage'];
        $grand_total_amount = (float)$_POST['grand_total_amount'];
        $bank_master_id = (int)$_POST['bank_master_id'];
        $note = trim($_POST['note']);
        $grand_total_amount_word = trim($_POST['grand_total_amount_word']);
        // Update proforma_invoice
        $stmt = $conn->prepare("
            UPDATE proforma_invoice
            SET proforma_sl_no = ?, proforma_invoice_date = ?, client_id = ?, site_id = ?,
                client_state_name = ?, client_state_code = ?, client_gstin = ?,
                our_quotation_dated = ?, work_order_no = ?, work_order_date = ?,
                sgst_persentage = ?, sgst_amount = ?, cgst_persentage = ?, cgst_amount = ?,
                igst_persentage = ?, igst_amount = ?, itds_persentage = ?,
                grand_total_amount = ?, bank_master_id = ?, note = ?, grand_total_amount_word = ?
            WHERE proforma_invoice_id = ?
        ");
        $stmt->bind_param(
            "ssiissssssddddddddissi",
            $proforma_sl_no, $proforma_invoice_date, $client_id, $site_id,
            $client_state_name, $client_state_code, $client_gstin,
            $our_quotation_dated, $work_order_no, $work_order_date,
            $sgst_persentage, $sgst_amount, $cgst_persentage, $cgst_amount,
            $igst_persentage, $igst_amount, $itds_persentage,
            $grand_total_amount, $bank_master_id, $note, $grand_total_amount_word, $proforma_invoice_id
        );
        if (!$stmt->execute()) {
            throw new Exception("Failed to update proforma_invoice: " . $conn->error);
        }
        $stmt->close();

        // Delete existing proforma_invoice_details
        $stmt = $conn->prepare("DELETE FROM proforma_invoice_details WHERE proforma_invoice_id = ?");
        $stmt->bind_param("i", $proforma_invoice_id);
        if (!$stmt->execute()) {
            throw new Exception("Failed to delete existing proforma_invoice_details: " . $conn->error);
        }
        $stmt->close();

        // Insert new proforma_invoice_details
        if (!empty($_POST['hsn_code'])) {
            foreach ($_POST['hsn_code'] as $index => $hsn_code) {
                $hsn_code = htmlspecialchars(trim($hsn_code));
                $description_of_service = htmlspecialchars(trim($_POST['description_of_service'][$index]));
                $amount = (float)str_replace(',', '', $_POST['amount'][$index]);
                $sl_no = $index + 1;

                $stmt = $conn->prepare("
                    INSERT INTO proforma_invoice_details
                    (proforma_invoice_id, sl_no, hsn_code, description_of_service, amount)
                    VALUES (?, ?, ?, ?, ?)
                ");
                $stmt->bind_param("iissd", $proforma_invoice_id, $sl_no, $hsn_code, $description_of_service, $amount);
                if (!$stmt->execute()) {
                    throw new Exception("Failed to insert proforma_invoice_details: " . $conn->error);
                }
                $stmt->close();
            }
        }

        $conn->commit();
        // Like work_order_details.php: after saving, back to the invoice in view mode.
        $_SESSION['alert_message'] = "Proforma invoice updated successfully!";
        $_SESSION['alert_type'] = "success";
        header("Location: view_proforma_invoice.php?id=" . $proforma_invoice_id);
        exit;
    } catch (Throwable $e) {
        $conn->rollback();
        app_log_exception($e);
        $_SESSION['alert_message'] = "The proforma invoice could not be updated. Please try again.";
        $_SESSION['alert_type'] = "danger";
        header("Location: update_proforma_invoice.php?id=" . $proforma_invoice_id);
        exit;
    }
}

// Text is stored HTML-escaped; decode first so it isn't escaped twice in the inputs.
$h = function ($v) {
    return htmlspecialchars(html_entity_decode((string)$v, ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8');
};
// <input type="date"> value, blank for empty or zero dates
$dv = function ($v) {
    return ($v && $v !== '0000-00-00') ? htmlspecialchars($v) : '';
};
$n2 = function ($v) {
    return number_format((float)$v, 2, '.', '');
};
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Update Proforma Invoice</title>
    <?php include "./plugins/header_links.php"; ?>
    <link href="https://cdn.quilljs.com/1.3.6/quill.snow.css" rel="stylesheet">
    <link rel="stylesheet" href="./dist/css/proforma_invoice.css?v=<?= filemtime(__DIR__ . '/dist/css/proforma_invoice.css') ?>">
    <script>
        function convert_data_to_upper(x) {
            x.value = x.value.toUpperCase();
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
                                    <div class="editing-status-bar">
                                        <div class="editing-badge"><i class="fa-regular fa-pen-to-square"></i> EDITING PROFORMA INVOICE</div>
                                    </div>
                                    <form id="proformaInvoiceForm" method="POST" action="" class="bg-secondary-subtle p-2" autocomplete="off">

                                        <!-- Invoice / client / site details -->
                                        <table class="header-info-table mb-2">
                                            <tbody>
                                                <tr>
                                                    <td class="label-cell">Proforma Invoice No <span class="text-danger">*</span></td>
                                                    <td class="input-cell"><input type="text" class="form-control form-control-sm" id="proforma_sl_no" name="proforma_sl_no" value="<?php echo htmlspecialchars((string)$invoice['proforma_sl_no']); ?>" readonly required></td>
                                                    <td class="label-cell">Client <span class="text-danger">*</span></td>
                                                    <td class="input-cell">
                                                        <select class="form-select form-select-sm" id="client_id" name="client_id" required>
                                                            <option value="">Select Client</option>
                                                            <?php
                                                            $stmt = $conn->prepare("SELECT client_id, client_name FROM quotation_client_master ORDER BY client_name ASC");
                                                            $stmt->execute();
                                                            $result = $stmt->get_result();
                                                            while ($row = $result->fetch_assoc()) {
                                                                $selected = ($row['client_id'] == $invoice['client_id']) ? 'selected' : '';
                                                                echo "<option value='" . htmlspecialchars($row['client_id']) . "' $selected>" . htmlspecialchars($row['client_name']) . "</option>";
                                                            }
                                                            $stmt->close();
                                                            ?>
                                                        </select>
                                                    </td>
                                                    <td class="label-cell">Contact Person</td>
                                                    <td class="input-cell"><input type="text" class="form-control form-control-sm" id="contact_person_name" name="contact_person_name" value="<?php echo htmlspecialchars((string)$invoice['contact_person_name']); ?>" readonly tabindex="-1"></td>
                                                </tr>
                                                <tr>
                                                    <td class="label-cell">Invoice Date <span class="text-danger">*</span></td>
                                                    <td class="input-cell"><input type="date" class="form-control form-control-sm text-start" id="proforma_invoice_date" name="proforma_invoice_date" value="<?php echo $dv($invoice['proforma_invoice_date']); ?>" required></td>
                                                    <td class="label-cell">Site <span class="text-danger">*</span></td>
                                                    <td class="input-cell">
                                                        <select class="form-select form-select-sm" id="site_id" name="site_id" required>
                                                            <option value="">Select Site</option>
                                                            <?php
                                                            $stmt = $conn->prepare("SELECT site_id, site_name FROM quotation_site_master WHERE client_id = ?");
                                                            $stmt->bind_param("i", $invoice['client_id']);
                                                            $stmt->execute();
                                                            $result = $stmt->get_result();
                                                            while ($row = $result->fetch_assoc()) {
                                                                $selected = ($row['site_id'] == $invoice['site_id']) ? 'selected' : '';
                                                                echo "<option value='" . htmlspecialchars($row['site_id']) . "' $selected>" . htmlspecialchars($row['site_name']) . "</option>";
                                                            }
                                                            $stmt->close();
                                                            ?>
                                                        </select>
                                                    </td>
                                                    <td class="label-cell">Contact No</td>
                                                    <td class="input-cell"><input type="text" class="form-control form-control-sm" id="contact_no" name="contact_no" value="<?php echo htmlspecialchars((string)$invoice['contact_no']); ?>" readonly tabindex="-1"></td>
                                                </tr>
                                                <tr>
                                                    <td class="label-cell">Work Order No</td>
                                                    <td class="input-cell"><input type="text" class="form-control form-control-sm" id="work_order_no" name="work_order_no" value="<?php echo htmlspecialchars((string)$invoice['work_order_no']); ?>" oninput="convert_data_to_upper(this);"></td>
                                                    <td class="label-cell">Client GSTIN</td>
                                                    <td class="input-cell"><input type="text" class="form-control form-control-sm" id="client_gstin" name="client_gstin" value="<?php echo htmlspecialchars((string)$invoice['client_gstin']); ?>" readonly tabindex="-1"></td>
                                                    <td class="label-cell">Client State</td>
                                                    <td class="input-cell"><input type="text" class="form-control form-control-sm" id="client_state_name" name="client_state_name" value="<?php echo htmlspecialchars((string)$invoice['client_state_name']); ?>" readonly tabindex="-1"></td>
                                                </tr>
                                                <tr>
                                                    <td class="label-cell">Work Order Date</td>
                                                    <td class="input-cell"><input type="date" class="form-control form-control-sm text-start" id="work_order_date" name="work_order_date" value="<?php echo $dv($invoice['work_order_date']); ?>"></td>
                                                    <td class="label-cell">Quotation Dated</td>
                                                    <td class="input-cell"><input type="date" class="form-control form-control-sm text-start" id="our_quotation_dated" name="our_quotation_dated" value="<?php echo $dv($invoice['our_quotation_dated']); ?>"></td>
                                                    <td class="label-cell">State Code</td>
                                                    <td class="input-cell"><input type="text" class="form-control form-control-sm" id="client_state_code" name="client_state_code" value="<?php echo htmlspecialchars((string)$invoice['client_state_code']); ?>" readonly tabindex="-1"></td>
                                                </tr>
                                                <tr>
                                                    <td class="label-cell">Bank Details</td>
                                                    <td class="input-cell">
                                                        <select class="form-select form-select-sm" id="bank_master_id" name="bank_master_id">
                                                            <option value="">Select Bank</option>
                                                            <?php
                                                            $stmt = $conn->prepare("SELECT bank_master_id, bank_name FROM bank_master");
                                                            $stmt->execute();
                                                            $result = $stmt->get_result();
                                                            while ($row = $result->fetch_assoc()) {
                                                                $selected = ($row['bank_master_id'] == $invoice['bank_master_id']) ? 'selected' : '';
                                                                echo "<option value='" . htmlspecialchars($row['bank_master_id']) . "' $selected>" . htmlspecialchars($row['bank_name']) . "</option>";
                                                            }
                                                            $stmt->close();
                                                            ?>
                                                        </select>
                                                    </td>
                                                    <td class="label-cell">Client Address</td>
                                                    <td class="input-cell" colspan="3"><input type="text" class="form-control form-control-sm" id="address" name="address" value="<?php echo htmlspecialchars((string)$invoice['address']); ?>" readonly tabindex="-1"></td>
                                                </tr>
                                                <tr>
                                                    <td class="blank-cell"></td>
                                                    <td class="blank-cell"></td>
                                                    <td class="label-cell">Site Address</td>
                                                    <td class="input-cell" colspan="3"><input type="text" class="form-control form-control-sm" id="site_address" name="site_address" value="<?php echo htmlspecialchars((string)$invoice['site_address']); ?>" readonly tabindex="-1"></td>
                                                </tr>
                                            </tbody>
                                        </table>

                                        <!-- Details -->
                                        <h5>Proforma Invoice Details</h5>
                                        <div class="table-container">
                                            <table id="invoiceDetailsTable">
                                                <thead>
                                                    <tr>
                                                        <th style="width:5%;">#</th>
                                                        <th style="width:15%;">HSN Code</th>
                                                        <th style="width:52%;">Description of Service</th>
                                                        <th style="width:22%;">Amount (Rs.)</th>
                                                        <th style="width:6%;"></th>
                                                    </tr>
                                                </thead>
                                                <tbody id="dynamicRows">
                                                    <?php foreach ($details ?: [['hsn_code' => '', 'description_of_service' => '', 'amount' => null]] as $index => $detail): ?>
                                                        <tr class="dynamic-row">
                                                            <td class="row-number text-center"><?php echo $index + 1; ?></td>
                                                            <td><input type="text" class="hsn_code text-center" name="hsn_code[]" value="<?php echo htmlspecialchars((string)$detail['hsn_code']); ?>" oninput="convert_data_to_upper(this);" required></td>
                                                            <td><input type="text" class="description_of_service" name="description_of_service[]" value="<?php echo htmlspecialchars((string)$detail['description_of_service']); ?>" oninput="convert_data_to_upper(this);" required></td>
                                                            <td><input type="text" class="amount" name="amount[]" value="<?php echo $detail['amount'] === null ? '' : $n2($detail['amount']); ?>" oninput="check_decimal(this);" required></td>
                                                            <td class="action-cell"><button type="button" class="btn-remove" title="Remove row"><i class="fa-regular fa-trash-can"></i></button></td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                                <tbody>
                                                    <tr>
                                                        <td colspan="3" class="summary-label">Total</td>
                                                        <td><input type="text" class="num" id="total_amount" name="total_amount" readonly tabindex="-1"></td>
                                                        <td></td>
                                                    </tr>
                                                    <?php foreach (['sgst' => 'SGST', 'cgst' => 'CGST', 'igst' => 'IGST'] as $tax => $label): ?>
                                                        <tr>
                                                            <td colspan="3" class="gst-label">
                                                                <span class="gst-inline-label">
                                                                    <input type="text" id="<?= $tax ?>_persentage" name="<?= $tax ?>_persentage" value="<?php echo $n2($invoice[$tax . '_persentage']); ?>" oninput="check_decimal(this);" required>
                                                                    <span class="gst-suffix">% <?= $label ?></span>
                                                                </span>
                                                            </td>
                                                            <td><input type="text" class="num" id="<?= $tax ?>_amount" name="<?= $tax ?>_amount" value="<?php echo $n2($invoice[$tax . '_amount']); ?>" readonly tabindex="-1"></td>
                                                            <td></td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                    <tr class="grand-total">
                                                        <td colspan="3" style="text-align:right !important;">GRAND TOTAL</td>
                                                        <td><input type="text" class="num" id="grand_total_amount" name="grand_total_amount" value="<?php echo $n2($invoice['grand_total_amount']); ?>" readonly tabindex="-1"></td>
                                                        <td></td>
                                                    </tr>
                                                    <tr>
                                                        <td colspan="3" class="words-cell"><input type="text" id="grand_total_amount_word" name="grand_total_amount_word" value="<?php echo htmlspecialchars((string)$invoice['grand_total_amount_word']); ?>" readonly tabindex="-1"></td>
                                                        <td style="text-align:right; font-size:13px !important; font-weight:600;">E &amp; O.E.</td>
                                                        <td></td>
                                                    </tr>
                                                </tbody>
                                            </table>
                                        </div>
                                        <div class="text-end mt-2 mb-3">
                                            <button type="button" id="addRow" class="btn btn-success action-btn"><i class="fa-solid fa-plus"></i> Add Item</button>
                                        </div>

                                        <!-- ITDS / advance request -->
                                        <div class="col-md-12 mb-3 bg-white p-2 border rounded">
                                            <label class="form-label">ITDS &amp; Advance Request</label>
                                            <table class="itds-table">
                                                <tbody>
                                                    <tr>
                                                        <td class="label-cell" style="width:22%;">ITDS applicable is Rs.</td>
                                                        <td style="width:16%;"><input type="text" id="itds_applicable" readonly tabindex="-1"></td>
                                                        <td class="unit">/-&nbsp; i.e. @</td>
                                                        <td style="width:9%;"><input type="text" id="itds_persentage" name="itds_persentage" value="<?php echo $n2($invoice['itds_persentage']); ?>" oninput="check_decimal(this);"></td>
                                                        <td class="unit">% on Rs.</td>
                                                        <td style="width:16%;"><input type="text" id="itds_amount" name="itds_amount" readonly tabindex="-1"></td>
                                                        <td></td>
                                                    </tr>
                                                    <tr>
                                                        <td class="label-cell">Request for Advance vide RTGS / Cheque for Rs.</td>
                                                        <td><input type="text" id="request_advance_rs" readonly tabindex="-1"></td>
                                                        <td class="unit">/-&nbsp; after ITDS Rs.</td>
                                                        <td colspan="2"><input type="text" id="request_advance_itds" readonly tabindex="-1"></td>
                                                        <td class="unit" colspan="2">/-</td>
                                                    </tr>
                                                </tbody>
                                            </table>
                                        </div>

                                        <!-- Notes -->
                                        <div class="col-md-12 mb-3 bg-white p-2 border rounded" id="note_description">
                                            <label for="note" class="form-label">Notes <span class="text-danger">*</span></label>
                                            <div id="notes_editor" class="form-control form-control-sm"></div>
                                            <textarea class="form-control form-control-sm note required" name="note" id="note" style="display:none;" required><?php echo htmlspecialchars((string)$invoice['note']); ?></textarea>
                                        </div>

                                        <!-- Fixed footer: totals + Cancel / Update (same bar as work_order_details.php edit mode) -->
                                        <div class="form-footer-actions mt-2 mb-2">
                                            <div class="grand-total-summary">
                                                <span>Grand Total (Rs.): <span class="value" id="footerGrandTotal">0.00</span></span>
                                                <span>Total Items: <span class="value" id="footerItems"><?php echo max(1, count($details)); ?></span></span>
                                                <span id="changeStatusMsg" class="change-status-badge status-idle">No changes made</span>
                                            </div>
                                            <div class="form-footer-buttons">
                                                <a href="view_proforma_invoice.php?id=<?= $proforma_invoice_id ?>" id="cancelEditBtn" class="btn btn-secondary action-btn"><i class="fa-solid fa-xmark"></i> Cancel</a>
                                                <button type="submit" name="submit" class="btn btn-success action-btn"><i class="fa-solid fa-check"></i> Update Proforma Invoice</button>
                                            </div>
                                        </div>
                                    </form>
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
        <script src="https://cdn.quilljs.com/1.3.6/quill.min.js"></script>
        <script>

        function numberToWords(number) {
            const ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten',
                        'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
            const tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
            const thousands = ['', 'Thousand', 'Lakh', 'Crore'];

            if (number === 0 || number === 0.0) return 'Zero';

            if (number < 0) return 'Negative ' + numberToWords(-number);

            let words = '';
            let wholeNumber = Math.floor(number);
            let decimal = Math.round((number - wholeNumber) * 100); // Paise

            if (wholeNumber === 0) {
                words = 'Zero';
            } else {
                let numStr = wholeNumber.toString();
                let chunks = [];

                // Split into chunks (Indian numbering system: last 3 digits, then pairs of 2)
                chunks.push(numStr.slice(-3)); // Last 3 digits (hundreds)
                numStr = numStr.slice(0, -3);
                while (numStr.length > 0) {
                    chunks.push(numStr.slice(-2)); // Pairs of 2 digits
                    numStr = numStr.slice(0, -2);
                }
                chunks = chunks.reverse(); // Process from highest to lowest

                // Process each chunk
                for (let i = 0; i < chunks.length; i++) {
                    let chunk = parseInt(chunks[i]) || 0;
                    if (chunk > 0) {
                        let chunkWords = '';
                        let chunkIndex = chunks.length - 1 - i; // Determine thousand/lakh/crore

                        if (chunkIndex === 0) {
                            // Handle hundreds (last 3 digits)
                            if (chunk >= 100) {
                                chunkWords += ones[Math.floor(chunk / 100)] + ' Hundred';
                                chunk %= 100;
                                if (chunk > 0) chunkWords += ' ';
                            }
                            if (chunk >= 20) {
                                chunkWords += tens[Math.floor(chunk / 10)];
                                chunk %= 10;
                                if (chunk > 0) chunkWords += ' ';
                            }
                            if (chunk > 0 && chunk < 20) {
                                chunkWords += ones[chunk];
                            }
                        } else {
                            // Handle thousands, lakhs, crores
                            if (chunk >= 20) {
                                chunkWords += tens[Math.floor(chunk / 10)];
                                chunk %= 10;
                                if (chunk > 0) chunkWords += ' ';
                            }
                            if (chunk > 0 && chunk < 20) {
                                chunkWords += ones[chunk];
                            }
                        }
                        if (chunkWords) {
                            // Chunks run from the largest (crore/lakh) down, so append in that order.
                            words += (words ? ' ' : '') + chunkWords + (thousands[chunkIndex] ? ' ' + thousands[chunkIndex] : '');
                        }
                    }
                }
            }

            words = words.trim();
            if (!words) words = 'Zero';
            words += ' Rupees';

            // Always include paise, even if zero
            let paiseWords = '';
            if (decimal >= 20) {
                paiseWords += tens[Math.floor(decimal / 10)];
                decimal %= 10;
                if (decimal > 0) paiseWords += ' ';
            }
            if (decimal > 0) {
                paiseWords += ones[decimal];
            } else if (!paiseWords) {
                paiseWords = 'Zero'; // Explicitly state "Zero" for paise
            }
            words += ' and ' + paiseWords.trim() + ' Paise';

            return words.trim() + ' Only';
        }

            $(document).ready(function() {
                var formChanged = false;
                var trackChanges = false;   // turned on once the saved values are loaded
                function markChanged() {
                    if (formChanged || !trackChanges) return;
                    formChanged = true;
                    $('#changeStatusMsg').html('<i class="fa-solid fa-circle-exclamation"></i> Unsaved changes')
                        .removeClass('status-idle').addClass('status-changed');
                }

                // Initialize Quill for notes, with the saved notes
                var notesQuill = new Quill('#notes_editor', {
                    theme: 'snow',
                    modules: {
                        toolbar: [
                            ['bold', 'italic', 'underline'],
                            [{ 'list': 'ordered' }, { 'list': 'bullet' }]
                        ]
                    }
                });
                // Through Quill's converter: plain saved text like "... - <b>No</b>" stays on one line
                // (assigning root.innerHTML split it), and "silent" so loading isn't an edit.
                notesQuill.setContents(notesQuill.clipboard.convert($('#note').val()), 'silent');
                notesQuill.on('text-change', function(delta, old, source) {
                    $('#note').val(notesQuill.root.innerHTML);
                    if (source === 'user') markChanged();
                });

                // Any edit by the user flips the footer badge to "Unsaved changes"
                $('#proformaInvoiceForm').on('input change', 'input, select', function(e) {
                    if (e.originalEvent) markChanged();
                });

                // Cancel: confirm before throwing away edits
                $('#cancelEditBtn').on('click', function(e) {
                    if (!formChanged) return;
                    e.preventDefault();
                    var href = this.href;
                    Swal.fire({
                        title: 'Discard your changes?',
                        text: 'The changes you made to this proforma invoice will not be saved.',
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonColor: '#d33',
                        confirmButtonText: 'Discard',
                        cancelButtonText: 'Keep editing'
                    }).then(function(result) {
                        if (result.isConfirmed) {
                            window.location.href = href;
                        }
                    });
                });

                // Auto-dismiss alerts after 5 seconds
                setTimeout(function() {
                    $('.alert').alert('close');
                }, 5000);

                // Fetch client details based on client selection
                $('#client_id').change(function() {
                    var client_id = $(this).val();
                    if (client_id) {
                        $.ajax({
                            url: 'get_client_details.php',
                            type: 'POST',
                            data: { client_id: client_id },
                            dataType: 'json',
                            success: function(data) {
                                $('#contact_person_name').val(data.contact_person_name || '');
                                $('#contact_no').val(data.contact_no || '');
                                $('#address').val(data.address || '');
                                $('#client_state_name').val(data.client_state_name || '');
                                $('#client_state_code').val(data.client_state_code || '');
                                $('#client_gstin').val(data.client_gstin || '');
                                // Fetch sites for the selected client
                                $.ajax({
                                    url: 'quotation_get_sites.php',
                                    type: 'POST',
                                    data: { client_id: client_id },
                                    dataType: 'json',
                                    success: function(data) {
                                        $('#site_id').html('<option value="">Select Site</option>');
                                        $.each(data, function(index, site) {
                                            $('#site_id').append($('<option>').val(site.site_id).text(site.site_name));
                                        });
                                        $('#site_address').val('');
                                    }
                                });
                            },
                            error: function() {
                                $('#contact_person_name, #contact_no, #address, #client_state_name, #client_state_code, #client_gstin, #site_address').val('');
                                $('#site_id').html('<option value="">Select Site</option>');
                            }
                        });
                    } else {
                        $('#contact_person_name, #contact_no, #address, #client_state_name, #client_state_code, #client_gstin, #site_address').val('');
                        $('#site_id').html('<option value="">Select Site</option>');
                    }
                });

                // Fetch site address based on site selection
                $('#site_id').change(function() {
                    var site_id = $(this).val();
                    if (site_id) {
                        $.ajax({
                            url: 'get_site_details.php',
                            type: 'POST',
                            data: { site_id: site_id },
                            dataType: 'json',
                            success: function(data) {
                                $('#site_address').val(data.site_address || '');
                            },
                            error: function() {
                                $('#site_address').val('');
                            }
                        });
                    } else {
                        $('#site_address').val('');
                    }
                });

                // Update row numbers
                function updateRowNumbers() {
                    $('.dynamic-row').each(function(index) {
                        $(this).find('.row-number').text(index + 1);
                    });
                    $('#footerItems').text($('.dynamic-row').length);
                }

                // Add new row
                $('#addRow').click(function() {
                    var row = $('.dynamic-row').first().clone();
                    row.find('input').val('');
                    $('#dynamicRows').append(row);
                    updateRowNumbers();
                    updateTotals();
                    markChanged();
                });

                // Remove row
                $(document).on('click', '.dynamic-row .btn-remove', function() {
                    if ($('.dynamic-row').length > 1) {
                        $(this).closest('.dynamic-row').remove();
                        updateRowNumbers();
                        updateTotals();
                        markChanged();
                    }
                });

                // Update totals on input
                function updateTotals() {
                    var total_amount = 0;
                    $('.dynamic-row').each(function() {
                        total_amount += parseFloat($(this).find('.amount').val()) || 0;
                    });
                    $('#total_amount').val(total_amount.toFixed(2));
                    updateTaxes();
                }

                // Update taxes and grand total
                function updateTaxes() {
                    var total_amount = parseFloat($('#total_amount').val()) || 0;
                    var sgst_persentage = parseFloat($('#sgst_persentage').val()) || 0;
                    var cgst_persentage = parseFloat($('#cgst_persentage').val()) || 0;
                    var igst_persentage = parseFloat($('#igst_persentage').val()) || 0;

                    var sgst_amount = total_amount * (sgst_persentage / 100);
                    var cgst_amount = total_amount * (cgst_persentage / 100);
                    var igst_amount = total_amount * (igst_persentage / 100);

                    $('#sgst_amount').val(sgst_amount.toFixed(2));
                    $('#cgst_amount').val(cgst_amount.toFixed(2));
                    $('#igst_amount').val(igst_amount.toFixed(2));
                    $('#itds_amount').val(total_amount.toFixed(2));

                    var grand_total_amount = total_amount + sgst_amount + cgst_amount + igst_amount;
                    $('#grand_total_amount').val(grand_total_amount.toFixed(2));
                    $('#grand_total_amount_word').val(numberToWords(grand_total_amount));
                    $('#footerGrandTotal').text(grand_total_amount.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
                    updateRequestAdvance();
                }

                // Calculate request_advance based on ITDS percentage and total_amount
                function updateRequestAdvance() {
                    var total_amount = parseFloat($('#total_amount').val()) || 0;
                    var itds_persentage = parseFloat($('#itds_persentage').val()) || 0;
                    var grand_total_amount = parseFloat($('#grand_total_amount').val()) || 0;

                    var itds_amount = total_amount * (itds_persentage / 100);

                    $('#itds_applicable').val(itds_amount.toFixed(2));
                    $('#request_advance_itds').val(itds_amount.toFixed(2));
                    $('#request_advance_rs').val((grand_total_amount - itds_amount).toFixed(2));
                }

                // Trigger updates on input
                $(document).on('input', '.amount, #sgst_persentage, #cgst_persentage, #igst_persentage, #itds_persentage', function() {
                    if (parseFloat(this.value) < 0) {
                        this.value = '0.00';
                    }
                    if ($(this).is('#sgst_persentage, #cgst_persentage, #igst_persentage, #itds_persentage') && parseFloat(this.value) > 100) {
                        this.value = '0.00';
                    }
                    updateTotals();
                });

                // Initialize totals on page load
                updateTotals();

                // Loading the saved notes into Quill fires text-change (as "user") a moment later;
                // start counting edits only after that.
                setTimeout(function() { trackChanges = true; }, 300);
            });
        </script>
</body>
</html>
