<?php
require 'config.php';
require_login();
$pdo    = db();
$userId = current_user_id();

$meStmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
$meStmt->execute([$userId]);
$me = $meStmt->fetch();
if (!$me) { session_destroy(); redirect('login.php'); }

// Column existence checks
$cols      = $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
$hasEmail  = in_array('email',         $cols, true);
$hasPhone  = in_array('phone',         $cols, true);
$hasImg    = in_array('profile_image', $cols, true);

$tab = $_GET['tab'] ?? 'info';
$error = '';

ensure_upload_dir();

/* ================================================================
   POST: Save personal info
   ================================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_info'])) {
    verify_csrf();
    $tab       = 'info';
    $full_name = trim($_POST['full_name'] ?? '');
    $username  = trim($_POST['username']  ?? '');
    $email     = trim($_POST['email']     ?? '');
    $phone     = trim($_POST['phone']     ?? '');

    if (mb_strlen($full_name) < 2) {
        $error = __('fullname_min2');
    } elseif (mb_strlen($username) < 3) {
        $error = __('username_min3_err');
    } else {
        $dup = $pdo->prepare('SELECT id FROM users WHERE username=? AND id<>?');
        $dup->execute([$username, $userId]);
        if ($dup->fetch()) {
            $error = __('username_taken');
        } else {
            $newImg = $me['profile_image'] ?? null;
            if ($hasImg && !empty($_FILES['avatar']['name'])) {
                $file = $_FILES['avatar'];
                if ($file['error'] !== UPLOAD_ERR_OK) {
                    $error = __('upload_err', ['code' => $file['error']]);
                } elseif ($file['size'] > MAX_UPLOAD_SIZE) {
                    $error = __('img_too_large', ['size' => round(MAX_UPLOAD_SIZE/1024/1024,1)]);
                } else {
                    $allowed = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
                    $mime    = mime_content_type($file['tmp_name']);
                    if (!isset($allowed[$mime])) {
                        $error = __('img_type_err');
                    } else {
                        $fname = 'u'.$userId.'_'.bin2hex(random_bytes(6)).'.'.$allowed[$mime];
                        if (!move_uploaded_file($file['tmp_name'], UPLOAD_DIR . $fname)) {
                            $error = __('img_save_err');
                        } else {
                            if ($newImg && file_exists(UPLOAD_DIR . $newImg)) @unlink(UPLOAD_DIR . $newImg);
                            $newImg = $fname;
                        }
                    }
                }
            }
            if (!$error) {
                $setCols = ['full_name=?','username=?'];
                $setVals = [$full_name, $username];
                if ($hasEmail) { $setCols[] = 'email=?';         $setVals[] = $email ?: null; }
                if ($hasPhone) { $setCols[] = 'phone=?';         $setVals[] = $phone ?: null; }
                if ($hasImg)   { $setCols[] = 'profile_image=?'; $setVals[] = $newImg; }
                $setVals[] = $userId;
                $pdo->prepare('UPDATE users SET '.implode(',',$setCols).' WHERE id=?')->execute($setVals);
                $_SESSION['full_name']     = $full_name;
                $_SESSION['profile_image'] = $newImg;
                flash(__('profile_updated_ok'));
                redirect('profile.php?tab=info');
            }
        }
    }
    $me['full_name'] = $full_name; $me['username'] = $username;
    if ($hasEmail) $me['email'] = $email;
    if ($hasPhone) $me['phone'] = $phone;
}

/* ================================================================
   POST: Change password
   ================================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_pw'])) {
    verify_csrf();
    $tab    = 'password';
    $curPw  = $_POST['cur_pw']  ?? '';
    $newPw  = $_POST['new_pw']  ?? '';
    $newPw2 = $_POST['new_pw2'] ?? '';

    if (!password_verify($curPw, $me['password_hash'])) {
        $error = __('cur_pw_wrong');
    } elseif (mb_strlen($newPw) < 6) {
        $error = __('new_pw_min6');
    } elseif ($newPw !== $newPw2) {
        $error = __('pw_no_match');
    } else {
        $pdo->prepare('UPDATE users SET password_hash=? WHERE id=?')
            ->execute([password_hash($newPw, PASSWORD_BCRYPT), $userId]);
        flash(__('pw_changed_ok'));
        redirect('profile.php?tab=password');
    }
}

$avatarUrl = $hasImg ? get_user_avatar_url($me['profile_image'] ?? null) : 'assets/default-avatar.svg';
$initials  = strtoupper(implode('', array_map(fn($p)=>$p[0], array_slice(explode(' ', trim($me['full_name'])), 0, 2))));
$roleClass = in_array($me['role'], ['admin','manager','cashier','staff']) ? $me['role'] : 'custom';

page_header(__('my_profile_title'));
?>

<style>
/* ===== Profile page styles ===== */
.profile-wrap { max-width: 820px; margin: 0 auto; }

.profile-hero-card {
    background: linear-gradient(135deg, #0B1F45 0%, #1769F5 70%, #3B82F6 100%);
    border-radius: var(--radius-lg);
    padding: 28px 32px;
    display: flex;
    align-items: center;
    gap: 24px;
    margin-bottom: 24px;
    color: #fff;
    position: relative;
    overflow: hidden;
}
.profile-hero-card::before {
    content: '';
    position: absolute; right: -50px; top: -50px;
    width: 220px; height: 220px;
    background: rgba(255,255,255,.06); border-radius: 50%;
}
.profile-hero-card::after {
    content: '';
    position: absolute; right: 80px; bottom: -70px;
    width: 160px; height: 160px;
    background: rgba(255,255,255,.04); border-radius: 50%;
}
.hero-avatar-ring {
    position: relative; flex-shrink: 0; z-index: 1;
}
.hero-avatar-ring img,
.hero-avatar-initials {
    width: 86px; height: 86px; border-radius: 50%;
    border: 4px solid rgba(255,255,255,.35);
    object-fit: cover;
    display: flex; align-items: center; justify-content: center;
    font-size: 30px; font-weight: 800; color: #fff;
    background: rgba(255,255,255,.18);
}
.hero-avatar-btn {
    position: absolute; bottom: 2px; right: 2px;
    width: 28px; height: 28px; border-radius: 50%;
    background: var(--white); color: var(--primary);
    border: 2px solid rgba(255,255,255,.5);
    display: flex; align-items: center; justify-content: center;
    cursor: pointer; font-size: 0;
    transition: transform var(--transition), background var(--transition);
    box-shadow: 0 2px 8px rgba(0,0,0,.2);
}
.hero-avatar-btn:hover { transform: scale(1.15); background: var(--primary-light); }
.hero-avatar-btn svg { width: 13px; height: 13px; }
.hero-meta { z-index: 1; }
.hero-name   { font-size: 22px; font-weight: 800; line-height: 1.2; }
.hero-role   { margin: 6px 0 4px; }
.hero-email  { font-size: 13px; opacity: .7; }
.hero-badges { display: flex; gap: 8px; margin-top: 8px; flex-wrap: wrap; }
.hero-badge  {
    background: rgba(255,255,255,.15);
    border: 1px solid rgba(255,255,255,.2);
    border-radius: 20px; padding: 3px 10px;
    font-size: 11.5px; font-weight: 500;
    display: flex; align-items: center; gap: 4px;
}
.hero-badge svg { width: 12px; height: 12px; }

/* ---- Tabs ---- */
.profile-tabs {
    display: flex; gap: 0;
    background: var(--white);
    border: 1px solid var(--border);
    border-radius: var(--radius-md);
    padding: 4px;
    margin-bottom: 20px;
    overflow: hidden;
}
.profile-tab {
    flex: 1; text-align: center;
    padding: 10px 16px;
    border-radius: calc(var(--radius-md) - 4px);
    font-size: 13.5px; font-weight: 600;
    color: var(--text-secondary);
    cursor: pointer;
    text-decoration: none;
    transition: all var(--transition);
    display: flex; align-items: center; justify-content: center; gap: 7px;
}
.profile-tab svg { width: 16px; height: 16px; }
.profile-tab:hover { color: var(--primary); background: var(--primary-light); }
.profile-tab.active {
    background: linear-gradient(135deg, var(--primary), #3B82F6);
    color: #fff;
    box-shadow: 0 4px 14px rgba(23,105,245,.3);
}

/* ---- Form input enhancements ---- */
.form-field {
    margin-bottom: 16px;
}
.form-field label {
    display: block;
    font-size: 12.5px;
    font-weight: 600;
    color: var(--text-secondary);
    margin-bottom: 5px;
    letter-spacing: .02em;
    text-transform: uppercase;
}
.form-field .field-wrap { position: relative; }
.form-field input {
    width: 100%;
    padding: 10px 14px;
    border: 1.5px solid var(--border);
    border-radius: var(--radius-sm);
    font-size: 14px;
    transition: border-color .2s, box-shadow .2s, background .2s;
    background: var(--white);
}
.form-field input:focus {
    border-color: var(--primary);
    box-shadow: 0 0 0 3px rgba(23,105,245,.1);
    outline: none;
    background: #fff;
}
.form-field input.valid   { border-color: var(--success); }
.form-field input.invalid { border-color: var(--danger); }
.form-field .field-icon {
    position: absolute; left: 12px; top: 50%; transform: translateY(-50%);
    color: var(--text-muted); pointer-events: none;
}
.form-field .field-icon svg { width: 16px; height: 16px; }
.form-field.has-icon input { padding-left: 38px; }
.form-field .eye-btn {
    position: absolute; right: 10px; top: 50%; transform: translateY(-50%);
    background: none; border: none; color: var(--text-muted);
    cursor: pointer; padding: 2px; display: flex;
    transition: color var(--transition);
}
.form-field .eye-btn:hover { color: var(--primary); }
.form-field .eye-btn svg { width: 16px; height: 16px; }
.field-hint {
    font-size: 11.5px; margin-top: 4px; padding: 0 2px;
    min-height: 16px; transition: color .2s;
    color: var(--text-muted);
}
.field-hint.ok  { color: var(--success); }
.field-hint.err { color: var(--danger);  }

/* ---- Password strength ---- */
.pw-meter { margin-top: 7px; }
.pw-meter-bar {
    height: 5px; border-radius: 4px;
    background: var(--border); overflow: hidden;
}
.pw-meter-fill {
    height: 100%; border-radius: 4px;
    width: 0; transition: width .3s ease, background .3s ease;
}
.pw-meter-label {
    font-size: 11.5px; font-weight: 600;
    margin-top: 4px; min-height: 16px;
}
/* Strength tiers */
.pw-weak   .pw-meter-fill { background: var(--danger);  width: 20%; }
.pw-fair   .pw-meter-fill { background: var(--warning); width: 45%; }
.pw-good   .pw-meter-fill { background: var(--warning); width: 65%; }
.pw-strong .pw-meter-fill { background: var(--success); width: 85%; }
.pw-great  .pw-meter-fill { background: var(--success); width: 100%; }
.pw-weak   .pw-meter-label { color: var(--danger);  }
.pw-fair   .pw-meter-label { color: var(--warning); }
.pw-good   .pw-meter-label { color: var(--warning); }
.pw-strong .pw-meter-label { color: var(--success); }
.pw-great  .pw-meter-label { color: var(--success); }

/* ---- Password requirements checklist ---- */
.pw-checks { list-style: none; display: grid; grid-template-columns: 1fr 1fr; gap: 5px 12px; margin: 10px 0 0; }
.pw-checks li {
    font-size: 12px; color: var(--text-muted);
    display: flex; align-items: center; gap: 5px;
    transition: color .2s;
}
.pw-checks li svg { width: 13px; height: 13px; flex-shrink: 0; }
.pw-checks li.met { color: var(--success); }
.pw-checks li.unmet svg { opacity: .3; }

/* ---- Match indicator ---- */
.match-row {
    display: flex; align-items: center; gap: 7px;
    font-size: 12.5px; margin-top: 5px; min-height: 18px;
    font-weight: 600;
}
.match-row svg { width: 14px; height: 14px; }
.match-row.ok  { color: var(--success); }
.match-row.err { color: var(--danger);  }

/* ---- Submit button with loading ---- */
.btn-submit-wrap { margin-top: 20px; }
.btn-submit-wrap .btn { position: relative; overflow: hidden; }
.btn-submit-wrap .btn .btn-spinner {
    display: none; width: 15px; height: 15px;
    border: 2px solid rgba(255,255,255,.4);
    border-top-color: #fff;
    border-radius: 50%; animation: spin .6s linear infinite;
}
@keyframes spin { to { transform: rotate(360deg); } }
.btn-submit-wrap .btn.loading .btn-spinner { display: inline-block; }
.btn-submit-wrap .btn.loading .btn-label   { opacity: .5; }

/* ---- Avatar upload dropzone ---- */
.avatar-dropzone {
    border: 2px dashed var(--border);
    border-radius: var(--radius-md);
    padding: 20px;
    text-align: center;
    cursor: pointer;
    transition: border-color .2s, background .2s;
    margin-bottom: 16px;
}
.avatar-dropzone:hover, .avatar-dropzone.drag-over {
    border-color: var(--primary);
    background: var(--primary-light);
}
.avatar-dropzone .dz-icon { font-size: 32px; margin-bottom: 6px; }
.avatar-dropzone .dz-label { font-size: 13px; color: var(--text-secondary); }
.avatar-dropzone .dz-hint  { font-size: 11.5px; color: var(--text-muted); margin-top: 2px; }
#avatarPreviewLarge {
    width: 80px; height: 80px; border-radius: 50%; object-fit: cover;
    border: 3px solid var(--primary); display: none; margin: 0 auto 8px;
}
</style>

<div class="profile-wrap">

<!-- ===== HERO CARD ===== -->
<div class="profile-hero-card">
    <div class="hero-avatar-ring">
        <?php if ($avatarUrl && $avatarUrl !== 'assets/default-avatar.svg'): ?>
            <img src="<?= e($avatarUrl) ?>" id="heroAvatar" alt="<?= e($me['full_name']) ?>">
        <?php else: ?>
            <div class="hero-avatar-initials" id="heroInitials"><?= e($initials) ?></div>
        <?php endif; ?>
        <label class="hero-avatar-btn" for="avatarInputHero" title="Change profile photo">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>
        </label>
    </div>
    <div class="hero-meta">
        <div class="hero-name"><?= e($me['full_name']) ?></div>
        <div class="hero-role">
            <span class="role-badge <?= e($roleClass) ?>" style="font-size:12px"><?= e(ucfirst($me['role'])) ?></span>
        </div>
        <div class="hero-badges">
            <?php if ($hasEmail && !empty($me['email'])): ?>
            <span class="hero-badge">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
                <?= e($me['email']) ?>
            </span>
            <?php endif; ?>
            <?php if ($hasPhone && !empty($me['phone'])): ?>
            <span class="hero-badge">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07A19.5 19.5 0 0 1 4.69 12 19.79 19.79 0 0 1 1.63 3.5 2 2 0 0 1 3.6 1.32h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L7.91 9a16 16 0 0 0 6 6l.95-.95a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 21.73 16.92z"/></svg>
                <?= e($me['phone']) ?>
            </span>
            <?php endif; ?>
            <span class="hero-badge">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
            <?= _e('member_since_lbl') ?> <?= e(date('M Y', strtotime($me['created_at'] ?? 'now'))) ?>
            </span>
        </div>
    </div>
</div>

<!-- ===== TABS ===== -->
<div class="profile-tabs">
    <a href="profile.php?tab=info" class="profile-tab <?= $tab==='info' ? 'active':'' ?>">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
        <?= _e('personal_info_tab') ?>
    </a>
    <a href="profile.php?tab=password" class="profile-tab <?= $tab==='password' ? 'active':'' ?>">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
        <?= _e('change_pw_tab') ?>
    </a>
</div>

<?php if ($error): ?>
<div class="alert error" style="animation:shake .4s ease"><?= e($error) ?></div>
<?php endif; ?>

<?php if ($tab === 'info'): ?>
<!-- =========================================================
     INFO TAB
     ========================================================= -->
<div style="display:grid;grid-template-columns:240px 1fr;gap:20px">

<!-- Left: Account summary -->
<div>
    <div class="panel" style="text-align:center;padding:20px 16px">
        <div style="position:relative;display:inline-block;margin-bottom:12px">
            <?php if ($avatarUrl && $avatarUrl !== 'assets/default-avatar.svg'): ?>
                <img src="<?= e($avatarUrl) ?>" id="sideAvatar"
                     style="width:80px;height:80px;border-radius:50%;object-fit:cover;border:3px solid var(--border)">
            <?php else: ?>
                <div id="sideInitials"
                     style="width:80px;height:80px;border-radius:50%;background:linear-gradient(135deg,var(--primary),var(--purple));display:flex;align-items:center;justify-content:center;color:#fff;font-size:28px;font-weight:800;margin:0 auto">
                    <?= e($initials) ?>
                </div>
            <?php endif; ?>
        </div>
        <div style="font-weight:700;font-size:15px"><?= e($me['full_name']) ?></div>
        <div style="color:var(--text-muted);font-size:12.5px;margin-top:2px">@<?= e($me['username']) ?></div>
        <div style="margin-top:8px"><span class="role-badge <?= e($roleClass) ?>"><?= e(ucfirst($me['role'])) ?></span></div>
        <div style="margin-top:12px;padding-top:12px;border-top:1px solid var(--border-light)">
            <div style="font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:var(--text-muted);margin-bottom:4px"><?= _e('status_lbl') ?></div>
            <?= (($me['is_active']??1)?'<span class="badge ready">'.__('active_badge3').'</span>':'<span class="badge cancelled">'.__('inactive_badge2').'</span>') ?>
        </div>
    </div>
</div>

<!-- Right: Edit form -->
<div class="panel">
    <h2 style="margin-bottom:20px;font-size:16px"><?= _e('edit_profile_h2') ?></h2>
    <form method="post" enctype="multipart/form-data" id="profileForm">
        <?= csrf_field() ?>
        <input type="hidden" name="save_info" value="1">
        <input type="file" name="avatar" id="avatarInputHero" accept="image/jpeg,image/png,image/webp"
               style="display:none" onchange="handleAvatarChange(this)">
        <input type="file" name="avatar" id="avatarInputDZ" accept="image/jpeg,image/png,image/webp"
               style="display:none" onchange="handleAvatarChange(this)">

        <?php if ($hasImg): ?>
        <div class="avatar-dropzone" id="avatarDZ"
             onclick="document.getElementById('avatarInputDZ').click()"
             ondragover="this.classList.add('drag-over');event.preventDefault()"
             ondragleave="this.classList.remove('drag-over')"
             ondrop="handleDrop(event)">
            <img id="avatarPreviewLarge" src="" alt="Preview">
            <div class="dz-icon">📷</div>
            <div class="dz-label"><strong><?= _e('click_drag_lbl') ?></strong></div>
            <div class="dz-hint"><?= _e('photo_hint_txt', ['size' => round(MAX_UPLOAD_SIZE/1024/1024,1)]) ?></div>
        </div>
        <?php endif; ?>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px">
            <div class="form-field has-icon">
                <label><?= _e('full_name_lbl') ?></label>
                <div class="field-wrap">
                    <span class="field-icon"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg></span>
                    <input type="text" name="full_name" id="inp_fullname" required maxlength="100"
                           value="<?= e($me['full_name']) ?>" placeholder="<?= _e('full_name_lbl') ?>"
                           oninput="validateField(this,v=>v.length>=2,<?= json_encode(__('at_least_2')) ?>)">
                </div>
                <div class="field-hint" id="hint_fullname"></div>
            </div>
            <div class="form-field has-icon">
                <label><?= _e('username_lbl') ?></label>
                <div class="field-wrap">
                    <span class="field-icon"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 8v4l3 3"/></svg></span>
                    <input type="text" name="username" id="inp_username" required maxlength="40"
                           value="<?= e($me['username']) ?>" placeholder="username"
                           oninput="validateField(this,v=>v.length>=3,<?= json_encode(__('at_least_3')) ?>)">
                </div>
                <div class="field-hint" id="hint_username"></div>
            </div>
            <?php if ($hasEmail): ?>
            <div class="form-field has-icon">
                <label><?= _e('email_lbl') ?></label>
                <div class="field-wrap">
                    <span class="field-icon"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg></span>
                    <input type="email" name="email" id="inp_email" maxlength="120"
                           value="<?= e($me['email'] ?? '') ?>" placeholder="<?= _e('email_ph2') ?>"
                           oninput="validateField(this,v=>v===''||/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v),<?= json_encode(__('valid_email')) ?>)">
                </div>
                <div class="field-hint" id="hint_email"></div>
            </div>
            <?php endif; ?>
            <?php if ($hasPhone): ?>
            <div class="form-field has-icon">
                <label><?= _e('phone_lbl') ?></label>
                <div class="field-wrap">
                    <span class="field-icon"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07A19.5 19.5 0 0 1 4.69 12 19.79 19.79 0 0 1 1.63 3.5 2 2 0 0 1 3.6 1.32h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L7.91 9a16 16 0 0 0 6 6l.95-.95a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 21.73 16.92z"/></svg></span>
                    <input type="text" name="phone" id="inp_phone" maxlength="30"
                           value="<?= e($me['phone'] ?? '') ?>" placeholder="<?= _e('phone_ph2') ?>">
                </div>
            </div>
            <?php endif; ?>
        </div>

        <div class="btn-submit-wrap">
            <button type="submit" class="btn primary" id="saveInfoBtn" onclick="startSubmit(this)">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:15px;height:15px"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/></svg>
            <span class="btn-label"><?= _e('save_changes_lbl') ?></span>
                <span class="btn-spinner"></span>
            </button>
        </div>
    </form>
</div>
</div>

<?php elseif ($tab === 'password'): ?>
<!-- =========================================================
     PASSWORD TAB
     ========================================================= -->
<div style="max-width:520px;margin:0 auto">
<div class="panel">
    <div style="display:flex;align-items:center;gap:10px;margin-bottom:22px">
        <div style="width:40px;height:40px;border-radius:10px;background:var(--primary-light);display:flex;align-items:center;justify-content:center;color:var(--primary)">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:20px;height:20px"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
        </div>
        <div>
            <div style="font-size:16px;font-weight:700"><?= _e('change_pw_title') ?></div>
            <div style="font-size:12.5px;color:var(--text-secondary)"><?= _e('keep_secure_sub') ?></div>
        </div>
    </div>

    <form method="post" id="pwForm">
        <?= csrf_field() ?>
        <input type="hidden" name="change_pw" value="1">

        <!-- Current password -->
        <div class="form-field has-icon">
            <label><?= _e('cur_pw_lbl') ?></label>
            <div class="field-wrap">
                <span class="field-icon"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0 3 3L22 7l-3-3m-3.5 3.5L19 4"/></svg></span>
                <input type="password" name="cur_pw" id="curPw" required
                       autocomplete="current-password" placeholder="<?= _e('cur_pw_ph') ?>">
                <button type="button" class="eye-btn" onclick="togglePw('curPw',this)">
                    <?= icon('eye') ?>
                </button>
            </div>
            <div class="field-hint" id="hint_curpw"></div>
        </div>

        <!-- New password -->
        <div class="form-field has-icon">
            <label><?= _e('new_pw_lbl') ?></label>
            <div class="field-wrap">
                <span class="field-icon"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg></span>
                <input type="password" name="new_pw" id="newPw" required minlength="6"
                       autocomplete="new-password" placeholder="<?= _e('new_pw_ph') ?>"
                       oninput="onNewPw(this.value)">
                <button type="button" class="eye-btn" onclick="togglePw('newPw',this)">
                    <?= icon('eye') ?>
                </button>
            </div>
            <!-- Strength meter -->
            <div class="pw-meter" id="pwMeter">
                <div class="pw-meter-bar"><div class="pw-meter-fill" id="pwFill"></div></div>
                <div class="pw-meter-label" id="pwLabel"><?= _e('pw_strength_start') ?></div>
            </div>
            <!-- Requirements checklist -->
            <ul class="pw-checks" id="pwChecks">
                <li id="chk_len" class="unmet"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg><?= _e('pw_min6_check') ?></li>
                <li id="chk_up"  class="unmet"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg><?= _e('pw_upper_check') ?></li>
                <li id="chk_num" class="unmet"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg><?= _e('pw_num_check') ?></li>
                <li id="chk_sym" class="unmet"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg><?= _e('pw_sym_check') ?></li>
            </ul>
        </div>

        <!-- Confirm password -->
        <div class="form-field has-icon">
            <label><?= _e('confirm_pw_lbl') ?></label>
            <div class="field-wrap">
                <span class="field-icon"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg></span>
                <input type="password" name="new_pw2" id="newPw2" required minlength="6"
                       autocomplete="new-password" placeholder="<?= _e('repeat_pw_lbl') ?>"
                       oninput="onConfirmPw(this.value)">
                <button type="button" class="eye-btn" onclick="togglePw('newPw2',this)">
                    <?= icon('eye') ?>
                </button>
            </div>
            <div class="match-row" id="matchRow"></div>
        </div>

        <div class="btn-submit-wrap">
            <button type="submit" class="btn primary" id="pwSubmitBtn" disabled
                    onclick="startSubmit(this)" style="width:100%;justify-content:center">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:15px;height:15px"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                <span class="btn-label"><?= _e('update_pw_btn') ?></span>
                <span class="btn-spinner"></span>
            </button>
            <div style="text-align:center;margin-top:10px;font-size:12px;color:var(--text-muted)">
                <?= _e('stay_loggedin') ?>
            </div>
        </div>
    </form>
</div>
</div>
<?php endif; ?>
</div><!-- /profile-wrap -->

<style>
@keyframes shake {
  0%,100%{transform:translateX(0)}
  20%,60%{transform:translateX(-6px)}
  40%,80%{transform:translateX(6px)}
}
</style>

<script>
var EYE    = '<?= addslashes(icon('eye')) ?>';
var EYEOFF = '<?= addslashes(icon('eye-off')) ?>';

// ---- Toggle password visibility ----
function togglePw(inputId, btn) {
    var inp = document.getElementById(inputId);
    if (!inp) return;
    if (inp.type === 'password') { inp.type = 'text';     btn.innerHTML = EYEOFF; }
    else                         { inp.type = 'password'; btn.innerHTML = EYE;    }
}

// ---- Generic field validator ----
function validateField(inp, validator, msg) {
    var hint = document.getElementById('hint_' + inp.id.replace('inp_',''));
    var ok   = validator(inp.value.trim());
    if (inp.value === '') {
        inp.className   = '';
        if (hint) { hint.textContent = ''; hint.className = 'field-hint'; }
    } else if (ok) {
        inp.className   = 'valid';
        if (hint) { hint.textContent = '✓ Looks good'; hint.className = 'field-hint ok'; }
    } else {
        inp.className   = 'invalid';
        if (hint) { hint.textContent = '✗ ' + msg; hint.className = 'field-hint err'; }
    }
}

// ---- Password strength (translated labels) ----
var pwStrengthLabels = ['', <?= json_encode(__('pw_weak_lbl')) ?>, <?= json_encode(__('pw_fair_lbl')) ?>, <?= json_encode(__('pw_good_lbl')) ?>, <?= json_encode(__('pw_strong_lbl')) ?>, <?= json_encode(__('pw_vstrong_lbl')) ?>];
var pwStrengthClasses= ['','pw-weak','pw-fair','pw-good','pw-strong','pw-great'];

function onNewPw(v) {
    var score = 0;
    if (v.length >= 6)              score++;
    if (v.length >= 10)             score++;
    if (/[A-Z]/.test(v))            score++;
    if (/[0-9]/.test(v))            score++;
    if (/[^A-Za-z0-9]/.test(v))    score++;
    score = Math.min(score, 5);

    var meter = document.getElementById('pwMeter');
    var label = document.getElementById('pwLabel');
    if (meter) {
        meter.className = 'pw-meter ' + (v ? pwStrengthClasses[score] : '');
    }
    if (label) {
        label.textContent = v ? pwStrengthLabels[score] : <?= json_encode(__('pw_strength_start')) ?>;
    }

    // Requirement checks
    setCheck('chk_len', v.length >= 6);
    setCheck('chk_up',  /[A-Z]/.test(v));
    setCheck('chk_num', /[0-9]/.test(v));
    setCheck('chk_sym', /[^A-Za-z0-9]/.test(v));

    // Re-validate confirm
    var confirm = document.getElementById('newPw2');
    if (confirm && confirm.value) onConfirmPw(confirm.value);

    updateSubmitBtn();
}

function setCheck(id, met) {
    var el = document.getElementById(id);
    if (!el) return;
    el.className = met ? 'met' : 'unmet';
}

function onConfirmPw(v) {
    var newPw = document.getElementById('newPw');
    var row   = document.getElementById('matchRow');
    if (!row || !newPw) return;
    if (!v) { row.innerHTML = ''; row.className = 'match-row'; updateSubmitBtn(); return; }
    var matches = v === newPw.value;
    row.className = 'match-row ' + (matches ? 'ok' : 'err');
    row.innerHTML = matches
        ? '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg> Passwords match'
        : '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg> Passwords do not match';
    updateSubmitBtn();
}

function updateSubmitBtn() {
    var btn     = document.getElementById('pwSubmitBtn');
    var newPw   = document.getElementById('newPw');
    var newPw2  = document.getElementById('newPw2');
    var curPw   = document.getElementById('curPw');
    if (!btn || !newPw || !newPw2 || !curPw) return;
    var ready = curPw.value.length >= 1
             && newPw.value.length >= 6
             && newPw.value === newPw2.value;
    btn.disabled = !ready;
    btn.style.opacity = ready ? '1' : '.55';
}

// Watch cur_pw too
var curPwEl = document.getElementById('curPw');
if (curPwEl) curPwEl.addEventListener('input', updateSubmitBtn);

// ---- Loading spinner on submit ----
function startSubmit(btn) {
    setTimeout(function() {
        btn.classList.add('loading');
        btn.disabled = true;
    }, 10);
}

// ---- Avatar preview ----
function handleAvatarChange(input) {
    if (!input.files || !input.files[0]) return;
    var reader = new FileReader();
    reader.onload = function(e) {
        // Update hero
        var heroImg = document.getElementById('heroAvatar');
        var heroInit= document.getElementById('heroInitials');
        var sideImg = document.getElementById('sideAvatar');
        var sideInit= document.getElementById('sideInitials');
        var preview = document.getElementById('avatarPreviewLarge');
        var dz      = document.getElementById('avatarDZ');

        if (heroImg)  { heroImg.src = e.target.result; heroImg.style.display='block'; }
        if (heroInit) heroInit.style.display = 'none';
        if (sideImg)  { sideImg.src = e.target.result; }
        if (sideInit) sideInit.style.display = 'none';
        if (preview && dz) {
            preview.src = e.target.result;
            preview.style.display = 'block';
            dz.querySelector('.dz-icon').style.display = 'none';
            dz.querySelector('.dz-label').textContent  = '✓ Photo selected';
            dz.querySelector('.dz-hint').textContent   = 'Click to choose a different photo';
        }
    };
    reader.readAsDataURL(input.files[0]);
    // Sync the two file inputs — copy the file to the form one
    var formInput = document.querySelector('form#profileForm input[name="avatar"]');
    if (formInput && formInput !== input) {
        // Create a DataTransfer to copy files between inputs
        try {
            var dt = new DataTransfer();
            dt.items.add(input.files[0]);
            formInput.files = dt.files;
        } catch(e) {}
    }
}

// ---- Drag & drop ----
function handleDrop(e) {
    e.preventDefault();
    var dz = document.getElementById('avatarDZ');
    if (dz) dz.classList.remove('drag-over');
    var file = e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0];
    if (!file) return;
    var dummy = document.getElementById('avatarInputDZ');
    if (dummy) {
        try {
            var dt = new DataTransfer();
            dt.items.add(file);
            dummy.files = dt.files;
            handleAvatarChange(dummy);
        } catch(err) {}
    }
}

// Initial state for submit button
updateSubmitBtn();
</script>

<?php page_footer(); ?>
