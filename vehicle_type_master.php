<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

// Handle AJAX requests
if (isset($_POST['action'])) {
    header('Content-Type: application/json');

    // Insert or Update
    if ($_POST['action'] == 'submit') {
        $vehicle_type_id = isset($_POST['vehicle_type_id']) ? (int)$_POST['vehicle_type_id'] : 0;
        $vehicle_type = htmlspecialchars(trim($_POST['vehicle_type']));
        $is_active = isset($_POST['is_active']) ? 1 : 0;

        // Duplicate check
        if ($vehicle_type !== '') {
            $dupSql = "SELECT vehicle_type_id FROM vehicle_type_master WHERE vehicle_type = ? AND vehicle_type_id != ?";
            $dupStmt = $conn->prepare($dupSql);
            $dupStmt->bind_param("si", $vehicle_type, $vehicle_type_id);
            $dupStmt->execute();
            $dupResult = $dupStmt->get_result();
            if ($dupResult->num_rows > 0) {
                echo json_encode(['status' => 'error', 'message' => 'This vehicle type already exists']);
                exit();
            }
        }

        if ($vehicle_type_id > 0) {
            $sql = "UPDATE vehicle_type_master SET vehicle_type=?, is_active=? WHERE vehicle_type_id=?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("sii", $vehicle_type, $is_active, $vehicle_type_id);
        } else {
            $sql = "INSERT INTO vehicle_type_master (vehicle_type, is_active) VALUES (?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("si", $vehicle_type, $is_active);
        }

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => $vehicle_type_id > 0 ? 'Vehicle type updated successfully' : 'Vehicle type added successfully']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $stmt->error]);
        }
        exit();
    }

    // Fetch vehicle type data
    if ($_POST['action'] == 'fetch') {
        $vehicle_type_id = (int)$_POST['vehicle_type_id'];
        $sql = "SELECT * FROM vehicle_type_master WHERE vehicle_type_id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $vehicle_type_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            $row = array_map(fn($v) => is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES | ENT_HTML5) : $v, $row);
            echo json_encode(['status' => 'success', 'data' => $row]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Vehicle type not found']);
        }
        exit();
    }

    // Check whether a vehicle type is referenced by any vehicle (used before showing the delete confirmation)
    if ($_POST['action'] == 'check_delete') {
        $vehicle_type_id = (int)$_POST['vehicle_type_id'];

        $checkSql = "SELECT COUNT(*) AS cnt FROM vehicle_master WHERE vehicle_type_id = ?";
        $checkStmt = $conn->prepare($checkSql);
        $checkStmt->bind_param("i", $vehicle_type_id);
        $checkStmt->execute();
        $checkRow = $checkStmt->get_result()->fetch_assoc();

        echo json_encode(['status' => 'success', 'linked' => $checkRow['cnt'] > 0]);
        exit();
    }

    // Delete vehicle type
    if ($_POST['action'] == 'delete') {
        $vehicle_type_id = (int)$_POST['vehicle_type_id'];

        // Referential integrity check - block delete if vehicle type is used by any vehicle
        $checkSql = "SELECT COUNT(*) AS cnt FROM vehicle_master WHERE vehicle_type_id = ?";
        $checkStmt = $conn->prepare($checkSql);
        $checkStmt->bind_param("i", $vehicle_type_id);
        $checkStmt->execute();
        $checkRow = $checkStmt->get_result()->fetch_assoc();
        if ($checkRow['cnt'] > 0) {
            echo json_encode([
                'status' => 'error',
                'message' => 'This vehicle type cannot be deleted because it is linked to existing vehicles. Remove or reassign those records first.'
            ]);
            exit();
        }

        $sql = "DELETE FROM vehicle_type_master WHERE vehicle_type_id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $vehicle_type_id);

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'Vehicle type deleted successfully']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error deleting vehicle type: ' . $stmt->error]);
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
    <title>Vehicle Type Master</title>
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
        #vehicleTypeModal .modal-title {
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
        #vehicleTypeTable th,
        #vehicleTypeTable td {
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
                            <input type="text" id="searchInput" class="form-control" placeholder="Search vehicle type...">
                        </div>
                        <button class="btn btn-success" style="white-space: nowrap;" data-bs-toggle="modal" data-bs-target="#vehicleTypeModal"><i class="fa-solid fa-plus"></i> Add Vehicle Type</button>
                    </div>
                </div>
            </div>

            <div class="app-content">
                <div class="container-fluid">
                    <div id="alertBox"></div>
                    <div class="table-responsive">
                        <table class="table table-bordered" id="vehicleTypeTable">
                            <thead>
                                <tr>
                                    <!-- Inline styles applied directly to each TH element to bypass Bootstrap overrides -->
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-center text-uppercase" width="5%">#</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Vehicle Type</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-center text-uppercase" width="10%">Status</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-center text-uppercase" width="5%"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $i = 0;
                                $result = $conn->query("SELECT vehicle_type_id, vehicle_type, is_active, created_at, updated_at FROM vehicle_type_master ORDER BY vehicle_type ASC");
                                while ($row = $result->fetch_assoc()): ?>
                                    <tr>
                                        <td class="text-center"><?= ++$i ?></td>
                                        <td class="text-left" style="font-weight: 600 !important;"><?= htmlspecialchars_decode($row['vehicle_type']) ?></td>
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
                                                        <a class="dropdown-item editBtn" href="javascript:void(0);" data-id="<?= $row['vehicle_type_id'] ?>">
                                                            <i class="fa-solid fa-pen text-warning me-2"></i>Edit
                                                        </a>
                                                    </li>
                                                    <li>
                                                        <a class="dropdown-item deleteBtn" href="javascript:void(0);" data-id="<?= $row['vehicle_type_id'] ?>" data-name="<?= htmlspecialchars($row['vehicle_type']) ?>">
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

    <!-- Vehicle Type Modal -->
    <div class="modal fade" id="vehicleTypeModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <form id="vehicleTypeForm">
                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title" id="modalTitle">Vehicle Type Form</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body row g-3">
                        <input type="hidden" name="vehicle_type_id" id="vehicle_type_id">
                        <input type="hidden" name="action" id="action" value="submit">
                        <div class="col-md-8">
                            <label style="font-weight:bold">Vehicle Type <small class="text-danger">*</small></label>
                            <input type="text" name="vehicle_type" id="vehicle_type" class="form-control" onkeyup="convert_data_to_upper(this);" required>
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
                $("#vehicleTypeTable tbody tr").each(function() {
                    $(this).toggle($(this).text().toLowerCase().includes(search));
                });
            });

            // Reset modal for new vehicle type
            $("[data-bs-target='#vehicleTypeModal']").on("click", function() {
                $("#vehicleTypeForm")[0].reset();
                $("#vehicle_type_id").val("");
                $("#action").val("submit");
                $("#modalTitle").text("Add Vehicle Type");
                $("#is_active").prop("checked", true);
                $("#is_active_label").text("Active");
            });

            // Fetch vehicle type data for edit
            $(document).on("click", ".editBtn", function() {
                const vehicle_type_id = $(this).data("id");
                $.ajax({
                    url: "",
                    type: "POST",
                    data: {
                        action: "fetch",
                        vehicle_type_id: vehicle_type_id
                    },
                    dataType: "json",
                    success: function(response) {
                        if (response.status === "success") {
                            const data = response.data;
                            $("#vehicle_type_id").val(data.vehicle_type_id || "");
                            $("#vehicle_type").val(data.vehicle_type || "");

                            const isActive = parseInt(data.is_active, 10) === 1;
                            $("#is_active").prop("checked", isActive);
                            $("#is_active_label").text(isActive ? "Active" : "Inactive");

                            $("#action").val("submit");
                            $("#modalTitle").text("Edit Vehicle Type");
                            new bootstrap.Modal(document.getElementById("vehicleTypeModal")).show();
                        } else {
                            Swal.fire("Error", response.message, "error");
                        }
                    },
                    error: function() {
                        Swal.fire("Error", "Error fetching vehicle type data", "error");
                    }
                });
            });

            // Handle vehicle type form submission (Save = insert, Update = edit)
            $("#vehicleTypeForm").on("submit", function(e) {
                e.preventDefault();

                const isUpdate = $("#vehicle_type_id").val() !== "";
                const formData = $(this).serialize();

                Swal.fire({
                    title: isUpdate ? "Update this vehicle type?" : "Add this vehicle type?",
                    text: isUpdate ? "Changes will be saved to this vehicle type's record." : "This will create a new vehicle type record.",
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

            // Handle delete: first check if the vehicle type is linked to any vehicle,
            // then show either a "cannot delete" alert or a delete confirmation.
            $(document).on("click", ".deleteBtn", function() {
                const vehicle_type_id = $(this).data("id");
                const name = $(this).data("name");

                $.ajax({
                    url: "",
                    type: "POST",
                    data: {
                        action: "check_delete",
                        vehicle_type_id: vehicle_type_id
                    },
                    dataType: "json",
                    success: function(response) {
                        if (response.status !== "success") {
                            Swal.fire("Error", "Error checking vehicle type references", "error");
                            return;
                        }

                        if (response.linked) {
                            Swal.fire({
                                title: "Cannot delete",
                                text: `"${name}" is linked to an existing vehicle and cannot be deleted. Remove or reassign that vehicle first.`,
                                icon: "error",
                                confirmButtonText: "OK"
                            });
                            return;
                        }

                        Swal.fire({
                            title: "Delete vehicle type?",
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
                                    vehicle_type_id: vehicle_type_id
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
                        Swal.fire("Error", "Error checking vehicle type references", "error");
                    }
                });
            });
        });
    </script>
</body>

</html>