<?php
include "./config/db.php";
include "./config/session.php";
include "./config/bill_draft.php";

header('Content-Type: application/json');

$work_order_id = (int)($_GET['work_order_id'] ?? 0);
$exclude_temp_id = trim($_GET['exclude_temp_id'] ?? '') ?: null;
$bill_entry_id = (int)($_GET['bill_entry_id'] ?? 0);
// Editing a saved sheet: its own Bill For and challans stay selectable.
$exclude_bill_summary_id = (int)($_GET['exclude_bill_summary_id'] ?? 0) ?: null;
if (!$work_order_id) {
    echo json_encode([]);
    exit;
}

// Every billing term assigned to this work order (materials, glass, and site-work alike).
$stmt = $conn->prepare("SELECT billing_terms_id, billing_term, challan_for_id FROM billing_terms_master
        WHERE billing_terms_id IN (SELECT billing_terms_id FROM work_order_billing_terms WHERE work_order_id = ?)");
$stmt->bind_param("i", $work_order_id);
$stmt->execute();
$all_terms = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// A Bill For can be used only ONCE per bill: hide every term this bill already has a summary for,
// whether it is staged in the session draft (except the summary being re-edited) or already saved
// on the bill (details page). To bill it again, use another bill.
$used_term_ids = bill_draft_used_term_ids($conn, $bill_entry_id ?: null, $exclude_temp_id, $exclude_bill_summary_id);

// A term is only offered if at least one challan is still eligible to be staged against it (see
// bill_draft_available_challan_ids_for_term() — the same eligibility the Challan No. dropdown
// uses), so a Bill For with no challan left to bill is not listed either.
$terms = [];
foreach ($all_terms as $term) {
    if (in_array((int)$term['billing_terms_id'], $used_term_ids, true)) {
        continue;
    }
    $challan_ids = bill_draft_available_challan_ids_for_term($conn, $work_order_id, (int)$term['billing_terms_id'], $exclude_temp_id, $exclude_bill_summary_id);
    if (!empty($challan_ids)) {
        $terms[] = $term;
    }
}

echo json_encode($terms);
