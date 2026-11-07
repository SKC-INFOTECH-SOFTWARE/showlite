<?php
require_once __DIR__ . '/error_handler.php';   // error log, for pages that don't include db.php
// Only start the session if nothing has started it yet (a second session_start() logs a warning).
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$currentPage = basename($_SERVER['PHP_SELF']);

$publicPages = ['index.php', 'login.php'];

if (!isset($_SESSION['user_id']) && !in_array($currentPage, $publicPages)) {
    header("Location: index.php");
    exit();
}

// Role-based access control: checks this request's module + action (see config/rbac/).
require_once __DIR__ . '/rbac/guard.php';

if (isset($_SESSION['user_id']) && in_array($currentPage, $publicPages)) {
    header("Location: " . rbac_landing_page());
    exit();
}
