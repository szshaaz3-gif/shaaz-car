<?php
require_once __DIR__ . '/../config/database.php';
$pdo = getDBConnection();
$cols = $pdo->query("SHOW COLUMNS FROM cars LIKE 'stock_quantity'")->fetch();
echo "Column Definition:\n";
print_r($cols);

$cars = $pdo->query("SELECT id, name, brand, stock_quantity, status FROM cars")->fetchAll();
echo "\nCurrent Cars Fleet Stock:\n";
foreach ($cars as $c) {
    echo "Car #{$c['id']}: {$c['brand']} {$c['name']} | Stock Quantity: {$c['stock_quantity']} | Status: {$c['status']}\n";
}
