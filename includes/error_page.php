<?php
// Shown by config/error_handler.php when a page stops on an uncaught exception or fatal
// error. $error_ref is set by the caller. Self-contained (no database, no includes) so it
// still works when the database itself is the problem.
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Something went wrong</title>
  <style>
    body { margin: 0; background: #f3f6f9; font-family: "Source Sans 3", "Segoe UI", Arial, sans-serif; color: #0f1b2a; }
    .box { max-width: 520px; margin: 12vh auto; background: #fff; border: 1px solid #e5eaf0; border-radius: 14px;
           box-shadow: 0 8px 24px -12px rgba(15, 27, 42, .15); padding: 32px 36px; text-align: center; }
    .icon { width: 64px; height: 64px; border-radius: 50%; background: #fef2f2; color: #dc2626; display: inline-flex;
            align-items: center; justify-content: center; font-size: 30px; font-weight: 700; margin-bottom: 14px; }
    h1 { font-size: 20px; margin: 0 0 8px; }
    p { color: #5b6b7d; font-size: 14.5px; margin: 0 0 6px; }
    .ref { display: inline-block; margin: 10px 0 18px; padding: 6px 16px; border-radius: 50px; border: 1px solid #fca5a5;
           background: #fef2f2; color: #b91c1c; font: 600 15px/1.4 Consolas, monospace; letter-spacing: .03em; }
    .hint { font-size: 13px; color: #93a1b0; }
    a.btn { display: inline-block; margin: 14px 4px 0; padding: 6px 14px; border-radius: 6px; font-size: 14px; text-decoration: none; }
    a.primary { background: #198754; color: #fff; }
    a.secondary { border: 1px solid #6c757d; color: #6c757d; }
  </style>
</head>
<body>
  <div class="box">
    <div class="icon">!</div>
    <h1>Something went wrong</h1>
    <p>The page couldn't finish. The problem has been recorded.</p>
    <div class="ref">Reference: <?php echo htmlspecialchars($error_ref ?? 'ERR-?'); ?></div>
    <p class="hint">Please try again. If it keeps happening, give this reference number to your administrator.</p>
    <a href="javascript:history.back()" class="btn secondary">Go Back</a>
    <a href="home.php" class="btn primary">Dashboard</a>
  </div>
</body>
</html>
