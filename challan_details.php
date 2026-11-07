<?php
include "./config/db.php";
include "./config/session.php";

$alert_message = '';
$alert_type = '';

if (isset($_SESSION['alert_message'])) {
    $alert_message = htmlspecialchars($_SESSION['alert_message']);
    $alert_type = $_SESSION['alert_type'];
    unset($_SESSION['alert_message'], $_SESSION['alert_type']);
}

$challan_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($challan_id) {
    $stmt = $conn->prepare("
        SELECT cfm.challan_related_to, cfm.challan_for
        FROM challans c
        JOIN challan_for_master cfm ON c.challan_for_id = cfm.challan_for_id
        WHERE c.challan_id = ?
    ");
    $stmt->bind_param("i", $challan_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $challan_type = $row['challan_related_to'];
        $challan_for = $row['challan_for'];
        $stmt->close();
        switch ($challan_type) {
            case 'MATERIALS':
                header("Location: challan_details_materials.php?id=$challan_id");
                break;
            case 'GLASS':
                header("Location: challan_details_glass.php?id=$challan_id");
                break;
            case 'SITE WORK':
                header("Location: challan_details_site_work.php?id=$challan_id");
                break;
            case 'OTHERS':
                if ($challan_for === 'SCRAP') {
                    header("Location: challan_details_scrap.php?id=$challan_id");
                } else {
                    header("Location: challan_details_others.php?id=$challan_id");
                }
                break;
            default:
                $_SESSION['alert_message'] = "Invalid challan type.";
                $_SESSION['alert_type'] = "danger";
                header("Location: challan_report.php");
        }
        exit;
    } else {
        $_SESSION['alert_message'] = "Challan not found.";
        $_SESSION['alert_type'] = "danger";
        header("Location: challan_report.php");
        exit;
    }
} else {
    $_SESSION['alert_message'] = "No challan ID provided.";
    $_SESSION['alert_type'] = "danger";
    header("Location: challan_report.php");
    exit;
}
?>