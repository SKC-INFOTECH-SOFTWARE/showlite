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
// everything still billable on the selected challan(s). This is the same call that builds the lines the
// popup shows (see get_challan_window_qty_for_draft.php), so what was shown is what gets staged.
$built = bill_preview_new_sheet($conn, $work_order_id, $bill_entry_id, $billing_terms_id, $challan_ids, $narration, $temp_id);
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
