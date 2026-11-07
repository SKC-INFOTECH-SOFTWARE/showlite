<?php
include "./config/db.php";
include "./config/session.php";
include "./config/direct_bill_helpers.php";

header('Content-Type: application/json');

$client_id = isset($_POST['client_id']) ? (int)$_POST['client_id'] : 0;
$site_id = isset($_POST['site_id']) ? (int)$_POST['site_id'] : 0;
// When editing a saved bill: that bill's own challans still count as available (they are on the bill
// being edited, and one that was just removed from the screen can be picked again).
$exclude_bill_entry_id = isset($_POST['exclude_bill_entry_id']) ? (int)$_POST['exclude_bill_entry_id'] : 0;

if ($client_id <= 0 || $site_id <= 0) {
    echo json_encode([]);
    exit;
}

try {
    // Raw values: the pages escape them when they build the markup. Besides number, date and sets, each
    // challan carries what it is (Challan For) and what it is linked to (the party's reference and/or
    // the work order), so the picker can show which challan is which.
    $query = "
        SELECT
            c.challan_id,
            c.challan_no,
            c.challan_date,
            COALESCE(c.total_this_challan, 0) AS this_challan,
            cfm.challan_for,
            c.manual_wo_reference AS reference,
            wo.work_order_no
        FROM challans c
        JOIN challan_for_master cfm ON c.challan_for_id = cfm.challan_for_id
        LEFT JOIN work_orders wo ON wo.work_order_id = c.work_order_id
        WHERE c.client_id = ?
        AND c.site_id = ?
        AND cfm.challan_related_to = 'OTHERS'
        AND cfm.challan_for != 'SCRAP'
        AND c.challan_id NOT IN (
            SELECT bedc.challan_id
            FROM bill_entry_direct_challan bedc
            JOIN bill_entries be ON be.bill_entry_id = bedc.bill_entry_id
            WHERE bedc.challan_id IS NOT NULL AND bedc.bill_entry_id <> ?
        )
        ORDER BY c.challan_date DESC, c.challan_id DESC
    ";

    $stmt = $conn->prepare($query);
    $stmt->bind_param("iii", $client_id, $site_id, $exclude_bill_entry_id);
    $stmt->execute();
    $result = $stmt->get_result();

    $challans = [];
    while ($row = $result->fetch_assoc()) {
        $challans[] = [
            'challan_id' => $row['challan_id'],
            'challan_no' => $row['challan_no'],
            'challan_date' => $row['challan_date'],
            'challan_date_formatted' => $row['challan_date'] ? date('d/m/Y', strtotime($row['challan_date'])) : '',
            'this_challan' => number_format((float)$row['this_challan'], 2, '.', ''),
            'challan_for' => $row['challan_for'],
            'link_text' => direct_bill_challan_link_text($row),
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
