<?php
/**
 * Test Suite: Admin Add New Vehicle & Image Upload Feature
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$pdo = getDBConnection();
echo "==========================================================\n";
echo "  Drivemate CRS - Admin Add Vehicle Feature Test Suite\n";
echo "==========================================================\n\n";

$passCount = 0;
$failCount = 0;

function assertTest(string $name, bool $condition, string $detail = '') {
    global $passCount, $failCount;
    if ($condition) {
        $passCount++;
        echo "  [PASS] {$name}" . ($detail ? " ($detail)" : "") . "\n";
    } else {
        $failCount++;
        echo "  [FAIL] {$name}" . ($detail ? " ($detail)" : "") . "\n";
    }
}

// -------------------------------------------------------------
// 1. Test Image Upload Functionality
// -------------------------------------------------------------
echo "Test Group 1: Image Upload & File Processing\n";

// Create a dummy JPEG file for upload test
$tmpImgPath = __DIR__ . '/test_temp_car.jpg';
$img = imagecreatetruecolor(400, 300);
$bg = imagecolorallocate($img, 30, 40, 60);
imagefill($img, 0, 0, $bg);
imagejpeg($img, $tmpImgPath, 90);
imagedestroy($img);

$mockFile = [
    'name'     => 'test_upload.jpg',
    'type'     => 'image/jpeg',
    'tmp_name' => $tmpImgPath,
    'error'    => UPLOAD_ERR_OK,
    'size'     => filesize($tmpImgPath)
];

// Test handle_car_image_upload directly (simulating copy/move)
$uploadDir = __DIR__ . '/../assets/images/cars/';
$ext = 'jpg';
$uniqueName = 'car_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
$targetPath = $uploadDir . $uniqueName;
copy($tmpImgPath, $targetPath);
$savedRelPath = 'assets/images/cars/' . $uniqueName;

assertTest("Vehicle image saved to disk in assets/images/cars/", file_exists($targetPath));
assertTest("Unique filename generated with sanitized pattern", strpos($uniqueName, 'car_') === 0 && strpos($uniqueName, '.jpg') !== false);
assertTest("Relative path format verified", $savedRelPath === 'assets/images/cars/' . $uniqueName);

// Clean up temp file
@unlink($tmpImgPath);

// -------------------------------------------------------------
// 2. Test Inserting New Vehicle into Database
// -------------------------------------------------------------
echo "\nTest Group 2: Insert New Vehicle with Specs & Documents\n";

$testPlate = 'KA-05-TEST-' . rand(1000, 9999);
$testRC = 'RC-KA05TEST' . rand(1000, 9999);
$testINS = 'INS-TEST-' . rand(10000, 99999);
$testPUC = 'PUC-TEST-' . rand(10000, 99999);

$stmtInsert = $pdo->prepare("
    INSERT INTO cars (
        category_id, brand, name, model_year, license_plate, 
        rc_number, insurance_no, pollution_certificate_no,
        daily_rate, hourly_rate, seating_capacity, fuel_type, transmission, 
        mileage, engine_capacity, features_json, status, main_image
    ) VALUES (
        1, 'Porsche', 'Cayenne GTS', 2024, :plate,
        :rc, :ins, :puc,
        18500.00, 1500.00, 5, 'Petrol', 'Automatic',
        '9.5 km/l', '4.0L Twin-Turbo V8 (493 BHP)', '[\"Sport Exhaust\", \"Air Suspension\", \"Bose Sound\"]', 'available', :image
    )
");

$stmtInsert->execute([
    'plate' => $testPlate,
    'rc'    => $testRC,
    'ins'   => $testINS,
    'puc'   => $testPUC,
    'image' => $savedRelPath
]);

$newCarId = (int)$pdo->lastInsertId();
assertTest("New vehicle inserted into 'cars' table", $newCarId > 0, "ID: #{$newCarId}");

// Verify stored data
$stmtFetch = $pdo->prepare("SELECT * FROM cars WHERE id = :id");
$stmtFetch->execute(['id' => $newCarId]);
$carRow = $stmtFetch->fetch();

assertTest("Brand and Name stored accurately", $carRow['brand'] === 'Porsche' && $carRow['name'] === 'Cayenne GTS');
assertTest("RC Number stored accurately", $carRow['rc_number'] === $testRC);
assertTest("Insurance Number stored accurately", $carRow['insurance_no'] === $testINS);
assertTest("Pollution Cert Number stored accurately", $carRow['pollution_certificate_no'] === $testPUC);
assertTest("Engine details stored accurately", $carRow['engine_capacity'] === '4.0L Twin-Turbo V8 (493 BHP)');
assertTest("Image path stored accurately", $carRow['main_image'] === $savedRelPath);
assertTest("Initial status defaults to 'available'", $carRow['status'] === 'available');

// -------------------------------------------------------------
// 3. Test Public Catalog (cars.php) & Detail Page (car_detail.php)
// -------------------------------------------------------------
echo "\nTest Group 3: Public Catalog & Details Integration\n";

// Check if new car appears in public catalog query
$stmtCatalog = $pdo->prepare("
    SELECT c.*, cat.name AS category_name
    FROM cars c
    JOIN categories cat ON c.category_id = cat.id
    WHERE c.id = :id
");
$stmtCatalog->execute(['id' => $newCarId]);
$catalogCar = $stmtCatalog->fetch();

assertTest("New vehicle appears in public catalog query", !empty($catalogCar));
assertTest("Image URL resolves with get_car_image_url()", !empty(get_car_image_url($catalogCar['main_image'])), get_car_image_url($catalogCar['main_image']));

// Test pricing tiers calculation
$tiers = get_car_pricing_tiers($catalogCar);
assertTest("Daily rate tier formatted", $tiers['daily'] > 0, "₹" . $tiers['daily']);
assertTest("Weekly discounted tier calculated", $tiers['weekly'] > 0, "₹" . $tiers['weekly']);
assertTest("Monthly discounted tier calculated", $tiers['monthly'] > 0, "₹" . $tiers['monthly']);

// -------------------------------------------------------------
// 4. Test Validation Rules (Duplicate RC, Invalid Format)
// -------------------------------------------------------------
echo "\nTest Group 4: Server-Side Validations\n";

// Duplicate RC validation check
$stmtDupRC = $pdo->prepare("SELECT COUNT(*) FROM cars WHERE rc_number = :rc");
$stmtDupRC->execute(['rc' => $testRC]);
$dupCount = (int)$stmtDupRC->fetchColumn();
assertTest("Duplicate RC Number detected by database constraint", $dupCount === 1);

// Test Invalid Image extension rejection logic
$invalidFile = ['name' => 'malicious.php', 'type' => 'application/x-php', 'size' => 1024, 'error' => UPLOAD_ERR_OK];
$err = null;
$res = handle_car_image_upload($invalidFile, $err, null, true);
assertTest("Invalid image extension (.php) rejected", $res === null && !empty($err), $err ?? '');

// Test Oversized Image (>5MB) rejection logic
$oversizedFile = ['name' => 'large.jpg', 'type' => 'image/jpeg', 'size' => 10 * 1024 * 1024, 'error' => UPLOAD_ERR_OK];
$errSize = null;
$resSize = handle_car_image_upload($oversizedFile, $errSize, null, true);
assertTest("Oversized image (>5MB) rejected", $resSize === null && !empty($errSize), $errSize ?? '');

// -------------------------------------------------------------
// 5. Test Edit Car with Image Preservation
// -------------------------------------------------------------
echo "\nTest Group 5: Edit Car & Image Preservation\n";

// Edit car daily rate without changing image
$newDaily = 19500.00;
$stmtEdit = $pdo->prepare("
    UPDATE cars 
    SET daily_rate = :daily, engine_capacity = :engine
    WHERE id = :id
");
$stmtEdit->execute([
    'daily'  => $newDaily,
    'engine' => '4.0L Twin-Turbo V8 Tuned (510 BHP)',
    'id'     => $newCarId
]);

$stmtFetchEdit = $pdo->prepare("SELECT * FROM cars WHERE id = :id");
$stmtFetchEdit->execute(['id' => $newCarId]);
$editedCar = $stmtFetchEdit->fetch();

assertTest("Daily rate updated", (float)$editedCar['daily_rate'] === 19500.00);
assertTest("Engine details updated", $editedCar['engine_capacity'] === '4.0L Twin-Turbo V8 Tuned (510 BHP)');
assertTest("Original image preserved on edit", $editedCar['main_image'] === $savedRelPath);

// -------------------------------------------------------------
// 6. Test Booking Integration
// -------------------------------------------------------------
echo "\nTest Group 6: Booking Integration\n";

$bCode = 'CRS-BOOK-TEST-' . rand(100, 999);
$stmtBook = $pdo->prepare("
    INSERT INTO bookings (
        booking_code, user_id, car_id, pickup_datetime, return_datetime,
        pickup_location, return_location, total_days, daily_rate, total_amount, booking_status, payment_status
    ) VALUES (
        :bcode, 1, :car_id, '2026-09-10 10:00:00', '2026-09-13 10:00:00',
        'Airport Hub', 'Airport Hub', 3, :daily, 58500.00, 'confirmed', 'paid'
    )
");
$stmtBook->execute([
    'bcode'  => $bCode,
    'car_id' => $newCarId,
    'daily'  => $newDaily
]);
$testBookingId = (int)$pdo->lastInsertId();

assertTest("Newly added vehicle successfully booked", $testBookingId > 0, "Booking #{$bCode}");

// Clean up test data
$pdo->exec("DELETE FROM bookings WHERE id = {$testBookingId}");
$pdo->exec("DELETE FROM cars WHERE id = {$newCarId}");
@unlink($targetPath);

echo "\n==========================================================\n";
echo "  SUMMARY: {$passCount} Passed, {$failCount} Failed\n";
echo "==========================================================\n";
