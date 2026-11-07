<?php
include "./config/db.php";
include "./config/session.php";

if (isset($_POST['bill_header_id'])) {
    $bill_header_id = $_POST['bill_header_id'];
    $stmt = $conn->prepare("SELECT description FROM bill_header_master WHERE bill_header_id = ?");
    $stmt->bind_param("i", $bill_header_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    echo json_encode(['description' => $row['description'] ?? '']);
    $stmt->close();
}
$conn->close();
?>