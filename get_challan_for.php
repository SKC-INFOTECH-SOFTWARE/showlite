<?php
include "./config/db.php";
include "./config/session.php";

header('Content-Type: application/json');

$challan_related_to = isset($_POST['challan_related_to']) ? trim($_POST['challan_related_to']) : '';

if ($challan_related_to === '') {
    $stmt = $conn->prepare("SELECT challan_for_id, challan_for FROM challan_for_master WHERE is_active = 1 ORDER BY challan_related_to, challan_for");
} else {
    $stmt = $conn->prepare("SELECT challan_for_id, challan_for FROM challan_for_master WHERE challan_related_to = ? AND is_active = 1 ORDER BY challan_for");
    $stmt->bind_param("s", $challan_related_to);
}

$stmt->execute();
$result = $stmt->get_result();
$data = [];
while ($row = $result->fetch_assoc()) {
    $data[] = [
        'challan_for_id' => $row['challan_for_id'],
        'challan_for'    => $row['challan_for'],
    ];
}
$stmt->close();

echo json_encode($data);
