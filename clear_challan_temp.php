<?php
include "./config/db.php";
include "./config/session.php";
header('Content-Type: application/json');

unset($_SESSION['temp_challan_data']);

echo json_encode(['success' => true]);
