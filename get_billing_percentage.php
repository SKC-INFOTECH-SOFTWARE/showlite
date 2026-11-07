<?php
include "./config/db.php";
include "./config/session.php";
include "./config/challan_functions.php";

header('Content-Type: application/json');

$work_order_id = isset($_POST['work_order_id']) ? (int)$_POST['work_order_id'] : 0;
$challan_for_id = isset($_POST['challan_for_id']) ? (int)$_POST['challan_for_id'] : 0;

$percentage = get_billing_percentage_for_challan($conn, $work_order_id, $challan_for_id);
$breakdown = get_billing_percentage_breakdown_for_challan($conn, $work_order_id, $challan_for_id);

echo json_encode(['percentage' => $percentage, 'breakdown' => $breakdown]);