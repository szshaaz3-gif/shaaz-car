
<?php
/**
 * ==========================================================
 * Car Rental System (CRS) - Customer Profile & Account Management
 * ==========================================================
 * Allows logged-in customers to view and edit personal information,
 * update driving license details, manage addresses, and change passwords.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireCustomer();

$pdo = getDBConnection();
$userId = getLoggedInId();
$message = null;
$error = null;

// Handle Profile Updates & Password Changes
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf_token()) {
        $error = "Security session expired. Please refresh the page and try again.";
    } else {
        $action = post('action', 'update_profile');

        // 1. UPDATE PERSONAL DETAILS
        if ($action === 'update_profile') {
            $name             = trim(post('name', ''));
            $email            = trim(post('email', ''));
            $phone            = trim(post('phone', ''));
            $drivingLicenseNo = trim(post('driving_license_no', ''));
            $address          = trim(post('address', ''));

            // Validations
            $emailCheck = validate_and_normalize_email($email);
            if (empty($name) || empty($email) || empty($phone)) {
                $error = "Name, Email, and Phone Number are required fields.";
            } elseif (!$emailCheck['valid']) {
                $error = $emailCheck['error'];
            } else {
                $email = $emailCheck['normalized'];
                // Phone Validation & Normalization
                $phoneCheck = validate_and_normalize_phone($phone);
                if (!$phoneCheck['valid']) {
                    $error = $phoneCheck['error'];
                } else {
                    $phone = $phoneCheck['normalized'];

                    // Driving License Validation & Normalization (if provided)
                    if (!empty($drivingLicenseNo)) {
                        $dlCheck = validate_driving_license($drivingLicenseNo);
                        if (!$dlCheck['valid']) {
                            $error = $dlCheck['error'];
                        } else {
                            $drivingLicenseNo = $dlCheck['normalized'];
                        }
                    }

                    if (!$error) {
                        // Check if email is already taken by another user
                        $stmtCheck = $pdo->prepare("SELECT id FROM users WHERE email = :email AND id != :id LIMIT 1");
                        $stmtCheck->execute(['email' => $email, 'id' => $userId]);
                        if ($stmtCheck->fetch()) {
                            $error = "The email address '{$email}' is already registered with another account.";
                        } else {
                            try {
                                $stmtUpd = $pdo->prepare("
                                    UPDATE users 
                                    SET name = :name, email = :email, phone = :phone, 
                                        driving_license_no = :driving_license_no, address = :address
                                    WHERE id = :id
                                ");
                                $stmtUpd->execute([
                                    'name'               => $name,
                                    'email'              => $email,
                                    'phone'              => $phone,
                                    'driving_license_no' => $drivingLicenseNo,
                                    'address'            => $address,
                                    'id'                 => $userId
                                ]);

                                // Synchronize session values
                                $_SESSION['user_name']  = $name;
                                $_SESSION['user_email'] = $email;
                                $_SESSION['user_phone'] = $phone;

                                $message = "Profile details successfully updated!";
                            } catch (Exception $e) {
                                error_log("Profile update error: " . $e->getMessage());
                                $error = "An error occurred while updating your profile. Please try again.";
                            }
                        }
                    }
                }
            }
        }

        // 2. CHANGE ACCOUNT PASSWORD
        elseif ($action === 'change_password') {
            $currentPassword = $_POST['current_password'] ?? '';
            $newPassword     = $_POST['new_password'] ?? '';
            $confirmPassword = $_POST['confirm_password'] ?? '';

            if (empty($currentPassword) || empty($newPassword) || empty($confirmPassword)) {
                $error = "Please fill in all password fields.";
            } elseif (strlen($newPassword) < 6) {
                $error = "New password must be at least 6 characters in length.";
            } elseif ($newPassword !== $confirmPassword) {
                $error = "The new password and confirmation password do not match.";
            } else {
                // Verify current password
                $stmtUser = $pdo->prepare("SELECT password_hash FROM users WHERE id = :id LIMIT 1");
                $stmtUser->execute(['id' => $userId]);
                $userData = $stmtUser->fetch();

                if (!$userData || !password_verify($currentPassword, $userData['password_hash'])) {
                    $error = "Incorrect current password. Please check and try again.";
                } else {
                    try {
                        $newHash = password_hash($newPassword, PASSWORD_BCRYPT);
                        $stmtPass = $pdo->prepare("UPDATE users SET password_hash = :hash WHERE id = :id");
                        $stmtPass->execute(['hash' => $newHash, 'id' => $userId]);

                        $message = "Your password has been changed successfully!";
                    } catch (Exception $e) {
                        error_log("Password update error: " . $e->getMessage());
                        $error = "Failed to update password. Please try again.";
                    }
                }
            }
        }
    }
}

// Fetch fresh user profile
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = :id LIMIT 1");
$stmt->execute(['id' => $userId]);
$user = $stmt->fetch();

// Fetch summary stats for user
$totalBookings     = (int)$pdo->query("SELECT COUNT(*) FROM bookings WHERE user_id = {$userId}")->fetchColumn();
$completedBookings = (int)$pdo->query("SELECT COUNT(*) FROM bookings WHERE user_id = {$userId} AND (booking_status IN ('completed', 'returned') OR actual_return_date IS NOT NULL)")->fetchColumn();

$pageTitle = "My Profile & Account Settings";
include __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-header">
    <div class="dashboard-title">
        <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 4px;">
            <span class="badge badge-info"><i class="fa-solid fa-user-gear"></i> Account Management</span>
            <span class="badge badge-success"><i class="fa-solid fa-circle-check"></i> Verified Member</span>
        </div>
        <h1>My Customer Profile</h1>
        <p>View and update your personal contact info, driving license credentials, and account security.</p>
    </div>
</div>

<?php if ($message): ?>
    <div class="alert alert-success" style="margin-bottom: 24px;">
        <i class="fa-solid fa-circle-check" style="font-size: 20px;"></i>
        <div><?= e($message) ?></div>
    </div>
<?php endif; ?>

<?php if ($error): ?>
    <div class="alert alert-danger" style="margin-bottom: 24px;">
        <i class="fa-solid fa-circle-exclamation" style="font-size: 20px;"></i>
        <div><?= e($error) ?></div>
    </div>
<?php endif; ?>

<div style="display: grid; grid-template-columns: 320px 1fr; gap: 24px; align-items: start;">
    <!-- Left Column: User Card -->
    <div class="glass-card" style="text-align: center; padding: 30px 20px;">
        <div style="width: 80px; height: 80px; border-radius: 50%; background: linear-gradient(135deg, var(--primary), #6366f1); color: #fff; font-size: 32px; font-weight: 700; display: flex; align-items: center; justify-content: center; margin: 0 auto 16px auto; box-shadow: 0 8px 20px rgba(99, 102, 241, 0.3);">
            <?= strtoupper(substr($user['name'], 0, 1)) ?>
        </div>
        <h3 style="font-size: 20px; margin-bottom: 4px;"><?= e($user['name']) ?></h3>
        <p style="color: var(--text-secondary); font-size: 13px; margin-bottom: 16px;"><?= e($user['email']) ?></p>
        
        <div style="display: inline-block; margin-bottom: 20px;">
            <?= render_status_badge($user['status']) ?>
        </div>

        <div style="border-top: 1px solid var(--border-color); padding-top: 16px; text-align: left; font-size: 13px;">
            <div style="display: flex; justify-content: space-between; margin-bottom: 10px;">
                <span style="color: var(--text-muted);">Phone:</span>
                <span style="font-family: monospace; font-weight: 600;"><?= e($user['phone']) ?></span>
            </div>
            <div style="display: flex; justify-content: space-between; margin-bottom: 10px;">
                <span style="color: var(--text-muted);">License:</span>
                <span style="font-family: monospace; font-weight: 600; color: #38bdf8;"><?= e($user['driving_license_no'] ?: 'Not Added') ?></span>
            </div>
            
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-top: 20px; text-align: center;">
                <div style="background: rgba(255, 255, 255, 0.03); padding: 12px; border-radius: 8px;">
                    <div style="font-size: 18px; font-weight: 700; color: #38bdf8;"><?= $totalBookings ?></div>
                    <div style="font-size: 11px; color: var(--text-muted); text-transform: uppercase;">Total Trips</div>
                </div>
                <div style="background: rgba(255, 255, 255, 0.03); padding: 12px; border-radius: 8px;">
                    <div style="font-size: 18px; font-weight: 700; color: #34d399;"><?= $completedBookings ?></div>
                    <div style="font-size: 11px; color: var(--text-muted); text-transform: uppercase;">Completed</div>
                </div>
            </div>

            <div style="margin-top: 20px; font-size: 12px; color: var(--text-muted); text-align: center;">
                Member since <?= format_date($user['created_at']) ?>
            </div>
        </div>
    </div>

    <!-- Right Column: Profile Edit & Password Forms -->
    <div>
        <!-- 1. Edit Personal Info -->
        <div class="glass-card" style="margin-bottom: 30px;">
            <div style="display: flex; align-items: center; justify-content: space-between; border-bottom: 1px solid var(--border-color); padding-bottom: 16px; margin-bottom: 20px;">
                <h3 style="font-size: 18px; display: flex; align-items: center; gap: 8px;">
                    <i class="fa-solid fa-user-pen" style="color: var(--primary);"></i> Personal &amp; Driving Details
                </h3>
                <span class="badge badge-primary">Editable</span>
            </div>

            <form method="POST" action="profile.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_profile">

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                    <div class="form-group">
                        <label class="form-label" for="prof_name">Full Name <span style="color: #f87171;">*</span></label>
                        <input type="text" id="prof_name" name="name" class="form-control" value="<?= e($user['name']) ?>" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="prof_email">Email Address <span style="color: #f87171;">*</span></label>
                        <input type="email" id="prof_email" name="email" class="form-control" value="<?= e($user['email']) ?>" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="prof_phone">Phone Number <span style="color: #f87171;">*</span></label>
                        <input type="tel" id="prof_phone" name="phone" class="form-control" placeholder="+919876543210 or 9876543210" pattern="^\+?[0-9\s\-\.\(\)]{10,18}$" value="<?= e($user['phone']) ?>" required>
                        <small style="font-size: 11px; color: var(--text-muted); display: block; margin-top: 3px;">Digits only (e.g. 9876543210 or +919876543210)</small>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="prof_license">Driving License Number</label>
                        <input type="text" id="prof_license" name="driving_license_no" class="form-control" placeholder="e.g. KL01-2026-1234567" pattern="^[A-Za-z]{2}[0-9]{2}[-\s]?[0-9]{4}[-\s]?[0-9]{6,8}$" style="text-transform: uppercase;" value="<?= e($user['driving_license_no'] ?? '') ?>">
                        <small style="font-size: 11px; color: var(--text-muted); display: block; margin-top: 3px;">Format: [State Code]-[RTO Code]-[Year]-[Unique Number] (e.g. KL01-2026-1234567)</small>
                    </div>
                </div>

                <div class="form-group" style="margin-top: 8px;">
                    <label class="form-label" for="prof_address">Residential Address</label>
                    <textarea id="prof_address" name="address" class="form-control" rows="2" placeholder="Street, Flat/Building, City, State, Pincode"><?= e($user['address'] ?? '') ?></textarea>
                </div>

                <div style="text-align: right; margin-top: 16px;">
                    <button type="submit" class="btn btn-primary">
                        <i class="fa-solid fa-floppy-disk"></i> Save Profile Changes
                    </button>
                </div>
            </form>
        </div>

        <!-- 2. Security & Password Update -->
        <div class="glass-card">
            <div style="display: flex; align-items: center; justify-content: space-between; border-bottom: 1px solid var(--border-color); padding-bottom: 16px; margin-bottom: 20px;">
                <h3 style="font-size: 18px; display: flex; align-items: center; gap: 8px;">
                    <i class="fa-solid fa-key" style="color: #fbbf24;"></i> Change Password
                </h3>
                <span class="badge badge-warning"><i class="fa-solid fa-lock"></i> Security</span>
            </div>

            <form method="POST" action="profile.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="change_password">

                <div class="form-group">
                    <label class="form-label" for="current_password">Current Password <span style="color: #f87171;">*</span></label>
                    <input type="password" id="current_password" name="current_password" class="form-control" placeholder="Enter your current password" required>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                    <div class="form-group">
                        <label class="form-label" for="new_password">New Password <span style="color: #f87171;">*</span></label>
                        <input type="password" id="new_password" name="new_password" class="form-control" placeholder="Min. 6 characters" minlength="6" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="confirm_password">Confirm New Password <span style="color: #f87171;">*</span></label>
                        <input type="password" id="confirm_password" name="confirm_password" class="form-control" placeholder="Repeat new password" minlength="6" required>
                    </div>
                </div>

                <div style="text-align: right; margin-top: 16px;">
                    <button type="submit" class="btn btn-secondary" style="border-color: rgba(245, 158, 11, 0.4); color: #fbbf24;">
                        <i class="fa-solid fa-shield-halved"></i> Update Password
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
