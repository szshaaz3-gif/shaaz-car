<?php
require_once __DIR__ . '/../config/database.php';
$pdo = getDBConnection();

// Update john snow's email
$stmt = $pdo->prepare("UPDATE users SET email = 'snow@gmail.com' WHERE email = 'snow@gl.com'");
$stmt->execute();
$rowsAffected = $stmt->rowCount();
echo "Updated {$rowsAffected} user(s) from snow@gl.com to snow@gmail.com\n";

// Also fix any other obvious typo emails for test records if needed
$pdo->exec("UPDATE users SET email = 'vicky1@gmail.com' WHERE email = 'vicky@gil.com'");
$pdo->exec("UPDATE users SET email = 'vicky@gmail.com' WHERE email = 'vicky@gmai.com'");

// Update notifications referencing snow@gl.com
$stmtNotif = $pdo->prepare("UPDATE notifications SET message = REPLACE(message, 'snow@gl.com', 'snow@gmail.com') WHERE message LIKE '%snow@gl.com%'");
$stmtNotif->execute();
echo "Updated notifications containing snow@gl.com\n";

// Print updated users
echo "\nUPDATED USERS:\n";
print_r($pdo->query("SELECT id, name, email, phone, driving_license_no, status FROM users ORDER BY id DESC")->fetchAll());
