<?php
include "./config/db.php";
include "./config/session.php";
include "./config/bill_draft.php";

header('Content-Type: application/json');

$work_order_id = (int)($_GET['work_order_id'] ?? 0);
$exclude_temp_id = trim($_GET['exclude_temp_id'] ?? '') ?: null;
$bill_entry_id = (int)($_GET['bill_entry_id'] ?? 0);

if (!$work_order_id) {
    echo json_encode([]);
    exit;
}

$stmt = $conn->prepare("SELECT work_order_detail_id, window_no, width, height, location, description, quantity, unit_rate FROM work_order_details WHERE work_order_id = ? AND row_type = 'ITEM' ORDER BY display_order, work_order_detail_id");
$stmt->bind_param("i", $work_order_id);
$stmt->execute();
$result = $stmt->get_result();

$prev_ctx = bill_previous_context($conn, $bill_entry_id ?: null);
$rows = [];
while ($row = $result->fetch_assoc()) {
    $wod_id = (int)$row['work_order_detail_id'];
    $row['previous_qty'] = bill_draft_previous_qty($conn, $wod_id, $prev_ctx);
    $rows[] = $row;
}
$stmt->close();

echo json_encode($rows);
