<?php
include "./config/db.php";
include "./config/session.php";
include "./config/challan_functions.php";
include "./config/bill_draft.php";

header('Content-Type: application/json');

// Pre-submit check for the bill pages: runs the same rules as the real submit, against the
// session draft, so the user gets a clear popup BEFORE the form is posted. Nothing is written.
$work_order_id = (int)($_POST['work_order_id'] ?? 0);
$bill_entry_id = (int)($_POST['bill_entry_id'] ?? 0) ?: null;

$draft = bill_draft_get();
$summaries = [];
if ($draft && (int)$draft['work_order_id'] === $work_order_id && bill_draft_target($draft) === (int)$bill_entry_id) {
    $summaries = $draft['summaries'] ?? [];
}

try {
    if ($work_order_id && !empty($summaries)) {
        bill_validate_staged_percentages($conn, $work_order_id, $summaries);
    }
    if ($work_order_id) {
        bill_validate_combined_challans($conn, $work_order_id, $summaries, $bill_entry_id);
    }
    echo json_encode(['success' => true]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
