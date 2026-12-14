<?php
/**
 * ==========================================================
 * Car Rental System (CRS) - Admin Analytical Reports
 * ==========================================================
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireAdmin();

$pdo = getDBConnection();
$totalRevenue = (float)$pdo->query("SELECT SUM(amount) FROM payments WHERE payment_status = 'paid'")->fetchColumn();
$totalBookings = (int)$pdo->query("SELECT COUNT(*) FROM bookings")->fetchColumn();
$totalCars = (int)$pdo->query("SELECT COUNT(*) FROM cars")->fetchColumn();
$totalUsers = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();

$pageTitle = "Analytical Reports";
include __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-header">
    <div class="dashboard-title">
        <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 4px;">
            <span class="badge badge-warning"><i class="fa-solid fa-chart-pie"></i> Executive Reports</span>
            <span class="badge badge-success">Live Analytics</span>
        </div>
        <h1>System Reports &amp; Analytics</h1>
        <p>Key performance indicators, fleet utilization summary, and revenue analytics.</p>
    </div>
</div>

<div class="stat-cards-grid">
    <div class="stat-card">
        <div class="stat-card-icon" style="background: rgba(16, 185, 129, 0.15); color: #34d399;">
            <i class="fa-solid fa-wallet"></i>
        </div>
        <div class="stat-card-val"><?= format_currency($totalRevenue) ?></div>
        <div class="stat-card-label">Total Realized Revenue</div>
    </div>

    <div class="stat-card">
        <div class="stat-card-icon" style="background: rgba(2, 132, 199, 0.15); color: #38bdf8;">
            <i class="fa-solid fa-calendar-check"></i>
        </div>
        <div class="stat-card-val"><?= $totalBookings ?></div>
        <div class="stat-card-label">Completed &amp; Active Bookings</div>
    </div>

    <div class="stat-card">
        <div class="stat-card-icon" style="background: rgba(245, 158, 11, 0.15); color: #fbbf24;">
            <i class="fa-solid fa-car"></i>
        </div>
        <div class="stat-card-val"><?= $totalCars ?></div>
        <div class="stat-card-label">Fleet Capacity</div>
    </div>

    <div class="stat-card">
        <div class="stat-card-icon" style="background: rgba(168, 85, 247, 0.15); color: #c084fc;">
            <i class="fa-solid fa-users"></i>
        </div>
        <div class="stat-card-val"><?= $totalUsers ?></div>
        <div class="stat-card-label">Customer Base</div>
    </div>
</div>

<div class="glass-card" style="margin-top: 20px;">
    <h3 style="font-size: 18px; margin-bottom: 8px;"><i class="fa-solid fa-file-lines" style="color: var(--accent);"></i> Academic Project Report &amp; Metrics</h3>
    <p style="color: var(--text-secondary); font-size: 14px; line-height: 1.7;">
        Full interactive Chart.js revenue time-series visualizations, date-range filters, and export-to-PDF / CSV report generation tools will be integrated in subsequent phases.
    </p>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
