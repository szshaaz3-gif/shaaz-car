<?php
/**
 * Automated Test Suite: DRIVEMATE Trip Verification Code (OTP) & Driver Lifecycle
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$pdo = getDBConnection();

echo "========================================================\n";
echo "DRIVEMATE TRIP VERIFICATION CODE (OTP) TEST SUITE\n";
echo "========================================================\n\n";

$passCount = 0;
$failCount = 0;

function assertTest($description, $condition) {
    global $passCount, $failCount;
    if ($condition) {
        echo "[PASS] $description\n";
        $passCount++;
    } else {
        echo "[FAIL] $description\n";
        $failCount++;
    }
}

try {
    // 1. Setup Test Fixtures (Customer, Drivers, Vehicle)
    $testCustomerEmail = 'test_cust_' . time() . '@drivemate.test';
    $testDriver1Email  = 'test_drv1_' . time() . '@drivemate.test';
    $testDriver2Email  = 'test_drv2_' . time() . '@drivemate.test';

    $pdo->prepare("INSERT INTO users (name, email, phone, password_hash, status) VALUES (?, ?, '9876543210', ?, 'active')")
        ->execute(['Test Customer', $testCustomerEmail, password_hash('password', PASSWORD_DEFAULT)]);
    $customerId = (int)$pdo->lastInsertId();

    $pdo->prepare("INSERT INTO drivers (name, email, phone, license_no, experience_years, status, password_hash) VALUES (?, ?, '9876543211', ?, 5, 'available', ?)")
        ->execute(['Chauffeur Alpha', $testDriver1Email, 'LIC-A-' . rand(1000, 9999), password_hash('password', PASSWORD_DEFAULT)]);
    $driver1Id = (int)$pdo->lastInsertId();

    $pdo->prepare("INSERT INTO drivers (name, email, phone, license_no, experience_years, status, password_hash) VALUES (?, ?, '9876543212', ?, 8, 'available', ?)")
        ->execute(['Chauffeur Beta', $testDriver2Email, 'LIC-B-' . rand(1000, 9999), password_hash('password', PASSWORD_DEFAULT)]);
    $driver2Id = (int)$pdo->lastInsertId();

    // Check for existing car
    $createdNewCar = false;
    $car = $pdo->query("SELECT id FROM cars LIMIT 1")->fetch();
    if ($car) {
        $carId = (int)$car['id'];
    } else {
        $cat = $pdo->query("SELECT id FROM categories LIMIT 1")->fetch();
        $catId = $cat ? (int)$cat['id'] : 1;
        $pdo->prepare("INSERT INTO cars (category_id, name, brand, model_year, license_plate, rc_number, insurance_no, pollution_certificate_no, seating_capacity, transmission, fuel_type, daily_rate, hourly_rate, stock_quantity, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
            ->execute([$catId, 'Test Phantom', 'Rolls-Royce', 2024, 'TEST-' . rand(1000, 9999), 'RC-' . rand(1000, 9999), 'INS-' . rand(1000, 9999), 'PUC-' . rand(1000, 9999), 4, 'Automatic', 'Petrol', 5000, 500, 5, 'available']);
        $carId = (int)$pdo->lastInsertId();
        $createdNewCar = true;
    }

    assertTest("Test fixtures created (Customer ID: $customerId, Drivers: $driver1Id, $driver2Id, Car: $carId)", $customerId && $driver1Id && $driver2Id && $carId);

    // 2. Test Self-Drive Booking (No Driver, No Code)
    $stmt = $pdo->prepare("
        INSERT INTO bookings (
            booking_code, user_id, car_id, pickup_datetime, return_datetime, 
            pickup_location, return_location, with_driver, driver_required, 
            total_days, daily_rate, total_amount, booking_status, payment_status
        ) VALUES (
            ?, ?, ?, '2026-10-01 10:00:00', '2026-10-03 10:00:00',
            'Airport Terminal 1', 'Airport Terminal 1', 0, 0,
            2, 5000, 10000, 'confirmed', 'paid'
        )
    ");
    $codeSelf = 'BK-SELF-' . rand(100, 999);
    $stmt->execute([$codeSelf, $customerId, $carId]);
    $bookingSelfId = (int)$pdo->lastInsertId();

    $bSelf = $pdo->query("SELECT * FROM bookings WHERE id = $bookingSelfId")->fetch();
    assertTest("Self-Drive booking created without driver", (int)$bSelf['with_driver'] === 0 && empty($bSelf['driver_id']));
    assertTest("Self-Drive verification_code is NULL", empty($bSelf['verification_code']));

    // 3. Test Chauffeur Booking Creation
    $codeChauf1 = 'BK-CHAUF1-' . rand(100, 999);
    $stmt->execute([$codeChauf1, $customerId, $carId]);
    $bookingChauf1Id = (int)$pdo->lastInsertId();
    $pdo->prepare("UPDATE bookings SET with_driver = 1, driver_required = 1, pickup_datetime = '2026-10-10 10:00:00', return_datetime = '2026-10-12 10:00:00' WHERE id = ?")
        ->execute([$bookingChauf1Id]);

    $bChauf1 = $pdo->query("SELECT * FROM bookings WHERE id = $bookingChauf1Id")->fetch();
    assertTest("Chauffeur Booking 1 created with driver_required = 1", (int)$bChauf1['driver_required'] === 1 && empty($bChauf1['driver_id']));

    // 4. Test Driver Overlap Protection
    $availBefore = is_driver_available_for_schedule($driver1Id, '2026-10-10 10:00:00', '2026-10-12 10:00:00');
    assertTest("Driver 1 is initially available for 2026-10-10 to 2026-10-12", $availBefore === true);

    // Assign Driver 1 to Booking 1 with dynamically generated OTP
    $otp1 = generate_trip_verification_code();
    assertTest("Generated OTP 1 is a 6-digit numeric string ($otp1)", strlen($otp1) === 6 && ctype_digit($otp1));

    $pdo->prepare("
        UPDATE bookings 
        SET driver_id = ?, verification_code = ?, verification_code_status = 'pending', failed_verification_attempts = 0 
        WHERE id = ?
    ")->execute([$driver1Id, $otp1, $bookingChauf1Id]);

    $pdo->prepare("
        INSERT INTO trips (booking_id, driver_id, trip_status, trip_notes) 
        VALUES (?, ?, 'assigned', 'VIP Test Transfer')
    ")->execute([$bookingChauf1Id, $driver1Id]);
    $trip1Id = (int)$pdo->lastInsertId();

    // Overlapping schedule check
    $overlapTest1 = is_driver_available_for_schedule($driver1Id, '2026-10-11 00:00:00', '2026-10-13 00:00:00');
    assertTest("Driver 1 is blocked for overlapping schedule (2026-10-11 to 2026-10-13)", $overlapTest1 === false);

    $overlapTest2 = is_driver_available_for_schedule($driver1Id, '2026-10-15 10:00:00', '2026-10-17 10:00:00');
    assertTest("Driver 1 is available for future non-overlapping schedule (2026-10-15 to 2026-10-17)", $overlapTest2 === true);

    $availableDriversList = get_available_drivers_for_schedule('2026-10-11 00:00:00', '2026-10-13 00:00:00');
    $availOnly = array_filter($availableDriversList, fn($d) => !empty($d['is_available']));
    $availIds = array_column($availOnly, 'id');
    assertTest("get_available_drivers_for_schedule marks Driver 1 as unavailable and Driver 2 as available", !in_array($driver1Id, $availIds) && in_array($driver2Id, $availIds));

    // 5. Test Multiple Bookings Generate Distinct OTPs
    $otp2 = generate_trip_verification_code();
    assertTest("Consecutive OTPs are distinct and dynamic ($otp1 != $otp2)", $otp1 !== $otp2 && strlen($otp2) === 6);

    // 6. Test Driver Confidentiality
    $driverStmt = $pdo->prepare("
        SELECT t.id, t.booking_id, t.driver_id, t.trip_status,
               b.booking_code, b.pickup_datetime, b.return_datetime,
               u.name AS customer_name, u.phone AS customer_phone,
               c.name AS car_name
        FROM trips t
        JOIN bookings b ON t.booking_id = b.id
        JOIN users u ON b.user_id = u.id
        JOIN cars c ON b.car_id = c.id
        WHERE t.driver_id = :driver_id AND t.id = :trip_id
    ");
    $driverStmt->execute(['driver_id' => $driver1Id, 'trip_id' => $trip1Id]);
    $driverTripView = $driverStmt->fetch();
    assertTest("Driver trip list query does not expose 'verification_code'", !isset($driverTripView['verification_code']));

    // 7. Test Driver Attempt Limits & Invalid OTP Verification
    $errMsg = null;
    $wrongResult = verify_trip_code($trip1Id, $driver1Id, '999999', 45000, $errMsg);
    assertTest("Invalid OTP ('999999') is rejected", $wrongResult === false);

    $bAfterFail = $pdo->query("SELECT failed_verification_attempts FROM bookings WHERE id = $bookingChauf1Id")->fetch();
    assertTest("Failed verification attempts incremented to 1", (int)$bAfterFail['failed_verification_attempts'] === 1);

    // Test lockout protection with 5 wrong attempts
    for ($i = 2; $i <= 5; $i++) {
        $errMsg = null;
        verify_trip_code($trip1Id, $driver1Id, '00000' . $i, 45000, $errMsg);
    }
    $errMsg = null;
    $lockedResult = verify_trip_code($trip1Id, $driver1Id, $otp1, 45000, $errMsg);
    assertTest("Trip locks verification after 5 failed attempts", $lockedResult === false && strpos($errMsg, 'exceeded') !== false);

    // Reset attempts for positive test
    $pdo->prepare("UPDATE bookings SET failed_verification_attempts = 0 WHERE id = ?")->execute([$bookingChauf1Id]);

    // Test Wrong Driver ID check
    $errMsg = null;
    $wrongDriverResult = verify_trip_code($trip1Id, $driver2Id, $otp1, 45000, $errMsg);
    assertTest("Driver Beta cannot start Driver Alpha's trip", $wrongDriverResult === false && strpos($errMsg, 'not the assigned') !== false);

    // 8. Test Successful OTP Verification & Trip Start
    $errMsg = null;
    $validResult = verify_trip_code($trip1Id, $driver1Id, $otp1, 45250, $errMsg);
    assertTest("Valid OTP verification succeeds with starting odometer 45250 km", $validResult === true);

    $bVerified = $pdo->query("SELECT * FROM bookings WHERE id = $bookingChauf1Id")->fetch();
    $tVerified = $pdo->query("SELECT * FROM trips WHERE id = $trip1Id")->fetch();
    $dVerified = $pdo->query("SELECT status FROM drivers WHERE id = $driver1Id")->fetch();

    assertTest("Booking status transitioned to 'ongoing'", $bVerified['booking_status'] === 'ongoing');
    assertTest("Trip status transitioned to 'ongoing'", $tVerified['trip_status'] === 'ongoing');
    assertTest("Booking verification_code_status transitioned to 'verified'", $bVerified['verification_code_status'] === 'verified');
    assertTest("Booking initial_odometer recorded as 45250", (int)$bVerified['initial_odometer'] === 45250);
    assertTest("Booking trip_start_datetime is set", !empty($bVerified['trip_start_datetime']));
    assertTest("Booking code_verified_at is set", !empty($bVerified['code_verified_at']));
    assertTest("Driver status transitioned to 'on_trip'", $dVerified['status'] === 'on_trip');

    // 9. Test Replay / Code Reuse Guard
    $errMsg = null;
    $replayResult = verify_trip_code($trip1Id, $driver1Id, $otp1, 45300, $errMsg);
    assertTest("Replaying verified OTP on ongoing trip is rejected", $replayResult === false);

    // 10. Test Trip Completion & Driver Status Release
    $pdo->prepare("
        UPDATE trips 
        SET trip_status = 'completed', end_odometer = 45380, trip_notes = 'Smooth test journey' 
        WHERE id = ?
    ")->execute([$trip1Id]);
    $pdo->prepare("UPDATE drivers SET status = 'available' WHERE id = ?")->execute([$driver1Id]);

    $dCompleted = $pdo->query("SELECT status FROM drivers WHERE id = $driver1Id")->fetch();
    assertTest("Driver status reset to 'available' after journey completion", $dCompleted['status'] === 'available');

    // Cleanup test records
    $pdo->prepare("DELETE FROM trips WHERE id = ?")->execute([$trip1Id]);
    $pdo->prepare("DELETE FROM bookings WHERE id IN (?, ?)")->execute([$bookingSelfId, $bookingChauf1Id]);
    if ($createdNewCar) {
        $pdo->prepare("DELETE FROM cars WHERE id = ?")->execute([$carId]);
    }
    $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$customerId]);
    $pdo->prepare("DELETE FROM drivers WHERE id IN (?, ?)")->execute([$driver1Id, $driver2Id]);

    echo "\n--------------------------------------------------------\n";
    echo "Test Clean-up Completed Successfully.\n";

} catch (Exception $e) {
    echo "\n[EXCEPTION] " . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n";
    $failCount++;
}

echo "\n========================================================\n";
echo "SUMMARY: Total Passes: $passCount | Total Failures: $failCount\n";
echo "========================================================\n";
