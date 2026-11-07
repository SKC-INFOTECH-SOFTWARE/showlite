<?php
include "./config/session.php";
include "./config/bill_draft.php";

header('Content-Type: application/json');

bill_draft_clear();

echo json_encode(['success' => true]);
