<?php
include "./config/db.php";
include "./config/session.php";
include "./config/challan_functions.php";
include "./config/bill_draft.php";
include "./config/bill_chain_sheet.php";

header('Content-Type: application/json');

// Preview for the saved-sheet popup (edit mode): what a saved sheet would look like with another Bill For /
// challan list, built by the same code that saves it. Nothing is written.
$bill_entry_id = (int)($_GET['bill_entry_id'] ?? 0);
$bill_summary_id = (int)($_GET['bill_summary_id'] ?? 0);
$billing_terms_id = (int)($_GET['billing_terms_id'] ?? 0);
$challan_ids = $_GET['challan_id'] ?? [];
if (!is_array($challan_ids)) {
    $challan_ids = [$challan_ids];
}

$built = bill_preview_saved_sheet($conn, $bill_entry_id, $bill_summary_id, $billing_terms_id, $challan_ids, '');
if (!$built['ok']) {
    echo json_encode(['success' => false, 'message' => $built['message']]);
    exit;
}
$s = $built['summary'];
echo json_encode([
    'success' => true,
    'billing_term_description' => $s['billing_term_description'],
    'wo_value_percentage' => $s['wo_value_percentage'],
    'total_ordered' => $s['total_ordered'],
    'total_previous' => $s['total_previous'],
    'total_this_bill' => $s['total_this_bill'],
    'total_qty_all' => $s['total_qty_all'],
    'total_amount_all' => $s['total_amount_all'],
    'bill_for_parcentage_value' => $s['bill_for_parcentage_value'],
    'details' => array_map(function ($d) {
        unset($d['by_challan']);
        return $d;
    }, $s['details']),
]);
