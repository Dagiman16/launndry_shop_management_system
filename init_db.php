<?php
/**
 * One-time database initializer.
 * Visit this URL once after deploy: https://your-app.railway.app/init_db.php
 * DELETE this file after running it.
 */

// Simple token protection — change this before deploying
$token = $_GET['token'] ?? '';
if ($token !== 'setup2024') {
    http_response_code(403);
    exit('403 Forbidden — pass ?token=setup2024');
}

$host = getenv('DB_HOST') ?: 'localhost';
$name = getenv('DB_NAME') ?: 'railway';
$user = getenv('DB_USER') ?: 'root';
$pass = getenv('DB_PASS') !== false ? getenv('DB_PASS') : '';

try {
    // Connect without selecting DB first so we can create it if needed
    $pdo = new PDO("mysql:host=$host;charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);

    // Create DB if it doesn't exist
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `$name`");

    // Read and execute the SQL dump
    $sql = file_get_contents(__DIR__ . '/clean_laundry_full.sql');

    // Strip comments and split into individual statements
    $sql = preg_replace('/--[^\n]*\n/', "\n", $sql);
    $sql = preg_replace('/\/\*.*?\*\//s', '', $sql);
    $statements = array_filter(array_map('trim', explode(';', $sql)));

    $count = 0;
    foreach ($statements as $stmt) {
        if ($stmt !== '') {
            $pdo->exec($stmt);
            $count++;
        }
    }

    echo '<h2 style="font-family:sans-serif;color:green">✅ Database initialized successfully!</h2>';
    echo "<p style='font-family:sans-serif'>$count statements executed.</p>";
    echo '<p style="font-family:sans-serif;color:red"><strong>⚠️ Delete this file (init_db.php) now for security!</strong></p>';
    echo '<p style="font-family:sans-serif"><a href="/">Go to the app →</a></p>';

} catch (PDOException $e) {
    http_response_code(500);
    echo '<h2 style="font-family:sans-serif;color:red">❌ Error</h2>';
    echo '<pre>' . htmlspecialchars($e->getMessage()) . '</pre>';
}
