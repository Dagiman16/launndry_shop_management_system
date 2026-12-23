<?php
require 'config.php';
require_admin();
$pdo = db();

// ---- Detect which columns exist (pre-migration safety) ----
$cols        = $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
$hasEmail    = in_array('email',         $cols, true);
$hasPhone    = in_array('phone',         $cols, true);
$hasActive   = in_array('is_active',     $cols, true);
$hasCreated  = in_array('created_at',    $cols, true);
$hasImg      = in_array('profile_image', $cols, true);

// ---- Detect new tables ----
$rolesExist  = (bool) $pdo->query("SHOW TABLES LIKE 'roles'")->fetchColumn();

// Handle quick-actions (activate/deactivate/delete/reset_password via POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $uid    = (int) ($_POST['uid'] ?? 0);
    $action = $_POST['action'] ?? '';

    if ($uid === current_user_id()) {
        flash(__('self_modify_msg'), 'warning');
        redirect('users.php');
    }

    $targetUser = $pdo->prepare('SELECT role, full_name FROM users WHERE id = ?');
    $targetUser->execute([$uid]);
    $targetRow  = $targetUser->fetch();
    $targetRole = $targetRow['full_name'] ?? null;   // will be null if user not found

    // Block any action on admin accounts
    if ($targetRow && $targetRow['role'] === 'admin') {
        $isResetAction = ($action === 'reset_password');
        flash($isResetAction ? __('reset_pw_admin_denied') : __('admin_no_modify'), 'error');
        redirect('users.php');
    }

    if (!$targetRow) {
        flash(__('reset_pw_not_found'), 'error');
        redirect('users.php');
    }

    $targetName = $targetRow['full_name'];

    switch ($action) {
        case 'activate':
            if ($hasActive) {
                $pdo->prepare('UPDATE users SET is_active = 1 WHERE id = ?')->execute([$uid]);
                flash(__('acct_activated_ok'));
            } else {
                flash(__('migration_no_active'), 'error');
            }
            break;
        case 'deactivate':
            if ($hasActive) {
                $pdo->prepare('UPDATE users SET is_active = 0 WHERE id = ?')->execute([$uid]);
                flash(__('acct_deactivated_ok'), 'warning');
            } else {
                flash(__('migration_no_active'), 'error');
            }
            break;
        case 'delete':
            $n  = $pdo->prepare('SELECT COUNT(*) FROM orders WHERE created_by = ?');
            $n->execute([$uid]);
            $np = $pdo->prepare('SELECT COUNT(*) FROM payments WHERE received_by = ?');
            $np->execute([$uid]);
            if ((int) $n->fetchColumn() > 0 || (int) $np->fetchColumn() > 0) {
                flash(__('cannot_del_user_orders'), 'error');
            } else {
                $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$uid]);
                flash(__('user_deleted_ok'));
            }
            break;
        case 'reset_password':
            $newPw  = trim($_POST['new_password']  ?? '');
            $newPw2 = trim($_POST['new_password2'] ?? '');
            if (mb_strlen($newPw) < 6) {
                flash(__('reset_pw_too_short'), 'error');
            } elseif ($newPw !== $newPw2) {
                flash(__('reset_pw_mismatch'), 'error');
            } else {
                $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                    ->execute([password_hash($newPw, PASSWORD_BCRYPT), $uid]);
                // Write to activity log if the table exists
                try {
                    $logCheck = $pdo->query("SHOW TABLES LIKE 'user_activity_logs'")->fetchColumn();
                    if ($logCheck) {
                        $ip = $_SERVER['REMOTE_ADDR'] ?? null;
                        $pdo->prepare(
                            'INSERT INTO user_activity_logs (user_id, action, ip_address, created_at)
                             VALUES (?, ?, ?, NOW())'
                        )->execute([
                            current_user_id(),
                            'reset_password:user_id=' . $uid . ':name=' . $targetName,
                            $ip,
                        ]);
                    }
                } catch (Throwable $ex) {
                    // Activity log is best-effort; never block the main action
                }
                flash(__('reset_pw_success', ['name' => $targetName]));
            }
            break;
        default:
            flash(__('unknown_action_err'), 'error');
    }
    redirect('users.php');
}

// ---- Build query safely (only reference columns that exist) ----
$q       = trim($_GET['q']      ?? '');
$fRole   = $_GET['role']        ?? '';
$fStatus = $_GET['status']      ?? '';
$where   = [];
$params  = [];

if ($q !== '') {
    if ($hasEmail) {
        $where[]  = '(username LIKE ? OR full_name LIKE ? OR email LIKE ?)';
        array_push($params, "%$q%", "%$q%", "%$q%");
    } else {
        $where[]  = '(username LIKE ? OR full_name LIKE ?)';
        array_push($params, "%$q%", "%$q%");
    }
}
if ($fRole !== '') {
    $where[]  = 'role = ?';
    $params[] = $fRole;
}
if ($fStatus !== '' && $hasActive) {
    $where[]  = 'is_active = ?';
    $params[] = $fStatus === 'active' ? 1 : 0;
}

$orderBy = $hasCreated ? 'ORDER BY created_at DESC' : 'ORDER BY id DESC';
$sql     = 'SELECT * FROM users' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ' . $orderBy;
$stmt    = $pdo->prepare($sql);
$stmt->execute($params);
$users   = $stmt->fetchAll();

// All roles for the filter dropdown — only admin and staff
$allRoles = [
    ['name' => 'admin', 'display_name' => 'Administrator'],
    ['name' => 'staff', 'display_name' => 'Staff'],
];

page_header(__('user_mgmt_title'));

// ---- Migration banner ----
$needsMigration = !$hasEmail || !$hasActive || !$hasCreated;
if ($needsMigration): ?>
<div class="alert warning" style="display:flex;align-items:center;gap:12px">
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:20px;height:20px;flex-shrink:0"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
    <div>
        <strong><?= _e('db_mig_required') ?></strong>
        <?= _e('mig_missing_cols') ?>
        <a href="run_migration.php" class="btn small primary" style="margin-left:10px"><?= _e('run_mig_now') ?></a>
    </div>
</div>
<?php endif; ?>

<div class="page-header">
    <div>
        <div class="page-title"><?= _e('user_mgmt_title') ?></div>
        <div class="page-subtitle"><?= e(__('user_mgmt_subtitle', ['n' => count($users), 's' => count($users) !== 1 ? 's' : ''])) ?></div>
    </div>
    <a class="btn primary" href="user_form.php">
        <?= icon('plus') ?> <?= _e('add_user_btn') ?>
    </a>
</div>

<form class="search" method="get">
    <label><?= _e('search') ?>
        <input type="text" name="q" value="<?= e($q) ?>" placeholder="<?= $hasEmail ? _e('search_users_ph') : _e('search_users_ph_no_email') ?>">
    </label>
    <?php if ($allRoles): ?>
    <label><?= _e('role') ?>
        <select name="role">
            <option value=""><?= _e('all_roles_opt') ?></option>
            <?php foreach ($allRoles as $r): ?>
                <option value="<?= e($r['name']) ?>" <?= $fRole === $r['name'] ? 'selected' : '' ?>>
                    <?= e($r['name'] === 'admin' ? __('admin_opt') : __('staff_opt')) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </label>
    <?php endif; ?>
    <?php if ($hasActive): ?>
    <label><?= _e('status') ?>
        <select name="status">
            <option value=""><?= _e('all_status_opt') ?></option>
            <option value="active"   <?= $fStatus === 'active'   ? 'selected' : '' ?>><?= _e('active_opt') ?></option>
            <option value="inactive" <?= $fStatus === 'inactive' ? 'selected' : '' ?>><?= _e('inactive_opt') ?></option>
        </select>
    </label>
    <?php endif; ?>
    <div style="display:flex;gap:8px;align-items:flex-end">
        <button class="btn primary" type="submit"><?= icon('search') ?> <?= _e('search') ?></button>
        <?php if ($q || $fRole || $fStatus): ?>
            <a class="btn" href="users.php"><?= _e('clear') ?></a>
        <?php endif; ?>
    </div>
</form>

<div class="panel" style="padding:0;overflow:hidden">
<div class="table-responsive">
<table>
    <thead><tr>
        <th><?= _e('col_user') ?></th>
        <th><?= _e('col_username') ?></th>
        <th><?= _e('col_role') ?></th>
        <?php if ($hasEmail): ?><th><?= _e('col_contact') ?></th><?php endif; ?>
        <?php if ($hasActive): ?><th style="text-align:center"><?= _e('status') ?></th><?php endif; ?>
        <?php if ($hasCreated): ?><th><?= _e('col_created') ?></th><?php endif; ?>
        <th style="text-align:center"><?= _e('actions') ?></th>
    </tr></thead>
    <tbody>
    <?php foreach ($users as $u): ?>
        <?php
        $initials  = strtoupper(implode('', array_map(
            fn($p) => $p[0],
            array_slice(explode(' ', trim($u['full_name'])), 0, 2)
        )));
        $avatarSrc = ($hasImg && !empty($u['profile_image']) && file_exists(UPLOAD_DIR . $u['profile_image']))
            ? UPLOAD_URL . e($u['profile_image']) : null;
        $isMe      = ($u['id'] == current_user_id());
        $roleClass = in_array($u['role'], ['admin','manager','cashier','staff']) ? $u['role'] : 'custom';
        $isActive  = $hasActive ? (int)($u['is_active'] ?? 1) : 1;
        ?>
        <tr>
            <td>
                <div style="display:flex;align-items:center;gap:10px">
                    <?php if ($avatarSrc): ?>
                        <img src="<?= $avatarSrc ?>" class="table-avatar" alt="">
                    <?php else: ?>
                        <div class="table-avatar-placeholder"><?= e($initials) ?></div>
                    <?php endif; ?>
                    <div>
                        <div style="font-weight:600"><?= e($u['full_name']) ?></div>
                        <?php if ($isMe): ?>
                            <span class="badge received" style="font-size:10px"><?= _e('you_badge') ?></span>
                        <?php endif; ?>
                    </div>
                </div>
            </td>
            <td>
                <code style="background:var(--bg);padding:2px 6px;border-radius:4px;font-size:12.5px">
                    <?= e($u['username']) ?>
                </code>
            </td>
            <td><span class="role-badge <?= e($roleClass) ?>"><?= e(ucfirst($u['role'])) ?></span></td>
            <?php if ($hasEmail): ?>
            <td>
                <div class="small"><?= e($u['email'] ?? '—') ?></div>
                <div class="small muted"><?= e($u['phone'] ?? '—') ?></div>
            </td>
            <?php endif; ?>
            <?php if ($hasActive): ?>
            <td style="text-align:center">
                <?php if ($isActive): ?>
                    <span class="badge ready"><span class="status-dot active"></span><?= _e('active_badge2') ?></span>
                <?php else: ?>
                    <span class="badge cancelled"><span class="status-dot inactive"></span><?= _e('inactive_badge') ?></span>
                <?php endif; ?>
            </td>
            <?php endif; ?>
            <?php if ($hasCreated): ?>
            <td class="small"><?= e(fmt_dt($u['created_at'] ?? null) ?: '—') ?></td>
            <?php endif; ?>
            <td style="text-align:center">
                <div style="display:flex;gap:5px;justify-content:center;flex-wrap:wrap">
                    <a class="btn small" href="user_form.php?id=<?= $u['id'] ?>">
                        <?= icon('edit') ?> <?= _e('edit') ?>
                    </a>
                    <?php if (!$isMe): ?>
                        <!-- Reset Password button — opens inline modal -->
                        <button type="button"
                                class="btn small"
                                style="background:var(--primary-light);color:var(--primary);border-color:var(--primary-light)"
                                title="<?= _e('reset_password') ?>"
                                onclick="openResetPw(<?= $u['id'] ?>, <?= json_encode($u['full_name']) ?>)">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:13px;height:13px"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                        </button>
                        <?php if ($hasActive): ?>
                            <?php if ($isActive): ?>
                            <form method="post" style="display:inline"><?= csrf_field() ?>
                                <input type="hidden" name="uid" value="<?= $u['id'] ?>">
                                <input type="hidden" name="action" value="deactivate">
                                <button class="btn small warning" type="submit" title="<?= _e('deactivate_title') ?>">
                                    <?= icon('x-circle') ?>
                                </button>
                            </form>
                            <?php else: ?>
                            <form method="post" style="display:inline"><?= csrf_field() ?>
                                <input type="hidden" name="uid" value="<?= $u['id'] ?>">
                                <input type="hidden" name="action" value="activate">
                                <button class="btn small success" type="submit" title="<?= _e('activate_title') ?>">
                                    <?= icon('check-circle') ?>
                                </button>
                            </form>
                            <?php endif; ?>
                        <?php endif; ?>
                        <form method="post" style="display:inline"
                              onsubmit="return confirm(<?= json_encode(__('delete_user_confirm', ['name' => $u['full_name']])) ?>)">
                            <?= csrf_field() ?>
                            <input type="hidden" name="uid" value="<?= $u['id'] ?>">
                            <input type="hidden" name="action" value="delete">
                            <button class="btn small danger" type="submit" title="<?= _e('delete_title') ?>">
                                <?= icon('trash') ?>
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </td>
        </tr>
    <?php endforeach; ?>
    <?php if (!$users): ?>
        <tr><td colspan="8" style="text-align:center;padding:32px;color:var(--text-muted)">
            <?= _e('no_users_found_tbl') ?>
        </td></tr>
    <?php endif; ?>
    </tbody>
</table>
</div>
</div>

<?php page_footer(); ?>
<!-- ================================================================
     RESET PASSWORD MODAL
     ================================================================ -->
<div id="resetPwOverlay" role="dialog" aria-modal="true" aria-labelledby="resetPwTitle"
     style="display:none;position:fixed;inset:0;z-index:9000;
            background:rgba(0,0,0,.45);backdrop-filter:blur(2px);
            align-items:center;justify-content:center;padding:16px"
     onclick="if(event.target===this)closeResetPw()">

  <div style="background:#fff;border-radius:16px;box-shadow:0 20px 60px rgba(0,0,0,.2);
              width:100%;max-width:420px;padding:28px 28px 24px;position:relative;animation:resetFadeIn .2s ease">

    <!-- Close button -->
    <button type="button" onclick="closeResetPw()"
            style="position:absolute;top:16px;right:16px;background:none;border:none;cursor:pointer;
                   color:var(--text-muted);padding:4px;border-radius:6px;line-height:0"
            aria-label="Close">
      <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor"
           stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="width:18px;height:18px">
        <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
      </svg>
    </button>

    <!-- Header -->
    <div style="display:flex;align-items:center;gap:12px;margin-bottom:20px">
      <div style="width:42px;height:42px;border-radius:11px;background:var(--primary-light);
                  display:flex;align-items:center;justify-content:center;color:var(--primary);flex-shrink:0">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor"
             stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:20px;height:20px">
          <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
        </svg>
      </div>
      <div>
        <div id="resetPwTitle" style="font-size:15px;font-weight:700;color:var(--text-primary)"></div>
        <div style="font-size:12.5px;color:var(--text-secondary);margin-top:1px"><?= _e('reset_pw_subtitle') ?></div>
      </div>
    </div>

    <!-- Error message (hidden by default) -->
    <div id="resetPwError" style="display:none;padding:10px 12px;background:var(--danger-light);
         border:1px solid #FECACA;border-radius:8px;color:#991B1B;font-size:13px;margin-bottom:14px"></div>

    <form id="resetPwForm" method="post" action="users.php" autocomplete="off">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="reset_password">
      <input type="hidden" name="uid"    id="resetPwUid" value="">

      <!-- New password -->
      <div style="margin-bottom:14px">
        <label style="display:block;font-size:12px;font-weight:600;color:var(--text-secondary);
                      text-transform:uppercase;letter-spacing:.04em;margin-bottom:5px">
          <?= _e('reset_pw_new_label') ?> <span style="color:var(--danger)">*</span>
        </label>
        <div style="position:relative">
          <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor"
               stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
               style="position:absolute;left:11px;top:50%;transform:translateY(-50%);
                      width:15px;height:15px;color:var(--text-muted);pointer-events:none">
            <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
          </svg>
          <input type="password" name="new_password" id="resetPwNew" required minlength="6"
                 autocomplete="new-password"
                 placeholder="<?= _e('reset_pw_placeholder') ?>"
                 oninput="checkResetMatch()"
                 style="width:100%;padding:10px 38px 10px 36px;border:1.5px solid var(--border);
                        border-radius:8px;font-size:14px;box-sizing:border-box">
          <button type="button" onclick="toggleResetPw('resetPwNew',this)"
                  style="position:absolute;right:10px;top:50%;transform:translateY(-50%);
                         background:none;border:none;color:var(--text-muted);cursor:pointer;line-height:0">
            <?= icon('eye') ?>
          </button>
        </div>
        <!-- Strength bar -->
        <div id="resetStrengthWrap" style="margin-top:6px;display:none">
          <div style="height:4px;border-radius:3px;background:var(--border);overflow:hidden">
            <div id="resetStrengthBar" style="height:100%;width:0;border-radius:3px;transition:width .3s,background .3s"></div>
          </div>
          <div id="resetStrengthLbl" style="font-size:11.5px;font-weight:600;margin-top:3px;color:var(--text-muted)"></div>
        </div>
      </div>

      <!-- Confirm password -->
      <div style="margin-bottom:20px">
        <label style="display:block;font-size:12px;font-weight:600;color:var(--text-secondary);
                      text-transform:uppercase;letter-spacing:.04em;margin-bottom:5px">
          <?= _e('reset_pw_confirm_label') ?> <span style="color:var(--danger)">*</span>
        </label>
        <div style="position:relative">
          <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor"
               stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
               style="position:absolute;left:11px;top:50%;transform:translateY(-50%);
                      width:15px;height:15px;color:var(--text-muted);pointer-events:none">
            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>
          </svg>
          <input type="password" name="new_password2" id="resetPwConfirm" required minlength="6"
                 autocomplete="new-password"
                 placeholder="<?= _e('reset_pw_confirm_ph') ?>"
                 oninput="checkResetMatch()"
                 style="width:100%;padding:10px 38px 10px 36px;border:1.5px solid var(--border);
                        border-radius:8px;font-size:14px;box-sizing:border-box">
          <button type="button" onclick="toggleResetPw('resetPwConfirm',this)"
                  style="position:absolute;right:10px;top:50%;transform:translateY(-50%);
                         background:none;border:none;color:var(--text-muted);cursor:pointer;line-height:0">
            <?= icon('eye') ?>
          </button>
        </div>
        <div id="resetMatchRow" style="display:flex;align-items:center;gap:5px;font-size:12.5px;
             font-weight:600;min-height:18px;margin-top:5px"></div>
      </div>

      <!-- Actions -->
      <div style="display:flex;gap:8px">
        <button type="submit" id="resetPwSubmit" class="btn primary" style="flex:1;justify-content:center">
          <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor"
               stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:14px;height:14px">
            <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
          </svg>
          <?= _e('reset_pw_btn') ?>
        </button>
        <button type="button" class="btn" onclick="closeResetPw()" style="flex:1;justify-content:center">
          <?= _e('reset_pw_cancel') ?>
        </button>
      </div>
    </form>
  </div>
</div>

<style>
@keyframes resetFadeIn {
  from { opacity:0; transform:translateY(-12px) scale(.97); }
  to   { opacity:1; transform:translateY(0)     scale(1);   }
}
</style>

<script>
var RESET_PW_TITLE    = <?= json_encode(__('reset_pw_title', ['name' => '___NAME___'])) ?>;
var RESET_PW_MATCH_OK = <?= json_encode(__('pw_match_ok')) ?>;
var RESET_PW_NO_MATCH = <?= json_encode(__('pw_no_match_err')) ?>;
var RESET_STRENGTH    = [
  '',
  <?= json_encode(__('pw_weak_lbl')) ?>,
  <?= json_encode(__('pw_fair_lbl')) ?>,
  <?= json_encode(__('pw_good_lbl')) ?>,
  <?= json_encode(__('pw_strong_lbl')) ?>,
  <?= json_encode(__('pw_vstrong_lbl')) ?>
];
var RESET_STR_COLORS = ['','#EF4444','#F59E0B','#F59E0B','#10B981','#10B981'];
var EYE    = <?= json_encode(icon('eye')) ?>;
var EYEOFF = <?= json_encode(icon('eye-off')) ?>;

function openResetPw(uid, name) {
  document.getElementById('resetPwUid').value    = uid;
  document.getElementById('resetPwTitle').textContent = RESET_PW_TITLE.replace('___NAME___', name);
  document.getElementById('resetPwNew').value    = '';
  document.getElementById('resetPwConfirm').value= '';
  document.getElementById('resetPwError').style.display = 'none';
  document.getElementById('resetMatchRow').innerHTML = '';
  document.getElementById('resetStrengthWrap').style.display = 'none';
  document.getElementById('resetStrengthBar').style.width    = '0';

  var overlay = document.getElementById('resetPwOverlay');
  overlay.style.display = 'flex';
  setTimeout(function(){ document.getElementById('resetPwNew').focus(); }, 60);
  document.addEventListener('keydown', resetPwEscHandler);
}

function closeResetPw() {
  document.getElementById('resetPwOverlay').style.display = 'none';
  document.removeEventListener('keydown', resetPwEscHandler);
}

function resetPwEscHandler(e) {
  if (e.key === 'Escape') closeResetPw();
}

function checkResetMatch() {
  var pw1  = document.getElementById('resetPwNew').value;
  var pw2  = document.getElementById('resetPwConfirm').value;
  var row  = document.getElementById('resetMatchRow');
  var checkSvg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="width:14px;height:14px"><polyline points="20 6 9 17 4 12"/></svg>';
  var crossSvg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="width:14px;height:14px"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>';

  // Strength
  var wrap = document.getElementById('resetStrengthWrap');
  if (pw1) {
    wrap.style.display = 'block';
    var score = 0;
    if (pw1.length >= 6)             score++;
    if (pw1.length >= 10)            score++;
    if (/[A-Z]/.test(pw1))           score++;
    if (/[0-9]/.test(pw1))           score++;
    if (/[^A-Za-z0-9]/.test(pw1))   score++;
    score = Math.min(score, 5);
    document.getElementById('resetStrengthBar').style.width    = (score * 20) + '%';
    document.getElementById('resetStrengthBar').style.background = RESET_STR_COLORS[score];
    document.getElementById('resetStrengthLbl').textContent    = RESET_STRENGTH[score];
    document.getElementById('resetStrengthLbl').style.color    = RESET_STR_COLORS[score];
  } else {
    wrap.style.display = 'none';
  }

  // Match indicator
  if (!pw2) { row.innerHTML = ''; return; }
  if (pw1 === pw2) {
    row.style.color   = 'var(--success)';
    row.innerHTML = checkSvg + ' ' + RESET_PW_MATCH_OK;
  } else {
    row.style.color   = 'var(--danger)';
    row.innerHTML = crossSvg + ' ' + RESET_PW_NO_MATCH;
  }
}

function toggleResetPw(inputId, btn) {
  var inp = document.getElementById(inputId);
  if (inp.type === 'password') { inp.type = 'text';     btn.innerHTML = EYEOFF; }
  else                          { inp.type = 'password'; btn.innerHTML = EYE;    }
}

// Client-side pre-validate before submit
document.getElementById('resetPwForm').addEventListener('submit', function(e) {
  var pw1  = document.getElementById('resetPwNew').value;
  var pw2  = document.getElementById('resetPwConfirm').value;
  var errDiv = document.getElementById('resetPwError');
  errDiv.style.display = 'none';
  if (pw1.length < 6) {
    e.preventDefault();
    errDiv.textContent    = <?= json_encode(__('reset_pw_too_short')) ?>;
    errDiv.style.display  = 'block';
    return;
  }
  if (pw1 !== pw2) {
    e.preventDefault();
    errDiv.textContent    = <?= json_encode(__('reset_pw_mismatch')) ?>;
    errDiv.style.display  = 'block';
    return;
  }
});
</script>
