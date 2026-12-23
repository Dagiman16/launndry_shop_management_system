<?php
require 'config.php';
require_permission('manage_roles');
$pdo    = db();
$error  = '';
$action = $_GET['action'] ?? 'list';
$rid    = (int) ($_GET['id'] ?? 0);

// ---- Detect new tables ----
$rolesExist = (bool) $pdo->query("SHOW TABLES LIKE 'roles'")->fetchColumn();
$permsExist = (bool) $pdo->query("SHOW TABLES LIKE 'permissions'")->fetchColumn();

if (!$rolesExist || !$permsExist) {
    page_header('Role Management');
    echo '<div class="alert warning" style="display:flex;align-items:center;gap:12px">';
    echo '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:24px;height:24px;flex-shrink:0"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>';
    echo '<div><strong>Database migration required.</strong> The <code>roles</code> and <code>permissions</code> tables do not exist yet.<br>';
    echo 'You must run the database migration before using Role Management.<br><br>';
    echo '<a href="run_migration.php" class="btn primary">▶ Run Migration Now</a>&nbsp;';
    echo '<a href="index.php" class="btn">Go to Dashboard</a></div></div>';
    page_footer();
    exit;
}

// ---- SAVE ROLE ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_role'])) {
    verify_csrf();
    $name    = preg_replace('/[^a-z0-9_]/', '', strtolower(trim($_POST['name'] ?? '')));
    $display = trim($_POST['display_name'] ?? '');
    $perms   = (array) ($_POST['perms'] ?? []);

    if (mb_strlen($name) < 2) {
        $error = 'Role name must be at least 2 characters (lowercase letters, digits, underscore).';
    } elseif (mb_strlen($display) < 2) {
        $error = 'Display name is required.';
    }

    if (!$error) {
        $pdo->beginTransaction();
        try {
            if ($rid) {
                // Allow display_name update for ALL roles including system ones
                $pdo->prepare('UPDATE roles SET display_name=? WHERE id=?')
                    ->execute([$display, $rid]);
                $pdo->prepare('DELETE FROM role_permissions WHERE role_id=?')->execute([$rid]);
                $usedRid = $rid;
            } else {
                $dup = $pdo->prepare('SELECT id FROM roles WHERE name=?');
                $dup->execute([$name]);
                if ($dup->fetch()) {
                    throw new RuntimeException('A role with the key "' . $name . '" already exists.');
                }
                $pdo->prepare('INSERT INTO roles (name, display_name) VALUES (?,?)')->execute([$name, $display]);
                $usedRid = (int) $pdo->lastInsertId();
            }
            if ($perms) {
                $ins = $pdo->prepare('INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (?,?)');
                foreach ($perms as $pid) {
                    $ins->execute([$usedRid, (int) $pid]);
                }
            }
            $pdo->commit();
            flash('Role saved.');
            redirect('roles.php');
        } catch (RuntimeException $ex) {
            $pdo->rollBack();
            $error = $ex->getMessage();
        }
    }
}

// ---- DELETE ROLE ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_role'])) {
    verify_csrf();
    $delId = (int) ($_POST['del_id'] ?? 0);
    $r = $pdo->prepare('SELECT is_system, name FROM roles WHERE id=?');
    $r->execute([$delId]);
    $row = $r->fetch();
    if (!$row) {
        flash('Role not found.', 'error');
    } elseif ($row['is_system']) {
        flash('System roles cannot be deleted.', 'error');
    } else {
        $cu = $pdo->prepare('SELECT COUNT(*) FROM users WHERE role=?');
        $cu->execute([$row['name']]);
        if ((int) $cu->fetchColumn() > 0) {
            flash('Cannot delete a role that is assigned to users. Reassign users first.', 'error');
        } else {
            $pdo->prepare('DELETE FROM roles WHERE id=?')->execute([$delId]);
            flash('Role deleted.');
        }
    }
    redirect('roles.php');
}

$allRoles       = $pdo->query('SELECT * FROM roles ORDER BY is_system DESC, id')->fetchAll();
$allPermissions = $pdo->query('SELECT * FROM permissions ORDER BY group_name, label')->fetchAll();

// Group permissions by group_name
$permsByGroup = [];
foreach ($allPermissions as $p) {
    $permsByGroup[$p['group_name']][] = $p;
}

// Editing?
$editRole  = null;
$editPerms = [];
if ($action === 'edit' && $rid) {
    $s = $pdo->prepare('SELECT * FROM roles WHERE id=?');
    $s->execute([$rid]);
    $editRole = $s->fetch();
    if (!$editRole) {
        flash('Role not found.', 'error');
        redirect('roles.php');
    }
    $ep = $pdo->prepare('SELECT permission_id FROM role_permissions WHERE role_id=?');
    $ep->execute([$rid]);
    $editPerms = array_column($ep->fetchAll(), 'permission_id');
}

// Count users per role
$userCounts = [];
foreach ($pdo->query('SELECT role, COUNT(*) n FROM users GROUP BY role')->fetchAll() as $rr) {
    $userCounts[$rr['role']] = $rr['n'];
}

page_header('Role Management');
?>

<div class="page-header">
    <div>
        <div class="page-title">Role Management</div>
        <div class="page-subtitle">Define roles and assign permissions for each role</div>
    </div>
    <?php if ($action === 'list'): ?>
        <a class="btn primary" href="roles.php?action=new">
            <?= icon('plus') ?> New Role
        </a>
    <?php else: ?>
        <a class="btn" href="roles.php">← Back to Roles</a>
    <?php endif; ?>
</div>

<?php if ($error): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?>

<?php if ($action === 'edit' && $editRole): ?>
<!-- ==================== EDIT ROLE ==================== -->
<div class="panel" style="max-width:900px">
    <h2>Edit Role: <strong><?= e($editRole['display_name']) ?></strong>
        <?php if ($editRole['is_system']): ?>
            <span class="badge received" style="font-size:11px;vertical-align:middle">System Role</span>
        <?php endif; ?>
    </h2>
    <form method="post" class="form">
        <?= csrf_field() ?>
        <input type="hidden" name="save_role" value="1">
        <div class="row">
            <label>Role Key
                <input type="text" value="<?= e($editRole['name']) ?>" disabled style="background:var(--bg);color:var(--text-muted)">
                <small class="muted">Role keys cannot be changed.</small>
            </label>
            <label>Display Name <span style="color:var(--danger)">*</span>
                <input type="text" name="display_name" required value="<?= e($editRole['display_name']) ?>" placeholder="Human-readable name">
            </label>
        </div>

        <div style="margin-top:16px;margin-bottom:8px;font-weight:600;font-size:13px">Permissions</div>

        <?php foreach ($permsByGroup as $groupName => $groupPerms): ?>
        <div class="perm-group-label"><?= e($groupName) ?></div>
        <div class="permissions-grid" style="margin-bottom:12px">
            <?php foreach ($groupPerms as $p): ?>
            <div class="permission-item">
                <input type="checkbox" name="perms[]" id="pe_<?= $p['id'] ?>" value="<?= $p['id'] ?>"
                    <?= in_array((string)$p['id'], array_map('strval', $editPerms)) ? 'checked' : '' ?>>
                <label for="pe_<?= $p['id'] ?>"><?= e($p['label']) ?></label>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endforeach; ?>

        <div style="display:flex;gap:8px;margin-top:20px">
            <button class="btn primary" type="submit"><?= icon('check-circle') ?> Save Role</button>
            <a class="btn" href="roles.php">Cancel</a>
        </div>
    </form>
</div>

<?php elseif ($action === 'new'): ?>
<!-- ==================== NEW ROLE ==================== -->
<div class="panel" style="max-width:900px">
    <h2>Create New Role</h2>
    <form method="post" class="form">
        <?= csrf_field() ?>
        <input type="hidden" name="save_role" value="1">
        <div class="row">
            <label>Role Key <span style="color:var(--danger)">*</span>
                <input type="text" name="name" required placeholder="e.g. supervisor" pattern="[a-z0-9_]{2,}"
                    title="Lowercase letters, digits and underscores only">
                <small class="muted">Lowercase letters, digits, underscore. Cannot be changed later.</small>
            </label>
            <label>Display Name <span style="color:var(--danger)">*</span>
                <input type="text" name="display_name" required placeholder="e.g. Supervisor">
            </label>
        </div>

        <div style="margin-top:16px;margin-bottom:8px;font-weight:600;font-size:13px">Permissions</div>

        <?php foreach ($permsByGroup as $groupName => $groupPerms): ?>
        <div class="perm-group-label"><?= e($groupName) ?></div>
        <div class="permissions-grid" style="margin-bottom:12px">
            <?php foreach ($groupPerms as $p): ?>
            <div class="permission-item">
                <input type="checkbox" name="perms[]" id="pn_<?= $p['id'] ?>" value="<?= $p['id'] ?>">
                <label for="pn_<?= $p['id'] ?>"><?= e($p['label']) ?></label>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endforeach; ?>

        <div style="display:flex;gap:8px;margin-top:20px">
            <button class="btn primary" type="submit"><?= icon('check-circle') ?> Create Role</button>
            <a class="btn" href="roles.php">Cancel</a>
        </div>
    </form>
</div>

<?php else: ?>
<!-- ==================== ROLES LIST ==================== -->
<div class="panel" style="padding:0;overflow:hidden">
<div class="table-responsive">
<table>
    <thead><tr>
        <th>Role</th>
        <th>Key</th>
        <th class="num">Users</th>
        <th>Type</th>
        <th style="text-align:center">Actions</th>
    </tr></thead>
    <tbody>
    <?php foreach ($allRoles as $r): ?>
    <tr>
        <td><strong><?= e($r['display_name']) ?></strong></td>
        <td>
            <code style="background:var(--bg);padding:2px 8px;border-radius:4px;font-size:12.5px">
                <?= e($r['name']) ?>
            </code>
        </td>
        <td class="num"><?= (int)($userCounts[$r['name']] ?? 0) ?></td>
        <td>
            <?= $r['is_system']
                ? '<span class="badge received">System</span>'
                : '<span class="badge ready">Custom</span>' ?>
        </td>
        <td style="text-align:center">
            <div style="display:flex;gap:5px;justify-content:center">
                <a class="btn small" href="roles.php?action=edit&id=<?= $r['id'] ?>">
                    <?= icon('edit') ?> Edit Permissions
                </a>
                <?php if (!$r['is_system']): ?>
                <form method="post" onsubmit="return confirm('Delete this role?')" style="display:inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="delete_role" value="1">
                    <input type="hidden" name="del_id" value="<?= $r['id'] ?>">
                    <button class="btn small danger" type="submit"><?= icon('trash') ?></button>
                </form>
                <?php endif; ?>
            </div>
        </td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$allRoles): ?>
        <tr><td colspan="5" style="text-align:center;padding:32px;color:var(--text-muted)">
            No roles found. Run the database migration first.
        </td></tr>
    <?php endif; ?>
    </tbody>
</table>
</div>
</div>
<?php endif; ?>

<?php page_footer(); ?>
