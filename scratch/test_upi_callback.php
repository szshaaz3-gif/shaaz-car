<?php
/**
 * Test UPI Gateway Callback Simulation
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$pdo = getDBConnection();

echo "Testing UPI Simulation Callback...\n";

// 1. Create a fresh test booking
$testCust = $pdo->query("SELECT id FROM users LIMIT 1")->fetch();
$testCar  = $pdo->query("SELECT id FROM cars LIMIT 1")->fetch();

$bCode = 'CRS-TEST-' . strtoupper(bin2hex(random_bytes(3)));
$pdo->prepare("
    INSERT INTO bookings (
        booking_code, user_id, car_id, pickup_datetime, return_datetime,
        pickup_location, return_location, with_driver, driver_required,
        total_days, daily_rate, total_amount, booking_status, payment_status
    ) VALUES (
        ?, ?, ?, '2026-10-01 10:00:00', '2026-10-03 10:00:00',
        'Airport Hub', 'Airport Hub', 1, 1,
        2, 5000, 10395, 'pending', 'pending'
    )
")->execute([$bCode, $testCust['id'], $testCar['id']]);
$bookingId = (int)$pdo->lastInsertId();

echo "Created test booking ID #{$bookingId} with code {$bCode}\n";

// 2. Set up POST parameters for simulate_success
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST['action'] = 'simulate_success';
$_POST['booking_id'] = $bookingId;
$_POST['vpa'] = 'customer@okhdfcbank';

// 3. Execute callback and capture response
ob_start();
try {
    include __DIR__ . '/../customer/upi_callback.php';
} catch (Exception $e) {
    echo "Exception: " . $e->getMessage() . "\n";
}
$responseRaw = ob_get_clean();

echo "Raw Response: " . $responseRaw . "\n";
$json = json_decode($responseRaw, true);

if ($json && !empty($json['success'])) {
    echo "[PASS] UPI Simulation Callback succeeded!\n";
    echo "Message: {$json['message']}\n";
    echo "Txn ID: {$json['transaction_id']}\n";
    echo "Invoice URL: {$json['invoice_url']}\n";
} else {
    echo "[FAIL] UPI Simulation Callback failed: " . ($json['error'] ?? $responseRaw) . "\n";
}

// 4. Verify DB state
$bUpdated = $pdo->query("SELECT booking_status, payment_status FROM bookings WHERE id = {$bookingId}")->fetch();
echo "Updated Booking Status: {$bUpdated['booking_status']} (Expected: confirmed)\n";
echo "Updated Payment Status: {$bUpdated['payment_status']} (Expected: paid)\n";

$payRec = $pdo->query("SELECT transaction_id, payment_method, payment_status FROM payments WHERE booking_id = {$bookingId}")->fetch();
echo "Payment Record: " . json_encode($payRec) . "\n";

// Cleanup test booking
$pdo->prepare("DELETE FROM payments WHERE booking_id = ?")->execute([$bookingId]);
$pdo->prepare("DELETE FROM bookings WHERE id = ?")->execute([$bookingId]);
echo "Test booking cleaned up successfully.\n";
