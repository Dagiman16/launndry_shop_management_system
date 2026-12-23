<?php
if (PHP_SAPI !== 'cli') {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
    // Initialize language from session/cookie/GET as early as possible
    // (language.php is loaded after functions.php, so we do a lightweight inline init here)
    if (isset($_GET['lang']) && in_array($_GET['lang'], ['en', 'am'], true)) {
        $_SESSION['lang'] = $_GET['lang'];
        setcookie('cl_lang', $_GET['lang'], time() + (365 * 24 * 3600), '/');
    }
    if (empty($_SESSION['lang'])) {
        $_SESSION['lang'] = $_COOKIE['cl_lang'] ?? 'en';
    }
}

/* ================================================================
   BASICS
   ================================================================ */

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        $pdo->exec("SET time_zone = '" . (new DateTime())->format('P') . "'");
    }
    return $pdo;
}

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function money($amount): string
{
    return CURRENCY . number_format((float) $amount, 2);
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function flash(?string $message = null, string $type = 'success')
{
    if ($message !== null) {
        $_SESSION['flash'] = ['msg' => $message, 'type' => $type];
        return null;
    }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

function csrf_field(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return '<input type="hidden" name="csrf" value="' . $_SESSION['csrf'] . '">';
}

function verify_csrf(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(400);
        exit('Invalid form token. Please go back and try again.');
    }
}

function valid_date(string $value): bool
{
    $d = DateTime::createFromFormat('!Y-m-d', $value);
    return $d && $d->format('Y-m-d') === $value;
}

function fmt_dt(?string $dt): string
{
    return $dt ? date('M j, Y g:i A', strtotime($dt)) : '';
}

function order_ref(int $id): string
{
    return 'CL-' . str_pad((string) $id, 6, '0', STR_PAD_LEFT);
}

function csv_safe($value): string
{
    $value = (string) $value;
    return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
}

/* ================================================================
   AUTH  –  Simple two-role system: ADMIN and STAFF
   ================================================================ */

function require_login(): void
{
    if (empty($_SESSION['user_id'])) {
        redirect('login.php');
    }
    // Prevent caching of authenticated pages so back-button after logout
    // cannot display stale protected content.
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
}

function is_admin(): bool
{
    return ($_SESSION['role'] ?? '') === 'admin';
}

function is_staff(): bool
{
    return ($_SESSION['role'] ?? '') === 'staff';
}

function require_admin(): void
{
    require_login();
    if (!is_admin()) {
        access_denied();
    }
}

function require_staff_or_admin(): void
{
    require_login();
    if (!is_admin() && !is_staff()) {
        access_denied();
    }
}

function current_user_id(): int
{
    return (int) ($_SESSION['user_id'] ?? 0);
}

/**
 * Returns true when the current user may perform the given action.
 *
 * ADMIN  – unrestricted access to everything.
 * STAFF  – laundry operations only (view/update orders, view customers,
 *           record payments, generate receipts, own profile).
 *
 * No external permission tables needed – purely role-based.
 */
function has_permission(string $perm): bool
{
    if (is_admin()) {
        return true;          // admin can do anything
    }

    // Staff permission whitelist
    static $staffPerms = [
        'view_dashboard',
        'view_orders',
        'manage_orders',      // advance status, record payment, claim
        'view_customers',
        'manage_payments',
        'view_payments',
        'generate_receipts',
        'manage_profile',
    ];

    return in_array($perm, $staffPerms, true);
}

function require_permission(string $perm): void
{
    require_login();
    if (!has_permission($perm)) {
        access_denied();
    }
}

function access_denied(): void
{
    http_response_code(403);
    $siteName = defined('SITE_NAME') ? SITE_NAME : 'Clean Laundry';
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<title>Access Denied – ' . e($siteName) . '</title>';
    echo '<link rel="stylesheet" href="assets/style.css"></head><body>';
    echo '<div style="display:flex;align-items:center;justify-content:center;min-height:100vh;';
    echo 'flex-direction:column;gap:16px;text-align:center;padding:24px">';
    echo '<div style="font-size:64px">🔒</div>';
    echo '<h1 style="font-size:28px;color:#172B4D">Access Denied</h1>';
    echo '<p style="color:#64748B;max-width:380px">You do not have permission to access this page.</p>';
    echo '<a href="index.php" class="btn primary">Go to Dashboard</a>';
    echo '</div></body></html>';
    exit;
}

// Legacy alias kept so existing calls still work
function require_permission_denied(): void { access_denied(); }

/* ================================================================
   PROFILE HELPERS
   ================================================================ */

function get_user_avatar_url(?string $profileImage): string
{
    if ($profileImage && file_exists(UPLOAD_DIR . $profileImage)) {
        return UPLOAD_URL . e($profileImage);
    }
    return 'assets/default-avatar.svg';
}

function current_user_avatar(): string
{
    return get_user_avatar_url($_SESSION['profile_image'] ?? null);
}

function ensure_upload_dir(): void
{
    if (!is_dir(UPLOAD_DIR)) {
        mkdir(UPLOAD_DIR, 0755, true);
    }
}

/* ================================================================
   LAUNDRY RULES
   ================================================================ */

const STATUS_FLOW = ['received', 'washing', 'drying', 'folding', 'ready', 'claimed'];
const STATUS_LABELS = [
    'received'  => 'Received',
    'washing'   => 'Washing',
    'drying'    => 'Drying',
    'folding'   => 'Folding',
    'ready'     => 'Ready for pickup',
    'claimed'   => 'Claimed',
    'cancelled' => 'Cancelled',
];

/** Translated label for an order status key. */
function status_label(string $s): string
{
    if (function_exists('__')) {
        $label = __('status_' . $s);
        if ($label !== ('status_' . $s)) return $label;
    }
    return STATUS_LABELS[$s] ?? $s;
}

/** Translated label for a service unit (kg / piece / load). */
function unit_label(string $u): string
{
    if (function_exists('__')) {
        $label = __('unit_' . $u);
        if ($label !== ('unit_' . $u)) return $label;
    }
    return $u;
}

function charged_qty(float $qty, float $minQty): float
{
    return round(max($qty, $minQty), 2);
}

function price_order(array $lines, bool $express, float $discount): array
{
    if (!$lines) {
        throw new InvalidArgumentException(__('at_least_one_service'));
    }
    $priced   = [];
    $subtotal = 0.0;
    foreach ($lines as $line) {
        $s   = $line['service'];
        $qty = round((float) $line['qty'], 2);
        if ($qty <= 0) {
            throw new InvalidArgumentException(__('err_qty_gt_zero', ['name' => $s['name']]));
        }
        if ($s['unit'] !== 'kg' && floor($qty) != $qty) {
            throw new InvalidArgumentException(__('err_whole_number', ['name' => $s['name'], 'unit' => unit_label($s['unit'])]));
        }
        $charged   = charged_qty($qty, (float) $s['min_qty']);
        $lineTotal = round($charged * (float) $s['price'], 2);
        $priced[]  = [
            'service_id'  => (int) $s['id'],
            'name'        => $s['name'],
            'unit'        => $s['unit'],
            'qty'         => $qty,
            'charged_qty' => $charged,
            'unit_price'  => (float) $s['price'],
            'line_total'  => $lineTotal,
        ];
        $subtotal += $lineTotal;
    }
    $subtotal   = round($subtotal, 2);
    $expressFee = $express ? round($subtotal * EXPRESS_RATE, 2) : 0.0;
    if ($discount < 0 || $discount > $subtotal + $expressFee) {
        throw new InvalidArgumentException(__('err_discount_range'));
    }
    $total = round($subtotal + $expressFee - $discount, 2);
    return compact('priced', 'subtotal', 'expressFee', 'discount', 'total');
}

function due_time(string $receivedAt, bool $express): string
{
    $hours = $express ? EXPRESS_HOURS : REGULAR_HOURS;
    return date('Y-m-d H:i:s', strtotime($receivedAt . " +$hours hours"));
}

function active_services(PDO $pdo): array
{
    return $pdo->query('SELECT * FROM services WHERE is_active = 1 ORDER BY id')->fetchAll();
}

function create_order(PDO $pdo, int $customerId, array $items, bool $express, float $discount,
                      float $downPayment, string $method, ?string $notes, int $userId,
                      ?string $txnRef = null): int
{
    $stmt = $pdo->prepare('SELECT id FROM customers WHERE id = ?');
    $stmt->execute([$customerId]);
    if (!$stmt->fetch()) {
        throw new InvalidArgumentException(__('err_choose_customer'));
    }
    $services = [];
    foreach (active_services($pdo) as $s) {
        $services[(int) $s['id']] = $s;
    }
    $lines = [];
    foreach ($items as $it) {
        $sid = (int) ($it['service_id'] ?? 0);
        if ($sid === 0 && (string) ($it['qty'] ?? '') === '') {
            continue;
        }
        if (!isset($services[$sid])) {
            throw new InvalidArgumentException(__('choose_service_valid'));
        }
        $lines[] = ['service' => $services[$sid], 'qty' => (float) $it['qty']];
    }
    $p = price_order($lines, $express, $discount);
    if ($downPayment < 0 || $downPayment > $p['total']) {
        throw new InvalidArgumentException(__('err_downpay_range', ['amount' => money($p['total'])]));
    }
    if (!in_array($method, ['cash', 'telebirr', 'cbe'], true)) {
        throw new InvalidArgumentException(__('err_unknown_method'));
    }
    // Validate txn_ref for digital methods
    $txnRef = trim((string)($txnRef ?? ''));
    if ($downPayment > 0 && in_array($method, ['telebirr', 'cbe'], true) && $txnRef === '') {
        throw new InvalidArgumentException(__('err_txn_required', ['method' => strtoupper($method)]));
    }
    $hasTxnCol = (bool) $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='payments' AND COLUMN_NAME='txn_ref'")->fetchColumn();
    if ($txnRef !== '' && in_array($method, ['telebirr', 'cbe'], true) && $hasTxnCol) {
        $dup = $pdo->prepare('SELECT id FROM payments WHERE txn_ref = ?');
        $dup->execute([$txnRef]);
        if ($dup->fetch()) {
            throw new InvalidArgumentException(__('err_txn_dup', ['ref' => $txnRef]));
        }
    }
    if ($method === 'cash') { $txnRef = null; }
    $now = date('Y-m-d H:i:s');
    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO orders (customer_id, received_at, due_at, express, status,
                       subtotal, express_fee, discount, total, notes, created_by)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$customerId, $now, due_time($now, $express), (int) $express, 'received',
                       $p['subtotal'], $p['expressFee'], $p['discount'], $p['total'],
                       $notes ?: null, $userId]);
        $orderId = (int) $pdo->lastInsertId();
        $ins = $pdo->prepare('INSERT INTO order_items
                (order_id, service_id, qty, charged_qty, unit_price, line_total)
                VALUES (?, ?, ?, ?, ?, ?)');
        foreach ($p['priced'] as $l) {
            $ins->execute([$orderId, $l['service_id'], $l['qty'],
                           $l['charged_qty'], $l['unit_price'], $l['line_total']]);
        }
        $pdo->prepare('INSERT INTO status_logs (order_id, status, changed_by, changed_at)
                       VALUES (?, ?, ?, ?)')
            ->execute([$orderId, 'received', $userId, $now]);
        if ($downPayment > 0) {
            if ($hasTxnCol) {
                $pdo->prepare('INSERT INTO payments (order_id, amount, method, txn_ref, paid_at, received_by)
                               VALUES (?, ?, ?, ?, ?, ?)')
                    ->execute([$orderId, $downPayment, $method, $txnRef ?: null, $now, $userId]);
            } else {
                $pdo->prepare('INSERT INTO payments (order_id, amount, method, paid_at, received_by)
                               VALUES (?, ?, ?, ?, ?)')
                    ->execute([$orderId, $downPayment, $method, $now, $userId]);
            }
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    return $orderId;
}

function find_order(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare('SELECT o.*, c.full_name, c.phone, c.address,
            (SELECT COALESCE(SUM(amount), 0) FROM payments p WHERE p.order_id = o.id) AS paid
            FROM orders o JOIN customers c ON c.id = o.customer_id WHERE o.id = ?');
    $stmt->execute([$id]);
    $o = $stmt->fetch();
    if (!$o) {
        return null;
    }
    $o['ref']     = order_ref((int) $o['id']);
    $o['balance'] = round((float) $o['total'] - (float) $o['paid'], 2);
    return $o;
}

function next_status(string $status): ?string
{
    $i = array_search($status, STATUS_FLOW, true);
    return ($i === false || $i >= array_search('ready', STATUS_FLOW, true))
        ? null : STATUS_FLOW[$i + 1];
}

function advance_status(PDO $pdo, int $id, int $userId): string
{
    $o    = find_order($pdo, $id);
    $next = $o ? next_status($o['status']) : null;
    if (!$next) {
        throw new RuntimeException(__('err_cannot_advance'));
    }
    $pdo->prepare('UPDATE orders SET status = ? WHERE id = ? AND status = ?')
        ->execute([$next, $id, $o['status']]);
    $pdo->prepare('INSERT INTO status_logs (order_id, status, changed_by, changed_at)
                   VALUES (?, ?, ?, NOW())')
        ->execute([$id, $next, $userId]);
    return $next;
}

function add_payment(PDO $pdo, int $id, float $amount, string $method, int $userId, ?string $txnRef = null): float
{
    $o = find_order($pdo, $id);
    if (!$o || $o['status'] === 'cancelled') {
        throw new RuntimeException(__('err_pay_cancelled'));
    }
    if ($o['balance'] <= 0) {
        throw new RuntimeException(__('err_already_paid'));
    }
    $amount = round($amount, 2);
    if ($amount <= 0) {
        throw new RuntimeException(__('err_amount_gt_zero'));
    }
    if ($amount > $o['balance']) {
        throw new RuntimeException(__('err_amount_exceeds', ['amount' => money($o['balance'])]));
    }
    if (!in_array($method, ['cash', 'telebirr', 'cbe'], true)) {
        throw new InvalidArgumentException(__('err_unknown_method'));
    }

    // Telebirr and CBE require a transaction reference
    if (in_array($method, ['telebirr', 'cbe'], true)) {
        $txnRef = trim((string) $txnRef);
        if ($txnRef === '') {
            throw new RuntimeException(__('err_txn_required', ['method' => strtoupper($method)]));
        }
        // Check txn_ref column exists (safe on pre-migration DBs)
        $hasTxnCol = (bool) $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='payments' AND COLUMN_NAME='txn_ref'")->fetchColumn();
        if ($hasTxnCol) {
            // Prevent duplicate transaction references across all orders
            $dup = $pdo->prepare('SELECT id FROM payments WHERE txn_ref = ?');
            $dup->execute([$txnRef]);
            if ($dup->fetch()) {
                throw new RuntimeException(__('err_txn_dup_verify', ['ref' => $txnRef]));
            }
        }
    } else {
        $txnRef = null; // cash never stores a reference
    }

    // Check if txn_ref column exists for safe INSERT
    $hasTxnCol = $hasTxnCol ?? (bool) $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='payments' AND COLUMN_NAME='txn_ref'")->fetchColumn();

    if ($hasTxnCol) {
        $pdo->prepare('INSERT INTO payments (order_id, amount, method, txn_ref, paid_at, received_by)
                       VALUES (?, ?, ?, ?, NOW(), ?)')
            ->execute([$id, $amount, $method, $txnRef ?: null, $userId]);
    } else {
        $pdo->prepare('INSERT INTO payments (order_id, amount, method, paid_at, received_by)
                       VALUES (?, ?, ?, NOW(), ?)')
            ->execute([$id, $amount, $method, $userId]);
    }
    return round($o['balance'] - $amount, 2);
}

function claim_order(PDO $pdo, int $id, int $userId): void
{
    $o = find_order($pdo, $id);
    if (!$o || $o['status'] !== 'ready') {
        throw new RuntimeException(__('err_claim_only_ready'));
    }
    if ($o['balance'] > 0) {
        throw new RuntimeException(__('err_collect_balance', ['amount' => money($o['balance'])]));
    }
    $pdo->prepare("UPDATE orders SET status='claimed', claimed_at=NOW() WHERE id=? AND status='ready'")
        ->execute([$id]);
    $pdo->prepare("INSERT INTO status_logs (order_id, status, changed_by, changed_at)
                   VALUES (?, 'claimed', ?, NOW())")
        ->execute([$id, $userId]);
}

function cancel_order(PDO $pdo, int $id, int $userId): void
{
    $o = find_order($pdo, $id);
    if (!$o || $o['status'] !== 'received') {
        throw new RuntimeException(__('err_cancel_only_received'));
    }
    if ($o['paid'] > 0) {
        throw new RuntimeException(__('err_cancel_has_payment', ['amount' => money($o['paid'])]));
    }
    $pdo->prepare("UPDATE orders SET status='cancelled', total=0 WHERE id=?")->execute([$id]);
    $pdo->prepare("INSERT INTO status_logs (order_id, status, changed_by, changed_at)
                   VALUES (?, 'cancelled', ?, NOW())")
        ->execute([$id, $userId]);
}

function is_late(array $o): bool
{
    return in_array($o['status'], ['received', 'washing', 'drying', 'folding'], true)
        && strtotime($o['due_at']) < time();
}

function status_badge(array $o): string
{
    $html = '<span class="badge ' . e($o['status']) . '">'
          . e(status_label($o['status'])) . '</span>';
    if (is_late($o)) {
        $lateStr = function_exists('__') ? __('status_late') : 'Late';
        $html .= ' <span class="badge overdue">' . e($lateStr) . '</span>';
    }
    return $html;
}

function progress_steps(string $status): string
{
    $html = '<ol class="steps">';
    $pos  = array_search($status, STATUS_FLOW, true);
    foreach (STATUS_FLOW as $i => $s) {
        $cls = $status === 'cancelled'
            ? ''
            : ($pos !== false && $i < $pos ? 'done' : ($i === $pos ? 'current' : ''));
        $html .= '<li class="' . $cls . '">' . e(status_label($s)) . '</li>';
    }
    return $html . '</ol>';
}

/* ================================================================
   ICON HELPER
   ================================================================ */

function icon(string $name): string
{
    static $icons = [
        'dashboard'    => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>',
        'plus-circle'  => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="16"/><line x1="8" y1="12" x2="16" y2="12"/></svg>',
        'list'         => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>',
        'users'        => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
        'user-cog'     => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>',
        'shield'       => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>',
        'tag'          => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg>',
        'bar-chart'    => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/><line x1="2" y1="20" x2="22" y2="20"/></svg>',
        'settings'     => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>',
        'log-out'      => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>',
        'search'       => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>',
        'bell'         => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>',
        'chevron-down' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>',
        'menu'         => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="18" x2="21" y2="18"/></svg>',
        'panel-left'   => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><line x1="9" y1="3" x2="9" y2="21"/></svg>',
        'user'         => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>',
        'shirt'        => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.38 3.46 16 2a4 4 0 0 1-8 0L3.62 3.46a2 2 0 0 0-1.34 2.23l.58 3.57a1 1 0 0 0 .99.84H6v10c0 1.1.9 2 2 2h8a2 2 0 0 0 2-2V10h2.15a1 1 0 0 0 .99-.84l.58-3.57a2 2 0 0 0-1.34-2.23z"/></svg>',
        'camera'       => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>',
        'key'          => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0 3 3L22 7l-3-3m-3.5 3.5L19 4"/></svg>',
        'trash'        => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4h6v2"/></svg>',
        'edit'         => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>',
        'check-circle' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>',
        'x-circle'     => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>',
        'eye'          => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>',
        'eye-off'      => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>',
        'plus'         => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>',
        'arrow-right'  => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>',
        'refresh'      => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>',
        'clock'        => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>',
        'check'        => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>',
        'alert'        => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>',
    ];
    return $icons[$name] ?? '';
}

/* ================================================================
   LAYOUT  –  page_header / page_footer
   Two-role nav: Admin sees everything, Staff sees operations only.
   ================================================================ */

function page_header(string $title): void
{
    // Prevent browser from caching authenticated pages
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');

    $current   = basename($_SERVER['SCRIPT_NAME']);
    $fullName  = $_SESSION['full_name'] ?? 'User';
    $role      = $_SESSION['role']      ?? 'staff';
    $lang      = $_SESSION['lang']      ?? 'en';
    $isAm      = ($lang === 'am');
    $initials  = strtoupper(implode('', array_map(
        fn($p) => $p[0],
        array_slice(explode(' ', trim($fullName)), 0, 2)
    )));
    $avatarUrl = current_user_avatar();

    // ---- ADMIN navigation (translated labels) ----
    $adminLinks = [
        'index.php'      => ['label' => __('nav_dashboard'),  'icon' => 'dashboard'],
        'order_form.php' => ['label' => __('nav_new_order'),   'icon' => 'plus-circle'],
        'orders.php'     => ['label' => __('nav_orders'),      'icon' => 'list'],
        'customers.php'  => ['label' => __('nav_customers'),   'icon' => 'users'],
        'services.php'   => ['label' => __('nav_services'),    'icon' => 'tag'],
        'users.php'      => ['label' => __('nav_staff_mgmt'),  'icon' => 'user-cog'],
        'reports.php'    => ['label' => __('nav_reports'),     'icon' => 'bar-chart'],
        'settings.php'   => ['label' => __('nav_settings'),    'icon' => 'settings'],
        'profile.php'    => ['label' => __('nav_my_profile'),  'icon' => 'user'],
    ];

    // ---- STAFF navigation (operations only) ----
    $staffLinks = [
        'index.php'      => ['label' => __('nav_dashboard'),  'icon' => 'dashboard'],
        'orders.php'     => ['label' => __('nav_orders'),      'icon' => 'list'],
        'customers.php'  => ['label' => __('nav_customers'),   'icon' => 'users'],
        'profile.php'    => ['label' => __('nav_my_profile'),  'icon' => 'user'],
    ];

    $links = is_admin() ? $adminLinks : $staffLinks;

    $groups = [
        'orders.php'    => ['order_view.php', 'order_form.php'],
        'customers.php' => ['customer_form.php'],
        'services.php'  => ['service_form.php'],
        'users.php'     => ['user_form.php'],
    ];

    // Amharic needs Noto Sans Ethiopic for proper rendering
    $fontFamily = $isAm
        ? "'Noto Sans Ethiopic', 'Inter', 'Segoe UI', system-ui, sans-serif"
        : "'Inter', 'Segoe UI', system-ui, sans-serif";

    $htmlLang = $isAm ? 'am' : 'en';

    echo '<!DOCTYPE html><html lang="' . $htmlLang . '"><head>';
    echo '<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . e($title) . ' — ' . e(SITE_NAME) . '</title>';
    echo '<link rel="preconnect" href="https://fonts.googleapis.com">';
    echo '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>';
    // Load both fonts: Inter (EN) + Noto Sans Ethiopic (AM)
    echo '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Noto+Sans+Ethiopic:wght@400;500;600;700;800&display=swap">';
    echo '<link rel="stylesheet" href="assets/style.css">';
    // Override font-family dynamically for Amharic
    if ($isAm) {
        echo '<style>:root{--font:' . $fontFamily . '} body,button,input,select,textarea{font-family:' . $fontFamily . '} .nav-text,.brand-name,.brand-sub,.page-title,.page-subtitle,.card-label,.card-value,.panel h2{font-family:' . $fontFamily . '}</style>';
    }
    echo '<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>';
    echo '</head><body>';
    echo '<div class="app-layout">';

    // ===== SIDEBAR =====
    echo '<aside class="sidebar" id="sidebar">';
    echo '<div class="sidebar-brand">';
    echo '<div class="brand-icon">' . icon('shirt') . '</div>';
    echo '<div class="brand-text">';
    echo '<div class="brand-name">' . e(__('site_name')) . '</div>';
    echo '<div class="brand-sub">' . e(__('site_tagline')) . '</div>';
    echo '</div>';
    echo '<button class="sidebar-toggle" id="sidebarToggle" aria-label="Toggle sidebar">'
       . icon('panel-left') . '</button>';
    echo '</div>';

    echo '<nav class="sidebar-nav">';
    echo '<div class="nav-label">' . e(is_admin() ? __('menu_admin') : __('menu_operations')) . '</div>';
    foreach ($links as $file => $cfg) {
        $active = $current === $file || in_array($current, $groups[$file] ?? [], true);
        echo '<a href="' . $file . '" class="nav-item' . ($active ? ' active' : '') . '">';
        echo '<span class="nav-icon">' . icon($cfg['icon']) . '</span>';
        echo '<span class="nav-text">' . e($cfg['label']) . '</span>';
        echo '</a>';
    }
    echo '</nav>';

    echo '<div class="sidebar-promo">';
    echo '<div class="promo-title">' . e(__('site_tagline')) . '</div>';
    echo '<div class="promo-sub">🇪🇹 ' . e(is_admin() ? __('admin_panel') : __('staff_panel')) . '</div>';
    echo '<div class="promo-icon">👕</div>';
    echo '</div>';

    echo '<div class="sidebar-footer">';
    echo '<a href="logout.php" class="nav-item logout">';
    echo '<span class="nav-icon">' . icon('log-out') . '</span>';
    echo '<span class="nav-text">' . e(__('nav_logout')) . '</span>';
    echo '</a>';
    echo '</div>';
    echo '</aside>';

    echo '<div class="sidebar-overlay" id="sidebarOverlay"></div>';

    // ===== MAIN WRAPPER =====
    echo '<div class="main-wrapper" id="mainWrapper">';

    // ===== TOP BAR =====
    echo '<header class="topbar">';
    echo '<button class="mobile-menu-btn" id="mobileMenuBtn" aria-label="Open menu">' . icon('menu') . '</button>';
    echo '<form class="topbar-search" method="get" action="orders.php">';
    echo '<span class="search-icon">' . icon('search') . '</span>';
    echo '<input type="text" name="q" placeholder="' . e(__('search_placeholder')) . '" autocomplete="off">';
    echo '</form>';
    echo '<div class="topbar-actions">';
    // Language switcher in topbar (compact)
    echo '<div class="topbar-lang">' . lang_switcher(false) . '</div>';
    echo '<a href="orders.php?status=late" class="topbar-btn" title="' . e(__('late_orders')) . '">'
       . icon('bell') . '<span class="notif-dot"></span></a>';
    echo '<div class="topbar-divider"></div>';

    // User dropdown
    echo '<div class="topbar-user" tabindex="0">';
    if ($avatarUrl && $avatarUrl !== 'assets/default-avatar.svg') {
        echo '<img src="' . e($avatarUrl) . '" class="user-avatar-img" alt="' . e($fullName) . '">';
    } else {
        echo '<div class="user-avatar">' . e($initials) . '</div>';
    }
    echo '<div class="user-info">';
    echo '<div class="user-name">' . e($fullName) . '</div>';
    echo '<div class="user-role">' . e(ucfirst($role)) . '</div>';
    echo '</div>';
    echo '<span class="user-dropdown-icon">' . icon('chevron-down') . '</span>';
    echo '<div class="user-dropdown">';
    echo '<a href="profile.php">' . icon('user') . ' ' . e(__('nav_my_profile')) . '</a>';
    echo '<div class="dropdown-divider"></div>';
    echo '<a href="logout.php" class="dropdown-logout">' . icon('log-out') . ' ' . e(__('nav_logout')) . '</a>';
    echo '</div>';
    echo '</div>';  // topbar-user
    echo '</div>';  // topbar-actions
    echo '</header>';

    // ===== PAGE CONTENT =====
    echo '<main class="page-content">';
    if ($f = flash()) {
        echo '<div class="alert ' . e($f['type']) . '">' . e($f['msg']) . '</div>';
    }
}

function page_footer(): void
{
    echo '</main>';
    echo '<footer class="app-footer">';
    echo '<span>' . e(__('copyright', ['year' => date('Y'), 'name' => SITE_NAME])) . '</span>';
    echo '</footer>';
    echo '</div>'; // .main-wrapper
    echo '</div>'; // .app-layout
    echo '<script>
(function(){
  /* ---- Sidebar collapse ---- */
  var sidebar=document.getElementById("sidebar"),
      wrap=document.getElementById("mainWrapper"),
      toggle=document.getElementById("sidebarToggle"),
      mobileBtn=document.getElementById("mobileMenuBtn"),
      overlay=document.getElementById("sidebarOverlay");
  if(toggle&&sidebar&&wrap){
    if(localStorage.getItem("sidebarCollapsed")==="1"){
      sidebar.classList.add("collapsed");wrap.classList.add("expanded");
    }
    toggle.addEventListener("click",function(){
      sidebar.classList.toggle("collapsed");wrap.classList.toggle("expanded");
      localStorage.setItem("sidebarCollapsed",sidebar.classList.contains("collapsed")?"1":"0");
    });
  }
  if(mobileBtn&&sidebar&&overlay){
    mobileBtn.addEventListener("click",function(){
      sidebar.classList.add("mobile-open");overlay.classList.add("show");
    });
    overlay.addEventListener("click",function(){
      sidebar.classList.remove("mobile-open");overlay.classList.remove("show");
    });
  }
  /* ---- Back-button protection after logout ----
     Push a history entry so that pressing Back after logout fires popstate.
     We then verify the session is still active; if not, redirect to login. */
  if(history.pushState){
    history.pushState({cl:1},null,window.location.href);
    window.addEventListener("popstate",function(evt){
      history.pushState({cl:1},null,window.location.href);
      fetch("index.php",{method:"HEAD",credentials:"same-origin",redirect:"manual"})
        .then(function(r){
          if(r.type==="opaqueredirect"||r.status===302||r.status===301||r.status===0){
            window.location.replace("login.php");
          }
        })
        .catch(function(){ window.location.replace("login.php"); });
    });
  }
})();
</script>';
    echo '</body></html>';
}
