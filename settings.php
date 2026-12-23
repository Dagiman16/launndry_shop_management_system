<?php
require 'config.php';
require_login();

// ---- Live server time via AJAX ----
if (isset($_GET['ping']) && $_GET['ping'] === 'time') {
    header('Content-Type: application/json');
    echo json_encode(['time' => date('M j, Y  H:i:s'), 'ts' => time()]);
    exit;
}

// ---- DB stats ----
$pdo = db();
$orderCount   = (int) $pdo->query("SELECT COUNT(*) FROM orders")->fetchColumn();
$customerCount= (int) $pdo->query("SELECT COUNT(*) FROM customers")->fetchColumn();
$serviceCount = (int) $pdo->query("SELECT COUNT(*) FROM services WHERE is_active=1")->fetchColumn();
$userCount    = (int) $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();

// DB version
try {
    $dbVersion = $pdo->query("SELECT VERSION()")->fetchColumn();
} catch (Throwable $e) {
    $dbVersion = 'Unknown';
}

// Migration status
$rolesExist = (bool) $pdo->query("SHOW TABLES LIKE 'roles'")->fetchColumn();
$userCols   = $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
$migrated   = $rolesExist && in_array('email', $userCols, true);

page_header(__('app_settings_title'));
?>

<style>
/* ---- Settings page specific styles ---- */
.settings-hero {
    background: linear-gradient(135deg, #0B1F45 0%, #1769F5 60%, #3B82F6 100%);
    border-radius: var(--radius-lg);
    padding: 28px 32px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    margin-bottom: 24px;
    color: #fff;
    position: relative;
    overflow: hidden;
}
.settings-hero::before {
    content: '';
    position: absolute;
    right: -40px; top: -40px;
    width: 200px; height: 200px;
    background: rgba(255,255,255,.06);
    border-radius: 50%;
}
.settings-hero::after {
    content: '';
    position: absolute;
    right: 60px; bottom: -60px;
    width: 150px; height: 150px;
    background: rgba(255,255,255,.04);
    border-radius: 50%;
}
.settings-hero-title { font-size: 22px; font-weight: 800; }
.settings-hero-sub   { font-size: 13px; opacity: .75; margin-top: 3px; }

.setting-section-title {
    font-size: 11px; font-weight: 700; letter-spacing: .07em;
    text-transform: uppercase; color: var(--text-muted);
    margin: 24px 0 12px; display: flex; align-items: center; gap: 8px;
}
.setting-section-title::after {
    content: ''; flex: 1; height: 1px; background: var(--border);
}

/* Info row */
.info-row {
    display: flex; align-items: center; justify-content: space-between;
    padding: 11px 0; border-bottom: 1px solid var(--border-light);
    gap: 12px; transition: background var(--transition);
}
.info-row:last-child { border-bottom: none; }
.info-row:hover { background: var(--bg); margin: 0 -4px; padding: 11px 4px; border-radius: 6px; }
.info-row-label { font-size: 13px; color: var(--text-secondary); font-weight: 500; display: flex; align-items: center; gap: 8px; }
.info-row-label svg { width: 15px; height: 15px; color: var(--primary); flex-shrink: 0; }
.info-row-value { font-size: 13.5px; font-weight: 600; color: var(--text-primary); text-align: right; }

/* Stat mini cards */
.stats-mini {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 14px;
    margin-bottom: 20px;
}
@media (max-width: 768px) { .stats-mini { grid-template-columns: repeat(2, 1fr); } }
.stat-mini-card {
    background: var(--white);
    border: 1px solid var(--border);
    border-radius: var(--radius-md);
    padding: 16px 18px;
    text-align: center;
    box-shadow: var(--shadow-sm);
    transition: transform var(--transition), box-shadow var(--transition);
    cursor: default;
}
.stat-mini-card:hover { transform: translateY(-3px); box-shadow: var(--shadow-md); }
.stat-mini-num { font-size: 28px; font-weight: 800; line-height: 1; margin-bottom: 4px; }
.stat-mini-label { font-size: 11.5px; color: var(--text-secondary); text-transform: uppercase; letter-spacing: .04em; }

/* Status pill */
.status-pill {
    display: inline-flex; align-items: center; gap: 6px;
    padding: 4px 12px; border-radius: 20px; font-size: 12px; font-weight: 600;
}
.status-pill.ok  { background: var(--success-light); color: #065F46; }
.status-pill.warn{ background: var(--warning-light); color: #92400E; }
.status-pill.bad { background: var(--danger-light);  color: #991B1B; }
.status-pill .dot{ width: 7px; height: 7px; border-radius: 50%; flex-shrink: 0; }
.status-pill.ok  .dot { background: var(--success); }
.status-pill.warn .dot{ background: var(--warning); }
.status-pill.bad  .dot{ background: var(--danger);  }

/* Live clock */
#liveClock {
    font-family: 'Courier New', monospace;
    font-size: 15px; font-weight: 700;
    color: var(--primary);
    background: var(--primary-light);
    padding: 4px 12px;
    border-radius: 8px;
    display: inline-block;
    min-width: 190px;
    text-align: center;
    transition: opacity .15s ease;
}

/* Collapsible section */
.collapsible-header {
    display: flex; align-items: center; justify-content: space-between;
    cursor: pointer; user-select: none; padding: 2px 0;
}
.collapsible-header:hover h2 { color: var(--primary); }
.collapsible-icon {
    width: 24px; height: 24px;
    background: var(--bg); border-radius: 6px;
    display: flex; align-items: center; justify-content: center;
    color: var(--text-secondary); transition: transform var(--transition), background var(--transition);
    flex-shrink: 0;
}
.collapsible-icon svg { width: 14px; height: 14px; }
.collapsible-icon.open { transform: rotate(180deg); background: var(--primary-light); color: var(--primary); }
.collapsible-body { overflow: hidden; transition: max-height .35s ease, opacity .25s ease; }
.collapsible-body.closed { max-height: 0 !important; opacity: 0; }
</style>

<!-- Hero -->
<div class="settings-hero">
    <div>
        <div class="settings-hero-title"><?= _e('app_settings_title') ?></div>
        <div class="settings-hero-sub"><?= e(__('config_overview_sub', ['name' => SITE_NAME])) ?></div>
    </div>
    <div style="text-align:right;z-index:1">
        <div style="font-size:11px;opacity:.6;margin-bottom:4px;text-transform:uppercase;letter-spacing:.06em"><?= _e('server_time_lbl') ?></div>
        <div id="liveClock"><?= date('M j, Y  H:i:s') ?></div>
    </div>
</div>

<!-- DB Stats -->
<div class="stats-mini">
    <div class="stat-mini-card">
        <div class="stat-mini-num" style="color:var(--primary)"><?= $orderCount ?></div>
        <div class="stat-mini-label"><?= _e('total_orders_lbl') ?></div>
    </div>
    <div class="stat-mini-card">
        <div class="stat-mini-num" style="color:var(--success)"><?= $customerCount ?></div>
        <div class="stat-mini-label"><?= _e('customers_lbl') ?></div>
    </div>
    <div class="stat-mini-card">
        <div class="stat-mini-num" style="color:var(--warning)"><?= $serviceCount ?></div>
        <div class="stat-mini-label"><?= _e('active_services_lbl') ?></div>
    </div>
    <div class="stat-mini-card">
        <div class="stat-mini-num" style="color:var(--purple)"><?= $userCount ?></div>
        <div class="stat-mini-label"><?= _e('system_users_lbl') ?></div>
    </div>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:20px">

<!-- ======= Business Info ======= -->
<div class="panel" id="panel-business">
    <div class="collapsible-header" onclick="toggleSection('business')">
        <h2 style="margin:0;display:flex;align-items:center;gap:8px;transition:color .2s">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:17px;height:17px;color:var(--primary)"><path d="M20.38 3.46 16 2a4 4 0 0 1-8 0L3.62 3.46a2 2 0 0 0-1.34 2.23l.58 3.57a1 1 0 0 0 .99.84H6v10c0 1.1.9 2 2 2h8a2 2 0 0 0 2-2V10h2.15a1 1 0 0 0 .99-.84l.58-3.57a2 2 0 0 0-1.34-2.23z"/></svg>
            <?= _e('biz_info_panel') ?>
        </h2>
        <span class="collapsible-icon open" id="icon-business">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
        </span>
    </div>
    <div class="collapsible-body" id="body-business" style="max-height:400px">
        <div style="height:14px"></div>
        <?php $bizRows = [
            ['building-2', __('biz_name_lbl'),  SITE_NAME],
            ['quote',      __('tagline_lbl'),    SITE_TAGLINE],
            ['map-pin',    __('address_lbl2'),   SITE_ADDRESS],
            ['phone',      __('phone_lbl2'),     SITE_PHONE],
            ['dollar',     __('currency_lbl'),   trim(CURRENCY) . ' (Ethiopian Birr)'],
            ['globe',      __('timezone_lbl'),   date_default_timezone_get()],
        ];
        $bizIcons = [
            'building-2'=> '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M9 3v18"/><path d="M3 9h6"/><path d="M3 15h6"/><path d="M15 9h3"/><path d="M15 15h3"/></svg>',
            'quote'     => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 21c3 0 7-1 7-8V5c0-1.25-.756-2.017-2-2H4c-1.25 0-2 .75-2 1.972V11c0 1.25.75 2 2 2 1 0 1 0 1 1v1c0 1-1 2-2 2s-1 .008-1 1.031V20c0 1 0 1 1 1z"/><path d="M15 21c3 0 7-1 7-8V5c0-1.25-.757-2.017-2-2h-4c-1.25 0-2 .75-2 1.972V11c0 1.25.75 2 2 2h.75c0 2.25.25 4-2.75 4v3c0 1 0 1 1 1z"/></svg>',
            'map-pin'   => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>',
            'phone'     => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07A19.5 19.5 0 0 1 4.69 12 19.79 19.79 0 0 1 1.63 3.5 2 2 0 0 1 3.6 1.32h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L7.91 9a16 16 0 0 0 6 6l.95-.95a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 21.73 16.92z"/></svg>',
            'dollar'    => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>',
            'globe'     => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>',
        ]; ?>
        <?php foreach ($bizRows as [$ico, $label, $value]): ?>
        <div class="info-row">
            <span class="info-row-label"><?= $bizIcons[$ico] ?> <?= e($label) ?></span>
            <span class="info-row-value"><?= e($value) ?></span>
        </div>
        <?php endforeach; ?>
        <?php if (is_admin()): ?>
        <p class="small muted" style="margin-top:12px;padding:10px;background:var(--bg);border-radius:8px">
            <?= _e('edit_config_tip') ?>
        </p>
        <?php endif; ?>
    </div>
</div>

<!-- ======= Order Settings ======= -->
<div class="panel" id="panel-orders">
    <div class="collapsible-header" onclick="toggleSection('orders')">
        <h2 style="margin:0;display:flex;align-items:center;gap:8px;transition:color .2s">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:17px;height:17px;color:var(--success)"><path d="M20.38 3.46 16 2a4 4 0 0 1-8 0L3.62 3.46a2 2 0 0 0-1.34 2.23l.58 3.57a1 1 0 0 0 .99.84H6v10c0 1.1.9 2 2 2h8a2 2 0 0 0 2-2V10h2.15a1 1 0 0 0 .99-.84l.58-3.57a2 2 0 0 0-1.34-2.23z"/></svg>
            <?= _e('order_rules_panel') ?>
        </h2>
        <span class="collapsible-icon open" id="icon-orders">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
        </span>
    </div>
    <div class="collapsible-body" id="body-orders" style="max-height:400px">
        <div style="height:14px"></div>
        <div class="info-row">
            <span class="info-row-label">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:15px;height:15px;color:var(--primary)"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                <?= _e('regular_hours_lbl') ?>
            </span>
            <span class="info-row-value"><?= REGULAR_HOURS ?> <?= _e('hours') ?></span>
        </div>
        <div class="info-row">
            <span class="info-row-label">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:15px;height:15px;color:var(--danger)"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>
                <?= _e('express_hours_lbl') ?>
            </span>
            <span class="info-row-value"><?= EXPRESS_HOURS ?> <?= _e('hours') ?></span>
        </div>
        <div class="info-row">
            <span class="info-row-label">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:15px;height:15px;color:var(--warning)"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
                <?= _e('express_pct_lbl') ?>
            </span>
            <span class="info-row-value" style="color:var(--warning)"><?= (EXPRESS_RATE * 100) ?>%</span>
        </div>
        <div class="info-row">
            <span class="info-row-label">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:15px;height:15px;color:var(--cyan)"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                <?= _e('max_upload_lbl') ?>
            </span>
            <span class="info-row-value"><?= round(MAX_UPLOAD_SIZE/1024/1024, 1) ?> MB</span>
        </div>
        <div class="info-row">
            <span class="info-row-label">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:15px;height:15px;color:var(--purple)"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
                <?= _e('img_types_lbl') ?>
            </span>
            <span class="info-row-value">JPG · PNG · WebP</span>
        </div>
    </div>
</div>

<!-- ======= System Status ======= -->
<div class="panel" id="panel-system" style="grid-column:1/-1">
    <div class="collapsible-header" onclick="toggleSection('system')">
        <h2 style="margin:0;display:flex;align-items:center;gap:8px;transition:color .2s">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:17px;height:17px;color:var(--cyan)"><rect x="2" y="3" width="20" height="14" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/></svg>
            <?= _e('system_status_panel') ?>
        </h2>
        <span class="collapsible-icon open" id="icon-system">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
        </span>
    </div>
    <div class="collapsible-body" id="body-system" style="max-height:500px">
        <div style="height:14px"></div>
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:12px">
            <?php
            $phpOk  = version_compare(PHP_VERSION, '8.0.0', '>=');
            $statuses = [
                ['PHP Version',      PHP_VERSION,    $phpOk  ? 'ok' : 'warn', $phpOk  ? 'PHP 8+ ✓' : 'PHP 7 – upgrade recommended'],
                ['MySQL',            $dbVersion,     'ok',  'Connected'],
                ['Database',         DB_NAME . ' @ ' . DB_HOST, 'ok', 'Active'],
                ['Migration',        $migrated ? 'Complete' : 'Pending', $migrated ? 'ok' : 'warn', $migrated ? 'All tables ready' : 'Run migration'],
                ['Uploads Folder',   is_writable(UPLOAD_DIR) ? 'Writable ✓' : 'Not writable ✗', is_writable(UPLOAD_DIR) ? 'ok' : 'bad', is_writable(UPLOAD_DIR) ? 'Ready for uploads' : 'chmod 755'],
                ['Sessions',         session_status() === PHP_SESSION_ACTIVE ? 'Active' : 'Inactive', session_status() === PHP_SESSION_ACTIVE ? 'ok' : 'bad', ''],
            ];
            foreach ($statuses as [$label, $val, $cls, $hint]):
            ?>
            <div style="background:var(--bg);border-radius:var(--radius-sm);padding:14px 16px;border:1px solid var(--border)">
                <div style="font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:var(--text-muted);font-weight:600;margin-bottom:6px">
                    <?= e($label) ?>
                </div>
                <div style="font-weight:700;font-size:13.5px;margin-bottom:4px"><?= e($val) ?></div>
                <?php if ($hint): ?>
                <span class="status-pill <?= $cls ?>">
                    <span class="dot"></span><?= e($hint) ?>
                </span>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>

        <?php if (!$migrated): ?>
        <div style="margin-top:16px;padding:14px 18px;background:var(--warning-light);border:1px solid #FDE68A;border-radius:var(--radius-sm);display:flex;align-items:center;gap:12px">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:20px;height:20px;color:var(--warning);flex-shrink:0"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
            <div style="flex:1">
                <strong><?= _e('mig_required_banner') ?></strong>
            </div>
            <a href="run_migration.php" class="btn primary small"><?= _e('run_mig_arrow') ?></a>
        </div>
        <?php else: ?>
        <div style="margin-top:16px;padding:12px 16px;background:var(--success-light);border-radius:var(--radius-sm);color:#065F46;font-size:13px;display:flex;align-items:center;gap:8px">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:16px;height:16px"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
            <?= _e('all_systems_ok_msg') ?>
        </div>
        <?php endif; ?>
    </div>
</div>

</div><!-- /grid -->

<script>
// ---- Live clock ----
(function() {
    var clock = document.getElementById('liveClock');
    if (!clock) return;
    function tick() {
        clock.style.opacity = '.5';
        fetch('settings.php?ping=time')
            .then(function(r){ return r.json(); })
            .then(function(d){
                clock.textContent = d.time;
                clock.style.opacity = '1';
            })
            .catch(function(){
                // Fallback: increment locally
                var now = new Date();
                var months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
                var pad = function(n){ return String(n).padStart(2,'0'); };
                clock.textContent = months[now.getMonth()] + ' ' + now.getDate() + ', ' + now.getFullYear()
                    + '  ' + pad(now.getHours()) + ':' + pad(now.getMinutes()) + ':' + pad(now.getSeconds());
                clock.style.opacity = '1';
            });
    }
    setInterval(tick, 1000);
})();

// ---- Collapsible sections ----
function toggleSection(key) {
    var body = document.getElementById('body-' + key);
    var icon = document.getElementById('icon-' + key);
    if (!body) return;
    var isOpen = !body.classList.contains('closed');
    if (isOpen) {
        body.style.maxHeight = body.scrollHeight + 'px';
        requestAnimationFrame(function() {
            requestAnimationFrame(function() {
                body.style.maxHeight = '0';
                body.style.opacity   = '0';
            });
        });
        setTimeout(function(){ body.classList.add('closed'); }, 350);
        icon.classList.remove('open');
    } else {
        body.classList.remove('closed');
        body.style.maxHeight = '0';
        body.style.opacity   = '0';
        requestAnimationFrame(function() {
            requestAnimationFrame(function() {
                body.style.maxHeight = body.scrollHeight + 400 + 'px';
                body.style.opacity   = '1';
            });
        });
        icon.classList.add('open');
    }
}
// Animate bodies on load
document.querySelectorAll('.collapsible-body').forEach(function(b) {
    b.style.maxHeight = b.scrollHeight + 'px';
    b.style.opacity   = '1';
});
</script>

<?php page_footer(); ?>
