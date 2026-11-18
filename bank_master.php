<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

// Bank Master: the bank accounts kept in bank_master (the Proforma Invoice pages already pick from this table).
// Text is stored exactly as typed (trimmed, inner spaces collapsed) and is HTML-escaped only when shown.
// "<" and ">" are refused because print_proforma_invoice.php echoes these columns without escaping.

function bm_clean($value) {
    return trim(preg_replace('/\s+/u', ' ', (string)$value));
}

// Records linked to this bank: every table that has a bank_master_id column (today proforma_invoice; a table
// added later is picked up automatically). A linked bank cannot be deleted, and editing it changes how those
// records print, so the edit form warns first. Returns a readable text, or '' when nothing is linked.
function bm_usage_text($conn, $bank_master_id) {
    $labels = ['proforma_invoice' => 'proforma invoice'];
    $parts = [];
    $tables = $conn->query("SELECT TABLE_NAME FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = 'bank_master_id' AND TABLE_NAME != 'bank_master'");
    while ($t = $tables->fetch_assoc()) {
        $table = $t['TABLE_NAME'];
        $stmt = $conn->prepare("SELECT COUNT(*) AS n FROM `" . str_replace('`', '``', $table) . "` WHERE bank_master_id = ?");
        $stmt->bind_param("i", $bank_master_id);
        $stmt->execute();
        $n = (int)$stmt->get_result()->fetch_assoc()['n'];
        if ($n > 0) {
            $parts[] = isset($labels[$table]) ? $n . ' ' . $labels[$table] . ($n > 1 ? 's' : '') : $n . ' record' . ($n > 1 ? 's' : '') . ' in ' . $table;
        }
    }
    return implode(', ', $parts);
}

// Handle AJAX requests
if (isset($_POST['action'])) {
    header('Content-Type: application/json');

    // Insert or Update
    if ($_POST['action'] == 'submit') {
        $bank_master_id = isset($_POST['bank_master_id']) ? (int)$_POST['bank_master_id'] : 0;
        $company_name = bm_clean($_POST['company_name'] ?? '');
        $bank_name    = bm_clean($_POST['bank_name'] ?? '');
        $account_no   = preg_replace('/\s+/', '', (string)($_POST['account_no'] ?? ''));
        $ifsc_code    = strtoupper(preg_replace('/\s+/', '', (string)($_POST['ifsc_code'] ?? '')));
        $branch_name  = bm_clean($_POST['branch_name'] ?? '');
        $address      = bm_clean($_POST['address'] ?? '');

        $error = null;
        if ($bank_name === '') {
            $error = 'Bank name is required.';
        } elseif ($branch_name === '') {
            $error = 'Branch is required.';
        } elseif ($account_no === '') {
            $error = 'Account number is required.';
        } elseif (!preg_match('/^[A-Za-z0-9-]{5,50}$/', $account_no)) {
            $error = 'Account number must be 5 to 50 letters, digits or hyphens.';
        } elseif (!preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/', $ifsc_code)) {
            $error = 'IFSC code must be 11 characters: 4 letters, the digit 0, then 6 letters or digits (for example HDFC0001234).';
        } elseif (mb_strlen($company_name) > 200 || mb_strlen($bank_name) > 200 || mb_strlen($address) > 200) {
            $error = 'Account holder, bank name and address cannot be longer than 200 characters.';
        } elseif (mb_strlen($branch_name) > 100) {
            $error = 'Branch cannot be longer than 100 characters.';
        } elseif (preg_match('/[<>]/', $company_name . $bank_name . $branch_name . $address)) {
            $error = 'The characters < and > are not allowed.';
        }
        if ($error !== null) {
            echo json_encode(['status' => 'error', 'message' => $error]);
            exit();
        }

        if ($bank_master_id > 0) {
            $existsStmt = $conn->prepare("SELECT bank_master_id FROM bank_master WHERE bank_master_id = ?");
            $existsStmt->bind_param("i", $bank_master_id);
            $existsStmt->execute();
            if (!$existsStmt->get_result()->fetch_assoc()) {
                echo json_encode(['status' => 'error', 'message' => 'Bank not found.']);
                exit();
            }
        }

        // Duplicate check: the same account at the same IFSC (exclude the current record on update)
        $dupStmt = $conn->prepare("SELECT bank_master_id FROM bank_master WHERE account_no = ? AND ifsc_code = ? AND bank_master_id != ?");
        $dupStmt->bind_param("ssi", $account_no, $ifsc_code, $bank_master_id);
        $dupStmt->execute();
        if ($dupStmt->get_result()->fetch_assoc()) {
            echo json_encode(['status' => 'error', 'message' => 'This account number already exists for this IFSC code.']);
            exit();
        }

        if ($bank_master_id > 0) {
            $stmt = $conn->prepare("UPDATE bank_master SET company_name = ?, bank_name = ?, account_no = ?, ifsc_code = ?, branch_name = ?, address = ? WHERE bank_master_id = ?");
            $stmt->bind_param("ssssssi", $company_name, $bank_name, $account_no, $ifsc_code, $branch_name, $address, $bank_master_id);
        } else {
            $stmt = $conn->prepare("INSERT INTO bank_master (company_name, bank_name, account_no, ifsc_code, branch_name, address) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("ssssss", $company_name, $bank_name, $account_no, $ifsc_code, $branch_name, $address);
        }

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => $bank_master_id > 0 ? 'Bank updated successfully' : 'Bank added successfully']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $stmt->error]);
        }
        exit();
    }

    // Fetch one row for edit
    if ($_POST['action'] == 'fetch') {
        $bank_master_id = (int)$_POST['bank_master_id'];
        $stmt = $conn->prepare("SELECT bank_master_id, company_name, bank_name, account_no, ifsc_code, branch_name, address FROM bank_master WHERE bank_master_id = ?");
        $stmt->bind_param("i", $bank_master_id);
        $stmt->execute();
        if ($row = $stmt->get_result()->fetch_assoc()) {
            $row['used_text'] = bm_usage_text($conn, $bank_master_id);
            echo json_encode(['status' => 'success', 'data' => $row]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Bank not found']);
        }
        exit();
    }

    // Delete, only when no proforma invoice uses this bank
    if ($_POST['action'] == 'delete') {
        $bank_master_id = (int)$_POST['bank_master_id'];

        // The account number must be typed to confirm
        $accStmt = $conn->prepare("SELECT account_no FROM bank_master WHERE bank_master_id = ?");
        $accStmt->bind_param("i", $bank_master_id);
        $accStmt->execute();
        $accRow = $accStmt->get_result()->fetch_assoc();
        if (!$accRow) {
            echo json_encode(['status' => 'error', 'message' => 'Bank not found.']);
            exit();
        }
        $typed = preg_replace('/\s+/', '', (string)($_POST['confirm_account_no'] ?? ''));
        if ($typed === '' || $typed !== (string)$accRow['account_no']) {
            echo json_encode(['status' => 'error', 'message' => 'The account number does not match. Type it exactly as shown to delete.']);
            exit();
        }

        $used = bm_usage_text($conn, $bank_master_id);
        if ($used !== '') {
            echo json_encode(['status' => 'error', 'message' => 'This bank is linked to ' . $used . ' and cannot be deleted.']);
            exit();
        }

        $stmt = $conn->prepare("DELETE FROM bank_master WHERE bank_master_id = ?");
        $stmt->bind_param("i", $bank_master_id);

        if ($stmt->execute()) {
            if ($stmt->affected_rows === 0) {
                echo json_encode(['status' => 'error', 'message' => 'Bank not found.']);
            } else {
                echo json_encode(['status' => 'success', 'message' => 'Bank deleted successfully']);
            }
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error deleting bank: ' . $stmt->error]);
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
    <title>Bank Master</title>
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
        #bankModal .modal-title {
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
        #bankTable th,
        #bankTable td {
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
                            <input type="text" id="searchInput" class="form-control" placeholder="Search bank, account no., IFSC, branch or address...">
                        </div>
                        <button class="btn btn-success" style="white-space: nowrap;" data-bs-toggle="modal" data-bs-target="#bankModal"><i class="fa-solid fa-plus"></i> Add Bank</button>
                    </div>
                </div>
            </div>
            <div class="app-content">
                <div class="container-fluid">
                    <div id="alertBox"></div>
                    <div class="table-responsive">
                        <table class="table table-bordered" id="bankTable">
                            <thead>
                                <tr>
                                    <!-- Inline styles applied directly to each TH element to bypass Bootstrap overrides -->
                                    <th style="background-color: #cccccc !important; color: black !important; width: 60px;" class="text-center text-uppercase">#</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Bank</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Account No.</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">IFSC</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Branch</th>
                                    <th style="background-color: #cccccc !important; color: black !important;" class="text-uppercase">Address</th>
                                    <th style="background-color: #cccccc !important; color: black !important; width: 150px;" class="text-center text-uppercase"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $i = 0;
                                $result = $conn->query("SELECT bank_master_id, bank_name, account_no, ifsc_code, branch_name, address FROM bank_master ORDER BY bank_name, bank_master_id");
                                while ($row = $result->fetch_assoc()): ?>
                                    <tr>
                                        <td class="text-center"><?= ++$i ?></td>
                                        <td class="text-left" style="font-weight: 600 !important;"><?= htmlspecialchars((string)$row['bank_name']) ?></td>
                                        <td><?= htmlspecialchars((string)$row['account_no']) ?></td>
                                        <td><?= htmlspecialchars((string)$row['ifsc_code']) ?></td>
                                        <td><?= htmlspecialchars((string)$row['branch_name']) ?></td>
                                        <td><?= htmlspecialchars((string)$row['address']) ?></td>
                                        <td class="actions text-center">
                                            <div class="dropdown">
                                                <button class="btn btn-sm btn-light" type="button" data-bs-toggle="dropdown" data-bs-strategy="fixed" data-bs-display="static" aria-expanded="false">
                                                    <i class="fa-solid fa-ellipsis-vertical"></i>
                                                </button>
                                                <ul class="dropdown-menu dropdown-menu-end">
                                                    <li>
                                                        <a class="dropdown-item editBtn" href="javascript:void(0);" data-id="<?= (int)$row['bank_master_id'] ?>">
                                                            <i class="fa-solid fa-pen text-warning me-2"></i>Edit
                                                        </a>
                                                    </li>
                                                    <li>
                                                        <a class="dropdown-item deleteBtn" href="javascript:void(0);" data-id="<?= (int)$row['bank_master_id'] ?>" data-name="<?= htmlspecialchars((string)$row['bank_name']) ?>" data-account="<?= htmlspecialchars((string)$row['account_no']) ?>">
                                                            <i class="fa-solid fa-trash text-danger me-2"></i>Delete
                                                        </a>
                                                    </li>
                                                </ul>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                                <?php if ($i === 0): ?>
                                    <tr class="empty-row"><td colspan="7" class="text-center text-muted">No banks yet. Use "Add Bank" to create one.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </main>

        <?php include "./includes/footer.php"; ?>
    </div>

    <!-- Bank Modal -->
    <div class="modal fade" id="bankModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <form id="bankForm">
                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title" id="modalTitle">Bank Form</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body row g-3">
                        <input type="hidden" name="bank_master_id" id="bank_master_id">
                        <input type="hidden" name="action" id="action" value="submit">

                        <div class="col-12">
                            <label for="company_name" style="font-weight:bold">Account Holder (Company Name)</label>
                            <input type="text" name="company_name" id="company_name" class="form-control" maxlength="200" autocomplete="off">
                        </div>

                        <div class="col-md-6">
                            <label for="bank_name" style="font-weight:bold">Bank Name <small class="text-danger">*</small></label>
                            <input type="text" name="bank_name" id="bank_name" class="form-control" maxlength="200" autocomplete="off" required>
                        </div>
                        <div class="col-md-6">
                            <label for="branch_name" style="font-weight:bold">Branch <small class="text-danger">*</small></label>
                            <input type="text" name="branch_name" id="branch_name" class="form-control" maxlength="100" autocomplete="off" required>
                        </div>

                        <div class="col-md-6">
                            <label for="account_no" style="font-weight:bold">Account Number <small class="text-danger">*</small></label>
                            <input type="text" name="account_no" id="account_no" class="form-control" maxlength="50" autocomplete="off" required>
                        </div>
                        <div class="col-md-6">
                            <label for="ifsc_code" style="font-weight:bold">IFSC Code <small class="text-danger">*</small></label>
                            <input type="text" name="ifsc_code" id="ifsc_code" class="form-control text-uppercase" maxlength="11" autocomplete="off" required>
                        </div>

                        <div class="col-12">
                            <label for="address" style="font-weight:bold">Address</label>
                            <textarea name="address" id="address" class="form-control" rows="2" maxlength="200"></textarea>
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

            // What is linked to the bank being edited, as text (set when the edit form opens)
            let usedText = "";

            // Search filter
            $("#searchInput").on("keyup", function() {
                const search = this.value.toLowerCase();
                $("#bankTable tbody tr:not(.empty-row)").each(function() {
                    $(this).toggle($(this).text().toLowerCase().includes(search));
                });
            });

            // Reset modal for a new bank
            $("[data-bs-target='#bankModal']").on("click", function() {
                $("#bankForm")[0].reset();
                $("#bank_master_id").val("");
                $("#action").val("submit");
                $("#modalTitle").text("Add Bank");
                usedText = "";
            });

            // Fetch a row for edit
            $(document).on("click", ".editBtn", function() {
                const bank_master_id = $(this).data("id");
                $.ajax({
                    url: "",
                    type: "POST",
                    data: {
                        action: "fetch",
                        bank_master_id: bank_master_id
                    },
                    dataType: "json",
                    success: function(response) {
                        if (response.status === "success") {
                            const data = response.data;
                            $("#bank_master_id").val(data.bank_master_id || "");
                            $("#company_name").val(data.company_name || "");
                            $("#bank_name").val(data.bank_name || "");
                            $("#branch_name").val(data.branch_name || "");
                            $("#account_no").val(data.account_no || "");
                            $("#ifsc_code").val(data.ifsc_code || "");
                            $("#address").val(data.address || "");
                            usedText = data.used_text || "";

                            $("#action").val("submit");
                            $("#modalTitle").text("Edit Bank");
                            new bootstrap.Modal(document.getElementById("bankModal")).show();
                        } else {
                            Swal.fire("Error", response.message, "error");
                        }
                    },
                    error: function() {
                        Swal.fire("Error", "Error fetching bank", "error");
                    }
                });
            });

            // Handle form submission (Save = insert, Update = edit)
            $("#bankForm").on("submit", function(e) {
                e.preventDefault();

                const isUpdate = $("#bank_master_id").val() !== "";
                const formData = $(this).serialize();

                let text = "The bank will be added to the list.";
                if (isUpdate) {
                    text = usedText !== ""
                        ? "This bank is linked to " + usedText + ". Changing it changes how they print."
                        : "The bank details will be updated.";
                }

                Swal.fire({
                    title: isUpdate ? "Update this bank?" : "Add this bank?",
                    text: text,
                    icon: isUpdate && usedText !== "" ? "warning" : "question",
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

            // Handle delete
            $(document).on("click", ".deleteBtn", function() {
                const bank_master_id = $(this).data("id");
                const name = $(this).data("name");
                const account = String($(this).data("account"));

                Swal.fire({
                    title: "Delete this bank?",
                    html: $("<div>").append(
                        $("<span>").text(`"${name}" will be deleted. A bank that has any data linked to it cannot be deleted.`),
                        "<br><br>Type the Account No. ",
                        $("<strong>").text(account),
                        " below to confirm:"
                    ).html(),
                    icon: "warning",
                    input: "text",
                    inputPlaceholder: account,
                    showCancelButton: true,
                    reverseButtons: true,
                    confirmButtonText: "Yes, delete",
                    confirmButtonColor: "#dc3545",
                    cancelButtonText: "Cancel",
                    preConfirm: function(value) {
                        if (String(value).replace(/\s+/g, "") !== account) {
                            Swal.showValidationMessage("Account No. does not match. Type it exactly as shown to confirm.");
                            return false;
                        }
                        return value;
                    }
                }).then((result) => {
                    if (!result.isConfirmed) return;

                    $.ajax({
                        url: "",
                        type: "POST",
                        data: {
                            action: "delete",
                            bank_master_id: bank_master_id,
                            confirm_account_no: result.value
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
