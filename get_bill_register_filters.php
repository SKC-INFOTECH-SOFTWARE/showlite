<?php
include "./config/db.php";
include "./config/session.php";
include "./config/bill_register_filters.php";

header('Content-Type: application/json');

// Options for the Bill Register filter dropdowns, narrowed by what is already chosen
// (Client -> Site -> Work Order / Direct Order -> Bill No, plus Bill Type and dates).
echo json_encode(bill_register_resolve($conn, bill_register_filters_from_request($_GET)));
