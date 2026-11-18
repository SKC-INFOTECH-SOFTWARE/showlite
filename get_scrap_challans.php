<?php
include "./config/db.php";
include "./config/session.php";
include "./config/scrap_bill_helpers.php";

header('Content-Type: application/json');

// The scrap challans a bill to this customer can still take: scrap challans of that client (or with no
// client saved on them -- tagged so the user knows) that are not on any scrap bill. When editing a saved
// bill, its own challans still count as available.
$client_id = isset($_POST['client_id']) ? (int)$_POST['client_id'] : 0;
$exclude_scrap_bill_id = isset($_POST['exclude_scrap_bill_id']) ? (int)$_POST['exclude_scrap_bill_id'] : 0;

if ($client_id <= 0) {
    echo json_encode([]);
    exit;
}

try {
    $stmt = $conn->prepare("
        SELECT c.challan_id, c.challan_no, c.challan_date, c.client_id, c.total_this_challan,
               c.manual_wo_reference AS reference, sm.site_name,
               (SELECT SUM(cd.this_challan) FROM challan_details cd WHERE cd.challan_id = c.challan_id) AS rows_kg
        FROM challans c
        JOIN challan_for_master cfm ON cfm.challan_for_id = c.challan_for_id
        LEFT JOIN site_master sm ON sm.site_id = c.site_id
        WHERE cfm.challan_related_to = 'OTHERS' AND cfm.short_form = 'SC'
          AND (c.client_id = ? OR c.client_id IS NULL)
          AND NOT EXISTS (
              SELECT 1 FROM scrap_bill_challans sbc
              WHERE sbc.challan_id = c.challan_id AND sbc.scrap_bill_id <> ?
          )
        ORDER BY c.challan_date DESC, c.challan_id DESC
    ");
    $stmt->bind_param("ii", $client_id, $exclude_scrap_bill_id);
    $stmt->execute();
    $out = [];
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
        $kg = $r['rows_kg'] !== null ? (float)$r['rows_kg'] : (float)$r['total_this_challan'];
        $out[] = [
            'challan_id' => (int)$r['challan_id'],
            'challan_no' => $r['challan_no'],
            'challan_date' => $r['challan_date'],
            'challan_date_formatted' => $r['challan_date'] ? date('d/m/Y', strtotime($r['challan_date'])) : '',
            'kg' => number_format($kg, 3, '.', ''),
            // Legacy rows were saved HTML-encoded; the page escapes when it builds the markup.
            'site_name' => html_entity_decode($r['site_name'] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'reference' => html_entity_decode($r['reference'] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'no_client' => $r['client_id'] === null,
        ];
    }
    $stmt->close();
    echo json_encode($out);
} catch (Exception $e) {
    app_log_exception($e);
    error_log("Error in get_scrap_challans.php: " . $e->getMessage());
    echo json_encode(['error' => 'An error occurred while fetching challans']);
}
