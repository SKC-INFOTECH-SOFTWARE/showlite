<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

// Handle AJAX requests
if (isset($_POST['action'])) {
    header('Content-Type: application/json');

    // Insert
    if ($_POST['action'] == 'insert') {
        $client_id = (int)$_POST['client_id'];
        $site_name = htmlspecialchars(trim($_POST['site_name']));
        $site_address_line1 = htmlspecialchars(trim($_POST['site_address_line1']));
        $site_address_line2 = htmlspecialchars(trim($_POST['site_address_line2']));

        $sql = "INSERT INTO quotation_site_master (client_id, site_name, site_address_line1, site_address_line2) VALUES (?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("isss", $client_id, $site_name, $site_address_line1, $site_address_line2);

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'Site added successfully']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $stmt->error]);
        }
        exit();
    }

    // Update
    if ($_POST['action'] == 'update') {
        $site_id = (int)$_POST['site_id'];
        $client_id = (int)$_POST['client_id'];
        $site_name = htmlspecialchars(trim($_POST['site_name']));
        $site_address_line1 = htmlspecialchars(trim($_POST['site_address_line1']));
        $site_address_line2 = htmlspecialchars(trim($_POST['site_address_line2']));

        $sql = "UPDATE quotation_site_master SET client_id=?, site_name=?, site_address_line1=?, site_address_line2=? WHERE site_id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("isssi", $client_id, $site_name, $site_address_line1, $site_address_line2, $site_id);

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'Site updated successfully']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $stmt->error]);
        }
        exit();
    }

    // Fetch site data
    if ($_POST['action'] == 'fetch') {
        $site_id = (int)$_POST['site_id'];
        $sql = "SELECT site_id, client_id, site_name, site_address_line1, site_address_line2 FROM quotation_site_master WHERE site_id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $site_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            echo json_encode(['status' => 'success', 'data' => $row]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Site not found']);
        }
        exit();
    }

    // Delete
    if ($_POST['action'] == 'delete') {
        $site_id = (int)$_POST['site_id'];
        $sql = "DELETE FROM quotation_site_master WHERE site_id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $site_id);

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'Site deleted successfully']);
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
    <title>Site Master</title>
    <?php include "./plugins/header_links.php"; ?>
    <script src="./includes/common.js"></script>
    <style>
        .actions button {
            margin: 2px;
        }

        /* Force consistent vertical centering across all cells */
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

        /* ==========================================================================
           Redesigned Site Modal Styles (Matching Reference & site_master.php)
           ========================================================================== */
        #siteModal .modal-content {
            border-radius: 8px;
            border: none;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(0,0,0,0.15);
        }

        #siteModal .modal-header {
            background-color: #e3342f !important; /* Reference vibrant red header */
            padding: 14px 24px;
            border-bottom: none;
        }

        #siteModal .modal-title {
            font-weight: 600;
            font-size: 18px;
            color: #ffffff;
        }

        #siteModal .btn-close {
            filter: brightness(0) invert(1);
            opacity: 0.8;
        }

        #siteModal .btn-close:hover {
            opacity: 1;
        }

        #siteModal .modal-body {
            background-color: #ffffff;
            padding: 24px;
        }

        /* Spacing between rows */
        #siteModal .form-row {
            margin-bottom: 18px;
        }

        #siteModal .form-row:last-child {
            margin-bottom: 0;
        }

        /* Label Styles */
        #siteModal label {
            font-weight: 600 !important;
            font-size: 15px !important;
            color: #333333 !important;
            margin-bottom: 6px !important;
            display: inline-block;
        }

        /* Required Asterisk */
        #siteModal .req-star {
            color: #dc3545;
            margin-left: 2px;
        }

        /* General Input Styles */
        #siteModal .form-control,
        #siteModal .form-select {
            height: 42px;
            border-radius: 6px;
            border: 1px solid #dcdcdc;
            background-color: #ffffff;
            padding-left: 12px;
            padding-right: 12px;
            font-size: 14px;
            color: #333333;
            box-shadow: none;
        }

        #siteModal .form-control:focus,
        #siteModal .form-select:focus {
            border-color: #86b7fe;
            box-shadow: 0 0 0 0.25rem rgba(13, 110, 253, 0.15);
        }

        /* Textarea Specifics */
        #siteModal textarea.form-control {
            height: 65px !important;
            resize: vertical;
            padding-top: 8px;
            padding-bottom: 8px;
        }

        /* Footer Alignment & Custom Buttons */
        #siteModal .modal-footer {
            border-top: 1px solid #f0f0f0;
            padding: 16px 24px;
            justify-content: flex-end;
            gap: 8px;
        }

        #siteModal .btn-modal-cancel {
            background-color: #6c757d;
            color: #ffffff;
            border: none;
            border-radius: 6px;
            padding: 8px 20px;
            font-size: 14px;
            font-weight: 500;
        }

        #siteModal .btn-modal-save {
            background-color: #198754;
            color: #ffffff;
            border: none;
            border-radius: 6px;
            padding: 8px 22px;
            font-size: 14px;
            font-weight: 500;
        }

        #siteModal .btn-modal-cancel:hover {
            background-color: #5c636a;
            color: #ffffff;
        }

        #siteModal .btn-modal-save:hover {
            background-color: #157347;
            color: #ffffff;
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
                        <button class="btn btn-success" id="addBtn" style="white-space: nowrap;"><i class="fa-solid fa-plus"></i> Add Site</button>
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
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-center text-uppercase" width="5%">#</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Site Name</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Address Line 1</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Address Line 2</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Client Name</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-center text-uppercase" width="5%"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $i = 0;
                                $result = $conn->query("SELECT qsm.site_id, qsm.client_id, qcm.client_name, qsm.site_name, qsm.site_address_line1, qsm.site_address_line2 
                                                       FROM quotation_site_master qsm 
                                                       JOIN quotation_client_master qcm ON qsm.client_id = qcm.client_id 
                                                       ORDER BY qsm.site_id ASC");
                                while ($row = $result->fetch_assoc()): ?>
                                    <tr>
                                        <td class="text-center"><?= ++$i ?></td>
                                        <td style="font-weight: 600 !important;"><?= htmlspecialchars_decode($row['site_name']) ?></td>
                                        <td><?= htmlspecialchars_decode($row['site_address_line1']) ?></td>
                                        <td><?= htmlspecialchars_decode($row['site_address_line2']) ?></td>
                                        <td><?= htmlspecialchars_decode($row['client_name']) ?></td>
                                        <td class="actions text-center">
                                            <div class="dropdown">
                                                <button class="btn btn-sm btn-light" type="button" data-bs-toggle="dropdown" data-bs-strategy="fixed" data-bs-display="static" aria-expanded="false">
                                                    <i class="fa-solid fa-ellipsis-vertical"></i>
                                                </button>
                                                <ul class="dropdown-menu dropdown-menu-end">
                                                    <li>
                                                        <a class="dropdown-item editBtn" href="javascript:void(0);" data-id="<?= $row['site_id'] ?>">
                                                            <i class="fa-solid fa-pen text-warning me-2"></i>Edit
                                                        </a>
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
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <form id="siteForm">
                    <div class="modal-header">
                        <h5 class="modal-title" id="modalTitle">Add Site</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="site_id" id="site_id">
                        <input type="hidden" name="action" id="action" value="insert">

                        <!-- Row 1: Client & Site Name -->
                        <div class="row form-row">
                            <div class="col-md-6">
                                <label for="client_id">Client<span class="req-star">*</span></label>
                                <select name="client_id" id="client_id" class="form-select" required>
                                    <option value="">Select Client</option>
                                    <?php
                                    $client_result = $conn->query("SELECT client_id, client_name FROM quotation_client_master ORDER BY client_name ASC");
                                    while ($client = $client_result->fetch_assoc()): ?>
                                        <option value="<?= $client['client_id'] ?>"><?= htmlspecialchars_decode($client['client_name']) ?></option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label for="site_name">Site Name<span class="req-star">*</span></label>
                                <input type="text" name="site_name" id="site_name" class="form-control" required>
                            </div>
                        </div>

                        <!-- Row 2: Address Line 1 -->
                        <div class="row form-row">
                            <div class="col-12">
                                <label for="site_address_line1">Address Line 1</label>
                                <textarea name="site_address_line1" id="site_address_line1" class="form-control" maxlength="255"></textarea>
                            </div>
                        </div>

                        <!-- Row 3: Address Line 2 -->
                        <div class="row form-row">
                            <div class="col-12">
                                <label for="site_address_line2">Address Line 2</label>
                                <textarea name="site_address_line2" id="site_address_line2" class="form-control" maxlength="255"></textarea>
                            </div>
                        </div>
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
            // Search filter
            $("#searchInput").on("keyup", function() {
                const search = this.value.toLowerCase();
                $("#siteTable tbody tr").each(function() {
                    $(this).toggle($(this).text().toLowerCase().includes(search));
                });
            });

            // Add site
            $("#addBtn").on("click", function() {
                $("#siteForm")[0].reset();
                $("#site_id").val("");
                $("#action").val("insert");
                $("#modalTitle").text("Add Site");
                new bootstrap.Modal(document.getElementById("siteModal")).show();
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
                            $("#client_id").val(data.client_id || "");
                            $("#site_name").val(data.site_name || "");
                            $("#site_address_line1").val(data.site_address_line1 || "");
                            $("#site_address_line2").val(data.site_address_line2 || "");
                            $("#action").val("update");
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

            // Delete site with SweetAlert confirmation
            $(document).on("click", ".deleteBtn", function() {
                const site_id = $(this).data("id");
                const name = $(this).data("name") || "this site";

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
                            Swal.fire("Error", "Error deleting site", "error");
                        }
                    });
                });
            });

            // Handle site form submission with SweetAlert confirmation
            $("#siteForm").on("submit", function(e) {
                e.preventDefault();

                const isUpdate = $("#action").val() === "update";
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
        });
    </script>
</body>
</html>