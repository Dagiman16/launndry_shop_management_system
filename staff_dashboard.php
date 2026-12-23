<?php
require 'config.php';
require_login();
if (is_admin()) { redirect('index.php'); }

$pdo  = db();
$myId = current_user_id();

// ---- KPIs ----
$inProcess    = (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE status IN ('received','washing','drying','folding')")->fetchColumn();
$readyCount   = (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE status='ready'")->fetchColumn();
$lateCount    = (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE status IN ('received','washing','drying','folding') AND due_at < NOW()")->fetchColumn();
$expressCount = (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE express=1 AND status IN ('received','washing','drying','folding')")->fetchColumn();
$kgToday      = (float) $pdo->query("SELECT COALESCE(SUM(i.qty),0) FROM order_items i JOIN orders o ON o.id=i.order_id JOIN services s ON s.id=i.service_id WHERE s.unit='kg' AND DATE(o.received_at)=CURDATE() AND o.status<>'cancelled'")->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE created_by=? AND DATE(received_at)=CURDATE()");
$stmt->execute([$myId]);
$myToday = (int) $stmt->fetchColumn();

// ---- Work queue ----
$base  = "SELECT o.*, c.full_name, c.phone, (SELECT COALESCE(SUM(amount),0) FROM payments p WHERE p.order_id=o.id) AS paid FROM orders o JOIN customers c ON c.id=o.customer_id ";
$queue   = $pdo->query($base . "WHERE o.status IN ('received','washing','drying','folding') ORDER BY o.express DESC, o.due_at ASC LIMIT 50")->fetchAll();
$pickups = $pdo->query($base . "WHERE o.status='ready' ORDER BY o.due_at ASC LIMIT 20")->fetchAll();

// ---- My recent orders ----
$stmt = $pdo->prepare("SELECT o.*, c.full_name, (SELECT COALESCE(SUM(amount),0) FROM payments p WHERE p.order_id=o.id) AS paid FROM orders o JOIN customers c ON c.id=o.customer_id WHERE o.created_by=? ORDER BY o.received_at DESC LIMIT 10");
$stmt->execute([$myId]);
$myOrders = $stmt->fetchAll();

$hour = (int) date('H');
$greetKey = $hour < 12 ? 'good_morning' : ($hour < 17 ? 'good_afternoon' : 'good_evening');
$greet = __($greetKey);
$firstName = e(explode(' ', trim($_SESSION['full_name'] ?? 'Staff'))[0]);

page_header('Staff Dashboard');
?>

<style>
/* ===== Staff Dashboard ===== */
.sd-welcome {
    background: linear-gradient(135deg, #0B1F45 0%, #1769F5 60%, #3B82F6 100%);
    border-radius: 16px;
    padding: 24px 28px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    margin-bottom: 24px;
    color: #fff;
    position: relative;
    overflow: hidden;
}
.sd-welcome::before {
    content: '';
    position: absolute;
    right: -40px; top: -40px;
    width: 180px; height: 180px;
    background: rgba(255,255,255,.07);
    border-radius: 50%;
}
.sd-welcome::after {
    content: '';
    position: absolute;
    right: 60px; bottom: -50px;
    width: 130px; height: 130px;
    background: rgba(255,255,255,.04);
    border-radius: 50%;
}
.sd-welcome-title {
    font-size: 22px;
    font-weight: 800;
    color: #fff;
    line-height: 1.2;
}
.sd-welcome-sub {
    font-size: 13px;
    color: rgba(255,255,255,.75);
    margin-top: 4px;
}
.sd-welcome .btn {
    background: rgba(255,255,255,.18);
    border: 1.5px solid rgba(255,255,255,.35);
    color: #fff;
    font-weight: 600;
    white-space: nowrap;
    z-index: 1;
    backdrop-filter: blur(4px);
}
.sd-welcome .btn:hover {
    background: rgba(255,255,255,.28);
    transform: translateY(-1px);
}

/* KPI cards */
.sd-kpi-grid {
    display: grid;
    grid-template-columns: repeat(5, 1fr);
    gap: 14px;
    margin-bottom: 24px;
}
@media (max-width: 1100px) { .sd-kpi-grid { grid-template-columns: repeat(3,1fr); } }
@media (max-width: 680px)  { .sd-kpi-grid { grid-template-columns: repeat(2,1fr); } }

.sd-kpi {
    background: #fff;
    border-radius: 12px;
    padding: 16px 18px;
    box-shadow: 0 1px 3px rgba(0,0,0,.08);
    border: 1px solid #E2E8F0;
    transition: transform .2s ease, box-shadow .2s ease;
}
.sd-kpi:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 16px rgba(0,0,0,.10);
}
.sd-kpi-icon {
    width: 42px; height: 42px;
    border-radius: 10px;
    display: flex; align-items: center; justify-content: center;
    margin-bottom: 10px;
}
.sd-kpi-icon svg { width: 20px; height: 20px; }
.sd-kpi-label {
    font-size: 11.5px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: .05em;
    color: #64748B;
    margin-bottom: 3px;
}
.sd-kpi-value {
    font-size: 26px;
    font-weight: 800;
    color: #172B4D;
    line-height: 1.1;
}
.sd-kpi-sub {
    font-size: 11.5px;
    color: #94A3B8;
    margin-top: 4px;
}

/* Panel header */
.sd-panel-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 16px;
}
.sd-panel-title {
    font-size: 15px;
    font-weight: 700;
    color: #172B4D;
    display: flex;
    align-items: center;
    gap: 8px;
}
.sd-panel-title svg { width: 17px; height: 17px; color: #1769F5; flex-shrink: 0; }
.sd-link {
    font-size: 12.5px;
    font-weight: 600;
    color: #1769F5;
    display: flex;
    align-items: center;
    gap: 4px;
    text-decoration: none;
}
.sd-link:hover { color: #0d50cc; }
.sd-link svg { width: 14px; height: 14px; }

/* Table inside panel */
.sd-panel table th {
    background: #F8FAFC;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .05em;
    color: #64748B;
    border-bottom: 1px solid #E2E8F0;
    padding: 9px 12px;
}
.sd-panel table td {
    padding: 11px 12px;
    border-bottom: 1px solid #F1F5F9;
    color: #172B4D;
    font-size: 13.5px;
    vertical-align: middle;
}
.sd-panel table tbody tr:last-child td { border-bottom: none; }
.sd-panel table tbody tr:hover { background: #F8FAFC; }

/* Recent order item */
.sd-order-item {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 11px 0;
    border-bottom: 1px solid #F1F5F9;
}
.sd-order-item:last-child { border-bottom: none; padding-bottom: 0; }
.sd-order-item:first-child { padding-top: 0; }
.sd-order-ref {
    font-size: 13px;
    font-weight: 700;
    color: #1769F5;
    text-decoration: none;
}
.sd-order-ref:hover { color: #0d50cc; text-decoration: underline; }
.sd-order-meta {
    font-size: 11.5px;
    color: #64748B;
    margin-top: 2px;
}
.sd-order-amount {
    font-size: 13.5px;
    font-weight: 700;
    color: #172B4D;
}
.sd-order-balance {
    font-size: 11.5px;
    font-weight: 600;
}
.sd-order-balance.due   { color: #EF4444; }
.sd-order-balance.paid  { color: #10B981; }

/* Express row highlight */
.sd-express-row {
    background: linear-gradient(90deg, rgba(239,68,68,.04), transparent) !important;
}

/* Empty state */
.sd-empty {
    text-align: center;
    padding: 32px 16px;
    color: #94A3B8;
}
.sd-empty svg {
    width: 36px; height: 36px;
    display: block;
    margin: 0 auto 10px;
    opacity: .35;
    color: #94A3B8;
}
.sd-empty p {
    font-size: 13.5px;
    color: #94A3B8;
}
</style>

<!-- ===== WELCOME BANNER ===== -->
<div class="sd-welcome">
    <div style="z-index:1">
        <div class="sd-welcome-title"><?= $greet ?>, <?= $firstName ?>! 👋</div>
        <div class="sd-welcome-sub">
            <span style="background:rgba(255,255,255,.18);border-radius:20px;padding:2px 10px;font-size:11.5px;font-weight:600;margin-right:6px"><?= _e('staff_badge') ?></span>
            <?= _e('welcome_msg') ?>, <?= $firstName ?>!
        </div>
    </div>
    <a class="btn" href="order_form.php" style="z-index:1">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:15px;height:15px"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
        <?= _e('new_order_btn2') ?>
    </a>
</div>

<!-- ===== KPI CARDS ===== -->
<div class="sd-kpi-grid">

    <div class="sd-kpi" style="border-top:3px solid #1769F5">
        <div class="sd-kpi-icon" style="background:#EBF2FF">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#1769F5" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.38 3.46 16 2a4 4 0 0 1-8 0L3.62 3.46a2 2 0 0 0-1.34 2.23l.58 3.57a1 1 0 0 0 .99.84H6v10c0 1.1.9 2 2 2h8a2 2 0 0 0 2-2V10h2.15a1 1 0 0 0 .99-.84l.58-3.57a2 2 0 0 0-1.34-2.23z"/></svg>
        </div>
        <div class="sd-kpi-label"><?= _e('in_process_lbl') ?></div>
        <div class="sd-kpi-value"><?= $inProcess ?></div>
        <div class="sd-kpi-sub"><?= _e('active_orders_sub') ?></div>
    </div>

    <div class="sd-kpi" style="border-top:3px solid #10B981">
        <div class="sd-kpi-icon" style="background:#D1FAE5">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#10B981" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
        </div>
        <div class="sd-kpi-label"><?= _e('ready_pickup_lbl') ?></div>
        <div class="sd-kpi-value"><?= $readyCount ?></div>
        <div class="sd-kpi-sub"><?= _e('waiting_cust_sub') ?></div>
    </div>

    <div class="sd-kpi" style="border-top:3px solid #EF4444">
        <div class="sd-kpi-icon" style="background:#FEE2E2">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#EF4444" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        </div>
        <div class="sd-kpi-label"><?= _e('late_orders_lbl') ?></div>
        <div class="sd-kpi-value" style="color:<?= $lateCount > 0 ? '#EF4444' : '#172B4D' ?>"><?= $lateCount ?></div>
        <div class="sd-kpi-sub"><?= $lateCount > 0 ? _e('past_due_sub') : _e('all_on_time_sub') ?></div>
    </div>

    <div class="sd-kpi" style="border-top:3px solid #F59E0B">
        <div class="sd-kpi-icon" style="background:#FEF3C7">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#F59E0B" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>
        </div>
        <div class="sd-kpi-label"><?= _e('express_queue_lbl') ?></div>
        <div class="sd-kpi-value"><?= $expressCount ?></div>
        <div class="sd-kpi-sub"><?= _e('priority_orders_sub') ?></div>
    </div>

    <div class="sd-kpi" style="border-top:3px solid #06B6D4">
        <div class="sd-kpi-icon" style="background:#CFFAFE">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#06B6D4" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6l3 1m0 0l-3 9a5.002 5.002 0 0 0 6.001 0M6 7l3 9M6 7l6-2m6 2l3-1m-3 1l-3 9a5.002 5.002 0 0 0 6.001 0M18 7l3 9m-3-9l-6-2m0-2v2m0 16V5m0 16H9m3 0h3"/></svg>
        </div>
        <div class="sd-kpi-label"><?= _e('kilos_today_lbl') ?></div>
        <div class="sd-kpi-value"><?= number_format($kgToday, 1) ?> <span style="font-size:14px;font-weight:500;color:#64748B"><?= _e('kg') ?></span></div>
        <div class="sd-kpi-sub"><?= _e('received_today_sub') ?></div>
    </div>

</div>

<!-- ===== WORK QUEUE ===== -->
<div class="panel sd-panel">
    <div class="sd-panel-header">
        <div class="sd-panel-title">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>
            <?= _e('work_queue_title') ?>
            <span style="font-size:12px;font-weight:400;color:#64748B">(<?= _e('express_first_note') ?>)</span>
            <?php if ($lateCount > 0): ?>
                <span class="badge overdue"><?= $lateCount ?> <?= _e('late_badge') ?></span>
            <?php endif; ?>
        </div>
        <a href="orders.php" class="sd-link">
            <?= _e('all_orders_lnk') ?>
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
        </a>
    </div>

    <?php if (!$queue): ?>
        <div class="sd-empty">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
            <p><?= _e('queue_clear_msg') ?></p>
        </div>
    <?php else: ?>
    <div class="table-responsive">
    <table>
        <thead>
            <tr>
                <th><?= _e('col_order_num') ?></th>
                <th><?= _e('col_customer') ?></th>
                <th><?= _e('col_stage') ?></th>
                <th><?= _e('col_due_date') ?></th>
                <th style="text-align:right"><?= _e('col_balance') ?></th>
                <th style="text-align:center"><?= _e('col_action2') ?></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($queue as $o):
            $next = next_status($o['status']);
            $bal  = round($o['total'] - $o['paid'], 2);
        ?>
        <tr <?= $o['express'] ? 'class="sd-express-row"' : '' ?>>
            <td>
                <a href="order_view.php?id=<?= $o['id'] ?>" style="font-weight:700;color:#1769F5;font-size:13.5px">
                    <?= e(order_ref((int)$o['id'])) ?>
                </a>
                <?php if ($o['express']): ?>
                    <span class="badge express" style="margin-left:4px">Express</span>
                <?php endif; ?>
            </td>
            <td>
                <div style="font-weight:600;color:#172B4D"><?= e($o['full_name']) ?></div>
                <div style="font-size:12px;color:#64748B"><?= e($o['phone']) ?></div>
            </td>
            <td><?= status_badge($o) ?></td>
            <td>
                <div style="font-size:13px;color:#172B4D"><?= e(fmt_dt($o['due_at'])) ?></div>
                <?php if (is_late($o)): ?>
                    <span class="badge overdue" style="font-size:11px"><?= _e('overdue_badge') ?></span>
                <?php endif; ?>
            </td>
            <td style="text-align:right">
                <?php if ($bal > 0): ?>
                    <strong style="color:#EF4444"><?= money($bal) ?></strong>
                <?php else: ?>
                    <span style="color:#94A3B8;font-size:12px"><?= _e('paid_lbl') ?></span>
                <?php endif; ?>
            </td>
            <td style="text-align:center">
                <div style="display:flex;gap:5px;justify-content:center;flex-wrap:wrap">
                    <a class="btn small" href="order_view.php?id=<?= $o['id'] ?>">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:13px;height:13px"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                        <?= _e('view_btn') ?>
                    </a>
                    <?php if ($next): ?>
                    <form method="post" action="order_view.php?id=<?= $o['id'] ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="advance">
                        <input type="hidden" name="back"   value="staff">
                        <button class="btn small success" type="submit">
                            → <?= e(status_label($next)) ?>
                        </button>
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

<!-- ===== BOTTOM 2-COL: READY FOR PICKUP + MY RECENT ORDERS ===== -->
<div class="grid2">

<!-- Ready for Pickup -->
<div class="panel sd-panel">
    <div class="sd-panel-header">
        <div class="sd-panel-title">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#10B981" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
            <?= _e('ready_pickup_title') ?>
        </div>
        <a href="orders.php?status=ready" class="sd-link">
            <?= _e('view_all_lnk') ?>
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
        </a>
    </div>

    <?php if (!$pickups): ?>
        <div class="sd-empty">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
            <p><?= _e('nothing_pickup') ?></p>
        </div>
    <?php else: ?>
    <div class="table-responsive">
    <table>
        <thead>
            <tr>
                <th><?= _e('col_order') ?></th>
                <th><?= _e('col_cust_name') ?></th>
                <th style="text-align:right"><?= _e('col_balance') ?></th>
                <th></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($pickups as $o):
            $bal = round($o['total'] - $o['paid'], 2);
        ?>
        <tr>
            <td>
                <a href="order_view.php?id=<?= $o['id'] ?>" style="font-weight:700;color:#1769F5">
                    <?= e(order_ref((int)$o['id'])) ?>
                </a>
                <div style="font-size:11.5px;color:#64748B"><?= e(fmt_dt($o['due_at'])) ?></div>
            </td>
            <td>
                <div style="font-weight:600;color:#172B4D;font-size:13px"><?= e($o['full_name']) ?></div>
                <div style="font-size:11.5px;color:#64748B"><?= e($o['phone']) ?></div>
            </td>
            <td style="text-align:right">
                <?php if ($bal > 0): ?>
                    <strong style="color:#EF4444"><?= money($bal) ?></strong>
                <?php else: ?>
                    <span class="badge ready" style="font-size:11px"><?= _e('paid_lbl') ?></span>
                <?php endif; ?>
            </td>
            <td style="text-align:right">
                <a class="btn small primary" href="order_view.php?id=<?= $o['id'] ?>">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:13px;height:13px"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
                    <?= _e('release_btn') ?>
                </a>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</div>

<!-- My Recent Orders -->
<div class="panel sd-panel">
    <div class="sd-panel-header">
        <div class="sd-panel-title">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
            <?= _e('my_recent_orders_lbl') ?>
        </div>
        <a href="orders.php" class="sd-link">
            <?= _e('view_all_lnk') ?>
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
        </a>
    </div>

    <?php if (!$myOrders): ?>
        <div class="sd-empty">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.38 3.46 16 2a4 4 0 0 1-8 0L3.62 3.46a2 2 0 0 0-1.34 2.23l.58 3.57a1 1 0 0 0 .99.84H6v10c0 1.1.9 2 2 2h8a2 2 0 0 0 2-2V10h2.15a1 1 0 0 0 .99-.84l.58-3.57a2 2 0 0 0-1.34-2.23z"/></svg>
            <p><?= _e('no_orders_yet_msg') ?></p>
        </div>
    <?php else: ?>
    <div>
        <?php foreach ($myOrders as $o):
            $bal = round($o['total'] - $o['paid'], 2);
        ?>
        <div class="sd-order-item">
            <!-- Left: ref + meta -->
            <div style="flex:1;min-width:0">
                <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-bottom:3px">
                    <a href="order_view.php?id=<?= $o['id'] ?>" class="sd-order-ref">
                        <?= e(order_ref((int)$o['id'])) ?>
                    </a>
                    <?= status_badge($o) ?>
                    <?php if ($o['express']): ?>
                        <span class="badge express">Express</span>
                    <?php endif; ?>
                </div>
                <div class="sd-order-meta">
                    <?= e($o['full_name']) ?> &bull; <?= e(fmt_dt($o['received_at'])) ?>
                </div>
            </div>
            <!-- Right: amount -->
            <div style="text-align:right;flex-shrink:0">
                <div class="sd-order-amount"><?= money($o['total']) ?></div>
                <?php if ($bal > 0): ?>
                    <div class="sd-order-balance due"><?= money($bal) ?> <?= _e('due_lbl') ?></div>
                <?php else: ?>
                    <div class="sd-order-balance paid"><?= _e('fully_paid_lbl') ?></div>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

</div><!-- /grid2 -->

<?php page_footer(); ?>
