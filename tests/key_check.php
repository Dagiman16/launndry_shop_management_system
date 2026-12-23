<?php
// Compare en/am key parity and verify every __('key') used in pages exists.
$root = dirname(__DIR__);
$en = require $root . '/languages/en.php';
$am = require $root . '/languages/am.php';
$ke = array_keys($en); $ka = array_keys($am);
echo 'en keys: ' . count($ke) . ' | am keys: ' . count($ka) . PHP_EOL;
$d1 = array_values(array_diff($ke, $ka));
$d2 = array_values(array_diff($ka, $ke));
echo 'MISSING IN AM: ' . ($d1 ? implode(', ', $d1) : '(none)') . PHP_EOL;
echo 'MISSING IN EN: ' . ($d2 ? implode(', ', $d2) : '(none)') . PHP_EOL;

// Scan pages for used keys
$pages = glob($root . '/*.php');
$used = [];
foreach ($pages as $p) {
    $src = file_get_contents($p);
    preg_match_all("/(?:__|_e)\(\s*'([a-z0-9_]+)'/", $src, $m);
    foreach ($m[1] as $k) { $used[$k][] = basename($p); }
}
$missing = [];
foreach ($used as $k => $files) {
    if (!isset($en[$k]) || !isset($am[$k])) {
        $missing[$k] = implode(',', array_unique($files)) . ' [en:' . (isset($en[$k]) ? 'y' : 'N') . ' am:' . (isset($am[$k]) ? 'y' : 'N') . ']';
    }
}
echo PHP_EOL . 'USED-BUT-UNDEFINED KEYS:' . PHP_EOL;
echo $missing ? implode(PHP_EOL, array_map(fn($k) => "$k => {$missing[$k]}", array_keys($missing))) . PHP_EOL : "(none)" . PHP_EOL;
