<?php
include "./config/db.php";
include "./config/session.php";
include "./config/bill_draft.php";

header('Content-Type: application/json');

$work_order_id = (int)($_GET['work_order_id'] ?? 0);
$exclude_temp_id = trim($_GET['exclude_temp_id'] ?? '') ?: null;

if (!$work_order_id) {
    echo json_encode([]);
    exit;
}

// Unbilled = not yet pulled into any bill for this work order (billed_bill_entry_id IS NULL) and
// not already staged in THIS session's own draft under a different temp_id (a row can only be
// staged once per draft, same as it can only ever be billed once across all bills).
$stmt = $conn->prepare("
    SELECT work_order_detail_id, description, unit_rate, row_type
    FROM work_order_details
    WHERE work_order_id = ? AND is_active = 1 AND row_type IN ('ADDITIONAL_CHARGE', 'DISCOUNT')
      AND billed_bill_entry_id IS NULL
    ORDER BY display_order, work_order_detail_id
");
$stmt->bind_param("i", $work_order_id);
$stmt->execute();
$result = $stmt->get_result();

$staged_wod_ids = bill_draft_staged_charge_wod_ids($exclude_temp_id);

$rows = [];
while ($row = $result->fetch_assoc()) {
    if (in_array((int)$row['work_order_detail_id'], $staged_wod_ids, true)) {
        continue;
    }
    $rows[] = [
        'work_order_detail_id' => (int)$row['work_order_detail_id'],
        'description' => $row['description'],
        'amount' => (float)$row['unit_rate'],
        'row_type' => $row['row_type'],
    ];
}
$stmt->close();

echo json_encode($rows);
