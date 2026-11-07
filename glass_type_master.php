<?php
include "./config/db.php";
include "./config/session.php";

// Handle AJAX requests
if (isset($_POST['action'])) {
    header('Content-Type: application/json');

    // Insert or Update
    if ($_POST['action'] == 'submit') {
        $glass_type_id = isset($_POST['glass_type_id']) ? (int)$_POST['glass_type_id'] : 0;
        $glass_type = htmlspecialchars(trim($_POST['glass_type']));

        // Duplicate glass type name check
        if ($glass_type !== '') {
            $dupSql = "SELECT glass_type_id FROM glass_type_master WHERE glass_type = ? AND glass_type_id != ?";
            $dupStmt = $conn->prepare($dupSql);
            $dupStmt->bind_param("si", $glass_type, $glass_type_id);
            $dupStmt->execute();
            $dupResult = $dupStmt->get_result();
            if ($dupResult->num_rows > 0) {
                echo json_encode(['status' => 'error', 'message' => 'This glass type already exists']);
                exit();
            }
        }

        if ($glass_type_id > 0) {
            $sql = "UPDATE glass_type_master SET glass_type=? WHERE glass_type_id=?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("si", $glass_type, $glass_type_id);
        } else {
            $sql = "INSERT INTO glass_type_master (glass_type) VALUES (?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("s", $glass_type);
        }

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => $glass_type_id > 0 ? 'Glass type updated successfully' : 'Glass type added successfully']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $stmt->error]);
        }
        exit();
    }

    // Fetch glass type data
    if ($_POST['action'] == 'fetch') {
        $glass_type_id = (int)$_POST['glass_type_id'];
        $sql = "SELECT * FROM glass_type_master WHERE glass_type_id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $glass_type_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            $row = array_map(fn($v) => is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES | ENT_HTML5) : $v, $row);
            echo json_encode(['status' => 'success', 'data' => $row]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Glass type not found']);
        }
        exit();
    }

    // Check whether a glass type is referenced elsewhere (used before showing the delete confirmation)
    if ($_POST['action'] == 'check_delete') {
        $glass_type_id = (int)$_POST['glass_type_id'];

        $checkSql = "SELECT COUNT(*) AS cnt FROM challan_details WHERE glass_type_id = ?";
        $checkStmt = $conn->prepare($checkSql);
        $checkStmt->bind_param("i", $glass_type_id);
        $checkStmt->execute();
        $checkRow = $checkStmt->get_result()->fetch_assoc();

        echo json_encode(['status' => 'success', 'linked' => $checkRow['cnt'] > 0]);
        exit();
    }

    // Delete glass type
    if ($_POST['action'] == 'delete') {
        $glass_type_id = (int)$_POST['glass_type_id'];

        // Referential integrity check - block delete if glass type is used elsewhere
        $dependent_tables = [
            'challan_details' => 'challan detail entries',
        ];

        foreach ($dependent_tables as $table => $label) {
            $checkSql = "SELECT COUNT(*) AS cnt FROM {$table} WHERE glass_type_id = ?";
            $checkStmt = $conn->prepare($checkSql);
            $checkStmt->bind_param("i", $glass_type_id);
            $checkStmt->execute();
            $checkRow = $checkStmt->get_result()->fetch_assoc();
            if ($checkRow['cnt'] > 0) {
                echo json_encode([
                    'status' => 'error',
                    'message' => "This glass type cannot be deleted because it is linked to existing {$label}. Remove or reassign those records first."
                ]);
                exit();
            }
        }

        $sql = "DELETE FROM glass_type_master WHERE glass_type_id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $glass_type_id);

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'Glass type deleted successfully']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error deleting glass type: ' . $stmt->error]);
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
    <title>Glass Type Master</title>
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
        #glassTypeModal .modal-title {
            font-weight: 700;
        }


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
        #glassTypeTable th,
        #glassTypeTable td {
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
                            <input type="text" id="searchInput" class="form-control" placeholder="Search glass type...">
                        </div>
                        <button class="btn btn-success" style="white-space: nowrap;" data-bs-toggle="modal" data-bs-target="#glassTypeModal"><i class="fa-solid fa-plus"></i> Add Glass Type</button>
                    </div>
                </div>
            </div>

            <div class="app-content">
                <div class="container-fluid">
                    <div id="alertBox"></div>
                    <div class="table-responsive">
                        <table class="table table-bordered" id="glassTypeTable">
                            <thead>
                                <tr>
                                    <!-- Inline styles applied directly to each TH element to bypass Bootstrap overrides -->
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-center text-uppercase" width="5%">#</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Glass Type</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-center text-uppercase" width="5%"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $i = 0;
                                $result = $conn->query("SELECT * FROM glass_type_master ORDER BY glass_type_id DESC");
                                while ($row = $result->fetch_assoc()): ?>
                                    <tr>
                                        <td class="text-center"><?= ++$i ?></td>
                                        <td class="text-left" style="font-weight: 600 !important;"><?= htmlspecialchars($row['glass_type']) ?></td>
                                        <td class="actions text-center">
                                            <div class="dropdown">
                                                <button class="btn btn-sm btn-light" type="button" data-bs-toggle="dropdown" data-bs-strategy="fixed" data-bs-display="static" aria-expanded="false">
                                                    <i class="fa-solid fa-ellipsis-vertical"></i>
                                                </button>
                                                <ul class="dropdown-menu dropdown-menu-end">
                                                    <li>
                                                        <a class="dropdown-item editBtn" href="javascript:void(0);" data-id="<?= $row['glass_type_id'] ?>">
                                                            <i class="fa-solid fa-pen text-warning me-2"></i>Edit
                                                        </a>
                                                    </li>
                                                    <li>
                                                        <a class="dropdown-item deleteBtn" href="javascript:void(0);" data-id="<?= $row['glass_type_id'] ?>" data-name="<?= htmlspecialchars($row['glass_type']) ?>">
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

    <!-- Glass Type Modal -->
    <div class="modal fade" id="glassTypeModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <form id="glassTypeForm">
                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title" id="modalTitle">Glass Type Form</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body row g-3">
                        <input type="hidden" name="glass_type_id" id="glass_type_id">
                        <input type="hidden" name="action" id="action" value="submit">
                        <div class="col-md-12">
                            <label style="font-weight:bold">Glass Type <small class="text-danger">*</small></label>
                            <input type="text" name="glass_type" id="glass_type" class="form-control" oninput="convert_data_to_upper(this);" required>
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

            // Search filter
            $("#searchInput").on("keyup", function() {
                const search = this.value.toLowerCase();
                $("#glassTypeTable tbody tr").each(function() {
                    $(this).toggle($(this).text().toLowerCase().includes(search));
                });
            });

            // Reset modal for new glass type
            $("[data-bs-target='#glassTypeModal']").on("click", function() {
                $("#glassTypeForm")[0].reset();
                $("#glass_type_id").val("");
                $("#action").val("submit");
                $("#modalTitle").text("Add Glass Type");
            });

            // Fetch glass type data for edit
            $(document).on("click", ".editBtn", function() {
                const glass_type_id = $(this).data("id");
                $.ajax({
                    url: "",
                    type: "POST",
                    data: {
                        action: "fetch",
                        glass_type_id: glass_type_id
                    },
                    dataType: "json",
                    success: function(response) {
                        if (response.status === "success") {
                            const data = response.data;
                            $("#glass_type_id").val(data.glass_type_id || "");
                            $("#glass_type").val(data.glass_type || "");
                            $("#action").val("submit");
                            $("#modalTitle").text("Edit Glass Type");
                            new bootstrap.Modal(document.getElementById("glassTypeModal")).show();
                        } else {
                            Swal.fire("Error", response.message, "error");
                        }
                    },
                    error: function() {
                        Swal.fire("Error", "Error fetching glass type data", "error");
                    }
                });
            });

            // Handle glass type form submission (Save = insert, Update = edit)
            $("#glassTypeForm").on("submit", function(e) {
                e.preventDefault();

                const isUpdate = $("#glass_type_id").val() !== "";
                const formData = $(this).serialize();

                Swal.fire({
                    title: isUpdate ? "Update this glass type?" : "Add this glass type?",
                    text: isUpdate ? "Changes will be saved to this glass type." : "This will create a new glass type.",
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

            // Handle delete: first check if the glass type is linked to any challan detail,
            // then show either a "cannot delete" alert or a delete confirmation.
            $(document).on("click", ".deleteBtn", function() {
                const glass_type_id = $(this).data("id");
                const name = $(this).data("name");

                $.ajax({
                    url: "",
                    type: "POST",
                    data: {
                        action: "check_delete",
                        glass_type_id: glass_type_id
                    },
                    dataType: "json",
                    success: function(response) {
                        if (response.status !== "success") {
                            Swal.fire("Error", "Error checking glass type references", "error");
                            return;
                        }

                        if (response.linked) {
                            Swal.fire({
                                title: "Cannot delete",
                                text: `"${name}" is linked to existing challan detail entries and cannot be deleted. Remove or reassign those records first.`,
                                icon: "error",
                                confirmButtonText: "OK"
                            });
                            return;
                        }

                        Swal.fire({
                            title: "Delete glass type?",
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
                                    glass_type_id: glass_type_id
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
                        Swal.fire("Error", "Error checking glass type references", "error");
                    }
                });
            });
        });
    </script>
</body>

</html>