<?php
// Replaced by the Users screen (role-based access control). Kept so old links and
// bookmarks still work; security_users.php enforces the Users permissions and guardrails.
include "./config/db.php";
include "./config/session.php";
header("Location: security_users.php", true, 301);
exit;
