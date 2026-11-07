<?php
include "./config/db.php";
include "./config/session.php";

if (isset($_POST['site_id'])) {
    $site_id = (int)$_POST['site_id'];
    $stmt = $conn->prepare("SELECT  CONCAT('Address 1: ', site_address_line1, ' , Address 2:  ', site_address_line2) AS site_address FROM quotation_site_master WHERE site_id = ?");
    if ($stmt === false) {
        echo json_encode(['error' => $conn->error]);
        exit;
    }
    $stmt->bind_param("i", $site_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $site = $result->fetch_assoc();
    $stmt->close();
    echo json_encode($site ?: []);
}
?>