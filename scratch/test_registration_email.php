<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

// Test validating invalid email like snow@gl.com
$email = 'snow@gl.com';
$emailCheck = validate_and_normalize_email($email);
echo "Result for '{$email}':\n";
echo "Valid: " . ($emailCheck['valid'] ? 'YES' : 'NO') . "\n";
echo "Error: " . ($emailCheck['error'] ?? 'None') . "\n\n";

$emailValid = 'john.snow@gmail.com';
$emailCheck2 = validate_and_normalize_email($emailValid);
echo "Result for '{$emailValid}':\n";
echo "Valid: " . ($emailCheck2['valid'] ? 'YES' : 'NO') . "\n";
echo "Normalized: " . $emailCheck2['normalized'] . "\n";
