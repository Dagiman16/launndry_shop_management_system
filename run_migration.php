<?php
/**
 * CLEAN LAUNDRY – Database Migration Runner
 * ==========================================
 * Visit once: http://localhost/laundry-shop-system/run_migration.php
 * Delete this file after a successful migration.
 */

// ---- DB connection (independent of config.php) ----
$dbHost = getenv('DB_HOST') ?: 'localhost';
$dbName = getenv('DB_NAME') ?: 'laundry_db';
$dbUser = getenv('DB_USER') ?: 'root';
$dbPass = getenv('DB_PASS') !== false ? getenv('DB_PASS') : '';

$migrationFile = __DIR__ . '/migration.sql';
$results       = [];
$hasError      = false;

try {
    $pdo = new PDO(
        "mysql:host={$dbHost};dbname={$dbName};charset=utf8mb4",
        $dbUser, $dbPass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
} catch (PDOException $e) {
    die('<div style="font-family:sans-serif;color:red;padding:30px">
        <h2>❌ Cannot Connect to Database</h2>
        <pre>' . htmlspecialchars($e->getMessage()) . '</pre>
        <p>Make sure MySQL is running and <code>config.php</code> credentials are correct.</p>
    </div>');
}

if (!file_exists($migrationFile)) {
    die('<div style="font-family:sans-serif;color:red;padding:30px">
        ❌ <strong>migration.sql not found</strong> in ' . htmlspecialchars(__DIR__) . '
    </div>');
}

// ---- Parse and execute SQL statements ----
$raw = file_get_contents($migrationFile);

// Remove SQL comments
$raw = preg_replace('/--[^\n]*/', '', $raw);
$raw = preg_replace('/\/\*.*?\*\//s', '', $raw);

// Split by semicolons but respect DELIMITER changes
// Handle the DELIMITER $$ ... DELIMITER ; block for the stored procedure
$pdo->exec('SET foreign_key_checks = 0');

// Split at semicolons for regular statements, but handle DELIMITER blocks manually
$lines       = explode("\n", $raw);
$statements  = [];
$buffer      = '';
$delimiter   = ';';

foreach ($lines as $line) {
    $trimmed = trim($line);
    if (stripos($trimmed, 'DELIMITER') === 0) {
        $newDelim = trim(substr($trimmed, 9));
        if ($newDelim !== '' && $buffer !== '') {
            $statements[] = trim($buffer);
            $buffer = '';
        }
        $delimiter = $newDelim ?: ';';
        continue;
    }
    $buffer .= $line . "\n";
    if ($delimiter === ';') {
        // Check if line ends a statement
        if (substr(rtrim($line), -1) === ';') {
            $stmt = trim($buffer);
            if ($stmt !== '' && $stmt !== ';') {
                $statements[] = rtrim($stmt, ';');
            }
            $buffer = '';
        }
    } else {
        // Inside DELIMITER $$ block
        if (strpos($buffer, $delimiter) !== false) {
            $stmt = trim(str_replace($delimiter, '', $buffer));
            if ($stmt !== '') {
                $statements[] = $stmt;
            }
            $buffer = '';
        }
    }
}
if (trim($buffer) !== '') {
    $statements[] = trim($buffer);
}

foreach ($statements as $stmt) {
    $stmt = trim($stmt);
    if ($stmt === '' || $stmt === ';') continue;

    try {
        $pdo->exec($stmt);
        $preview = htmlspecialchars(mb_strimwidth(preg_replace('/\s+/', ' ', $stmt), 0, 90, '…'));
        $results[] = ['ok' => true, 'msg' => $preview];
    } catch (PDOException $e) {
        $code = (int)($e->errorInfo[1] ?? 0);
        // Codes that are safely ignorable (already-exists type errors)
        $ignorable = [1060, 1061, 1062, 1091, 1050, 1304];
        $preview   = htmlspecialchars(mb_strimwidth(preg_replace('/\s+/', ' ', $stmt), 0, 90, '…'));
        if (in_array($code, $ignorable, true)) {
            $results[] = ['ok' => 'skip', 'msg' => $preview . ' <em style="opacity:.7">(skipped – already exists)</em>'];
        } else {
            $results[] = ['ok' => false, 'msg' => $preview . '<br><small style="color:#b91c1c">'
                . htmlspecialchars($e->getMessage()) . '</small>'];
            $hasError = true;
        }
    }
}

$pdo->exec('SET foreign_key_checks = 1');

// ---- Set correct bcrypt passwords for demo users ----
$demoUsers = [
    ['manager', 'manager123', 'Manager'],
    ['cashier', 'cashier123', 'Cashier'],
];
foreach ($demoUsers as [$uname, $pw, $label]) {
    try {
        $hash = password_hash($pw, PASSWORD_BCRYPT, ['cost' => 10]);
        $pdo->prepare('UPDATE users SET password_hash = ? WHERE username = ?')
            ->execute([$hash, $uname]);
        $results[] = ['ok' => true, 'msg' => "Set password hash for <strong>{$label}</strong> ({$uname})"];
    } catch (PDOException $e) {
        $results[] = ['ok' => false, 'msg' => "Failed to set hash for {$uname}: " . htmlspecialchars($e->getMessage())];
        $hasError  = true;
    }
}

// ---- Verify critical tables exist ----
$checks = ['roles', 'permissions', 'role_permissions', 'user_activity_logs'];
foreach ($checks as $tbl) {
    $exists = (bool)$pdo->query("SHOW TABLES LIKE '{$tbl}'")->fetchColumn();
    $results[] = ['ok' => $exists, 'msg' => "Table <code>{$tbl}</code> " . ($exists ? 'exists ✓' : 'MISSING ✗')];
    if (!$exists) $hasError = true;
}

// ---- Verify users columns ----
$cols    = $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
$needed  = ['email', 'phone', 'profile_image', 'is_active', 'created_at', 'updated_at'];
foreach ($needed as $col) {
    $ok        = in_array($col, $cols, true);
    $results[] = ['ok' => $ok, 'msg' => "Column <code>users.{$col}</code> " . ($ok ? 'exists ✓' : 'MISSING ✗')];
    if (!$ok) $hasError = true;
}

// ---- Count seeded permissions ----
try {
    $permCount = (int)$pdo->query("SELECT COUNT(*) FROM permissions")->fetchColumn();
    $results[] = ['ok' => $permCount >= 14, 'msg' => "{$permCount} permissions seeded (expected 14+)"];
    if ($permCount < 14) $hasError = true;
} catch (PDOException $e) {
    $results[] = ['ok' => false, 'msg' => 'Could not count permissions: ' . htmlspecialchars($e->getMessage())];
    $hasError  = true;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Migration – CLEAN LAUNDRY</title>
<style>
  *{box-sizing:border-box;margin:0;padding:0}
  body{font-family:'Segoe UI',system-ui,sans-serif;background:#F4F7FC;color:#172B4D;padding:24px}
  .card{background:#fff;border-radius:14px;padding:28px 32px;max-width:900px;margin:0 auto;
        box-shadow:0 4px 24px rgba(0,0,0,.09)}
  .brand{display:flex;align-items:center;gap:14px;margin-bottom:24px;padding-bottom:16px;
         border-bottom:1px solid #E2E8F0}
  .brand-icon{width:48px;height:48px;background:linear-gradient(135deg,#0B1F45,#1769F5);
              border-radius:12px;display:flex;align-items:center;justify-content:center;color:#fff;font-size:22px}
  .brand-name{font-size:20px;font-weight:800;color:#0B1F45}
  .brand-sub{font-size:12px;color:#64748B}
  h1{font-size:18px;font-weight:700;margin-bottom:4px}
  .sub{color:#64748B;font-size:13px;margin-bottom:20px}
  .row{display:flex;align-items:flex-start;gap:10px;padding:7px 12px;border-radius:6px;
       font-size:12.5px;font-family:monospace;margin-bottom:3px;line-height:1.5}
  .ok  {background:#D1FAE5;color:#065F46}
  .skip{background:#FEF3C7;color:#92400E}
  .fail{background:#FEE2E2;color:#991B1B}
  .icon{flex-shrink:0;font-size:14px;width:18px;text-align:center}
  .summary{margin-top:24px;padding:16px 20px;border-radius:10px;font-size:14px;font-weight:600;
           display:flex;align-items:center;gap:10px}
  .summary.good{background:#D1FAE5;color:#065F46}
  .summary.bad {background:#FEE2E2;color:#991B1B}
  .warn{background:#FFFBEB;border:1px solid #FDE68A;border-radius:8px;padding:14px 18px;
        margin-top:16px;font-size:13px;color:#92400E;line-height:1.6}
  .actions{margin-top:20px;display:flex;gap:10px;flex-wrap:wrap}
  a.btn{display:inline-block;padding:10px 22px;border-radius:8px;text-decoration:none;
        font-size:13.5px;font-weight:600}
  .btn-primary{background:linear-gradient(135deg,#1769F5,#3B82F6);color:#fff}
  .btn-secondary{background:#fff;color:#172B4D;border:1px solid #CBD5E1}
  code{background:#F1F5F9;padding:1px 5px;border-radius:4px;font-size:12px}
  .section-title{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;
                 color:#94A3B8;margin:16px 0 6px}
</style>
</head>
<body>
<div class="card">

  <div class="brand">
    <div class="brand-icon">👕</div>
    <div>
      <div class="brand-name">CLEAN LAUNDRY</div>
      <div class="brand-sub">Database Migration Runner</div>
    </div>
  </div>

  <h1>Running migration.sql</h1>
  <p class="sub">Database: <strong><?= htmlspecialchars($dbName) ?></strong> @ <?= htmlspecialchars($dbHost) ?></p>

  <div class="section-title">SQL Statements</div>
  <?php foreach ($results as $r):
    $cls = $r['ok'] === true ? 'ok' : ($r['ok'] === 'skip' ? 'skip' : 'fail');
    $ico = $r['ok'] === true ? '✓' : ($r['ok'] === 'skip' ? '⊘' : '✗');
  ?>
    <div class="row <?= $cls ?>">
      <span class="icon"><?= $ico ?></span>
      <span><?= $r['msg'] ?></span>
    </div>
  <?php endforeach; ?>

  <?php if (!$hasError): ?>
    <div class="summary good">
      ✅ Migration completed successfully! All tables and columns are ready.
    </div>
  <?php else: ?>
    <div class="summary bad">
      ❌ Migration finished with errors. Check the red items above, then refresh to retry.
    </div>
  <?php endif; ?>

  <div class="warn">
    ⚠️ <strong>Security notice:</strong>
    Delete <code>run_migration.php</code> after a successful migration.
    This file should not remain accessible on a production server.
  </div>

  <div class="actions">
    <?php if (!$hasError): ?>
      <a class="btn btn-primary" href="login.php">Go to Login →</a>
    <?php endif; ?>
    <a class="btn btn-secondary" href="run_migration.php">↺ Re-run Migration</a>
  </div>

  <div style="margin-top:24px;padding-top:16px;border-top:1px solid #E2E8F0;font-size:12px;color:#94A3B8">
    <strong>Demo credentials after migration:</strong><br>
    admin / admin123 &bull; manager / manager123 &bull; cashier / cashier123 &bull; staff / staff123
  </div>

</div>
</body>
</html>
