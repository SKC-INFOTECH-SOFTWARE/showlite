<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

// Handle AJAX requests
if (isset($_POST['action'])) {
    header('Content-Type: application/json');

    // Insert
    if ($_POST['action'] == 'insert') {
        $client_name         = htmlspecialchars(trim($_POST['client_name']));
        $contact_person_name = htmlspecialchars(trim($_POST['contact_person_name'] ?? ''));
        $contact_no          = htmlspecialchars(trim($_POST['contact_no'] ?? ''));
        $address             = htmlspecialchars(trim($_POST['address']));
        $client_state_name   = htmlspecialchars(trim($_POST['client_state_name']));
        $client_state_code   = htmlspecialchars(trim($_POST['client_state_code'] ?? ''));
        $client_gstin        = htmlspecialchars(trim($_POST['client_gstin'] ?? ''));
        $client_pan_no       = htmlspecialchars(trim($_POST['client_pan_no'] ?? ''));
        $client_email        = htmlspecialchars(trim($_POST['client_email'] ?? ''));
        $client_status       = isset($_POST['client_status']) && $_POST['client_status'] === 'Active' ? 'Active' : 'Inactive';

        $sql = "INSERT INTO quotation_client_master 
                (client_name, contact_person_name, contact_no, address, client_state_name, client_state_code, client_gstin, client_pan_no, client_email, client_status) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param(
            "ssssssssss", 
            $client_name, 
            $contact_person_name, 
            $contact_no, 
            $address, 
            $client_state_name, 
            $client_state_code, 
            $client_gstin, 
            $client_pan_no, 
            $client_email, 
            $client_status
        );

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'Client added successfully']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $stmt->error]);
        }
        exit();
    }

    // Update
    if ($_POST['action'] == 'update') {
        $client_id           = (int)$_POST['client_id'];
        $client_name         = htmlspecialchars(trim($_POST['client_name']));
        $contact_person_name = htmlspecialchars(trim($_POST['contact_person_name'] ?? ''));
        $contact_no          = htmlspecialchars(trim($_POST['contact_no'] ?? ''));
        $address             = htmlspecialchars(trim($_POST['address']));
        $client_state_name   = htmlspecialchars(trim($_POST['client_state_name']));
        $client_state_code   = htmlspecialchars(trim($_POST['client_state_code'] ?? ''));
        $client_gstin        = htmlspecialchars(trim($_POST['client_gstin'] ?? ''));
        $client_pan_no       = htmlspecialchars(trim($_POST['client_pan_no'] ?? ''));
        $client_email        = htmlspecialchars(trim($_POST['client_email'] ?? ''));
        $client_status       = isset($_POST['client_status']) && $_POST['client_status'] === 'Active' ? 'Active' : 'Inactive';

        $sql = "UPDATE quotation_client_master SET 
                client_name=?, contact_person_name=?, contact_no=?, address=?, client_state_name=?, client_state_code=?, client_gstin=?, client_pan_no=?, client_email=?, client_status=? 
                WHERE client_id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param(
            "ssssssssssi", 
            $client_name, 
            $contact_person_name, 
            $contact_no, 
            $address, 
            $client_state_name, 
            $client_state_code, 
            $client_gstin, 
            $client_pan_no, 
            $client_email, 
            $client_status, 
            $client_id
        );

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'Client updated successfully']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $stmt->error]);
        }
        exit();
    }

    // Fetch client data
    if ($_POST['action'] == 'fetch') {
        $client_id = (int)$_POST['client_id'];
        $sql = "SELECT client_id, client_name, contact_person_name, contact_no, address, client_state_name, client_state_code, client_gstin, client_pan_no, client_email, client_status FROM quotation_client_master WHERE client_id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $client_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            echo json_encode(['status' => 'success', 'data' => $row]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Client not found']);
        }
        exit();
    }

    // Delete
    if ($_POST['action'] == 'delete') {
        $client_id = (int)$_POST['client_id'];
        $sql = "DELETE FROM quotation_client_master WHERE client_id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $client_id);

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'Client deleted successfully']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $stmt->error]);
        }
        exit();
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Master > Quotation > Client</title>
    <?php include "./plugins/header_links.php"; ?>
    <script src="./includes/common.js"></script>
    <style>
        .actions button {
            margin: 2px;
        }

        .table-responsive {
            overflow: visible;
        }
        @media (max-width: 767.98px) {
            .table-responsive {
                overflow-x: auto;
            }
        }

        .actions .dropdown-toggle::after {
            display: none;
        }
        .actions .btn-light {
            border: 1px solid #dee2e6;
        }
        .actions .dropdown-menu {
            min-width: 130px;
            padding: 6px;
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.12);
            border: 1px solid #eee;
        }
        .actions .dropdown-item {
            border-radius: 6px;
            padding: 6px 10px;
            font-size: 14px;
        }
        .actions .dropdown-item:hover {
            background-color: #f5f5f5;
        }

        /* --- EXACT REFERENCE CLONE MODAL STYLING --- */
        #clientModal .modal-dialog {
            max-width: 1140px !important;
            margin: 1.25rem auto;
        }
        #clientModal .modal-content {
            border-radius: 8px;
            overflow: hidden;
            border: none;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3);
        }
        #clientModal .modal-header {
            background-color: #e63546 !important;
            color: #ffffff;
            padding: 12px 20px;
            border-bottom: none;
        }
        #clientModal .modal-title {
            font-weight: 700;
            font-size: 1.15rem;
        }
        #clientModal .btn-close {
            filter: brightness(0) invert(1);
            opacity: 0.9;
            font-size: 0.95rem;
            margin-top: -2px;
        }
        #clientModal .modal-body {
            padding: 20px 24px 10px 24px;
        }
        #clientModal label {
            font-weight: 700;
            color: #212529;
            margin-bottom: 4px;
            font-size: 13.5px;
        }
        #clientModal label .text-danger {
            color: #e63546 !important;
        }
        #clientModal .form-control, 
        #clientModal .form-select {
            border: 1px solid #ced4da;
            border-radius: 6px;
            padding: 6px 12px;
            font-size: 14px;
            box-shadow: none !important;
            height: 38px;
        }
        #clientModal .form-control:focus, 
        #clientModal .form-select:focus {
            border-color: #e63546;
        }
        #clientModal textarea.form-control {
            height: 68px;
            resize: vertical;
        }

        /* Form Row Spacing */
        #clientModal .row {
            margin-bottom: 12px;
        }

        /* Switch Styling */
        #clientModal .form-check-input {
            width: 2.2em;
            height: 1.15em;
            cursor: pointer;
        }
        #clientModal .form-check-input:checked {
            background-color: #0d6efd;
            border-color: #0d6efd;
        }

        /* Gmail & Outlook Shortcuts */
        .btn-gmail-shortcut {
            border: 1px solid #dc3545;
            color: #dc3545;
            background: #fff;
            border-radius: 5px;
            padding: 4px 12px;
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
        }
        .btn-gmail-shortcut:hover {
            background-color: #fdf2f0;
            color: #dc3545;
        }
        .btn-outlook-shortcut {
            border: 1px solid #0d6efd;
            color: #0d6efd;
            background: #fff;
            border-radius: 5px;
            padding: 4px 12px;
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
        }
        .btn-outlook-shortcut:hover {
            background-color: #f0f8ff;
            color: #0d6efd;
        }

        /* Footer & Buttons */
        #clientModal .modal-footer {
            padding: 0px 24px 18px 24px;
            border-top: none;
        }
        .btn-modal-cancel {
            background-color: #6c757d;
            border-color: #6c757d;
            color: #fff;
            padding: 7px 20px;
            font-weight: 600;
            border-radius: 6px;
            font-size: 14px;
        }
        .btn-modal-cancel:hover {
            background-color: #5c636a;
            color: #fff;
        }
        .btn-modal-save {
            background-color: #198754;
            border-color: #198754;
            color: #fff;
            padding: 7px 20px;
            font-weight: 600;
            border-radius: 6px;
            font-size: 14px;
        }
        .btn-modal-save:hover {
            background-color: #157347;
            color: #fff;
        }

        /* Search input with icon */
        .search-box-wrap {
            position: relative;
            flex: 1;
            min-width: 0;
        }
        .search-box-wrap i {
            position: absolute;
            top: 50%;
            left: 14px;
            transform: translateY(-50%);
            color: #6c757d;
            pointer-events: none;
        }
        .search-box-wrap input {
            padding-left: 36px;
        }
        #clientTable th,
        #clientTable td {
            vertical-align: middle;
        }

        /* --- LIGHT GRAY COLOR FOR EMAIL IN DISPLAY TABLE ONLY --- */
        #clientTable td.email-cell {
            color: #888888 !important;
        }
    </style>
</head>

<body class="layout-fixed sidebar-expand-lg sidebar-mini bg-white">
    <div class="app-wrapper">
        <?php include "./includes/sidebar.php"; ?>
        <?php include "./includes/navbar.php"; ?>

        <main class="app-main">
            <div class="app-content-header">
                <div class="container-fluid">
                    <div class="d-flex align-items-center mb-3 gap-2">
                        <div class="search-box-wrap">
                            <i class="fa-solid fa-magnifying-glass"></i>
                            <input type="text" id="searchInput" class="form-control" placeholder="Search client...">
                        </div>
                        <button class="btn btn-success" id="addBtn" style="white-space: nowrap;"><i class="fa-solid fa-plus"></i> Add Client</button>
                    </div>
                </div>
            </div>
            <div class="app-content">
                <div class="container-fluid">
                    <div id="alertBox"></div>
                    <div class="table-responsive">
                        <table class="table table-bordered" id="clientTable">
                            <thead>
                                <tr>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-center text-uppercase">#</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Client Name</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Contact No</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">State</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">GSTIN</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">PAN</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Email</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-center text-uppercase">Status</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-center text-uppercase"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $i = 0;
                                $result = $conn->query("SELECT client_id, client_name, contact_person_name, contact_no, address, client_state_name, client_state_code, client_gstin, client_pan_no, client_email, client_status FROM quotation_client_master ORDER BY client_id ASC");
                                while ($row = $result->fetch_assoc()): ?>
                                    <tr>
                                        <td class="text-center"><?= ++$i ?></td>
                                        <td class="text-left" style="font-weight: 600 !important;"><?= htmlspecialchars_decode($row['client_name']) ?></td>
                                        <td class="text-left"><?= htmlspecialchars_decode($row['contact_no']) ?></td>
                                        <td class="text-left" style="white-space: nowrap;"><?= htmlspecialchars_decode($row['client_state_name']) ?><?php echo $row['client_state_code'] !== '' ? ' - ' . htmlspecialchars_decode($row['client_state_code']) : ''; ?></td>
                                        <td class="text-left"><?= htmlspecialchars_decode($row['client_gstin']) ?></td>
                                        <td class="text-left"><?= htmlspecialchars_decode($row['client_pan_no']) ?></td>
                                        <td class="text-left email-cell"><?= htmlspecialchars_decode($row['client_email']) ?></td>
                                        <td class="text-center">
                                            <?php if (($row['client_status'] ?? 'Active') === 'Active'): ?>
                                                <span class="badge bg-success rounded-pill px-3">Active</span>
                                            <?php else: ?>
                                                <span class="badge bg-danger rounded-pill px-3">Inactive</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="actions text-center">
                                            <div class="dropdown">
                                                <button class="btn btn-sm btn-light" type="button" data-bs-toggle="dropdown" data-bs-strategy="fixed" data-bs-display="static" aria-expanded="false">
                                                    <i class="fa-solid fa-ellipsis-vertical"></i>
                                                </button>
                                                <ul class="dropdown-menu dropdown-menu-end">
                                                    <li>
                                                        <a class="dropdown-item editBtn" href="javascript:void(0);" data-id="<?= $row['client_id'] ?>">
                                                            <i class="fa-solid fa-pen text-warning me-2"></i>Edit
                                                        </a>
                                                    </li>
                                                    <li>
                                                        <a class="dropdown-item deleteBtn" href="javascript:void(0);" data-id="<?= $row['client_id'] ?>" data-name="<?= htmlspecialchars($row['client_name']) ?>">
                                                            <i class="fa-solid fa-trash text-danger me-2"></i>Delete
                                                        </a>
                                                    </li>
                                                </ul>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </main>

        <?php include "./includes/footer.php"; ?>
    </div>

    <!-- Client Modal -->
    <div class="modal fade" id="clientModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form id="clientForm" novalidate>
                    <div class="modal-header">
                        <h5 class="modal-title" id="modalTitle">Add Client</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="client_id" id="client_id">
                        <input type="hidden" name="action" id="action" value="insert">

                        <!-- Name & Contact Row -->
                        <div class="row">
                            <div class="col-md-6">
                                <label for="client_name">Name <span class="text-danger">*</span></label>
                                <input type="text" name="client_name" id="client_name" class="form-control" oninput="convert_data_to_upper(this);" required>
                            </div>
                            <div class="col-md-6">
                                <label for="contact_no">Contact No</label>
                                <input type="text" name="contact_no" id="contact_no" class="form-control" oninput="multi_ph_no(this);">
                            </div>
                        </div>

                        <!-- Address Row -->
                        <div class="row">
                            <div class="col-12">
                                <label for="address">Billing Address <span class="text-danger">*</span></label>
                                <textarea name="address" id="address" class="form-control" required></textarea>
                            </div>
                        </div>

                        <!-- State, Code and Status Row -->
                        <div class="row">
                            <div class="col-md-5">
                                <label for="client_state_name">State / Union Territory <span class="text-danger">*</span></label>
                                <select name="client_state_name" id="client_state_name" class="form-select" required>
                                    <option value="">-- Select State / Union Territory --</option>
                                    <option value="Andaman and Nicobar Islands" data-code="35">Andaman and Nicobar Islands</option>
                                    <option value="Andhra Pradesh" data-code="37">Andhra Pradesh</option>
                                    <option value="Arunachal Pradesh" data-code="12">Arunachal Pradesh</option>
                                    <option value="Assam" data-code="18">Assam</option>
                                    <option value="Bihar" data-code="10">Bihar</option>
                                    <option value="Chandigarh" data-code="04">Chandigarh</option>
                                    <option value="Chhattisgarh" data-code="22">Chhattisgarh</option>
                                    <option value="Dadra and Nagar Haveli and Daman and Diu" data-code="26">Dadra and Nagar Haveli and Daman and Diu</option>
                                    <option value="Delhi" data-code="07">Delhi</option>
                                    <option value="Goa" data-code="30">Goa</option>
                                    <option value="Gujarat" data-code="24">Gujarat</option>
                                    <option value="Haryana" data-code="06">Haryana</option>
                                    <option value="Himachal Pradesh" data-code="02">Himachal Pradesh</option>
                                    <option value="Jammu and Kashmir" data-code="01">Jammu and Kashmir</option>
                                    <option value="Jharkhand" data-code="20">Jharkhand</option>
                                    <option value="Karnataka" data-code="29">Karnataka</option>
                                    <option value="Kerala" data-code="32">Kerala</option>
                                    <option value="Ladakh" data-code="38">Ladakh</option>
                                    <option value="Lakshadweep" data-code="31">Lakshadweep</option>
                                    <option value="Madhya Pradesh" data-code="23">Madhya Pradesh</option>
                                    <option value="Maharashtra" data-code="27">Maharashtra</option>
                                    <option value="Manipur" data-code="14">Manipur</option>
                                    <option value="Meghalaya" data-code="17">Meghalaya</option>
                                    <option value="Mizoram" data-code="15">Mizoram</option>
                                    <option value="Nagaland" data-code="13">Nagaland</option>
                                    <option value="Odisha" data-code="21">Odisha</option>
                                    <option value="Puducherry" data-code="34">Puducherry</option>
                                    <option value="Punjab" data-code="03">Punjab</option>
                                    <option value="Rajasthan" data-code="08">Rajasthan</option>
                                    <option value="Sikkim" data-code="11">Sikkim</option>
                                    <option value="Tamil Nadu" data-code="33">Tamil Nadu</option>
                                    <option value="Telangana" data-code="36">Telangana</option>
                                    <option value="Tripura" data-code="16">Tripura</option>
                                    <option value="Uttar Pradesh" data-code="09">Uttar Pradesh</option>
                                    <option value="Uttarakhand" data-code="05">Uttarakhand</option>
                                    <option value="West Bengal" data-code="19">West Bengal</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label for="client_state_code">State Code</label>
                                <input type="text" name="client_state_code" id="client_state_code" class="form-control" readonly>
                            </div>
                            <div class="col-md-3">
                                <label class="d-block">Status</label>
                                <div class="form-check form-switch mt-2 d-flex align-items-center gap-2">
                                    <input class="form-check-input mt-0" type="checkbox" role="switch" id="statusSwitch" checked>
                                    <input type="hidden" name="client_status" id="client_status" value="Active">
                                    <label class="form-check-label mb-0 ms-1" for="statusSwitch" id="statusLabel" style="font-weight: 500;">Active</label>
                                </div>
                            </div>
                        </div>

                        <!-- GSTIN & PAN Row -->
                        <div class="row">
                            <div class="col-md-6">
                                <label for="client_gstin">GSTIN</label>
                                <input type="text" name="client_gstin" id="client_gstin" class="form-control" maxlength="15" style="text-transform: uppercase;">
                            </div>
                            <div class="col-md-6">
                                <label for="client_pan_no">PAN No</label>
                                <input type="text" name="client_pan_no" id="client_pan_no" class="form-control" maxlength="10" style="text-transform: uppercase;">
                            </div>
                        </div>

                        <!-- Email Row -->
                        <div class="row">
                            <div class="col-12">
                                <label for="client_email">Email ID</label>
                                <input type="email" name="client_email" id="client_email" class="form-control">
                            </div>
                        </div>

                        <!-- Shortcuts Row -->
                        <div class="row mb-1">
                            <div class="col-12 d-flex gap-2">
                                <button type="button" id="gmailBtn" class="btn-gmail-shortcut">
                                    <span style="font-weight: 800; color: #dc3545;" class="me-1">G</span> Gmail
                                </button>
                                <button type="button" id="outlookBtn" class="btn-outlook-shortcut">
                                    <i class="fa-brands fa-microsoft me-1"></i> Outlook
                                </button>
                            </div>
                        </div>

                        <!-- Hidden Contact Person Field -->
                        <input type="hidden" name="contact_person_name" id="contact_person_name">
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-modal-cancel" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-modal-save">Save</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <?php include "./plugins/footer_links.php"; ?>
    <script>
        $(function() {
            // Quick-fill email domain (keeps whatever username was already typed)
            function setEmailDomain(domain) {
                const current = $("#client_email").val().trim();
                const username = current.split('@')[0];
                if (username === '') return;
                $("#client_email").val(username + '@' + domain);
            }
            $("#gmailBtn").on("click", function() {
                setEmailDomain("gmail.com");
            });
            $("#outlookBtn").on("click", function() {
                setEmailDomain("outlook.com");
            });

            // Search filter across all table columns
            $("#searchInput").on("keyup", function() {
                const search = this.value.toLowerCase();
                $("#clientTable tbody tr").each(function() {
                    $(this).toggle($(this).text().toLowerCase().includes(search));
                });
            });

            // Handle State Selection -> Populate State Code
            $("#client_state_name").on("change", function() {
                const code = $(this).find(":selected").data("code") || "";
                $("#client_state_code").val(code);
            });

            // Handle Status Switch Toggle
            $("#statusSwitch").on("change", function() {
                if ($(this).is(":checked")) {
                    $("#client_status").val("Active");
                    $("#statusLabel").text("Active");
                } else {
                    $("#client_status").val("Inactive");
                    $("#statusLabel").text("Inactive");
                }
            });

            // Reset modal for new client
            $("#addBtn").on("click", function() {
                $("#clientForm")[0].reset();
                $("#client_id").val("");
                $("#action").val("insert");
                $("#modalTitle").text("Add Client");
                
                // Set default switch state to Active
                $("#statusSwitch").prop("checked", true);
                $("#client_status").val("Active");
                $("#statusLabel").text("Active");
                
                $("#client_state_code").val("");
                
                new bootstrap.Modal(document.getElementById("clientModal")).show();
            });

            // Fetch client data for edit
            $(document).on("click", ".editBtn", function() {
                const client_id = $(this).data("id");
                $.ajax({
                    url: "",
                    type: "POST",
                    data: {
                        action: "fetch",
                        client_id: client_id
                    },
                    dataType: "json",
                    success: function(response) {
                        if (response.status === "success") {
                            const data = response.data;
                            $("#client_id").val(data.client_id || "");
                            $("#client_name").val(data.client_name || "");
                            $("#contact_person_name").val(data.contact_person_name || "");
                            $("#contact_no").val(data.contact_no || "");
                            $("#address").val(data.address || "");
                            
                            $("#client_state_name").val(data.client_state_name || "").trigger("change");
                            $("#client_state_code").val(data.client_state_code || "");
                            
                            $("#client_gstin").val(data.client_gstin || "");
                            $("#client_pan_no").val(data.client_pan_no || "");
                            $("#client_email").val(data.client_email || "");

                            const status = data.client_status || "Active";
                            if (status === "Active") {
                                $("#statusSwitch").prop("checked", true);
                                $("#client_status").val("Active");
                                $("#statusLabel").text("Active");
                            } else {
                                $("#statusSwitch").prop("checked", false);
                                $("#client_status").val("Inactive");
                                $("#statusLabel").text("Inactive");
                            }

                            $("#action").val("update");
                            $("#modalTitle").text("Edit Client");
                            new bootstrap.Modal(document.getElementById("clientModal")).show();
                        } else {
                            Swal.fire("Error", response.message, "error");
                        }
                    },
                    error: function() {
                        Swal.fire("Error", "Error fetching client data", "error");
                    }
                });
            });

            // Form validation helper
            function validateForm() {
                const name = $("#client_name").val().trim();
                const address = $("#address").val().trim();
                const state = $("#client_state_name").val();
                
                if (!name) {
                    Swal.fire("Validation Error", "Please enter the Client Name.", "warning");
                    return false;
                }
                if (!address) {
                    Swal.fire("Validation Error", "Please enter the Billing Address.", "warning");
                    return false;
                }
                if (!state) {
                    Swal.fire("Validation Error", "Please select a State / Union Territory.", "warning");
                    return false;
                }

                // GSTIN Regex (15 alphanumeric characters)
                const gstin = $("#client_gstin").val().trim();
                if (gstin !== "") {
                    const gstinRegex = /^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/i;
                    if (!gstinRegex.test(gstin)) {
                        Swal.fire("Validation Error", "Please enter a valid 15-character GSTIN.", "warning");
                        return false;
                    }
                }

                // PAN Regex (10 alphanumeric characters)
                const pan = $("#client_pan_no").val().trim();
                if (pan !== "") {
                    const panRegex = /^[A-Z]{5}[0-9]{4}[A-Z]{1}$/i;
                    if (!panRegex.test(pan)) {
                        Swal.fire("Validation Error", "Please enter a valid 10-character PAN number.", "warning");
                        return false;
                    }
                }

                // Email Regex
                const email = $("#client_email").val().trim();
                if (email !== "") {
                    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                    if (!emailRegex.test(email)) {
                        Swal.fire("Validation Error", "Please enter a valid Email ID.", "warning");
                        return false;
                    }
                }

                return true;
            }

            // Handle client form submission
            $("#clientForm").on("submit", function(e) {
                e.preventDefault();

                if (!validateForm()) {
                    return;
                }

                const isUpdate = $("#action").val() === "update";
                const formData = $(this).serialize();

                Swal.fire({
                    title: isUpdate ? "Update this client?" : "Add this client?",
                    text: isUpdate ? "Changes will be saved to this client's record." : "This will create a new client record.",
                    icon: "question",
                    showCancelButton: true,
                    reverseButtons: true,
                    confirmButtonText: isUpdate ? "Yes, update" : "Yes, add",
                    confirmButtonColor: "#357ddc",
                    cancelButtonText: "Cancel"
                }).then((result) => {
                    if (!result.isConfirmed) return;

                    $.ajax({
                        url: "",
                        type: "POST",
                        data: formData,
                        dataType: "json",
                        success: function(response) {
                            if (response.status === "success") {
                                Swal.fire({
                                    title: "Success",
                                    text: response.message,
                                    icon: "success",
                                    timer: 1500,
                                    showConfirmButton: false
                                }).then(() => {
                                    window.location.reload();
                                });
                            } else {
                                Swal.fire("Error", response.message, "error");
                            }
                        },
                        error: function() {
                            Swal.fire("Error", "Error processing request", "error");
                        }
                    });
                });
            });

            // Handle delete confirmation and action
            $(document).on("click", ".deleteBtn", function() {
                const client_id = $(this).data("id");
                const name = $(this).data("name") || "this client";

                Swal.fire({
                    title: "Delete client?",
                    text: `"${name}" will be permanently deleted. This cannot be undone.`,
                    icon: "warning",
                    showCancelButton: true,
                    reverseButtons: true,
                    confirmButtonText: "Yes, delete",
                    confirmButtonColor: "#dc3545",
                    cancelButtonText: "Cancel"
                }).then((result) => {
                    if (!result.isConfirmed) return;

                    $.ajax({
                        url: "",
                        type: "POST",
                        data: {
                            action: "delete",
                            client_id: client_id
                        },
                        dataType: "json",
                        success: function(response) {
                            if (response.status === "success") {
                                Swal.fire({
                                    title: "Deleted",
                                    text: response.message,
                                    icon: "success",
                                    timer: 1500,
                                    showConfirmButton: false
                                }).then(() => {
                                    window.location.reload();
                                });
                            } else {
                                Swal.fire("Cannot delete", response.message, "error");
                            }
                        },
                        error: function() {
                            Swal.fire("Error", "Error processing deletion", "error");
                        }
                    });
                });
            });

        });
    </script>
</body>

</html>