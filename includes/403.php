<?php
// Shown by config/rbac/guard.php when a page request is denied (enforce mode).
// $rbac_message is set by the caller.
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Access denied</title>
  <?php include __DIR__ . '/../plugins/header_links.php'; ?>
  <style>
    body { background: #f3f6f9; }
    .denied { max-width: 520px; margin: 12vh auto; background: #fff; border: 1px solid #e5eaf0; border-radius: 14px;
              box-shadow: 0 8px 24px -12px rgba(15, 27, 42, .15); padding: 32px 36px; text-align: center; }
    .denied .icon { width: 64px; height: 64px; border-radius: 50%; background: #fdecec; color: #c0392b; display: inline-flex;
                    align-items: center; justify-content: center; font-size: 28px; margin-bottom: 14px; }
    .denied h1 { font-size: 20px; font-weight: 700; color: #0f1b2a; margin: 0 0 8px; }
    .denied p { color: #5b6b7d; font-size: 14.5px; margin: 0 0 6px; }
    .denied .hint { font-size: 13px; color: #93a1b0; margin-bottom: 20px; }
  </style>
</head>
<body>
  <div class="denied">
    <div class="icon"><i class="fa-solid fa-lock"></i></div>
    <h1>Access denied</h1>
    <p><?php echo htmlspecialchars($rbac_message ?? "You don't have access to this page."); ?></p>
    <p class="hint">If you need this access, ask your administrator to update your role or permissions.</p>
    <a href="home.php" class="btn btn-primary btn-sm"><i class="fa-solid fa-house"></i> Back to Dashboard</a>
    <a href="javascript:history.back()" class="btn btn-outline-secondary btn-sm ms-1">Go Back</a>
  </div>
</body>
</html>
