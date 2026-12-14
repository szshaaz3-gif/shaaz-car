<?php
/**
 * ==========================================================
 * Car Rental System (CRS) - Responsive Navigation Bar
 * ==========================================================
 * Dynamically displays navigation items based on User Role:
 * - Guest (Unauthenticated)
 * - Customer
 * - Admin
 * - Driver
 */

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/functions.php';

$loggedIn = isLoggedIn();
$role = getLoggedInRole();
$currentUser = getLoggedInUser();
$currentScript = basename($_SERVER['SCRIPT_NAME'] ?? '');
?>
<nav class="crs-navbar">
    <div class="container nav-inner">
        <!-- Brand Logo -->
        <a href="<?= url('index.php') ?>" class="nav-brand">
            <div class="brand-logo-icon">
                <i class="fa-solid fa-car-side"></i>
            </div>
            <div class="brand-text">
                <span class="brand-name">Drive<span class="brand-accent">mate</span></span>
                <span class="brand-tagline">Car Rental System</span>
            </div>
        </a>

        <!-- Mobile Toggle Button -->
        <button class="nav-mobile-toggle" id="navToggle" aria-label="Toggle navigation menu">
            <i class="fa-solid fa-bars"></i>
        </button>

        <!-- Navigation Links Menu -->
        <div class="nav-menu" id="navMenu">
            <ul class="nav-links">
                <?php if (!$loggedIn): ?>
                    <!-- GUEST NAVIGATION -->
                    <li class="nav-item">
                        <a href="<?= url('index.php') ?>" class="nav-link <?= ($currentScript === 'index.php') ? 'active' : '' ?>">
                            <i class="fa-solid fa-house"></i> Home
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="<?= url('cars.php') ?>" class="nav-link <?= ($currentScript === 'cars.php') ? 'active' : '' ?>">
                            <i class="fa-solid fa-car"></i> Cars
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="<?= url('about.php') ?>" class="nav-link <?= ($currentScript === 'about.php') ? 'active' : '' ?>">
                            <i class="fa-solid fa-circle-info"></i> About
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="<?= url('contact.php') ?>" class="nav-link <?= ($currentScript === 'contact.php') ? 'active' : '' ?>">
                            <i class="fa-solid fa-envelope"></i> Contact
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="<?= url('admin/login.php') ?>" class="nav-link <?= ($currentScript === 'login.php' && str_contains($_SERVER['SCRIPT_NAME'], 'admin')) ? 'active' : '' ?>" style="color: #fbbf24;">
                            <i class="fa-solid fa-shield-halved"></i> Admin
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="<?= url('driver/login.php') ?>" class="nav-link <?= ($currentScript === 'login.php' && str_contains($_SERVER['SCRIPT_NAME'], 'driver')) ? 'active' : '' ?>" style="color: #34d399;">
                            <i class="fa-solid fa-id-card"></i> Driver
                        </a>
                    </li>

                <?php elseif ($role === 'customer'): ?>
                    <!-- CUSTOMER NAVIGATION -->
                    <li class="nav-item">
                        <a href="<?= url('index.php') ?>" class="nav-link <?= ($currentScript === 'index.php') ? 'active' : '' ?>">
                            <i class="fa-solid fa-house"></i> Home
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="<?= url('cars.php') ?>" class="nav-link <?= ($currentScript === 'cars.php') ? 'active' : '' ?>">
                            <i class="fa-solid fa-car"></i> Cars
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="<?= url('customer/dashboard.php') ?>" class="nav-link <?= ($currentScript === 'dashboard.php' && str_contains($_SERVER['SCRIPT_NAME'], 'customer')) ? 'active' : '' ?>">
                            <i class="fa-solid fa-gauge"></i> Dashboard
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="<?= url('customer/bookings.php') ?>" class="nav-link <?= ($currentScript === 'bookings.php') ? 'active' : '' ?>">
                            <i class="fa-solid fa-calendar-check"></i> My Bookings
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="<?= url('customer/profile.php') ?>" class="nav-link <?= ($currentScript === 'profile.php') ? 'active' : '' ?>">
                            <i class="fa-solid fa-user-gear"></i> Profile
                        </a>
                    </li>

                <?php elseif ($role === 'admin'): ?>
                    <!-- ADMIN NAVIGATION -->
                    <li class="nav-item">
                        <a href="<?= url('admin/index.php') ?>" class="nav-link <?= ($currentScript === 'index.php' && str_contains($_SERVER['SCRIPT_NAME'], 'admin')) ? 'active' : '' ?>">
                            <i class="fa-solid fa-gauge-high"></i> Dashboard
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="<?= url('admin/cars.php') ?>" class="nav-link <?= ($currentScript === 'cars.php') ? 'active' : '' ?>">
                            <i class="fa-solid fa-car"></i> Cars
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="<?= url('admin/categories.php') ?>" class="nav-link <?= ($currentScript === 'categories.php') ? 'active' : '' ?>">
                            <i class="fa-solid fa-layer-group"></i> Categories
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="<?= url('admin/users.php') ?>" class="nav-link <?= ($currentScript === 'users.php') ? 'active' : '' ?>">
                            <i class="fa-solid fa-users"></i> Customers
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="<?= url('admin/drivers.php') ?>" class="nav-link <?= ($currentScript === 'drivers.php') ? 'active' : '' ?>">
                            <i class="fa-solid fa-id-card"></i> Drivers
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="<?= url('admin/bookings.php') ?>" class="nav-link <?= ($currentScript === 'bookings.php') ? 'active' : '' ?>">
                            <i class="fa-solid fa-calendar-days"></i> Bookings
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="<?= url('admin/payments.php') ?>" class="nav-link <?= ($currentScript === 'payments.php') ? 'active' : '' ?>">
                            <i class="fa-solid fa-receipt"></i> Payments
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="<?= url('admin/reports.php') ?>" class="nav-link <?= ($currentScript === 'reports.php') ? 'active' : '' ?>">
                            <i class="fa-solid fa-chart-pie"></i> Reports
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="<?= url('admin/audit_logs.php') ?>" class="nav-link <?= ($currentScript === 'audit_logs.php') ? 'active' : '' ?>" style="color: #38bdf8;">
                            <i class="fa-solid fa-clipboard-check"></i> Audit Trail
                        </a>
                    </li>

                <?php elseif ($role === 'driver'): ?>
                    <!-- DRIVER NAVIGATION -->
                    <li class="nav-item">
                        <a href="<?= url('driver/dashboard.php') ?>" class="nav-link <?= ($currentScript === 'dashboard.php' && str_contains($_SERVER['SCRIPT_NAME'], 'driver')) ? 'active' : '' ?>">
                            <i class="fa-solid fa-gauge"></i> Dashboard
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="<?= url('driver/trips.php') ?>" class="nav-link <?= ($currentScript === 'trips.php') ? 'active' : '' ?>">
                            <i class="fa-solid fa-route"></i> My Trips
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="<?= url('driver/profile.php') ?>" class="nav-link <?= ($currentScript === 'profile.php') ? 'active' : '' ?>">
                            <i class="fa-solid fa-id-card"></i> Profile
                        </a>
                    </li>
                <?php endif; ?>
            </ul>

            <!-- Auth Actions / User Profile -->
            <div class="nav-auth">
                <?php if (!$loggedIn): ?>
                    <a href="<?= url('login.php') ?>" class="btn btn-outline-primary btn-sm">
                        <i class="fa-solid fa-right-to-bracket"></i> Login
                    </a>
                    <a href="<?= url('register.php') ?>" class="btn btn-primary btn-sm">
                        <i class="fa-solid fa-user-plus"></i> Register
                    </a>
                <?php else: ?>
                    <?php 
                        $unreadNotifs = 0;
                        $notifUrl = '#';
                        if ($role === 'admin') {
                            $unreadNotifs = get_unread_notifications_count(null, true);
                            $notifUrl = url('admin/notifications.php');
                        } elseif ($role === 'customer') {
                            $unreadNotifs = get_unread_notifications_count($currentUser['id'] ?? null, false);
                            $notifUrl = url('customer/notifications.php');
                        }
                    ?>

                    <?php if ($role === 'admin' || $role === 'customer'): ?>
                        <a href="<?= $notifUrl ?>" class="btn btn-secondary btn-sm" style="position: relative; padding: 8px 12px; border-radius: 50px; display: inline-flex; align-items: center; gap: 6px; <?= ($unreadNotifs > 0) ? 'color: #fbbf24; border-color: rgba(245, 158, 11, 0.4);' : '' ?>" title="Notifications">
                            <i class="fa-solid fa-bell"></i>
                            <?php if ($unreadNotifs > 0): ?>
                                <span style="background: #ef4444; color: #fff; font-size: 10px; font-weight: 800; padding: 1px 6px; border-radius: 10px; line-height: 1.2;">
                                    <?= $unreadNotifs ?>
                                </span>
                            <?php endif; ?>
                        </a>
                    <?php endif; ?>

                    <div class="user-badge-container">
                        <div class="user-badge">
                            <div class="user-avatar-small">
                                <i class="fa-solid <?= ($role === 'admin') ? 'fa-shield-halved' : (($role === 'driver') ? 'fa-id-card' : 'fa-user') ?>"></i>
                            </div>
                            <div class="user-meta">
                                <span class="user-name-display"><?= e($currentUser['name']) ?></span>
                                <span class="user-role-tag role-<?= e($role) ?>"><?= e(ucfirst($role)) ?></span>
                            </div>
                        </div>
                        <?php
                            $logoutPath = match ($role) {
                                'admin'  => 'admin/logout.php',
                                'driver' => 'driver/logout.php',
                                default  => 'logout.php'
                            };
                        ?>
                        <a href="<?= url($logoutPath) ?>" class="btn btn-logout-icon" title="Sign Out">
                            <i class="fa-solid fa-power-off"></i>
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>
