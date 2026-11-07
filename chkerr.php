<?php
require_once "config/db.php";
$res = $conn->query("SELECT error_id, message, file, line FROM app_errors WHERE status=\"open\" ORDER BY last_seen DESC LIMIT 5");
while($r = $res->fetch_assoc()){ echo $r["error_id"]." | ".$r["message"]." | ".$r["file"].":".$r["line"].PHP_EOL; }
?>
