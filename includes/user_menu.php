<?php
// Signed-in user's menu for the top-right of the header (included by includes/navbar.php):
// avatar + name, opening My Profile / Change Password / Logout.
// Email and role names are read once and cached in the session; the cache is dropped when the
// access policy version changes (any save on Users / Roles) or my_profile.php clears it.
$um_name = (string)($_SESSION['username'] ?? '');
if ($um_name !== '') {
    $um_rbac = class_exists('Rbac') ? Rbac::current() : ['super' => false, 'roles' => []];
    $um_uid = (int)($_SESSION['user_id'] ?? 0);
    $um_key = $um_uid . '|' . (class_exists('Rbac') ? Rbac::policyVersion() : 0) . '|' . implode(',', $um_rbac['roles'] ?? []);
    if (($_SESSION['user_menu']['key'] ?? null) !== $um_key) {
        $um_roles = [];
        $um_email = (string)($_SESSION['email'] ?? '');
        if (isset($conn)) {
            try {
                $um_row = $conn->query("SELECT email FROM admin WHERE id = $um_uid")->fetch_assoc();
                $um_email = (string)($um_row['email'] ?? $um_email);
                if (!empty($um_rbac['roles'])) {
                    $um_in = implode(',', array_map(fn($k) => "'" . $conn->real_escape_string($k) . "'", $um_rbac['roles']));
                    $um_roles = array_column($conn->query("SELECT name FROM rbac_roles WHERE role_key IN ($um_in) ORDER BY is_super DESC, name")->fetch_all(MYSQLI_ASSOC), 'name');
                }
            } catch (Throwable $e) {
                // keep what we have
            }
        }
        $_SESSION['user_menu'] = ['key' => $um_key, 'roles' => $um_roles, 'email' => $um_email];
    }
    $um_roles = $_SESSION['user_menu']['roles'];
    $um_email = $_SESSION['user_menu']['email'];
    $um_super = !empty($um_rbac['super']);
    $um_initials = strtoupper(mb_substr(preg_replace('/[^a-z0-9]/i', '', $um_name) ?: '?', 0, 2));
?>
<li class="nav-item dropdown user-menu-nav">
    <a class="nav-link text-white d-flex align-items-center gap-2 um-trigger" href="#" data-bs-toggle="dropdown" aria-expanded="false" title="Your account">
        <span class="um-avatar"><?= htmlspecialchars($um_initials) ?></span>
        <span class="um-name d-none d-md-inline"><?= htmlspecialchars($um_name) ?></span>
        <i class="bi bi-chevron-down um-caret d-none d-md-inline"></i>
    </a>
    <ul class="dropdown-menu dropdown-menu-end um-menu" data-bs-theme="light">
        <li class="um-head">
            <span class="um-avatar lg <?= $um_super ? 'super' : '' ?>"><?= htmlspecialchars($um_initials) ?></span>
            <span class="um-who">
                <span class="um-who-name"><?= htmlspecialchars($um_name) ?></span>
                <span class="um-who-mail"><?= htmlspecialchars($um_email ?: 'No email set') ?></span>
                <?php if ($um_roles): ?>
                    <span class="um-roles"><?php foreach ($um_roles as $r): ?><span class="um-role <?= $um_super && $r === $um_roles[0] ? 'super' : '' ?>"><?= htmlspecialchars($r) ?></span><?php endforeach; ?></span>
                <?php endif; ?>
            </span>
        </li>
        <li><hr class="dropdown-divider"></li>
        <li><a class="dropdown-item" href="my_profile.php"><i class="bi bi-person-circle"></i> My Profile</a></li>
        <li><a class="dropdown-item" href="my_profile.php#password"><i class="bi bi-key"></i> Change Password</a></li>
        <li><hr class="dropdown-divider"></li>
        <li><a class="dropdown-item um-logout" href="logout.php"><i class="bi bi-box-arrow-right"></i> Logout</a></li>
    </ul>
</li>
<style>
    .user-menu-nav .um-trigger { padding-top: 4px; padding-bottom: 4px; }
    .um-avatar { width: 32px; height: 32px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; flex: none;
                 background: rgba(255, 255, 255, .95); color: #b02a37; font-size: 12.5px; font-weight: 700; letter-spacing: .02em; }
    .um-name { font-weight: 600; font-size: 14.5px; max-width: 160px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .um-caret { font-size: 11px; opacity: .85; }
    .um-menu { min-width: 260px; padding: 8px; border: 1px solid #e2e8f0; border-radius: 12px; box-shadow: 0 12px 32px rgba(15, 23, 42, .18); margin-top: 6px !important; }
    .um-head { display: flex; gap: 12px; align-items: center; padding: 8px 8px 6px; }
    .um-avatar.lg { width: 42px; height: 42px; font-size: 15px; background: #eaf0f6; color: #507596; }
    .um-avatar.lg.super { background: #f5f3ff; color: #6d28d9; }
    .um-who { display: flex; flex-direction: column; min-width: 0; }
    .um-who-name { font-weight: 700; color: #0f172a; font-size: 14.5px; }
    .um-who-mail { font-size: 12.5px; color: #64748b; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 190px; }
    .um-roles { display: flex; flex-wrap: wrap; gap: 4px; margin-top: 5px; }
    .um-role { font-size: 11px; font-weight: 600; padding: 1px 8px; border-radius: 6px; color: #41627f; background: #eaf0f6; border: 1px solid #c7d6e4; }
    .um-role.super { color: #6d28d9; background: #f5f3ff; border-color: #ddd6fe; }
    .um-menu .dropdown-item { border-radius: 8px; padding: 8px 10px; font-size: 14px; color: #334155; display: flex; align-items: center; gap: 10px; }
    .um-menu .dropdown-item i { font-size: 15px; color: #64748b; width: 18px; text-align: center; }
    .um-menu .dropdown-item:hover { background: #f1f5f9; color: #0f172a; }
    .um-menu .dropdown-item.um-logout, .um-menu .dropdown-item.um-logout i { color: #b91c1c; }
    .um-menu .dropdown-item.um-logout:hover { background: #fef2f2; }
    .um-menu .dropdown-divider { margin: 6px 0; border-color: #e2e8f0; }
</style>
<?php } ?>
