<?php
/**
 * ==========================================================
 * Car Rental System (CRS) - Admin Bookings & Vehicle Returns
 * ==========================================================
 * Provides complete booking management:
 * - User-Controlled Driver Assignment Business Rules (Self-Drive vs With Driver)
 * - Actual Vehicle Return Tracking (actual_return_date)
 * - "Mark as Returned" workflow (returns car, frees driver, finalizes trip)
 * - Dynamic Overdue Detection & Late Return Reminders to Customers
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireAdmin();

$pdo = getDBConnection();
$message = null;
$error = null;
$adminId = getLoggedInId();

// ==========================================================
// HANDLE FORM ACTIONS: ASSIGN DRIVER, MARK RETURNED, SEND REMINDER
// ==========================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf_token()) {
        $error = "Security session expired. Please refresh and try again.";
    } else {
        $action = post('action');

        // ------------------------------------------------------
        // 1. DRIVER APPOINTMENT & STATUS UPDATE
        // ------------------------------------------------------
        if ($action === 'assign_driver') {
            $bookingId = (int)post('booking_id');
            $driverId  = (int)post('driver_id', 0);
            $newStatus = post('booking_status', 'confirmed');

            $stmtChk = $pdo->prepare("SELECT * FROM bookings WHERE id = :id LIMIT 1");
            $stmtChk->execute(['id' => $bookingId]);
            $targetBooking = $stmtChk->fetch();

            if (!$targetBooking) {
                $error = "Selected booking not found.";
            } else {
                $isDriverRequired = (bool)($targetBooking['driver_required'] ?? $targetBooking['with_driver'] ?? 0);

                if (!$isDriverRequired && $driverId > 0) {
                    $error = "Business Rule Violation: Booking #{$targetBooking['booking_code']} was created as 'Self-Drive'. You cannot appoint a driver to a Self-Drive reservation.";
                } elseif ($isDriverRequired && $driverId > 0 && !is_driver_available_for_schedule($driverId, $targetBooking['pickup_datetime'], $targetBooking['return_datetime'], $bookingId)) {
                    $error = "Driver Assignment Blocked: The selected chauffeur already has another active or overlapping trip scheduled during this reservation window (" . format_datetime($targetBooking['pickup_datetime']) . " to " . format_datetime($targetBooking['return_datetime']) . "). Please select a different available driver.";
                } else {
                    try {
                        $pdo->beginTransaction();

                        if ($isDriverRequired && $driverId > 0) {
                            // Generate a NEW unique random 6-digit Trip Verification Code
                            $verificationCode = generate_trip_verification_code();

                            $stmtUpd = $pdo->prepare("
                                UPDATE bookings 
                                SET driver_id = :driver_id, 
                                    booking_status = :status,
                                    verification_code = :vcode,
                                    verification_code_status = 'pending',
                                    code_verified_at = NULL,
                                    failed_verification_attempts = 0
                                WHERE id = :id
                            ");
                            $stmtUpd->execute([
                                'driver_id' => $driverId,
                                'status'    => $newStatus,
                                'vcode'     => $verificationCode,
                                'id'        => $bookingId
                            ]);

                            $stmtTrip = $pdo->prepare("
                                INSERT INTO trips (booking_id, driver_id, trip_status, trip_notes)
                                VALUES (:booking_id, :driver_id, 'assigned', 'Appointed by Administrator')
                                ON DUPLICATE KEY UPDATE driver_id = :driver_id2, trip_status = 'assigned'
                            ");
                            $stmtTrip->execute(['booking_id' => $bookingId, 'driver_id' => $driverId, 'driver_id2' => $driverId]);

                            $pdo->prepare("UPDATE drivers SET status = 'available' WHERE id = :id")->execute(['id' => $driverId]);

                            // Send customer notification with the new verification code
                            create_notification(
                                (int)$targetBooking['user_id'],
                                "A certified chauffeur has been appointed for your Booking #{$targetBooking['booking_code']}. Your Trip Verification Code is: {$verificationCode}. Give this code to your driver at pickup to start your trip.",
                                "driver_assigned"
                            );

                            // Send notification to assigned driver
                            create_notification(
                                null,
                                "New trip dispatch assignment for Booking #{$targetBooking['booking_code']}. Please review your assigned trips in the driver portal.",
                                "trip_assigned"
                            );

                            log_audit_action(
                                $adminId,
                                'driver_assigned',
                                'booking',
                                $bookingId,
                                "Assigned driver #{$driverId} to booking #{$targetBooking['booking_code']}. Generated unique Trip Verification Code."
                            );

                            $message = "Chauffeur successfully appointed to Booking #{$targetBooking['booking_code']}! A new unique 6-digit Trip Verification Code has been generated for the customer.";
                        } else {
                            if (!$isDriverRequired) {
                                $stmtUpd = $pdo->prepare("
                                    UPDATE bookings 
                                    SET driver_id = NULL, 
                                        booking_status = :status,
                                        verification_code = NULL,
                                        verification_code_status = 'pending',
                                        code_verified_at = NULL,
                                        failed_verification_attempts = 0
                                    WHERE id = :id
                                ");
                                $stmtUpd->execute(['status' => $newStatus, 'id' => $bookingId]);
                                $pdo->prepare("DELETE FROM trips WHERE booking_id = :booking_id")->execute(['booking_id' => $bookingId]);
                            } else {
                                $stmtUpd = $pdo->prepare("UPDATE bookings SET booking_status = :status WHERE id = :id");
                                $stmtUpd->execute(['status' => $newStatus, 'id' => $bookingId]);
                            }

                            log_audit_action(
                                $adminId,
                                'booking_status_updated',
                                'booking',
                                $bookingId,
                                "Updated status of booking #{$targetBooking['booking_code']} to '{$newStatus}'."
                            );

                            $message = "Booking #{$targetBooking['booking_code']} status updated to " . ucfirst($newStatus) . ".";
                        }

                        $pdo->commit();
                    } catch (Exception $e) {
                        if ($pdo->inTransaction()) $pdo->rollBack();
                        error_log("Driver assignment error: " . $e->getMessage());
                        $error = "Failed to update booking: " . $e->getMessage();
                    }
                }
            }
        }

        // ------------------------------------------------------
        // ------------------------------------------------------
        // 2. MARK VEHICLE AS RETURNED
        // ------------------------------------------------------
        elseif ($action === 'mark_returned') {
            $bookingId = (int)post('booking_id');

            $stmtChk = $pdo->prepare("
                SELECT b.*, c.brand AS car_brand, c.name AS car_name, c.id AS car_id, u.name AS user_name, u.email AS user_email
                FROM bookings b
                JOIN cars c ON b.car_id = c.id
                JOIN users u ON b.user_id = u.id
                WHERE b.id = :id LIMIT 1
            ");
            $stmtChk->execute(['id' => $bookingId]);
            $bRecord = $stmtChk->fetch();

            if (!$bRecord) {
                $error = "Booking not found.";
            } elseif (!empty($bRecord['actual_return_date']) || $bRecord['booking_status'] === 'returned') {
                $error = "Vehicle for Booking #{$bRecord['booking_code']} has already been marked as returned on " . format_datetime($bRecord['actual_return_date'] ?? date('Y-m-d H:i:s')) . ".";
            } elseif (time() < strtotime($bRecord['return_datetime'])) {
                $error = "Return not allowed before scheduled drop-off time.";
            } else {
                try {
                    $pdo->beginTransaction();

                    $nowStr = date('Y-m-d H:i:s');
                    $lateInfo = calculate_late_fee($bRecord['return_datetime'], $nowStr, 500.00);
                    $lateFee = $lateInfo['late_fee'];

                    // 1. Record actual_return_date, mark booking as returned and store late fee
                    $stmtReturn = $pdo->prepare("
                        UPDATE bookings 
                        SET actual_return_date = :now_time, 
                            booking_status = 'returned',
                            late_fee = :late_fee 
                        WHERE id = :id
                    ");
                    $stmtReturn->execute([
                        'now_time' => $nowStr,
                        'late_fee' => $lateFee,
                        'id'       => $bookingId
                    ]);

                    // 2. Make car available again
                    $pdo->prepare("UPDATE cars SET status = 'available' WHERE id = :car_id")->execute(['car_id' => $bRecord['car_id']]);

                    // 3. If driver assigned: mark driver available and complete trip
                    if (!empty($bRecord['driver_id'])) {
                        $pdo->prepare("UPDATE drivers SET status = 'available' WHERE id = :d_id")->execute(['d_id' => $bRecord['driver_id']]);
                        $pdo->prepare("
                            UPDATE trips 
                            SET trip_status = 'completed', end_time = :now_time 
                            WHERE booking_id = :b_id
                        ")->execute(['now_time' => $nowStr, 'b_id' => $bookingId]);
                    }

                    // 4. Create customer notification
                    $custMsg = "Your rental vehicle ({$bRecord['car_brand']} {$bRecord['car_name']}, Booking #{$bRecord['booking_code']}) has been marked as RETURNED on " . format_datetime($nowStr) . ". Thank you for choosing Drivemate!";
                    if ($lateInfo['is_overdue']) {
                        $custMsg .= " Overdue late fee: " . format_currency($lateFee) . " ({$lateInfo['overdue_days']} day(s) overdue @ ₹500/day).";
                    }
                    create_notification(
                        (int)$bRecord['user_id'],
                        $custMsg,
                        "vehicle_returned"
                    );

                    // 5. Log audit action
                    log_audit_action(
                        $adminId,
                        'vehicle_returned',
                        'booking',
                        $bookingId,
                        "Recorded actual vehicle return for booking #{$bRecord['booking_code']} ({$bRecord['car_brand']} {$bRecord['car_name']}) on {$nowStr}. Overdue days: {$lateInfo['overdue_days']}, Late fee: ₹{$lateFee}."
                    );

                    $pdo->commit();
                    $message = "Vehicle '{$bRecord['car_brand']} {$bRecord['car_name']}' for Booking #{$bRecord['booking_code']} was successfully marked as RETURNED on " . format_datetime($nowStr) . "! " . ($lateInfo['is_overdue'] ? "Overdue late fee of " . format_currency($lateFee) . " recorded." : "");
                } catch (Exception $e) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    error_log("Mark returned error: " . $e->getMessage());
                    $error = "Failed to record vehicle return: " . $e->getMessage();
                }
            }
        }

        // ------------------------------------------------------
        // 3. SEND OVERDUE RETURN REMINDER
        // ------------------------------------------------------
        elseif ($action === 'send_reminder') {
            $bookingId = (int)post('booking_id');

            $stmtChk = $pdo->prepare("
                SELECT b.*, c.brand AS car_brand, c.name AS car_name, u.id AS user_id, u.name AS user_name, u.phone AS user_phone
                FROM bookings b
                JOIN cars c ON b.car_id = c.id
                JOIN users u ON b.user_id = u.id
                WHERE b.id = :id LIMIT 1
            ");
            $stmtChk->execute(['id' => $bookingId]);
            $bRecord = $stmtChk->fetch();

            if (!$bRecord) {
                $error = "Booking not found.";
            } elseif (!empty($bRecord['actual_return_date'])) {
                $error = "Cannot send reminder: This vehicle was already returned on " . format_datetime($bRecord['actual_return_date']) . ".";
            } elseif (!is_booking_overdue($bRecord)) {
                $error = "This booking is not overdue yet. Expected return is " . format_datetime($bRecord['return_datetime']) . ".";
            } else {
                // Check if a reminder was sent in the last 15 minutes to prevent spam
                $stmtCheckRecent = $pdo->prepare("
                    SELECT id FROM notifications 
                    WHERE user_id = :uid 
                      AND notification_type = 'return_reminder' 
                      AND message LIKE :bcode
                      AND created_at > (NOW() - INTERVAL 15 MINUTE)
                    LIMIT 1
                ");
                $stmtCheckRecent->execute([
                    'uid'   => $bRecord['user_id'],
                    'bcode' => '%' . $bRecord['booking_code'] . '%'
                ]);

                if ($stmtCheckRecent->fetch()) {
                    $error = "A return reminder was already sent to customer {$bRecord['user_name']} recently. Please allow some time before re-sending.";
                } else {
                    $reminderText = "Reminder: Your rental vehicle (" . $bRecord['car_brand'] . " " . $bRecord['car_name'] . ", Booking #" . $bRecord['booking_code'] . ") was due for return on " . format_datetime($bRecord['return_datetime']) . ". Please return the vehicle to the scheduled hub as soon as possible.";
                    create_notification((int)$bRecord['user_id'], $reminderText, "return_reminder");

                    log_audit_action(
                        $adminId,
                        'overdue_reminder_sent',
                        'booking',
                        $bookingId,
                        "Dispatched overdue return reminder to customer {$bRecord['user_name']} ({$bRecord['user_phone']}) for booking #{$bRecord['booking_code']} (Due: " . format_datetime($bRecord['return_datetime']) . ")."
                    );

                    $message = "Overdue return reminder successfully dispatched to customer " . e($bRecord['user_name']) . " (" . e($bRecord['user_phone']) . ")!";
                }
            }
        }
    }
}

// Fetch approved drivers for assignment dropdown
$driversList = $pdo->query("SELECT id, name, phone, license_no, rating, status FROM drivers WHERE status IN ('available', 'on_trip', 'off_duty') ORDER BY name ASC")->fetchAll();

// Fetch filter
$currentFilter = get('filter', 'all');

// Fetch all bookings with user, car, driver, trip details
$bookingsQuery = $pdo->query("
    SELECT b.*, COALESCE(b.driver_required, b.with_driver, 0) AS is_driver_required,
           u.name AS user_name, u.email AS user_email, u.phone AS user_phone,
           c.name AS car_name, c.brand AS car_brand, c.license_plate,
           d.name AS driver_name, d.phone AS driver_phone,
           t.trip_status
    FROM bookings b
    JOIN users u ON b.user_id = u.id
    JOIN cars c ON b.car_id = c.id
    LEFT JOIN drivers d ON b.driver_id = d.id
    LEFT JOIN trips t ON b.id = t.booking_id
    ORDER BY b.id DESC
");
$allBookings = $bookingsQuery->fetchAll();

// Filter & counts
$totalBookingsCount = count($allBookings);
$overdueCount = 0;
$activeCount = 0;
$returnedCount = 0;
$completedCount = 0;
$pendingCount = 0;

foreach ($allBookings as $b) {
    if (is_booking_overdue($b)) {
        $overdueCount++;
    }
    if ($b['booking_status'] === 'returned' || (!empty($b['actual_return_date']) && $b['booking_status'] !== 'cancelled')) {
        $returnedCount++;
    }
    if (in_array($b['booking_status'], ['confirmed', 'ongoing']) && empty($b['actual_return_date'])) {
        $activeCount++;
    } elseif ($b['booking_status'] === 'completed') {
        $completedCount++;
    } elseif ($b['booking_status'] === 'pending') {
        $pendingCount++;
    }
}

// Filter dataset
$filteredBookings = array_filter($allBookings, function($b) use ($currentFilter) {
    if ($currentFilter === 'overdue') return is_booking_overdue($b);
    if ($currentFilter === 'active') return in_array($b['booking_status'], ['confirmed', 'ongoing']) && !is_booking_overdue($b) && empty($b['actual_return_date']);
    if ($currentFilter === 'returned') return $b['booking_status'] === 'returned' || (!empty($b['actual_return_date']) && $b['booking_status'] !== 'cancelled');
    if ($currentFilter === 'completed') return in_array($b['booking_status'], ['completed', 'returned']);
    if ($currentFilter === 'pending') return $b['booking_status'] === 'pending';
    return true;
});

$pageTitle = "Manage Bookings & Vehicle Returns";
include __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-header">
    <div class="dashboard-title">
        <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 4px;">
            <span class="badge badge-warning"><i class="fa-solid fa-shield-halved"></i> Admin Control</span>
            <?php if ($overdueCount > 0): ?>
                <span class="badge badge-danger" style="animation: pulse 2s infinite;">
                    <i class="fa-solid fa-triangle-exclamation"></i> <?= $overdueCount ?> Return<?= $overdueCount > 1 ? 's' : '' ?> Overdue
                </span>
            <?php else: ?>
                <span class="badge badge-success"><i class="fa-solid fa-circle-check"></i> Returns On Schedule</span>
            <?php endif; ?>
        </div>
        <h1>Booking Management &amp; Return Tracking</h1>
        <p>Monitor rental schedules, record actual vehicle return dates, dispatch return reminders, and appoint chauffeurs.</p>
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

<?php if ($overdueCount > 0 && $currentFilter !== 'overdue'): ?>
    <div class="alert alert-danger" style="margin-bottom: 24px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; background: rgba(239, 68, 68, 0.12); border: 1px solid rgba(239, 68, 68, 0.35);">
        <div style="display: flex; align-items: center; gap: 12px;">
            <i class="fa-solid fa-triangle-exclamation" style="font-size: 24px; color: #f87171;"></i>
            <div>
                <strong style="color: #fff;">Overdue Vehicle Returns Detected:</strong><br>
                <span style="color: #fca5a5; font-size: 13px;">
                    There are <strong><?= $overdueCount ?> vehicle rental<?= $overdueCount > 1 ? 's' : '' ?></strong> whose expected return schedule has expired without an actual return recorded.
                </span>
            </div>
        </div>
        <a href="bookings.php?filter=overdue" class="btn btn-danger btn-sm" style="background: #ef4444; border: none; font-weight: 700;">
            <i class="fa-solid fa-bell"></i> View Overdue Bookings (<?= $overdueCount ?>)
        </a>
    </div>
<?php endif; ?>

<!-- Filter Tabs -->
<div style="display: flex; gap: 8px; margin-bottom: 20px; flex-wrap: wrap;">
    <a href="bookings.php?filter=all" class="btn btn-sm <?= ($currentFilter === 'all') ? 'btn-primary' : 'btn-secondary' ?>">
        All Reservations (<?= $totalBookingsCount ?>)
    </a>
    <a href="bookings.php?filter=overdue" class="btn btn-sm <?= ($currentFilter === 'overdue') ? 'btn-primary' : 'btn-secondary' ?>" style="<?= ($currentFilter === 'overdue') ? '' : 'color: #f87171;' ?>">
        <i class="fa-solid fa-triangle-exclamation"></i> Overdue (<?= $overdueCount ?>)
    </a>
    <a href="bookings.php?filter=active" class="btn btn-sm <?= ($currentFilter === 'active') ? 'btn-primary' : 'btn-secondary' ?>" style="<?= ($currentFilter === 'active') ? '' : 'color: #38bdf8;' ?>">
        <i class="fa-solid fa-bolt"></i> Active / On Trip (<?= $activeCount ?>)
    </a>
    <a href="bookings.php?filter=returned" class="btn btn-sm <?= ($currentFilter === 'returned') ? 'btn-primary' : 'btn-secondary' ?>" style="<?= ($currentFilter === 'returned') ? '' : 'color: #34d399;' ?>">
        <i class="fa-solid fa-car-side"></i> Returned (<?= $returnedCount ?>)
    </a>
    <a href="bookings.php?filter=completed" class="btn btn-sm <?= ($currentFilter === 'completed') ? 'btn-primary' : 'btn-secondary' ?>" style="<?= ($currentFilter === 'completed') ? '' : 'color: #a78bfa;' ?>">
        <i class="fa-solid fa-circle-check"></i> Completed (<?= $completedCount ?>)
    </a>
    <a href="bookings.php?filter=pending" class="btn btn-sm <?= ($currentFilter === 'pending') ? 'btn-primary' : 'btn-secondary' ?>" style="<?= ($currentFilter === 'pending') ? '' : 'color: #fbbf24;' ?>">
        <i class="fa-solid fa-clock"></i> Pending (<?= $pendingCount ?>)
    </a>
</div>

<div class="glass-card" style="padding: 0; overflow-x: auto;">
    <table style="width: 100%; border-collapse: collapse; font-size: 14px; text-align: left;">
        <thead>
            <tr style="background: rgba(255, 255, 255, 0.04); border-bottom: 1px solid var(--border-color); color: var(--text-muted); font-size: 12px; text-transform: uppercase;">
                <th style="padding: 16px 20px;">Code / Date</th>
                <th style="padding: 16px 20px;">Customer</th>
                <th style="padding: 16px 20px;">Vehicle</th>
                <th style="padding: 16px 20px;">Schedule &amp; Return Dates</th>
                <th style="padding: 16px 20px;">Driving Mode</th>
                <th style="padding: 16px 20px;">Amount</th>
                <th style="padding: 16px 20px;">Status</th>
                <th style="padding: 16px 20px; text-align: right;">Admin Action</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($filteredBookings)): ?>
                <tr>
                    <td colspan="8" style="text-align: center; padding: 40px; color: var(--text-muted);">
                        No reservations found matching this view.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($filteredBookings as $b): 
                    $overdue = is_booking_overdue($b);
                    $lateFeeVal = (float)($b['late_fee'] ?? 0);
                    $hasReturned = (!empty($b['actual_return_date']) || $b['booking_status'] === 'returned');
                ?>
                    <tr style="border-bottom: 1px solid var(--border-color); <?= $overdue ? 'background: rgba(239, 68, 68, 0.06);' : '' ?>">
                        <td style="padding: 16px 20px;">
                            <strong style="font-family: monospace; color: #38bdf8; font-size: 14px;"><?= e($b['booking_code']) ?></strong>
                            <div style="font-size: 11px; color: var(--text-muted);"><?= format_date($b['created_at']) ?></div>
                            <?php if ($overdue): ?>
                                <span class="badge badge-danger" style="margin-top: 4px; display: inline-flex; font-size: 10px; font-weight: 700; letter-spacing: 0.5px;">
                                    <i class="fa-solid fa-triangle-exclamation"></i> OVERDUE
                                </span>
                            <?php endif; ?>
                        </td>

                        <td style="padding: 16px 20px;">
                            <strong style="color: #fff; font-size: 14px;"><?= e($b['user_name']) ?></strong>
                            <div style="font-size: 12px; color: var(--text-secondary);"><i class="fa-solid fa-phone"></i> <?= e($b['user_phone']) ?></div>
                        </td>

                        <td style="padding: 16px 20px;">
                            <div style="font-weight: 600; color: #fff;"><?= e($b['car_brand'] . ' ' . $b['car_name']) ?></div>
                            <span style="font-family: monospace; font-size: 12px; color: var(--text-muted);"><?= e($b['license_plate']) ?></span>
                        </td>

                        <!-- Expected Schedule vs Actual Return Date -->
                        <td style="padding: 16px 20px; font-size: 12px; color: var(--text-secondary); max-width: 250px;">
                            <div>
                                <span style="color: var(--text-muted);">Pickup:</span> 
                                <strong style="color: #fff;"><?= format_datetime($b['pickup_datetime']) ?></strong>
                            </div>
                            <div>
                                <span style="color: var(--text-muted);">Exp. Return:</span> 
                                <strong style="color: <?= $overdue ? '#f87171' : '#fff' ?>;"><?= format_datetime($b['return_datetime']) ?></strong>
                            </div>
                            
                            <!-- Actual Return Date Indicator -->
                            <div style="margin-top: 4px; padding-top: 4px; border-top: 1px dashed rgba(255,255,255,0.08);">
                                <?php if (!empty($b['actual_return_date'])): ?>
                                    <div style="color: #34d399; font-weight: 600;">
                                        <i class="fa-solid fa-circle-check"></i> Returned: <?= format_datetime($b['actual_return_date']) ?>
                                    </div>
                                    <?php if ($lateFeeVal > 0): ?>
                                        <div style="margin-top: 4px;">
                                            <span class="badge badge-danger" style="font-size: 10px; font-weight: 700; background: rgba(239, 68, 68, 0.15); border: 1px solid #ef4444; color: #f87171;">
                                                <i class="fa-solid fa-triangle-exclamation"></i> Late Fee: <?= format_currency($lateFeeVal) ?>
                                            </span>
                                        </div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <?php if ($overdue): 
                                        $overdueInfo = calculate_late_fee($b['return_datetime'], null, 500.00);
                                    ?>
                                        <div style="color: #f87171; font-weight: 700;">
                                            <i class="fa-solid fa-clock-rotate-left"></i> Not Returned (OVERDUE)
                                        </div>
                                        <div style="font-size: 11px; color: #fbbf24; margin-top: 2px;">
                                            Est. Late Fee: <?= format_currency($overdueInfo['late_fee']) ?> (<?= $overdueInfo['overdue_days'] ?>d @ ₹500/day)
                                        </div>
                                    <?php else: ?>
                                        <span style="color: var(--text-muted);">
                                            <i class="fa-solid fa-hourglass-start"></i> Not Returned
                                        </span>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </td>

                        <td style="padding: 16px 20px;">
                            <?php if ($b['is_driver_required']): ?>
                                <?php if (!empty($b['driver_name'])): ?>
                                    <span style="color: #34d399; font-weight: 600; display: block;">
                                        <i class="fa-solid fa-user-check"></i> <?= e($b['driver_name']) ?>
                                    </span>
                                    <div style="font-size: 11px; color: var(--text-muted); margin-top: 2px;">Chauffeur Assigned (<?= e(ucfirst($b['trip_status'] ?? 'assigned')) ?>)</div>
                                    <?php if (!empty($b['verification_code'])): ?>
                                        <?php if ($b['verification_code_status'] === 'verified'): ?>
                                            <span style="color: #34d399; font-size: 11px; display: block; margin-top: 2px;">
                                                <i class="fa-solid fa-circle-check"></i> OTP Verified &amp; Started
                                            </span>
                                        <?php else: ?>
                                            <span style="color: #fbbf24; font-size: 11px; display: block; margin-top: 2px;">
                                                <i class="fa-solid fa-key"></i> OTP Issued (Pending Pickup)
                                            </span>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="badge badge-warning" style="background: rgba(245, 158, 11, 0.2); color: #fbbf24; border: 1px solid #f59e0b;">
                                        <i class="fa-solid fa-user-clock"></i> Chauffeur Needed
                                    </span>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="badge" style="background: rgba(255, 255, 255, 0.06); color: var(--text-muted); border: 1px solid var(--border-color); font-size: 11px;">
                                    <i class="fa-solid fa-user"></i> Self-Drive
                                </span>
                            <?php endif; ?>
                        </td>

                        <td style="padding: 16px 20px; font-weight: 700; color: #38bdf8;">
                            <?php if ($lateFeeVal > 0): ?>
                                <div><?= format_currency($b['total_amount'] + $lateFeeVal) ?></div>
                                <div style="font-size: 11px; color: var(--text-muted); font-weight: normal;">
                                    (Base: <?= format_currency($b['total_amount']) ?> + Late: <span style="color: #f87171;"><?= format_currency($lateFeeVal) ?></span>)
                                </div>
                            <?php else: ?>
                                <?= format_currency($b['total_amount']) ?>
                            <?php endif; ?>
                            <div style="font-size: 11px; margin-top: 2px;"><?= render_status_badge($b['payment_status']) ?></div>
                        </td>

                        <td style="padding: 16px 20px;">
                            <?= render_status_badge($b['booking_status']) ?>
                        </td>

                        <td style="padding: 16px 20px; text-align: right; white-space: nowrap;">
                            <!-- Mark as Returned Action -->
                            <?php if (empty($b['actual_return_date']) && in_array($b['booking_status'], ['confirmed', 'ongoing', 'pending'])): ?>
                                <?php $isEarlyAdminReturn = (time() < strtotime($b['return_datetime'])); ?>
                                <form method="POST" action="bookings.php" style="display: inline-block;" onsubmit="<?php if ($isEarlyAdminReturn): ?>alert('Return not allowed before scheduled drop-off time.'); return false;<?php else: ?>return confirm('Mark vehicle <?= e($b['car_brand'] . ' ' . $b['car_name']) ?> as RETURNED now?<?= $overdue ? '\n\nWARNING: Overdue late fee will be recorded automatically at ₹500/day.' : '' ?>');<?php endif; ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="mark_returned">
                                    <input type="hidden" name="booking_id" value="<?= $b['id'] ?>">
                                    <button type="submit" class="btn btn-primary btn-sm" style="background: linear-gradient(135deg, #10b981, #059669); font-weight: 700; padding: 6px 10px; font-size: 12px;" title="<?= $isEarlyAdminReturn ? 'Return not allowed before scheduled drop-off time (' . format_datetime($b['return_datetime']) . ')' : 'Record Actual Vehicle Return' ?>">
                                        <i class="fa-solid fa-car-side"></i> Mark Returned
                                    </button>
                                </form>
                            <?php endif; ?>

                            <!-- Overdue Return Reminder Action -->
                            <?php if ($overdue && empty($b['actual_return_date'])): ?>
                                <form method="POST" action="bookings.php" style="display: inline-block; margin-left: 4px;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="send_reminder">
                                    <input type="hidden" name="booking_id" value="<?= $b['id'] ?>">
                                    <button type="submit" class="btn btn-danger btn-sm" style="background: linear-gradient(135deg, #ef4444, #dc2626); font-weight: 700; padding: 6px 10px; font-size: 12px; border: none;" title="Send Return Reminder Notification to Customer">
                                        <i class="fa-solid fa-bell"></i> Send Reminder
                                    </button>
                                </form>
                            <?php endif; ?>

                            <!-- View Tax Invoice Button for Admin -->
                            <a href="<?= url('customer/invoice.php?booking_id=' . $b['id']) ?>" target="_blank" class="btn btn-secondary btn-sm" style="padding: 6px 10px; font-size: 12px; margin-left: 4px;" title="View Official Tax Invoice">
                                <i class="fa-solid fa-file-invoice"></i> Invoice
                            </a>

                            <!-- Driver & Status Manage Modal -->
                            <button type="button" class="btn btn-secondary btn-sm" onclick="openAssignModal(<?= htmlspecialchars(json_encode($b), ENT_QUOTES, 'UTF-8') ?>)" style="padding: 6px 10px; font-size: 12px; margin-left: 4px;" title="Manage Booking &amp; Chauffeur">
                                <i class="fa-solid fa-user-gear"></i>
                            </button>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- Modal Dialog for Driver Assignment & Status Update -->
<div id="assignModal" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.75); z-index: 9999; backdrop-filter: blur(8px); justify-content: center; align-items: center; padding: 20px;">
    <div class="glass-card" style="background: #111827; border: 1px solid rgba(255,255,255,0.15); max-width: 540px; width: 100%; padding: 30px; box-shadow: 0 25px 50px rgba(0,0,0,0.6);">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; border-bottom: 1px solid var(--border-color); padding-bottom: 12px;">
            <h3 style="font-size: 20px; color: #fff;" id="modalTitle"><i class="fa-solid fa-user-shield" style="color: #fbbf24;"></i> Manage Booking &amp; Driver</h3>
            <button type="button" onclick="closeAssignModal()" style="background: none; border: none; color: var(--text-muted); font-size: 20px; cursor: pointer;">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <form method="POST" action="bookings.php" id="assignForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="assign_driver">
            <input type="hidden" name="booking_id" id="modalBookingId">

            <div style="background: rgba(255,255,255,0.03); border: 1px solid var(--border-color); border-radius: 10px; padding: 14px; margin-bottom: 18px; font-size: 13px;">
                <div style="display: flex; justify-content: space-between; margin-bottom: 4px;">
                    <span>Booking Code:</span>
                    <strong id="modalBookingCode" style="color: #38bdf8; font-family: monospace;"></strong>
                </div>
                <div style="display: flex; justify-content: space-between; margin-bottom: 4px;">
                    <span>Customer:</span>
                    <strong id="modalCustomerName" style="color: #fff;"></strong>
                </div>
                <div style="display: flex; justify-content: space-between; margin-bottom: 4px;">
                    <span>Vehicle:</span>
                    <strong id="modalVehicleName" style="color: #fff;"></strong>
                </div>
                <div style="display: flex; justify-content: space-between;">
                    <span>Driving Mode:</span>
                    <strong id="modalDrivingMode"></strong>
                </div>
            </div>

            <!-- Notice for Self-Drive bookings -->
            <div id="selfDriveNotice" class="alert alert-info" style="display: none; font-size: 12px; margin-bottom: 18px; background: rgba(56, 189, 248, 0.1); border: 1px solid rgba(56, 189, 248, 0.3);">
                <i class="fa-solid fa-lock" style="font-size: 16px; color: #38bdf8;"></i>
                <div>
                    <strong>Option A: Self-Drive Selected:</strong><br>
                    Customer chose to drive themselves. Driver appointment is <strong>disabled</strong> per system business rules.
                </div>
            </div>

            <!-- Notice for With-Driver bookings -->
            <div id="withDriverNotice" class="alert alert-warning" style="display: none; font-size: 12px; margin-bottom: 18px; background: rgba(245, 158, 11, 0.1); border: 1px solid rgba(245, 158, 11, 0.3);">
                <i class="fa-solid fa-user-tie" style="font-size: 16px; color: #fbbf24;"></i>
                <div>
                    <strong>Option B: Driver Required:</strong><br>
                    Customer requested a chauffeur. Please select an available certified driver below to assign.
                </div>
            </div>

            <!-- Driver Select Field -->
            <div class="form-group" id="driverSelectGroup">
                <label class="form-label" for="modalDriverSelect">Appoint Certified Chauffeur</label>
                <select name="driver_id" id="modalDriverSelect" class="form-control">
                    <option value="">-- Select Available Driver --</option>
                    <?php foreach ($driversList as $drv): ?>
                        <option value="<?= $drv['id'] ?>">
                            <?= e($drv['name']) ?> (<?= e($drv['phone']) ?> &bull; ★ <?= number_format((float)$drv['rating'], 1) ?> &bull; <?= ucfirst($drv['status']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <small id="driverSelectHelp" style="color: var(--text-muted); font-size: 12px; margin-top: 4px; display: block;">
                    Appointing a driver will automatically dispatch the trip to their driver dashboard.
                </small>
            </div>

            <!-- Booking Status Select -->
            <div class="form-group">
                <label class="form-label" for="modalStatusSelect">Update Booking Status</label>
                <select name="booking_status" id="modalStatusSelect" class="form-control">
                    <option value="pending">Pending</option>
                    <option value="confirmed">Confirmed</option>
                    <option value="ongoing">Ongoing</option>
                    <option value="returned">Returned</option>
                    <option value="completed">Completed</option>
                    <option value="cancelled">Cancelled</option>
                </select>
            </div>

            <div style="display: flex; gap: 12px; margin-top: 24px;">
                <button type="submit" class="btn btn-primary" id="modalSubmitBtn" style="flex-grow: 1;">
                    <i class="fa-solid fa-check"></i> Save Changes
                </button>
                <button type="button" class="btn btn-secondary" onclick="closeAssignModal()">
                    Cancel
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openAssignModal(b) {
    document.getElementById('modalBookingId').value = b.id;
    document.getElementById('modalBookingCode').innerText = b.booking_code;
    document.getElementById('modalCustomerName').innerText = b.user_name + ' (' + b.user_phone + ')';
    document.getElementById('modalVehicleName').innerText = b.car_brand + ' ' + b.car_name + ' (' + b.license_plate + ')';
    
    const isDriverRequired = (b.is_driver_required == 1 || b.driver_required == 1 || b.with_driver == 1);
    const driverSelect = document.getElementById('modalDriverSelect');
    const selfDriveNotice = document.getElementById('selfDriveNotice');
    const withDriverNotice = document.getElementById('withDriverNotice');
    const modeSpan = document.getElementById('modalDrivingMode');
    const submitBtn = document.getElementById('modalSubmitBtn');

    if (!isDriverRequired) {
        modeSpan.innerHTML = '<span style="color: var(--text-muted);"><i class="fa-solid fa-user"></i> Option A: Self-Drive</span>';
        driverSelect.disabled = true;
        driverSelect.value = "";
        driverSelect.style.opacity = "0.5";
        driverSelect.style.cursor = "not-allowed";
        selfDriveNotice.style.display = "flex";
        withDriverNotice.style.display = "none";
        submitBtn.innerHTML = '<i class="fa-solid fa-check"></i> Update Booking Status';
    } else {
        modeSpan.innerHTML = '<span style="color: #34d399;"><i class="fa-solid fa-user-tie"></i> Option B: With Driver</span>';
        driverSelect.disabled = false;
        driverSelect.style.opacity = "1";
        driverSelect.style.cursor = "default";
        selfDriveNotice.style.display = "none";
        withDriverNotice.style.display = "flex";
        driverSelect.value = b.driver_id ? b.driver_id : "";
        submitBtn.innerHTML = '<i class="fa-solid fa-check"></i> Appoint Driver &amp; Save';
    }

    document.getElementById('modalStatusSelect').value = b.booking_status;
    document.getElementById('assignModal').style.display = 'flex';
}

function closeAssignModal() {
    document.getElementById('assignModal').style.display = 'none';
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
