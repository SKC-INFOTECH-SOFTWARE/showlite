<?php
include "./config/db.php";
include "./config/session.php";
include "./config/bill_draft.php";

header('Content-Type: application/json');

$temp_id = trim($_GET['temp_id'] ?? '');
$draft = bill_draft_get();

if ($temp_id === '' || !$draft || !isset($draft['summaries'][$temp_id])) {
    echo json_encode(['success' => false, 'message' => 'Row not found in draft.']);
    exit;
}

echo json_encode(['success' => true, 'summary' => $draft['summaries'][$temp_id]]);
