<?php
$am = require __DIR__ . '/../languages/am.php';
$en = require __DIR__ . '/../languages/en.php';
echo "EN dashboard: " . $en['dashboard'] . "\n";
echo "AM dashboard: " . $am['dashboard'] . "\n";
echo "AM sign_in: "   . $am['sign_in']   . "\n";
echo "AM washing: "   . $am['status_washing'] . "\n";
echo "AM customers: " . $am['nav_customers']  . "\n";
echo "EN keys: " . count($en) . "\n";
echo "AM keys: " . count($am) . "\n";
$missing = array_diff_key($en, $am);
echo "Missing in AM: " . count($missing) . "\n";
if ($missing) { echo implode(', ', array_keys($missing)) . "\n"; }
