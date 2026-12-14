<?php
/**
 * Automated Test Suite: Insurance Policy Validation, Multi-Role Invoice Access, and Vehicle Return Workflow
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$pdo = getDBConnection();

$passed = 0;
$failed = 0;

function testAssert($title, $condition, $info = '') {
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  [PASS] {$title}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$title}" . ($info ? " -> {$info}" : "") . "\n";
    }
}

echo "===============================================================\n";
echo "CRS AUTOMATED VERIFICATION: INSURANCE, INVOICE & RETURN SUITE\n";
echo "===============================================================\n\n";

// -------------------------------------------------------------
// TEST SUITE 1: STRICT ALPHANUMERIC INSURANCE POLICY VALIDATION
// -------------------------------------------------------------
echo "--- 1. Testing Insurance Policy Number Validation (8 to 16 Alphanumeric Chars) ---\n";

$futureDate = date('Y-m-d', strtotime('+1 year'));

// Valid formats
$t1 = validate_insurance_policy('POL12345678', 'HDFC ERGO', $futureDate);
testAssert("Valid: POL12345678 (11 chars alphanumeric)", $t1['valid'] && $t1['normalized'] === 'POL12345678');

$t2 = validate_insurance_policy('INS9876543210', 'Tata AIG', $futureDate);
testAssert("Valid: INS9876543210 (13 chars alphanumeric)", $t2['valid'] && $t2['normalized'] === 'INS9876543210');

$t3 = validate_insurance_policy('HDFC12345678AB', 'HDFC ERGO', $futureDate);
testAssert("Valid: HDFC12345678AB (14 chars alphanumeric)", $t3['valid'] && $t3['normalized'] === 'HDFC12345678AB');

$t4 = validate_insurance_policy('ABC12345', 'SBI General', $futureDate);
testAssert("Valid min-length: ABC12345 (8 chars alphanumeric)", $t4['valid'] && $t4['normalized'] === 'ABC12345');

$t5 = validate_insurance_policy('A1B2C3D4E5F6G7H8', 'Reliance General', $futureDate);
testAssert("Valid max-length: A1B2C3D4E5F6G7H8 (16 chars alphanumeric)", $t5['valid'] && $t5['normalized'] === 'A1B2C3D4E5F6G7H8');

// Invalid formats
$t6 = validate_insurance_policy('POL-1234-5678', 'HDFC ERGO', $futureDate);
testAssert("Reject hyphens: POL-1234-5678", !$t6['valid'] && strpos($t6['error'], 'alphanumeric') !== false);

$t7 = validate_insurance_policy('INS 987654321', 'Tata AIG', $futureDate);
testAssert("Reject spaces: 'INS 987654321'", !$t7['valid'] && strpos($t7['error'], 'alphanumeric') !== false);

$t8 = validate_insurance_policy('POL12345#78', 'HDFC ERGO', $futureDate);
testAssert("Reject special char '#': POL12345#78", !$t8['valid'] && strpos($t8['error'], 'alphanumeric') !== false);

$t9 = validate_insurance_policy('POL1234', 'HDFC ERGO', $futureDate);
testAssert("Reject under 8 chars: POL1234 (7 chars)", !$t9['valid'] && strpos($t9['error'], 'between 8 and 16') !== false);

$t10 = validate_insurance_policy('POL12345678901234567', 'HDFC ERGO', $futureDate);
testAssert("Reject over 16 chars: (17 chars)", !$t10['valid'] && strpos($t10['error'], 'between 8 and 16') !== false);


// -------------------------------------------------------------
// TEST SUITE 2: LATE FEE CALCULATION ENGINE
// -------------------------------------------------------------
echo "\n--- 2. Testing Late Fee Calculation Engine (₹500/day Overdue) ---\n";

// On time return
$expTime = date('Y-m-d H:i:s', strtotime('+2 days'));
$actTimeOnTime = date('Y-m-d H:i:s', strtotime('+1 day'));
$fee1 = calculate_late_fee($expTime, $actTimeOnTime, 500.00);
testAssert("On-time return: 0 late fee", !$fee1['is_overdue'] && $fee1['late_fee'] == 0.00);

// 2 hours overdue -> 1 day charge (₹500)
$expTimePast = date('Y-m-d H:i:s', strtotime('-2 hours'));
$actTimeLate2h = date('Y-m-d H:i:s');
$fee2 = calculate_late_fee($expTimePast, $actTimeLate2h, 500.00);
testAssert("2 hours overdue: 1 overdue day = ₹500 fee", $fee2['is_overdue'] && $fee2['overdue_days'] === 1 && $fee2['late_fee'] == 500.00);

// 26 hours overdue -> 2 days charge (₹1000)
$expTimePast26h = date('Y-m-d H:i:s', strtotime('-26 hours'));
$fee3 = calculate_late_fee($expTimePast26h, $actTimeLate2h, 500.00);
testAssert("26 hours overdue: 2 overdue days = ₹1000 fee", $fee3['is_overdue'] && $fee3['overdue_days'] === 2 && $fee3['late_fee'] == 1000.00);

// 72 hours overdue -> 3 days charge (₹1500)
$expTimePast3d = date('Y-m-d H:i:s', strtotime('-72 hours'));
$fee4 = calculate_late_fee($expTimePast3d, $actTimeLate2h, 500.00);
testAssert("72 hours overdue: 3 overdue days = ₹1500 fee", $fee4['is_overdue'] && $fee4['overdue_days'] === 3 && $fee4['late_fee'] == 1500.00);


// -------------------------------------------------------------
// TEST SUITE 3: VEHICLE RETURN WORKFLOW DATABASE PERSISTENCE
// -------------------------------------------------------------
echo "\n--- 3. Testing Vehicle Return Workflow & Database Updates ---\n";

// 1. Fetch or create a test booking
$testCar = $pdo->query("SELECT id, name, brand FROM cars WHERE status = 'available' LIMIT 1")->fetch();
$testUser = $pdo->query("SELECT id, name, email FROM users WHERE status IN ('approved', 'active') LIMIT 1")->fetch();

if (!$testCar || !$testUser) {
    echo "  [WARN] Missing test user or car in DB, creating fallback...\n";
    if (!$testUser) {
        $pdo->exec("INSERT INTO users (name, email, password_hash, phone, status) VALUES ('Test Return Customer', 'test_return@drivemate.local', 'hash', '9876543210', 'approved')");
        $testUser = $pdo->query("SELECT id, name, email FROM users WHERE email = 'test_return@drivemate.local'")->fetch();
    }
    if (!$testCar) {
        $testCar = $pdo->query("SELECT id, name, brand FROM cars LIMIT 1")->fetch();
    }
}

$bCode = 'TEST-RET-' . rand(1000, 9999);
$pickupDate = date('Y-m-d 09:00:00', strtotime('-3 days'));
$returnDateExpected = date('Y-m-d 18:00:00', strtotime('-1 day')); // 1 day overdue

$stmtIns = $pdo->prepare("
    INSERT INTO bookings (booking_code, user_id, car_id, pickup_datetime, return_datetime, pickup_location, return_location, total_days, daily_rate, total_amount, booking_status, payment_status)
    VALUES (:code, :uid, :cid, :pickup, :ret, 'Airport Terminal', 'Downtown Hub', 2, 3000.00, 6000.00, 'confirmed', 'paid')
");
$stmtIns->execute([
    'code'   => $bCode,
    'uid'    => $testUser['id'],
    'cid'    => $testCar['id'],
    'pickup' => $pickupDate,
    'ret'    => $returnDateExpected
]);
$testBookingId = (int)$pdo->lastInsertId();

// Set car as rented
$pdo->prepare("UPDATE cars SET status = 'rented' WHERE id = :cid")->execute(['cid' => $testCar['id']]);

// Verify booking state before return
$bBefore = $pdo->query("SELECT * FROM bookings WHERE id = {$testBookingId}")->fetch();
testAssert("Booking created with 'confirmed' status and NULL actual_return_date", $bBefore['booking_status'] === 'confirmed' && empty($bBefore['actual_return_date']));
testAssert("is_booking_overdue identifies non-returned overdue booking", is_booking_overdue($bBefore) === true);

// Execute Return Workflow (as customer)
$returnTimestamp = date('Y-m-d H:i:s');
$lateCheck = calculate_late_fee($bBefore['return_datetime'], $returnTimestamp, 500.00);

$stmtDoReturn = $pdo->prepare("
    UPDATE bookings 
    SET actual_return_date = :now_time, 
        booking_status = 'returned',
        late_fee = :late_fee
    WHERE id = :id AND user_id = :uid
");
$stmtDoReturn->execute([
    'now_time' => $returnTimestamp,
    'late_fee' => $lateCheck['late_fee'],
    'id'       => $testBookingId,
    'uid'      => $testUser['id']
]);
$pdo->prepare("UPDATE cars SET status = 'available' WHERE id = :cid")->execute(['cid' => $testCar['id']]);

// Verify booking state after return
$bAfter = $pdo->query("SELECT * FROM bookings WHERE id = {$testBookingId}")->fetch();
testAssert("Booking status updated to 'returned'", $bAfter['booking_status'] === 'returned');
testAssert("actual_return_date accurately stored", !empty($bAfter['actual_return_date']) && $bAfter['actual_return_date'] === $returnTimestamp);
testAssert("Late fee stored in database (> 0)", (float)$bAfter['late_fee'] > 0.00, "Late fee = " . $bAfter['late_fee']);
testAssert("Car status restored to 'available'", $pdo->query("SELECT status FROM cars WHERE id = {$testCar['id']}")->fetchColumn() === 'available');
testAssert("is_booking_overdue() returns false for returned booking", is_booking_overdue($bAfter) === false);


// -------------------------------------------------------------
// TEST SUITE 4: MULTI-ROLE TAX INVOICE ACCESS QUERY SIMULATION
// -------------------------------------------------------------
echo "\n--- 4. Testing Multi-Role Tax Invoice Query Logic ---\n";

// Customer query (scoped to user_id)
$stmtCustInv = $pdo->prepare("
    SELECT b.*, c.name AS car_name, c.brand AS car_brand, u.name AS user_name
    FROM bookings b
    JOIN cars c ON b.car_id = c.id
    JOIN users u ON b.user_id = u.id
    WHERE b.id = :id AND b.user_id = :user_id
");
$stmtCustInv->execute(['id' => $testBookingId, 'user_id' => $testUser['id']]);
$custInv = $stmtCustInv->fetch();
testAssert("Customer can query their own invoice", !empty($custInv) && $custInv['id'] == $testBookingId);

// Admin query (unscoped by user_id)
$stmtAdminInv = $pdo->prepare("
    SELECT b.*, c.name AS car_name, c.brand AS car_brand, u.name AS user_name
    FROM bookings b
    JOIN cars c ON b.car_id = c.id
    JOIN users u ON b.user_id = u.id
    WHERE b.id = :id
");
$stmtAdminInv->execute(['id' => $testBookingId]);
$adminInv = $stmtAdminInv->fetch();
testAssert("Admin can query any booking invoice without user_id restriction", !empty($adminInv) && $adminInv['id'] == $testBookingId);

testAssert("Invoice contains actual_return_date for returned vehicle", !empty($adminInv['actual_return_date']));
testAssert("Invoice contains late_fee field", isset($adminInv['late_fee']) && (float)$adminInv['late_fee'] == $lateCheck['late_fee']);

// Clean up test booking
$pdo->prepare("DELETE FROM bookings WHERE id = :id")->execute(['id' => $testBookingId]);
echo "  [INFO] Test booking cleaned up.\n";

echo "\n===============================================================\n";
echo "TEST RESULTS: Passed: {$passed} | Failed: {$failed}\n";
echo "===============================================================\n";

exit($failed === 0 ? 0 : 1);
