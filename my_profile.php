<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";
require_once "./config/rbac/admin_functions.php";

// The signed-in user's own profile: account details, email, password and a read-only view
// of what their roles allow. Open to every signed-in user (registry "always"); it only ever
// acts on the session's own user id.

$me = (int)Rbac::userId();

/** The signed-in user's account row. */
function mp_user(mysqli $conn, $id)
{
    $stmt = $conn->prepare("SELECT id, username, password, email, is_active, last_login_at, created_at FROM admin WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row;
}

// ============================================================ AJAX
if (isset($_POST['action'])) {
    $user = $me ? mp_user($conn, $me) : null;
    if (!$user) {
        rbac_json('error', 'Your session has ended. Please sign in again.');
    }
    try {
        if ($_POST['action'] === 'update_email') {
            $email = trim((string)($_POST['email'] ?? ''));
            if ($email !== '' && (mb_strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL))) {
                rbac_json('error', 'Enter a valid email address, or leave it empty.');
            }
            if ($email === (string)$user['email']) {
                rbac_json('error', 'That is already your email.');
            }
            $stmt = $conn->prepare("UPDATE admin SET email = ? WHERE id = ?");
            $stmt->bind_param("si", $email, $me);
            $stmt->execute();
            $_SESSION['email'] = $email;
            unset($_SESSION['user_menu']);   // header menu re-reads the new email
            Rbac::audit('profile_updated', ['module' => null, 'target_type' => 'user', 'target_id' => $me,
                'before' => ['email' => $user['email']], 'after' => ['email' => $email]]);
            rbac_json('success', 'Your email has been updated.');
        }

        if ($_POST['action'] === 'change_password') {
            $current = (string)($_POST['current'] ?? '');
            $new = (string)($_POST['new'] ?? '');
            $confirm = (string)($_POST['confirm'] ?? '');
            // Passwords are stored as entered and compared exactly, the same as login.php.
            if ($current === '' || $current !== (string)$user['password']) {
                rbac_json('error', 'Your current password is not correct.');
            }
            if (mb_strlen($new) < 6) {
                rbac_json('error', 'The new password must be at least 6 characters.');
            }
            if ($new !== $confirm) {
                rbac_json('error', 'The new password and its confirmation do not match.');
            }
            if ($new === $current) {
                rbac_json('error', 'The new password must be different from the current one.');
            }
            $stmt = $conn->prepare("UPDATE admin SET password = ? WHERE id = ?");
            $stmt->bind_param("si", $new, $me);
            $stmt->execute();
            Rbac::audit('password_changed', ['module' => null, 'target_type' => 'user', 'target_id' => $me,
                'after' => ['by' => 'self']]);
            rbac_json('success', 'Your password has been changed. Use the new one next time you sign in.');
        }
    } catch (Throwable $e) {
        app_log_exception($e);
        rbac_json('error', 'Could not save: ' . $e->getMessage());
    }
    rbac_json('error', 'Unknown action.');
}

// ============================================================ Page
$user = mp_user($conn, $me);
$rbac = Rbac::current();
$is_super = !empty($rbac['super']);
$roles = rbac_roles($conn);
$my_role_ids = rbac_user_assignments($conn, $me)['role_ids'];
$effective = Rbac::effective();
$action_labels = Rbac::registry()['actions'];
$schema = rbac_schema();
$total_modules = array_sum(array_map(fn($g) => count($g['modules']), $schema));
$my_modules = count($effective);
$initials = strtoupper(mb_substr(preg_replace('/[^a-z0-9]/i', '', (string)$user['username']) ?: '?', 0, 2));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile</title>
    <?php include "./plugins/header_links.php"; ?>
    <link rel="stylesheet" href="dist/css/security.css?v=<?= filemtime(__DIR__ . '/dist/css/security.css') ?>">
    <style>
        .profile-hero { display: flex; align-items: center; gap: 18px; flex-wrap: wrap; }
        .profile-hero .avatar.xl { width: 64px; height: 64px; font-size: 22px; }
        .profile-hero .name { font-size: 20px; font-weight: 700; color: var(--ink); }
        .facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 14px; margin-top: 16px; padding-top: 16px; border-top: 1px solid var(--line); }
        .fact .au-label { margin-bottom: 2px; }
        .fact .v { font-weight: 600; color: var(--ink); }
        .pw-wrap { position: relative; }
        .pw-wrap .form-control { padding-right: 40px; }
        .pw-eye { position: absolute; right: 6px; top: 50%; transform: translateY(-50%); border: 0; background: none; color: var(--faint); padding: 4px 8px; }
        .pw-eye:hover { color: var(--ink-2); }
        .pw-rules { font-size: 12.5px; color: var(--muted); display: flex; flex-wrap: wrap; gap: 4px 14px; margin-top: 8px; }
        .pw-rules .ok { color: #15803d; }
        .access-group { border: 1px solid var(--line); border-radius: 10px; overflow: hidden; }
        .access-group + .access-group { margin-top: 10px; }
        .access-group .g { background: var(--accent-soft); color: var(--accent-dark); font-weight: 700; font-size: 12px; text-transform: uppercase; letter-spacing: .05em; padding: 7px 12px; }
        .access-row { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 8px 12px; border-top: 1px solid var(--line-2); flex-wrap: wrap; }
        .access-row .m { color: var(--ink); font-weight: 600; font-size: 13.5px; }
        .access-row .m small { color: var(--faint); font-weight: 600; text-transform: uppercase; font-size: 10.5px; letter-spacing: .04em; margin-right: 6px; }
        .card-anchor { scroll-margin-top: 80px; }
        .au-card.flash { box-shadow: 0 0 0 3px var(--accent-soft), var(--shadow); border-color: var(--accent); transition: box-shadow .3s, border-color .3s; }
    </style>
</head>
<body class="layout-fixed sidebar-expand-lg sidebar-mini sec-page">
<div class="app-wrapper">
    <?php include "./includes/sidebar.php"; ?>
    <?php include "./includes/navbar.php"; ?>
    <main class="app-main">
        <div class="app-content pt-3 pb-4">
            <div class="container-fluid au">

                <!-- Profile -->
                <div class="au-card mb-3">
                    <div class="au-card-body">
                        <div class="profile-hero">
                            <span class="avatar xl <?= $is_super ? 'super' : '' ?>"><?= htmlspecialchars($initials) ?></span>
                            <div>
                                <div class="name"><?= htmlspecialchars($user['username']) ?></div>
                                <div class="au-sub mb-1"><?= htmlspecialchars($user['email'] ?: 'No email set') ?></div>
                                <?php foreach ($my_role_ids as $rid): if (!isset($roles[$rid])) continue; ?>
                                    <span class="role-chip <?= (int)$roles[$rid]['is_super'] === 1 ? 'super' : '' ?> <?= (int)$roles[$rid]['is_active'] !== 1 ? 'off' : '' ?>">
                                        <?php if ((int)$roles[$rid]['is_super'] === 1): ?><i class="fa-solid fa-crown"></i><?php endif; ?><?= htmlspecialchars($roles[$rid]['name']) ?>
                                    </span>
                                <?php endforeach; ?>
                                <?php if (!$my_role_ids): ?><span class="tag tone-amber">No role assigned</span><?php endif; ?>
                            </div>
                        </div>
                        <div class="facts">
                            <div class="fact"><span class="au-label">Status</span><span class="tag tone-<?= (int)$user['is_active'] === 1 ? 'green' : 'slate' ?>"><?= (int)$user['is_active'] === 1 ? 'Active' : 'Inactive' ?></span></div>
                            <div class="fact"><span class="au-label">Last sign-in</span><span class="v"><?= $user['last_login_at'] ? date('d-m-Y H:i', strtotime($user['last_login_at'])) : '—' ?></span></div>
                            <div class="fact"><span class="au-label">Member since</span><span class="v"><?= $user['created_at'] ? date('d-m-Y', strtotime($user['created_at'])) : '—' ?></span></div>
                            <div class="fact"><span class="au-label">Access</span><span class="v"><?= $is_super ? 'Everything' : "$my_modules of $total_modules modules" ?></span></div>
                        </div>
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-lg-5">
                        <!-- Account details -->
                        <div class="au-card mb-3">
                            <div class="au-card-head"><h6 class="au-title"><i class="fa-regular fa-id-card me-2" style="color:var(--accent)"></i>Account details</h6></div>
                            <div class="au-card-body">
                                <form id="emailForm" autocomplete="off">
                                    <div class="mb-3">
                                        <label class="au-label">Username</label>
                                        <input type="text" class="form-control" value="<?= htmlspecialchars($user['username']) ?>" disabled>
                                        <div class="note-help mt-1">Ask an administrator to rename your account.</div>
                                    </div>
                                    <div class="mb-3">
                                        <label class="au-label" for="mp_email">Email</label>
                                        <input type="email" class="form-control" id="mp_email" maxlength="100" value="<?= htmlspecialchars($user['email'] ?? '') ?>" data-init="<?= htmlspecialchars($user['email'] ?? '') ?>" placeholder="name@example.com">
                                    </div>
                                    <div class="d-flex justify-content-end">
                                        <button type="submit" class="btn btn-au btn-au-primary" id="saveEmailBtn" disabled><i class="fa-solid fa-check me-1"></i> Save email</button>
                                    </div>
                                </form>
                            </div>
                        </div>

                        <!-- Change password -->
                        <div class="au-card card-anchor" id="password">
                            <div class="au-card-head"><h6 class="au-title"><i class="fa-solid fa-key me-2" style="color:var(--accent)"></i>Change password</h6></div>
                            <div class="au-card-body">
                                <form id="passwordForm" autocomplete="off">
                                    <?php foreach (['current' => 'Current password', 'new' => 'New password', 'confirm' => 'Confirm new password'] as $k => $label): ?>
                                        <div class="mb-3">
                                            <label class="au-label" for="pw_<?= $k ?>"><?= $label ?></label>
                                            <div class="pw-wrap">
                                                <input type="password" class="form-control" id="pw_<?= $k ?>" autocomplete="<?= $k === 'current' ? 'current-password' : 'new-password' ?>">
                                                <button type="button" class="pw-eye" tabindex="-1" title="Show / hide"><i class="fa-regular fa-eye"></i></button>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                    <div class="pw-rules">
                                        <span id="ruleLen"><i class="fa-solid fa-circle-check"></i> At least 6 characters</span>
                                        <span id="ruleMatch"><i class="fa-solid fa-circle-check"></i> Both new entries match</span>
                                        <span id="ruleDiff"><i class="fa-solid fa-circle-check"></i> Different from current</span>
                                    </div>
                                    <div class="d-flex justify-content-end mt-3">
                                        <button type="submit" class="btn btn-au btn-au-primary" id="savePasswordBtn" disabled><i class="fa-solid fa-lock me-1"></i> Change password</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>

                    <!-- My access -->
                    <div class="col-lg-7">
                        <div class="au-card h-100">
                            <div class="au-card-head">
                                <h6 class="au-title"><i class="fa-solid fa-shield-halved me-2" style="color:var(--accent)"></i>What I can access</h6>
                                <span class="au-count"><?= $is_super ? 'Everything' : "$my_modules of $total_modules modules" ?></span>
                            </div>
                            <div class="au-card-body">
                                <?php if ($is_super): ?>
                                    <div class="note-bar tone-violet"><i class="fa-solid fa-crown mt-1"></i><span>You are a <b>Super Admin</b>: full access to everything, including users, roles and the audit log.</span></div>
                                <?php elseif (!$effective): ?>
                                    <div class="note-bar tone-amber"><i class="fa-solid fa-triangle-exclamation mt-1"></i><span>You don't have access to any module yet. Ask an administrator to give you a role.</span></div>
                                <?php else: ?>
                                    <p class="au-sub mb-3">Set by your role<?= count($my_role_ids) > 1 ? 's' : '' ?> and any individual permissions. Ask an administrator if you need more.</p>
                                    <?php foreach ($schema as $g): ?>
                                        <?php $mods = array_filter($g['modules'], fn($m) => !empty($effective[$m['key']])); if (!$mods) continue; ?>
                                        <div class="access-group">
                                            <div class="g"><?= htmlspecialchars($g['label']) ?></div>
                                            <?php foreach ($mods as $m): ?>
                                                <div class="access-row">
                                                    <span class="m"><?php if ($m['section']): ?><small><?= htmlspecialchars($m['section']) ?></small><?php endif; ?><?= htmlspecialchars($m['label']) ?></span>
                                                    <span>
                                                        <?php foreach ($action_labels as $a => $label): if (!in_array($a, $effective[$m['key']], true)) continue; ?>
                                                            <span class="tag tone-green plain"><?= htmlspecialchars($label) ?></span>
                                                        <?php endforeach; ?>
                                                    </span>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>
    <?php include "./includes/footer.php"; ?>
</div>
<?php include "./plugins/footer_links.php"; ?>
<script>
$(function () {
    const fail = (xhr) => Swal.fire('Not saved', xhr.responseJSON?.message || 'Please try again.', 'error');

    // Opened from the header menu's "Change Password": bring that card into view.
    if (location.hash === '#password') {
        const card = document.getElementById('password');
        card.scrollIntoView({ behavior: 'smooth', block: 'start' });
        card.classList.add('flash');
        setTimeout(() => card.classList.remove('flash'), 1600);
        $('#pw_current').trigger('focus');
    }

    // ---------- Email ----------
    $('#mp_email').on('input', function () {
        $('#saveEmailBtn').prop('disabled', this.value.trim() === String($(this).data('init')));
    });
    $('#emailForm').on('submit', function (e) {
        e.preventDefault();
        const $btn = $('#saveEmailBtn').prop('disabled', true);
        $.post('', { action: 'update_email', email: $('#mp_email').val().trim() }, r => {
            r.status === 'success'
                ? Swal.fire({ icon: 'success', title: 'Saved', text: r.message, timer: 1500, showConfirmButton: false }).then(() => location.reload())
                : (Swal.fire('Not saved', r.message, 'error'), $btn.prop('disabled', false));
        }, 'json').fail(xhr => { fail(xhr); $btn.prop('disabled', false); });
    });

    // ---------- Password ----------
    $('.pw-eye').on('click', function () {
        const $in = $(this).siblings('input');
        const show = $in.attr('type') === 'password';
        $in.attr('type', show ? 'text' : 'password');
        $(this).find('i').toggleClass('fa-eye', !show).toggleClass('fa-eye-slash', show);
    });
    function checkRules() {
        const cur = $('#pw_current').val(), n = $('#pw_new').val(), c = $('#pw_confirm').val();
        const len = n.length >= 6, match = n !== '' && n === c, diff = n !== '' && n !== cur;
        $('#ruleLen').toggleClass('ok', len);
        $('#ruleMatch').toggleClass('ok', match);
        $('#ruleDiff').toggleClass('ok', diff);
        $('#savePasswordBtn').prop('disabled', !(cur && len && match && diff));
    }
    $('#passwordForm input').on('input', checkRules);
    $('#passwordForm').on('submit', function (e) {
        e.preventDefault();
        const $btn = $('#savePasswordBtn').prop('disabled', true);
        $.post('', { action: 'change_password', current: $('#pw_current').val(), new: $('#pw_new').val(), confirm: $('#pw_confirm').val() }, r => {
            if (r.status === 'success') {
                $('#passwordForm')[0].reset();
                checkRules();
                Swal.fire({ icon: 'success', title: 'Password changed', text: r.message });
            } else {
                Swal.fire('Not changed', r.message, 'error');
                checkRules();
            }
        }, 'json').fail(xhr => { fail(xhr); checkRules(); });
    });
});
</script>
</body>
</html>
