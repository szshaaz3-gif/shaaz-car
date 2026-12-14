<?php
/**
 * ==========================================================
 * Car Rental System (CRS) - Driver Profile
 * ==========================================================
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireDriver();

$pdo = getDBConnection();
$driverId = getLoggedInId();

$stmt = $pdo->prepare("SELECT * FROM drivers WHERE id = :id LIMIT 1");
$stmt->execute(['id' => $driverId]);
$driver = $stmt->fetch();

$pageTitle = "Driver Profile";
include __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-header">
    <div class="dashboard-title">
        <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 4px;">
            <span class="badge badge-success"><i class="fa-solid fa-id-card"></i> Driver Credentials</span>
            <?= render_status_badge($driver['status'] ?? 'available') ?>
        </div>
        <h1>Driver Profile</h1>
        <p>Commercial license details, experience, customer rating, and account information.</p>
    </div>
</div>

<div class="glass-card" style="max-width: 700px; margin-bottom: 50px;">
    <div style="display: flex; align-items: center; gap: 20px; margin-bottom: 30px; border-bottom: 1px solid var(--border-color); padding-bottom: 20px;">
        <div style="width: 64px; height: 64px; border-radius: 50%; background: linear-gradient(135deg, #10b981, #059669); display: flex; align-items: center; justify-content: center; font-size: 26px; color: #fff;">
            <i class="fa-solid fa-id-card"></i>
        </div>
        <div>
            <h2 style="font-size: 22px; margin-bottom: 4px;"><?= e($driver['name']) ?></h2>
            <div style="display: flex; gap: 10px; align-items: center;">
                <span class="badge badge-warning"><i class="fa-solid fa-star"></i> <?= number_format((float)$driver['rating'], 2) ?> / 5.0 Rating</span>
                <span style="font-size: 13px; color: var(--text-muted);"><?= $driver['experience_years'] ?> Years Experience</span>
            </div>
        </div>
    </div>

    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
        <div class="form-group">
            <label class="form-label">Full Name</label>
            <input type="text" class="form-control" value="<?= e($driver['name']) ?>" readonly>
        </div>

        <div class="form-group">
            <label class="form-label">Email Address</label>
            <input type="email" class="form-control" value="<?= e($driver['email']) ?>" readonly>
        </div>

        <div class="form-group">
            <label class="form-label">Phone Number</label>
            <input type="text" class="form-control" value="<?= e($driver['phone']) ?>" readonly>
        </div>

        <div class="form-group">
            <label class="form-label">Commercial License Number</label>
            <input type="text" class="form-control" value="<?= e($driver['license_no']) ?>" readonly>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
