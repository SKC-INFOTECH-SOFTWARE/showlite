<?php
include "./config/db.php";
include "./config/session.php";
include "./config/bill_draft.php";

header('Content-Type: application/json');

$work_order_id = (int)($_GET['work_order_id'] ?? 0);
$billing_terms_id = (int)($_GET['billing_terms_id'] ?? 0);
$exclude_temp_id = trim($_GET['exclude_temp_id'] ?? '') ?: null;
// Editing a saved sheet: its own challans stay selectable.
$exclude_bill_summary_id = (int)($_GET['exclude_bill_summary_id'] ?? 0) ?: null;
if (!$work_order_id || !$billing_terms_id) {
    echo json_encode([]);
    exit;
}

// Eligible challan_ids for this billing term: raised under a track-equivalent challan_for_id
// (FRAME/SHUTTER/combined FRAME & SHUTTER, or GLASS/GL-BP — see
// get_track_equivalent_challan_for_ids()), not already staged under this SAME term elsewhere in
// the draft (a different term is fine — e.g. a combined challan billed once against FRAME and
// separately against SHUTTER), and not fully billed on every line item. Shared with
// get_available_billing_terms_for_draft.php so both dropdowns agree on what "eligible" means.
$challan_ids = bill_draft_available_challan_ids_for_term($conn, $work_order_id, $billing_terms_id, $exclude_temp_id, $exclude_bill_summary_id);

if (empty($challan_ids)) {
    echo json_encode([]);
    exit;
}

$placeholders = implode(',', array_fill(0, count($challan_ids), '?'));
$types = str_repeat('i', count($challan_ids));
$sql = "SELECT c.challan_id, c.challan_no, c.challan_date, cfm.challan_for
        FROM challans c
        LEFT JOIN challan_for_master cfm ON c.challan_for_id = cfm.challan_for_id
        WHERE c.challan_id IN ($placeholders)
        ORDER BY c.challan_date DESC, c.challan_id DESC";

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$challan_ids);
$stmt->execute();
$result = $stmt->get_result();
$challans = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

foreach ($challans as &$challan) {
    $challan['challan_date_formatted'] = $challan['challan_date'] ? date('d/m/Y', strtotime($challan['challan_date'])) : '';
}
unset($challan);

echo json_encode($challans);
