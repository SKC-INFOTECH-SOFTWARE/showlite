<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

// Define $current_page for navigation title resolution
$current_page = basename($_SERVER['PHP_SELF']);

// Define $quotation_id safely to avoid undefined variable warnings
$quotation_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Carry the originating report filters (from quotation_long_details.php's "back" param)
// through this page so Cancel/Submit can return the user to the same filtered report view.
$back_param = isset($_GET['back']) ? $_GET['back'] : (isset($_POST['back']) ? $_POST['back'] : '');
$back_suffix = $back_param !== '' ? '&back=' . urlencode($back_param) : '';

// Helper function to strip HTML tags and decode HTML entities for select options
function clean_option_text($text) {
    return trim(strip_tags(html_entity_decode($text, ENT_QUOTES, 'UTF-8')));
}

// Some quotation_long_sections / quotation_description rows were saved double-escaped in
// the past (e.g. "&amp;" stored literally instead of "&"), which then re-escapes to
// "&amp;amp;" and displays as the raw text "&amp;" once rendered. Repeatedly decode until
// the string stops changing so both single- and double-escaped legacy data render correctly.
function fully_decode_entities($text) {
    $text = (string)$text;
    do {
        $decoded = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
        if ($decoded === $text) break;
        $text = $decoded;
    } while (true);
    return $text;
}

// Check database connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// ---------- FETCH ALL SITE DATA FOR DROPDOWNS ----------
$all_sites = [];
$sql = "SELECT
            site_id,
            client_id,
            site_name,
            site_address_line1,
            site_address_line2
        FROM quotation_site_master
        ORDER BY site_name ASC";

$result = mysqli_query($conn, $sql);
if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        $row['site_name'] = clean_option_text($row['site_name']);
        $row['site_address_line1'] = clean_option_text($row['site_address_line1']);
        $row['site_address_line2'] = clean_option_text($row['site_address_line2']);
        $all_sites[] = $row;
    }
}

// ---------- STANDARD MASTER AJAX ENDPOINT HANDLER FOR INLINE MODALS ----------
if (isset($_POST['action'])) {
    header('Content-Type: application/json');
    $action = $_POST['action'];

    // 1. TYPE / DESCRIPTION MASTER
    if ($action === 'add_type_field') {
        $type_details = $conn->real_escape_string(trim($_POST['type_details'] ?? ''));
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
            $cleaned_val = clean_option_text($type_details);
            $img_path = !empty($image) && file_exists('uploads/quotation_table_type_field/' . $image) ? 'uploads/quotation_table_type_field/' . $image : 'assets/images/placeholder.png';
            echo json_encode([
                'status' => 'success',
                'value' => $cleaned_val,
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

// Session messages
$alert_message = '';
$alert_type = '';
if (isset($_SESSION['alert_message'])) {
    $alert_message = htmlspecialchars($_SESSION['alert_message']);
    $alert_type = $_SESSION['alert_type'];
    unset($_SESSION['alert_message'], $_SESSION['alert_type']);
}

// Fetch existing quotation master record if updating
$quotation_data = [];
if ($quotation_id > 0) {
    $stmt = $conn->prepare("SELECT * FROM quotation_master WHERE quotation_id = ?");
    $stmt->bind_param("i", $quotation_id);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res->num_rows > 0) {
        $quotation_data = $res->fetch_assoc();
    }
    $stmt->close();
}

if (empty($quotation_data)) {
    $_SESSION['alert_message'] = "Quotation not found.";
    $_SESSION['alert_type'] = "danger";
    header("Location: quotation_report.php" . ($back_param !== '' ? '?' . $back_param : ''));
    exit;
}

$quotation_no = $quotation_data['quotation_no'] ?? '';
$quotation_date = $quotation_data['quotation_date'] ?? date('Y-m-d');
$client_id_val = $quotation_data['client_id'] ?? 0;
$site_id_val = $quotation_data['site_id'] ?? 0;
$window_category = $quotation_data['window_category'] ?? 'FIXED WINDOWS';
$header_remarks = $quotation_data['header_remarks'] ?? '';
$print_header_text = $quotation_data['print_header_text'] ?? '';
$main_heading_details = $quotation_data['heading_details'] ?? '';
$remarks = $quotation_data['remarks'] ?? '';

// Form submission handler for updating long quotation
if (isset($_POST['submit'])) {
    try {
        $conn->begin_transaction();

        if (!is_numeric($_POST['total_value']) || $_POST['total_value'] < 0) {
            throw new Exception("Invalid total value");
        }
        $quotation_type = $conn->real_escape_string(htmlspecialchars(trim($_POST['quotation_type'])));
        $quotation_no = $conn->real_escape_string(htmlspecialchars(trim($_POST['quotation_no'])));
        $quotation_date = $conn->real_escape_string($_POST['quotation_date']);
        $client_id = (int)$_POST['client_id'];
        $site_id = (int)$_POST['site_id'];
        $window_category = $conn->real_escape_string(htmlspecialchars(trim($_POST['window_category'])));
        $header_remarks = $conn->real_escape_string(htmlspecialchars(trim($_POST['header_remarks'])));
        $print_header_text = trim($_POST['print_header_text'] ?? '');
        $total_value = (float)$_POST['total_value'];
        $total_sft = (float)$_POST['total_sft'];
        $total_alum_each = (float)$_POST['total_alum_each'];
        $total_alum = (float)$_POST['total_alum'];
        $gst_percent = (float)$_POST['gst_percent'];
        $grand_total_amount = (float)$_POST['grand_total_value'];
        $heading_details = htmlspecialchars(trim($_POST['main_heading_details']));
        $remarks = $conn->real_escape_string(htmlspecialchars(trim($_POST['remarks'])));

        // Update quotation_master
        $stmt = $conn->prepare("UPDATE quotation_master SET quotation_type=?, quotation_no=?, quotation_date=?, client_id=?, site_id=?, window_category=?, header_remarks=?, print_header_text=?, total_value=?, total_sft=?, total_alum_each=?, total_alum=?, gst_percent=?, grand_total_amount=?, heading_details=?, remarks=? WHERE quotation_id=?");
        $stmt->bind_param("sssiisssddddddssi", $quotation_type, $quotation_no, $quotation_date, $client_id, $site_id, $window_category, $header_remarks, $print_header_text, $total_value, $total_sft, $total_alum_each, $total_alum, $gst_percent, $grand_total_amount, $heading_details, $remarks, $quotation_id);
        if (!$stmt->execute()) {
            throw new Exception("Failed to update quotation_master: " . $conn->error);
        }
        $stmt->close();

        // Clear existing child records to replace with updated ones
        $conn->query("DELETE FROM quotation_details WHERE quotation_id = $quotation_id");
        $conn->query("DELETE FROM quotation_extra_charges_field WHERE quotation_id = $quotation_id");
        $conn->query("DELETE FROM quotation_description WHERE quotation_id = $quotation_id");
        $conn->query("DELETE FROM quotation_note_details WHERE quotation_id = $quotation_id");

        // Insert into quotation_details
        if (isset($_POST['width']) && is_array($_POST['width'])) {
            foreach ($_POST['width'] as $index => $width) {
                $width = (int)$width;
                $height = (int)$_POST['height'][$index];
                $type = $conn->real_escape_string(htmlspecialchars(trim($_POST['type'][$index])));
                $location = $conn->real_escape_string(htmlspecialchars(trim($_POST['location'][$index])));
                $section = $conn->real_escape_string(htmlspecialchars(trim($_POST['section'][$index])));
                $in_fill_material = $conn->real_escape_string(htmlspecialchars(trim($_POST['in_fill_material'][$index])));
                $qty = (int)$_POST['qty'][$index];
                $rate = (float)$_POST['rate'][$index];
                $value = (float)$_POST['value'][$index];
                $total = (float)$_POST['total'][$index];
                $avg_sft = (float)$_POST['avg_sft'][$index];
                $alum_each_kg = (float)$_POST['alum_each_kg'][$index];
                $alum_total_kg = (float)$_POST['alum_total_kg'][$index];
                $extra = $conn->real_escape_string(htmlspecialchars(trim($_POST['extra'][$index])));

                $sl_no = $index + 1;
                $stmt = $conn->prepare("INSERT INTO quotation_details (quotation_id, sl_no, width, height, type, location, section, in_fill_material, qty, rate, value, total, avg_sft, alum_each_kg, alum_total_kg, extra) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("iiddssssiddiddds", $quotation_id, $sl_no, $width, $height, $type, $location, $section, $in_fill_material, $qty, $rate, $value, $total, $avg_sft, $alum_each_kg, $alum_total_kg, $extra);
                if (!$stmt->execute()) {
                    throw new Exception("Failed to execute quotation_details query: " . $conn->error);
                }
                $stmt->close();
            }
        }

        // Insert into quotation_extra_charges_field
        if (isset($_POST['below_fields_name']) && is_array($_POST['below_fields_name'])) {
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

        // Insert into quotation_description
        if (isset($_POST['para_heading']) && is_array($_POST['para_heading'])) {
            foreach ($_POST['para_heading'] as $index => $para_heading) {
                if (!empty($para_heading)) {
                    $sl_no_count = $_POST['sl_no'][$index];
                    $para_heading = $conn->real_escape_string(htmlspecialchars_decode(trim($para_heading)));
                    $para_details = $conn->real_escape_string(trim($_POST['para_details'][$index]));
                    $stmt = $conn->prepare("INSERT INTO quotation_description (quotation_id, sl_no, para_heading, para_details) VALUES (?, ?, ?, ?)");
                    $stmt->bind_param("iiss", $quotation_id, $sl_no_count, $para_heading, $para_details);
                    if (!$stmt->execute()) {
                        throw new Exception("Failed to execute quotation_description query: " . $conn->error);
                    }
                    $stmt->close();
                }
            }
        }

        // Insert into quotation_note_details
        if (!empty($_POST['note_details'])) {
            $note_details = $conn->real_escape_string(htmlspecialchars_decode(trim($_POST['note_details'])));
            $stmt = $conn->prepare("INSERT INTO quotation_note_details (quotation_id, note_details) VALUES (?, ?)");
            $stmt->bind_param("is", $quotation_id, $note_details);
            if (!$stmt->execute()) {
                throw new Exception("Failed to execute quotation_note_details query: " . $conn->error);
            }
            $stmt->close();
        }

        $conn->commit();
        $_SESSION['alert_message'] = "Quotation updated successfully!";
        $_SESSION['alert_type'] = "success";
        header("Location: quotation_long_details.php?id=" . $quotation_id . $back_suffix);
        exit;

    } catch (Exception $e) {
        app_log_exception($e);
        $conn->rollback();
        $_SESSION['alert_message'] = "Error: " . htmlspecialchars($e->getMessage());
        $_SESSION['alert_type'] = "danger";
        header("Location: quotation_update_long.php?id=" . $quotation_id . $back_suffix);
        exit;
    }
}

// Fetch Initial Dropdown Master Data
$types_data = [];
$res = mysqli_query($conn, "SELECT * FROM quotation_table_type_field_master ORDER BY id");
while ($r = mysqli_fetch_assoc($res)) {
    $cleaned = clean_option_text($r['type_details']);
    $quotation_table_type_field_master_id = $r['id'];
    if (!empty($cleaned)) {
        $img_file = trim($r['image'] ?? '');
        $img_path = 'assets/images/placeholder.png';
        if (!empty($img_file) && file_exists('uploads/quotation_table_type_field/' . $img_file)) {
            $img_path = 'uploads/quotation_table_type_field/' . $img_file;
        }
        $types_data[] = [
            'id' => $quotation_table_type_field_master_id,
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

// Fetch existing description rows for this quotation (Long Quotation specific)
$existing_descriptions = [];
$desc_query = "SELECT * FROM quotation_description WHERE quotation_id = $quotation_id ORDER BY sl_no ASC";
$desc_result = mysqli_query($conn, $desc_query);
if ($desc_result) {
    while ($desc_row = mysqli_fetch_assoc($desc_result)) {
        $existing_descriptions[] = $desc_row;
    }
}

// Fetch existing detail rows for this quotation
$existing_details = [];
$details_query = "SELECT * FROM quotation_details WHERE quotation_id = $quotation_id ORDER BY sl_no ASC";
$details_res = mysqli_query($conn, $details_query);
if ($details_res) {
    while ($d_row = mysqli_fetch_assoc($details_res)) {
        $existing_details[] = $d_row;
    }
}

// Fetch existing extra charges for this quotation
$existing_extra_charges = [];
$extra_query = "SELECT * FROM quotation_extra_charges_field WHERE quotation_id = $quotation_id";
$extra_res = mysqli_query($conn, $extra_query);
if ($extra_res) {
    while ($ex_row = mysqli_fetch_assoc($extra_res)) {
        $existing_extra_charges[] = $ex_row;
    }
}

// Fetch existing note details for this quotation, falling back to the default master message
$note_msg = '';
$note_query = "SELECT note_details FROM quotation_note_details WHERE quotation_id = $quotation_id LIMIT 1";
$note_res = mysqli_query($conn, $note_query);
if ($note_res && mysqli_num_rows($note_res) > 0) {
    $n_row = mysqli_fetch_assoc($note_res);
    $note_msg = $n_row['note_details'] ?? '';
} else {
    $query_m = "SELECT id, note_msg FROM quotation_notes_master WHERE id = 1";
    $result_m = mysqli_query($conn, $query_m);
    if ($result_m && mysqli_num_rows($result_m) > 0) {
        $row_m = mysqli_fetch_assoc($result_m);
        $note_msg = $row_m['note_msg'] ?? '';
    }
    if ($result_m) mysqli_free_result($result_m);
}
if ($note_res) mysqli_free_result($note_res);
?>

<!doctype html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>Long Quotation Update</title>
    <?php include "./plugins/header_links.php"; ?>
    <link href="https://cdn.quilljs.com/1.3.6/quill.snow.css" rel="stylesheet">
    <!-- Select2 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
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
        #notes_editor.ql-container {
            height: 280px;
        }
        #notes_editor .ql-editor {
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

        #selectedHeadingsList .list-group-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-size: 14px;
            padding: 8px 12px;
        }
        #selectedHeadingsList .list-group-item.is-added {
            background-color: #eafaf0;
            border-color: #bfe8cf;
        }
        #selectedHeadingsList .added-badge {
            font-size: 11px;
            font-weight: 700;
            color: #14803c;
            background-color: #d4f4dd;
            border: 1px solid #57c584;
            border-radius: 4px;
            padding: 2px 8px;
            flex-shrink: 0;
        }

        /* Focus / full-screen mode: hides the sidebar so the content gets full width */
        body.wo-full-screen .app-sidebar,
        body.sidebar-collapse .app-sidebar {
            display: none !important;
        }
        body.wo-full-screen .app-main,
        body.sidebar-collapse .app-main {
            margin-left: 0 !important;
        }
        body.wo-full-screen .app-header,
        body.sidebar-collapse .app-header {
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
    <script src="./includes/common.js"></script>
    <script>
        function convert_data_to_upper(x) {
            if (x && (x.tagName === 'INPUT' || x.tagName === 'TEXTAREA')) {
                x.value = x.value.toUpperCase();
            }
        }
        function check_decimal(x) {
            var validChars = "0123456789.";
            var i = 0, numberOfDecimalPoints = 0;
            while (i < x.value.length) {
                if (validChars.indexOf(x.value.charAt(i)) == -1) { x.value = x.value.substring(0, i); return false; }
                if (".".indexOf(x.value.charAt(i)) != -1) {
                    numberOfDecimalPoints++;
                    if (numberOfDecimalPoints > 1) { x.value = x.value.substring(0, i); return false; }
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
                                        <input type="text" hidden class="form-control form-control-sm" id="quotation_type" name="quotation_type" value="LONG" readonly>
                                        <input type="hidden" name="back" value="<?php echo htmlspecialchars($back_param); ?>">

                                        <table class="header-info-table mb-2">
                                            <tbody>
                                                <tr>
                                                    <td class="label-cell">Quotation No <span class="text-danger">*</span></td>
                                                    <td class="input-cell">
                                                        <div style="position: relative;">
                                                            <input type="text" class="form-control form-control-sm" id="quotation_no" name="quotation_no" value="<?php echo htmlspecialchars($quotation_no); ?>" readonly required style="padding-right: 32px;">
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
                                                                $selected_client = ($row['client_id'] == $client_id_val) ? 'selected' : '';
                                                                echo "<option value='" . htmlspecialchars($row['client_id']) . "' $selected_client>" . htmlspecialchars($clean_client_name) . "</option>";
                                                            }
                                                            $stmt->close();
                                                            ?>
                                                        </select>
                                                    </td>
                                                    <td class="label-cell">Window Category</td>
                                                    <td class="input-cell">
                                                        <input type="text" class="form-control form-control-sm" id="window_category" name="window_category" value="<?php echo htmlspecialchars($window_category); ?>" required>
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td class="label-cell">Quotation Date <span class="text-danger">*</span></td>
                                                    <td class="input-cell">
                                                        <input type="date" class="form-control form-control-sm text-start" id="quotation_date" name="quotation_date" value="<?php echo htmlspecialchars($quotation_date); ?>" required>
                                                    </td>
                                                    <td class="label-cell">Site <span class="text-danger">*</span></td>
                                                    <td class="input-cell">
                                                        <select class="form-select form-select-sm" id="site_id" name="site_id" required style="width:100%;">
                                                            <option value="">Select Site</option>
                                                            <?php
                                                            if ($client_id_val > 0) {
                                                                $stmt_site = $conn->prepare("SELECT site_id, site_name FROM quotation_site_master WHERE client_id = ? ORDER BY site_name ASC");
                                                                $stmt_site->bind_param("i", $client_id_val);
                                                                $stmt_site->execute();
                                                                $res_site = $stmt_site->get_result();
                                                                while ($s_row = $res_site->fetch_assoc()) {
                                                                    $clean_s_name = clean_option_text($s_row['site_name']);
                                                                    $sel_site = ($s_row['site_id'] == $site_id_val) ? 'selected' : '';
                                                                    echo "<option value='" . htmlspecialchars($s_row['site_id']) . "' $sel_site>" . htmlspecialchars($clean_s_name) . "</option>";
                                                                }
                                                                $stmt_site->close();
                                                            }
                                                            ?>
                                                        </select>
                                                    </td>
                                                    <td class="label-cell">Header Remark</td>
                                                    <td class="input-cell">
                                                        <input type="text" class="form-control form-control-sm" id="header_remarks" name="header_remarks" value="<?php echo htmlspecialchars($header_remarks); ?>">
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

                                        <!-- Print Header Text -->
                                        <div class="col-md-12 mb-3 bg-white p-2 border rounded">
                                            <label for="print_header_text" class="form-label">Print Header Text (Top Right Corner, from 2nd Page)</label>
                                            <div id="print_header_editor" class="form-control form-control-sm"></div>
                                            <textarea class="form-control form-control-sm" name="print_header_text" id="print_header_text" style="display:none;"><?php echo htmlspecialchars($print_header_text); ?></textarea>
                                        </div>

                                        <!-- Quotation Heading -->
                                        <div class="col-md-12 mb-3 bg-white p-2 border rounded">
                                            <label for="main_heading_details" class="form-label">Quotation Heading<span class="text-danger"> *</span></label>
                                            <select class="form-select form-select-sm required" id="main_heading_details" name="main_heading_details" required>
                                                <option value="">Select Quotation Heading</option>
                                                <?php
                                                $stmt = $conn->prepare("SELECT `heading_id`, `heading_details` FROM quotation_long_heading_master");
                                                $stmt->execute();
                                                $result = $stmt->get_result();
                                                while ($row = $result->fetch_assoc()) {
                                                    $heading_clean = fully_decode_entities($row['heading_details']);
                                                    $sel_heading = ($heading_clean === fully_decode_entities($main_heading_details)) ? 'selected' : '';
                                                    echo "<option value='" . htmlspecialchars($heading_clean) . "' $sel_heading>" . htmlspecialchars($heading_clean) . "</option>";
                                                }
                                                $stmt->close();
                                                ?>
                                            </select>
                                        </div>

                                        <!-- Quotation Description Section with Rich Text Editor -->
                                        <div class="bg-white p-2 mb-3 border rounded">
                                            <label for="para_heading" class="form-label">Quotation Description <span class="text-danger"> *</span></label>
                                            <div id="quotation_description">
                                                <?php
                                                if (!empty($existing_descriptions)) {
                                                    $index = 1;
                                                    foreach ($existing_descriptions as $desc_row) {
                                                        $desc_row_heading_clean = fully_decode_entities($desc_row['para_heading']);
                                                        $desc_row_details_clean = fully_decode_entities($desc_row['para_details']);
                                                ?>
                                                    <div class="row description-row mb-3 align-items-start">
                                                        <div class="col-md-1">
                                                            <input type="text" class="form-control form-control-sm sl-no" name="sl_no[]" value="<?php echo $index; ?>" readonly>
                                                        </div>
                                                        <div class="col-md-10 p-0">
                                                            <select class="form-select form-select-sm heading_details required" name="para_heading[]" required>
                                                                <option value="">Select Quotation Description</option>
                                                                <?php
                                                                $all_query = "SELECT `id`, `para_heading`, `para_details` FROM quotation_long_sections WHERE 1";
                                                                $all_result = mysqli_query($conn, $all_query);
                                                                while ($option = mysqli_fetch_assoc($all_result)) {
                                                                    $option_heading_clean = fully_decode_entities($option['para_heading']);
                                                                    $option_details_clean = fully_decode_entities($option['para_details']);
                                                                    $selected = ($option_heading_clean === $desc_row_heading_clean) ? 'selected' : '';
                                                                    echo "<option value='" . htmlspecialchars($option_heading_clean) . "' data-details='" . htmlspecialchars($option_details_clean) . "' $selected>" . htmlspecialchars($option_heading_clean) . "</option>";
                                                                }
                                                                ?>
                                                            </select>
                                                            <div class="quill-editor mt-2" data-name="para_details[]"><?php echo $desc_row_details_clean; ?></div>
                                                            <textarea class="para_details" name="para_details[]" style="display:none;"><?php echo htmlspecialchars($desc_row_details_clean); ?></textarea>
                                                        </div>
                                                        <div class="col-md-1 text-center">
                                                            <button type="button" class="btn-remove" title="Remove item"><i class="fa-regular fa-trash-can"></i></button>
                                                        </div>
                                                    </div>
                                                <?php
                                                        $index++;
                                                    }
                                                } else {
                                                ?>
                                                    <div class="row description-row mb-3 align-items-start">
                                                        <div class="col-md-1">
                                                            <input type="text" class="form-control form-control-sm sl-no" name="sl_no[]" value="1" readonly>
                                                        </div>
                                                        <div class="col-md-10 p-0">
                                                            <select class="form-select form-select-sm heading_details required" name="para_heading[]" required>
                                                                <option value="">Select Quotation Description</option>
                                                                <?php
                                                                $query = "SELECT `id`, `para_heading`, `para_details` FROM quotation_long_sections WHERE 1";
                                                                $result = mysqli_query($conn, $query);
                                                                while ($row = mysqli_fetch_assoc($result)) {
                                                                    $row_heading_clean = fully_decode_entities($row['para_heading']);
                                                                    $row_details_clean = fully_decode_entities($row['para_details']);
                                                                    echo "<option value='" . htmlspecialchars($row_heading_clean) . "' data-details='" . htmlspecialchars($row_details_clean) . "'>" . htmlspecialchars($row_heading_clean) . "</option>";
                                                                }
                                                                ?>
                                                            </select>
                                                            <div class="quill-editor mt-2" data-name="para_details[]"></div>
                                                            <textarea class="para_details" name="para_details[]" style="display:none;"></textarea>
                                                        </div>
                                                        <div class="col-md-1 text-center">
                                                            <button type="button" class="btn-remove" title="Remove item"><i class="fa-regular fa-trash-can"></i></button>
                                                        </div>
                                                    </div>
                                                <?php
                                                }
                                                ?>
                                            </div>
                                            <div class="text-end mt-2">
                                                <button type="button" id="addDescriptionRow" class="btn btn-add action-btn"><i class="fa-solid fa-plus"></i> Add Item</button>
                                            </div>
                                        </div>

                                        <!-- Quotation Details Table -->
                                        <?php
                                        $query = "SELECT `id`, `field_no`, `field_name` FROM `quotation_table_fields_master` WHERE 1 ORDER by id";
                                        $result = mysqli_query($conn, $query);
                                        $field_name_key = array();
                                        while ($row = mysqli_fetch_assoc($result)) {
                                            $field_no = $row['field_no'];
                                            $field_name = $row['field_name'];
                                            $field_name_key [$field_no] = $field_name;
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
                                                    <?php if (!empty($existing_details)): $d_idx = 1; foreach ($existing_details as $d_row): ?>
                                                    <tr class="dynamic-row">
                                                        <td class="row-number text-center"><?php echo $d_idx; ?></td>
                                                        <td><input type="text" class="width text-center" name="width[]" maxlength="5" oninput="check_integer(this);" value="<?php echo htmlspecialchars($d_row['width']); ?>" required></td>
                                                        <td class="text-center">X</td>
                                                        <td><input type="text" class="height text-center" name="height[]" maxlength="5" oninput="check_integer(this);" value="<?php echo htmlspecialchars($d_row['height']); ?>" required></td>

                                                        <!-- Details / Type Column with Image Support & Modal Trigger -->
                                                        <td>
                                                            <div class="inline-select-group">
                                                                <select name="type[]" class="form-select form-select-sm type">
                                                                    <option value="">Select Details</option>
                                                                    <?php foreach ($types_data as $td): ?>
                                                                        <option value="<?php echo htmlspecialchars($td['id']); ?>" data-image="<?php echo htmlspecialchars($td['image']); ?>" <?php echo ($td['id'] == $d_row['type']) ? 'selected' : ''; ?>>
                                                                            <?php echo htmlspecialchars($td['details']); ?>
                                                                        </option>
                                                                    <?php endforeach; ?>
                                                                </select>
                                                                <button type="button" class="btn btn-sm btn-primary btn-inline-add open-type-modal" title="Add Details">+</button>
                                                            </div>
                                                        </td>

                                                        <!-- Location Column with Inline Add Modal Trigger -->
                                                        <td>
                                                            <div class="inline-select-group">
                                                                <select name="location[]" class="form-select form-select-sm location">
                                                                    <option value="">Select Location</option>
                                                                    <?php foreach ($locations_data as $ld): ?>
                                                                        <option value="<?php echo htmlspecialchars($ld); ?>" <?php echo ($ld == $d_row['location']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($ld); ?></option>
                                                                    <?php endforeach; ?>
                                                                </select>
                                                                <button type="button" class="btn btn-sm btn-primary btn-inline-add open-location-modal" title="Add Location">+</button>
                                                            </div>
                                                        </td>

                                                        <!-- Section Column with Inline Add Modal Trigger -->
                                                        <td>
                                                            <div class="inline-select-group">
                                                                <select name="section[]" class="form-select form-select-sm section">
                                                                    <option value="">Select Section</option>
                                                                    <?php foreach ($sections_data as $sd): ?>
                                                                        <option value="<?php echo htmlspecialchars($sd); ?>" <?php echo ($sd == $d_row['section']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($sd); ?></option>
                                                                    <?php endforeach; ?>
                                                                </select>
                                                                <button type="button" class="btn btn-sm btn-primary btn-inline-add open-section-modal" title="Add Section">+</button>
                                                            </div>
                                                        </td>

                                                        <!-- In Fill Material Column with Inline Add Modal Trigger -->
                                                        <td>
                                                            <div class="inline-select-group">
                                                                <select name="in_fill_material[]" class="form-select form-select-sm in_fill_material">
                                                                    <option value="">Select Material</option>
                                                                    <?php foreach ($materials_data as $md): ?>
                                                                        <option value="<?php echo htmlspecialchars($md); ?>" <?php echo ($md == $d_row['in_fill_material']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($md); ?></option>
                                                                    <?php endforeach; ?>
                                                                </select>
                                                                <button type="button" class="btn btn-sm btn-primary btn-inline-add open-material-modal" title="Add Material">+</button>
                                                            </div>
                                                        </td>

                                                        <td><input type="text" class="qty" name="qty[]" oninput="check_decimal(this);" value="<?php echo htmlspecialchars($d_row['qty']); ?>" required></td>
                                                        <td><input type="text" class="rate" name="rate[]" oninput="check_decimal(this);" value="<?php echo htmlspecialchars($d_row['rate']); ?>" required></td>
                                                        <td><input type="text" class="value" name="value[]" oninput="check_decimal(this);" value="<?php echo htmlspecialchars($d_row['value']); ?>" readonly></td>
                                                        <td><input type="text" class="total" name="total[]" oninput="check_decimal(this);" value="<?php echo htmlspecialchars($d_row['total']); ?>" readonly></td>
                                                        <td><input type="text" class="avg_sft" name="avg_sft[]" oninput="check_decimal(this);" value="<?php echo htmlspecialchars($d_row['avg_sft']); ?>" readonly></td>
                                                        <td><input type="text" class="alum_each_kg" name="alum_each_kg[]" oninput="check_decimal(this);" value="<?php echo htmlspecialchars($d_row['alum_each_kg']); ?>" required></td>
                                                        <td><input type="text" class="alum_total_kg" name="alum_total_kg[]" oninput="check_decimal(this);" value="<?php echo htmlspecialchars($d_row['alum_total_kg']); ?>" readonly></td>
                                                        <td><input type="text" class="extra text-start" name="extra[]" oninput="convert_data_to_upper(this);" value="<?php echo htmlspecialchars($d_row['extra']); ?>"></td>
                                                        <td class="action-cell"><button type="button" class="btn-remove" title="Remove row"><i class="fa-regular fa-trash-can"></i></button></td>
                                                    </tr>
                                                    <?php $d_idx++; endforeach; else: ?>
                                                    <tr class="dynamic-row">
                                                        <td class="row-number text-center">1</td>
                                                        <td><input type="text" class="width text-center" name="width[]" maxlength="5" oninput="check_integer(this);" required></td>
                                                        <td class="text-center">X</td>
                                                        <td><input type="text" class="height text-center" name="height[]" maxlength="5" oninput="check_integer(this);" required></td>

                                                        <td>
                                                            <div class="inline-select-group">
                                                                <select name="type[]" class="form-select form-select-sm type">
                                                                    <option value="">Select Details</option>
                                                                    <?php foreach ($types_data as $td): ?>
                                                                        <option value="<?php echo htmlspecialchars($td['id']); ?>" data-image="<?php echo htmlspecialchars($td['image']); ?>">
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
                                                                    <?php foreach ($locations_data as $ld): ?>
                                                                        <option value="<?php echo htmlspecialchars($ld); ?>"><?php echo htmlspecialchars($ld); ?></option>
                                                                    <?php endforeach; ?>
                                                                </select>
                                                                <button type="button" class="btn btn-sm btn-primary btn-inline-add open-location-modal" title="Add Location">+</button>
                                                            </div>
                                                        </td>

                                                        <td>
                                                            <div class="inline-select-group">
                                                                <select name="section[]" class="form-select form-select-sm section">
                                                                    <option value="">Select Section</option>
                                                                    <?php foreach ($sections_data as $sd): ?>
                                                                        <option value="<?php echo htmlspecialchars($sd); ?>"><?php echo htmlspecialchars($sd); ?></option>
                                                                    <?php endforeach; ?>
                                                                </select>
                                                                <button type="button" class="btn btn-sm btn-primary btn-inline-add open-section-modal" title="Add Section">+</button>
                                                            </div>
                                                        </td>

                                                        <td>
                                                            <div class="inline-select-group">
                                                                <select name="in_fill_material[]" class="form-select form-select-sm in_fill_material">
                                                                    <option value="">Select Material</option>
                                                                    <?php foreach ($materials_data as $md): ?>
                                                                        <option value="<?php echo htmlspecialchars($md); ?>"><?php echo htmlspecialchars($md); ?></option>
                                                                    <?php endforeach; ?>
                                                                </select>
                                                                <button type="button" class="btn btn-sm btn-primary btn-inline-add open-material-modal" title="Add Material">+</button>
                                                            </div>
                                                        </td>

                                                        <td><input type="text" class="qty" name="qty[]" oninput="check_decimal(this);" required></td>
                                                        <td><input type="text" class="rate" name="rate[]" oninput="check_decimal(this);" required></td>
                                                        <td><input type="text" class="value" name="value[]" oninput="check_decimal(this);" readonly></td>
                                                        <td><input type="text" class="total" name="total[]" oninput="check_decimal(this);" readonly></td>
                                                        <td><input type="text" class="avg_sft" name="avg_sft[]" oninput="check_decimal(this);" readonly></td>
                                                        <td><input type="text" class="alum_each_kg" name="alum_each_kg[]" oninput="check_decimal(this);" required></td>
                                                        <td><input type="text" class="alum_total_kg" name="alum_total_kg[]" oninput="check_decimal(this);" readonly></td>
                                                        <td><input type="text" class="extra text-start" name="extra[]" oninput="convert_data_to_upper(this);"></td>
                                                        <td class="action-cell"><button type="button" class="btn-remove" title="Remove row"><i class="fa-regular fa-trash-can"></i></button></td>
                                                    </tr>
                                                    <?php endif; ?>
                                                </tbody>
                                                <tbody>
                                                    <tr class="grand-total">
                                                        <td colspan="10" class="summary-label">Total</td>
                                                        <td><input type="text" class="text-end fw-bold" id="total_value" name="total_value" value="<?php echo htmlspecialchars($quotation_data['total_value'] ?? '0.00'); ?>" readonly></td>
                                                        <td><input type="text" class="text-end fw-bold" id="total_sft" name="total_sft" value="<?php echo htmlspecialchars($quotation_data['total_sft'] ?? '0.000'); ?>" readonly></td>
                                                        <td colspan="1"></td>
                                                        <td><input type="text" class="text-end fw-bold" id="total_alum_each" name="total_alum_each" value="<?php echo htmlspecialchars($quotation_data['total_alum_each'] ?? '0.00'); ?>" readonly></td>
                                                        <td><input type="text" class="text-end fw-bold" id="total_alum" name="total_alum" value="<?php echo htmlspecialchars($quotation_data['total_alum'] ?? '0.00'); ?>" readonly></td>
                                                        <td colspan="2"></td>
                                                    </tr>
                                                </tbody>
                                                <tbody id="additionalFields">
                                                    <?php if (!empty($existing_extra_charges)): $ex_count = 0; foreach ($existing_extra_charges as $ex_row): $ex_count++;
                                                        $ex_sign_class = $ex_row['type_add_subtract'] === '+' ? 'sign-plus' : ($ex_row['type_add_subtract'] === '-' ? 'sign-minus' : '');
                                                    ?>
                                                    <tr class="additional-row">
                                                        <td colspan="7" class="summary-label"></td>
                                                        <td colspan="3" class="field-select-cell">
                                                            <div class="field-select-inline">
                                                                <select name="below_fields_name[]" class="below_fields_name form-select form-select-sm">
                                                                    <option value="">Select Field</option>
                                                                    <?php
                                                                    $stmt_bm = $conn->prepare("SELECT below_fields_name, type_add_subtract FROM quotation_table_below_fields_master");
                                                                    $stmt_bm->execute();
                                                                    $res_bm = $stmt_bm->get_result();
                                                                    while ($bm_row = $res_bm->fetch_assoc()) {
                                                                        $bf_name = clean_option_text($bm_row['below_fields_name']);
                                                                        $b_type = htmlspecialchars($bm_row['type_add_subtract']);
                                                                        $sel_bf = ($bf_name == $ex_row['charges_fields_name']) ? 'selected' : '';
                                                                    ?>
                                                                        <option value="<?php echo htmlspecialchars($bf_name); ?>" data-type="<?php echo $b_type; ?>" <?php echo $sel_bf; ?>><?php echo htmlspecialchars($bf_name); ?></option>
                                                                    <?php
                                                                    }
                                                                    $stmt_bm->close();
                                                                    ?>
                                                                </select>
                                                                <input type="text" class="type_add_subtract text-center <?php echo $ex_sign_class; ?>" name="type_add_subtract[]" value="<?php echo htmlspecialchars($ex_row['type_add_subtract']); ?>" readonly>
                                                            </div>
                                                            <div class="error-message">Field already selected</div>
                                                        </td>
                                                        <td>
                                                            <input type="text" class="additional-amount text-end" name="additional_amount[]" value="<?php echo htmlspecialchars(number_format((float)$ex_row['additional_amount'], 2, '.', '')); ?>" placeholder="0.00" oninput="check_decimal(this);" style="text-align: right !important;">
                                                        </td>
                                                        <td class="action-cell">
                                                            <?php if ($ex_count === 1): ?>
                                                                <button type="button" class="btn-add"><i class="fa-solid fa-plus"></i></button>
                                                            <?php else: ?>
                                                                <button type="button" class="btn-remove" title="Remove row"><i class="fa-regular fa-trash-can"></i></button>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td colspan="5"></td>
                                                    </tr>
                                                    <?php endforeach; else: ?>
                                                    <tr class="additional-row">
                                                        <td colspan="7" class="summary-label"></td>
                                                        <td colspan="3" class="field-select-cell">
                                                            <div class="field-select-inline">
                                                                <select name="below_fields_name[]" class="below_fields_name form-select form-select-sm">
                                                                    <option value="">Select Field</option>
                                                                    <?php
                                                                    $stmt = $conn->prepare("SELECT below_fields_name, type_add_subtract FROM quotation_table_below_fields_master");
                                                                    $stmt->execute();
                                                                    $result = $stmt->get_result();
                                                                    while ($row = $result->fetch_assoc()) {
                                                                        $below_fields_name = clean_option_text($row['below_fields_name']);
                                                                        $type = htmlspecialchars($row['type_add_subtract']);
                                                                    ?>
                                                                        <option value="<?php echo htmlspecialchars($below_fields_name); ?>" data-type="<?php echo $type; ?>"><?php echo htmlspecialchars($below_fields_name); ?></option>
                                                                    <?php
                                                                    }
                                                                    $stmt->close();
                                                                    ?>
                                                                </select>
                                                                <input type="text" class="type_add_subtract text-center" name="type_add_subtract[]" value="" readonly>
                                                            </div>
                                                            <div class="error-message">Field already selected</div>
                                                        </td>
                                                        <td>
                                                            <input type="text" class="additional-amount text-end" name="additional_amount[]" value="" placeholder="0.00" oninput="check_decimal(this);" style="text-align: right !important;">
                                                        </td>
                                                        <td class="action-cell">
                                                            <button type="button" class="btn-add"><i class="fa-solid fa-plus"></i></button>
                                                        </td>
                                                        <td colspan="5"></td>
                                                    </tr>
                                                    <?php endif; ?>
                                                </tbody>
                                                <tbody>
                                                    <tr class="summary-row">
                                                        <td colspan="10" class="summary-label">SUB TOTAL</td>
                                                        <td><input type="text" class="text-end fw-bold" id="sub_total_value" name="sub_total_value" value="<?php echo htmlspecialchars(number_format((float)($quotation_data['total_value'] ?? 0), 2, '.', '')); ?>" readonly></td>
                                                        <td colspan="6"></td>
                                                    </tr>
                                                    <tr class="summary-row">
                                                        <td colspan="10" class="summary-label gst-label">
                                                            <span class="gst-inline-label">
                                                                <input type="text" class="text-center" id="gst_percent" name="gst_percent" value="<?php echo htmlspecialchars(number_format((float)($quotation_data['gst_percent'] ?? 0), 2, '.', '')); ?>" placeholder="0.00" oninput="check_decimal(this); updateGrandTotal();">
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
                                                        <td><input type="text" class="text-end fw-bold" id="grand_total_value" name="grand_total_value" value="<?php echo htmlspecialchars(number_format((float)($quotation_data['grand_total_amount'] ?? 0), 2, '.', '')); ?>" readonly></td>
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

                                        <!-- Notes Section -->
                                        <div id="note_description" class="p-2 mb-2 border rounded bg-white">
                                            <label for="note_details" class="form-label">Notes: <span class="text-danger">*</span></label>
                                            <div class="row note-row">
                                                <div class="col-md-12">
                                                    <div id="notes_editor" class="form-control form-control-sm"></div>
                                                    <textarea class="form-control form-control-sm note_details required" name="note_details" id="note_details" style="display:none;" required><?php echo htmlspecialchars($note_msg); ?></textarea>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Remarks Section -->
                                        <div class="col-md-12 mb-3 bg-white p-2 border rounded">
                                            <label for="remarks" class="form-label">Remarks</label>
                                            <textarea class="form-control form-control-sm" id="remarks" name="remarks" rows="3"><?php echo htmlspecialchars($remarks); ?></textarea>
                                        </div>

                                        <!-- Sticky Footer Actions -->
                                        <div class="form-footer-actions mt-2 mb-2">
                                            <div>
                                                <button type="button" class="btn btn-outline-primary action-btn" data-bs-toggle="modal" data-bs-target="#descriptionOverviewModal">
                                                    <i class="fa-solid fa-list-check"></i> Description Checklist
                                                </button>
                                            </div>
                                            <div class="form-footer-buttons">
                                                <button type="button" id="submitQuotationBtn" class="btn btn-success action-btn"><i class="fa-solid fa-check"></i> Update Long Quotation</button>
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

    <!-- Description Checklist Modal: shows every available Quotation Description
         heading and marks which ones are already added to this quotation -->
    <div class="modal fade" id="descriptionOverviewModal" tabindex="-1" aria-labelledby="descriptionOverviewModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="descriptionOverviewModalLabel"><i class="fa-solid fa-list-check me-2"></i>Description Checklist</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted mb-2" style="font-size: 13px;">Descriptions marked <strong class="text-success">Added</strong> are already used in this quotation below. Everything else is still available to add.</p>
                    <ul id="selectedHeadingsList" class="list-group"></ul>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Master Modals for '+' buttons -->
    <!-- Type / Details Modal -->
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

    <!-- Location Modal -->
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

    <!-- Section Modal -->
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

    <!-- In Fill Material Modal -->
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
    <!-- Select2 JS -->
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script>
        const siteData = <?php echo json_encode($all_sites, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        const currentSiteId = "<?php echo $site_id_val; ?>";

        document.addEventListener('DOMContentLoaded', function() {
            // Focus mode (hide sidebar) is handled by includes/navbar.php.
            const clientDropdown = document.getElementById("client_id");
            const siteDropdown = document.getElementById("site_id");
            const siteAddressInput = document.getElementById("site_address");

            function populateSites(clientId, selectedSiteId = "") {
                siteDropdown.innerHTML = '<option value="">Select Site</option>';
                siteAddressInput.value = '';

                if (clientId === "") return;

                siteData.forEach(function(site) {
                    if (String(site.client_id) === String(clientId)) {
                        let option = document.createElement("option");
                        option.value = site.site_id;
                        option.text = site.site_name;
                        if (String(site.site_id) === String(selectedSiteId)) {
                            option.selected = true;
                        }
                        siteDropdown.appendChild(option);
                    }
                });
                if (selectedSiteId) {
                    siteDropdown.value = selectedSiteId;
                    populateSiteAddressInput(selectedSiteId);
                }
            }

            function populateSiteAddressInput(siteId) {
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

            clientDropdown.addEventListener("change", function () {
                populateSites(this.value);
            });

            siteDropdown.addEventListener("change", function() {
                populateSiteAddressInput(this.value);
            });

            if (clientDropdown.value) {
                populateSites(clientDropdown.value, currentSiteId);
            }
        });

        $(document).ready(function() {
            var activeTargetSelect = null;

            // Quotation Number Manual Editing Toggle Handler
            $('#editQuotationNoBtn').click(function() {
                var $quoInput = $('#quotation_no');
                var $icon = $(this).find('i');
                if ($quoInput.prop('readonly')) {
                    $quoInput.prop('readonly', false);
                    $quoInput.focus();
                    $icon.removeClass('fa-pen-to-square').addClass('fa-check');
                    $(this).removeClass('text-secondary').addClass('text-success');
                } else {
                    $quoInput.prop('readonly', true);
                    $icon.removeClass('fa-check').addClass('fa-pen-to-square');
                    $(this).removeClass('text-success').addClass('text-secondary');
                }
            });

            // Register custom Size style for Quill to make font-size picker functional
            var Size = Quill.import('attributors/style/size');
            Size.whitelist = ['10px', '12px', '14px', '16px', '18px', '20px', '24px', '32px'];
            Quill.register(Size, true);

            function formatDetailsOption(option) {
                if (!option.id) return option.text;
                var img = $(option.element).data('image');
                if (!img) img = 'assets/images/placeholder.png';

                var $container = $(
                    '<div class="select2-item-container">' +
                        '<img src="' + img + '" class="select2-item-img" loading="lazy" onerror="this.onerror=null;this.src=\'assets/images/placeholder.png\';" />' +
                        '<span class="select2-item-text">' + option.text + '</span>' +
                    '</div>'
                );
                return $container;
            }

            function formatDetailsSelection(option) {
                if (!option.id) return option.text;
                var img = $(option.element).data('image');
                if (!img) img = 'assets/images/placeholder.png';

                var $container = $(
                    '<div class="select2-selected-container">' +
                        '<img src="' + img + '" class="select2-selected-img" onerror="this.onerror=null;this.src=\'assets/images/placeholder.png\';" />' +
                        '<span class="select2-selected-text">' + option.text + '</span>' +
                    '</div>'
                );
                return $container;
            }

            function initDetailsSelect2($element) {
                if ($element.hasClass('select2-hidden-accessible')) {
                    $element.select2('destroy');
                }
                $element.select2({
                    templateResult: formatDetailsOption,
                    templateSelection: formatDetailsSelection,
                    width: 'resolve',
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

            var fullToolbarConfig = [
                ['bold', 'italic', 'underline', 'strike'],
                [{ 'font': Font.whitelist }, { 'size': ['10px', '12px', '14px', '16px', '18px', '20px', '24px', '32px'] }],
                [{ 'color': [] }, { 'background': [] }],
                [{ 'align': [] }],
                [{ 'list': 'ordered' }, { 'list': 'bullet' }],
                [{ 'indent': '-1' }, { 'indent': '+1' }],
                ['link'],
                ['clean']
            ];

            function initDescriptionQuill(editorContainer) {
                var quill = new Quill(editorContainer, {
                    theme: 'snow',
                    modules: { toolbar: fullToolbarConfig }
                });
                var $textarea = $(editorContainer).siblings('.para_details');
                if ($textarea.val()) {
                    quill.root.innerHTML = $textarea.val();
                }
                quill.on('text-change', function() {
                    $textarea.val(quill.root.innerHTML);
                });
                return quill;
            }

            $('.quill-editor').each(function() {
                initDescriptionQuill(this);
            });

            var notesQuill = new Quill('#notes_editor', {
                theme: 'snow',
                modules: { toolbar: fullToolbarConfig }
            });
            var notesContent = $('#note_details').val();
            if (notesContent) notesQuill.root.innerHTML = notesContent;
            notesQuill.on('text-change', function() {
                $('#note_details').val(notesQuill.root.innerHTML);
            });

            var printHeaderQuill = new Quill('#print_header_editor', {
                theme: 'snow',
                modules: { toolbar: fullToolbarConfig }
            });
            var printHeaderContent = $('#print_header_text').val();
            if (printHeaderContent) printHeaderQuill.root.innerHTML = printHeaderContent;
            printHeaderQuill.on('text-change', function() {
                $('#print_header_text').val(printHeaderQuill.root.innerHTML);
            });

            // ---------- Save confirmation: click Update Long Quotation -> confirm -> submits immediately ----------
            $('#submitQuotationBtn').on('click', function() {
                $('#note_details').val(notesQuill.root.innerHTML);
                if (printHeaderQuill) $('#print_header_text').val(printHeaderQuill.root.innerHTML);
                $('.quill-editor').each(function() {
                    var quill = Quill.find(this);
                    if (quill) {
                        $(this).siblings('.para_details').val(quill.root.innerHTML);
                    }
                });

                var formEl = document.getElementById('quotationForm');
                if (!formEl.reportValidity()) {
                    return;
                }

                Swal.fire({
                    title: 'Update this quotation?',
                    text: 'Please confirm the details are correct before saving.',
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonText: 'Yes, update',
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

            // Dynamic Description Rows Handler (Long Quotation Specific)
            $('#addDescriptionRow').on('click', function() {
                var newRow = $('.description-row').first().clone();
                newRow.find('.quill-editor').html('');
                newRow.find('textarea').val('');
                newRow.find('select').val('');
                newRow.find('.ql-toolbar').remove();
                $('#quotation_description').append(newRow);
                initDescriptionQuill(newRow.find('.quill-editor')[0]);
                updateDescriptionRowNumbers();
            });

            $(document).on('click', '.description-row .btn-remove', function() {
                if ($('.description-row').length > 1) {
                    $(this).closest('.description-row').remove();
                    updateDescriptionRowNumbers();
                }
            });

            function updateDescriptionRowNumbers() {
                $('.description-row').each(function(index) {
                    $(this).find('.sl-no').val(index + 1);
                });
            }

            $(document).on('change', '.heading_details', function() {
                var details = $(this).find('option:selected').data('details') || '';
                var editorDiv = $(this).siblings('.quill-editor')[0];
                if (editorDiv) {
                    var quill = Quill.find(editorDiv);
                    if (quill) {
                        quill.root.innerHTML = details;
                    }
                }
                $(this).siblings('.para_details').val(details);
            });

            setTimeout(function() { $('.alert').alert('close'); }, 5000);

            function updateRowNumbers() {
                $('.dynamic-row').each(function(index) {
                    $(this).find('.row-number').text(index + 1);
                });
            }

            $('#addRow').click(function() {
                var $firstRow = $('.dynamic-row').first();
                $firstRow.find('select.type').select2('destroy');

                var row = $firstRow.clone();
                row.find('input, textarea').val('');
                row.find('select').val('');
                row.find('.value, .total, .avg_sft, .alum_total_kg').prop('readonly', true);
                row.find('.row-number').text($('.dynamic-row').length + 1);

                initDetailsSelect2($firstRow.find('select.type'));

                $('#dynamicRows').append(row);
                initDetailsSelect2(row.find('select.type'));

                updateRowNumbers();
                updateTotals();
            });

            $(document).on('click', '.dynamic-row .btn-remove', function() {
                if ($('.dynamic-row').length > 1) {
                    var row = $(this).closest('.dynamic-row');
                    row.find('select.type').select2('destroy');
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
                var total_value = 0, total_sft = 0, total_alum_each = 0, total_alum = 0;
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
                    url: 'quotation_update_long.php?id=<?php echo $quotation_id; ?>',
                    type: 'POST',
                    data: formData,
                    contentType: false,
                    processData: false,
                    dataType: 'json',
                    success: function(res) {
                        if (res.status === 'success') {
                            var newOpt = new Option(res.value, res.value, false, false);
                            $(newOpt).attr('data-image', res.image);

                            $('select.type').each(function() {
                                var $sel = $(this);
                                var clonedOpt = $(newOpt).clone();
                                $sel.append(clonedOpt);
                                initDetailsSelect2($sel);
                            });

                            if (activeTargetSelect) {
                                activeTargetSelect.val(res.value).trigger('change');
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
                    url: 'quotation_update_long.php?id=<?php echo $quotation_id; ?>',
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
                    url: 'quotation_update_long.php?id=<?php echo $quotation_id; ?>',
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
                    url: 'quotation_update_long.php?id=<?php echo $quotation_id; ?>',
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

            // Description Checklist: lists every available Quotation Description heading
            // and marks which ones are already used in this quotation's rows below.
            $('#descriptionOverviewModal').on('show.bs.modal', function () {
                var $list = $('#selectedHeadingsList');
                $list.empty();

                var usedHeadings = [];
                $('#quotation_description .heading_details').each(function() {
                    var heading = $(this).val();
                    if (heading) usedHeadings.push(heading);
                });

                $.ajax({
                    url: 'fetch_para_headings.php',
                    type: 'GET',
                    dataType: 'json',
                    success: function(data) {
                        if (!data || data.length === 0) {
                            $list.append('<li class="list-group-item text-muted">No quotation descriptions have been set up yet.</li>');
                            return;
                        }
                        data.forEach(function(heading) {
                            var isAdded = usedHeadings.includes(heading);
                            var $item = $('<li class="list-group-item"></li>');
                            if (isAdded) $item.addClass('is-added');
                            $item.append($('<span></span>').text(heading));
                            if (isAdded) {
                                $item.append('<span class="added-badge">Added</span>');
                            }
                            $list.append($item);
                        });
                    },
                    error: function() {
                        $list.append('<li class="list-group-item text-danger">Could not load quotation descriptions.</li>');
                    }
                });
            });

            updateAvailableOptions();
            updateTotals();
        });
    </script>
</body>
</html>
