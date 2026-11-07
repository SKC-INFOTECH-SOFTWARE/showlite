<?php
include "./config/db.php";
include "./config/session.php";

// SELECT `company_details_id`, `company_name`, `regd_office`, `place_of_despatch`, `gstin`, `cin`, `email`, `phone_no` FROM `company_details_master` WHERE 1
$query = "SELECT * FROM company_details_master";
$stmt = $conn->prepare($query);
$stmt->execute();
$result = $stmt->get_result();
$company_details = $result->fetch_assoc();
echo json_encode($company_details);


// SELECT `challan_notes_id`, `line_no`, `note`, `bold`, `italic`, `underline` FROM `challan_notes_master` WHERE 1
$query_note = "SELECT * FROM challan_notes_master WHERE 1";
$stmt_note = $conn->prepare($query_note);
$stmt_note->execute();
$result_note = $stmt_note->get_result();
$packing_notes = [];
while ($row = $result_note->fetch_assoc()) {
    $packing_notes[] = $row;
}
echo json_encode($packing_notes);

if (isset($_GET['challan_id'])) {
    $challan_id = $_GET['challan_id'];

    $stmt1 = $conn->prepare(
        "SELECT 
                    cfm.challan_related_to, cfm.challan_for, cfm.default_unit
                FROM challans c
                JOIN challan_for_master cfm ON c.challan_for_id = cfm.challan_for_id
                WHERE c.challan_id = ? "
    );
    $stmt1->bind_param("i", $challan_id);
    $stmt1->execute();
    $result1 = $stmt1->get_result();
    $challan_details1 = $result1->fetch_assoc();
    $challan_type = $challan_details1['challan_related_to'];
    $challan_for = $challan_details1['challan_for'];
    $default_unit = $challan_details1['default_unit'];
    echo json_encode([
        'challan_type' => $challan_type ?? '',
        'challan_for' => $challan_for ?? '',
        'default_unit' => $default_unit ?? '',
    ]);
    // SELECT `challan_id`, `challan_no`, `challan_date`, `client_id`, `site_id`, `work_order_id`, `challan_for_id`, `vehicle_id`, `total_this_challan`, `grand_total_area_sqft`, `total_frame`, `total_shutter`, `grand_total_frame_shutter`, `grand_total_frame_shutter_qty`, `grand_total_glass_qty`, `created_at`, `updated_at` FROM `challans` WHERE 1

    // SELECT `client_id`, `name`, `address`, `state`, `state_code`, `gstin`, `pan_no`, `contact_no`, `email_id`, `created_at`, `updated_at` FROM `client_master` WHERE 1

    // SELECT `site_id`, `site_name`, `site_address`, `state`, `state_code`, `client_id`, `created_at`, `updated_at` FROM `site_master` WHERE 1

    // SELECT `work_order_id`, `work_order_no`, `revised_work_order_no1`, `revised_work_order_no2`, `work_order_date`, `revised_work_order_date`, `client_id`, `site_id`, `total_area_sft`, `total_qty`, `grand_total_amount`, `total_frame`, `total_shutter`, `total_frame_shutter`, `grand_total_frame_shutter_qty`, `w_o_copy_file`, `bill_header_id`, `work_order_notes`, `created_at`, `updated_at` FROM `work_orders` WHERE 1

    // SELECT `vehicle_id`, `model_name`, `registration_no`, `vehicle_type_id`, `is_active`, `created_at`, `updated_at` FROM `vehicle_master` WHERE 1

    $query_1 = "SELECT 
                    c.challan_no,
                    c.challan_date,
                    cm.name as client_name,
                    cm.address as client_address,
                    cm.state as client_state,
                    cm.state_code as client_state_code,
                    cm.gstin as client_gstin,
                    cm.pan_no as client_pan_no,
                    sm.site_name,
                    sm.site_address,
                    wo.work_order_no,
                    wo.work_order_date,
                    vm.model_name as vehicle_model,
                    vm.registration_no

                FROM challans as c 
                LEFT JOIN client_master as cm ON c.client_id = cm.client_id
                LEFT JOIN site_master as sm ON c.site_id = sm.site_id
                LEFT JOIN work_orders as wo ON c.work_order_id = wo.work_order_id
                LEFT JOIN vehicle_master as vm ON c.vehicle_id = vm.vehicle_id
                WHERE c.challan_id = ?";
    $stmt_1 = $conn->prepare($query_1);
    $stmt_1->bind_param("i", $challan_id);
    $stmt_1->execute();
    $result_1 = $stmt_1->get_result();
    $row_1 = $result_1->fetch_assoc();
    echo json_encode($row_1);

    // SELECT `challan_detail_id`, `challan_id`, `work_order_detail_id`, `glass_type_id`, `window_no`, `this_challan`, `pcs_for_window`, `remarks`, `total_area_sqft`, `total_glass_qty`, `frame`, `shutter`, `frame_shutter`, `total_frame_shutter_qty`, `location`, `description` FROM `challan_details` WHERE 1

    // SELECT `work_order_detail_id`, `work_order_id`, `window_no`, `width`, `height`, `location`, `description`, `short_description`, `area_sft`, `quantity`, `unit_rate`, `total_amount`, `frame`, `shutter`, `frame_shutter`, `total_frame_shutter_qty` FROM `work_order_details` WHERE 1

    // SELECT `glass_type_id`, `glass_type`, `created_at`, `updated_at` FROM `glass_type_master` WHERE 1

    $query_details = "SELECT 
                            cd.challan_detail_id,
                            cd.window_no,
                            cd.this_challan,
                            cd.pcs_for_window,
                            cd.remarks,
                            cd.total_area_sqft,
                            cd.total_glass_qty,
                            cd.frame,
                            cd.shutter,
                            cd.frame_shutter,
                            cd.total_frame_shutter_qty,
                            cd.location,
                            cd.description,
                            wod.work_order_detail_id,
                            wod.width,
                            wod.height,
                            wod.location as work_order_location,
                            wod.description as work_order_description,
                            wod.short_description,
                            wod.area_sft,
                            wod.quantity,
                            wod.unit_rate,
                            wod.total_amount,
                            gt.glass_type

                        FROM challan_details as cd
                        LEFT JOIN work_order_details as wod ON cd.work_order_detail_id = wod.work_order_detail_id
                        LEFT JOIN glass_type_master as gt ON cd.glass_type_id = gt.glass_type_id
                        WHERE cd.challan_id = ?";
    $stmt_details = $conn->prepare($query_details);
    $stmt_details->bind_param("i", $challan_id);
    $stmt_details->execute();
    $result_details = $stmt_details->get_result();
    $challan_details = [];
    while ($row_details = $result_details->fetch_assoc()) {
        $challan_details[] = $row_details;
    }
    echo json_encode($challan_details);


    // SELECT `packing_note_id`, `challan_id`, `note`, `hsn` FROM `challan_packing_note` WHERE 1
    $query_note1 = "SELECT * FROM challan_packing_note WHERE challan_id=?";
    $stmt_note1 = $conn->prepare($query_note1);
    $stmt_note1->bind_param("i", $challan_id);
    $stmt_note1->execute();
    $result_note1 = $stmt_note1->get_result();
    $challan_packing_notes = [];
    while ($row1 = $result_note1->fetch_assoc()) {
        $challan_packing_notes[] = $row1;
    }
    echo json_encode($challan_packing_notes);
}
