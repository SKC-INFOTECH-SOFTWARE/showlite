<?php
include "./config/db.php";
include "./config/session.php";

// One saved order summary (one Bill For, merged challans) with its merged window rows.
$bill_summary_id = (int)($_GET['bill_summary_id'] ?? 0);

$response = ['summary' => [], 'details' => []];

if ($bill_summary_id) {
    $stmt = $conn->prepare("
        SELECT bs.*, bs.bill_for_percentage_value AS bill_for_parcentage_value,
               be.bill_no, bt.description AS billing_term_description,
               (SELECT GROUP_CONCAT(bsc.challan_no ORDER BY bsc.challan_no SEPARATOR ', ')
                  FROM bill_summary_challan bsc WHERE bsc.bill_summary_id = bs.bill_summary_id) AS challan_no
        FROM bill_summary bs
        LEFT JOIN bill_entries be ON bs.bill_entry_id = be.bill_entry_id
        LEFT JOIN billing_terms_master bt ON bs.billing_terms_id = bt.billing_terms_id
        WHERE bs.bill_summary_id = ?
    ");
    $stmt->bind_param("i", $bill_summary_id);
    $stmt->execute();
    $response['summary'] = $stmt->get_result()->fetch_assoc() ?? [];
    $stmt->close();
    // Legacy rows may hold HTML-encoded text (&amp;); return it as typed.
    if (isset($response['summary']['narration'])) {
        $response['summary']['narration'] = html_entity_decode($response['summary']['narration'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    // Challans linked to this sheet (the edit popup pre-selects them).
    if (!empty($response['summary'])) {
        $stmt = $conn->prepare("SELECT challan_id FROM bill_summary_challan WHERE bill_summary_id = ? ORDER BY bill_summary_challan_id");
        $stmt->bind_param("i", $bill_summary_id);
        $stmt->execute();
        $response['summary']['challan_ids'] = array_map('intval', array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'challan_id'));
        $stmt->close();
    }
    // The merged summary's total quantity column on the sheet is previous + this bill.
    if (!empty($response['summary'])) {
        $response['summary']['total_qty_all'] = (float)$response['summary']['total_previous'] + (float)$response['summary']['total_this_bill'];
    }

    $stmt = $conn->prepare("
        SELECT bsd.*, (bsd.previous_qty + bsd.this_bill_qty) AS total_qty
        FROM bill_summary_details bsd
        LEFT JOIN work_order_details wod ON bsd.work_order_detail_id = wod.work_order_detail_id
        WHERE bsd.bill_summary_id = ?
        ORDER BY wod.display_order, bsd.work_order_detail_id
    ");
    $stmt->bind_param("i", $bill_summary_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        foreach (['window_no', 'location', 'description'] as $k) {
            if (isset($row[$k])) $row[$k] = html_entity_decode($row[$k], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        $response['details'][] = $row;
    }
    $stmt->close();
}

header('Content-Type: application/json');
echo json_encode($response);
