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

// Some quotation_description rows were saved double-escaped in the past (e.g. "&amp;"
// stored literally instead of "&"), which then re-escapes to "&amp;amp;" and displays
// as the raw text "&amp;" once rendered. Repeatedly decode until the string stops
// changing so both single- and double-escaped legacy data render correctly.
function fully_decode_entities($text) {
    $text = (string)$text;
    do {
        $decoded = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
        if ($decoded === $text) break;
        $text = $decoded;
    } while (true);
    return $text;
}

// Get quotation ID from URL
$quotation_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$back_param = isset($_GET['back']) ? $_GET['back'] : '';

if ($quotation_id <= 0) {
    $_SESSION['alert_message'] = "Invalid quotation ID.";
    $_SESSION['alert_type'] = "danger";
    header("Location: quotation_report.php");
    exit;
}

// Fetch quotation details including site address
$stmt = $conn->prepare("
    SELECT qm.*, cm.client_name, sm.site_name, sm.site_address_line1, sm.site_address_line2
    FROM quotation_master qm
    JOIN quotation_client_master cm ON qm.client_id = cm.client_id
    JOIN quotation_site_master sm ON qm.site_id = sm.site_id
    WHERE qm.quotation_id = ? AND qm.quotation_type = 'LONG'
");
$stmt->bind_param("i", $quotation_id);
$stmt->execute();
$quotation = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$quotation) {
    $_SESSION['alert_message'] = "Quotation not found or is not a LONG quotation.";
    $_SESSION['alert_type'] = "danger";
    header("Location: quotation_report.php");
    exit;
}

// Fetch quotation details including image and description name from master
// Direct ID lookup with fallbacks for backward compatibility
$stmt = $conn->prepare("
    SELECT qd.*,
           COALESCE(tm_id.type_details, tm_tag.type_details) AS type_details,
           COALESCE(tm_id.image, tm_tag.image) AS type_image
    FROM quotation_details qd
    LEFT JOIN quotation_table_type_field_master tm_id ON qd.type = tm_id.id
    LEFT JOIN quotation_table_type_field_master tm_tag
           ON TRIM(REPLACE(REPLACE(REPLACE(qd.type, '<p>', ''), '</p>', ''), '&nbsp;', '')) = TRIM(REPLACE(REPLACE(REPLACE(tm_tag.type_details, '<p>', ''), '</p>', ''), '&nbsp;', ''))
    WHERE qd.quotation_id = ?
    ORDER BY qd.sl_no
");
$stmt->bind_param("i", $quotation_id);
$stmt->execute();
$details = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Fetch extra charges
$stmt = $conn->prepare("
    SELECT charges_fields_name, type_add_subtract, additional_amount
    FROM quotation_extra_charges_field
    WHERE quotation_id = ?
");
$stmt->bind_param("i", $quotation_id);
$stmt->execute();
$extra_charges = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Sub Total = Total (Value) plus/minus every Additional Charges / Discount row,
// matching the same running total the entry/edit forms compute client-side.
$extra_charges_sub_total = (float)($quotation['total_value'] ?? 0);
foreach ($extra_charges as $charge) {
    $amount = (float)($charge['additional_amount'] ?? 0);
    if (($charge['type_add_subtract'] ?? '') === '-') {
        $extra_charges_sub_total -= $amount;
    } else {
        $extra_charges_sub_total += $amount;
    }
}

// Fetch long quotation description sections
$stmt = $conn->prepare("
    SELECT quotation_description_id, sl_no, para_heading, para_details
    FROM quotation_description
    WHERE quotation_id = ?
    ORDER BY sl_no ASC
");
$stmt->bind_param("i", $quotation_id);
$stmt->execute();
$descriptions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Fetch note details
$stmt = $conn->prepare("
    SELECT note_details
    FROM quotation_note_details
    WHERE quotation_id = ?
");
$stmt->bind_param("i", $quotation_id);
$stmt->execute();
$note = $stmt->get_result()->fetch_assoc();
$stmt->close();

$back_url = "quotation_report.php" . ($back_param !== '' ? '?' . $back_param : '');
$print_url = "multiple_page_quotation.php?id={$quotation_id}" . ($back_param !== '' ? '&back=' . urlencode($back_param) : '');
$edit_url = "quotation_update_long.php?id={$quotation_id}" . ($back_param !== '' ? '&back=' . urlencode($back_param) : '');
?>

<!doctype html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>Long Quotation Details</title>
    <?php include "./plugins/header_links.php"; ?>
    <link href="https://cdn.quilljs.com/1.3.6/quill.snow.css" rel="stylesheet">
    <style>
        body { margin: 0; overflow-x: hidden !important; }
        table { width: 100%; border-collapse: collapse; border: 1px solid #9da0a3; }
        td { border: 1px solid #9da0a3 !important; vertical-align: middle; }
        th { border: 1px solid #9da0a3 !important; background-color: #507596 !important; color: white !important; text-align: center !important; }

        #challanDetailsTable { table-layout: fixed; width: 100%; max-width: 100%; }
        #challanDetailsTable th { font-size: 14px !important; padding: 3px 2px !important; vertical-align: middle !important; }
        #challanDetailsTable td { font-size: 14px !important; padding: 3px 2px !important; vertical-align: middle !important; }

        #challanDetailsTable td input,
        #challanDetailsTable td select,
        #challanDetailsTable td textarea {
            text-align: inherit !important;
            width: 100% !important;
            box-sizing: border-box !important;
            font-size: 13px !important;
            font-weight: normal !important;
            padding: 1px 2px !important;
            margin: 0 !important;
            background-color: #fff !important;
            border: 1px solid #ccd0d5 !important;
            border-radius: 2px !important;
            outline: none !important;
            box-shadow: none !important;
            height: 26px !important;
            line-height: 24px !important;
            color: #000 !important;
            opacity: 1 !important;
        }

        /* Numeric columns are always right-aligned (Width/Height stay centered) */
        #challanDetailsTable td input.qty,
        #challanDetailsTable td input.rate,
        #challanDetailsTable td input.value,
        #challanDetailsTable td input.total,
        #challanDetailsTable td input.avg_sft,
        #challanDetailsTable td input.alum_each_kg,
        #challanDetailsTable td input.alum_total_kg,
        #challanDetailsTable td input.charge-amount,
        #challanDetailsTable td input.fw-bold,
        #challanDetailsTable td input.text-end,
        #challanDetailsTable td input#total_value,
        #challanDetailsTable td input#total_sft,
        #challanDetailsTable td input#total_alum_each,
        #challanDetailsTable td input#total_alum,
        #challanDetailsTable td input#gst_percent_display,
        #challanDetailsTable td input#gst_amount_display {
            text-align: right !important;
        }

        #challanDetailsTable td select {
            padding-right: 14px !important;
            background-position: right 2px center !important;
            background-size: 10px 10px !important;
        }

        #challanDetailsTable td textarea {
            height: 26px !important;
            line-height: 24px !important;
            padding: 1px 2px !important;
            resize: none !important;
            overflow: hidden !important;
            white-space: nowrap !important;
        }

        #challanDetailsTable td input[readonly],
        #challanDetailsTable td textarea[readonly] {
            background-color: #eef1f4 !important;
            border-color: #dfe3e8 !important;
        }

        /* Row labels: Total / Sub Total / GST Charges / Grand Total - all the same size/weight */
        #challanDetailsTable td.summary-label {
            font-size: 14px !important;
            font-weight: 700 !important;
            text-align: right !important;
        }

        /* Extra charges row: charge name + sign badge in one cell, amount in its own cell,
           matching the create/edit forms' field-select-cell + separate amount column layout. */
        #challanDetailsTable td.charge-label-cell {
            text-align: left !important;
            padding: 2px 6px !important;
        }
        #challanDetailsTable td.charge-label-cell .charge-label-inline {
            display: flex;
            align-items: center;
            gap: 6px;
        }
        #challanDetailsTable td.charge-label-cell .charge-name {
            flex: 1 1 auto;
            font-size: 14px;
            font-weight: 700;
        }
        #challanDetailsTable td.charge-label-cell input.charge-sign {
            width: 22px !important;
            height: 22px !important;
            flex-shrink: 0;
            padding: 0 !important;
            border-radius: 4px !important;
            font-weight: 700 !important;
            font-size: 14px !important;
            line-height: 20px !important;
            text-align: center !important;
        }
        #challanDetailsTable td.charge-label-cell input.charge-sign.sign-plus {
            background-color: #d4f4dd !important;
            color: #14803c !important;
            border-color: #57c584 !important;
        }
        #challanDetailsTable td.charge-label-cell input.charge-sign.sign-minus {
            background-color: #fbd7dc !important;
            color: #b0202f !important;
            border-color: #e88994 !important;
        }

        /* GST row: "[X% GST]" label cell (percent input + suffix) followed by the calculated amount cell */
        #challanDetailsTable td.gst-label {
            padding: 2px 8px !important;
        }
        #challanDetailsTable td.gst-label .gst-inline-label {
            display: inline-flex;
            align-items: center;
            justify-content: flex-end;
            gap: 6px;
            width: 100%;
        }
        #challanDetailsTable td.gst-label input#gst_percent_display {
            width: 50px !important;
            flex-shrink: 0;
            text-align: right !important;
        }
        #challanDetailsTable td.gst-label .gst-suffix {
            font-size: 14px;
            font-weight: 700;
            flex-shrink: 0;
            white-space: nowrap;
        }
        #challanDetailsTable td.gst-cell {
            padding: 2px !important;
        }

        tbody tr:nth-child(even) { background-color: rgba(0, 0, 0, 0.05) !important; }
        tbody tr:hover { background-color: rgba(0, 0, 0, 0.1) !important; }

        .grand-total { font-weight: bold !important; background-color: #507596 !important; color: white !important; }

        input, textarea, select {
            width: 100% !important;
            box-sizing: border-box !important;
            border: 1px solid #ccd0d5 !important;
            font-size: 15px !important;
            font-weight: normal !important;
            padding: 4px 8px !important;
        }

        .form-control, .form-select { font-size: 15px !important; font-weight: normal !important; padding: 5px !important; }
        .card-body { padding: 5px !important; }
        .app-content { padding: 5px !important; }
        .form-label { font-size: 14px !important; margin-bottom: 1px !important; font-weight: 700 !important; }
        .mb-2 { margin-bottom: 5px !important; }
        h5 { font-size: 16px !important; margin: 5px 0 !important; font-weight: 600 !important; }

        input[readonly], textarea[readonly], select[disabled] { background-color: #eef1f4 !important; color: #000 !important; border-color: #dfe3e8 !important; }

        .table-container {
            height: auto !important;
            width: 100% !important;
            max-width: 100% !important;
            overflow-y: visible !important;
            overflow-x: hidden !important;
            scrollbar-width: thin !important;
            background-color: white !important;
            box-shadow: 0 0 15px rgba(0, 0, 0, 0.3) !important;
        }

        #challanDetailsTable thead tr > th { position: sticky; top: 0; z-index: 2; }

        .ql-container { background: #ffffff; border: 1px solid #ced4da; height: auto; min-height: 100px; font-weight: normal !important; width: 100%; max-width: 100%; box-sizing: border-box; }
        .ql-editor { word-break: break-word; overflow-wrap: break-word; }
        .ql-editor { height: auto; min-height: 100px; font-weight: normal !important; }
        .ql-editor strong, .ql-editor b { font-weight: bold !important; }
        #notes_editor.ql-container {
            height: 280px;
        }
        #notes_editor .ql-editor {
            height: 280px;
        }
        .ql-toolbar { display: none !important; }

        /* Header info table (Client / Site / Quotation No / Date / Category / Remark / Site Address) */
        .header-info-table {
            width: 100%;
            table-layout: fixed;
            font-size: 15px;
        }
        .header-info-table td {
            padding: 4px 8px !important;
            vertical-align: middle !important;
        }
        .header-info-table .label-cell {
            width: 12%;
            background-color: #f1f3f5 !important;
            font-weight: 700;
            font-size: 14px !important;
            white-space: normal;
            word-break: break-word;
        }
        .header-info-table .input-cell {
            width: 21.33%;
        }
        .header-info-table input.form-control {
            font-size: 14px !important;
            font-weight: normal !important;
            padding: 4px 8px !important;
        }
        .header-info-table .blank-cell {
            background-color: transparent !important;
            border: none !important;
        }

        /* Quotation Description list items (read-only) */
        #quotation_description { width: 100%; max-width: 100%; overflow: hidden; box-sizing: border-box; }
        .description-item-row {
            border: 1px solid #dee2e6;
            border-radius: 6px;
            padding: 8px 10px;
            margin-bottom: 8px;
            background-color: #fff;
            width: 100%;
            max-width: 100%;
            box-sizing: border-box;
            overflow: hidden;
        }
        .description-item-row:last-child { margin-bottom: 0; }
    </style>
</head>
<body class="layout-fixed sidebar-expand-lg sidebar-mini bg-body-tertiary">
    <div class="app-wrapper">
        <?php include "./includes/sidebar.php"; ?>
        <?php include "./includes/navbar.php"; ?>
        <main class="app-main">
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
                                    <form id="quotationForm" onsubmit="return false;" class="bg-secondary-subtle p-2">
                                        <table class="header-info-table mb-2">
                                            <tbody>
                                                <tr>
                                                    <td class="label-cell">Quotation No</td>
                                                    <td class="input-cell">
                                                        <input type="text" class="form-control form-control-sm" value="<?php echo htmlspecialchars($quotation['quotation_no'] ?? ''); ?>" readonly>
                                                    </td>
                                                    <td class="label-cell">Client</td>
                                                    <td class="input-cell">
                                                        <input type="text" class="form-control form-control-sm" value="<?php echo htmlspecialchars($quotation['client_name'] ?? ''); ?>" readonly>
                                                    </td>
                                                    <td class="label-cell">Window Category</td>
                                                    <td class="input-cell">
                                                        <input type="text" class="form-control form-control-sm" value="<?php echo htmlspecialchars($quotation['window_category'] ?? ''); ?>" readonly>
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td class="label-cell">Quotation Date</td>
                                                    <td class="input-cell">
                                                        <input type="date" class="form-control form-control-sm text-start" value="<?php echo htmlspecialchars($quotation['quotation_date'] ?? ''); ?>" readonly>
                                                    </td>
                                                    <td class="label-cell">Site</td>
                                                    <td class="input-cell">
                                                        <input type="text" class="form-control form-control-sm" value="<?php echo htmlspecialchars($quotation['site_name'] ?? ''); ?>" readonly>
                                                    </td>
                                                    <td class="label-cell">Header Remark</td>
                                                    <td class="input-cell">
                                                        <input type="text" class="form-control form-control-sm" value="<?php echo htmlspecialchars($quotation['header_remarks'] ?? ''); ?>" readonly>
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td class="blank-cell"></td>
                                                    <td class="blank-cell"></td>
                                                    <td class="label-cell">Site Address</td>
                                                    <td class="input-cell" colspan="3">
                                                        <input type="text" class="form-control form-control-sm" value="<?php echo htmlspecialchars(trim(($quotation['site_address_line1'] ?? '') . ', ' . ($quotation['site_address_line2'] ?? ''), ', ')); ?>" readonly>
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>

                                        <?php if (!empty($quotation['print_header_text'] ?? '')): ?>
                                        <!-- Print Header Text -->
                                        <div style="background-color: #fff;" class="p-2 mb-2 border rounded">
                                            <label class="form-label">Print Header Text (Top Right Corner, from 2nd Page)</label>
                                            <div style="font-family: 'Cambria', Georgia, 'Times New Roman', Times, serif; font-size: 14px; overflow-wrap: break-word;"><?php echo fully_decode_entities($quotation['print_header_text']); ?></div>
                                        </div>
                                        <?php endif; ?>

                                        <!-- Quotation Heading -->
                                        <div style="background-color: #fff;" class="p-2 mb-2 border rounded">
                                            <label class="form-label">Quotation Heading</label>
                                            <div class="row note-row">
                                                <div class="col-md-12 mb-3">
                                                    <div id="heading_editor" class="form-control form-control-sm"></div>
                                                    <textarea id="main_heading_details" style="display:none;"><?php echo htmlspecialchars(fully_decode_entities($quotation['heading_details'] ?? '')); ?></textarea>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Long Quotation Multiple Description Section -->
                                        <div style="background-color: #fff;" class="p-2 mb-2 border rounded">
                                            <label class="form-label">Quotation Description</label>
                                            <div id="quotation_description">
                                                <?php foreach ($descriptions as $desc): ?>
                                                    <div class="description-item-row">
                                                        <div class="d-flex align-items-start gap-2" style="width: 100%;">
                                                            <input type="text" class="form-control form-control-sm text-center" style="width: 60px !important; flex: 0 0 60px;" value="<?php echo htmlspecialchars($desc['sl_no']); ?>" readonly>
                                                            <div style="flex: 1 1 0%; min-width: 0;">
                                                                <input type="text" class="form-control form-control-sm mb-2" style="width: 100% !important;" value="<?php echo htmlspecialchars(fully_decode_entities($desc['para_heading'])); ?>" readonly>
                                                                <div class="quill-display" style="background-color: #eef1f4 !important; color: #000 !important; display: block; width: 100%; max-width: 100%; box-sizing: border-box; overflow: hidden;"><?php echo fully_decode_entities($desc['para_details']); ?></div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>

                                        <!-- Quotation Details Table -->
                                        <h5>Quotation Details</h5>
                                        <div class="table-container mb-2">
                                            <table id="challanDetailsTable">
                                                <colgroup>
                                                    <col style="width:3%">
                                                    <col style="width:5%">
                                                    <col style="width:1.5%">
                                                    <col style="width:5%">
                                                    <col style="width:13%">
                                                    <col style="width:10%">
                                                    <col style="width:9%">
                                                    <col style="width:10%">
                                                    <col style="width:4.5%">
                                                    <col style="width:6%">
                                                    <col style="width:5.5%">
                                                    <col style="width:5%">
                                                    <col style="width:5%">
                                                    <col style="width:5%">
                                                    <col style="width:5%">
                                                    <col style="width:7.5%">
                                                </colgroup>
                                                <thead>
                                                    <tr>
                                                        <?php
                                                        $query = "SELECT `field_no`, `field_name` FROM `quotation_table_fields_master` ORDER by id";
                                                        $field_result = mysqli_query($conn, $query);
                                                        $field_name_key = [];
                                                        if ($field_result) {
                                                            while ($row = mysqli_fetch_assoc($field_result)) {
                                                                $field_name_key[$row['field_no']] = $row['field_name'];
                                                            }
                                                        }
                                                        ?>
                                                        <th>#</th>
                                                        <th><?= isset($field_name_key[2]) ? $field_name_key[2] : 'Width'; ?></th>
                                                        <th>X</th>
                                                        <th><?= isset($field_name_key[3]) ? $field_name_key[3] : 'Height'; ?></th>
                                                        <th>Details</th>
                                                        <th><?= isset($field_name_key[5]) ? $field_name_key[5] : 'Location'; ?></th>
                                                        <th><?= isset($field_name_key[6]) ? $field_name_key[6] : 'Section'; ?></th>
                                                        <th><?= isset($field_name_key[7]) ? $field_name_key[7] : 'In Fill Material'; ?></th>
                                                        <th><?= isset($field_name_key[8]) ? $field_name_key[8] : 'Qty'; ?></th>
                                                        <th>Rate (Each Rs.)</th>
                                                        <th>Value (Rs.)</th>
                                                        <th><?= isset($field_name_key[11]) ? $field_name_key[11] : 'Total SFT'; ?></th>
                                                        <th><?= isset($field_name_key[12]) ? $field_name_key[12] : 'Avg SFT'; ?></th>
                                                        <th>ALUM EACH (Kg.)</th>
                                                        <th><?= isset($field_name_key[14]) ? $field_name_key[14] : 'Alum Total'; ?></th>
                                                        <th><?= isset($field_name_key[15]) ? $field_name_key[15] : 'Extra'; ?></th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach ($details as $index => $detail): ?>
                                                        <tr>
                                                            <td class="row-number text-center"><?php echo $index + 1; ?></td>
                                                            <td><input type="text" class="width text-center" value="<?php echo htmlspecialchars($detail['width']); ?>" readonly></td>
                                                            <td class="text-center">X</td>
                                                            <td><input type="text" class="height text-center" value="<?php echo htmlspecialchars($detail['height']); ?>" readonly></td>
                                                            <td>
                                                                <div class="d-flex align-items-center gap-1 p-1 bg-light border rounded" style="height: 26px;">
                                                                    <?php
                                                                        $img_file = trim($detail['type_image'] ?? '');
                                                                        $img_path = 'assets/images/placeholder.png';
                                                                        if (!empty($img_file) && file_exists('uploads/quotation_table_type_field/' . $img_file)) {
                                                                            $img_path = 'uploads/quotation_table_type_field/' . $img_file;
                                                                        }

                                                                        $desc_text = !empty($detail['type_details']) ? $detail['type_details'] : $detail['type'];
                                                                    ?>
                                                                    <img src="<?php echo htmlspecialchars($img_path); ?>"
                                                                         alt="Description Image"
                                                                         style="width: 20px; height: 20px; object-fit: cover; border-radius: 2px; flex-shrink: 0;"
                                                                         onerror="this.onerror=null;this.src='assets/images/placeholder.png';">
                                                                    <input type="text" class="type border-0 bg-transparent flex-grow-1 p-0" style="font-size: 12px; line-height: 1;" value="<?php echo htmlspecialchars(strip_tags($desc_text ?? '')); ?>" readonly>
                                                                </div>
                                                            </td>
                                                            <td><input type="text" class="location" value="<?php echo htmlspecialchars($detail['location']); ?>" readonly></td>
                                                            <td><input type="text" class="section" value="<?php echo htmlspecialchars($detail['section']); ?>" readonly></td>
                                                            <td><input type="text" class="in_fill_material" value="<?php echo htmlspecialchars($detail['in_fill_material']); ?>" readonly></td>
                                                            <td><input type="text" class="qty" value="<?php echo htmlspecialchars(number_format((float)$detail['qty'], 0)); ?>" readonly></td>
                                                            <td><input type="text" class="rate" value="<?php echo htmlspecialchars(number_format((float)$detail['rate'], 2, '.', '')); ?>" readonly></td>
                                                            <td><input type="text" class="value" value="<?php echo htmlspecialchars(number_format((float)$detail['value'], 2, '.', '')); ?>" readonly></td>
                                                            <td><input type="text" class="total" value="<?php echo htmlspecialchars(number_format((float)$detail['total'], 3, '.', '')); ?>" readonly></td>
                                                            <td><input type="text" class="avg_sft" value="<?php echo htmlspecialchars(number_format((float)$detail['avg_sft'], 2, '.', '')); ?>" readonly></td>
                                                            <td><input type="text" class="alum_each_kg" value="<?php echo htmlspecialchars(number_format((float)$detail['alum_each_kg'], 3, '.', '')); ?>" readonly></td>
                                                            <td><input type="text" class="alum_total_kg" value="<?php echo htmlspecialchars(number_format((float)$detail['alum_total_kg'], 2, '.', '')); ?>" readonly></td>
                                                            <td><input type="text" class="extra text-start" value="<?php echo htmlspecialchars($detail['extra']); ?>" readonly></td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                                <tbody>
                                                    <tr class="grand-total">
                                                        <td colspan="10" class="summary-label">Total</td>
                                                        <td><input type="text" class="fw-bold" id="total_value" value="<?php echo htmlspecialchars(number_format((float)($quotation['total_value'] ?? 0), 2, '.', '')); ?>" readonly></td>
                                                        <td><input type="text" class="fw-bold" id="total_sft" value="<?php echo htmlspecialchars(number_format((float)($quotation['total_sft'] ?? 0), 3, '.', '')); ?>" readonly></td>
                                                        <td colspan="1"></td>
                                                        <td><input type="text" class="fw-bold" id="total_alum_each" value="<?php echo htmlspecialchars(number_format((float)($quotation['total_alum_each'] ?? 0), 2, '.', '')); ?>" readonly></td>
                                                        <td><input type="text" class="fw-bold" id="total_alum" value="<?php echo htmlspecialchars(number_format((float)($quotation['total_alum'] ?? 0), 2, '.', '')); ?>" readonly></td>
                                                        <td colspan="1"></td>
                                                    </tr>
                                                </tbody>
                                                <tbody>
                                                    <?php foreach ($extra_charges as $charge):
                                                        $sign_val = $charge['type_add_subtract'] ?? '';
                                                        $sign_class = $sign_val === '+' ? 'sign-plus' : ($sign_val === '-' ? 'sign-minus' : '');
                                                    ?>
                                                        <tr>
                                                            <td colspan="7" class="summary-label"></td>
                                                            <td colspan="3" class="charge-label-cell">
                                                                <span class="charge-label-inline">
                                                                    <span class="charge-name"><?php echo htmlspecialchars($charge['charges_fields_name']); ?></span>
                                                                    <input type="text" class="charge-sign <?php echo $sign_class; ?>" value="<?php echo htmlspecialchars($sign_val); ?>" readonly>
                                                                </span>
                                                            </td>
                                                            <td><input type="text" class="charge-amount text-end" value="<?php echo htmlspecialchars(number_format((float)$charge['additional_amount'], 2, '.', '')); ?>" readonly></td>
                                                            <td colspan="5"></td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                    <tr>
                                                        <td colspan="10" class="summary-label">SUB TOTAL</td>
                                                        <td><input type="text" class="fw-bold text-end" value="<?php echo htmlspecialchars(number_format($extra_charges_sub_total, 2, '.', '')); ?>" readonly></td>
                                                        <td colspan="5"></td>
                                                    </tr>
                                                    <tr>
                                                        <td colspan="10" class="summary-label gst-label">
                                                            <span class="gst-inline-label">
                                                                <input type="text" id="gst_percent_display" value="<?php echo htmlspecialchars(number_format((float)($quotation['gst_percent'] ?? 0), 2, '.', '')); ?>" readonly>
                                                                <span class="gst-suffix">% GST</span>
                                                            </span>
                                                        </td>
                                                        <td class="gst-cell">
                                                            <input type="text" class="w-100 text-end" id="gst_amount_display" value="<?php echo htmlspecialchars(number_format($extra_charges_sub_total * ((float)($quotation['gst_percent'] ?? 0) / 100), 2, '.', '')); ?>" readonly>
                                                        </td>
                                                        <td colspan="5"></td>
                                                    </tr>
                                                    <tr>
                                                        <td colspan="10" class="summary-label">GRAND TOTAL</td>
                                                        <td><input type="text" class="fw-bold text-end" value="<?php echo htmlspecialchars(number_format((float)($quotation['grand_total_amount'] ?? 0), 2, '.', '')); ?>" readonly></td>
                                                        <td colspan="5"></td>
                                                    </tr>
                                                </tbody>
                                            </table>
                                        </div>

                                        <!-- Important Notes -->
                                        <div style="background-color: #fff;" class="p-2 mb-2 border rounded">
                                            <label class="form-label">Important Notes:</label>
                                            <div class="row note-row">
                                                <div class="col-md-12 mb-3">
                                                    <div id="notes_editor" class="form-control form-control-sm"></div>
                                                    <textarea id="note_details" style="display:none;"><?php echo htmlspecialchars($note['note_details'] ?? ''); ?></textarea>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Remarks -->
                                        <div class="col-md-12 mb-3 bg-white p-2 border rounded">
                                            <label class="form-label">Remarks</label>
                                            <textarea class="form-control form-control-sm" rows="3" readonly><?php echo htmlspecialchars($quotation['remarks'] ?? ''); ?></textarea>
                                        </div>

                                        <!-- Action Buttons -->
                                        <div class="d-flex justify-content-end gap-2 mt-3">
                                            <a href="<?php echo $edit_url; ?>" class="btn btn-warning btn-sm"><i class="fa-solid fa-pen-to-square"></i> Edit</a>
                                            <a href="<?php echo $print_url; ?>" target="_blank" class="btn btn-primary btn-sm"><i class="fa-solid fa-eye"></i> Print</a>
                                            <a href="<?php echo $back_url; ?>" class="btn btn-secondary btn-sm"><i class="fa-solid fa-arrow-left"></i> Back</a>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
        <?php include "./plugins/footer_links.php"; ?>
        <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
        <script src="https://cdn.quilljs.com/1.3.6/quill.min.js"></script>
        <script>
            $(document).ready(function() {
                // Initialize Quill for Heading
                var headingQuill = new Quill('#heading_editor', { theme: 'snow', modules: { toolbar: false }, readOnly: true });
                if ($('#main_heading_details').val()) {
                    headingQuill.root.innerHTML = $('#main_heading_details').val();
                }

                // Initialize Quill for Important Notes
                var notesQuill = new Quill('#notes_editor', { theme: 'snow', modules: { toolbar: false }, readOnly: true });
                if ($('#note_details').val()) {
                    notesQuill.root.innerHTML = $('#note_details').val();
                }

                // Initialize Quill for Description List Items
                $('.quill-display').each(function() {
                    var content = $(this).html();
                    var descQuill = new Quill(this, { theme: 'snow', modules: { toolbar: false }, readOnly: true });
                    descQuill.root.innerHTML = content;
                });
            });
        </script>
    </div>
</body>
</html>
