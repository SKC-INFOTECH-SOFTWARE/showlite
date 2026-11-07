<?php
include "./config/session.php";
include "./config/bill_draft.php";

header('Content-Type: application/json');

$temp_id = trim($_POST['temp_id'] ?? '');

if ($temp_id === '' || !bill_draft_remove_summary($temp_id)) {
    echo json_encode(['success' => false, 'message' => 'Row not found in draft.']);
    exit;
}

echo json_encode(['success' => true, 'draft' => bill_draft_get()]);
