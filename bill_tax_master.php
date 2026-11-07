<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

// Handle AJAX requests
if (isset($_POST['action'])) {
    header('Content-Type: application/json');

    // Insert or Update
    if ($_POST['action'] == 'submit') {
        $bill_header_tax_id = isset($_POST['bill_header_tax_id']) ? (int)$_POST['bill_header_tax_id'] : 0;
        $tax_head = htmlspecialchars(trim(strtoupper($_POST['tax_head'] ?? '')));
        $cgst = htmlspecialchars(trim($_POST['cgst'] ?? ''));
        $cgst_desc = htmlspecialchars(trim($_POST['cgst_desc'] ?? ''));
        $sgst = htmlspecialchars(trim($_POST['sgst'] ?? ''));
        $sgst_desc = htmlspecialchars(trim($_POST['sgst_desc'] ?? ''));
        $igst = htmlspecialchars(trim($_POST['igst'] ?? ''));
        $igst_desc = htmlspecialchars(trim($_POST['igst_desc'] ?? ''));
        $utgst = htmlspecialchars(trim($_POST['utgst'] ?? ''));
        $utgst_desc = htmlspecialchars(trim($_POST['utgst_desc'] ?? ''));
        $is_active = isset($_POST['is_active']) ? 1 : 0;

        // Duplicate tax head check
        if ($tax_head !== '') {
            $dupSql = "SELECT bill_header_tax_id FROM bill_header_tax_master WHERE tax_head = ? AND bill_header_tax_id != ?";
            $dupStmt = $conn->prepare($dupSql);
            $dupStmt->bind_param("si", $tax_head, $bill_header_tax_id);
            $dupStmt->execute();
            $dupResult = $dupStmt->get_result();
            if ($dupResult->num_rows > 0) {
                echo json_encode(['status' => 'error', 'message' => 'This tax header already exists']);
                exit();
            }
        }

        if ($bill_header_tax_id > 0) {
            $sql = "UPDATE bill_header_tax_master SET tax_head=?, cgst=?, cgst_desc=?, sgst=?, sgst_desc=?, igst=?, igst_desc=?, utgst=?, utgst_desc=?, is_active=? WHERE bill_header_tax_id=?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("sisisisisii", $tax_head, $cgst, $cgst_desc, $sgst, $sgst_desc, $igst, $igst_desc, $utgst, $utgst_desc, $is_active, $bill_header_tax_id);
        } else {
            $sql = "INSERT INTO bill_header_tax_master (tax_head, cgst, cgst_desc, sgst, sgst_desc, igst, igst_desc, utgst, utgst_desc, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("sisisisisi", $tax_head, $cgst, $cgst_desc, $sgst, $sgst_desc, $igst, $igst_desc, $utgst, $utgst_desc, $is_active);
        }

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => $bill_header_tax_id > 0 ? 'Tax header updated successfully' : 'Tax header added successfully']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $stmt->error]);
        }
        exit();
    }

    // Fetch tax header data
    if ($_POST['action'] == 'fetch') {
        $bill_header_tax_id = (int)$_POST['bill_header_tax_id'];
        $sql = "SELECT * FROM bill_header_tax_master WHERE bill_header_tax_id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $bill_header_tax_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            $row = array_map(fn($v) => is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES | ENT_HTML5) : $v, $row);
            echo json_encode(['status' => 'success', 'data' => $row]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Tax header not found']);
        }
        exit();
    }

    // Delete tax header
    if ($_POST['action'] == 'delete') {
        $bill_header_tax_id = (int)$_POST['bill_header_tax_id'];

        $sql = "DELETE FROM bill_header_tax_master WHERE bill_header_tax_id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $bill_header_tax_id);

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'Tax header deleted successfully']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error deleting tax header: ' . $stmt->error]);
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
    <title>Bill Tax Master</title>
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
        #taxModal .modal-title {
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
        #taxTable th,
        #taxTable td {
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
                            <input type="text" id="searchInput" class="form-control" placeholder="Search tax header...">
                        </div>
                        <button class="btn btn-success" style="white-space: nowrap;" data-bs-toggle="modal" data-bs-target="#taxModal"><i class="fa-solid fa-plus"></i> Add Tax Header</button>
                    </div>
                </div>
            </div>

            <div class="app-content">
                <div class="container-fluid">
                    <div id="alertBox"></div>
                    <div class="table-responsive">
                        <table class="table table-bordered" id="taxTable">
                            <thead>
                                <tr>
                                    <!-- Inline styles applied directly to each TH element to bypass Bootstrap overrides -->
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-center text-uppercase">#</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Tax Header</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-center text-uppercase">CGST %</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">CGST Desc.</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-center text-uppercase">SGST %</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">SGST Desc.</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-center text-uppercase">IGST %</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">IGST Desc.</th>
                                    <!-- <th class="text-center text-uppercase">UTGST</th> -->
                                    <!-- <th class="text-center text-uppercase">UTGST Desc</th> -->
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-center text-uppercase">Status</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-center text-uppercase" width="5%"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $i = 0;
                                $result = $conn->query("SELECT bill_header_tax_id, tax_head, cgst, cgst_desc, sgst, sgst_desc, igst, igst_desc, utgst, utgst_desc, is_active FROM bill_header_tax_master ORDER BY bill_header_tax_id DESC");
                                while ($row = $result->fetch_assoc()): ?>
                                    <tr>
                                        <td class="text-center"><?= ++$i ?></td>
                                        <td class="text-left" style="font-weight: 600 !important; white-space: pre-wrap;"><?= $row['tax_head'] ?></td>
                                        <td class="text-center"><?= htmlspecialchars_decode($row['cgst']) ?></td>
                                        <td class="text-left"><?= htmlspecialchars_decode($row['cgst_desc']) ?></td>
                                        <td class="text-center"><?= htmlspecialchars_decode($row['sgst']) ?></td>
                                        <td class="text-left"><?= htmlspecialchars_decode($row['sgst_desc']) ?></td>
                                        <td class="text-center"><?= htmlspecialchars_decode($row['igst']) ?></td>
                                        <td class="text-left"><?= htmlspecialchars_decode($row['igst_desc']) ?></td>
                                        <!-- <td class="text-center"><?= htmlspecialchars_decode($row['utgst']) ?></td> -->
                                        <!-- <td class="text-center"><?= htmlspecialchars_decode($row['utgst_desc']) ?></td> -->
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
                                                        <a class="dropdown-item editBtn" href="javascript:void(0);" data-id="<?= $row['bill_header_tax_id'] ?>">
                                                            <i class="fa-solid fa-pen text-warning me-2"></i>Edit
                                                        </a>
                                                    </li>
                                                    <li>
                                                        <a class="dropdown-item deleteBtn" href="javascript:void(0);" data-id="<?= $row['bill_header_tax_id'] ?>" data-name="<?= htmlspecialchars($row['tax_head']) ?>">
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

    <!-- Tax Modal -->
    <div class="modal fade" id="taxModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <form id="taxForm">
                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title" id="modalTitle">Add Tax Header</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body row g-3">
                        <input type="hidden" name="bill_header_tax_id" id="bill_header_tax_id">
                        <input type="hidden" name="action" id="action" value="submit">
                        <div class="col-md-12">
                            <label style="font-weight:bold">Tax Header <small class="text-danger">*</small></label>
                            <input type="text" name="tax_head" id="tax_head" class="form-control" oninput="convert_data_to_upper(this);" required>
                        </div>
                        <div class="col-md-6">
                            <label style="font-weight:bold">CGST %</label>
                            <input type="text" name="cgst" id="cgst" class="form-control">
                        </div>
                        <div class="col-md-6">
                            <label style="font-weight:bold">CGST Description</label>
                            <input type="text" name="cgst_desc" id="cgst_desc" class="form-control">
                        </div>
                        <div class="col-md-6">
                            <label style="font-weight:bold">SGST %</label>
                            <input type="text" name="sgst" id="sgst" class="form-control">
                        </div>
                        <div class="col-md-6">
                            <label style="font-weight:bold">SGST Description</label>
                            <input type="text" name="sgst_desc" id="sgst_desc" class="form-control">
                        </div>
                        <div class="col-md-6">
                            <label style="font-weight:bold">IGST %</label>
                            <input type="text" name="igst" id="igst" class="form-control">
                        </div>
                        <div class="col-md-6">
                            <label style="font-weight:bold">IGST Description</label>
                            <input type="text" name="igst_desc" id="igst_desc" class="form-control">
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
                $("#taxTable tbody tr").each(function() {
                    $(this).toggle($(this).text().toLowerCase().includes(search));
                });
            });

            // Reset modal for new tax header
            $("[data-bs-target='#taxModal']").on("click", function() {
                $("#taxForm")[0].reset();
                $("#bill_header_tax_id").val("");
                $("#action").val("submit");
                $("#is_active").prop("checked", true);
                $("#is_active_label").text("Active");
                $("#modalTitle").text("Add Tax Header");
            });

            // Fetch tax header data for edit
            $(document).on("click", ".editBtn", function() {
                const bill_header_tax_id = $(this).data("id");
                $.ajax({
                    url: "",
                    type: "POST",
                    data: {
                        action: "fetch",
                        bill_header_tax_id: bill_header_tax_id
                    },
                    dataType: "json",
                    success: function(response) {
                        if (response.status === "success") {
                            const data = response.data;
                            $("#bill_header_tax_id").val(data.bill_header_tax_id || "");
                            $("#tax_head").val(data.tax_head || "");
                            $("#cgst").val(data.cgst || "");
                            $("#cgst_desc").val(data.cgst_desc || "");
                            $("#sgst").val(data.sgst || "");
                            $("#sgst_desc").val(data.sgst_desc || "");
                            $("#igst").val(data.igst || "");
                            $("#igst_desc").val(data.igst_desc || "");

                            const isActive = parseInt(data.is_active, 10) === 1;
                            $("#is_active").prop("checked", isActive);
                            $("#is_active_label").text(isActive ? "Active" : "Inactive");

                            $("#action").val("submit");
                            $("#modalTitle").text("Edit Tax Header");
                            new bootstrap.Modal(document.getElementById("taxModal")).show();
                        } else {
                            Swal.fire("Error", response.message, "error");
                        }
                    },
                    error: function() {
                        Swal.fire("Error", "Error fetching tax header data", "error");
                    }
                });
            });

            // Handle tax header form submission (Save = insert, Update = edit)
            $("#taxForm").on("submit", function(e) {
                e.preventDefault();

                const isUpdate = $("#bill_header_tax_id").val() !== "";
                const formData = $(this).serialize();

                Swal.fire({
                    title: isUpdate ? "Update this tax header?" : "Add this tax header?",
                    text: isUpdate ? "Changes will be saved to this tax header." : "This will create a new tax header.",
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

            // Handle delete with SweetAlert confirmation
            $(document).on("click", ".deleteBtn", function() {
                const bill_header_tax_id = $(this).data("id");
                const name = $(this).data("name");

                Swal.fire({
                    title: "Delete tax header?",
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
                            bill_header_tax_id: bill_header_tax_id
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