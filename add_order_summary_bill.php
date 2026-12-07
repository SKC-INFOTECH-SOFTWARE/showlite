<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

$alert_message = '';
$alert_type = '';

if (isset($_SESSION['alert_message'])) {
    $alert_message = htmlspecialchars($_SESSION['alert_message']);
    $alert_type = $_SESSION['alert_type'];
    unset($_SESSION['alert_message'], $_SESSION['alert_type']);
}
$bill_entry_id = $_GET['bill_entry_id'] ?? null;

if (isset($_POST['save_bill_summary'])) {
    $bill_entry_id = $_POST['bill_entry_id'] ?? '';
    $challan_id = $_POST['challan_id'] ?? '';
    $billing_terms_id = $_POST['billing_terms_id'] ?? '';
    $narration = trim((string)($_POST['narration'] ?? ''));
    $total_ordered = $_POST['total_ordered'] ?? 0;
    $total_previous = $_POST['total_previous'] ?? 0;
    $total_this_bill = $_POST['total_this_bill'] ?? 0;
    $total_qty_all = $_POST['total_qty_all'] ?? 0;
    $total_amount_all = $_POST['total_amount_all'] ?? 0;
    $wo_value_percentage = $_POST['wo_value_percentage'] ?? 0;
    $bill_for_parcentage_value = $_POST['bill_for_parcentage_value'] ?? 0;

    $sql = "INSERT INTO bill_summary_of_work_order_challan (
                bill_entry_id, 
                challan_id, 
                billing_terms_id, 
                narration, 
                total_ordered, 
                total_previous, 
                total_this_bill, 
                total_qty_all, 
                total_amount_all, 
                wo_value_percentage, 
                bill_for_parcentage_value
            ) VALUES (
                ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?
            )";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param(
        "ssssddddddd",
        $bill_entry_id,
        $challan_id,
        $billing_terms_id,
        $narration,
        $total_ordered,
        $total_previous,
        $total_this_bill,
        $total_qty_all,
        $total_amount_all,
        $wo_value_percentage,
        $bill_for_parcentage_value
    );

    $stmt->execute();
    $bill_summary_id = $conn->insert_id;

    // Insert into bill_summary_details
    $work_order_detail_id = $_POST['work_order_detail_id'] ?? [];
    $window_no = $_POST['window_no'] ?? [];
    $width = $_POST['width'] ?? [];
    $height = $_POST['height'] ?? [];
    $location = $_POST['location'] ?? [];
    $description = $_POST['description'] ?? [];
    $order_qty = $_POST['order_qty'] ?? [];
    $previous_qty = $_POST['previous_qty'] ?? [];
    $this_challan = $_POST['this_challan'] ?? [];
    $total_qty = $_POST['total_qty'] ?? [];
    $rate = $_POST['rate'] ?? [];
    $total_amount = $_POST['total_amount'] ?? [];

    $sql_details = "INSERT INTO bill_summary_details (
                bill_summary_id, work_order_detail_id, window_no, width, height, location, description,
                order_qty, previous_qty, this_challan, total_qty, rate, total_amount
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

    $stmt_details = $conn->prepare($sql_details);
    for ($i = 0; $i < count($window_no); $i++) {
        $stmt_details->bind_param(
            "iisssssdddddd",
            $bill_summary_id,
            $work_order_detail_id[$i],
            $window_no[$i],
            $width[$i],
            $height[$i],
            $location[$i],
            $description[$i],
            $order_qty[$i],
            $previous_qty[$i],
            $this_challan[$i],
            $total_qty[$i],
            $rate[$i],
            $total_amount[$i]
        );
        $stmt_details->execute();
    }
    $stmt_details->close();
    $stmt->close();

    $_SESSION['alert_message'] = 'Bill summary saved successfully!';
    $_SESSION['alert_type'] = 'success';
    header("Location: wo_bill_entry.php?bill_entry_id=" . $bill_entry_id);
    exit();
}

$bill_entry = null;
$work_order_details = [];
$previous_quantities = [];

// Fetch bill entry and work order details
if (isset($_GET['bill_entry_id'])) {
    $sql = "SELECT be.*, wo.*, be.bill_date AS bill_date, be.work_order_id AS work_order_id,
                   c.name AS client_name, s.site_name AS site_name, bh.bill_header AS description_on_bill
            FROM bill_entries be
            LEFT JOIN work_orders wo ON be.work_order_id = wo.work_order_id
            LEFT JOIN client_master c ON be.client_id = c.client_id
            LEFT JOIN site_master s ON be.site_id = s.site_id
            LEFT JOIN bill_header_master bh ON be.bill_header_id = bh.bill_header_id
            WHERE be.bill_entry_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $bill_entry_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $bill_entry = $result->fetch_assoc();
    $stmt->close();

    if ($bill_entry) {
        $work_order_id = $bill_entry['work_order_id'];

        // Fetch previous quantities per work_order_detail_id (not window_no: window_no is
        // only unique within a single work order, not globally, so joining on the int PK
        // here avoids relying on that coincidence).
        $sql_previous = "SELECT wod.work_order_detail_id, COALESCE(SUM(active_bsd.this_challan), 0) AS sum_this_challan
                         FROM work_order_details wod
                         LEFT JOIN (
                             SELECT bsd.work_order_detail_id, bsd.this_challan
                             FROM bill_summary_details bsd
                             JOIN bill_summary_of_work_order_challan bs ON bsd.bill_summary_id = bs.bill_summary_id
                             JOIN bill_entries be ON bs.bill_entry_id = be.bill_entry_id
                         ) active_bsd ON active_bsd.work_order_detail_id = wod.work_order_detail_id
                         WHERE wod.work_order_id = ?
                         GROUP BY wod.work_order_detail_id";
        $stmt_previous = $conn->prepare($sql_previous);
        $stmt_previous->bind_param("i", $work_order_id);
        $stmt_previous->execute();
        $result_previous = $stmt_previous->get_result();
        while ($row = $result_previous->fetch_assoc()) {
            $previous_quantities[$row['work_order_detail_id']] = $row['sum_this_challan'];
        }
        $stmt_previous->close();

        // Fetch work order details
        $sql = "SELECT work_order_detail_id, window_no, width, height, location, description, quantity, unit_rate, total_amount 
                FROM work_order_details 
                WHERE work_order_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $work_order_id);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $work_order_details[] = $row;
        }
        $stmt->close();
    }
}

// Fetch used challan_ids and billing_terms_ids for the current bill_entry_id
$used_challan_ids = [];
$used_billing_terms_ids = [];
if ($bill_entry_id) {
    $stmt = $conn->prepare("SELECT challan_id, billing_terms_id FROM bill_summary_of_work_order_challan WHERE bill_entry_id = ?");
    $stmt->bind_param("i", $bill_entry_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $used_challan_ids[] = $row['challan_id'];
        $used_billing_terms_ids[] = $row['billing_terms_id'];
    }
    $stmt->close();
}
?>
<!doctype html>
<html lang="en">

<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>Add Order Summary</title>
    <?php include "./plugins/header_links.php"; ?>
    <style>
        body {
            margin: 0;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            border: 1px solid #9da0a3;
        }

        td {
            border: 1px solid #9da0a3 !important;
            text-align: left;
            font-size: 12px !important;
            vertical-align: middle;
        }

        th {
            border: 1px solid #9da0a3 !important;
            text-align: center;
            font-size: 12px !important;
            background-color: #507596 !important;
            color: white !important;
        }

        tbody tr:nth-child(even) {
            background-color: rgba(0, 0, 0, 0.05) !important;
        }

        tbody tr:hover {
            background-color: rgba(0, 0, 0, 0.1) !important;
        }

        button {
            font-size: 14px !important;
            padding: 1px 3px !important;
            margin: 0 !important;
            border: none !important;
            cursor: pointer !important;
            border-radius: 2px !important;
        }

        .btn-add {
            background-color: rgb(0, 185, 62) !important;
            color: white !important;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.5) !important;
        }

        .btn-add:hover {
            background-color: rgb(2, 126, 53) !important;
            color: white !important;
        }

        .btn-remove {
            background-color: transparent !important;
            color: #c82333 !important;
            box-shadow: none !important;
        }

        .btn-remove:hover {
            background-color: rgba(200, 35, 51, 0.1) !important;
            color: #8f1420 !important;
        }

        input,
        textarea,
        select {
            width: 100% !important;
            box-sizing: border-box !important;
            border: none !important;
            font-size: 10px !important;
            padding: 1px !important;
        }

        .form-control,
        .form-select {
            font-size: 14px !important;
            padding: 5px !important;
        }

        .card-body {
            padding: 5px !important;
        }

        .app-content {
            padding: 5px !important;
        }

        .form-label {
            font-size: 12px !important;
            margin-bottom: 1px !important;
            font-weight: 700 !important;
        }

        .mb-2 {
            margin-bottom: 5px !important;
        }

        h5 {
            font-size: 14px !important;
            margin: 5px 0 !important;
            font-weight: 600 !important;
        }

        .btn-success {
            background-color: rgb(0, 185, 62) !important;
            color: white !important;
            padding: 5px 10px !important;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.5) !important;
        }

        .btn-success:hover {
            background-color: rgb(2, 126, 53) !important;
            color: white !important;
        }

        .btn-primary {
            background-color: #507596 !important;
            color: white !important;
            padding: 5px 10px !important;
        }

        .btn-primary:hover {
            background-color: #3d5a75 !important;
            color: white !important;
        }

        .btn-danger {
            background-color: rgb(243, 3, 27) !important;
            color: white !important;
            padding: 5px 10px !important;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.5) !important;
        }

        .btn-danger:hover {
            background-color: rgb(218, 1, 8) !important;
            color: white !important;
        }

        input:focus,
        select:focus,
        textarea:focus {
            border-color: #507596 !important;
            box-shadow: 0 0 0 2px rgba(80, 117, 150, 0.25) !important;
        }

        input[readonly],
        textarea[readonly] {
            background-color: #eef1f4 !important;
            color: #6c757d !important;
        }

        thead tr {
            position: sticky;
            top: 0;
            z-index: 2;
        }

        tfoot td {
            position: sticky;
            bottom: 0;
            z-index: 2;
            background-color: #507596 !important;
            color: white !important;
        }

        .alert {
            position: relative;
            z-index: 1000;
        }

        .table-container {
            height: 300px !important;
            overflow-y: scroll !important;
            scrollbar-width: none !important;
            background-color: white !important;
            box-shadow: 0 0 15px rgba(0, 0, 0, 0.3) !important;
        }

        /* Main action buttons (Save / Reset), matches work_order_entry.php pattern */
        .action-btn {
            font-size: 14px !important;
            padding: 8px 18px !important;
            border: none !important;
            border-radius: 5px !important;
            cursor: pointer !important;
            display: inline-flex !important;
            align-items: center !important;
            gap: 8px !important;
        }

        /* Header info table (Bill No / Date / WO / Challan / Bill For), matches work_order_entry.php pattern */
        .header-info-table td {
            padding: 4px 8px !important;
            vertical-align: middle !important;
            border: 1px solid #9da0a3 !important;
        }

        .header-info-table .label-cell {
            background-color: #f1f3f5 !important;
            font-weight: 700;
            font-size: 13px !important;
            white-space: nowrap;
        }

        .header-info-table input,
        .header-info-table select {
            width: 100% !important;
        }
    </style>
    <script src="./includes/common.js"></script>
</head>

<body class="layout-fixed sidebar-expand-lg sidebar-mini bg-body-tertiary">
    <div class="app-wrapper">
        <?php include "./includes/sidebar.php"; ?>
        <?php include "./includes/navbar.php"; ?>
        <main class="app-main pt-2">
            <div class="app-content">
                <div class="container-fluid">
                    <form action="" method="post">
                        <input type="hidden" name="bill_entry_id" value="<?php echo htmlspecialchars((string)($bill_entry_id ?? '')); ?>">
                        <div class="row">
                            <div class="col-12">
                                <?php if ($alert_message): ?>
                                    <div class="alert alert-<?php echo $alert_type; ?> alert-dismissible fade show" role="alert">
                                        <?php echo $alert_message; ?>
                                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                                    </div>
                                <?php endif; ?>
                                <div class="card-body">
                                    <table class="header-info-table mb-2">
                                        <tbody>
                                            <tr>
                                                <td class="label-cell" style="width:8%;">Bill No.</td>
                                                <td style="width:12%;"><input style="font-size: 14px !important;" type="text" class="form-control form-control-sm" id="bill_no" name="bill_no" value="<?php echo htmlspecialchars($bill_entry['bill_no'] ?? ''); ?>" readonly></td>
                                                <td class="label-cell" style="width:8%;">Client</td>
                                                <td style="width:15%;"><input style="font-size: 14px !important;" type="text" class="form-control form-control-sm" id="client_name" value="<?php echo htmlspecialchars($bill_entry['client_name'] ?? ''); ?>" readonly></td>
                                                <td class="label-cell" rowspan="3" style="width:10%; vertical-align: top;">Description On Bill</td>
                                                <td rowspan="3" style="vertical-align: top;">
                                                    <textarea class="form-control form-control-sm" id="description_on_bill" rows="3" readonly style="resize: none;"><?php echo htmlspecialchars($bill_entry['description_on_bill'] ?? ''); ?></textarea>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td class="label-cell">Bill Date</td>
                                                <td><input style="font-size: 14px !important;" type="date" class="form-control form-control-sm text-center" id="bill_date" name="bill_date" value="<?php echo $bill_entry['bill_date'] ?? ''; ?>" readonly></td>
                                                <td class="label-cell">Site</td>
                                                <td><input style="font-size: 14px !important;" type="text" class="form-control form-control-sm" id="site_name" value="<?php echo htmlspecialchars($bill_entry['site_name'] ?? ''); ?>" readonly></td>
                                            </tr>
                                            <tr>
                                                <td class="label-cell">Bill Through</td>
                                                <td><input style="font-size: 14px !important;" type="text" class="form-control form-control-sm" id="bill_through" value="<?php echo htmlspecialchars($bill_entry['bill_through'] ?? 'WORK ORDER'); ?>" readonly></td>
                                                <td class="label-cell">Work Order No.</td>
                                                <td><input style="font-size: 14px !important;" type="text" class="form-control form-control-sm text-center" id="work_order_no" name="work_order_no" value="<?php echo htmlspecialchars($bill_entry['work_order_no'] ?? ''); ?>" readonly></td>
                                            </tr>
                                            <tr>
                                                <td class="label-cell">Work Order Date</td>
                                                <td><input style="font-size: 14px !important;" type="text" class="form-control form-control-sm text-center" id="work_order_date" name="work_order_date" value="<?php echo !empty($bill_entry['work_order_date']) ? date('d/m/Y', strtotime($bill_entry['work_order_date'])) : ''; ?>" readonly></td>
                                                <td class="label-cell">Challan No. <span class="text-danger">*</span></td>
                                                <td>
                                                    <select class="form-select form-select-sm" id="challan_id" name="challan_id" required>
                                                        <option value="">Select Challan No</option>
                                                        <?php
                                                        if ($bill_entry) {
                                                            $stmt = $conn->prepare("SELECT challan_id, challan_no FROM challans WHERE work_order_id = ? AND challan_id NOT IN (SELECT challan_id FROM bill_summary_of_work_order_challan WHERE bill_entry_id = ?)");
                                                            $stmt->bind_param("ii", $bill_entry['work_order_id'], $bill_entry_id);
                                                            $stmt->execute();
                                                            $result = $stmt->get_result();
                                                            while ($row = $result->fetch_assoc()) {
                                                                echo "<option value='" . htmlspecialchars($row['challan_id']) . "'>" . htmlspecialchars($row['challan_no']) . "</option>";
                                                            }
                                                            $stmt->close();
                                                        }
                                                        ?>
                                                    </select>
                                                </td>
                                                <td class="label-cell">Bill For <span class="text-danger">*</span></td>
                                                <td>
                                                    <select class="form-select form-select-sm" id="billing_terms_id" name="billing_terms_id" required>
                                                        <option value="">Select Bill For</option>
                                                        <?php
                                                        if ($bill_entry) {
                                                            $stmt = $conn->prepare("SELECT billing_terms_id, billing_term FROM billing_terms_master WHERE billing_terms_id IN (SELECT billing_terms_id FROM work_order_billing_terms WHERE work_order_id = ?) AND billing_terms_id NOT IN (SELECT billing_terms_id FROM bill_summary_of_work_order_challan WHERE bill_entry_id = ?)");
                                                            $stmt->bind_param("ii", $bill_entry['work_order_id'], $bill_entry_id);
                                                            $stmt->execute();
                                                            $result = $stmt->get_result();
                                                            while ($row = $result->fetch_assoc()) {
                                                                echo "<option value='" . htmlspecialchars($row['billing_terms_id']) . "'>" . htmlspecialchars($row['billing_term']) . "</option>";
                                                            }
                                                            $stmt->close();
                                                        }
                                                        ?>
                                                    </select>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                                <div class="card-body table-container">
                                    <table>
                                        <thead>
                                            <tr>
                                                <th style="width:1% !important;">#</th>
                                                <th style="width:6% !important;">W. NO</th>
                                                <th style="width:6% !important;">WIDTH</th>
                                                <th style="width:1% !important;">X</th>
                                                <th style="width:6% !important;">HEIGHT</th>
                                                <th style="width:15% !important;">LOCATION</th>
                                                <th style="width:20% !important;">DESCRIPTION</th>
                                                <th style="width:6% !important;">ORDERED</th>
                                                <th style="width:6% !important;">PREVIOUS</th>
                                                <th style="width:6% !important;">THIS BILL</th>
                                                <th style="width:10% !important;">TOTAL</th>
                                                <th style="width:7% !important;">RATE (Rs.)</th>
                                                <th style="width:10% !important;">TOTAL (Rs.)</th>
                                            </tr>
                                        </thead>
                                        <tbody id="dynamicRows">
                                            <?php
                                            $row_number = 1;
                                            $total_ordered = 0;
                                            $total_previous = 0;
                                            $total_this_bill = 0;
                                            $total_qty = 0;
                                            $total_amount = 0;

                                            foreach ($work_order_details as $detail) {
                                                $previous_qty = $previous_quantities[$detail['work_order_detail_id']] ?? 0;
                                                $total_ordered += $detail['quantity'];
                                                $total_previous += $previous_qty;
                                            ?>
                                                <tr class="dynamic-row" data-work_order_detail_id="<?php echo htmlspecialchars($detail['work_order_detail_id']); ?>">
                                                    <td class="row-number text-center">
                                                        <?php echo $row_number; ?>
                                                        <input type="hidden" name="work_order_detail_id[]" value="<?php echo htmlspecialchars($detail['work_order_detail_id']); ?>">
                                                    </td>
                                                    <td><input type="text" style="font-size:11.5px !important;" name="window_no[]" value="<?php echo htmlspecialchars($detail['window_no']); ?>" maxlength="10" readonly></td>
                                                    <td><input type="text" style="font-size:11.5px !important;" class="width" name="width[]" value="<?php echo (int)$detail['width']; ?>" maxlength="10" readonly></td>
                                                    <td class="text-center">X</td>
                                                    <td><input type="text" style="font-size:11.5px !important;" class="height" name="height[]" value="<?php echo (int)$detail['height']; ?>" maxlength="10" readonly></td>
                                                    <td><input type="text" style="font-size:11.5px !important;" class="location" name="location[]" value="<?php echo htmlspecialchars($detail['location']); ?>" maxlength="20" readonly></td>
                                                    <td><textarea style="font-size:11.5px !important;" class="description" name="description[]" rows="1" readonly><?php echo htmlspecialchars($detail['description']); ?></textarea></td>
                                                    <td><input type="text" style="font-size:11.5px !important;" class="order_qty" name="order_qty[]" value="<?php echo htmlspecialchars($detail['quantity']); ?>" readonly></td>
                                                    <td><input type="text" style="font-size:11.5px !important;" class="previous_qty" name="previous_qty[]" value="<?php echo htmlspecialchars($previous_qty); ?>" readonly></td>
                                                    <td><input type="text" style="font-size:11.5px !important;" class="this_challan" name="this_challan[]" oninput="check_decimal(this); updateTotals();" maxlength="10" value="0"></td>
                                                    <td><input type="text" style="font-size:11.5px !important;" step="0.001" class="total_qty" name="total_qty[]" value="0" readonly></td>
                                                    <td><input type="text" style="font-size:11.5px !important;" step="0.001" class="rate" name="rate[]" value="<?php echo htmlspecialchars($detail['unit_rate']); ?>" readonly></td>
                                                    <td><input type="text" style="font-size:11.5px !important;" step="0.001" class="total_amount" name="total_amount[]" value="0" readonly></td>
                                                </tr>
                                            <?php
                                                $row_number++;
                                            }
                                            ?>
                                            <tr>
                                                <th colspan="7" style="background-color: #507596 !important; color: white !important; text-align:end !important;"><b>Total</b></th>
                                                <th style="background-color: #507596 !important; color: white !important;">
                                                    <input type="text" style="font-size:11.5px !important;" step="0.001" class="total_ordered" name="total_ordered" value="<?php echo htmlspecialchars($total_ordered); ?>" readonly>
                                                </th>
                                                <th style="background-color: #507596 !important; color: white !important;">
                                                    <input type="text" style="font-size:11.5px !important;" step="0.001" class="total_previous" name="total_previous" value="<?php echo htmlspecialchars($total_previous); ?>" readonly>
                                                </th>
                                                <th style="background-color: #507596 !important; color: white !important;">
                                                    <input type="text" style="font-size:11.5px !important;" step="0.001" class="total_this_bill" name="total_this_bill" value="0" readonly>
                                                </th>
                                                <th style="background-color: #507596 !important; color: white !important;">
                                                    <input type="text" style="font-size:11.5px !important;" step="0.001" class="total_qty_all" name="total_qty_all" value="0" readonly>
                                                </th>
                                                <th style="background-color: #507596 !important; color: white !important;"></th>
                                                <th style="background-color: #507596 !important; color: white !important;">
                                                    <input type="text" style="font-size:11.5px !important;" step="0.001" class="total_amount_all" name="total_amount_all" value="0" readonly>
                                                </th>
                                            </tr>
                                            <tr style="background-color: #f1f3f5 !important;">
                                                <td colspan="11" style="text-align: right !important;">
                                                    <input type="text" id="billing_term_in_summary_sheet" value="N/A" readonly>
                                                </td>
                                                <td class="d-flex"><input type="number" style="width: 80% !important;" id="wo_value_percentage" name="wo_value_percentage" value="0" readonly> <input type="text" style="width: 20% !important; text-align:center !important;" value="%" readonly></td>
                                                <td style="text-align: right !important;"><input type="text" value="0" name="bill_for_parcentage_value" id="bill_for_parcentage_value" readonly></td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                                <div class="row">
                                    <div class="col-md-12">
                                        <div class="card">
                                            <div class="card-body" style="background-color: #f1f3f5 !important;">
                                                <div class="row">
                                                    <div class="col-md-2 text-end">
                                                        <label for=""><b>NARRATION :</b></label>
                                                    </div>
                                                    <div class="col-md-10">
                                                        <textarea class="form-control form-control-sm" id="narration" name="narration" maxlength="120" rows="2"></textarea>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-12 pt-2">
                                        <div class="d-flex justify-content-end">
                                            <button type="submit" class="btn btn-success action-btn" name="save_bill_summary"><i class="fa-solid fa-floppy-disk"></i> Save Bill Summary</button>
                                            <button type="reset" class="btn btn-danger action-btn ms-2"><i class="fa-solid fa-rotate-left"></i> Reset</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
        </main>
        <?php include "./includes/footer.php"; ?>
        <?php include "./plugins/footer_links.php"; ?>
    </div>

    <script>
        $(document).ready(function() {
            $('#billing_terms_id').change(function() {
                var billing_terms_id = $(this).val();
                $.ajax({
                    url: 'get_billing_term.php',
                    type: 'GET',
                    data: {
                        billing_terms_id: billing_terms_id,
                        workorder_id: <?php echo $bill_entry['work_order_id'] ?? 0; ?>
                    },
                    success: function(response) {
                        if (response) {
                            $('#billing_term_in_summary_sheet').val(response.billing_term).css('text-align', 'right');
                            $('#wo_value_percentage').val(response.wo_value_percentage).css('text-align', 'right');
                        } else {
                            $('#billing_term_in_summary_sheet').val('');
                            $('#wo_value_percentage').val('');
                        }
                        updateTotals();
                    },
                    error: function(xhr, status, error) {
                        console.error('Error fetching billing term:', error);
                    }
                });
            });

            $('#challan_id').change(function() {
                var challan_id = $(this).val();
                if (challan_id) {
                    $.ajax({
                        url: 'get_challan_details.php',
                        type: 'GET',
                        data: {
                            challan_id: challan_id
                        },
                        success: function(response) {
                            // Reset all "THIS BILL" to 0
                            $('.dynamic-row').each(function() {
                                $(this).find('.this_challan').val(0);
                            });
                            // Set "THIS BILL" for matching work order details
                            response.forEach(function(detail) {
                                $('.dynamic-row').each(function() {
                                    var work_order_detail_id = $(this).data('work_order_detail_id');
                                    if (work_order_detail_id == detail.work_order_detail_id) {
                                        $(this).find('.this_challan').val(parseFloat(detail.this_challan).toFixed(3));
                                    }
                                });
                            });
                            updateTotals();
                        },
                        error: function(xhr, status, error) {
                            console.error('Error fetching challan details:', error);
                        }
                    });
                }
            });

            // Function to update totals
            window.updateTotals = function() {
                let total_this_bill = 0;
                let total_qty_all = 0;
                let total_amount_all = 0;

                $('.dynamic-row').each(function() {
                    let previous_qty = parseFloat($(this).find('.previous_qty').val()) || 0;
                    let this_challan = parseFloat($(this).find('.this_challan').val()) || 0;
                    let rate = parseFloat($(this).find('.rate').val()) || 0;
                    let total_qty = previous_qty + this_challan;
                    let total_amount = this_challan * rate;

                    $(this).find('.total_qty').val(total_qty.toFixed(3));
                    $(this).find('.total_amount').val(total_amount.toFixed(2));

                    total_this_bill += this_challan;
                    total_qty_all += total_qty;
                    total_amount_all += total_amount;
                });

                $('.total_this_bill').val(total_this_bill.toFixed(3));
                $('.total_qty_all').val(total_qty_all.toFixed(3));
                $('.total_amount_all').val(total_amount_all.toFixed(2));

                let wo_value_percentage = parseFloat($('#wo_value_percentage').val()) || 0;
                let bill_for_parcentage_value = (total_amount_all * wo_value_percentage / 100).toFixed(2);
                $('#bill_for_parcentage_value').val(bill_for_parcentage_value);
            };

            // Trigger updateTotals on input change
            $(document).on('input', '.this_challan', updateTotals);
            $(document).on('change', '#billing_terms_id', updateTotals);
        });
    </script>
</body>

</html>