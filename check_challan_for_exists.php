<?php
include "./config/db.php";
include "./config/session.php";

header('Content-Type: application/json');

$challan_for_id = isset($_POST['challan_for_id']) ? (int)$_POST['challan_for_id'] : 0;
$field = $_POST['field'] ?? 'challan_for';
$allowed_fields = ['challan_for', 'short_form'];
if (!in_array($field, $allowed_fields)) {
    $field = 'challan_for';
}
$value = htmlspecialchars(trim($_POST['value'] ?? ''));

$exists = false;
if ($value !== '') {
    $sql = "SELECT challan_for_id FROM challan_for_master WHERE {$field} = ? AND challan_for_id != ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("si", $value, $challan_for_id);
    $stmt->execute();
    $exists = $stmt->get_result()->num_rows > 0;
}

echo json_encode(['status' => 'success', 'exists' => $exists]);
