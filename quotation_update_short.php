<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

$quotation_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$back_param = isset($_GET['back']) ? $_GET['back'] : (isset($_POST['back']) ? $_POST['back'] : '');
$back_suffix = $back_param !== '' ? '&back=' . urlencode($back_param) : '';
$current_page = basename($_SERVER['PHP_SELF']);

if ($quotation_id === 0) {
    header("Location: quotation_report.php");
    exit;
}

// Helper function to strip HTML tags and decode HTML entities for select options
function clean_option_text($text)
{
    return trim(strip_tags(html_entity_decode($text, ENT_QUOTES, 'UTF-8')));
}

// ---------- FETCH ALL SITE DATA FOR DROPDOWNS ----------
$all_sites = [];
$sql = "SELECT site_id, client_id, site_name, site_address_line1, site_address_line2 FROM quotation_site_master ORDER BY site_name ASC";
$result = mysqli_query($conn, $sql);
if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        $row['site_name'] = clean_option_text($row['site_name']);
        $row['site_address_line1'] = clean_option_text($row['site_address_line1']);
        $row['site_address_line2'] = clean_option_text($row['site_address_line2']);
        $all_sites[] = $row;
    }
}

// Standard Master AJAX Endpoint Handler for Inline Modals
if (isset($_POST['action'])) {
    header('Content-Type: application/json');
    $action = $_POST['action'];

    // 1. TYPE / DESCRIPTION MASTER
    if ($action === 'add_type_field') {
        $raw_type_details = $_POST['type_details'] ?? '';
        $clean_type_details = clean_option_text($raw_type_details);
        $type_details = $conn->real_escape_string($clean_type_details);

        $image = '';

        if (empty($type_details)) {
            echo json_encode(['status' => 'error', 'message' => 'Description is required.']);
            exit;
        }

        if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            $upload_dir = 'uploads/quotation_table_type_field/';
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0755, true);
            }
            $file_ext = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
            $allowed_ext = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            if (in_array($file_ext, $allowed_ext)) {
                $image = time() . '_' . uniqid() . '.' . $file_ext;
                move_uploaded_file($_FILES['image']['tmp_name'], $upload_dir . $image);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Invalid image format. Allowed: JPG, JPEG, PNG, GIF, WEBP.']);
                exit;
            }
        }

        $stmt = $conn->prepare("INSERT INTO quotation_table_type_field_master (type_details, image) VALUES (?, ?)");
        $stmt->bind_param("ss", $type_details, $image);
        if ($stmt->execute()) {
            $new_id = $stmt->insert_id;
            $img_path = !empty($image) && file_exists('uploads/quotation_table_type_field/' . $image) ? 'uploads/quotation_table_type_field/' . $image : 'assets/images/placeholder.png';
            echo json_encode([
                'status' => 'success',
                'id' => $new_id,
                'value' => $type_details,
                'image' => $img_path,
                'message' => 'Description added successfully!'
            ]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $conn->error]);
        }
        $stmt->close();
        exit;
    }

    // 2. LOCATION MASTER
    if ($action === 'add_location_field') {
        $location_details = $conn->real_escape_string(trim($_POST['location_details'] ?? ''));
        if (empty($location_details)) {
            echo json_encode(['status' => 'error', 'message' => 'Location details required.']);
            exit;
        }
        $stmt = $conn->prepare("INSERT INTO quotation_table_location_field_master (location_details) VALUES (?)");
        $stmt->bind_param("s", $location_details);
        if ($stmt->execute()) {
            $cleaned_val = clean_option_text($location_details);
            echo json_encode(['status' => 'success', 'value' => $cleaned_val, 'message' => 'Location added successfully!']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $conn->error]);
        }
        $stmt->close();
        exit;
    }

    // 3. SECTION MASTER
    if ($action === 'add_section_field') {
        $section_details = $conn->real_escape_string(trim($_POST['section_details'] ?? ''));
        if (empty($section_details)) {
            echo json_encode(['status' => 'error', 'message' => 'Section details required.']);
            exit;
        }
        $stmt = $conn->prepare("INSERT INTO quotation_table_section_field_master (section_details) VALUES (?)");
        $stmt->bind_param("s", $section_details);
        if ($stmt->execute()) {
            $cleaned_val = clean_option_text($section_details);
            echo json_encode(['status' => 'success', 'value' => $cleaned_val, 'message' => 'Section added successfully!']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $conn->error]);
        }
        $stmt->close();
        exit;
    }

    // 4. IN FILL MATERIAL MASTER
    if ($action === 'add_in_fill_material') {
        $material_name = $conn->real_escape_string(trim($_POST['in_fill_material_name'] ?? ''));
        if (empty($material_name)) {
            echo json_encode(['status' => 'error', 'message' => 'Material name required.']);
            exit;
        }
        $stmt = $conn->prepare("INSERT INTO quotation_table_in_fill_material_master (in_fill_material_name) VALUES (?)");
        $stmt->bind_param("s", $material_name);
        if ($stmt->execute()) {
            $cleaned_val = clean_option_text($material_name);
            echo json_encode(['status' => 'success', 'value' => $cleaned_val, 'message' => 'In Fill Material added successfully!']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $conn->error]);
        }
        $stmt->close();
        exit;
    }
}

// ---------- UPDATE EXISTING QUOTATION ON FORM SUBMIT ----------
if (isset($_POST['submit'])) {
    try {
        $conn->begin_transaction();

        $quotation_type = $conn->real_escape_string(htmlspecialchars(trim($_POST['quotation_type'])));
        $heading_details = trim($_POST['main_heading_details']);
        $quotation_no = $conn->real_escape_string(htmlspecialchars(trim($_POST['quotation_no'])));
        $quotation_date = $conn->real_escape_string($_POST['quotation_date']);
        $client_id = (int)$_POST['client_id'];
        $site_id = (int)$_POST['site_id'];
        $window_category = $conn->real_escape_string(htmlspecialchars(trim($_POST['window_category'])));
        $header_remarks = $conn->real_escape_string(htmlspecialchars(trim($_POST['header_remarks'])));
        $print_header_text = trim($_POST['print_header_text'] ?? '');
        $site_address = isset($_POST['site_address']) ? $conn->real_escape_string(htmlspecialchars(trim($_POST['site_address']))) : '';
        $total_value = (float)$_POST['total_value'];
        $total_sft = (float)$_POST['total_sft'];
        $total_alum_each = (float)$_POST['total_alum_each'];
        $total_alum = (float)$_POST['total_alum'];
        $grand_total_amount = (float)$_POST['grand_total_value'];
        $gst_percent = (float)$_POST['gst_percent'];
        $remarks = $conn->real_escape_string(htmlspecialchars(trim($_POST['remarks'])));

        // Update quotation_master  
        $stmt = $conn->prepare("UPDATE quotation_master SET quotation_type=?, heading_details=?, quotation_no=?, quotation_date=?, client_id=?, site_id=?, window_category=?, header_remarks=?, print_header_text=?, total_value=?, total_sft=?, total_alum_each=?, total_alum=?, gst_percent=?, grand_total_amount=?, remarks=? WHERE quotation_id=?");
        $stmt->bind_param("ssssiisssddddddsi", $quotation_type, $heading_details, $quotation_no, $quotation_date, $client_id, $site_id, $window_category, $header_remarks, $print_header_text, $total_value, $total_sft, $total_alum_each, $total_alum, $gst_percent, $grand_total_amount, $remarks, $quotation_id);
        if (!$stmt->execute()) {
            throw new Exception("Failed to update quotation_master query: " . $conn->error);
        }
        $stmt->close();

        // Delete existing items to replace with updated rows
        $del_stmt = $conn->prepare("DELETE FROM quotation_details WHERE quotation_id = ?");
        $del_stmt->bind_param("i", $quotation_id);
        $del_stmt->execute();
        $del_stmt->close();

        if (isset($_POST['width']) && is_array($_POST['width'])) {
            foreach ($_POST['width'] as $index => $width) {
                $sl_no = $index + 1;
                $width_val = (int)$width;
                $height_val = (int)$_POST['height'][$index];

                $type_id = isset($_POST['type'][$index]) && $_POST['type'][$index] !== '' ? (int)$_POST['type'][$index] : 0;

                $location = $conn->real_escape_string(htmlspecialchars(trim($_POST['location'][$index] ?? '')));
                $section = $conn->real_escape_string(htmlspecialchars(trim($_POST['section'][$index] ?? '')));
                $in_fill_material = $conn->real_escape_string(htmlspecialchars(trim($_POST['in_fill_material'][$index] ?? '')));
                $qty_val = (int)$_POST['qty'][$index];
                $rate_val = (float)$_POST['rate'][$index];
                $value_val = (float)$_POST['value'][$index];
                $total_val = (float)$_POST['total'][$index];
                $avg_sft_val = (float)$_POST['avg_sft'][$index];
                $alum_each_kg_val = (float)$_POST['alum_each_kg'][$index];
                $alum_total_kg_val = (float)$_POST['alum_total_kg'][$index];
                $extra = $conn->real_escape_string(htmlspecialchars(trim($_POST['extra'][$index] ?? '')));

                $stmt = $conn->prepare("INSERT INTO quotation_details (quotation_id, sl_no, width, height, type, location, section, in_fill_material, qty, rate, value, total, avg_sft, alum_each_kg, alum_total_kg, extra) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param(
                    "iiddssssidddddds",
                    $quotation_id,
                    $sl_no,
                    $width_val,
                    $height_val,
                    $type_id,
                    $location,
                    $section,
                    $in_fill_material,
                    $qty_val,
                    $rate_val,
                    $value_val,
                    $total_val,
                    $avg_sft_val,
                    $alum_each_kg_val,
                    $alum_total_kg_val,
                    $extra
                );

                if (!$stmt->execute()) {
                    throw new Exception("Failed to execute quotation_details query: " . $conn->error);
                }
                $stmt->close();
            }
        }

        // Delete existing extra charges and insert new ones
        $del_charges = $conn->prepare("DELETE FROM quotation_extra_charges_field WHERE quotation_id = ?");
        $del_charges->bind_param("i", $quotation_id);
        $del_charges->execute();
        $del_charges->close();

        if (isset($_POST['below_fields_name'])) {
            foreach ($_POST['below_fields_name'] as $index => $charges_fields_name) {
                if (!empty($charges_fields_name)) {
                    $charges_fields_name = $conn->real_escape_string(htmlspecialchars(trim($charges_fields_name)));
                    $type_add_subtract = $conn->real_escape_string(htmlspecialchars(trim($_POST['type_add_subtract'][$index])));
                    $additional_amount = (float)$_POST['additional_amount'][$index];

                    $stmt = $conn->prepare("INSERT INTO quotation_extra_charges_field (quotation_id, charges_fields_name, type_add_subtract, additional_amount) VALUES (?, ?, ?, ?)");
                    $stmt->bind_param("issd", $quotation_id, $charges_fields_name, $type_add_subtract, $additional_amount);
                    if (!$stmt->execute()) {
                        throw new Exception("Failed to execute quotation_extra_charges_field query: " . $conn->error);
                    }
                    $stmt->close();
                }
            }
        }

        // Update Note Details
        $del_notes = $conn->prepare("DELETE FROM quotation_note_details WHERE quotation_id = ?");
        $del_notes->bind_param("i", $quotation_id);
        $del_notes->execute();
        $del_notes->close();

        if (!empty($_POST['note_details'])) {
            $note_details = $conn->real_escape_string(trim($_POST['note_details']));
            $stmt = $conn->prepare("INSERT INTO quotation_note_details (quotation_id, note_details) VALUES (?, ?)");
            $stmt->bind_param("is", $quotation_id, $note_details);
            if (!$stmt->execute()) {
                throw new Exception("Failed to execute quotation_note_details query: " . $conn->error);
            }
            $stmt->close();
        }

        // Update Tail Details (Terms & Conditions)
        $del_tail = $conn->prepare("DELETE FROM quotation_tail_details WHERE quotation_id = ?");
        $del_tail->bind_param("i", $quotation_id);
        $del_tail->execute();
        $del_tail->close();

        if (isset($_POST['tail_details']) && $_POST['tail_details'] !== '') {
            $tail_details = $conn->real_escape_string(trim($_POST['tail_details']));
            $stmt = $conn->prepare("INSERT INTO quotation_tail_details (quotation_id, tail_details) VALUES (?, ?)");
            if ($stmt) {
                $stmt->bind_param("is", $quotation_id, $tail_details);
                if (!$stmt->execute()) {
                    throw new Exception("Failed to execute quotation_tail_details query: " . $conn->error);
                }
                $stmt->close();
            }
        }

        $conn->commit();
        $_SESSION['alert_message'] = "Quotation updated successfully!";
        $_SESSION['alert_type'] = "success";

        $redirect_url = "quotation_short_details.php?id=" . $quotation_id . $back_suffix;
        header("Location: " . $redirect_url);
        exit;
    } catch (Exception $e) {
        app_log_exception($e);
        $conn->rollback();
        $_SESSION['alert_message'] = "Error: " . htmlspecialchars($e->getMessage());
        $_SESSION['alert_type'] = "danger";
    }
}

// ---------- FETCH EXISTING DATA FOR UPDATE ----------
$quotation_data = [];
$quotation_details = [];
$extra_charges = [];
$note_details = '';
$tail_details = '';

$stmt = $conn->prepare("SELECT qm.*, sm.site_address_line1, sm.site_address_line2 FROM quotation_master qm LEFT JOIN quotation_site_master sm ON qm.site_id = sm.site_id WHERE qm.quotation_id = ?");
$stmt->bind_param("i", $quotation_id);
$stmt->execute();
$quotation_data = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$quotation_data) {
    $_SESSION['alert_message'] = "Quotation record not found.";
    $_SESSION['alert_type'] = "danger";
    header("Location: quotation_report.php");
    exit;
}

$stmt = $conn->prepare("SELECT * FROM quotation_details WHERE quotation_id = ? ORDER BY sl_no");
$stmt->bind_param("i", $quotation_id);
$stmt->execute();
$quotation_details = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$stmt = $conn->prepare("SELECT * FROM quotation_extra_charges_field WHERE quotation_id = ?");
$stmt->bind_param("i", $quotation_id);
$stmt->execute();
$extra_charges = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$stmt = $conn->prepare("SELECT note_details FROM quotation_note_details WHERE quotation_id = ?");
$stmt->bind_param("i", $quotation_id);
$stmt->execute();
$res = $stmt->get_result();
if ($row = $res->fetch_assoc()) {
    $note_details = $row['note_details'] ?? '';
}
$stmt->close();

$stmt = $conn->prepare("SELECT tail_details FROM quotation_tail_details WHERE quotation_id = ?");
$stmt->bind_param("i", $quotation_id);
$stmt->execute();
$res = $stmt->get_result();
if ($row = $res->fetch_assoc()) {
    $tail_details = $row['tail_details'] ?? '';
}
$stmt->close();

// Fetch Master Data
$types_data = [];
$res = mysqli_query($conn, "SELECT id, type_details, image FROM quotation_table_type_field_master ORDER BY id");
while ($r = mysqli_fetch_assoc($res)) {
    $cleaned = clean_option_text($r['type_details']);
    if (!empty($cleaned)) {
        $img_file = trim($r['image'] ?? '');
        $img_path = 'assets/images/placeholder.png';
        if (!empty($img_file) && file_exists('uploads/quotation_table_type_field/' . $img_file)) {
            $img_path = 'uploads/quotation_table_type_field/' . $img_file;
        }
        $types_data[] = [
            'id' => $r['id'],
            'details' => $cleaned,
            'image' => $img_path
        ];
    }
}

$locations_data = [];
$res = mysqli_query($conn, "SELECT location_details FROM quotation_table_location_field_master ORDER BY id");
while ($r = mysqli_fetch_assoc($res)) {
    $cleaned = clean_option_text($r['location_details']);
    if (!empty($cleaned)) {
        $locations_data[] = $cleaned;
    }
}

$sections_data = [];
$res = mysqli_query($conn, "SELECT section_details FROM quotation_table_section_field_master ORDER BY id");
while ($r = mysqli_fetch_assoc($res)) {
    $cleaned = clean_option_text($r['section_details']);
    if (!empty($cleaned)) {
        $sections_data[] = $cleaned;
    }
}

$materials_data = [];
$res = mysqli_query($conn, "SELECT in_fill_material_name FROM quotation_table_in_fill_material_master ORDER BY id");
while ($r = mysqli_fetch_assoc($res)) {
    $cleaned = clean_option_text($r['in_fill_material_name']);
    if (!empty($cleaned)) {
        $materials_data[] = $cleaned;
    }
}

$alert_message = '';
$alert_type = '';
if (isset($_SESSION['alert_message'])) {
    $alert_message = htmlspecialchars($_SESSION['alert_message']);
    $alert_type = $_SESSION['alert_type'];
    unset($_SESSION['alert_message'], $_SESSION['alert_type']);
}
?>

<!doctype html>
<html lang="en">

<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>Edit Quotation</title>
    <?php include "./plugins/header_links.php"; ?>
    <link href="https://cdn.quilljs.com/1.3.6/quill.snow.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;700&display=swap" rel="stylesheet">

    <style>
        body { margin: 0; overflow-x: hidden !important; }
        table { width: 100%; border-collapse: collapse; border: 1px solid #9da0a3; }
        td { border: 1px solid #9da0a3 !important; vertical-align: middle; }
        th { border: 1px solid #9da0a3 !important; background-color: #507596 !important; color: white !important; text-align: center !important; }

        #challanDetailsTable { table-layout: fixed; width: 100%; max-width: 100%; }
        #challanDetailsTable th { font-size: 14px !important; padding: 3px 2px !important; vertical-align: middle !important; }
        #challanDetailsTable td { font-size: 14px !important; padding: 3px 2px !important; vertical-align: middle !important; }

        /* Cells that wrap a select + inline "+" add button: the flex row must fill the
           cell exactly like a plain input does, with no extra margins throwing off alignment. */
        #challanDetailsTable td .inline-select-group {
            display: flex !important;
            align-items: center !important;
            width: 100% !important;
            height: 26px !important;
            gap: 3px !important;
        }
        #challanDetailsTable td .inline-select-group select {
            flex: 1 1 auto !important;
            min-width: 0 !important;
            margin: 0 !important;
        }

        #challanDetailsTable td input,
        #challanDetailsTable td select:not(.select2-hidden-accessible),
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

        /* select2 hides the original <select> off-canvas via its own !important rules
           (width:1px, clip, position:absolute). Never let page CSS fight that, or the
           hidden element's true content width leaks into the table's layout and pushes
           the whole page into horizontal scroll. */
        #challanDetailsTable td select.select2-hidden-accessible {
            width: 1px !important;
            max-width: 1px !important;
        }

        /* Numeric columns are always right-aligned regardless of any text-center/text-start left on the element */
        #challanDetailsTable td input.qty,
        #challanDetailsTable td input.rate,
        #challanDetailsTable td input.value,
        #challanDetailsTable td input.total,
        #challanDetailsTable td input.avg_sft,
        #challanDetailsTable td input.alum_each_kg,
        #challanDetailsTable td input.alum_total_kg,
        #challanDetailsTable td input.additional-amount,
        #challanDetailsTable td input#total_value,
        #challanDetailsTable td input#total_sft,
        #challanDetailsTable td input#total_alum_each,
        #challanDetailsTable td input#total_alum,
        #challanDetailsTable td input#sub_total_value,
        #challanDetailsTable td input#gst_amount,
        #challanDetailsTable td input#grand_total_value {
            text-align: right !important;
        }

        #challanDetailsTable td select {
            padding-right: 14px !important;
            background-position: right 2px center !important;
            background-size: 10px 10px !important;
        }

        /* Row labels: Total / SUB TOTAL / GST CHARGES / GRAND TOTAL - all the same size/weight */
        #challanDetailsTable td.summary-label {
            font-size: 14px !important;
            font-weight: 700 !important;
            text-align: right !important;
        }

        /* Additional Charges / Discount field-select cell */
        #challanDetailsTable td.field-select-cell {
            text-align: left !important;
            padding: 2px 6px !important;
        }
        #challanDetailsTable td.field-select-cell .field-select-inline {
            display: flex;
            align-items: center;
            gap: 6px;
        }
        #challanDetailsTable td.field-select-cell select.below_fields_name {
            width: auto !important;
            flex: 1 1 auto !important;
            min-width: 0 !important;
            margin: 0 !important;
        }
        #challanDetailsTable td.field-select-cell .type_add_subtract {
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
        #challanDetailsTable td.field-select-cell .type_add_subtract.sign-plus {
            background-color: #d4f4dd !important;
            color: #14803c !important;
            border-color: #57c584 !important;
        }
        #challanDetailsTable td.field-select-cell .type_add_subtract.sign-minus {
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
        #challanDetailsTable td.gst-label input#gst_percent {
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

        /* "+" add-row / trash-remove action buttons in the Additional Charges / Discount rows */
        #challanDetailsTable .btn-add {
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
            width: 100% !important;
            height: 26px !important;
            background-color: rgb(0, 185, 62) !important;
            color: #fff !important;
            border: none !important;
            border-radius: 4px !important;
            font-size: 12px !important;
            line-height: 1 !important;
            cursor: pointer !important;
            margin: 0 !important;
            padding: 0 !important;
        }
        #challanDetailsTable .btn-add:hover {
            background-color: rgb(2, 126, 53) !important;
        }

        #challanDetailsTable .btn-round-off {
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
            width: 100% !important;
            height: 26px !important;
            background-color: #eaf0f5 !important;
            color: #357ddc !important;
            border: 1px solid #b9d3ec !important;
            border-radius: 4px !important;
            font-size: 13px !important;
            line-height: 1 !important;
            cursor: pointer !important;
            margin: 0 !important;
            padding: 0 !important;
        }
        #challanDetailsTable .btn-round-off:hover {
            background-color: #d7e6f5 !important;
        }

        #challanDetailsTable td textarea {
            height: 26px !important;
            line-height: 24px !important;
            padding: 1px 2px !important;
            resize: none !important;
            overflow: hidden !important;
            white-space: nowrap !important;
        }

        #challanDetailsTable td input:focus,
        #challanDetailsTable td select:focus,
        #challanDetailsTable td textarea:focus {
            border-color: #507596 !important;
            box-shadow: 0 0 0 2px rgba(80, 117, 150, 0.25) !important;
        }

        #challanDetailsTable td input[readonly],
        #challanDetailsTable td textarea[readonly] {
            background-color: #eef1f4 !important;
            border-color: #dfe3e8 !important;
        }

        tbody tr:nth-child(even) { background-color: rgba(0, 0, 0, 0.05) !important; }
        tbody tr:hover { background-color: rgba(0, 0, 0, 0.1) !important; }

        .grand-total { font-weight: bold !important; background-color: #507596 !important; color: white !important; }

        #challanDetailsTable td.action-cell {
            padding: 2px !important;
            text-align: center !important;
        }
        .btn-remove {
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
            width: 100% !important;
            height: 26px !important;
            background-color: #fff !important;
            color: #c82333 !important;
            border: 1.5px solid #c82333 !important;
            border-radius: 4px !important;
            box-shadow: none !important;
            font-size: 12px !important;
            line-height: 1 !important;
            cursor: pointer !important;
            margin: 0 !important;
            padding: 0 !important;
        }
        .btn-remove:hover { background-color: #c82333 !important; color: #fff !important; }

        .btn-inline-add {
            font-size: 11px !important;
            padding: 1px 5px !important;
            border-radius: 3px !important;
            margin: 0 !important;
            flex-shrink: 0;
            height: 26px !important;
            line-height: 22px !important;
        }

        .action-btn {
            font-size: 15px !important;
            padding: 9px 22px !important;
            border: none !important;
            border-radius: 5px !important;
            cursor: pointer !important;
            display: inline-flex !important;
            align-items: center !important;
            gap: 8px !important;
        }

        .form-footer-actions {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 14px;
            flex-wrap: wrap;
            position: sticky;
            bottom: 0;
            z-index: 30;
            background-color: #fff !important;
            padding: 14px 18px !important;
            border-top: 2px solid #507596;
            box-shadow: 0 -3px 10px rgba(0, 0, 0, 0.18);
        }

        .form-footer-buttons { display: flex; align-items: center; gap: 14px; }
        .form-footer-buttons .action-btn { font-size: 16px !important; padding: 11px 26px !important; }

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

        .btn-success.action-btn { background-color: rgb(0, 185, 62) !important; color: white !important; box-shadow: 0 2px 4px rgba(0, 0, 0, 0.5) !important; }
        .btn-success.action-btn:hover { background-color: rgb(2, 126, 53) !important; color: white !important; }
        .btn-add.action-btn { background-color: rgb(0, 185, 62) !important; color: white !important; box-shadow: 0 2px 4px rgba(0, 0, 0, 0.5) !important; }
        .btn-add.action-btn:hover { background-color: rgb(2, 126, 53) !important; color: white !important; }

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
        tfoot td { position: sticky; bottom: 0; z-index: 2; background-color: #507596 !important; color: white !important; }

        .ql-container { background: #ffffff; border: 1px solid #ced4da; height: 150px; }
        .ql-editor { height: 150px; font-weight: normal !important; }
        .ql-editor strong, .ql-editor b { font-weight: bold !important; }
        #notes_editor.ql-container,
        #tail_editor.ql-container {
            height: 280px;
        }
        #notes_editor .ql-editor,
        #tail_editor .ql-editor {
            height: 280px;
        }
        #print_header_editor.ql-container,
        #print_header_editor .ql-editor {
            height: 90px;
        }

        /* Custom Font Family Definitions for Quill Editor & Content Display */
        .ql-font-arial { font-family: Arial, Helvetica, sans-serif; }
        .ql-font-roboto { font-family: 'Roboto', Arial, sans-serif; }
        .ql-font-times-new-roman { font-family: 'Times New Roman', Times, serif; }
        .ql-font-georgia { font-family: Georgia, 'Times New Roman', serif; }
        .ql-font-verdana { font-family: Verdana, Geneva, sans-serif; }
        .ql-font-tahoma { font-family: Tahoma, Geneva, sans-serif; }
        .ql-font-trebuchet { font-family: 'Trebuchet MS', Helvetica, sans-serif; }
        .ql-font-impact { font-family: Impact, Charcoal, sans-serif; }
        .ql-font-courier-new { font-family: 'Courier New', Courier, monospace; }
        .ql-font-helvetica { font-family: Helvetica, Arial, sans-serif; }
        .ql-font-lucida { font-family: 'Lucida Console', Monaco, monospace; }
        .ql-font-comic-sans { font-family: 'Comic Sans MS', cursive, sans-serif; }
        .ql-font-calibri { font-family: Calibri, 'Segoe UI', Tahoma, sans-serif; }

        /* Display Font Names nicely in the Quill Font Picker Dropdown */
        .ql-snow .ql-picker.ql-font .ql-picker-label[data-value="arial"]::before,
        .ql-snow .ql-picker.ql-font .ql-picker-item[data-value="arial"]::before { content: "Arial"; font-family: Arial, Helvetica, sans-serif; }

        .ql-snow .ql-picker.ql-font .ql-picker-label[data-value="roboto"]::before,
        .ql-snow .ql-picker.ql-font .ql-picker-item[data-value="roboto"]::before { content: "Roboto"; font-family: 'Roboto', Arial, sans-serif; }

        .ql-snow .ql-picker.ql-font .ql-picker-label[data-value="times-new-roman"]::before,
        .ql-snow .ql-picker.ql-font .ql-picker-item[data-value="times-new-roman"]::before { content: "Times New Roman"; font-family: 'Times New Roman', Times, serif; }

        .ql-snow .ql-picker.ql-font .ql-picker-label[data-value="georgia"]::before,
        .ql-snow .ql-picker.ql-font .ql-picker-item[data-value="georgia"]::before { content: "Georgia"; font-family: Georgia, 'Times New Roman', serif; }

        .ql-snow .ql-picker.ql-font .ql-picker-label[data-value="verdana"]::before,
        .ql-snow .ql-picker.ql-font .ql-picker-item[data-value="verdana"]::before { content: "Verdana"; font-family: Verdana, Geneva, sans-serif; }

        .ql-snow .ql-picker.ql-font .ql-picker-label[data-value="tahoma"]::before,
        .ql-snow .ql-picker.ql-font .ql-picker-item[data-value="tahoma"]::before { content: "Tahoma"; font-family: Tahoma, Geneva, sans-serif; }

        .ql-snow .ql-picker.ql-font .ql-picker-label[data-value="trebuchet"]::before,
        .ql-snow .ql-picker.ql-font .ql-picker-item[data-value="trebuchet"]::before { content: "Trebuchet MS"; font-family: 'Trebuchet MS', Helvetica, sans-serif; }

        .ql-snow .ql-picker.ql-font .ql-picker-label[data-value="impact"]::before,
        .ql-snow .ql-picker.ql-font .ql-picker-item[data-value="impact"]::before { content: "Impact"; font-family: Impact, Charcoal, sans-serif; }

        .ql-snow .ql-picker.ql-font .ql-picker-label[data-value="courier-new"]::before,
        .ql-snow .ql-picker.ql-font .ql-picker-item[data-value="courier-new"]::before { content: "Courier New"; font-family: 'Courier New', Courier, monospace; }

        .ql-snow .ql-picker.ql-font .ql-picker-label[data-value="helvetica"]::before,
        .ql-snow .ql-picker.ql-font .ql-picker-item[data-value="helvetica"]::before { content: "Helvetica"; font-family: Helvetica, Arial, sans-serif; }

        .ql-snow .ql-picker.ql-font .ql-picker-label[data-value="lucida"]::before,
        .ql-snow .ql-picker.ql-font .ql-picker-item[data-value="lucida"]::before { content: "Lucida Console"; font-family: 'Lucida Console', Monaco, monospace; }

        .ql-snow .ql-picker.ql-font .ql-picker-label[data-value="comic-sans"]::before,
        .ql-snow .ql-picker.ql-font .ql-picker-item[data-value="comic-sans"]::before { content: "Comic Sans"; font-family: 'Comic Sans MS', cursive, sans-serif; }

        .ql-snow .ql-picker.ql-font .ql-picker-label[data-value="calibri"]::before,
        .ql-snow .ql-picker.ql-font .ql-picker-item[data-value="calibri"]::before { content: "Calibri"; font-family: Calibri, 'Segoe UI', Tahoma, sans-serif; }

        /* Font picker dropdown: keep it above everything and cap its height so it scrolls */
        .ql-toolbar .ql-picker,
        .ql-snow .ql-picker.ql-expanded {
            z-index: 2000;
        }
        .ql-snow .ql-picker.ql-font .ql-picker-options {
            max-height: 220px;
            overflow-y: auto;
            min-width: max-content;
        }
        .ql-snow .ql-picker.ql-font {
            width: max-content !important;
            min-width: 108px;
        }
        /* Keep Quill's original SVG dropdown arrow, reserve space so long font
           names (e.g. Times New Roman) never run underneath it */
        .ql-snow .ql-picker.ql-font .ql-picker-label {
            padding-right: 24px !important;
        }
        .ql-snow .ql-picker.ql-font .ql-picker-label,
        .ql-snow .ql-picker.ql-font .ql-picker-options {
            white-space: nowrap;
        }
        .ql-snow .ql-tooltip {
            z-index: 2001;
        }
        .ql-container.ql-snow {
            z-index: 1;
        }
        .error-message { color: #c82333; font-size: 12px; display: none; text-align: right; }

        .select2-container {
            flex: 1;
            min-width: 0;
        }
        .select2-container--default .select2-selection--single {
            height: 26px !important;
            line-height: 24px !important;
            border: 1px solid #ccd0d5 !important;
            border-radius: 2px !important;
            padding: 0 4px !important;
        }
        .select2-container--default .select2-selection--single .select2-selection__rendered {
            line-height: 24px !important;
            padding-left: 0 !important;
            color: #000 !important;
            font-size: 12px !important;
            font-weight: normal !important;
        }
        .select2-container--default .select2-selection--single .select2-selection__arrow {
            height: 24px !important;
        }
        .select2-item-container {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 2px 0;
        }
        .select2-item-img {
            width: 50px;
            height: 50px;
            object-fit: cover;
            border-radius: 4px;
            border: 1px solid #dee2e6;
            flex-shrink: 0;
        }
        .select2-item-text {
            font-size: 13px;
            font-weight: normal;
            color: #212529;
            white-space: normal;
            word-break: break-word;
        }
        .select2-selected-container {
            display: flex;
            align-items: center;
            gap: 6px;
            height: 100%;
        }
        .select2-selected-img {
            width: 20px;
            height: 20px;
            object-fit: cover;
            border-radius: 3px;
            border: 1px solid #ccc;
            flex-shrink: 0;
        }
        .select2-selected-text {
            font-size: 12px;
            font-weight: normal;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .select2-dropdown {
            z-index: 9999 !important;
            max-width: 90vw;
        }
        .select2-container {
            max-width: 100%;
        }

        body.wo-full-screen .app-sidebar {
            display: none !important;
        }
        body.wo-full-screen .app-main {
            margin-left: 0 !important;
        }
        body.wo-full-screen .app-header {
            margin-left: 0 !important;
        }

        /* Header info table (Client / Site / Quotation No / Date / Category / Remark) */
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
        .header-info-table input.form-control,
        .header-info-table select.form-select {
            font-size: 14px !important;
            font-weight: normal !important;
            padding: 4px 8px !important;
        }
        .header-info-table .blank-cell {
            background-color: transparent !important;
            border: none !important;
        }
        .header-info-table input#site_address {
            background-color: #eef1f4 !important;
            color: #333 !important;
            cursor: default !important;
        }
    </style>
    <script>
        function convert_data_to_upper(x) {
            if (x && (x.tagName === 'INPUT' || x.tagName === 'TEXTAREA')) {
                x.value = x.value.toUpperCase();
            }
        }

        function check_decimal(x) {
            var validChars = "0123456789.";
            var i = 0,
                numberOfDecimalPoints = 0;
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
                                    <form id="quotationForm" method="POST" action="" class="bg-secondary-subtle p-2">
                                        <input type="text" hidden class="form-control form-control-sm" id="quotation_type" name="quotation_type" value="<?php echo htmlspecialchars($quotation_data['quotation_type'] ?? 'SHORT'); ?>" readonly>
                                        <input type="hidden" name="back" value="<?php echo htmlspecialchars($back_param); ?>">

                                        <table class="header-info-table mb-2">
                                            <tbody>
                                                <tr>
                                                    <td class="label-cell">Quotation No <span class="text-danger">*</span></td>
                                                    <td class="input-cell">
                                                        <div style="position: relative;">
                                                            <input type="text" class="form-control form-control-sm" id="quotation_no" name="quotation_no" value="<?php echo htmlspecialchars($quotation_data['quotation_no'] ?? ''); ?>" readonly required style="padding-right: 32px;">
                                                            <button type="button" id="editQuotationNoBtn" title="Edit Quotation No" style="position: absolute; right: 4px; top: 50%; transform: translateY(-50%); border: none; background: transparent; padding: 0 4px; cursor: pointer; z-index: 5; height: 22px; line-height: 22px; outline: none; box-shadow: none;">
                                                                <i class="fa-regular fa-pen-to-square" id="editQuotationNoIcon" style="font-size: 13px; color: #6c757d;"></i>
                                                            </button>
                                                        </div>
                                                    </td>
                                                    <td class="label-cell">Client <span class="text-danger">*</span></td>
                                                    <td class="input-cell">
                                                        <select class="form-select form-select-sm" id="client_id" name="client_id" required style="width: 100%;">
                                                            <option value="">Select Client</option>
                                                            <?php
                                                            $stmt = $conn->prepare("SELECT client_id, client_name FROM quotation_client_master ORDER BY client_name ASC");
                                                            $stmt->execute();
                                                            $result = $stmt->get_result();
                                                            while ($row = $result->fetch_assoc()) {
                                                                $clean_client_name = clean_option_text($row['client_name']);
                                                                $selected = ($row['client_id'] == $quotation_data['client_id']) ? 'selected' : '';
                                                                echo "<option value='" . htmlspecialchars($row['client_id']) . "' $selected>" . htmlspecialchars($clean_client_name) . "</option>";
                                                            }
                                                            $stmt->close();
                                                            ?>
                                                        </select>
                                                    </td>
                                                    <td class="label-cell">Window Category</td>
                                                    <td class="input-cell">
                                                        <input type="text" class="form-control form-control-sm" id="window_category" name="window_category" value="<?php echo htmlspecialchars($quotation_data['window_category'] ?? 'FIXED WINDOWS'); ?>" required>
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td class="label-cell">Quotation Date <span class="text-danger">*</span></td>
                                                    <td class="input-cell">
                                                        <input type="date" class="form-control form-control-sm text-start" id="quotation_date" name="quotation_date" value="<?php echo htmlspecialchars($quotation_data['quotation_date'] ?? date('Y-m-d')); ?>" required>
                                                    </td>
                                                    <td class="label-cell">Site <span class="text-danger">*</span></td>
                                                    <td class="input-cell">
                                                        <select class="form-select form-select-sm" id="site_id" name="site_id" required style="width:100%;">
                                                            <option value="">Select Site</option>
                                                        </select>
                                                    </td>
                                                    <td class="label-cell">Header Remark</td>
                                                    <td class="input-cell">
                                                        <input type="text" class="form-control form-control-sm" id="header_remarks" name="header_remarks" value="<?php echo htmlspecialchars($quotation_data['header_remarks'] ?? ''); ?>">
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td class="blank-cell"></td>
                                                    <td class="blank-cell"></td>
                                                    <td class="label-cell">Site Address</td>
                                                    <td class="input-cell" colspan="3">
                                                        <input type="text" class="form-control form-control-sm" id="site_address" name="site_address" value="" readonly tabindex="-1">
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>

                                        <div style="background-color: #fff;" class="p-2 mb-2 border rounded">
                                            <label for="print_header_text" class="form-label">Print Header Text (Top Right Corner, from 2nd Page)</label>
                                            <div id="print_header_editor" class="form-control form-control-sm"></div>
                                            <textarea class="form-control form-control-sm" name="print_header_text" id="print_header_text" style="display:none;"><?php echo htmlspecialchars($quotation_data['print_header_text'] ?? ''); ?></textarea>
                                        </div>

                                        <div style="background-color: #fff;" class="p-2 mb-2 border rounded">
                                            <label for="main_heading_details" class="form-label">Quotation Heading <span class="text-danger">*</span></label>
                                            <div class="row note-row">
                                                <div class="col-md-12">
                                                    <div id="heading_editor" class="form-control form-control-sm"></div>
                                                    <textarea class="form-control form-control-sm main_heading_details required" name="main_heading_details" id="main_heading_details" style="display:none;" required><?php echo htmlspecialchars($quotation_data['heading_details'] ?? ''); ?></textarea>
                                                </div>
                                            </div>
                                        </div>

                                        <?php
                                        $query = "SELECT `id`, `field_no`, `field_name` FROM `quotation_table_fields_master` WHERE 1 ORDER by id";
                                        $result = mysqli_query($conn, $query);
                                        $field_name_key = array();
                                        while ($row = mysqli_fetch_assoc($result)) {
                                            $field_name_key[$row['field_no']] = $row['field_name'];
                                        }
                                        ?>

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
                                                    <col style="width:4.5%">
                                                    <col style="width:3%">
                                                </colgroup>
                                                <thead>
                                                    <tr>
                                                        <th>#</th>
                                                        <th><?php echo isset($field_name_key[2]) ? $field_name_key[2] : 'Width'; ?></th>
                                                        <th>X</th>
                                                        <th><?php echo isset($field_name_key[3]) ? $field_name_key[3] : 'Height'; ?></th>
                                                        <th>Details</th>
                                                        <th><?php echo isset($field_name_key[5]) ? $field_name_key[5] : 'Location'; ?></th>
                                                        <th><?php echo isset($field_name_key[6]) ? $field_name_key[6] : 'Section'; ?></th>
                                                        <th><?php echo isset($field_name_key[7]) ? $field_name_key[7] : 'In Fill Material'; ?></th>
                                                        <th><?php echo isset($field_name_key[8]) ? $field_name_key[8] : 'Qty'; ?></th>
                                                        <th>Rate (Each Rs.)</th>
                                                        <th>Value (Rs.)</th>
                                                        <th><?php echo isset($field_name_key[11]) ? $field_name_key[11] : 'Total SFT'; ?></th>
                                                        <th><?php echo isset($field_name_key[12]) ? $field_name_key[12] : 'Avg SFT'; ?></th>
                                                        <th>ALUM EACH (Kg.)</th>
                                                        <th><?php echo isset($field_name_key[14]) ? $field_name_key[14] : 'Alum Total'; ?></th>
                                                        <th><?php echo isset($field_name_key[15]) ? $field_name_key[15] : 'Extra'; ?></th>
                                                        <th></th>
                                                    </tr>
                                                </thead>
                                                <tbody id="dynamicRows">
                                                    <?php
                                                    if (empty($quotation_details)) {
                                                        $quotation_details = [[]]; // Fallback to 1 blank row
                                                    }
                                                    foreach ($quotation_details as $idx => $detail):
                                                    ?>
                                                        <tr class="dynamic-row">
                                                            <td class="row-number text-center"><?php echo $idx + 1; ?></td>
                                                            <td><input type="text" class="width text-center" name="width[]" value="<?php echo htmlspecialchars($detail['width'] ?? ''); ?>" maxlength="5" oninput="check_integer(this);" required></td>
                                                            <td class="text-center">X</td>
                                                            <td><input type="text" class="height text-center" name="height[]" value="<?php echo htmlspecialchars($detail['height'] ?? ''); ?>" maxlength="5" oninput="check_integer(this);" required></td>

                                                            <td>
                                                                <div class="inline-select-group">
                                                                    <select name="type[]" class="form-select form-select-sm type">
                                                                        <option value="">Select Details</option>
                                                                        <?php foreach ($types_data as $td):
                                                                            $sel_type = (isset($detail['type']) && $detail['type'] == $td['id']) ? 'selected' : '';
                                                                        ?>
                                                                            <option value="<?php echo htmlspecialchars($td['id']); ?>" data-image="<?php echo htmlspecialchars($td['image']); ?>" <?php echo $sel_type; ?>>
                                                                                <?php echo htmlspecialchars($td['details']); ?>
                                                                            </option>
                                                                        <?php endforeach; ?>
                                                                    </select>
                                                                    <button type="button" class="btn btn-sm btn-primary btn-inline-add open-type-modal" title="Add Details">+</button>
                                                                </div>
                                                            </td>

                                                            <td>
                                                                <div class="inline-select-group">
                                                                    <select name="location[]" class="form-select form-select-sm location">
                                                                        <option value="">Select Location</option>
                                                                        <?php foreach ($locations_data as $ld):
                                                                            $sel_loc = (isset($detail['location']) && $detail['location'] == $ld) ? 'selected' : '';
                                                                        ?>
                                                                            <option value="<?php echo htmlspecialchars($ld); ?>" <?php echo $sel_loc; ?>><?php echo htmlspecialchars($ld); ?></option>
                                                                        <?php endforeach; ?>
                                                                    </select>
                                                                    <button type="button" class="btn btn-sm btn-primary btn-inline-add open-location-modal" title="Add Location">+</button>
                                                                </div>
                                                            </td>

                                                            <td>
                                                                <div class="inline-select-group">
                                                                    <select name="section[]" class="form-select form-select-sm section">
                                                                        <option value="">Select Section</option>
                                                                        <?php foreach ($sections_data as $sd):
                                                                            $sel_sec = (isset($detail['section']) && $detail['section'] == $sd) ? 'selected' : '';
                                                                        ?>
                                                                            <option value="<?php echo htmlspecialchars($sd); ?>" <?php echo $sel_sec; ?>><?php echo htmlspecialchars($sd); ?></option>
                                                                        <?php endforeach; ?>
                                                                    </select>
                                                                    <button type="button" class="btn btn-sm btn-primary btn-inline-add open-section-modal" title="Add Section">+</button>
                                                                </div>
                                                            </td>

                                                            <td>
                                                                <div class="inline-select-group">
                                                                    <select name="in_fill_material[]" class="form-select form-select-sm in_fill_material">
                                                                        <option value="">Select Material</option>
                                                                        <?php foreach ($materials_data as $md):
                                                                            $sel_mat = (isset($detail['in_fill_material']) && $detail['in_fill_material'] == $md) ? 'selected' : '';
                                                                        ?>
                                                                            <option value="<?php echo htmlspecialchars($md); ?>" <?php echo $sel_mat; ?>><?php echo htmlspecialchars($md); ?></option>
                                                                        <?php endforeach; ?>
                                                                    </select>
                                                                    <button type="button" class="btn btn-sm btn-primary btn-inline-add open-material-modal" title="Add Material">+</button>
                                                                </div>
                                                            </td>

                                                            <td><input type="text" class="qty" name="qty[]" value="<?php echo htmlspecialchars($detail['qty'] ?? ''); ?>" oninput="check_decimal(this);" required></td>
                                                            <td><input type="text" class="rate" name="rate[]" value="<?php echo htmlspecialchars($detail['rate'] ?? ''); ?>" oninput="check_decimal(this);" required></td>
                                                            <td><input type="text" class="value" name="value[]" value="<?php echo htmlspecialchars($detail['value'] ?? ''); ?>" readonly></td>
                                                            <td><input type="text" class="total" name="total[]" value="<?php echo htmlspecialchars($detail['total'] ?? ''); ?>" readonly></td>
                                                            <td><input type="text" class="avg_sft" name="avg_sft[]" value="<?php echo htmlspecialchars($detail['avg_sft'] ?? ''); ?>" readonly></td>
                                                            <td><input type="text" class="alum_each_kg" name="alum_each_kg[]" value="<?php echo htmlspecialchars($detail['alum_each_kg'] ?? ''); ?>" oninput="check_decimal(this);" required></td>
                                                            <td><input type="text" class="alum_total_kg" name="alum_total_kg[]" value="<?php echo htmlspecialchars($detail['alum_total_kg'] ?? ''); ?>" readonly></td>
                                                            <td><input type="text" class="extra text-start" name="extra[]" value="<?php echo htmlspecialchars($detail['extra'] ?? ''); ?>" oninput="convert_data_to_upper(this);"></td>
                                                            <td class="action-cell"><button type="button" class="btn-remove" title="Remove row"><i class="fa-regular fa-trash-can"></i></button></td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                                <tbody>
                                                    <tr class="grand-total">
                                                        <td colspan="10" class="summary-label">Total</td>
                                                        <td><input type="text" class="text-end fw-bold" id="total_value" name="total_value" value="<?php echo htmlspecialchars($quotation_data['total_value'] ?? '0.00'); ?>" readonly></td>
                                                        <td><input type="text" class="text-end fw-bold" id="total_sft" name="total_sft" value="<?php echo htmlspecialchars($quotation_data['total_sft'] ?? '0.000'); ?>" readonly></td>
                                                        <td colspan="1"></td>
                                                        <td><input type="text" class="text-end fw-bold" id="total_alum_each" name="total_alum_each" value="<?php echo htmlspecialchars($quotation_data['total_alum_each'] ?? '0.000'); ?>" readonly></td>
                                                        <td><input type="text" class="text-end fw-bold" id="total_alum" name="total_alum" value="<?php echo htmlspecialchars($quotation_data['total_alum'] ?? '0.000'); ?>" readonly></td>
                                                        <td colspan="2"></td>
                                                    </tr>
                                                </tbody>
                                                <tbody id="additionalFields">
                                                    <?php
                                                    if (empty($extra_charges)) {
                                                        $extra_charges = [[]]; // Fallback to 1 row
                                                    }
                                                    foreach ($extra_charges as $c_idx => $charge):
                                                    ?>
                                                        <tr class="additional-row">
                                                            <td colspan="7" class="summary-label"></td>

                                                            <!-- Dropdown + sign field side-by-side in same cell -->
                                                            <td colspan="3" class="field-select-cell">
                                                                <div class="field-select-inline">
                                                                    <select name="below_fields_name[]" class="below_fields_name form-select form-select-sm">
                                                                        <option value="">Select Field</option>
                                                                        <?php
                                                                        $stmt = $conn->prepare("SELECT below_fields_name, type_add_subtract FROM quotation_table_below_fields_master");
                                                                        $stmt->execute();
                                                                        $bf_result = $stmt->get_result();
                                                                        while ($row = $bf_result->fetch_assoc()) {
                                                                            $below_fields_name = clean_option_text($row['below_fields_name']);
                                                                            $type = htmlspecialchars($row['type_add_subtract']);
                                                                            $sel_bf = (isset($charge['charges_fields_name']) && $charge['charges_fields_name'] == $below_fields_name) ? 'selected' : '';
                                                                        ?>
                                                                            <option value="<?php echo htmlspecialchars($below_fields_name); ?>" data-type="<?php echo $type; ?>" <?php echo $sel_bf; ?>><?php echo htmlspecialchars($below_fields_name); ?></option>
                                                                        <?php
                                                                        }
                                                                        $stmt->close();
                                                                        ?>
                                                                    </select>
                                                                    <?php
                                                                    $sign_val = $charge['type_add_subtract'] ?? '';
                                                                    $sign_class = $sign_val === '+' ? 'sign-plus' : ($sign_val === '-' ? 'sign-minus' : '');
                                                                    ?>
                                                                    <input type="text" class="type_add_subtract text-center <?php echo $sign_class; ?>" name="type_add_subtract[]" value="<?php echo htmlspecialchars($sign_val); ?>" readonly>
                                                                </div>
                                                                <div class="error-message">Field already selected</div>
                                                            </td>

                                                            <!-- Clean amount field cell -->
                                                            <td>
                                                                <input type="text" class="additional-amount text-end" name="additional_amount[]" value="<?php echo htmlspecialchars($charge['additional_amount'] ?? ''); ?>" placeholder="0.00" oninput="check_decimal(this);">
                                                            </td>

                                                            <!-- Action button cell -->
                                                            <td class="action-cell">
                                                                <?php if ($c_idx === 0): ?>
                                                                    <button type="button" class="btn-add"><i class="fa-solid fa-plus"></i></button>
                                                                <?php else: ?>
                                                                    <button type="button" class="btn-remove" title="Remove row"><i class="fa-regular fa-trash-can"></i></button>
                                                                <?php endif; ?>
                                                            </td>

                                                            <td colspan="5"></td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                                <tbody>
                                                    <tr class="summary-row">
                                                        <td colspan="10" class="summary-label">SUB TOTAL</td>
                                                        <td><input type="text" class="text-end fw-bold" id="sub_total_value" name="sub_total_value" value="0.00" readonly></td>
                                                        <td colspan="6"></td>
                                                    </tr>
                                                    <tr class="summary-row">
                                                        <td colspan="10" class="summary-label gst-label">
                                                            <span class="gst-inline-label">
                                                                <input type="text" class="text-center" id="gst_percent" name="gst_percent" value="<?php echo htmlspecialchars($quotation_data['gst_percent'] ?? ''); ?>" placeholder="0.00" oninput="check_decimal(this); updateGrandTotal();">
                                                                <span class="gst-suffix">% GST</span>
                                                            </span>
                                                        </td>
                                                        <td class="gst-cell">
                                                            <input type="text" class="text-end w-100" id="gst_amount" name="gst_amount" value="0.00" readonly>
                                                        </td>
                                                        <td colspan="6"></td>
                                                    </tr>
                                                    <tr class="summary-row">
                                                        <td colspan="10" class="summary-label">GRAND TOTAL</td>
                                                        <td><input type="text" class="text-end fw-bold" id="grand_total_value" name="grand_total_value" value="<?php echo htmlspecialchars($quotation_data['grand_total_amount'] ?? '0.00'); ?>" readonly></td>
                                                        <td class="action-cell">
                                                            <button type="button" id="roundOffGrandTotal" class="btn-round-off" title="Round off to nearest whole number"><i class="fa-solid fa-arrow-turn-down"></i></button>
                                                        </td>
                                                        <td colspan="5"></td>
                                                    </tr>
                                                </tbody>
                                            </table>
                                        </div>

                                        <div class="text-end mt-2 mb-2 mr-2">
                                            <button type="button" id="addRow" class="btn btn-add action-btn"><i class="fa-solid fa-plus"></i> Add Item</button>
                                        </div>

                                        <div id="note_description" class="p-2 mb-2 border rounded bg-white">
                                            <label for="note_details" class="form-label">Notes: <span class="text-danger">*</span></label>
                                            <div class="row note-row">
                                                <div class="col-md-12">
                                                    <div id="notes_editor" class="form-control form-control-sm"></div>
                                                    <textarea class="form-control form-control-sm note_details required" name="note_details" id="note_details" style="display:none;" required><?php echo htmlspecialchars($note_details); ?></textarea>
                                                </div>
                                            </div>
                                        </div>

                                        <div id="tail_description" class="p-2 mb-2 border rounded bg-white">
                                            <label for="tail_details" class="form-label">Terms & Conditions / Tail Details:</label>
                                            <div class="row note-row">
                                                <div class="col-md-12">
                                                    <div id="tail_editor" class="form-control form-control-sm"></div>
                                                    <textarea class="form-control form-control-sm tail_details" name="tail_details" id="tail_details" style="display:none;"><?php echo htmlspecialchars($tail_details); ?></textarea>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="col-md-12 mb-3 bg-white p-2 border rounded">
                                            <label for="remarks" class="form-label">Remarks</label>
                                            <textarea class="form-control form-control-sm" id="remarks" name="remarks" rows="3"><?php echo htmlspecialchars($quotation_data['remarks'] ?? ''); ?></textarea>
                                        </div>

                                        <div class="form-footer-actions mt-2 mb-2">
                                            <div>
                                                <a href="quotation_report.php<?php echo $back_param !== '' ? '?' . $back_param : ''; ?>" class="btn btn-secondary action-btn"><i class="fa-solid fa-arrow-left"></i> Back</a>
                                            </div>
                                            <div class="form-footer-buttons">
                                                <button type="button" id="submitQuotationBtn" class="btn btn-success action-btn"><i class="fa-solid fa-check"></i> Update Quotation</button>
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

    <!-- Modals -->
    <div class="modal fade" id="typeModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form id="typeMasterForm" enctype="multipart/form-data">
                    <div class="modal-header">
                        <h5 class="modal-title">Add Details / Type Master</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Description <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="type_details" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Image Upload</label>
                            <input type="file" class="form-control" name="image" accept="image/*">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                        <button type="submit" class="btn btn-primary btn-sm">Save</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="locationModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form id="locationMasterForm">
                    <div class="modal-header">
                        <h5 class="modal-title">Add Location Master</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Location Details <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="location_details" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                        <button type="submit" class="btn btn-primary btn-sm">Save</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="sectionModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form id="sectionMasterForm">
                    <div class="modal-header">
                        <h5 class="modal-title">Add Section Master</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Section Details <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="section_details" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                        <button type="submit" class="btn btn-primary btn-sm">Save</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="materialModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form id="materialMasterForm">
                    <div class="modal-header">
                        <h5 class="modal-title">Add In Fill Material Master</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Material Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="in_fill_material_name" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                        <button type="submit" class="btn btn-primary btn-sm">Save</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <?php include "./plugins/footer_links.php"; ?>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.quilljs.com/1.3.6/quill.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script>
        const siteData = <?php echo json_encode($all_sites, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        const currentSiteId = "<?php echo $quotation_data['site_id'] ?? ''; ?>";
        const currentSiteAddress = "<?php echo addslashes($quotation_data['site_address_line1'] ?? ''); ?>";

        document.addEventListener('DOMContentLoaded', function() {
            const clientDropdown = document.getElementById("client_id");
            const siteDropdown = document.getElementById("site_id");
            const siteAddressInput = document.getElementById("site_address");

            function populateSites(clientId, selectedSiteId = null) {
                siteDropdown.innerHTML = '<option value="">Select Site</option>';
                siteAddressInput.value = '';

                if (clientId === "") return;

                siteData.forEach(function(site) {
                    if (String(site.client_id) === String(clientId)) {
                        let option = document.createElement("option");
                        option.value = site.site_id;
                        option.text = site.site_name;
                        if (selectedSiteId && String(site.site_id) === String(selectedSiteId)) {
                            option.selected = true;
                        }
                        siteDropdown.appendChild(option);
                    }
                });

                if (siteDropdown.value) {
                    populateAddress(siteDropdown.value);
                }
            }

            function populateAddress(siteId) {
                siteAddressInput.value = '';
                if (siteId === "") return;

                let selected = siteData.find(function(site) {
                    return String(site.site_id) === String(siteId);
                });

                if (selected) {
                    let hasLine1 = selected.site_address_line1 && selected.site_address_line1.trim() !== '';
                    let hasLine2 = selected.site_address_line2 && selected.site_address_line2.trim() !== '';

                    let fullAddress = "";
                    if (hasLine1) fullAddress += selected.site_address_line1;
                    if (hasLine2) {
                        if (fullAddress !== "") fullAddress += ", ";
                        fullAddress += selected.site_address_line2;
                    }

                    siteAddressInput.value = fullAddress;
                }
            }

            clientDropdown.addEventListener("change", function() {
                populateSites(this.value);
            });

            siteDropdown.addEventListener("change", function() {
                populateAddress(this.value);
            });

            if (clientDropdown.value) {
                populateSites(clientDropdown.value, currentSiteId);
            }
        });

        $(document).ready(function() {

            $(document).on('click', '#editQuotationNoBtn', function() {
                var $input = $('#quotation_no');
                var $icon = $('#editQuotationNoIcon');
                if ($input.prop('readonly')) {
                    $input.prop('readonly', false).focus();
                    $icon.removeClass('fa-regular fa-pen-to-square').addClass('fa-solid fa-check').css('color', '#198754');
                } else {
                    $input.prop('readonly', true);
                    $icon.removeClass('fa-solid fa-check').addClass('fa-regular fa-pen-to-square').css('color', '#6c757d');
                }
            });

            var activeTargetSelect = null;

            function formatDetailsOption(option) {
                if (!option.id) return option.text;
                var img = $(option.element).data('image');
                if (!img) img = 'assets/images/placeholder.png';

                return $(
                    '<div class="select2-item-container">' +
                    '<img src="' + img + '" class="select2-item-img" loading="lazy" onerror="this.onerror=null;this.src=\'assets/images/placeholder.png\';" />' +
                    '<span class="select2-item-text">' + option.text + '</span>' +
                    '</div>'
                );
            }

            function formatDetailsSelection(option) {
                if (!option.id) return option.text;
                var img = $(option.element).data('image');
                if (!img) img = 'assets/images/placeholder.png';

                return $(
                    '<div class="select2-selected-container">' +
                    '<img src="' + img + '" class="select2-selected-img" onerror="this.onerror=null;this.src=\'assets/images/placeholder.png\';" />' +
                    '<span class="select2-selected-text">' + option.text + '</span>' +
                    '</div>'
                );
            }

            function initDetailsSelect2($element) {
                if ($element.hasClass('select2-hidden-accessible')) {
                    $element.select2('destroy');
                }
                $element.select2({
                    templateResult: formatDetailsOption,
                    templateSelection: formatDetailsSelection,
                    width: '100%',
                    dropdownParent: $('body')
                });
            }

            $('select.type').each(function() {
                initDetailsSelect2($(this));
            });

            // Register custom font families for the Quill font picker
            var Font = Quill.import('formats/font');
            Font.whitelist = [
                'arial', 'calibri', 'comic-sans', 'courier-new',
                'georgia', 'helvetica', 'impact', 'lucida',
                'monospace', 'roboto', 'sans-serif', 'serif',
                'tahoma', 'times-new-roman', 'trebuchet', 'verdana'
            ];
            Quill.register(Font, true);

            var toolbarOptions = [
                ['bold', 'italic', 'underline', 'strike'],
                [{
                    'font': Font.whitelist
                }],
                [{
                    'header': [1, 2, 3, 4, 5, 6, false]
                }],
                [{
                    'color': []
                }, {
                    'background': []
                }],
                [{
                    'align': []
                }],
                [{
                    'list': 'ordered'
                }, {
                    'list': 'bullet'
                }],
                [{
                    'indent': '-1'
                }, {
                    'indent': '+1'
                }],
                ['link'],
                ['clean']
            ];

            var headingQuill = new Quill('#heading_editor', {
                theme: 'snow',
                modules: {
                    toolbar: toolbarOptions
                }
            });
            var headingContent = $('#main_heading_details').val();
            if (headingContent) headingQuill.root.innerHTML = headingContent;
            headingQuill.on('text-change', function() {
                $('#main_heading_details').val(headingQuill.root.innerHTML);
            });

            var printHeaderQuill = new Quill('#print_header_editor', {
                theme: 'snow',
                modules: {
                    toolbar: toolbarOptions
                }
            });
            var printHeaderContent = $('#print_header_text').val();
            if (printHeaderContent) printHeaderQuill.root.innerHTML = printHeaderContent;
            printHeaderQuill.on('text-change', function() {
                $('#print_header_text').val(printHeaderQuill.root.innerHTML);
            });

            var notesQuill = new Quill('#notes_editor', {
                theme: 'snow',
                modules: {
                    toolbar: toolbarOptions
                }
            });
            var notesContent = $('#note_details').val();
            if (notesContent) notesQuill.root.innerHTML = notesContent;
            notesQuill.on('text-change', function() {
                $('#note_details').val(notesQuill.root.innerHTML);
            });

            var tailQuill = new Quill('#tail_editor', {
                theme: 'snow',
                modules: {
                    toolbar: toolbarOptions
                }
            });
            var tailContent = $('#tail_details').val();
            if (tailContent) tailQuill.root.innerHTML = tailContent;
            tailQuill.on('text-change', function() {
                $('#tail_details').val(tailQuill.root.innerHTML);
            });

            // ---------- Save confirmation: click Update Quotation -> confirm -> submits immediately ----------
            $('#submitQuotationBtn').on('click', function() {
                if (headingQuill) $('#main_heading_details').val(headingQuill.root.innerHTML);
                if (printHeaderQuill) $('#print_header_text').val(printHeaderQuill.root.innerHTML);
                if (notesQuill) $('#note_details').val(notesQuill.root.innerHTML);
                if (tailQuill) $('#tail_details').val(tailQuill.root.innerHTML);

                var formEl = document.getElementById('quotationForm');
                if (!formEl.reportValidity()) {
                    return;
                }

                Swal.fire({
                    title: 'Save changes to this quotation?',
                    text: 'Please confirm the details are correct before saving.',
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonText: 'Yes, save',
                    reverseButtons: true,
                    confirmButtonColor: "#357ddc",
                    cancelButtonText: 'Cancel'
                }).then((result) => {
                    if (result.isConfirmed) {
                        if (!$(formEl).find('input[name="submit"]').length) {
                            $('<input>').attr({ type: 'hidden', name: 'submit', value: '1' }).appendTo(formEl);
                        }
                        HTMLFormElement.prototype.submit.call(formEl);
                    }
                });
            });

            setTimeout(function() {
                $('.alert').alert('close');
            }, 5000);

            function updateRowNumbers() {
                $('.dynamic-row').each(function(index) {
                    $(this).find('.row-number').text(index + 1);
                });
            }

            $('#addRow').click(function() {
                var $firstRow = $('.dynamic-row').first();
                $firstRow.find('select.type').each(function() {
                    if ($(this).hasClass('select2-hidden-accessible')) {
                        $(this).select2('destroy');
                    }
                });

                var row = $firstRow.clone();
                initDetailsSelect2($firstRow.find('select.type'));

                row.find('.select2-container').remove();
                row.find('select.type').removeClass('select2-hidden-accessible').removeAttr('data-select2-id').show();

                row.find('input, textarea').val('');
                row.find('select').val('');
                row.find('.value, .total, .avg_sft, .alum_total_kg').prop('readonly', true);
                row.find('.row-number').text($('.dynamic-row').length + 1);

                $('#dynamicRows').append(row);
                initDetailsSelect2(row.find('select.type'));

                updateRowNumbers();
                updateTotals();
            });

            $(document).on('click', '.dynamic-row .btn-remove', function() {
                if ($('.dynamic-row').length > 1) {
                    var row = $(this).closest('.dynamic-row');
                    row.find('select.type').each(function() {
                        if ($(this).hasClass('select2-hidden-accessible')) {
                            $(this).select2('destroy');
                        }
                    });
                    row.remove();
                    updateRowNumbers();
                    updateTotals();
                }
            });

            $(document).on('blur', '.rate, .value', function() {
                var val = parseFloat($(this).val());
                if (!isNaN(val)) $(this).val(val.toFixed(2));
            });
            $(document).on('blur', '.alum_each_kg', function() {
                var val = parseFloat($(this).val());
                if (!isNaN(val)) $(this).val(val.toFixed(3));
            });

            $(document).on('input', '.width, .height, .qty, .rate, .alum_each_kg', function() {
                var row = $(this).closest('.dynamic-row');
                var width = parseFloat(row.find('.width').val()) || 0;
                var height = parseFloat(row.find('.height').val()) || 0;
                var qty = parseInt(row.find('.qty').val()) || 0;
                var rate = parseFloat(row.find('.rate').val()) || 0;
                var alum_each_kg = parseFloat(row.find('.alum_each_kg').val()) || 0;

                var area_sqm = (width / 1000) * (height / 1000);
                var area_sqft = area_sqm * 10.7639;
                var total_sft = area_sqft * qty;
                row.find('.total').val(total_sft.toFixed(3));

                var avg_sft_rate = area_sqft > 0 ? rate / area_sqft : 0;
                row.find('.avg_sft').val(avg_sft_rate.toFixed(2));

                var value = qty * rate;
                row.find('.value').val(value.toFixed(2));

                var alum_total_kg = alum_each_kg * qty;
                row.find('.alum_total_kg').val(alum_total_kg.toFixed(2));

                updateTotals();
            });

            function updateTotals() {
                var total_value = 0,
                    total_sft = 0,
                    total_alum_each = 0,
                    total_alum = 0;
                $('.dynamic-row').each(function() {
                    total_value += parseFloat($(this).find('.value').val()) || 0;
                    total_sft += parseFloat($(this).find('.total').val()) || 0;
                    total_alum_each += parseFloat($(this).find('.alum_each_kg').val()) || 0;
                    total_alum += parseFloat($(this).find('.alum_total_kg').val()) || 0;
                });

                $('#total_value').val(total_value.toFixed(2));
                $('#total_sft').val(total_sft.toFixed(3));
                $('#total_alum_each').val(total_alum_each.toFixed(2));
                $('#total_alum').val(total_alum.toFixed(2));
                $('#sub_total_value').val(total_value.toFixed(2));

                updateGrandTotal();
            }

            $(document).on('change', '.below_fields_name', function() {
                var selectedType = $(this).find('option:selected').data('type') || '';
                $(this).closest('tr').find('.type_add_subtract')
                    .val(selectedType)
                    .toggleClass('sign-plus', selectedType === '+')
                    .toggleClass('sign-minus', selectedType === '-');
                updateAvailableOptions();
                updateGrandTotal();
            });

            $(document).on('click', '.additional-row .btn-add', function() {
                var row = $('.additional-row').first().clone();
                row.find('input, select').val('');
                row.find('.type_add_subtract').val('').removeClass('sign-plus sign-minus');
                row.find('.additional-amount').val('');
                row.find('.error-message').hide();
                row.find('.btn-add').replaceWith('<button type="button" class="btn-remove" title="Remove row"><i class="fa-regular fa-trash-can"></i></button>');
                $('#additionalFields').append(row);
                updateAvailableOptions();
                updateGrandTotal();
            });

            $(document).on('click', '.additional-row .btn-remove', function() {
                if ($('.additional-row').length > 1) {
                    $(this).closest('.additional-row').remove();
                    updateAvailableOptions();
                    updateGrandTotal();
                }
            });

            function updateAvailableOptions() {
                var selectedValues = [];
                $('.below_fields_name').each(function() {
                    var value = $(this).val();
                    if (value !== '') selectedValues.push(value);
                });

                $('.below_fields_name').each(function() {
                    var currentSelect = $(this);
                    var currentValue = currentSelect.val();
                    var options = ['<option value="">Select Field</option>'];
                    <?php
                    $stmt = $conn->prepare("SELECT below_fields_name, type_add_subtract FROM quotation_table_below_fields_master");
                    $stmt->execute();
                    $result = $stmt->get_result();
                    while ($row = $result->fetch_assoc()) {
                        $below_fields_name = clean_option_text($row['below_fields_name']);
                        $type = htmlspecialchars($row['type_add_subtract']);
                        echo "if (!selectedValues.includes('" . addslashes($below_fields_name) . "') || '" . addslashes($below_fields_name) . "' === currentValue) {";
                        echo "options.push('<option value=\"" . addslashes($below_fields_name) . "\" data-type=\"$type\">" . addslashes($below_fields_name) . "</option>');";
                        echo "}";
                    }
                    $stmt->close();
                    ?>
                    currentSelect.html(options.join(''));
                    currentSelect.val(currentValue);
                    var errorDiv = currentSelect.siblings('.error-message');
                    if (currentValue && selectedValues.filter(v => v === currentValue).length > 1) {
                        errorDiv.show();
                        currentSelect.val('');
                        currentSelect.closest('tr').find('.type_add_subtract').val('').removeClass('sign-plus sign-minus');
                        updateGrandTotal();
                    } else {
                        errorDiv.hide();
                    }
                });
            }

            function updateGrandTotal() {
                var total_value = parseFloat($('#total_value').val()) || 0;
                var additional_total = 0;
                $('.additional-row').each(function() {
                    var type = $(this).find('.type_add_subtract').val();
                    var value = parseFloat($(this).find('.additional-amount').val()) || 0;
                    if (type === '+') additional_total += value;
                    else if (type === '-') additional_total -= value;
                });

                var sub_total_value = total_value + additional_total;
                $('#sub_total_value').val(sub_total_value.toFixed(2));

                var gst_percent = parseFloat($('#gst_percent').val()) || 0;
                var gst_amount = sub_total_value * (gst_percent / 100);
                $('#gst_amount').val(gst_amount.toFixed(2));

                var grand_total_value = sub_total_value + gst_amount;
                $('#grand_total_value').val(grand_total_value.toFixed(2));
            }

            $('#roundOffGrandTotal').on('click', function() {
                var current = parseFloat($('#grand_total_value').val()) || 0;
                var rounded = Math.round(current);
                $('#grand_total_value').val(rounded.toFixed(2));
            });

            $(document).on('blur', '.additional-amount', function() {
                if (this.value.trim() === '') return;
                var val = parseFloat(this.value) || 0;
                this.value = val.toFixed(2);
            });

            $(document).on('input', '.additional-amount, #gst_percent', function() {
                if ($(this).hasClass('additional-amount') && parseFloat(this.value) < 0) this.value = '0.00';
                if ($(this).is('#gst_percent') && (parseFloat(this.value) < 0 || parseFloat(this.value) > 100)) this.value = '';
                updateGrandTotal();
            });

            $(document).on('click', '.open-type-modal', function() {
                activeTargetSelect = $(this).siblings('select');
                $('#typeModal').modal('show');
            });
            $(document).on('click', '.open-location-modal', function() {
                activeTargetSelect = $(this).siblings('select');
                $('#locationModal').modal('show');
            });
            $(document).on('click', '.open-section-modal', function() {
                activeTargetSelect = $(this).siblings('select');
                $('#sectionModal').modal('show');
            });
            $(document).on('click', '.open-material-modal', function() {
                activeTargetSelect = $(this).siblings('select');
                $('#materialModal').modal('show');
            });

            $('#typeMasterForm').submit(function(e) {
                e.preventDefault();
                var formData = new FormData(this);
                formData.append('action', 'add_type_field');
                $.ajax({
                    url: 'quotation_update_short.php',
                    type: 'POST',
                    data: formData,
                    contentType: false,
                    processData: false,
                    dataType: 'json',
                    success: function(res) {
                        if (res.status === 'success') {
                            var newOpt = new Option(res.value, res.id, false, false);
                            $(newOpt).attr('data-image', res.image);

                            $('select.type').each(function() {
                                var $sel = $(this);
                                var clonedOpt = $(newOpt).clone();
                                $sel.append(clonedOpt);
                                initDetailsSelect2($sel);
                            });

                            if (activeTargetSelect) {
                                activeTargetSelect.val(res.id).trigger('change');
                            }
                            $('#typeModal').modal('hide');
                            $('#typeMasterForm')[0].reset();
                        } else {
                            alert(res.message);
                        }
                    }
                });
            });

            $('#locationMasterForm').submit(function(e) {
                e.preventDefault();
                var formData = $(this).serialize() + '&action=add_location_field';
                $.ajax({
                    url: 'quotation_update_short.php',
                    type: 'POST',
                    data: formData,
                    dataType: 'json',
                    success: function(res) {
                        if (res.status === 'success') {
                            $('.location').append(new Option(res.value, res.value));
                            if (activeTargetSelect) activeTargetSelect.val(res.value);
                            $('#locationModal').modal('hide');
                            $('#locationMasterForm')[0].reset();
                        } else {
                            alert(res.message);
                        }
                    }
                });
            });

            $('#sectionMasterForm').submit(function(e) {
                e.preventDefault();
                var formData = $(this).serialize() + '&action=add_section_field';
                $.ajax({
                    url: 'quotation_update_short.php',
                    type: 'POST',
                    data: formData,
                    dataType: 'json',
                    success: function(res) {
                        if (res.status === 'success') {
                            $('.section').append(new Option(res.value, res.value));
                            if (activeTargetSelect) activeTargetSelect.val(res.value);
                            $('#sectionModal').modal('hide');
                            $('#sectionMasterForm')[0].reset();
                        } else {
                            alert(res.message);
                        }
                    }
                });
            });

            $('#materialMasterForm').submit(function(e) {
                e.preventDefault();
                var formData = $(this).serialize() + '&action=add_in_fill_material';
                $.ajax({
                    url: 'quotation_update_short.php',
                    type: 'POST',
                    data: formData,
                    dataType: 'json',
                    success: function(res) {
                        if (res.status === 'success') {
                            $('.in_fill_material').append(new Option(res.value, res.value));
                            if (activeTargetSelect) activeTargetSelect.val(res.value);
                            $('#materialModal').modal('hide');
                            $('#materialMasterForm')[0].reset();
                        } else {
                            alert(res.message);
                        }
                    }
                });
            });

            updateAvailableOptions();
            updateTotals();
        });
    </script>
</body>

</html>
