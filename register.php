<?php
/**
 * ==========================================================
 * Car Rental System (CRS) - Customer Registration
 * ==========================================================
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

// Redirect if already logged in as customer
if (isLoggedIn() && getLoggedInRole() === 'customer') {
    redirect(url('customer/dashboard.php'));
}

$errors = [];
$fieldErrors = [];
$name = '';
$email = '';
$phone = '';
$address = '';
$licenseNo = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 1. Verify CSRF Token
    if (!validate_csrf_token()) {
        $errors[] = "Security session expired. Please refresh and try again.";
    }

    // 2. Extract & Sanitize Inputs
    $name       = post('name', '');
    $email      = post('email', '');
    $phone      = post('phone', '');
    $address    = post('address', '');
    $licenseNo  = post('driving_license_no', '');
    $password   = $_POST['password'] ?? '';
    $confirmPwd = $_POST['confirm_password'] ?? '';

    // 3. Validation
    if (empty($name)) {
        $fieldErrors['name'] = "Full name is required.";
    }

    // Email Validation & Normalization
    $emailCheck = validate_and_normalize_email($email);
    if (!$emailCheck['valid']) {
        $fieldErrors['email'] = $emailCheck['error'];
    } else {
        $email = $emailCheck['normalized'];
    }

    // Phone Validation & Normalization
    $phoneCheck = validate_and_normalize_phone($phone);
    if (!$phoneCheck['valid']) {
        $fieldErrors['phone'] = $phoneCheck['error'];
    } else {
        $phone = $phoneCheck['normalized'];
    }

    // Driving License Validation & Normalization
    $dlCheck = validate_driving_license($licenseNo);
    if (!$dlCheck['valid']) {
        $fieldErrors['driving_license_no'] = $dlCheck['error'];
    } else {
        $licenseNo = $dlCheck['normalized'];
    }

    if (empty($password)) {
        $fieldErrors['password'] = "Password is required.";
    } elseif (strlen($password) < 6) {
        $fieldErrors['password'] = "Password must be at least 6 characters long.";
    }

    if ($password !== $confirmPwd) {
        $fieldErrors['confirm_password'] = "Passwords do not match.";
    }

    $errors = array_merge($errors, array_values($fieldErrors));

    // 4. Duplicate Check & Database Insertion
    if (empty($errors)) {
        try {
            $pdo = getDBConnection();

            // Check if email already registered
            $stmt = $pdo->prepare("SELECT id FROM users WHERE email = :email LIMIT 1");
            $stmt->execute(['email' => $email]);
            if ($stmt->fetch()) {
                $fieldErrors['email'] = "An account with this email address already exists. Please login instead.";
                $errors[] = $fieldErrors['email'];
            } else {
                // Securely Hash Password
                $passwordHash = password_hash($password, PASSWORD_BCRYPT);

                $insertStmt = $pdo->prepare("
                    INSERT INTO users (name, email, phone, address, driving_license_no, password_hash, status)
                    VALUES (:name, :email, :phone, :address, :license_no, :password_hash, 'pending')
                ");

                $insertStmt->execute([
                    'name'          => $name,
                    'email'         => $email,
                    'phone'         => $phone,
                    'address'       => $address,
                    'license_no'    => $licenseNo,
                    'password_hash' => $passwordHash
                ]);

                $newUserId = (int)$pdo->lastInsertId();

                // Create persistent Admin Notification
                create_notification(
                    null, 
                    "New customer registration: " . $name . " (" . $email . ", " . $phone . ") with License " . $licenseNo . " has registered and is awaiting approval.", 
                    "customer_registration"
                );

                redirect(url('login.php'), 'Registration submitted successfully! Your account is waiting for admin approval before you can log in.', 'info');
            }
        } catch (PDOException $e) {
            error_log("Registration error: " . $e->getMessage());
            $errors[] = "A database error occurred during registration. Please try again later.";
        }
    }
}

$pageTitle = "Create Customer Account";
include __DIR__ . '/includes/header.php';
?>

<div class="auth-wrapper">
    <div class="glass-card">
        <div style="text-align: center; margin-bottom: 24px;">
            <div class="brand-logo-icon" style="margin: 0 auto 16px auto; width: 50px; height: 50px; font-size: 22px;">
                <i class="fa-solid fa-user-plus"></i>
            </div>
            <h2 style="font-size: 24px;">Customer Registration</h2>
            <p style="color: var(--text-secondary); font-size: 14px; margin-top: 4px;">Join Drivemate Car Rental to explore and reserve luxury vehicles.</p>
        </div>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger" style="margin-bottom: 20px;">
                <i class="fa-solid fa-circle-exclamation" style="font-size: 18px; margin-top: 2px;"></i>
                <div>
                    <ul style="margin: 0; padding-left: 18px;">
                        <?php foreach (array_unique($errors) as $error): ?>
                            <li><?= e($error) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        <?php endif; ?>

        <form method="POST" action="register.php" autocomplete="off" id="registrationForm">
            <?= csrf_field() ?>

            <div class="form-group">
                <label class="form-label" for="name">
                    <span>Full Name <span class="req">*</span></span>
                </label>
                <input type="text" id="name" name="name" class="form-control" placeholder="e.g. John Doe" value="<?= e($name) ?>" required>
            </div>

            <div class="form-row">
                <!-- Improved Email Address Section -->
                <div class="form-group">
                    <label class="form-label" for="email">
                        <span>Email Address <span class="req">*</span></span>
                    </label>
                    <div style="position: relative; width: 100%;">
                        <input 
                            type="email" 
                            id="email" 
                            name="email" 
                            class="form-control <?= !empty($fieldErrors['email']) ? 'is-invalid' : '' ?>" 
                            placeholder="example@gmail.com" 
                            value="<?= e($email) ?>" 
                            required 
                            autocomplete="email"
                            style="padding-right: 38px;"
                        >
                        <div id="email_icon_wrap" style="position: absolute; right: 14px; top: 50%; transform: translateY(-50%); pointer-events: none; display: flex; align-items: center;">
                            <i id="email_status_icon" class="fa-solid fa-circle-check" style="color: #10b981; font-size: 15px; display: none;"></i>
                        </div>
                    </div>
                    
                    <small id="email_helper" class="form-text-helper" style="<?= !empty($fieldErrors['email']) ? 'display: none;' : '' ?>">
                        Enter a valid email address, e.g. example@gmail.com
                    </small>
                    
                    <div id="email_error" class="field-error-feedback" style="<?= empty($fieldErrors['email']) ? 'display: none;' : '' ?>">
                        <i class="fa-solid fa-circle-exclamation" style="margin-top: 2px; flex-shrink: 0;"></i>
                        <span id="email_error_text"><?= e($fieldErrors['email'] ?? 'Please enter a valid email address.') ?></span>
                    </div>
                    
                    <div id="email_success" class="field-success-feedback" style="display: none;">
                        <i class="fa-solid fa-circle-check" style="flex-shrink: 0;"></i>
                        <span>Valid email address</span>
                    </div>
                </div>

                <!-- Phone Number Section -->
                <div class="form-group">
                    <label class="form-label" for="phone">
                        <span>Phone Number <span class="req">*</span></span>
                    </label>
                    <input type="tel" id="phone" name="phone" class="form-control" placeholder="+919876543210 or 9876543210" pattern="^\+?[0-9\s\-\.\(\)]{10,18}$" title="Enter 10-digit local number or international number with country code (+XX)" value="<?= e($phone) ?>" required>
                    <small class="form-text-helper">Digits only (e.g. 9876543210 or +919876543210)</small>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" for="driving_license_no">
                    <span>Driving License Number <span class="req">*</span></span>
                </label>
                <input type="text" id="driving_license_no" name="driving_license_no" class="form-control" placeholder="KL01-2026-1234567" pattern="^[A-Za-z]{2}[0-9]{2}[-\s]?[0-9]{4}[-\s]?[0-9]{6,8}$" title="Format: [State Code]-[RTO Code]-[Year]-[Unique Number] (e.g. KL01-2026-1234567)" style="text-transform: uppercase;" value="<?= e($licenseNo) ?>" required>
                <small class="form-text-helper">Format: [State Code]-[RTO Code]-[Year]-[Unique Number] (e.g. KL01-2026-1234567)</small>
            </div>

            <div class="form-group">
                <label class="form-label" for="address">
                    <span>Residential Address</span>
                </label>
                <textarea id="address" name="address" class="form-control" rows="2" placeholder="Street, City, State, PIN code" style="height: auto; min-height: 70px;"><?= e($address) ?></textarea>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="password">
                        <span>Password <span class="req">*</span></span>
                    </label>
                    <input type="password" id="password" name="password" class="form-control" placeholder="Min. 6 characters" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="confirm_password">
                        <span>Confirm Password <span class="req">*</span></span>
                    </label>
                    <input type="password" id="confirm_password" name="confirm_password" class="form-control" placeholder="Re-type password" required>
                </div>
            </div>

            <button type="submit" class="btn btn-primary" style="width: 100%; margin-top: 10px;">
                <i class="fa-solid fa-user-check"></i> Register Account
            </button>
        </form>

        <div style="text-align: center; margin-top: 24px; font-size: 14px; color: var(--text-secondary);">
            Already have an account? <a href="<?= url('login.php') ?>" style="font-weight: 600;">Sign in here</a>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const emailInput = document.getElementById('email');
    const helper = document.getElementById('email_helper');
    const errorDiv = document.getElementById('email_error');
    const errorText = document.getElementById('email_error_text');
    const successDiv = document.getElementById('email_success');
    const statusIcon = document.getElementById('email_status_icon');

    const emailTypoMap = {
        'g.com': 'gmail.com', 'gm.com': 'gmail.com', 'gl.com': 'gmail.com', 'gil.com': 'gmail.com',
        'gmai.com': 'gmail.com', 'gmal.com': 'gmail.com', 'gmaill.com': 'gmail.com', 'gamil.com': 'gmail.com',
        'gmial.com': 'gmail.com', 'gma.com': 'gmail.com', 'gmai.co': 'gmail.com', 'gmaill.co': 'gmail.com',
        'gmai.in': 'gmail.com', 'gmai.co.in': 'gmail.com', 'gmai.org': 'gmail.com', 'gmai.net': 'gmail.com',
        'gmail.co': 'gmail.com', 'gmail.con': 'gmail.com', 'gmail.cm': 'gmail.com', 'gmail.om': 'gmail.com',
        'gmaill.in': 'gmail.com', 'gmaill.co.in': 'gmail.com', 'yaho.com': 'yahoo.com', 'yahooo.com': 'yahoo.com',
        'yhoo.com': 'yahoo.com', 'ymail.co': 'yahoo.com', 'yahoo.co': 'yahoo.com', 'yahoo.con': 'yahoo.com',
        'yahoo.cm': 'yahoo.com', 'yaho.in': 'yahoo.in', 'yaho.co.in': 'yahoo.co.in', 'hotmial.com': 'hotmail.com',
        'hotmai.com': 'hotmail.com', 'hotmaill.com': 'hotmail.com', 'hotmil.com': 'hotmail.com', 'hotmail.co': 'hotmail.com',
        'hotmail.con': 'hotmail.com', 'outlok.com': 'outlook.com', 'outluk.com': 'outlook.com', 'outlokk.com': 'outlook.com',
        'outlook.co': 'outlook.com', 'outlook.con': 'outlook.com', 'icld.com': 'icloud.com', 'iclou.com': 'icloud.com',
        'icloud.co': 'icloud.com', 'icloud.con': 'icloud.com', 'rediff.com': 'rediffmail.com', 'redif.com': 'rediffmail.com',
        'rediffmai.com': 'rediffmail.com'
    };

    function validateEmailField() {
        if (!emailInput) return;
        const val = emailInput.value.trim();
        if (!val) {
            emailInput.classList.remove('is-invalid', 'is-valid');
            if (helper) helper.style.display = 'block';
            if (errorDiv) errorDiv.style.display = 'none';
            if (successDiv) successDiv.style.display = 'none';
            if (statusIcon) statusIcon.style.display = 'none';
            emailInput.setCustomValidity('');
            return;
        }

        const normalized = val.toLowerCase();
        const atCount = (normalized.match(/@/g) || []).length;

        if (atCount !== 1) {
            showError('Please enter a valid email address.');
            return;
        }

        const [local, domain] = normalized.split('@');
        if (!local || local.length > 64 || local.startsWith('.') || local.endsWith('.') || local.includes('..')) {
            showError('Please enter a valid email username.');
            return;
        }

        if (!domain || !domain.includes('.') || domain.startsWith('.') || domain.endsWith('.')) {
            showError('Please enter a valid email domain (e.g. example@gmail.com).');
            return;
        }

        const domainParts = domain.split('.');
        const tld = domainParts[domainParts.length - 1];
        if (tld.length < 2 || !/^[a-z]+$/.test(tld)) {
            showError(`Invalid top-level domain '.${tld}'.`);
            return;
        }

        // Check typo domain
        if (emailTypoMap[domain]) {
            const suggested = emailTypoMap[domain];
            showError(`Invalid domain '@${domain}'. Did you mean '@${suggested}'?`);
            return;
        }

        // Standard RFC email regex check
        const rfcRegex = /^[a-zA-Z0-9.!#$%&'*+/=?^_`{|}~-]+@[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?(?:\.[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?)+$/;
        if (!rfcRegex.test(normalized)) {
            showError('Please enter a valid email address.');
            return;
        }

        // Valid
        showSuccess();
    }

    function showError(msg) {
        emailInput.classList.add('is-invalid');
        emailInput.classList.remove('is-valid');
        if (helper) helper.style.display = 'none';
        if (successDiv) successDiv.style.display = 'none';
        if (statusIcon) statusIcon.style.display = 'none';
        if (errorDiv) {
            errorDiv.style.display = 'flex';
            if (errorText) errorText.textContent = msg;
        }
        emailInput.setCustomValidity(msg);
    }

    function showSuccess() {
        emailInput.classList.remove('is-invalid');
        emailInput.classList.add('is-valid');
        if (helper) helper.style.display = 'none';
        if (errorDiv) errorDiv.style.display = 'none';
        if (successDiv) successDiv.style.display = 'flex';
        if (statusIcon) {
            statusIcon.className = 'fa-solid fa-circle-check';
            statusIcon.style.color = '#10b981';
            statusIcon.style.display = 'inline-block';
        }
        emailInput.setCustomValidity('');
    }

    if (emailInput) {
        emailInput.addEventListener('input', validateEmailField);
        emailInput.addEventListener('blur', validateEmailField);

        // Initial check if value exists
        if (emailInput.value.trim()) {
            validateEmailField();
        }
    }
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
