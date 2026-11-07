<?php
include "./config/db.php";
include "./config/session.php";

if (isset($_POST['client_id'])) {
    $client_id = trim($_POST['client_id']);
    $stmt = $conn->prepare("SELECT site_id, site_name FROM site_master WHERE client_id = ?");
    $stmt->bind_param("i", $client_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $sites = [];
    while ($row = $result->fetch_assoc()) {
        $sites[] = [
            'site_id' => $row['site_id'],
            'site_name' => htmlspecialchars($row['site_name'])
        ];
    }
    $stmt->close();
    echo json_encode($sites);
}
?>