<?php
require 'config.php';
require_login();
$pdo       = db();
$q         = trim($_GET['q'] ?? '');
$canDelete = is_admin();   // Only admin can delete

// ---- Handle DELETE (admin only, POST) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_customer'])) {
    verify_csrf();
    if (!is_admin()) {
        flash(__('admin_only_delete'), 'error');
        redirect('customers.php');
    }
    $delId = (int) ($_POST['del_id'] ?? 0);
    if ($delId > 0) {
        $n = $pdo->prepare('SELECT COUNT(*) FROM orders WHERE customer_id = ?');
        $n->execute([$delId]);
        if ((int) $n->fetchColumn() > 0) {
            flash(__('cannot_del_has_orders'), 'error');
        } else {
            $pdo->prepare('DELETE FROM customers WHERE id = ?')->execute([$delId]);
            flash(__('customer_deleted_ok'));
        }
    }
    redirect('customers.php' . ($q ? '?q=' . urlencode($q) : ''));
}

$stmt = $pdo->prepare("
    SELECT c.*,
           COUNT(o.id) AS orders,
           MAX(o.received_at) AS last_order,
           COALESCE(SUM(CASE WHEN o.status <> 'cancelled' THEN o.total END), 0) AS spent
    FROM customers c
    LEFT JOIN orders o ON o.customer_id = c.id
    WHERE c.full_name LIKE ? OR c.phone LIKE ?
    GROUP BY c.id
    ORDER BY c.full_name
");
$stmt->execute(["%$q%", "%$q%"]);
$rows = $stmt->fetchAll();

page_header(__('customers_title'));
?>

<div class="page-header">
    <div>
        <div class="page-title"><?= _e('customers_title') ?></div>
        <div class="page-subtitle">
            <?= e(__('customers_subtitle', ['n' => count($rows), 's' => count($rows) !== 1 ? 's' : ''])) ?>
        </div>
    </div>
    <!-- Both admin and staff can add customers -->
    <a class="btn primary" href="customer_form.php">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor"
             stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
             style="width:16px;height:16px">
            <line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>
        </svg>
        <?= _e('add_customer_btn') ?>
    </a>
</div>

<!-- Search -->
<form class="search" method="get">
    <label><?= _e('search_customers') ?>
        <input type="text" name="q" value="<?= e($q) ?>" placeholder="<?= _e('search_customers_ph') ?>">
    </label>
    <div style="display:flex;gap:8px;align-items:flex-end">
        <button class="btn primary" type="submit">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                 stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                 style="width:14px;height:14px">
                <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
            </svg>
            <?= _e('search') ?>
        </button>
        <?php if ($q): ?><a class="btn" href="customers.php"><?= _e('clear') ?></a><?php endif; ?>
    </div>
</form>

<!-- Table -->
<div class="panel" style="padding:0;overflow:hidden">
<div class="table-responsive">
<table>
    <thead>
        <tr>
            <th><?= _e('col_name') ?></th>
            <th><?= _e('col_phone') ?></th>
            <th><?= _e('col_address') ?></th>
            <th class="num"><?= _e('col_orders') ?></th>
            <th><?= _e('col_last_order') ?></th>
            <th class="num"><?= _e('col_total_spent') ?></th>
            <th style="text-align:center"><?= _e('col_actions') ?></th>
        </tr>
    </thead>
    <tbody>
    <?php foreach ($rows as $c): ?>
        <tr>
            <td>
                <div style="display:flex;align-items:center;gap:10px">
                    <div style="width:34px;height:34px;border-radius:50%;
                                background:linear-gradient(135deg,var(--primary),var(--purple));
                                display:flex;align-items:center;justify-content:center;
                                color:#fff;font-weight:700;font-size:13px;flex-shrink:0">
                        <?= strtoupper(substr($c['full_name'], 0, 1)) ?>
                    </div>
                    <div style="font-weight:600"><?= e($c['full_name']) ?></div>
                </div>
            </td>
            <td><?= e($c['phone']) ?></td>
            <td><?= e($c['address'] ?: '—') ?></td>
            <td class="num">
                <span class="badge received"><?= (int)$c['orders'] ?></span>
            </td>
            <td>
                <?= $c['last_order']
                    ? e(fmt_dt($c['last_order']))
                    : '<span class="muted">' . e(__('never_ordered')) . '</span>' ?>
            </td>
            <td class="num" style="font-weight:600"><?= money($c['spent']) ?></td>
            <td style="text-align:center">
                <div style="display:flex;gap:6px;justify-content:center;flex-wrap:wrap;align-items:center">

                    <!-- Edit: both admin and staff -->
                    <a class="btn small" href="customer_form.php?id=<?= $c['id'] ?>">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
                             stroke="currentColor" stroke-width="2" stroke-linecap="round"
                             stroke-linejoin="round" style="width:12px;height:12px">
                            <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/>
                            <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/>
                        </svg>
                        <?= _e('edit_btn') ?>
                    </a>

                    <!-- New Order: both admin and staff -->
                    <a class="btn small success" href="order_form.php?customer_id=<?= $c['id'] ?>">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
                             stroke="currentColor" stroke-width="2" stroke-linecap="round"
                             stroke-linejoin="round" style="width:12px;height:12px">
                            <line x1="12" y1="5" x2="12" y2="19"/>
                            <line x1="5" y1="12" x2="19" y2="12"/>
                        </svg>
                        <?= _e('new_order_btn') ?>
                    </a>

                    <!-- Delete: ADMIN ONLY — standalone form, NOT nested -->
                    <?php if ($canDelete): ?>
                    <form method="post"
                          onsubmit="return confirm(<?= json_encode(__('delete_confirm', ['name' => $c['full_name']])) ?>)">
                        <?= csrf_field() ?>
                        <input type="hidden" name="delete_customer" value="1">
                        <input type="hidden" name="del_id"          value="<?= (int)$c['id'] ?>">
                        <button class="btn small danger" type="submit" title="<?= _e('delete_btn') ?>">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
                                 stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                 stroke-linejoin="round" style="width:12px;height:12px">
                                <polyline points="3 6 5 6 21 6"/>
                                <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/>
                                <path d="M10 11v6"/><path d="M14 11v6"/>
                                <path d="M9 6V4h6v2"/>
                            </svg>
                        </button>
                    </form>
                    <?php endif; ?>

                </div>
            </td>
        </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?>
        <tr>
            <td colspan="7" style="text-align:center;padding:32px;color:var(--text-muted)">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="2"
                     style="width:36px;height:36px;display:block;margin:0 auto 10px;opacity:.3">
                    <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                    <circle cx="9" cy="7" r="4"/>
                </svg>
                <?= _e('no_customers_tbl') ?>
            </td>
        </tr>
    <?php endif; ?>
    </tbody>
</table>
</div>
</div>

<?php page_footer(); ?>
