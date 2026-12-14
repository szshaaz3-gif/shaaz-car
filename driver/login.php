<?php
/**
 * ==========================================================
 * Car Rental System (CRS) - Driver Login Portal
 * ==========================================================
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

// Redirect if already logged in as driver
if (isLoggedIn() && getLoggedInRole() === 'driver') {
    redirect(url('driver/dashboard.php'));
}

$error = null;
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf_token()) {
        $error = "Security session expired. Please refresh and try again.";
    } else {
        $email    = trim(strtolower((string)post('email', '')));
        $password = $_POST['password'] ?? '';

        if (empty($email) || empty($password)) {
            $error = "Please provide both driver email and password.";
        } else {
            try {
                $pdo = getDBConnection();
                $stmt = $pdo->prepare("SELECT * FROM drivers WHERE email = :email LIMIT 1");
                $stmt->execute(['email' => $email]);
                $driver = $stmt->fetch();

                if ($driver && password_verify($password, $driver['password_hash'])) {
                    if ($driver['status'] === 'pending_approval') {
                        $error = "Your driver account is currently PENDING APPROVAL by the administrator. Once verified, you will be able to sign in.";
                    } elseif ($driver['status'] === 'rejected') {
                        $error = "Your driver registration was reviewed and not approved. Please contact administrative support.";
                    } else {
                        loginUser($driver, 'driver');
                        redirect(url('driver/dashboard.php'), 'Welcome back, Driver ' . e($driver['name']) . '!', 'success');
                    }
                } else {
                    $error = "Invalid driver email or password.";
                }
            } catch (PDOException $e) {
                error_log("Driver Login Error: " . $e->getMessage());
                $error = "A database error occurred. Please try again.";
            }
        }
    }
}

$pageTitle = "Driver Portal Sign In";
include __DIR__ . '/../includes/header.php';
?>

<div class="auth-wrapper">
    <div class="glass-card" style="border-top: 4px solid #10b981;">
        <!-- Role Switcher Tabs -->
        <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 8px; margin-bottom: 24px; background: rgba(255, 255, 255, 0.04); padding: 6px; border-radius: 12px; border: 1px solid var(--border-color);">
            <a href="<?= url('login.php') ?>" class="btn btn-sm btn-secondary" style="text-align: center; justify-content: center; font-size: 13px; color: #38bdf8;">
                <i class="fa-solid fa-user"></i> Customer
            </a>
            <a href="<?= url('admin/login.php') ?>" class="btn btn-sm btn-secondary" style="text-align: center; justify-content: center; font-size: 13px; color: #fbbf24;">
                <i class="fa-solid fa-shield-halved"></i> Admin
            </a>
            <a href="<?= url('driver/login.php') ?>" class="btn btn-sm btn-primary" style="text-align: center; justify-content: center; font-size: 13px; background: linear-gradient(135deg, #10b981, #059669);">
                <i class="fa-solid fa-id-card"></i> Driver
            </a>
        </div>
        <div style="text-align: center; margin-bottom: 24px;">
            <div class="brand-logo-icon" style="margin: 0 auto 16px auto; width: 52px; height: 52px; font-size: 24px; background: linear-gradient(135deg, #10b981, #059669); box-shadow: 0 4px 14px rgba(16, 185, 129, 0.35);">
                <i class="fa-solid fa-id-card"></i>
            </div>
            <h2 style="font-size: 24px;">Driver Workstation</h2>
            <p style="color: var(--text-secondary); font-size: 14px; margin-top: 4px;">Sign in to view your assigned trips and manage daily ride schedules.</p>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-danger" style="margin-bottom: 20px;">
                <i class="fa-solid fa-circle-exclamation" style="font-size: 18px; margin-top: 2px;"></i>
                <div><?= e($error) ?></div>
            </div>
        <?php endif; ?>

        <!-- Demo Driver Credentials Card -->
        <div style="background: rgba(16, 185, 129, 0.08); border: 1px dashed rgba(16, 185, 129, 0.3); border-radius: 10px; padding: 12px 16px; margin-bottom: 20px; font-size: 13px;">
            <strong style="color: #34d399;"><i class="fa-solid fa-key"></i> Demo Active Driver:</strong><br>
            Email: <code>driver1@carrental.com</code> | Password: <code>Driver@123</code>
        </div>

        <form method="POST" action="login.php" autocomplete="off">
            <?= csrf_field() ?>

            <div class="form-group">
                <label class="form-label" for="email">Driver Email <span class="req">*</span></label>
                <input type="email" id="email" name="email" class="form-control" placeholder="driver1@carrental.com" value="<?= e($email) ?>" required autofocus>
            </div>

            <div class="form-group">
                <label class="form-label" for="password">Password <span class="req">*</span></label>
                <input type="password" id="password" name="password" class="form-control" placeholder="Enter driver password" required>
            </div>

            <button type="submit" class="btn btn-primary" style="width: 100%; margin-top: 10px; background: linear-gradient(135deg, #10b981, #059669); box-shadow: 0 4px 14px rgba(16, 185, 129, 0.3);">
                <i class="fa-solid fa-right-to-bracket"></i> Sign In to Driver Portal
            </button>
        </form>

        <div style="text-align: center; margin-top: 20px; padding-top: 16px; border-top: 1px solid var(--border-color); font-size: 13px; color: var(--text-secondary);">
            <div>
                Want to drive with Drivemate? 
                <a href="<?= url('driver/register.php') ?>" style="color: #34d399; font-weight: 600;">
                    <i class="fa-solid fa-user-plus"></i> Apply as a Driver / Register
                </a>
            </div>
            <div style="margin-top: 12px;">
                <a href="<?= url('index.php') ?>" style="color: var(--text-muted);"><i class="fa-solid fa-arrow-left"></i> Main Website</a> &bull;
                <a href="<?= url('login.php') ?>" style="color: var(--text-muted);"><i class="fa-solid fa-user"></i> Customer Sign In</a>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
