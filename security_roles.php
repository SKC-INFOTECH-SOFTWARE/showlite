<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";
require_once "./config/rbac/admin_functions.php";

// ============================================================ AJAX (the central guard has already
// checked security_roles view/add/edit/delete for each action; guardrails are enforced here)
if (isset($_POST['action'])) {
    $action = $_POST['action'];
    $roles = rbac_roles($conn);

    if ($action === 'fetch') {
        $rid = (int)($_POST['role_id'] ?? 0);
        if (!isset($roles[$rid])) {
            rbac_json('error', 'Role not found.');
        }
        $r = $roles[$rid];
        $keys = (int)$r['is_super'] === 1 ? rbac_all_keys() : rbac_role_keys($conn, $rid);
        rbac_json('success', '', ['data' => [
            'role_id' => $rid, 'name' => $r['name'], 'description' => $r['description'], 'role_key' => $r['role_key'],
            'is_super' => (int)$r['is_super'], 'is_system' => (int)$r['is_system'], 'is_active' => (int)$r['is_active'],
            'user_count' => (int)$r['user_count'], 'keys' => $keys,
        ]]);
    }

    if ($action === 'submit') {
        $rid = (int)($_POST['role_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $is_active = isset($_POST['is_active']) && $_POST['is_active'] === '1' ? 1 : 0;
        $keys = rbac_clean_keys(json_decode($_POST['perms'] ?? '[]', true) ?: []);

        if ($rid && !isset($roles[$rid])) {
            rbac_json('error', 'Role not found.');
        }
        if ($rid && (int)$roles[$rid]['is_super'] === 1) {
            rbac_json('error', 'The Super Admin role always has every permission and cannot be changed.');
        }
        if ($name === '' || mb_strlen($name) > 100) {
            rbac_json('error', 'Role name is required (up to 100 characters).');
        }
        foreach ($roles as $id => $r) {
            if ($id !== $rid && strcasecmp($r['name'], $name) === 0) {
                rbac_json('error', "A role named \"$name\" already exists.");
            }
        }
        $previous = $rid ? rbac_role_keys($conn, $rid) : [];
        if ($esc = rbac_escalation($keys, $previous)) {
            rbac_json('error', "You can only grant permissions you hold yourself. Not allowed: " . rbac_describe_keys($esc) . '.');
        }
        if ($rid && !$is_active && (int)$roles[$rid]['is_system'] === 1 && (int)$roles[$rid]['user_count'] > 0) {
            rbac_json('error', 'A built-in role that is assigned to users cannot be deactivated. Move its users to another role first.');
        }
        // Don't let the signed-in user remove their own access to this screen.
        if ($rid && can('security_roles', 'edit') &&
            rbac_locks_out_self($conn, 'security_roles.edit', ['role_keys' => [$rid => $is_active ? $keys : []]])) {
            rbac_json('error', 'This change would remove your own access to Roles & Permissions. Ask another administrator to make it.');
        }

        $conn->begin_transaction();
        try {
            if ($rid) {
                $stmt = $conn->prepare("UPDATE rbac_roles SET name = ?, description = ?, is_active = ? WHERE role_id = ?");
                $stmt->bind_param("ssii", $name, $description, $is_active, $rid);
                $stmt->execute();
            } else {
                $base = trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($name)), '_') ?: 'role';
                $role_key = $base;
                for ($n = 2; array_filter($roles, fn($r) => $r['role_key'] === $role_key); $n++) {
                    $role_key = "{$base}_{$n}";
                }
                $actor = Rbac::userId();
                $stmt = $conn->prepare("INSERT INTO rbac_roles (role_key, name, description, is_active, created_by) VALUES (?, ?, ?, ?, ?)");
                $stmt->bind_param("sssii", $role_key, $name, $description, $is_active, $actor);
                $stmt->execute();
                $rid = $stmt->insert_id;
            }
            $conn->query("DELETE FROM rbac_role_permissions WHERE role_id = " . (int)$rid);
            $ids = rbac_perm_ids($conn);
            $ins = $conn->prepare("INSERT INTO rbac_role_permissions (role_id, permission_id) VALUES (?, ?)");
            foreach ($keys as $k) {
                $pid = $ids[$k];
                $ins->bind_param("ii", $rid, $pid);
                $ins->execute();
            }
            $conn->commit();
        } catch (Throwable $e) {
            app_log_exception($e);
            $conn->rollback();
            rbac_json('error', 'Could not save the role: ' . $e->getMessage());
        }

        Rbac::audit($previous || isset($roles[$rid]) ? 'role_updated' : 'role_created', [
            'module' => 'security_roles', 'target_type' => 'role', 'target_id' => $rid,
            'before' => isset($roles[$rid]) ? ['name' => $roles[$rid]['name'], 'is_active' => (int)$roles[$rid]['is_active'], 'permissions' => $previous] : null,
            'after' => ['name' => $name, 'is_active' => $is_active, 'added' => array_values(array_diff($keys, $previous)),
                        'removed' => array_values(array_diff($previous, $keys))],
        ]);
        Rbac::bumpVersion();
        rbac_json('success', isset($roles[$rid]) ? 'Role updated. Changes apply to its users on their next click.' : 'Role created.');
    }

    if ($action === 'clone') {
        $rid = (int)($_POST['role_id'] ?? 0);
        if (!isset($roles[$rid]) || (int)$roles[$rid]['is_super'] === 1) {
            rbac_json('error', 'This role cannot be cloned.');
        }
        $keys = rbac_role_keys($conn, $rid);
        if ($esc = rbac_escalation($keys)) {
            rbac_json('error', "You can only create roles with permissions you hold yourself. Not allowed: " . rbac_describe_keys($esc) . '.');
        }
        $name = 'Copy of ' . $roles[$rid]['name'];
        for ($n = 2; array_filter($roles, fn($r) => strcasecmp($r['name'], $name) === 0); $n++) {
            $name = 'Copy of ' . $roles[$rid]['name'] . " ($n)";
        }
        $role_key = trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($name)), '_');
        $actor = Rbac::userId();
        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare("INSERT INTO rbac_roles (role_key, name, description, created_by) VALUES (?, ?, ?, ?)");
            $desc = $roles[$rid]['description'];
            $stmt->bind_param("sssi", $role_key, $name, $desc, $actor);
            $stmt->execute();
            $new_id = $stmt->insert_id;
            $conn->query("INSERT INTO rbac_role_permissions (role_id, permission_id)
                          SELECT $new_id, permission_id FROM rbac_role_permissions WHERE role_id = $rid");
            $conn->commit();
        } catch (Throwable $e) {
            app_log_exception($e);
            $conn->rollback();
            rbac_json('error', 'Could not clone the role: ' . $e->getMessage());
        }
        Rbac::audit('role_created', ['module' => 'security_roles', 'target_type' => 'role', 'target_id' => $new_id,
            'after' => ['name' => $name, 'cloned_from' => $roles[$rid]['name'], 'permissions' => $keys]]);
        Rbac::bumpVersion();
        rbac_json('success', "Created \"$name\". Open it to adjust its permissions.", ['role_id' => $new_id]);
    }

    if ($action === 'delete') {
        $rid = (int)($_POST['role_id'] ?? 0);
        if (!isset($roles[$rid])) {
            rbac_json('error', 'Role not found.');
        }
        $r = $roles[$rid];
        if ((int)$r['is_system'] === 1) {
            rbac_json('error', "\"{$r['name']}\" is a built-in role and cannot be deleted. You can change its permissions instead.");
        }
        if ((int)$r['user_count'] > 0) {
            rbac_json('error', "\"{$r['name']}\" is assigned to {$r['user_count']} user(s). Give them another role first.");
        }
        $before = ['name' => $r['name'], 'permissions' => rbac_role_keys($conn, $rid)];
        $stmt = $conn->prepare("DELETE FROM rbac_roles WHERE role_id = ?");
        $stmt->bind_param("i", $rid);
        $stmt->execute();
        Rbac::audit('role_deleted', ['module' => 'security_roles', 'target_type' => 'role', 'target_id' => $rid, 'before' => $before]);
        Rbac::bumpVersion();
        rbac_json('success', "Role \"{$r['name']}\" deleted.");
    }

    rbac_json('error', 'Unknown action.');
}

// ============================================================ Page
$roles = rbac_roles($conn);
$total_keys = count(rbac_all_keys());
$can_add = can('security_roles', 'add');
$can_edit = can('security_roles', 'edit');
$can_delete = can('security_roles', 'delete');
$count_builtin = count(array_filter($roles, fn($r) => (int)$r['is_system'] === 1));
$count_inactive = count(array_filter($roles, fn($r) => (int)$r['is_active'] !== 1));
$count_assigned = array_sum(array_map(fn($r) => (int)$r['user_count'], $roles));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Roles &amp; Permissions</title>
    <?php include "./plugins/header_links.php"; ?>
    <link rel="stylesheet" href="dist/css/security.css?v=<?= filemtime(__DIR__ . '/dist/css/security.css') ?>">
    <style>
        .role-name { font-weight: 700; color: var(--ink); }
        .role-desc { color: var(--ink-2); max-width: 460px; }
    </style>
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
                        <h1 class="au-h1">Roles &amp; Permissions</h1>
                        <p class="au-sub">A role is a set of permissions. Give users one or more roles on the Users screen.</p>
                    </div>
                    <div class="au-toolbar">
                        <div class="au-search">
                            <i class="fa-solid fa-magnifying-glass"></i>
                            <input type="text" id="searchInput" placeholder="Search roles...">
                        </div>
                        <?php if ($can_add): ?>
                            <button class="btn btn-success" id="newRoleBtn" style="white-space: nowrap;"><i class="fa-solid fa-plus me-1"></i> Add Role</button>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="tiles mb-3">
                    <?php foreach ([
                        ['Roles', count($roles), 'slate', 'fa-shield-halved'],
                        ['Built-in', $count_builtin, 'slate', 'fa-lock'],
                        ['Custom', count($roles) - $count_builtin, 'blue', 'fa-pen-ruler'],
                        ['Inactive', $count_inactive, 'red', 'fa-power-off'],
                        ['Role assignments', $count_assigned, 'green', 'fa-user-tag'],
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
                            <h6 class="au-title">All roles</h6>
                            <span class="au-count"><?= count($roles) ?></span>
                        </div>
                        <span class="au-sub"><?= $total_keys ?> permissions available</span>
                    </div>
                    <div class="au-scroll">
                        <table class="au-table" id="rolesTable">
                            <thead>
                                <tr>
                                    <th>Role</th>
                                    <th>Description</th>
                                    <th>Type</th>
                                    <th class="c">Users</th>
                                    <th>Permissions</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($roles as $r): ?>
                                <?php
                                $is_super = (int)$r['is_super'] === 1;
                                $count = $is_super ? $total_keys : (int)$r['perm_count'];
                                $active = (int)$r['is_active'] === 1;
                                ?>
                                <tr>
                                    <td>
                                        <div class="who">
                                            <span class="avatar lg <?= !$active ? 'off' : ($is_super ? 'super' : '') ?>"><i class="fa-solid <?= $is_super ? 'fa-crown' : 'fa-shield-halved' ?>"></i></span>
                                            <span>
                                                <span class="role-name d-block"><?= htmlspecialchars($r['name']) ?></span>
                                                <span class="chip"><?= htmlspecialchars($r['role_key']) ?></span>
                                            </span>
                                        </div>
                                    </td>
                                    <td class="role-desc"><?= htmlspecialchars($r['description'] ?? '') ?: '<span class="muted">—</span>' ?></td>
                                    <td>
                                        <?php if ($is_super): ?><span class="tag tone-violet">Super</span><?php endif; ?>
                                        <?php if ((int)$r['is_system'] === 1): ?><span class="tag tone-slate">Built-in</span><?php else: ?><span class="tag tone-blue">Custom</span><?php endif; ?>
                                        <?php if (!$active): ?><span class="tag tone-red">Inactive</span><?php endif; ?>
                                    </td>
                                    <td class="c count"><?= (int)$r['user_count'] ?></td>
                                    <td>
                                        <div class="meter <?= $is_super ? 'full' : '' ?>">
                                            <span class="bar"><i style="width:<?= round($count / max(1, $total_keys) * 100) ?>%"></i></span>
                                            <span class="val"><b><?= $count ?></b> / <?= $total_keys ?></span>
                                        </div>
                                    </td>
                                    <?php
                                    $row_id = (int)$r['role_id'];
                                    $row_name = htmlspecialchars($r['name']);
                                    $can_clone = $can_add && !$is_super;
                                    $can_del = $can_delete && (int)$r['is_system'] !== 1;
                                    ?>
                                    <td class="r actions">
                                        <div class="dropdown d-inline-block">
                                            <button class="btn btn-sm btn-light" type="button" data-bs-toggle="dropdown" data-bs-strategy="fixed" aria-expanded="false" title="Actions">
                                                <i class="fa-solid fa-ellipsis-vertical"></i>
                                            </button>
                                            <ul class="dropdown-menu dropdown-menu-end">
                                                <li>
                                                    <a class="dropdown-item openBtn" href="javascript:void(0);" data-id="<?= $row_id ?>">
                                                        <?php if ($can_edit && !$is_super): ?><i class="fa-solid fa-pen text-warning me-2"></i>Edit permissions<?php else: ?><i class="fa-solid fa-eye text-primary me-2"></i>View permissions<?php endif; ?>
                                                    </a>
                                                </li>
                                                <?php if ($can_clone): ?>
                                                    <li><a class="dropdown-item cloneBtn" href="javascript:void(0);" data-id="<?= $row_id ?>" data-name="<?= $row_name ?>"><i class="fa-solid fa-copy text-primary me-2"></i>Clone</a></li>
                                                <?php endif; ?>
                                                <?php if ($can_del): ?>
                                                    <li><hr class="dropdown-divider"></li>
                                                    <li><a class="dropdown-item danger deleteBtn" href="javascript:void(0);" data-id="<?= $row_id ?>" data-name="<?= $row_name ?>"><i class="fa-solid fa-trash text-danger me-2"></i>Delete</a></li>
                                                <?php endif; ?>
                                            </ul>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <tr class="no-match d-none"><td colspan="6" class="empty"><i class="fa-solid fa-magnifying-glass"></i>No roles match your search.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <p class="foot-note">A user's access = all their roles combined, plus any per-user allow/deny set on the Users screen (deny always wins). Changes apply on each user's next click.</p>
            </div>
        </div>
    </main>
    <?php include "./includes/footer.php"; ?>
</div>

<!-- Role editor -->
<div class="modal fade" id="roleModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <div class="modal-head">
                    <span class="ic"><i class="fa-solid fa-shield-halved"></i></span>
                    <div>
                        <h5 class="modal-title" id="roleModalTitle">Role</h5>
                        <p class="au-sub">Name the role and tick what it allows.</p>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="role_id">
                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <label class="au-label">Role name <span class="req">*</span></label>
                        <input type="text" class="form-control" id="role_name" maxlength="100">
                    </div>
                    <div class="col-md-6">
                        <label class="au-label">Description</label>
                        <input type="text" class="form-control" id="role_description" maxlength="255">
                    </div>
                    <div class="col-md-2">
                        <label class="au-label">Status</label>
                        <div class="form-check form-switch mt-2">
                            <input class="form-check-input" type="checkbox" id="role_active" checked>
                            <label class="form-check-label" for="role_active">Active</label>
                        </div>
                    </div>
                </div>
                <div id="roleNote" class="note-bar tone-blue mb-3 d-none"></div>
                <div class="matrix-bar">
                    <div id="matrixSummary"></div>
                    <div id="matrixHint">Ticking any action also ticks <b>View</b>; unticking View clears the row. Striped cells don't apply to that module.</div>
                </div>
                <div class="matrix-wrap"><table class="matrix" id="matrix"></table></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" id="closeRoleBtn" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-success" id="saveRoleBtn"><i class="fa-solid fa-check me-1"></i> Save</button>
            </div>
        </div>
    </div>
</div>

<?php include "./plugins/footer_links.php"; ?>
<script>
$(function () {
    const SCHEMA = <?= json_encode(rbac_schema()) ?>;
    const ACTIONS = <?= json_encode(Rbac::registry()['actions']) ?>;
    const CAN = { add: <?= json_encode($can_add) ?>, edit: <?= json_encode($can_edit) ?> };
    const esc = s => $('<div>').text(s ?? '').html();

    $('#searchInput').on('input', function () {
        const q = this.value.toLowerCase().trim();
        let shown = 0;
        $('#rolesTable tbody tr:not(.no-match)').each(function () {
            const hit = $(this).text().toLowerCase().includes(q);
            $(this).toggle(hit);
            shown += hit ? 1 : 0;
        });
        $('#rolesTable .no-match').toggleClass('d-none', shown > 0);
    });

    // ---------- Matrix ----------
    function buildMatrix(keys, readOnly) {
        const has = new Set(keys);
        let html = '<thead><tr><th>Module</th>';
        Object.entries(ACTIONS).forEach(([a, label]) => {
            html += `<th>${esc(label)}${readOnly ? '' : `<br><button type="button" class="col-all" data-action="${a}" title="Toggle ${esc(label)} for every module">All</button>`}</th>`;
        });
        html += `<th style="width:70px">${readOnly ? '' : 'Row'}</th></tr></thead><tbody>`;
        SCHEMA.forEach(g => {
            html += `<tr class="grp"><td colspan="${Object.keys(ACTIONS).length + 1}">${esc(g.label)}</td>`
                  + `<td class="text-center">${readOnly ? '' : `<button type="button" class="grp-all" data-group="${g.key}" title="Toggle the whole ${esc(g.label)} group">All</button>`}</td></tr>`;
            let section = null;
            g.modules.forEach(m => {
                if (m.section && m.section !== section) {
                    html += `<tr class="sec"><td colspan="${Object.keys(ACTIONS).length + 2}">${esc(m.section)}</td></tr>`;
                }
                section = m.section;
                html += `<tr data-module="${m.key}" data-group="${g.key}" class="${m.section ? 'in-sec' : ''}"><td>${esc(m.label)}</td>`;
                Object.keys(ACTIONS).forEach(a => {
                    if (!m.actions.includes(a)) { html += '<td class="cell na" title="Not available for this module"></td>'; return; }
                    const k = `${m.key}.${a}`;
                    html += `<td class="cell"><input type="checkbox" class="form-check-input" data-key="${k}" data-action="${a}" ${has.has(k) ? 'checked' : ''} ${readOnly ? 'disabled' : ''} aria-label="${esc(m.label)} ${a}"></td>`;
                });
                html += `<td class="text-center">${readOnly ? '' : `<button type="button" class="row-all" title="Toggle every action for ${esc(m.label)}">All</button>`}</td></tr>`;
            });
        });
        $('#matrix').html(html + '</tbody>');
        updateSummary();
    }
    function updateSummary() {
        const total = $('#matrix input[type=checkbox]').length;
        const on = $('#matrix input[type=checkbox]:checked').length;
        $('#matrixSummary').html(`<b>${on}</b> of ${total} permissions ticked`);
    }
    // View is the prerequisite: any action ticks View; clearing View clears the row.
    $('#matrix').on('change', 'input[type=checkbox]', function () {
        const $row = $(this).closest('tr');
        if (this.checked && $(this).data('action') !== 'view') $row.find('input[data-action=view]').prop('checked', true);
        if (!this.checked && $(this).data('action') === 'view') $row.find('input').prop('checked', false);
        updateSummary();
    });
    function toggleSet($boxes) {
        const allOn = $boxes.length && $boxes.filter(':checked').length === $boxes.length;
        $boxes.prop('checked', !allOn).each(function () {
            if (!allOn && $(this).data('action') !== 'view') $(this).closest('tr').find('input[data-action=view]').prop('checked', true);
        });
        if (allOn) $boxes.filter('[data-action=view]').closest('tr').find('input').prop('checked', false);
        updateSummary();
    }
    $('#matrix').on('click', '.row-all', function () { toggleSet($(this).closest('tr').find('input:enabled')); });
    $('#matrix').on('click', '.grp-all', function () { toggleSet($(`#matrix tr[data-group="${$(this).data('group')}"] input:enabled`)); });
    $('#matrix').on('click', '.col-all', function () { toggleSet($(`#matrix input[data-action="${$(this).data('action')}"]:enabled`)); });

    // ---------- Open / new ----------
    function openEditor(role) {
        const readOnly = !!role.is_super || !(role.role_id ? CAN.edit : CAN.add);
        $('#role_id').val(role.role_id || '');
        $('#role_name').val(role.name || '').prop('disabled', readOnly);
        $('#role_description').val(role.description || '').prop('disabled', readOnly);
        $('#role_active').prop('checked', role.is_active !== 0).prop('disabled', readOnly);
        $('#roleModalTitle').text(role.role_id ? (readOnly ? 'View Role: ' : 'Edit Role: ') + role.name : 'New Role');
        let note = '';
        if (role.is_super) note = 'Super Admin always has every permission, including Security. It cannot be edited.';
        else if (role.user_count) note = `Assigned to ${role.user_count} user(s). Changes apply to them on their next click.`;
        $('#roleNote').toggleClass('d-none', !note).text(note);
        $('#saveRoleBtn').toggle(!readOnly);
        $('#closeRoleBtn').text(readOnly ? 'Close' : 'Cancel');
        $('#matrixHint').toggle(!readOnly);
        buildMatrix(role.keys || [], readOnly);
        new bootstrap.Modal(document.getElementById('roleModal')).show();
    }
    $('#newRoleBtn').on('click', () => openEditor({ keys: [] }));
    $(document).on('click', '.openBtn', function () {
        $.post('', { action: 'fetch', role_id: $(this).data('id') }, r => {
            r.status === 'success' ? openEditor(r.data) : Swal.fire('Error', r.message, 'error');
        }, 'json').fail(xhr => Swal.fire('Error', xhr.responseJSON?.message || 'Could not load the role.', 'error'));
    });

    // ---------- Save ----------
    $('#saveRoleBtn').on('click', function () {
        const keys = $('#matrix input:checked').map(function () { return $(this).data('key'); }).get();
        const payload = {
            action: 'submit', role_id: $('#role_id').val(), name: $('#role_name').val().trim(),
            description: $('#role_description').val().trim(), is_active: $('#role_active').is(':checked') ? '1' : '0',
            perms: JSON.stringify(keys)
        };
        if (!payload.name) { Swal.fire('Role name required', 'Give the role a name.', 'warning'); return; }
        $(this).prop('disabled', true);
        $.post('', payload, r => {
            if (r.status === 'success') {
                Swal.fire({ icon: 'success', title: 'Saved', text: r.message, timer: 1600, showConfirmButton: false }).then(() => location.reload());
            } else {
                Swal.fire('Not saved', r.message, 'error');
            }
        }, 'json').fail(xhr => Swal.fire('Not saved', xhr.responseJSON?.message || 'Please try again.', 'error'))
          .always(() => $('#saveRoleBtn').prop('disabled', false));
    });

    // ---------- Clone / delete ----------
    $(document).on('click', '.cloneBtn', function () {
        $.post('', { action: 'clone', role_id: $(this).data('id') }, r => {
            if (r.status === 'success') {
                Swal.fire({ icon: 'success', title: 'Role cloned', text: r.message, timer: 1800, showConfirmButton: false }).then(() => location.reload());
            } else Swal.fire('Not cloned', r.message, 'error');
        }, 'json').fail(xhr => Swal.fire('Not cloned', xhr.responseJSON?.message || 'Please try again.', 'error'));
    });
    $(document).on('click', '.deleteBtn', function () {
        const id = $(this).data('id'), name = $(this).data('name');
        Swal.fire({ title: 'Delete role?', html: `Delete the role <b>${esc(name)}</b>? This cannot be undone.`, icon: 'warning',
                    showCancelButton: true, reverseButtons: true, confirmButtonText: 'Yes, delete', confirmButtonColor: '#dc3545' })
            .then(res => {
                if (!res.isConfirmed) return;
                $.post('', { action: 'delete', role_id: id }, r => {
                    r.status === 'success'
                        ? Swal.fire({ icon: 'success', title: 'Deleted', text: r.message, timer: 1500, showConfirmButton: false }).then(() => location.reload())
                        : Swal.fire('Not deleted', r.message, 'error');
                }, 'json').fail(xhr => Swal.fire('Not deleted', xhr.responseJSON?.message || 'Please try again.', 'error'));
            });
    });
});
</script>
</body>
</html>
