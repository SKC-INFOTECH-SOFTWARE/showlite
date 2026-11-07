<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

// Handle AJAX requests
if (isset($_POST['action'])) {
    header('Content-Type: application/json');

    // Insert or Update
    if ($_POST['action'] == 'submit') {
        $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        $line_1 = htmlspecialchars(trim($_POST['line_1']));
        $line_2 = htmlspecialchars(trim($_POST['line_2']));
        $line_3 = htmlspecialchars(trim($_POST['line_3']));
        $header_for = htmlspecialchars(trim($_POST['header_for']));
        $is_active = isset($_POST['is_active']) ? 1 : 0;

        // Validate enum value
        if (!in_array($header_for, ['MATERIALS', 'SCRAP', 'GLASS', 'DIRECT'])) {
            echo json_encode(['status' => 'error', 'message' => 'Invalid Header For value']);
            exit();
        }

        if ($id <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'Invalid header id']);
            exit();
        }

        $sql = "UPDATE master_challan_table_header SET line_1=?, line_2=?, line_3=?, header_for=?, is_active=? WHERE id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ssssii", $line_1, $line_2, $line_3, $header_for, $is_active, $id);

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'Header updated successfully']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $stmt->error]);
        }
        exit();
    }

    // Fetch single record
    if ($_POST['action'] == 'fetch') {
        $id = (int)$_POST['id'];
        $sql = "SELECT * FROM master_challan_table_header WHERE id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            $row = array_map(fn($v) => is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES | ENT_HTML5) : $v, $row);
            echo json_encode(['status' => 'success', 'data' => $row]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Record not found']);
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
    <title>Challan Table Header Master</title>
    <?php include "./plugins/header_links.php"; ?>
    <script src="./includes/common.js"></script>
    <style>
        /* Custom outlined pill badges (matches client_master.php) */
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
        .badge-pill-materials {
            color: #0284c7;
            border-color: #7dd3fc;
            background-color: #f0f9ff;
        }
        .badge-pill-glass {
            color: #2563eb;
            border-color: #93c5fd;
            background-color: #eff6ff;
        }
        .badge-pill-scrap {
            color: #d97706;
            border-color: #fcd34d;
            background-color: #fffbeb;
        }
        .badge-pill-direct {
            color: #7c3aed;
            border-color: #c4b5fd;
            background-color: #f5f3ff;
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
                        <input type="text" id="searchInput" class="form-control" style="flex: 1; min-width: 0;" placeholder="Search header...">
                        <select id="filterHeaderFor" class="form-select" style="max-width: 200px;">
                            <option value="">All Types</option>
                            <option value="MATERIALS">MATERIALS</option>
                            <option value="GLASS">GLASS</option>
                            <option value="DIRECT">DIRECT (OTHERS)</option>
                            <option value="SCRAP">SCRAP</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="app-content">
                <div class="container-fluid">
                    <div id="alertBox"></div>
                    <div class="table-responsive">
                        <table class="table table-bordered" id="headerTable">
                            <thead>
                                <tr class="bg-primary text-white">
                                    <th class="text-center text-uppercase">#</th>
                                    <th class="text-uppercase">Line 1</th>
                                    <th class="text-uppercase">Line 2</th>
                                    <th class="text-uppercase">Line 3</th>
                                    <th class="text-center text-uppercase">Header For</th>
                                    <th class="text-center text-uppercase">Status</th>
                                    <th class="text-center text-uppercase"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $i = 0;
                                $result = $conn->query("SELECT * FROM master_challan_table_header ORDER BY header_for, id");
                                while ($row = $result->fetch_assoc()): ?>
                                    <tr data-header-for="<?= htmlspecialchars($row['header_for']) ?>">
                                        <td><?= ++$i ?></td>
                                        <td class="text-left"><?= htmlspecialchars_decode($row['line_1'] ?? '') ?></td>
                                        <td class="text-left"><?= htmlspecialchars_decode($row['line_2'] ?? '') ?></td>
                                        <td class="text-left"><?= htmlspecialchars_decode($row['line_3'] ?? '') ?></td>
                                        <td class="text-center">
                                            <?php
                                                $header_for_badge = [
                                                    'MATERIALS' => 'badge-pill-materials',
                                                    'GLASS'     => 'badge-pill-glass',
                                                    'SCRAP'     => 'badge-pill-scrap',
                                                    'DIRECT'    => 'badge-pill-direct',
                                                ][$row['header_for']] ?? 'badge-pill-direct';
                                            ?>
                                            <span class="badge-pill-custom <?= $header_for_badge ?>">
                                                <?= htmlspecialchars_decode($row['header_for'] ?? '') ?>
                                            </span>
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
                                                        <a class="dropdown-item editBtn" href="javascript:void(0);" data-id="<?= $row['id'] ?>">
                                                            <i class="fa-solid fa-pen text-warning me-2"></i>Edit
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

    <!-- Header Modal -->
    <div class="modal fade" id="headerModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form id="headerForm">
                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title" id="modalTitle">Edit Header</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body row g-3">
                        <input type="hidden" name="id" id="id">
                        <input type="hidden" name="action" id="action" value="submit">
                        <div class="col-md-12">
                            <label>Header For</label>
                            <select name="header_for" id="header_for" class="form-select" required>
                                <option value="">-- Select Type --</option>
                                <option value="MATERIALS">MATERIALS</option>
                                <option value="SCRAP">SCRAP</option>
                                <option value="GLASS">GLASS</option>
                                <option value="DIRECT">DIRECT</option>
                            </select>
                        </div>
                        <div class="col-md-12">
                            <label>Line 1</label>
                            <input type="text" name="line_1" id="line_1" class="form-control">
                        </div>
                        <div class="col-md-12">
                            <label>Line 2</label>
                            <input type="text" name="line_2" id="line_2" class="form-control">
                        </div>
                        <div class="col-md-12">
                            <label>Line 3</label>
                            <input type="text" name="line_3" id="line_3" class="form-control">
                        </div>
                        <div class="col-md-12">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="is_active" id="is_active" checked>
                                <label class="form-check-label" for="is_active">Active</label>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="submit" class="btn btn-success">Save</button>
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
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
                applyFilters();
            });

            // Header For filter
            $("#filterHeaderFor").on("change", function() {
                applyFilters();
            });

            function applyFilters() {
                const search = $("#searchInput").val().toLowerCase();
                const headerFor = $("#filterHeaderFor").val();

                $("#headerTable tbody tr").each(function() {
                    const matchesSearch = $(this).text().toLowerCase().includes(search);
                    const matchesType = headerFor === "" || $(this).data("header-for") === headerFor;
                    $(this).toggle(matchesSearch && matchesType);
                });
            }

            // Fetch header data for edit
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
                            $("#line_1").val(data.line_1 || "");
                            $("#line_2").val(data.line_2 || "");
                            $("#line_3").val(data.line_3 || "");
                            $("#header_for").val(data.header_for || "");
                            $("#is_active").prop("checked", parseInt(data.is_active) === 1);
                            $("#action").val("submit");
                            $("#modalTitle").text("Edit Header");
                            new bootstrap.Modal(document.getElementById("headerModal")).show();
                        } else {
                            Swal.fire("Error", response.message, "error");
                        }
                    },
                    error: function() {
                        Swal.fire("Error", "Error fetching header data", "error");
                    }
                });
            });

            // Handle header form submission (edit only)
            $("#headerForm").on("submit", function(e) {
                e.preventDefault();

                const formData = $(this).serialize() + "&is_active=" + ($("#is_active").is(":checked") ? 1 : 0);

                Swal.fire({
                    title: "Update this header?",
                    text: "Changes will be saved to this header's record.",
                    icon: "question",
                    showCancelButton: true,
                    confirmButtonText: "Yes, update",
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