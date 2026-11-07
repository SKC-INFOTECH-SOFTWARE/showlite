<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

// Billing terms whose "Challan For" is one of these challan types drive the core
// work order -> challan -> bill flow and can never be deleted (same rule as
// challan_for_master.php).
$protected_challan_types = [
    'MATERIALS' => 'Materials',
    'GLASS'     => 'Glass',
    'SITE WORK' => 'Site Work',
];

// Returns the challan_related_to type of a billing term's linked Challan For entry, or null.
function billing_term_challan_type($conn, $billing_terms_id)
{
    $stmt = $conn->prepare("SELECT cf.challan_related_to FROM billing_terms_master bt
        LEFT JOIN challan_for_master cf ON cf.challan_for_id = bt.challan_for_id
        WHERE bt.billing_terms_id = ?");
    $stmt->bind_param("i", $billing_terms_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row['challan_related_to'] ?? null;
}

function protected_delete_message($name, $type_label)
{
    return "\"{$name}\" is a {$type_label} billing term. It is linked to vital work "
        . "(work orders, challans and bills) and cannot be deleted.";
}

// Handle AJAX requests
if (isset($_POST['action'])) {
    header('Content-Type: application/json');

    // Update only -- new billing terms can't be added from this page; only edits are allowed.
    if ($_POST['action'] == 'submit') {
        $billing_terms_id = isset($_POST['billing_terms_id']) ? (int)$_POST['billing_terms_id'] : 0;
        if ($billing_terms_id <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'Adding new billing terms is not allowed.']);
            exit();
        }
        $billing_term = htmlspecialchars(trim($_POST['billing_term']));
        $short_form = htmlspecialchars(trim($_POST['short_form']));
        $description = htmlspecialchars(trim($_POST['description']));
        $challan_for_id = isset($_POST['challan_for_id']) && $_POST['challan_for_id'] !== '' ? (int)$_POST['challan_for_id'] : null;
        $display_order = isset($_POST['display_order']) && $_POST['display_order'] !== '' ? (int)$_POST['display_order'] : 0;
        $is_active = isset($_POST['is_active']) ? 1 : 0;

        // A protected term can't be moved to a non-protected Challan For -- otherwise it could
        // then be deleted, bypassing the protection.
        $current_type = billing_term_challan_type($conn, $billing_terms_id);
        if ($current_type !== null && isset($protected_challan_types[$current_type])) {
            $new_type = null;
            if ($challan_for_id !== null) {
                $typeStmt = $conn->prepare("SELECT challan_related_to FROM challan_for_master WHERE challan_for_id = ?");
                $typeStmt->bind_param("i", $challan_for_id);
                $typeStmt->execute();
                $new_type = $typeStmt->get_result()->fetch_assoc()['challan_related_to'] ?? null;
                $typeStmt->close();
            }
            if ($new_type === null || !isset($protected_challan_types[$new_type])) {
                $type_label = $protected_challan_types[$current_type];
                echo json_encode(['status' => 'error', 'message' => "This {$type_label} billing term is linked to vital work (work orders, challans and bills). Its Challan For can only be changed to another Materials, Glass or Site Work entry."]);
                exit();
            }
        }

        // Duplicate billing term check
        if ($billing_term !== '') {
            $dupSql = "SELECT billing_terms_id FROM billing_terms_master WHERE billing_term = ? AND billing_terms_id != ?";
            $dupStmt = $conn->prepare($dupSql);
            $dupStmt->bind_param("si", $billing_term, $billing_terms_id);
            $dupStmt->execute();
            $dupResult = $dupStmt->get_result();
            if ($dupResult->num_rows > 0) {
                echo json_encode(['status' => 'error', 'message' => 'This billing term already exists']);
                exit();
            }
        }

        $sql = "UPDATE billing_terms_master SET billing_term=?, short_form=?, description=?, challan_for_id=?, display_order=?, is_active=? WHERE billing_terms_id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sssiiii", $billing_term, $short_form, $description, $challan_for_id, $display_order, $is_active, $billing_terms_id);

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'Billing term updated successfully']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $stmt->error]);
        }
        exit();
    }

    // Fetch billing term data
    if ($_POST['action'] == 'fetch') {
        $billing_terms_id = (int)$_POST['billing_terms_id'];
        $sql = "SELECT `billing_terms_id`, `billing_term`, `short_form`, `description`, `is_active`, `challan_for_id`, `display_order`, `created_at`, `updated_at` FROM `billing_terms_master` WHERE billing_terms_id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $billing_terms_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            $row = array_map(fn($v) => is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES | ENT_HTML5) : $v, $row);
            echo json_encode(['status' => 'success', 'data' => $row]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Billing term not found']);
        }
        exit();
    }

    // Delete billing term. check_delete runs before the confirmation popup; delete re-runs
    // the same checks server-side before removing anything.
    if ($_POST['action'] == 'check_delete' || $_POST['action'] == 'delete') {
        $billing_terms_id = (int)$_POST['billing_terms_id'];
        $is_check = $_POST['action'] == 'check_delete';

        $nameStmt = $conn->prepare("SELECT billing_term FROM billing_terms_master WHERE billing_terms_id = ?");
        $nameStmt->bind_param("i", $billing_terms_id);
        $nameStmt->execute();
        $nameRow = $nameStmt->get_result()->fetch_assoc();
        $nameStmt->close();
        if (!$nameRow) {
            echo json_encode(['status' => 'error', 'message' => 'Billing term not found']);
            exit();
        }
        $name = htmlspecialchars_decode($nameRow['billing_term']);

        // Materials / Glass / Site Work billing terms are protected
        $type = billing_term_challan_type($conn, $billing_terms_id);
        if ($type !== null && isset($protected_challan_types[$type])) {
            $message = protected_delete_message($name, $protected_challan_types[$type]);
            echo json_encode($is_check
                ? ['status' => 'success', 'protected' => true, 'linked' => true, 'message' => $message]
                : ['status' => 'error', 'message' => $message]);
            exit();
        }

        // Any other term still can't be deleted while work orders or bills use it
        $dependent_tables = [
            'work_order_billing_terms'            => 'work orders',
            'bill_summary'                        => 'bills',
        ];
        foreach ($dependent_tables as $table => $label) {
            $checkStmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM {$table} WHERE billing_terms_id = ?");
            $checkStmt->bind_param("i", $billing_terms_id);
            $checkStmt->execute();
            $cnt = $checkStmt->get_result()->fetch_assoc()['cnt'];
            $checkStmt->close();
            if ($cnt > 0) {
                $message = "\"{$name}\" is in use by existing {$label} and cannot be deleted. Mark it Inactive instead to hide it from new work orders.";
                echo json_encode($is_check
                    ? ['status' => 'success', 'protected' => false, 'linked' => true, 'message' => $message]
                    : ['status' => 'error', 'message' => $message]);
                exit();
            }
        }

        if ($is_check) {
            echo json_encode(['status' => 'success', 'protected' => false, 'linked' => false]);
            exit();
        }

        $stmt = $conn->prepare("DELETE FROM billing_terms_master WHERE billing_terms_id = ?");
        $stmt->bind_param("i", $billing_terms_id);
        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'Billing term deleted successfully']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error deleting billing term: ' . $stmt->error]);
        }
        exit();
    }
}

// Fetch dropdown options for Challan For (used both in add/edit modal and to display label in table)
// Excludes SITE WORK entries per business rule (only MATERIALS, GLASS, OTHERS are billable challan types here)
$challanForOptions = [];
$challanForResult = $conn->query("SELECT `challan_for_id`, `challan_related_to`, `challan_for`, `short_form`, `top_display_note`, `default_unit`, `is_active`, `created_at`, `updated_at` FROM `challan_for_master` WHERE 1=1 ORDER BY challan_for_id, challan_related_to ASC, challan_for ASC");
while ($cf = $challanForResult->fetch_assoc()) {
    $challanForOptions[$cf['challan_for_id']] = $cf;
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Billing Terms Master</title>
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
        #billingModal .modal-title {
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
        #billingTable th,
        #billingTable td {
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
                            <input type="text" id="searchInput" class="form-control" placeholder="Search billing term...">
                        </div>                    </div>
                </div>
            </div>

            <div class="app-content">
                <div class="container-fluid">
                    <div id="alertBox"></div>
                    <div class="table-responsive">
                        <table class="table table-bordered" id="billingTable">
                            <thead>
                                <tr>
                                    <!-- Inline styles applied directly to each TH element to bypass Bootstrap overrides -->
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-center text-uppercase">#</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Billing Term</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Short Form</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Description</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Challan For <small class="text-danger" style="font-weight: 500 !important;">(E-way Billing Purpose)</small></th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-center text-uppercase">Display Order For Reports</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-center text-uppercase">Status</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-center text-uppercase" width="5%"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $i = 0;
                                $result = $conn->query("SELECT `billing_terms_id`, `billing_term`, `short_form`, `description`, `is_active`, `challan_for_id`, `display_order`, `created_at`, `updated_at` FROM `billing_terms_master` WHERE 1 ORDER BY display_order, billing_terms_id");
                                while ($row = $result->fetch_assoc()):
                                    $challanForLabel = '';
                                    $is_protected = false;
                                    if (!empty($row['challan_for_id']) && isset($challanForOptions[$row['challan_for_id']])) {
                                        $challanForLabel = $challanForOptions[$row['challan_for_id']]['challan_for'];
                                        $is_protected = isset($protected_challan_types[$challanForOptions[$row['challan_for_id']]['challan_related_to']]);
                                    }
                                ?>
                                    <tr>
                                        <td class="text-center "><?= ++$i ?></td>
                                        <td class="text-left" style="font-weight: 600 !important;"><?= htmlspecialchars_decode($row['billing_term']) ?></td>
                                        <td class=" "><?= htmlspecialchars_decode($row['short_form']) ?></td>
                                        <td class="text-left "><?= htmlspecialchars_decode($row['description']) ?></td>
                                        <?php
                                        $site_work_labels = ['ERECTION OF FRAMES', 'GLASS FIXING', 'COMPLETION'];
                                        $is_site_work_label = in_array(strtoupper(trim($challanForLabel)), $site_work_labels, true);
                                        ?>
                                        <td class="text-left" <?= $is_site_work_label ? 'style="color: #919191 !important;"' : '' ?>><?= htmlspecialchars_decode($challanForLabel) ?></td>
                                        <td class="text-center text-muted"><?= (int)$row['display_order'] ?></td>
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
                                                        <a class="dropdown-item editBtn" href="javascript:void(0);" data-id="<?= $row['billing_terms_id'] ?>">
                                                            <i class="fa-solid fa-pen text-warning me-2"></i>Edit
                                                        </a>
                                                    </li>
                                                    <li>
                                                        <?php if ($is_protected): ?>
                                                            <a class="dropdown-item deleteBtn text-muted" href="javascript:void(0);" data-id="<?= $row['billing_terms_id'] ?>" data-name="<?= htmlspecialchars($row['billing_term']) ?>" title="Linked to vital work - cannot be deleted">
                                                                <i class="fa-solid fa-lock text-secondary me-2"></i>Delete <small class="text-danger">(Protected)</small>
                                                            </a>
                                                        <?php else: ?>
                                                            <a class="dropdown-item deleteBtn" href="javascript:void(0);" data-id="<?= $row['billing_terms_id'] ?>" data-name="<?= htmlspecialchars($row['billing_term']) ?>">
                                                                <i class="fa-solid fa-trash text-danger me-2"></i>Delete
                                                            </a>
                                                        <?php endif; ?>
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

    <!-- Billing Modal -->
    <div class="modal fade" id="billingModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <form id="billingForm">
                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title" id="modalTitle">Billing Term Form</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body row g-3">
                        <input type="hidden" name="billing_terms_id" id="billing_terms_id">
                        <input type="hidden" name="action" id="action" value="submit">
                        <div class="col-md-6">
                            <label style="font-weight:bold">Billing Term <small class="text-danger">*</small></label>
                            <input type="text" name="billing_term" id="billing_term" class="form-control" oninput="convert_data_to_upper(this);" required>
                        </div>
                        <div class="col-md-6">
                            <label style="font-weight:bold">Short Form <small class="text-danger">*</small></label>
                            <input type="text" name="short_form" id="short_form" class="form-control" oninput="convert_data_to_upper(this);" required>
                        </div>
                        <div class="col-md-12">
                            <label style="font-weight:bold">Description <small class="text-danger">*</small></label>
                            <textarea name="description" id="description" class="form-control" required></textarea>
                        </div>
                        <div class="col-md-6">
                            <label style="font-weight:bold">Challan For</label>
                            <select name="challan_for_id" id="challan_for_id" class="form-select" style="width: 100%;">
                                <option value="">-- Select Challan For --</option>
                                <?php foreach ($challanForOptions as $cfId => $cf): ?>
                                    <option value="<?= $cfId ?>"><?= "(".htmlspecialchars_decode($cf['challan_related_to']).") " ?><?= htmlspecialchars_decode($cf['challan_for']) ?><?= $cf['short_form'] ? ' (' . htmlspecialchars_decode($cf['short_form']) . ')' : '' ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label style="font-weight:bold">Display Order For Reports</label>
                            <input type="number" name="display_order" id="display_order" class="form-control bg-light text-muted" value="0" readonly style="cursor: not-allowed;" title="Controls the left-to-right order this term's column appears in billing reports (lower first). Existing terms use 10, 20, 30... - use a value in between to insert a new one.">
                        </div>
                        <div class="col-md-3">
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
                $("#billingTable tbody tr").each(function() {
                    $(this).toggle($(this).text().toLowerCase().includes(search));
                });
            });

            // Fetch billing term data for edit
            $(document).on("click", ".editBtn", function() {
                const billing_terms_id = $(this).data("id");
                $.ajax({
                    url: "",
                    type: "POST",
                    data: {
                        action: "fetch",
                        billing_terms_id: billing_terms_id
                    },
                    dataType: "json",
                    success: function(response) {
                        if (response.status === "success") {
                            const data = response.data;
                            $("#billing_terms_id").val(data.billing_terms_id);
                            $("#billing_term").val(data.billing_term || "");
                            $("#short_form").val(data.short_form || "");
                            $("#description").val(data.description || "");
                            $("#challan_for_id").val(data.challan_for_id || "");
                            $("#display_order").val(data.display_order || "0");

                            const isActive = parseInt(data.is_active, 10) === 1;
                            $("#is_active").prop("checked", isActive);
                            $("#is_active_label").text(isActive ? "Active" : "Inactive");

                            $("#action").val("submit");
                            $("#modalTitle").text("Edit Billing Term");
                            new bootstrap.Modal(document.getElementById("billingModal")).show();
                        } else {
                            Swal.fire("Error", response.message, "error");
                        }
                    },
                    error: function() {
                        Swal.fire("Error", "Error fetching billing term data", "error");
                    }
                });
            });

            // Handle billing form submission (edit only)
            $("#billingForm").on("submit", function(e) {
                e.preventDefault();

                const formData = $(this).serialize();

                Swal.fire({
                    title: "Update this billing term?",
                    text: "Changes will be saved to this billing term.",
                    icon: "question",
                    showCancelButton: true,
                    reverseButtons: true,
                    confirmButtonText: "Yes, update",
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

            // Handle delete: first check if the billing term is protected or in use,
            // then show either an explanatory popup or a delete confirmation.
            $(document).on("click", ".deleteBtn", function() {
                const billing_terms_id = $(this).data("id");
                const name = $(this).data("name");

                $.ajax({
                    url: "",
                    type: "POST",
                    data: {
                        action: "check_delete",
                        billing_terms_id: billing_terms_id
                    },
                    dataType: "json",
                    success: function(response) {
                        if (response.status !== "success") {
                            Swal.fire("Error", response.message || "Error checking billing term references", "error");
                            return;
                        }

                        if (response.protected) {
                            Swal.fire({
                                title: "Protected billing term",
                                text: response.message,
                                icon: "info",
                                confirmButtonText: "OK"
                            });
                            return;
                        }

                        if (response.linked) {
                            Swal.fire({
                                title: "Cannot delete",
                                text: response.message,
                                icon: "error",
                                confirmButtonText: "OK"
                            });
                            return;
                        }

                        Swal.fire({
                            title: "Delete billing term?",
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
                                    billing_terms_id: billing_terms_id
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
                        Swal.fire("Error", "Error checking billing term references", "error");
                    }
                });
            });
        });
    </script>
</body>

</html>