<?php
include "./config/db.php";
include "./config/session.php";

///SELECT `site_id`, `client_id`, `site_name`, `site_address_line1`, `site_address_line2` FROM `quotation_site_master` WHERE 1
if (isset($_POST['client_id'])) {
    if(!empty($_POST['client_id'])) {
        $client_id = trim($_POST['client_id']);
        $stmt = $conn->prepare("SELECT site_id, site_name FROM quotation_site_master WHERE client_id = ?");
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
    else {
        $stmt = $conn->prepare("SELECT site_id, site_name FROM quotation_site_master WHERE 1");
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


}

?>