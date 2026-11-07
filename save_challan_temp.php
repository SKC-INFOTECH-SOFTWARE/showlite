<?php
include "./config/db.php";
include "./config/session.php";
header('Content-Type: application/json');

try {
    if (!isset($_POST['challan_data'])) {
        throw new Exception("No challan data provided");
    }
    $challan_data = json_decode($_POST['challan_data'], true);
    if (!$challan_data) {
        throw new Exception("Invalid challan data format");
    }
    $_SESSION['temp_challan_data'] = $challan_data;
    echo json_encode(['success' => true, 'message' => 'Challan data saved temporarily.']);
} catch (Exception $e) {
    app_log_exception($e);
    echo json_encode(['success' => false, 'message' => 'Error saving challan data: ' . $e->getMessage()]);
}
?>