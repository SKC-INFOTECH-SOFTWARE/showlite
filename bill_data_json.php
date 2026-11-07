<?php
include "./config/db.php";
include "./config/session.php";
header('Content-Type: application/json');

if ($_GET['bill_entry_id']) {
    // SELECT `company_details_id`, `company_name`, `state`, `state_code`, `regd_office`, `place_of_despatch`, `gstin`, `cin`, `pan_no`, `email`, `phone_no` FROM `company_details_master` WHERE 1

    // $sql0 = "SELECT * FROM company_details_master WHERE 1";
    // $stmt0 = $conn->prepare($sql0);
    // $stmt0->execute();
    // $result0 = $stmt0->get_result();
    // $company_details = $result0->fetch_assoc();
    // $stmt0->close();
    // echo json_encode($company_details);

    $sql_tax = "SELECT `bill_header_tax_id`, `tax_head`, `cgst`, `cgst_desc`, `sgst`, `sgst_desc`, `igst`, `igst_desc`, `utgst`, `utgst_desc`, `is_active` 
            FROM `bill_header_tax_master` 
            WHERE is_active = 1 
            LIMIT 1";

    $stmt_tax = $conn->prepare($sql_tax);
    $stmt_tax->execute();
    $result_tax = $stmt_tax->get_result();
    $tax_details = $result_tax->fetch_assoc();

    $stmt_tax->close();

    $bill_entry_id = $_GET['bill_entry_id'];


    // SELECT `bill_entry_id`, `bill_no`, `bill_date`, `client_id`, `site_id`, `bill_through`, `work_order_id`, `direct_order_no`, `bill_header_id`, `note_line_1`, `note_line_2`, `note_line_3`, `grand_total_value`, `subtotal_value`, `subtract_value`, `taxable_value_for_gst`, `cgst_value`, `sgst_value`, `igst_value`, `utgst_value`, `direct_challan_total_sets` FROM `bill_entries` WHERE 1

    // SELECT `client_id`, `name`, `address`, `state`, `state_code`, `gstin`, `pan_no`, `contact_no`, `email_id`, `created_at`, `updated_at` FROM `client_master` WHERE 1

    // SELECT `site_id`, `site_name`, `site_address`, `state`, `state_code`, `client_id`, `created_at`, `updated_at` FROM `site_master` WHERE 1

    // SELECT `bill_entry_details_id`, `bill_entry_id`, `width`, `height`, `description`, `unit_rate`, `quantity`, `value` FROM `bill_entry_details` WHERE 1'

    // SELECT `work_order_id`, `work_order_no`, `revised_work_order_no1`, `revised_work_order_no2`, `work_order_date`, `revised_work_order_date`, `client_id`, `site_id`, `total_area_sft`, `total_qty`, `grand_total_amount`, `total_frame`, `total_shutter`, `total_frame_shutter`, `grand_total_frame_shutter_qty`, `w_o_copy_file`, `bill_header_id`, `work_order_notes`, `created_at`, `updated_at` FROM `work_orders` WHERE 1

    // SELECT `bill_header_id`, `bill_header`, `description`, `created_at`, `updated_at` FROM `bill_header_master` WHERE 1



    $sql1 = "SELECT 
                cm.name AS client_name,
                cm.address AS client_address,
                cm.pan_no AS client_pan_no,
                cm.gstin AS client_gstin,
                sm.site_name AS site_name,
                sm.site_address AS site_address,
                sm.state AS site_state,
                wo.work_order_no AS work_order_no,
                wo.work_order_date AS work_order_date,
                bhm.bill_header AS bill_header,
                bhm.description AS bill_header_description
            FROM bill_entries be 
            LEFT JOIN client_master cm ON be.client_id = cm.client_id
            LEFT JOIN site_master sm ON be.site_id = sm.site_id
            LEFT JOIN work_orders wo ON be.work_order_id = wo.work_order_id
            LEFT JOIN bill_header_master bhm ON wo.bill_header_id = bhm.bill_header_id
            WHERE be.bill_entry_id = ?
            ";
    $stmt1 = $conn->prepare($sql1);
    $stmt1->bind_param("i", $bill_entry_id);
    $stmt1->execute();
    $result1 = $stmt1->get_result();
    $bill_entry = $result1->fetch_assoc();
    $stmt1->close();
    echo json_encode($bill_entry);


    // SELECT `billing_terms_id`, `billing_term`, `short_form`, `description`, `is_active`, `created_at`, `updated_at` FROM `billing_terms_master` WHERE 1

    // SELECT `bill_summary_id`, `bill_entry_id`, `challan_id`, `billing_terms_id`, `narration`, `total_ordered`, `total_previous`, `total_this_bill`, `total_qty_all`, `total_amount_all`, `wo_value_percentage`, `bill_for_parcentage_value` FROM `bill_summary_of_work_order_challan` WHERE 1

    // SELECT `bill_entry_details_id`, `bill_entry_id`, `width`, `height`, `description`, `unit_rate`, `quantity`, `value` FROM `bill_entry_details` WHERE 1

    $sql2 = "SELECT
                (bswoc.total_previous + bswoc.total_this_bill) AS summary_total_qty_all,
                bswoc.bill_for_percentage_value AS summary_total_parcentage_value,
                btm.description AS billing_term_description
            FROM
                bill_summary bswoc
            INNER JOIN billing_terms_master btm ON
                btm.billing_terms_id = bswoc.billing_terms_id
            WHERE
                bswoc.bill_entry_id =?";
    $stmt2 = $conn->prepare($sql2);
    $stmt2->bind_param("i", $bill_entry_id);
    $stmt2->execute();
    $result2 = $stmt2->get_result();
    $bill_summary = $result2->fetch_all(MYSQLI_ASSOC);
    $stmt2->close();
    echo json_encode($bill_summary);
}
