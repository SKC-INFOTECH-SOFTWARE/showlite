<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";
require_once "./config/format_helpers.php";

// Handle AJAX requests
if (isset($_POST['action'])) {
    header('Content-Type: application/json');

    // Update
    if ($_POST['action'] == 'update') {
        // Values go through a prepared statement, so they are not run through
        // real_escape_string (that stored a literal backslash before every quote).
        try {
            $conn->begin_transaction();

            $id = (int)$_POST['id'];
            $received_from = htmlspecialchars(trim($_POST['received_from']));
            $sum_of_rupees = htmlspecialchars(trim($_POST['sum_of_rupees']));
            $draft_cheque_no = htmlspecialchars(trim($_POST['draft_cheque_no']));
            $receipt_date = $_POST['receipt_date'];
            $drawn_on_bank = htmlspecialchars(trim($_POST['drawn_on_bank']));
            $branch = htmlspecialchars(trim($_POST['branch']));
            $on_account_of = htmlspecialchars(trim($_POST['on_account_of']));
            $rupees = htmlspecialchars(trim($_POST['rupees']));

            $stmt = $conn->prepare("UPDATE money_receipt SET received_from = ?, sum_of_rupees = ?, draft_cheque_no = ?, receipt_date = ?, drawn_on_bank = ?, branch = ?, on_account_of = ?, rupees = ? WHERE id = ?");
            $stmt->bind_param("ssssssssi", $received_from, $sum_of_rupees, $draft_cheque_no, $receipt_date, $drawn_on_bank, $branch, $on_account_of, $rupees, $id);
            if (!$stmt->execute()) {
                throw new Exception("Failed to update money_receipt: " . $conn->error);
            }
            $stmt->close();

            $conn->commit();
            echo json_encode(['status' => 'success', 'message' => 'Money receipt updated successfully']);
        } catch (Throwable $e) {
            app_log_exception($e);
            $conn->rollback();
            echo json_encode(['status' => 'error', 'message' => 'The money receipt could not be updated. Please try again.']);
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
        } catch (Throwable $e) {
            app_log_exception($e);
            $conn->rollback();
            echo json_encode(['status' => 'error', 'message' => 'The money receipt could not be deleted. Please try again.']);
        }
        exit();
    }
}

// Filters (bound as parameters below, so no real_escape_string)
$start_date = $_GET['start_date'] ?? '';
$end_date = $_GET['end_date'] ?? '';
require_once "./config/date_range.php"; [$start_date, $end_date] = report_date_range($start_date, $end_date);  // valid dates only, reversed range swapped
$received_from_search = trim($_GET['received_from_search'] ?? '');

$sql = "SELECT id, received_from, sum_of_rupees, draft_cheque_no, receipt_date, drawn_on_bank, branch, on_account_of, rupees, created_at
        FROM money_receipt
        WHERE 1=1";
$params = [];
$types = "";

if (!empty($start_date)) {
    $sql .= " AND receipt_date >= ?";
    $params[] = $start_date;
    $types .= "s";
}
if (!empty($end_date)) {
    $sql .= " AND receipt_date <= ?";
    $params[] = $end_date;
    $types .= "s";
}
if ($received_from_search !== '') {
    // Names are stored HTML-escaped, so search the escaped form.
    $sql .= " AND received_from LIKE ?";
    $params[] = "%" . htmlspecialchars($received_from_search) . "%";
    $types .= "s";
}

$sql .= " ORDER BY created_at DESC";

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

// Values were saved HTML-escaped; show them as typed (escaped once for output).
$mr_text = fn($v) => htmlspecialchars(htmlspecialchars_decode((string)$v, ENT_QUOTES));
// Amount in figures, or null when the saved value isn't a number
$mr_amount = function ($v) {
    $a = str_replace(',', '', htmlspecialchars_decode((string)$v, ENT_QUOTES));
    return is_numeric($a) ? (float)$a : null;
};
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Money Receipt Report</title>
    <?php include "./plugins/header_links.php"; ?>
    <style>
        /* Filter box: same look as work_order_report.php */
        .filter-table {
            width: 100%;
            border-collapse: collapse;
            border: 1px solid #dee2e6;
        }
        .filter-table td {
            padding: 4px 8px;
            vertical-align: middle;
            border: 1px solid #dee2e6;
        }
        .filter-table .label-cell {
            width: 1%;
            background-color: #f1f3f5;
            font-weight: 600;
            font-size: 17px;
            white-space: nowrap;
        }
        .filter-table .input-cell {
            width: auto;
        }
        .filter-table .form-control,
        .filter-table .form-select {
            padding: 5px 9px;
            font-size: 15px;
            height: auto;
        }
        .filter-table .date-range-cell {
            display: flex;
            align-items: center;
            gap: 4px;
        }
        .filter-table .date-range-cell input {
            flex: 1;
        }

        /* Report table */
        #reportTable thead th {
            font-size: 15px;
            background-color: #cccccc !important;
            color: black !important;
            text-transform: uppercase;
            vertical-align: middle;
            white-space: nowrap;
        }
        #reportTable td {
            vertical-align: middle;
        }
        #reportTable tfoot tr {
            background-color: #e9ecef;
            font-weight: bold;
        }
        #reportTable tfoot td {
            border-top: 2px solid #343a40;
            font-weight: 700 !important;
            font-size: 15px !important;
            text-transform: uppercase;
        }
        /* Column alignment for report table body cells */
        #reportTable tbody td:nth-child(1)  { text-align: center !important; } /* ID */
        #reportTable tbody td:nth-child(2)  { text-align: center !important; white-space: nowrap; } /* Receipt Date */
        #reportTable tbody td:nth-child(3)  { text-align: left   !important; } /* Received From */
        #reportTable tbody td:nth-child(4)  { text-align: left   !important; } /* Sum of Rupees */
        #reportTable tbody td:nth-child(5)  { text-align: center !important; } /* Draft/Cheque No */
        #reportTable tbody td:nth-child(6)  { text-align: left   !important; } /* Drawn on Bank */
        #reportTable tbody td:nth-child(7)  { text-align: left   !important; } /* Branch */
        #reportTable tbody td:nth-child(8)  { text-align: left   !important; } /* On Account of */
        #reportTable tbody td:nth-child(9)  { text-align: right  !important; white-space: nowrap; } /* Rupees */
        #reportTable tbody td:nth-child(10) { text-align: center !important; width: 1%; } /* ⋮ menu */
        #reportTable .muted-text { color: #6c757d; font-size: 13px; }

        /* Let the ⋮ menu escape the table-responsive scroll box (as on create_money_receipt.php) */
        .table-responsive { overflow: visible; }
        @media (max-width: 767.98px) {
            .table-responsive { overflow-x: auto; }
        }
        .actions .btn-light { border: 1px solid #dee2e6; }
        .actions .dropdown-menu {
            min-width: 130px;
            padding: 6px;
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.12);
            border: 1px solid #eee;
        }
        .actions .dropdown-item { border-radius: 6px; padding: 6px 10px; font-size: 14px; }
        .actions .dropdown-item:hover { background-color: #f5f5f5; }

        /* Edit modal (same as create_money_receipt.php) */
        #receiptModal .modal-title { font-weight: 700; }
        #receiptModal label { font-weight: bold; }
    </style>
    <script src="./includes/common.js"></script>
</head>
<body class="layout-fixed sidebar-expand-lg sidebar-mini bg-body-tertiary">
    <div class="app-wrapper">
        <?php include "./includes/sidebar.php"; ?>
        <?php include "./includes/navbar.php"; ?>
        <main class="app-main">
            <div class="app-content pt-3">
                <div class="container-fluid">
                    <div class="row">
                        <div class="col-12">
                            <div class="card mb-3">
                                <div class="card-body">
                                    <form method="GET" action="" id="reportFilterForm">
                                        <table class="filter-table mb-2">
                                            <tbody>
                                                <tr>
                                                    <td class="label-cell">Date/Period</td>
                                                    <td class="input-cell">
                                                        <div class="date-range-cell">
                                                            <input type="date" autocomplete="off" class="form-control" id="start_date" name="start_date" value="<?= htmlspecialchars($start_date) ?>">
                                                            <span>-</span>
                                                            <input type="date" autocomplete="off" class="form-control" id="end_date" name="end_date" value="<?= htmlspecialchars($end_date) ?>">
                                                        </div>
                                                    </td>
                                                    <td class="label-cell">Received From</td>
                                                    <td class="input-cell">
                                                        <input type="text" autocomplete="off" class="form-control" id="received_from_search" name="received_from_search" placeholder="Name of the payer" value="<?= htmlspecialchars($received_from_search) ?>">
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>
                                        <div class="text-end d-flex justify-content-end gap-2">
                                            <button type="button" id="printReportBtn" class="btn btn-sm btn-primary"><i class="fa-solid fa-print"></i> Print</button>
                                            <button type="button" id="exportExcelBtn" class="btn btn-sm btn-outline-success"><i class="fa-solid fa-file-excel"></i> Export to Excel</button>
                                            <button type="button" id="clearFilters" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-xmark"></i> Clear</button>
                                            <button type="submit" class="btn btn-sm btn-success"><i class="fa-solid fa-search"></i> Search</button>
                                        </div>
                                    </form>
                                </div>
                            </div>

                            <div class="table-responsive">
                                <table class="table table-bordered table-striped" id="reportTable">
                                    <thead>
                                        <tr class="text-center">
                                            <th>ID</th>
                                            <th>Receipt Date</th>
                                            <th class="text-start">Received From</th>
                                            <th class="text-start">Sum of Rupees</th>
                                            <th>Draft/Cheque No</th>
                                            <th class="text-start">Drawn on Bank</th>
                                            <th class="text-start">Branch</th>
                                            <th class="text-start">On Account of</th>
                                            <th class="text-end">Rupees</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $count = 0;
                                        $total_rupees = 0;
                                        while ($row = $result->fetch_assoc()):
                                            $count++;
                                            $amount = $mr_amount($row['rupees']);
                                            $total_rupees += $amount ?? 0;
                                        ?>
                                            <tr>
                                                <td><?= (int)$row['id'] ?></td>
                                                <td><?= $row['receipt_date'] ? date('d/m/Y', strtotime($row['receipt_date'])) : '' ?></td>
                                                <td style="font-weight: 600;"><?= $mr_text($row['received_from']) ?></td>
                                                <td class="muted-text"><?= $mr_text($row['sum_of_rupees']) ?></td>
                                                <td><?= $mr_text($row['draft_cheque_no']) ?></td>
                                                <td><?= $mr_text($row['drawn_on_bank']) ?></td>
                                                <td><?= $mr_text($row['branch']) ?></td>
                                                <td><?= $mr_text($row['on_account_of']) ?></td>
                                                <td><?= $amount !== null ? inr_format($amount, 2) : $mr_text($row['rupees']) ?></td>
                                                <td class="actions">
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
                                        <?php endwhile; $stmt->close(); ?>
                                        <?php if ($count === 0): ?>
                                            <tr><td colspan="10" class="text-center text-muted py-4">No money receipts found<?= ($start_date || $end_date || $received_from_search !== '') ? ' for these filters' : '' ?>.</td></tr>
                                        <?php endif; ?>
                                    </tbody>
                                    <?php if ($count > 0): ?>
                                        <tfoot>
                                            <tr>
                                                <td colspan="8" class="text-end">Total (<?= $count ?> receipt<?= $count === 1 ? '' : 's' ?>)</td>
                                                <td class="text-end" style="white-space: nowrap;"><?= inr_format($total_rupees, 2) ?></td>
                                                <td></td>
                                            </tr>
                                        </tfoot>
                                    <?php endif; ?>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
        <?php include "./includes/footer.php"; ?>
    </div>

    <!-- Money Receipt Modal (same as create_money_receipt.php) -->
    <div class="modal fade" id="receiptModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form id="receiptForm">
                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title" id="modalTitle">Edit Receipt</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body row g-3">
                        <input type="hidden" name="id" id="id">
                        <input type="hidden" name="action" id="action" value="update">
                        <div class="col-md-8">
                            <label for="received_from">Received with thanks from <small class="text-danger">*</small></label>
                            <input type="text" class="form-control" id="received_from" name="received_from" required oninput="convert_data_to_upper(this);">
                        </div>
                        <div class="col-md-4">
                            <label for="receipt_date">Receipt Date <small class="text-danger">*</small></label>
                            <input type="date" class="form-control" id="receipt_date" name="receipt_date" required>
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

            // Clear filters
            $("#clearFilters").on("click", function() {
                window.location.href = "report_money_receipt.php";
            });

            // Print / Excel use the same filters as the screen (as on work_order_report.php)
            $('#printReportBtn').on('click', function() {
                window.open('report_money_receipt_print.php' + window.location.search, '_blank');
            });
            $('#exportExcelBtn').on('click', function() {
                window.open('report_money_receipt_excel.php' + window.location.search, '_blank');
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

            // Save changes
            $("#receiptForm").on("submit", function(e) {
                e.preventDefault();
                const amount = parseFloat(String($("#rupees").val()).replace(/,/g, ''));
                if (!(amount > 0)) {
                    Swal.fire("Check the amount", "Enter the received amount in figures, e.g. 120000.", "warning");
                    return;
                }
                const formData = $(this).serialize();
                Swal.fire({
                    title: "Update this receipt?",
                    text: "Changes will be saved to this money receipt.",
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
