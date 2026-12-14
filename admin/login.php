<?php
/**
 * ==========================================================
 * Car Rental System (CRS) - Administrator Login Portal
 * ==========================================================
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

// Redirect if already logged in as admin
if (isLoggedIn() && getLoggedInRole() === 'admin') {
    redirect(url('admin/index.php'));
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
            $error = "Please provide both admin email and password.";
        } else {
            try {
                $pdo = getDBConnection();
                $stmt = $pdo->prepare("SELECT * FROM admins WHERE email = :email LIMIT 1");
                $stmt->execute(['email' => $email]);
                $admin = $stmt->fetch();

                if ($admin && password_verify($password, $admin['password_hash'])) {
                    loginUser($admin, 'admin');
                    redirect(url('admin/index.php'), 'Welcome to Administrator Workspace, ' . e($admin['username']) . '!', 'success');
                } else {
                    $error = "Invalid administrator credentials provided.";
                }
            } catch (PDOException $e) {
                error_log("Admin Login Error: " . $e->getMessage());
                $error = "A database error occurred. Please try again.";
            }
        }
    }
}

$pageTitle = "Administrator Sign In";
include __DIR__ . '/../includes/header.php';
?>

<div class="auth-wrapper">
    <div class="glass-card" style="border-top: 4px solid #f59e0b;">
        <!-- Role Switcher Tabs -->
        <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 8px; margin-bottom: 24px; background: rgba(255, 255, 255, 0.04); padding: 6px; border-radius: 12px; border: 1px solid var(--border-color);">
            <a href="<?= url('login.php') ?>" class="btn btn-sm btn-secondary" style="text-align: center; justify-content: center; font-size: 13px; color: #38bdf8;">
                <i class="fa-solid fa-user"></i> Customer
            </a>
            <a href="<?= url('admin/login.php') ?>" class="btn btn-sm btn-primary" style="text-align: center; justify-content: center; font-size: 13px; background: linear-gradient(135deg, #f59e0b, #d97706);">
                <i class="fa-solid fa-shield-halved"></i> Admin
            </a>
            <a href="<?= url('driver/login.php') ?>" class="btn btn-sm btn-secondary" style="text-align: center; justify-content: center; font-size: 13px; color: #34d399;">
                <i class="fa-solid fa-id-card"></i> Driver
            </a>
        </div>
        <div style="text-align: center; margin-bottom: 24px;">
            <div class="brand-logo-icon" style="margin: 0 auto 16px auto; width: 52px; height: 52px; font-size: 24px; background: linear-gradient(135deg, #f59e0b, #d97706); box-shadow: 0 4px 14px rgba(245, 158, 11, 0.35);">
                <i class="fa-solid fa-shield-halved"></i>
            </div>
            <h2 style="font-size: 24px;">Admin Control Center</h2>
            <p style="color: var(--text-secondary); font-size: 14px; margin-top: 4px;">Authorized administrative personnel only.</p>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-danger" style="margin-bottom: 20px;">
                <i class="fa-solid fa-circle-exclamation" style="font-size: 18px; margin-top: 2px;"></i>
                <div><?= e($error) ?></div>
            </div>
        <?php endif; ?>

        <!-- Demo Admin Credentials Card -->
        <div style="background: rgba(245, 158, 11, 0.08); border: 1px dashed rgba(245, 158, 11, 0.3); border-radius: 10px; padding: 12px 16px; margin-bottom: 20px; font-size: 13px;">
            <strong style="color: #fbbf24;"><i class="fa-solid fa-key"></i> Demo Admin Account:</strong><br>
            Email: <code>admin@carrental.com</code> | Password: <code>Admin@123</code>
        </div>

        <form method="POST" action="login.php" autocomplete="off">
            <?= csrf_field() ?>

            <div class="form-group">
                <label class="form-label" for="email">Admin Email <span class="req">*</span></label>
                <input type="email" id="email" name="email" class="form-control" placeholder="admin@carrental.com" value="<?= e($email) ?>" required autofocus>
            </div>

            <div class="form-group">
                <label class="form-label" for="password">Admin Password <span class="req">*</span></label>
                <input type="password" id="password" name="password" class="form-control" placeholder="Enter admin password" required>
            </div>

            <button type="submit" class="btn btn-primary" style="width: 100%; margin-top: 10px; background: linear-gradient(135deg, #f59e0b, #d97706); box-shadow: 0 4px 14px rgba(245, 158, 11, 0.3);">
                <i class="fa-solid fa-shield-check"></i> Sign In to Admin Panel
            </button>
        </form>

        <div style="text-align: center; margin-top: 24px; font-size: 13px; color: var(--text-secondary);">
            <a href="<?= url('index.php') ?>" style="color: var(--text-muted);"><i class="fa-solid fa-arrow-left"></i> Return to Main Website</a> &bull;
            <a href="<?= url('login.php') ?>" style="color: var(--text-muted);"><i class="fa-solid fa-user"></i> Customer Sign In</a>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
