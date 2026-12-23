<?php
require 'config.php';
require_admin();
$pdo  = db();
$from = $_GET['from'] ?? date('Y-m-01');
$to   = $_GET['to']   ?? date('Y-m-d');
if (!valid_date($from) || !valid_date($to) || $from > $to) {
    $from = date('Y-m-01');
    $to   = date('Y-m-d');
}
$range = [$from . ' 00:00:00', date('Y-m-d', strtotime($to . ' +1 day')) . ' 00:00:00'];

$daily = $pdo->prepare("
    SELECT
        DATE(paid_at)                                              AS day,
        COUNT(*)                                                   AS n,
        SUM(CASE WHEN method = 'cash'     THEN amount ELSE 0 END) AS cash,
        SUM(CASE WHEN method = 'telebirr' THEN amount ELSE 0 END) AS telebirr,
        SUM(CASE WHEN method = 'cbe'      THEN amount ELSE 0 END) AS cbe,
        SUM(amount)                                                AS total
    FROM payments
    WHERE paid_at >= ? AND paid_at < ?
    GROUP BY DATE(paid_at)
    ORDER BY day
");
$daily->execute($range);
$daily = $daily->fetchAll();

$bySvc = $pdo->prepare("
    SELECT s.name, s.unit, SUM(i.qty) AS qty,
           COUNT(DISTINCT i.order_id) AS orders, SUM(i.line_total) AS amount
    FROM order_items i
    JOIN orders o ON o.id = i.order_id
    JOIN services s ON s.id = i.service_id
    WHERE o.received_at >= ? AND o.received_at < ? AND o.status <> 'cancelled'
    GROUP BY s.id ORDER BY amount DESC
");
$bySvc->execute($range);
$bySvc = $bySvc->fetchAll();

// ---- Payment method breakdown for the period ----
$byMethod = $pdo->prepare("
    SELECT method, COUNT(*) AS txns, SUM(amount) AS total
    FROM payments WHERE paid_at >= ? AND paid_at < ?
    GROUP BY method ORDER BY total DESC
");
$byMethod->execute($range);
$byMethod = $byMethod->fetchAll();

// CSV export — must be before any HTML output
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="laundry-sales-' . $from . '-to-' . $to . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Date', 'Transactions', 'Cash (ETB)', 'Telebirr (ETB)', 'CBE Birr (ETB)', 'Total (ETB)']);
    foreach ($daily as $d) {
        fputcsv($out, array_map('csv_safe', [
            $d['day'], $d['n'], $d['cash'], $d['telebirr'], $d['cbe'], $d['total']
        ]));
    }
    exit;
}

$sum    = fn(string $k) => array_sum(array_column($daily, $k));
$maxSvc = max(array_column($bySvc, 'amount') ?: [1]);

// Method label helper
$methodLabels = [
    'cash'     => __('cash'),
    'telebirr' => __('gcash'),
    'cbe'      => __('card'),
];
$methodColors = ['cash' => 'blue', 'telebirr' => 'green', 'cbe' => 'cyan'];
$methodIcons  = [
    'cash'     => '<rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/>',
    'telebirr' => '<rect x="5" y="2" width="14" height="20" rx="2"/><line x1="12" y1="18" x2="12.01" y2="18"/>',
    'cbe'      => '<path d="M2 9l10-7 10 7v11a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>',
];

page_header(__('reports_title'));
?>

<div class="page-header">
    <div>
        <div class="page-title"><?= _e('reports_title') ?></div>
        <div class="page-subtitle">
            <?= e(date('M j, Y', strtotime($from))) ?> &mdash; <?= e(date('M j, Y', strtotime($to))) ?>
        </div>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
        <form class="search" method="get" style="margin:0;padding:8px 12px;flex-wrap:nowrap">
            <label style="flex-direction:row;align-items:center;gap:6px;min-width:0">
                <?= _e('from_label') ?> <input type="date" name="from" value="<?= e($from) ?>">
            </label>
            <label style="flex-direction:row;align-items:center;gap:6px;min-width:0">
                <?= _e('to_label') ?> <input type="date" name="to" value="<?= e($to) ?>">
            </label>
            <button class="btn primary" type="submit">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:14px;height:14px"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                <?= _e('show_btn') ?>
            </button>
        </form>
        <a class="btn success" href="reports.php?from=<?= e($from) ?>&amp;to=<?= e($to) ?>&amp;export=csv">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:14px;height:14px"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
            <?= _e('export_csv_btn') ?>
        </a>
    </div>
</div>

<!-- ===== KPI SUMMARY CARDS ===== -->
<div class="cards four">
    <div class="card green">
        <div class="card-icon">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
        </div>
        <div class="card-label"><?= _e('total_collected_lbl') ?></div>
        <div class="card-value" style="font-size:19px"><?= money($sum('total')) ?></div>
        <div class="card-change neutral"><?= (int)$sum('n') ?> <?= _e('transactions') ?></div>
    </div>
    <div class="card blue">
        <div class="card-icon">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
        </div>
        <div class="card-label"><?= _e('cash_lbl') ?></div>
        <div class="card-value" style="font-size:19px"><?= money($sum('cash')) ?></div>
    </div>
    <div class="card cyan">
        <div class="card-icon">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="2" width="14" height="20" rx="2"/><line x1="12" y1="18" x2="12.01" y2="18"/></svg>
        </div>
        <div class="card-label"><?= _e('telebirr_lbl') ?></div>
        <div class="card-value" style="font-size:19px"><?= money($sum('telebirr')) ?></div>
    </div>
    <div class="card yellow">
        <div class="card-icon">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 9l10-7 10 7v11a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
        </div>
        <div class="card-label"><?= _e('cbe_lbl') ?></div>
        <div class="card-value" style="font-size:19px"><?= money($sum('cbe')) ?></div>
    </div>
</div>

<div class="grid2">

<!-- ===== DAILY COLLECTIONS TABLE ===== -->
<div class="panel">
    <h2>
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:15px;height:15px;vertical-align:-2px;margin-right:6px"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
        <?= _e('collections_per_day') ?>
    </h2>
    <div class="table-responsive">
    <table>
        <thead>
            <tr>
                <th><?= _e('col_date') ?></th>
                <th class="num"><?= _e('col_txns') ?></th>
                <th class="num"><?= _e('col_cash') ?></th>
                <th class="num"><?= _e('col_telebirr') ?></th>
                <th class="num"><?= _e('col_cbe') ?></th>
                <th class="num"><?= _e('col_total') ?></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($daily as $d): ?>
            <tr>
                <td><?= e(date('D, M j', strtotime($d['day']))) ?></td>
                <td class="num"><?= (int)$d['n'] ?></td>
                <td class="num"><?= money($d['cash']) ?></td>
                <td class="num"><?= money($d['telebirr']) ?></td>
                <td class="num"><?= money($d['cbe']) ?></td>
                <td class="num" style="font-weight:700"><?= money($d['total']) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$daily): ?>
            <tr><td colspan="6" style="text-align:center;padding:24px;color:var(--text-muted)"><?= _e('no_payments_period') ?></td></tr>
        <?php endif; ?>
        </tbody>
        <tfoot>
            <tr class="total">
                <td><?= _e('total') ?></td>
                <td class="num"><?= (int)$sum('n') ?></td>
                <td class="num"><?= money($sum('cash')) ?></td>
                <td class="num"><?= money($sum('telebirr')) ?></td>
                <td class="num"><?= money($sum('cbe')) ?></td>
                <td class="num"><?= money($sum('total')) ?></td>
            </tr>
        </tfoot>
    </table>
    </div>
</div>

<!-- ===== RIGHT COLUMN: SALES BY SERVICE + PAYMENT BREAKDOWN ===== -->
<div>

<!-- Sales by Service -->
<div class="panel" style="margin-bottom:20px">
    <h2>
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:15px;height:15px;vertical-align:-2px;margin-right:6px"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg>
        <?= _e('sales_by_service') ?>
    </h2>
    <?php foreach ($bySvc as $s): ?>
    <div class="occ">
        <div class="occ-label">
            <strong><?= e($s['name']) ?></strong>
            <span><?= e((float)$s['qty'] . ' ' . unit_label($s['unit'])) ?> &middot; <?= (int)$s['orders'] ?> <?= _e('orders_word') ?> &middot; <strong><?= money($s['amount']) ?></strong></span>
        </div>
        <div class="bar"><div style="width: <?= round($s['amount'] / $maxSvc * 100) ?>%"></div></div>
    </div>
    <?php endforeach; ?>
    <?php if (!$bySvc): ?><p class="muted"><?= _e('no_orders_period') ?></p><?php endif; ?>
</div>

<!-- Payment Method Breakdown -->
<div class="panel">
    <h2>
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:15px;height:15px;vertical-align:-2px;margin-right:6px"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
        <?= _e('payment_breakdown') ?>
    </h2>
    <?php if (!$byMethod): ?>
        <p class="muted small"><?= _e('no_payments_in_period') ?></p>
    <?php else: ?>
    <?php
        $totalForPct = array_sum(array_column($byMethod, 'total')) ?: 1;
        $methodIcons2 = ['cash' => '💵', 'telebirr' => '📱', 'cbe' => '🏦'];
        $barColors = ['cash' => 'var(--primary)', 'telebirr' => 'var(--success)', 'cbe' => 'var(--cyan)'];
    ?>
    <?php foreach ($byMethod as $m): ?>
    <div class="occ">
        <div class="occ-label">
            <strong><?= ($methodIcons2[$m['method']] ?? '') . ' ' . e($methodLabels[$m['method']] ?? ucfirst($m['method'])) ?></strong>
            <span><?= (int)$m['txns'] ?> <?= _e('txns_word') ?> &middot; <strong><?= money($m['total']) ?></strong>
                &middot; <span style="color:var(--primary)"><?= round($m['total'] / $totalForPct * 100, 1) ?>%</span>
            </span>
        </div>
        <div class="bar">
            <div style="width:<?= round($m['total'] / $totalForPct * 100) ?>%;background:<?= $barColors[$m['method']] ?? 'var(--primary)' ?>"></div>
        </div>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>
</div>

</div><!-- /right col -->
</div><!-- /grid2 -->

<?php page_footer(); ?>
