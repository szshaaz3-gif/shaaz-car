<?php
/**
 * ==========================================================
 * Car Rental System (CRS) - Admin Drivers Management & Approvals
 * ==========================================================
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireAdmin();

$pdo = getDBConnection();
$message = null;
$error = null;

// Handle Form Actions: Approve, Reject, Add, Edit, Delete
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf_token()) {
        $error = "Security session expired. Please refresh and try again.";
    } else {
        $action = post('action');
        $adminId = getLoggedInId();

        // 1. APPROVE DRIVER APPLICATION
        if ($action === 'approve_driver') {
            $driverId = (int)post('driver_id');
            try {
                $stmtDriver = $pdo->prepare("SELECT name, email, phone, license_no FROM drivers WHERE id = :id LIMIT 1");
                $stmtDriver->execute(['id' => $driverId]);
                $dData = $stmtDriver->fetch();

                $stmtApprove = $pdo->prepare("UPDATE drivers SET status = 'available' WHERE id = :id AND status = 'pending_approval'");
                $stmtApprove->execute(['id' => $driverId]);

                // Record Audit Log Entry
                log_audit_action(
                    $adminId,
                    'driver_approved',
                    'driver',
                    $driverId,
                    "Approved driver application for '{$dData['name']}' ({$dData['email']}, Phone: {$dData['phone']}, Commercial DL: {$dData['license_no']})."
                );

                $message = "Driver application #{$driverId} has been APPROVED! The driver is now active and ready for trip dispatches.";
            } catch (Exception $e) {
                error_log("Approve Driver Error: " . $e->getMessage());
                $error = "Failed to approve driver application.";
            }
        }

        // 2. REJECT DRIVER APPLICATION
        elseif ($action === 'reject_driver') {
            $driverId = (int)post('driver_id');
            try {
                $stmtDriver = $pdo->prepare("SELECT name, email, phone, license_no FROM drivers WHERE id = :id LIMIT 1");
                $stmtDriver->execute(['id' => $driverId]);
                $dData = $stmtDriver->fetch();

                $stmtReject = $pdo->prepare("UPDATE drivers SET status = 'rejected' WHERE id = :id");
                $stmtReject->execute(['id' => $driverId]);

                // Record Audit Log Entry
                log_audit_action(
                    $adminId,
                    'driver_rejected',
                    'driver',
                    $driverId,
                    "Rejected driver application for '{$dData['name']}' ({$dData['email']}, Phone: {$dData['phone']})."
                );

                $message = "Driver application #{$driverId} has been marked as REJECTED.";
            } catch (Exception $e) {
                error_log("Reject Driver Error: " . $e->getMessage());
                $error = "Failed to reject driver application.";
            }
        }

        // 3. EDIT DRIVER
        elseif ($action === 'edit_driver') {
            $driverId    = (int)post('driver_id');
            $name        = trim(post('name', ''));
            $email       = trim(post('email', ''));
            $phone       = trim(post('phone', ''));
            $licenseNo   = trim(post('license_no', ''));
            $experience  = (int)post('experience_years', 1);
            $status      = post('status', 'available');
            $rating      = (float)post('rating', 5.00);
            $newPassword = $_POST['new_password'] ?? '';

            $emailCheck = validate_and_normalize_email($email);
            $phoneCheck = validate_and_normalize_phone($phone);
            $dlCheck = validate_driving_license($licenseNo);

            if (empty($name) || empty($email) || empty($phone) || empty($licenseNo) || $driverId <= 0) {
                $error = "All required fields must be filled.";
            } elseif (!$emailCheck['valid']) {
                $error = $emailCheck['error'];
            } elseif (!$phoneCheck['valid']) {
                $error = $phoneCheck['error'];
            } elseif (!$dlCheck['valid']) {
                $error = $dlCheck['error'];
            } else {
                $email = $emailCheck['normalized'];
                $phone = $phoneCheck['normalized'];
                $licenseNo = $dlCheck['normalized'];

                try {
                    $stmtCheck = $pdo->prepare("SELECT id FROM drivers WHERE (email = :email OR license_no = :license) AND id != :id LIMIT 1");
                    $stmtCheck->execute(['email' => $email, 'license' => $licenseNo, 'id' => $driverId]);
                    if ($stmtCheck->fetch()) {
                        $error = "Another driver already uses this Email or License number.";
                    } else {
                        if (!empty($newPassword)) {
                            if (strlen($newPassword) < 6) {
                                $error = "New password must be at least 6 characters long.";
                            } else {
                                $passwordHash = password_hash($newPassword, PASSWORD_BCRYPT);
                                $stmtUpd = $pdo->prepare("
                                    UPDATE drivers 
                                    SET name = :name, email = :email, phone = :phone, license_no = :license_no, 
                                        experience_years = :experience, status = :status, rating = :rating, password_hash = :pwd
                                    WHERE id = :id
                                ");
                                $stmtUpd->execute([
                                    'name'       => $name,
                                    'email'      => $email,
                                    'phone'      => $phone,
                                    'license_no' => $licenseNo,
                                    'experience' => $experience,
                                    'status'     => $status,
                                    'rating'     => $rating,
                                    'pwd'        => $passwordHash,
                                    'id'         => $driverId
                                ]);
                                
                                log_audit_action($adminId, 'driver_updated', 'driver', $driverId, "Updated profile & password for driver '{$name}' (#{$driverId}).");
                                $message = "Driver profile and password updated successfully.";
                            }
                        } else {
                            $stmtUpd = $pdo->prepare("
                                UPDATE drivers 
                                SET name = :name, email = :email, phone = :phone, license_no = :license_no, 
                                    experience_years = :experience, status = :status, rating = :rating
                                WHERE id = :id
                            ");
                            $stmtUpd->execute([
                                'name'       => $name,
                                'email'      => $email,
                                'phone'      => $phone,
                                'license_no' => $licenseNo,
                                'experience' => $experience,
                                'status'     => $status,
                                'rating'     => $rating,
                                'id'         => $driverId
                            ]);

                            log_audit_action($adminId, 'driver_updated', 'driver', $driverId, "Updated profile for driver '{$name}' (#{$driverId}).");
                            $message = "Driver details updated successfully.";
                        }
                    }
                } catch (Exception $e) {
                    error_log("Edit Driver Error: " . $e->getMessage());
                    $error = "Database error: Could not update driver details.";
                }
            }
        }

        // 5. DELETE DRIVER
        elseif ($action === 'delete_driver') {
            $driverId = (int)post('driver_id');
            try {
                $stmtCheckTrip = $pdo->prepare("SELECT COUNT(*) FROM trips WHERE driver_id = :id AND trip_status IN ('assigned', 'accepted', 'ongoing')");
                $stmtCheckTrip->execute(['id' => $driverId]);
                $activeCount = (int)$stmtCheckTrip->fetchColumn();

                if ($activeCount > 0) {
                    $error = "Cannot delete this driver because they have active/assigned trips in progress.";
                } else {
                    $stmtDriver = $pdo->prepare("SELECT name, email FROM drivers WHERE id = :id LIMIT 1");
                    $stmtDriver->execute(['id' => $driverId]);
                    $dData = $stmtDriver->fetch();

                    $stmtDel = $pdo->prepare("DELETE FROM drivers WHERE id = :id");
                    $stmtDel->execute(['id' => $driverId]);

                    log_audit_action($adminId, 'driver_deleted', 'driver', $driverId, "Deleted driver record #{$driverId} (" . ($dData['name'] ?? 'Unknown') . ").");
                    $message = "Driver #{$driverId} removed from roster.";
                }
            } catch (Exception $e) {
                error_log("Delete Driver Error: " . $e->getMessage());
                $error = "Cannot delete driver due to relational integrity constraints.";
            }
        }
    }
}

// Fetch filter param
$currentFilter = get('filter', 'all');

// Fetch all drivers with trip stats
$drivers = $pdo->query("
    SELECT d.*, 
           COUNT(t.id) AS total_trips,
           SUM(CASE WHEN t.trip_status = 'completed' THEN 1 ELSE 0 END) AS completed_trips,
           SUM(CASE WHEN t.trip_status IN ('assigned', 'accepted', 'ongoing') THEN 1 ELSE 0 END) AS active_trips
    FROM drivers d
    LEFT JOIN trips t ON d.id = t.driver_id
    GROUP BY d.id
    ORDER BY 
        CASE WHEN d.status = 'pending_approval' THEN 0 ELSE 1 END,
        d.id DESC
")->fetchAll();

// Counts for KPI & Tabs
$totalCount = count($drivers);
$pendingCount = 0;
$availableCount = 0;
$onTripCount = 0;
$offDutyCount = 0;

foreach ($drivers as $d) {
    if ($d['status'] === 'pending_approval') $pendingCount++;
    elseif ($d['status'] === 'available') $availableCount++;
    elseif ($d['status'] === 'on_trip') $onTripCount++;
    elseif ($d['status'] === 'off_duty' || $d['status'] === 'rejected') $offDutyCount++;
}

// Filter the active view
$filteredDrivers = array_filter($drivers, function($d) use ($currentFilter) {
    if ($currentFilter === 'pending') return $d['status'] === 'pending_approval';
    if ($currentFilter === 'available') return $d['status'] === 'available';
    if ($currentFilter === 'on_trip') return $d['status'] === 'on_trip';
    if ($currentFilter === 'off_duty') return in_array($d['status'], ['off_duty', 'rejected']);
    return true;
});

$pageTitle = "Manage Drivers & Approvals";
include __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-header">
    <div class="dashboard-title">
        <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 4px;">
            <span class="badge badge-warning"><i class="fa-solid fa-id-card"></i> Chauffeurs Roster</span>
            <?php if ($pendingCount > 0): ?>
                <span class="badge badge-warning" style="background: rgba(245, 158, 11, 0.2); border: 1px solid #f59e0b; color: #fbbf24; animation: pulse 2s infinite;">
                    <i class="fa-solid fa-bell"></i> <?= $pendingCount ?> Pending Approval<?= $pendingCount > 1 ? 's' : '' ?>
                </span>
            <?php else: ?>
                <span class="badge badge-success"><i class="fa-solid fa-circle-check"></i> Roster Verified</span>
            <?php endif; ?>
        </div>
        <h1>Driver Management &amp; Approvals</h1>
        <p>Review public driver registration applications, approve commercial licenses, and manage duty rosters.</p>
    </div>
    <div style="display: flex; gap: 10px; flex-wrap: wrap;">
        <a href="<?= url('admin/bookings.php') ?>" class="btn btn-secondary btn-sm">
            <i class="fa-solid fa-route"></i> Trip Assignments
        </a>
    </div>
</div>

<?php if ($message): ?>
    <div class="alert alert-success" style="margin-bottom: 20px;">
        <i class="fa-solid fa-circle-check" style="font-size: 18px; margin-top: 2px;"></i>
        <div><?= e($message) ?></div>
    </div>
<?php endif; ?>

<?php if ($error): ?>
    <div class="alert alert-danger" style="margin-bottom: 20px;">
        <i class="fa-solid fa-circle-exclamation" style="font-size: 18px; margin-top: 2px;"></i>
        <div><?= e($error) ?></div>
    </div>
<?php endif; ?>

<!-- Top Stat Metrics Grid -->
<div class="stat-cards-grid" style="margin-bottom: 24px;">
    <div class="stat-card">
        <div class="stat-card-icon" style="background: rgba(2, 132, 199, 0.15); color: #38bdf8;">
            <i class="fa-solid fa-users"></i>
        </div>
        <div class="stat-card-val"><?= $totalCount ?></div>
        <div class="stat-card-label">Total Registered Drivers</div>
    </div>

    <div class="stat-card" style="<?= $pendingCount > 0 ? 'border: 1px solid rgba(245, 158, 11, 0.4);' : '' ?>">
        <div class="stat-card-icon" style="background: rgba(245, 158, 11, 0.15); color: #fbbf24;">
            <i class="fa-solid fa-user-clock"></i>
        </div>
        <div class="stat-card-val" style="color: #fbbf24;"><?= $pendingCount ?></div>
        <div class="stat-card-label">Pending Applications</div>
    </div>

    <div class="stat-card">
        <div class="stat-card-icon" style="background: rgba(16, 185, 129, 0.15); color: #34d399;">
            <i class="fa-solid fa-circle-check"></i>
        </div>
        <div class="stat-card-val" style="color: #34d399;"><?= $availableCount ?></div>
        <div class="stat-card-label">Active &amp; Available</div>
    </div>

    <div class="stat-card">
        <div class="stat-card-icon" style="background: rgba(168, 85, 247, 0.15); color: #c084fc;">
            <i class="fa-solid fa-route"></i>
        </div>
        <div class="stat-card-val"><?= $onTripCount ?></div>
        <div class="stat-card-label">Currently On Trip</div>
    </div>
</div>

<!-- Pending Approvals Highlight Banner (if any) -->
<?php if ($pendingCount > 0 && $currentFilter !== 'pending'): ?>
    <div class="alert alert-warning" style="margin-bottom: 24px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; background: rgba(245, 158, 11, 0.1); border: 1px solid rgba(245, 158, 11, 0.3);">
        <div style="display: flex; align-items: center; gap: 12px;">
            <i class="fa-solid fa-triangle-exclamation" style="font-size: 22px; color: #fbbf24;"></i>
            <div>
                <strong style="color: #fff;">Action Required:</strong> 
                You have <strong style="color: #fbbf24;"><?= $pendingCount ?> driver application<?= $pendingCount > 1 ? 's' : '' ?></strong> awaiting license verification and approval.
            </div>
        </div>
        <a href="drivers.php?filter=pending" class="btn btn-warning btn-sm" style="background: #f59e0b; color: #000; font-weight: 700; border: none;">
            <i class="fa-solid fa-user-check"></i> Review Pending Applications
        </a>
    </div>
<?php endif; ?>

<!-- Filter Tabs -->
<div style="display: flex; gap: 8px; margin-bottom: 20px; flex-wrap: wrap;">
    <a href="drivers.php?filter=all" class="btn btn-sm <?= $currentFilter === 'all' ? 'btn-primary' : 'btn-secondary' ?>" style="font-size: 13px;">
        <i class="fa-solid fa-list"></i> All Drivers (<?= $totalCount ?>)
    </a>
    <a href="drivers.php?filter=pending" class="btn btn-sm <?= $currentFilter === 'pending' ? 'btn-primary' : 'btn-secondary' ?>" style="font-size: 13px; <?= $pendingCount > 0 ? 'border-color: rgba(245, 158, 11, 0.5); color: #fbbf24;' : '' ?>">
        <i class="fa-solid fa-user-clock"></i> Pending Approvals (<?= $pendingCount ?>)
    </a>
    <a href="drivers.php?filter=available" class="btn btn-sm <?= $currentFilter === 'available' ? 'btn-primary' : 'btn-secondary' ?>" style="font-size: 13px;">
        <i class="fa-solid fa-circle-check"></i> Available (<?= $availableCount ?>)
    </a>
    <a href="drivers.php?filter=on_trip" class="btn btn-sm <?= $currentFilter === 'on_trip' ? 'btn-primary' : 'btn-secondary' ?>" style="font-size: 13px;">
        <i class="fa-solid fa-route"></i> On Trip (<?= $onTripCount ?>)
    </a>
    <a href="drivers.php?filter=off_duty" class="btn btn-sm <?= $currentFilter === 'off_duty' ? 'btn-primary' : 'btn-secondary' ?>" style="font-size: 13px;">
        <i class="fa-solid fa-moon"></i> Off Duty / Rejected (<?= $offDutyCount ?>)
    </a>
</div>

<div class="glass-card" style="padding: 0; overflow-x: auto;">
    <table style="width: 100%; border-collapse: collapse; font-size: 14px; text-align: left;">
        <thead>
            <tr style="background: rgba(255, 255, 255, 0.04); border-bottom: 1px solid var(--border-color); color: var(--text-muted); font-size: 12px; text-transform: uppercase;">
                <th style="padding: 16px 20px;">#ID</th>
                <th style="padding: 16px 20px;">Driver Details</th>
                <th style="padding: 16px 20px;">Contact (Email / Phone)</th>
                <th style="padding: 16px 20px;">Commercial License</th>
                <th style="padding: 16px 20px;">Experience</th>
                <th style="padding: 16px 20px;">Rating</th>
                <th style="padding: 16px 20px;">Duty Status</th>
                <th style="padding: 16px 20px;">Trips</th>
                <th style="padding: 16px 20px; text-align: right;">Administrative Action</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($filteredDrivers)): ?>
                <tr>
                    <td colspan="9" style="text-align: center; padding: 40px; color: var(--text-muted);">
                        <i class="fa-solid fa-id-card" style="font-size: 32px; margin-bottom: 10px; display: block;"></i>
                        No drivers matching the selected filter.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($filteredDrivers as $d): ?>
                    <tr style="border-bottom: 1px solid var(--border-color); <?= ($d['status'] === 'pending_approval') ? 'background: rgba(245, 158, 11, 0.04);' : '' ?>">
                        <td style="padding: 16px 20px; font-weight: 700; color: var(--text-muted);">#<?= $d['id'] ?></td>
                        
                        <td style="padding: 16px 20px;">
                            <div style="display: flex; align-items: center; gap: 10px;">
                                <div style="width: 36px; height: 36px; border-radius: 50%; background: <?= ($d['status'] === 'pending_approval') ? 'linear-gradient(135deg, #f59e0b, #d97706)' : 'linear-gradient(135deg, #10b981, #059669)' ?>; display: flex; align-items: center; justify-content: center; font-size: 14px; color: #fff; font-weight: 700;">
                                    <?= strtoupper(substr($d['name'], 0, 1)) ?>
                                </div>
                                <div>
                                    <strong style="color: #fff; display: block; font-size: 14px;"><?= e($d['name']) ?></strong>
                                    <span style="font-size: 11px; color: var(--text-muted);">Applied <?= format_date($d['created_at']) ?></span>
                                </div>
                            </div>
                        </td>

                        <td style="padding: 16px 20px;">
                            <div style="color: #fff; font-size: 13px;"><i class="fa-solid fa-envelope" style="color: var(--primary); font-size: 11px; margin-right: 4px;"></i> <?= e($d['email']) ?></div>
                            <div style="color: var(--text-secondary); font-size: 12px; margin-top: 2px;"><i class="fa-solid fa-phone" style="color: #34d399; font-size: 11px; margin-right: 4px;"></i> <?= e($d['phone']) ?></div>
                        </td>

                        <td style="padding: 16px 20px; font-family: monospace; font-size: 13px; color: #38bdf8;">
                            <i class="fa-solid fa-id-card-clip"></i> <?= e($d['license_no']) ?>
                        </td>

                        <td style="padding: 16px 20px; font-size: 13px; color: var(--text-secondary);">
                            <?= $d['experience_years'] ?> Years
                        </td>

                        <td style="padding: 16px 20px; color: #fbbf24; font-weight: 600;">
                            <i class="fa-solid fa-star"></i> <?= number_format((float)$d['rating'], 2) ?>
                        </td>

                        <td style="padding: 16px 20px;">
                            <?= render_status_badge($d['status']) ?>
                        </td>

                        <td style="padding: 16px 20px; font-size: 13px;">
                            <span style="color: #fff; font-weight: 600;"><?= (int)$d['total_trips'] ?></span> total
                            <?php if ($d['active_trips'] > 0): ?>
                                <span class="badge badge-warning" style="font-size: 10px; margin-left: 4px;"><?= $d['active_trips'] ?> Active</span>
                            <?php endif; ?>
                        </td>

                        <td style="padding: 16px 20px; text-align: right;">
                            <div style="display: flex; gap: 6px; justify-content: flex-end; align-items: center; flex-wrap: wrap;">
                                
                                <?php if ($d['status'] === 'pending_approval'): ?>
                                    <!-- ONE-CLICK APPROVE BUTTON -->
                                    <form method="POST" action="drivers.php" style="display: inline;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="approve_driver">
                                        <input type="hidden" name="driver_id" value="<?= $d['id'] ?>">
                                        <button type="submit" class="btn btn-primary btn-sm" style="padding: 6px 12px; font-size: 12px; background: linear-gradient(135deg, #10b981, #059669); font-weight: 600;">
                                            <i class="fa-solid fa-check"></i> Approve
                                        </button>
                                    </form>

                                    <!-- ONE-CLICK REJECT BUTTON -->
                                    <form method="POST" action="drivers.php" style="display: inline;" onsubmit="return confirm('Are you sure you want to reject this driver application?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="reject_driver">
                                        <input type="hidden" name="driver_id" value="<?= $d['id'] ?>">
                                        <button type="submit" class="btn btn-secondary btn-sm" style="padding: 6px 10px; font-size: 12px; color: #f87171; border-color: rgba(239, 68, 68, 0.3);">
                                            <i class="fa-solid fa-xmark"></i> Reject
                                        </button>
                                    </form>

                                <?php elseif ($d['status'] === 'rejected'): ?>
                                    <form method="POST" action="drivers.php" style="display: inline;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="approve_driver">
                                        <input type="hidden" name="driver_id" value="<?= $d['id'] ?>">
                                        <button type="submit" class="btn btn-secondary btn-sm" style="padding: 6px 10px; font-size: 12px; color: #34d399; border-color: rgba(52, 211, 153, 0.3);">
                                            <i class="fa-solid fa-rotate-left"></i> Re-Approve
                                        </button>
                                    </form>
                                <?php endif; ?>

                                <!-- EDIT MODAL TRIGGER -->
                                <button type="button" class="btn btn-secondary btn-sm" onclick="openEditModal(<?= htmlspecialchars(json_encode($d), ENT_QUOTES, 'UTF-8') ?>)" style="padding: 6px 10px; font-size: 12px;" title="Edit Driver">
                                    <i class="fa-solid fa-pen-to-square"></i> Edit
                                </button>

                                <!-- DELETE BUTTON -->
                                <form method="POST" action="drivers.php" style="display: inline;" onsubmit="return confirm('Are you sure you want to remove driver <?= e($d['name']) ?>?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_driver">
                                    <input type="hidden" name="driver_id" value="<?= $d['id'] ?>">
                                    <button type="submit" class="btn btn-secondary btn-sm" style="padding: 6px 10px; font-size: 12px; color: #f87171; border-color: rgba(239, 68, 68, 0.3);" title="Delete Driver">
                                        <i class="fa-solid fa-trash"></i>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- ======================================================= -->
<!-- MODAL: EDIT DRIVER                                      -->
<!-- ======================================================= -->
<div id="editModal" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.8); z-index: 9999; backdrop-filter: blur(8px); justify-content: center; align-items: center; padding: 20px; overflow-y: auto;">
    <div class="glass-card" style="background: #111827; border: 1px solid rgba(255,255,255,0.15); max-width: 580px; width: 100%; padding: 30px; box-shadow: 0 25px 50px rgba(0,0,0,0.7); margin: auto;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; border-bottom: 1px solid var(--border-color); padding-bottom: 14px;">
            <div style="display: flex; align-items: center; gap: 10px;">
                <div style="width: 36px; height: 36px; border-radius: 8px; background: linear-gradient(135deg, var(--primary), #38bdf8); display: flex; align-items: center; justify-content: center; color: #fff;">
                    <i class="fa-solid fa-pen-to-square"></i>
                </div>
                <h3 style="font-size: 18px; color: #fff; margin: 0;">Edit Driver Profile &amp; Status</h3>
            </div>
            <button type="button" onclick="closeEditModal()" style="background: none; border: none; color: var(--text-muted); font-size: 20px; cursor: pointer;">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <form method="POST" action="drivers.php" autocomplete="off">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="edit_driver">
            <input type="hidden" name="driver_id" id="edit_id">

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="edit_name">Full Name <span class="req">*</span></label>
                    <input type="text" id="edit_name" name="name" class="form-control" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="edit_email">Email Address <span class="req">*</span></label>
                    <input type="email" id="edit_email" name="email" class="form-control" required>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="edit_phone">Phone Number <span class="req">*</span></label>
                    <input type="text" id="edit_phone" name="phone" class="form-control" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="edit_license">Commercial License No <span class="req">*</span></label>
                    <input type="text" id="edit_license" name="license_no" class="form-control" required>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="edit_exp">Experience (Years)</label>
                    <input type="number" id="edit_exp" name="experience_years" class="form-control" min="0" max="50" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="edit_rating">Rating (1-5)</label>
                    <input type="number" step="0.1" id="edit_rating" name="rating" class="form-control" min="1" max="5">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="edit_status">Duty Status</label>
                    <select id="edit_status" name="status" class="form-control">
                        <option value="available">Available</option>
                        <option value="pending_approval">Pending Approval</option>
                        <option value="on_trip">On Trip</option>
                        <option value="off_duty">Off Duty</option>
                        <option value="rejected">Rejected</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="edit_new_password">Reset Password (Optional)</label>
                    <input type="password" id="edit_new_password" name="new_password" class="form-control" placeholder="Leave blank to keep current">
                </div>
            </div>

            <div style="display: flex; gap: 12px; margin-top: 24px;">
                <button type="submit" class="btn btn-primary" style="flex-grow: 1;">
                    <i class="fa-solid fa-save"></i> Save Changes
                </button>
                <button type="button" class="btn btn-secondary" onclick="closeEditModal()">
                    Cancel
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openEditModal(d) {
    document.getElementById('edit_id').value = d.id;
    document.getElementById('edit_name').value = d.name;
    document.getElementById('edit_email').value = d.email;
    document.getElementById('edit_phone').value = d.phone;
    document.getElementById('edit_license').value = d.license_no;
    document.getElementById('edit_exp').value = d.experience_years;
    document.getElementById('edit_rating').value = d.rating;
    document.getElementById('edit_status').value = d.status;
    document.getElementById('edit_new_password').value = '';

    document.getElementById('editModal').style.display = 'flex';
}
function closeEditModal() {
    document.getElementById('editModal').style.display = 'none';
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
