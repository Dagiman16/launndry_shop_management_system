<?php
/**
 * One-time database initializer for Railway / production.
 * Visit once after deploy: https://your-app.railway.app/init_db.php?token=setup2024
 * DELETE or rename this file after running it.
 */

$token = $_GET['token'] ?? '';
if ($token !== 'setup2024') {
    http_response_code(403);
    die('403 Forbidden — pass ?token=setup2024');
}

$host = getenv('DB_HOST') ?: 'localhost';
$name = getenv('DB_NAME') ?: 'railway';
$user = getenv('DB_USER') ?: 'root';
$pass = getenv('DB_PASS') !== false ? getenv('DB_PASS') : '';

$log = [];

try {
    // Connect without DB first so we can CREATE it if missing
    $pdo = new PDO(
        "mysql:host=$host;charset=utf8mb4",
        $user, $pass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $pdo->exec("CREATE DATABASE IF NOT EXISTS `$name`
                CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `$name`");
    $log[] = "✅ Using database: <strong>$name</strong>";

    // ----------------------------------------------------------------
    // Run the full SQL dump using multi-query so multi-row INSERTs
    // and stored syntax work correctly.
    // ----------------------------------------------------------------
    $sql = file_get_contents(__DIR__ . '/clean_laundry_full.sql');
    if (!$sql) {
        throw new RuntimeException('clean_laundry_full.sql not found.');
    }

    // Use PDO's ability to run the whole file — split on ";\n" carefully
    // to handle multi-line INSERTs, while skipping comment-only lines.
    $lines    = explode("\n", $sql);
    $buffer   = '';
    $executed = 0;
    $errors   = [];

    foreach ($lines as $line) {
        $trimmed = trim($line);
        // Skip full-line comments and blank lines (but keep them out of buffer)
        if ($trimmed === '' || str_starts_with($trimmed, '--')) {
            continue;
        }
        $buffer .= $line . "\n";

        // Execute when we hit a statement terminator
        if (str_ends_with(rtrim($line), ';')) {
            $stmt = trim($buffer);
            if ($stmt !== '' && $stmt !== ';') {
                try {
                    $pdo->exec($stmt);
                    $executed++;
                } catch (PDOException $ex) {
                    // Ignore "already exists" errors (table/index duplicates)
                    $code = $ex->errorInfo[1] ?? 0;
                    if (!in_array($code, [1050, 1060, 1061, 1062, 1067, 1091], true)) {
                        $errors[] = htmlspecialchars($ex->getMessage());
                    }
                }
            }
            $buffer = '';
        }
    }

    $log[] = "✅ SQL dump executed: <strong>$executed</strong> statements";
    if ($errors) {
        foreach ($errors as $err) {
            $log[] = "⚠️ Skipped (non-fatal): $err";
        }
    }

    // ----------------------------------------------------------------
    // Always ensure the admin account exists with the correct password.
    // This guarantees login even if the INSERT above was partially skipped.
    // ----------------------------------------------------------------
    $adminHash = password_hash('admin123', PASSWORD_BCRYPT);

    $exists = $pdo->query("SELECT COUNT(*) FROM users WHERE username='admin'")->fetchColumn();
    if ((int)$exists === 0) {
        $pdo->prepare("
            INSERT INTO users (username, password_hash, full_name, role, is_active)
            VALUES ('admin', ?, 'Dagim Sewnet', 'admin', 1)
        ")->execute([$adminHash]);
        $log[] = "✅ Admin user <strong>created</strong> (admin / admin123)";
    } else {
        // Reset the password in case the hash stored is different
        $pdo->prepare("
            UPDATE users SET password_hash = ?, role = 'admin', is_active = 1
            WHERE username = 'admin'
        ")->execute([$adminHash]);
        $log[] = "✅ Admin password <strong>reset</strong> to admin123";
    }

    // ----------------------------------------------------------------
    // Verify the login would work right now
    // ----------------------------------------------------------------
    $row = $pdo->query("SELECT password_hash FROM users WHERE username='admin'")->fetch();
    $loginWorks = $row && password_verify('admin123', $row['password_hash']);
    $log[] = $loginWorks
        ? "✅ Login verification: <strong>PASS</strong> — admin / admin123 will work"
        : "❌ Login verification: <strong>FAIL</strong> — hash mismatch, check PHP version";

} catch (Throwable $e) {
    http_response_code(500);
    echo '<h2 style="font-family:sans-serif;color:red">❌ Fatal Error</h2>';
    echo '<pre style="background:#fee;padding:12px;border-radius:6px">'
         . htmlspecialchars($e->getMessage()) . '</pre>';
    echo '<p style="font-family:sans-serif">Check your DB environment variables on Railway.</p>';
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>DB Init — Clean Laundry</title>
<style>
  body { font-family: system-ui, sans-serif; max-width: 640px; margin: 40px auto; padding: 0 20px; }
  h2   { color: #065F46; }
  ul   { list-style: none; padding: 0; }
  li   { padding: 7px 10px; margin: 4px 0; background: #F0FDF4;
         border-left: 4px solid #10B981; border-radius: 4px; font-size: 14px; }
  li.warn { background: #FFFBEB; border-color: #F59E0B; }
  .box  { margin-top: 24px; padding: 16px 20px; border-radius: 8px;
          background: #EFF6FF; border: 1px solid #BFDBFE; }
  .cred { font-size: 18px; font-weight: 700; color: #1D4ED8; }
  .del  { margin-top: 20px; padding: 14px; background: #FEF2F2;
          border: 1px solid #FECACA; border-radius: 8px; color: #991B1B; font-size: 13px; }
  a.btn { display:inline-block; margin-top:16px; padding:10px 22px;
          background:#1769F5; color:#fff; border-radius:8px; text-decoration:none;
          font-weight:600; font-size:14px; }
</style>
</head>
<body>

<h2>✅ Database Initialized</h2>

<ul>
<?php foreach ($log as $line): ?>
  <li><?= $line ?></li>
<?php endforeach; ?>
</ul>

<div class="box">
  <div style="font-size:13px;color:#1E40AF;margin-bottom:6px">Login credentials</div>
  <div class="cred">Username: admin</div>
  <div class="cred">Password: admin123</div>
</div>

<a class="btn" href="/">Go to Login Page →</a>

<div class="del">
  ⚠️ <strong>Security:</strong> Delete or rename <code>init_db.php</code> now.<br>
  Run in your terminal: <code>git rm init_db.php && git commit -m "Remove init_db.php" && git push</code>
</div>

</body>
</html>
