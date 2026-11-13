<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

// Handle AJAX requests
if (isset($_POST['action'])) {
    header('Content-Type: application/json');

    // Insert or Update
    if ($_POST['action'] == 'submit') {
        $client_id = isset($_POST['client_id']) ? (int)$_POST['client_id'] : 0;
        $name = htmlspecialchars(trim($_POST['name']));
        $contact_no = htmlspecialchars(trim($_POST['contact_no']));
        $contact_person = htmlspecialchars(trim($_POST['contact_person']));
        $address = htmlspecialchars(trim($_POST['address']));
        $state = htmlspecialchars(trim($_POST['state']));
        $state_code = htmlspecialchars(trim($_POST['state_code']));
        $gstin = htmlspecialchars(trim($_POST['gstin']));
        $pan_no = htmlspecialchars(strtoupper(trim($_POST['pan_no'])));
        $email_id = htmlspecialchars(strtolower(trim($_POST['email_id'])));
        $is_active = isset($_POST['is_active']) ? 1 : 0;

        if ($state_code === '') {
            echo json_encode(['status' => 'error', 'message' => 'State Code is required.']);
            exit();
        }

        // Duplicate GSTIN check (skip if GSTIN left blank; exclude current record on update)
        if ($gstin !== '') {
            $dupSql = "SELECT client_id, name FROM client_master WHERE gstin = ? AND client_id != ?";
            $dupStmt = $conn->prepare($dupSql);
            $dupStmt->bind_param("si", $gstin, $client_id);
            $dupStmt->execute();
            $dupResult = $dupStmt->get_result();
            if ($dupRow = $dupResult->fetch_assoc()) {
                echo json_encode([
                    'status' => 'error',
                    'message' => 'This GSTIN is already registered with another client: ' . htmlspecialchars_decode($dupRow['name'])
                ]);
                exit();
            }
        }

        if ($client_id > 0) {
            $sql = "UPDATE client_master SET name=?, address=?, state=?, state_code=?, gstin=?, pan_no=?, contact_no=?, contact_person=?, email_id=?, is_active=? WHERE client_id=?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("sssssssssii", $name, $address, $state, $state_code, $gstin, $pan_no, $contact_no, $contact_person, $email_id, $is_active, $client_id);
        } else {
            $sql = "INSERT INTO client_master (name, address, state, state_code, gstin, pan_no, contact_no, contact_person, email_id, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("sssssssssi", $name, $address, $state, $state_code, $gstin, $pan_no, $contact_no, $contact_person, $email_id, $is_active);
        }

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => $client_id > 0 ? 'Client updated successfully' : 'Client added successfully']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $stmt->error]);
        }
        exit();
    }

    // Fetch client data
    if ($_POST['action'] == 'fetch') {
        $client_id = (int)$_POST['client_id'];
        $sql = "SELECT * FROM client_master WHERE client_id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $client_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            $row = array_map(fn($v) => is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES | ENT_HTML5) : $v, $row);
            echo json_encode(['status' => 'success', 'data' => $row]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Client not found']);
        }
        exit();
    }

    // Check whether a client is referenced elsewhere (used before showing the delete confirmation)
    if ($_POST['action'] == 'check_delete') {
        $client_id = (int)$_POST['client_id'];

        // proforma_invoice is intentionally excluded - it belongs to the separate quotation module
        // (quotation_client_master), not this client_master
        $dependent_tables = [
            'site_master'  => 'sites',
            'work_orders'  => 'work orders',
            'challans'     => 'challans',
            'bill_entries' => 'bill entries',
        ];

        $linked = false;
        foreach ($dependent_tables as $table => $label) {
            $checkSql = "SELECT COUNT(*) AS cnt FROM {$table} WHERE client_id = ?";
            $checkStmt = $conn->prepare($checkSql);
            $checkStmt->bind_param("i", $client_id);
            $checkStmt->execute();
            $checkRow = $checkStmt->get_result()->fetch_assoc();
            if ($checkRow['cnt'] > 0) {
                $linked = true;
                break;
            }
        }

        echo json_encode(['status' => 'success', 'linked' => $linked]);
        exit();
    }

    // Delete client
    if ($_POST['action'] == 'delete') {
        $client_id = (int)$_POST['client_id'];

        // Referential integrity check - block delete if client is used elsewhere
        // proforma_invoice is intentionally excluded - it belongs to the separate quotation module
        // (quotation_client_master), not this client_master
        $dependent_tables = [
            'site_master'  => 'sites',
            'work_orders'  => 'work orders',
            'challans'     => 'challans',
            'bill_entries' => 'bill entries',
        ];

        foreach ($dependent_tables as $table => $label) {
            $checkSql = "SELECT COUNT(*) AS cnt FROM {$table} WHERE client_id = ?";
            $checkStmt = $conn->prepare($checkSql);
            $checkStmt->bind_param("i", $client_id);
            $checkStmt->execute();
            $checkRow = $checkStmt->get_result()->fetch_assoc();
            if ($checkRow['cnt'] > 0) {
                echo json_encode([
                    'status' => 'error',
                    'message' => "This client cannot be deleted because it is linked to existing {$label}. Remove or reassign those records first."
                ]);
                exit();
            }
        }

        $sql = "DELETE FROM client_master WHERE client_id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $client_id);

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'Client deleted successfully']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error deleting client: ' . $stmt->error]);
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
    <title>Client Master</title>
    <?php include "./plugins/header_links.php"; ?>
    <script src="./includes/common.js"></script>
    <style>
        .actions button {
            margin: 2px;
        }

        /* Allow the actions dropdown to escape the table-responsive scroll container */
        .table-responsive {
            overflow: visible;
        }
        @media (max-width: 767.98px) {
            .table-responsive {
                overflow-x: auto;
            }
        }

        /* Custom outlined pill status badges */
        .badge-pill-custom {
            display: inline-block;
            padding: 4px 14px;
            border-radius: 50px;
            font-size: 12px;
            font-weight: 600;
            line-height: 1.4;
            border: 1px solid transparent;
            white-space: nowrap;
        }
        .badge-pill-active {
            color: #16a34a;
            border-color: #86efac;
            background-color: #f0fdf4;
        }
        .badge-pill-inactive {
            color: #dc2626;
            border-color: #fca5a5;
            background-color: #fef2f2;
        }

        /* Actions dropdown polish */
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

        /* Modal header title */
        #clientModal .modal-title {
            font-weight: 700;
        }
        /* Search box with leading icon */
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

        /* Contact column: name/number on top, email in gray below */
        .contact-email-text {
            color: #6c757d !important;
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
                        <button class="btn btn-success" style="white-space: nowrap;" data-bs-toggle="modal" data-bs-target="#clientModal"><i class="fa-solid fa-plus"></i> Add Client</button>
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
                                    <!-- Inline styles applied directly to each TH element to bypass Bootstrap overrides -->
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-center text-uppercase">#</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Client Name</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Client Billing Address</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">State</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">GSTIN</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">PAN</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Contact</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Email</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-center text-uppercase">Status</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-center text-uppercase"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $i = 0;
                                $result = $conn->query("SELECT `client_id`, `name`, `address`, `state`, `state_code`, `gstin`, `pan_no`, `contact_no`, `contact_person`, `email_id`, `is_active`, `created_at`, `updated_at` FROM `client_master` ORDER BY name");
                                while ($row = $result->fetch_assoc()): ?>
                                    <tr>
                                        <td class="text-center"><?= ++$i ?></td>
                                        <td class="text-left" style="font-weight: 600 !important;"><?= htmlspecialchars_decode($row['name']) ?></td>
                                        <td class="text-left"><?= htmlspecialchars_decode($row['address']) ?></td>
                                        <td class="text-left" style="white-space: nowrap;"><?= htmlspecialchars_decode($row['state']) ?> - <?= htmlspecialchars_decode($row['state_code']) ?></td>
                                        <td class="text-left"><?= htmlspecialchars_decode($row['gstin']) ?></td>
                                        <td class="text-left"><?= htmlspecialchars_decode($row['pan_no']) ?></td>
                                        <td class="text-left">
                                            <div><?= htmlspecialchars_decode($row['contact_person']) ?></div>
                                            <div><?= htmlspecialchars_decode($row['contact_no']) ?></div>
                                        </td>
                                        <td class="text-left contact-email-text"><?= htmlspecialchars_decode($row['email_id']) ?></td>
                                        <td class="text-center">
                                            <?php if ((int)$row['is_active'] === 1): ?>
                                                <span class="badge-pill-custom badge-pill-active">Active</span>
                                            <?php else: ?>
                                                <span class="badge-pill-custom badge-pill-inactive">Inactive</span>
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
                                                        <a class="dropdown-item deleteBtn" href="javascript:void(0);" data-id="<?= $row['client_id'] ?>" data-name="<?= htmlspecialchars($row['name']) ?>">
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
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <form id="clientForm">
                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title" id="modalTitle">Client Form</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body row g-3">
                        <input type="hidden" name="client_id" id="client_id">
                        <input type="hidden" name="action" id="action" value="submit">

                        <!-- Name -->
                        <div class="col-md-6">
                            <label style="font-weight:bold">Name <small class="text-danger">*</small></label>
                            <input type="text" name="name" id="name" class="form-control" maxlength="255" oninput="convert_data_to_upper(this);" required>
                        </div>

                        <!-- Billing Address -->
                        <div class="col-md-6">
                            <label style="font-weight:bold">Billing Address <small class="text-danger">*</small></label>
                            <textarea name="address" id="address" class="form-control" required></textarea>
                        </div>

                        <!-- State / Union Territory -->
                        <div class="col-md-6">
                            <label for="state" style="font-weight:bold">State / Union Territory <small class="text-danger">*</small></label>
                            <select name="state" id="state" class="form-select" style="width: 100%;" required>
                                <option value="">-- Select State / Union Territory --</option>

                                <!-- States -->
                                <option value="Andhra Pradesh">Andhra Pradesh</option>
                                <option value="Arunachal Pradesh">Arunachal Pradesh</option>
                                <option value="Assam">Assam</option>
                                <option value="Bihar">Bihar</option>
                                <option value="Chhattisgarh">Chhattisgarh</option>
                                <option value="Goa">Goa</option>
                                <option value="Gujarat">Gujarat</option>
                                <option value="Haryana">Haryana</option>
                                <option value="Himachal Pradesh">Himachal Pradesh</option>
                                <option value="Jharkhand">Jharkhand</option>
                                <option value="Karnataka">Karnataka</option>
                                <option value="Kerala">Kerala</option>
                                <option value="Madhya Pradesh">Madhya Pradesh</option>
                                <option value="Maharashtra">Maharashtra</option>
                                <option value="Manipur">Manipur</option>
                                <option value="Meghalaya">Meghalaya</option>
                                <option value="Mizoram">Mizoram</option>
                                <option value="Nagaland">Nagaland</option>
                                <option value="Odisha">Odisha</option>
                                <option value="Punjab">Punjab</option>
                                <option value="Rajasthan">Rajasthan</option>
                                <option value="Sikkim">Sikkim</option>
                                <option value="Tamil Nadu">Tamil Nadu</option>
                                <option value="Telangana">Telangana</option>
                                <option value="Tripura">Tripura</option>
                                <option value="Uttar Pradesh">Uttar Pradesh</option>
                                <option value="Uttarakhand">Uttarakhand</option>
                                <option value="West Bengal">West Bengal</option>

                                <!-- Union Territories -->
                                <option value="Andaman and Nicobar Islands">Andaman and Nicobar Islands</option>
                                <option value="Chandigarh">Chandigarh</option>
                                <option value="Dadra and Nagar Haveli and Daman and Diu">Dadra and Nagar Haveli and Daman and Diu</option>
                                <option value="Delhi">Delhi (NCT)</option>
                                <option value="Jammu and Kashmir">Jammu and Kashmir</option>
                                <option value="Ladakh">Ladakh</option>
                                <option value="Lakshadweep">Lakshadweep</option>
                                <option value="Puducherry">Puducherry</option>
                            </select>
                        </div>

                        <!-- State Code -->
                        <div class="col-md-6">
                            <label for="state_code" style="font-weight:bold">State Code <small class="text-danger">*</small></label>
                            <input type="text" name="state_code" id="state_code" class="form-control" maxlength="2" oninput="check_numeric(this);" required>
                        </div>

                        <!-- GSTIN -->
                        <div class="col-md-6">
                            <label style="font-weight:bold">GSTIN</label>
                            <input type="text" name="gstin" id="gstin" class="form-control" maxlength="30" oninput="convert_data_to_upper(this); autoFillPanFromGstin();">
                        </div>

                        <!-- PAN No -->
                        <div class="col-md-6">
                            <label style="font-weight:bold">PAN No</label>
                            <input type="text" name="pan_no" id="pan_no" class="form-control text-uppercase" style="text-transform:uppercase" maxlength="10" oninput="var s=this.selectionStart, e=this.selectionEnd; this.value = this.value.toUpperCase(); this.setSelectionRange(s, e)">
                        </div>

                        <!-- Contact Person -->
                        <div class="col-md-6">
                            <label style="font-weight:bold">Contact Person</label>
                            <input type="text" name="contact_person" id="contact_person" class="form-control" maxlength="100">
                        </div>

                        <!-- Contact No -->
                        <div class="col-md-6">
                            <label style="font-weight:bold">Contact No</label>
                            <input type="text" name="contact_no" id="contact_no" class="form-control" maxlength="15">
                        </div>

                        <!-- Email Address -->
                        <div class="col-md-6">
                            <label style="font-weight:bold">Email Address</label>
                            <input type="email" name="email_id" id="email_id" class="form-control" maxlength="100" oninput="var s=this.selectionStart, e=this.selectionEnd; this.value = this.value.toLowerCase(); this.setSelectionRange(s, e)">
                            <div class="mt-2 d-flex gap-2">
                                <button type="button" id="gmailBtn" class="btn btn-sm btn-outline-danger">
                                    <i class="fa-brands fa-google"></i> Gmail
                                </button>
                                <button type="button" id="outlookBtn" class="btn btn-sm btn-outline-primary">
                                    <i class="fa-brands fa-microsoft"></i> Outlook
                                </button>
                            </div>
                        </div>

                        <!-- Status -->
                        <div class="col-md-6">
                            <label style="font-weight:bold">Status</label>
                            <div class="form-check form-switch mt-2">
                                <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" checked>
                                <label class="form-check-label" for="is_active" id="is_active_label">Active</label>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-success">Save</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <?php include "./plugins/footer_links.php"; ?>
    <script>
        // Auto-fill PAN from GSTIN characters 3–12 (index 2 to 11, 10 chars)
        function autoFillPanFromGstin() {
            const gstin = $("#gstin").val().toUpperCase();
            if (gstin.length >= 12) {
                $("#pan_no").val(gstin.substring(2, 12));
            } else if (gstin.length === 0) {
                $("#pan_no").val("");
            }
        }

        $(function() {

            // Quick-fill email domain (keeps whatever username was already typed)
            function setEmailDomain(domain) {
                const current = $("#email_id").val().trim();
                const username = current.split('@')[0];
                if (username === '') return;
                $("#email_id").val(username + '@' + domain);
            }
            $("#gmailBtn").on("click", function() {
                setEmailDomain("gmail.com");
            });
            $("#outlookBtn").on("click", function() {
                setEmailDomain("outlook.com");
            });

            // Status toggle label
            $("#is_active").on("change", function() {
                $("#is_active_label").text(this.checked ? "Active" : "Inactive");
            });

            // Search filter
            $("#searchInput").on("keyup", function() {
                const search = this.value.toLowerCase();
                $("#clientTable tbody tr").each(function() {
                    $(this).toggle($(this).text().toLowerCase().includes(search));
                });
            });

            // Reset modal for new client
            $("[data-bs-target='#clientModal']").on("click", function() {
                $("#clientForm")[0].reset();
                $("#client_id").val("");
                $("#action").val("submit");
                $("#modalTitle").text("Add Client");
                $("#is_active").prop("checked", true);
                $("#is_active_label").text("Active");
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
                            $("#name").val(data.name || "");
                            $("#address").val(data.address || "");
                            $("#state").val(data.state || "");
                            $("#state_code").val(data.state_code || "");
                            $("#gstin").val(data.gstin || "");
                            $("#pan_no").val(data.pan_no || "");
                            $("#contact_person").val(data.contact_person || "");
                            $("#contact_no").val(data.contact_no || "");
                            $("#email_id").val(data.email_id || "");

                            const isActive = parseInt(data.is_active, 10) === 1;
                            $("#is_active").prop("checked", isActive);
                            $("#is_active_label").text(isActive ? "Active" : "Inactive");

                            $("#action").val("submit");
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

            // Handle client form submission (Save = insert, Update = edit)
            $("#clientForm").on("submit", function(e) {
                e.preventDefault();

                const isUpdate = $("#client_id").val() !== "";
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

            // Handle delete: first check if the client is linked to any dependent record,
            // then show either a "cannot delete" alert or a delete confirmation.
            $(document).on("click", ".deleteBtn", function() {
                const client_id = $(this).data("id");
                const name = $(this).data("name");

                $.ajax({
                    url: "",
                    type: "POST",
                    data: {
                        action: "check_delete",
                        client_id: client_id
                    },
                    dataType: "json",
                    success: function(response) {
                        if (response.status !== "success") {
                            Swal.fire("Error", "Error checking client references", "error");
                            return;
                        }

                        if (response.linked) {
                            Swal.fire({
                                title: "Cannot delete",
                                text: `"${name}" is linked to existing records (sites, work orders, challans, or bill entries) and cannot be deleted. Remove or reassign those records first.`,
                                icon: "error",
                                confirmButtonText: "OK"
                            });
                            return;
                        }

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
                    },
                    error: function() {
                        Swal.fire("Error", "Error checking client references", "error");
                    }
                });
            });

        });
    </script>
</body>

</html>