<?php
// Error logging for every page (see config/error_handler.php); also loads db_config.php.
require_once __DIR__ . '/error_handler.php';

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
if ($conn->connect_error) {
    die("Connection failed: {$conn->connect_error}");
}
$conn->set_charset("utf8mb4");
