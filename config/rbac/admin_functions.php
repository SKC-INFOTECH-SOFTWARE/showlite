<?php
/**
 * Shared logic for the Security screens (security_roles.php, security_users.php,
 * security_audit.php): permission keys, "what would this user end up with" simulation,
 * and the guardrails every write must pass:
 *   - no privilege escalation: a non-super user can only grant permissions they hold
 *   - only a super admin can assign the super role or change a super-admin account
 *   - the last active super admin can never be deleted, deactivated or demoted
 *   - nobody can remove their own access to the screen they are using (self-lockout)
 * Permission keys are 'module.action' strings, e.g. 'wo_bill.delete'.
 */

require_once __DIR__ . '/Rbac.php';

/** Sends a JSON response and stops. */
function rbac_json($status, $message, array $extra = [])
{
    if (!headers_sent()) {
        header('Content-Type: application/json');
    }
    echo json_encode(['status' => $status, 'message' => $message] + $extra);
    exit;
}

/** Registry grouped for the permission matrix: [['key','label','modules' => [['key','label','actions']]]]. */
function rbac_schema()
{
    $reg = Rbac::registry();
    $groups = [];
    foreach ($reg['groups'] as $gkey => $glabel) {
        $groups[$gkey] = ['key' => $gkey, 'label' => $glabel, 'modules' => []];
    }
    foreach ($reg['modules'] as $key => $m) {
        $groups[$m['group']]['modules'][] = ['key' => $key, 'label' => $m['label'], 'actions' => $m['actions'],
                                             'section' => $m['section'] ?? null];
    }
    return array_values(array_filter($groups, fn($g) => $g['modules']));
}

/** Every valid 'module.action' key, in registry order. */
function rbac_all_keys()
{
    $keys = [];
    foreach (Rbac::registry()['modules'] as $m => $def) {
        foreach ($def['actions'] as $a) {
            $keys[] = "$m.$a";
        }
    }
    return $keys;
}

/**
 * Validates and normalises permission keys from the browser: drops unknown ones and adds
 * `view` for any module that has another action (view is a prerequisite).
 */
function rbac_clean_keys($keys)
{
    $valid = array_flip(rbac_all_keys());
    $out = [];
    foreach ((array)$keys as $k) {
        if (!is_string($k) || !isset($valid[$k])) {
            continue;
        }
        $out[$k] = true;
        [$m] = explode('.', $k, 2);
        $out["$m.view"] = true;
    }
    return array_keys($out);
}

/** 'module.action' => permission_id. */
function rbac_perm_ids(mysqli $conn)
{
    $map = [];
    $res = $conn->query("SELECT permission_id, module_key, action FROM rbac_permissions");
    while ($r = $res->fetch_assoc()) {
        $map[$r['module_key'] . '.' . $r['action']] = (int)$r['permission_id'];
    }
    return $map;
}

/** Permission keys granted to a role. */
function rbac_role_keys(mysqli $conn, $role_id)
{
    $stmt = $conn->prepare("SELECT CONCAT(p.module_key, '.', p.action) AS k FROM rbac_role_permissions rp
        JOIN rbac_permissions p ON p.permission_id = rp.permission_id WHERE rp.role_id = ?");
    $stmt->bind_param("i", $role_id);
    $stmt->execute();
    $keys = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'k');
    $stmt->close();
    return $keys;
}

/** Role rows keyed by role_id. */
function rbac_roles(mysqli $conn)
{
    $roles = [];
    $res = $conn->query("SELECT r.*, (SELECT COUNT(*) FROM rbac_user_roles ur WHERE ur.role_id = r.role_id) AS user_count,
            (SELECT COUNT(*) FROM rbac_role_permissions rp WHERE rp.role_id = r.role_id) AS perm_count
        FROM rbac_roles r ORDER BY r.is_super DESC, r.is_system DESC, r.name");
    while ($r = $res->fetch_assoc()) {
        $roles[(int)$r['role_id']] = $r;
    }
    return $roles;
}

/** A user's role ids and override map ['module.action' => ['effect','reason']]. */
function rbac_user_assignments(mysqli $conn, $uid)
{
    $stmt = $conn->prepare("SELECT role_id FROM rbac_user_roles WHERE user_id = ?");
    $stmt->bind_param("i", $uid);
    $stmt->execute();
    $role_ids = array_map('intval', array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'role_id'));
    $stmt->close();

    $stmt = $conn->prepare("SELECT CONCAT(p.module_key, '.', p.action) AS k, o.effect, o.reason FROM rbac_user_overrides o
        JOIN rbac_permissions p ON p.permission_id = o.permission_id WHERE o.user_id = ?");
    $stmt->bind_param("i", $uid);
    $stmt->execute();
    $overrides = [];
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $o) {
        $overrides[$o['k']] = ['effect' => $o['effect'], 'reason' => $o['reason']];
    }
    $stmt->close();
    return ['role_ids' => $role_ids, 'overrides' => $overrides];
}

/**
 * Effective permissions a user WOULD have with the given changes, using the same rules
 * as Rbac::compute(). $opts: role_ids (replace the user's roles), overrides (replace:
 * ['key' => 'ALLOW'|'DENY']), role_keys ([role_id => keys] replacing a role's grants),
 * active (bool). Returns ['super' => bool, 'active' => bool, 'keys' => [...]].
 */
function rbac_simulate(mysqli $conn, $uid, array $opts = [])
{
    $current = rbac_user_assignments($conn, $uid);
    $roles = rbac_roles($conn);
    $role_ids = $opts['role_ids'] ?? $current['role_ids'];
    $overrides = $opts['overrides'] ?? array_map(fn($o) => $o['effect'], $current['overrides']);

    if (array_key_exists('active', $opts)) {
        $active = (bool)$opts['active'];
    } else {
        $stmt = $conn->prepare("SELECT is_active FROM admin WHERE id = ?");
        $stmt->bind_param("i", $uid);
        $stmt->execute();
        $active = (int)($stmt->get_result()->fetch_assoc()['is_active'] ?? 0) === 1;
        $stmt->close();
    }
    if (!$active) {
        return ['super' => false, 'active' => false, 'keys' => []];
    }

    $granted = [];
    foreach ($role_ids as $rid) {
        if (!isset($roles[$rid]) || (int)$roles[$rid]['is_active'] !== 1) {
            continue;
        }
        if ((int)$roles[$rid]['is_super'] === 1) {
            return ['super' => true, 'active' => true, 'keys' => rbac_all_keys()];
        }
        foreach ($opts['role_keys'][$rid] ?? rbac_role_keys($conn, $rid) as $k) {
            $granted[$k] = true;
        }
    }
    foreach ($overrides as $k => $effect) {
        if ($effect === 'ALLOW') {
            $granted[$k] = true;
        }
    }
    foreach ($overrides as $k => $effect) {
        if ($effect === 'DENY') {
            unset($granted[$k]);
        }
    }
    $keys = array_values(array_filter(array_keys($granted), function ($k) use ($granted) {
        [$m] = explode('.', $k, 2);
        return isset($granted["$m.view"]);           // nothing without view
    }));
    return ['super' => false, 'active' => true, 'keys' => array_values(array_intersect(rbac_all_keys(), $keys))];
}

/** Keys the signed-in user holds (everything for a super admin). */
function rbac_actor_keys()
{
    if (Rbac::isSuper()) {
        return rbac_all_keys();
    }
    $keys = [];
    foreach (Rbac::effective() as $m => $actions) {
        foreach ($actions as $a) {
            $keys[] = "$m.$a";
        }
    }
    return $keys;
}

/** Keys in $new that weren't already in $previous and that the actor doesn't hold (escalation). */
function rbac_escalation(array $new, array $previous = [])
{
    if (Rbac::isSuper()) {
        return [];
    }
    return array_values(array_diff($new, $previous, rbac_actor_keys()));
}

/** Human list of permission keys, e.g. "W.O. Bill: delete, Client Master: add". */
function rbac_describe_keys(array $keys, $limit = 6)
{
    $parts = [];
    foreach (array_slice($keys, 0, $limit) as $k) {
        [$m, $a] = explode('.', $k, 2);
        $parts[] = Rbac::moduleLabel($m) . ": $a";
    }
    return implode(', ', $parts) . (count($keys) > $limit ? ' and ' . (count($keys) - $limit) . ' more' : '');
}

/** Ids of active users holding an active super role, optionally ignoring one user. */
function rbac_active_super_ids(mysqli $conn, $except_uid = 0)
{
    $stmt = $conn->prepare("SELECT DISTINCT a.id FROM admin a
        JOIN rbac_user_roles ur ON ur.user_id = a.id
        JOIN rbac_roles r ON r.role_id = ur.role_id AND r.is_super = 1 AND r.is_active = 1
        WHERE a.is_active = 1 AND a.id <> ?");
    $stmt->bind_param("i", $except_uid);
    $stmt->execute();
    $ids = array_map('intval', array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'id'));
    $stmt->close();
    return $ids;
}

/** True if the user currently has an active super role. */
function rbac_user_is_super(mysqli $conn, $uid)
{
    return rbac_simulate($conn, $uid, ['active' => true])['super'];
}

/**
 * Self-lockout check: would the signed-in user lose $needed_key with these changes?
 * $opts as for rbac_simulate(), applied to the actor.
 */
function rbac_locks_out_self(mysqli $conn, $needed_key, array $opts)
{
    $sim = rbac_simulate($conn, Rbac::userId(), $opts);
    return !$sim['super'] && !in_array($needed_key, $sim['keys'], true);
}
