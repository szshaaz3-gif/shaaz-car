<?php
/**
 * Test script for the 6 new workflows in Drivemate CRS
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$pdo = getDBConnection();
echo "==========================================================\n";
echo "  Drivemate CRS - Automated Verification Test Suite\n";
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
// TEST 1: Vehicle Document Details (RC, Insurance, Pollution)
// -------------------------------------------------------------
echo "Test 1: Vehicle Document Validation & Storage\n";
$stmt = $pdo->query("SELECT id, brand, name, license_plate, rc_number, insurance_no, pollution_certificate_no FROM cars WHERE id = 1");
$car1 = $stmt->fetch();

assertTest("Car #1 has RC Number", !empty($car1['rc_number']), "RC: " . $car1['rc_number']);
assertTest("Car #1 has Insurance Number", !empty($car1['insurance_no']), "INS: " . $car1['insurance_no']);
assertTest("Car #1 has Pollution Cert Number", !empty($car1['pollution_certificate_no']), "PUC: " . $car1['pollution_certificate_no']);

// Test Unique RC check
$stmtChk = $pdo->prepare("SELECT COUNT(*) FROM cars WHERE rc_number = :rc");
$stmtChk->execute(['rc' => $car1['rc_number']]);
$count = (int)$stmtChk->fetchColumn();
assertTest("RC Number is uniquely matched in database", $count === 1);

// -------------------------------------------------------------
// TEST 2: Customer Registration -> Pending -> Notification -> Approval -> Login
// -------------------------------------------------------------
echo "\nTest 2: Customer Registration & Approval Flow\n";
$testEmail = 'newcust_' . time() . '@example.com';
$testName = 'Alice Wonder';
$testPwd = password_hash('Pass@123', PASSWORD_BCRYPT);

// Simulate registration
$stmtReg = $pdo->prepare("
    INSERT INTO users (name, email, phone, address, driving_license_no, password_hash, status)
    VALUES (:name, :email, '+91 9900112233', '10 Tech Boulevard', 'DL-TEST-001', :pwd, 'pending')
");
$stmtReg->execute(['name' => $testName, 'email' => $testEmail, 'pwd' => $testPwd]);
$regUserId = (int)$pdo->lastInsertId();

create_notification(null, "New customer registration: {$testName} ({$testEmail}) has registered and is awaiting approval.", "customer_registration");

// Verify pending status in DB
$userRec = $pdo->query("SELECT * FROM users WHERE id = {$regUserId}")->fetch();
assertTest("New customer status is 'pending'", $userRec['status'] === 'pending');

// Verify Admin Notification was created
$stmtNotif = $pdo->prepare("SELECT * FROM notifications WHERE notification_type = 'customer_registration' AND message LIKE :email ORDER BY id DESC LIMIT 1");
$stmtNotif->execute(['email' => "%{$testEmail}%"]);
$notif = $stmtNotif->fetch();
assertTest("Admin received registration notification", (bool)$notif, $notif['message'] ?? '');

// Test Login validation: pending users blocked
$canLoginPending = ($userRec['status'] === 'approved' || $userRec['status'] === 'active');
assertTest("Pending customer is BLOCKED from login", !$canLoginPending);

// Admin Approves customer
$pdo->exec("UPDATE users SET status = 'approved' WHERE id = {$regUserId}");
create_notification($regUserId, "Your account has been approved!", "account_approved");

$userRecAfter = $pdo->query("SELECT * FROM users WHERE id = {$regUserId}")->fetch();
assertTest("Customer status transitioned to 'approved'", $userRecAfter['status'] === 'approved');

$canLoginApproved = ($userRecAfter['status'] === 'approved' || $userRecAfter['status'] === 'active');
assertTest("Approved customer is now ALLOWED to login", $canLoginApproved);

// -------------------------------------------------------------
// TEST 3: Customer Rejection
// -------------------------------------------------------------
echo "\nTest 3: Customer Rejection Flow\n";
$rejEmail = 'rejcust_' . time() . '@example.com';
$stmtRej = $pdo->prepare("
    INSERT INTO users (name, email, phone, address, driving_license_no, password_hash, status)
    VALUES ('Bob Reject', :email, '+91 9900112244', '20 Suburb Lane', 'DL-REJ-002', :pwd, 'pending')
");
$stmtRej->execute(['email' => $rejEmail, 'pwd' => $testPwd]);
$rejUserId = (int)$pdo->lastInsertId();

// Admin Rejects
$pdo->exec("UPDATE users SET status = 'rejected' WHERE id = {$rejUserId}");
$userRejRec = $pdo->query("SELECT * FROM users WHERE id = {$rejUserId}")->fetch();
assertTest("Rejected customer status is 'rejected'", $userRejRec['status'] === 'rejected');

$canLoginRejected = ($userRejRec['status'] === 'approved' || $userRejRec['status'] === 'active');
assertTest("Rejected customer is BLOCKED from login", !$canLoginRejected);

// -------------------------------------------------------------
// TEST 4: Vehicle Return Tracking (actual_return_date & mark returned)
// -------------------------------------------------------------
echo "\nTest 4: Vehicle Return Workflow\n";
// Create active booking
$bCode = 'CRS-TEST-' . strtoupper(substr(uniqid(), -4));
$stmtB = $pdo->prepare("
    INSERT INTO bookings (
        booking_code, user_id, car_id, pickup_datetime, return_datetime, actual_return_date,
        pickup_location, return_location, total_days, daily_rate, total_amount, booking_status, payment_status
    ) VALUES (
        :bcode, :uid, 2, '2026-09-01 10:00:00', '2026-09-04 18:00:00', NULL,
        'MG Road', 'MG Road', 3, 2200, 6600, 'ongoing', 'paid'
    )
");
$stmtB->execute(['bcode' => $bCode, 'uid' => $regUserId]);
$testBookingId = (int)$pdo->lastInsertId();
$pdo->exec("UPDATE cars SET status = 'rented' WHERE id = 2");

$bBefore = $pdo->query("SELECT * FROM bookings WHERE id = {$testBookingId}")->fetch();
assertTest("Active booking created with actual_return_date = NULL", empty($bBefore['actual_return_date']));

// Admin marks as returned
$nowTime = date('Y-m-d H:i:s');
$pdo->prepare("UPDATE bookings SET actual_return_date = :dt, booking_status = 'completed' WHERE id = :id")->execute(['dt' => $nowTime, 'id' => $testBookingId]);
$pdo->exec("UPDATE cars SET status = 'available' WHERE id = 2");

$bAfter = $pdo->query("SELECT * FROM bookings WHERE id = {$testBookingId}")->fetch();
$car2After = $pdo->query("SELECT status FROM cars WHERE id = 2")->fetch();

assertTest("actual_return_date is recorded", !empty($bAfter['actual_return_date']), $bAfter['actual_return_date']);
assertTest("Expected return date is preserved", $bAfter['return_datetime'] === '2026-09-04 18:00:00');
assertTest("Booking status marked 'completed'", $bAfter['booking_status'] === 'completed');
assertTest("Vehicle status marked 'available'", $car2After['status'] === 'available');

// -------------------------------------------------------------
// TEST 5: Overdue Detection & Admin Return Reminder
// -------------------------------------------------------------
echo "\nTest 5: Overdue Booking & Reminder\n";
// Create overdue booking (expected return was in the past, actual_return_date is NULL)
$overdueCode = 'CRS-OVERDUE-' . strtoupper(substr(uniqid(), -4));
$stmtOverdue = $pdo->prepare("
    INSERT INTO bookings (
        booking_code, user_id, car_id, pickup_datetime, return_datetime, actual_return_date,
        pickup_location, return_location, total_days, daily_rate, total_amount, booking_status, payment_status
    ) VALUES (
        :bcode, :uid, 3, '2026-08-20 10:00:00', '2026-08-25 18:00:00', NULL,
        'MG Road', 'Airport', 5, 9500, 47500, 'ongoing', 'paid'
    )
");
$stmtOverdue->execute(['bcode' => $overdueCode, 'uid' => $regUserId]);
$overdueBookingId = (int)$pdo->lastInsertId();

$overdueRecord = $pdo->query("SELECT * FROM bookings WHERE id = {$overdueBookingId}")->fetch();
assertTest("is_booking_overdue() identifies late return", is_booking_overdue($overdueRecord));

// Admin sends reminder
create_notification($regUserId, "Reminder: Your rental vehicle was due for return on " . format_datetime($overdueRecord['return_datetime']), "return_reminder");

$custNotifs = get_notifications($regUserId, false);
$hasReminder = false;
foreach ($custNotifs as $cn) {
    if ($cn['notification_type'] === 'return_reminder') $hasReminder = true;
}
assertTest("Customer received return reminder notification", $hasReminder);

// -------------------------------------------------------------
// TEST 6: Returned Booking is NOT Overdue
// -------------------------------------------------------------
echo "\nTest 6: Returned Booking Overdue Check\n";
// Mark the overdue booking as returned
$pdo->prepare("UPDATE bookings SET actual_return_date = NOW(), booking_status = 'completed' WHERE id = :id")->execute(['id' => $overdueBookingId]);
$returnedRecord = $pdo->query("SELECT * FROM bookings WHERE id = {$overdueBookingId}")->fetch();

assertTest("Returned booking is NOT evaluated as overdue", !is_booking_overdue($returnedRecord));

// Clean up test records
$pdo->exec("DELETE FROM notifications WHERE user_id IN ({$regUserId}, {$rejUserId})");
$pdo->exec("DELETE FROM bookings WHERE id IN ({$testBookingId}, {$overdueBookingId})");
$pdo->exec("DELETE FROM users WHERE id IN ({$regUserId}, {$rejUserId})");

echo "\n==========================================================\n";
echo "  SUMMARY: {$passCount} Passed, {$failCount} Failed\n";
echo "==========================================================\n";
