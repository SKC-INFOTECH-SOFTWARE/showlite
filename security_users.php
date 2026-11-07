<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";
require_once "./config/rbac/admin_functions.php";

/** One user row (never the password). */
function sec_user(mysqli $conn, $id)
{
    $stmt = $conn->prepare("SELECT id, username, email, is_active, last_login_at, created_at FROM admin WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row;
}

/** Keys granted by a set of (active) roles, without overrides - the "inherited" layer. */
function sec_role_union(mysqli $conn, array $role_ids, array $roles)
{
    $keys = [];
    foreach ($role_ids as $rid) {
        if (isset($roles[$rid]) && (int)$roles[$rid]['is_active'] === 1) {
            foreach ((int)$roles[$rid]['is_super'] === 1 ? rbac_all_keys() : rbac_role_keys($conn, $rid) as $k) {
                $keys[$k] = true;
            }
        }
    }
    return array_keys($keys);
}

/**
 * Guardrails for a change to a user's roles / active flag. Returns an error message or null.
 * $new_roles / $new_active describe the target user AFTER the change.
 */
function sec_check_account_change(mysqli $conn, $uid, array $roles, array $new_roles, $new_active, $is_new)
{
    $actor = Rbac::userId();
    $actor_super = Rbac::isSuper();
    $before = $is_new ? ['super' => false, 'active' => false] : rbac_simulate($conn, $uid);
    $after = rbac_simulate($conn, $uid, ['role_ids' => $new_roles, 'active' => $new_active]);

    if (!$is_new && $before['super'] && !$actor_super) {
        return 'Only a super admin can change a super admin account.';
    }
    foreach ($new_roles as $rid) {
        if (!isset($roles[$rid])) {
            return 'One of the selected roles no longer exists. Reload the page.';
        }
        if ((int)$roles[$rid]['is_super'] === 1 && !$actor_super) {
            return 'Only a super admin can assign the Super Admin role.';
        }
    }
    // No privilege escalation: newly added roles may only carry permissions the actor holds.
    $old_roles = $is_new ? [] : rbac_user_assignments($conn, $uid)['role_ids'];
    $added_keys = sec_role_union($conn, array_diff($new_roles, $old_roles), $roles);
    if ($esc = rbac_escalation($added_keys, sec_role_union($conn, $old_roles, $roles))) {
        return 'You can only give roles whose permissions you hold yourself. Not allowed: ' . rbac_describe_keys($esc) . '.';
    }
    if ($before['super'] && $before['active'] && !($after['super'] && $after['active']) && !rbac_active_super_ids($conn, $uid)) {
        return 'This is the last active super admin. Make another user super admin before removing this one.';
    }
    if ($uid === $actor) {
        if (!$new_active) {
            return "You can't deactivate your own account.";
        }
        if (!$after['super'] && !in_array('security_users.edit', $after['keys'], true) && can('security_users', 'edit')) {
            return 'This change would remove your own access to the Users screen. Ask another administrator to make it.';
        }
    }
    return null;
}

// ============================================================ AJAX
if (isset($_POST['action'])) {
    $action = $_POST['action'];
    $roles = rbac_roles($conn);
    $uid = (int)($_POST['id'] ?? 0);

    if ($action === 'fetch') {
        $user = sec_user($conn, $uid);
        if (!$user) {
            rbac_json('error', 'User not found.');
        }
        $a = rbac_user_assignments($conn, $uid);
        $sim = rbac_simulate($conn, $uid);
        rbac_json('success', '', ['data' => $user + [
            'role_ids'  => $a['role_ids'],
            'overrides' => $a['overrides'],
            'role_keys' => sec_role_union($conn, $a['role_ids'], $roles),
            'effective' => $sim['keys'],
            'is_super'  => $sim['super'],
        ]]);
    }

    if ($action === 'submit') {
        $is_new = $uid === 0;
        $before_user = $is_new ? null : sec_user($conn, $uid);
        if (!$is_new && !$before_user) {
            rbac_json('error', 'User not found.');
        }
        $username = trim($_POST['username'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = (string)($_POST['password'] ?? '');     // stored as entered; login compares it exactly
        $is_active = ($_POST['is_active'] ?? '1') === '1' ? 1 : 0;
        $role_ids = array_values(array_unique(array_map('intval', json_decode($_POST['role_ids'] ?? '[]', true) ?: [])));

        if ($username === '' || strlen($username) > 50) {
            rbac_json('error', 'Username is required (up to 50 characters).');
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            rbac_json('error', 'Enter a valid email address.');
        }
        if ($is_new && $password === '') {
            rbac_json('error', 'A password is required for a new user.');
        }
        if (!$role_ids) {
            rbac_json('error', 'Give the user at least one role.');
        }
        $stmt = $conn->prepare("SELECT id FROM admin WHERE username = ? AND id <> ?");
        $stmt->bind_param("si", $username, $uid);
        $stmt->execute();
        if ($stmt->get_result()->fetch_assoc()) {
            rbac_json('error', "The username \"$username\" is already taken.");
        }
        $stmt->close();
        if ($err = sec_check_account_change($conn, $uid, $roles, $role_ids, (bool)$is_active, $is_new)) {
            rbac_json('error', $err);
        }

        $legacy_role = array_filter($role_ids, fn($r) => (int)($roles[$r]['is_super'] ?? 0) === 1) ? 'SUPER ADMIN' : 'ADMIN';
        $before_roles = $is_new ? [] : rbac_user_assignments($conn, $uid)['role_ids'];
        $conn->begin_transaction();
        try {
            if ($is_new) {
                $stmt = $conn->prepare("INSERT INTO admin (username, password, email, role, is_active) VALUES (?, ?, ?, ?, ?)");
                $stmt->bind_param("ssssi", $username, $password, $email, $legacy_role, $is_active);
                $stmt->execute();
                $uid = $stmt->insert_id;
            } elseif ($password !== '') {
                $stmt = $conn->prepare("UPDATE admin SET username = ?, password = ?, email = ?, role = ?, is_active = ? WHERE id = ?");
                $stmt->bind_param("ssssii", $username, $password, $email, $legacy_role, $is_active, $uid);
                $stmt->execute();
            } else {
                $stmt = $conn->prepare("UPDATE admin SET username = ?, email = ?, role = ?, is_active = ? WHERE id = ?");
                $stmt->bind_param("sssii", $username, $email, $legacy_role, $is_active, $uid);
                $stmt->execute();
            }
            $conn->query("DELETE FROM rbac_user_roles WHERE user_id = " . (int)$uid);
            $ins = $conn->prepare("INSERT INTO rbac_user_roles (user_id, role_id) VALUES (?, ?)");
            foreach ($role_ids as $rid) {
                $ins->bind_param("ii", $uid, $rid);
                $ins->execute();
            }
            $conn->commit();
        } catch (Throwable $e) {
            app_log_exception($e);
            $conn->rollback();
            rbac_json('error', 'Could not save the user: ' . $e->getMessage());
        }
        $role_names = fn($ids) => array_values(array_map(fn($r) => $roles[$r]['name'] ?? $r, $ids));
        Rbac::audit($is_new ? 'user_created' : 'user_updated', [
            'module' => 'security_users', 'target_type' => 'user', 'target_id' => $uid,
            'before' => $before_user ? ['username' => $before_user['username'], 'email' => $before_user['email'],
                                         'is_active' => (int)$before_user['is_active'], 'roles' => $role_names($before_roles)] : null,
            'after' => ['username' => $username, 'email' => $email, 'is_active' => $is_active, 'roles' => $role_names($role_ids),
                        'password_changed' => $password !== ''],
        ]);
        Rbac::bumpVersion();
        rbac_json('success', $is_new ? "User \"$username\" created." : "User \"$username\" updated.");
    }

    if ($action === 'toggle_active') {
        $user = sec_user($conn, $uid);
        if (!$user) {
            rbac_json('error', 'User not found.');
        }
        $new_active = (int)$user['is_active'] === 1 ? 0 : 1;
        $role_ids = rbac_user_assignments($conn, $uid)['role_ids'];
        if ($err = sec_check_account_change($conn, $uid, $roles, $role_ids, (bool)$new_active, false)) {
            rbac_json('error', $err);
        }
        $stmt = $conn->prepare("UPDATE admin SET is_active = ? WHERE id = ?");
        $stmt->bind_param("ii", $new_active, $uid);
        $stmt->execute();
        Rbac::audit($new_active ? 'user_activated' : 'user_deactivated', ['module' => 'security_users', 'target_type' => 'user',
            'target_id' => $uid, 'before' => ['is_active' => (int)$user['is_active']], 'after' => ['is_active' => $new_active]]);
        Rbac::bumpVersion();
        rbac_json('success', "\"{$user['username']}\" " . ($new_active ? 'can sign in again.' : 'is deactivated and loses access on their next click.'));
    }

    if ($action === 'save_overrides') {
        $user = sec_user($conn, $uid);
        if (!$user) {
            rbac_json('error', 'User not found.');
        }
        $current = rbac_user_assignments($conn, $uid);
        if (rbac_simulate($conn, $uid, ['active' => true])['super']) {
            rbac_json('error', 'Super admins already have every permission, so individual overrides don\'t apply.');
        }
        $valid = array_flip(rbac_all_keys());
        $overrides = [];
        foreach ((array)json_decode($_POST['overrides'] ?? '{}', true) as $k => $effect) {
            if (isset($valid[$k]) && in_array($effect, ['ALLOW', 'DENY'], true)) {
                $overrides[$k] = $effect;
            }
        }
        $reason = trim($_POST['reason'] ?? '');
        $old = array_map(fn($o) => $o['effect'], $current['overrides']);
        if ($overrides != $old && $overrides && $reason === '') {
            rbac_json('error', 'Please give a reason for these individual permissions (it is kept in the audit log).');
        }
        $old_allows = array_keys(array_filter($old, fn($e) => $e === 'ALLOW'));
        $new_allows = array_keys(array_filter($overrides, fn($e) => $e === 'ALLOW'));
        if ($esc = rbac_escalation($new_allows, $old_allows)) {
            rbac_json('error', 'You can only allow permissions you hold yourself. Not allowed: ' . rbac_describe_keys($esc) . '.');
        }
        if ($uid === Rbac::userId() && can('security_users', 'edit') &&
            rbac_locks_out_self($conn, 'security_users.edit', ['overrides' => $overrides])) {
            rbac_json('error', 'This would remove your own access to the Users screen.');
        }

        $ids = rbac_perm_ids($conn);
        $actor = Rbac::userId();
        $conn->begin_transaction();
        try {
            $conn->query("DELETE FROM rbac_user_overrides WHERE user_id = " . (int)$uid);
            $ins = $conn->prepare("INSERT INTO rbac_user_overrides (user_id, permission_id, effect, reason, granted_by) VALUES (?, ?, ?, ?, ?)");
            foreach ($overrides as $k => $effect) {
                // Unchanged overrides keep their original reason; new/changed ones get this one.
                $why = (($old[$k] ?? null) === $effect) ? ($current['overrides'][$k]['reason'] ?? $reason) : $reason;
                $pid = $ids[$k];
                $ins->bind_param("iissi", $uid, $pid, $effect, $why, $actor);
                $ins->execute();
            }
            $conn->commit();
        } catch (Throwable $e) {
            app_log_exception($e);
            $conn->rollback();
            rbac_json('error', 'Could not save: ' . $e->getMessage());
        }
        Rbac::audit('overrides_updated', ['module' => 'security_users', 'target_type' => 'user', 'target_id' => $uid,
            'before' => $old, 'after' => ['overrides' => $overrides, 'reason' => $reason]]);
        Rbac::bumpVersion();
        rbac_json('success', "Individual permissions for \"{$user['username']}\" saved.");
    }

    if ($action === 'delete') {
        $user = sec_user($conn, $uid);
        if (!$user) {
            rbac_json('error', 'User not found.');
        }
        if ($uid === Rbac::userId()) {
            rbac_json('error', "You can't delete your own account.");
        }
        $sim = rbac_simulate($conn, $uid);
        if (rbac_simulate($conn, $uid, ['active' => true])['super'] && !Rbac::isSuper()) {
            rbac_json('error', 'Only a super admin can delete a super admin account.');
        }
        if ($sim['super'] && !rbac_active_super_ids($conn, $uid)) {
            rbac_json('error', 'This is the last active super admin and cannot be deleted.');
        }
        $before = ['username' => $user['username'], 'email' => $user['email'],
                   'roles' => array_map(fn($r) => $roles[$r]['name'] ?? $r, rbac_user_assignments($conn, $uid)['role_ids'])];
        $stmt = $conn->prepare("DELETE FROM admin WHERE id = ?");
        $stmt->bind_param("i", $uid);
        $stmt->execute();
        Rbac::audit('user_deleted', ['module' => 'security_users', 'target_type' => 'user', 'target_id' => $uid, 'before' => $before]);
        Rbac::bumpVersion();
        rbac_json('success', "User \"{$user['username']}\" deleted.");
    }

    rbac_json('error', 'Unknown action.');
}

// ============================================================ Page
$roles = rbac_roles($conn);
$me = Rbac::userId();
$i_am_super = Rbac::isSuper();
$users = $conn->query("SELECT a.id, a.username, a.email, a.is_active, a.last_login_at,
        GROUP_CONCAT(ur.role_id) AS role_ids,
        (SELECT COUNT(*) FROM rbac_user_overrides o WHERE o.user_id = a.id AND o.effect = 'ALLOW') AS allows,
        (SELECT COUNT(*) FROM rbac_user_overrides o WHERE o.user_id = a.id AND o.effect = 'DENY') AS denies
    FROM admin a LEFT JOIN rbac_user_roles ur ON ur.user_id = a.id
    GROUP BY a.id ORDER BY a.username")->fetch_all(MYSQLI_ASSOC);
$can_add = can('security_users', 'add');
$can_edit = can('security_users', 'edit');
$can_delete = can('security_users', 'delete');
$initials = fn($name) => strtoupper(mb_substr(preg_replace('/[^a-z0-9]/i', '', (string)$name) ?: '?', 0, 2));
$count_active = count(array_filter($users, fn($u) => (int)$u['is_active'] === 1));
$count_custom = count(array_filter($users, fn($u) => $u['allows'] || $u['denies']));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Users</title>
    <?php include "./plugins/header_links.php"; ?>
    <link rel="stylesheet" href="dist/css/security.css?v=<?= filemtime(__DIR__ . '/dist/css/security.css') ?>">
</head>
<body class="layout-fixed sidebar-expand-lg sidebar-mini sec-page sec-master">
<div class="app-wrapper">
    <?php include "./includes/sidebar.php"; ?>
    <?php include "./includes/navbar.php"; ?>
    <main class="app-main">
        <div class="app-content pt-3 pb-4">
            <div class="container-fluid au">

                <div class="au-head">
                    <div>
                        <h1 class="au-h1">Users</h1>
                        <p class="au-sub">Who can sign in, which roles they have, and any individual permissions.</p>
                    </div>
                    <div class="au-toolbar">
                        <div class="au-search">
                            <i class="fa-solid fa-magnifying-glass"></i>
                            <input type="text" id="searchInput" placeholder="Search users...">
                        </div>
                        <?php if ($can_add): ?>
                            <button class="btn btn-success" id="newUserBtn" style="white-space: nowrap;"><i class="fa-solid fa-user-plus me-1"></i> Add User</button>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="tiles mb-3">
                    <?php foreach ([
                        ['Users', count($users), 'slate', 'fa-users'],
                        ['Active', $count_active, 'green', 'fa-user-check'],
                        ['Inactive', count($users) - $count_active, 'red', 'fa-user-slash'],
                        ['Individual permissions', $count_custom, 'blue', 'fa-sliders'],
                    ] as [$label, $n, $tone, $icon]): ?>
                        <div class="tile tone-<?= $tone ?>">
                            <span class="ic"><i class="fa-solid <?= $icon ?>"></i></span>
                            <span><span class="num d-block"><?= number_format($n) ?></span><span class="lbl"><?= $label ?></span></span>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="au-card">
                    <div class="au-card-head">
                        <div class="d-flex align-items-center gap-2">
                            <h6 class="au-title">All users</h6>
                            <span class="au-count"><?= count($users) ?></span>
                        </div>
                    </div>
                    <div class="au-scroll">
                        <table class="au-table" id="usersTable">
                            <thead>
                                <tr>
                                    <th>User</th>
                                    <th>Roles</th>
                                    <th>Individual permissions</th>
                                    <th>Status</th>
                                    <th>Last sign-in</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($users as $u): ?>
                                <?php
                                $rids = $u['role_ids'] ? array_map('intval', explode(',', $u['role_ids'])) : [];
                                $is_super = (bool)array_filter($rids, fn($r) => (int)($roles[$r]['is_super'] ?? 0) === 1 && (int)$roles[$r]['is_active'] === 1);
                                $locked = $is_super && !$i_am_super;   // only super admins manage super admins
                                $active = (int)$u['is_active'] === 1;
                                ?>
                                <tr>
                                    <td>
                                        <div class="who">
                                            <span class="avatar lg <?= !$active ? 'off' : ($is_super ? 'super' : '') ?>"><?= htmlspecialchars($initials($u['username'])) ?></span>
                                            <span>
                                                <span class="name"><?= htmlspecialchars($u['username']) ?></span><?php if ((int)$u['id'] === $me): ?><span class="you">You</span><?php endif; ?>
                                                <span class="mail d-block"><?= htmlspecialchars($u['email'] ?: '—') ?></span>
                                            </span>
                                        </div>
                                    </td>
                                    <td>
                                        <?php foreach ($rids as $r): if (!isset($roles[$r])) continue; ?>
                                            <span class="role-chip <?= (int)$roles[$r]['is_super'] === 1 ? 'super' : '' ?> <?= (int)$roles[$r]['is_active'] !== 1 ? 'off' : '' ?>">
                                                <?php if ((int)$roles[$r]['is_super'] === 1): ?><i class="fa-solid fa-crown"></i><?php endif; ?><?= htmlspecialchars($roles[$r]['name']) ?>
                                            </span>
                                        <?php endforeach; ?>
                                        <?php if (!$rids): ?><span class="tag tone-amber">No role - no access</span><?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($u['allows']): ?><span class="tag tone-green plain">+<?= (int)$u['allows'] ?> allowed</span><?php endif; ?>
                                        <?php if ($u['denies']): ?><span class="tag tone-red plain">−<?= (int)$u['denies'] ?> denied</span><?php endif; ?>
                                        <?php if (!$u['allows'] && !$u['denies']): ?><span class="muted">Role access only</span><?php endif; ?>
                                    </td>
                                    <td><span class="tag tone-<?= $active ? 'green' : 'red' ?>"><?= $active ? 'Active' : 'Inactive' ?></span></td>
                                    <td class="when">
                                        <?php if ($u['last_login_at']): ?>
                                            <span class="d d-block"><?= date('d-m-Y', strtotime($u['last_login_at'])) ?></span><span class="t"><?= date('H:i', strtotime($u['last_login_at'])) ?></span>
                                        <?php else: ?><span class="muted">Never</span><?php endif; ?>
                                    </td>
                                    <?php
                                    $row_uid = (int)$u['id'];
                                    $uname = htmlspecialchars($u['username']);
                                    $manage = $can_edit && !$locked;
                                    $can_toggle = $manage && $row_uid !== $me;
                                    $can_del = $can_delete && !$locked && $row_uid !== $me;
                                    ?>
                                    <td class="r actions">
                                        <div class="dropdown d-inline-block">
                                            <button class="btn btn-sm btn-light" type="button" data-bs-toggle="dropdown" data-bs-strategy="fixed" aria-expanded="false" title="Actions">
                                                <i class="fa-solid fa-ellipsis-vertical"></i>
                                            </button>
                                            <ul class="dropdown-menu dropdown-menu-end">
                                                <?php if ($manage): ?>
                                                    <li><a class="dropdown-item editBtn" href="javascript:void(0);" data-id="<?= $row_uid ?>"><i class="fa-solid fa-pen text-warning me-2"></i>Edit details &amp; roles</a></li>
                                                <?php endif; ?>
                                                <?php if ($manage && !$is_super): ?>
                                                    <li><a class="dropdown-item permBtn" href="javascript:void(0);" data-id="<?= $row_uid ?>"><i class="fa-solid fa-sliders text-primary me-2"></i>Individual permissions</a></li>
                                                <?php else: ?>
                                                    <li><a class="dropdown-item permBtn" href="javascript:void(0);" data-id="<?= $row_uid ?>" data-readonly="1"><i class="fa-solid fa-eye text-primary me-2"></i>View permissions</a></li>
                                                <?php endif; ?>
                                                <?php if ($can_toggle): ?>
                                                    <li>
                                                        <a class="dropdown-item toggleBtn" href="javascript:void(0);" data-id="<?= $row_uid ?>" data-name="<?= $uname ?>" data-active="<?= (int)$u['is_active'] ?>">
                                                            <?php if ($active): ?><i class="fa-solid fa-user-slash text-secondary me-2"></i>Deactivate<?php else: ?><i class="fa-solid fa-user-check text-success me-2"></i>Activate<?php endif; ?>
                                                        </a>
                                                    </li>
                                                <?php endif; ?>
                                                <?php if ($can_del): ?>
                                                    <li><hr class="dropdown-divider"></li>
                                                    <li><a class="dropdown-item danger deleteBtn" href="javascript:void(0);" data-id="<?= $row_uid ?>" data-name="<?= $uname ?>"><i class="fa-solid fa-trash text-danger me-2"></i>Delete</a></li>
                                                <?php endif; ?>
                                            </ul>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <tr class="no-match d-none"><td colspan="6" class="empty"><i class="fa-solid fa-magnifying-glass"></i>No users match your search.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <p class="foot-note">Access = all of a user's roles combined, plus individual Allow / Deny (deny always wins). Deactivated users can't sign in and lose access on their next click.</p>
            </div>
        </div>
    </main>
    <?php include "./includes/footer.php"; ?>
</div>

<!-- User details & roles -->
<div class="modal fade" id="userModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <div class="modal-head">
                    <span class="ic"><i class="fa-solid fa-user"></i></span>
                    <div>
                        <h5 class="modal-title" id="userModalTitle">User</h5>
                        <p class="au-sub">Sign-in details and the roles that decide what this user can do.</p>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="u_id">
                <div class="row g-3">
                    <div class="col-md-6"><label class="au-label">Username <span class="req">*</span></label><input type="text" class="form-control" id="u_username" maxlength="50" autocomplete="off"></div>
                    <div class="col-md-6"><label class="au-label">Email</label><input type="email" class="form-control" id="u_email" maxlength="100"></div>
                    <div class="col-md-6"><label class="au-label" id="u_password_label">Password <span class="req">*</span></label><input type="password" class="form-control" id="u_password" autocomplete="new-password"></div>
                    <div class="col-md-6"><label class="au-label">Status</label>
                        <div class="form-check form-switch mt-2"><input class="form-check-input" type="checkbox" id="u_active" checked><label class="form-check-label" for="u_active">Active (can sign in)</label></div>
                    </div>
                </div>
                <div class="d-flex align-items-baseline justify-content-between mt-4 mb-2">
                    <label class="au-label mb-0">Roles <span class="req">*</span></label>
                    <span class="au-sub">Access is all selected roles combined.</span>
                </div>
                <div class="pick-grid" id="rolePicker">
                    <?php foreach ($roles as $rid => $r): ?>
                        <?php $super_role = (int)$r['is_super'] === 1; ?>
                        <label class="pick" for="role_<?= $rid ?>">
                            <input class="form-check-input role-cb" type="checkbox" value="<?= $rid ?>" id="role_<?= $rid ?>" <?= ($super_role && !$i_am_super) ? 'disabled data-locked="1"' : '' ?>>
                            <span>
                                <span class="name d-block">
                                    <?= htmlspecialchars($r['name']) ?>
                                    <?php if ($super_role): ?><span class="tag tone-violet plain ms-1">Super</span><?php endif; ?>
                                    <?php if ((int)$r['is_active'] !== 1): ?><span class="tag tone-red plain ms-1">Inactive</span><?php endif; ?>
                                </span>
                                <span class="desc d-block"><?= htmlspecialchars($r['description'] ?? '') ?><?= ($super_role && !$i_am_super) ? ' Only a super admin can assign this role.' : '' ?></span>
                            </span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-success" id="saveUserBtn"><i class="fa-solid fa-check me-1"></i> Save</button>
            </div>
        </div>
    </div>
</div>

<!-- Individual permissions (overrides) -->
<div class="modal fade" id="permModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <div class="modal-head">
                    <span class="ic"><i class="fa-solid fa-sliders"></i></span>
                    <div>
                        <h5 class="modal-title" id="permModalTitle">Individual permissions</h5>
                        <p class="au-sub" id="permHint">Click a cell to cycle Role → Allow → Deny. <s>Struck-through</s> means granted but inactive because View isn't allowed.</p>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="p_id">
                <div class="matrix-bar">
                    <div class="legend">
                        <span><span class="ovstate inherit on"><i class="fa-solid fa-check"></i>Role</span> from a role</span>
                        <span><span class="ovstate inherit">—</span> not granted</span>
                        <span><span class="ovstate allow"><i class="fa-solid fa-plus"></i>Allow</span> added for this user</span>
                        <span><span class="ovstate deny"><i class="fa-solid fa-ban"></i>Deny</span> removed (always wins)</span>
                    </div>
                    <div id="permSummary"></div>
                </div>
                <div class="matrix-wrap"><table class="matrix" id="permMatrix"></table></div>
                <div class="mt-3" id="reasonWrap">
                    <label class="au-label">Reason for these individual permissions <span class="req">*</span></label>
                    <input type="text" class="form-control" id="p_reason" maxlength="255" placeholder="e.g. Covering billing while the accounts clerk is on leave (until 15 Oct)">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary me-auto" id="clearOverridesBtn"><i class="fa-solid fa-rotate-left me-1"></i> Reset to role access</button>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-success" id="savePermBtn"><i class="fa-solid fa-check me-1"></i> Save</button>
            </div>
        </div>
    </div>
</div>

<?php include "./plugins/footer_links.php"; ?>
<script>
$(function () {
    const SCHEMA = <?= json_encode(rbac_schema()) ?>;
    const ACTIONS = <?= json_encode(Rbac::registry()['actions']) ?>;
    const esc = s => $('<div>').text(s ?? '').html();
    const fail = (title, xhr) => Swal.fire(title, xhr.responseJSON?.message || 'Please try again.', 'error');
    const done = (r, title) => r.status === 'success'
        ? Swal.fire({ icon: 'success', title: title, text: r.message, timer: 1600, showConfirmButton: false }).then(() => location.reload())
        : Swal.fire('Not saved', r.message, 'error');

    $('#searchInput').on('input', function () {
        const q = this.value.toLowerCase().trim();
        let shown = 0;
        $('#usersTable tbody tr:not(.no-match)').each(function () {
            const hit = $(this).text().toLowerCase().includes(q);
            $(this).toggle(hit);
            shown += hit ? 1 : 0;
        });
        $('#usersTable .no-match').toggleClass('d-none', shown > 0);
    });

    // ---------- Details & roles ----------
    function openUser(u) {
        $('#u_id').val(u.id || '');
        $('#u_username').val(u.username || '');
        $('#u_email').val(u.email || '');
        $('#u_password').val('').attr('placeholder', u.id ? 'Leave blank to keep the current password' : '');
        $('#u_password_label').html(u.id ? 'New password' : 'Password <span class="req">*</span>');
        $('#u_active').prop('checked', u.id ? u.is_active == 1 : true);
        $('.role-cb').each(function () { $(this).prop('checked', (u.role_ids || []).includes(parseInt(this.value, 10))); });
        $('#userModalTitle').text(u.id ? 'Edit user: ' + u.username : 'New user');
        new bootstrap.Modal(document.getElementById('userModal')).show();
    }
    $('#newUserBtn').on('click', () => openUser({}));
    $(document).on('click', '.editBtn', function () {
        $.post('', { action: 'fetch', id: $(this).data('id') }, r => r.status === 'success' ? openUser(r.data) : Swal.fire('Error', r.message, 'error'), 'json')
            .fail(xhr => fail('Error', xhr));
    });
    $('#saveUserBtn').on('click', function () {
        const roleIds = $('.role-cb:checked').map(function () { return parseInt(this.value, 10); }).get();
        const d = { action: 'submit', id: $('#u_id').val(), username: $('#u_username').val().trim(), email: $('#u_email').val().trim(),
                    password: $('#u_password').val(), is_active: $('#u_active').is(':checked') ? '1' : '0', role_ids: JSON.stringify(roleIds) };
        if (!d.username) return Swal.fire('Username required', '', 'warning');
        if (!d.id && !d.password) return Swal.fire('Password required', 'Set a password for the new user.', 'warning');
        if (!roleIds.length) return Swal.fire('Role required', 'Give the user at least one role.', 'warning');
        $(this).prop('disabled', true);
        $.post('', d, r => done(r, 'Saved'), 'json').fail(xhr => fail('Not saved', xhr)).always(() => $('#saveUserBtn').prop('disabled', false));
    });

    // ---------- Individual permissions ----------
    let P = null; // { roleKeys:Set, overrides:{key:'ALLOW'|'DENY'}, readOnly }
    const PERM_HINT = $('#permHint').html();   // restored each time the editable view opens
    const STATES = ['', 'ALLOW', 'DENY'];
    function effective(key) {
        const [m] = key.split('.');
        const on = k => P.overrides[k] === 'DENY' ? false : (P.overrides[k] === 'ALLOW' || P.roleKeys.has(k));
        return on(key) && on(m + '.view');
    }
    function cellHtml(key) {
        const ov = P.overrides[key] || '';
        const base = P.roleKeys.has(key);
        const eff = effective(key);
        let cls = 'inherit' + (base ? ' on' : ''), text = base ? '<i class="fa-solid fa-check"></i>Role' : '—';
        if (ov === 'ALLOW') { cls = 'allow'; text = '<i class="fa-solid fa-plus"></i>Allow'; }
        if (ov === 'DENY') { cls = 'deny'; text = '<i class="fa-solid fa-ban"></i>Deny'; }
        const dropped = ov !== 'DENY' && (base || ov === 'ALLOW') && !eff;
        return `<button type="button" class="ovstate ovbtn ${cls} ${dropped ? 'dropped' : ''}" data-key="${key}" ${P.readOnly ? 'disabled' : ''}
                 title="${eff ? 'Effective: allowed' : 'Effective: not allowed'}">${text}</button>`;
    }
    function renderPerm() {
        let html = '<thead><tr><th>Module</th>' + Object.values(ACTIONS).map(l => `<th>${esc(l)}</th>`).join('') + '</tr></thead><tbody>';
        SCHEMA.forEach(g => {
            html += `<tr class="grp"><td colspan="${Object.keys(ACTIONS).length + 1}">${esc(g.label)}</td></tr>`;
            let section = null;
            g.modules.forEach(m => {
                if (m.section && m.section !== section) {
                    html += `<tr class="sec"><td colspan="${Object.keys(ACTIONS).length + 1}">${esc(m.section)}</td></tr>`;
                }
                section = m.section;
                html += `<tr class="${m.section ? 'in-sec' : ''}"><td>${esc(m.label)}</td>`;
                Object.keys(ACTIONS).forEach(a => {
                    html += m.actions.includes(a) ? `<td class="cell">${cellHtml(m.key + '.' + a)}</td>` : '<td class="cell na"></td>';
                });
                html += '</tr>';
            });
        });
        $('#permMatrix').html(html + '</tbody>');
        const allow = Object.values(P.overrides).filter(e => e === 'ALLOW').length;
        const deny = Object.values(P.overrides).filter(e => e === 'DENY').length;
        const total = $('#permMatrix .ovbtn').length;
        const eff = $('#permMatrix .ovbtn').filter(function () { return effective($(this).data('key')); }).length;
        $('#permSummary').html(`<b>${eff}</b> of ${total} allowed · <span class="ov-allow">+${allow} allow</span> · <span class="ov-deny">−${deny} deny</span>`);
    }
    $('#permMatrix').on('click', '.ovbtn', function () {
        const key = $(this).data('key');
        const next = STATES[(STATES.indexOf(P.overrides[key] || '') + 1) % STATES.length];
        if (next) P.overrides[key] = next; else delete P.overrides[key];
        renderPerm();
    });
    $(document).on('click', '.permBtn', function () {
        const readOnly = $(this).data('readonly') == 1;
        $.post('', { action: 'fetch', id: $(this).data('id') }, r => {
            if (r.status !== 'success') return Swal.fire('Error', r.message, 'error');
            const u = r.data;
            const overrides = {};
            Object.entries(u.overrides || {}).forEach(([k, o]) => overrides[k] = o.effect);
            P = { roleKeys: new Set(u.role_keys), overrides, readOnly: readOnly || u.is_super };
            $('#p_id').val(u.id);
            const reasons = [...new Set(Object.values(u.overrides || {}).map(o => o.reason).filter(Boolean))];
            $('#p_reason').val(reasons.length === 1 ? reasons[0] : '');
            $('#permModalTitle').text((P.readOnly ? 'Permissions: ' : 'Individual permissions: ') + u.username);
            $('#permHint').html(u.is_super ? 'Super admin: has every permission. Individual permissions don\'t apply.'
                : (P.readOnly ? 'Read-only view of this user\'s effective permissions.' : PERM_HINT));
            $('#reasonWrap, #savePermBtn, #clearOverridesBtn').toggle(!P.readOnly);
            $('#permModal [data-bs-dismiss="modal"].btn').text(P.readOnly ? 'Close' : 'Cancel');
            renderPerm();
            new bootstrap.Modal(document.getElementById('permModal')).show();
        }, 'json').fail(xhr => fail('Error', xhr));
    });
    $('#clearOverridesBtn').on('click', () => { P.overrides = {}; renderPerm(); });
    $('#savePermBtn').on('click', function () {
        if (Object.keys(P.overrides).length && !$('#p_reason').val().trim()) {
            return Swal.fire('Reason required', 'Say why this user needs individual permissions - it is kept in the audit log.', 'warning');
        }
        $(this).prop('disabled', true);
        $.post('', { action: 'save_overrides', id: $('#p_id').val(), overrides: JSON.stringify(P.overrides), reason: $('#p_reason').val().trim() },
            r => done(r, 'Saved'), 'json').fail(xhr => fail('Not saved', xhr)).always(() => $('#savePermBtn').prop('disabled', false));
    });

    // ---------- Activate / deactivate / delete ----------
    $(document).on('click', '.toggleBtn', function () {
        const id = $(this).data('id'), name = $(this).data('name'), active = $(this).data('active') == 1;
        Swal.fire({ title: active ? 'Deactivate user?' : 'Activate user?', icon: 'question', showCancelButton: true, reverseButtons: true,
                    html: active ? `<b>${esc(name)}</b> won't be able to sign in and loses access on their next click.` : `<b>${esc(name)}</b> will be able to sign in again.`,
                    confirmButtonText: active ? 'Deactivate' : 'Activate', confirmButtonColor: active ? '#dc3545' : '#198754' })
            .then(res => res.isConfirmed && $.post('', { action: 'toggle_active', id }, r => done(r, 'Done'), 'json').fail(xhr => fail('Not changed', xhr)));
    });
    $(document).on('click', '.deleteBtn', function () {
        const id = $(this).data('id'), name = $(this).data('name');
        Swal.fire({ title: 'Delete user?', icon: 'warning', showCancelButton: true, reverseButtons: true,
                    html: `Delete <b>${esc(name)}</b> permanently? Deactivating keeps their history and can be undone.`,
                    confirmButtonText: 'Yes, delete', confirmButtonColor: '#dc3545' })
            .then(res => res.isConfirmed && $.post('', { action: 'delete', id }, r => done(r, 'Deleted'), 'json').fail(xhr => fail('Not deleted', xhr)));
    });
});
</script>
</body>
</html>
