<?php
/**
 * RBAC central enforcement point. Included at the end of config/session.php, so it runs
 * on every page, print/Excel page and protected endpoint after the login check:
 *
 *   1. resolve  the requested file -> module + page spec   (config/rbac/registry.php)
 *   2. infer    the action from the request                 (rbac_infer_action)
 *   3. decide   Rbac::can(module, action)
 *   4. deny     403 page or JSON {status:'error', code:403} - or, in audit mode, only log
 *
 * rbac_mode (rbac_settings): off = no checks, audit = log "would deny" but allow,
 * enforce = block. Super-admin role is never checked.
 */

require_once __DIR__ . '/Rbac.php';
require_once __DIR__ . '/ui.php';

// Functions only - config/rbac/guard.php runs the check; tools/rbac_audit.php reuses them.

/**
 * Maps the current request to one of view|add|edit|delete|print (or 'module.action'
 * from a page's explicit map). First matching rule wins.
 */
function rbac_infer_action(array $spec)
{
    $type = $spec['type'];
    if ($type === 'print') {
        return 'print';
    }

    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($method !== 'POST') {
        if ($type === 'edit') {
            return 'edit';                                      // update_*.php pages
        }
        if ($type === 'entry') {
            return 'add';                                       // create/entry forms exist only to add
        }
        if ($type === 'details' && ($_GET['edit'] ?? '') === 'true') {
            return 'edit';                                      // ?id=X&edit=true
        }
        return 'view';
    }

    $a = isset($_POST['action']) && is_string($_POST['action']) ? $_POST['action'] : null;
    if ($a !== null && isset($spec['map'][$a])) {
        return $spec['map'][$a];
    }
    if (in_array($a, ['delete', 'check_delete', 'delete_image'], true) || isset($_POST['delete'])) {
        return 'delete';
    }
    if ($a !== null && (in_array($a, ['fetch', 'view', 'get', 'list', 'search'], true) || preg_match('/^(get|fetch|check|load|search)_/', $a))) {
        return 'view';
    }
    if (in_array($a, ['insert', 'add', 'create'], true)) {
        return 'add';
    }
    if ($a === 'update') {
        return 'edit';
    }
    if (in_array($a, ['submit', 'save'], true)) {
        if ($spec['id_field']) {
            return !empty($_POST[$spec['id_field']]) ? 'edit' : 'add';
        }
        return $type === 'entry' ? 'add' : 'edit';
    }
    if ($spec['post']) {
        return $spec['post'];
    }
    if (isset($_POST['submit'])) {
        return $type === 'entry' ? 'add' : 'edit';
    }
    switch ($type) {
        case 'entry':    return 'add';
        case 'edit':
        case 'details':  return 'edit';
        case 'report':
        case 'list':
        case 'endpoint': return 'view';
        default:         return 'edit';                          // unknown write: ask for more, not less
    }
}

/** True when the caller expects JSON (AJAX / endpoints), so a deny returns JSON not HTML. */
function rbac_wants_json()
{
    $xhr = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';
    $accept = stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false;
    $endpoint = ($GLOBALS['rbac_page']['spec']['type'] ?? '') === 'endpoint';
    $ajax_action = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['action']);
    return $xhr || $accept || $endpoint || $ajax_action;
}

/**
 * Handles a failed check. Audit mode logs "would deny" once per session per
 * page/module/action and lets the request continue; enforce mode logs and stops.
 */
function rbac_deny($module, $action, $page, $event = 'deny')
{
    $mode = Rbac::mode();
    if ($mode === 'off') {
        return;
    }
    $logged_event = ($mode === 'enforce' ? '' : 'would_') . $event;
    $key = md5("$page|$module|$action|$logged_event");
    if ($mode === 'enforce' || empty($_SESSION['rbac_logged'][$key])) {
        $_SESSION['rbac_logged'][$key] = true;
        Rbac::audit($logged_event, [
            'module'      => $module,
            'action'      => $action,
            'page'        => $page,
            'target_type' => $_SERVER['REQUEST_METHOD'] ?? 'GET',
            'after'       => ['post_action' => $_POST['action'] ?? null, 'edit' => $_GET['edit'] ?? null],
        ]);
    }
    if ($mode !== 'enforce') {
        return;
    }

    $verbs = ['view' => 'view', 'add' => 'add to', 'edit' => 'edit', 'delete' => 'delete from', 'print' => 'print or export'];
    $message = $module
        ? "You don't have permission to " . ($verbs[$action] ?? $action) . ' ' . Rbac::moduleLabel($module) . '.'
        : "You don't have access to this page.";

    http_response_code(403);
    if (rbac_wants_json()) {
        if (!headers_sent()) {
            header('Content-Type: application/json');
        }
        echo json_encode(['status' => 'error', 'success' => false, 'code' => 403, 'message' => $message]);
        exit;
    }
    $rbac_message = $message;
    include __DIR__ . '/../../includes/403.php';
    exit;
}

/** Runs the check for the current request. */
function rbac_guard()
{
    $file = basename($_SERVER['PHP_SELF'] ?? '');
    $page = Rbac::resolvePage($file);
    $GLOBALS['rbac_page'] = $page;

    if (in_array($page['kind'], ['public', 'library'], true) || !Rbac::userId()) {
        return;                                    // login page / not logged in (session.php handles that)
    }
    if (Rbac::mode() === 'off' || Rbac::isSuper() || $page['kind'] === 'always') {
        return;
    }
    if ($page['kind'] === 'super_only') {
        rbac_deny(null, 'view', $file, 'deny_super_only');
        return;
    }
    if ($page['kind'] === 'unmapped') {
        rbac_deny(null, null, $file, 'deny_unmapped');   // deny by default
        return;
    }

    $spec = $page['spec'];
    $action = rbac_infer_action($spec);
    $GLOBALS['rbac_page']['action'] = $action;

    if (!empty($spec['any'])) {
        if (!Rbac::canAny($spec['any'])) {
            rbac_deny($page['module'], $action, $file);
        }
        return;
    }

    $module = $page['module'];
    if (strpos($action, '.') !== false) {
        [$module, $action] = explode('.', $action, 2);   // e.g. quotation_masters.add from a map
    }
    if (!Rbac::can($module, $action)) {
        // Opening a record with ?edit=true but no Edit right: show it in view mode instead
        // of a hard 403, when viewing is allowed.
        if (Rbac::mode() === 'enforce' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && $spec['type'] === 'details'
            && ($_GET['edit'] ?? '') === 'true' && Rbac::can($module, 'view')) {
            Rbac::audit('deny', ['module' => $module, 'action' => 'edit', 'page' => $file, 'target_type' => 'GET',
                                 'after' => ['redirected_to' => 'view mode']]);
            $query = $_GET;
            unset($query['edit']);
            $_SESSION['alert_message'] = "You don't have permission to edit " . Rbac::moduleLabel($module) . '. Showing it read-only.';
            $_SESSION['alert_type'] = 'warning';
            header('Location: ' . $file . ($query ? '?' . http_build_query($query) : ''));
            exit;
        }
        rbac_deny($module, $action, $file);
    }
}
