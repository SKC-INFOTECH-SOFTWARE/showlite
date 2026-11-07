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

// Fetch company details
$company = null;
$query = "SELECT company_id, company_name, cin_number, quotation_tag, mobile_no1, mobile_no2, email_id, company_address FROM quotation_company_master LIMIT 1";
$result = mysqli_query($conn, $query);
if ($result && mysqli_num_rows($result) > 0) {
    $company = mysqli_fetch_assoc($result);
}

// Some quotation_description rows were saved double-escaped in the past (e.g. "&amp;"
// stored literally instead of "&"), which then re-escapes to "&amp;amp;" and displays
// as the raw text "&amp;" once rendered. Repeatedly decode until the string stops
// changing so both single- and double-escaped legacy data render correctly.
function fully_decode_entities(string $text) {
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

// Initialize variables to prevent undefined warnings
$quotation = null;
$details = null;
$extra_charges = [];
$descriptions = [];
$note_details_text = '';
$tail_details_text = '';
$back_url = '';

if ($quotation_id > 0) {
    // Fetch quotation master
    $stmt = $conn->prepare("
        SELECT qm.quotation_id, qm.quotation_no, qm.quotation_date, qm.quotation_type, qm.heading_details, qm.header_remarks, qm.print_header_text, qm.window_category,  
            qm.total_value, qm.total_sft, qm.total_alum_each, qm.total_alum, qm.gst_percent, qm.grand_total_amount, qm.remarks,
            cm.client_id, cm.client_name, cm.contact_person_name, cm.contact_no, cm.address, sm.site_id, sm.site_name, sm.site_address_line1, sm.site_address_line2
        FROM quotation_master qm
        JOIN quotation_client_master cm ON qm.client_id = cm.client_id
        JOIN quotation_site_master sm ON qm.site_id = sm.site_id
        WHERE qm.quotation_id = ? AND qm.quotation_type = 'LONG'
    ");
    $stmt->bind_param("i", $quotation_id);
    $stmt->execute();
    $quotation_result = $stmt->get_result();
    if ($quotation_result->num_rows > 0) {
        $quotation = $quotation_result->fetch_assoc();
    }
    $stmt->close();

    // If quotation not found, redirect back with error
    if (!$quotation) {
        $_SESSION['alert_message'] = "Quotation record not found or is not a LONG quotation.";
        $_SESSION['alert_type'] = "danger";
        header("Location: quotation_report.php");
        exit;
    }

    $back_url = "quotation_long_details.php?id={$quotation_id}" . ($back_param !== '' ? '&back=' . urlencode($back_param) : '');

    // Fetch quotation details including image and description name from master
    // Direct ID lookup with fallbacks for backward compatibility
    $stmt = $conn->prepare("
        SELECT 
            qd.sl_no, 
            qd.width, 
            qd.height, 
            qd.type, 
            COALESCE(tm_id.type_details, tm_tag.type_details) AS type_name, 
            COALESCE(tm_id.image, tm_tag.image) AS type_image, 
            qd.location, 
            qd.section, 
            qd.in_fill_material, 
            qd.qty, 
            qd.rate, 
            qd.value, 
            qd.total, 
            qd.avg_sft, 
            qd.alum_each_kg, 
            qd.alum_total_kg, 
            qd.extra
        FROM quotation_details qd
        LEFT JOIN quotation_table_type_field_master tm_id ON qd.type = tm_id.id
        LEFT JOIN quotation_table_type_field_master tm_tag
               ON TRIM(REPLACE(REPLACE(REPLACE(qd.type, '<p>', ''), '</p>', ''), '&nbsp;', '')) = TRIM(REPLACE(REPLACE(REPLACE(tm_tag.type_details, '<p>', ''), '</p>', ''), '&nbsp;', ''))
        WHERE qd.quotation_id = ?
        ORDER BY qd.sl_no
    ");
    $stmt->bind_param("i", $quotation_id);
    $stmt->execute();
    $details = $stmt->get_result();
    $stmt->close();

    // Fetch extra charges
    $stmt = $conn->prepare("
        SELECT charges_fields_name, type_add_subtract, additional_amount
        FROM quotation_extra_charges_field
        WHERE quotation_id = ?
    ");
    $stmt->bind_param("i", $quotation_id);
    $stmt->execute();
    $extra_charges_result = $stmt->get_result();
    while ($row = $extra_charges_result->fetch_assoc()) {
        $extra_charges[] = $row;
    }
    $stmt->close();

    // Fetch Notes
    $stmt = $conn->prepare("SELECT note_details FROM quotation_note_details WHERE quotation_id = ?");
    $stmt->bind_param("i", $quotation_id);
    $stmt->execute();
    $note_res = $stmt->get_result()->fetch_assoc();
    $note_details_text = $note_res ? $note_res['note_details'] : '';
    $stmt->close();

    // Fetch quotation description sections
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

    // Fetch Terms & Conditions
    $stmt = $conn->prepare("SELECT tail_details FROM quotation_tail_details WHERE quotation_id = ?");
    $stmt->bind_param("i", $quotation_id);
    $stmt->execute();
    $tail_res = $stmt->get_result()->fetch_assoc();
    $tail_details_text = $tail_res ? $tail_res['tail_details'] : '';
    $stmt->close();
}

function split_colon_item_value(string $plain) {
    $pos = mb_strpos($plain, ':');
    if ($pos === false || is_int($pos) === false) {
        $pos = strpos($plain, ':');
    }
    if ($pos === false) return null;
    $label = trim(substr($plain, 0, $pos));
    $value = trim(substr($plain, $pos + 1));
    $value = ltrim($value, ": \t");
    $value = trim($value);
    if ($label === '' || $value === '') return null;
    return array('label' => $label, 'value' => $value);
}

function render_long_section_details(string $raw) {
    if (empty($raw)) return '';
    $raw = preg_replace('/<\s*br\s*\/?\s*>/i', '</p><p>', $raw);
    $blocks = preg_split('/<\s*p\b[^>]*>/i', $raw, -1, PREG_SPLIT_NO_EMPTY);
    $out = '';
    foreach ($blocks as $block) {
        $block = preg_replace('/<\s*\/\s*p\s*>/i', '', $block);
        $block = trim($block);
        if ($block === '') continue;
        if (preg_match('/^\s*<(?:ul|ol|li|table|div|h[1-6])\b/i', $block) || stripos($block, '<li') !== false) {
            $out .= $block;
            continue;
        }
        $plain = html_entity_decode(trim(strip_tags($block)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $plain = str_replace("\xc2\xa0", ' ', $plain);
        $item = split_colon_item_value($plain);
        if ($item !== null) {
            $out .= '<div class="terms-row">'
                  . '<div class="terms-label"><span class="terms-title">' . htmlspecialchars(trim($item['label']), ENT_QUOTES, 'UTF-8') . '</span></div>'
                  . '<div class="terms-colon">:</div>'
                  . '<div class="terms-value">' . htmlspecialchars($item['value']) . '</div>'
                  . '</div>';
        } else {
            $out .= '<p>' . $block . '</p>';
        }
    }
    return $out;
}

function indian_number_format(float $number, int $decimals = 2) {
    $number = (float) $number;
    $sign = $number < 0 ? '-' : '';
    $number = abs($number);
    $formatted = number_format($number, $decimals, '.', '');
    $parts = explode('.', $formatted);
    $int = $parts[0];
    $dec = isset($parts[1]) ? $parts[1] : '';
    $last3 = substr($int, -3);
    $rest = substr($int, 0, -3);
    if ($rest !== '') {
        $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
        $int = $rest . ',' . $last3;
    } else {
        $int = $last3;
    }
    return $sign . $int . ($decimals > 0 ? '.' . $dec : '');
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Long Quotation Printing</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        @page {
            margin: 8mm;
            @bottom-right {
                content: ""; 
            }
        }

        @media print {
            @page {
                size: A4 portrait;
                @bottom-right {
                    content: "Page " counter(page) " of " counter(pages);
                    font-family: Arial, Helvetica, sans-serif;
                    font-size: 10px;
                }
            }
        }

        body {
            margin: 0;
            padding: 0;
            font-family: 'Segoe UI', 'Helvetica Neue', Arial, sans-serif;
            font-size: 12px;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
            background-color: #f5f5f5;
        }
         
        p {
            margin: 0;
            padding: 0;
            font-size: 13px;
            line-height: 1.5;
            font-family: 'Cambria', Georgia, 'Times New Roman', Times, serif;
        }

        #descriptionBlock p {
            margin: 3px 0;
            line-height: 1.5;
        }

        #descriptionBlock .terms-row {
            display: grid;
            grid-template-columns: 11em 1em 1fr;
            align-items: start;
            margin-bottom: 5px;
            margin-left: 3em;
            break-inside: avoid;
            page-break-inside: avoid;
        }
        #descriptionBlock .terms-label {
            display: flex;
            align-items: baseline;
            text-align: left;
            line-height: 1.5;
        }
        #descriptionBlock .terms-title {
            text-align: left;
            font-weight: bold;
        }
        #descriptionBlock .terms-colon {
            text-align: center;
        }
        #descriptionBlock .terms-value {
            text-align: left;
            line-height: 1.5;
            white-space: normal;
            break-inside: avoid;
            page-break-inside: avoid;
        }

        #blockNotes ol {
            margin: 0;
            padding-left: 0;
            list-style-type: none;
            counter-reset: blockNotesNum;
            text-align: justify;
        }
        #blockNotes ol > li {
            position: relative;
            counter-increment: blockNotesNum;
            padding-left: 2em;
        }
        #blockNotes ol > li::before {
            content: counter(blockNotesNum) ".";
            position: absolute;
            left: 0;
            width: 1.5em;
        }
        #blockNotes ul {
            margin: 0;
            padding-left: 0;
            list-style-type: none;
            text-align: justify;
        }
        #blockNotes ul > li {
            position: relative;
            padding-left: 2em;
        }
        #blockNotes ul > li::before {
            content: "\2022";
            position: absolute;
            left: 0;
            width: 1.5em;
        }

        .print_page {
            width: 21cm;
            background: #fff;
            position: relative;
            margin: 10px auto;
            box-sizing: border-box;
            padding: 10mm;
            box-shadow: 0 0 10px rgba(0,0,0,0.1);
            font-family: 'Cambria', Georgia, 'Times New Roman', Times, serif;
            line-height: 1.4;
        }

        #page_margin {
            position: relative;
            height: 100%;
        }

        .top-action-bar {
            width: 21cm;
            margin: 10px auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 1001;
        }

        .btn-action {
            background-color: #0d6efd;
            color: white;
            border: none;
            padding: 8px 16px;
            font-size: 14px;
            font-weight: bold;
            border-radius: 4px;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .btn-action:hover {
            background-color: #0b5ed7;
        }

        .no-print {
            display: none !important;
        }

        /* Print Options Modal Styles */
        .print-modal-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: 9999;
            justify-content: center;
            align-items: center;
        }
        .print-modal-content {
            background: #fff;
            padding: 20px 25px;
            border-radius: 6px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.2);
            width: 280px;
            font-family: Arial, Helvetica, sans-serif;
        }
        .print-modal-content h3 {
            margin-top: 0;
            font-size: 16px;
            margin-bottom: 15px;
            color: #333;
        }
        .print-modal-options {
            margin-bottom: 20px;
        }
        .print-modal-options label {
            display: block;
            margin-bottom: 8px;
            font-size: 14px;
            font-weight: normal;
            cursor: pointer;
        }
        .print-modal-buttons {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
        }
        .btn-modal-print {
            background-color: #0d6efd;
            color: white;
            border: none;
            padding: 6px 14px;
            font-size: 13px;
            font-weight: bold;
            border-radius: 4px;
            cursor: pointer;
        }
        .btn-modal-print:hover {
            background-color: #0b5ed7;
        }
        .btn-modal-cancel {
            background-color: #6c757d;
            color: white;
            border: none;
            padding: 6px 14px;
            font-size: 13px;
            font-weight: bold;
            border-radius: 4px;
            cursor: pointer;
        }
        .btn-modal-cancel:hover {
            background-color: #5c636a;
        }

        /* Print header text: repeated at the top right corner (MS Word style header band)
           from the 2nd printed page onward. A cloned top padding reserves room on every
           page so the header band never overlaps the quotation content. */
        #printPageHeader {
            display: none;
        }
        #printPageHeaderCover {
            display: none;
        }
        @media print {
            #printPageHeader {
                display: flex !important;
                align-items: center;
                gap: 8px;
                position: fixed;
                top: 0;
                left: 0;
                right: 0;
                z-index: 50;
                box-sizing: border-box;
                border-bottom: 0.6pt solid transparent;
                background: #fff;
                padding: 0 1mm 1mm 5mm;
                font-family: 'Cambria', Georgia, 'Times New Roman', Times, serif;
            }
            #printPageHeader img#printPageLogo {
                height: 48px;
                width: auto;
                object-fit: contain;
                display: block;
            }
            #printPageHeader span {
                font-size: 11px;
                font-weight: 700;
                text-align: right;
                line-height: 1.3;
                word-break: break-word;
                margin-left: auto;
            }
            /* White cover over the same band on the first page so the fixed header
               only becomes visible from the 2nd page onwards */
            #printPageHeaderCover {
                display: block !important;
            }
        }

        @media print {
            body {
                background: none;
            }
            .print_page {
                width: 100%;
                margin: 0;
                padding: 0;
                box-shadow: none;
            }
            #page_margin {
                padding: 0;
                border: none; 
                box-sizing: border-box;
            }
            #quotationTable {
                border-right: 1px solid #ccc;
                border-bottom: 1px solid #ccc;
            }
            .top-action-bar,
            #checkbox_print_section,
            .no-print,
            .print-modal-overlay {
                display: none !important;
            }
            /* Prevent rows from splitting across pages */
            tr,
            div[style*="display: flex"] {
                page-break-inside: avoid;
                break-inside: avoid;
            }
        }

        #quotationTable td {
            padding: 3px 2px;
            line-height: 1.3;
            font-size: 10.5px;
            word-break: break-word;
            overflow-wrap: break-word;
            white-space: normal;
        }
        #quotationTable tr.table-header td {
            font-weight: 700;
            background-color: #f2f2f2;
            word-break: break-word;
            overflow-wrap: break-word;
            white-space: normal;
        }
    </style>
    <style>
        @media print {
            body {
                padding-top: 14mm;
                -webkit-box-decoration-break: clone;
                box-decoration-break: clone;
            }
        }
    </style>
</head>
<body>

    <div id="printPageHeader">
        <img id="printPageLogo" src="dist/assets/img/logo.jpg" alt="Logo">
        <?php if (!empty($quotation['print_header_text'] ?? '')): ?>
        <span><?php echo $quotation['print_header_text'] ?? ''; ?></span>
        <?php endif; ?>
    </div>

    <div class="top-action-bar">
        <a href="<?php echo $back_url; ?>" class="btn-action">
            <i class="fa-solid fa-arrow-left"></i> Back
        </a>
        <button type="button" class="btn-action" onclick="openPrintModal();">
            <i class="fa-solid fa-print"></i> Print
        </button>
    </div>

    <div id="checkbox_print_section" style="position: sticky; top: 48px; z-index: 1000; width: 21cm; margin: 0 auto 6px auto; background: #fff; border: 1px solid #ddd; border-radius: 6px; padding: 10px 14px; box-sizing: border-box; box-shadow: 0 0 10px rgba(0,0,0,0.08);">
        <div style="font-size: 12px; font-weight: bold; color: #555;">
            <div style="display: flex; align-items: flex-start; flex-wrap: wrap; gap: 16px;">
                <span>Show columns on print:</span>
                <label style="display: flex; flex-direction: column; gap: 6px; cursor: pointer;">
                    <span style="display: flex; align-items: center; gap: 5px;">
                        <input type="checkbox" id="chk_col_5" onchange="toggleColumn('col_total', this.checked)" checked> <?= $field_name_key[11] ?? 'Total sqft'; ?>
                    </span>
                    <span style="display: flex; align-items: center; gap: 5px;">
                        <input type="checkbox" id="chk_logo" onchange="toggleLogo(this.checked)" checked> Print Logo
                    </span>
                </label>
                <label style="display: flex; align-items: center; gap: 5px; cursor: pointer;">
                    <input type="checkbox" id="chk_col_1" onchange="toggleColumn('col_avgsft', this.checked)" checked> <?= $field_name_key[12] ?? 'Avg Sft'; ?>
                </label>
                <label style="display: flex; align-items: center; gap: 5px; cursor: pointer;">
                    <input type="checkbox" id="chk_col_2" onchange="toggleColumn('col_alumeach', this.checked)" checked> <?= $field_name_key[13] ?? 'Alum Each'; ?>
                </label>
                <label style="display: flex; align-items: center; gap: 5px; cursor: pointer;">
                    <input type="checkbox" id="chk_col_3" onchange="toggleColumn('col_alumtotal', this.checked)" checked> <?= $field_name_key[14] ?? 'Alum Total'; ?>
                </label>
                <label style="display: flex; align-items: center; gap: 5px; cursor: pointer;">
                    <input type="checkbox" id="chk_col_4" onchange="toggleColumn('col_extra', this.checked)" checked> <?= $field_name_key[15] ?? 'Extra'; ?>
                </label>
                <label style="display: flex; align-items: center; gap: 5px; cursor: pointer;">
                    <input type="checkbox" id="chk_img" onchange="toggleImages(this.checked)" checked> Product Images
                </label>
            </div>
        </div>
    </div>

    <section class="print_page">
        <div id="page_margin">
            
            <!-- Company Header -->
            <div id="companyHeaderBlock" style="position: relative;">
            <div id="printPageHeaderCover" style="position: absolute; top: -16mm; left: 0; right: 0; height: 16mm; background: #fff; z-index: 51;"></div>
            <img id="companyLogo" src="dist/assets/img/logo.jpg" alt="Logo" style="position: absolute; top: 5px; left: 0; height: 48px; width: auto; object-fit: contain;">
            <div style="display: flex; margin-top: 5px;">
                <div style="width: 15%;"></div>
                <div style="width: 70%;">
                    <p style="font-size: 17px; font-weight: 700; text-align: center; font-family: 'Cambria', Georgia, 'Times New Roman', Times, serif;">
                       <?= htmlspecialchars($company['company_name'] ?? ''); ?></p>
                </div>
                <div style="width: 15%;">
                    <div>
                        <div style="display:flex;">
                            <div style="width:30%; text-align: right;">(M) : </div>
                            <div style="width:40%; text-align: left; padding-left: 2px;"><?= htmlspecialchars($company['mobile_no1'] ?? ''); ?></div>
                        </div>
                        <div style="display:flex;">
                            <div style="width:30%; text-align: right;">(M) : </div>
                            <div style="width:40%; text-align: left; padding-left: 2px;"><?= htmlspecialchars($company['mobile_no2'] ?? ''); ?></div>
                        </div>
                    </div>
                </div>
            </div>

            <div style="width:100%">
                <p style="font-size: 12px; font-weight: 700; text-align: center; font-family: 'Cambria', Georgia, 'Times New Roman', Times, serif; letter-spacing: 0.5px;">
                   CIN : <?= htmlspecialchars($company['cin_number'] ?? ''); ?>
                </p>
            </div>

            <div style="display: flex; margin-top: 5px; margin-bottom: 5px;">
                <div style="width: 20%;"></div>
                <div style="width: 70%;">
                    <div style="width: 100%; text-align: center;">
                        <span style="font-size: 11px;"><?= htmlspecialchars($company['quotation_tag'] ?? ''); ?></span>
                    </div>
                </div>
                <div style="width: 20%;">
                    <div style="text-align:right;">Email : <?= htmlspecialchars($company['email_id'] ?? ''); ?></div>
                </div>
            </div>

            <div style="width:100%; margin-bottom: 6px; margin-top: 6px; border-top: 1px solid black; border-bottom: 1px solid black;">
                <p style="font-size: 12px; font-weight: 700; text-align: center; font-family: 'Cambria', Georgia, 'Times New Roman', Times, serif; letter-spacing: 0.5px; padding-top: 4px; padding-bottom: 4px;">
                   <?= htmlspecialchars($company['company_address'] ?? ''); ?>
                </p>
            </div>
            </div>

            <!-- Client & Quotation Info Box -->
            <div id="clientInfoBlock" style="display: flex; margin-top: 10px; margin-bottom: 10px; padding: 3px;">
                <div style="width: 40%; border: 1px solid #000;">
                    <div style="text-align:left;">
                        <p style="padding-left:5px;"><b><?php echo htmlspecialchars($quotation['client_name'] ?? ''); ?></b></p>
                        <p style="padding-left:5px;"><b><?php echo htmlspecialchars($quotation['site_name'] ?? ''); ?></b></p>
                        <p style="padding-left:5px;"><?php echo htmlspecialchars(trim(($quotation['site_address_line1'] ?? '') . ', ' . ($quotation['site_address_line2'] ?? ''), ', ')); ?></p>
                        <p style="padding-left:5px;"><?php echo htmlspecialchars($quotation['address'] ?? ''); ?></p>
                        <p style="padding-left:5px;"><?php echo htmlspecialchars($quotation['window_category'] ?? ''); ?></p>
                    </div>
                </div>
                <div style="width: 30%; border-top: 1px solid #000; border-bottom: 1px solid #000;">
                    <div style="width: 100%; text-align: left;">
                        <span style="font-size: 11px;">
                            <p style="padding-left:5px;">Contact (Name) : <?php echo htmlspecialchars($quotation['contact_person_name'] ?? ''); ?></p>
                            <p style="padding-left:5px;">Mobile No: <?php echo htmlspecialchars($quotation['contact_no'] ?? ''); ?></p>
                            <p style="padding-left:5px;"><?php echo htmlspecialchars($quotation['header_remarks'] ?? ''); ?></p>
                        </span>
                    </div>
                </div>
                <div style="width: 30%; border: 1px solid #000;">
                    <div style="text-align:left; padding-left:5px;"><b>QUOTATION : </b> <?php echo htmlspecialchars($quotation['quotation_no'] ?? ''); ?></div>
                    <div style="text-align:left; padding-left:5px;"><b>DATE : </b> <?php echo htmlspecialchars($quotation['quotation_date'] ?? ''); ?></div>
                </div>
            </div>

            <div id="headingDetailsBlock" style="width:100%; margin-top: 4px; margin-bottom: 4px;">
                <?php
                $heading_text = trim(fully_decode_entities(strip_tags($quotation['heading_details'] ?? '')));
                $heading_text = preg_replace('/\s*:+\s*$/', '', $heading_text);
                ?>
                <span><?php echo htmlspecialchars($heading_text); ?></span>
                <span style="margin-left: 1px; position: relative; top: -2px;">:</span>
            </div>

            <?php if (!empty($descriptions)): ?>
            <div id="descriptionBlock" style="width:100%; box-sizing: border-box; margin-top: 6px; margin-bottom: 4px; font-size: 13px; line-height: 1.5;">
                <?php foreach ($descriptions as $desc): ?>
                    <?php
                    $desc_heading = fully_decode_entities($desc['para_heading']);
                    $desc_title = preg_replace('/\s*:+\s*$/', '', $desc_heading);
                    $desc_title = trim($desc_title);
                    $is_spec_heading = (stripos($desc_heading, 'GENERAL SPECIFICATIONS') !== false)
                        || (stripos($desc_heading, 'AS BELOW') !== false)
                        || (stripos($desc_heading, 'AS BELLOW') !== false);
                    $desc_html = $is_spec_heading
                        ? fully_decode_entities($desc['para_details'])
                        : render_long_section_details(fully_decode_entities($desc['para_details']));
                    ?>
                    <div style="margin-top: 8px; margin-bottom: 8px;">
                        <div style="font-weight: 700; margin-bottom: 5px;">
                        <span><?php echo htmlspecialchars($desc['sl_no'] . '. ' . $desc_title); ?></span>
                        <span style="margin-left: 1px; position: relative; top: -2px;">:</span>
                    </div>
                        <div style="white-space: pre-wrap; padding-left: 2.6em; box-sizing: border-box;"><?php echo $desc_html; ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <?php
            $query = "SELECT `id`, `field_no`, `field_name` FROM `quotation_table_fields_master` WHERE 1 ORDER by id";
            $result = mysqli_query($conn, $query);
            $field_name_key = array();
            while ($row = mysqli_fetch_assoc($result)) {
                $field_no = $row['field_no'];
                $field_name = ucwords(strtolower($row['field_name']));
                // Overwrite field 4 text name to Description without touching database or internal code variables
                if ($field_no == 4) {
                    $field_name = 'Description';
                }
                $field_name_key[$field_no] = $field_name;
            }
            ?>

            <div id="tableBlock" style="margin-top: 5px; width: 100%;">

                <!-- Table Header -->
                <table id="quotationTable" style="width: 100%; border-collapse: collapse; table-layout: fixed; font-size: 10.5px;">
                    <colgroup>
                        <col style="width: 4.50%;" data-width="4.50">
                        <col style="width: 5.50%;" data-width="5.50">
                        <col style="width: 2.00%;" data-width="2.00">
                        <col style="width: 5.50%;" data-width="5.50">
                        <col style="width: 12.00%;" data-width="12.00">
                        <col style="width: 7.20%;" data-width="7.20">
                        <col style="width: 9.90%;" data-width="9.90">
                        <col style="width: 7.24%;" data-width="7.24">
                        <col style="width: 3.87%;" data-width="3.87">
                        <col style="width: 6.87%;" data-width="6.87">
                        <col style="width: 6.68%;" data-width="6.68">
                        <col style="width: 5.50%;" data-width="5.50" class="col_total">
                        <col style="width: 5.50%;" data-width="5.50" class="col_avgsft">
                        <col style="width: 5.87%;" data-width="5.87" class="col_alumeach">
                        <col style="width: 6.87%;" data-width="6.87" class="col_alumtotal">
                        <col style="width: 5.00%;" data-width="5.00" class="col_extra">
                    </colgroup>
                    <thead>
                        <tr class="table-header">
                            <td style="border: 1px solid #ccc; text-align: center; vertical-align: middle;"><?= $field_name_key[1] ?? ''; ?></td>
                            <td style="border: 1px solid #ccc; text-align: center; vertical-align: middle;"><?= $field_name_key[2] ?? ''; ?></td>
                            <td style="border: 1px solid #ccc; text-align: center; vertical-align: middle;">X</td>
                            <td style="border: 1px solid #ccc; text-align: center; vertical-align: middle;"><?= $field_name_key[3] ?? ''; ?></td>
                            <td style="border: 1px solid #ccc; text-align: center; vertical-align: middle;"><?= $field_name_key[4] ?? ''; ?></td>
                            <td style="border: 1px solid #ccc; text-align: center; vertical-align: middle;"><?= $field_name_key[5] ?? ''; ?></td>
                            <td style="border: 1px solid #ccc; text-align: center; vertical-align: middle;"><?= $field_name_key[6] ?? ''; ?></td>
                            <td style="border: 1px solid #ccc; text-align: center; vertical-align: middle;"><?= $field_name_key[7] ?? ''; ?></td>
                            <td style="border: 1px solid #ccc; text-align: center; vertical-align: middle;"><?= $field_name_key[8] ?? ''; ?></td>
                            <td style="border: 1px solid #ccc; text-align: center; vertical-align: middle;"><?= $field_name_key[9] ?? ''; ?></td>
                            <td style="border: 1px solid #ccc; text-align: center; vertical-align: middle;"><?= $field_name_key[10] ?? ''; ?> (Rs.)</td>
                            <td style="border: 1px solid #ccc; text-align: center; vertical-align: middle;" class="col_total"><?= $field_name_key[11] ?? ''; ?></td>
                            <td style="border: 1px solid #ccc; text-align: center; vertical-align: middle;" class="col_avgsft"><?= $field_name_key[12] ?? ''; ?></td>
                            <td style="border: 1px solid #ccc; text-align: center; vertical-align: middle;" class="col_alumeach"><?= $field_name_key[13] ?? ''; ?></td>
                            <td style="border: 1px solid #ccc; text-align: center; vertical-align: middle;" class="col_alumtotal"><?= $field_name_key[14] ?? ''; ?></td>
                            <td style="border: 1px solid #ccc; text-align: center; vertical-align: middle;" class="col_extra"><?= $field_name_key[15] ?? ''; ?></td>
                        </tr>
                    </thead>

                <!-- Table Rows -->
                    <tbody>
                    <?php
                    if ($details) {
                        $slno = 1;
                        while ($row = $details->fetch_assoc()): ?>
                        <tr>
                            <td style="border: 1px solid #ccc; text-align: center; vertical-align: middle;"><?php echo $slno; ?></td>
                            <td style="border: 1px solid #ccc; text-align: center; vertical-align: middle;"><?php echo htmlspecialchars($row['width']); ?></td>
                            <td style="border: 1px solid #ccc; text-align: center; vertical-align: middle;">X</td>
                            <td style="border: 1px solid #ccc; text-align: center; vertical-align: middle;"><?php echo htmlspecialchars($row['height']); ?></td>
                            <td style="border: 1px solid #ccc; text-align: center; vertical-align: middle;">
                                <?php 
                                $img_file = trim($row['type_image'] ?? '');
                                $img_path = 'assets/images/placeholder.png';
                                if (!empty($img_file) && file_exists('uploads/quotation_table_type_field/' . $img_file)) {
                                    $img_path = 'uploads/quotation_table_type_field/' . $img_file;
                                }
                                ?>
                                <img src="<?php echo htmlspecialchars($img_path); ?>" alt="Type Image" class="productImage" style="display: block; margin: 0 auto 2px auto; max-width: 100%; max-height: 24px; object-fit: contain;" onerror="this.onerror=null;this.src='assets/images/placeholder.png';" />
                                <div style="word-break: break-word; line-height: 1.1; width: 100%;"><?php echo strip_tags(fully_decode_entities(!empty($row['type_name']) ? $row['type_name'] : $row['type'])); ?></div>
                            </td>
                            <td style="border: 1px solid #ccc; text-align: center; vertical-align: middle;"><?php echo htmlspecialchars($row['location']); ?></td>
                            <td style="border: 1px solid #ccc; text-align: center; vertical-align: middle;"><?php echo htmlspecialchars($row['section']); ?></td>
                            <td style="border: 1px solid #ccc; text-align: center; vertical-align: middle;"><?php echo htmlspecialchars($row['in_fill_material']); ?></td>
                            <td style="border: 1px solid #ccc; text-align: center; vertical-align: middle;"><?php echo htmlspecialchars($row['qty']); ?></td>
                            <td style="border: 1px solid #ccc; text-align: center; vertical-align: middle;"><?php echo indian_number_format($row['rate'], 2); ?></td>
                            <td style="border: 1px solid #ccc; text-align: right; vertical-align: middle;"><?php echo indian_number_format($row['value'], 2); ?></td>
                            <td style="border: 1px solid #ccc; text-align: right; vertical-align: middle;" class="col_total"><?php echo number_format($row['total'], 2, '.', ''); ?></td>
                            <td style="border: 1px solid #ccc; text-align: right; vertical-align: middle;" class="col_avgsft"><?php echo indian_number_format($row['avg_sft'], 2); ?></td>
                            <td style="border: 1px solid #ccc; text-align: right; vertical-align: middle;" class="col_alumeach"><?php echo indian_number_format($row['alum_each_kg'], 2); ?></td>
                            <td style="border: 1px solid #ccc; text-align: right; vertical-align: middle;" class="col_alumtotal"><?php echo indian_number_format($row['alum_total_kg'], 2); ?></td>
                            <td style="border: 1px solid #ccc; text-align: right; vertical-align: middle;" class="col_extra"><?php echo htmlspecialchars($row['extra']); ?></td>
                        </tr>
                        <?php $slno++; endwhile; 
                    } ?>
                    </tbody>

                <!-- Totals and Extra Charges Summary -->
                    <tbody>
                        <tr>
                            <td colspan="10" style="border: 1px solid #ccc; text-align: right; vertical-align: middle;"><b>Total</b></td>
                            <td style="border: 1px solid #ccc; text-align: right; vertical-align: middle;"><b><?php echo indian_number_format($quotation['total_value'] ?? 0, 2); ?></b></td>
                            <td style="border: 1px solid #ccc; text-align: right; vertical-align: middle;" class="col_total"><b><?php echo number_format($quotation['total_sft'] ?? 0, 2, '.', ''); ?></b></td>
                            <td style="border: 1px solid #ccc; text-align: right; vertical-align: middle;" class="col_avgsft">&nbsp;</td>
                            <td style="border: 1px solid #ccc; text-align: right; vertical-align: middle;" class="col_alumeach"><b><?php echo indian_number_format($quotation['total_alum_each'] ?? 0, 2); ?></b></td>
                            <td style="border: 1px solid #ccc; text-align: right; vertical-align: middle;" class="col_alumtotal"><b><?php echo indian_number_format($quotation['total_alum'] ?? 0, 2); ?></b></td>
                            <td style="border: 1px solid #ccc; text-align: right; vertical-align: middle;" class="col_extra">&nbsp;</td>
                        </tr>
                        <?php foreach ($extra_charges as $charge): ?>
                        <tr>
                            <td colspan="10" style="border: 1px solid #ccc; text-align: right; vertical-align: middle;"><?php echo htmlspecialchars($charge['charges_fields_name']) . ($charge['type_add_subtract'] === '-' ? ' -' : ' +'); ?></td>
                            <td style="border: 1px solid #ccc; text-align: right; vertical-align: middle;"><?php echo indian_number_format($charge['additional_amount'], 2); ?></td>
                            <td colspan="5" class="smry_tail" style="border: 1px solid #ccc; text-align: center; vertical-align: middle;">&nbsp;</td>
                        </tr>
                        <?php endforeach; ?>

                        <!-- Grand Total & GST Summary Section -->
                        <?php 
                        $extra_total = 0;
                        foreach ($extra_charges as $c) {
                            $extra_total += ($c['type_add_subtract'] === '+') ? (float)$c['additional_amount'] : -(float)$c['additional_amount'];
                        }
                        $total_value_val = isset($quotation['total_value']) ? (float)$quotation['total_value'] : 0;
                        $grand_total_val = isset($quotation['grand_total_amount']) ? (float)$quotation['grand_total_amount'] : 0;
                        $gst_percent_val = isset($quotation['gst_percent']) ? (float)$quotation['gst_percent'] : 0;

                        $sub_total = $total_value_val + $extra_total;
                        $gst_amt = $grand_total_val - $sub_total;
                        ?>
                        <tr>
                            <td colspan="10" style="border: 1px solid #ccc; text-align: right; vertical-align: middle;"><b>Sub Total</b></td>
                            <td style="border: 1px solid #ccc; text-align: right; vertical-align: middle;"><b><?php echo indian_number_format($sub_total, 2); ?></b></td>
                            <td colspan="5" class="smry_tail" style="border: 1px solid #ccc; text-align: center; vertical-align: middle;">&nbsp;</td>
                        </tr>
                        <tr>
                            <td colspan="10" style="border: 1px solid #ccc; text-align: right; vertical-align: middle;">GST Charges <?php echo number_format($gst_percent_val); ?>%</td>
                            <td style="border: 1px solid #ccc; text-align: right; vertical-align: middle;"><?php echo indian_number_format($gst_amt, 2); ?></td>
                            <td colspan="5" class="smry_tail" style="border: 1px solid #ccc; text-align: center; vertical-align: middle;">&nbsp;</td>
                        </tr>
                        <tr>
                            <td colspan="10" style="border: 1px solid #ccc; text-align: right; vertical-align: middle;"><b>Total</b></td>
                            <td style="border: 1px solid #ccc; text-align: right; vertical-align: middle;"><b><?php echo indian_number_format($grand_total_val, 2); ?></b></td>
                            <td colspan="5" class="smry_tail" style="border: 1px solid #ccc; text-align: center; vertical-align: middle;">&nbsp;</td>
                        </tr>
                    </tbody>
                </table>

            </div>

            <!-- Notes & Terms and Conditions Section -->
            <div id="notesTermsBlock" style="margin-top: 8px; font-size: 13px; line-height: 1.5;">
                <?php if (!empty($note_details_text)): ?>
                    <div id="blockNotes" style="margin-bottom: 4px;">
                        <b>Notes:</b>
                        <div><?php echo $note_details_text; ?></div>
                    </div>
                <?php endif; ?>

                <?php if (!empty($tail_details_text)): ?>
                    <div id="blockTerms">
                        <b>Terms & Conditions:</b>
                        <div><?php echo $tail_details_text; ?></div>
                    </div>
                <?php endif; ?>

                <?php if (!empty($quotation['remarks'] ?? '')): ?>
                    <div id="blockRemarks" style="margin-top: 4px;">
                        <b>Remarks:</b>
                        <div><?php echo htmlspecialchars($quotation['remarks']); ?></div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Details Attached Message (Type A only) -->
            <div id="detailsAttachedBlock" style="display: none; margin-top: 12px; font-size: 13px; line-height: 1.5; text-align: center;">
                <p><i>Details are attached in the following page.</i></p>
            </div>

        </div>
    </section>

    <!-- Print Layout Modal -->
    <div id="printModal" class="print-modal-overlay">
        <div class="print-modal-content" style="width: 340px;">
            <h3>Print Layout</h3>
            <div class="print-modal-options">
                <div style="margin-bottom: 14px;">
                    <div style="font-weight: bold; margin-bottom: 6px; font-size: 13px; color: #333;">Print Type</div>
                    <label style="display: block; margin-bottom: 6px;">
                        <input type="radio" name="printType" value="A" onchange="updatePrintType()"> Type A - All details first, table on a fresh page
                    </label>
                    <label style="display: block;">
                        <input type="radio" name="printType" value="B" checked> Type B - Same as current style
                    </label>
                    <label style="display: block; margin-bottom: 6px;">
                        <input type="radio" name="printType" value="C" onchange="updatePrintType()"> Quotation Details only
                    </label>
                </div>
                <div style="margin-bottom: 14px;">
                    <div style="font-weight: bold; margin-bottom: 6px; font-size: 13px; color: #333;">Orientation</div>
                    <label style="display: inline-block; margin-right: 14px;">
                        <input type="radio" name="printLayout" value="portrait" checked> Portrait
                    </label>
                    <label style="display: inline-block;">
                        <input type="radio" name="printLayout" value="landscape"> Landscape
                    </label>
                </div>
            </div>
            <div class="print-modal-buttons">
                <button type="button" class="btn-modal-cancel" onclick="closePrintModal()">Cancel</button>
                <button type="button" class="btn-modal-print" onclick="executePrint()">Print</button>
            </div>
        </div>
    </div>

    <script>
        function toggleColumn(className, show) {
            var elements = document.querySelectorAll('.' + className);
            elements.forEach(function(el) {
                if (show) {
                    el.style.display = '';
                } else {
                    el.style.display = 'none';
                }
            });
            redistributeTable();
        }

        function toggleLogo(show) {
            var logos = document.querySelectorAll('#companyLogo, #printPageLogo');
            logos.forEach(function(logo) {
                logo.style.display = show ? '' : 'none';
            });
        }

        function toggleImages(show) {
            var images = document.querySelectorAll('.productImage');
            images.forEach(function(img) {
                img.style.display = show ? '' : 'none';
            });
        }

        function redistributeTable() {
            var cols = document.querySelectorAll('#quotationTable > colgroup > col');
            var visible = [];
            cols.forEach(function(col) {
                if (col.style.display !== 'none') {
                    visible.push(col);
                }
            });
            var total = visible.reduce(function(sum, col) {
                return sum + parseFloat(col.getAttribute('data-width'));
            }, 0);
            visible.forEach(function(col) {
                var w = parseFloat(col.getAttribute('data-width'));
                col.style.width = (total > 0 ? (w / total * 100) : 0).toFixed(4) + '%';
            });

            var togglable = ['col_total', 'col_avgsft', 'col_alumeach', 'col_alumtotal', 'col_extra'];
            var visibleCount = togglable.filter(function(cn) {
                var el = document.querySelector('col.' + cn);
                return el && el.style.display !== 'none';
            }).length;

            var tailCells = document.querySelectorAll('td.smry_tail');
            tailCells.forEach(function(td) {
                if (visibleCount > 0) {
                    td.style.display = '';
                    td.colSpan = visibleCount;
                } else {
                    td.style.display = 'none';
                }
            });
        }

        function openPrintModal() {
            document.getElementById('printModal').style.display = 'flex';
        }

        function closePrintModal() {
            document.getElementById('printModal').style.display = 'none';
        }

        function updatePrintType() {
            var type = document.querySelector('input[name="printType"]:checked');
            var layout = document.querySelector('input[name="printLayout"]:checked');
            if (type && layout) {
                applyPrintSettings(type.value, layout.value);
            }
        }

        function executePrint() {
            var type = document.querySelector('input[name="printType"]:checked').value;
            var layout = document.querySelector('input[name="printLayout"]:checked').value;
            applyPrintSettings(type, layout);
            closePrintModal();
            document.body.offsetHeight;
            window.print();
        }

        function applyPrintSettings(type, layout) {
            var styleTag = document.getElementById('dynamic-orientation-style');
            if (!styleTag) {
                styleTag = document.createElement('style');
                styleTag.id = 'dynamic-orientation-style';
                document.head.appendChild(styleTag);
            }
            var detailsAttached = document.getElementById('detailsAttachedBlock');
            var tableBlock = document.getElementById('tableBlock');
            var infoCopy = document.getElementById('clientInfoBlockCopy');
            var tableBreakRule;
            if (type === 'A') {
                if (!infoCopy) {
                    var original = document.getElementById('clientInfoBlock');
                    infoCopy = original.cloneNode(true);
                    infoCopy.id = 'clientInfoBlockCopy';
                    detailsAttached.parentNode.appendChild(infoCopy);
                }
                infoCopy.style.display = 'flex';
                detailsAttached.style.display = 'block';
                tableBreakRule = '#page_margin { display: flex; flex-direction: column; } '
                    + '#companyHeaderBlock { order: 1; } '
                    + '#clientInfoBlock { order: 2; } '
                    + '#headingDetailsBlock { order: 3; } '
                    + '#descriptionBlock { order: 4; } '
                    + '#notesTermsBlock { order: 5; } '
                    + '#detailsAttachedBlock { order: 6; } '
                    + '#clientInfoBlockCopy { order: 6; page-break-before: always; break-before: page; margin-bottom: 15px; } '
                    + '#tableBlock { order: 7; } ';
            } else if (type === 'C') {
                detailsAttached.style.display = 'none';
                if (infoCopy) infoCopy.style.display = 'none';
                tableBreakRule = '#page_margin { display: flex; flex-direction: column; } '
                    + '#companyHeaderBlock { order: 1; } '
                    + '#clientInfoBlock { order: 2; } '
                    + '#headingDetailsBlock { display: none; } '
                    + '#descriptionBlock { display: none; } '
                    + '#tableBlock { order: 3; } '
                    + '#notesTermsBlock { order: 4; } '
                    + '#blockNotes { display: block; } '
                    + '#blockTerms { display: none; } '
                    + '#blockRemarks { display: none; } ';
            } else {
                detailsAttached.style.display = 'none';
                if (infoCopy) infoCopy.style.display = 'none';
                tableBreakRule = '#page_margin { display: block; } ';
            }
            styleTag.innerHTML = '@media print { @page { size: A4 ' + layout + '; } ' + tableBreakRule + ' }';
        }
    </script>
</body>
</html>