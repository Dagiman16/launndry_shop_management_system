<?php
require 'config.php';
require_login();
$pdo = db();
$id  = (int) ($_GET['id'] ?? 0);
$c   = ['full_name' => '', 'phone' => '', 'address' => ''];
if ($id) {
    $stmt = $pdo->prepare('SELECT * FROM customers WHERE id = ?');
    $stmt->execute([$id]);
    $c = $stmt->fetch() ?: exit(__('cust_not_found'));
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $c = [
        'full_name' => trim($_POST['full_name'] ?? ''),
        'phone'     => preg_replace('/[^0-9+]/', '', $_POST['phone'] ?? ''),
        'address'   => trim($_POST['address'] ?? ''),
    ];
    if (mb_strlen($c['full_name']) < 2) {
        $error = __('enter_name_err');
    } elseif (!preg_match('/^(\+?251[79]\d{8}|0[79]\d{8})$/', preg_replace('/[\s\-()]/', '', $c['phone']))) {
        $error = __('valid_et_phone_err');
    } else {
        $dup = $pdo->prepare('SELECT id FROM customers WHERE phone = ? AND id <> ?');
        $dup->execute([$c['phone'], $id]);
        if ($dup->fetch()) {
            $error = __('phone_dup_err');
        } elseif ($id) {
            $pdo->prepare('UPDATE customers SET full_name = ?, phone = ?, address = ? WHERE id = ?')->execute([$c['full_name'], $c['phone'], $c['address'], $id]);
            flash(__('customer_updated_ok'));
            redirect('customers.php');
        } else {
            $pdo->prepare('INSERT INTO customers (full_name, phone, address) VALUES (?, ?, ?)')->execute([$c['full_name'], $c['phone'], $c['address']]);
            $newId = (int) $pdo->lastInsertId();
            flash(__('customer_added_ok'));
            redirect(($_GET['back'] ?? '') === 'order' ? 'order_form.php?customer_id=' . $newId : 'customers.php');
        }
    }
}
page_header($id ? __('edit_customer_title') : __('add_customer_btn'));
?>

<div class="page-header">
    <div>
        <div class="page-title"><?= $id ? _e('edit_customer_title') : _e('add_customer_title') ?></div>
        <div class="page-subtitle"><?= $id ? _e('edit_customer_sub') : _e('add_customer_sub') ?></div>
    </div>
    <a class="btn" href="customers.php">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:14px;height:14px"><polyline points="15 18 9 12 15 6"/></svg>
        <?= _e('back_to_customers') ?>
    </a>
</div>

<?php if ($error): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?>

<form method="post" class="form panel narrow">
    <?= csrf_field() ?>
    <label><?= _e('full_name_label') ?> <span style="color:var(--danger)">*</span>
        <input type="text" name="full_name" maxlength="100" required value="<?= e($c['full_name']) ?>" placeholder="<?= _e('full_name_ph') ?>">
    </label>
    <label><?= _e('mobile_label') ?> <span style="color:var(--danger)">*</span>
        <input type="text" name="phone" maxlength="20" required value="<?= e($c['phone']) ?>" placeholder="<?= _e('mobile_ph') ?>">
    </label>
    <label><?= _e('address_field_label') ?>
        <input type="text" name="address" maxlength="200" value="<?= e($c['address']) ?>" placeholder="<?= _e('address_ph') ?>">
    </label>
    <div style="display:flex;gap:8px;margin-top:4px">
        <button class="btn primary" type="submit">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:15px;height:15px"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/></svg>
            <?= $id ? _e('save_changes_btn') : _e('add_customer_submit') ?>
        </button>
        <a class="btn" href="customers.php"><?= _e('cancel_link') ?></a>
    </div>
</form>

<?php page_footer(); ?>
