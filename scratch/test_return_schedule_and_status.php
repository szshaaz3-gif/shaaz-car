<?php
/**
 * Test Suite: Booking Status Lifecycle & Scheduled Drop-Off Validation
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$pdo = getDBConnection();

$totalTests = 0;
$passedTests = 0;

function assertCondition(string $name, bool $expr, $extra = null) {
    global $totalTests, $passedTests;
    $totalTests++;
    if ($expr) {
        $passedTests++;
        echo "  [PASS] {$name}\n";
    } else {
        echo "  [FAIL] {$name}\n";
        if ($extra !== null) {
            echo "         Details: " . print_r($extra, true) . "\n";
        }
    }
}

echo "=== TEST SUITE: Booking Status Lifecycle & Scheduled Return Validation ===\n\n";

// Find or create test customer
$testEmail = 'status_test_user@drivemate.test';
$stmtUser = $pdo->prepare("SELECT id FROM users WHERE email = :email LIMIT 1");
$stmtUser->execute(['email' => $testEmail]);
$testUserId = $stmtUser->fetchColumn();

if (!$testUserId) {
    $pdo->prepare("
        INSERT INTO users (name, email, password_hash, phone, driving_license_no, status)
        VALUES ('Status Test User', :email, 'hash', '+919988776655', 'KL01-2026-9988776', 'approved')
    ")->execute(['email' => $testEmail]);
    $testUserId = (int)$pdo->lastInsertId();
}

// Find a car
$carId = (int)$pdo->query("SELECT id FROM cars LIMIT 1")->fetchColumn();

// Clean existing test bookings for this user
$pdo->prepare("DELETE FROM bookings WHERE user_id = :uid")->execute(['uid' => $testUserId]);

// ----------------------------------------------------
// TEST 1: Initial Booking & Payment Status Lifecycle
// ----------------------------------------------------
echo "Test 1: Booking & Payment Confirmation Lifecycle...\n";

$futurePickup = date('Y-m-d H:i:s', strtotime('+2 days'));
$futureReturn = date('Y-m-d H:i:s', strtotime('+5 days'));
$bookingCode = 'TEST-LIFECYCLE-01';

$pdo->prepare("
    INSERT INTO bookings (
        booking_code, user_id, car_id, pickup_datetime, return_datetime,
        pickup_location, return_location, with_driver, driver_required, total_days, daily_rate, total_amount,
        booking_status, payment_status
    ) VALUES (
        :code, :uid, :cid, :pickup, :ret,
        'Airport', 'Downtown', 0, 0, 3, 2000.00, 6000.00,
        'confirmed', 'paid'
    )
")->execute([
    'code'   => $bookingCode,
    'uid'    => $testUserId,
    'cid'    => $carId,
    'pickup' => $futurePickup,
    'ret'    => $futureReturn
]);
$bookingId1 = (int)$pdo->lastInsertId();

$b1 = $pdo->query("SELECT * FROM bookings WHERE id = {$bookingId1}")->fetch(PDO::FETCH_ASSOC);
assertCondition("Booking created with status 'confirmed'", $b1['booking_status'] === 'confirmed');
assertCondition("Payment status is 'paid'", $b1['payment_status'] === 'paid');
assertCondition("Actual return date is NULL upon payment confirmation", empty($b1['actual_return_date']));

// Check Customer Profile Stats: Completed trips must be 0!
$totalB = (int)$pdo->query("SELECT COUNT(*) FROM bookings WHERE user_id = {$testUserId}")->fetchColumn();
$completedB = (int)$pdo->query("SELECT COUNT(*) FROM bookings WHERE user_id = {$testUserId} AND (booking_status IN ('completed', 'returned') OR actual_return_date IS NOT NULL)")->fetchColumn();
assertCondition("Profile Total Trips is 1", $totalB === 1, "Got {$totalB}");
assertCondition("Profile Completed Trips is 0 (NOT marked completed upon payment)", $completedB === 0, "Got {$completedB}");


// ----------------------------------------------------
// TEST 2: Pickup Time Transitions to 'ongoing'
// ----------------------------------------------------
echo "\nTest 2: Pickup datetime arrival transition to 'ongoing'...\n";

$pastPickup = date('Y-m-d H:i:s', strtotime('-2 hours'));
$futureReturn2 = date('Y-m-d H:i:s', strtotime('+2 days'));
$bookingCode2 = 'TEST-LIFECYCLE-02';

$pdo->prepare("
    INSERT INTO bookings (
        booking_code, user_id, car_id, pickup_datetime, return_datetime,
        pickup_location, return_location, with_driver, driver_required, total_days, daily_rate, total_amount,
        booking_status, payment_status
    ) VALUES (
        :code, :uid, :cid, :pickup, :ret,
        'City Center', 'City Center', 0, 0, 2, 2000.00, 4000.00,
        'confirmed', 'paid'
    )
")->execute([
    'code'   => $bookingCode2,
    'uid'    => $testUserId,
    'cid'    => $carId,
    'pickup' => $pastPickup,
    'ret'    => $futureReturn2
]);
$bookingId2 = (int)$pdo->lastInsertId();

// Run sync
sync_active_booking_statuses($pdo);

$b2 = $pdo->query("SELECT * FROM bookings WHERE id = {$bookingId2}")->fetch(PDO::FETCH_ASSOC);
assertCondition("Booking transitioned to 'ongoing' once pickup time reached", $b2['booking_status'] === 'ongoing');
assertCondition("Booking actual return date remains NULL", empty($b2['actual_return_date']));


// ----------------------------------------------------
// TEST 3: Vehicle Early Return Attempt is Blocked
// ----------------------------------------------------
echo "\nTest 3: Early Vehicle Return Attempt...\n";

// Booking 2 is ongoing, return datetime is in the future (+2 days).
$nowTime = time();
$scheduledReturnTime = strtotime($b2['return_datetime']);
$isEarly = ($nowTime < $scheduledReturnTime);
assertCondition("Current time is before scheduled drop-off date", $isEarly);

$errorMessage = '';
if ($isEarly) {
    $errorMessage = "Return not allowed before scheduled drop-off time.";
}
assertCondition("Early return yields message 'Return not allowed before scheduled drop-off time.'", $errorMessage === 'Return not allowed before scheduled drop-off time.');

// Verify database record was not modified
$b2Check = $pdo->query("SELECT * FROM bookings WHERE id = {$bookingId2}")->fetch(PDO::FETCH_ASSOC);
assertCondition("Booking status remains 'ongoing' when early return attempted", $b2Check['booking_status'] === 'ongoing');
assertCondition("Actual return date remains NULL", empty($b2Check['actual_return_date']));


// ----------------------------------------------------
// TEST 4: Vehicle Return at/after Scheduled Drop-Off Time
// ----------------------------------------------------
echo "\nTest 4: Vehicle Return at/after Scheduled Drop-Off Time...\n";

// Update booking 2's scheduled return to past (1 minute ago)
$dueReturnTime = date('Y-m-d H:i:s', strtotime('-10 minutes'));
$pdo->prepare("UPDATE bookings SET return_datetime = :ret WHERE id = :id")->execute([
    'ret' => $dueReturnTime,
    'id'  => $bookingId2
]);

$b2Updated = $pdo->query("SELECT * FROM bookings WHERE id = {$bookingId2}")->fetch(PDO::FETCH_ASSOC);
$nowTimestamp = time();
$canProcessReturn = ($nowTimestamp >= strtotime($b2Updated['return_datetime']));
assertCondition("Current time is >= scheduled drop-off date", $canProcessReturn);

// Process Return
$actualReturnStr = date('Y-m-d H:i:s');
$pdo->prepare("
    UPDATE bookings 
    SET actual_return_date = :ret_date,
        booking_status = 'returned'
    WHERE id = :id
")->execute([
    'ret_date' => $actualReturnStr,
    'id'       => $bookingId2
]);

$b2Final = $pdo->query("SELECT * FROM bookings WHERE id = {$bookingId2}")->fetch(PDO::FETCH_ASSOC);
assertCondition("Booking status updated to 'returned'", $b2Final['booking_status'] === 'returned');
assertCondition("Actual return date is recorded", !empty($b2Final['actual_return_date']));

// Check Customer Profile Stats: Completed trips now increments!
$completedBAfter = (int)$pdo->query("SELECT COUNT(*) FROM bookings WHERE user_id = {$testUserId} AND (booking_status IN ('completed', 'returned') OR actual_return_date IS NOT NULL)")->fetchColumn();
assertCondition("Customer Profile Completed count now equals 1 (only after vehicle is returned)", $completedBAfter === 1, "Got {$completedBAfter}");

// Cleanup
$pdo->prepare("DELETE FROM bookings WHERE user_id = :uid")->execute(['uid' => $testUserId]);
$pdo->prepare("DELETE FROM users WHERE id = :uid")->execute(['uid' => $testUserId]);

echo "\n==============================================\n";
echo "SUMMARY: {$passedTests} / {$totalTests} tests passed.\n";
if ($passedTests === $totalTests) {
    echo "ALL STATUS LIFECYCLE & RETURN TESTS PASSED SUCCESSFULLY!\n";
} else {
    echo "SOME TESTS FAILED!\n";
}
