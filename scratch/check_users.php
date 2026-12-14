<?php
require_once __DIR__ . '/../config/database.php';
$pdo = getDBConnection();
echo "USERS:\n";
print_r($pdo->query("SELECT id, name, email, phone, driving_license_no, status FROM users ORDER BY id DESC")->fetchAll());
echo "\nNOTIFICATIONS:\n";
print_r($pdo->query("SELECT id, message, notification_type, created_at FROM notifications ORDER BY id DESC LIMIT 5")->fetchAll());
