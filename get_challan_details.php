<?php
include "./config/db.php";
include "./config/session.php";

header('Content-Type: application/json'); // Set JSON header

$challan_id = $_GET['challan_id'] ?? '';
$details = [];

if ($challan_id) {
    $sql = "SELECT work_order_detail_id, this_challan 
            FROM challan_details 
            WHERE challan_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $challan_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $details[] = $row;
    }
    $stmt->close();
}

echo json_encode($details); // Always return an array
?>