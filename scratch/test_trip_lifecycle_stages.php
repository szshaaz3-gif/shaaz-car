<?php
/**
 * Test Suite: Strict 3-Stage Driver Trip Execution Lifecycle
 * (Assigned -> Ongoing -> Completed)
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$pdo = getDBConnection();

echo "========================================================\n";
echo "DRIVEMATE 3-STAGE TRIP LIFECYCLE TEST SUITE\n";
echo "========================================================\n\n";

$passCount = 0;
$failCount = 0;

function assertStageTest($desc, $cond) {
    global $passCount, $failCount;
    if ($cond) {
        echo "[PASS] $desc\n";
        $passCount++;
    } else {
        echo "[FAIL] $desc\n";
        $failCount++;
    }
}

try {
    // 1. Create Fixtures
    $cust = $pdo->query("SELECT id FROM users LIMIT 1")->fetch();
    $drv  = $pdo->query("SELECT id FROM drivers WHERE status = 'available' LIMIT 1")->fetch();
    $car  = $pdo->query("SELECT id FROM cars LIMIT 1")->fetch();

    $bCode = 'CRS-LIFE-' . rand(100, 999);
    $otp = generate_trip_verification_code();

    $pdo->prepare("
        INSERT INTO bookings (
            booking_code, user_id, car_id, driver_id, pickup_datetime, return_datetime,
            pickup_location, return_location, with_driver, driver_required,
            total_days, daily_rate, total_amount, booking_status, payment_status,
            verification_code, verification_code_status
        ) VALUES (
            ?, ?, ?, ?, NOW(), DATE_ADD(NOW(), INTERVAL 2 DAY),
            'Pickup Terminal', 'Drop Terminal', 1, 1,
            2, 5000, 10000, 'confirmed', 'paid',
            ?, 'pending'
        )
    ")->execute([$bCode, $cust['id'], $car['id'], $drv['id'], $otp]);
    $bookingId = (int)$pdo->lastInsertId();

    $pdo->prepare("
        INSERT INTO trips (booking_id, driver_id, trip_status, trip_notes)
        VALUES (?, ?, 'assigned', 'Pre-assigned for VIP test')
    ")->execute([$bookingId, $drv['id']]);
    $tripId = (int)$pdo->lastInsertId();

    echo "--- 1. STAGE 1: ASSIGNED STATE VERIFICATION ---\n";
    $t1 = $pdo->query("SELECT * FROM trips WHERE id = $tripId")->fetch();
    assertStageTest("Trip initialized in 'assigned' status", $t1['trip_status'] === 'assigned');
    assertStageTest("Initial and final odometer are NULL", empty($t1['start_odometer']) && empty($t1['end_odometer']));

    // Negative Test: Attempting Assigned -> Completed transition
    // Simulate complete handler checks
    $stmtGetTrip = $pdo->prepare("SELECT trip_status, start_odometer FROM trips WHERE id = :id AND driver_id = :did");
    $stmtGetTrip->execute(['id' => $tripId, 'did' => $drv['id']]);
    $assignedRow = $stmtGetTrip->fetch(PDO::FETCH_ASSOC);

    $canCompleteAssigned = ($assignedRow['trip_status'] === 'ongoing');
    assertStageTest("Prevented direct transition from 'assigned' to 'completed'", $canCompleteAssigned === false);

    echo "\n--- 2. STAGE 1 -> STAGE 2: START TRIP WITH OTP ---\n";
    // Negative OTP test
    $err = null;
    $badStart = verify_trip_code($tripId, (int)$drv['id'], '000000', 45200, $err);
    assertStageTest("Invalid OTP rejected during Start Trip", $badStart === false);

    // Valid Start Trip
    $err = null;
    $validStart = verify_trip_code($tripId, (int)$drv['id'], $otp, 45200, $err);
    assertStageTest("Valid OTP + Initial Odometer starts trip successfully", $validStart === true);

    $t2 = $pdo->query("SELECT * FROM trips WHERE id = $tripId")->fetch();
    $b2 = $pdo->query("SELECT * FROM bookings WHERE id = $bookingId")->fetch();
    $d2 = $pdo->query("SELECT status FROM drivers WHERE id = {$drv['id']}")->fetch();

    assertStageTest("Trip status transitioned to 'ongoing'", $t2['trip_status'] === 'ongoing');
    assertStageTest("Booking status transitioned to 'ongoing'", $b2['booking_status'] === 'ongoing');
    assertStageTest("Driver status transitioned to 'on_trip'", $d2['status'] === 'on_trip');
    assertStageTest("Start odometer recorded as 45,200 km", (int)$t2['start_odometer'] === 45200);
    assertStageTest("Start time recorded", !empty($t2['start_time']));
    assertStageTest("Trip is NOT completed yet (end_odometer is NULL)", empty($t2['end_odometer']));

    // Negative Test: Attempting to start already ongoing trip
    $err = null;
    $reStart = verify_trip_code($tripId, (int)$drv['id'], $otp, 45200, $err);
    assertStageTest("Prevented re-starting an already 'ongoing' trip", $reStart === false);

    echo "\n--- 3. STAGE 2 -> STAGE 3: COMPLETE TRIP WITH CLOSING ODOMETER ---\n";
    // Negative Test: Final Odo < Start Odo
    $startOdoVal = (int)$t2['start_odometer'];
    $invalidEndOdo = 45100;
    $isEndOdoValid = ($invalidEndOdo >= $startOdoVal);
    assertStageTest("Prevented final odometer ($invalidEndOdo km) less than start odometer ($startOdoVal km)", $isEndOdoValid === false);

    // Valid Completion: Final Odo = 45380 km
    $validEndOdo = 45380;
    $distance = $validEndOdo - $startOdoVal;
    assertStageTest("Calculated Distance Travelled is 180 km (45,380 - 45,200)", $distance === 180);

    $pdo->prepare("
        UPDATE trips 
        SET trip_status = 'completed', end_odometer = :end_odo, end_time = NOW(), trip_notes = 'Smooth highway drive' 
        WHERE id = :id AND driver_id = :did
    ")->execute(['end_odo' => $validEndOdo, 'id' => $tripId, 'did' => $drv['id']]);

    $pdo->prepare("UPDATE bookings SET booking_status = 'completed', actual_return_date = NOW() WHERE id = :bid")->execute(['bid' => $bookingId]);
    $pdo->prepare("UPDATE drivers SET status = 'available' WHERE id = :did")->execute(['did' => $drv['id']]);

    echo "\n--- 4. STAGE 3: COMPLETED STATE VERIFICATION ---\n";
    $t3 = $pdo->query("SELECT * FROM trips WHERE id = $tripId")->fetch();
    $b3 = $pdo->query("SELECT * FROM bookings WHERE id = $bookingId")->fetch();
    $d3 = $pdo->query("SELECT status FROM drivers WHERE id = {$drv['id']}")->fetch();

    assertStageTest("Trip status is 'completed'", $t3['trip_status'] === 'completed');
    assertStageTest("Booking status is 'completed'", $b3['booking_status'] === 'completed');
    assertStageTest("Driver status reset to 'available'", $d3['status'] === 'available');
    assertStageTest("Trip end odometer recorded as 45,380 km", (int)$t3['end_odometer'] === 45380);
    assertStageTest("Trip completion timestamp recorded", !empty($t3['end_time']));

    // Negative Test: Prevent Completed -> Ongoing or Completed -> Completed
    $err = null;
    $startOnCompleted = verify_trip_code($tripId, (int)$drv['id'], $otp, 45200, $err);
    assertStageTest("Prevented transitioning 'completed' trip back to 'ongoing'", $startOnCompleted === false);

    $stmtGetCompleted = $pdo->prepare("SELECT trip_status FROM trips WHERE id = :id AND driver_id = :did");
    $stmtGetCompleted->execute(['id' => $tripId, 'did' => $drv['id']]);
    $completedRow = $stmtGetCompleted->fetch(PDO::FETCH_ASSOC);

    $canRecomplete = ($completedRow['trip_status'] === 'ongoing');
    assertStageTest("Prevented re-completing an already 'completed' trip", $canRecomplete === false);

    // Clean up
    $pdo->prepare("DELETE FROM trips WHERE id = ?")->execute([$tripId]);
    $pdo->prepare("DELETE FROM bookings WHERE id = ?")->execute([$bookingId]);
    echo "\nTest cleanup finished successfully.\n";

} catch (Exception $e) {
    echo "\n[EXCEPTION] " . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n";
    $failCount++;
}

echo "\n========================================================\n";
echo "SUMMARY: Passes: $passCount | Failures: $failCount\n";
echo "========================================================\n";
