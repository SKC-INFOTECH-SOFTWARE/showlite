<?php
include "./config/db.php";
include "./config/session.php";
include "./config/work_order_report_filters.php";

header('Content-Type: application/json');

// Options for the W.O. Report dropdowns, narrowed by what is already chosen (Client -> Site -> Work Order No).
// A blank choice means "All", so the lists below it stay open.
echo json_encode(wo_report_options(
    $conn,
    (int)($_GET['client_id'] ?? 0),
    (int)($_GET['site_id'] ?? 0),
    trim((string)($_GET['work_order_no'] ?? ''))
));
