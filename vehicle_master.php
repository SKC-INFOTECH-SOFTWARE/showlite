<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

// Handle AJAX requests
if (isset($_POST['action'])) {
    header('Content-Type: application/json');

    // Insert or Update
    if ($_POST['action'] == 'submit') {
        $vehicle_id = isset($_POST['vehicle_id']) ? (int)$_POST['vehicle_id'] : 0;
        $model_name = htmlspecialchars(trim($_POST['model_name']));
        $registration_no = htmlspecialchars(trim($_POST['registration_no']));
        $vehicle_type_id_raw = isset($_POST['vehicle_type_id']) ? trim($_POST['vehicle_type_id']) : '';
        $is_active = isset($_POST['is_active']) ? 1 : 0;

        // Block edits on vehicles whose current vehicle type is inactive (server-side enforcement,
        // in addition to the disabled Edit action in the UI)
        if ($vehicle_id > 0) {
            $ownerCheckSql = "SELECT vt.is_active AS type_is_active
                               FROM vehicle_master v
                               LEFT JOIN vehicle_type_master vt ON v.vehicle_type_id = vt.vehicle_type_id
                               WHERE v.vehicle_id = ?";
            $ownerCheckStmt = $conn->prepare($ownerCheckSql);
            $ownerCheckStmt->bind_param("i", $vehicle_id);
            $ownerCheckStmt->execute();
            $ownerRow = $ownerCheckStmt->get_result()->fetch_assoc();
            if ($ownerRow && (int)$ownerRow['type_is_active'] !== 1) {
                echo json_encode(['status' => 'error', 'message' => 'This vehicle cannot be edited because its vehicle type is inactive. Reactivate the vehicle type first.']);
                exit();
            }
        }

        // Handle "Add New Vehicle Type" option
        if ($vehicle_type_id_raw === 'other') {
            $new_type_name = htmlspecialchars(trim($_POST['new_vehicle_type_name'] ?? ''));

            if ($new_type_name === '') {
                echo json_encode(['status' => 'error', 'message' => 'Please enter the new vehicle type name']);
                exit();
            }

            // Reuse existing type if the name already exists, instead of creating a duplicate
            $dupTypeSql = "SELECT vehicle_type_id FROM vehicle_type_master WHERE vehicle_type = ?";
            $dupTypeStmt = $conn->prepare($dupTypeSql);
            $dupTypeStmt->bind_param("s", $new_type_name);
            $dupTypeStmt->execute();
            $dupTypeResult = $dupTypeStmt->get_result();

            if ($dupTypeRow = $dupTypeResult->fetch_assoc()) {
                $vehicle_type_id = (int)$dupTypeRow['vehicle_type_id'];
            } else {
                $insTypeSql = "INSERT INTO vehicle_type_master (vehicle_type) VALUES (?)";
                $insTypeStmt = $conn->prepare($insTypeSql);
                $insTypeStmt->bind_param("s", $new_type_name);
                if ($insTypeStmt->execute()) {
                    $vehicle_type_id = (int)$conn->insert_id;
                } else {
                    echo json_encode(['status' => 'error', 'message' => 'Error creating new vehicle type: ' . $insTypeStmt->error]);
                    exit();
                }
            }
        } else {
            $vehicle_type_id = (int)$vehicle_type_id_raw;
        }

        // Duplicate registration number check
        if ($registration_no !== '') {
            $dupSql = "SELECT vehicle_id FROM vehicle_master WHERE registration_no = ? AND vehicle_id != ?";
            $dupStmt = $conn->prepare($dupSql);
            $dupStmt->bind_param("si", $registration_no, $vehicle_id);
            $dupStmt->execute();
            $dupResult = $dupStmt->get_result();
            if ($dupResult->num_rows > 0) {
                echo json_encode(['status' => 'error', 'message' => 'This registration number is already registered with another vehicle']);
                exit();
            }
        }

        if ($vehicle_id > 0) {
            $sql = "UPDATE vehicle_master SET model_name=?, registration_no=?, vehicle_type_id=?, is_active=? WHERE vehicle_id=?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("ssiii", $model_name, $registration_no, $vehicle_type_id, $is_active, $vehicle_id);
        } else {
            $sql = "INSERT INTO vehicle_master (model_name, registration_no, vehicle_type_id, is_active) VALUES (?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("ssii", $model_name, $registration_no, $vehicle_type_id, $is_active);
        }

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => $vehicle_id > 0 ? 'Vehicle updated successfully' : 'Vehicle added successfully']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $stmt->error]);
        }
        exit();
    }

    // Fetch vehicle data
    if ($_POST['action'] == 'fetch') {
        $vehicle_id = (int)$_POST['vehicle_id'];
        $sql = "SELECT v.*, vt.is_active AS type_is_active
                FROM vehicle_master v
                LEFT JOIN vehicle_type_master vt ON v.vehicle_type_id = vt.vehicle_type_id
                WHERE v.vehicle_id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $vehicle_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            if ((int)$row['type_is_active'] !== 1) {
                echo json_encode(['status' => 'error', 'message' => 'This vehicle cannot be edited because its vehicle type is inactive. Reactivate the vehicle type first.']);
                exit();
            }
            $row = array_map(fn($v) => is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES | ENT_HTML5) : $v, $row);
            echo json_encode(['status' => 'success', 'data' => $row]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Vehicle not found']);
        }
        exit();
    }

    // Check whether a vehicle is referenced elsewhere (used before showing the delete confirmation)
    if ($_POST['action'] == 'check_delete') {
        $vehicle_id = (int)$_POST['vehicle_id'];

        $checkSql = "SELECT COUNT(*) AS cnt FROM challans WHERE vehicle_id = ?";
        $checkStmt = $conn->prepare($checkSql);
        $checkStmt->bind_param("i", $vehicle_id);
        $checkStmt->execute();
        $checkRow = $checkStmt->get_result()->fetch_assoc();

        echo json_encode(['status' => 'success', 'linked' => $checkRow['cnt'] > 0]);
        exit();
    }

    // Delete vehicle
    if ($_POST['action'] == 'delete') {
        $vehicle_id = (int)$_POST['vehicle_id'];

        // Referential integrity check - block delete if vehicle is used elsewhere
        $dependent_tables = [
            'challans' => 'challans',
        ];

        foreach ($dependent_tables as $table => $label) {
            $checkSql = "SELECT COUNT(*) AS cnt FROM {$table} WHERE vehicle_id = ?";
            $checkStmt = $conn->prepare($checkSql);
            $checkStmt->bind_param("i", $vehicle_id);
            $checkStmt->execute();
            $checkRow = $checkStmt->get_result()->fetch_assoc();
            if ($checkRow['cnt'] > 0) {
                echo json_encode([
                    'status' => 'error',
                    'message' => "This vehicle cannot be deleted because it is linked to existing {$label}. Remove or reassign those records first."
                ]);
                exit();
            }
        }

        $sql = "DELETE FROM vehicle_master WHERE vehicle_id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $vehicle_id);

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'Vehicle deleted successfully']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error deleting vehicle: ' . $stmt->error]);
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
    <title>Vehicle Model Reg. Master</title>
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
        #vehicleModal .modal-title {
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
        #vehicleTable th,
        #vehicleTable td,
        #vehicleTable td {
            vertical-align: middle;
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
                            <input type="text" id="searchInput" class="form-control" placeholder="Search Vehicle Model Reg...">
                        </div>
                        <button class="btn btn-success" style="white-space: nowrap;" data-bs-toggle="modal" data-bs-target="#vehicleModal"><i class="fa-solid fa-plus"></i> Add Vehicle Model Reg.</button>
                    </div>
                </div>
            </div>

            <div class="app-content">
                <div class="container-fluid">
                    <div id="alertBox"></div>
                    <div class="table-responsive">
                        <table class="table table-bordered" id="vehicleTable">
                            <thead>
                                <tr>
                                    <!-- Inline styles applied directly to each TH element to bypass Bootstrap overrides -->
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-center text-uppercase" width="5%">#</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Model Name</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Registration No.</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Vehicle Type</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-center text-uppercase">Status</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-center text-uppercase" width="5%"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $i = 0;
                                $result = $conn->query("SELECT v.*, vt.vehicle_type, vt.is_active AS type_is_active FROM vehicle_master v LEFT JOIN vehicle_type_master vt ON v.vehicle_type_id = vt.vehicle_type_id ORDER BY v.model_name ASC");
                                while ($row = $result->fetch_assoc()):
                                    $typeInactive = ((int)$row['type_is_active'] !== 1);
                                ?>
                                    <tr>
                                        <td class="text-center"><?= ++$i ?></td>
                                        <td class="text-left" style="font-weight: 600 !important;"><?= htmlspecialchars_decode($row['model_name']) ?></td>
                                        <td class="text-left"><?= htmlspecialchars_decode($row['registration_no']) ?></td>
                                        <td class="text-left">
                                            <div class="d-flex justify-content-between align-items-center w-100">
                                                <div class="text-start">
                                                    <?= htmlspecialchars_decode($row['vehicle_type']) ?>
                                                </div>
                                                <div class="text-end">
                                                    <?php if ($typeInactive): ?>
                                                        <span class="badge-pill-custom badge-pill-warning">Type Inactive</span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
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
                                                        <?php if ($typeInactive): ?>
                                                            <a class="dropdown-item disabled" href="javascript:void(0);" title="This vehicle's type is inactive. Reactivate the vehicle type to edit this vehicle.">
                                                                <i class="fa-solid fa-pen text-muted me-2"></i>Edit
                                                            </a>
                                                        <?php else: ?>
                                                            <a class="dropdown-item editBtn" href="javascript:void(0);" data-id="<?= $row['vehicle_id'] ?>">
                                                                <i class="fa-solid fa-pen text-warning me-2"></i>Edit
                                                            </a>
                                                        <?php endif; ?>
                                                    </li>
                                                    <li>
                                                        <a class="dropdown-item deleteBtn" href="javascript:void(0);" data-id="<?= $row['vehicle_id'] ?>" data-name="<?= htmlspecialchars($row['model_name']) ?>">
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

    <!-- Vehicle Modal -->
    <div class="modal fade" id="vehicleModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <form id="vehicleForm">
                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title" id="modalTitle">Vehicle Form</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body row g-3">
                        <input type="hidden" name="vehicle_id" id="vehicle_id">
                        <input type="hidden" name="action" id="action" value="submit">
                        <div class="col-md-6">
                            <label style="font-weight:bold">Model Name <small class="text-danger">*</small></label>
                            <input type="text" name="model_name" id="model_name" class="form-control" oninput="convert_data_to_upper(this);" required>
                        </div>
                        <div class="col-md-6">
                            <label style="font-weight:bold">Registration No <small class="text-danger">*</small></label>
                            <input type="text" name="registration_no" id="registration_no" class="form-control" oninput="convert_data_to_upper(this);" required>
                        </div>
                        <div class="col-md-6">
                            <label style="font-weight:bold">Vehicle Type <small class="text-danger">*</small></label>
                            <select name="vehicle_type_id" id="vehicle_type_id" class="form-select" style="width: 100%;" required>
                                <option value="">Select Vehicle Type</option>
                                <?php
                                // Only active vehicle types can be selected/assigned to a vehicle
                                $type_result = $conn->query("SELECT vehicle_type_id, vehicle_type FROM vehicle_type_master WHERE is_active = 1 ORDER BY vehicle_type");
                                while ($type_row = $type_result->fetch_assoc()): ?>
                                    <option value="<?= $type_row['vehicle_type_id'] ?>"><?= htmlspecialchars($type_row['vehicle_type']) ?></option>
                                <?php endwhile; ?>
                                <option value="other">+ Add New Vehicle Type</option>
                            </select>
                        </div>
                        <div class="col-md-6" id="newVehicleTypeWrap" style="display:none;">
                            <label style="font-weight:bold">New Vehicle Type Name</label>
                            <input type="text" name="new_vehicle_type_name" id="new_vehicle_type_name" class="form-control" placeholder="Enter new vehicle type" oninput="convert_data_to_upper(this);">
                        </div>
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

            // Status toggle label
            $("#is_active").on("change", function() {
                $("#is_active_label").text(this.checked ? "Active" : "Inactive");
            });

            // Search filter
            $("#searchInput").on("keyup", function() {
                const search = this.value.toLowerCase();
                $("#vehicleTable tbody tr").each(function() {
                    $(this).toggle($(this).text().toLowerCase().includes(search));
                });
            });

            // Show/hide "new vehicle type" input beside the dropdown
            $("#vehicle_type_id").on("change", function() {
                if ($(this).val() === "other") {
                    $("#newVehicleTypeWrap").show();
                    $("#new_vehicle_type_name").prop("required", true).focus();
                } else {
                    $("#newVehicleTypeWrap").hide();
                    $("#new_vehicle_type_name").prop("required", false).val("");
                }
            });

            // Reset modal for new vehicle
            $("[data-bs-target='#vehicleModal']").on("click", function() {
                $("#vehicleForm")[0].reset();
                $("#vehicle_id").val("");
                $("#action").val("submit");
                $("#newVehicleTypeWrap").hide();
                $("#new_vehicle_type_name").prop("required", false).val("");
                $("#is_active").prop("checked", true);
                $("#is_active_label").text("Active");
                $("#modalTitle").text("Add Vehicle Model Reg.");
            });

            // Fetch vehicle data for edit
            $(document).on("click", ".editBtn", function() {
                const vehicle_id = $(this).data("id");
                $.ajax({
                    url: "",
                    type: "POST",
                    data: {
                        action: "fetch",
                        vehicle_id: vehicle_id
                    },
                    dataType: "json",
                    success: function(response) {
                        if (response.status === "success") {
                            const data = response.data;
                            $("#vehicle_id").val(data.vehicle_id || "");
                            $("#model_name").val(data.model_name || "");
                            $("#registration_no").val(data.registration_no || "");
                            $("#vehicle_type_id").val(data.vehicle_type_id || "");
                            $("#newVehicleTypeWrap").hide();
                            $("#new_vehicle_type_name").prop("required", false).val("");

                            const isActive = parseInt(data.is_active, 10) === 1;
                            $("#is_active").prop("checked", isActive);
                            $("#is_active_label").text(isActive ? "Active" : "Inactive");

                            $("#action").val("submit");
                            $("#modalTitle").text("Edit Vehicle Model Reg.");
                            new bootstrap.Modal(document.getElementById("vehicleModal")).show();
                        } else {
                            Swal.fire("Error", response.message, "error");
                        }
                    },
                    error: function() {
                        Swal.fire("Error", "Error fetching vehicle data", "error");
                    }
                });
            });

            // Handle vehicle form submission (Save = insert, Update = edit)
            $("#vehicleForm").on("submit", function(e) {
                e.preventDefault();

                const isUpdate = $("#vehicle_id").val() !== "";
                const formData = $(this).serialize();

                Swal.fire({
                    title: isUpdate ? "Update this Vehicle Model ?" : "Add this vehicle?",
                    text: isUpdate ? "Changes will be saved to this vehicle's record." : "This will create a new vehicle record.",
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

            // Handle delete: first check if the vehicle is linked to any challan,
            // then show either a "cannot delete" alert or a delete confirmation.
            $(document).on("click", ".deleteBtn", function() {
                const vehicle_id = $(this).data("id");
                const name = $(this).data("name");

                $.ajax({
                    url: "",
                    type: "POST",
                    data: {
                        action: "check_delete",
                        vehicle_id: vehicle_id
                    },
                    dataType: "json",
                    success: function(response) {
                        if (response.status !== "success") {
                            Swal.fire("Error", "Error checking vehicle references", "error");
                            return;
                        }

                        if (response.linked) {
                            Swal.fire({
                                title: "Cannot delete",
                                text: `"${name}" is linked to an existing challan and cannot be deleted. Remove or reassign that challan first.`,
                                icon: "error",
                                confirmButtonText: "OK"
                            });
                            return;
                        }

                        Swal.fire({
                            title: "Delete Vehicle Model ?",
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
                                    vehicle_id: vehicle_id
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
                        Swal.fire("Error", "Error checking vehicle references", "error");
                    }
                });
            });
        });
    </script>
</body>

</html>