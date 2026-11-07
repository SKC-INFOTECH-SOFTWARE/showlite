<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

// Handle AJAX requests
if (isset($_POST['action'])) {
    header('Content-Type: application/json');

    // Insert
    if ($_POST['action'] == 'insert') {
        $para_heading = htmlspecialchars_decode(trim($_POST['para_heading']));
        $para_details = trim($_POST['para_details'] ?? '');
        if (empty($para_details)) {
            echo json_encode(['status' => 'error', 'message' => 'Paragraph details cannot be empty']);
            exit();
        }

        $sql = "INSERT INTO quotation_long_sections (para_heading, para_details) VALUES (?, ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ss", $para_heading, $para_details);

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'Section added successfully']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $stmt->error]);
        }
        exit();
    }

    // Update
    if ($_POST['action'] == 'update') {
        $id = (int)$_POST['id'];
        $para_heading = htmlspecialchars_decode(trim($_POST['para_heading']));
        $para_details = trim($_POST['para_details'] ?? '');
        if (empty($para_details)) {
            echo json_encode(['status' => 'error', 'message' => 'Paragraph details cannot be empty']);
            exit();
        }

        $sql = "UPDATE quotation_long_sections SET para_heading=?, para_details=? WHERE Id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ssi", $para_heading, $para_details, $id);

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'Section updated successfully']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $stmt->error]);
        }
        exit();
    }

    // Fetch section data
    if ($_POST['action'] == 'fetch') {
        $id = (int)$_POST['id'];
        $sql = "SELECT Id, para_heading, para_details FROM quotation_long_sections WHERE Id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            echo json_encode(['status' => 'success', 'data' => $row]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Section not found']);
        }
        exit();
    }

    // Delete
    if ($_POST['action'] == 'delete') {
        $id = (int)$_POST['id'];
        $sql = "DELETE FROM quotation_long_sections WHERE Id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $id);

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'Section deleted successfully']);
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
    <title>Master > Quotation > Long Sections</title>
    <?php include "./plugins/header_links.php"; ?>
    <link href="https://cdn.jsdelivr.net/npm/quill@2.0.2/dist/quill.snow.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/quill@2.0.2/dist/quill.js"></script>
    <script src="./includes/common.js"></script>
    <style>
        .actions button {
            margin: 0;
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
        #sectionModal .modal-title {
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

        #sectionTable {
            table-layout: auto;
            width: 100%;
        }

        /* Enforce Top Alignment across all headers and cells */
        #sectionTable th,
        #sectionTable td {
            vertical-align: top !important;
            word-wrap: break-word;
            white-space: normal;
            text-align: left;
        }

        /* Adjust the Actions button to align with the first text line top margin */
        #sectionTable td.actions {
            width: 80px;
            min-width: 80px;
            white-space: nowrap;
            padding-top: 8px !important;
        }

        /* Prevent top margin gaps on HTML elements rendered from Quill editor in Paragraph Details */
        #sectionTable td:nth-child(2) > *:first-child {
            margin-top: 0 !important;
            padding-top: 0 !important;
        }
        #sectionTable td:nth-child(2) > *:last-child {
            margin-bottom: 0 !important;
            padding-bottom: 0 !important;
        }

        /* Specification Details 3-Line Clamp & Read More Styles */
        .spec-details-container {
            position: relative;
        }

        .spec-details-content.clamped {
            display: -webkit-box;
            -webkit-line-clamp: 3;
            -webkit-box-orient: vertical;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .toggle-read-more {
            display: inline-block;
            margin-top: 4px;
            color: #0d6efd;
            font-weight: 600;
            font-size: 13px;
            text-decoration: none;
            cursor: pointer;
        }

        .toggle-read-more:hover {
            text-decoration: underline;
            color: #0a58ca;
        }

        #para_heading {
            width: 100%;
        }
        #editor {
            height: 250px;
        }
        #para_details {
            display: none;
        }
        .ql-editor {
            font-size: 14px;
            text-align: left;
        }

        /* Distribute Quill Toolbar Items Across the Full Width */
        .ql-toolbar.ql-snow {
            display: flex !important;
            justify-content: space-between !important;
            align-items: center !important;
            flex-wrap: wrap !important;
        }

        /* Tighten Dropdown Pickers & Move Increase/Decrease Arrow Close to Text */
        .ql-snow .ql-picker.ql-size,
        .ql-snow .ql-picker.ql-header {
            width: auto !important;
            min-width: unset !important;
        }
        
        .ql-snow .ql-picker.ql-size .ql-picker-label,
        .ql-snow .ql-picker.ql-header .ql-picker-label {
            display: inline-flex !important;
            align-items: center !important;
            padding-left: 4px !important;
            padding-right: 18px !important; /* Space for arrow right beside text */
            position: relative !important;
            width: auto !important;
        }

        .ql-snow .ql-picker.ql-size .ql-picker-label::before,
        .ql-snow .ql-picker.ql-size .ql-picker-item::before {
            content: attr(data-value) !important;
        }

        .ql-snow .ql-picker.ql-size .ql-picker-label[data-value="14px"]::before {
            content: "14px" !important;
        }

        .ql-snow .ql-picker.ql-size svg,
        .ql-snow .ql-picker.ql-header svg {
            position: absolute !important;
            right: 2px !important;
            left: auto !important;
            top: 50% !important;
            transform: translateY(-50%) !important;
            margin: 0 !important;
        }

        #sectionTable td ol li[data-list="bullet"] {
            list-style-type: disc;
        }

        /* Custom Font Family Definitions for Quill Editor & Content Display */
        .ql-font-arial { font-family: Arial, sans-serif; }
        .ql-font-comic-sans { font-family: 'Comic Sans MS', cursive, sans-serif; }
        .ql-font-courier-new { font-family: 'Courier New', Courier, monospace; }
        .ql-font-georgia { font-family: Georgia, serif; }
        .ql-font-helvetica { font-family: Helvetica, Arial, sans-serif; }
        .ql-font-impact { font-family: Impact, Charcoal, sans-serif; }
        .ql-font-lucida { font-family: 'Lucida Console', Monaco, monospace; }
        .ql-font-tahoma { font-family: Tahoma, Geneva, sans-serif; }
        .ql-font-times-new-roman { font-family: 'Times New Roman', Times, serif; }
        .ql-font-trebuchet { font-family: 'Trebuchet MS', Helvetica, sans-serif; }
        .ql-font-verdana { font-family: Verdana, Geneva, sans-serif; }

        /* Display Font Names nicely in the Quill Font Picker Dropdown */
        .ql-snow .ql-picker.ql-font .ql-picker-label[data-value="arial"]::before,
        .ql-snow .ql-picker.ql-font .ql-picker-item[data-value="arial"]::before { content: "Arial"; font-family: Arial, sans-serif; }
        
        .ql-snow .ql-picker.ql-font .ql-picker-label[data-value="comic-sans"]::before,
        .ql-snow .ql-picker.ql-font .ql-picker-item[data-value="comic-sans"]::before { content: "Comic Sans"; font-family: 'Comic Sans MS', cursive, sans-serif; }

        .ql-snow .ql-picker.ql-font .ql-picker-label[data-value="courier-new"]::before,
        .ql-snow .ql-picker.ql-font .ql-picker-item[data-value="courier-new"]::before { content: "Courier New"; font-family: 'Courier New', Courier, monospace; }

        .ql-snow .ql-picker.ql-font .ql-picker-label[data-value="georgia"]::before,
        .ql-snow .ql-picker.ql-font .ql-picker-item[data-value="georgia"]::before { content: "Georgia"; font-family: Georgia, serif; }

        .ql-snow .ql-picker.ql-font .ql-picker-label[data-value="impact"]::before,
        .ql-snow .ql-picker.ql-font .ql-picker-item[data-value="impact"]::before { content: "Impact"; font-family: Impact, Charcoal, sans-serif; }

        .ql-snow .ql-picker.ql-font .ql-picker-label[data-value="lucida"]::before,
        .ql-snow .ql-picker.ql-font .ql-picker-item[data-value="lucida"]::before { content: "Lucida"; font-family: 'Lucida Console', Monaco, monospace; }

        .ql-snow .ql-picker.ql-font .ql-picker-label[data-value="tahoma"]::before,
        .ql-snow .ql-picker.ql-font .ql-picker-item[data-value="tahoma"]::before { content: "Tahoma"; font-family: Tahoma, Geneva, sans-serif; }

        .ql-snow .ql-picker.ql-font .ql-picker-label[data-value="times-new-roman"]::before,
        .ql-snow .ql-picker.ql-font .ql-picker-item[data-value="times-new-roman"]::before { content: "Times New Roman"; font-family: 'Times New Roman', Times, serif; }

        .ql-snow .ql-picker.ql-font .ql-picker-label[data-value="trebuchet"]::before,
        .ql-snow .ql-picker.ql-font .ql-picker-item[data-value="trebuchet"]::before { content: "Trebuchet MS"; font-family: 'Trebuchet MS', Helvetica, sans-serif; }

        .ql-snow .ql-picker.ql-font .ql-picker-label[data-value="verdana"]::before,
        .ql-snow .ql-picker.ql-font .ql-picker-item[data-value="verdana"]::before { content: "Verdana"; font-family: Verdana, Geneva, sans-serif; }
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
                            <input type="text" id="searchInput" class="form-control" placeholder="Search section...">
                        </div>
                        <button class="btn btn-success" id="addBtn" style="white-space: nowrap;"><i class="fa-solid fa-plus"></i> Add Section</button>
                    </div>
                </div>
            </div>
            <div class="app-content">
                <div class="container-fluid">
                    <div id="alertBox"></div>
                    <div class="table-responsive">
                        <table class="table table-bordered" id="sectionTable">
                            <thead>
                                <tr>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Specification Heading</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Specification Details</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="actions text-center text-uppercase"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $result = $conn->query("SELECT Id, para_heading, para_details FROM quotation_long_sections ORDER BY Id ASC");
                                while ($row = $result->fetch_assoc()): ?>
                                    <tr>
                                        <td><strong><?= htmlspecialchars_decode($row['para_heading']) ?></strong></td>
                                        <td>
                                            <div class="spec-details-container">
                                                <div class="spec-details-content clamped">
                                                    <?= $row['para_details'] ?>
                                                </div>
                                                <a href="javascript:void(0);" class="toggle-read-more" style="display: none;">Read More...</a>
                                            </div>
                                        </td>
                                        <td class="actions text-center">
                                            <div class="dropdown">
                                                <button class="btn btn-sm btn-light" type="button" data-bs-toggle="dropdown" data-bs-strategy="fixed" data-bs-display="static" aria-expanded="false">
                                                    <i class="fa-solid fa-ellipsis-vertical"></i>
                                                </button>
                                                <ul class="dropdown-menu dropdown-menu-end">
                                                    <li>
                                                        <a class="dropdown-item editBtn" href="javascript:void(0);" data-id="<?= $row['Id'] ?>">
                                                            <i class="fa-solid fa-pen text-warning me-2"></i>Edit
                                                        </a>
                                                    </li>
                                                    <li>
                                                        <a class="dropdown-item deleteBtn" href="javascript:void(0);" data-id="<?= $row['Id'] ?>">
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

    <!-- Section Modal -->
    <div class="modal fade" id="sectionModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <form id="sectionForm">
                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title" id="modalTitle">Add Section</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body row g-3">
                        <input type="hidden" name="id" id="id">
                        <input type="hidden" name="action" id="action" value="insert">
                        <div class="col-md-12">
                            <label style="font-weight:bold" class="mb-1">Paragraph Heading <small class="text-danger">*</small></label>
                            <input type="text" name="para_heading" id="para_heading" class="form-control" required>
                        </div>
                        <div class="col-md-12">
                            <label style="font-weight:bold" class="mb-1">Paragraph Details <small class="text-danger">*</small></label>
                            <div id="editor"></div>
                            <textarea name="para_details" id="para_details" required></textarea>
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
            // Function to check content height and toggle 'Read More' link
            function initReadMore() {
                $(".spec-details-container").each(function() {
                    const $container = $(this);
                    const $content = $container.find(".spec-details-content");
                    const $btn = $container.find(".toggle-read-more");

                    // Temporarily remove clamped class to measure full height vs line height
                    $content.removeClass("clamped");
                    const fullHeight = $content[0].scrollHeight;
                    $content.addClass("clamped");

                    // Check if content exceeds 3 lines height
                    if (fullHeight > $content.height() + 5) {
                        $btn.show();
                    } else {
                        $btn.hide();
                    }
                });
            }

            initReadMore();

            // Toggle Read More / Read Less click handler
            $(document).on("click", ".toggle-read-more", function() {
                const $btn = $(this);
                const $content = $btn.siblings(".spec-details-content");

                if ($content.hasClass("clamped")) {
                    $content.removeClass("clamped");
                    $btn.text("Read Less");
                } else {
                    $content.addClass("clamped");
                    $btn.text("Read More...");
                }
            });

            // Register Font Sizes as Inline Styles
            const SizeStyle = Quill.import('attributors/style/size');
            SizeStyle.whitelist = ['12px', '14px', '16px', '18px', '20px'];
            Quill.register(SizeStyle, true);

            // Register Custom Font Styles
            const Font = Quill.import('formats/font');
            Font.whitelist = [
                'sans-serif', 'serif', 'monospace',
                'arial', 'comic-sans', 'courier-new', 'georgia', 
                'impact', 'lucida', 'tahoma', 'times-new-roman', 
                'trebuchet', 'verdana'
            ];
            Quill.register(Font, true);

            var quill = new Quill('#editor', {
                theme: 'snow',
                modules: {
                    toolbar: [
                        [{ 'font': Font.whitelist }],
                        [{ 'size': ['12px', '14px', '16px', '18px', '20px'] }],
                        [{ 'header': [1, 2, 3, false] }],
                        ['bold', 'italic', 'underline', 'strike'],
                        [{ 'color': [] }, { 'background': [] }],
                        [{ 'script': 'sub'}, { 'script': 'super' }],
                        [{ 'list': 'ordered' }, { 'list': 'bullet' }],
                        [{ 'indent': '-1' }, { 'indent': '+1' }],
                        [{ 'align': [] }],
                        ['blockquote', 'code-block'],
                        ['clean']
                    ]
                },
                formats: [
                    'font', 'size', 'header', 'bold', 'italic', 'underline', 'strike',
                    'color', 'background', 'script', 'list', 'indent', 'align',
                    'blockquote', 'code-block'
                ],
                placeholder: 'Enter your paragraph details...'
            });

            function normalizeBulletList(html) {
                const parser = new DOMParser();
                const doc = parser.parseFromString(html, 'text/html');
                const bulletItems = doc.querySelectorAll('li[data-list="bullet"]');
                if (bulletItems.length > 0) {
                    const ul = document.createElement('ul');
                    bulletItems.forEach(item => {
                        const li = document.createElement('li');
                        li.innerHTML = item.innerHTML;
                        ul.appendChild(li);
                    });
                    const parentOl = bulletItems[0].closest('ol');
                    if (parentOl) {
                        parentOl.parentNode.replaceChild(ul, parentOl);
                    }
                    return doc.body.innerHTML;
                }
                return html;
            }

            quill.on('text-change', function() {
                let content = quill.root.innerHTML;
                content = normalizeBulletList(content);
                $('#para_details').val(content);
            });

            // Search filter
            $("#searchInput").on("keyup", function() {
                const search = this.value.toLowerCase();
                $("#sectionTable tbody tr").each(function() {
                    $(this).toggle($(this).text().toLowerCase().includes(search));
                });
            });

            // Add section modal setup
            $("#addBtn").on("click", function() {
                $("#sectionForm")[0].reset();
                quill.setContents([]);
                $("#id").val("");
                $("#para_details").val('');
                $("#action").val("insert");
                $("#modalTitle").text("Add Section");
                new bootstrap.Modal(document.getElementById("sectionModal")).show();
            });

            // Fetch section for edit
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
                            $("#id").val(data.Id || "");
                            $("#para_heading").val($("<textarea/>").html(data.para_heading || "").text());
                            const normalizedContent = normalizeBulletList(data.para_details || "");
                            quill.clipboard.dangerouslyPasteHTML(normalizedContent);
                            $("#para_details").val(normalizedContent);

                            $("#action").val("update");
                            $("#modalTitle").text("Edit Section");
                            new bootstrap.Modal(document.getElementById("sectionModal")).show();
                        } else {
                            Swal.fire("Error", response.message, "error");
                        }
                    },
                    error: function() {
                        Swal.fire("Error", "Error fetching section data", "error");
                    }
                });
            });

            // Form submission with SweetAlert
            $("#sectionForm").on("submit", function(e) {
                e.preventDefault();

                let content = quill.root.innerHTML;
                content = normalizeBulletList(content);
                $("#para_details").val(content);

                const isUpdate = $("#action").val() === "update";
                const formData = $(this).serialize();

                Swal.fire({
                    title: isUpdate ? "Update this section?" : "Add this section?",
                    text: isUpdate ? "Changes will be saved to this section record." : "This will create a new section record.",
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

            // Delete record with SweetAlert
            $(document).on("click", ".deleteBtn", function() {
                const id = $(this).data("id");

                Swal.fire({
                    title: "Delete section?",
                    text: "This section will be permanently deleted. This cannot be undone.",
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