<?php
include "./config/db.php";
include "./config/session.php";

header('Content-Type: application/json');

// For "Fetch from previous bill" on the W.O. bill entry page, from bills of the SAME client + site + work order:
//  - note lines 1-3 of the most recently inserted bill that has any note text;
//  - the advance description of the most recently inserted bill that has one (looked up on its own, so a bill
//    with an advance description but no note lines still counts).
$client_id = (int)($_GET['client_id'] ?? 0);
$site_id = (int)($_GET['site_id'] ?? 0);
$work_order_id = (int)($_GET['work_order_id'] ?? 0);
$exclude_bill_entry_id = (int)($_GET['exclude_bill_entry_id'] ?? 0);

if (!$client_id || !$site_id || !$work_order_id) {
    echo json_encode(['success' => false, 'message' => 'Select Client, Site and Work Order first.']);
    exit;
}

// Latest bill of this client + site + work order that matches $extra_where (null when there is none).
function previous_bill_row($conn, $columns, $extra_where, $client_id, $site_id, $work_order_id, $exclude_bill_entry_id) {
    $sql = "SELECT bill_entry_id, bill_no, $columns
            FROM bill_entries
            WHERE client_id = ? AND site_id = ? AND work_order_id = ? AND bill_through = 'WORK ORDER' AND ($extra_where)";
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
    return $row ?: null;
}

$notes = previous_bill_row($conn, "note_line_1, note_line_2, note_line_3",
    "COALESCE(note_line_1, '') <> '' OR COALESCE(note_line_2, '') <> '' OR COALESCE(note_line_3, '') <> ''",
    $client_id, $site_id, $work_order_id, $exclude_bill_entry_id);
$advance = previous_bill_row($conn, "advance_description",
    "TRIM(COALESCE(advance_description, '')) <> ''",
    $client_id, $site_id, $work_order_id, $exclude_bill_entry_id);

if (!$notes && !$advance) {
    echo json_encode(['success' => false, 'message' => 'No previous bill with note lines or an advance description was found for this client, site and work order.']);
    exit;
}

// Older rows may hold HTML-encoded text (&amp;); hand it back as typed.
$dec = fn($v) => html_entity_decode((string)($v ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
echo json_encode([
    'success' => true,
    'bill_no' => $dec(($notes ?: $advance)['bill_no']),
    'has_notes' => (bool)$notes,
    'note_line_1' => $notes ? $dec($notes['note_line_1']) : '',
    'note_line_2' => $notes ? $dec($notes['note_line_2']) : '',
    'note_line_3' => $notes ? $dec($notes['note_line_3']) : '',
    'has_advance' => (bool)$advance,
    'advance_description' => $advance ? trim(preg_replace('/\s+/u', ' ', $dec($advance['advance_description']))) : '',
    'advance_bill_no' => $advance ? $dec($advance['bill_no']) : '',
]);
