<?php
/**
 * RBAC maintenance tool (command line only).
 *
 *   php tools/rbac_audit.php --check    coverage report: unmapped files, stale registry entries,
 *                                       mapped pages the guard never sees (no config/session.php),
 *                                       every POST action handler and the action it is checked as
 *   php tools/rbac_audit.php --sync     copy modules/permissions from config/rbac/registry.php into
 *                                       the database; give seeded roles with no permissions their
 *                                       starting set; bump policy_version
 *   php tools/rbac_audit.php --matrix   print role x module permissions
 *   php tools/rbac_audit.php --mode=off|audit|enforce   switch enforcement mode
 *
 * Exit code 1 from --check when anything needs attention (usable as a pre-enforce gate).
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
chdir($root);
require $root . '/config/db.php';
require_once $root . '/config/rbac/Rbac.php';
require_once $root . '/config/rbac/guard_functions.php';

$args = array_slice($argv, 1);
if (!$args) {
    echo file_get_contents(__FILE__, false, null, 0, 1400) . "\n";
    exit(0);
}

$reg = Rbac::registry();
$status = 0;

foreach ($args as $arg) {
    if ($arg === '--check') {
        $status = max($status, rbac_tool_check($root, $reg));
    } elseif ($arg === '--sync') {
        rbac_tool_sync($conn, $reg);
    } elseif ($arg === '--matrix') {
        rbac_tool_matrix($conn, $reg);
    } elseif (preg_match('/^--mode=(off|audit|enforce)$/', $arg, $m)) {
        $stmt = $conn->prepare("UPDATE rbac_settings SET setting_value = ? WHERE setting_key = 'rbac_mode'");
        $stmt->bind_param("s", $m[1]);
        $stmt->execute();
        Rbac::audit('mode_changed', ['after' => ['rbac_mode' => $m[1]], 'page' => 'cli']);
        echo "rbac_mode = {$m[1]}\n";
    } else {
        fwrite(STDERR, "Unknown option: $arg\n");
        $status = 1;
    }
}
exit($status);

// =====================================================================================

function rbac_tool_check($root, array $reg)
{
    $problems = 0;
    $files = array_map('basename', glob($root . '/*.php'));
    sort($files);

    echo "== Coverage: " . count($files) . " root PHP files ==\n";
    $mapped = [];
    foreach ($reg['modules'] as $key => $m) {
        foreach (array_keys($m['pages']) as $f) {
            $mapped[$f] = $key;
        }
    }
    foreach (array_keys($reg['shared']) as $f) {
        $mapped[$f] = '(shared)';
    }
    foreach (['public', 'always', 'super_only', 'libraries'] as $list) {
        foreach ($reg[$list] as $f) {
            $mapped[$f] = "($list)";
        }
    }

    $unmapped = array_values(array_diff($files, array_keys($mapped)));
    echo "Unmapped (denied to everyone but super admin): " . ($unmapped ? implode(', ', $unmapped) : 'none') . "\n";
    $problems += count($unmapped);

    $planned = ['security_users.php', 'security_roles.php', 'security_audit.php']; // built in step 2
    $stale = array_values(array_diff(array_keys($mapped), $files, $planned));
    echo "Registry entries with no file: " . ($stale ? implode(', ', $stale) : 'none') . "\n";

    // Mapped pages that never include config/session.php -> the guard can't run for them.
    $unguarded = [];
    $empty = [];
    foreach ($files as $f) {
        $kind = Rbac::resolvePage($f)['kind'];
        if (in_array($kind, ['public', 'library'], true)) {
            continue;
        }
        $src = file_get_contents("$root/$f");
        if (trim($src) === '') {
            $empty[] = $f;                               // placeholder file: outputs nothing, nothing to protect
        } elseif (!preg_match('#config/session\.php#', $src)) {
            $unguarded[] = $f;
        }
    }
    echo "\n== Not guarded (no config/session.php include) - " . count($unguarded) . " ==\n";
    echo ($unguarded ? implode(', ', $unguarded) : 'none') . "\n";
    if ($unguarded) {
        echo "(These need `include \"./config/session.php\";` before RBAC or login can protect them.)\n";
    }
    if ($empty) {
        echo "Empty placeholder files (nothing to protect): " . implode(', ', $empty) . "\n";
    }

    // Every literal $_POST['action'] value and how the guard classifies it.
    echo "\n== POST action handlers and their checked permission ==\n";
    $unsupported = [];
    foreach ($files as $f) {
        $page = Rbac::resolvePage($f);
        if ($page['kind'] !== 'module' && $page['kind'] !== 'shared') {
            continue;
        }
        $src = file_get_contents("$root/$f");
        preg_match_all("/\\\$_POST\\['action'\\]\\s*={2,3}\\s*['\"]([\\w-]+)['\"]/", $src, $mm);
        $actions = array_unique($mm[1]);
        if (preg_match("/isset\\(\\\$_POST\\['submit'\\]\\)/", $src)) {
            $actions[] = '(submit button)';
        }
        if (preg_match("/isset\\(\\\$_POST\\['delete'\\]\\)/", $src)) {
            $actions[] = '(delete button)';
        }
        if (!$actions) {
            continue;
        }
        $parts = [];
        foreach ($actions as $a) {
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_POST = [];
            if ($a === '(submit button)') {
                $_POST['submit'] = '1';
            } elseif ($a === '(delete button)') {
                $_POST['delete'] = '1';
            } else {
                $_POST['action'] = $a;
            }
            $spec = $page['spec'];
            $inferred = rbac_infer_action($spec);
            if ($a === 'submit' && $spec['id_field']) {
                $inferred = 'add|edit';
            }
            $label = $spec['any'] ? 'any(' . implode(',', $spec['any']) . ')' : $inferred;
            $parts[] = "$a=>$label";

            foreach (explode('|', $inferred) as $one) {
                [$mod, $act] = strpos($one, '.') !== false ? explode('.', $one, 2) : [$page['module'], $one];
                if ($mod && !$spec['any'] && !in_array($act, Rbac::moduleActions($mod), true)) {
                    $unsupported[] = "$f: '$a' is checked as $mod.$act, which the module doesn't offer";
                }
            }
        }
        printf("  %-45s %s\n", "$f [" . ($page['module'] ?? 'shared') . "]", implode('  ', $parts));
    }
    $_POST = [];
    echo "\n== Handlers checked against an action their module doesn't offer ==\n";
    echo ($unsupported ? implode("\n", $unsupported) : 'none') . "\n";
    $problems += count($unsupported);

    echo "\nResult: " . ($problems ? "$problems problem(s) - fix before switching to enforce." : 'OK') . "\n";
    return $problems ? 1 : 0;
}

function rbac_tool_sync(mysqli $conn, array $reg)
{
    $conn->begin_transaction();
    try {
        // Modules
        $order = 0;
        $keys = [];
        $stmt = $conn->prepare("INSERT INTO rbac_modules (module_key, label, group_key, sort_order, actions, is_active)
            VALUES (?, ?, ?, ?, ?, 1)
            ON DUPLICATE KEY UPDATE label = VALUES(label), group_key = VALUES(group_key), sort_order = VALUES(sort_order),
                                    actions = VALUES(actions), is_active = 1");
        foreach ($reg['modules'] as $key => $m) {
            $order += 10;
            $actions = implode(',', $m['actions']);
            $stmt->bind_param("sssis", $key, $m['label'], $m['group'], $order, $actions);
            $stmt->execute();
            $keys[] = $key;
        }
        $stmt->close();
        $in = "'" . implode("','", array_map([$conn, 'real_escape_string'], $keys)) . "'";

        // Permissions: add supported ones, drop ones the registry no longer offers
        $ins = $conn->prepare("INSERT IGNORE INTO rbac_permissions (module_key, action) VALUES (?, ?)");
        $added = 0;
        foreach ($reg['modules'] as $key => $m) {
            foreach ($m['actions'] as $a) {
                $ins->bind_param("ss", $key, $a);
                $ins->execute();
                $added += $ins->affected_rows;
            }
            $keep = "'" . implode("','", $m['actions']) . "'";
            $k = $conn->real_escape_string($key);
            $conn->query("DELETE FROM rbac_permissions WHERE module_key = '$k' AND action NOT IN ($keep)");
        }
        $ins->close();

        // Split/renamed modules: copy existing grants to the new keys (once per `renamed` map),
        // then remove modules the registry no longer has (cascades to their permissions/grants).
        $remapped = rbac_tool_remap($conn, $reg['renamed'] ?? []);
        $dropped = array_column($conn->query("SELECT module_key FROM rbac_modules WHERE module_key NOT IN ($in)")->fetch_all(MYSQLI_ASSOC), 'module_key');
        $conn->query("DELETE FROM rbac_modules WHERE module_key NOT IN ($in)");

        // Starting permission sets for seeded roles that have none yet
        $perm_id = [];
        $res = $conn->query("SELECT permission_id, module_key, action FROM rbac_permissions");
        while ($r = $res->fetch_assoc()) {
            $perm_id[$r['module_key'] . '.' . $r['action']] = (int)$r['permission_id'];
        }
        $seeded = [];
        $link = $conn->prepare("INSERT IGNORE INTO rbac_role_permissions (role_id, permission_id) VALUES (?, ?)");
        foreach ($reg['role_templates'] as $role_key => $template) {
            $role = $conn->query("SELECT r.role_id, COUNT(rp.permission_id) AS n FROM rbac_roles r
                LEFT JOIN rbac_role_permissions rp ON rp.role_id = r.role_id
                WHERE r.role_key = '" . $conn->real_escape_string($role_key) . "' GROUP BY r.role_id")->fetch_assoc();
            if (!$role || (int)$role['n'] > 0) {
                continue;
            }
            $rid = (int)$role['role_id'];
            foreach ($template as $module => $actions) {
                foreach ($actions as $a) {
                    if (isset($perm_id["$module.$a"])) {
                        $pid = $perm_id["$module.$a"];
                        $link->bind_param("ii", $rid, $pid);
                        $link->execute();
                    }
                }
            }
            $seeded[] = $role_key;
        }
        $link->close();

        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        fwrite(STDERR, "Sync failed: " . $e->getMessage() . "\n");
        exit(1);
    }
    Rbac::bumpVersion();
    if ($remapped) {
        Rbac::audit('registry_remapped', ['after' => $remapped + ['dropped_modules' => $dropped], 'page' => 'cli']);
        echo "Moved {$remapped['role_grants']} role grant(s) and {$remapped['overrides']} user override(s) to the new modules.\n";
    }
    Rbac::audit('registry_synced', ['after' => ['modules' => count($keys), 'new_permissions' => $added, 'seeded_roles' => $seeded,
                                                 'dropped_modules' => $dropped], 'page' => 'cli']);
    echo "Synced " . count($keys) . " modules, $added new permission(s)" . ($seeded ? '; seeded roles: ' . implode(', ', $seeded) : '')
        . ($dropped ? '; removed old modules: ' . implode(', ', $dropped) : '') . ".\n";
}

/**
 * Copies role grants and user overrides from each old module key to the keys that replaced
 * it (same action, only where the new module offers it). Runs once per distinct `renamed`
 * map - recorded in rbac_settings - so a later sync never re-grants what an admin removed.
 * Returns counts, or null when there was nothing to do.
 */
function rbac_tool_remap(mysqli $conn, array $renamed)
{
    if (!$renamed) {
        return null;
    }
    $sig = md5(json_encode($renamed));
    $done = $conn->query("SELECT setting_value FROM rbac_settings WHERE setting_key = 'registry_renamed'")->fetch_assoc();
    if (($done['setting_value'] ?? '') === $sig) {
        return null;
    }
    $perm_id = [];
    $res = $conn->query("SELECT permission_id, module_key, action FROM rbac_permissions");
    while ($r = $res->fetch_assoc()) {
        $perm_id[$r['module_key'] . '.' . $r['action']] = (int)$r['permission_id'];
    }
    $grant = $conn->prepare("INSERT IGNORE INTO rbac_role_permissions (role_id, permission_id) VALUES (?, ?)");
    $override = $conn->prepare("INSERT IGNORE INTO rbac_user_overrides (user_id, permission_id, effect, reason, granted_by) VALUES (?, ?, ?, ?, ?)");
    $counts = ['role_grants' => 0, 'overrides' => 0];
    foreach ($renamed as $old => $targets) {
        $o = $conn->real_escape_string($old);
        $grants = $conn->query("SELECT rp.role_id, p.action FROM rbac_role_permissions rp
            JOIN rbac_permissions p ON p.permission_id = rp.permission_id WHERE p.module_key = '$o'")->fetch_all(MYSQLI_ASSOC);
        $overrides = $conn->query("SELECT o.user_id, p.action, o.effect, o.reason, o.granted_by FROM rbac_user_overrides o
            JOIN rbac_permissions p ON p.permission_id = o.permission_id WHERE p.module_key = '$o'")->fetch_all(MYSQLI_ASSOC);
        foreach ($targets as $target) {
            if ($target === $old) {
                continue;                                   // grants on the kept key stay as they are
            }
            foreach ($grants as $g) {
                if (isset($perm_id["$target.{$g['action']}"])) {
                    $rid = (int)$g['role_id'];
                    $pid = $perm_id["$target.{$g['action']}"];
                    $grant->bind_param("ii", $rid, $pid);
                    $grant->execute();
                    $counts['role_grants'] += $grant->affected_rows;
                }
            }
            foreach ($overrides as $ov) {
                if (isset($perm_id["$target.{$ov['action']}"])) {
                    $uid = (int)$ov['user_id'];
                    $pid = $perm_id["$target.{$ov['action']}"];
                    $by = $ov['granted_by'] === null ? null : (int)$ov['granted_by'];
                    $override->bind_param("iissi", $uid, $pid, $ov['effect'], $ov['reason'], $by);
                    $override->execute();
                    $counts['overrides'] += $override->affected_rows;
                }
            }
        }
    }
    $grant->close();
    $override->close();
    $stmt = $conn->prepare("INSERT INTO rbac_settings (setting_key, setting_value) VALUES ('registry_renamed', ?)
        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
    $stmt->bind_param("s", $sig);
    $stmt->execute();
    $stmt->close();
    return $counts;
}

function rbac_tool_matrix(mysqli $conn, array $reg)
{
    $roles = $conn->query("SELECT role_id, role_key, is_super FROM rbac_roles ORDER BY role_id")->fetch_all(MYSQLI_ASSOC);
    $grants = [];
    $res = $conn->query("SELECT rp.role_id, p.module_key, p.action FROM rbac_role_permissions rp JOIN rbac_permissions p ON p.permission_id = rp.permission_id");
    while ($r = $res->fetch_assoc()) {
        $grants[$r['role_id']][$r['module_key']][] = $r['action'];
    }
    $short = ['view' => 'V', 'add' => 'A', 'edit' => 'E', 'delete' => 'D', 'print' => 'P'];
    printf("%-24s", 'module');
    foreach ($roles as $r) {
        printf(" %-12s", $r['role_key']);
    }
    echo "\n";
    foreach ($reg['modules'] as $key => $m) {
        printf("%-24s", $key);
        foreach ($roles as $r) {
            $acts = (int)$r['is_super'] ? $m['actions'] : ($grants[$r['role_id']][$key] ?? []);
            $cell = '';
            foreach ($short as $a => $s) {
                $cell .= in_array($a, $acts, true) ? $s : (in_array($a, $m['actions'], true) ? '.' : ' ');
            }
            printf(" %-12s", $cell);
        }
        echo "\n";
    }
    echo "V=view A=add E=edit D=delete P=print  .=not granted  blank=not offered by the module\n";
}
