<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

// Check database connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}




// Session messages
$alert_message = '';
$alert_type = '';
if (isset($_SESSION['alert_message'])) {
    $alert_message = htmlspecialchars($_SESSION['alert_message']);
    $alert_type = $_SESSION['alert_type'];
    unset($_SESSION['alert_message'], $_SESSION['alert_type']);
}

$current_date = new DateTime();
$month = (int)$current_date->format('m');
$year = (int)$current_date->format('Y');
$financial_year = ($month >= 4) ? ($year - 2000) . '-' . ($year - 2000 + 1) : ($year - 2000 - 1) . '-' . ($year - 2000);
$stmt = $conn->prepare("SELECT COUNT(*) as count FROM quotation_master WHERE quotation_no LIKE ?");
$like_pattern = "QUO/$financial_year/%";
$stmt->bind_param("s", $like_pattern);
if (!$stmt->execute()) {
    die("Error generating quotation number: " . $conn->error);
}
$result = $stmt->get_result();
$count = $result->fetch_assoc()['count'];
$stmt->close();
$next_number = str_pad($count + 1, 3, '0', STR_PAD_LEFT);
$quotation_no = "QUO/$financial_year/$next_number";

if (isset($_POST['submit'])) {
    $conn->begin_transaction();

    // Validate and sanitize inputs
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
    $total_value = (float)$_POST['total_value'];
    $total_sft = (float)$_POST['total_sft'];
    $total_alum_each = (float)$_POST['total_alum_each'];
    $total_alum = (float)$_POST['total_alum'];
    $gst_percent = (float)$_POST['gst_percent'];
    $grand_total_amount = (float)$_POST['grand_total_value'];
    $heading_details = $conn->real_escape_string(htmlspecialchars(trim($_POST['main_heading_details'])));
    $remarks = $conn->real_escape_string(htmlspecialchars(trim($_POST['remarks'])));


    // Insert into quotation_master
    $stmt = $conn->prepare("INSERT INTO quotation_master (quotation_type, quotation_no, quotation_date, client_id, site_id, window_category, header_remarks, total_value, total_sft, total_alum_each, total_alum, gst_percent, grand_total_amount, heading_details, remarks) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("sssiissddddddss", $quotation_type, $quotation_no, $quotation_date, $client_id, $site_id, $window_category,  $header_remarks, $total_value, $total_sft, $total_alum_each, $total_alum, $gst_percent, $grand_total_amount, $heading_details, $remarks);
    if (!$stmt->execute()) {
        throw new Exception("Failed to execute quotation_master query: " . $conn->error);
    }
    $quotation_id = $conn->insert_id;
    $stmt->close();

    // Insert into quotation_details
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

    // Insert into quotation_extra_charges_field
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

    // Insert into quotation_description
    if (isset($_POST['para_heading'])) {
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
    $_SESSION['alert_message'] = "Quotation submitted successfully!";
    $_SESSION['alert_type'] = "success";
    header("Location: create_quotation.php");
    exit;
}
?>

<!doctype html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>Quotation Entry</title>
    <?php include "./plugins/header_links.php"; ?>
    <link href="https://cdn.jsdelivr.net/npm/quill@2.0.0/dist/quill.snow.css" rel="stylesheet">
    <style>
        body { margin: 0; }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        td {
            border: 1px solid #000 !important;
            text-align: left;
            font-size: 12px !important;
            vertical-align: middle;
        }
        th {
            border: 1px solid #000 !important;
            text-align: center;
            font-size: 12px !important;
            background-color: rgb(0, 102, 255) !important;
            color: white !important;
        }
        tbody tr:nth-child(even) { background-color: rgba(0, 0, 0, 0.1) !important; }
        tbody tr:hover { background-color: rgba(0, 0, 0, 0.2) !important; }
        .grand-total {
            font-weight: bold !important;
            background-color: rgb(216, 215, 215) !important;
        }
        button {
            font-size: 14px !important;
            padding: 1px 3px !important;
            margin: 0 !important;
            border: none !important;
            cursor: pointer !important;
            border-radius: 2px !important;
        }
        .btn-add { 
            background-color: #0d6efd !important; 
            color: white !important; 
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.5) !important;
        }
        .btn-remove { 
            background-color: #c82333 !important; 
            color: white !important; 
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.5) !important;
        }
        input, textarea, select {
            width: 100% !important;
            box-sizing: border-box !important;
            border: 1px solid #ced4da !important;
            font-size: 11px !important;
            padding: 2px !important;
        }
        .form-control, .form-select {
            font-size: 14px !important;
            padding: 5px !important;
        }
        .card-body { padding: 5px !important; }
        .app-content { padding: 5px !important; }
        .form-label { font-size: 12px !important; margin-bottom: 1px !important; font-weight: 600 !important; }
        .mb-2 { margin-bottom: 5px !important; }
        h5 { font-size: 14px !important; margin: 5px 0 !important; font-weight: 600 !important; }
        .btn-success {
            background-color: rgb(0, 185, 62) !important;
            color: white !important;
            padding: 5px 10px !important;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.5) !important;
        }
        .btn-success:hover {
            background-color: rgb(2, 126, 53) !important;
            color: white !important;
        }
        .btn-primary {
            background-color: rgb(0, 123, 255) !important;
            color: white !important;
            padding: 5px 10px !important;
        }
        .btn-primary:hover {
            background-color: rgb(0, 86, 179) !important;
            color: white !important;
        }
        input[readonly], textarea[readonly] {
            background-color: #e9ecef !important;
            color: #6c757d !important;
        }
        .table-container {
            position: relative;
            height: 300px !important;
            overflow-y: auto !important;
            background-color: white !important;
            box-shadow: 0 0 15px rgba(0, 0, 0, 0.3) !important;
        }
        thead {
            position: sticky;
            top: 0;
            z-index: 2;
            background-color: rgb(0, 102, 255);
        }
        tfoot {
            position: sticky;
            bottom: 0;
            z-index: 2;
            background-color: rgb(35, 122, 252);
        }
        .alert {
            position: relative;
            z-index: 1000;
        }
        .error-message {
            color: #c82333;
            font-size: 12px;
            display: none;
            text-align: right;
        }
        .is-invalid {
            border-color: #dc3545 !important;
        }
        #note_editor {
            background: #ffffff;
            border: 1px solid #ced4da;
            height: 200px;
        }
        .quill-editor {
            background: #ffffff;
            border: 1px solid #ced4da;
            height: 200px;
        }
        .btn-danger {
            padding: 5px 10px !important;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.5) !important;
        }
#selectedHeadingsList {
    list-style-type: none;
    padding-left: 20px;
    font-size: 14px;
}
#selectedHeadingsList li {
    margin-bottom: 5px;
}
#selectedHeadingsList li.text-success::before {
    content: "✓";
    color: green;
    margin-right: 10px;
}
    </style>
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
        <main class="app-main">
            <div class="app-content-header d-flex justify-content-end">
               <!-- Button trigger modal -->
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#exampleModal">
                    Over View
                </button>

                <!-- Modal -->
                <div class="modal fade" id="exampleModal" tabindex="-1" aria-labelledby="exampleModalLabel" aria-hidden="true">
                    <div class="modal-dialog modal-lg">
                        <div class="modal-content">
                        <div class="modal-header">
                            <h1 class="modal-title fs-5" id="exampleModalLabel">Quotation Descriptions</h1>
                        </div>
                        <div class="modal-body">
                            <ul id="selectedHeadingsList"></ul>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                        </div>
                        </div>
                    </div>
                </div>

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
                                    <form id="quotationForm" method="POST" action="" class="bg-secondary-subtle p-1">
                                        <input type="text" hidden class="form-control form-control-sm" id="quotation_type" name="quotation_type" value="LONG" readonly>
                                        <div class="row mb-2">
                                            <div class="col-md-12 mb-3">
                                                <label for="main_heading_details" class="form-label">Quotation Heading<span class="text-danger"> *</span></label>
                                                <select class="form-select form-select-sm required" id="main_heading_details" name="main_heading_details" required>
                                                    <option value="">Select Quotation Heading</option>
                                                    <?php
                                                    $stmt = $conn->prepare("SELECT `heading_id`, `heading_details` FROM quotation_long_heading_master");
                                                    $stmt->execute();
                                                    $result = $stmt->get_result();
                                                    while ($row = $result->fetch_assoc()) {
                                                        echo "<option value='" . htmlspecialchars($row['heading_details']) . "'>" . htmlspecialchars($row['heading_details']) . "</option>";
                                                    }
                                                    $stmt->close();
                                                    ?>
                                                </select>
                                            </div>

                                             

                                            <label for="para_heading" class="form-label">Quotation Description <span class="text-danger"> *</span></label>
                                            <div id="quotation_description">
                                                <?php
                                                $selected_ids = json_decode($_GET['selected_ids'] ?? '[]', true);
                                                if (is_array($selected_ids) && !empty($selected_ids)) {
                                                    $ids = implode(',', array_map('intval', $selected_ids));
                                                    $query = "SELECT `id`, `para_heading`, `para_details` FROM quotation_long_sections WHERE id IN ($ids) ORDER BY FIELD(id, $ids)";
                                                    $result = mysqli_query($conn, $query);
                                                    $index = 1;
                                                    while ($row = mysqli_fetch_assoc($result)) {
                                                ?>
                                                    <div class="row description-row">
                                                        <div class="col-md-1" style="padding-right: 0px;">
                                                            <input type="text" class="form-control sl-no" name="sl_no[]" value="<?php echo $index; ?>" readonly>
                                                        </div>
                                                        <div class="col-md-9 p-0">
                                                            <select class="form-select form-select-sm heading_details required" name="para_heading[]" required>
                                                                <option value="">Select Quotation Description</option>
                                                                <?php
                                                                $all_query = "SELECT `id`, `para_heading`, `para_details` FROM quotation_long_sections WHERE 1";
                                                                $all_result = mysqli_query($conn, $all_query);
                                                                while ($option = mysqli_fetch_assoc($all_result)) {
                                                                    $selected = ($option['id'] == $row['id']) ? 'selected' : '';
                                                                    echo "<option value='" . htmlspecialchars($option['para_heading']) . "' data-details='" . htmlspecialchars($option['para_details']) . "' $selected>" . htmlspecialchars($option['para_heading']) . "</option>";
                                                                }
                                                                ?>
                                                            </select>
                                                            <div class="quill-editor mt-2" data-name="para_details[]"><?php echo $row['para_details']; ?></div>
                                                            <textarea class="para_details" name="para_details[]" style="display:none;"><?php echo htmlspecialchars($row['para_details']); ?></textarea>
                                                            <div class="para-heading-display"></div>
                                                        </div>
                                                        <div class="col-md-1">
                                                            <button type="button" class="btn btn-success p-3 add_item_btn"><i class="fa-solid fa-plus"></i> Add</button>
                                                        </div>
                                                        <div class="col-md-1">
                                                            <button type="button" class="btn btn-danger p-2 remove_item_btn p-1">Remove</button>
                                                        </div>
                                                    </div>
                                                <?php
                                                        $index++;
                                                    }
                                                } else {
                                                ?>
                                                    <div class="row description-row">
                                                        <div class="col-md-1" style="padding-right: 0px;">
                                                            <input type="text" class="form-control sl-no" value="1" readonly>
                                                        </div>
                                                        <div class="col-md-9 p-0">
                                                            <select class="form-select form-select-sm heading_details required" name="para_heading[]" required>
                                                                <option value="">Select Quotation Description</option>
                                                                <?php
                                                                $query = "SELECT `id`, `para_heading`, `para_details` FROM quotation_long_sections WHERE 1";
                                                                $result = mysqli_query($conn, $query);
                                                                while ($row = mysqli_fetch_assoc($result)) {
                                                                    echo "<option value='" . htmlspecialchars($row['para_heading']) . "' data-details='" . htmlspecialchars($row['para_details']) . "'>" . htmlspecialchars($row['para_heading']) . "</option>";
                                                                }
                                                                ?>
                                                            </select>
                                                            <div class="quill-editor mt-2" data-name="para_details[]"></div>
                                                            <textarea class="para_details" name="para_details[]" style="display:none;"></textarea>
                                                            <div class="para-heading-display"></div>
                                                        </div>
                                                        <div class="col-md-1">
                                                            <button type="button" class="btn btn-success p-3 add_item_btn"><i class="fa-solid fa-plus"></i> Add</button>
                                                        </div>
                                                        <div class="col-md-1">
                                                            <button type="button" class="btn btn-danger p-2 remove_item_btn p-1">Remove</button>
                                                        </div>
                                                    </div>
                                                <?php
                                                }
                                                ?>
                                            </div>
                                            
                                            <div class="col-md-2 mb-3">
                                                <label for="quotation_no" class="form-label">Quotation No <span class="text-danger">*</span></label>
                                                <input type="text" class="form-control form-control-sm required" id="quotation_no" name="quotation_no" value="<?php echo htmlspecialchars($quotation_no); ?>" required readonly>
                                            </div>
                                            <div class="col-md-2 mb-3">
                                                <label for="quotation_date" class="form-label">Quotation Date <span class="text-danger">*</span></label>
                                                <input type="date" class="form-control form-control-sm text-center required" id="quotation_date" name="quotation_date" value="<?php echo date('Y-m-d'); ?>" required>
                                            </div>
                                            <div class="col-md-3 mb-3">
                                                <label for="client_id" class="form-label">Client <span class="text-danger">*</span></label>
                                                <select class="form-select form-select-sm" id="client_id" name="client_id" required>
                                                    <option value="">Select Client</option>
                                                    <?php
                                                    $stmt = $conn->prepare("SELECT * FROM quotation_client_master");
                                                    $stmt->execute();
                                                    $result = $stmt->get_result();
                                                    while ($row = $result->fetch_assoc()) {
                                                        echo "<option value='" . htmlspecialchars($row['client_id']) . "'>" . htmlspecialchars($row['client_name']) . "</option>";
                                                    }
                                                    $stmt->close();
                                                    ?>
                                                </select>
                                            </div>
                                           
                                            <div class="col-md-5 mb-3">
                                                <label for="site_id" class="form-label">Site <span class="text-danger">*</span></label>
                                                <select class="form-select form-select-sm required" id="site_id" name="site_id" required>
                                                    <option value="">Select Site</option>
                                                </select>
                                            </div>
                                              <div class="col-md-4 mb-3">
                                                <label for="window_category" class="form-label">Window Category <span class="text-danger">*</span></label>
                                                <input type="text" class="form-control form-control-sm " id="window_category" name="window_category" value="FIXED WINDOWS" required  >
                                            </div>
                                            <div class="col-md-8 mb-3">
                                                <label for="remarks" class="form-label">Header Remarks</label>
                                                <input type="text" class="form-control form-control-sm" id="header_remarks" name="header_remarks" value="">
                                            </div>
                                        </div>
                                        <h5>Challan Details</h5>
                                        <div class="table-container">
                                            <table id="challanDetailsTable">
                                                <thead>
                                                    <tr>

                                                     <?php
                                                    //SELECT `id`, `field_no`, `field_name` FROM `quotation_table_fields_master` WHERE 1
                                                    $query = "SELECT `id`, `field_no`, `field_name` FROM `quotation_table_fields_master` WHERE 1 ORDER by id";
                                                    $result = mysqli_query($conn, $query);
                                                    $field_name_key = array();
                                                    while ($row = mysqli_fetch_assoc($result)) {
                                                        $field_no = $row['field_no'];
                                                        $field_name = $row['field_name'];
                                                        $field_name_key [$field_no] = $field_name;
                                                    }
                                                    ?>

                                                        <th style="width:1% !important;"><?= $field_name_key[1];  //SL. No.?></th>
                                                        <th style="width:5% !important;"><?= $field_name_key[2];  //WIDTH (mm)?></th>
                                                        <th style="width:1% !important;">X</th>
                                                        <th style="width:5% !important;"><?= $field_name_key[3]; //HEIGHT (mm)?></th>
                                                        <th style="width:10% !important;"><?= $field_name_key[4]; //TYPE?></th>
                                                        <th style="width:15% !important;"><?= $field_name_key[5]; //LOCATION?></th>
                                                        <th style="width:5% !important;"><?= $field_name_key[6]; //SECTION?></th>
                                                        <th style="width:5% !important;"><?= $field_name_key[7]; //IN FILL MATERIAL ?></th>
                                                        <th style="width:5% !important;"><?= $field_name_key[8]; //QTY ?></th>
                                                        <th style="width:8% !important;"><?= $field_name_key[9]; //RATE ?></th>
                                                        <th style="width:10% !important;"><?= $field_name_key[10]; //VALUE ?></th>
                                                        <th style="width:5% !important;"><?= $field_name_key[11]; //TOTAL (sqft) ?></th>
                                                        <th style="width:5% !important;"><?= $field_name_key[12]; //AVG (sqft) Rate ?></th>
                                                        <th style="width:6% !important;"><?= $field_name_key[13]; //ALUM EACH ?></th>
                                                        <th style="width:6% !important;"><?= $field_name_key[14]; //ALUM TOTAL ?></th>
                                                        <th style="width:1% !important;"><?= $field_name_key[15]; //EXTRA ?></th>
                                                        <th style="width:1% !important;"></th>


                                                    </tr>
                                                </thead>
                                                <tbody id="dynamicRows">
                                                    <tr class="dynamic-row">
                                                        <td class="row-number text-center">1</td>
                                                        <td><input type="text" style="font-size:11.5px !important;" min="0" class="width required" name="width[]" oninput="check_integer(this);" required></td>
                                                        <td class="text-center">X</td>
                                                        <td><input type="text" style="font-size:11.5px !important;" min="0" class="height required" name="height[]" oninput="check_integer(this);" required></td>
                                                        <!-- TYPE -->
                                                        <td>
                                                            <input list="typeOptions" style="font-size:11.5px !important;" class="type" name="type[]" maxlength="50" oninput="convert_data_to_upper(this);">
                                                            <datalist id="typeOptions">
                                                                <?php
                                                                $query = "SELECT type_details FROM quotation_table_type_field_master ORDER BY id";
                                                                $result = mysqli_query($conn, $query);
                                                                while ($row = mysqli_fetch_assoc($result)) {
                                                                    echo '<option value="' . htmlspecialchars($row['type_details']) . '">';
                                                                }
                                                                ?>
                                                            </datalist>
                                                        </td>

                                                        <!-- LOCATION -->
                                                        <td>
                                                            <input list="locationOptions" style="font-size:11.5px !important;" class="location" name="location[]" maxlength="50" oninput="convert_data_to_upper(this);">
                                                            <datalist id="locationOptions">
                                                                <?php
                                                                $query = "SELECT location_details FROM quotation_table_location_field_master ORDER BY id";
                                                                $result = mysqli_query($conn, $query);
                                                                while ($row = mysqli_fetch_assoc($result)) {
                                                                    echo '<option value="' . htmlspecialchars($row['location_details']) . '">';
                                                                }
                                                                ?>
                                                            </datalist>
                                                        </td>

                                                        <!-- SECTION -->
                                                        <td>
                                                            <input list="sectionOptions" style="font-size:11.5px !important;" class="section" name="section[]" maxlength="50" oninput="convert_data_to_upper(this);">
                                                            <datalist id="sectionOptions">
                                                                <?php
                                                                $query = "SELECT section_details FROM quotation_table_section_field_master ORDER BY id";
                                                                $result = mysqli_query($conn, $query);
                                                                while ($row = mysqli_fetch_assoc($result)) {
                                                                    echo '<option value="' . htmlspecialchars($row['section_details']) . '">';
                                                                }
                                                                ?>
                                                            </datalist>
                                                        </td>

                                                        <!-- IN FILL MATERIAL -->
                                                        <td>
                                                            <input list="inFillMaterialOptions" style="font-size:11.5px !important;" class="in_fill_material" name="in_fill_material[]" maxlength="50" oninput="convert_data_to_upper(this);">
                                                            <datalist id="inFillMaterialOptions">
                                                                <?php
                                                                $query = "SELECT in_fill_material_name FROM quotation_table_in_fill_material_master ORDER BY id";
                                                                $result = mysqli_query($conn, $query);
                                                                while ($row = mysqli_fetch_assoc($result)) {
                                                                    echo '<option value="' . htmlspecialchars($row['in_fill_material_name']) . '">';
                                                                }
                                                                ?>
                                                            </datalist>
                                                        </td>

                                                        <td><input type="text" style="font-size:11.5px !important;" min="0" class="qty required" name="qty[]" oninput="check_decimal(this);" required></td>
                                                        <td><input type="text" style="font-size:11.5px !important;" step="0.01" min="0" class="rate required" name="rate[]" oninput="check_decimal(this);" required></td>
                                                        <td><input type="text" style="font-size:11.5px !important;" step="0.01" class="value" name="value[]" readonly></td>
                                                        <td><input type="text" style="font-size:11.5px !important;" step="0.001" class="total" name="total[]" readonly></td>
                                                        <td><input type="text" style="font-size:11.5px !important;" step="0.001" class="avg_sft" name="avg_sft[]" readonly></td>
                                                        <td><input type="text" style="font-size:11.5px !important;" step="0.001" min="0" class="alum_each_kg required" name="alum_each_kg[]" oninput="check_decimal(this);" required></td>
                                                        <td><input type="text" style="font-size:11.5px !important;" step="0.001" class="alum_total_kg" name="alum_total_kg[]" readonly></td>
                                                        <td><textarea style="font-size:11.5px !important;" class="extra" name="extra[]" rows="1" oninput="convert_data_to_upper(this);"></textarea></td>
                                                        <td class="text-center"><button type="button" class="btn-remove btn btn-danger"><i class="fa-solid fa-minus"></i></button></td>
                                                    </tr>
                                                </tbody>
                                                <tbody>
                                                    <tr class="grand-total">
                                                        <td colspan="10" style="font-size:14px !important; text-align:right !important;">Total</td>
                                                        <td><input type="number" style="font-size:11px !important;" step="0.01" id="total_value" name="total_value" readonly></td>
                                                        <td><input type="number" style="font-size:11px !important;" step="0.001" id="total_sft" name="total_sft" readonly></td>
                                                        <td colspan="1"></td>
                                                        <td><input type="number" style="font-size:11px !important;" step="0.001" id="total_alum_each" name="total_alum_each" readonly></td>
                                                        <td><input type="number" style="font-size:11px !important;" step="0.001" id="total_alum" name="total_alum" readonly></td>
                                                        <td colspan="2"></td>
                                                    </tr>
                                                </tbody>
                                                <tbody id="additionalFields">
                                                    <tr class="additional-row">
                                                        <td colspan="9" style="font-size:14px !important; text-align:right !important;"></td>
                                                        <td style="font-size:14px !important; text-align:right !important;">
                                                            <select name="below_fields_name[]" class="below_fields_name form-select form-select-sm">
                                                                <option value="">Select Field</option>
                                                                <?php
                                                                $stmt = $conn->prepare("SELECT below_fields_name, type_add_subtract FROM quotation_table_below_fields_master");
                                                                $stmt->execute();
                                                                $result = $stmt->get_result();
                                                                while ($row = $result->fetch_assoc()) {
                                                                    $below_fields_name = htmlspecialchars($row['below_fields_name']);
                                                                    $type = htmlspecialchars($row['type_add_subtract']);
                                                                ?>
                                                                    <option value="<?= $below_fields_name; ?>" data-type="<?= $type; ?>"><?= $below_fields_name; ?></option>
                                                                <?php
                                                                }
                                                                $stmt->close();
                                                                ?>
                                                            </select>
                                                            <div class="error-message">Field already selected</div>
                                                        </td>
                                                        <td style="display: flex;">
                                                            <input type="text" style="width:20%;font-size:16px !important; text-align:right !important;" class="type_add_subtract" name="type_add_subtract[]" readonly>
                                                            <input type="text" style="font-size:11px !important; text-align:right;" step="0.01" min="0" name="additional_amount[]" value="0.00" class="additional-amount" oninput="check_decimal(this);">
                                                        </td>
                                                        <td>
                                                            <button type="button" class="btn-add btn btn-success"><i class="fa-solid fa-plus"></i></button>
                                                        </td>
                                                        <td colspan="5"></td>
                                                    </tr>
                                                </tbody>
                                                <tbody>
                                                    <tr>
                                                        <td colspan="9" style="font-size:14px !important; text-align:right !important;"></td>
                                                        <td style="font-size:14px !important; text-align:right !important;">Sub Total</td>
                                                        <td><input type="text" style="font-size:11px !important; text-align:right;" step="0.01" id="sub_total_value" name="sub_total_value" value="0.00" readonly></td>
                                                        <td colspan="6"></td>
                                                    </tr>
                                                    <tr>
                                                        <td colspan="9" style="font-size:14px !important; text-align:right !important;"></td>
                                                        <td style="font-size:14px !important; text-align:right !important;">GST Charges</td>
                                                        <td class="d-flex">
                                                            <input type="text" style="width:30%;font-size:11px !important; text-align:right;" step="0.01" min="0" id="gst_percent" name="gst_percent" value="0.00" oninput="check_decimal(this); updateGrandTotal();">
                                                            <span style="padding: 2px 5px;">%</span>
                                                            <input type="text" style="font-size:11px !important; text-align:right;" step="0.01" id="gst_amount" name="gst_amount" value="0.00" readonly>
                                                        </td>
                                                        <td colspan="6"></td>
                                                    </tr>
                                                    <tr>
                                                        <td colspan="9" style="font-size:14px !important; text-align:right !important;"></td>
                                                        <td style="font-size:14px !important; text-align:right !important;">Grand Total</td>
                                                        <td><input type="text" style="font-size:11px !important; text-align:right;" step="0.01" id="grand_total_value" name="grand_total_value" value="0.00" readonly></td>
                                                        <td colspan="6"></td>
                                                    </tr>
                                                </tbody>
                                            </table>
                                            <div class="text-end mt-2 mb-2 mr-2">
                                                <button type="button" id="addRow" class="btn btn-primary  p-1"><i class="fa-solid fa-plus"></i> Add Product</button>
                                            </div>
                                        </div>
                                        <div id="note_description">
                                            <label for="note_details" class="form-label">Important Notes: <span class="text-danger">*</span></label>
                                            <div class="row note-row">
                                                <div class="col-md-12 mb-3">
                                                    <?php
                                                    $query = "SELECT `id`, `note_details` FROM quotation_long_important_note_master WHERE 1 LIMIT 1";
                                                    $result = mysqli_query($conn, $query);
                                                    $row = mysqli_fetch_assoc($result);
                                                    ?>
                                                    <div id="note_editor"></div>
                                                    <textarea class="form-control form-control-sm note_details required" name="note_details" id="note_details" style="display:none;" required><?php echo isset($row['note_details']) ? htmlspecialchars($row['note_details']) : ''; ?></textarea>
                                                </div>
                                            </div>
                                        </div>
                                         <div class="col-md-12 mb-3">
                                            <label for="remarks" class="form-label">Remarks</label>
                                            <?php
                                            //SELECT `id`, `remarks` FROM `quotation_remarks_master` WHERE 1
                                            $quotation_remarks_master_fetch = mysqli_query($conn, 'SELECT `id`, `remarks` FROM `quotation_remarks_master` WHERE 1');
                                            if ($row = mysqli_fetch_array($quotation_remarks_master_fetch)) {
                                                $remarks = htmlspecialchars($row['remarks']);
                                            }
                                            ?>
                                            <input type="text" class="form-control form-control-sm" id="remarks" name="remarks" value="<?= $remarks;?>">
                                        </div>
                                        <div class="text-end mt-2 mb-2">
                                            <button type="submit" name="submit" class="btn btn-success">Submit Quotation</button>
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
        <script src="https://cdn.jsdelivr.net/npm/quill@2.0.0/dist/quill.js"></script>
        <script>
            $(document).ready(function() {
                // Auto-dismiss alerts
                setTimeout(function() {
                    $('.alert').alert('close');
                }, 5000);

                // Initialize Quill for note editor
                var noteQuill = new Quill('#note_editor', {
                    theme: 'snow',
                    modules: {
                        toolbar: [
                            ['bold', 'italic', 'underline'],
                            [{'list': 'ordered'}, {'list': 'bullet'}]
                        ]
                    }
                });
                noteQuill.on('text-change', function() {
                    $('#note_details').val(noteQuill.root.innerHTML);
                });
                var initialContent = $('#note_details').val();
                if (initialContent) {
                    noteQuill.root.innerHTML = initialContent;
                }

                // Template for new row
                var html = '<div class="row description-row"><div class="col-md-1" style="padding-right: 0px;"><input type="text" class="form-control sl-no" value="" readonly></div><div class="col-md-9 p-0"><select class="form-select form-select-sm heading_details required" name="para_heading[]" required><option value="">Select Quotation Description</option><?php $query = "SELECT `id`, `para_heading`, `para_details` FROM quotation_long_sections WHERE 1"; $result = mysqli_query($conn, $query); while ($row = mysqli_fetch_assoc($result)) { echo "<option value=\'" . htmlspecialchars($row['para_heading']) . "\' data-details=\'" . htmlspecialchars($row['para_details']) . "\'>" . $row['para_heading'] . "</option>"; } ?></select><div class="quill-editor mt-2" data-name="para_details[]"></div><textarea class="para_details" name="para_details[]" style="display:none;"></textarea><div class="para-heading-display"></div></div><div class="col-md-1"><button type="button" class="btn btn-success p-3 add_item_btn"><i class="fa-solid fa-plus"></i> Add</button></div><div class="col-md-1"><button type="button" class="btn btn-danger p-2 remove_item_btn p-1">Remove</button></div></div>';

                // Function to update sl_no values
                function updateSlNo() {
                    $('#quotation_description .description-row').each(function(index) {
                        $(this).find('.sl-no').val(index + 1);
                    });
                }

                // Initialize Quill for existing description rows
                $('#quotation_description .description-row').each(function() {
                    var $row = $(this);
                    var $select = $row.find('.heading_details');
                    var $quillContainer = $row.find('.quill-editor');
                    
                    var quill = new Quill($quillContainer[0], {
                        theme: 'snow',
                        modules: {
                            toolbar: [
                                ['bold', 'italic', 'underline'],
                                [{'list': 'ordered'}, {'list': 'bullet'}]
                            ]
                        }
                    });

                    quill.on('text-change', function() {
                        $row.find('textarea.para_details').val(quill.root.innerHTML);
                    });

                    $select.change(function() {
                        var details = $(this).find('option:selected').data('details') || '';
                        quill.root.innerHTML = details;
                        $row.find('textarea.para_details').val(details);
                    });
                });

                // Add new row on click
                $("#quotation_description").on('click', '.add_item_btn', function() {
                    var $currentRow = $(this).closest('.row');
                    var $newRow = $(html).insertAfter($currentRow);
                    
                    var $quillContainer = $newRow.find('.quill-editor');
                    var quill = new Quill($quillContainer[0], {
                        theme: 'snow',
                        modules: {
                            toolbar: [
                                ['bold', 'italic', 'underline'],
                                [{'list': 'ordered'}, {'list': 'bullet'}]
                            ]
                        }
                    });

                    quill.on('text-change', function() {
                        $newRow.find('textarea.para_details').val(quill.root.innerHTML);
                    });

                    $newRow.find('.heading_details').change(function() {
                        var details = $(this).find('option:selected').data('details') || '';
                        quill.root.innerHTML = details;
                        $newRow.find('textarea.para_details').val(details);
                    });

                    updateSlNo(); // Update sl_no after adding new row
                });

                // Remove row on click
                $("#quotation_description").on('click', '.remove_item_btn', function() {
                    if ($('#quotation_description .description-row').length > 1) {
                        $(this).closest('.row').remove();
                        updateSlNo(); // Update sl_no after removing row
                    }
                });


                // Client-site selection
                $('#client_id').change(function() {
                    var client_id = $(this).val();
                    $.ajax({
                        url: 'quotation_get_sites.php',
                        type: 'POST',
                        data: { client_id: client_id },
                        dataType: 'json',
                        beforeSend: function() {
                            $('#site_id').prop('disabled', true);
                        },
                        success: function(data) {
                            $('#site_id').html('<option value="">Select Site</option>');
                            $.each(data, function(index, site) {
                                $('#site_id').append('<option value="' + site.site_id + '">' + site.site_name + '</option>');
                            });
                            $('#site_id').prop('disabled', false);
                        },
                        error: function() {
                            alert('Error fetching sites');
                            $('#site_id').prop('disabled', false);
                        }
                    });
                });

                // Update row numbers
                function updateRowNumbers() {
                    $('.dynamic-row').each(function(index) {
                        $(this).find('.row-number').text(index + 1);
                    });
                }

                // Add new row
                $('#addRow').click(function() {
                    var row = $('.dynamic-row').first().clone();
                    row.find('input, textarea').val('');
                    row.find('.value, .total, .avg_sft, .alum_total_kg').prop('readonly', true);
                    row.find('.row-number').text($('.dynamic-row').length + 1);
                    $('#dynamicRows').append(row);
                    updateRowNumbers();
                    updateTotals();
                });

                // Remove row
                $(document).on('click', '.dynamic-row .btn-remove', function() {
                    if ($('.dynamic-row').length > 1) {
                        $(this).closest('.dynamic-row').remove();
                        updateRowNumbers();
                        updateTotals();
                    }
                });

                // Update calculations on input
                $(document).on('input', '.width, .height, .qty, .rate, .alum_each_kg', function() {
                    var row = $(this).closest('.dynamic-row');
                    var width = parseFloat(row.find('.width').val()) || 0;
                    var height = parseFloat(row.find('.height').val()) || 0;
                    var qty = parseInt(row.find('.qty').val()) || 0;
                    var rate = parseFloat(row.find('.rate').val()) || 0;
                    var alum_each_kg = parseFloat(row.find('.alum_each_kg').val()) || 0;

                    var area_mm2 = width * height;
                    var total_sft = area_mm2 * 1.07639e-5;
                    row.find('.total').val(total_sft.toFixed(3));

                    var avg_sft = qty > 0 ? total_sft / qty : 0;
                    row.find('.avg_sft').val(avg_sft.toFixed(3));

                    var value = qty * rate;
                    row.find('.value').val(value.toFixed(2));

                    var alum_total_kg = alum_each_kg * qty;
                    row.find('.alum_total_kg').val(alum_total_kg.toFixed(2));

                    updateTotals();
                });

                // Update grand totals
                function updateTotals() {
                    var total_value = 0;
                    var total_sft = 0;
                    var total_alum_each = 0;
                    var total_alum = 0;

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

                // Update type_add_subtract when below_fields_name changes
                $(document).on('change', '.below_fields_name', function() {
                    var selectedType = $(this).find('option:selected').data('type') || '';
                    $(this).closest('tr').find('.type_add_subtract').val(selectedType);
                    updateAvailableOptions();
                    updateGrandTotal();
                });

                // Add new additional field row
                $(document).on('click', '.btn-add', function() {
                    var row = $('.additional-row').first().clone();
                    row.find('input, select').val('');
                    row.find('.type_add_subtract').val('');
                    row.find('.additional-amount').val('0.00');
                    row.find('.error-message').hide();
                    row.find('.btn-add').replaceWith('<button type="button" class="btn-remove btn btn-danger"><i class="fa-solid fa-minus"></i></button>');
                    $('#additionalFields').append(row);
                    updateAvailableOptions();
                    updateGrandTotal();
                });

                // Remove additional field row
                $(document).on('click', '.additional-row .btn-remove', function() {
                    if ($('.additional-row').length > 1) {
                        $(this).closest('.additional-row').remove();
                        updateAvailableOptions();
                        updateGrandTotal();
                    }
                });

                // Update available options in all select elements
                function updateAvailableOptions() {
                    var selectedValues = [];
                    $('.below_fields_name').each(function() {
                        var value = $(this).val();
                        if (value !== '') {
                            selectedValues.push(value);
                        }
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
                            $below_fields_name = htmlspecialchars($row['below_fields_name']);
                            $type = htmlspecialchars($row['type_add_subtract']);
                            echo "if (!selectedValues.includes('$below_fields_name') || '$below_fields_name' === currentValue) {";
                            echo "options.push('<option value=\"$below_fields_name\" data-type=\"$type\">$below_fields_name</option>');";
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
                            currentSelect.closest('tr').find('.type_add_subtract').val('');
                            updateGrandTotal();
                        } else {
                            errorDiv.hide();
                        }
                    });
                }

                // Update grand total with additional fields and GST
                function updateGrandTotal() {
                    var total_value = parseFloat($('#total_value').val()) || 0;
                    var additional_total = 0;
                    $('.additional-row').each(function() {
                        var type = $(this).find('.type_add_subtract').val();
                        var value = parseFloat($(this).find('.additional-amount').val()) || 0;
                        if (type === '+') {
                            additional_total += value;
                        } else if (type === '-') {
                            additional_total -= value;
                        }
                    });

                    var sub_total_value = total_value + additional_total;
                    $('#sub_total_value').val(sub_total_value.toFixed(2));

                    var gst_percent = parseFloat($('#gst_percent').val()) || 0;
                    var gst_amount = sub_total_value * (gst_percent / 100);
                    $('#gst_amount').val(gst_amount.toFixed(2));

                    var grand_total_value = sub_total_value + gst_amount;
                    $('#grand_total_value').val(grand_total_value.toFixed(2));
                }

                // Trigger grand total update on additional field input and GST percent change
                $(document).on('input', '.additional-amount, #gst_percent', function() {
                    if ($(this).hasClass('additional-amount') && parseFloat(this.value) < 0) {
                        this.value = '0.00';
                    }
                    if ($(this).is('#gst_percent') && (parseFloat(this.value) < 0 || parseFloat(this.value) > 100)) {
                        this.value = '0.00';
                    }
                    updateGrandTotal();
                });

                // Initialize options on page load
                updateAvailableOptions();


            // Populate modal with all para_heading values
                $('#exampleModal').on('show.bs.modal', function () {
                    var $descList = $('#selectedHeadingsList');
                    $descList.empty(); // Clear previous content

                    // Get selected para_heading values
                    var selectedHeadings = [];
                    $('#quotation_description .heading_details').each(function() {
                        var heading = $(this).val();
                        if (heading) {
                            selectedHeadings.push(heading);
                        }
                    });

                    // Fetch all para_heading from the server
                    $.ajax({
                        url: 'fetch_para_headings.php',
                        type: 'GET',
                        dataType: 'json',
                        success: function(data) {
                            if (data.length === 0) {
                                $descList.append('<li>No quotation descriptions available.</li>');
                            } else {
                                data.forEach(function(heading, index) {
                                    var symbol = selectedHeadings.includes(heading) ? '✓' : '';
                                    var colorClass = selectedHeadings.includes(heading) ? 'text-danger' : '';
                                    $descList.append('<li class="' + colorClass + '">' + symbol + (symbol ? ' ' : '')  + heading + '</li>');
                                });
                            }
                        },
                        error: function() {
                            $descList.append('<li>Error fetching quotation descriptions.</li>');
                        }
                    });
                });



            });
        </script>
    </body>
</html>