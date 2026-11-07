<?php
include "./config/db.php";
include "./config/session.php";
include "./config/challan_register_filters.php";

header('Content-Type: application/json');

// Options for the Challan Billing Register filter dropdowns, narrowed by what is already chosen
// (Client -> Site -> Work Order / Direct Order, then Challan For / Challan No / Bill No against each other).
$keep = in_array($_GET['changed'] ?? '', ['challan_for_id', 'challan_no', 'bill_no'], true) ? $_GET['changed'] : '';
echo json_encode(challan_register_resolve($conn, challan_register_filters_from_request($_GET), $keep));
