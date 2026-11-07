<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

// Check database connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Session messages
$alert_message = '';
$alert_type = '';
if (isset($_SESSION['alert_message'])) {
    $alert_message = htmlspecialchars($_SESSION['alert_message']);
    $alert_type = $_SESSION['alert_type'];
    unset($_SESSION['alert_message'], $_SESSION['alert_type']);
}

// Some quotation_long_sections rows were saved double-escaped in the past (e.g. "&amp;"
// stored literally instead of "&"), which then re-escapes to "&amp;amp;" and displays
// as the raw text "&amp;" once rendered. Repeatedly decode until the string stops
// changing so both single- and double-escaped legacy data render correctly.
function fully_decode_entities($text) {
    $text = (string)$text;
    do {
        $decoded = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
        if ($decoded === $text) break;
        $text = $decoded;
    } while (true);
    return $text;
}

$descriptions = [];
$query = "SELECT `id`, `para_heading`, `para_details` FROM quotation_long_sections ORDER BY id ASC";
$result = mysqli_query($conn, $query);
while ($row = mysqli_fetch_assoc($result)) {
    $descriptions[] = $row;
}
?>

<!doctype html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>Choose Quotation Description</title>
    <?php include "./plugins/header_links.php"; ?>
    <style>
        body { margin: 0; }
        .card-body { padding: 10px !important; }
        .app-content { padding: 5px !important; }
        h5 { font-size: 14px !important; margin: 0 0 2px 0 !important; font-weight: 700 !important; }

        .action-btn {
            font-size: 13px !important;
            padding: 6px 16px !important;
            border: none !important;
            border-radius: 5px !important;
            cursor: pointer !important;
            display: inline-flex !important;
            align-items: center !important;
            gap: 6px !important;
        }
        .btn-success.action-btn { background-color: rgb(0, 185, 62) !important; color: white !important; box-shadow: 0 2px 4px rgba(0, 0, 0, 0.35) !important; }
        .btn-success.action-btn:hover { background-color: rgb(2, 126, 53) !important; color: white !important; }
        .btn-success.action-btn:disabled { background-color: #9ec9ab !important; color: #eee !important; cursor: not-allowed !important; box-shadow: none !important; }

        .form-footer-actions {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            position: sticky;
            bottom: 0;
            z-index: 30;
            background-color: #fff !important;
            padding: 8px 4px 2px 4px !important;
            border-top: 1px solid #e5e7eb;
            margin: 8px 0 0 0;
        }

        .description-picker-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 8px;
            padding: 0 0 8px 0;
            margin-bottom: 8px;
            border-bottom: 1px solid #eee;
        }
        .description-picker-header p {
            font-size: 12px;
            color: #777;
            margin: 0;
        }
        .select-all-toggle {
            font-size: 12px;
            font-weight: 600;
            color: #357ddc;
            cursor: pointer;
            user-select: none;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        .select-all-toggle:hover { text-decoration: underline; }

        #selectionCount {
            font-size: 11px;
            font-weight: 700;
            color: #14803c;
            background-color: #d4f4dd;
            border: 1px solid #57c584;
            border-radius: 4px;
            padding: 2px 8px;
        }

        .description-picker-list {
            list-style: none;
            margin: 0;
            padding: 0;
            border: 1px solid #dee2e6;
            border-radius: 6px;
            overflow: hidden;
        }
        .description-picker-item {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 7px 12px;
            border-bottom: 1px solid #eee;
            background-color: #fff;
            transition: background-color 0.15s ease;
        }
        .description-picker-item:last-child { border-bottom: none; }
        .description-picker-item:hover { background-color: #f8f9fa; }
        .description-picker-item.is-checked {
            background-color: #eafaf0;
        }
        .description-picker-item input[type="checkbox"] {
            width: 15px !important;
            height: 15px !important;
            flex-shrink: 0;
            cursor: pointer;
        }
        .description-picker-item label {
            font-size: 12.5px;
            font-weight: 600;
            color: #333;
            cursor: pointer;
            margin: 0;
            flex: 1 1 auto;
            line-height: 1.3;
        }
        .drag-handle {
            cursor: grab;
            color: #adb5bd;
            flex-shrink: 0;
            padding: 0 2px;
            font-size: 13px;
            user-select: none;
        }
        .drag-handle:active { cursor: grabbing; }
        .description-picker-item.is-dragging { opacity: 0.45; }
        .description-picker-list.is-dragover { border-color: #357ddc; }
        .description-picker-empty {
            padding: 20px;
            text-align: center;
            color: #888;
            font-size: 13px;
        }
    </style>
</head>
<body class="layout-fixed sidebar-expand-lg sidebar-mini bg-body-tertiary">
    <div class="app-wrapper">
        <?php include "./includes/sidebar.php"; ?>
        <?php include "./includes/navbar.php"; ?>
        <main class="app-main">
            <div class="app-content">
                <div class="container-fluid">
                    <div class="row">
                        <div class="col-12">
                            <?php if ($alert_message): ?>
                                <div class="alert alert-<?php echo $alert_type; ?> alert-dismissible fade show" role="alert">
                                    <?php echo $alert_message; ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                                </div>
                            <?php endif; ?>
                            <div class="card">
                                <div class="card-body">
                                    <form id="quotationForm" method="GET" action="create_long_quotation.php">
                                        <input type="hidden" id="selected_ids" name="selected_ids" value="">

                                        <h5>Choose Quotation Description</h5>
                                        <div class="description-picker-header">
                                            <p>Select sections to pre-fill in the quotation form.</p>
                                            <div class="d-flex align-items-center gap-3">
                                                <span class="select-all-toggle" id="selectAllToggle"><i class="fa-solid fa-square-check"></i> Select All</span>
                                                <span id="selectionCount">0 selected</span>
                                            </div>
                                        </div>

                                        <ul class="description-picker-list" id="descriptionList">
                                            <?php if (empty($descriptions)): ?>
                                                <li class="description-picker-empty">No quotation descriptions have been set up yet. You can still continue and add them directly in the next step.</li>
                                            <?php else: ?>
                                                <?php foreach ($descriptions as $row): ?>
                                                    <?php $heading_clean = fully_decode_entities($row['para_heading']); ?>
                                                    <li class="description-picker-item">
                                                        <span class="drag-handle" title="Drag to reorder"><i class="fa-solid fa-grip-vertical"></i></span>
                                                        <input type="checkbox" class="para-checkbox" id="para_<?php echo (int)$row['id']; ?>" name="para_heading_id[]" value="<?php echo (int)$row['id']; ?>">
                                                        <label for="para_<?php echo (int)$row['id']; ?>"><?php echo htmlspecialchars($heading_clean); ?></label>
                                                    </li>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </ul>

                                        <div class="form-footer-actions">
                                            <a href="choose_quotation.php" class="btn btn-secondary action-btn"><i class="fa-solid fa-arrow-left"></i> Back</a>
                                            <button type="submit" name="submit" class="btn btn-success action-btn"><i class="fa-solid fa-arrow-right"></i> Next</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
    <?php include "./plugins/footer_links.php"; ?>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            setTimeout(function() {
                document.querySelectorAll('.alert').forEach(alert => alert.classList.remove('show'));
            }, 5000);

            var checkboxes = document.querySelectorAll('.para-checkbox');
            var selectAllToggle = document.getElementById('selectAllToggle');
            var selectionCount = document.getElementById('selectionCount');
            var selectedIdsInput = document.getElementById('selected_ids');

            function updateSelectedIds() {
                var currentCheckboxes = document.querySelectorAll('.para-checkbox');
                var selectedIds = [];
                currentCheckboxes.forEach(function(checkbox) {
                    checkbox.closest('.description-picker-item').classList.toggle('is-checked', checkbox.checked);
                    if (checkbox.checked) selectedIds.push(checkbox.value);
                });
                selectedIdsInput.value = JSON.stringify(selectedIds);
                selectionCount.textContent = selectedIds.length + ' selected';

                var allChecked = currentCheckboxes.length > 0 && selectedIds.length === currentCheckboxes.length;
                selectAllToggle.innerHTML = allChecked
                    ? '<i class="fa-regular fa-square"></i> Deselect All'
                    : '<i class="fa-solid fa-square-check"></i> Select All';
            }

            checkboxes.forEach(function(checkbox) {
                checkbox.addEventListener('change', updateSelectedIds);
            });

            selectAllToggle.addEventListener('click', function() {
                var currentCheckboxes = document.querySelectorAll('.para-checkbox');
                var allChecked = currentCheckboxes.length > 0 && Array.from(currentCheckboxes).every(cb => cb.checked);
                currentCheckboxes.forEach(function(checkbox) {
                    checkbox.checked = !allChecked;
                });
                updateSelectedIds();
            });

            var descriptionList = document.getElementById('descriptionList');

            if (descriptionList && window.Sortable) {
                new Sortable(descriptionList, {
                    handle: '.drag-handle',
                    animation: 150,
                    ghostClass: 'is-dragging',
                    onEnd: function() {
                        updateSelectedIds();
                    }
                });
            }

            document.getElementById('quotationForm').addEventListener('submit', updateSelectedIds);

            updateSelectedIds();
        });
    </script>
</body>
</html>
