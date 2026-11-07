<?php
include "./config/db.php";
include "./config/session.php";

if (isset($_POST['client_id'])) {
    $client_id = (int)$_POST['client_id'];
    $stmt = $conn->prepare("SELECT client_name, contact_person_name, contact_no, address, client_state_name, client_state_code, client_gstin FROM quotation_client_master WHERE client_id = ?");
    $stmt->bind_param("i", $client_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $client = $result->fetch_assoc();
    $stmt->close();
    echo json_encode($client ?: []);
}
?>