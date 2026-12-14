<?php
require_once __DIR__ . '/../config/database.php';
$pdo = getDBConnection();
print_r($pdo->query('SELECT id, booking_code, user_id, car_id, pickup_datetime, return_datetime, booking_status FROM bookings WHERE car_id = 6')->fetchAll(PDO::FETCH_ASSOC));
