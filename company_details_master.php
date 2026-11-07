<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

// Handle AJAX requests
if (isset($_POST['action'])) {
    header('Content-Type: application/json');

    // Update
    if ($_POST['action'] == 'submit') {
        $company_details_id = (int)$_POST['company_details_id'];
        $company_name = htmlspecialchars(trim($_POST['company_name']));
        $state = htmlspecialchars(trim($_POST['state']));
        $state_code = htmlspecialchars(trim($_POST['state_code']));
        $regd_office = htmlspecialchars(trim($_POST['regd_office']));
        $place_of_despatch = htmlspecialchars(trim($_POST['place_of_despatch']));
        $gstin = htmlspecialchars(trim($_POST['gstin']));
        $cin = htmlspecialchars(trim($_POST['cin']));
        $pan_no = htmlspecialchars(trim($_POST['pan_no']));
        $email = htmlspecialchars(trim($_POST['email']));
        $phone_no = htmlspecialchars(trim($_POST['phone_no']));
        $phone_no2 = htmlspecialchars(trim($_POST['phone_no2']));
        $msme = htmlspecialchars(trim($_POST['msme']));

        $sql = "UPDATE company_details_master SET company_name=?, state=?, state_code=?, regd_office=?, place_of_despatch=?, gstin=?, cin=?, pan_no=?, email=?, phone_no=?, phone_no2=?, msme=? WHERE company_details_id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ssssssssssssi", $company_name, $state, $state_code, $regd_office, $place_of_despatch, $gstin, $cin, $pan_no, $email, $phone_no, $phone_no2, $msme, $company_details_id);

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'Company details updated successfully']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $stmt->error]);
        }
        exit();
    }

    // Fetch company details data
    if ($_POST['action'] == 'fetch') {
        $company_details_id = (int)$_POST['company_details_id'];
        $sql = "SELECT company_details_id, company_name, state, state_code, regd_office, place_of_despatch, gstin, cin, pan_no, email, phone_no, phone_no2, msme FROM company_details_master WHERE company_details_id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $company_details_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            $row = array_map(fn($v) => is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES | ENT_HTML5) : $v, $row);
            echo json_encode(['status' => 'success', 'data' => $row]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Company details not found']);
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
    <title>Company Details Master</title>
    <?php include "./plugins/header_links.php"; ?>
    <script src="./includes/common.js"></script>
    <style>
        /* Center container and establish modern layout styling */
        .company-container {
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 1.5rem 0;
            min-height: 70vh;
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
            font-size: 1.25rem; /* Reduced from 1.65rem to prevent spill over */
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
            min-width: 0; /* Prevents flex/grid children from bursting out */
        }

        .company-field label {
            display: block;
            font-size: 0.7rem; /* Optimized down for a cleaner footprint */
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #8a93a2;
            margin-bottom: 0.2rem;
        }

        .company-field span {
            display: block;
            font-size: 0.95rem; /* Reduced from 1.15rem to keep text unified and crisp */
            font-weight: 500;
            color: #212529;
            word-break: break-all; /* Fallback for strings without default breaks like GSTIN/CIN */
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
        }

        .company-card-footer .btn {
            padding: 0.4rem 1.5rem;
            font-size: 0.875rem;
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
                        $result = $conn->query("SELECT company_details_id, company_name, state, state_code, regd_office, place_of_despatch, gstin, cin, pan_no, email, phone_no, phone_no2, msme FROM company_details_master ORDER BY company_name ASC");
                        while ($row = $result->fetch_assoc()):
                            $companyName = htmlspecialchars_decode($row['company_name']);
                        ?>
                            <div class="company-card">
                                <div class="company-card-accent"></div>
                                <div class="company-card-header bg-danger text-white">
                                    <div class="company-logo-container">
                                        <img src="dist/assets/img/showlite.png" alt="AdminLTE Logo"/>
                                    </div>
                                    <div class="company-card-header-text">
                                        <span class="eyebrow">Company Profile</span>
                                        <h5><?= $companyName ?: 'Unnamed Company' ?></h5>
                                    </div>
                                </div>
                                <div class="company-card-body">
                                    <div class="company-field-row">
                                        <div class="company-field">
                                            <label>State</label>
                                            <span><?= htmlspecialchars_decode($row['state']) ?></span>
                                        </div>
                                        <div class="company-field">
                                            <label>State Code</label>
                                            <span><?= htmlspecialchars_decode($row['state_code']) ?></span>
                                        </div>
                                    </div>
                                    <div class="company-field-row full">
                                        <div class="company-field">
                                            <label>Registered Office</label>
                                            <span><?= htmlspecialchars_decode($row['regd_office']) ?></span>
                                        </div>
                                    </div>
                                    <div class="company-field-row full">
                                        <div class="company-field">
                                            <label>Place of Despatch</label>
                                            <span><?= htmlspecialchars_decode($row['place_of_despatch']) ?></span>
                                        </div>
                                    </div>
                                    <div class="company-field-row">
                                        <div class="company-field">
                                            <label>GSTIN</label>
                                            <span><?= htmlspecialchars_decode($row['gstin']) ?></span>
                                        </div>
                                        <div class="company-field">
                                            <label>CIN</label>
                                            <span><?= htmlspecialchars_decode($row['cin']) ?></span>
                                        </div>
                                    </div>
                                    <div class="company-field-row">
                                        <div class="company-field">
                                            <label>PAN No</label>
                                            <span><?= htmlspecialchars_decode($row['pan_no']) ?></span>
                                        </div>
                                        <div class="company-field">
                                            <label>Phone No</label>
                                            <span><?= htmlspecialchars_decode($row['phone_no']) ?></span>
                                            <?php if(!empty($row['phone_no2'])): ?>
                                                <span><?= htmlspecialchars_decode($row['phone_no2']) ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div class="company-field-row">
                                        <div class="company-field">
                                            <label>Email</label>
                                            <span><?= htmlspecialchars_decode($row['email']) ?></span>
                                        </div>
                                        <div class="company-field">
                                            <label>MSME</label>
                                            <span><?= htmlspecialchars_decode($row['msme']) ?></span>
                                        </div>
                                    </div>
                                </div>
                                <div class="company-card-footer">
                                    <button class="btn btn-sm btn-warning editBtn" data-id="<?= $row['company_details_id'] ?>">Edit</button>
                                </div>
                            </div>
                        <?php endwhile; ?>
                    </div>
                </div>
            </div>
        </main>
        <?php include "./includes/footer.php"; ?>
    </div>

    <!-- Company Details Modal -->
    <div class="modal fade" id="companyDetailsModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <form id="companyDetailsForm">
                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title" id="modalTitle">Edit Company Details</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body row g-3">
                        <input type="hidden" name="company_details_id" id="company_details_id">
                        <input type="hidden" name="action" id="action" value="submit">
                        <div class="col-md-6">
                            <label style="font-weight:bold">Company Name</label>
                            <input type="text" name="company_name" id="company_name" class="form-control" maxlength="100">
                        </div>
                        <div class="col-md-6">
                            <label style="font-weight:bold">State</label>
                            <input type="text" name="state" id="state" class="form-control" maxlength="50">
                        </div>
                        <div class="col-md-6">
                            <label style="font-weight:bold">State Code</label>
                            <input type="text" name="state_code" id="state_code" class="form-control" maxlength="10">
                        </div>
                        <div class="col-md-6">
                            <label style="font-weight:bold">Registered Office</label>
                            <input type="text" name="regd_office" id="regd_office" class="form-control" maxlength="255">
                        </div>
                        <div class="col-md-6">
                            <label style="font-weight:bold">Place of Despatch</label>
                            <input type="text" name="place_of_despatch" id="place_of_despatch" class="form-control" maxlength="255">
                        </div>
                        <div class="col-md-6">
                            <label style="font-weight:bold">GSTIN</label>
                            <input type="text" name="gstin" id="gstin" class="form-control" maxlength="15">
                        </div>
                        <div class="col-md-6">
                            <label style="font-weight:bold">CIN</label>
                            <input type="text" name="cin" id="cin" class="form-control" maxlength="21">
                        </div>
                        <div class="col-md-6">
                            <label style="font-weight:bold">PAN No</label>
                            <input type="text" name="pan_no" id="pan_no" class="form-control" maxlength="10">
                        </div>
                        <div class="col-md-6">
                            <label style="font-weight:bold">Email</label>
                            <input type="email" name="email" id="email" class="form-control" maxlength="100">
                        </div>
                        <div class="col-md-6">
                            <label style="font-weight:bold">Phone No</label>
                            <input type="text" name="phone_no" id="phone_no" class="form-control" maxlength="15">
                        </div>
                        <div class="col-md-6">
                            <label style="font-weight:bold">Alternative Phone No</label>
                            <input type="text" name="phone_no2" id="phone_no2" class="form-control" maxlength="15">
                        </div>
                        <div class="col-md-6">
                            <label style="font-weight:bold">MSME</label>
                            <input type="text" name="msme" id="msme" class="form-control" maxlength="25">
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
            // Fetch company details data for edit
            $(document).on("click", ".editBtn", function() {
                const company_details_id = $(this).data("id");
                $.ajax({
                    url: "",
                    type: "POST",
                    data: {
                        action: "fetch",
                        company_details_id: company_details_id
                    },
                    dataType: "json",
                    success: function(response) {
                        if (response.status === "success") {
                            const data = response.data;
                            $("#company_details_id").val(data.company_details_id || "");
                            $("#company_name").val(data.company_name || "");
                            $("#state").val(data.state || "");
                            $("#state_code").val(data.state_code || "");
                            $("#regd_office").val(data.regd_office || "");
                            $("#place_of_despatch").val(data.place_of_despatch || "");
                            $("#gstin").val(data.gstin || "");
                            $("#cin").val(data.cin || "");
                            $("#pan_no").val(data.pan_no || "");
                            $("#email").val(data.email || "");
                            $("#phone_no").val(data.phone_no || "");
                            $("#phone_no2").val(data.phone_no2 || "");
                            $("#msme").val(data.msme || "");
                            $("#action").val("submit");
                            $("#modalTitle").text("Edit Company Details");
                            new bootstrap.Modal(document.getElementById("companyDetailsModal")).show();
                        } else {
                            Swal.fire("Error", response.message, "error");
                        }
                    },
                    error: function(xhr, status, error) {
                        Swal.fire("Error", "Error fetching company details: " + error, "error");
                    }
                });
            });

            // Handle company details form submission with SweetAlert confirmation
            $("#companyDetailsForm").on("submit", function(e) {
                e.preventDefault();

                const formData = $(this).serialize();

                Swal.fire({
                    title: "Save changes?",
                    text: "This company's details will be updated.",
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