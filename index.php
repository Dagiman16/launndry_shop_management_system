<?php
require 'config.php';
require_login();

// Staff get their own focused dashboard
if (is_staff()) {
    redirect('staff_dashboard.php');
}

// Admin-only beyond this point
$pdo = db();

// STATUS_LABEL_KEY maps status values to translation keys
const STATUS_LABEL_KEY = [
    'received' => 'status_received',
    'washing'  => 'status_washing',
    'drying'   => 'status_drying',
    'folding'  => 'status_folding',
    'ready'    => 'status_ready',
    'claimed'  => 'status_claimed',
    'cancelled'=> 'status_cancelled',
];

// ---- KPI Queries ----
$inProcess   = (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE status IN ('received','washing','drying','folding')")->fetchColumn();
$ready       = (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'ready'")->fetchColumn();
$late        = (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE status IN ('received','washing','drying','folding') AND due_at < NOW()")->fetchColumn();
$todaySales  = $pdo->query("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE DATE(paid_at) = CURDATE()")->fetchColumn();
$receivables = $pdo->query("SELECT COALESCE(SUM(o.total - (SELECT COALESCE(SUM(p.amount), 0) FROM payments p WHERE p.order_id = o.id)), 0)
                            FROM orders o WHERE o.status <> 'cancelled'")->fetchColumn();
$kgToday     = $pdo->query("SELECT COALESCE(SUM(i.qty), 0) FROM order_items i JOIN orders o ON o.id = i.order_id JOIN services s ON s.id = i.service_id
                        WHERE s.unit = 'kg' AND DATE(o.received_at) = CURDATE() AND o.status <> 'cancelled'")->fetchColumn();

// ---- Chart data: last 7 days daily orders ----
$chart7 = $pdo->query("SELECT DATE(received_at) AS d, COUNT(*) AS n FROM orders WHERE received_at >= CURDATE() - INTERVAL 6 DAY AND status <> 'cancelled' GROUP BY DATE(received_at)")->fetchAll();
$chart30 = $pdo->query("SELECT DATE(received_at) AS d, COUNT(*) AS n FROM orders WHERE received_at >= CURDATE() - INTERVAL 29 DAY AND status <> 'cancelled' GROUP BY DATE(received_at)")->fetchAll();
$chartMonth = $pdo->query("SELECT DATE_FORMAT(received_at,'%Y-%m') AS d, COUNT(*) AS n FROM orders WHERE received_at >= CURDATE() - INTERVAL 11 MONTH AND status <> 'cancelled' GROUP BY DATE_FORMAT(received_at,'%Y-%m')")->fetchAll();

// ---- Order Status distribution ----
$statusDist = $pdo->query("SELECT status, COUNT(*) AS n FROM orders WHERE status NOT IN ('cancelled') GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);

// ---- Work queue & pickups ----
$base    = "SELECT o.*, c.full_name, c.phone, (SELECT COALESCE(SUM(amount), 0) FROM payments p WHERE p.order_id = o.id) AS paid
            FROM orders o JOIN customers c ON c.id = o.customer_id ";
$queue   = $pdo->query($base . "WHERE o.status IN ('received','washing','drying','folding') ORDER BY o.express DESC, o.due_at")->fetchAll();
$pickups = $pdo->query($base . "WHERE o.status = 'ready' ORDER BY o.due_at")->fetchAll();

page_header(__('dashboard'));
?>

<!-- ---- WELCOME ---- -->
<div class="page-header">
    <div>
        <div class="page-title"><?= _e('dashboard') ?></div>
        <div class="page-subtitle"><?= _e('welcome_msg') ?>, <?= e($_SESSION['full_name'] ?? 'User') ?>! 👋</div>
    </div>
    <a class="btn primary" href="order_form.php">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:16px;height:16px"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
        <?= _e('new_laundry_order') ?>
    </a>
</div>

<!-- ---- STAT CARDS ---- -->
<div class="cards six">
    <div class="card blue">
        <div class="card-icon">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.38 3.46 16 2a4 4 0 0 1-8 0L3.62 3.46a2 2 0 0 0-1.34 2.23l.58 3.57a1 1 0 0 0 .99.84H6v10c0 1.1.9 2 2 2h8a2 2 0 0 0 2-2V10h2.15a1 1 0 0 0 .99-.84l.58-3.57a2 2 0 0 0-1.34-2.23z"/></svg>
        </div>
        <div class="card-label"><?= _e('in_process') ?></div>
        <div class="card-value"><?= $inProcess ?></div>
        <div class="card-change neutral">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
            <?= _e('active_orders') ?>
        </div>
    </div>
    <div class="card green">
        <div class="card-icon">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
        </div>
        <div class="card-label"><?= _e('ready_for_pickup') ?></div>
        <div class="card-value"><?= $ready ?></div>
        <div class="card-change up">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/></svg>
            <?= _e('waiting_customer') ?>
        </div>
    </div>
    <div class="card red">
        <div class="card-icon">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        </div>
        <div class="card-label"><?= _e('late_orders') ?></div>
        <div class="card-value"><?= $late ?></div>
        <div class="card-change <?= $late > 0 ? 'down' : 'neutral' ?>">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 8 8 12 12 16"/><line x1="16" y1="12" x2="8" y2="12"/></svg>
            <?= _e('past_due_date') ?>
        </div>
    </div>
    <div class="card cyan">
        <div class="card-icon">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6l3 1m0 0l-3 9a5.002 5.002 0 0 0 6.001 0M6 7l3 9M6 7l6-2m6 2l3-1m-3 1l-3 9a5.002 5.002 0 0 0 6.001 0M18 7l3 9m-3-9l-6-2m0-2v2m0 16V5m0 16H9m3 0h3"/></svg>
        </div>
        <div class="card-label"><?= _e('kilos_today') ?></div>
        <div class="card-value"><?= number_format((float)$kgToday, 1) ?> <small style="font-size:14px;font-weight:500"><?= _e('kg') ?></small></div>
        <div class="card-change neutral"><?= _e('received_today') ?></div>
    </div>
    <div class="card yellow">
        <div class="card-icon">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
        </div>
        <div class="card-label"><?= _e('collected_today') ?></div>
        <div class="card-value" style="font-size:20px"><?= money($todaySales) ?></div>
        <div class="card-change up">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/></svg>
            <?= _e('todays_payments') ?>
        </div>
    </div>
    <div class="card purple">
        <div class="card-icon">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
        </div>
        <div class="card-label"><?= _e('unpaid_balance') ?></div>
        <div class="card-value" style="font-size:18px"><?= money($receivables) ?></div>
        <div class="card-change <?= $receivables > 0 ? 'down' : 'neutral' ?>"><?= _e('outstanding_dues') ?></div>
    </div>
</div>

<!-- ---- ANALYTICS ROW ---- -->
<div class="grid-charts">
    <div class="panel">
        <div class="panel-header">
            <div>
                <h2><?= _e('laundry_activity') ?></h2>
                <div class="small muted" id="chartSubtitle"><?= _e('last_7_days') ?></div>
            </div>
            <div class="chart-tabs">
                <button class="chart-tab active" data-range="7"><?= _e('last_7_days') ?></button>
                <button class="chart-tab" data-range="30"><?= _e('last_30_days') ?></button>
                <button class="chart-tab" data-range="month"><?= _e('this_month') ?></button>
            </div>
        </div>
        <div class="chart-container">
            <canvas id="activityChart"></canvas>
        </div>
    </div>
    <div class="panel">
        <div class="panel-header">
            <h2><?= _e('order_status') ?></h2>
        </div>
        <div class="chart-container" style="height:200px">
            <canvas id="statusChart"></canvas>
        </div>
        <div id="statusLegend" style="margin-top:14px;display:flex;flex-direction:column;gap:7px;font-size:12.5px"></div>
    </div>
</div>

<!-- ---- WORK QUEUE ---- -->
<div class="panel">
    <div class="panel-header">
        <h2>
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:16px;height:16px;vertical-align:-2px;margin-right:6px"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>
            <?= _e('work_queue') ?>
            <span style="color:var(--text-secondary);font-size:12px;font-weight:400">(<?= _e('express_first') ?>)</span>
        </h2>
        <a href="orders.php" class="panel-action">
            <?= _e('view_all') ?>
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
        </a>
    </div>
    <?php if (!$queue): ?>
        <p class="muted" style="padding:16px 0;text-align:center"><?= _e('no_laundry_in_process') ?></p>
    <?php else: ?>
    <div class="table-responsive">
    <table>
        <thead>
            <tr>
                <th>#</th>
                <th><?= _e('customer') ?></th>
                <th><?= _e('stage') ?></th>
                <th><?= _e('due_date') ?></th>
                <th class="num"><?= _e('balance') ?></th>
                <th style="text-align:center"><?= _e('action') ?></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($queue as $o): $next = next_status($o['status']); ?>
            <tr>
                <td>
                    <a href="order_view.php?id=<?= $o['id'] ?>" style="font-weight:700;color:var(--primary)"><?= e(order_ref((int)$o['id'])) ?></a>
                    <?= $o['express'] ? '<span class="badge express" style="margin-left:4px">' . _e('status_express') . '</span>' : '' ?>
                </td>
                <td>
                    <div style="font-weight:600"><?= e($o['full_name']) ?></div>
                    <div class="small muted"><?= e($o['phone']) ?></div>
                </td>
                <td><?= status_badge($o) ?></td>
                <td>
                    <div><?= e(fmt_dt($o['due_at'])) ?></div>
                    <?php if (is_late($o)): ?><span class="badge overdue small"><?= _e('status_overdue') ?></span><?php endif; ?>
                </td>
                <td class="num">
                    <?php $bal = round($o['total'] - $o['paid'], 2); ?>
                    <?= $bal > 0 ? '<strong class="refund">' . money($bal) . '</strong>' : '<span class="muted">' . _e('paid') . '</span>' ?>
                </td>
                <td style="text-align:center">
                    <div style="display:flex;gap:6px;justify-content:center;flex-wrap:wrap">
                        <a class="btn small" href="order_view.php?id=<?= $o['id'] ?>">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:13px;height:13px"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                            <?= _e('view') ?>
                        </a>
                        <?php if ($next): ?>
                        <form method="post" action="order_view.php?id=<?= $o['id'] ?>"><?= csrf_field() ?>
                            <input type="hidden" name="action" value="advance">
                            <input type="hidden" name="back" value="index">
                            <button class="btn small success" type="submit"><?= _e('mark_as') ?> <?= e(__(STATUS_LABEL_KEY[$next] ?? 'status_' . $next)) ?></button>
                        </form>
                        <?php endif; ?>
                    </div>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</div>

<!-- ---- READY FOR PICKUP ---- -->
<div class="panel">
    <div class="panel-header">
        <h2>
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="var(--success)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:16px;height:16px;vertical-align:-2px;margin-right:6px"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
            <?= _e('ready_for_pickup') ?>
        </h2>
        <a href="orders.php?status=ready" class="panel-action">
            <?= _e('view_all') ?>
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
        </a>
    </div>
    <?php if (!$pickups): ?>
        <p class="muted" style="padding:16px 0;text-align:center"><?= _e('nothing_waiting') ?></p>
    <?php else: ?>
    <div class="table-responsive">
    <table>
        <thead>
            <tr>
                <th><?= _e('order_ref') ?></th>
                <th><?= _e('customer') ?></th>
                <th><?= _e('ready_since') ?></th>
                <th class="num"><?= _e('total') ?></th>
                <th class="num"><?= _e('balance') ?></th>
                <th style="text-align:center"><?= _e('action') ?></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($pickups as $o):
            $bal  = round($o['total'] - $o['paid'], 2);
            $days = (int) floor((time() - strtotime($o['due_at'])) / 86400);
        ?>
            <tr>
                <td><a href="order_view.php?id=<?= $o['id'] ?>" style="font-weight:700;color:var(--primary)"><?= e(order_ref((int)$o['id'])) ?></a></td>
                <td>
                    <div style="font-weight:600"><?= e($o['full_name']) ?></div>
                    <div class="small muted"><?= e($o['phone']) ?></div>
                </td>
                <td>
                    <?= e(fmt_dt($o['due_at'])) ?>
                    <?= $days >= 7 ? '<span class="badge overdue" style="margin-left:4px">' . _e('unclaimed_days') . ' ' . $days . 'd</span>' : '' ?>
                </td>
                <td class="num"><?= money($o['total']) ?></td>
                <td class="num"><?= $bal > 0 ? '<strong class="refund">' . money($bal) . '</strong>' : '<span class="badge ready">' . _e('paid') . '</span>' ?></td>
                <td style="text-align:center">
                    <a class="btn small primary" href="order_view.php?id=<?= $o['id'] ?>">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:13px;height:13px"><polyline points="23 7 13.5 16.5 8.5 11.5 1 19"/><polyline points="17 7 23 7 23 13"/></svg>
                        <?= _e('release') ?>
                    </a>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</div>

<script>
var data7 = <?= json_encode(array_column($chart7, 'n')) ?>;
var labels7 = <?= json_encode(array_map(fn($r) => date('D', strtotime($r['d'])), $chart7)) ?>;
var data30 = <?= json_encode(array_column($chart30, 'n')) ?>;
var labels30 = <?= json_encode(array_map(fn($r) => date('M j', strtotime($r['d'])), $chart30)) ?>;
var dataMonth = <?= json_encode(array_column($chartMonth, 'n')) ?>;
var labelsMonth = <?= json_encode(array_map(fn($r) => date('M Y', strtotime($r['d'] . '-01')), $chartMonth)) ?>;

var statusData = <?= json_encode(array_values($statusDist)) ?>;
var statusLabels = <?= json_encode(array_map(fn($k) => __(STATUS_LABEL_KEY[$k] ?? ('status_' . $k)), array_keys($statusDist))) ?>;

// Translated subtitles for chart tabs
var subtitles = {
    '7':     <?= json_encode(__('last_7_days')) ?>,
    '30':    <?= json_encode(__('last_30_days')) ?>,
    'month': <?= json_encode(__('this_month')) ?>
};

var actCtx = document.getElementById('activityChart').getContext('2d');
var gradient = actCtx.createLinearGradient(0, 0, 0, 220);
gradient.addColorStop(0, 'rgba(23,105,245,0.2)');
gradient.addColorStop(1, 'rgba(23,105,245,0)');

var actChart = new Chart(actCtx, {
    type: 'line',
    data: {
        labels: labels7,
        datasets: [{
            label: <?= json_encode(__('orders')) ?>,
            data: data7,
            borderColor: '#1769F5',
            backgroundColor: gradient,
            borderWidth: 2.5,
            pointBackgroundColor: '#1769F5',
            pointRadius: 4,
            pointHoverRadius: 6,
            tension: 0.4,
            fill: true
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: { display: false },
            tooltip: {
                backgroundColor: '#172B4D',
                padding: 10,
                callbacks: { label: ctx => ctx.parsed.y + ' ' + <?= json_encode(__('orders')) ?> }
            }
        },
        scales: {
            x: { grid: { display: false }, ticks: { font: { size: 12 }, color: '#94A3B8' } },
            y: { beginAtZero: true, grid: { color: 'rgba(0,0,0,.04)' }, ticks: { font: { size: 12 }, color: '#94A3B8', stepSize: 1 } }
        }
    }
});

document.querySelectorAll('.chart-tab').forEach(function(tab) {
    tab.addEventListener('click', function() {
        document.querySelectorAll('.chart-tab').forEach(t => t.classList.remove('active'));
        this.classList.add('active');
        var range = this.dataset.range;
        var newLabels = range === '7' ? labels7 : (range === '30' ? labels30 : labelsMonth);
        var newData   = range === '7' ? data7   : (range === '30' ? data30   : dataMonth);
        actChart.data.labels = newLabels;
        actChart.data.datasets[0].data = newData;
        actChart.update('active');
        document.getElementById('chartSubtitle').textContent = subtitles[range] || '';
    });
});

var STATUS_COLORS = {
    <?= json_encode(__('status_received')) ?>: '#8B5CF6',
    <?= json_encode(__('status_washing'))  ?>: '#06B6D4',
    <?= json_encode(__('status_drying'))   ?>: '#F59E0B',
    <?= json_encode(__('status_folding'))  ?>: '#F97316',
    <?= json_encode(__('status_ready'))    ?>: '#10B981',
    <?= json_encode(__('status_claimed'))  ?>: '#94A3B8'
};
var colors = statusLabels.map(l => STATUS_COLORS[l] || '#CBD5E1');
var total  = statusData.reduce(function(a,b){return a+b;}, 0) || 1;

var sCtx = document.getElementById('statusChart').getContext('2d');
new Chart(sCtx, {
    type: 'doughnut',
    data: { labels: statusLabels, datasets: [{ data: statusData, backgroundColor: colors, borderWidth: 2, borderColor: '#fff', hoverOffset: 6 }] },
    options: {
        responsive: true, maintainAspectRatio: false, cutout: '68%',
        plugins: {
            legend: { display: false },
            tooltip: { backgroundColor: '#172B4D', callbacks: { label: ctx => ' ' + ctx.label + ': ' + ctx.parsed + ' (' + Math.round(ctx.parsed / total * 100) + '%)' } }
        }
    },
    plugins: [{
        id: 'centerText',
        afterDraw(chart) {
            var { ctx, chartArea: { left, right, top, bottom } } = chart;
            var cx = (left + right) / 2, cy = (top + bottom) / 2;
            ctx.save();
            ctx.font = 'bold 22px sans-serif';
            ctx.fillStyle = '#172B4D';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.fillText(total, cx, cy - 10);
            ctx.font = '12px sans-serif';
            ctx.fillStyle = '#94A3B8';
            ctx.fillText(<?= json_encode(__('order_status')) ?>, cx, cy + 12);
            ctx.restore();
        }
    }]
});

var legend = document.getElementById('statusLegend');
statusLabels.forEach(function(label, i) {
    var pct = statusData[i] ? Math.round(statusData[i] / total * 100) : 0;
    legend.innerHTML += '<div style="display:flex;align-items:center;justify-content:space-between;gap:8px">'
        + '<div style="display:flex;align-items:center;gap:7px">'
        + '<span style="width:10px;height:10px;border-radius:50%;background:' + colors[i] + ';flex-shrink:0"></span>'
        + '<span>' + label + '</span></div>'
        + '<span style="font-weight:600">' + pct + '%</span></div>';
});
</script>
<?php page_footer(); ?>
