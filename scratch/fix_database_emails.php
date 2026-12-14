<?php
require_once __DIR__ . '/../config/database.php';
$pdo = getDBConnection();

// Fix users with typo emails
$fixes = [
    'snow@gl.com'   => 'snow@gmail.com',
    'vicky@gil.com'  => 'vicky1@gmail.com',
    'vicky@gmai.com' => 'vicky@gmail.com',
    'kim@g.com'      => 'kim@gmail.com'
];

foreach ($fixes as $bad => $good) {
    // 1. Update users
    $stmtU = $pdo->prepare("UPDATE users SET email = :good WHERE email = :bad");
    $stmtU->execute(['good' => $good, 'bad' => $bad]);
    if ($stmtU->rowCount() > 0) {
        echo "Updated {$stmtU->rowCount()} user record(s): {$bad} -> {$good}\n";
    }

    // 2. Update drivers
    $stmtD = $pdo->prepare("UPDATE drivers SET email = :good WHERE email = :bad");
    $stmtD->execute(['good' => $good, 'bad' => $bad]);
    if ($stmtD->rowCount() > 0) {
        echo "Updated {$stmtD->rowCount()} driver record(s): {$bad} -> {$good}\n";
    }

    // 3. Update notifications
    $stmtN = $pdo->prepare("UPDATE notifications SET message = REPLACE(message, :bad, :good) WHERE message LIKE :likeBad");
    $stmtN->execute(['good' => $good, 'bad' => $bad, 'likeBad' => "%{$bad}%"]);
    if ($stmtN->rowCount() > 0) {
        echo "Updated {$stmtN->rowCount()} notification(s) containing: {$bad} -> {$good}\n";
    }

    // 4. Update contact messages
    $stmtC = $pdo->prepare("UPDATE contact_messages SET email = :good WHERE email = :bad");
    $stmtC->execute(['good' => $good, 'bad' => $bad]);
    if ($stmtC->rowCount() > 0) {
        echo "Updated {$stmtC->rowCount()} contact message(s): {$bad} -> {$good}\n";
    }
}

echo "\n--- CURRENT USERS IN DB ---\n";
print_r($pdo->query("SELECT id, name, email, phone, driving_license_no, status FROM users ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC));

echo "\n--- RECENT NOTIFICATIONS IN DB ---\n";
print_r($pdo->query("SELECT id, notification_type, message, is_read, created_at FROM notifications ORDER BY id DESC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC));
