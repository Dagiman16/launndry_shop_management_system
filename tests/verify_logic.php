<?php
// Quick functional test for business logic — run from CLI or browser
define('DB_HOST',     'localhost');
define('DB_NAME',     'test');
define('DB_USER',     'root');
define('DB_PASS',     '');
define('SITE_NAME',   'Test');
define('SITE_ADDRESS','');
define('SITE_PHONE',  '');
define('CURRENCY',    '₱');
define('EXPRESS_RATE', 0.50);
define('REGULAR_HOURS', 48);
define('EXPRESS_HOURS', 8);
date_default_timezone_set('Asia/Manila');

require __DIR__ . '/../includes/functions.php';

$pass = 0; $fail = 0;
function check(string $label, bool $ok): void {
    global $pass, $fail;
    if ($ok) { echo "PASS: $label\n"; $pass++; }
    else      { echo "FAIL: $label\n"; $fail++; }
}

// price_order: min_qty enforcement
$service = ['id'=>1,'name'=>'Wash','unit'=>'kg','price'=>35.00,'min_qty'=>3.0];
$r = price_order([['service'=>$service,'qty'=>2.0]], false, 0);
check('min_qty enforcement (2kg -> 3kg min -> 105)', $r['total'] == 105.0);

// price_order: express fee
$r2 = price_order([['service'=>$service,'qty'=>5.0]], true, 0);
check('express fee (5kg @ 35 = 175, +50% = 87.50)', $r2['expressFee'] == 87.50);
check('express total = 262.50', $r2['total'] == 262.50);

// order_ref — rebranded to CL- prefix
check('order_ref(6) = CL-000006', order_ref(6) === 'CL-000006');
check('order_ref(1) = CL-000001', order_ref(1) === 'CL-000001');

// fmt_dt
check('fmt_dt formats correctly', fmt_dt('2026-12-19 10:00:00') === 'Dec 19, 2026 10:00 AM');

// money
check('money(1125.75)', money(1125.75) === '₱1,125.75');
check('money(0)', money(0) === '₱0.00');

// next_status
check('next_status(received) = washing',   next_status('received') === 'washing');
check('next_status(washing)  = drying',    next_status('washing')  === 'drying');
check('next_status(drying)   = folding',   next_status('drying')   === 'folding');
check('next_status(folding)  = ready',     next_status('folding')  === 'ready');
check('next_status(ready)    = null',      next_status('ready')    === null);
check('next_status(claimed)  = null',      next_status('claimed')  === null);

// status_badge
$oWashing  = ['status'=>'washing',  'due_at' => date('Y-m-d H:i:s', strtotime('+1 hour'))];
$oLate     = ['status'=>'received', 'due_at' => date('Y-m-d H:i:s', strtotime('-2 hours'))];
check('status_badge shows washing class',  strpos(status_badge($oWashing), 'washing') !== false);
check('status_badge late shows overdue',   strpos(status_badge($oLate), 'overdue') !== false);

// is_late
check('is_late past due_at = true',  is_late($oLate));
check('is_late future due_at = false', !is_late($oWashing));

// e() html escaping
check('e() escapes XSS', e('<script>') === '&lt;script&gt;');

// csrf_field (needs session)
$f = csrf_field();
check('csrf_field() returns input tag', strpos($f, '<input') !== false && strpos($f, 'csrf') !== false);

// icon() helper
check('icon(dashboard) returns SVG',  strpos(icon('dashboard'), '<svg') !== false);
check('icon(unknown) returns empty',  icon('no-such-icon') === '');

// csv_safe
check('csv_safe formula prefix',   csv_safe('=SUM(A1)') === "'=SUM(A1)");
check('csv_safe normal text',      csv_safe('Maria Santos') === 'Maria Santos');

echo "\n--- Results: $pass passed, $fail failed ---\n";
exit($fail > 0 ? 1 : 0);
