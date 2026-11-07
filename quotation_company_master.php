<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

// Handle AJAX requests
if (isset($_POST['action'])) {
    header('Content-Type: application/json');

    // Insert
    if ($_POST['action'] == 'insert') {
        $company_name = htmlspecialchars(trim($_POST['company_name']));
        $cin_number = htmlspecialchars(trim($_POST['cin_number']));
        $quotation_tag = htmlspecialchars(trim($_POST['quotation_tag']));
        $mobile_no1 = htmlspecialchars(trim($_POST['mobile_no1']));
        $mobile_no2 = htmlspecialchars(trim($_POST['mobile_no2']));
        $email_id = htmlspecialchars(trim($_POST['email_id']));
        $company_address = htmlspecialchars(trim($_POST['company_address']));
        $pan = htmlspecialchars(trim($_POST['pan']));
        $gstin = htmlspecialchars(trim($_POST['gstin']));
        $state_name = htmlspecialchars(trim($_POST['state_name']));
        $state_code = htmlspecialchars(trim($_POST['state_code']));

        $sql = "INSERT INTO quotation_company_master (company_name, cin_number, quotation_tag, mobile_no1, mobile_no2, email_id, company_address, pan, gstin, state_name, state_code) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sssssssssss", $company_name, $cin_number, $quotation_tag, $mobile_no1, $mobile_no2, $email_id, $company_address, $pan, $gstin, $state_name, $state_code);

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'Company added successfully']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $stmt->error]);
        }
        exit();
    }

    // Update
    if ($_POST['action'] == 'update') {
        $company_id = (int)$_POST['company_id'];
        $company_name = htmlspecialchars(trim($_POST['company_name']));
        $cin_number = htmlspecialchars(trim($_POST['cin_number']));
        $quotation_tag = htmlspecialchars(trim($_POST['quotation_tag']));
        $mobile_no1 = htmlspecialchars(trim($_POST['mobile_no1']));
        $mobile_no2 = htmlspecialchars(trim($_POST['mobile_no2']));
        $email_id = htmlspecialchars(trim($_POST['email_id']));
        $company_address = htmlspecialchars(trim($_POST['company_address']));
        $pan = htmlspecialchars(trim($_POST['pan']));
        $gstin = htmlspecialchars(trim($_POST['gstin']));
        $state_name = htmlspecialchars(trim($_POST['state_name']));
        $state_code = htmlspecialchars(trim($_POST['state_code']));

        $sql = "UPDATE quotation_company_master SET company_name=?, cin_number=?, quotation_tag=?, mobile_no1=?, mobile_no2=?, email_id=?, company_address=?, pan=?, gstin=?, state_name=?, state_code=? WHERE company_id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sssssssssssi", $company_name, $cin_number, $quotation_tag, $mobile_no1, $mobile_no2, $email_id, $company_address, $pan, $gstin, $state_name, $state_code, $company_id);

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'Company updated successfully']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $stmt->error]);
        }
        exit();
    }

    // Fetch company data
    if ($_POST['action'] == 'fetch') {
        $company_id = (int)$_POST['company_id'];
        $sql = "SELECT company_id, company_name, cin_number, quotation_tag, mobile_no1, mobile_no2, email_id, company_address, pan, gstin, state_name, state_code FROM quotation_company_master WHERE company_id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $company_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            echo json_encode(['status' => 'success', 'data' => $row]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Company not found']);
        }
        exit();
    }

    // Delete
    if ($_POST['action'] == 'delete') {
        $company_id = (int)$_POST['company_id'];
        $sql = "DELETE FROM quotation_company_master WHERE company_id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $company_id);

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'Company deleted successfully']);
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
    <title>Quotation Company Master</title>
    <?php include "./plugins/header_links.php"; ?>
    <script src="./includes/common.js"></script>
    <style>
        /* Center container and establish modern layout styling */
        .company-container {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            align-items: flex-start;
            gap: 1.5rem;
            padding: 1.5rem 0;
        }

        .company-toolbar {
            display: flex;
            justify-content: flex-end;
            padding: 1rem 0 0 0;
        }

        /* Adjusted maximum width slightly to accommodate standard data inputs gracefully */
        .company-card {
            background: #fff;
            border-radius: 0.75rem;
            overflow: hidden;
            box-shadow: 0 4px 18px rgba(0, 0, 0, 0.08);
            border: 1px solid #e9ecef;
            transition: box-shadow 0.15s ease, transform 0.15s ease;
            width: 100%;
            max-width: 600px;
        }

        .company-card:hover {
            box-shadow: 0 10px 28px rgba(0, 0, 0, 0.12);
            transform: translateY(-2px);
        }

        .company-card-accent {
            height: 5px;
            background: linear-gradient(90deg, #212529 0%, #495057 100%);
        }

        .company-card-header {
            padding: 1rem 1.25rem;
            display: flex;
            align-items: center;
            gap: 1.25rem;
        }

        /* Rectangle container tailored to fit the brand logo without stretching */
        .company-logo-container {
            flex: 0 0 auto;
            width: 80px;
            height: 50px;
            background: #ffffff;
            border-radius: 4px;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 4px;
            box-shadow: 0 2px 6px rgba(0,0,0,0.08);
        }

        .company-logo-container img {
            max-width: 100%;
            max-height: 100%;
            object-fit: contain;
        }

        .company-card-header-text {
            min-width: 0;
            flex: 1;
        }

        .company-card-header-text .eyebrow {
            display: block;
            font-size: 0.7rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            margin-bottom: 0.15rem;
            opacity: 0.85;
        }

        .company-card-header h5 {
            margin: 0;
            font-size: 1.25rem;
            font-weight: 700;
            letter-spacing: 0.01em;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .company-card-body {
            padding: 1.25rem;
        }

        .company-field-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem 1.25rem;
            margin-bottom: 1rem;
        }

        .company-field-row.full {
            grid-template-columns: 1fr;
        }

        .company-field-row:last-child {
            margin-bottom: 0;
        }

        .company-field {
            padding-left: 0.75rem;
            border-left: 3px solid #e9ecef;
            min-width: 0;
        }

        .company-field label {
            display: block;
            font-size: 0.7rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #8a93a2;
            margin-bottom: 0.2rem;
        }

        .company-field span {
            display: block;
            font-size: 0.95rem;
            font-weight: 500;
            color: #212529;
            word-break: break-all;
            overflow-wrap: break-word;
        }

        .company-field span:empty::after {
            content: "—";
            color: #ced4da;
            font-weight: 400;
        }

        .company-card-footer {
            border-top: 1px solid #f1f3f5;
            padding: 0.75rem 1.25rem;
            display: flex;
            justify-content: flex-end;
            gap: 0.5rem;
        }

        .company-card-footer .btn {
            padding: 0.4rem 1.5rem;
            font-size: 0.875rem;
        }

        .company-empty-state {
            width: 100%;
            text-align: center;
            padding: 3rem 1rem;
            color: #8a93a2;
        }
    </style>
</head>
<body class="layout-fixed sidebar-expand-lg sidebar-mini bg-white">
    <div class="app-wrapper">
        <?php include "./includes/sidebar.php"; ?>
        <?php include "./includes/navbar.php"; ?>
        <main class="app-main pt-3">
            <div class="app-content">
                <div class="container-fluid">
                    <div id="alertBox"></div>

                    <!-- Centered Layout Wrapper -->
                    <div class="company-container">
                        <?php
                        $result = $conn->query("SELECT company_id, company_name, cin_number, quotation_tag, mobile_no1, mobile_no2, email_id, company_address, pan, gstin, state_name, state_code FROM quotation_company_master ORDER BY company_name ASC");
                        if ($result && $result->num_rows > 0):
                            while ($row = $result->fetch_assoc()):
                                $companyName = htmlspecialchars_decode($row['company_name']);
                        ?>
                            <div class="company-card">
                                <div class="company-card-accent"></div>
                                <div class="company-card-header bg-danger text-white">
                                    <div class="company-logo-container">
                                        <img src="dist/assets/img/showlite.png" alt="Company Logo"/>
                                    </div>
                                    <div class="company-card-header-text">
                                        <span class="eyebrow">Quotation Company Profile</span>
                                        <h5><?= $companyName ?: 'Unnamed Company' ?></h5>
                                    </div>
                                </div>
                                <div class="company-card-body">
                                    <div class="company-field-row">
                                        <div class="company-field">
                                            <label>Quotation Tag</label>
                                            <span><?= htmlspecialchars_decode($row['quotation_tag']) ?></span>
                                        </div>
                                        <div class="company-field">
                                            <label>State Name</label>
                                            <span><?= htmlspecialchars_decode($row['state_name']) ?></span>
                                        </div>
                                    </div>
                                    <div class="company-field-row full">
                                        <div class="company-field">
                                            <label>Address</label>
                                            <span><?= htmlspecialchars_decode($row['company_address']) ?></span>
                                        </div>
                                    </div>
                                    <div class="company-field-row">
                                        <div class="company-field">
                                            <label>GSTIN</label>
                                            <span><?= htmlspecialchars_decode($row['gstin']) ?></span>
                                        </div>
                                        <div class="company-field">
                                            <label>CIN Number</label>
                                            <span><?= htmlspecialchars_decode($row['cin_number']) ?></span>
                                        </div>
                                    </div>
                                    <div class="company-field-row">
                                        <div class="company-field">
                                            <label>PAN</label>
                                            <span><?= htmlspecialchars_decode($row['pan']) ?></span>
                                        </div>
                                        <div class="company-field">
                                            <label>State Code</label>
                                            <span><?= htmlspecialchars_decode($row['state_code']) ?></span>
                                        </div>
                                    </div>
                                    <div class="company-field-row">
                                        <div class="company-field">
                                            <label>Mobile No</label>
                                            <span><?= htmlspecialchars_decode($row['mobile_no1']) ?></span>
                                            <?php if (!empty($row['mobile_no2'])): ?>
                                                <span><?= htmlspecialchars_decode($row['mobile_no2']) ?></span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="company-field">
                                            <label>Email ID</label>
                                            <span><?= htmlspecialchars_decode($row['email_id']) ?></span>
                                        </div>
                                    </div>
                                </div>
                                <div class="company-card-footer">
                                    <button class="btn btn-sm btn-warning editBtn" data-id="<?= $row['company_id'] ?>">Edit</button>
                                </div>
                            </div>
                        <?php
                            endwhile;
                        else:
                        ?>
                            <div class="company-empty-state">
                                <p class="mb-0">No companies added yet.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </main>
        <?php include "./includes/footer.php"; ?>
    </div>

    <!-- Company Modal -->
    <div class="modal fade" id="companyModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <form id="companyForm">
                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title" id="modalTitle">Edit Company</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body row g-3">
                        <input type="hidden" name="company_id" id="company_id">
                        <input type="hidden" name="action" id="action" value="insert">
                        <div class="col-md-6">
                            <label style="font-weight:bold">Company Name</label>
                            <input type="text" name="company_name" id="company_name" class="form-control" maxlength="100" required>
                        </div>
                        <div class="col-md-6">
                            <label style="font-weight:bold">Quotation Tag</label>
                            <input type="text" name="quotation_tag" id="quotation_tag" class="form-control" maxlength="50">
                        </div>
                        <div class="col-md-6">
                            <label style="font-weight:bold">State Name</label>
                            <input type="text" name="state_name" id="state_name" class="form-control" maxlength="50">
                        </div>
                        <div class="col-md-6">
                            <label style="font-weight:bold">State Code</label>
                            <input type="text" name="state_code" id="state_code" class="form-control" maxlength="10">
                        </div>
                        <div class="col-md-6">
                            <label style="font-weight:bold">GSTIN</label>
                            <input type="text" name="gstin" id="gstin" class="form-control" maxlength="15">
                        </div>
                        <div class="col-md-6">
                            <label style="font-weight:bold">CIN Number</label>
                            <input type="text" name="cin_number" id="cin_number" class="form-control" maxlength="21">
                        </div>
                        <div class="col-md-6">
                            <label style="font-weight:bold">PAN</label>
                            <input type="text" name="pan" id="pan" class="form-control" maxlength="10">
                        </div>
                        <div class="col-md-6">
                            <label style="font-weight:bold">Email ID</label>
                            <input type="email" name="email_id" id="email_id" class="form-control" maxlength="100">
                        </div>
                        <div class="col-md-6">
                            <label style="font-weight:bold">Mobile No 1</label>
                            <input type="text" name="mobile_no1" id="mobile_no1" class="form-control" maxlength="15">
                        </div>
                        <div class="col-md-6">
                            <label style="font-weight:bold">Mobile No 2</label>
                            <input type="text" name="mobile_no2" id="mobile_no2" class="form-control" maxlength="15">
                        </div>
                        <div class="col-md-12">
                            <label style="font-weight:bold">Address</label>
                            <textarea name="company_address" id="company_address" class="form-control" maxlength="255" rows="3"></textarea>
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
            // Fetch company data for edit
            $(document).on("click", ".editBtn", function() {
                const company_id = $(this).data("id");
                $.ajax({
                    url: "",
                    type: "POST",
                    data: {
                        action: "fetch",
                        company_id: company_id
                    },
                    dataType: "json",
                    success: function(response) {
                        if (response.status === "success") {
                            const data = response.data;
                            $("#company_id").val(data.company_id || "");
                            $("#company_name").val(data.company_name || "");
                            $("#cin_number").val(data.cin_number || "");
                            $("#quotation_tag").val(data.quotation_tag || "");
                            $("#mobile_no1").val(data.mobile_no1 || "");
                            $("#mobile_no2").val(data.mobile_no2 || "");
                            $("#email_id").val(data.email_id || "");
                            $("#company_address").val(data.company_address || "");
                            $("#pan").val(data.pan || "");
                            $("#gstin").val(data.gstin || "");
                            $("#state_name").val(data.state_name || "");
                            $("#state_code").val(data.state_code || "");
                            $("#action").val("update");
                            $("#modalTitle").text("Edit Company");
                            new bootstrap.Modal(document.getElementById("companyModal")).show();
                        } else {
                            Swal.fire("Error", response.message, "error");
                        }
                    },
                    error: function() {
                        Swal.fire("Error", "Error fetching company data", "error");
                    }
                });
            });

            // Handle company form submission with SweetAlert confirmation
            $("#companyForm").on("submit", function(e) {
                e.preventDefault();

                const formData = $(this).serialize();

                Swal.fire({
                    title: "Save changes?",
                    text: "This company's details will be saved.",
                    icon: "question",
                    showCancelButton: true,
                    confirmButtonText: "Yes, save",
                    cancelButtonText: "Cancel",
                    reverseButtons: true,
                    confirmButtonColor: "#357ddc"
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
