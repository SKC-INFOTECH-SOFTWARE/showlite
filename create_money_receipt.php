<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

// Handle AJAX requests
if (isset($_POST['action'])) {
    header('Content-Type: application/json');

    // Insert
    if ($_POST['action'] == 'insert') {
        try {
            $conn->begin_transaction();

            $received_from = $conn->real_escape_string(htmlspecialchars(trim($_POST['received_from'])));
            $sum_of_rupees = $conn->real_escape_string(htmlspecialchars(trim($_POST['sum_of_rupees'])));
            $draft_cheque_no = $conn->real_escape_string(htmlspecialchars(trim($_POST['draft_cheque_no'])));
            $receipt_date = $conn->real_escape_string($_POST['receipt_date']);
            $drawn_on_bank = $conn->real_escape_string(htmlspecialchars(trim($_POST['drawn_on_bank'])));
            $branch = $conn->real_escape_string(htmlspecialchars(trim($_POST['branch'])));
            $on_account_of = $conn->real_escape_string(htmlspecialchars(trim($_POST['on_account_of'])));
            $rupees = $conn->real_escape_string(htmlspecialchars(trim($_POST['rupees'])));

            $stmt = $conn->prepare("INSERT INTO money_receipt (received_from, sum_of_rupees, draft_cheque_no, receipt_date, drawn_on_bank, branch, on_account_of, rupees) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("ssssssss", $received_from, $sum_of_rupees, $draft_cheque_no, $receipt_date, $drawn_on_bank, $branch, $on_account_of, $rupees);
            if (!$stmt->execute()) {
                throw new Exception("Failed to insert into money_receipt: " . $conn->error);
            }
            $stmt->close();

            $conn->commit();
            echo json_encode(['status' => 'success', 'message' => 'Money receipt added successfully']);
        } catch (Exception $e) {
            app_log_exception($e);
            $conn->rollback();
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . htmlspecialchars($e->getMessage())]);
        }
        exit();
    }

    // Update
    if ($_POST['action'] == 'update') {
        try {
            $conn->begin_transaction();

            $id = (int)$_POST['id'];
            $received_from = $conn->real_escape_string(htmlspecialchars(trim($_POST['received_from'])));
            $sum_of_rupees = $conn->real_escape_string(htmlspecialchars(trim($_POST['sum_of_rupees'])));
            $draft_cheque_no = $conn->real_escape_string(htmlspecialchars(trim($_POST['draft_cheque_no'])));
            $receipt_date = $conn->real_escape_string($_POST['receipt_date']);
            $drawn_on_bank = $conn->real_escape_string(htmlspecialchars(trim($_POST['drawn_on_bank'])));
            $branch = $conn->real_escape_string(htmlspecialchars(trim($_POST['branch'])));
            $on_account_of = $conn->real_escape_string(htmlspecialchars(trim($_POST['on_account_of'])));
            $rupees = $conn->real_escape_string(htmlspecialchars(trim($_POST['rupees'])));

            $stmt = $conn->prepare("UPDATE money_receipt SET received_from = ?, sum_of_rupees = ?, draft_cheque_no = ?, receipt_date = ?, drawn_on_bank = ?, branch = ?, on_account_of = ?, rupees = ? WHERE id = ?");
            $stmt->bind_param("ssssssssi", $received_from, $sum_of_rupees, $draft_cheque_no, $receipt_date, $drawn_on_bank, $branch, $on_account_of, $rupees, $id);
            if (!$stmt->execute()) {
                throw new Exception("Failed to update money_receipt: " . $conn->error);
            }
            $stmt->close();

            $conn->commit();
            echo json_encode(['status' => 'success', 'message' => 'Money receipt updated successfully']);
        } catch (Exception $e) {
            app_log_exception($e);
            $conn->rollback();
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . htmlspecialchars($e->getMessage())]);
        }
        exit();
    }

    // Fetch
    if ($_POST['action'] == 'fetch') {
        $id = (int)$_POST['id'];
        $stmt = $conn->prepare("SELECT * FROM money_receipt WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            echo json_encode(['status' => 'success', 'data' => $row]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Money receipt not found']);
        }
        $stmt->close();
        exit();
    }

    // Delete
    if ($_POST['action'] == 'delete') {
        try {
            $conn->begin_transaction();

            $id = (int)$_POST['id'];
            $stmt = $conn->prepare("DELETE FROM money_receipt WHERE id = ?");
            $stmt->bind_param("i", $id);
            if (!$stmt->execute()) {
                throw new Exception("Failed to delete from money_receipt: " . $conn->error);
            }
            $stmt->close();

            $conn->commit();
            echo json_encode(['status' => 'success', 'message' => 'Money receipt deleted successfully']);
        } catch (Exception $e) {
            app_log_exception($e);
            $conn->rollback();
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . htmlspecialchars($e->getMessage())]);
        }
        exit();
    }
}
?>
<?php
require_once "./config/format_helpers.php";
// Values were saved HTML-escaped; show them as typed (escaped once for output).
$mr_text = fn($v) => htmlspecialchars(htmlspecialchars_decode((string)$v, ENT_QUOTES));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Money Receipt Entry</title>
    <?php include "./plugins/header_links.php"; ?>
    <style>
        /* Same look as the master pages (e.g. site_master.php) */
        #receiptTable th,
        #receiptTable td {
            vertical-align: middle;
        }
        #receiptTable thead th {
            background-color: #cccccc !important;
            color: black !important;
            text-transform: uppercase;
            white-space: nowrap;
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

        /* Modal */
        #receiptModal .modal-title {
            font-weight: 700;
        }
        #receiptModal label {
            font-weight: bold;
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

        /* Amount column: figure, with the amount in words in gray below */
        .amount-figure {
            font-weight: 600;
            white-space: nowrap;
        }
        .muted-text {
            color: #6c757d !important;
            font-size: 13px;
        }
    </style>
    <script src="./includes/common.js"></script>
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
                            <input type="text" id="searchInput" class="form-control" placeholder="Search receipt...">
                        </div>
                        <button class="btn btn-success" id="addBtn" style="white-space: nowrap;"><i class="fa-solid fa-plus"></i> Add Receipt</button>
                    </div>
                </div>
            </div>

            <div class="app-content">
                <div class="container-fluid">
                    <div class="table-responsive">
                        <table class="table table-bordered" id="receiptTable">
                            <thead>
                                <tr>
                                    <th class="text-center">#</th>
                                    <th>Receipt Date</th>
                                    <th>Received From</th>
                                    <th class="text-end">Amount</th>
                                    <th>Draft / Cheque No</th>
                                    <th>Drawn on Bank</th>
                                    <th>On Account Of</th>
                                    <th class="text-center" width="5%"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $i = 0;
                                $result = $conn->query("SELECT id, received_from, sum_of_rupees, draft_cheque_no, receipt_date, drawn_on_bank, branch, on_account_of, rupees, created_at FROM money_receipt ORDER BY created_at DESC LIMIT 100");
                                while ($row = $result->fetch_assoc()):
                                    $amount = str_replace(',', '', htmlspecialchars_decode((string)$row['rupees'], ENT_QUOTES));
                                ?>
                                    <tr>
                                        <td class="text-center"><?= ++$i ?></td>
                                        <td style="white-space: nowrap;"><?= $row['receipt_date'] ? date('d-m-Y', strtotime($row['receipt_date'])) : '' ?></td>
                                        <td style="font-weight: 600 !important;"><?= $mr_text($row['received_from']) ?></td>
                                        <td class="text-end">
                                            <div class="amount-figure">₹ <?= is_numeric($amount) ? inr_format($amount, 2) : $mr_text($row['rupees']) ?></div>
                                            <div class="muted-text"><?= $mr_text($row['sum_of_rupees']) ?></div>
                                        </td>
                                        <td><?= $mr_text($row['draft_cheque_no']) ?></td>
                                        <td>
                                            <div><?= $mr_text($row['drawn_on_bank']) ?></div>
                                            <div class="muted-text"><?= $mr_text($row['branch']) ?></div>
                                        </td>
                                        <td><?= $mr_text($row['on_account_of']) ?></td>
                                        <td class="actions text-center">
                                            <div class="dropdown">
                                                <button class="btn btn-sm btn-light" type="button" data-bs-toggle="dropdown" data-bs-strategy="fixed" data-bs-display="static" aria-expanded="false" title="Actions">
                                                    <i class="fa-solid fa-ellipsis-vertical"></i>
                                                </button>
                                                <ul class="dropdown-menu dropdown-menu-end">
                                                    <li>
                                                        <a class="dropdown-item editBtn" href="javascript:void(0);" data-id="<?= (int)$row['id'] ?>">
                                                            <i class="fa-solid fa-pen text-warning me-2"></i>Edit
                                                        </a>
                                                    </li>
                                                    <li>
                                                        <a class="dropdown-item" href="create_money_receipt_print.php?id=<?= (int)$row['id'] ?>" target="_blank">
                                                            <i class="fa-solid fa-print text-primary me-2"></i>Print
                                                        </a>
                                                    </li>
                                                    <li>
                                                        <a class="dropdown-item deleteBtn" href="javascript:void(0);" data-id="<?= (int)$row['id'] ?>" data-name="<?= $mr_text($row['received_from']) ?>">
                                                            <i class="fa-solid fa-trash text-danger me-2"></i>Delete
                                                        </a>
                                                    </li>
                                                </ul>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                                <?php if ($i === 0): ?>
                                    <tr class="no-data"><td colspan="8" class="text-center text-muted py-4">No money receipts yet. Click <b>Add Receipt</b> to create one.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </main>

        <?php include "./includes/footer.php"; ?>
    </div>

    <!-- Money Receipt Modal -->
    <div class="modal fade" id="receiptModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form id="receiptForm">
                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title" id="modalTitle">Add Receipt</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body row g-3">
                        <input type="hidden" name="id" id="id">
                        <input type="hidden" name="action" id="action" value="insert">
                        <div class="col-md-8">
                            <label for="received_from">Received with thanks from <small class="text-danger">*</small></label>
                            <input type="text" class="form-control" id="received_from" name="received_from" required oninput="convert_data_to_upper(this);">
                        </div>
                        <div class="col-md-4">
                            <label for="receipt_date">Receipt Date <small class="text-danger">*</small></label>
                            <input type="date" class="form-control" id="receipt_date" name="receipt_date" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label for="rupees">Amount (₹) <small class="text-danger">*</small></label>
                            <input type="text" class="form-control text-end" id="rupees" name="rupees" required inputmode="decimal" autocomplete="off">
                        </div>
                        <div class="col-md-8">
                            <label for="sum_of_rupees">The sum of Rupees (in words)</label>
                            <input type="text" class="form-control" id="sum_of_rupees" name="sum_of_rupees" required readonly style="background-color: #e9ecef;" tabindex="-1">
                        </div>
                        <div class="col-md-4">
                            <label for="draft_cheque_no">By Draft / Cheque No <small class="text-danger">*</small></label>
                            <input type="text" class="form-control" id="draft_cheque_no" name="draft_cheque_no" required>
                        </div>
                        <div class="col-md-4">
                            <label for="drawn_on_bank">Drawn on Bank <small class="text-danger">*</small></label>
                            <input type="text" class="form-control" id="drawn_on_bank" name="drawn_on_bank" required oninput="convert_data_to_upper(this);">
                        </div>
                        <div class="col-md-4">
                            <label for="branch">Branch <small class="text-danger">*</small></label>
                            <input type="text" class="form-control" id="branch" name="branch" required oninput="convert_data_to_upper(this);">
                        </div>
                        <div class="col-md-12">
                            <label for="on_account_of">On Account of <small class="text-danger">*</small></label>
                            <input type="text" class="form-control" id="on_account_of" name="on_account_of" required oninput="convert_data_to_upper(this);">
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
        // Uppercase while typing, keeping the cursor where it was.
        function convert_data_to_upper(x) {
            const s = x.selectionStart, e = x.selectionEnd;
            x.value = x.value.toUpperCase();
            x.setSelectionRange(s, e);
        }

        $(function() {
            // Saved values are stored HTML-escaped; turn them back into plain text for the form.
            const unescape = v => $('<textarea>').html(v ?? '').text();

            // Search filter
            $("#searchInput").on("keyup", function() {
                const search = this.value.toLowerCase();
                $("#receiptTable tbody tr:not(.no-data)").each(function() {
                    $(this).toggle($(this).text().toLowerCase().includes(search));
                });
            });

            // Add receipt
            $("#addBtn").on("click", function() {
                $("#receiptForm")[0].reset();
                $("#id").val("");
                $("#receipt_date").val("<?= date('Y-m-d') ?>");
                $("#action").val("insert");
                $("#modalTitle").text("Add Receipt");
                new bootstrap.Modal(document.getElementById("receiptModal")).show();
            });

            // Fetch receipt data for edit
            $(document).on("click", ".editBtn", function() {
                const id = $(this).data("id");
                $.ajax({
                    url: "",
                    type: "POST",
                    data: { action: "fetch", id: id },
                    dataType: "json",
                    success: function(response) {
                        if (response.status === "success") {
                            const data = response.data;
                            $("#id").val(data.id || "");
                            $("#received_from").val(unescape(data.received_from));
                            $("#sum_of_rupees").val(unescape(data.sum_of_rupees));
                            $("#draft_cheque_no").val(unescape(data.draft_cheque_no));
                            $("#receipt_date").val(data.receipt_date || "");
                            $("#drawn_on_bank").val(unescape(data.drawn_on_bank));
                            $("#branch").val(unescape(data.branch));
                            $("#on_account_of").val(unescape(data.on_account_of));
                            $("#rupees").val(unescape(data.rupees));
                            $("#action").val("update");
                            $("#modalTitle").text("Edit Receipt");
                            new bootstrap.Modal(document.getElementById("receiptModal")).show();
                        } else {
                            Swal.fire("Error", response.message, "error");
                        }
                    },
                    error: function() {
                        Swal.fire("Error", "Error fetching receipt data", "error");
                    }
                });
            });

            // Save (add or update)
            $("#receiptForm").on("submit", function(e) {
                e.preventDefault();
                const amount = parseFloat(String($("#rupees").val()).replace(/,/g, ''));
                if (!(amount > 0)) {
                    Swal.fire("Check the amount", "Enter the received amount in figures, e.g. 120000.", "warning");
                    return;
                }
                const isUpdate = $("#action").val() === "update";
                const formData = $(this).serialize();

                Swal.fire({
                    title: isUpdate ? "Update this receipt?" : "Add this receipt?",
                    text: isUpdate ? "Changes will be saved to this money receipt." : "This will create a new money receipt.",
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
                                Swal.fire({ title: "Success", text: response.message, icon: "success", timer: 1500, showConfirmButton: false })
                                    .then(() => window.location.reload());
                            } else {
                                Swal.fire("Error", response.message, "error");
                            }
                        },
                        error: function(xhr) {
                            Swal.fire("Error", xhr.responseJSON?.message || "Error processing request", "error");
                        }
                    });
                });
            });

            // Delete
            $(document).on("click", ".deleteBtn", function() {
                const id = $(this).data("id");
                const name = $(this).data("name");
                Swal.fire({
                    title: "Delete receipt?",
                    text: `The money receipt from "${name}" will be permanently deleted. This cannot be undone.`,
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
                        data: { action: "delete", id: id },
                        dataType: "json",
                        success: function(response) {
                            if (response.status === "success") {
                                Swal.fire({ title: "Deleted", text: response.message, icon: "success", timer: 1500, showConfirmButton: false })
                                    .then(() => window.location.reload());
                            } else {
                                Swal.fire("Cannot delete", response.message, "error");
                            }
                        },
                        error: function(xhr) {
                            Swal.fire("Error", xhr.responseJSON?.message || "Error processing deletion", "error");
                        }
                    });
                });
            });

            // Amount in figures -> amount in words
            $('#rupees').on('input', function() {
                this.value = this.value.replace(/[^0-9.,]/g, '');
                const value = parseFloat(this.value.replace(/,/g, '')) || 0;
                $('#sum_of_rupees').val(value > 0 ? numberToWords(value).toUpperCase() : '');
            });
        });

        // Indian-system amount in words, e.g. 120000 -> "One Lakh Twenty Thousand Rupees and Zero Paise Only"
        function numberToWords(number) {
            const ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten',
                          'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
            const tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
            const thousands = ['', 'Thousand', 'Lakh', 'Crore'];

            if (number === 0 || number === 0.0) return 'Zero Rupees Only';
            if (number < 0) return 'Negative ' + numberToWords(-number);

            let words = '';
            let wholeNumber = Math.floor(number);
            let decimal = Math.round((number - wholeNumber) * 100); // Paise

            if (wholeNumber === 0) {
                words = 'Zero';
            } else {
                let numStr = wholeNumber.toString();
                let chunks = [];
                chunks.push(numStr.slice(-3));
                numStr = numStr.slice(0, -3);
                while (numStr.length > 0) {
                    chunks.push(numStr.slice(-2));
                    numStr = numStr.slice(0, -2);
                }
                chunks = chunks.reverse();

                for (let i = 0; i < chunks.length; i++) {
                    let chunk = parseInt(chunks[i]) || 0;
                    if (chunk > 0) {
                        let chunkWords = '';
                        let chunkIndex = chunks.length - 1 - i;

                        if (chunkIndex === 0) {
                            if (chunk >= 100) {
                                chunkWords += ones[Math.floor(chunk / 100)] + ' Hundred';
                                chunk %= 100;
                                if (chunk > 0) chunkWords += ' ';
                            }
                            if (chunk >= 20) {
                                chunkWords += tens[Math.floor(chunk / 10)];
                                chunk %= 10;
                                if (chunk > 0) chunkWords += ' ';
                            }
                            if (chunk > 0 && chunk < 20) {
                                chunkWords += ones[chunk];
                            }
                        } else {
                            if (chunk >= 20) {
                                chunkWords += tens[Math.floor(chunk / 10)];
                                chunk %= 10;
                                if (chunk > 0) chunkWords += ' ';
                            }
                            if (chunk > 0 && chunk < 20) {
                                chunkWords += ones[chunk];
                            }
                        }
                        if (chunkWords) {
                            // Chunks run from the largest (crore/lakh) down, so append in that order.
                            words += (words ? ' ' : '') + chunkWords + (thousands[chunkIndex] ? ' ' + thousands[chunkIndex] : '');
                        }
                    }
                }
            }

            words = words.trim();
            if (!words) words = 'Zero';
            words += ' Rupees';

            let paiseWords = '';
            if (decimal > 0) {
                if (decimal >= 20) {
                    paiseWords += tens[Math.floor(decimal / 10)];
                    decimal %= 10;
                    if (decimal > 0) paiseWords += ' ';
                }
                if (decimal > 0) {
                    paiseWords += ones[decimal];
                }
            } else {
                paiseWords = 'Zero';
            }
            words += ' and ' + paiseWords.trim() + ' Paise Only';

            return words.trim();
        }
    </script>
</body>
</html>
