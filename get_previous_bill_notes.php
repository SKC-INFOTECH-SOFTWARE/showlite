<?php
include "./config/db.php";
include "./config/session.php";

header('Content-Type: application/json');

// Note lines 1-3 of the most recently inserted work-order bill for the SAME client + site +
// work order (bills that have no note text at all are skipped), so the user can reuse them.
$client_id = (int)($_GET['client_id'] ?? 0);
$site_id = (int)($_GET['site_id'] ?? 0);
$work_order_id = (int)($_GET['work_order_id'] ?? 0);
$exclude_bill_entry_id = (int)($_GET['exclude_bill_entry_id'] ?? 0);

if (!$client_id || !$site_id || !$work_order_id) {
    echo json_encode(['success' => false, 'message' => 'Select Client, Site and Work Order first.']);
    exit;
}

$sql = "SELECT bill_entry_id, bill_no, note_line_1, note_line_2, note_line_3
        FROM bill_entries
        WHERE client_id = ? AND site_id = ? AND work_order_id = ? AND bill_through = 'WORK ORDER'
          AND (COALESCE(note_line_1, '') <> '' OR COALESCE(note_line_2, '') <> '' OR COALESCE(note_line_3, '') <> '')";
$types = 'iii';
$params = [$client_id, $site_id, $work_order_id];
if ($exclude_bill_entry_id) {
    $sql .= " AND bill_entry_id != ?";
    $types .= 'i';
    $params[] = $exclude_bill_entry_id;
}
$sql .= " ORDER BY bill_entry_id DESC LIMIT 1";

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$row) {
    echo json_encode(['success' => false, 'message' => 'No previous bill with note lines was found for this client, site and work order.']);
    exit;
}

// Older rows may hold HTML-encoded text (&amp;); hand it back as typed.
$dec = fn($v) => html_entity_decode((string)($v ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
echo json_encode([
    'success' => true,
    'bill_no' => $dec($row['bill_no']),
    'note_line_1' => $dec($row['note_line_1']),
    'note_line_2' => $dec($row['note_line_2']),
    'note_line_3' => $dec($row['note_line_3']),
]);
