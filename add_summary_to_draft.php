<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";
include "./config/challan_functions.php";
include "./config/bill_draft.php";

header('Content-Type: application/json');

$response = ['success' => false, 'message' => '', 'summary' => null, 'draft' => null];

$work_order_id = (int)($_POST['work_order_id'] ?? 0);
$billing_terms_id = (int)($_POST['billing_terms_id'] ?? 0);
$narration = trim($_POST['narration'] ?? '');
$bill_entry_id = (int)($_POST['bill_entry_id'] ?? 0);
$temp_id = trim($_POST['temp_id'] ?? '') ?: uniqid('sum_', true);

// One summary = one Bill For with one or more challans merged together.
$challan_ids = $_POST['challan_id'] ?? [];
if (!is_array($challan_ids)) {
    $challan_ids = [$challan_ids];
}
$challan_ids = array_values(array_unique(array_filter(array_map('intval', $challan_ids))));


if (!$work_order_id || !$billing_terms_id || empty($challan_ids)) {
    $response['message'] = 'Challan(s) and Bill For are required.';
    echo json_encode($response);
    exit;
}

// Adding a sheet to an already-saved bill is an edit of that bill: latest bill only.
if ($bill_entry_id) {
    $later_bill_no = bill_latest_blocker($conn, $bill_entry_id);
    if ($later_bill_no !== null) {
        $response['message'] = 'This bill cannot be edited: bill ' . $later_bill_no . ' is later for the same client, site and work order. Only the latest bill can be edited.';
        echo json_encode($response);
        exit;
    }
}

// The draft is tied to the bill it is staged for (0 = new bill), see bill_draft_get_or_start().
$draft = bill_draft_get_or_start($work_order_id, $bill_entry_id);

// A challan can be staged only once under the same Bill For in a bill (not counting the summary
// currently being re-edited under the same temp_id).
foreach ($draft['summaries'] as $existing_temp_id => $existing) {
    if ($existing_temp_id === $temp_id) continue;
    if ((int)$existing['billing_terms_id'] !== $billing_terms_id) continue;
    $clash = array_intersect($challan_ids, array_map('intval', $existing['challan_ids'] ?? []));
    if (!empty($clash)) {
        $response['message'] = 'A selected challan is already added to this bill under the same Bill For.';
        echo json_encode($response);
        exit;
    }
}

// THIS BILL is not typed by the user and the posted quantities are ignored: each window is billed for
// everything still billable on the selected challan(s) (the same figures the popup shows, see
// get_challan_window_qty_for_draft.php).
$basis = bill_challan_billing_basis($conn, $work_order_id, $billing_terms_id, $challan_ids[0]);
if (is_string($basis)) {
    $response['message'] = $basis;
    echo json_encode($response);
    exit;
}
$requested_by_wod = [];
foreach (bill_challan_remaining_by_wod($conn, $basis['scope_cf'], $challan_ids, $temp_id) as $by_wod) {
    foreach ($by_wod as $wod_id => $qty) {
        $requested_by_wod[(int)$wod_id] = ($requested_by_wod[(int)$wod_id] ?? 0.0) + max(0.0, (float)$qty);
    }
}

$built = bill_build_merged_summary($conn, $work_order_id, $billing_terms_id, $challan_ids, $requested_by_wod, $narration, $temp_id, null, bill_previous_context($conn, $bill_entry_id ?: null));
if (!$built['ok']) {
    $response['message'] = $built['message'];
    echo json_encode($response);
    exit;
}
$summary = $built['summary'];

// A Bill For can be used only once per bill (unique key in bill_summary): refuse it if this bill
// already has a summary for it, staged in the draft or already saved on the bill.
if (in_array($billing_terms_id, bill_draft_used_term_ids($conn, $bill_entry_id ?: null, $temp_id), true)) {
    $response['message'] = 'This Bill For is already used on this bill. Use another bill to bill it again, or remove the existing summary first.';
    echo json_encode($response);
    exit;
}

bill_draft_put_summary($temp_id, $summary);

$response['success'] = true;
$response['summary'] = $summary;
$response['draft'] = bill_draft_get();
echo json_encode($response);
