<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

// Handle AJAX requests
if (isset($_POST['action'])) {
    header('Content-Type: application/json');

    // Insert
    if ($_POST['action'] == 'insert') {
        $qtn_msg = trim($_POST['qtn_msg'] ?? '');
        if (empty($qtn_msg)) {
            echo json_encode(['status' => 'error', 'message' => 'Quotation message cannot be empty']);
            exit();
        }

        $sql = "INSERT INTO quotation_msg_master (qtn_msg) VALUES (?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("s", $qtn_msg);

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'Quotation message added successfully']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $stmt->error]);
        }
        exit();
    }

    // Update
    if ($_POST['action'] == 'update') {
        $id = (int)$_POST['id'];
        $qtn_msg = trim($_POST['qtn_msg'] ?? '');
        if (empty($qtn_msg)) {
            echo json_encode(['status' => 'error', 'message' => 'Quotation message cannot be empty']);
            exit();
        }

        $sql = "UPDATE quotation_msg_master SET qtn_msg=? WHERE id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("si", $qtn_msg, $id);

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'Quotation message updated successfully']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $stmt->error]);
        }
        exit();
    }

    // Fetch quotation message data
    if ($_POST['action'] == 'fetch') {
        $id = (int)$_POST['id'];
        $sql = "SELECT id, qtn_msg FROM quotation_msg_master WHERE id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            echo json_encode(['status' => 'success', 'data' => $row]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Quotation message not found']);
        }
        exit();
    }

    // Delete
    if ($_POST['action'] == 'delete') {
        $id = (int)$_POST['id'];
        $sql = "DELETE FROM quotation_msg_master WHERE id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $id);

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'Quotation message deleted successfully']);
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
    <title>Master > Quotation > Message</title>
    <?php include "./plugins/header_links.php"; ?>
    <link href="https://cdn.jsdelivr.net/npm/quill@2.0.2/dist/quill.snow.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/quill@2.0.2/dist/quill.js"></script>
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
        #msgModal .modal-title {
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

        #msgTable {
            table-layout: auto;
            width: 100%;
        }
        #msgTable th,
        #msgTable td {
            vertical-align: middle;
            word-wrap: break-word;
            white-space: normal;
            text-align: left;
        }
        #msgTable .actions {
            width: 80px;
            min-width: 80px;
            white-space: nowrap;
        }
        #editor {
            height: 250px;
        }
        #qtn_msg {
            display: none; /* Hide textarea, used for form submission */
        }
        .ql-editor {
            font-size: 14px; /* Default font size for Quill content */
            text-align: left; /* Ensure left alignment in editor */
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

        #msgTable td ol li[data-list="bullet"] {
            list-style-type: disc; /* Force bullet style for li with data-list="bullet" */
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
                            <input type="text" id="searchInput" class="form-control" placeholder="Search message...">
                        </div>
                        <button class="btn btn-success" id="addBtn" style="white-space: nowrap;"><i class="fa-solid fa-plus"></i> Add Message</button>
                    </div>
                </div>
            </div>
            <div class="app-content">
                <div class="container-fluid">
                    <div id="alertBox"></div>
                    <div class="table-responsive">
                        <table class="table table-bordered" id="msgTable">
                            <thead>
                                <tr>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Message</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="actions text-center text-uppercase"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $result = $conn->query("SELECT id, qtn_msg FROM quotation_msg_master ORDER BY id ASC");
                                while ($row = $result->fetch_assoc()): ?>
                                    <tr>
                                        <td><?= $row['qtn_msg'] ?></td>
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
                                                        <a class="dropdown-item deleteBtn" href="javascript:void(0);" data-id="<?= $row['id'] ?>">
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

    <!-- Quotation Message Modal -->
    <div class="modal fade" id="msgModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <form id="msgForm">
                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title" id="modalTitle">Add Message</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body row g-3">
                        <input type="hidden" name="id" id="id">
                        <input type="hidden" name="action" id="action" value="insert">
                        <div class="col-md-12">
                            <label style="font-weight:bold" class="mb-1">Quotation Message <small class="text-danger">*</small></label>
                            <div id="editor"></div>
                            <textarea name="qtn_msg" id="qtn_msg" required></textarea>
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
                placeholder: 'Enter your message...'
            });

            // Normalize bullet list HTML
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

            // Sync Quill content with hidden textarea
            quill.on('text-change', function() {
                let content = quill.root.innerHTML;
                content = normalizeBulletList(content); // Normalize bullet lists
                $('#qtn_msg').val(content);
            });

            // Search filter
            $("#searchInput").on("keyup", function() {
                const search = this.value.toLowerCase();
                $("#msgTable tbody tr").each(function() {
                    $(this).toggle($(this).text().toLowerCase().includes(search));
                });
            });

            // Add message
            $("#addBtn").on("click", function() {
                $("#msgForm")[0].reset();
                quill.setContents([]); // Clear Quill content
                $("#qtn_msg").val(''); // Clear textarea
                $("#action").val("insert");
                $("#modalTitle").text("Add Message");
                new bootstrap.Modal(document.getElementById("msgModal")).show();
            });

            // Fetch message data for edit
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
                            const normalizedContent = normalizeBulletList(data.qtn_msg || "");
                            quill.clipboard.dangerouslyPasteHTML(normalizedContent); // Set Quill content
                            $("#qtn_msg").val(normalizedContent); // Sync textarea
                            $("#action").val("update");
                            $("#modalTitle").text("Edit Message");
                            new bootstrap.Modal(document.getElementById("msgModal")).show();
                        } else {
                            Swal.fire("Error", response.message, "error");
                        }
                    },
                    error: function() {
                        Swal.fire("Error", "Error fetching message data", "error");
                    }
                });
            });

            // Handle message form submission
            $("#msgForm").on("submit", function(e) {
                e.preventDefault();

                // Ensure Quill content is synced before submission
                let content = quill.root.innerHTML;
                content = normalizeBulletList(content);
                $("#qtn_msg").val(content);

                const isUpdate = $("#action").val() === "update";
                const formData = $(this).serialize();

                Swal.fire({
                    title: isUpdate ? "Update this quotation message?" : "Add this quotation message?",
                    text: isUpdate ? "Changes will be saved to this message." : "This will add a new quotation message.",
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

            // Delete message
            $(document).on("click", ".deleteBtn", function() {
                const id = $(this).data("id");

                Swal.fire({
                    title: "Delete quotation message?",
                    text: "This quotation message will be permanently deleted. This cannot be undone.",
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
                            Swal.fire("Error", "Error deleting message", "error");
                        }
                    });
                });
            });
        });
    </script>
</body>

</html>