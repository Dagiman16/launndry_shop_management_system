<?php
require 'config.php';
require_login();
$pdo       = db();
$services  = active_services($pdo);
$customers = $pdo->query('SELECT id, full_name, phone FROM customers ORDER BY full_name')->fetchAll();
$error     = '';
$v = [
    'customer_id' => (int) ($_GET['customer_id'] ?? 0),
    'express'     => 0,
    'discount'    => '0',
    'down'        => '0',
    'method'      => 'cash',
    'txn_ref'     => '',
    'notes'       => '',
    'items'       => [
        ['service_id' => '', 'qty' => ''],
        ['service_id' => '', 'qty' => ''],
        ['service_id' => '', 'qty' => ''],
    ],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $v = [
        'customer_id' => (int) ($_POST['customer_id'] ?? 0),
        'express'     => !empty($_POST['express']) ? 1 : 0,
        'discount'    => trim($_POST['discount'] ?? '0'),
        'down'        => trim($_POST['down'] ?? '0'),
        'method'      => $_POST['method'] ?? 'cash',
        'txn_ref'     => trim($_POST['txn_ref'] ?? ''),
        'notes'       => trim($_POST['notes'] ?? ''),
        'items'       => [],
    ];
    foreach ((array) ($_POST['service_id'] ?? []) as $i => $sid) {
        $v['items'][] = ['service_id' => $sid, 'qty' => trim($_POST['qty'][$i] ?? '')];
    }
    try {
        if (!is_numeric($v['discount'])) { throw new InvalidArgumentException(__('discount_must_number')); }
        if (!is_numeric($v['down']))     { throw new InvalidArgumentException(__('downpay_must_number')); }
        foreach ($v['items'] as $it) {
            if ($it['qty'] !== '' && !is_numeric($it['qty'])) {
                throw new InvalidArgumentException(__('qty_must_number'));
            }
        }
        $id = create_order($pdo, $v['customer_id'], $v['items'], (bool) $v['express'], (float) $v['discount'],
                           (float) $v['down'], $v['method'], mb_substr($v['notes'], 0, 255), current_user_id(),
                           $v['txn_ref'] ?: null);
        flash(__('order_saved', ['ref' => order_ref($id)]));
        redirect('order_view.php?id=' . $id);
    } catch (InvalidArgumentException $ex) {
        $error = $ex->getMessage();
    } catch (Throwable $ex) {
        $error = __('unexpected_error');
    }
}
page_header(__('new_order'));
?>

<div class="page-header">
    <div>
        <div class="page-title"><?= _e('new_order') ?></div>
        <div class="page-subtitle"><?= _e('new_order_subtitle') ?></div>
    </div>
    <a class="btn" href="orders.php">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:14px;height:14px"><polyline points="15 18 9 12 15 6"/></svg>
        <?= _e('back_to_orders') ?>
    </a>
</div>

<?php if ($error): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?>
<?php if (!$customers): ?><div class="alert warning"><?= _e('no_customers_warning') ?> <a href="customer_form.php"><?= _e('add_customer_first') ?></a></div><?php endif; ?>

<form method="post" class="form" id="orderForm">
<?= csrf_field() ?>
<div class="grid3">

<!-- Left: Customer & Options -->
<div>
    <div class="panel">
        <h2>
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:16px;height:16px;vertical-align:-2px;margin-right:6px"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
            <?= _e('panel_customer') ?>
        </h2>
        <label><?= _e('select_customer_label') ?>
            <select name="customer_id" required>
                <option value=""><?= _e('choose_customer_opt') ?></option>
                <?php foreach ($customers as $c): ?>
                    <option value="<?= $c['id'] ?>" <?= $v['customer_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['full_name'] . ' — ' . $c['phone']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <p class="small" style="margin-bottom:16px"><a href="customer_form.php?back=order"><?= _e('add_new_customer_link') ?></a></p>

        <label class="check">
            <input type="checkbox" name="express" value="1" id="express" <?= $v['express'] ? 'checked' : '' ?>>
            <div>
                <div><?= _e('express_service_label') ?> <span class="badge express">+<?= EXPRESS_RATE * 100 ?>%</span></div>
                <div class="small muted"><?= _e('express_hint_text', ['exp' => EXPRESS_HOURS, 'reg' => REGULAR_HOURS]) ?></div>
            </div>
        </label>
    </div>

    <div class="panel">
        <h2>
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:16px;height:16px;vertical-align:-2px;margin-right:6px"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
            <?= _e('panel_notes') ?>
        </h2>
        <label><?= _e('special_instr_label') ?>
            <input type="text" name="notes" maxlength="255" value="<?= e($v['notes']) ?>" placeholder="<?= _e('special_instr_ph') ?>">
        </label>
    </div>
</div>

<!-- Right: Items & Payment -->
<div>
    <div class="panel">
        <h2>
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:16px;height:16px;vertical-align:-2px;margin-right:6px"><path d="M20.38 3.46 16 2a4 4 0 0 1-8 0L3.62 3.46a2 2 0 0 0-1.34 2.23l.58 3.57a1 1 0 0 0 .99.84H6v10c0 1.1.9 2 2 2h8a2 2 0 0 0 2-2V10h2.15a1 1 0 0 0 .99-.84l.58-3.57a2 2 0 0 0-1.34-2.23z"/></svg>
            <?= _e('panel_items') ?>
        </h2>
        <div class="table-responsive">
        <table class="items" id="items">
            <thead>
                <tr>
                    <th><?= _e('service_col') ?></th>
                    <th style="width:120px"><?= _e('weight_qty_col') ?></th>
                    <th class="num"><?= _e('unit_price_col') ?></th>
                    <th class="num"><?= _e('amount_col') ?></th>
                    <th style="width:36px"></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($v['items'] as $it): ?>
            <tr>
                <td>
                    <select name="service_id[]">
                        <option value=""><?= _e('choose_service_opt') ?></option>
                        <?php foreach ($services as $s): ?>
                            <option value="<?= $s['id'] ?>"
                                data-price="<?= e($s['price']) ?>"
                                data-min="<?= e($s['min_qty']) ?>"
                                data-unit="<?= e(unit_label($s['unit'])) ?>"
                                <?= (string)$it['service_id'] === (string)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </td>
                <td><input type="number" name="qty[]" step="0.1" min="0" value="<?= e($it['qty']) ?>" placeholder="0"></td>
                <td class="num price" style="color:var(--text-secondary)"></td>
                <td class="num amount" style="font-weight:600"></td>
                <td>
                    <button type="button" class="btn small danger removeRow" aria-label="Remove row" style="padding:4px 8px">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:12px;height:12px"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                    </button>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <button type="button" class="btn small" id="addRow" style="margin-top:10px">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:14px;height:14px"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            <?= _e('add_row_btn') ?>
        </button>

        <table class="fee summary">
            <tr><td style="color:var(--text-secondary)"><?= _e('row_subtotal') ?></td><td class="num" id="subtotal"><?= money(0) ?></td></tr>
            <tr><td style="color:var(--text-secondary)"><?= _e('row_express_fee') ?></td><td class="num" id="expressFee"><?= money(0) ?></td></tr>
            <tr>
                <td style="color:var(--text-secondary)"><?= _e('row_discount') ?></td>
                <td class="num"><input type="number" name="discount" id="discount" step="0.01" min="0" value="<?= e($v['discount']) ?>" style="width:130px;text-align:right"></td>
            </tr>
            <tr class="total"><td><?= _e('row_total') ?></td><td class="num" id="total" style="font-size:17px"><?= money(0) ?></td></tr>
        </table>
    </div>

    <div class="panel">
        <h2>
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:16px;height:16px;vertical-align:-2px;margin-right:6px"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
            <?= _e('panel_payment') ?>
        </h2>
        <div class="row">
            <label><?= _e('down_payment_label') ?>
                <input type="number" name="down" id="downAmt" step="0.01" min="0" value="<?= e($v['down']) ?>" placeholder="0.00">
            </label>
            <label><?= _e('payment_method_label') ?>
                <select name="method" id="methodSel" onchange="toggleTxnRef(this.value)">
                    <?php foreach (['cash' => 'cash', 'telebirr' => 'gcash', 'cbe' => 'card'] as $k => $lk): ?>
                        <option value="<?= $k ?>" <?= $v['method'] === $k ? 'selected' : '' ?>><?= e(__($lk)) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>

        <!-- Transaction Reference — shown only for Telebirr / CBE -->
        <div id="txnRefWrap" style="display:<?= in_array($v['method'], ['telebirr','cbe']) ? 'block' : 'none' ?>;margin-bottom:14px">
            <label style="display:block;font-weight:600;font-size:13px;color:var(--text-secondary);margin-bottom:5px">
                <?= _e('txn_ref_label') ?>
                <span style="color:var(--danger)">*</span>
                <span style="font-size:11.5px;color:var(--text-muted);font-weight:400;margin-left:4px">(<?= _e('txn_required_note') ?>)</span>
            </label>
            <div style="position:relative">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                    style="position:absolute;left:11px;top:50%;transform:translateY(-50%);width:16px;height:16px;color:var(--text-muted);pointer-events:none">
                    <rect x="1" y="4" width="22" height="16" rx="2" ry="2"/><line x1="1" y1="10" x2="23" y2="10"/>
                </svg>
                <input type="text" name="txn_ref" id="txnRefInput"
                       maxlength="100"
                       value="<?= e($v['txn_ref']) ?>"
                       placeholder="<?= _e('txn_ref_ph') ?>"
                       style="width:100%;padding:9px 12px 9px 36px;border:1.5px solid var(--border);border-radius:8px;font-size:13.5px">
            </div>
            <div style="font-size:11.5px;color:var(--text-muted);margin-top:4px">
                <?= _e('txn_ref_hint') ?>
            </div>
        </div>
        <p class="muted small" style="margin-bottom:16px"><?= _e('kilo_min_note') ?></p>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <button class="btn primary" type="submit">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:15px;height:15px"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
                <?= _e('save_order_btn') ?>
            </button>
            <a class="btn" href="orders.php"><?= _e('cancel_btn') ?></a>
        </div>
    </div>
</div>

</div>
</form>

<script>
const CUR = <?= json_encode(CURRENCY) ?>, EXPRESS = <?= EXPRESS_RATE ?>;
const MIN_TXT = <?= json_encode(__('min_charged')) ?>;
const fmt = n => CUR + n.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});

function recalc() {
    let sub = 0;
    document.querySelectorAll('#items tbody tr').forEach(tr => {
        const sel = tr.querySelector('select'); if (!sel) return;
        const opt = sel.selectedOptions[0], qty = parseFloat(tr.querySelector('input[name="qty[]"]').value) || 0;
        if (!opt || !opt.value) {
            tr.querySelector('.price').textContent = '';
            tr.querySelector('.amount').textContent = '';
            return;
        }
        const price = parseFloat(opt.dataset.price), min = parseFloat(opt.dataset.min);
        const charged = qty > 0 ? Math.max(qty, min) : 0;
        const amt = Math.round(charged * price * 100) / 100;
        tr.querySelector('.price').textContent = fmt(price) + ' / ' + opt.dataset.unit;
        tr.querySelector('.amount').textContent = fmt(amt) + (qty > 0 && qty < min ? ' ' + MIN_TXT : '');
        sub += amt;
    });
    const exp  = document.getElementById('express').checked ? Math.round(sub * EXPRESS * 100) / 100 : 0;
    const disc = parseFloat(document.getElementById('discount').value) || 0;
    document.getElementById('subtotal').textContent   = fmt(sub);
    document.getElementById('expressFee').textContent = fmt(exp);
    document.getElementById('total').textContent      = fmt(Math.max(0, sub + exp - disc));
}

document.getElementById('orderForm').addEventListener('input', recalc);

document.getElementById('addRow').addEventListener('click', () => {
    const tbody = document.querySelector('#items tbody');
    const rows  = tbody.querySelectorAll('tr');
    const copy  = rows[rows.length - 1].cloneNode(true);
    copy.querySelector('select').value = '';
    copy.querySelector('input[name="qty[]"]').value = '';
    tbody.appendChild(copy);
    recalc();
});

document.getElementById('items').addEventListener('click', e => {
    if (e.target.closest('.removeRow')) {
        const rows = document.querySelectorAll('#items tbody tr');
        if (rows.length > 1) { e.target.closest('tr').remove(); recalc(); }
    }
});

recalc();

function toggleTxnRef(method) {
    var wrap    = document.getElementById('txnRefWrap');
    var input   = document.getElementById('txnRefInput');
    var downAmt = document.getElementById('downAmt');
    var needsRef = (method === 'telebirr' || method === 'cbe');
    wrap.style.display = needsRef ? 'block' : 'none';
    if (needsRef) {
        // Only required when a down payment amount is entered
        input.required = (parseFloat(downAmt.value) > 0);
    } else {
        input.required = false;
        input.value    = '';
    }
}
// Update required state when down payment changes
document.getElementById('downAmt').addEventListener('input', function() {
    toggleTxnRef(document.getElementById('methodSel').value);
});
// Run once on load
toggleTxnRef(document.getElementById('methodSel').value);
</script>
<?php page_footer(); ?>
