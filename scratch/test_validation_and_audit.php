<?php
/**
 * Automated Verification Suite for Validation, Security, Sanitization & Audit Trails
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

echo "========================================================\n";
echo "CAR RENTAL SYSTEM - AUTOMATED VERIFICATION TEST SUITE\n";
echo "========================================================\n\n";

$passCount = 0;
$failCount = 0;

function assertTest($description, $actual, $expected = true) {
    global $passCount, $failCount;
    if ($actual === $expected) {
        echo "[PASS] {$description}\n";
        $passCount++;
    } else {
        echo "[FAIL] {$description} (Expected: " . var_export($expected, true) . ", Got: " . var_export($actual, true) . ")\n";
        $failCount++;
    }
}

// ---------------------------------------------------------
// 1. PHONE NUMBER VALIDATION & NORMALIZATION
// ---------------------------------------------------------
echo "--- 1. Testing Phone Number Validation & Normalization ---\n";

$p1 = validate_and_normalize_phone('9876543210');
assertTest("Valid 10-digit Indian local number normalized to +91", $p1['valid'] && $p1['normalized'] === '+919876543210');

$p2 = validate_and_normalize_phone('09876543210');
assertTest("Valid 10-digit with leading 0 normalized to +91", $p2['valid'] && $p2['normalized'] === '+919876543210');

$p3 = validate_and_normalize_phone('+91 98765 43210');
assertTest("Valid spaced +91 format normalized cleanly", $p3['valid'] && $p3['normalized'] === '+919876543210');

$p4 = validate_and_normalize_phone('+14155552671');
assertTest("Valid E.164 International US number", $p4['valid'] && $p4['normalized'] === '+14155552671');

$p5 = validate_and_normalize_phone('+447911123456');
assertTest("Valid E.164 International UK number", $p5['valid'] && $p5['normalized'] === '+447911123456');

$p6 = validate_and_normalize_phone('9876abc210');
assertTest("Reject alphanumeric characters in phone", !$p6['valid']);

$p7 = validate_and_normalize_phone('12345');
assertTest("Reject too short phone number", !$p7['valid']);

$p8 = validate_and_normalize_phone('+91123456789012345678');
assertTest("Reject excessively long phone number", !$p8['valid']);

$p9 = validate_and_normalize_phone('1234567890');
assertTest("Reject 10-digit number starting with invalid digit 1", !$p9['valid']);

// ---------------------------------------------------------
// 2. DRIVING LICENSE VALIDATION
// ---------------------------------------------------------
echo "\n--- 2. Testing Driving License Validation (State, Year, Unique) ---\n";

$dl1 = validate_driving_license('KL01-2024-1234567');
assertTest("Valid Kerala structured license KL01-2024-1234567", $dl1['valid'] && $dl1['normalized'] === 'KL01-2024-1234567');

$dl2 = validate_driving_license('KA04 2022 7654321');
assertTest("Valid Karnataka spaced license normalized to standard hyphens", $dl2['valid'] && $dl2['normalized'] === 'KA04-2022-7654321');

$dl3 = validate_driving_license('MH122023123456');
assertTest("Valid Maharashtra unhyphenated license parsed & structured", $dl3['valid'] && $dl3['normalized'] === 'MH12-2023-123456');

$dl4 = validate_driving_license('ZZ01-2024-1234567');
assertTest("Reject non-existent state code ZZ", !$dl4['valid'] && stripos($dl4['error'], 'Invalid State Code') !== false);

$dl5 = validate_driving_license('KL01-1995-1234567');
assertTest("Reject unrealistic issue year 1995 (< 2000)", !$dl5['valid'] && strpos($dl5['error'], '2000') !== false);

$dl6 = validate_driving_license('KL01-2099-1234567');
assertTest("Reject future issue year 2099", !$dl6['valid']);

$dl7 = validate_driving_license('KL01-2024-12');
assertTest("Reject too short unique number (< 6 digits)", !$dl7['valid']);

$dl8 = validate_driving_license("<script>alert('xss')</script>");
assertTest("Reject malicious XSS script payload", !$dl8['valid']);

// ---------------------------------------------------------
// 3. RC NUMBER VALIDATION
// ---------------------------------------------------------
echo "\n--- 3. Testing RC Number Validation ---\n";

$rc1 = validate_rc_number('KL-07-CD-1234');
assertTest("Valid RC with hyphens normalized to KL07CD1234", $rc1['valid'] && $rc1['normalized'] === 'KL07CD1234');

$rc2 = validate_rc_number('KA01MJ4040');
assertTest("Valid Karnataka RC KA01MJ4040", $rc2['valid'] && $rc2['normalized'] === 'KA01MJ4040');

$rc3 = validate_rc_number('DL01A1234');
assertTest("Valid Delhi single-letter series RC DL01A1234", $rc3['valid'] && $rc3['normalized'] === 'DL01A1234');

$rc4 = validate_rc_number('XX01AB1234');
assertTest("Reject invalid state code in RC", !$rc4['valid']);

$rc5 = validate_rc_number('12345');
assertTest("Reject malformed RC number", !$rc5['valid']);

// ---------------------------------------------------------
// 4. POLLUTION CERTIFICATE (PUC) VALIDATION
// ---------------------------------------------------------
echo "\n--- 4. Testing PUC Certificate Validation ---\n";

$pucFutureDate = date('Y-m-d', strtotime('+1 year'));
$pucPastDate = date('Y-m-d', strtotime('-1 month'));

$puc1 = validate_puc_certificate('PUC1234567890', $pucFutureDate);
assertTest("Valid PUC with future expiry date", $puc1['valid'] && $puc1['normalized'] === 'PUC1234567890');

$puc2 = validate_puc_certificate('PUC1234567890', $pucPastDate);
assertTest("Reject expired PUC date", !$puc2['valid'] && strpos($puc2['error'], 'future') !== false);

$puc3 = validate_puc_certificate('PUC1', $pucFutureDate);
assertTest("Reject too short PUC certificate number (< 10 chars)", !$puc3['valid']);

$puc4 = validate_puc_certificate('PUC12345678901234567', $pucFutureDate);
assertTest("Reject too long PUC certificate number (> 15 chars)", !$puc4['valid']);

// ---------------------------------------------------------
// 5. INSURANCE POLICY VALIDATION
// ---------------------------------------------------------
echo "\n--- 5. Testing Insurance Policy Validation ---\n";

$insFutureDate = date('Y-m-d', strtotime('+2 years'));
$insPastDate = date('Y-m-d', strtotime('-1 day'));

$ins1 = validate_insurance_policy('POL12345678', 'HDFC ERGO General Insurance', $insFutureDate);
assertTest("Valid Insurance Policy (POL12345678) with approved insurer and future expiry", $ins1['valid'] && $ins1['insurer'] === 'HDFC ERGO');

$insValid2 = validate_insurance_policy('INS9876543210', 'Tata AIG General Insurance', $insFutureDate);
assertTest("Valid Insurance Policy format (INS9876543210)", $insValid2['valid']);

$insValid3 = validate_insurance_policy('HDFC12345678AB', 'ICICI Lombard General Insurance', $insFutureDate);
assertTest("Valid Insurance Policy format (HDFC12345678AB)", $insValid3['valid']);

$insInvalidSpecial = validate_insurance_policy('POL-1234-5678', 'HDFC ERGO General Insurance', $insFutureDate);
assertTest("Reject insurance policy containing hyphens or special chars", !$insInvalidSpecial['valid']);

$insInvalidSpaces = validate_insurance_policy('POL 12345678', 'HDFC ERGO General Insurance', $insFutureDate);
assertTest("Reject insurance policy containing spaces", !$insInvalidSpaces['valid']);

$ins2 = validate_insurance_policy('POL12345678', 'ICICI Lombard General Insurance', $insPastDate);
assertTest("Reject expired insurance policy", !$ins2['valid'] && strpos($ins2['error'], 'future') !== false);

$ins3 = validate_insurance_policy('POL12345678', 'Fake Unregulated Insurer Ltd', $insFutureDate);
assertTest("Reject unapproved insurer not in predefined list", !$ins3['valid'] && strpos($ins3['error'], 'approved') !== false);

$ins4 = validate_insurance_policy('POL123', 'Tata AIG General Insurance', $insFutureDate);
assertTest("Reject too short insurance policy number (< 8 chars)", !$ins4['valid']);

$ins5 = validate_insurance_policy('POL12345678901234567', 'Tata AIG General Insurance', $insFutureDate);
assertTest("Reject too long insurance policy number (> 16 chars)", !$ins5['valid']);

// ---------------------------------------------------------
// 6. AUDIT TRAIL LOGGING & RETRIEVAL
// ---------------------------------------------------------
echo "\n--- 6. Testing Audit Trail Logging & Database Storage ---\n";

$testAdminId = 1;
$testAction = 'system_verification_test';
$testTarget = 'test_suite';
$testTargetId = 99999;
$testDetails = "Automated test execution timestamp: " . date('Y-m-d H:i:s');

$logResult = log_audit_action($testAdminId, $testAction, $testTarget, $testTargetId, $testDetails);
assertTest("Successfully written audit log record to database", $logResult === true);

$recentLogs = get_audit_logs($testAction, null, 5, 0);
$foundTestLog = false;
foreach ($recentLogs as $l) {
    if ($l['action_type'] === $testAction && (int)$l['target_id'] === $testTargetId) {
        $foundTestLog = true;
        break;
    }
}
assertTest("Successfully retrieved audit log entry from database", $foundTestLog);

// Clean up test audit log
$pdo = getDBConnection();
$pdo->prepare("DELETE FROM audit_logs WHERE action_type = :act")->execute(['act' => $testAction]);

// ---------------------------------------------------------
// TEST SUMMARY
// ---------------------------------------------------------
echo "\n========================================================\n";
echo "TEST RESULTS: {$passCount} PASSED, {$failCount} FAILED\n";
echo "========================================================\n";

if ($failCount === 0) {
    echo "SUCCESS: All input validation, sanitization, document verification, and audit logging test cases passed flawlessly!\n";
} else {
    echo "WARNING: Some test cases failed. Please review the output above.\n";
}
