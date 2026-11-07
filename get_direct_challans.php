<?php
include "./config/db.php";
include "./config/session.php";

header('Content-Type: application/json');

$client_id = isset($_POST['client_id']) ? (int)$_POST['client_id'] : 0;
$site_id = isset($_POST['site_id']) ? (int)$_POST['site_id'] : 0;

if ($client_id <= 0 || $site_id <= 0) {
    echo json_encode([]);
    exit;
}

try {
    $query = "
        SELECT 
            c.challan_id, 
            c.challan_no, 
            c.challan_date, 
            COALESCE(c.total_this_challan, 0) AS this_challan
        FROM challans c
        JOIN challan_for_master cfm ON c.challan_for_id = cfm.challan_for_id
        WHERE c.client_id = ?
        AND c.site_id = ?
        AND cfm.challan_related_to = 'OTHERS'
        AND cfm.challan_for != 'SCRAP'
        AND c.challan_id NOT IN (
            SELECT bedc.challan_id
            FROM bill_entry_direct_challan bedc
            JOIN bill_entries be ON be.bill_entry_id = bedc.bill_entry_id
            WHERE bedc.challan_id IS NOT NULL
        )
        ORDER BY c.challan_date DESC
    ";

    $stmt = $conn->prepare($query);
    $stmt->bind_param("ii", $client_id, $site_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $challans = [];
    while ($row = $result->fetch_assoc()) {
        $challans[] = [
            'challan_id' => $row['challan_id'],
            'challan_no' => htmlspecialchars($row['challan_no']),
            'challan_date' => $row['challan_date'],
            'this_challan' => number_format($row['this_challan'], 2)
        ];
    }
    
    $stmt->close();
    echo json_encode($challans);
} catch (Exception $e) {
    app_log_exception($e);
    error_log("Error in get_direct_challans.php: " . $e->getMessage());
    echo json_encode(['error' => 'An error occurred while fetching challans']);
}
?>