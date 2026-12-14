<?php
/**
 * ==========================================================
 * Car Rental System (CRS) - Customer Dashboard
 * ==========================================================
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

// Strict Role Guard: Customer Only
requireCustomer();

$user = getLoggedInUser();
$userId = getLoggedInId();

// Retrieve customer overview metrics from database
$pdo = getDBConnection();

$stmt = $pdo->prepare("SELECT * FROM users WHERE id = :id LIMIT 1");
$stmt->execute(['id' => $userId]);
$profile = $stmt->fetch() ?: $user;

// Count customer bookings
$stmtBookings = $pdo->prepare("SELECT COUNT(*) AS total_bookings FROM bookings WHERE user_id = :id");
$stmtBookings->execute(['id' => $userId]);
$totalBookings = (int)($stmtBookings->fetch()['total_bookings'] ?? 0);

// Fetch recent notifications
$recentNotifs = get_notifications($userId, false, 5);
$unreadNotifs = get_unread_notifications_count($userId, false);

// Fetch active bookings
$stmtActive = $pdo->prepare("
    SELECT b.*, c.name AS car_name, c.brand AS car_brand, c.license_plate, c.main_image
    FROM bookings b
    JOIN cars c ON b.car_id = c.id
    WHERE b.user_id = :id AND b.booking_status IN ('confirmed', 'ongoing', 'pending')
    ORDER BY b.id DESC
    LIMIT 3
");
$stmtActive->execute(['id' => $userId]);
$activeBookings = $stmtActive->fetchAll();

$pageTitle = "Customer Dashboard";
include __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-header">
    <div class="dashboard-title">
        <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 4px; flex-wrap: wrap;">
            <span class="badge badge-info"><i class="fa-solid fa-user"></i> Customer Workspace</span>
            <span class="badge badge-success"><i class="fa-solid fa-circle-check"></i> Account Status: <?= e(ucfirst($profile['status'] ?? 'Approved')) ?></span>
            <?php if ($unreadNotifs > 0): ?>
                <span class="badge badge-warning"><i class="fa-solid fa-bell"></i> <?= $unreadNotifs ?> New Notification<?= $unreadNotifs > 1 ? 's' : '' ?></span>
            <?php endif; ?>
        </div>
        <h1>Welcome, <?= e($profile['name'] ?? 'Customer') ?></h1>
        <p>Manage your car rental reservations, view trip itineraries, check return reminders, and access tax invoices.</p>
    </div>
    <div style="display: flex; gap: 10px; flex-wrap: wrap;">
        <a href="<?= url('customer/notifications.php') ?>" class="btn btn-secondary btn-sm" style="position: relative;">
            <i class="fa-solid fa-bell"></i> Notifications
            <?php if ($unreadNotifs > 0): ?>
                <span style="background: #ef4444; color: #fff; font-size: 10px; font-weight: 800; padding: 1px 6px; border-radius: 10px; margin-left: 4px;">
                    <?= $unreadNotifs ?>
                </span>
            <?php endif; ?>
        </a>
        <a href="<?= url('cars.php') ?>" class="btn btn-primary btn-sm">
            <i class="fa-solid fa-magnifying-glass"></i> Browse Cars
        </a>
        <a href="<?= url('logout.php') ?>" class="btn btn-secondary btn-sm" style="color: #f87171; border-color: rgba(239, 68, 68, 0.3);">
            <i class="fa-solid fa-power-off"></i> Logout
        </a>
    </div>
</div>

<!-- Account Status Banner -->
<div class="glass-card" style="margin-bottom: 24px; border-color: rgba(16, 185, 129, 0.3); background: rgba(6, 26, 18, 0.6); padding: 18px 24px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px;">
    <div style="display: flex; align-items: center; gap: 16px;">
        <div style="width: 44px; height: 44px; border-radius: 12px; background: rgba(16, 185, 129, 0.15); border: 1px solid rgba(16, 185, 129, 0.3); display: flex; align-items: center; justify-content: center; font-size: 20px; color: #34d399;">
            <i class="fa-solid fa-user-check"></i>
        </div>
        <div>
            <div style="font-size: 12px; color: var(--text-muted); text-transform: uppercase; font-weight: 600;">Customer Verification Status</div>
            <div style="font-size: 16px; font-weight: 700; color: #fff;">
                Account <?= e(ucfirst($profile['status'] ?? 'Approved')) ?> &bull; <span style="color: #34d399;">Full Booking Privileges Active</span>
            </div>
        </div>
    </div>
    <div style="display: flex; gap: 10px; align-items: center;">
        <span style="font-size: 13px; color: var(--text-secondary); font-family: monospace;">DL: <?= e($profile['driving_license_no'] ?? 'Verified') ?></span>
    </div>
</div>

<div class="stat-cards-grid">
    <div class="stat-card">
        <div class="stat-card-icon" style="background: rgba(2, 132, 199, 0.15); color: #38bdf8;">
            <i class="fa-solid fa-calendar-check"></i>
        </div>
        <div class="stat-card-val"><?= $totalBookings ?></div>
        <div class="stat-card-label">My Total Bookings</div>
    </div>

    <div class="stat-card">
        <div class="stat-card-icon" style="background: rgba(16, 185, 129, 0.15); color: #34d399;">
            <i class="fa-solid fa-id-card"></i>
        </div>
        <div class="stat-card-val" style="font-size: 18px; font-family: monospace;"><?= e($profile['driving_license_no'] ?? 'N/A') ?></div>
        <div class="stat-card-label">Verified Driving License</div>
    </div>

    <div class="stat-card">
        <div class="stat-card-icon" style="background: rgba(245, 158, 11, 0.15); color: #fbbf24;">
            <i class="fa-solid fa-phone"></i>
        </div>
        <div class="stat-card-val" style="font-size: 18px;"><?= e($profile['phone'] ?? 'N/A') ?></div>
        <div class="stat-card-label">Registered Phone</div>
    </div>

    <div class="stat-card">
        <div class="stat-card-icon" style="background: rgba(168, 85, 247, 0.15); color: #c084fc;">
            <i class="fa-solid fa-bell"></i>
        </div>
        <div class="stat-card-val"><?= $unreadNotifs ?></div>
        <div class="stat-card-label">Unread Notifications</div>
    </div>
</div>

<!-- Notifications & Active Bookings Grid -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); gap: 24px; margin-bottom: 24px;">
    <!-- Recent Notifications Widget -->
    <div class="glass-card" style="padding: 24px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; border-bottom: 1px solid var(--border-color); padding-bottom: 12px;">
            <h3 style="font-size: 16px; color: #fff; margin: 0;">
                <i class="fa-solid fa-bell" style="color: #fbbf24;"></i> Recent Notifications &amp; Reminders
            </h3>
            <a href="<?= url('customer/notifications.php') ?>" style="font-size: 12px; color: #38bdf8;">View All</a>
        </div>

        <?php if (empty($recentNotifs)): ?>
            <div style="text-align: center; padding: 25px 10px; color: var(--text-muted); font-size: 13px;">
                <i class="fa-regular fa-bell-slash" style="font-size: 24px; margin-bottom: 8px; display: block;"></i>
                No notifications or return reminders yet.
            </div>
        <?php else: ?>
            <div style="display: flex; flex-direction: column; gap: 10px;">
                <?php foreach ($recentNotifs as $rn): 
                    $isUnread = !(bool)$rn['is_read'];
                ?>
                    <div style="background: rgba(255,255,255,0.03); border: 1px solid <?= $isUnread ? 'rgba(245, 158, 11, 0.3)' : 'var(--border-color)' ?>; border-radius: 8px; padding: 12px 14px; font-size: 13px;">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 4px;">
                            <span class="badge" style="font-size: 10px; text-transform: uppercase;">
                                <?= e(str_replace('_', ' ', $rn['notification_type'])) ?>
                            </span>
                            <span style="font-size: 11px; color: var(--text-muted);">
                                <?= format_date($rn['created_at']) ?>
                            </span>
                        </div>
                        <div style="color: #fff; line-height: 1.4;">
                            <?= e($rn['message']) ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Active Reservations Widget -->
    <div class="glass-card" style="padding: 24px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; border-bottom: 1px solid var(--border-color); padding-bottom: 12px;">
            <h3 style="font-size: 16px; color: #fff; margin: 0;">
                <i class="fa-solid fa-car-side" style="color: #34d399;"></i> Active Rental Reservations
            </h3>
            <a href="<?= url('customer/bookings.php') ?>" style="font-size: 12px; color: #38bdf8;">View All</a>
        </div>

        <?php if (empty($activeBookings)): ?>
            <div style="text-align: center; padding: 25px 10px; color: var(--text-muted); font-size: 13px;">
                <i class="fa-solid fa-calendar-xmark" style="font-size: 24px; margin-bottom: 8px; display: block;"></i>
                No active or upcoming reservations right now.
                <div style="margin-top: 10px;">
                    <a href="<?= url('cars.php') ?>" class="btn btn-primary btn-sm"><i class="fa-solid fa-car"></i> Book a Vehicle</a>
                </div>
            </div>
        <?php else: ?>
            <div style="display: flex; flex-direction: column; gap: 10px;">
                <?php foreach ($activeBookings as $ab): 
                    $isOverdue = is_booking_overdue($ab);
                    $isDrv = (bool)($ab['driver_required'] ?? $ab['with_driver'] ?? 0);
                ?>
                    <div style="background: rgba(255,255,255,0.03); border: 1px solid <?= $isOverdue ? 'rgba(239, 68, 68, 0.4)' : 'var(--border-color)' ?>; border-radius: 8px; padding: 12px 14px; font-size: 13px;">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 4px;">
                            <strong style="color: #38bdf8; font-family: monospace;"><?= e($ab['booking_code']) ?></strong>
                            <?= render_status_badge($ab['booking_status']) ?>
                        </div>
                        <div style="font-weight: 600; color: #fff; margin-bottom: 2px;">
                            <?= e($ab['car_brand'] . ' ' . $ab['car_name']) ?>
                        </div>
                        <div style="font-size: 12px; color: var(--text-secondary);">
                            Exp. Return: <span style="color: <?= $isOverdue ? '#f87171' : '#fff' ?>; font-weight: 600;"><?= format_datetime($ab['return_datetime']) ?></span>
                            <?php if ($isOverdue): ?>
                                <span class="badge badge-danger" style="font-size: 10px; margin-left: 4px;">OVERDUE</span>
                            <?php endif; ?>
                        </div>

                        <?php if ($isDrv && !empty($ab['verification_code'])): ?>
                            <?php if (($ab['verification_code_status'] ?? 'pending') === 'pending' && in_array($ab['booking_status'], ['confirmed', 'pending'])): ?>
                                <div style="margin-top: 8px; background: rgba(56, 189, 248, 0.1); border: 1px dashed rgba(56, 189, 248, 0.4); border-radius: 6px; padding: 6px 10px; font-size: 12px; display: flex; justify-content: space-between; align-items: center;">
                                    <span><i class="fa-solid fa-key" style="color: #38bdf8;"></i> Trip Code: <strong style="color: #fff; font-family: monospace; letter-spacing: 2px;"><?= e($ab['verification_code']) ?></strong></span>
                                    <span style="color: var(--text-muted); font-size: 11px;">Handover to driver</span>
                                </div>
                            <?php elseif (($ab['verification_code_status'] ?? '') === 'verified'): ?>
                                <div style="margin-top: 6px; font-size: 11px; color: #34d399;">
                                    <i class="fa-solid fa-circle-check"></i> Verified by Chauffeur &bull; Trip Ongoing
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Quick Navigation Center -->
<div class="glass-card">
    <h3 style="font-size: 18px; margin-bottom: 8px;"><i class="fa-solid fa-bolt" style="color: var(--accent);"></i> Quick Actions</h3>
    <p style="color: var(--text-secondary); font-size: 14px; margin-bottom: 20px;">
        Access your reservations, notifications, profile credentials, and explore the vehicle catalog.
    </p>

    <div class="quick-actions-grid">
        <a href="<?= url('cars.php') ?>" class="action-card">
            <i class="fa-solid fa-car"></i>
            <strong>Browse Fleet</strong>
            <span style="font-size: 12px; color: var(--text-secondary);">Reserve vehicle</span>
        </a>
        <a href="<?= url('customer/bookings.php') ?>" class="action-card">
            <i class="fa-solid fa-calendar-days"></i>
            <strong>My Bookings</strong>
            <span style="font-size: 12px; color: var(--text-secondary);">Itinerary &amp; Tax Invoice</span>
        </a>
        <a href="<?= url('customer/notifications.php') ?>" class="action-card">
            <i class="fa-solid fa-bell"></i>
            <strong>My Alerts</strong>
            <span style="font-size: 12px; color: var(--text-secondary);">Return reminders</span>
        </a>
        <a href="<?= url('customer/profile.php') ?>" class="action-card">
            <i class="fa-solid fa-user-gear"></i>
            <strong>Manage Profile</strong>
            <span style="font-size: 12px; color: var(--text-secondary);">Driving license &amp; info</span>
        </a>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
