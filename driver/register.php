<?php
/**
 * ==========================================================
 * Car Rental System (CRS) - Driver Application & Registration Portal
 * ==========================================================
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

// Redirect if already logged in as driver
if (isLoggedIn() && getLoggedInRole() === 'driver') {
    redirect(url('driver/dashboard.php'));
}

$errors = [];
$name = '';
$email = '';
$phone = '';
$licenseNo = '';
$experience = '3';
$successMsg = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 1. Verify CSRF Token
    if (!validate_csrf_token()) {
        $errors[] = "Security session expired. Please refresh and try again.";
    } else {
        // 2. Extract & Sanitize Inputs
        $name        = trim(post('name', ''));
        $email       = trim(post('email', ''));
        $phone       = trim(post('phone', ''));
        $licenseNo   = trim(post('license_no', ''));
        $experience  = (int)post('experience_years', 1);
        $password    = $_POST['password'] ?? '';
        $confirmPwd  = $_POST['confirm_password'] ?? '';

        // 3. Validation
        if (empty($name)) {
            $errors[] = "Full name is required.";
        }

        // Email Validation & Normalization
        $emailCheck = validate_and_normalize_email($email);
        if (!$emailCheck['valid']) {
            $errors[] = $emailCheck['error'];
        } else {
            $email = $emailCheck['normalized'];
        }

        // Phone Validation & Normalization
        $phoneCheck = validate_and_normalize_phone($phone);
        if (!$phoneCheck['valid']) {
            $errors[] = $phoneCheck['error'];
        } else {
            $phone = $phoneCheck['normalized'];
        }

        // License Validation & Normalization
        $dlCheck = validate_driving_license($licenseNo);
        if (!$dlCheck['valid']) {
            $errors[] = $dlCheck['error'];
        } else {
            $licenseNo = $dlCheck['normalized'];
        }

        if ($experience < 0) {
            $errors[] = "Experience years cannot be negative.";
        }

        if (empty($password)) {
            $errors[] = "Password is required.";
        } elseif (strlen($password) < 6) {
            $errors[] = "Password must be at least 6 characters long.";
        }

        if ($password !== $confirmPwd) {
            $errors[] = "Passwords do not match.";
        }

        // 4. Duplicate Check & Database Insertion
        if (empty($errors)) {
            try {
                $pdo = getDBConnection();

                // Check duplicate email or commercial license
                $stmt = $pdo->prepare("SELECT id FROM drivers WHERE email = :email OR license_no = :license LIMIT 1");
                $stmt->execute(['email' => $email, 'license' => $licenseNo]);
                if ($stmt->fetch()) {
                    $errors[] = "A driver account with this Email or Commercial License already exists. If you previously registered, please sign in.";
                } else {
                    $passwordHash = password_hash($password, PASSWORD_BCRYPT);

                    $insertStmt = $pdo->prepare("
                        INSERT INTO drivers (name, email, phone, license_no, experience_years, status, password_hash, rating)
                        VALUES (:name, :email, :phone, :license_no, :experience_years, 'pending_approval', :password_hash, 5.00)
                    ");

                    $insertStmt->execute([
                        'name'             => $name,
                        'email'            => $email,
                        'phone'            => $phone,
                        'license_no'       => $licenseNo,
                        'experience_years' => $experience,
                        'password_hash'    => $passwordHash
                    ]);

                    redirect(
                        url('driver/login.php'),
                        "Application submitted successfully! Your driver profile has been registered and is pending verification & approval by the administrator.",
                        'success'
                    );
                }
            } catch (PDOException $e) {
                error_log("Driver registration error: " . $e->getMessage());
                $errors[] = "A database error occurred during registration. Please try again.";
            }
        }
    }
}

$pageTitle = "Apply as Chauffeur / Driver Registration";
include __DIR__ . '/../includes/header.php';
?>

<div class="auth-wrapper" style="max-width: 600px; margin: 40px auto 80px auto;">
    <div class="glass-card">
        <div style="text-align: center; margin-bottom: 24px;">
            <div class="brand-logo-icon" style="margin: 0 auto 16px auto; width: 50px; height: 50px; font-size: 22px; background: rgba(16, 185, 129, 0.15); color: #34d399; border-color: rgba(16, 185, 129, 0.3);">
                <i class="fa-solid fa-id-card"></i>
            </div>
            <h2 style="font-size: 24px;">Chauffeur &amp; Driver Application</h2>
            <p style="color: var(--text-secondary); font-size: 14px; margin-top: 4px;">Join Drivemate's verified professional chauffeur network.</p>
        </div>

        <div style="background: rgba(245, 158, 11, 0.08); border: 1px dashed rgba(245, 158, 11, 0.3); border-radius: 10px; padding: 12px 16px; margin-bottom: 20px; font-size: 13px; display: flex; gap: 10px; align-items: center;">
            <i class="fa-solid fa-shield-halved" style="font-size: 20px; color: #fbbf24;"></i>
            <div style="color: var(--text-secondary);">
                <strong style="color: #fbbf24;">Verification Notice:</strong> Driver accounts undergo administrative background &amp; license review before activation.
            </div>
        </div>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger" style="margin-bottom: 20px;">
                <i class="fa-solid fa-circle-exclamation" style="font-size: 18px; margin-top: 2px;"></i>
                <div>
                    <?php foreach ($errors as $err): ?>
                        <div><?= e($err) ?></div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <form method="POST" action="register.php" autocomplete="off">
            <?= csrf_field() ?>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="name">Full Name <span class="req">*</span></label>
                    <input type="text" id="name" name="name" class="form-control" placeholder="e.g. Ramesh Patel" value="<?= e($name) ?>" required autofocus>
                </div>
                <div class="form-group">
                    <label class="form-label" for="email">
                        <span>Email Address <span class="req">*</span></span>
                    </label>
                    <input type="email" id="email" name="email" class="form-control" placeholder="example@gmail.com" value="<?= e($email) ?>" required>
                    <small class="form-text-helper">Enter a valid email address, e.g. example@gmail.com</small>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="phone">Phone Number <span class="req">*</span></label>
                    <input type="tel" id="phone" name="phone" class="form-control" placeholder="+919876543210 or 9876543210" pattern="^\+?[0-9\s\-\.\(\)]{10,18}$" value="<?= e($phone) ?>" required>
                    <small style="font-size: 11px; color: var(--text-muted); display: block; margin-top: 3px;">Digits only (e.g. 9876543210 or +919876543210)</small>
                </div>
                <div class="form-group">
                    <label class="form-label" for="license_no">Commercial License No <span class="req">*</span></label>
                    <input type="text" id="license_no" name="license_no" class="form-control" placeholder="KL01-2026-1234567" pattern="^[A-Za-z]{2}[0-9]{2}[-\s]?[0-9]{4}[-\s]?[0-9]{6,8}$" style="text-transform: uppercase;" value="<?= e($licenseNo) ?>" required>
                    <small style="font-size: 11px; color: var(--text-muted); display: block; margin-top: 3px;">Format: [State Code]-[RTO Code]-[Year]-[Unique Number] (e.g. KL01-2026-1234567)</small>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" for="experience_years">Commercial Driving Experience (Years) <span class="req">*</span></label>
                <input type="number" id="experience_years" name="experience_years" class="form-control" min="0" max="50" value="<?= e((string)$experience) ?>" required>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="password">Create Password <span class="req">*</span></label>
                    <input type="password" id="password" name="password" class="form-control" placeholder="Min. 6 characters" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="confirm_password">Confirm Password <span class="req">*</span></label>
                    <input type="password" id="confirm_password" name="confirm_password" class="form-control" placeholder="Re-enter password" required>
                </div>
            </div>

            <button type="submit" class="btn btn-primary" style="width: 100%; margin-top: 10px; background: linear-gradient(135deg, #10b981, #059669); box-shadow: 0 4px 14px rgba(16, 185, 129, 0.3);">
                <i class="fa-solid fa-paper-plane"></i> Submit Driver Application
            </button>
        </form>

        <div style="text-align: center; margin-top: 24px; font-size: 13px; color: var(--text-secondary);">
            Already have an approved driver account? 
            <a href="<?= url('driver/login.php') ?>" style="color: #34d399; font-weight: 600;">Sign in here</a>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
