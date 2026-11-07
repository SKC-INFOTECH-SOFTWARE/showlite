<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";
require_once "./config/rbac/admin_functions.php";

// ============================================================ AJAX: enforcement mode (super admin only)
if (isset($_POST['action']) && $_POST['action'] === 'set_mode') {
    if (!Rbac::isSuper()) {
        http_response_code(403);
        rbac_json('error', 'Only a super admin can change the enforcement mode.');
    }
    $mode = $_POST['mode'] ?? '';
    if (!in_array($mode, ['off', 'audit', 'enforce'], true)) {
        rbac_json('error', 'Unknown mode.');
    }
    $old = Rbac::mode();
    $stmt = $conn->prepare("UPDATE rbac_settings SET setting_value = ? WHERE setting_key = 'rbac_mode'");
    $stmt->bind_param("s", $mode);
    $stmt->execute();
    Rbac::audit('mode_changed', ['module' => 'security_audit', 'before' => ['rbac_mode' => $old], 'after' => ['rbac_mode' => $mode]]);
    Rbac::bumpVersion();
    rbac_json('success', "Access control is now in \"$mode\" mode.");
}

// ============================================================ AJAX: Error Log tab
$can_edit_errors = Rbac::isSuper() || Rbac::can('security_audit', 'edit');
$error_actions = ['error_details' => 'view', 'resolve' => 'edit', 'ignore' => 'edit', 'reopen' => 'edit', 'save_note' => 'edit'];
if (isset($_POST['action']) && isset($error_actions[$_POST['action']])) {
    $act = $_POST['action'];
    if ($error_actions[$act] === 'edit' && !$can_edit_errors) {
        http_response_code(403);
        rbac_json('error', "You don't have permission to manage the error log.");
    }
    $error_id = (int)($_POST['error_id'] ?? 0);
    try {
        $err = $conn->query("SELECT * FROM app_errors WHERE error_id = $error_id")->fetch_assoc();
    } catch (Throwable $t) {
        rbac_json('error', 'The error log is not set up yet.');
    }
    if (!$err) {
        rbac_json('error', 'That error is no longer in the log.');
    }
    if ($act === 'error_details') {
        $occurrences = $conn->query("SELECT event_id, created_at, page, method, uri, request_data, user_id, username, ip, trace, count_in_request, handled
            FROM app_error_events WHERE error_id = $error_id ORDER BY event_id DESC LIMIT 50")->fetch_all(MYSQLI_ASSOC);
        rbac_json('success', '', ['error' => $err, 'events' => $occurrences]);
    }
    $note = isset($_POST['note']) ? mb_substr(trim((string)$_POST['note']), 0, 500) : null;
    $me = (int)Rbac::userId();
    switch ($act) {
        case 'resolve':
            $stmt = $conn->prepare("UPDATE app_errors SET status = 'resolved', regressed = 0, resolved_by = ?, resolved_at = NOW(), note = COALESCE(?, note) WHERE error_id = ?");
            $stmt->bind_param("isi", $me, $note, $error_id);
            $new_status = 'resolved';
            break;
        case 'ignore':
            $stmt = $conn->prepare("UPDATE app_errors SET status = 'ignored', regressed = 0, resolved_by = ?, resolved_at = NOW(), note = COALESCE(?, note) WHERE error_id = ?");
            $stmt->bind_param("isi", $me, $note, $error_id);
            $new_status = 'ignored';
            break;
        case 'reopen':
            $stmt = $conn->prepare("UPDATE app_errors SET status = 'open', resolved_by = NULL, resolved_at = NULL WHERE error_id = ?");
            $stmt->bind_param("i", $error_id);
            $new_status = 'open';
            break;
        default: // save_note
            $stmt = $conn->prepare("UPDATE app_errors SET note = ? WHERE error_id = ?");
            $stmt->bind_param("si", $note, $error_id);
            $new_status = $err['status'];
    }
    $stmt->execute();
    $stmt->close();
    Rbac::audit($act === 'save_note' ? 'error_note_saved' : "error_$new_status", [
        'module' => 'security_audit', 'action' => 'edit', 'target_type' => 'error', 'target_id' => $error_id,
        'before' => ['status' => $err['status'], 'note' => $err['note'], 'error' => mb_substr($err['message'], 0, 150) . " ({$err['file']}:{$err['line']})"],
        'after'  => ['status' => $new_status, 'note' => $act === 'save_note' || $note !== null ? $note : $err['note']],
    ]);
    $done = ['resolve' => 'Marked as resolved.', 'ignore' => 'Marked as ignored.', 'reopen' => 'Reopened.', 'save_note' => 'Note saved.'];
    rbac_json('success', $done[$act]);
}

$tab = ($_GET['tab'] ?? '') === 'errors' ? 'errors' : 'access';

// ============================================================ Error Log tab data
$el_ready = true;
$el_counts = ['open' => 0, 'regressed' => 0, 'resolved' => 0, 'ignored' => 0, 'new24' => 0];
try {
    $el_counts = array_map('intval', $conn->query("SELECT COALESCE(SUM(status = 'open'), 0) AS open, COALESCE(SUM(status = 'open' AND regressed = 1), 0) AS regressed,
        COALESCE(SUM(status = 'resolved'), 0) AS resolved, COALESCE(SUM(status = 'ignored'), 0) AS ignored,
        COALESCE(SUM(first_seen >= NOW() - INTERVAL 1 DAY), 0) AS new24 FROM app_errors")->fetch_assoc());
} catch (Throwable $t) {
    $el_ready = false;                                      // migration not run yet
}
$ef = [
    'from'    => preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['efrom'] ?? '') ? $_GET['efrom'] : date('Y-m-d', strtotime('-90 days')),
    'to'      => preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['eto'] ?? '') ? $_GET['eto'] : date('Y-m-d'),
    'status'  => in_array($_GET['estatus'] ?? 'open', ['all', 'open', 'regressed', 'resolved', 'ignored'], true) ? ($_GET['estatus'] ?? 'open') : 'open',
    'level'   => in_array($_GET['elevel'] ?? '', ['fatal', 'exception', 'warning', 'notice', 'deprecated'], true) ? $_GET['elevel'] : '',
    'handled' => in_array($_GET['ehandled'] ?? '', ['handled', 'uncaught'], true) ? $_GET['ehandled'] : '',
    'q'       => mb_substr(trim((string)($_GET['q'] ?? '')), 0, 100),
];
$el_rows = [];
$el_total = 0;
$el_page = max(1, (int)($_GET['epage'] ?? 1));
$el_pages = 1;
$el_ref_missing = false;
if ($tab === 'errors' && $el_ready) {
    AppErrorLog::cleanup($conn);                            // retention: 90 days, 50 occurrences per error
    $ew = [];
    $et = '';
    $ep = [];
    if (preg_match('/^ERR-(\d+)$/i', $ef['q'], $mm)) {       // reference number: jump to that error
        $hit = $conn->query("SELECT error_id FROM app_error_events WHERE event_id = " . (int)$mm[1])->fetch_assoc();
        $ew[] = 'x.error_id = ?';
        $et .= 'i';
        $ep[] = (int)($hit['error_id'] ?? 0);
        $el_ref_missing = !$hit;
    } else {
        $ew[] = 'x.last_seen BETWEEN ? AND ?';
        $et .= 'ss';
        array_push($ep, $ef['from'] . ' 00:00:00', $ef['to'] . ' 23:59:59');
        if ($ef['status'] === 'regressed') { $ew[] = "x.status = 'open' AND x.regressed = 1"; }
        elseif ($ef['status'] !== 'all') { $ew[] = 'x.status = ?'; $et .= 's'; $ep[] = $ef['status']; }
        if ($ef['level']) { $ew[] = 'x.level = ?'; $et .= 's'; $ep[] = $ef['level']; }
        if ($ef['handled']) { $ew[] = 'EXISTS (SELECT 1 FROM app_error_events h WHERE h.error_id = x.error_id AND h.handled = ' . ($ef['handled'] === 'handled' ? 1 : 0) . ')'; }
        if ($ef['q'] !== '') {
            $ew[] = '(x.message LIKE ? OR x.file LIKE ? OR x.first_page LIKE ?)';
            $et .= 'sss';
            $like = '%' . $ef['q'] . '%';
            array_push($ep, $like, $like, $like);
        }
    }
    $ew_sql = implode(' AND ', $ew);
    $stmt = $conn->prepare("SELECT COUNT(*) AS n FROM app_errors x WHERE $ew_sql");
    $stmt->bind_param($et, ...$ep);
    $stmt->execute();
    $el_total = (int)$stmt->get_result()->fetch_assoc()['n'];
    $el_pages = max(1, (int)ceil($el_total / 50));
    $el_page = min($el_page, $el_pages);
    $el_offset = ($el_page - 1) * 50;
    $stmt = $conn->prepare("SELECT x.*, (SELECT COUNT(DISTINCT COALESCE(e.user_id, 0)) FROM app_error_events e WHERE e.error_id = x.error_id) AS users,
            (SELECT MAX(e.handled) FROM app_error_events e WHERE e.error_id = x.error_id) AS any_handled
        FROM app_errors x WHERE $ew_sql ORDER BY (x.status = 'open') DESC, x.regressed DESC, x.last_seen DESC LIMIT 50 OFFSET $el_offset");
    $stmt->bind_param($et, ...$ep);
    $stmt->execute();
    $el_rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}
// Colour tones (see .tone-* in the stylesheet): red = broken/blocked, amber = needs
// attention, green = done/added, blue = changed, violet = system, slate = neutral.
$el_level_tone = ['fatal' => 'red', 'exception' => 'red', 'warning' => 'amber', 'notice' => 'blue', 'deprecated' => 'slate'];
$el_status_tone = ['open' => 'amber', 'resolved' => 'green', 'ignored' => 'slate'];
$el_url = fn(array $over) => 'security_audit.php?' . http_build_query(array_filter(array_merge(['tab' => 'errors', 'efrom' => $ef['from'], 'eto' => $ef['to'],
    'estatus' => $ef['status'], 'elevel' => $ef['level'], 'ehandled' => $ef['handled'], 'q' => $ef['q'], 'epage' => $el_page], $over), fn($v) => $v !== '' && $v !== null));

// ============================================================ Filters
$f = [
    'user'  => isset($_GET['user']) ? (int)$_GET['user'] : 0,
    'event' => preg_replace('/[^a-z_]/', '', $_GET['event'] ?? ''),
    'module'=> preg_replace('/[^a-z_]/', '', $_GET['module'] ?? ''),
    'from'  => preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from'] ?? '') ? $_GET['from'] : date('Y-m-d', strtotime('-30 days')),
    'to'    => preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to'] ?? '') ? $_GET['to'] : date('Y-m-d'),
];
$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = 50;

$where = ['l.created_at BETWEEN ? AND ?'];
$types = 'ss';
$params = [$f['from'] . ' 00:00:00', $f['to'] . ' 23:59:59'];
if ($f['user']) { $where[] = 'l.actor_user_id = ?'; $types .= 'i'; $params[] = $f['user']; }
if ($f['event']) { $where[] = 'l.event = ?'; $types .= 's'; $params[] = $f['event']; }
if ($f['module']) { $where[] = 'l.module_key = ?'; $types .= 's'; $params[] = $f['module']; }
$where_sql = implode(' AND ', $where);

$stmt = $conn->prepare("SELECT COUNT(*) AS n FROM rbac_audit_log l WHERE $where_sql");
$stmt->bind_param($types, ...$params);
$stmt->execute();
$total = (int)$stmt->get_result()->fetch_assoc()['n'];
$pages = max(1, (int)ceil($total / $per_page));
$page = min($page, $pages);
$offset = ($page - 1) * $per_page;

$stmt = $conn->prepare("SELECT l.*, a.username FROM rbac_audit_log l LEFT JOIN admin a ON a.id = l.actor_user_id
    WHERE $where_sql ORDER BY l.id DESC LIMIT $per_page OFFSET $offset");
$stmt->bind_param($types, ...$params);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Summary tiles for the same filters.
$stmt = $conn->prepare("SELECT COUNT(*) AS total, COALESCE(SUM(l.event = 'login'), 0) AS logins,
        COALESCE(SUM(l.event LIKE 'deny%'), 0) AS denied, COALESCE(SUM(l.event LIKE 'would\\_%'), 0) AS would
    FROM rbac_audit_log l WHERE $where_sql");
$stmt->bind_param($types, ...$params);
$stmt->execute();
$al_counts = array_map('intval', $stmt->get_result()->fetch_assoc());
$al_counts['changes'] = $al_counts['total'] - $al_counts['logins'] - $al_counts['denied'] - $al_counts['would'];

// Shadow-mode review: what would have been blocked, grouped, over the same period.
$stmt = $conn->prepare("SELECT l.page, l.module_key, l.action, COUNT(*) AS n, COUNT(DISTINCT l.actor_user_id) AS users,
        GROUP_CONCAT(DISTINCT a.username ORDER BY a.username SEPARATOR ', ') AS who, MAX(l.created_at) AS last_at
    FROM rbac_audit_log l LEFT JOIN admin a ON a.id = l.actor_user_id
    WHERE l.event LIKE 'would_%' AND l.created_at BETWEEN ? AND ?
    GROUP BY l.page, l.module_key, l.action ORDER BY n DESC LIMIT 25");
$stmt->bind_param('ss', $params[0], $params[1]);
$stmt->execute();
$would = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$users = $conn->query("SELECT id, username FROM admin ORDER BY username")->fetch_all(MYSQLI_ASSOC);
$events = array_column($conn->query("SELECT DISTINCT event FROM rbac_audit_log ORDER BY event")->fetch_all(MYSQLI_ASSOC), 'event');
$mode = Rbac::mode();
$is_super = Rbac::isSuper();

// Event -> colour tone: blocked / deleted (red), would-be-blocked and reopened (amber),
// added / resolved (green), mode switch (violet), sign-ins and ignores (slate), other changes (blue).
$event_tone = function ($event) {
    if (strpos($event, 'would_') === 0 || $event === 'error_open') return 'amber';
    if (strpos($event, 'deny') === 0 || substr($event, -8) === '_deleted') return 'red';
    if (substr($event, -8) === '_created' || $event === 'error_resolved') return 'green';
    if ($event === 'mode_changed') return 'violet';
    if (in_array($event, ['login', 'logout', 'user_deactivated', 'error_ignored'], true)) return 'slate';
    return 'blue';
};
$event_label = fn($event) => ucfirst(str_replace('_', ' ', $event));
$initials = fn($name) => strtoupper(mb_substr(preg_replace('/[^a-z0-9]/i', '', (string)$name) ?: '?', 0, 2));

// "Menu › Item" labels, so e.g. Quotation › Client Master and Master › Client read apart.
$module_names = [];
foreach (rbac_schema() as $g) {
    foreach ($g['modules'] as $m) {
        $module_names[$m['key']] = $g['label'] === $m['label'] ? $m['label'] : $g['label'] . ' › ' . $m['label'];
    }
}
$module_name = fn($key) => htmlspecialchars($module_names[$key] ?? Rbac::moduleLabel($key));
$page_url = fn($p) => 'security_audit.php?' . http_build_query(array_filter($f + ['page' => $p]));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Audit Log</title>
    <?php include "./plugins/header_links.php"; ?>
    <link rel="stylesheet" href="dist/css/security.css?v=<?= filemtime(__DIR__ . '/dist/css/security.css') ?>">
</head>
<body class="layout-fixed sidebar-expand-lg sidebar-mini sec-page">
<div class="app-wrapper">
    <?php include "./includes/sidebar.php"; ?>
    <?php include "./includes/navbar.php"; ?>
    <main class="app-main">
        <div class="app-content pt-3 pb-4">
            <div class="container-fluid au">

                <!-- Tabs -->
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
                    <nav class="au-tabs" aria-label="Audit sections">
                        <a class="<?= $tab === 'access' ? 'active' : '' ?>" href="security_audit.php"><i class="fa-solid fa-user-shield"></i> Access Activity</a>
                        <a class="<?= $tab === 'errors' ? 'active' : '' ?>" href="security_audit.php?tab=errors">
                            <i class="fa-solid fa-bug"></i> Error Log
                            <?php if ($el_counts['open'] > 0): ?><span class="n" title="Open errors"><?= $el_counts['open'] ?></span><?php endif; ?>
                        </a>
                    </nav>
                    <p class="au-sub"><?= $tab === 'access' ? 'Who signed in, what they changed, and what access control blocked.' : 'PHP errors recorded by the software, grouped by where they happen.' ?></p>
                </div>

                <?php if ($tab === 'access'): ?>
                <!-- ======================= ACCESS ACTIVITY ======================= -->
                <?php
                $mode_text = [
                    'off'     => ['Off', 'fa-power-off', 'slate', 'No checks - everyone can do everything.'],
                    'audit'   => ['Audit', 'fa-eye', 'amber', 'Nothing is blocked; would-be denials are logged for review.'],
                    'enforce' => ['Enforce', 'fa-shield-halved', 'green', 'Permissions are enforced; denied requests are blocked.'],
                ];
                ?>
                <div class="au-card mb-3">
                    <div class="au-card-body">
                        <div class="d-flex align-items-baseline justify-content-between flex-wrap gap-2 mb-3">
                            <div>
                                <h6 class="au-title">Access control</h6>
                                <p class="au-sub"><?= $is_super ? 'Choose how permissions are applied across the software.' : 'Current mode (only a super admin can change it).' ?></p>
                            </div>
                        </div>
                        <div class="modes">
                            <?php foreach ($mode_text as $m => $t): ?>
                                <?php $tag = $is_super ? 'button' : 'div'; ?>
                                <<?= $tag ?> <?= $is_super ? 'type="button"' : '' ?> class="mode-opt tone-<?= $t[2] ?> <?= $is_super ? 'modeBtn' : '' ?> <?= $m === $mode ? 'active' : '' ?>"
                                    data-mode="<?= $m ?>" data-label="<?= $t[0] ?>" <?= !$is_super && $m !== $mode ? 'style="opacity:.55"' : '' ?>>
                                    <span class="ic"><i class="fa-solid <?= $t[1] ?>"></i></span>
                                    <span>
                                        <span class="name d-block"><?= $t[0] ?></span>
                                        <span class="desc d-block"><?= $t[3] ?></span>
                                    </span>
                                    <i class="fa-solid fa-circle-check check"></i>
                                </<?= $tag ?>>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <div class="tiles mb-3">
                    <?php foreach ([
                        ['Events', $al_counts['total'], 'slate', 'fa-list'],
                        ['Sign-ins', $al_counts['logins'], 'blue', 'fa-right-to-bracket'],
                        ['Changes', $al_counts['changes'], 'violet', 'fa-pen-to-square'],
                        ['Blocked', $al_counts['denied'], 'red', 'fa-ban'],
                        ['Would be blocked', $al_counts['would'], 'amber', 'fa-triangle-exclamation'],
                    ] as [$label, $n, $tone, $icon]): ?>
                        <div class="tile tone-<?= $tone ?>">
                            <span class="ic"><i class="fa-solid <?= $icon ?>"></i></span>
                            <span><span class="num d-block"><?= number_format($n) ?></span><span class="lbl"><?= $label ?></span></span>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- Filters -->
                <div class="au-card mb-3">
                    <div class="au-card-body">
                        <form method="GET" action="" id="auditFilterForm" class="filters">
                            <div class="f w6">
                                <label>Period</label>
                                <div class="range">
                                    <input type="date" name="from" class="form-control" value="<?= htmlspecialchars($f['from']) ?>">
                                    <span class="muted">–</span>
                                    <input type="date" name="to" class="form-control" value="<?= htmlspecialchars($f['to']) ?>">
                                </div>
                            </div>
                            <div class="f">
                                <label>User</label>
                                <select name="user" class="form-select">
                                    <option value="">All users</option>
                                    <?php foreach ($users as $u): ?>
                                        <option value="<?= (int)$u['id'] ?>" <?= $f['user'] === (int)$u['id'] ? 'selected' : '' ?>><?= htmlspecialchars($u['username']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="f">
                                <label>Event</label>
                                <select name="event" class="form-select">
                                    <option value="">All events</option>
                                    <?php foreach ($events as $e): ?>
                                        <option value="<?= htmlspecialchars($e) ?>" <?= $f['event'] === $e ? 'selected' : '' ?>><?= htmlspecialchars($event_label($e)) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="f w6">
                                <label>Module</label>
                                <select name="module" class="form-select">
                                    <option value="">All modules</option>
                                    <?php foreach (rbac_schema() as $g): ?>
                                        <optgroup label="<?= htmlspecialchars($g['label']) ?>">
                                            <?php foreach ($g['modules'] as $m): ?>
                                                <option value="<?= $m['key'] ?>" <?= $f['module'] === $m['key'] ? 'selected' : '' ?>><?= htmlspecialchars(($m['section'] ? $m['section'] . ' › ' : '') . $m['label']) ?></option>
                                            <?php endforeach; ?>
                                        </optgroup>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="f w6 f-actions">
                                <a href="security_audit.php" class="btn btn-au btn-au-ghost"><i class="fa-solid fa-rotate-left me-1"></i> Reset</a>
                                <button type="submit" class="btn btn-au btn-au-primary"><i class="fa-solid fa-magnifying-glass me-1"></i> Search</button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Would be blocked -->
                <?php $period = htmlspecialchars(date('d-m-Y', strtotime($f['from']))) . ' – ' . htmlspecialchars(date('d-m-Y', strtotime($f['to']))); ?>
                <?php if ($would): ?>
                    <div class="au-card warn mb-3">
                        <div class="au-card-head">
                            <div class="d-flex align-items-center gap-2">
                                <i class="fa-solid fa-triangle-exclamation" style="color:#d97706"></i>
                                <h6 class="au-title">Would be blocked in Enforce mode</h6>
                                <span class="au-count"><?= count($would) ?></span>
                            </div>
                            <span class="au-sub"><?= $period ?></span>
                        </div>
                        <div class="au-card-body pb-2">
                            <p class="au-sub mb-2">Things users did that their roles don't allow. Grant them on the Roles or Users screen, or accept that they will be blocked.</p>
                        </div>
                        <div class="table-responsive">
                            <table class="au-table">
                                <thead><tr><th>Page</th><th>Needs permission</th><th class="c">Times</th><th>Users</th><th>Last</th></tr></thead>
                                <tbody>
                                <?php foreach ($would as $w): ?>
                                    <tr>
                                        <td><span class="chip"><?= htmlspecialchars($w['page'] ?? '') ?></span></td>
                                        <td><?= $w['module_key'] ? $module_name($w['module_key']) . ' · <b>' . htmlspecialchars(ucfirst($w['action'] ?? '')) . '</b>' : '<span class="tag tone-red">Unmapped page</span>' ?></td>
                                        <td class="c count"><?= (int)$w['n'] ?></td>
                                        <td><?= htmlspecialchars($w['who'] ?? '') ?></td>
                                        <td class="when"><span class="d"><?= date('d-m-Y', strtotime($w['last_at'])) ?></span> <span class="t"><?= date('H:i', strtotime($w['last_at'])) ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php elseif ($mode === 'audit'): ?>
                    <div class="au-card mb-3 tone-green" style="border-color:#bbf7d0;background:#f0fdf4">
                        <div class="au-card-body py-2 d-flex align-items-center gap-2" style="color:#15803d">
                            <i class="fa-solid fa-circle-check"></i>
                            <span>Nothing would have been blocked in Enforce mode between <?= $period ?>.</span>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Activity log -->
                <div class="au-card">
                    <div class="au-card-head">
                        <div class="d-flex align-items-center gap-2">
                            <h6 class="au-title">Activity</h6>
                            <span class="au-count"><?= number_format($total) ?> entr<?= $total === 1 ? 'y' : 'ies' ?></span>
                        </div>
                        <?php if ($pages > 1): ?>
                            <nav><ul class="pagination pagination-sm mb-0 au-pager">
                                <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>"><a class="page-link" href="<?= htmlspecialchars($page_url($page - 1)) ?>"><i class="fa-solid fa-chevron-left"></i></a></li>
                                <li class="page-item disabled"><span class="page-link"><?= $page ?> of <?= $pages ?></span></li>
                                <li class="page-item <?= $page >= $pages ? 'disabled' : '' ?>"><a class="page-link" href="<?= htmlspecialchars($page_url($page + 1)) ?>"><i class="fa-solid fa-chevron-right"></i></a></li>
                            </ul></nav>
                        <?php endif; ?>
                    </div>
                    <div class="table-responsive">
                        <table class="au-table log-table">
                            <thead><tr><th>When</th><th>User</th><th>Event</th><th>Module · Action</th><th>Page</th><th>Target</th><th>IP</th><th></th></tr></thead>
                            <tbody>
                            <?php if (!$rows): ?><tr><td colspan="8" class="empty"><i class="fa-regular fa-folder-open"></i>No activity for these filters.</td></tr><?php endif; ?>
                            <?php foreach ($rows as $r): ?>
                                <?php $has_detail = $r['before_json'] || $r['after_json']; ?>
                                <tr>
                                    <td class="when"><span class="d d-block"><?= date('d-m-Y', strtotime($r['created_at'])) ?></span><span class="t"><?= date('H:i:s', strtotime($r['created_at'])) ?></span></td>
                                    <td>
                                        <?php if ($r['username'] !== null): ?>
                                            <span class="who"><span class="avatar"><?= htmlspecialchars($initials($r['username'])) ?></span><?= htmlspecialchars($r['username']) ?></span>
                                        <?php else: ?>
                                            <span class="muted"><?= $r['actor_user_id'] ? '#' . (int)$r['actor_user_id'] . ' (deleted)' : 'system' ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td><span class="tag tone-<?= $event_tone($r['event']) ?>"><?= htmlspecialchars($event_label($r['event'])) ?></span></td>
                                    <td><?= $r['module_key'] ? $module_name($r['module_key']) : '<span class="muted">—</span>' ?><?= $r['action'] ? ' · <b>' . htmlspecialchars(ucfirst($r['action'])) . '</b>' : '' ?></td>
                                    <td><?= $r['page'] ? '<span class="chip">' . htmlspecialchars($r['page']) . '</span>' : '' ?></td>
                                    <td><?= htmlspecialchars(trim(ucfirst($r['target_type'] ?? '') . ' ' . ($r['target_id'] ?? ''))) ?></td>
                                    <td><?= $r['ip'] ? '<span class="chip">' . htmlspecialchars($r['ip']) . '</span>' : '' ?></td>
                                    <td class="r">
                                        <?php if ($has_detail): ?>
                                            <button class="icon-btn detailBtn" type="button" aria-expanded="false" title="Show before / after"><i class="fa-solid fa-chevron-down"></i></button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php if ($has_detail): ?>
                                    <tr class="detail-row d-none"><td colspan="8">
                                        <div class="row g-3">
                                            <div class="col-md-6"><div class="detail-label">Before</div><pre class="code"><?= htmlspecialchars($r['before_json'] ? json_encode(json_decode($r['before_json']), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '—') ?></pre></div>
                                            <div class="col-md-6"><div class="detail-label">After</div><pre class="code"><?= htmlspecialchars($r['after_json'] ? json_encode(json_decode($r['after_json']), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '—') ?></pre></div>
                                        </div>
                                    </td></tr>
                                <?php endif; ?>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <?php elseif (!$el_ready): ?>
                <!-- ======================= ERROR LOG: not set up ======================= -->
                <div class="au-card" style="border-color:#fde68a;background:#fffbeb">
                    <div class="au-card-body d-flex align-items-center gap-2" style="color:#b45309">
                        <i class="fa-solid fa-triangle-exclamation"></i>
                        <span>The error log isn't set up yet. Run <code>database/migrations/2026_10_error_log.sql</code> to create its tables.</span>
                    </div>
                </div>

                <?php else: ?>
                <!-- ======================= ERROR LOG ======================= -->
                <div class="tiles mb-3">
                    <?php foreach ([
                        ['open', 'Open', $el_counts['open'], 'amber', 'fa-circle-exclamation'],
                        ['regressed', 'Regressed', $el_counts['regressed'], 'red', 'fa-rotate-left'],
                        ['resolved', 'Resolved', $el_counts['resolved'], 'green', 'fa-circle-check'],
                        ['ignored', 'Ignored', $el_counts['ignored'], 'slate', 'fa-eye-slash'],
                    ] as [$key, $label, $n, $tone, $icon]): ?>
                        <a class="tile tone-<?= $tone ?> <?= $ef['status'] === $key ? 'active' : '' ?>" href="<?= htmlspecialchars($el_url(['estatus' => $key, 'epage' => null])) ?>">
                            <span class="ic"><i class="fa-solid <?= $icon ?>"></i></span>
                            <span><span class="num d-block"><?= number_format($n) ?></span><span class="lbl"><?= $label ?></span></span>
                        </a>
                    <?php endforeach; ?>
                    <div class="tile tone-blue">
                        <span class="ic"><i class="fa-solid fa-clock"></i></span>
                        <span><span class="num d-block"><?= number_format($el_counts['new24']) ?></span><span class="lbl">New in 24 h</span></span>
                    </div>
                </div>

                <div class="au-card mb-3">
                    <div class="au-card-body">
                        <form method="GET" action="" id="errorFilterForm" class="filters">
                            <input type="hidden" name="tab" value="errors">
                            <div class="f w6">
                                <label>Last seen</label>
                                <div class="range">
                                    <input type="date" name="efrom" class="form-control" value="<?= htmlspecialchars($ef['from']) ?>">
                                    <span class="muted">–</span>
                                    <input type="date" name="eto" class="form-control" value="<?= htmlspecialchars($ef['to']) ?>">
                                </div>
                            </div>
                            <div class="f">
                                <label>Status</label>
                                <select name="estatus" class="form-select">
                                    <?php foreach (['open' => 'Open', 'regressed' => 'Regressed', 'resolved' => 'Resolved', 'ignored' => 'Ignored', 'all' => 'All'] as $k => $v): ?>
                                        <option value="<?= $k ?>" <?= $ef['status'] === $k ? 'selected' : '' ?>><?= $v ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="f">
                                <label>Level</label>
                                <select name="elevel" class="form-select">
                                    <option value="">All levels</option>
                                    <?php foreach (['fatal' => 'Fatal', 'exception' => 'Exception', 'warning' => 'Warning', 'notice' => 'Notice', 'deprecated' => 'Deprecated'] as $k => $v): ?>
                                        <option value="<?= $k ?>" <?= $ef['level'] === $k ? 'selected' : '' ?>><?= $v ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="f w9">
                                <label>Search</label>
                                <input type="text" name="q" class="form-control" value="<?= htmlspecialchars($ef['q']) ?>" placeholder="Message, file or page - or a reference like ERR-1042">
                            </div>
                            <div class="f">
                                <label>Type</label>
                                <select name="ehandled" class="form-select">
                                    <option value="">All</option>
                                    <option value="uncaught" <?= $ef['handled'] === 'uncaught' ? 'selected' : '' ?>>Uncaught (page stopped / warning)</option>
                                    <option value="handled" <?= $ef['handled'] === 'handled' ? 'selected' : '' ?>>Handled (page showed a message)</option>
                                </select>
                            </div>
                            <div class="f w9"></div>
                            <div class="f f-actions">
                                <a href="security_audit.php?tab=errors" class="btn btn-au btn-au-ghost"><i class="fa-solid fa-rotate-left me-1"></i> Reset</a>
                                <button type="submit" class="btn btn-au btn-au-primary"><i class="fa-solid fa-magnifying-glass me-1"></i> Search</button>
                            </div>
                        </form>
                    </div>
                </div>

                <?php if ($el_ref_missing): ?>
                    <div class="au-card mb-3"><div class="au-card-body py-2 au-sub">Reference <b><?= htmlspecialchars(strtoupper($ef['q'])) ?></b> isn't in the log - it doesn't exist or is older than the 90 days that are kept.</div></div>
                <?php endif; ?>

                <div class="au-card">
                    <div class="au-card-head">
                        <div class="d-flex align-items-center gap-2">
                            <h6 class="au-title">Errors</h6>
                            <span class="au-count"><?= number_format($el_total) ?> <?= $el_total === 1 ? 'error' : 'errors' ?></span>
                        </div>
                        <?php if ($el_pages > 1): ?>
                            <nav><ul class="pagination pagination-sm mb-0 au-pager">
                                <li class="page-item <?= $el_page <= 1 ? 'disabled' : '' ?>"><a class="page-link" href="<?= htmlspecialchars($el_url(['epage' => $el_page - 1])) ?>"><i class="fa-solid fa-chevron-left"></i></a></li>
                                <li class="page-item disabled"><span class="page-link"><?= $el_page ?> of <?= $el_pages ?></span></li>
                                <li class="page-item <?= $el_page >= $el_pages ? 'disabled' : '' ?>"><a class="page-link" href="<?= htmlspecialchars($el_url(['epage' => $el_page + 1])) ?>"><i class="fa-solid fa-chevron-right"></i></a></li>
                            </ul></nav>
                        <?php endif; ?>
                    </div>
                    <div class="table-responsive" style="overflow: visible;">
                        <table class="au-table" id="errorTable">
                            <thead><tr><th>Error</th><th>First page</th><th class="c">Count</th><th class="c">Users</th><th>Last seen</th><th>Status</th><th></th></tr></thead>
                            <tbody>
                            <?php if (!$el_rows): ?>
                                <tr><td colspan="7" class="empty">
                                    <?php if ($ef['status'] === 'open' && $ef['q'] === ''): ?>
                                        <i class="fa-solid fa-circle-check" style="color:#22c55e"></i>No open errors.
                                    <?php else: ?>
                                        <i class="fa-regular fa-folder-open"></i>No errors for these filters.
                                    <?php endif; ?>
                                </td></tr>
                            <?php endif; ?>
                            <?php foreach ($el_rows as $x): ?>
                                <tr data-id="<?= (int)$x['error_id'] ?>">
                                    <td style="max-width: 560px;">
                                        <span class="tag tone-<?= $el_level_tone[$x['level']] ?? 'slate' ?>"><?= ucfirst($x['level']) ?></span>
                                        <div class="el-msg" title="<?= htmlspecialchars($x['message']) ?>"><?= htmlspecialchars(mb_strimwidth($x['message'], 0, 160, '…')) ?></div>
                                        <div class="el-meta">
                                            <span class="chip"><?= htmlspecialchars($x['file']) ?><?= $x['line'] ? ':' . (int)$x['line'] : '' ?></span>
                                            <?php if ((int)$x['any_handled']): ?><span class="tag tone-slate plain">handled</span><?php endif; ?>
                                        </div>
                                    </td>
                                    <td><?= $x['first_page'] ? '<span class="chip">' . htmlspecialchars($x['first_page']) . '</span>' : '' ?></td>
                                    <td class="c count"><?= number_format((int)$x['occurrences']) ?></td>
                                    <td class="c"><?= (int)$x['users'] ?></td>
                                    <td class="when"><span class="d d-block"><?= date('d-m-Y', strtotime($x['last_seen'])) ?></span><span class="t"><?= date('H:i', strtotime($x['last_seen'])) ?></span></td>
                                    <td>
                                        <div class="d-flex flex-column align-items-start gap-1">
                                            <span class="tag tone-<?= $el_status_tone[$x['status']] ?? 'slate' ?>"><?= ucfirst($x['status']) ?></span>
                                            <?php if ((int)$x['regressed']): ?><span class="tag tone-red">Regressed</span><?php endif; ?>
                                        </div>
                                    </td>
                                    <td class="r" style="white-space:nowrap;">
                                        <button class="icon-btn elDetailBtn" type="button" aria-expanded="false" title="Details"><i class="fa-solid fa-chevron-down"></i></button>
                                        <?php if ($can_edit_errors): ?>
                                            <div class="dropdown d-inline-block">
                                                <button class="icon-btn" type="button" data-bs-toggle="dropdown" data-bs-strategy="fixed" aria-expanded="false" title="Actions"><i class="fa-solid fa-ellipsis-vertical"></i></button>
                                                <ul class="dropdown-menu dropdown-menu-end">
                                                    <?php if ($x['status'] !== 'resolved'): ?>
                                                        <li><a class="dropdown-item elAction" href="javascript:void(0);" data-act="resolve"><i class="fa-solid fa-circle-check me-2" style="color:#16a34a"></i>Mark resolved</a></li>
                                                    <?php endif; ?>
                                                    <?php if ($x['status'] !== 'ignored'): ?>
                                                        <li><a class="dropdown-item elAction" href="javascript:void(0);" data-act="ignore"><i class="fa-solid fa-eye-slash me-2" style="color:#64748b"></i>Ignore</a></li>
                                                    <?php endif; ?>
                                                    <?php if ($x['status'] !== 'open'): ?>
                                                        <li><a class="dropdown-item elAction" href="javascript:void(0);" data-act="reopen"><i class="fa-solid fa-rotate-left me-2" style="color:#d97706"></i>Reopen</a></li>
                                                    <?php endif; ?>
                                                </ul>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <tr class="detail-row d-none"><td colspan="7"><div class="el-detail au-sub">Loading…</div></td></tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <p class="au-sub mt-2">Errors are grouped: the same problem in the same place is one row, counted each time it happens. A resolved error that happens again reopens as <b>Regressed</b>. Occurrences are kept for 90 days (last 50 per error).</p>
                <?php endif; ?>
            </div>
        </div>
    </main>
    <?php include "./includes/footer.php"; ?>
</div>
<?php include "./plugins/footer_links.php"; ?>
<script>
$(function () {
    $(document).on('click', '.detailBtn', function () {
        const open = $(this).closest('tr').next('.detail-row').toggleClass('d-none').is(':visible');
        $(this).toggleClass('open', open).attr('aria-expanded', open);
    });

    // ---------- Error Log tab ----------
    const CAN_EDIT_ERRORS = <?= json_encode($can_edit_errors) ?>;
    const esc = s => $('<div>').text(s ?? '').html();
    const pretty = s => { try { return JSON.stringify(JSON.parse(s), null, 2); } catch (e) { return s; } };   // cut-off data isn't valid JSON
    const fmt = d => { const t = new Date(String(d).replace(' ', 'T')); return isNaN(t) ? esc(d) : t.toLocaleString('en-GB', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit', second: '2-digit' }).replace(',', ''); };
    function renderErrorDetail(d) {
        const e = d.error, latest = d.events[0] || {};
        let html = `<div class="row g-3">
            <div class="col-lg-6"><div class="detail-label">Message</div><pre class="code">${esc(e.message)}</pre>
                <div class="au-sub mt-2"><span class="chip">${esc(e.file)}${e.line > 0 ? ':' + e.line : ''}</span> · first seen ${fmt(e.first_seen)} · ${e.occurrences} time(s)</div></div>
            <div class="col-lg-6"><div class="detail-label">Stack trace${latest.event_id ? ' · ERR-' + latest.event_id : ''}</div><pre class="code">${esc(latest.trace || 'No trace recorded.')}</pre></div>
        </div>`;
        html += `<div class="mt-3"><div class="detail-label">Note</div>`;
        html += CAN_EDIT_ERRORS
            ? `<div class="d-flex gap-2"><input type="text" class="form-control form-control-sm elNote" style="border-radius:8px" maxlength="500" value="${esc(e.note || '')}" placeholder="e.g. Fixed in work_order_print.php - null check added">
                   <button class="btn btn-au btn-au-primary btn-sm elSaveNote" type="button" style="white-space:nowrap;">Save note</button></div>`
            : `<div class="note-help">${esc(e.note || '—')}</div>`;
        html += `</div><div class="mt-3"><div class="detail-label">Recent occurrences (${d.events.length})</div>`;
        if (!d.events.length) {
            html += '<div class="note-help">None kept (older than 90 days, or imported from the server log).</div></div>';
            return html;
        }
        html += `<div class="table-responsive au-card" style="box-shadow:none"><table class="au-table el-events"><thead><tr>
            <th>Reference</th><th>When</th><th>User</th><th>Page</th><th>Request</th><th class="c">Times</th><th>Data</th></tr></thead><tbody>`;
        d.events.forEach(ev => {
            html += `<tr><td style="white-space:nowrap"><span class="chip">ERR-${ev.event_id}</span>${+ev.handled ? ' <span class="tag tone-slate plain">handled</span>' : ''}</td>
                <td style="white-space:nowrap;">${fmt(ev.created_at)}</td>
                <td>${esc(ev.username || (ev.user_id ? '#' + ev.user_id : '—'))}</td>
                <td>${ev.page ? '<span class="chip">' + esc(ev.page) + '</span>' : ''}</td>
                <td style="word-break:break-all"><b>${esc(ev.method || '')}</b> ${esc(ev.uri || '')}</td>
                <td class="c">${ev.count_in_request}</td>
                <td>${ev.request_data ? `<details><summary class="note-help">show</summary><pre class="code mt-1">${esc(pretty(ev.request_data))}</pre></details>` : '—'}</td></tr>`;
        });
        return html + '</tbody></table></div></div>';
    }
    $(document).on('click', '.elDetailBtn', function () {
        const $row = $(this).closest('tr'), $detail = $row.next('.detail-row'), id = $row.data('id');
        const open = $detail.toggleClass('d-none').is(':visible');
        $(this).toggleClass('open', open).attr('aria-expanded', open);
        if (!open || $detail.data('loaded')) return;
        $.post('', { action: 'error_details', error_id: id }, r => {
            if (r.status !== 'success') return $detail.find('.el-detail').text(r.message);
            $detail.data('loaded', 1).find('.el-detail').removeClass('au-sub').html(renderErrorDetail(r));
        }, 'json').fail(xhr => $detail.find('.el-detail').text(xhr.responseJSON?.message || 'Could not load the details.'));
    });
    $(document).on('click', '.elSaveNote', function () {
        const $detail = $(this).closest('.detail-row'), id = $detail.prev('tr').data('id');
        $.post('', { action: 'save_note', error_id: id, note: $detail.find('.elNote').val() }, r => {
            r.status === 'success' ? Swal.fire({ icon: 'success', title: r.message, timer: 1200, showConfirmButton: false }) : Swal.fire('Not saved', r.message, 'error');
        }, 'json').fail(xhr => Swal.fire('Not saved', xhr.responseJSON?.message || 'Please try again.', 'error'));
    });
    $(document).on('click', '.elAction', function () {
        const act = $(this).data('act'), id = $(this).closest('tr').data('id');
        const titles = { resolve: 'Mark this error as resolved?', ignore: 'Ignore this error?', reopen: 'Reopen this error?' };
        const texts = { resolve: 'If it happens again it reopens automatically and is flagged Regressed.',
                        ignore: 'It stays in the log and keeps counting, but no longer shows as open.', reopen: 'It will show as open again.' };
        const colors = { resolve: '#16a34a', ignore: '#64748b', reopen: '#d97706' };
        Swal.fire({ title: titles[act], text: texts[act], icon: 'question', showCancelButton: true, reverseButtons: true,
                    input: act === 'reopen' ? undefined : 'text', inputPlaceholder: 'Note (optional), e.g. what was fixed',
                    confirmButtonText: act === 'resolve' ? 'Mark resolved' : (act === 'ignore' ? 'Ignore' : 'Reopen'), confirmButtonColor: colors[act] })
            .then(res => {
                if (!res.isConfirmed) return;
                const data = { action: act, error_id: id };
                if (res.value) data.note = res.value;
                $.post('', data, r => {
                    r.status === 'success'
                        ? Swal.fire({ icon: 'success', title: r.message, timer: 1200, showConfirmButton: false }).then(() => location.reload())
                        : Swal.fire('Not changed', r.message, 'error');
                }, 'json').fail(xhr => Swal.fire('Not changed', xhr.responseJSON?.message || 'Please try again.', 'error'));
            });
    });

    // ---------- Access control mode ----------
    const warn = {
        off: 'Everyone will be able to do everything, as before access control existed.',
        audit: 'Nothing will be blocked; would-be denials are only logged.',
        enforce: 'Users will be blocked from anything their roles don\'t allow. Review the "Would be blocked" list first.'
    };
    $('.modeBtn').on('click', function () {
        const mode = $(this).data('mode');
        if ($(this).hasClass('active')) return;
        const color = { off: '#64748b', audit: '#d97706', enforce: '#16a34a' };
        Swal.fire({ title: 'Switch to ' + $(this).data('label') + '?', text: warn[mode], icon: mode === 'enforce' ? 'warning' : 'question',
                    showCancelButton: true, reverseButtons: true, confirmButtonText: 'Switch', confirmButtonColor: color[mode] })
            .then(res => res.isConfirmed && $.post('', { action: 'set_mode', mode }, r => {
                r.status === 'success'
                    ? Swal.fire({ icon: 'success', title: 'Mode changed', text: r.message, timer: 1500, showConfirmButton: false }).then(() => location.reload())
                    : Swal.fire('Not changed', r.message, 'error');
            }, 'json').fail(xhr => Swal.fire('Not changed', xhr.responseJSON?.message || 'Please try again.', 'error')));
    });
});
</script>
</body>
</html>
