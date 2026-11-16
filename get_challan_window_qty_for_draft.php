<?php
include "./config/db.php";
include "./config/session.php";
include "./config/challan_functions.php";
include "./config/bill_draft.php";

header('Content-Type: application/json');

// For the Add Order Summary modal: for the selected challans under one Bill For, returns the
// quantity that can still be billed per window (delivered on each challan minus what's already
// billed on it on the same track), summed across the selected challans, plus the % of W.O. value
// those challans are billed at, plus the sheet itself ('summary': the lines the challans used with Ordered,
// Previous, This Bill, Rate and the sheet totals), built by the same code that stages it. Only read-only
// lookups; nothing is staged here.
// bill_entry_id: the saved bill the sheet would be added to (0 = a new bill, see bill_previous_context()).
$work_order_id = (int)($_GET['work_order_id'] ?? 0);
$bill_entry_id = (int)($_GET['bill_entry_id'] ?? 0);
$billing_terms_id = (int)($_GET['billing_terms_id'] ?? 0);
$exclude_temp_id = trim($_GET['exclude_temp_id'] ?? '') ?: null;
$exclude_bill_summary_id = (int)($_GET['exclude_bill_summary_id'] ?? 0) ?: null;
$challan_ids = $_GET['challan_id'] ?? [];
if (!is_array($challan_ids)) {
    $challan_ids = [$challan_ids];
}
$challan_ids = array_values(array_unique(array_filter(array_map('intval', $challan_ids))));

if (!$work_order_id || !$billing_terms_id || empty($challan_ids)) {
    echo json_encode(['success' => true, 'quantities' => new stdClass(), 'pct' => null]);
    exit;
}

$ref = null;
foreach ($challan_ids as $cid) {
    $b = bill_challan_billing_basis($conn, $work_order_id, $billing_terms_id, $cid);
    if (is_string($b)) {
        echo json_encode(['success' => false, 'message' => $b]);
        exit;
    }
    if ($ref === null) {
        $ref = $b;
    } elseif (abs($b['pct'] - $ref['pct']) > 0.0001 || $b['scope_cf'] !== $ref['scope_cf']) {
        echo json_encode(['success' => false, 'message' => "Challan {$b['challan_no']} is billed at a different % than the other selected challan(s). Add them as separate summaries."]);
        exit;
    }
}

$remaining = bill_challan_remaining_by_wod($conn, $ref['scope_cf'], $challan_ids, $exclude_temp_id, $exclude_bill_summary_id);

$quantities = [];
foreach ($remaining as $cid => $by_wod) {
    foreach ($by_wod as $wid => $qty) {
        $quantities[$wid] = ($quantities[$wid] ?? 0.0) + max(0.0, $qty);
    }
}

// The sheet these challans would make (a saved sheet being edited is previewed by get_bill_sheet_preview.php instead).
$preview = $exclude_bill_summary_id ? null : bill_preview_new_sheet($conn, $work_order_id, $bill_entry_id, $billing_terms_id, $challan_ids, '', $exclude_temp_id);

echo json_encode([
    'success' => true,
    'quantities' => $quantities ?: new stdClass(),
    'pct' => $ref['pct'],
    'billing_term_description' => $ref['billing_term_description'],
    'summary' => ($preview && $preview['ok']) ? $preview['summary'] : null,
    'summary_message' => ($preview && !$preview['ok']) ? $preview['message'] : '',
]);
