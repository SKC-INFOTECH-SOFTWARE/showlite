<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";
include "./config/bill_draft.php";

header('Content-Type: application/json');

$response = ['success' => false, 'message' => '', 'charge' => null, 'draft' => null];

$work_order_id = (int)($_POST['work_order_id'] ?? 0);
$work_order_detail_id = (int)($_POST['work_order_detail_id'] ?? 0);
$temp_id = trim($_POST['temp_id'] ?? '') ?: uniqid('chg_', true);

if (!$work_order_id || !$work_order_detail_id) {
    $response['message'] = 'Work order and charge/discount row are required.';
    echo json_encode($response);
    exit;
}

// The draft is tied to the bill it is staged for (0 = new bill), see bill_draft_get_or_start().
$bill_entry_id = (int)($_POST['bill_entry_id'] ?? 0);
if ($bill_entry_id) {
    $later_bill_no = bill_latest_blocker($conn, $bill_entry_id);
    if ($later_bill_no !== null) {
        $response['message'] = 'This bill cannot be edited: bill ' . $later_bill_no . ' is later for the same client, site and work order. Only the latest bill can be edited.';
        echo json_encode($response);
        exit;
    }
}
$draft = bill_draft_get_or_start($work_order_id, $bill_entry_id);

// Re-derive everything server-side from the DB; never trust a client-posted description/amount.
$stmt = $conn->prepare("
    SELECT work_order_detail_id, description, unit_rate, row_type, billed_bill_entry_id
    FROM work_order_details
    WHERE work_order_detail_id = ? AND work_order_id = ? AND is_active = 1
");
$stmt->bind_param("ii", $work_order_detail_id, $work_order_id);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$row || !in_array($row['row_type'], ['ADDITIONAL_CHARGE', 'DISCOUNT'], true)) {
    $response['message'] = 'Invalid Additional Charge / Discount row for this work order.';
    echo json_encode($response);
    exit;
}

if ($row['billed_bill_entry_id'] !== null) {
    $response['message'] = 'This charge/discount has already been billed on another bill for this work order.';
    echo json_encode($response);
    exit;
}

// Already staged elsewhere in this draft (not counting the row currently being re-staged under
// the same temp_id) -- a work_order_details charge/discount row can only be staged once.
foreach ($draft['charges'] as $existing_temp_id => $existing) {
    if ($existing_temp_id === $temp_id) continue;
    if ((int)$existing['work_order_detail_id'] === $work_order_detail_id) {
        $response['message'] = 'This charge/discount is already added to this bill.';
        echo json_encode($response);
        exit;
    }
}

$charge = [
    'work_order_detail_id' => $work_order_detail_id,
    'description' => html_entity_decode((string)$row['description'], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
    'amount' => (float)$row['unit_rate'],
    'row_type' => $row['row_type'],
];

bill_draft_put_charge($temp_id, $charge);

$response['success'] = true;
$response['charge'] = $charge;
$response['draft'] = bill_draft_get();
echo json_encode($response);
