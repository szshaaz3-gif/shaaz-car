<?php
require_once __DIR__ . '/../config/database.php';
$pdo = getDBConnection();
$cols = $pdo->query("SHOW COLUMNS FROM bookings")->fetchAll(PDO::FETCH_ASSOC);
foreach ($cols as $c) {
    echo "{$c['Field']} - {$c['Type']} - Default: {$c['Default']}\n";
}
