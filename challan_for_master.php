<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

// Challan types that drive the core work order -> challan -> bill flow. Entries of these
// types can never be deleted, whether or not they are currently referenced.
$protected_challan_types = [
    'MATERIALS' => 'Materials',
    'GLASS'     => 'Glass',
    'SITE WORK' => 'Site Work',
];

function protected_delete_message($name, $type_label)
{
    return "\"{$name}\" is a {$type_label} entry. {$type_label} entries are linked to vital work "
        . "(work orders, challans and bills) and cannot be deleted.";
}

// Handle AJAX requests
if (isset($_POST['action'])) {
    header('Content-Type: application/json');

    // Insert or Update
    if ($_POST['action'] == 'submit') {
        $challan_for_id = isset($_POST['challan_for_id']) ? (int)$_POST['challan_for_id'] : 0;
        $challan_related_to = htmlspecialchars(trim($_POST['challan_related_to']));
        $challan_for = htmlspecialchars(trim($_POST['challan_for']));
        $short_form = htmlspecialchars(trim($_POST['short_form']));
        $top_display_note = htmlspecialchars(trim($_POST['top_display_note']));
        $default_unit = htmlspecialchars(trim($_POST['default_unit']));

        // Duplicate check on "Challan For" name
        if ($challan_for !== '') {
            $dupSql = "SELECT challan_for_id FROM challan_for_master WHERE challan_for = ? AND challan_for_id != ?";
            $dupStmt = $conn->prepare($dupSql);
            $dupStmt->bind_param("si", $challan_for, $challan_for_id);
            $dupStmt->execute();
            $dupResult = $dupStmt->get_result();
            if ($dupResult->num_rows > 0) {
                echo json_encode(['status' => 'error', 'message' => 'This "Challan For" entry already exists']);
                exit();
            }
        }

        // Duplicate check on "Short Form"
        if ($short_form !== '') {
            $dupSql2 = "SELECT challan_for_id FROM challan_for_master WHERE short_form = ? AND challan_for_id != ?";
            $dupStmt2 = $conn->prepare($dupSql2);
            $dupStmt2->bind_param("si", $short_form, $challan_for_id);
            $dupStmt2->execute();
            $dupResult2 = $dupStmt2->get_result();
            if ($dupResult2->num_rows > 0) {
                echo json_encode(['status' => 'error', 'message' => 'This "Short Form" is already used']);
                exit();
            }
        }

        // A protected entry's type can't be changed -- otherwise it could be switched to
        // OTHERS and then deleted, bypassing the protection above.
        if ($challan_for_id > 0) {
            $curStmt = $conn->prepare("SELECT challan_related_to FROM challan_for_master WHERE challan_for_id = ?");
            $curStmt->bind_param("i", $challan_for_id);
            $curStmt->execute();
            $curRow = $curStmt->get_result()->fetch_assoc();
            if ($curRow && isset($protected_challan_types[$curRow['challan_related_to']]) && $curRow['challan_related_to'] !== $challan_related_to) {
                $type_label = $protected_challan_types[$curRow['challan_related_to']];
                echo json_encode(['status' => 'error', 'message' => "The type of a {$type_label} entry cannot be changed, as it is linked to vital work (work orders, challans and bills)."]);
                exit();
            }
        }

        if ($challan_for_id > 0) {
            $sql = "UPDATE challan_for_master SET challan_related_to=?, challan_for=?, short_form=?, top_display_note=?, default_unit=? WHERE challan_for_id=?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("sssssi", $challan_related_to, $challan_for, $short_form, $top_display_note, $default_unit, $challan_for_id);
        } else {
            $sql = "INSERT INTO challan_for_master (challan_related_to, challan_for, short_form, top_display_note, default_unit) VALUES (?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("sssss", $challan_related_to, $challan_for, $short_form, $top_display_note, $default_unit);
        }

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => $challan_for_id > 0 ? 'Challan For updated successfully' : 'Challan For added successfully']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $stmt->error]);
        }
        exit();
    }

    // Fetch challan data
    if ($_POST['action'] == 'fetch') {
        $challan_for_id = (int)$_POST['challan_for_id'];
        $sql = "SELECT * FROM challan_for_master WHERE challan_for_id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $challan_for_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            $row = array_map(fn($v) => is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES | ENT_HTML5) : $v, $row);
            echo json_encode(['status' => 'success', 'data' => $row]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Entry not found']);
        }
        exit();
    }

    // Check whether an entry is deletable (used before showing the delete confirmation)
    if ($_POST['action'] == 'check_delete') {
        $challan_for_id = (int)$_POST['challan_for_id'];

        // Materials / Glass / Site Work entries are protected and cannot be deleted
        $typeCheckSql = "SELECT challan_related_to, challan_for FROM challan_for_master WHERE challan_for_id = ?";
        $typeCheckStmt = $conn->prepare($typeCheckSql);
        $typeCheckStmt->bind_param("i", $challan_for_id);
        $typeCheckStmt->execute();
        $typeRow = $typeCheckStmt->get_result()->fetch_assoc();
        if ($typeRow && isset($protected_challan_types[$typeRow['challan_related_to']])) {
            echo json_encode([
                'status' => 'success',
                'linked' => true,
                'protected' => true,
                'message' => protected_delete_message(htmlspecialchars_decode($typeRow['challan_for']), $protected_challan_types[$typeRow['challan_related_to']])
            ]);
            exit();
        }

        $dependent_tables = [
            'challans'              => 'challans',
            'billing_terms_master'  => 'billing terms',
        ];

        $linked = false;
        foreach ($dependent_tables as $table => $label) {
            $checkSql = "SELECT COUNT(*) AS cnt FROM {$table} WHERE challan_for_id = ?";
            $checkStmt = $conn->prepare($checkSql);
            $checkStmt->bind_param("i", $challan_for_id);
            $checkStmt->execute();
            $checkRow = $checkStmt->get_result()->fetch_assoc();
            if ($checkRow['cnt'] > 0) {
                $linked = true;
                break;
            }
        }

        echo json_encode(['status' => 'success', 'linked' => $linked, 'protected' => false]);
        exit();
    }

    // Delete challan
    if ($_POST['action'] == 'delete') {
        $challan_for_id = (int)$_POST['challan_for_id'];

        // Materials / Glass / Site Work entries are protected and cannot be deleted
        $typeCheckSql = "SELECT challan_related_to, challan_for FROM challan_for_master WHERE challan_for_id = ?";
        $typeCheckStmt = $conn->prepare($typeCheckSql);
        $typeCheckStmt->bind_param("i", $challan_for_id);
        $typeCheckStmt->execute();
        $typeRow = $typeCheckStmt->get_result()->fetch_assoc();
        if ($typeRow && isset($protected_challan_types[$typeRow['challan_related_to']])) {
            echo json_encode([
                'status' => 'error',
                'message' => protected_delete_message(htmlspecialchars_decode($typeRow['challan_for']), $protected_challan_types[$typeRow['challan_related_to']])
            ]);
            exit();
        }

        // Referential integrity check - block delete if this entry is used elsewhere
        $dependent_tables = [
            'challans'              => 'challans',
            'billing_terms_master'  => 'billing terms',
        ];

        foreach ($dependent_tables as $table => $label) {
            $checkSql = "SELECT COUNT(*) AS cnt FROM {$table} WHERE challan_for_id = ?";
            $checkStmt = $conn->prepare($checkSql);
            $checkStmt->bind_param("i", $challan_for_id);
            $checkStmt->execute();
            $checkRow = $checkStmt->get_result()->fetch_assoc();
            if ($checkRow['cnt'] > 0) {
                echo json_encode([
                    'status' => 'error',
                    'message' => "This entry cannot be deleted because it is linked to existing {$label}. Remove or reassign those records first."
                ]);
                exit();
            }
        }

        $sql = "DELETE FROM challan_for_master WHERE challan_for_id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $challan_for_id);

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'Entry deleted successfully']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error deleting entry: ' . $stmt->error]);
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
    <title>Challan For Master</title>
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
            min-width: 160px;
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
        #challanModal .modal-title {
            font-weight: 700;
        }

        /* Light row shading by "Challan Related To" category */
        tr.row-materials td {
            background-color: #f4fda75e !important;
        }
        tr.row-glass td {
            background-color: #b1c8fa5e !important;
        }
        tr.row-sitework td {
            background-color: #f3bbbb5e !important;
        }
        /* tr.row-others td {
            background-color: #a8a7a7 !important;
        } */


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
        #challanTable th,
        #challanTable td {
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
                            <input type="text" id="searchInput" class="form-control" placeholder="Search challan for...">
                        </div>
                        <button class="btn btn-success" style="white-space: nowrap;" data-bs-toggle="modal" data-bs-target="#challanModal"><i class="fa-solid fa-plus"></i> Add Challan For</button>
                    </div>
                </div>
            </div>

            <div class="app-content">
                <div class="container-fluid">
                    <div id="alertBox"></div>
                    <div class="table-responsive">
                        <table class="table table-bordered" id="challanTable">
                            <thead>
                                <tr>
                                    <!-- Inline styles applied directly to each TH element to bypass Bootstrap overrides -->
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-center text-uppercase">#</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Related To</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-center text-uppercase">Short Form</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Top Display Note</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-center text-uppercase">Unit</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Challan For</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-center text-uppercase"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $i = 0;
                                // challan_related_to enum('MATERIALS', 'SITE WORK', 'GLASS', 'OTHERS')
                                $result = $conn->query("SELECT * FROM challan_for_master ORDER BY FIELD(challan_related_to, 'MATERIALS', 'GLASS', 'OTHERS', 'SITE WORK'), challan_for ASC");
                                while ($row = $result->fetch_assoc()):
                                    $rowClass = '';
                                    switch ($row['challan_related_to']) {
                                        case 'MATERIALS':
                                            $rowClass = 'row-materials';
                                            break;
                                        case 'GLASS':
                                            $rowClass = 'row-glass';
                                            break;
                                        case 'SITE WORK':
                                            $rowClass = 'row-sitework';
                                            break;
                                        case 'OTHERS':
                                            $rowClass = 'row-others';
                                            break;
                                    }
                                ?>
                                    <?php $is_protected = isset($protected_challan_types[$row['challan_related_to']]); ?>
                                    <tr class="<?= $rowClass ?>">
                                        <td class="text-center"><?= ++$i ?></td>
                                        <td class="text-left" style="font-weight: 600 !important;"><?= htmlspecialchars_decode($row['challan_related_to'] ?? '') ?></td>
                                        <td class="text-center"><?= htmlspecialchars_decode($row['short_form'] ?? '') ?></td>
                                        <td class="text-left"><?= htmlspecialchars_decode($row['top_display_note'] ?? '') ?></td>
                                        <td class="text-center"><?= htmlspecialchars_decode($row['default_unit'] ?? '') ?></td>
                                        <td class="text-left"><?= htmlspecialchars_decode($row['challan_for'] ?? '') ?></td>
                                        <td class="actions text-center">
                                            <div class="dropdown">
                                                <button class="btn btn-sm btn-light" type="button" data-bs-toggle="dropdown" data-bs-strategy="fixed" data-bs-display="static" aria-expanded="false">
                                                    <i class="fa-solid fa-ellipsis-vertical"></i>
                                                </button>
                                                <ul class="dropdown-menu dropdown-menu-end">
                                                    <li>
                                                        <a class="dropdown-item editBtn" href="javascript:void(0);" data-id="<?= $row['challan_for_id'] ?>">
                                                            <i class="fa-solid fa-pen text-warning me-2"></i>Edit
                                                        </a>
                                                    </li>
                                                    <li>
                                                        <?php if ($is_protected): ?>
                                                            <a class="dropdown-item deleteBtn text-muted" href="javascript:void(0);" data-id="<?= $row['challan_for_id'] ?>" data-name="<?= htmlspecialchars($row['challan_for']) ?>" title="Linked to vital work - cannot be deleted">
                                                                <i class="fa-solid fa-lock text-secondary me-2"></i>Delete <small class="text-danger">(Protected)</small>
                                                            </a>
                                                        <?php else: ?>
                                                            <a class="dropdown-item deleteBtn" href="javascript:void(0);" data-id="<?= $row['challan_for_id'] ?>" data-name="<?= htmlspecialchars($row['challan_for']) ?>">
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

    <!-- Challan Modal -->
    <div class="modal fade" id="challanModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <form id="challanForm">
                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title" id="modalTitle">Challan For</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body row g-3">
                        <input type="hidden" name="challan_for_id" id="challan_for_id">
                        <input type="hidden" name="action" id="action" value="submit">
                        <div class="col-md-6">
                            <label style="font-weight:bold">Challan Related To <small class="text-danger">*</small></label>
                            <select name="challan_related_to" id="challan_related_to" class="form-select" style="width: 100%;" required>
                                <option value="">Select Option</option>
                                <option value="MATERIALS">Materials</option>
                                <option value="GLASS">Glass</option>
                                <option value="SITE WORK">Site Work</option>
                                <option value="OTHERS">Others</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label style="font-weight:bold">Challan For <small class="text-danger">*</small></label>
                            <input type="text" name="challan_for" id="challan_for" class="form-control" oninput="convert_data_to_upper(this);" required>
                            <small id="challan_for_exists_msg" class="text-danger d-none">Already exists</small>
                        </div>
                        <div class="col-md-4">
                            <label style="font-weight:bold">Short Form <small class="text-danger">*</small></label>
                            <input type="text" name="short_form" id="short_form" class="form-control" oninput="convert_data_to_upper(this);" required>
                            <small id="short_form_exists_msg" class="text-danger d-none">Already exists</small>
                        </div>
                        <div class="col-md-4">
                            <label style="font-weight:bold">Default Unit <small class="text-danger">*</small></label>
                            <input type="text" name="default_unit" id="default_unit" class="form-control" oninput="convert_data_to_upper(this);" required>
                        </div>
                        <div class="col-md-4">
                            <label style="font-weight:bold">Top Display Note <small class="text-danger">*</small></label>
                            <input type="text" name="top_display_note" id="top_display_note" class="form-control" required>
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

            // Live check: is this value already used for a given field? (debounced as the user types)
            function liveDuplicateCheck(inputSelector, field, msgSelector) {
                let timer = null;
                $(inputSelector).on("input", function() {
                    const value = $(this).val().trim();
                    const challan_for_id = $("#challan_for_id").val();

                    clearTimeout(timer);

                    if (value === "") {
                        $(msgSelector).addClass("d-none");
                        return;
                    }

                    timer = setTimeout(function() {
                        $.ajax({
                            url: "check_challan_for_exists.php",
                            type: "POST",
                            data: {
                                field: field,
                                value: value,
                                challan_for_id: challan_for_id
                            },
                            dataType: "json",
                            success: function(response) {
                                if (response.status === "success") {
                                    $(msgSelector).toggleClass("d-none", !response.exists);
                                }
                            }
                        });
                    }, 300);
                });
            }

            liveDuplicateCheck("#challan_for", "challan_for", "#challan_for_exists_msg");
            liveDuplicateCheck("#short_form", "short_form", "#short_form_exists_msg");

            // Search filter
            $("#searchInput").on("keyup", function() {
                const search = this.value.toLowerCase();
                $("#challanTable tbody tr").each(function() {
                    $(this).toggle($(this).text().toLowerCase().includes(search));
                });
            });

            // Reset modal for new entry
            $("[data-bs-target='#challanModal']").on("click", function() {
                $("#challanForm")[0].reset();
                $("#challan_for_id").val("");
                $("#action").val("submit");
                $("#modalTitle").text("Add Challan For");
                $("#challan_for_exists_msg").addClass("d-none");
                $("#short_form_exists_msg").addClass("d-none");
            });

            // Fetch entry data for edit
            $(document).on("click", ".editBtn", function() {
                const challan_for_id = $(this).data("id");
                $.ajax({
                    url: "",
                    type: "POST",
                    data: {
                        action: "fetch",
                        challan_for_id: challan_for_id
                    },
                    dataType: "json",
                    success: function(response) {
                        if (response.status === "success") {
                            const data = response.data;
                            $("#challan_for_id").val(data.challan_for_id || "");
                            $("#challan_related_to").val(data.challan_related_to || "");
                            $("#challan_for").val(data.challan_for || "");
                            $("#short_form").val(data.short_form || "");
                            $("#top_display_note").val(data.top_display_note || "");
                            $("#default_unit").val(data.default_unit || "");
                            $("#action").val("submit");
                            $("#modalTitle").text("Edit Challan For");
                            $("#challan_for_exists_msg").addClass("d-none");
                            $("#short_form_exists_msg").addClass("d-none");
                            new bootstrap.Modal(document.getElementById("challanModal")).show();
                        } else {
                            Swal.fire("Error", response.message, "error");
                        }
                    },
                    error: function() {
                        Swal.fire("Error", "Error fetching entry data", "error");
                    }
                });
            });

            // Handle form submission (Save = insert, Update = edit)
            $("#challanForm").on("submit", function(e) {
                e.preventDefault();

                const isUpdate = $("#challan_for_id").val() !== "";
                const formData = $(this).serialize();
                const challan_for = $("#challan_for").val().trim();
                const short_form = $("#short_form").val().trim();
                const challan_for_id = $("#challan_for_id").val();

                // Verify neither value is a duplicate before asking for confirmation
                $.when(
                    $.ajax({
                        url: "check_challan_for_exists.php",
                        type: "POST",
                        data: { field: "challan_for", value: challan_for, challan_for_id: challan_for_id },
                        dataType: "json"
                    }),
                    $.ajax({
                        url: "check_challan_for_exists.php",
                        type: "POST",
                        data: { field: "short_form", value: short_form, challan_for_id: challan_for_id },
                        dataType: "json"
                    })
                ).done(function(challanForResult, shortFormResult) {
                    const challanForExists = challanForResult[0].status === "success" && challanForResult[0].exists;
                    const shortFormExists = shortFormResult[0].status === "success" && shortFormResult[0].exists;

                    $("#challan_for_exists_msg").toggleClass("d-none", !challanForExists);
                    $("#short_form_exists_msg").toggleClass("d-none", !shortFormExists);

                    if (challanForExists || shortFormExists) {
                        if (challanForExists) {
                            $("#challan_for").trigger("focus");
                        } else {
                            $("#short_form").trigger("focus");
                        }
                        return;
                    }

                        Swal.fire({
                            title: isUpdate ? "Update this entry?" : "Add this entry?",
                            text: isUpdate ? "Changes will be saved to this challan entry." : "This will create a new challan entry.",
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
                }).fail(function() {
                    Swal.fire("Error", "Error validating entry", "error");
                });
            });

            // Handle delete: first check if the entry is protected or linked elsewhere,
            // then show either a "cannot delete" alert or a delete confirmation.
            $(document).on("click", ".deleteBtn", function() {
                const challan_for_id = $(this).data("id");
                const name = $(this).data("name");

                $.ajax({
                    url: "",
                    type: "POST",
                    data: {
                        action: "check_delete",
                        challan_for_id: challan_for_id
                    },
                    dataType: "json",
                    success: function(response) {
                        if (response.status !== "success") {
                            Swal.fire("Error", "Error checking entry references", "error");
                            return;
                        }

                        if (response.protected) {
                            Swal.fire({
                                title: "Protected entry",
                                text: response.message,
                                icon: "info",
                                confirmButtonText: "OK"
                            });
                            return;
                        }

                        if (response.linked) {
                            Swal.fire({
                                title: "Cannot delete",
                                text: `"${name}" is in use by existing challans or billing terms and cannot be deleted. Remove or reassign those references first.`,
                                icon: "error",
                                confirmButtonText: "OK"
                            });
                            return;
                        }

                        Swal.fire({
                            title: "Delete entry?",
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
                                    challan_for_id: challan_for_id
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
                        Swal.fire("Error", "Error checking entry references", "error");
                    }
                });
            });
        });
    </script>
</body>

</html>