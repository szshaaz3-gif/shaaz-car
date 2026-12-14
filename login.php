<?php
/**
 * ==========================================================
 * Car Rental System (CRS) - Customer Login
 * ==========================================================
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

// Redirect if already logged in as customer
if (isLoggedIn() && getLoggedInRole() === 'customer') {
    redirect(url('customer/dashboard.php'));
}

$error = null;
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 1. CSRF Token Validation
    if (!validate_csrf_token()) {
        $error = "Security session expired. Please refresh and try again.";
    } else {
        $email    = trim(strtolower((string)post('email', '')));
        $password = $_POST['password'] ?? '';

        if (empty($email) || empty($password)) {
            $error = "Please enter both your email address and password.";
        } else {
            try {
                $pdo = getDBConnection();
                $stmt = $pdo->prepare("SELECT * FROM users WHERE email = :email LIMIT 1");
                $stmt->execute(['email' => $email]);
                $user = $stmt->fetch();

                if ($user && password_verify($password, $user['password_hash'])) {
                    // Check user approval and account status
                    if ($user['status'] === 'pending') {
                        $error = "Your account is waiting for admin approval. Please wait for an administrator to review and approve your registration.";
                    } elseif ($user['status'] === 'rejected') {
                        $error = "Your account registration has been rejected by the administrator. Please contact support.";
                    } elseif ($user['status'] === 'blocked') {
                        $error = "Your account has been suspended/blocked. Please contact support.";
                    } elseif ($user['status'] === 'inactive') {
                        $error = "Your account is currently inactive. Please contact administrator.";
                    } else {
                        // Successful login for approved / active customers
                        loginUser($user, 'customer');
                        redirect(url('customer/dashboard.php'), 'Welcome back, ' . e($user['name']) . '!', 'success');
                    }
                } else {
                    // Generic error to prevent email enumeration
                    $error = "Invalid email address or password.";
                }
            } catch (PDOException $e) {
                error_log("Login error: " . $e->getMessage());
                $error = "A database error occurred. Please try again later.";
            }
        }
    }
}

$pageTitle = "Customer Login";
include __DIR__ . '/includes/header.php';
?>

<div class="auth-wrapper">
    <div class="glass-card">
        <!-- Role Switcher Tabs -->
        <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 8px; margin-bottom: 24px; background: rgba(255, 255, 255, 0.04); padding: 6px; border-radius: 12px; border: 1px solid var(--border-color);">
            <a href="<?= url('login.php') ?>" class="btn btn-sm btn-primary" style="text-align: center; justify-content: center; font-size: 13px;">
                <i class="fa-solid fa-user"></i> Customer
            </a>
            <a href="<?= url('admin/login.php') ?>" class="btn btn-sm btn-secondary" style="text-align: center; justify-content: center; font-size: 13px; color: #fbbf24;">
                <i class="fa-solid fa-shield-halved"></i> Admin
            </a>
            <a href="<?= url('driver/login.php') ?>" class="btn btn-sm btn-secondary" style="text-align: center; justify-content: center; font-size: 13px; color: #34d399;">
                <i class="fa-solid fa-id-card"></i> Driver
            </a>
        </div>

        <div style="text-align: center; margin-bottom: 24px;">
            <div class="brand-logo-icon" style="margin: 0 auto 16px auto; width: 50px; height: 50px; font-size: 22px;">
                <i class="fa-solid fa-user"></i>
            </div>
            <h2 style="font-size: 24px;">Customer Login</h2>
            <p style="color: var(--text-secondary); font-size: 14px; margin-top: 4px;">Sign into your account to book and manage your rental trips.</p>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-danger" style="margin-bottom: 20px;">
                <i class="fa-solid fa-circle-exclamation" style="font-size: 18px; margin-top: 2px;"></i>
                <div><?= e($error) ?></div>
            </div>
        <?php endif; ?>

        <!-- Quick Demo Credentials Box for Testing -->
        <div style="background: rgba(2, 132, 199, 0.08); border: 1px dashed rgba(2, 132, 199, 0.3); border-radius: 10px; padding: 12px 16px; margin-bottom: 20px; font-size: 13px;">
            <strong style="color: #38bdf8;"><i class="fa-solid fa-key"></i> Demo Customer Account:</strong><br>
            Email: <code>john@example.com</code> | Password: <code>User@123</code>
        </div>

        <form method="POST" action="login.php" autocomplete="off">
            <?= csrf_field() ?>

            <div class="form-group">
                <label class="form-label" for="email">Email Address <span class="req">*</span></label>
                <input type="email" id="email" name="email" class="form-control" placeholder="john@example.com" value="<?= e($email) ?>" required autofocus>
            </div>

            <div class="form-group">
                <label class="form-label" for="password">Password <span class="req">*</span></label>
                <input type="password" id="password" name="password" class="form-control" placeholder="Enter your password" required>
            </div>

            <button type="submit" class="btn btn-primary" style="width: 100%; margin-top: 10px;">
                <i class="fa-solid fa-arrow-right-to-bracket"></i> Sign In
            </button>
        </form>

        <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 24px; font-size: 13px; color: var(--text-secondary); flex-wrap: wrap; gap: 10px;">
            <div>
                Don't have an account? <a href="<?= url('register.php') ?>" style="font-weight: 600;">Register here</a>
            </div>
            <div>
                <a href="<?= url('driver/login.php') ?>" style="color: var(--text-muted);"><i class="fa-solid fa-id-card"></i> Driver Portal</a> &bull;
                <a href="<?= url('admin/login.php') ?>" style="color: var(--text-muted);"><i class="fa-solid fa-shield-halved"></i> Admin Portal</a>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
