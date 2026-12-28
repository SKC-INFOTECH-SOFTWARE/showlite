<?php
include "./config/db.php";
include "./config/session.php";

header('Content-Type: application/json');

// The advance descriptions already used on work-order bills of the SAME client + site + work order, each wording
// once, the most recently used first. The W.O. bill pages offer them as suggestions in the Advance description box
// (includes/bill_advance_select.js), in front of the Billing Advance Master wordings.
$client_id = (int)($_GET['client_id'] ?? 0);
$site_id = (int)($_GET['site_id'] ?? 0);
$work_order_id = (int)($_GET['work_order_id'] ?? 0);
$exclude_bill_entry_id = (int)($_GET['exclude_bill_entry_id'] ?? 0);

if (!$client_id || !$site_id || !$work_order_id) {
    echo json_encode(['success' => true, 'options' => []]);
    exit;
}

$sql = "SELECT advance_description, MAX(bill_entry_id) AS last_bill_entry_id
        FROM bill_entries
        WHERE client_id = ? AND site_id = ? AND work_order_id = ? AND bill_through = 'WORK ORDER'
          AND TRIM(COALESCE(advance_description, '')) <> ''";
$types = 'iii';
$params = [$client_id, $site_id, $work_order_id];
if ($exclude_bill_entry_id) {
    $sql .= " AND bill_entry_id != ?";
    $types .= 'i';
    $params[] = $exclude_bill_entry_id;
}
$sql .= " GROUP BY advance_description ORDER BY last_bill_entry_id DESC";

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Older rows may hold HTML-encoded text (&amp;); hand it back as typed. Wordings that only differ in spacing count once.
$options = [];
$seen = [];
foreach ($rows as $row) {
    $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode((string)$row['advance_description'], ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    if ($text === '' || isset($seen[$text])) continue;
    $seen[$text] = true;
    $options[] = $text;
}

echo json_encode(['success' => true, 'options' => $options]);
