<?php
/**
 * RBAC policy engine (decision point).
 *
 *   effective = (union of the user's active roles' permissions)
 *             + ALLOW overrides
 *             - DENY overrides           (deny always wins)
 *   then: any add/edit/delete/print without view is dropped (view is a prerequisite),
 *         and anything the registry doesn't list for a module is ignored.
 *   Super role => everything. Inactive user => nothing.
 *
 * The effective set is computed once and cached in $_SESSION['rbac'] together with the
 * policy_version it was built from; every permission change bumps that version, so all
 * sessions refresh on their next request without logging out.
 *
 * Everything degrades safely before the migration has run: missing rbac_* tables mean
 * mode "off" (the app behaves exactly as before).
 */
final class Rbac
{
    private static $conn = null;
    private static $registry = null;
    private static $settings = null;

    // ------------------------------------------------------------------ infrastructure

    /** Shared DB connection: the page's $conn when present, else our own. */
    public static function conn()
    {
        if (self::$conn instanceof mysqli) {
            return self::$conn;
        }
        if (isset($GLOBALS['conn']) && $GLOBALS['conn'] instanceof mysqli) {
            return self::$conn = $GLOBALS['conn'];
        }
        // Some endpoints include session.php without db.php - open the same connection.
        self::$conn = (function () {
            require __DIR__ . '/../db.php';
            return $conn;
        })();
        return self::$conn;
    }

    public static function registry()
    {
        if (self::$registry === null) {
            self::$registry = require __DIR__ . '/registry.php';
        }
        return self::$registry;
    }

    /** All rbac_settings as key => value; empty array if the tables don't exist yet. */
    public static function settings($refresh = false)
    {
        if (self::$settings === null || $refresh) {
            self::$settings = [];
            try {
                $res = self::conn()->query("SELECT setting_key, setting_value FROM rbac_settings");
                while ($row = $res->fetch_assoc()) {
                    self::$settings[$row['setting_key']] = $row['setting_value'];
                }
            } catch (Throwable $e) {
                self::$settings = []; // not migrated yet
            }
        }
        return self::$settings;
    }

    /** off | audit | enforce. "off" until the migration has created rbac_settings. */
    public static function mode()
    {
        $mode = self::settings()['rbac_mode'] ?? 'off';
        return in_array($mode, ['off', 'audit', 'enforce'], true) ? $mode : 'off';
    }

    public static function policyVersion()
    {
        return (int)(self::settings()['policy_version'] ?? 0);
    }

    /** Increments policy_version so every cached session recomputes its permissions. */
    public static function bumpVersion()
    {
        self::conn()->query("UPDATE rbac_settings SET setting_value = CAST(setting_value AS UNSIGNED) + 1 WHERE setting_key = 'policy_version'");
        self::settings(true);
        unset($_SESSION['rbac']);
    }

    public static function userId()
    {
        return isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
    }

    // ------------------------------------------------------------------ registry helpers

    public static function moduleActions($module)
    {
        return self::registry()['modules'][$module]['actions'] ?? [];
    }

    public static function moduleLabel($module)
    {
        return self::registry()['modules'][$module]['label'] ?? $module;
    }

    /**
     * Registry entry for a PHP file: ['module' => key|null, 'spec' => normalized spec,
     * 'kind' => module|shared|public|always|super_only|library|unmapped].
     */
    public static function resolvePage($file)
    {
        $reg = self::registry();
        foreach (['public', 'always', 'super_only', 'libraries'] as $list) {
            if (in_array($file, $reg[$list], true)) {
                return ['module' => null, 'spec' => ['type' => 'list'], 'kind' => $list === 'libraries' ? 'library' : $list];
            }
        }
        foreach ($reg['modules'] as $key => $m) {
            if (isset($m['pages'][$file])) {
                return ['module' => $key, 'spec' => self::normalizeSpec($m['pages'][$file]), 'kind' => 'module'];
            }
        }
        if (isset($reg['shared'][$file])) {
            return ['module' => null, 'spec' => self::normalizeSpec($reg['shared'][$file]), 'kind' => 'shared'];
        }
        return ['module' => null, 'spec' => ['type' => 'list'], 'kind' => 'unmapped'];
    }

    public static function normalizeSpec($spec)
    {
        $spec = is_string($spec) ? ['type' => $spec] : $spec;
        return $spec + ['type' => 'list', 'id_field' => null, 'map' => [], 'post' => null, 'any' => []];
    }

    // ------------------------------------------------------------------ policy computation

    /**
     * Computes a user's effective permissions from the database.
     * Returns ['super' => bool, 'active' => bool, 'roles' => [role_key...], 'perms' => [module => [actions]]].
     */
    public static function compute($user_id)
    {
        $conn = self::conn();
        $out = ['super' => false, 'active' => true, 'roles' => [], 'perms' => []];

        $stmt = $conn->prepare("SELECT is_active FROM admin WHERE id = ?");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$user || (int)$user['is_active'] !== 1) {
            $out['active'] = false;
            return $out;
        }

        $stmt = $conn->prepare("SELECT r.role_id, r.role_key, r.is_super
            FROM rbac_user_roles ur JOIN rbac_roles r ON r.role_id = ur.role_id
            WHERE ur.user_id = ? AND r.is_active = 1");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $roles = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        $out['roles'] = array_column($roles, 'role_key');
        foreach ($roles as $r) {
            if ((int)$r['is_super'] === 1) {
                $out['super'] = true;
                return $out;
            }
        }

        $granted = [];
        if ($roles) {
            $ids = array_map('intval', array_column($roles, 'role_id'));
            $res = $conn->query("SELECT DISTINCT p.module_key, p.action
                FROM rbac_role_permissions rp JOIN rbac_permissions p ON p.permission_id = rp.permission_id
                WHERE rp.role_id IN (" . implode(',', $ids) . ")");
            while ($row = $res->fetch_assoc()) {
                $granted[$row['module_key']][$row['action']] = true;
            }
        }

        $stmt = $conn->prepare("SELECT p.module_key, p.action, o.effect
            FROM rbac_user_overrides o JOIN rbac_permissions p ON p.permission_id = o.permission_id
            WHERE o.user_id = ?");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $overrides = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        foreach ($overrides as $o) {                       // ALLOW first ...
            if ($o['effect'] === 'ALLOW') {
                $granted[$o['module_key']][$o['action']] = true;
            }
        }
        foreach ($overrides as $o) {                       // ... then DENY wins
            if ($o['effect'] === 'DENY') {
                unset($granted[$o['module_key']][$o['action']]);
            }
        }

        foreach ($granted as $module => $actions) {
            $supported = self::moduleActions($module);
            $actions = array_values(array_intersect($supported, array_keys($actions)));
            if (!in_array('view', $actions, true)) {
                $actions = [];                             // nothing without view
            }
            if ($actions) {
                $out['perms'][$module] = $actions;
            }
        }
        return $out;
    }

    /** Current user's effective permissions, from the session cache when still current. */
    public static function current()
    {
        $uid = self::userId();
        if (!$uid) {
            return ['super' => false, 'active' => false, 'roles' => [], 'perms' => []];
        }
        $version = self::policyVersion();
        $cached = $_SESSION['rbac'] ?? null;
        if (!is_array($cached) || ($cached['uid'] ?? 0) !== $uid || ($cached['v'] ?? -1) !== $version) {
            try {
                $cached = self::compute($uid) + ['uid' => $uid, 'v' => $version];
            } catch (Throwable $e) {
                // Tables missing (not migrated): behave like today - everything allowed.
                $cached = ['super' => true, 'active' => true, 'roles' => [], 'perms' => [], 'uid' => $uid, 'v' => $version];
            }
            $_SESSION['rbac'] = $cached;
        }
        return $cached;
    }

    /** Forces a recompute on the next check (e.g. right after login). */
    public static function refresh()
    {
        unset($_SESSION['rbac']);
        return self::current();
    }

    // ------------------------------------------------------------------ decisions

    public static function isSuper()
    {
        $c = self::current();
        return $c['active'] && $c['super'];
    }

    public static function can($module, $action)
    {
        $c = self::current();
        if (!$c['active']) {
            return false;
        }
        if ($c['super']) {
            return in_array($action, self::moduleActions($module), true) || !isset(self::registry()['modules'][$module]);
        }
        return in_array($action, $c['perms'][$module] ?? [], true);
    }

    /** True if the user holds any of the given 'module.action' permissions. */
    public static function canAny(array $pairs)
    {
        foreach ($pairs as $pair) {
            [$m, $a] = explode('.', $pair, 2);
            if (self::can($m, $a)) {
                return true;
            }
        }
        return false;
    }

    /** ['module' => [actions]] - what the UI and window.RBAC use. */
    public static function effective()
    {
        $c = self::current();
        if (!$c['active']) {
            return [];
        }
        if ($c['super']) {
            return array_map(fn($m) => $m['actions'], self::registry()['modules']);
        }
        return $c['perms'];
    }

    /**
     * Why a user can or can't do something - for the admin screens.
     * Returns ['allowed' => bool, 'source' => super|role|allow|deny|inactive|none|unsupported, 'roles' => [...]].
     */
    public static function explain($user_id, $module, $action)
    {
        if (!in_array($action, self::moduleActions($module), true)) {
            return ['allowed' => false, 'source' => 'unsupported', 'roles' => []];
        }
        $c = self::compute((int)$user_id);
        if (!$c['active']) {
            return ['allowed' => false, 'source' => 'inactive', 'roles' => []];
        }
        if ($c['super']) {
            return ['allowed' => true, 'source' => 'super', 'roles' => $c['roles']];
        }
        $conn = self::conn();
        $stmt = $conn->prepare("SELECT o.effect FROM rbac_user_overrides o JOIN rbac_permissions p ON p.permission_id = o.permission_id
            WHERE o.user_id = ? AND p.module_key = ? AND p.action = ?");
        $stmt->bind_param("iss", $user_id, $module, $action);
        $stmt->execute();
        $override = $stmt->get_result()->fetch_assoc()['effect'] ?? null;
        $stmt->close();

        $stmt = $conn->prepare("SELECT r.role_key FROM rbac_user_roles ur
            JOIN rbac_roles r ON r.role_id = ur.role_id AND r.is_active = 1
            JOIN rbac_role_permissions rp ON rp.role_id = r.role_id
            JOIN rbac_permissions p ON p.permission_id = rp.permission_id
            WHERE ur.user_id = ? AND p.module_key = ? AND p.action = ?");
        $stmt->bind_param("iss", $user_id, $module, $action);
        $stmt->execute();
        $via = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'role_key');
        $stmt->close();

        $allowed = in_array($action, $c['perms'][$module] ?? [], true);
        $source = $override === 'DENY' ? 'deny' : ($override === 'ALLOW' ? 'allow' : ($via ? 'role' : 'none'));
        if (!$allowed && $source !== 'deny' && ($via || $override === 'ALLOW')) {
            $source = 'needs_view'; // granted, but dropped because view isn't held
        }
        return ['allowed' => $allowed, 'source' => $source, 'roles' => $via];
    }

    // ------------------------------------------------------------------ audit

    /** Appends to rbac_audit_log. Never throws - auditing must not break a page. */
    public static function audit($event, array $data = [])
    {
        try {
            $stmt = self::conn()->prepare("INSERT INTO rbac_audit_log
                (actor_user_id, event, module_key, action, target_type, target_id, before_json, after_json, page, ip, user_agent)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $actor = self::userId() ?: null;
            $module = $data['module'] ?? null;
            $action = $data['action'] ?? null;
            $target_type = $data['target_type'] ?? null;
            $target_id = isset($data['target_id']) ? (string)$data['target_id'] : null;
            $before = isset($data['before']) ? json_encode($data['before'], JSON_UNESCAPED_UNICODE) : null;
            $after = isset($data['after']) ? json_encode($data['after'], JSON_UNESCAPED_UNICODE) : null;
            $page = $data['page'] ?? basename($_SERVER['PHP_SELF'] ?? '');
            $ip = $_SERVER['REMOTE_ADDR'] ?? null;
            $ua = isset($_SERVER['HTTP_USER_AGENT']) ? substr($_SERVER['HTTP_USER_AGENT'], 0, 255) : null;
            $stmt->bind_param("issssssssss", $actor, $event, $module, $action, $target_type, $target_id, $before, $after, $page, $ip, $ua);
            $stmt->execute();
            $stmt->close();
        } catch (Throwable $e) {
            error_log('RBAC audit failed: ' . $e->getMessage());
        }
    }
}

// ---------------------------------------------------------------------- page helpers

/** Can the current user perform $action on $module? */
function can($module, $action)
{
    return Rbac::can($module, $action);
}

/** True if the user holds any of the 'module.action' permissions. */
function rbac_can_any(array $pairs)
{
    return Rbac::canAny($pairs);
}

/**
 * Stops the request unless the user may do $action on $module (for sub-actions the
 * central guard can't infer from the URL). Honours audit mode like the guard does.
 */
function rbac_require($module, $action)
{
    if (Rbac::mode() === 'off' || Rbac::can($module, $action)) {
        return;
    }
    rbac_deny($module, $action, basename($_SERVER['PHP_SELF'] ?? ''));
}
