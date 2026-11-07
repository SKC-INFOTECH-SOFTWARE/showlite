<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

// Handle AJAX requests
if (isset($_POST['action'])) {
    header('Content-Type: application/json');

    // Insert or Update
    if ($_POST['action'] == 'submit') {
        $bill_footer_id = isset($_POST['bill_footer_id']) ? (int)$_POST['bill_footer_id'] : 0;
        $line_no = htmlspecialchars(trim($_POST['line_no']));
        $bill_footer_content = htmlspecialchars(trim($_POST['bill_footer_content']));
        $position = htmlspecialchars(trim($_POST['position']));

        if (!in_array($position, ['header', 'footer'], true)) {
            echo json_encode(['status' => 'error', 'message' => 'Please select a valid section (Header or Footer)']);
            exit();
        }

        // Duplicate line number check within the same section (excluding this record)
        if ($line_no !== '') {
            $dupSql = "SELECT bill_footer_id FROM bill_footer_master WHERE line_no = ? AND position = ? AND bill_footer_id != ?";
            $dupStmt = $conn->prepare($dupSql);
            $dupStmt->bind_param("ssi", $line_no, $position, $bill_footer_id);
            $dupStmt->execute();
            $dupResult = $dupStmt->get_result();
            if ($dupResult->num_rows > 0) {
                echo json_encode(['status' => 'error', 'message' => 'This line number is already used by another entry in the same section']);
                exit();
            }
        }

        if ($bill_footer_id > 0) {
            $sql = "UPDATE bill_footer_master SET line_no=?, bill_footer_content=?, position=? WHERE bill_footer_id=?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("sssi", $line_no, $bill_footer_content, $position, $bill_footer_id);
        } else {
            $sql = "INSERT INTO bill_footer_master (line_no, bill_footer_content, position) VALUES (?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("sss", $line_no, $bill_footer_content, $position);
        }

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => $bill_footer_id > 0 ? 'Content updated successfully' : 'Content added successfully']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $stmt->error]);
        }
        exit();
    }

    // Fetch footer data
    if ($_POST['action'] == 'fetch') {
        $bill_footer_id = (int)$_POST['bill_footer_id'];
        $sql = "SELECT bill_footer_id, line_no, bill_footer_content, position FROM bill_footer_master WHERE bill_footer_id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $bill_footer_id);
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
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bill Header & Footer Master</title>
    <?php include "./plugins/header_links.php"; ?>
    <script src="./includes/common.js"></script>
    <style>
        .actions button {
            margin: 2px;
        }

        .section-title {
            font-weight: 700;
            font-size: 18px;
            margin-bottom: 10px;
        }

        /* Modal header title */
        #footerModal .modal-title {
            font-weight: 700;
        }

        #headerSectionTable th,
        #headerSectionTable td {
            vertical-align: middle;
        }

        #footerSectionTable th,
        #footerSectionTable td {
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

                    <!-- Bill Header Section -->
                    <div class="section-title">Bill Top</div>
                    <div class="table-responsive mb-4">
                        <table class="table table-bordered" id="headerSectionTable">
                            <thead>
                                <tr>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-center text-uppercase" width="10%">Line No</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Top Content</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-center text-uppercase" width="5%"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $headerResult = $conn->query("SELECT bill_footer_id, line_no, bill_footer_content, position FROM bill_footer_master WHERE position = 'header' ORDER BY line_no");
                                while ($row = $headerResult->fetch_assoc()): ?>
                                    <tr>
                                        <td class="text-center" style="font-weight: 600 !important;"><?= htmlspecialchars_decode($row['line_no'] ?? '') ?></td>
                                        <td class="text-left"><?= htmlspecialchars_decode($row['bill_footer_content'] ?? '') ?></td>
                                        <td class="actions text-center">
                                            <button class="btn btn-sm btn-warning editBtn" data-id="<?= $row['bill_footer_id'] ?>">
                                                Edit
                                            </button>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Bill Footer Section -->
                    <div class="section-title">Bill Footer</div>
                    <div class="table-responsive">
                        <table class="table table-bordered" id="footerSectionTable">
                            <thead>
                                <tr>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-center text-uppercase" width="10%">Line No</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Footer Content</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-center text-uppercase" width="5%"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $footerResult = $conn->query("SELECT bill_footer_id, line_no, bill_footer_content, position FROM bill_footer_master WHERE position = 'footer' ORDER BY line_no");
                                while ($row = $footerResult->fetch_assoc()): ?>
                                    <tr>
                                        <td class="text-center" style="font-weight: 600 !important;"><?= htmlspecialchars_decode($row['line_no'] ?? '') ?></td>
                                        <td class="text-left"><?= htmlspecialchars_decode($row['bill_footer_content'] ?? '') ?></td>
                                        <td class="actions text-center">
                                            <button class="btn btn-sm btn-warning editBtn" data-id="<?= $row['bill_footer_id'] ?>">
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

    <!-- Footer Modal -->
    <div class="modal fade" id="footerModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <form id="footerForm">
                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title" id="modalTitle">Add Content</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body row g-3">
                        <input type="hidden" name="bill_footer_id" id="bill_footer_id">
                        <input type="hidden" name="action" id="action" value="submit">
                        <div class="col-md-4">
                            <label style="font-weight:bold">Section <small class="text-danger">*</small></label>
                            <select name="position" id="position" class="form-select" style="width: 100%;" required>
                                <option value="">-- Select Section --</option>
                                <option value="header">Top</option>
                                <option value="footer">Footer</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label style="font-weight:bold">Line No <small class="text-danger">*</small></label>
                            <input type="text" name="line_no" id="line_no" class="form-control" required>
                        </div>
                        <div class="col-md-12">
                            <label style="font-weight:bold">Content <small class="text-danger">*</small></label>
                            <textarea name="bill_footer_content" id="bill_footer_content" class="form-control" required></textarea>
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

            // Reset modal for new content
            $("[data-bs-target='#footerModal']").on("click", function() {
                $("#footerForm")[0].reset();
                $("#bill_footer_id").val("");
                $("#action").val("submit");
                $("#modalTitle").text("Add Content");
            });

            // Fetch footer/header data for edit
            $(document).on("click", ".editBtn", function() {
                const bill_footer_id = $(this).data("id");
                $.ajax({
                    url: "",
                    type: "POST",
                    data: {
                        action: "fetch",
                        bill_footer_id: bill_footer_id
                    },
                    dataType: "json",
                    success: function(response) {
                        if (response.status === "success") {
                            const data = response.data;
                            $("#bill_footer_id").val(data.bill_footer_id || "");
                            $("#line_no").val(data.line_no || "");
                            $("#bill_footer_content").val(data.bill_footer_content || "");
                            $("#position").val(data.position || "");
                            $("#action").val("submit");
                            $("#modalTitle").text("Edit Content");
                            new bootstrap.Modal(document.getElementById("footerModal")).show();
                        } else {
                            Swal.fire("Error", response.message, "error");
                        }
                    },
                    error: function() {
                        Swal.fire("Error", "Error fetching data", "error");
                    }
                });
            });

            // Handle form submission with SweetAlert confirmation
            $("#footerForm").on("submit", function(e) {
                e.preventDefault();

                const isUpdate = $("#bill_footer_id").val() !== "";
                const formData = $(this).serialize();

                Swal.fire({
                    title: isUpdate ? "Save changes?" : "Add this content?",
                    text: isUpdate ? "This line will be updated." : "This will create a new line.",
                    icon: "question",
                    showCancelButton: true,
                    reverseButtons: true,
                    confirmButtonText: isUpdate ? "Yes, save" : "Yes, add",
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