<?php
// Business rule tests. Run on a FRESH import of database.sql:  php tests/logic_test.php
require __DIR__ . '/../config.php';
$pdo = db();
$pass = $fail = 0;
function check(string $name, bool $ok): void { global $pass, $fail; $ok ? $pass++ : $fail++; echo ($ok ? 'PASS ' : 'FAIL ') . $name . "\n"; }
function throws(callable $fn): bool { try { $fn(); return false; } catch (Throwable $e) { return true; } }

$svc = fn(int $id) => $pdo->query("SELECT * FROM services WHERE id = $id")->fetch();
$wdf = $svc(1);  // Wash, Dry and Fold 35/kg, minimum 3 kg
$iron = $svc(3); // Ironing 15/piece

check('charged_qty uses the minimum', charged_qty(2.4, 3) == 3.0);
check('charged_qty keeps bigger weights', charged_qty(6.5, 3) == 6.5);
$p = price_order([['service' => $wdf, 'qty' => 2], ['service' => $iron, 'qty' => 4]], false, 0);
check('2 kg is charged as 3 kg (105) + 4 pcs ironing (60) = 165', $p['subtotal'] == 165.0 && $p['total'] == 165.0);
$p = price_order([['service' => $wdf, 'qty' => 5]], true, 10);
check('express adds 50%: 175 + 87.50 - 10 = 252.50', $p['expressFee'] == 87.5 && $p['total'] == 252.5);
check('empty order rejected', throws(fn() => price_order([], false, 0)));
check('zero quantity rejected', throws(fn() => price_order([['service' => $wdf, 'qty' => 0]], false, 0)));
check('fractional pieces rejected', throws(fn() => price_order([['service' => $iron, 'qty' => 2.5]], false, 0)));
check('discount above total rejected', throws(fn() => price_order([['service' => $iron, 'qty' => 1]], false, 50)));
check('negative discount rejected', throws(fn() => price_order([['service' => $iron, 'qty' => 1]], false, -1)));
check('regular due time is +48h', due_time('2026-11-21 09:00:00', false) === '2026-11-23 09:00:00');
check('express due time is +8h', due_time('2026-11-21 09:00:00', true) === '2026-11-21 17:00:00');

$uid = 2;
$id = create_order($pdo, 4, [['service_id' => 1, 'qty' => '4.5'], ['service_id' => '', 'qty' => ''], ['service_id' => 3, 'qty' => '3']],
                   false, 0, 50, 'cash', 'test order', $uid);
$o = find_order($pdo, $id);
check('order saved with total 202.50 (157.50 + 45)', $o['total'] == 202.5 && $o['status'] === 'received');
check('blank rows are ignored (2 items saved)', (int) $pdo->query("SELECT COUNT(*) FROM order_items WHERE order_id = $id")->fetchColumn() === 2);
check('down payment recorded, balance 152.50', $o['paid'] == 50 && $o['balance'] == 152.5);
check('first status log written', (int) $pdo->query("SELECT COUNT(*) FROM status_logs WHERE order_id = $id")->fetchColumn() === 1);
check('down payment above total rejected', throws(fn() => create_order($pdo, 4, [['service_id' => 3, 'qty' => 1]], false, 0, 999, 'cash', null, $uid)));
check('hidden service (Shoe Cleaning) rejected', throws(fn() => create_order($pdo, 4, [['service_id' => 7, 'qty' => 1]], false, 0, 0, 'cash', null, $uid)));
check('unknown customer rejected', throws(fn() => create_order($pdo, 999, [['service_id' => 3, 'qty' => 1]], false, 0, 0, 'cash', null, $uid)));
$before = (int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn();
throws(fn() => create_order($pdo, 4, [['service_id' => 3, 'qty' => 1]], false, 0, 0, 'bitcoin', null, $uid));
check('invalid input leaves no partial order', (int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn() === $before);

check('cannot claim before ready', throws(fn() => claim_order($pdo, $id, $uid)));
foreach (['washing', 'drying', 'folding', 'ready'] as $expect) {
    check("advance to $expect", advance_status($pdo, $id, $uid) === $expect);
}
check('cannot advance past ready', throws(fn() => advance_status($pdo, $id, $uid)));
check('cannot claim with balance', throws(fn() => claim_order($pdo, $id, $uid)));
check('overpayment rejected', throws(fn() => add_payment($pdo, $id, 500, 'cash', $uid)));
check('zero payment rejected', throws(fn() => add_payment($pdo, $id, 0, 'cash', $uid)));
check('partial payment leaves 52.50', add_payment($pdo, $id, 100, 'gcash', $uid) == 52.5);
check('final payment leaves 0', add_payment($pdo, $id, 52.5, 'cash', $uid) == 0.0);
check('payment on fully paid order rejected', throws(fn() => add_payment($pdo, $id, 1, 'cash', $uid)));
claim_order($pdo, $id, $uid);
$o = find_order($pdo, $id);
check('claimed with timestamp', $o['status'] === 'claimed' && $o['claimed_at'] !== null);
check('history has 6 entries', (int) $pdo->query("SELECT COUNT(*) FROM status_logs WHERE order_id = $id")->fetchColumn() === 6);

$c = create_order($pdo, 5, [['service_id' => 4, 'qty' => 1]], true, 0, 0, 'cash', null, $uid);
cancel_order($pdo, $c, $uid);
$o = find_order($pdo, $c);
check('cancel unpaid received order sets total 0', $o['status'] === 'cancelled' && $o['total'] == 0);
check('cannot cancel order with payment (sample order 6)', throws(fn() => cancel_order($pdo, 6, $uid)));
check('cannot cancel order already washing (sample order 5)', throws(fn() => cancel_order($pdo, 5, $uid)));
check('sample order 4 is late', is_late(find_order($pdo, 4)));
check('sample order 5 is not late', !is_late(find_order($pdo, 5)));
check('csv_safe neutralizes formulas', csv_safe('=SUM(A1)') === "'=SUM(A1)" && csv_safe('Ana') === 'Ana');
echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
