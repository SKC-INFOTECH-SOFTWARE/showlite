<?php
include "./config/db.php";
include "./config/session.php";
// 1. Enable error reporting for debugging
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
ini_set('memory_limit', '512M');

// 2. Include database connection
// include 'db_connection.php';

// 3. Validate parameters
$quotation_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($quotation_id <= 0) {
    die("Invalid or missing Quotation ID.");
}

// 4. Clear any existing output buffers to prevent corrupting the download
if (ob_get_length()) {
    ob_end_clean();
}

// 5. Set headers for file download (Example using clean CSV download)
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=quotation_' . $quotation_id . '.csv');

// 6. Open output stream
$output = fopen('php://output', 'w');

// Add column headers
fputcsv($output, array('Item Description', 'Quantity', 'Unit Price', 'Total'));

// Add dummy/database rows (Replace with your actual query loop)
// while($row = mysqli_fetch_assoc($result)) {
//     fputcsv($output, array($row['item'], $row['qty'], $row['price'], $row['total']));
// }
fputcsv($output, array('Sample Product', '2', '50.00', '100.00'));

fclose($output);
exit();
?>