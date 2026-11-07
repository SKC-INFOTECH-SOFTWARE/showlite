<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

// Handle AJAX requests
if (isset($_POST['action'])) {
    header('Content-Type: application/json');

    // Update
    if ($_POST['action'] == 'submit') {
        $challan_notes_id = (int)$_POST['challan_notes_id'];
        $bold = isset($_POST['bold']) ? 1 : 0;
        $italic = isset($_POST['italic']) ? 1 : 0;
        $underline = isset($_POST['underline']) ? 1 : 0;
        $note = htmlspecialchars(trim($_POST['note']));

        $sql = "UPDATE challan_notes_master SET note=?, bold=?, italic=?, underline=? WHERE challan_notes_id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("siiii", $note, $bold, $italic, $underline, $challan_notes_id);

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'Challan note updated successfully']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $stmt->error]);
        }
        exit();
    }

    // Fetch challan note data
    if ($_POST['action'] == 'fetch') {
        $challan_notes_id = (int)$_POST['challan_notes_id'];
        $sql = "SELECT challan_notes_id, line_no, note, bold, italic, underline FROM challan_notes_master WHERE challan_notes_id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $challan_notes_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            // Ensure boolean values are properly formatted
            $row['bold'] = (bool)$row['bold'];
            $row['italic'] = (bool)$row['italic'];
            $row['underline'] = (bool)$row['underline'];
            $row = array_map(fn($v) => is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES | ENT_HTML5) : $v, $row);
            echo json_encode(['status' => 'success', 'data' => $row]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Challan note not found']);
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
    <title>Challan Notes Master</title>
    <?php include "./plugins/header_links.php"; ?>
    <script src="./includes/common.js"></script>
    <style>
        #note {
            width: 100%;
            resize: vertical;
            min-height: 100px;
            white-space: pre-wrap;
            word-wrap: break-word;
        }

        .actions button {
            margin: 2px;
        }

        /* Modal header title */
        #challanNotesModal .modal-title {
            font-weight: 700;
        }
        #challanNotesTable th,
        #challanNotesTable td {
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
                
            </div>
            <div class="app-content">
                <div class="container-fluid">
                    <div id="alertBox"></div>
                    <div class="table-responsive">
                        <table class="table table-bordered" id="challanNotesTable">
                            <thead>
                                <tr>
                                    <!-- Inline styles applied directly to each TH element to bypass Bootstrap overrides -->
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-center text-uppercase">Line No</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Note</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Formatting IN</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-center text-uppercase"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $result = $conn->query("SELECT challan_notes_id, line_no, note, bold, italic, underline FROM challan_notes_master WHERE line_no BETWEEN 1 AND 6 ORDER BY line_no ASC");
                                while ($row = $result->fetch_assoc()):
                                    $noteStyle = '';
                                    if ($row['bold'])      $noteStyle .= 'font-weight:bold;';
                                    if ($row['italic'])    $noteStyle .= 'font-style:italic;';
                                    if ($row['underline']) $noteStyle .= 'text-decoration:underline;';
                                ?>
                                    <tr>
                                        <td class="text-center" style="font-weight: 600 !important;"><?= htmlspecialchars_decode($row['line_no']) ?></td>
                                        <td class="text-left"><span style="<?= $noteStyle ?>"><?= htmlspecialchars_decode($row['note']) ?></span></td>
                                        <td class="text-left">
                                            <?php
                                                $formats = [];
                                                if ($row['bold']) $formats[] = 'Bold';
                                                if ($row['italic']) $formats[] = 'Italic';
                                                if ($row['underline']) $formats[] = 'Underline';
                                                echo $formats ? implode(', ', $formats) : '-';
                                            ?>
                                        </td>
                                        <td class="actions text-center">
                                            <button class="btn btn-sm btn-warning editBtn" data-id="<?= $row['challan_notes_id'] ?>">
                                                Edit
                                            </button>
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

    <!-- Challan Notes Modal -->
    <div class="modal fade" id="challanNotesModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <form id="challanNotesForm">
                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title" id="modalTitle">Challan Footer Notes</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body row g-3">
                        <input type="hidden" name="challan_notes_id" id="challan_notes_id">
                        <input type="hidden" name="action" id="action" value="submit">
                        <div class="col-md-6">
                            <label style="font-weight:bold">Line No <small class="text-danger">*</small></label>
                            <input type="number" name="line_no" id="line_no" class="form-control" readonly required>
                        </div>
                        <div class="col-md-12">
                            <label style="font-weight:bold">Note <small class="text-danger">*</small></label>
                            <textarea name="note" id="note" class="form-control" required></textarea>
                        </div>
                        <div class="col-md-12">
                            <label style="font-weight:bold">Preview</label>
                            <div id="notePreview" class="form-control" style="min-height:45px; background:#f8f9fa;"></div>
                        </div>
                        <div class="col-md-12">
                            <label style="font-weight:bold">Formatting In <small class="text-danger">*</small></label>
                            <br>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="checkbox" name="bold" id="bold" value="1">
                                <label class="form-check-label" for="bold">Bold</label>
                            </div>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="checkbox" name="italic" id="italic" value="1">
                                <label class="form-check-label" for="italic">Italic</label>
                            </div>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="checkbox" name="underline" id="underline" value="1">
                                <label class="form-check-label" for="underline">Underline</label>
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

            // Live preview of note formatting (bold/italic/underline)
            function updateNotePreview() {
                const text = $("#note").val() || "";
                const $preview = $("#notePreview");
                $preview.text(text);
                $preview.css({
                    "font-weight": $("#bold").is(":checked") ? "bold" : "normal",
                    "font-style": $("#italic").is(":checked") ? "italic" : "normal",
                    "text-decoration": $("#underline").is(":checked") ? "underline" : "none"
                });
            }
            $(document).on("input", "#note", updateNotePreview);
            $(document).on("change", "#bold, #italic, #underline", updateNotePreview);

            // Fetch challan note data for edit
            $(document).on("click", ".editBtn", function() {
                const challan_notes_id = $(this).data("id");
                $.ajax({
                    url: "",
                    type: "POST",
                    data: {
                        action: "fetch",
                        challan_notes_id: challan_notes_id
                    },
                    dataType: "json",
                    success: function(response) {
                        if (response.status === "success") {
                            const data = response.data;
                            $("#challan_notes_id").val(data.challan_notes_id || "");
                            $("#line_no").val(data.line_no || "");
                            $("#note").val(data.note || "");
                            $("#bold").prop("checked", data.bold);
                            $("#italic").prop("checked", data.italic);
                            $("#underline").prop("checked", data.underline);
                            $("#action").val("submit");
                            $("#modalTitle").text("Edit Challan Footer Notes");
                            updateNotePreview();
                            new bootstrap.Modal(document.getElementById("challanNotesModal")).show();
                        } else {
                            Swal.fire("Error", response.message, "error");
                        }
                    },
                    error: function(xhr, status, error) {
                        Swal.fire("Error", "Error fetching challan note data: " + error, "error");
                    }
                });
            });

            // Handle challan note form submission with SweetAlert confirmation
            $("#challanNotesForm").on("submit", function(e) {
                e.preventDefault();

                const formData = $(this).serialize();

                Swal.fire({
                    title: "Save changes?",
                    text: "This challan note line will be updated.",
                    icon: "question",
                    showCancelButton: true,
                    reverseButtons: true,
                    confirmButtonText: "Yes, save",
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