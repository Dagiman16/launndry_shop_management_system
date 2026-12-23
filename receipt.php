<?php
require 'config.php';
require_login();
$pdo  = db();
$o    = find_order($pdo, (int) ($_GET['id'] ?? 0));
if (!$o) {
    http_response_code(404);
    exit(__('order_not_found'));
}
$items = $pdo->prepare('SELECT i.*, s.name, s.unit FROM order_items i JOIN services s ON s.id = i.service_id WHERE i.order_id = ? ORDER BY i.id');
$items->execute([$o['id']]);
$items = $items->fetchAll();

// Fetch payments with txn_ref (column may not exist on pre-migration DB)
try {
    $paysStmt = $pdo->prepare('SELECT p.amount, p.method, p.txn_ref, p.paid_at, u.full_name FROM payments p JOIN users u ON u.id=p.received_by WHERE p.order_id=? ORDER BY p.paid_at');
} catch (Throwable $e) {
    $paysStmt = $pdo->prepare('SELECT p.amount, p.method, NULL AS txn_ref, p.paid_at, u.full_name FROM payments p JOIN users u ON u.id=p.received_by WHERE p.order_id=? ORDER BY p.paid_at');
}
$paysStmt->execute([$o['id']]);
$pays = $paysStmt->fetchAll();

$methodLabels = [
    'cash'     => __('cash'),
    'telebirr' => __('gcash'),
    'cbe'      => __('card'),
];
$methodEmoji  = ['cash' => '💵', 'telebirr' => '📱', 'cbe' => '🏦'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Claim Slip <?= e($o['ref']) ?> — <?= e(SITE_NAME) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
<link rel="stylesheet" href="assets/style.css">
</head>
<body class="receipt-page">

<div class="receipt-tools no-print">
    <a class="btn" href="order_view.php?id=<?= $o['id'] ?>">
        <?= _e('back_to_order') ?>
    </a>
    <button class="btn primary" onclick="window.print()">
        <?= _e('print_btn') ?>
    </button>
</div>

<div class="receipt">
    <!-- Header -->
    <div class="head">
        <div style="display:flex;justify-content:center;margin-bottom:12px">
            <div style="width:60px;height:60px;background:linear-gradient(135deg,#0B1F45,#1769F5);border-radius:50%;display:flex;align-items:center;justify-content:center">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" style="width:30px;height:30px">
                    <path d="M20.38 3.46 16 2a4 4 0 0 1-8 0L3.62 3.46a2 2 0 0 0-1.34 2.23l.58 3.57a1 1 0 0 0 .99.84H6v10c0 1.1.9 2 2 2h8a2 2 0 0 0 2-2V10h2.15a1 1 0 0 0 .99-.84l.58-3.57a2 2 0 0 0-1.34-2.23z"/>
                </svg>
            </div>
        </div>
        <h2><?= e(SITE_NAME) ?></h2>
        <p><?= e(SITE_TAGLINE) ?></p>
        <p><?= e(SITE_ADDRESS) ?></p>
        <p><?= e(SITE_PHONE) ?></p>
        <h3><?= _e('claim_slip_h3') ?></h3>
        <p class="ref"><?= e($o['ref']) ?><?= $o['express'] ? ' &middot; <strong style="color:#EF4444">' . e(__('express_marker')) . '</strong>' : '' ?></p>
    </div>

    <!-- Order info -->
    <table>
        <tr><th><?= _e('customer') ?></th><td><?= e($o['full_name']) ?></td></tr>
        <tr><th><?= _e('phone') ?></th>   <td><?= e($o['phone']) ?></td></tr>
        <tr><th><?= _e('received_label') ?></th><td><?= e(fmt_dt($o['received_at'])) ?></td></tr>
        <tr><th><?= _e('ready_by_lbl') ?></th><td><strong><?= e(fmt_dt($o['due_at'])) ?></strong></td></tr>
        <tr><th><?= _e('status_col') ?></th>  <td><span class="badge <?= e($o['status']) ?>"><?= e(status_label($o['status'])) ?></span></td></tr>
    </table>

    <!-- Items -->
    <table class="fee" style="margin-top:16px">
        <?php foreach ($items as $it): ?>
            <tr>
                <td>
                    <?= e($it['name']) ?><br>
                    <span class="small"><?= e((float)$it['charged_qty'] . ' ' . unit_label($it['unit']) . ' × ' . money($it['unit_price'])) ?></span>
                </td>
                <td class="num"><?= money($it['line_total']) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if ($o['express_fee'] > 0): ?>
            <tr><td><?= _e('express_fee_lbl') ?> (<?= (EXPRESS_RATE*100) ?>%)</td><td class="num"><?= money($o['express_fee']) ?></td></tr>
        <?php endif; ?>
        <?php if ($o['discount'] > 0): ?>
            <tr><td><?= _e('discount_lbl') ?></td><td class="num">- <?= money($o['discount']) ?></td></tr>
        <?php endif; ?>
        <tr class="total"><td><?= _e('total_lbl') ?></td><td class="num"><?= money($o['total']) ?></td></tr>
        <tr><td><?= _e('paid_col') ?></td><td class="num"><?= money($o['paid']) ?></td></tr>
    </table>

    <!-- Payment details breakdown -->
    <?php if ($pays): ?>
    <table style="margin-top:8px;font-size:12px">
        <tr><th colspan="2" style="background:none;text-transform:none;font-size:12px;color:#6B7280;padding:4px 0"><?= _e('payments_received_lbl') ?></th></tr>
        <?php foreach ($pays as $p): ?>
        <tr>
            <td style="color:#374151;padding:3px 0">
                <?= $methodEmoji[$p['method']] ?? '' ?>
                <?= e($methodLabels[$p['method']] ?? ucfirst($p['method'])) ?>
                <?php if (!empty($p['txn_ref'])): ?>
                    <br><span style="font-size:10.5px;color:#9CA3AF"><?= _e('ref_lbl') ?> <?= e($p['txn_ref']) ?></span>
                <?php endif; ?>
                <br><span style="font-size:10.5px;color:#9CA3AF"><?= e(fmt_dt($p['paid_at'])) ?> — <?= e($p['full_name']) ?></span>
            </td>
            <td class="num" style="font-weight:600;color:#374151"><?= money($p['amount']) ?></td>
        </tr>
        <?php endforeach; ?>
    </table>
    <?php endif; ?>

    <div class="amount"><?= _e('balance_lbl') ?> <?= money($o['balance']) ?></div>

    <p class="fine">
        <?= nl2br(e(__('fine_print', ['name' => SITE_NAME]))) ?>
    </p>

    <div class="signs">
        <div><?= _e('cust_signature_lbl') ?></div>
        <div><?= _e('received_by_lbl') ?></div>
    </div>
</div>

<p style="text-align:center;font-size:11px;color:#9ca3af;margin:8px 0 20px" class="no-print">
    &copy; <?= date('Y') ?> <?= e(SITE_NAME) ?> &mdash; <?= e(SITE_TAGLINE) ?>
</p>

</body>
</html>
