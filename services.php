<?php
require 'config.php';
require_admin();
$rows = db()->query('SELECT s.*, (SELECT COUNT(*) FROM order_items i WHERE i.service_id = s.id) AS used FROM services s ORDER BY s.is_active DESC, s.id')->fetchAll();
page_header(__('services_title'));
?>

<div class="page-header">
    <div>
        <div class="page-title"><?= _e('services_title') ?></div>
        <div class="page-subtitle"><?= e(__('services_subtitle', ['n' => count($rows), 's' => count($rows) !== 1 ? 's' : ''])) ?></div>
    </div>
    <a class="btn primary" href="service_form.php">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:16px;height:16px"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
        <?= _e('add_service_btn') ?>
    </a>
</div>

<div class="panel" style="padding:0;overflow:hidden">
    <div class="table-responsive">
    <table>
        <thead>
            <tr>
                <th><?= _e('col_service_name') ?></th>
                <th><?= _e('col_unit') ?></th>
                <th class="num"><?= _e('col_price') ?></th>
                <th class="num"><?= _e('col_minimum') ?></th>
                <th class="num"><?= _e('col_times_ordered') ?></th>
                <th style="text-align:center"><?= _e('col_status') ?></th>
                <th style="text-align:center"><?= _e('col_action') ?></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $s): ?>
            <tr<?= $s['is_active'] ? '' : ' class="disabled"' ?>>
                <td>
                    <div style="display:flex;align-items:center;gap:10px">
                        <div style="width:36px;height:36px;border-radius:9px;background:<?= $s['is_active'] ? 'var(--primary-light)' : 'var(--border-light)' ?>;display:flex;align-items:center;justify-content:center;color:<?= $s['is_active'] ? 'var(--primary)' : 'var(--text-muted)' ?>;flex-shrink:0">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:16px;height:16px"><path d="M20.38 3.46 16 2a4 4 0 0 1-8 0L3.62 3.46a2 2 0 0 0-1.34 2.23l.58 3.57a1 1 0 0 0 .99.84H6v10c0 1.1.9 2 2 2h8a2 2 0 0 0 2-2V10h2.15a1 1 0 0 0 .99-.84l.58-3.57a2 2 0 0 0-1.34-2.23z"/></svg>
                        </div>
                        <div style="font-weight:600"><?= e($s['name']) ?></div>
                    </div>
                </td>
                <td><span class="badge received"><?php
                    $perKey = 'unit_per_' . $s['unit'];
                    $perLbl = __($perKey);
                    echo e($perLbl === $perKey ? 'per ' . unit_label($s['unit']) : $perLbl);
                ?></span></td>
                <td class="num" style="font-weight:700"><?= money($s['price']) ?></td>
                <td class="num"><?= e((float)$s['min_qty'] . ' ' . unit_label($s['unit'])) ?></td>
                <td class="num">
                    <?php if ((int)$s['used'] > 0): ?>
                        <span class="badge received"><?= (int)$s['used'] ?>x</span>
                    <?php else: ?>
                        <span class="muted">0</span>
                    <?php endif; ?>
                </td>
                <td style="text-align:center">
                    <?= $s['is_active']
                        ? '<span class="badge ready">' . e(__('active_badge')) . '</span>'
                        : '<span class="badge cancelled">' . e(__('hidden_badge')) . '</span>' ?>
                </td>
                <td style="text-align:center">
                    <a class="btn small" href="service_form.php?id=<?= $s['id'] ?>">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:12px;height:12px"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                        <?= _e('edit_btn_lbl') ?>
                    </a>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?>
            <tr><td colspan="7" style="text-align:center;padding:32px;color:var(--text-muted)"><?= _e('no_services_yet') ?></td></tr>
        <?php endif; ?>
        </tbody>
    </table>
    </div>
</div>

<div class="alert warning" style="max-width:640px">
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:16px;height:16px;flex-shrink:0"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
    <?= _e('price_note') ?>
</div>

<?php page_footer(); ?>
