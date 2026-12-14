<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$pdo = getDBConnection();
$cars = $pdo->query("SELECT id, brand, name, main_image, gallery_json FROM cars ORDER BY id ASC")->fetchAll();

echo "==========================================================\n";
echo "  Verifying Vehicle Imagery for All Fleet Cars\n";
echo "==========================================================\n\n";

$allPassed = true;
foreach ($cars as $car) {
    $imgUrl = get_car_image_url($car['main_image']);
    $realPath = __DIR__ . '/../' . ltrim($car['main_image'], '/');
    $exists = file_exists($realPath) && is_file($realPath);
    
    if ($exists) {
        echo "  [OK] #{$car['id']} {$car['brand']} {$car['name']} -> {$car['main_image']} (Resolved: {$imgUrl})\n";
    } else {
        echo "  [FAIL] #{$car['id']} {$car['brand']} {$car['name']} -> {$car['main_image']} NOT FOUND ON DISK\n";
        $allPassed = false;
    }
}

echo "\nResult: " . ($allPassed ? "All vehicles have valid, active imagery!" : "Some images missing!") . "\n";
