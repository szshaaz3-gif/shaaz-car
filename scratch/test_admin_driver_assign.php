<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$pdo = getDBConnection();

$u = $pdo->query('SELECT id FROM users LIMIT 1')->fetch();
$c = $pdo->query('SELECT id FROM cars LIMIT 1')->fetch();
$d = $pdo->query("SELECT id FROM drivers WHERE status = 'available' LIMIT 1")->fetch();

$bCode = 'CRS-ADM-' . rand(100, 999);
$pdo->prepare('INSERT INTO bookings (booking_code, user_id, car_id, pickup_datetime, return_datetime, pickup_location, return_location, with_driver, driver_required, total_days, daily_rate, total_amount, booking_status, payment_status) VALUES (?, ?, ?, NOW(), DATE_ADD(NOW(), INTERVAL 2 DAY), "Hub", "Hub", 1, 1, 2, 5000, 10000, "confirmed", "paid")')->execute([$bCode, $u['id'], $c['id']]);
$bid = (int)$pdo->lastInsertId();

echo "Created test booking ID: {$bid}\n";

$targetBooking = $pdo->query("SELECT * FROM bookings WHERE id = {$bid}")->fetch();
$isDriverAvail = is_driver_available_for_schedule((int)$d['id'], $targetBooking['pickup_datetime'], $targetBooking['return_datetime'], $bid);

echo "Driver #{$d['id']} Available: " . ($isDriverAvail ? 'YES' : 'NO') . "\n";

// Assign driver & generate OTP
$vCode = generate_trip_verification_code();
echo "Generated OTP: {$vCode}\n";

$pdo->prepare("UPDATE bookings SET driver_id = ?, verification_code = ?, verification_code_status = 'pending' WHERE id = ?")->execute([$d['id'], $vCode, $bid]);

$bSaved = $pdo->query("SELECT driver_id, verification_code, verification_code_status FROM bookings WHERE id = {$bid}")->fetch();
echo "Saved Booking Details: " . json_encode($bSaved) . "\n";

$pdo->prepare('DELETE FROM bookings WHERE id = ?')->execute([$bid]);
echo "Cleaned up successfully.\n";
