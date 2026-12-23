<?php
require 'config.php';
require_admin();
$pdo = db();
$id  = (int) ($_GET['id'] ?? 0);

// ---- Detect which columns exist ----
$cols      = $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
$hasEmail  = in_array('email',         $cols, true);
$hasPhone  = in_array('phone',         $cols, true);
$hasActive = in_array('is_active',     $cols, true);

// ---- Default form values ----
$u = [
    'full_name'    => '',
    'username'     => '',
    'email'        => '',
    'phone'        => '',
    'role'         => 'staff',
    'is_active'    => 1,
    'password_hash'=> '',
];

if ($id) {
    $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) { exit(__('order_not_found')); }
    $u = array_merge($u, $row);
}

$allRoles = [
    ['name' => 'admin', 'display_name' => 'Administrator'],
    ['name' => 'staff', 'display_name' => 'Staff'],
];

$error    = '';
$pwError  = '';   // separate error for the reset-password sub-form
$pwDone   = false;

// ================================================================
//  POST: Reset password (edit mode only)
// ================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reset_pw_submit']) && $id) {
    verify_csrf();

    // Guard: cannot reset own or another admin's password from here
    if ($id === current_user_id()) {
        flash(__('reset_pw_self_denied'), 'warning');
        redirect('user_form.php?id=' . $id);
    }
    if (($u['role'] ?? '') === 'admin') {
        flash(__('reset_pw_admin_denied'), 'error');
        redirect('user_form.php?id=' . $id);
    }

    $newPw  = trim($_POST['rp_new']     ?? '');
    $newPw2 = trim($_POST['rp_confirm'] ?? '');

    if (mb_strlen($newPw) < 6) {
        $pwError = __('reset_pw_too_short');
    } elseif ($newPw !== $newPw2) {
        $pwError = __('reset_pw_mismatch');
    } else {
        $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($newPw, PASSWORD_BCRYPT), $id]);

        // Activity log (best-effort)
        try {
            if ($pdo->query("SHOW TABLES LIKE 'user_activity_logs'")->fetchColumn()) {
                $pdo->prepare(
                    'INSERT INTO user_activity_logs (user_id, action, ip_address, created_at)
                     VALUES (?, ?, ?, NOW())'
                )->execute([
                    current_user_id(),
                    'reset_password:target_id=' . $id . ':name=' . ($u['full_name'] ?? ''),
                    $_SERVER['REMOTE_ADDR'] ?? null,
                ]);
            }
        } catch (Throwable $ex) {}

        $pwDone = true;
        flash(__('reset_pw_success', ['name' => $u['full_name'] ?? '']), 'success');
        redirect('user_form.php?id=' . $id . '&pw_reset=1');
    }
}

// ================================================================
//  POST: Save account info
// ================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['reset_pw_submit'])) {
    verify_csrf();

    $data = [
        'full_name' => trim($_POST['full_name'] ?? ''),
        'username'  => trim($_POST['username']  ?? ''),
        'email'     => trim($_POST['email']      ?? ''),
        'phone'     => trim($_POST['phone']      ?? ''),
        'role'      => trim($_POST['role']       ?? 'staff'),
        'is_active' => !empty($_POST['is_active']) ? 1 : 0,
    ];
    // Password only collected for new-user creation
    $pw  = $id ? '' : trim($_POST['password']  ?? '');
    $pw2 = $id ? '' : trim($_POST['password2'] ?? '');

    if (mb_strlen($data['full_name']) < 2) {
        $error = __('fullname_required');
    } elseif (mb_strlen($data['username']) < 3) {
        $error = __('username_min3');
    } elseif (!in_array($data['role'], ['admin', 'staff'], true)) {
        $error = __('role_must_be');
    } elseif ($hasEmail && $data['email'] !== '' && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
        $error = __('valid_email_err');
    } elseif ($id === 0 && mb_strlen($pw) < 6) {
        $error = __('pw_min6_err');
    } elseif ($pw !== '' && $pw !== $pw2) {
        $error = __('pw_mismatch_err');
    } else {
        $dup = $pdo->prepare('SELECT id FROM users WHERE username = ? AND id <> ?');
        $dup->execute([$data['username'], $id]);
        if ($dup->fetch()) { $error = __('username_taken_err'); }
    }

    if (!$error) {
        if ($id) {
            $set  = ['full_name=?', 'username=?', 'role=?'];
            $vals = [$data['full_name'], $data['username'], $data['role']];
            if ($hasEmail)  { $set[] = 'email=?';     $vals[] = $data['email']  ?: null; }
            if ($hasPhone)  { $set[] = 'phone=?';     $vals[] = $data['phone']  ?: null; }
            if ($hasActive) { $set[] = 'is_active=?'; $vals[] = $data['is_active']; }
            $vals[] = $id;
            $pdo->prepare('UPDATE users SET ' . implode(', ', $set) . ' WHERE id=?')->execute($vals);
            flash(__('user_updated_ok'));
        } else {
            $cols2 = ['full_name', 'username', 'role', 'password_hash'];
            $vals2 = [$data['full_name'], $data['username'], $data['role'], password_hash($pw, PASSWORD_BCRYPT)];
            if ($hasEmail)  { $cols2[] = 'email';     $vals2[] = $data['email']  ?: null; }
            if ($hasPhone)  { $cols2[] = 'phone';     $vals2[] = $data['phone']  ?: null; }
            if ($hasActive) { $cols2[] = 'is_active'; $vals2[] = $data['is_active']; }
            $ph = implode(', ', array_fill(0, count($cols2), '?'));
            $pdo->prepare('INSERT INTO users (' . implode(', ', $cols2) . ") VALUES ($ph)")->execute($vals2);
            flash(__('user_created_ok'));
        }
        redirect('users.php');
    }

    $u = array_merge($u, $data);
}

$pwJustReset = isset($_GET['pw_reset']);
page_header($id ? __('edit_user_title') : __('add_user_title'));
?>

<style>
/* ---- Reset Password card ---- */
.rp-card {
    border: 1.5px solid var(--border);
    border-radius: var(--radius-md);
    overflow: hidden;
    margin-top: 4px;
}
.rp-trigger {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 13px 16px;
    background: var(--white);
    cursor: pointer;
    user-select: none;
    gap: 10px;
    transition: background var(--transition);
}
.rp-trigger:hover { background: var(--bg); }
.rp-trigger-left {
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 13.5px;
    font-weight: 600;
    color: var(--text-primary);
}
.rp-trigger-left svg { width:16px;height:16px;color:var(--primary);flex-shrink:0; }
.rp-chevron {
    width:20px;height:20px;color:var(--text-muted);
    transition: transform .25s ease;
    flex-shrink:0;
}
.rp-chevron.open { transform: rotate(180deg); }
.rp-body {
    overflow: hidden;
    max-height: 0;
    transition: max-height .3s ease, opacity .2s ease;
    opacity: 0;
    background: var(--bg);
    border-top: 1px solid var(--border);
}
.rp-body.open {
    max-height: 500px;
    opacity: 1;
}
.rp-inner {
    padding: 20px 18px 18px;
}

/* Input wrap with eye toggle */
.rp-field {
    margin-bottom: 14px;
}
.rp-field label {
    display: block;
    font-size: 12px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: .04em;
    color: var(--text-secondary);
    margin-bottom: 5px;
}
.rp-input-wrap {
    position: relative;
}
.rp-input-wrap input {
    width: 100%;
    padding: 10px 36px 10px 36px;
    border: 1.5px solid var(--border);
    border-radius: var(--radius-sm);
    font-size: 14px;
    background: var(--white);
    box-sizing: border-box;
    transition: border-color .2s, box-shadow .2s;
}
.rp-input-wrap input:focus {
    border-color: var(--primary);
    box-shadow: 0 0 0 3px rgba(23,105,245,.1);
    outline: none;
}
.rp-input-wrap .rp-icon {
    position: absolute;
    left: 10px; top: 50%; transform: translateY(-50%);
    color: var(--text-muted); pointer-events: none;
    display: flex;
}
.rp-input-wrap .rp-icon svg { width:15px;height:15px; }
.rp-eye {
    position: absolute;
    right: 10px; top: 50%; transform: translateY(-50%);
    background: none; border: none; cursor: pointer;
    color: var(--text-muted); padding: 2px; display: flex;
    transition: color var(--transition);
}
.rp-eye:hover { color: var(--primary); }
.rp-eye svg { width:15px;height:15px; }

/* Strength bar */
.rp-strength { margin-top: 7px; }
.rp-strength-bar-wrap { height:4px;border-radius:3px;background:var(--border);overflow:hidden; }
.rp-strength-bar { height:100%;border-radius:3px;width:0;transition:width .3s,background .3s; }
.rp-strength-lbl { font-size:11.5px;font-weight:600;margin-top:4px;min-height:16px;color:var(--text-muted); }

/* Match row */
.rp-match {
    display: flex; align-items: center; gap:5px;
    font-size:12.5px;font-weight:600;min-height:18px;margin-top:5px;
}
.rp-match.ok  { color:var(--success); }
.rp-match.err { color:var(--danger);  }
.rp-match svg { width:14px;height:14px; }

/* Checklist */
.rp-checks {
    list-style:none;
    display:grid;grid-template-columns:1fr 1fr;
    gap:4px 10px;margin:10px 0 0;
}
.rp-checks li {
    font-size:12px;color:var(--text-muted);
    display:flex;align-items:center;gap:5px;
    transition:color .2s;
}
.rp-checks li svg { width:12px;height:12px;flex-shrink:0;opacity:.35; }
.rp-checks li.met { color:var(--success); }
.rp-checks li.met svg { opacity:1; }

/* Success banner */
.rp-success-banner {
    display:flex;align-items:center;gap:10px;
    padding:12px 14px;border-radius:var(--radius-sm);
    background:var(--success-light);color:#065F46;
    font-size:13px;font-weight:500;
}
.rp-success-banner svg { width:16px;height:16px;flex-shrink:0; }
</style>

<!-- ============================================================
     PAGE HEADER
     ============================================================ -->
<div class="page-header">
    <div>
        <div class="page-title"><?= $id ? _e('edit_user_title') : _e('add_user_title') ?></div>
        <div class="page-subtitle">
            <?= $id ? _e('edit_user_sub') : _e('add_user_sub') ?>
            <?php if (!$hasEmail || !$hasActive): ?>
                &nbsp;<span class="badge warning" style="background:var(--warning-light);color:#92400E;font-size:11px">
                    <?= _e('mig_pending_badge') ?>
                </span>
            <?php endif; ?>
        </div>
    </div>
    <a class="btn" href="users.php"><?= _e('back_to_users_lnk') ?></a>
</div>

<?php if (!$hasEmail || !$hasActive): ?>
<div class="alert warning" style="display:flex;align-items:center;gap:12px">
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:18px;height:18px;flex-shrink:0"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
    <span><?= _e('mig_warning_msg') ?> <a href="run_migration.php"><strong><?= _e('run_mig_link') ?></strong></a>.</span>
</div>
<?php endif; ?>

<?php if ($error): ?>
    <div class="alert error"><?= e($error) ?></div>
<?php endif; ?>

<!-- ============================================================
     ACCOUNT INFO FORM
     ============================================================ -->
<form method="post" class="form panel narrow">
    <?= csrf_field() ?>

    <div class="row">
        <label><?= _e('full_name_field') ?> <span style="color:var(--danger)">*</span>
            <input type="text" name="full_name" required maxlength="100"
                   value="<?= e($u['full_name']) ?>" placeholder="<?= _e('full_name_ph2') ?>">
        </label>
        <label><?= _e('username_field2') ?> <span style="color:var(--danger)">*</span>
            <input type="text" name="username" required maxlength="40"
                   value="<?= e($u['username']) ?>" placeholder="<?= _e('username_ph') ?>">
        </label>
    </div>

    <?php if ($hasEmail || $hasPhone): ?>
    <div class="row">
        <?php if ($hasEmail): ?>
        <label><?= _e('email_field') ?>
            <input type="email" name="email" maxlength="120"
                   value="<?= e($u['email'] ?? '') ?>" placeholder="<?= _e('email_ph') ?>">
        </label>
        <?php endif; ?>
        <?php if ($hasPhone): ?>
        <label><?= _e('phone_field2') ?>
            <input type="text" name="phone" maxlength="30"
                   value="<?= e($u['phone'] ?? '') ?>" placeholder="<?= _e('phone_ph') ?>">
        </label>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="row">
        <label><?= _e('role_field') ?> <span style="color:var(--danger)">*</span>
            <select name="role">
                <?php foreach ($allRoles as $r): ?>
                    <option value="<?= e($r['name']) ?>"
                        <?= ($u['role'] ?? 'staff') === $r['name'] ? 'selected' : '' ?>>
                        <?= e($r['name'] === 'admin' ? __('admin_opt') : __('staff_opt')) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <?php if ($hasActive): ?>
        <label class="check" style="margin-top:22px">
            <input type="checkbox" name="is_active" value="1"
                   <?= ($u['is_active'] ?? 1) ? 'checked' : '' ?>>
            <?= _e('account_active_check') ?>
        </label>
        <?php endif; ?>
    </div>

    <hr style="border:none;border-top:1px solid var(--border);margin:8px 0 16px">

    <?php if (!$id): ?>
    <!-- NEW USER: show create-password fields inline -->
    <div class="row">
        <label><?= _e('password_field') ?> <span style="color:var(--danger)">*</span>
            <div class="input-wrap">
                <input type="password" name="password" id="pw1" minlength="6" required
                       placeholder="<?= _e('min_6_ph') ?>" autocomplete="new-password">
                <button type="button" class="input-eye" onclick="togglePw('pw1',this)"
                        aria-label="<?= _e('password') ?>"><?= icon('eye') ?></button>
            </div>
        </label>
        <label><?= _e('confirm_pw_field') ?> <span style="color:var(--danger)">*</span>
            <div class="input-wrap">
                <input type="password" name="password2" id="pw2" required
                       placeholder="<?= _e('repeat_pw_ph') ?>" autocomplete="new-password">
                <button type="button" class="input-eye" onclick="togglePw('pw2',this)"
                        aria-label="<?= _e('password') ?>"><?= icon('eye') ?></button>
            </div>
        </label>
    </div>
    <?php endif; ?>

    <div style="display:flex;gap:8px;margin-top:4px">
        <button class="btn primary" type="submit">
            <?= icon('check-circle') ?>
            <?= $id ? _e('save_changes_btn2') : _e('create_user_btn') ?>
        </button>
        <a class="btn" href="users.php"><?= _e('cancel_btn3') ?></a>
    </div>
</form>

<?php if ($id): ?>
<!-- ============================================================
     RESET PASSWORD CARD  (edit mode only)
     ============================================================ -->
<div class="panel narrow" style="margin-top:20px;padding:0;overflow:hidden">

    <!-- Trigger row -->
    <div class="rp-trigger" id="rpTrigger" onclick="toggleRpCard()"
         aria-expanded="false" aria-controls="rpBody" role="button" tabindex="0"
         onkeydown="if(event.key==='Enter'||event.key===' ')toggleRpCard()">
        <div class="rp-trigger-left">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
            </svg>
            <?= _e('reset_password') ?>
        </div>
        <div style="display:flex;align-items:center;gap:10px">
            <?php if ($pwJustReset): ?>
            <span class="badge ready" style="font-size:11px">✓ <?= _e('reset_pw_success', ['name' => '']) ?></span>
            <?php endif; ?>
            <svg class="rp-chevron" id="rpChevron" xmlns="http://www.w3.org/2000/svg"
                 viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"
                 stroke-linecap="round" stroke-linejoin="round">
                <polyline points="6 9 12 15 18 9"/>
            </svg>
        </div>
    </div>

    <!-- Expandable body -->
    <div class="rp-body" id="rpBody">
        <div class="rp-inner">

            <?php if ($pwError): ?>
            <div style="padding:10px 12px;background:var(--danger-light);border:1px solid #FECACA;
                        border-radius:8px;color:#991B1B;font-size:13px;margin-bottom:14px">
                <?= e($pwError) ?>
            </div>
            <?php endif; ?>

            <?php if ($pwJustReset): ?>
            <div class="rp-success-banner" style="margin-bottom:16px">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>
                </svg>
                <?= e(__('reset_pw_success', ['name' => $u['full_name']])) ?>
            </div>
            <?php endif; ?>

            <p style="font-size:13px;color:var(--text-secondary);margin:0 0 16px">
                <?= _e('reset_pw_subtitle') ?>
                <?php if (($u['role'] ?? '') === 'admin' || $id === current_user_id()): ?>
                    <span style="color:var(--warning);font-weight:600">
                        — <?= ($id === current_user_id()) ? _e('reset_pw_self_denied') : _e('reset_pw_admin_denied') ?>
                    </span>
                <?php endif; ?>
            </p>

            <?php $canReset = (($u['role'] ?? '') !== 'admin' && $id !== current_user_id()); ?>

            <?php if ($canReset): ?>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="reset_pw_submit" value="1">

                <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px">

                    <!-- New password -->
                    <div class="rp-field">
                        <label><?= _e('reset_pw_new_label') ?> <span style="color:var(--danger)">*</span></label>
                        <div class="rp-input-wrap">
                            <span class="rp-icon">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                            </span>
                            <input type="password" name="rp_new" id="rpNew" required minlength="6"
                                   autocomplete="new-password"
                                   placeholder="<?= _e('reset_pw_placeholder') ?>"
                                   oninput="rpStrength(this.value);rpMatch()">
                            <button type="button" class="rp-eye" onclick="rpToggleEye('rpNew',this)" aria-label="show/hide">
                                <?= icon('eye') ?>
                            </button>
                        </div>
                        <!-- Strength -->
                        <div class="rp-strength" id="rpStrengthWrap" style="display:none">
                            <div class="rp-strength-bar-wrap">
                                <div class="rp-strength-bar" id="rpStrengthBar"></div>
                            </div>
                            <div class="rp-strength-lbl" id="rpStrengthLbl"></div>
                        </div>
                        <!-- Requirement checklist -->
                        <ul class="rp-checks" id="rpChecks" style="display:none">
                            <li id="rpc_len">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                                <?= _e('pw_min6_check') ?>
                            </li>
                            <li id="rpc_up">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                                <?= _e('pw_upper_check') ?>
                            </li>
                            <li id="rpc_num">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                                <?= _e('pw_num_check') ?>
                            </li>
                            <li id="rpc_sym">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                                <?= _e('pw_sym_check') ?>
                            </li>
                        </ul>
                    </div>

                    <!-- Confirm password -->
                    <div class="rp-field">
                        <label><?= _e('reset_pw_confirm_label') ?> <span style="color:var(--danger)">*</span></label>
                        <div class="rp-input-wrap">
                            <span class="rp-icon">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                            </span>
                            <input type="password" name="rp_confirm" id="rpConfirm" required minlength="6"
                                   autocomplete="new-password"
                                   placeholder="<?= _e('reset_pw_confirm_ph') ?>"
                                   oninput="rpMatch()">
                            <button type="button" class="rp-eye" onclick="rpToggleEye('rpConfirm',this)" aria-label="show/hide">
                                <?= icon('eye') ?>
                            </button>
                        </div>
                        <div class="rp-match" id="rpMatchRow"></div>
                    </div>

                </div><!-- /grid -->

                <div style="display:flex;gap:8px;margin-top:6px">
                    <button type="submit" class="btn primary">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:14px;height:14px"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                        <?= _e('reset_pw_btn') ?>
                    </button>
                    <button type="button" class="btn" onclick="toggleRpCard()">
                        <?= _e('reset_pw_cancel') ?>
                    </button>
                </div>
            </form>
            <?php endif; ?>

        </div><!-- /rp-inner -->
    </div><!-- /rp-body -->
</div><!-- /panel -->

<script>
// ---- Expand / collapse ----
var rpOpen = <?= ($pwError) ? 'true' : 'false' ?>;

function toggleRpCard() {
    rpOpen = !rpOpen;
    var body    = document.getElementById('rpBody');
    var chevron = document.getElementById('rpChevron');
    var trigger = document.getElementById('rpTrigger');
    body.classList.toggle('open', rpOpen);
    chevron.classList.toggle('open', rpOpen);
    trigger.setAttribute('aria-expanded', rpOpen ? 'true' : 'false');
    if (rpOpen) {
        setTimeout(function(){ document.getElementById('rpNew').focus(); }, 60);
    }
}
// Auto-open if there was a validation error
if (rpOpen) { toggleRpCard(); }

// ---- Eye toggle ----
var EYE    = <?= json_encode(icon('eye')) ?>;
var EYEOFF = <?= json_encode(icon('eye-off')) ?>;
function rpToggleEye(inputId, btn) {
    var inp = document.getElementById(inputId);
    if (inp.type === 'password') { inp.type = 'text';     btn.innerHTML = EYEOFF; }
    else                          { inp.type = 'password'; btn.innerHTML = EYE;    }
}

// ---- Strength ----
var STR_LABELS = [
    '',
    <?= json_encode(__('pw_weak_lbl')) ?>,
    <?= json_encode(__('pw_fair_lbl')) ?>,
    <?= json_encode(__('pw_good_lbl')) ?>,
    <?= json_encode(__('pw_strong_lbl')) ?>,
    <?= json_encode(__('pw_vstrong_lbl')) ?>
];
var STR_COLORS = ['','#EF4444','#F59E0B','#F59E0B','#10B981','#10B981'];

function rpStrength(v) {
    var wrap = document.getElementById('rpStrengthWrap');
    var bar  = document.getElementById('rpStrengthBar');
    var lbl  = document.getElementById('rpStrengthLbl');
    var chks = document.getElementById('rpChecks');
    if (!v) { wrap.style.display = 'none'; chks.style.display = 'none'; return; }
    wrap.style.display = 'block';
    chks.style.display = 'grid';
    var score = 0;
    if (v.length >= 6)           score++;
    if (v.length >= 10)          score++;
    if (/[A-Z]/.test(v))         score++;
    if (/[0-9]/.test(v))         score++;
    if (/[^A-Za-z0-9]/.test(v)) score++;
    score = Math.min(score, 5);
    bar.style.width      = (score * 20) + '%';
    bar.style.background = STR_COLORS[score];
    lbl.textContent      = STR_LABELS[score];
    lbl.style.color      = STR_COLORS[score];
    // Requirement checks
    setRpc('rpc_len', v.length >= 6);
    setRpc('rpc_up',  /[A-Z]/.test(v));
    setRpc('rpc_num', /[0-9]/.test(v));
    setRpc('rpc_sym', /[^A-Za-z0-9]/.test(v));
}
function setRpc(id, met) {
    var el = document.getElementById(id);
    if (el) el.className = met ? 'met' : '';
}

// ---- Match ----
var CHECK_SVG = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>';
var CROSS_SVG = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>';
var MATCH_OK  = <?= json_encode(__('pw_match_ok')) ?>;
var NO_MATCH  = <?= json_encode(__('pw_no_match_err')) ?>;

function rpMatch() {
    var pw1  = document.getElementById('rpNew').value;
    var pw2  = document.getElementById('rpConfirm').value;
    var row  = document.getElementById('rpMatchRow');
    if (!pw2) { row.className = 'rp-match'; row.innerHTML = ''; return; }
    if (pw1 === pw2) {
        row.className = 'rp-match ok';
        row.innerHTML = CHECK_SVG + ' ' + MATCH_OK;
    } else {
        row.className = 'rp-match err';
        row.innerHTML = CROSS_SVG + ' ' + NO_MATCH;
    }
}
</script>
<?php endif; ?>

<script>
// ---- Toggle eye on new-user password fields ----
function togglePw(id, btn) {
    var inp = document.getElementById(id);
    var eyeOn  = '<?= addslashes(icon('eye')) ?>';
    var eyeOff = '<?= addslashes(icon('eye-off')) ?>';
    if (inp.type === 'password') { inp.type = 'text';     btn.innerHTML = eyeOff; }
    else                         { inp.type = 'password'; btn.innerHTML = eyeOn;  }
}
</script>

<?php page_footer(); ?>
