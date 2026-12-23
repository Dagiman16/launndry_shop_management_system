<?php
// ============================================================
// CLEAN LAUNDRY – Configuration
// ============================================================

// ---- Database -----------------------------------------------
define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_NAME', getenv('DB_NAME') ?: 'laundry_db');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');

// ---- Branding -----------------------------------------------
define('SITE_NAME',    'CLEAN LAUNDRY');
define('SITE_TAGLINE', 'Clean Clothes, Happy Customers!');
define('SITE_ADDRESS', 'Bole Road, Addis Ababa, Ethiopia');
define('SITE_PHONE',   '+251 911 000 000');

// ---- Currency (Ethiopian Birr) --------------------------------
define('CURRENCY', 'ETB ');   // e.g.  ETB 100.00

// ---- Business rules ------------------------------------------
define('EXPRESS_RATE',    0.50);   // express service adds 50% to subtotal
define('REGULAR_HOURS',   48);     // regular orders ready in 48 hours
define('EXPRESS_HOURS',   8);      // express orders ready in 8 hours

// ---- Upload settings -----------------------------------------
define('UPLOAD_DIR',      __DIR__ . '/uploads/profiles/');
define('UPLOAD_URL',      'uploads/profiles/');
define('MAX_UPLOAD_SIZE', 2 * 1024 * 1024);  // 2 MB

// ---- Timezone ------------------------------------------------
date_default_timezone_set('Africa/Addis_Ababa');

require __DIR__ . '/includes/functions.php';
require __DIR__ . '/includes/language.php';
