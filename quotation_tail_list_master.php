<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

// Handle AJAX requests
if (isset($_POST['action'])) {
    header('Content-Type: application/json');

    // Insert
    if ($_POST['action'] == 'insert') {
        $serial_no = htmlspecialchars(trim($_POST['serial_no']));
        $tail_heading = htmlspecialchars(trim($_POST['tail_heading']));
        $tail_msg = htmlspecialchars(trim($_POST['tail_msg']));

        $sql = "INSERT INTO quotation_tail_list_master (serial_no, tail_heading, tail_msg) VALUES (?, ?, ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sss", $serial_no, $tail_heading, $tail_msg);

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'Tail added successfully']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $stmt->error]);
        }
        exit();
    }

    // Update
    if ($_POST['action'] == 'update') {
        $id = (int)$_POST['id'];
        $serial_no = htmlspecialchars(trim($_POST['serial_no']));
        $tail_heading = htmlspecialchars(trim($_POST['tail_heading']));
        $tail_msg = htmlspecialchars(trim($_POST['tail_msg']));

        $sql = "UPDATE quotation_tail_list_master SET serial_no=?, tail_heading=?, tail_msg=? WHERE id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sssi", $serial_no, $tail_heading, $tail_msg, $id);

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'Tail updated successfully']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $stmt->error]);
        }
        exit();
    }

    // Fetch tail data
    if ($_POST['action'] == 'fetch') {
        $id = (int)$_POST['id'];
        $sql = "SELECT id, serial_no, tail_heading, tail_msg FROM quotation_tail_list_master WHERE id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            echo json_encode(['status' => 'success', 'data' => $row]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Tail not found']);
        }
        exit();
    }

    // Delete
    if ($_POST['action'] == 'delete') {
        $id = (int)$_POST['id'];
        $sql = "DELETE FROM quotation_tail_list_master WHERE id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $id);

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'Tail deleted successfully']);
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
    <title>Master > Quotation > Tail List</title>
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
        #tailModal .modal-title {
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

        #tailTable {
            table-layout: auto;
            width: 100%;
        }
        #tailTable th,
        #tailTable td {
            vertical-align: middle;
            word-wrap: break-word;
            white-space: normal;
        }
        #tailTable .actions {
            width: 80px;
            min-width: 80px;
            white-space: nowrap;
        }
        #tail_msg {
            width: 100%;
            resize: vertical;
            min-height: 100px;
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
                            <input type="text" id="searchInput" class="form-control" placeholder="Search tail...">
                        </div>
                        <button class="btn btn-success" id="addBtn" style="white-space: nowrap;"><i class="fa-solid fa-plus"></i> Add Term</button>
                    </div>
                </div>
            </div>
            <div class="app-content">
                <div class="container-fluid">
                    <div id="alertBox"></div>
                    <div class="table-responsive">
                        <table class="table table-bordered" id="tailTable">
                            <thead>
                                <tr>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-center text-uppercase">Serial No</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Terms Heading</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Terms Message</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="actions text-center text-uppercase"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $result = $conn->query("SELECT id, serial_no, tail_heading, tail_msg FROM quotation_tail_list_master ORDER BY id ASC");
                                while ($row = $result->fetch_assoc()): ?>
                                    <tr>
                                        <td class="text-center" style="font-weight: 600 !important;"><?= htmlspecialchars_decode($row['serial_no']) ?></td>
                                        <td class="text-left"><?= htmlspecialchars_decode($row['tail_heading']) ?></td>
                                        <td class="text-left"><?= nl2br($row['tail_msg']) ?></td>
                                        <td class="actions text-center">
                                            <div class="dropdown">
                                                <button class="btn btn-sm btn-light" type="button" data-bs-toggle="dropdown" data-bs-strategy="fixed" data-bs-display="static" aria-expanded="false">
                                                    <i class="fa-solid fa-ellipsis-vertical"></i>
                                                </button>
                                                <ul class="dropdown-menu dropdown-menu-end">
                                                    <li>
                                                        <a class="dropdown-item editBtn" href="javascript:void(0);" data-id="<?= $row['id'] ?>">
                                                            <i class="fa-solid fa-pen text-warning me-2"></i>Edit
                                                        </a>
                                                    </li>
                                                    <li>
                                                        <a class="dropdown-item deleteBtn" href="javascript:void(0);" data-id="<?= $row['id'] ?>" data-name="<?= htmlspecialchars($row['tail_heading']) ?>">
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

    <!-- Tail Modal -->
    <div class="modal fade" id="tailModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <form id="tailForm">
                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title" id="modalTitle">Add Tail</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body row g-3">
                        <input type="hidden" name="id" id="id">
                        <input type="hidden" name="action" id="action" value="insert">
                        <div class="col-md-6">
                            <label style="font-weight:bold" class="mb-1">Serial No <small class="text-danger">*</small></label>
                            <input type="text" name="serial_no" id="serial_no" class="form-control" required>
                        </div>
                        <div class="col-md-6">
                            <label style="font-weight:bold" class="mb-1">Tail Heading <small class="text-danger">*</small></label>
                            <input type="text" name="tail_heading" id="tail_heading" class="form-control" required>
                        </div>
                        <div class="col-md-12">
                            <label style="font-weight:bold" class="mb-1">Tail Message</label>
                            <textarea name="tail_msg" id="tail_msg" class="form-control" maxlength="255"></textarea>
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
                $("#tailTable tbody tr").each(function() {
                    $(this).toggle($(this).text().toLowerCase().includes(search));
                });
            });

            // Reset modal for new tail
            $("#addBtn").on("click", function() {
                $("#tailForm")[0].reset();
                $("#id").val("");
                $("#action").val("insert");
                $("#modalTitle").text("Add Tail");
                new bootstrap.Modal(document.getElementById("tailModal")).show();
            });

            // Fetch tail data for edit
            $(document).on("click", ".editBtn", function() {
                const id = $(this).data("id");
                $.ajax({
                    url: "",
                    type: "POST",
                    data: {
                        action: "fetch",
                        id: id
                    },
                    dataType: "json",
                    success: function(response) {
                        if (response.status === "success") {
                            const data = response.data;
                            $("#id").val(data.id || "");
                            $("#serial_no").val(data.serial_no || "");
                            $("#tail_heading").val(data.tail_heading || "");
                            $("#tail_msg").val(data.tail_msg || "");

                            $("#action").val("update");
                            $("#modalTitle").text("Edit Tail");
                            new bootstrap.Modal(document.getElementById("tailModal")).show();
                        } else {
                            Swal.fire("Error", response.message, "error");
                        }
                    },
                    error: function() {
                        Swal.fire("Error", "Error fetching tail data", "error");
                    }
                });
            });

            // Handle tail form submission
            $("#tailForm").on("submit", function(e) {
                e.preventDefault();

                const isUpdate = $("#action").val() === "update";
                const formData = $(this).serialize();

                Swal.fire({
                    title: isUpdate ? "Update this tail?" : "Add this tail?",
                    text: isUpdate ? "Changes will be saved to this tail record." : "This will create a new tail record.",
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
                const id = $(this).data("id");
                const name = $(this).data("name") || "this tail";

                Swal.fire({
                    title: "Delete tail?",
                    text: `Tail "${name}" will be permanently deleted. This cannot be undone.`,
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
                            id: id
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