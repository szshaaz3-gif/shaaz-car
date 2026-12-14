<?php
/**
 * Automated Verification Suite for Multi-Unit Stock & Dynamic Availability Engine
 * DRIVEMATE Car Rental System
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$pdo = getDBConnection();

$testsPassed = 0;
$testsFailed = 0;

function assertCondition(string $name, bool $condition, string $details = ''): void {
    global $testsPassed, $testsFailed;
    if ($condition) {
        $testsPassed++;
        echo "  [PASS] {$name}\n";
    } else {
        $testsFailed++;
        echo "  [FAIL] {$name}" . ($details ? " - {$details}" : "") . "\n";
    }
}

echo "===============================================================\n";
echo "DRIVEMATE MULTI-UNIT STOCK & AVAILABILITY ENGINE TEST SUITE\n";
echo "===============================================================\n\n";

// 1. Verify Database Schema
echo "--- TEST GROUP 1: Database Schema & Column Compatibility ---\n";
$col = $pdo->query("SHOW COLUMNS FROM cars LIKE 'stock_quantity'")->fetch();
assertCondition("cars table contains 'stock_quantity' column", !empty($col));
assertCondition("stock_quantity column is integer type", str_contains(strtolower($col['Type'] ?? ''), 'int'));

// 2. Add / Update Stock Quantity for a Test Car Model
echo "\n--- TEST GROUP 2: Vehicle Stock Creation & Updates ---\n";
// Clean up any stale test rows
$pdo->exec("DELETE FROM bookings WHERE booking_code LIKE 'BK-STK-%'");
$pdo->exec("DELETE FROM cars WHERE license_plate LIKE 'TEST-STK-%'");

$randSuffix = rand(1000, 9999);
$testPlate = "TEST-STK-" . $randSuffix;
$testRc = "RC-TEST-" . $randSuffix;
$testIns = "INS-TEST-" . $randSuffix;
$testPuc = "PUC-TEST-" . $randSuffix;

$stmtAdd = $pdo->prepare("
    INSERT INTO cars (
        category_id, name, brand, model_year, license_plate, rc_number,
        insurance_no, insurance_company, insurance_expiry_date,
        pollution_certificate_no, puc_expiry_date, daily_rate, hourly_rate,
        seating_capacity, fuel_type, transmission, mileage, engine_capacity,
        features_json, stock_quantity, status, main_image
    ) VALUES (
        1, 'Stock Test Model', 'TestBrand', 2025, :plate, :rc,
        :ins, 'National Ins', '2027-12-31',
        :puc, '2027-12-31', 3500.00, 250.00,
        5, 'Petrol', 'Automatic', '15 km/l', '1998cc',
        '[\"GPS Navigation\",\"Airbags\"]', 3, 'available', 'assets/images/cars/default-car.jpg'
    )
");
$stmtAdd->execute(['plate' => $testPlate, 'rc' => $testRc, 'ins' => $testIns, 'puc' => $testPuc]);
$testCarId = (int)$pdo->lastInsertId();

assertCondition("New vehicle created with ID #{$testCarId}", $testCarId > 0);

$stmtCheck = $pdo->prepare("SELECT stock_quantity FROM cars WHERE id = :id");
$stmtCheck->execute(['id' => $testCarId]);
$stockFetched = (int)$stmtCheck->fetchColumn();
assertCondition("Initial stock quantity is stored as 3", $stockFetched === 3);

// Update stock quantity to 4
$stmtUpdate = $pdo->prepare("UPDATE cars SET stock_quantity = 4 WHERE id = :id");
$stmtUpdate->execute(['id' => $testCarId]);

$stmtCheck->execute(['id' => $testCarId]);
$stockUpdated = (int)$stmtCheck->fetchColumn();
assertCondition("Stock quantity updated to 4 in database", $stockUpdated === 4);

// 3. Multi-Unit Availability Calculations
echo "\n--- TEST GROUP 3: Dynamic Date-Range Availability Engine ---\n";
$targetPickup = "2026-11-10 10:00:00";
$targetReturn = "2026-11-15 18:00:00";

// Step 3.1: 0 bookings -> 4 available
$avail0 = get_car_stock_and_availability($testCarId, $targetPickup, $targetReturn);
assertCondition("0 active bookings: total_stock = 4", $avail0['total_stock'] === 4);
assertCondition("0 active bookings: booked_count = 0", $avail0['booked_count'] === 0);
assertCondition("0 active bookings: available_count = 4", $avail0['available_count'] === 4);
assertCondition("0 active bookings: status_key = 'available'", $avail0['status_key'] === 'available');
assertCondition("0 active bookings: is_bookable = true", $avail0['is_bookable'] === true);

// Create 1st active booking in that window
$stmtB1 = $pdo->prepare("
    INSERT INTO bookings (
        booking_code, user_id, car_id, pickup_datetime, return_datetime,
        pickup_location, return_location, total_days, daily_rate, total_amount,
        booking_status, payment_status
    ) VALUES (
        'BK-STK-01', 1, :car_id, '2026-11-10 10:00:00', '2026-11-15 18:00:00',
        'Bangalore Airport Hub', 'Bangalore Airport Hub', 5, 3500.00, 17500.00,
        'confirmed', 'paid'
    )
");
$stmtB1->execute(['car_id' => $testCarId]);
$b1Id = (int)$pdo->lastInsertId();

$avail1 = get_car_stock_and_availability($testCarId, $targetPickup, $targetReturn);
assertCondition("1 active booking: booked_count = 1", $avail1['booked_count'] === 1);
assertCondition("1 active booking: available_count = 3", $avail1['available_count'] === 3);
assertCondition("1 active booking: is_bookable = true", $avail1['is_bookable'] === true);

// Create 2nd, 3rd, 4th bookings in the overlapping window
$stmtInsertMulti = $pdo->prepare("
    INSERT INTO bookings (
        booking_code, user_id, car_id, pickup_datetime, return_datetime,
        pickup_location, return_location, total_days, daily_rate, total_amount,
        booking_status, payment_status
    ) VALUES (
        :code, 1, :car_id, :pickup, :ret, 'Hub', 'Hub', 3, 3500, 10500, :status, 'paid'
    )
");

$stmtInsertMulti->execute(['code' => 'BK-STK-02', 'car_id' => $testCarId, 'pickup' => '2026-11-11 08:00:00', 'ret' => '2026-11-14 20:00:00', 'status' => 'confirmed']);
$stmtInsertMulti->execute(['code' => 'BK-STK-03', 'car_id' => $testCarId, 'pickup' => '2026-11-09 12:00:00', 'ret' => '2026-11-12 12:00:00', 'status' => 'ongoing']);
$stmtInsertMulti->execute(['code' => 'BK-STK-04', 'car_id' => $testCarId, 'pickup' => '2026-11-13 09:00:00', 'ret' => '2026-11-16 18:00:00', 'status' => 'pending']);

$availFull = get_car_stock_and_availability($testCarId, $targetPickup, $targetReturn);
assertCondition("4 active bookings on 4 stock units: booked_count = 4", $availFull['booked_count'] === 4);
assertCondition("4 active bookings on 4 stock units: available_count = 0", $availFull['available_count'] === 0);
assertCondition("4 active bookings on 4 stock units: status_key = 'fully_booked'", $availFull['status_key'] === 'fully_booked');
assertCondition("4 active bookings on 4 stock units: is_bookable = false", $availFull['is_bookable'] === false);

// 4. Booking Concurrency Overlap Check
echo "\n--- TEST GROUP 4: Booking Overlap & Concurrency Engine ---\n";
$overlapConflict = check_vehicle_booking_overlap($testCarId, $targetPickup, $targetReturn);
assertCondition("check_vehicle_booking_overlap returns conflict array when fully booked", !empty($overlapConflict) && is_array($overlapConflict));

// Check non-overlapping different date window (e.g. December 2026)
$nonOverlapCheck = check_vehicle_booking_overlap($testCarId, "2026-12-01 10:00:00", "2026-12-05 18:00:00");
assertCondition("check_vehicle_booking_overlap returns null for unoccupied December window", $nonOverlapCheck === null);

// 5. Unit Release on Cancellation and Completion
echo "\n--- TEST GROUP 5: Unit Release on Cancellation / Completion / Return ---\n";
// Cancel BK-STK-01
$pdo->prepare("UPDATE bookings SET booking_status = 'cancelled' WHERE booking_code = 'BK-STK-01'")->execute();

$availAfterCancel = get_car_stock_and_availability($testCarId, $targetPickup, $targetReturn);
assertCondition("After 1 booking cancelled: booked_count drops to 3", $availAfterCancel['booked_count'] === 3);
assertCondition("After 1 booking cancelled: available_count becomes 1", $availAfterCancel['available_count'] === 1);
assertCondition("After 1 booking cancelled: is_bookable = true", $availAfterCancel['is_bookable'] === true);
assertCondition("After 1 booking cancelled: status_key = 'limited'", $availAfterCancel['status_key'] === 'limited');

// Complete BK-STK-02
$pdo->prepare("UPDATE bookings SET booking_status = 'completed' WHERE booking_code = 'BK-STK-02'")->execute();

$availAfterComplete = get_car_stock_and_availability($testCarId, $targetPickup, $targetReturn);
assertCondition("After 1 booking completed: booked_count drops to 2", $availAfterComplete['booked_count'] === 2);
assertCondition("After 1 booking completed: available_count becomes 2", $availAfterComplete['available_count'] === 2);

// Return BK-STK-03
$pdo->prepare("UPDATE bookings SET booking_status = 'returned' WHERE booking_code = 'BK-STK-03'")->execute();

$availAfterReturn = get_car_stock_and_availability($testCarId, $targetPickup, $targetReturn);
assertCondition("After 1 booking returned: booked_count drops to 1", $availAfterReturn['booked_count'] === 1);
assertCondition("After 1 booking returned: available_count becomes 3", $availAfterReturn['available_count'] === 3);

// 6. UI Badge Rendering Verification
echo "\n--- TEST GROUP 6: UI Component Helper Functions ---\n";
$badgeHtml = render_stock_badge(5, 3, 2, 'limited');
assertCondition("render_stock_badge contains 'Stock:'", str_contains($badgeHtml, 'Stock:'));
assertCondition("render_stock_badge contains 'Avail:'", str_contains($badgeHtml, 'Avail:'));
assertCondition("render_stock_badge contains 'Booked:'", str_contains($badgeHtml, 'Booked:'));
assertCondition("render_stock_badge displays total 5", str_contains($badgeHtml, '5'));

$statusBadgeHtml = render_status_badge('limited');
assertCondition("render_status_badge renders 'Limited Availability'", str_contains($statusBadgeHtml, 'Limited Availability'));

$statusFullyBookedHtml = render_status_badge('fully_booked');
assertCondition("render_status_badge renders 'Fully Booked'", str_contains($statusFullyBookedHtml, 'Fully Booked'));

// Cleanup test records
$pdo->prepare("DELETE FROM bookings WHERE car_id = :car_id")->execute(['car_id' => $testCarId]);
$pdo->prepare("DELETE FROM cars WHERE id = :id")->execute(['id' => $testCarId]);

echo "\n===============================================================\n";
echo "TEST RESULTS: {$testsPassed} PASSED, {$testsFailed} FAILED\n";
echo "===============================================================\n";

if ($testsFailed > 0) {
    exit(1);
} else {
    exit(0);
}
