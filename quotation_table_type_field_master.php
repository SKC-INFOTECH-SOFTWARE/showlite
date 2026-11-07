<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

// Define Upload Directory Path
$uploadDir = __DIR__ . '/uploads/quotation_table_type_field/';

// Helper function to handle image upload & validation
function handleImageUpload($file, $targetDir) {
    if (!isset($file) || $file['error'] !== UPLOAD_ERR_OK) {
        return ['status' => 'error', 'message' => 'File upload error.'];
    }

    // Ensure directory exists
    if (!file_exists($targetDir)) {
        mkdir($targetDir, 0777, true);
    }

    // Validate size (2MB max)
    if ($file['size'] > 2 * 1024 * 1024) {
        return ['status' => 'error', 'message' => 'Image size must be less than 2 MB.'];
    }

    // Validate extension
    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp'];
    if (!in_array($extension, $allowedExtensions)) {
        return ['status' => 'error', 'message' => 'Only JPG, JPEG, PNG, and WEBP files are allowed.'];
    }

    // Validate MIME type
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mimeType = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
    if (!in_array($mimeType, $allowedMimes)) {
        return ['status' => 'error', 'message' => 'Invalid image MIME type.'];
    }

    // Generate unique filename using uniqid()
    $newFilename = uniqid('img_') . '.' . $extension;
    $targetFilePath = $targetDir . $newFilename;

    if (move_uploaded_file($file['tmp_name'], $targetFilePath)) {
        return ['status' => 'success', 'filename' => $newFilename];
    } else {
        return ['status' => 'error', 'message' => 'Failed to save uploaded image.'];
    }
}

// Handle AJAX requests
if (isset($_POST['action'])) {
    header('Content-Type: application/json');

    // Insert
    if ($_POST['action'] == 'insert') {
        $type_details = trim($_POST['type_details'] ?? '');
        if (empty($type_details)) {
            echo json_encode(['status' => 'error', 'message' => 'Type details cannot be empty']);
            exit();
        }

        $imageFilename = null;

        // Handle Image Upload if provided
        if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            $uploadResult = handleImageUpload($_FILES['image'], $uploadDir);
            if ($uploadResult['status'] === 'error') {
                echo json_encode($uploadResult);
                exit();
            }
            $imageFilename = $uploadResult['filename'];
        }

        $sql = "INSERT INTO quotation_table_type_field_master (type_details, image) VALUES (?, ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ss", $type_details, $imageFilename);

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'Type field added successfully']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $stmt->error]);
        }
        exit();
    }

    // Update
    if ($_POST['action'] == 'update') {
        $id = (int)$_POST['id'];
        $type_details = trim($_POST['type_details'] ?? '');
        if (empty($type_details)) {
            echo json_encode(['status' => 'error', 'message' => 'Type details cannot be empty']);
            exit();
        }

        // Fetch current image from DB
        $stmtFetch = $conn->prepare("SELECT image FROM quotation_table_type_field_master WHERE id=?");
        $stmtFetch->bind_param("i", $id);
        $stmtFetch->execute();
        $currentImg = $stmtFetch->get_result()->fetch_assoc()['image'] ?? null;

        $newImageFilename = $currentImg;

        // Handle image replacement if a new image was uploaded
        if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            $uploadResult = handleImageUpload($_FILES['image'], $uploadDir);
            if ($uploadResult['status'] === 'error') {
                echo json_encode($uploadResult);
                exit();
            }

            // Remove old image file if present
            if ($currentImg && file_exists($uploadDir . $currentImg)) {
                @unlink($uploadDir . $currentImg);
            }

            $newImageFilename = $uploadResult['filename'];
        }

        $sql = "UPDATE quotation_table_type_field_master SET type_details=?, image=? WHERE id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ssi", $type_details, $newImageFilename, $id);

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'Type field updated successfully']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $stmt->error]);
        }
        exit();
    }

    // Fetch type field data
    if ($_POST['action'] == 'fetch') {
        $id = (int)$_POST['id'];
        $sql = "SELECT id, type_details, image FROM quotation_table_type_field_master WHERE id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            echo json_encode(['status' => 'success', 'data' => $row]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Type field not found']);
        }
        exit();
    }

    // Standalone Delete Image action
    if ($_POST['action'] == 'delete_image') {
        $id = (int)$_POST['id'];

        $stmt = $conn->prepare("SELECT image FROM quotation_table_type_field_master WHERE id=?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();

        if ($row && !empty($row['image'])) {
            $filePath = $uploadDir . $row['image'];
            if (file_exists($filePath)) {
                @unlink($filePath);
            }

            $updateStmt = $conn->prepare("UPDATE quotation_table_type_field_master SET image=NULL WHERE id=?");
            $updateStmt->bind_param("i", $id);
            if ($updateStmt->execute()) {
                echo json_encode(['status' => 'success', 'message' => 'Image deleted successfully']);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Error updating record: ' . $updateStmt->error]);
            }
        } else {
            echo json_encode(['status' => 'error', 'message' => 'No image found to delete']);
        }
        exit();
    }

    // Delete Record
    if ($_POST['action'] == 'delete') {
        $id = (int)$_POST['id'];

        // Get file name before deleting record
        $stmtImg = $conn->prepare("SELECT image FROM quotation_table_type_field_master WHERE id=?");
        $stmtImg->bind_param("i", $id);
        $stmtImg->execute();
        $resImg = $stmtImg->get_result()->fetch_assoc();

        if ($resImg && !empty($resImg['image'])) {
            $filePath = $uploadDir . $resImg['image'];
            if (file_exists($filePath)) {
                @unlink($filePath);
            }
        }

        $sql = "DELETE FROM quotation_table_type_field_master WHERE id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $id);

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'Type field deleted successfully']);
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
    <title>Master > Quotation > Type Field</title>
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
        #typeFieldModal .modal-title {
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

        #typeFieldTable {
            table-layout: auto;
            width: 100%;
        }
        #typeFieldTable th,
        #typeFieldTable td {
            vertical-align: middle;
            word-wrap: break-word;
            white-space: normal;
        }
        #typeFieldTable .actions {
            width: 110px;
            min-width: 110px;
            white-space: nowrap;
        }
        #editor {
            height: 250px;
        }
        #type_details {
            display: none;
        }

        /* Make type details editor bold by default */
        .ql-editor {
            font-size: 14px;
            text-align: left;
            font-weight: bold;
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

        #typeFieldTable td ol li[data-list="bullet"] {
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

        /* Clickable image hover state */
        .view-image {
            cursor: pointer;
            transition: transform 0.2s ease-in-out, opacity 0.2s ease-in-out;
        }
        .view-image:hover {
            transform: scale(1.05);
            opacity: 0.9;
        }

        /* Light Popup Theme with Square Dimensions */
        #imageViewerModal .modal-dialog {
            width: 550px;
            max-width: 90vw;
        }
        #imageViewerModal .modal-content {
            background-color: #ffffff !important;
            border-radius: 16px;
            border: 1px solid #dee2e6;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.15);
            width: 550px;
            height: 550px;
            max-width: 90vw;
            max-height: 90vw;
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }
        #imageViewerModal .modal-body {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            padding: 15px;
        }
        #popupProductName {
            width: 100%;
            text-align: center;
            font-weight: bold;
            color: #333;
            margin-bottom: 10px;
            max-height: 60px;
            overflow-y: auto;
        }
        #popupProductName p, #popupProductName h1, #popupProductName h2, #popupProductName h3 {
            margin-bottom: 0;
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
                            <input type="text" id="searchInput" class="form-control" placeholder="Search type field...">
                        </div>
                        <button class="btn btn-success" id="addBtn" style="white-space: nowrap;"><i class="fa-solid fa-plus"></i> Add Type Field</button>
                    </div>
                </div>
            </div>
            <div class="app-content">
                <div class="container-fluid">
                    <div id="alertBox"></div>
                    <div class="table-responsive">
                        <table class="table table-bordered" id="typeFieldTable">
                            <thead>
                                <tr>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Type Details</th>
                                    <th style="background-color: #cccccc !important; color: black !important; width: 140px;" class="text-uppercase text-center">Image</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="actions text-center text-uppercase" width="5%"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $result = $conn->query("SELECT id, type_details, image FROM quotation_table_type_field_master ORDER BY id ASC");
                                while ($row = $result->fetch_assoc()): ?>
                                    <tr data-id="<?= $row['id'] ?>">
                                        <!-- Render Type Details text in bold by default in the table cell -->
                                        <td class="text-left fw-bold type-details-cell"><?= $row['type_details'] ?></td>
                                        <td class="text-center align-middle" style="width: 140px;">
                                            <?php if (!empty($row['image']) && file_exists(__DIR__ . '/uploads/quotation_table_type_field/' . $row['image'])): ?>
                                                <img src="./uploads/quotation_table_type_field/<?= htmlspecialchars($row['image']) ?>" alt="Thumbnail" class="img-thumbnail border rounded view-image" style="width: 100px; height: 100px; object-fit: cover;" title="Click to view full image">
                                            <?php else: ?>
                                                <span class="text-muted small">No Image</span>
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

    <!-- Type Field Modal -->
    <div class="modal fade" id="typeFieldModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <form id="typeFieldForm" enctype="multipart/form-data">
                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title" id="modalTitle">Add Type Field</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body row g-3">
                        <input type="hidden" name="id" id="id">
                        <input type="hidden" name="action" id="action" value="insert">
                        <div class="col-md-12">
                            <label style="font-weight:bold" class="mb-1">Type Details <small class="text-danger">*</small></label>
                            <div id="editor"></div>
                            <textarea name="type_details" id="type_details" required></textarea>
                        </div>
                        <div class="col-md-12">
                            <label style="font-weight:bold" class="mb-1">Image <small class="text-muted">(JPG, JPEG, PNG, WEBP — Max 2MB)</small></label>
                            <input type="file" name="image" id="image" class="form-control" accept=".jpg,.jpeg,.png,.webp">
                            
                            <!-- Image Preview & Delete Container -->
                            <div id="imagePreviewContainer" class="mt-2 d-none align-items-center gap-3">
                                <img id="imagePreview" src="" alt="Preview" class="img-thumbnail border rounded view-image" style="width: 150px; height: 150px; object-fit: cover;" title="Click to view full image">
                                <button type="button" class="btn btn-sm btn-outline-danger" id="deleteImageBtn">
                                    <i class="fa-solid fa-trash me-1"></i> Delete Image
                                </button>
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

    <!-- Light Theme Square Image Viewer Modal -->
    <div class="modal fade" id="imageViewerModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header border-bottom py-2 px-3 bg-light">
                    <h5 class="modal-title fs-6 fw-bold text-dark mb-0"><i class="fa-regular fa-image me-2 text-primary"></i>Image Preview</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body text-center">
                    <!-- Product details name container inside popup -->
                    <div id="popupProductName"></div>
                    <div style="flex: 1; display: flex; align-items: center; justify-content: center; width: 100%; height: 100%; min-height: 0;">
                        <img id="fullImageViewer" src="" alt="Full View" class="img-fluid rounded border" style="max-width: 100%; max-height: 100%; object-fit: contain;">
                    </div>
                </div>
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
                placeholder: 'Enter type details...'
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
                $('#type_details').val(content);
            });

            // Open light square full image popup modal on image click showing product name
            $(document).on("click", ".view-image", function() {
                const src = $(this).attr("src");
                
                // Get the product details name from the closest row or form
                let productName = "";
                const row = $(this).closest("tr");
                if (row.length) {
                    productName = row.find(".type-details-cell").html();
                } else if ($("#editor .ql-editor").length) {
                    productName = $("#editor .ql-editor").html();
                }

                if (src) {
                    $("#fullImageViewer").attr("src", src);
                    $("#popupProductName").html(productName || "");
                    new bootstrap.Modal(document.getElementById("imageViewerModal")).show();
                }
            });

            // Search filter
            $("#searchInput").on("keyup", function() {
                const search = this.value.toLowerCase();
                $("#typeFieldTable tbody tr").each(function() {
                    $(this).toggle($(this).text().toLowerCase().includes(search));
                });
            });

            // Reset modal for new type field
            $("#addBtn").on("click", function() {
                $("#typeFieldForm")[0].reset();
                quill.setContents([]);
                $("#id").val("");
                $("#type_details").val('');
                $("#action").val("insert");
                $("#modalTitle").text("Add Type Field");

                // Reset preview
                $("#imagePreviewContainer").addClass("d-none").removeClass("d-flex");
                $("#imagePreview").attr("src", "");

                new bootstrap.Modal(document.getElementById("typeFieldModal")).show();
            });

            // Live client-side preview on file select
            $("#image").on("change", function() {
                const file = this.files[0];
                if (file) {
                    const reader = new FileReader();
                    reader.onload = function(e) {
                        $("#imagePreview").attr("src", e.target.result);
                        $("#imagePreviewContainer").removeClass("d-none").addClass("d-flex");
                    };
                    reader.readAsDataURL(file);
                }
            });

            // Fetch type field data for edit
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
                            const normalizedContent = normalizeBulletList(data.type_details || "");
                            quill.clipboard.dangerouslyPasteHTML(normalizedContent);
                            $("#type_details").val(normalizedContent);

                            $("#action").val("update");
                            $("#modalTitle").text("Edit Type Field");

                            // Reset file input
                            $("#image").val("");

                            // Show current image preview if available
                            if (data.image) {
                                $("#imagePreview").attr("src", "./uploads/quotation_table_type_field/" + data.image);
                                $("#imagePreviewContainer").removeClass("d-none").addClass("d-flex");
                            } else {
                                $("#imagePreviewContainer").addClass("d-none").removeClass("d-flex");
                                $("#imagePreview").attr("src", "");
                            }

                            new bootstrap.Modal(document.getElementById("typeFieldModal")).show();
                        } else {
                            Swal.fire("Error", response.message, "error");
                        }
                    },
                    error: function() {
                        Swal.fire("Error", "Error fetching type field data", "error");
                    }
                });
            });

            // Standalone Delete Image AJAX Handler
            $("#deleteImageBtn").on("click", function() {
                const id = $("#id").val();

                // If editing an existing record that has an image saved in database
                if (id) {
                    Swal.fire({
                        title: "Delete image?",
                        text: "This image file will be permanently removed.",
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
                                action: "delete_image",
                                id: id
                            },
                            dataType: "json",
                            success: function(response) {
                                if (response.status === "success") {
                                    $("#imagePreviewContainer").addClass("d-none").removeClass("d-flex");
                                    $("#imagePreview").attr("src", "");
                                    $("#image").val("");
                                    Swal.fire({
                                        title: "Deleted",
                                        text: response.message,
                                        icon: "success",
                                        timer: 1200,
                                        showConfirmButton: false
                                    });
                                } else {
                                    Swal.fire("Error", response.message, "error");
                                }
                            },
                            error: function() {
                                Swal.fire("Error", "Error processing image deletion", "error");
                            }
                        });
                    });
                } else {
                    // Just clearing selected preview in Add mode
                    $("#image").val("");
                    $("#imagePreviewContainer").addClass("d-none").removeClass("d-flex");
                    $("#imagePreview").attr("src", "");
                }
            });

            // Handle type field form submission (FormData for file upload)
            $("#typeFieldForm").on("submit", function(e) {
                e.preventDefault();

                let content = quill.root.innerHTML;
                content = normalizeBulletList(content);
                $("#type_details").val(content);

                const isUpdate = $("#action").val() === "update";
                const formData = new FormData(this);

                Swal.fire({
                    title: isUpdate ? "Update this type field?" : "Add this type field?",
                    text: isUpdate ? "Changes will be saved to this type field record." : "This will create a new type field record.",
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
                        processData: false,
                        contentType: false,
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

                Swal.fire({
                    title: "Delete type field?",
                    text: "This type field will be permanently deleted. This cannot be undone.",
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