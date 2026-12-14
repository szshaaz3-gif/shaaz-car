<?php
require_once __DIR__ . '/../config/database.php';
$pdo = getDBConnection();
echo "--- RECENT BOOKINGS ---\n";
$bookings = $pdo->query("SELECT id, booking_code, user_id, car_id, pickup_datetime, return_datetime, actual_return_date, booking_status, payment_status, total_amount FROM bookings ORDER BY id DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
print_r($bookings);

echo "\n--- RECENT TRIPS ---\n";
$trips = $pdo->query("SELECT * FROM trips ORDER BY id DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
print_r($trips);
