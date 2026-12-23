<?php
require 'config.php';
require_login();
$pdo = db();
$id  = (int) ($_GET['id'] ?? 0);
$o   = find_order($pdo, $id);
if (!$o) {
    http_response_code(404);
    exit(__('order_not_found'));
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    // All logged-in users (admin + staff) can advance, pay, and claim.
    // Only admins can cancel an order.
    $action = $_POST['action'] ?? '';
    if ($action === 'cancel' && !is_admin()) {
        flash(__('cancel_only_admins'), 'error');
        redirect('order_view.php?id=' . $id);
    }
    $back = ($_POST['back'] ?? '') === 'index' ? 'index.php'
          : (($_POST['back'] ?? '') === 'staff' ? 'staff_dashboard.php'
          : 'order_view.php?id=' . $id);
    try {
        switch ($_POST['action'] ?? '') {
            case 'advance':
                $next = advance_status($pdo, $id, current_user_id());
                flash(__('order_advanced', ['ref' => $o['ref'], 'status' => status_label($next)]));
                break;
            case 'pay':
                $amount  = trim($_POST['amount'] ?? '');
                $txnRef  = trim($_POST['txn_ref'] ?? '');
                if (!is_numeric($amount)) { throw new RuntimeException(__('enter_valid_amount')); }
                $left = add_payment($pdo, $id, (float) $amount, $_POST['method'] ?? 'cash', current_user_id(), $txnRef ?: null);
                flash(__('payment_recorded', ['amount' => money($amount)]) . ' ' . ($left > 0 ? __('remaining_balance', ['amount' => money($left)]) : __('fully_paid')));
                break;
            case 'claim':
                claim_order($pdo, $id, current_user_id());
                flash(__('order_released', ['ref' => $o['ref']]));
                break;
            case 'cancel':
                cancel_order($pdo, $id, current_user_id());
                flash(__('order_cancelled', ['ref' => $o['ref']]), 'warning');
                break;
            default:
                throw new RuntimeException(__('unknown_action'));
        }
    } catch (RuntimeException $ex) {
        flash($ex->getMessage(), 'error');
        $back = 'order_view.php?id=' . $id;
    }
    redirect($back);
}
$items = $pdo->prepare('SELECT i.*, s.name, s.unit FROM order_items i JOIN services s ON s.id = i.service_id WHERE i.order_id = ? ORDER BY i.id');
$items->execute([$id]);
$items = $items->fetchAll();
$pays  = $pdo->prepare('SELECT p.*, u.full_name FROM payments p JOIN users u ON u.id = p.received_by WHERE p.order_id = ? ORDER BY p.paid_at');
$pays->execute([$id]);
$pays = $pays->fetchAll();
$logs = $pdo->prepare('SELECT l.*, u.full_name FROM status_logs l JOIN users u ON u.id = l.changed_by WHERE l.order_id = ? ORDER BY l.changed_at, l.id');
$logs->execute([$id]);
$logs = $logs->fetchAll();
$next = next_status($o['status']);
page_header($o['ref']);
?>

<div class="page-header">
    <div>
        <div class="page-title" style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
            <?= _e('order_prefix') ?> <?= e($o['ref']) ?>
            <?= status_badge($o) ?>
            <?= $o['express'] ? '<span class="badge express">' . e(__('status_express')) . '</span>' : '' ?>
        </div>
        <div class="page-subtitle">
            <?= e($o['full_name']) ?> &bull; <?= _e('received_label') ?> <?= e(fmt_dt($o['received_at'])) ?>
        </div>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
        <a class="btn" href="orders.php">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:14px;height:14px"><polyline points="15 18 9 12 15 6"/></svg>
            <?= _e('back') ?>
        </a>
        <a class="btn primary" href="receipt.php?id=<?= $o['id'] ?>" target="_blank">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:14px;height:14px"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
            <?= _e('print_claim_slip') ?>
        </a>
    </div>
</div>

<!-- Progress Steps -->
<?= progress_steps($o['status']) ?>

<!-- Late Alert -->
<?php if (is_late($o)): ?>
<div class="alert error"><?= e(__('late_alert', ['date' => fmt_dt($o['due_at'])])) ?></div>
<?php endif; ?>

<div class="grid3">
<!-- Left column -->
<div>
    <!-- Customer Info -->
    <div class="panel profile">
        <h2>
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:15px;height:15px;vertical-align:-2px;margin-right:6px"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
            <?= _e('customer_panel') ?>
        </h2>
        <dl>
            <dt><?= _e('name_label') ?></dt><dd><?= e($o['full_name']) ?></dd>
            <dt><?= _e('phone_label') ?></dt><dd><?= e($o['phone']) ?></dd>
            <dt><?= _e('address_label') ?></dt><dd><?= e($o['address'] ?: '—') ?></dd>
            <dt><?= _e('received_label') ?></dt><dd><?= e(fmt_dt($o['received_at'])) ?></dd>
            <dt><?= _e('promised_label') ?></dt><dd><strong><?= e(fmt_dt($o['due_at'])) ?></strong></dd>
            <?php if ($o['claimed_at']): ?><dt><?= _e('claimed_label') ?></dt><dd><?= e(fmt_dt($o['claimed_at'])) ?></dd><?php endif; ?>
            <dt><?= _e('notes_label') ?></dt><dd><?= e($o['notes'] ?: '—') ?></dd>
        </dl>
    </div>

    <!-- Actions -->
    <div class="panel">
        <h2>
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:15px;height:15px;vertical-align:-2px;margin-right:6px"><circle cx="12" cy="12" r="10"/><polyline points="12 8 12 12 14 14"/></svg>
            <?= _e('actions_panel') ?>
        </h2>

        <?php if ($next): ?>
        <form method="post" style="margin-bottom:8px"><?= csrf_field() ?>
            <input type="hidden" name="action" value="advance">
            <button class="btn success full" type="submit">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:15px;height:15px"><polyline points="9 18 15 12 9 6"/></svg>
                <?= _e('mark_as') ?> <?= e(status_label($next)) ?>
            </button>
        </form>
        <?php endif; ?>

        <?php if ($o['status'] === 'ready'): ?>
        <form method="post" style="margin-bottom:8px"><?= csrf_field() ?>
            <input type="hidden" name="action" value="claim">
            <button class="btn primary full" type="submit" <?= $o['balance'] > 0 ? 'disabled' : '' ?>>
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:15px;height:15px"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                <?= _e('release_to_customer') ?>
            </button>
        </form>
        <?php if ($o['balance'] > 0): ?>
            <p class="small refund" style="margin-bottom:12px"><?= e(__('collect_before_release', ['amount' => money($o['balance'])])) ?></p>
        <?php endif; ?>
        <?php endif; ?>

        <?php if ($o['balance'] > 0 && $o['status'] !== 'cancelled'): ?>
        <form method="post" class="form pay" id="payForm"><?= csrf_field() ?>
            <input type="hidden" name="action" value="pay">

            <!-- Amount -->
            <div class="row" style="margin-bottom:10px">
                <label><?= _e('amount_label') ?> <span style="color:var(--danger)">*</span>
                    <input type="number" step="0.01" min="0.01" id="payAmount" name="amount"
                           value="<?= e(number_format($o['balance'], 2, '.', '')) ?>">
                </label>
                <label><?= _e('method_label') ?> <span style="color:var(--danger)">*</span>
                    <select name="method" id="payMethod" onchange="togglePayTxn(this.value)">
                        <option value="cash"><?= _e('cash_opt') ?></option>
                        <option value="telebirr"><?= _e('telebirr_opt') ?></option>
                        <option value="cbe"><?= _e('cbe_opt') ?></option>
                    </select>
                </label>
            </div>

            <!-- Transaction Reference — digital only -->
            <div id="payTxnWrap" style="display:none;margin-bottom:12px">
                <label style="display:block;font-weight:600;font-size:12.5px;color:var(--text-secondary);margin-bottom:4px">
                    <?= _e('txn_reference') ?> <span style="color:var(--danger)">*</span>
                </label>
                <div style="position:relative">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                         style="position:absolute;left:10px;top:50%;transform:translateY(-50%);width:15px;height:15px;color:var(--text-muted);pointer-events:none">
                        <rect x="1" y="4" width="22" height="16" rx="2" ry="2"/><line x1="1" y1="10" x2="23" y2="10"/>
                    </svg>
                    <input type="text" name="txn_ref" id="payTxnRef"
                           maxlength="100"
                           placeholder="<?= _e('txn_enter_ref_ph') ?>"
                           style="width:100%;padding:8px 10px 8px 32px;border:1.5px solid var(--border);border-radius:7px;font-size:13px">
                </div>
                <div style="font-size:11px;color:var(--text-muted);margin-top:3px">
                    <?= _e('txn_copy_note') ?>
                </div>
            </div>

            <button class="btn full" type="submit">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:14px;height:14px"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
                <?= _e('record_payment') ?>
            </button>
        </form>

        <script>
        function togglePayTxn(method) {
            var wrap  = document.getElementById('payTxnWrap');
            var input = document.getElementById('payTxnRef');
            var show  = (method === 'telebirr' || method === 'cbe');
            wrap.style.display = show ? 'block' : 'none';
            input.required = show;
            if (!show) input.value = '';
        }
        // Run on load
        togglePayTxn(document.getElementById('payMethod').value);
        </script>
        <?php endif; ?>

        <?php if ($o['status'] === 'received' && is_admin()): ?>
        <form method="post" onsubmit="return confirm('<?= e(__('cancel_order_confirm')) ?>')" style="margin-top:10px"><?= csrf_field() ?>
            <input type="hidden" name="action" value="cancel">
            <button class="btn danger full" type="submit">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:14px;height:14px"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
                <?= _e('cancel_order') ?>
            </button>
        </form>
        <?php endif; ?>

        <?php if (in_array($o['status'], ['claimed', 'cancelled'], true) && $o['balance'] <= 0): ?>
            <p class="muted" style="font-size:13px;padding:8px 0"><?= _e('this_order_is_closed') ?></p>
        <?php endif; ?>
    </div>
</div>

<!-- Right column -->
<div>
    <!-- Items -->
    <div class="panel">
        <h2>
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:15px;height:15px;vertical-align:-2px;margin-right:6px"><path d="M20.38 3.46 16 2a4 4 0 0 1-8 0L3.62 3.46a2 2 0 0 0-1.34 2.23l.58 3.57a1 1 0 0 0 .99.84H6v10c0 1.1.9 2 2 2h8a2 2 0 0 0 2-2V10h2.15a1 1 0 0 0 .99-.84l.58-3.57a2 2 0 0 0-1.34-2.23z"/></svg>
            <?= _e('items_panel') ?>
        </h2>
        <div class="table-responsive">
        <table class="fee">
            <thead>
                <tr>
                    <th><?= _e('service') ?></th>
                    <th class="num"><?= _e('qty') ?></th>
                    <th class="num"><?= _e('charged') ?></th>
                    <th class="num"><?= _e('price') ?></th>
                    <th class="num"><?= _e('amount') ?></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($items as $it): ?>
                <tr>
                    <td><?= e($it['name']) ?></td>
                    <td class="num"><?= e((float)$it['qty'] . ' ' . unit_label($it['unit'])) ?></td>
                    <td class="num"><?= e((float)$it['charged_qty']) ?><?= $it['charged_qty'] > $it['qty'] ? ' <span class="small muted">' . e(__('min_charged')) . '</span>' : '' ?></td>
                    <td class="num"><?= money($it['unit_price']) ?></td>
                    <td class="num"><?= money($it['line_total']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr><td colspan="4" style="text-align:right;color:var(--text-secondary)"><?= _e('subtotal') ?></td><td class="num"><?= money($o['subtotal']) ?></td></tr>
                <?php if ($o['express_fee'] > 0): ?>
                <tr><td colspan="4" style="text-align:right;color:var(--text-secondary)"><?= e(__('express_fee')) ?> (<?= EXPRESS_RATE * 100 ?>%)</td><td class="num"><?= money($o['express_fee']) ?></td></tr>
                <?php endif; ?>
                <?php if ($o['discount'] > 0): ?>
                <tr><td colspan="4" style="text-align:right;color:var(--text-secondary)"><?= _e('discount') ?></td><td class="num">-<?= money($o['discount']) ?></td></tr>
                <?php endif; ?>
                <tr class="total"><td colspan="4"><?= _e('total') ?></td><td class="num"><?= money($o['total']) ?></td></tr>
                <tr><td colspan="4" style="text-align:right;color:var(--text-secondary)"><?= _e('paid') ?></td><td class="num"><?= money($o['paid']) ?></td></tr>
                <tr class="total"><td colspan="4"><?= _e('balance') ?></td><td class="num <?= $o['balance'] > 0 ? 'refund' : '' ?>"><?= money($o['balance']) ?></td></tr>
            </tfoot>
        </table>
        </div>
    </div>

    <div class="grid2">
        <!-- Payments -->
        <div class="panel">
            <h2>
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:15px;height:15px;vertical-align:-2px;margin-right:6px"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
                <?= _e('payments_panel') ?>
            </h2>
            <?php if (!$pays): ?>
                <p class="muted small"><?= _e('no_payments_yet') ?></p>
            <?php else: ?>
            <table>
                <thead><tr><th><?= _e('date') ?></th><th><?= _e('payment_method') ?></th><th><?= _e('ref_col') ?></th><th class="num"><?= _e('amount') ?></th></tr></thead>
                <tbody>
                <?php foreach ($pays as $p): ?>
                    <?php
                    $methodLabels = ['cash' => __('cash'), 'telebirr' => __('gcash'), 'cbe' => __('card')];
                    $methodLabel  = $methodLabels[$p['method']] ?? strtoupper($p['method']);
                    $methodBadge  = match($p['method']) {
                        'telebirr' => 'style="background:#D1FAE5;color:#065F46"',
                        'cbe'      => 'style="background:#DBEAFE;color:#1E40AF"',
                        default    => 'style="background:#F1F5F9;color:#374151"',
                    };
                    ?>
                    <tr>
                        <td>
                            <div style="font-size:12.5px"><?= e(fmt_dt($p['paid_at'])) ?></div>
                            <div class="small muted"><?= e($p['full_name']) ?></div>
                        </td>
                        <td><span class="badge" <?= $methodBadge ?>><?= e($methodLabel) ?></span></td>
                        <td>
                            <?php if (!empty($p['txn_ref'])): ?>
                                <code style="font-size:11.5px;background:var(--bg);padding:2px 6px;border-radius:4px;color:var(--text-secondary)"><?= e($p['txn_ref']) ?></code>
                            <?php else: ?>
                                <span class="muted" style="font-size:12px">—</span>
                            <?php endif; ?>
                        </td>
                        <td class="num" style="font-weight:600"><?= money($p['amount']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>

        <!-- History -->
        <div class="panel">
            <h2>
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:15px;height:15px;vertical-align:-2px;margin-right:6px"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                <?= _e('history_panel') ?>
            </h2>
            <table>
                <thead><tr><th><?= _e('stage_col') ?></th><th><?= _e('when_col') ?></th></tr></thead>
                <tbody>
                <?php foreach ($logs as $l): ?>
                    <tr>
                        <td>
                            <span class="badge <?= e($l['status']) ?>"><?= e(status_label($l['status'])) ?></span>
                            <div class="small muted" style="margin-top:2px"><?= e($l['full_name']) ?></div>
                        </td>
                        <td><div class="small"><?= e(fmt_dt($l['changed_at'])) ?></div></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
</div>

<?php page_footer(); ?>
