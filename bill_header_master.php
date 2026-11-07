<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

// Handle AJAX requests
if (isset($_POST['action'])) {
    header('Content-Type: application/json');

    // Insert or Update
    if ($_POST['action'] == 'submit') {
        $bill_header_id = isset($_POST['bill_header_id']) ? (int)$_POST['bill_header_id'] : 0;
        $bill_header = htmlspecialchars(trim($_POST['bill_header']));
        $description = htmlspecialchars(trim($_POST['description']));

        // Duplicate bill header check
        if ($bill_header !== '') {
            $dupSql = "SELECT bill_header_id FROM bill_header_master WHERE bill_header = ? AND bill_header_id != ?";
            $dupStmt = $conn->prepare($dupSql);
            $dupStmt->bind_param("si", $bill_header, $bill_header_id);
            $dupStmt->execute();
            $dupResult = $dupStmt->get_result();
            if ($dupResult->num_rows > 0) {
                echo json_encode(['status' => 'error', 'message' => 'This bill header already exists']);
                exit();
            }
        }

        if ($bill_header_id > 0) {
            $sql = "UPDATE bill_header_master SET bill_header=?, description=? WHERE bill_header_id=?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("ssi", $bill_header, $description, $bill_header_id);
        } else {
            $sql = "INSERT INTO bill_header_master (bill_header, description) VALUES (?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("ss", $bill_header, $description);
        }

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => $bill_header_id > 0 ? 'Bill header updated successfully' : 'Bill header added successfully']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $stmt->error]);
        }
        exit();
    }

    // Fetch bill header data
    if ($_POST['action'] == 'fetch') {
        $bill_header_id = (int)$_POST['bill_header_id'];
        $sql = "SELECT * FROM bill_header_master WHERE bill_header_id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $bill_header_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            $row = array_map(fn($v) => is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES | ENT_HTML5) : $v, $row);
            echo json_encode(['status' => 'success', 'data' => $row]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Bill header not found']);
        }
        exit();
    }

    // Check whether a bill header is referenced elsewhere (used before showing the delete confirmation)
    if ($_POST['action'] == 'check_delete') {
        $bill_header_id = (int)$_POST['bill_header_id'];

        $dependent_tables = [
            'work_orders'  => 'work orders',
            'bill_entries' => 'bill entries',
        ];

        $linked = false;
        foreach ($dependent_tables as $table => $label) {
            $checkSql = "SELECT COUNT(*) AS cnt FROM {$table} WHERE bill_header_id = ?";
            $checkStmt = $conn->prepare($checkSql);
            $checkStmt->bind_param("i", $bill_header_id);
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

    // Delete bill header
    if ($_POST['action'] == 'delete') {
        $bill_header_id = (int)$_POST['bill_header_id'];

        // Referential integrity check - block delete if bill header is used elsewhere
        $dependent_tables = [
            'work_orders'  => 'work orders',
            'bill_entries' => 'bill entries',
        ];

        foreach ($dependent_tables as $table => $label) {
            $checkSql = "SELECT COUNT(*) AS cnt FROM {$table} WHERE bill_header_id = ?";
            $checkStmt = $conn->prepare($checkSql);
            $checkStmt->bind_param("i", $bill_header_id);
            $checkStmt->execute();
            $checkRow = $checkStmt->get_result()->fetch_assoc();
            if ($checkRow['cnt'] > 0) {
                echo json_encode([
                    'status' => 'error',
                    'message' => "This bill header cannot be deleted because it is linked to existing {$label}. Remove or reassign those records first."
                ]);
                exit();
            }
        }

        $sql = "DELETE FROM bill_header_master WHERE bill_header_id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $bill_header_id);

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'Bill header deleted successfully']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error deleting bill header: ' . $stmt->error]);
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
    <title>Bill Header Master</title>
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
        #headerModal .modal-title {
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
        #headerTable th,
        #headerTable td {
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
                            <input type="text" id="searchInput" class="form-control" placeholder="Search bill header...">
                        </div>
                        <button class="btn btn-success" style="white-space: nowrap;" data-bs-toggle="modal" data-bs-target="#headerModal"><i class="fa-solid fa-plus"></i> Add Bill Header</button>
                    </div>
                </div>
            </div>

            <div class="app-content">
                <div class="container-fluid">
                    <div id="alertBox"></div>
                    <div class="table-responsive">
                        <table class="table table-bordered" id="headerTable">
                            <thead>
                                <tr>
                                    <!-- Inline styles applied directly to each TH element to bypass Bootstrap overrides -->
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-center text-uppercase">#</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Bill Header</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Description</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-center text-uppercase" width="5%"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $i = 0;
                                $result = $conn->query("SELECT bill_header_id, bill_header, description, created_at, updated_at FROM bill_header_master ORDER BY bill_header_id DESC");
                                while ($row = $result->fetch_assoc()): ?>
                                    <tr>
                                        <td class="text-center"><?= ++$i ?></td>
                                        <td class="text-left" style="font-weight: 600 !important;"><?= htmlspecialchars_decode($row['bill_header']) ?></td>
                                        <td class="text-left"><?= htmlspecialchars_decode($row['description']) ?></td>
                                        <td class="actions text-center">
                                            <div class="dropdown">
                                                <button class="btn btn-sm btn-light" type="button" data-bs-toggle="dropdown" data-bs-strategy="fixed" data-bs-display="static" aria-expanded="false">
                                                    <i class="fa-solid fa-ellipsis-vertical"></i>
                                                </button>
                                                <ul class="dropdown-menu dropdown-menu-end">
                                                    <li>
                                                        <a class="dropdown-item editBtn" href="javascript:void(0);" data-id="<?= $row['bill_header_id'] ?>">
                                                            <i class="fa-solid fa-pen text-warning me-2"></i>Edit
                                                        </a>
                                                    </li>
                                                    <li>
                                                        <a class="dropdown-item deleteBtn" href="javascript:void(0);" data-id="<?= $row['bill_header_id'] ?>" data-name="<?= htmlspecialchars($row['bill_header']) ?>">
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

    <!-- Bill Header Modal -->
    <div class="modal fade" id="headerModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <form id="headerForm">
                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title" id="modalTitle">Bill Header Form</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body row g-3">
                        <input type="hidden" name="bill_header_id" id="bill_header_id">
                        <input type="hidden" name="action" id="action" value="submit">
                        <div class="col-md-12">
                            <label style="font-weight:bold">Bill Header <small class="text-danger">*</small></label>
                            <input type="text" name="bill_header" id="bill_header" class="form-control" oninput="convert_data_to_upper(this);" required>
                        </div>
                        <div class="col-md-12">
                            <label style="font-weight:bold">Bill Description <small class="text-danger">*</small></label>
                            <textarea name="description" id="description" class="form-control" required></textarea>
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
                $("#headerTable tbody tr").each(function() {
                    $(this).toggle($(this).text().toLowerCase().includes(search));
                });
            });

            // Reset modal for new bill header
            $("[data-bs-target='#headerModal']").on("click", function() {
                $("#headerForm")[0].reset();
                $("#bill_header_id").val("");
                $("#action").val("submit");
                $("#modalTitle").text("Add Bill Header");
            });

            // Fetch bill header data for edit
            $(document).on("click", ".editBtn", function() {
                const bill_header_id = $(this).data("id");
                $.ajax({
                    url: "",
                    type: "POST",
                    data: {
                        action: "fetch",
                        bill_header_id: bill_header_id
                    },
                    dataType: "json",
                    success: function(response) {
                        if (response.status === "success") {
                            const data = response.data;
                            $("#bill_header_id").val(data.bill_header_id);
                            $("#bill_header").val(data.bill_header || "");
                            $("#description").val(data.description || "");
                            $("#action").val("submit");
                            $("#modalTitle").text("Edit Bill Header");
                            new bootstrap.Modal(document.getElementById("headerModal")).show();
                        } else {
                            Swal.fire("Error", response.message, "error");
                        }
                    },
                    error: function(xhr, status, error) {
                        console.error("AJAX error:", status, error);
                        Swal.fire("Error", "Error fetching bill header data", "error");
                    }
                });
            });

            // Handle bill header form submission (Save = insert, Update = edit)
            $("#headerForm").on("submit", function(e) {
                e.preventDefault();

                const isUpdate = $("#bill_header_id").val() !== "";
                const formData = $(this).serialize();

                Swal.fire({
                    title: isUpdate ? "Update this bill header?" : "Add this bill header?",
                    text: isUpdate ? "Changes will be saved to this bill header." : "This will create a new bill header.",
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
                        error: function(xhr, status, error) {
                            console.error("AJAX error:", status, error);
                            Swal.fire("Error", "Error processing request", "error");
                        }
                    });
                });
            });

            // Handle delete: first check if the bill header is linked elsewhere,
            // then show either a "cannot delete" alert or a delete confirmation.
            $(document).on("click", ".deleteBtn", function() {
                const bill_header_id = $(this).data("id");
                const name = $(this).data("name");

                $.ajax({
                    url: "",
                    type: "POST",
                    data: {
                        action: "check_delete",
                        bill_header_id: bill_header_id
                    },
                    dataType: "json",
                    success: function(response) {
                        if (response.status !== "success") {
                            Swal.fire("Error", "Error checking bill header references", "error");
                            return;
                        }

                        if (response.linked) {
                            Swal.fire({
                                title: "Cannot delete",
                                text: `"${name}" is linked to existing work orders or bill entries and cannot be deleted. Remove or reassign those records first.`,
                                icon: "error",
                                confirmButtonText: "OK"
                            });
                            return;
                        }

                        Swal.fire({
                            title: "Delete bill header?",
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
                                    bill_header_id: bill_header_id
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
                                error: function(xhr, status, error) {
                                    console.error("AJAX error:", status, error);
                                    Swal.fire("Error", "Error processing deletion", "error");
                                }
                            });
                        });
                    },
                    error: function(xhr, status, error) {
                        console.error("AJAX error:", status, error);
                        Swal.fire("Error", "Error checking bill header references", "error");
                    }
                });
            });
        });
    </script>
</body>

</html>