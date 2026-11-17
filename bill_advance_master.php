<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

// The description is stored exactly as typed (trimmed, inner spaces collapsed): a bill copies this text into
// bill_entries.advance_description, so nothing here is HTML-encoded. Output is escaped when shown.
function bam_clean_description($value) {
    return trim(preg_replace('/\s+/u', ' ', (string)$value));
}

// Handle AJAX requests
if (isset($_POST['action'])) {
    header('Content-Type: application/json');

    // Insert or Update
    if ($_POST['action'] == 'submit') {
        $bill_advance_id = isset($_POST['bill_advance_id']) ? (int)$_POST['bill_advance_id'] : 0;
        $description = bam_clean_description($_POST['advance_description'] ?? '');
        $is_active = isset($_POST['is_active']) ? 1 : 0;

        if ($description === '') {
            echo json_encode(['status' => 'error', 'message' => 'Advance description is required.']);
            exit();
        }
        if (mb_strlen($description) > 255) {
            echo json_encode(['status' => 'error', 'message' => 'Advance description cannot be longer than 255 characters.']);
            exit();
        }

        // Duplicate check (case-insensitive; exclude the current record on update)
        $dupStmt = $conn->prepare("SELECT bill_advance_id FROM bill_advance_master WHERE advance_description = ? AND bill_advance_id != ?");
        $dupStmt->bind_param("si", $description, $bill_advance_id);
        $dupStmt->execute();
        if ($dupStmt->get_result()->fetch_assoc()) {
            echo json_encode(['status' => 'error', 'message' => 'This advance description already exists.']);
            exit();
        }

        if ($bill_advance_id > 0) {
            $stmt = $conn->prepare("UPDATE bill_advance_master SET advance_description = ?, is_active = ? WHERE bill_advance_id = ?");
            $stmt->bind_param("sii", $description, $is_active, $bill_advance_id);
        } else {
            $stmt = $conn->prepare("INSERT INTO bill_advance_master (advance_description, is_active) VALUES (?, ?)");
            $stmt->bind_param("si", $description, $is_active);
        }

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => $bill_advance_id > 0 ? 'Advance description updated successfully' : 'Advance description added successfully']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $stmt->error]);
        }
        exit();
    }

    // Fetch one row for edit
    if ($_POST['action'] == 'fetch') {
        $bill_advance_id = (int)$_POST['bill_advance_id'];
        $stmt = $conn->prepare("SELECT bill_advance_id, advance_description, is_active FROM bill_advance_master WHERE bill_advance_id = ?");
        $stmt->bind_param("i", $bill_advance_id);
        $stmt->execute();
        if ($row = $stmt->get_result()->fetch_assoc()) {
            echo json_encode(['status' => 'success', 'data' => $row]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Advance description not found']);
        }
        exit();
    }

    // Delete. Bills keep their own copy of the wording, so no bill depends on a master row.
    if ($_POST['action'] == 'delete') {
        $bill_advance_id = (int)$_POST['bill_advance_id'];
        $stmt = $conn->prepare("DELETE FROM bill_advance_master WHERE bill_advance_id = ?");
        $stmt->bind_param("i", $bill_advance_id);

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'Advance description deleted successfully']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error deleting advance description: ' . $stmt->error]);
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
    <title>Billing Advance Master</title>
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
        #advanceModal .modal-title {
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
        #advanceTable th,
        #advanceTable td {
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
                            <input type="text" id="searchInput" class="form-control" placeholder="Search advance description...">
                        </div>
                        <button class="btn btn-success" style="white-space: nowrap;" data-bs-toggle="modal" data-bs-target="#advanceModal"><i class="fa-solid fa-plus"></i> Add Advance Description</button>
                    </div>
                </div>
            </div>
            <div class="app-content">
                <div class="container-fluid">
                    <div id="alertBox"></div>
                    <div class="table-responsive">
                        <table class="table table-bordered" id="advanceTable">
                            <thead>
                                <tr>
                                    <!-- Inline styles applied directly to each TH element to bypass Bootstrap overrides -->
                                    <th style="background-color: #cccccc !important; color: black !important; width: 60px;" class="text-center text-uppercase">#</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Advance Description</th>
                                    <th style="background-color: #cccccc !important; color: black !important; width: 140px;" class="text-center text-uppercase">Status</th>
                                    <th style="background-color: #cccccc !important; color: black !important; width: 80px;" class="text-center text-uppercase"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $i = 0;
                                $result = $conn->query("SELECT bill_advance_id, advance_description, is_active FROM bill_advance_master ORDER BY advance_description");
                                while ($row = $result->fetch_assoc()): ?>
                                    <tr>
                                        <td class="text-center"><?= ++$i ?></td>
                                        <td class="text-left" style="font-weight: 600 !important;"><?= htmlspecialchars($row['advance_description']) ?></td>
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
                                                        <a class="dropdown-item editBtn" href="javascript:void(0);" data-id="<?= (int)$row['bill_advance_id'] ?>">
                                                            <i class="fa-solid fa-pen text-warning me-2"></i>Edit
                                                        </a>
                                                    </li>
                                                    <li>
                                                        <a class="dropdown-item deleteBtn" href="javascript:void(0);" data-id="<?= (int)$row['bill_advance_id'] ?>" data-name="<?= htmlspecialchars($row['advance_description']) ?>">
                                                            <i class="fa-solid fa-trash text-danger me-2"></i>Delete
                                                        </a>
                                                    </li>
                                                </ul>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                                <?php if ($i === 0): ?>
                                    <tr class="empty-row"><td colspan="4" class="text-center text-muted">No advance descriptions yet. Use "Add Advance Description" to create one.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </main>

        <?php include "./includes/footer.php"; ?>
    </div>

    <!-- Advance Description Modal -->
    <div class="modal fade" id="advanceModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form id="advanceForm">
                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title" id="modalTitle">Advance Description Form</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body row g-3">
                        <input type="hidden" name="bill_advance_id" id="bill_advance_id">
                        <input type="hidden" name="action" id="action" value="submit">

                        <!-- Description -->
                        <div class="col-12">
                            <label for="advance_description" style="font-weight:bold">Advance Description <small class="text-danger">*</small></label>
                            <input type="text" name="advance_description" id="advance_description" class="form-control" maxlength="255" autocomplete="off" required>
                        </div>

                        <!-- Status -->
                        <div class="col-12">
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
                $("#advanceTable tbody tr:not(.empty-row)").each(function() {
                    $(this).toggle($(this).text().toLowerCase().includes(search));
                });
            });

            // Reset modal for a new description
            $("[data-bs-target='#advanceModal']").on("click", function() {
                $("#advanceForm")[0].reset();
                $("#bill_advance_id").val("");
                $("#action").val("submit");
                $("#modalTitle").text("Add Advance Description");
                $("#is_active").prop("checked", true);
                $("#is_active_label").text("Active");
            });

            // Fetch a row for edit
            $(document).on("click", ".editBtn", function() {
                const bill_advance_id = $(this).data("id");
                $.ajax({
                    url: "",
                    type: "POST",
                    data: {
                        action: "fetch",
                        bill_advance_id: bill_advance_id
                    },
                    dataType: "json",
                    success: function(response) {
                        if (response.status === "success") {
                            const data = response.data;
                            $("#bill_advance_id").val(data.bill_advance_id || "");
                            $("#advance_description").val(data.advance_description || "");

                            const isActive = parseInt(data.is_active, 10) === 1;
                            $("#is_active").prop("checked", isActive);
                            $("#is_active_label").text(isActive ? "Active" : "Inactive");

                            $("#action").val("submit");
                            $("#modalTitle").text("Edit Advance Description");
                            new bootstrap.Modal(document.getElementById("advanceModal")).show();
                        } else {
                            Swal.fire("Error", response.message, "error");
                        }
                    },
                    error: function() {
                        Swal.fire("Error", "Error fetching advance description", "error");
                    }
                });
            });

            // Handle form submission (Save = insert, Update = edit)
            $("#advanceForm").on("submit", function(e) {
                e.preventDefault();

                const isUpdate = $("#bill_advance_id").val() !== "";
                const formData = $(this).serialize();

                Swal.fire({
                    title: isUpdate ? "Update this advance description?" : "Add this advance description?",
                    text: isUpdate ? "Bills already saved keep the wording they were saved with." : "It will be offered when entering the Advance on a bill.",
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

            // Handle delete
            $(document).on("click", ".deleteBtn", function() {
                const bill_advance_id = $(this).data("id");
                const name = $(this).data("name");

                Swal.fire({
                    title: "Delete advance description?",
                    text: `"${name}" will be deleted from the list. Bills already saved are not changed.`,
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
                            bill_advance_id: bill_advance_id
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
