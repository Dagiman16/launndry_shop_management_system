<?php
require 'config.php';

// ---- Prevent this page and anything after it being cached ----
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

// ---- Preserve the user's language preference across the logout ----
// Save it now so we can re-apply it after the session is destroyed.
$preservedLang = $_SESSION['lang'] ?? $_COOKIE['cl_lang'] ?? 'en';

// ---- Destroy the session completely ----
$_SESSION = [];

// Expire the session cookie
if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $p['path'],
        $p['domain'],
        $p['secure'],
        $p['httponly']
    );
}

session_destroy();

// ---- Re-start a fresh session and restore only the language ----
// A fresh session means user_id, role, etc. are gone — no way back.
session_start();
$_SESSION['lang'] = $preservedLang;
// Keep the language cookie alive
setcookie('cl_lang', $preservedLang, [
    'expires'  => time() + 365 * 24 * 3600,
    'path'     => '/',
    'samesite' => 'Lax',
    'httponly' => false,
]);

// Redirect to login — the HTML below is a belt-and-suspenders fallback
// for browsers that don't follow Location headers immediately.
header('Location: login.php');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta http-equiv="refresh" content="0;url=login.php">
<title>Logging out…</title>
</head>
<body>
<p>Logging out… <a href="login.php">Click here</a> if you are not redirected.</p>
</body>
</html>
