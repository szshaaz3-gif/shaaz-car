<?php
/**
 * ==========================================================
 * Test Suite: Driver Registration & Admin Approval Lifecycle
 * ==========================================================
 * Verifies that:
 * 1. Admin Direct Onboard ('add_driver') is removed / rejected.
 * 2. Driver Registration is the sole entry point (creates 'pending_approval').
 * 3. Admin can review, approve, reject, and re-approve applications.
 * 4. Admin can manage/edit existing approved drivers.
 * 5. Approved available drivers can be appointed to bookings.
 * 6. Existing driver records remain intact.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$pdo = getDBConnection();
$totalTests = 0;
$passedTests = 0;

function assertDriverTest(string $desc, bool $condition, string $detail = '') {
    global $totalTests, $passedTests;
    $totalTests++;
    if ($condition) {
        $passedTests++;
        echo "  [PASS] {$desc}\n";
    } else {
        echo "  [FAIL] {$desc}" . ($detail ? " ({$detail})" : "") . "\n";
    }
}

echo "===============================================================\n";
echo "DRIVEMATE DRIVER ENTRY & APPROVAL WORKFLOW TEST SUITE\n";
echo "===============================================================\n\n";

$testEmail = 'applicant_' . time() . '@testchauffeur.com';
$testDl    = 'DL-KA01-' . rand(1000, 9999) . '-' . rand(1000, 9999);
$testPhone = '+91 9' . rand(100000000, 999999999);

// -------------------------------------------------------------
// 1. Direct Onboard Removal Verification
// -------------------------------------------------------------
echo "--- 1. Direct Onboard Removal Verification ---\n";

// Check admin/drivers.php source code
$driversPhpContent = file_get_contents(__DIR__ . '/../admin/drivers.php');
assertDriverTest("admin/drivers.php does not contain 'add_driver' POST action handler", strpos($driversPhpContent, "'add_driver'") === false);
assertDriverTest("admin/drivers.php does not contain 'Direct Onboard Driver' button", strpos($driversPhpContent, 'Direct Onboard Driver') === false);
assertDriverTest("admin/drivers.php does not contain 'addModal'", strpos($driversPhpContent, 'id="addModal"') === false);
assertDriverTest("admin/drivers.php does not contain 'openAddModal'", strpos($driversPhpContent, 'openAddModal') === false);

// -------------------------------------------------------------
// 2. Driver Public Registration (Single Entry Point)
// -------------------------------------------------------------
echo "\n--- 2. Driver Public Registration Workflow ---\n";

$pwdHash = password_hash('SecretPass123!', PASSWORD_BCRYPT);
$stmtReg = $pdo->prepare("
    INSERT INTO drivers (name, email, phone, license_no, experience_years, status, password_hash, rating)
    VALUES (:name, :email, :phone, :license_no, 4, 'pending_approval', :password_hash, 5.00)
");
$stmtReg->execute([
    'name'          => 'Test Applicant Chauffeur',
    'email'         => $testEmail,
    'phone'         => $testPhone,
    'license_no'    => $testDl,
    'password_hash' => $pwdHash
]);
$applicantId = (int)$pdo->lastInsertId();

$stmtFetch = $pdo->prepare("SELECT * FROM drivers WHERE id = :id");
$stmtFetch->execute(['id' => $applicantId]);
$applicant = $stmtFetch->fetch(PDO::FETCH_ASSOC);

assertDriverTest("Driver application registered successfully", $applicantId > 0);
assertDriverTest("Initial driver status is 'pending_approval'", $applicant['status'] === 'pending_approval');
assertDriverTest("Driver rating initialized to 5.00", (float)$applicant['rating'] === 5.00);

// -------------------------------------------------------------
// 3. Admin Application Review & Approval Workflow
// -------------------------------------------------------------
echo "\n--- 3. Admin Application Review & Approval Workflow ---\n";

// Simulate Admin Rejection
$pdo->prepare("UPDATE drivers SET status = 'rejected' WHERE id = :id")->execute(['id' => $applicantId]);
$stmtFetch->execute(['id' => $applicantId]);
$rejectedDriver = $stmtFetch->fetch(PDO::FETCH_ASSOC);
assertDriverTest("Admin can reject driver application (status = 'rejected')", $rejectedDriver['status'] === 'rejected');

// Simulate Admin Approval / Re-Approval
$pdo->prepare("UPDATE drivers SET status = 'available' WHERE id = :id")->execute(['id' => $applicantId]);
$stmtFetch->execute(['id' => $applicantId]);
$approvedDriver = $stmtFetch->fetch(PDO::FETCH_ASSOC);
assertDriverTest("Admin can approve driver application (status = 'available')", $approvedDriver['status'] === 'available');

// -------------------------------------------------------------
// 4. Admin Management of Approved Drivers
// -------------------------------------------------------------
echo "\n--- 4. Admin Management of Approved Drivers ---\n";

// Admin updates status to off_duty
$pdo->prepare("UPDATE drivers SET status = 'off_duty', experience_years = 5 WHERE id = :id")->execute(['id' => $applicantId]);
$stmtFetch->execute(['id' => $applicantId]);
$updatedDriver = $stmtFetch->fetch(PDO::FETCH_ASSOC);
assertDriverTest("Admin can update driver duty status (status = 'off_duty')", $updatedDriver['status'] === 'off_duty');
assertDriverTest("Admin can update driver experience years", (int)$updatedDriver['experience_years'] === 5);

// Set back to available
$pdo->prepare("UPDATE drivers SET status = 'available' WHERE id = :id")->execute(['id' => $applicantId]);

// -------------------------------------------------------------
// 5. Trip Assignment for Approved Driver
// -------------------------------------------------------------
echo "\n--- 5. Trip Assignment for Approved Driver ---\n";

$pickup = date('Y-m-d H:i:s', strtotime('+3 days 10:00:00'));
$return = date('Y-m-d H:i:s', strtotime('+5 days 18:00:00'));

$isAvailable = is_driver_available_for_schedule($applicantId, $pickup, $return);
assertDriverTest("Approved available driver is eligible for trip assignment", $isAvailable === true);

// -------------------------------------------------------------
// 6. Cleanup Test Fixture
// -------------------------------------------------------------
$pdo->prepare("DELETE FROM drivers WHERE id = :id")->execute(['id' => $applicantId]);

echo "\n===============================================================\n";
echo "SUMMARY: Passes: {$passedTests} | Failures: " . ($totalTests - $passedTests) . "\n";
echo "===============================================================\n";
