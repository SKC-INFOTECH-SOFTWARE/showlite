<?php
include "./config/db.php";
include "./config/session.php";
include "./config/challan_functions.php";

header('Content-Type: application/json');

$work_order_id = isset($_POST['work_order_id']) ? (int)$_POST['work_order_id'] : 0;

$active_stages = $work_order_id ? get_active_challan_stages($conn, $work_order_id) : [];

echo json_encode(['active_stages' => $active_stages]);
