<?php
/**
 * ==========================================================
 * Car Rental System (CRS) - Driver Dashboard (Phase 2 Placeholder)
 * ==========================================================
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

// Strict Role Guard: Driver Only
requireDriver();

$driver = getLoggedInUser();
$driverId = getLoggedInId();

// Fetch driver details from database
$pdo = getDBConnection();
$stmt = $pdo->prepare("SELECT * FROM drivers WHERE id = :id LIMIT 1");
$stmt->execute(['id' => $driverId]);
$driverProfile = $stmt->fetch() ?: $driver;

// Count assigned and completed trips
$stmtAssigned = $pdo->prepare("SELECT COUNT(*) FROM trips WHERE driver_id = :id AND trip_status IN ('assigned', 'accepted', 'ongoing')");
$stmtAssigned->execute(['id' => $driverId]);
$activeTrips = (int)$stmtAssigned->fetchColumn();

$stmtCompleted = $pdo->prepare("SELECT COUNT(*) FROM trips WHERE driver_id = :id AND trip_status = 'completed'");
$stmtCompleted->execute(['id' => $driverId]);
$completedTrips = (int)$stmtCompleted->fetchColumn();

$pageTitle = "Driver Workstation";
include __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-header">
    <div class="dashboard-title">
        <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 4px;">
            <span class="badge badge-success"><i class="fa-solid fa-id-card"></i> Driver Portal</span>
            <?= render_status_badge($driverProfile['status'] ?? 'available') ?>
        </div>
        <h1>Welcome, Driver <?= e($driverProfile['name'] ?? 'Chauffeur') ?></h1>
        <p>Manage your assigned ride itineraries, start trips with odometer tracking, and finalize journeys.</p>
    </div>
    <div style="display: flex; gap: 10px; flex-wrap: wrap;">
        <a href="<?= url('driver/trips.php') ?>" class="btn btn-primary btn-sm" style="background: linear-gradient(135deg, #10b981, #059669);">
            <i class="fa-solid fa-route"></i> View Assigned Trips
        </a>
        <a href="<?= url('driver/logout.php') ?>" class="btn btn-secondary btn-sm" style="color: #f87171; border-color: rgba(239, 68, 68, 0.3);">
            <i class="fa-solid fa-power-off"></i> Logout
        </a>
    </div>
</div>

<div class="stat-cards-grid">
    <div class="stat-card">
        <div class="stat-card-icon" style="background: rgba(16, 185, 129, 0.15); color: #34d399;">
            <i class="fa-solid fa-route"></i>
        </div>
        <div class="stat-card-val"><?= $activeTrips ?></div>
        <div class="stat-card-label">Active / Pending Trips</div>
    </div>

    <div class="stat-card">
        <div class="stat-card-icon" style="background: rgba(2, 132, 199, 0.15); color: #38bdf8;">
            <i class="fa-solid fa-flag-checkered"></i>
        </div>
        <div class="stat-card-val"><?= $completedTrips ?></div>
        <div class="stat-card-label">Completed Journeys</div>
    </div>

    <div class="stat-card">
        <div class="stat-card-icon" style="background: rgba(245, 158, 11, 0.15); color: #fbbf24;">
            <i class="fa-solid fa-star"></i>
        </div>
        <div class="stat-card-val"><?= number_format((float)($driverProfile['rating'] ?? 5.00), 2) ?> / 5.0</div>
        <div class="stat-card-label">Driver Performance Rating</div>
    </div>

    <div class="stat-card">
        <div class="stat-card-icon" style="background: rgba(168, 85, 247, 0.15); color: #c084fc;">
            <i class="fa-solid fa-address-card"></i>
        </div>
        <div class="stat-card-val" style="font-size: 16px; font-family: monospace;"><?= e($driverProfile['license_no'] ?? 'N/A') ?></div>
        <div class="stat-card-label">Commercial License No</div>
    </div>
</div>

<div class="glass-card" style="margin-top: 20px;">
    <h3 style="font-size: 18px; margin-bottom: 8px;"><i class="fa-solid fa-road" style="color: #34d399;"></i> Driver Duty Actions</h3>
    <p style="color: var(--text-secondary); font-size: 14px; margin-bottom: 20px;">
        Authentication verified. Driver trip acceptance, live odometer meter readings, and trip completion lifecycles will be connected in subsequent phases.
    </p>

    <div class="quick-actions-grid">
        <a href="<?= url('driver/trips.php') ?>" class="action-card">
            <i class="fa-solid fa-calendar-check" style="color: #34d399;"></i>
            <strong>Assigned Trips</strong>
            <span style="font-size: 12px; color: var(--text-secondary);">View pickup &amp; drop routes</span>
        </a>
        <a href="<?= url('driver/profile.php') ?>" class="action-card">
            <i class="fa-solid fa-user-circle" style="color: #34d399;"></i>
            <strong>Driver Profile</strong>
            <span style="font-size: 12px; color: var(--text-secondary);">License info &amp; experience</span>
        </a>
        <a href="<?= url('driver/logout.php') ?>" class="action-card" style="border-color: rgba(239,68,68,0.2);">
            <i class="fa-solid fa-power-off" style="color: #f87171;"></i>
            <strong style="color: #f87171;">Sign Out</strong>
            <span style="font-size: 12px; color: var(--text-secondary);">End driver session</span>
        </a>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
