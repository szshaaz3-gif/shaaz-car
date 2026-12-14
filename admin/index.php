<?php
/**
 * ==========================================================
 * Car Rental System (CRS) - Executive Admin Dashboard
 * ==========================================================
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

// Strict Role Guard: Admin Only
requireAdmin();

$admin = getLoggedInUser();
$adminId = getLoggedInId();

// Fetch system overview metrics
$pdo = getDBConnection();

$totalCars        = (int)$pdo->query("SELECT COUNT(*) FROM cars")->fetchColumn();
$availCars        = (int)$pdo->query("SELECT COUNT(*) FROM cars WHERE status = 'available'")->fetchColumn();
$rentedCars       = (int)$pdo->query("SELECT COUNT(*) FROM cars WHERE status = 'rented'")->fetchColumn();

$totalDrivers     = (int)$pdo->query("SELECT COUNT(*) FROM drivers WHERE status IN ('available', 'on_trip', 'off_duty')")->fetchColumn();
$pendingDrivers   = (int)$pdo->query("SELECT COUNT(*) FROM drivers WHERE status = 'pending_approval'")->fetchColumn();

$totalUsers       = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
$pendingUsers     = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE status = 'pending'")->fetchColumn();

$totalBookings    = (int)$pdo->query("SELECT COUNT(*) FROM bookings")->fetchColumn();
$activeBookings   = (int)$pdo->query("SELECT COUNT(*) FROM bookings WHERE booking_status IN ('confirmed', 'ongoing') AND actual_return_date IS NULL")->fetchColumn();
$returnedBookings = (int)$pdo->query("SELECT COUNT(*) FROM bookings WHERE booking_status = 'returned' OR actual_return_date IS NOT NULL")->fetchColumn();
$overdueReturns   = (int)$pdo->query("SELECT COUNT(*) FROM bookings WHERE booking_status IN ('confirmed', 'ongoing', 'pending') AND return_datetime < NOW() AND actual_return_date IS NULL")->fetchColumn();

$unreadNotifs     = (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE (user_id IS NULL OR notification_type = 'customer_registration') AND is_read = 0")->fetchColumn();
$totalRevenue     = (float)$pdo->query("SELECT SUM(amount) FROM payments WHERE payment_status = 'paid'")->fetchColumn();

$pageTitle = "Admin Control Dashboard";
include __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-header">
    <div class="dashboard-title">
        <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 4px; flex-wrap: wrap;">
            <span class="badge badge-warning"><i class="fa-solid fa-shield-halved"></i> Superadmin Control</span>
            <span class="badge badge-success"><i class="fa-solid fa-circle-check"></i> System Operational</span>
            <?php if ($overdueReturns > 0): ?>
                <span class="badge badge-danger" style="animation: pulse 2s infinite;">
                    <i class="fa-solid fa-triangle-exclamation"></i> <?= $overdueReturns ?> Return<?= $overdueReturns > 1 ? 's' : '' ?> Overdue
                </span>
            <?php endif; ?>
            <?php if ($pendingUsers > 0): ?>
                <span class="badge badge-warning" style="background: rgba(245, 158, 11, 0.2); border: 1px solid #f59e0b; color: #fbbf24;">
                    <i class="fa-solid fa-user-clock"></i> <?= $pendingUsers ?> Customer Approval<?= $pendingUsers > 1 ? 's' : '' ?> Pending
                </span>
            <?php endif; ?>
        </div>
        <h1>Welcome <?= e($admin['name'] ?? 'Admin') ?></h1>
        <p>Executive management center for vehicle fleet, document compliance, driver dispatching, customer approvals, and financial audits.</p>
    </div>
    <div style="display: flex; gap: 10px; flex-wrap: wrap;">
        <a href="<?= url('admin/notifications.php') ?>" class="btn btn-secondary btn-sm" style="position: relative;">
            <i class="fa-solid fa-bell"></i> Notifications
            <?php if ($unreadNotifs > 0): ?>
                <span style="background: #ef4444; color: #fff; font-size: 10px; font-weight: 800; padding: 1px 6px; border-radius: 10px; margin-left: 4px;">
                    <?= $unreadNotifs ?>
                </span>
            <?php endif; ?>
        </a>
        <a href="<?= url('admin/cars.php') ?>" class="btn btn-primary btn-sm">
            <i class="fa-solid fa-car"></i> Manage Fleet
        </a>
        <a href="<?= url('admin/logout.php') ?>" class="btn btn-secondary btn-sm" style="color: #f87171; border-color: rgba(239, 68, 68, 0.3);">
            <i class="fa-solid fa-power-off"></i> Logout
        </a>
    </div>
</div>

<!-- Critical Action Banners -->
<?php if ($overdueReturns > 0): ?>
    <div class="alert alert-danger" style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; background: rgba(239, 68, 68, 0.12); border: 1px solid rgba(239, 68, 68, 0.35);">
        <div style="display: flex; align-items: center; gap: 12px;">
            <i class="fa-solid fa-triangle-exclamation" style="font-size: 24px; color: #f87171;"></i>
            <div>
                <strong style="color: #fff;">Overdue Vehicle Returns:</strong>
                You have <strong style="color: #f87171;"><?= $overdueReturns ?> rental booking<?= $overdueReturns > 1 ? 's' : '' ?></strong> whose expected return date has elapsed.
            </div>
        </div>
        <a href="<?= url('admin/bookings.php?filter=overdue') ?>" class="btn btn-danger btn-sm" style="background: #ef4444; border: none; font-weight: 700;">
            <i class="fa-solid fa-bell"></i> Send Return Reminders (<?= $overdueReturns ?>)
        </a>
    </div>
<?php endif; ?>

<?php if ($pendingUsers > 0): ?>
    <div class="alert alert-warning" style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; background: rgba(245, 158, 11, 0.1); border: 1px solid rgba(245, 158, 11, 0.3);">
        <div style="display: flex; align-items: center; gap: 12px;">
            <i class="fa-solid fa-user-clock" style="font-size: 22px; color: #fbbf24;"></i>
            <div>
                <strong style="color: #fff;">New Customer Registrations:</strong>
                You have <strong style="color: #fbbf24;"><?= $pendingUsers ?> customer application<?= $pendingUsers > 1 ? 's' : '' ?></strong> awaiting account approval.
            </div>
        </div>
        <a href="<?= url('admin/users.php?status=pending') ?>" class="btn btn-warning btn-sm" style="background: #f59e0b; color: #000; font-weight: 700; border: none;">
            <i class="fa-solid fa-user-check"></i> Review Customers (<?= $pendingUsers ?>)
        </a>
    </div>
<?php endif; ?>

<?php if ($pendingDrivers > 0): ?>
    <div class="alert alert-warning" style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; background: rgba(245, 158, 11, 0.1); border: 1px solid rgba(245, 158, 11, 0.3);">
        <div style="display: flex; align-items: center; gap: 12px;">
            <i class="fa-solid fa-id-card" style="font-size: 22px; color: #fbbf24;"></i>
            <div>
                <strong style="color: #fff;">Driver Applications Pending:</strong>
                You have <strong style="color: #fbbf24;"><?= $pendingDrivers ?> chauffeur application<?= $pendingDrivers > 1 ? 's' : '' ?></strong> awaiting review.
            </div>
        </div>
        <a href="<?= url('admin/drivers.php?filter=pending') ?>" class="btn btn-warning btn-sm" style="background: #f59e0b; color: #000; font-weight: 700; border: none;">
            <i class="fa-solid fa-user-check"></i> Review Drivers (<?= $pendingDrivers ?>)
        </a>
    </div>
<?php endif; ?>

<!-- 8 Core Executive Metric Cards -->
<div class="stat-cards-grid">
    <!-- Card 1: Pending Customer Approvals -->
    <a href="<?= url('admin/users.php?status=pending') ?>" class="stat-card" style="text-decoration: none;">
        <div class="stat-card-icon" style="background: rgba(245, 158, 11, 0.15); color: #fbbf24;">
            <i class="fa-solid fa-user-clock"></i>
        </div>
        <div class="stat-card-val" style="color: <?= ($pendingUsers > 0) ? '#fbbf24' : '#fff' ?>;"><?= $pendingUsers ?></div>
        <div class="stat-card-label">Pending Customer Approvals</div>
    </a>

    <!-- Card 2: New Notifications -->
    <a href="<?= url('admin/notifications.php') ?>" class="stat-card" style="text-decoration: none;">
        <div class="stat-card-icon" style="background: rgba(168, 85, 247, 0.15); color: #c084fc;">
            <i class="fa-solid fa-bell"></i>
        </div>
        <div class="stat-card-val"><?= $unreadNotifs ?></div>
        <div class="stat-card-label">New System Notifications</div>
    </a>

    <!-- Card 3: Active Bookings -->
    <a href="<?= url('admin/bookings.php?filter=active') ?>" class="stat-card" style="text-decoration: none;">
        <div class="stat-card-icon" style="background: rgba(2, 132, 199, 0.15); color: #38bdf8;">
            <i class="fa-solid fa-calendar-check"></i>
        </div>
        <div class="stat-card-val"><?= $activeBookings ?></div>
        <div class="stat-card-label">Active / Ongoing Bookings</div>
    </a>

    <!-- Card 4: Overdue Returns -->
    <a href="<?= url('admin/bookings.php?filter=overdue') ?>" class="stat-card" style="text-decoration: none;">
        <div class="stat-card-icon" style="background: rgba(239, 68, 68, 0.15); color: #f87171;">
            <i class="fa-solid fa-triangle-exclamation"></i>
        </div>
        <div class="stat-card-val" style="color: <?= ($overdueReturns > 0) ? '#f87171' : '#fff' ?>;"><?= $overdueReturns ?></div>
        <div class="stat-card-label">Overdue Returns Detected</div>
    </a>

    <!-- Card 5: Vehicles Available -->
    <a href="<?= url('admin/cars.php?status=available') ?>" class="stat-card" style="text-decoration: none;">
        <div class="stat-card-icon" style="background: rgba(16, 185, 129, 0.15); color: #34d399;">
            <i class="fa-solid fa-car"></i>
        </div>
        <div class="stat-card-val"><?= $availCars ?> / <?= $totalCars ?></div>
        <div class="stat-card-label">Vehicles Available in Fleet</div>
    </a>

    <!-- Card 6: Vehicles Currently Rented -->
    <a href="<?= url('admin/cars.php?status=rented') ?>" class="stat-card" style="text-decoration: none;">
        <div class="stat-card-icon" style="background: rgba(56, 189, 248, 0.15); color: #38bdf8;">
            <i class="fa-solid fa-car-side"></i>
        </div>
        <div class="stat-card-val"><?= $rentedCars ?></div>
        <div class="stat-card-label">Vehicles Currently Rented</div>
    </a>

    <!-- Card 7: Active Drivers Roster -->
    <a href="<?= url('admin/drivers.php') ?>" class="stat-card" style="text-decoration: none;">
        <div class="stat-card-icon" style="background: rgba(16, 185, 129, 0.15); color: #34d399;">
            <i class="fa-solid fa-id-card"></i>
        </div>
        <div class="stat-card-val"><?= $totalDrivers ?></div>
        <div class="stat-card-label">Active Drivers Roster</div>
    </a>

    <!-- Card 8: Realized Revenue -->
    <a href="<?= url('admin/payments.php') ?>" class="stat-card" style="text-decoration: none;">
        <div class="stat-card-icon" style="background: rgba(16, 185, 129, 0.15); color: #34d399;">
            <i class="fa-solid fa-wallet"></i>
        </div>
        <div class="stat-card-val" style="font-size: 24px;"><?= format_currency($totalRevenue) ?></div>
        <div class="stat-card-label">Total Realized Revenue</div>
    </a>
</div>

<!-- Administrative Quick Action Center -->
<div class="glass-card" style="margin-top: 20px;">
    <h3 style="font-size: 18px; margin-bottom: 8px;"><i class="fa-solid fa-sliders" style="color: var(--accent);"></i> Administrative Management Modules</h3>
    <p style="color: var(--text-secondary); font-size: 14px; margin-bottom: 20px;">
        Access all sub-systems to manage fleet documentation, customer approvals, driver dispatches, vehicle returns, and financial audits.
    </p>

    <div class="quick-actions-grid">
        <a href="<?= url('admin/cars.php') ?>" class="action-card">
            <i class="fa-solid fa-car-side"></i>
            <strong>Cars &amp; Documents</strong>
            <span style="font-size: 12px; color: var(--text-secondary);">RC, Insurance &amp; PUC</span>
        </a>
        <a href="<?= url('admin/users.php') ?>" class="action-card">
            <i class="fa-solid fa-users"></i>
            <strong>Customer Approvals</strong>
            <span style="font-size: 12px; color: var(--text-secondary);">Approve/reject accounts</span>
        </a>
        <a href="<?= url('admin/bookings.php') ?>" class="action-card">
            <i class="fa-solid fa-calendar-days"></i>
            <strong>Bookings &amp; Returns</strong>
            <span style="font-size: 12px; color: var(--text-secondary);">Mark returned &amp; reminders</span>
        </a>
        <a href="<?= url('admin/drivers.php') ?>" class="action-card">
            <i class="fa-solid fa-id-card"></i>
            <strong>Chauffeurs Roster</strong>
            <span style="font-size: 12px; color: var(--text-secondary);">Assign &amp; review drivers</span>
        </a>
        <a href="<?= url('admin/notifications.php') ?>" class="action-card">
            <i class="fa-solid fa-bell"></i>
            <strong>Alerts &amp; Activity</strong>
            <span style="font-size: 12px; color: var(--text-secondary);">System notifications</span>
        </a>
        <a href="<?= url('admin/payments.php') ?>" class="action-card">
            <i class="fa-solid fa-receipt"></i>
            <strong>Payments &amp; Billing</strong>
            <span style="font-size: 12px; color: var(--text-secondary);">Verify cash &amp; invoices</span>
        </a>
        <a href="<?= url('admin/audit_logs.php') ?>" class="action-card" style="border-color: rgba(56, 189, 248, 0.3);">
            <i class="fa-solid fa-clipboard-check" style="color: #38bdf8;"></i>
            <strong style="color: #38bdf8;">Audit Trail</strong>
            <span style="font-size: 12px; color: var(--text-secondary);">Compliance &amp; security logs</span>
        </a>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
