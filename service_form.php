<?php
require 'config.php';
require_admin();
$pdo = db();
$id  = (int) ($_GET['id'] ?? 0);
$s   = ['name' => '', 'unit' => 'kg', 'price' => '', 'min_qty' => '1', 'is_active' => 1];
if ($id) {
    $stmt = $pdo->prepare('SELECT * FROM services WHERE id = ?');
    $stmt->execute([$id]);
    $s = $stmt->fetch() ?: exit(__('svc_not_found'));
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $s = [
        'name'      => trim($_POST['name'] ?? ''),
        'unit'      => $_POST['unit'] ?? '',
        'price'     => trim($_POST['price'] ?? ''),
        'min_qty'   => trim($_POST['min_qty'] ?? ''),
        'is_active' => !empty($_POST['is_active']) ? 1 : 0,
    ];
    if ($s['name'] === '') {
        $error = __('enter_svc_name_err');
    } elseif (!in_array($s['unit'], ['kg', 'piece', 'load'], true)) {
        $error = __('choose_unit_err');
    } elseif (!is_numeric($s['price']) || $s['price'] <= 0) {
        $error = __('price_gt_zero_err');
    } elseif (!is_numeric($s['min_qty']) || $s['min_qty'] <= 0) {
        $error = __('min_qty_gt_zero_err');
    } else {
        $dup = $pdo->prepare('SELECT id FROM services WHERE name = ? AND id <> ?');
        $dup->execute([$s['name'], $id]);
        if ($dup->fetch()) {
            $error = __('svc_dup_name_err');
        } else {
            $vals = [$s['name'], $s['unit'], $s['price'], $s['min_qty'], $s['is_active']];
            if ($id) {
                $pdo->prepare('UPDATE services SET name = ?, unit = ?, price = ?, min_qty = ?, is_active = ? WHERE id = ?')->execute([...$vals, $id]);
            } else {
                $pdo->prepare('INSERT INTO services (name, unit, price, min_qty, is_active) VALUES (?, ?, ?, ?, ?)')->execute($vals);
            }
            flash(__('service_saved_ok'));
            redirect('services.php');
        }
    }
}
page_header($id ? __('edit_service_title') : __('add_service_title2'));
?>

<div class="page-header">
    <div>
        <div class="page-title"><?= $id ? _e('edit_service_title') : _e('add_service_title2') ?></div>
        <div class="page-subtitle"><?= $id ? _e('edit_service_sub') : _e('add_service_sub') ?></div>
    </div>
    <a class="btn" href="services.php">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:14px;height:14px"><polyline points="15 18 9 12 15 6"/></svg>
        <?= _e('back_to_services_lnk') ?>
    </a>
</div>

<?php if ($error): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?>

<form method="post" class="form panel narrow">
    <?= csrf_field() ?>
    <label><?= _e('svc_name_label') ?> <span style="color:var(--danger)">*</span>
        <input type="text" name="name" maxlength="80" required value="<?= e($s['name']) ?>" placeholder="<?= _e('svc_name_ph') ?>">
    </label>
    <div class="row">
        <label><?= _e('unit_label') ?> <span style="color:var(--danger)">*</span>
            <select name="unit">
                <option value="kg"    <?= $s['unit'] === 'kg'    ? 'selected' : '' ?>><?= _e('per_kilo_opt') ?></option>
                <option value="piece" <?= $s['unit'] === 'piece' ? 'selected' : '' ?>><?= _e('per_piece_opt') ?></option>
                <option value="load"  <?= $s['unit'] === 'load'  ? 'selected' : '' ?>><?= _e('per_load_opt') ?></option>
            </select>
        </label>
        <label><?= _e('price_label') ?> (<?= e(trim(CURRENCY)) ?>) <span style="color:var(--danger)">*</span>
            <input type="number" step="0.01" min="0.01" name="price" required value="<?= e($s['price']) ?>" placeholder="0.00">
        </label>
        <label><?= _e('min_qty_label') ?> <span style="color:var(--danger)">*</span>
            <input type="number" step="0.1" min="0.1" name="min_qty" required value="<?= e($s['min_qty']) ?>" placeholder="1">
        </label>
    </div>
    <label class="check" style="margin-bottom:20px">
        <input type="checkbox" name="is_active" value="1" <?= $s['is_active'] ? 'checked' : '' ?>>
        <div>
            <div><?= _e('show_svc_check') ?></div>
            <div class="small muted"><?= _e('show_svc_hint') ?></div>
        </div>
    </label>
    <div style="display:flex;gap:8px">
        <button class="btn primary" type="submit">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:15px;height:15px"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/></svg>
            <?= _e('save_service_btn') ?>
        </button>
        <a class="btn" href="services.php"><?= _e('cancel_btn2') ?></a>
    </div>
</form>

<?php page_footer(); ?>
