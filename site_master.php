<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

// Handle AJAX requests
if (isset($_POST['action'])) {
    header('Content-Type: application/json');

    // Insert or Update
    if ($_POST['action'] == 'submit') {
        $site_id = isset($_POST['site_id']) ? (int)$_POST['site_id'] : 0;
        $site_name = htmlspecialchars(trim($_POST['site_name']));
        $site_address = htmlspecialchars(trim($_POST['site_address']));
        $site_contact = htmlspecialchars(trim($_POST['site_contact']));
        $contact_person = htmlspecialchars(trim($_POST['contact_person']));
        $email = htmlspecialchars(strtolower(trim($_POST['email'])));
        $state = htmlspecialchars(trim($_POST['state']));
        $state_code = htmlspecialchars(trim($_POST['state_code']));
        $client_id = (int)$_POST['client_id'];
        $is_active = isset($_POST['is_active']) ? 1 : 0;

        // Block edits on sites whose current client is inactive (server-side enforcement,
        // in addition to the disabled Edit action in the UI)
        if ($site_id > 0) {
            $ownerCheckSql = "SELECT c.is_active AS client_is_active
                               FROM site_master s
                               LEFT JOIN client_master c ON s.client_id = c.client_id
                               WHERE s.site_id = ?";
            $ownerCheckStmt = $conn->prepare($ownerCheckSql);
            $ownerCheckStmt->bind_param("i", $site_id);
            $ownerCheckStmt->execute();
            $ownerRow = $ownerCheckStmt->get_result()->fetch_assoc();
            if ($ownerRow && (int)$ownerRow['client_is_active'] !== 1) {
                echo json_encode(['status' => 'error', 'message' => 'This site cannot be edited because its client is inactive. Reactivate the client first.']);
                exit();
            }
        }

        // Duplicate check: same site name already registered under this client
        if ($site_name !== '' && $client_id > 0) {
            $dupSql = "SELECT site_id FROM site_master WHERE site_name = ? AND client_id = ? AND site_id != ?";
            $dupStmt = $conn->prepare($dupSql);
            $dupStmt->bind_param("sii", $site_name, $client_id, $site_id);
            $dupStmt->execute();
            $dupResult = $dupStmt->get_result();
            if ($dupResult->num_rows > 0) {
                echo json_encode(['status' => 'error', 'message' => 'This client already has a site with the same name']);
                exit();
            }
        }

        if ($site_id > 0) {
            $sql = "UPDATE site_master SET site_name=?, site_address=?, site_contact=?, contact_person=?, email=?, state=?, state_code=?, client_id=?, is_active=? WHERE site_id=?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("sssssssiii", $site_name, $site_address, $site_contact, $contact_person, $email, $state, $state_code, $client_id, $is_active, $site_id);
        } else {
            $sql = "INSERT INTO site_master (site_name, site_address, site_contact, contact_person, email, state, state_code, client_id, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("sssssssii", $site_name, $site_address, $site_contact, $contact_person, $email, $state, $state_code, $client_id, $is_active);
        }

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => $site_id > 0 ? 'Site updated successfully' : 'Site added successfully']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $stmt->error]);
        }
        exit();
    }

    // Fetch site data
    if ($_POST['action'] == 'fetch') {
        $site_id = (int)$_POST['site_id'];
        $sql = "SELECT s.*, c.is_active AS client_is_active
                FROM site_master s
                LEFT JOIN client_master c ON s.client_id = c.client_id
                WHERE s.site_id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $site_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            if ((int)$row['client_is_active'] !== 1) {
                echo json_encode(['status' => 'error', 'message' => 'This site cannot be edited because its client is inactive. Reactivate the client first.']);
                exit();
            }
            $row = array_map(fn($v) => is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES | ENT_HTML5) : $v, $row);
            echo json_encode(['status' => 'success', 'data' => $row]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Site not found']);
        }
        exit();
    }

    // Check whether a site is referenced elsewhere (used before showing the delete confirmation)
    if ($_POST['action'] == 'check_delete') {
        $site_id = (int)$_POST['site_id'];

        // proforma_invoice.site_id is intentionally excluded - it belongs to the separate
        // quotation module, not this site_master
        $dependent_tables = [
            'work_orders'  => 'work orders',
            'challans'     => 'challans',
            'bill_entries' => 'bill entries',
        ];

        $linked = false;
        foreach ($dependent_tables as $table => $label) {
            $checkSql = "SELECT COUNT(*) AS cnt FROM {$table} WHERE site_id = ?";
            $checkStmt = $conn->prepare($checkSql);
            $checkStmt->bind_param("i", $site_id);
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

    // Delete site
    if ($_POST['action'] == 'delete') {
        $site_id = (int)$_POST['site_id'];

        // Referential integrity check - block delete if site is used elsewhere
        // proforma_invoice.site_id is intentionally excluded - it belongs to the separate
        // quotation module, not this site_master
        $dependent_tables = [
            'work_orders'  => 'work orders',
            'challans'     => 'challans',
            'bill_entries' => 'bill entries',
        ];

        foreach ($dependent_tables as $table => $label) {
            $checkSql = "SELECT COUNT(*) AS cnt FROM {$table} WHERE site_id = ?";
            $checkStmt = $conn->prepare($checkSql);
            $checkStmt->bind_param("i", $site_id);
            $checkStmt->execute();
            $checkRow = $checkStmt->get_result()->fetch_assoc();
            if ($checkRow['cnt'] > 0) {
                echo json_encode([
                    'status' => 'error',
                    'message' => "This site cannot be deleted because it is linked to existing {$label}. Remove or reassign those records first."
                ]);
                exit();
            }
        }

        $sql = "DELETE FROM site_master WHERE site_id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $site_id);

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'Site deleted successfully']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error deleting site: ' . $stmt->error]);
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
    <title>Site Master</title>
    <?php include "./plugins/header_links.php"; ?>
    <script src="./includes/common.js"></script>
    <style>
        .actions button {
            margin: 2px;
        }

        /* Force consistent vertical centering across all cells, regardless of content type
           (plain text vs. badge pill vs. dropdown button) */
        #siteTable th,
        #siteTable td {
            vertical-align: middle;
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
        .badge-pill-warning {
            color: #b45309;
            border-color: #fcd34d;
            background-color: #fffbeb;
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
        .actions .dropdown-item.disabled {
            color: #adb5bd;
            pointer-events: none;
        }

        /* Modal header title */
        #siteModal .modal-title {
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

        /* Site Contact column: name/number stacked, email in gray below */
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
                            <input type="text" id="searchInput" class="form-control" placeholder="Search site...">
                        </div>
                        <button class="btn btn-success" style="white-space: nowrap;" data-bs-toggle="modal" data-bs-target="#siteModal"><i class="fa-solid fa-plus"></i> Add Site</button>
                    </div>
                </div>
            </div>

            <div class="app-content">
                <div class="container-fluid">
                    <div id="alertBox"></div>
                    <div class="table-responsive">
                        <table class="table table-bordered" id="siteTable">
                            <thead>
                                <tr>
                                    <!-- Inline styles applied directly to each TH element to bypass Bootstrap overrides -->
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-center text-uppercase">#</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Site Name</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Site Address</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">State</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Site Contact</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Email</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Client Name</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-center text-uppercase">Status</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-center text-uppercase" width="5%"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $i = 0;
                                $result = $conn->query("SELECT s.`site_id`, s.`site_name`, s.`site_address`, s.`site_contact`, s.`contact_person`, s.`email`, s.`state`, s.`state_code`, s.`client_id`, s.`is_active`, s.`created_at`, s.`updated_at`, c.name AS client_name, c.pan_no AS client_pan, c.is_active AS client_is_active FROM `site_master` s LEFT JOIN client_master c ON s.client_id = c.client_id ORDER BY s.site_name ASC");
                                while ($row = $result->fetch_assoc()):
                                    $clientInactive = ((int)$row['client_is_active'] !== 1);
                                ?>
                                    <tr>
                                        <td class="text-center"><?= ++$i ?></td>
                                        <td style="font-weight: 600 !important;"><?= htmlspecialchars_decode($row['site_name']) ?></td>
                                        <td><?= htmlspecialchars_decode($row['site_address']) ?></td>
                                        <td style="white-space: nowrap;"><?= htmlspecialchars_decode($row['state']) ?> - <?= htmlspecialchars_decode($row['state_code']) ?></td>
                                        <td>
                                            <div><?= htmlspecialchars_decode($row['contact_person']) ?></div>
                                            <div><?= htmlspecialchars_decode($row['site_contact']) ?></div>
                                        </td>
                                        <td class="contact-email-text"><?= htmlspecialchars_decode($row['email']) ?></td>
                                        <td>
                                            <?= htmlspecialchars_decode($row['client_name']) ?>
                                            <?php if ($clientInactive): ?>
                                                <br><span class="badge-pill-custom badge-pill-warning">Client Inactive</span>
                                            <?php endif; ?>
                                        </td>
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
                                                        <?php if ($clientInactive): ?>
                                                            <a class="dropdown-item disabled" href="javascript:void(0);" title="This site's client is inactive. Reactivate the client to edit this site.">
                                                                <i class="fa-solid fa-pen text-muted me-2"></i>Edit
                                                            </a>
                                                        <?php else: ?>
                                                            <a class="dropdown-item editBtn" href="javascript:void(0);" data-id="<?= $row['site_id'] ?>">
                                                                <i class="fa-solid fa-pen text-warning me-2"></i>Edit
                                                            </a>
                                                        <?php endif; ?>
                                                    </li>
                                                    <li>
                                                        <a class="dropdown-item deleteBtn" href="javascript:void(0);" data-id="<?= $row['site_id'] ?>" data-name="<?= htmlspecialchars($row['site_name']) ?>">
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

    <!-- Site Modal -->
    <div class="modal fade" id="siteModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <form id="siteForm">
                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title" id="modalTitle">Site Form</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body row g-3">
                        <input type="hidden" name="site_id" id="site_id">
                        <input type="hidden" name="action" id="action" value="submit">
                        <div class="col-md-6">
                            <label style="font-weight:bold">Site Name <small class="text-danger">*</small></label>
                            <input type="text" name="site_name" id="site_name" class="form-control" maxlength="255" oninput="convert_data_to_upper(this);" required>
                        </div>
                        <div class="col-md-6">
                            <label style="font-weight:bold">Client (PAN)<small class="text-danger">*</small></label>
                            <select name="client_id" id="client_id" class="form-select" style="width: 100%;" required>
                                <option value="">Select Client</option>
                                <?php
                                // Only active clients can be selected/assigned to a site
                                $client_result = $conn->query("SELECT client_id, name, pan_no FROM client_master WHERE is_active = 1 ORDER BY name");
                                while ($client = $client_result->fetch_assoc()):
                                if ($client['pan_no'] != '') {
                                    $client['pan_no'] = "(PAN : " . htmlspecialchars($client['pan_no']) . ")";
                                }
                                ?>
                                    <option value="<?= $client['client_id'] ?>"><?= htmlspecialchars($client['name'] . ' ' . $client['pan_no'] . '') ?></option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="col-md-12">
                            <label style="font-weight:bold">Site Address <small class="text-danger">*</small></label>
                            <textarea name="site_address" id="site_address" class="form-control" required></textarea>
                        </div>
                        <div class="col-md-4">
                            <label for="state" style="font-weight:bold">State / Union Territory  <small class="text-danger">*</small></label>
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
                        <div class="col-md-4">
                            <label style="font-weight:bold">State Code</label>
                            <input type="text" name="state_code" id="state_code" class="form-control" maxlength="2" oninput="check_numeric(this);">
                        </div>
                        <div class="col-md-4">
                            <!-- spacer to keep the state / state code row aligned to 12 columns -->
                        </div>

                        <!-- Contact Person -->
                        <div class="col-md-4">
                            <label style="font-weight:bold">Contact Person</label>
                            <input type="text" name="contact_person" id="contact_person" class="form-control" maxlength="100">
                        </div>

                        <!-- Contact No -->
                        <div class="col-md-4">
                            <label style="font-weight:bold">Contact No</label>
                            <input type="text" name="site_contact" id="site_contact" class="form-control" maxlength="20">
                        </div>

                        <!-- Email -->
                        <div class="col-md-4">
                            <label style="font-weight:bold">Email</label>
                            <input type="email" name="email" id="email" class="form-control" maxlength="100" oninput="let s=this.selectionStart, e=this.selectionEnd; this.value = this.value.toLowerCase(); this.setSelectionRange(s, e)">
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
                        <div class="col-md-4">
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
        $(function() {

            // Quick-fill email domain (keeps whatever username was already typed)
            function setEmailDomain(domain) {
                const current = $("#email").val().trim();
                const username = current.split('@')[0];
                if (username === '') return;
                $("#email").val(username + '@' + domain);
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
                $("#siteTable tbody tr").each(function() {
                    $(this).toggle($(this).text().toLowerCase().includes(search));
                });
            });

            // Reset modal for new site
            $("[data-bs-target='#siteModal']").on("click", function() {
                $("#siteForm")[0].reset();
                $("#site_id").val("");
                $("#action").val("submit");
                $("#modalTitle").text("Add Site");
                $("#is_active").prop("checked", true);
                $("#is_active_label").text("Active");
            });

            // Fetch site data for edit
            $(document).on("click", ".editBtn", function() {
                const site_id = $(this).data("id");
                $.ajax({
                    url: "",
                    type: "POST",
                    data: {
                        action: "fetch",
                        site_id: site_id
                    },
                    dataType: "json",
                    success: function(response) {
                        if (response.status === "success") {
                            const data = response.data;
                            $("#site_id").val(data.site_id || "");
                            $("#site_name").val(data.site_name || "");
                            $("#site_address").val(data.site_address || "");
                            $("#state").val(data.state || "");
                            $("#state_code").val(data.state_code || "");
                            $("#client_id").val(data.client_id || "");
                            $("#contact_person").val(data.contact_person || "");
                            $("#site_contact").val(data.site_contact || "");
                            $("#email").val(data.email || "");

                            const isActive = parseInt(data.is_active, 10) === 1;
                            $("#is_active").prop("checked", isActive);
                            $("#is_active_label").text(isActive ? "Active" : "Inactive");

                            $("#action").val("submit");
                            $("#modalTitle").text("Edit Site");
                            new bootstrap.Modal(document.getElementById("siteModal")).show();
                        } else {
                            Swal.fire("Error", response.message, "error");
                        }
                    },
                    error: function() {
                        Swal.fire("Error", "Error fetching site data", "error");
                    }
                });
            });

            // Handle site form submission (Save = insert, Update = edit)
            $("#siteForm").on("submit", function(e) {
                e.preventDefault();

                const isUpdate = $("#site_id").val() !== "";
                const formData = $(this).serialize();

                Swal.fire({
                    title: isUpdate ? "Update this site?" : "Add this site?",
                    text: isUpdate ? "Changes will be saved to this site's record." : "This will create a new site record.",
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

            // Handle delete: first check if the site is linked elsewhere,
            // then show either a "cannot delete" alert or a delete confirmation.
            $(document).on("click", ".deleteBtn", function() {
                const site_id = $(this).data("id");
                const name = $(this).data("name");

                $.ajax({
                    url: "",
                    type: "POST",
                    data: {
                        action: "check_delete",
                        site_id: site_id
                    },
                    dataType: "json",
                    success: function(response) {
                        if (response.status !== "success") {
                            Swal.fire("Error", "Error checking site references", "error");
                            return;
                        }

                        if (response.linked) {
                            Swal.fire({
                                title: "Cannot delete",
                                text: `"${name}" is linked to existing records (work orders, challans, or bill entries) and cannot be deleted. Remove or reassign those records first.`,
                                icon: "error",
                                confirmButtonText: "OK"
                            });
                            return;
                        }

                        Swal.fire({
                            title: "Delete site?",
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
                                    site_id: site_id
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
                        Swal.fire("Error", "Error checking site references", "error");
                    }
                });
            });
        });
    </script>
</body>

</html>