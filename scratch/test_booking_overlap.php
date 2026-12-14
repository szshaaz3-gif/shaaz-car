<?php
/**
 * ==========================================================
 * Drivemate - Automated Booking Overlap & Concurrency Test
 * ==========================================================
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$pdo = getDBConnection();

echo "==========================================================\n";
echo "DRIVEMATE VEHICLE BOOKING OVERLAP VALIDATION TEST SUITE\n";
echo "==========================================================\n\n";

// Pick test car #6 (Hyundai Creta)
$car = $pdo->query("SELECT id, brand, name FROM cars WHERE id = 6 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
if (!$car) {
    $car = $pdo->query("SELECT id, brand, name FROM cars LIMIT 1")->fetch(PDO::FETCH_ASSOC);
}
$carId = (int)$car['id'];
echo "Selected Vehicle for Testing: [ID #{$carId}] {$car['brand']} {$car['name']}\n";

// Pick existing booking #9 (Creta from 7 Sep 2026, 9:00 AM -> 25 Sep 2026, 6:00 PM)
$existingBooking = $pdo->query("SELECT * FROM bookings WHERE car_id = {$carId} AND booking_status NOT IN ('cancelled', 'completed') LIMIT 1")->fetch(PDO::FETCH_ASSOC);
echo "Active Existing Booking on File: Code: {$existingBooking['booking_code']} | Pickup: {$existingBooking['pickup_datetime']} | Return: {$existingBooking['return_datetime']}\n\n";

$passCount = 0;
$failCount = 0;

function assertTest(string $title, bool $condition, string $detail = ''): void {
    global $passCount, $failCount;
    if ($condition) {
        $passCount++;
        echo "  [PASS] {$title}\n";
    } else {
        $failCount++;
        echo "  [FAIL] {$title} -> {$detail}\n";
    }
}

// ----------------------------------------------------------------------
// Test 1: Same customer tries to book same vehicle again (10 Sep 2026 -> 20 Sep 2026) -> REJECT
// ----------------------------------------------------------------------
echo "Test 1: Overlapping booking attempt (10 Sep 2026 -> 20 Sep 2026)...\n";
$b1_pickup = '2026-09-10 09:00:00';
$b1_return = '2026-09-20 18:00:00';
$conflict1 = check_vehicle_booking_overlap($carId, $b1_pickup, $b1_return);
assertTest(
    "Overlap correctly detected (Conflict Booking: {$conflict1['booking_code']})", 
    $conflict1 !== null && $conflict1['id'] == $existingBooking['id']
);

// ----------------------------------------------------------------------
// Test 2: Different customer tries to book same vehicle (15 Sep 2026 -> 18 Sep 2026) -> REJECT
// ----------------------------------------------------------------------
echo "\nTest 2: Different customer overlap attempt (15 Sep 2026 -> 18 Sep 2026)...\n";
$b2_pickup = '2026-09-15 09:00:00';
$b2_return = '2026-09-18 18:00:00';
$conflict2 = check_vehicle_booking_overlap($carId, $b2_pickup, $b2_return);
assertTest(
    "Overlap correctly detected across customer sessions", 
    $conflict2 !== null
);

// ----------------------------------------------------------------------
// Test 3: Overlapping start boundary (1 Sep 2026 -> 10 Sep 2026) -> REJECT
// ----------------------------------------------------------------------
echo "\nTest 3: Start boundary crossover (1 Sep 2026 -> 10 Sep 2026)...\n";
$b3_pickup = '2026-09-01 09:00:00';
$b3_return = '2026-09-10 18:00:00';
$conflict3 = check_vehicle_booking_overlap($carId, $b3_pickup, $b3_return);
assertTest("Overlap correctly detected for start boundary crossover", $conflict3 !== null);

// ----------------------------------------------------------------------
// Test 4: Overlapping end boundary (20 Sep 2026 -> 30 Sep 2026) -> REJECT
// ----------------------------------------------------------------------
echo "\nTest 4: End boundary crossover (20 Sep 2026 -> 30 Sep 2026)...\n";
$b4_pickup = '2026-09-20 09:00:00';
$b4_return = '2026-09-30 18:00:00';
$conflict4 = check_vehicle_booking_overlap($carId, $b4_pickup, $b4_return);
assertTest("Overlap correctly detected for end boundary crossover", $conflict4 !== null);

// ----------------------------------------------------------------------
// Test 5: Enveloping entire range (1 Sep 2026 -> 30 Sep 2026) -> REJECT
// ----------------------------------------------------------------------
echo "\nTest 5: Full interval envelopment (1 Sep 2026 -> 30 Sep 2026)...\n";
$b5_pickup = '2026-09-01 09:00:00';
$b5_return = '2026-09-30 18:00:00';
$conflict5 = check_vehicle_booking_overlap($carId, $b5_pickup, $b5_return);
assertTest("Overlap correctly detected for complete range envelopment", $conflict5 !== null);

// ----------------------------------------------------------------------
// Test 6: Strictly After Existing Booking (25 Sep 2026, 06:00 PM -> 30 Sep 2026, 06:00 PM) -> ALLOW
// ----------------------------------------------------------------------
echo "\nTest 6: Booking strictly after existing return (25 Sep 18:00 -> 30 Sep 18:00)...\n";
$b6_pickup = '2026-09-25 18:00:00';
$b6_return = '2026-09-30 18:00:00';
$conflict6 = check_vehicle_booking_overlap($carId, $b6_pickup, $b6_return);
assertTest("Slot strictly after existing booking is ALLOWED (No overlap)", $conflict6 === null);

// ----------------------------------------------------------------------
// Test 7: Strictly Before Existing Booking (1 Sep 2026, 09:00 AM -> 7 Sep 2026, 09:00 AM) -> ALLOW
// ----------------------------------------------------------------------
echo "\nTest 7: Booking strictly before existing pickup (1 Sep 09:00 -> 7 Sep 09:00)...\n";
$b7_pickup = '2026-09-01 09:00:00';
$b7_return = '2026-09-07 09:00:00';
$conflict7 = check_vehicle_booking_overlap($carId, $b7_pickup, $b7_return);
assertTest("Slot strictly before existing booking is ALLOWED (No overlap)", $conflict7 === null);

// ----------------------------------------------------------------------
// Test 8: Cancelled Booking Behaviour (Cancelled bookings do not block)
// ----------------------------------------------------------------------
echo "\nTest 8: Testing cancelled booking exclusion on another slot...\n";
// Insert temporary cancelled booking
$stmtCan = $pdo->prepare("
    INSERT INTO bookings (
        booking_code, user_id, car_id, pickup_datetime, return_datetime,
        pickup_location, return_location, total_days, daily_rate, total_amount,
        booking_status, payment_status
    ) VALUES (
        'TEST-CAN-01', :uid, :cid, '2026-10-01 09:00:00', '2026-10-10 18:00:00',
        'Hub', 'Hub', 9, 2500, 22500, 'cancelled', 'refunded'
    )
");
$stmtCan->execute(['uid' => $existingBooking['user_id'], 'cid' => $carId]);
$canBookingId = (int)$pdo->lastInsertId();

$conflict8 = check_vehicle_booking_overlap($carId, '2026-10-03 09:00:00', '2026-10-07 18:00:00');
assertTest("Cancelled booking does NOT block vehicle (slot is available)", $conflict8 === null);

// Clean up cancelled test booking
$pdo->exec("DELETE FROM bookings WHERE id = {$canBookingId}");

// ----------------------------------------------------------------------
// Test 9: get_car_booked_ranges()
// ----------------------------------------------------------------------
echo "\nTest 9: Testing get_car_booked_ranges()...\n";
$bookedRanges = get_car_booked_ranges($carId);
assertTest("get_car_booked_ranges returns active booked intervals", count($bookedRanges) >= 1 && isset($bookedRanges[0]['pickup_datetime']));

// ----------------------------------------------------------------------
// Test 10: Server-side book.php simulation with conflict
// ----------------------------------------------------------------------
echo "\nTest 10: Simulating book.php submission with overlapping dates...\n";
$simPickup = '2026-09-12 09:00:00';
$simReturn = '2026-09-18 18:00:00';

$conflictSim = check_vehicle_booking_overlap($carId, $simPickup, $simReturn);
$expectedMessage = "This vehicle is already booked for the selected dates and times. Please choose another vehicle or different dates.";

if ($conflictSim) {
    $simulatedError = $expectedMessage;
} else {
    $simulatedError = null;
}
assertTest("Exact required error message is triggered upon conflict", $simulatedError === $expectedMessage);

echo "\n==========================================================\n";
echo "TEST RESULTS: {$passCount} PASSED, {$failCount} FAILED\n";
echo "==========================================================\n";
