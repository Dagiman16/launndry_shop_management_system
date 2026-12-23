<?php
require 'config.php';
require_login();
$pdo    = db();
$q      = trim($_GET['q'] ?? '');
$status = $_GET['status'] ?? '';
$where  = [];
$params = [];
if ($q !== '') {
    $where[]  = '(c.full_name LIKE ? OR c.phone LIKE ? OR o.id = ?)';
    array_push($params, "%$q%", "%$q%", (int) preg_replace('/\D/', '', $q));
}
if ($status === 'late') {
    $where[] = "o.status IN ('received','washing','drying','folding') AND o.due_at < NOW()";
} elseif ($status === 'unpaid') {
    $where[] = "o.status <> 'cancelled' AND o.total > (SELECT COALESCE(SUM(amount), 0) FROM payments p WHERE p.order_id = o.id)";
} elseif (isset(STATUS_LABELS[$status])) {
    $where[]  = 'o.status = ?';
    $params[] = $status;
}
$sql  = "SELECT o.*, c.full_name, c.phone, (SELECT COALESCE(SUM(amount), 0) FROM payments p WHERE p.order_id = o.id) AS paid
         FROM orders o JOIN customers c ON c.id = o.customer_id"
      . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
      . ' ORDER BY o.id DESC LIMIT 200';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$orders = $stmt->fetchAll();
page_header(_e('orders'));
?>

<div class="page-header">
    <div>
        <div class="page-title"><?= _e('orders') ?></div>
        <div class="page-subtitle">
            <?= count($orders) ?> <?= _e('orders_found') ?><?= $q ? ' ' . __('filter') . ': "' . e($q) . '"' : '' ?>
        </div>
    </div>
    <a class="btn primary" href="order_form.php">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:16px;height:16px"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
        <?= _e('nav_new_order') ?>
    </a>
</div>

<form class="search" method="get">
    <label><?= _e('search_label') ?>
        <input type="text" name="q" value="<?= e($q) ?>" placeholder="<?= _e('search_orders_ph') ?>">
    </label>
    <label><?= _e('status_label') ?>
        <select name="status">
            <option value=""><?= _e('all_orders_opt') ?></option>
            <?php foreach (STATUS_LABELS as $k => $l): ?>
                <option value="<?= $k ?>" <?= $status === $k ? 'selected' : '' ?>><?= e(__('status_' . $k)) ?></option>
            <?php endforeach; ?>
            <option value="late"   <?= $status === 'late'   ? 'selected' : '' ?>><?= _e('late_filter_opt') ?></option>
            <option value="unpaid" <?= $status === 'unpaid' ? 'selected' : '' ?>><?= _e('unpaid_filter_opt') ?></option>
        </select>
    </label>
    <div style="display:flex;gap:8px;align-items:flex-end">
        <button class="btn primary" type="submit">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:14px;height:14px"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
            <?= _e('filter_btn') ?>
        </button>
        <?php if ($q || $status): ?>
        <a class="btn" href="orders.php"><?= _e('clear') ?></a>
        <?php endif; ?>
    </div>
</form>

<div class="panel" style="padding:0;overflow:hidden">
    <div class="table-responsive">
    <table>
        <thead>
            <tr>
                <th><?= _e('order_ref') ?></th>
                <th><?= _e('customer') ?></th>
                <th><?= _e('received_col') ?></th>
                <th><?= _e('due_date') ?></th>
                <th><?= _e('status_label') ?></th>
                <th class="num"><?= _e('total') ?></th>
                <th class="num"><?= _e('balance') ?></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($orders as $o):
            $bal = round($o['total'] - $o['paid'], 2);
        ?>
            <tr<?= $o['status'] === 'cancelled' ? ' class="disabled"' : '' ?>>
                <td>
                    <a href="order_view.php?id=<?= $o['id'] ?>" style="font-weight:700;color:var(--primary)"><?= e(order_ref((int)$o['id'])) ?></a>
                    <?= $o['express'] ? ' <span class="badge express">' . _e('status_express') . '</span>' : '' ?>
                </td>
                <td>
                    <div style="font-weight:600"><?= e($o['full_name']) ?></div>
                    <div class="small muted"><?= e($o['phone']) ?></div>
                </td>
                <td><div><?= e(fmt_dt($o['received_at'])) ?></div></td>
                <td><div><?= e(fmt_dt($o['due_at'])) ?></div></td>
                <td><?= status_badge($o) ?></td>
                <td class="num"><?= money($o['total']) ?></td>
                <td class="num">
                    <?= $bal > 0
                        ? '<strong class="refund">' . money($bal) . '</strong>'
                        : '<span class="badge ready">' . _e('paid') . '</span>' ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$orders): ?>
            <tr><td colspan="7" style="text-align:center;padding:32px;color:var(--text-muted)">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:36px;height:36px;display:block;margin:0 auto 10px;opacity:.3"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                <?= _e('no_orders_found') ?>
            </td></tr>
        <?php endif; ?>
        </tbody>
    </table>
    </div>
</div>

<?php page_footer(); ?>
