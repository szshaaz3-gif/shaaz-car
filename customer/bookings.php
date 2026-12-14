<?php
/**
 * ==========================================================
 * Car Rental System (CRS) - Customer Bookings & Return Tracking
 * ==========================================================
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireCustomer();

$pdo = getDBConnection();
$userId = getLoggedInId();

$message = '';
$error   = '';

// Handle Vehicle Return Action
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action');

    if ($action === 'return_vehicle') {
        if (!validate_csrf_token()) {
            $error = "Security validation token expired. Please refresh the page and try again.";
        } else {
            $bookingId = (int)post('booking_id', 0);

            $stmtChk = $pdo->prepare("
                SELECT b.*, c.brand AS car_brand, c.name AS car_name, c.id AS car_id, u.name AS user_name, u.email AS user_email
                FROM bookings b
                JOIN cars c ON b.car_id = c.id
                JOIN users u ON b.user_id = u.id
                WHERE b.id = :id AND b.user_id = :user_id LIMIT 1
            ");
            $stmtChk->execute(['id' => $bookingId, 'user_id' => $userId]);
            $bRecord = $stmtChk->fetch();

            if (!$bRecord) {
                $error = "Booking record not found.";
            } elseif (!empty($bRecord['actual_return_date']) || $bRecord['booking_status'] === 'returned') {
                $error = "Vehicle for Booking #{$bRecord['booking_code']} has already been marked as returned on " . format_datetime($bRecord['actual_return_date'] ?? date('Y-m-d H:i:s')) . ".";
            } elseif ($bRecord['booking_status'] === 'cancelled') {
                $error = "Cannot return a cancelled reservation.";
            } elseif (time() < strtotime($bRecord['return_datetime'])) {
                $error = "Return not allowed before scheduled drop-off time.";
            } else {
                try {
                $pdo->beginTransaction();

                $nowStr = date('Y-m-d H:i:s');
                $lateInfo = calculate_late_fee($bRecord['return_datetime'], $nowStr, 500.00);
                $lateFee = $lateInfo['late_fee'];

                // 1. Record actual_return_date, mark booking as returned and store late_fee
                $stmtReturn = $pdo->prepare("
                    UPDATE bookings 
                    SET actual_return_date = :now_time, 
                        booking_status = 'returned',
                        late_fee = :late_fee
                    WHERE id = :id AND user_id = :user_id
                ");
                $stmtReturn->execute([
                    'now_time' => $nowStr,
                    'late_fee' => $lateFee,
                    'id'       => $bookingId,
                    'user_id'  => $userId
                ]);

                // 2. Make vehicle available in fleet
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
                $custMsg = "You have successfully returned vehicle ({$bRecord['car_brand']} {$bRecord['car_name']}, Booking #{$bRecord['booking_code']}) on " . format_datetime($nowStr) . ".";
                if ($lateInfo['is_overdue']) {
                    $custMsg .= " Overdue late fee of " . format_currency($lateFee) . " ({$lateInfo['overdue_days']} day(s) overdue @ ₹500/day) has been applied.";
                }
                create_notification(
                    $userId,
                    $custMsg,
                    "vehicle_returned"
                );

                // 5. Create admin notification
                $adminMsg = "Customer {$bRecord['user_name']} returned vehicle {$bRecord['car_brand']} {$bRecord['car_name']} (Booking #{$bRecord['booking_code']}) on " . format_datetime($nowStr) . ".";
                if ($lateInfo['is_overdue']) {
                    $adminMsg .= " Overdue late fee applied: " . format_currency($lateFee) . " ({$lateInfo['overdue_days']} day(s) overdue).";
                }
                create_notification(
                    null,
                    $adminMsg,
                    "vehicle_returned"
                );

                // 6. Log audit action
                log_audit_action(
                    $userId,
                    'vehicle_returned_by_customer',
                    'booking',
                    $bookingId,
                    "Customer returned vehicle for booking #{$bRecord['booking_code']} on {$nowStr}. Overdue days: {$lateInfo['overdue_days']}, Late fee: ₹{$lateFee}."
                );

                $pdo->commit();

                $succMsg = "Vehicle '{$bRecord['car_brand']} {$bRecord['car_name']}' successfully marked as RETURNED on " . format_datetime($nowStr) . "!";
                if ($lateInfo['is_overdue']) {
                    $succMsg .= " Overdue late fee of " . format_currency($lateFee) . " ({$lateInfo['overdue_days']} day(s) overdue @ ₹500/day) was recorded.";
                }
                redirect(url('customer/bookings.php'), $succMsg, 'success');
            } catch (Exception $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                error_log("Customer return vehicle error: " . $e->getMessage());
                $error = "Failed to process vehicle return: " . $e->getMessage();
            }
        }
    }
}
}

$stmt = $pdo->prepare("
    SELECT b.*, c.name AS car_name, c.brand AS car_brand, c.license_plate, d.name AS driver_name
    FROM bookings b
    JOIN cars c ON b.car_id = c.id
    LEFT JOIN drivers d ON b.driver_id = d.id
    WHERE b.user_id = :user_id
    ORDER BY b.id DESC
");
$stmt->execute(['user_id' => $userId]);
$bookings = $stmt->fetchAll();

$pageTitle = "My Rental Bookings & Return Schedule";
include __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-header">
    <div class="dashboard-title">
        <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 4px;">
            <span class="badge badge-info"><i class="fa-solid fa-calendar-days"></i> Booking History</span>
            <span class="badge badge-success"><?= count($bookings) ?> Records</span>
        </div>
        <h1>My Rental Reservations</h1>
        <p>Track your trip itineraries, vehicle handover, expected return schedule, and actual return verification.</p>
    </div>
    <div>
        <a href="<?= url('cars.php') ?>" class="btn btn-primary btn-sm">
            <i class="fa-solid fa-plus"></i> New Reservation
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
        <i class="fa-solid fa-triangle-exclamation" style="font-size: 18px; margin-top: 2px;"></i>
        <div><?= e($error) ?></div>
    </div>
<?php endif; ?>

<?php 
// Check if customer has any active chauffeur booking needing pickup verification
$pendingOtpBookings = array_filter($bookings, function($item) {
    $isDrv = (bool)($item['driver_required'] ?? $item['with_driver'] ?? 0);
    return $isDrv && !empty($item['verification_code']) && ($item['verification_code_status'] ?? 'pending') === 'pending' && in_array($item['booking_status'], ['confirmed', 'pending']);
});
?>

<?php if (!empty($pendingOtpBookings)): ?>
    <?php foreach ($pendingOtpBookings as $pob): ?>
        <div class="glass-card" style="margin-bottom: 24px; background: linear-gradient(135deg, rgba(2, 132, 199, 0.15), rgba(16, 185, 129, 0.15)); border: 1px solid rgba(56, 189, 248, 0.4); padding: 20px 24px; border-radius: 14px;">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px;">
                <div>
                    <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 4px;">
                        <span class="badge badge-warning" style="font-size: 11px;"><i class="fa-solid fa-key"></i> Pickup Verification Required</span>
                        <span style="color: #38bdf8; font-family: monospace; font-weight: 700;">Booking #<?= e($pob['booking_code']) ?></span>
                    </div>
                    <h3 style="font-size: 18px; margin: 0 0 4px 0; color: #fff;">
                        <?= e($pob['car_brand'] . ' ' . $pob['car_name']) ?> &bull; <span style="font-weight: normal; font-size: 14px; color: var(--text-secondary);">Chauffeur: <strong><?= e($pob['driver_name'] ?? 'Assigned Driver') ?></strong></span>
                    </h3>
                    <p style="color: #f1f5f9; font-size: 13px; margin: 0;">
                        <i class="fa-solid fa-handshake" style="color: #34d399;"></i> Give this code to your assigned driver at pickup to start your trip:
                    </p>
                </div>
                <div style="background: rgba(0, 0, 0, 0.4); border: 2px dashed #38bdf8; padding: 10px 24px; border-radius: 10px; text-align: center;">
                    <div style="font-size: 10px; text-transform: uppercase; color: #38bdf8; font-weight: 700; letter-spacing: 1px;">Trip Verification Code</div>
                    <div style="font-family: 'Outfit', monospace; font-size: 32px; font-weight: 900; letter-spacing: 6px; color: #38bdf8;">
                        <?= e($pob['verification_code']) ?>
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
<?php endif; ?>

<?php if (empty($bookings)): ?>
    <div class="glass-card" style="text-align: center; padding: 60px 20px;">
        <i class="fa-solid fa-calendar-xmark" style="font-size: 48px; color: var(--text-muted); margin-bottom: 16px;"></i>
        <h3 style="font-size: 20px; margin-bottom: 8px;">No Bookings Found</h3>
        <p style="color: var(--text-secondary); font-size: 14px; margin-bottom: 20px;">You haven't reserved any vehicles yet. Explore our fleet to book your first ride.</p>
        <a href="<?= url('cars.php') ?>" class="btn btn-primary"><i class="fa-solid fa-car"></i> Browse Cars Fleet</a>
    </div>
<?php else: ?>
    <div class="glass-card" style="padding: 0; overflow-x: auto;">
        <table style="width: 100%; border-collapse: collapse; font-size: 14px; text-align: left;">
            <thead>
                <tr style="background: rgba(255, 255, 255, 0.04); border-bottom: 1px solid var(--border-color); color: var(--text-muted); font-size: 12px; text-transform: uppercase;">
                    <th style="padding: 16px 20px;">Booking Code</th>
                    <th style="padding: 16px 20px;">Vehicle</th>
                    <th style="padding: 16px 20px;">Expected Schedule &amp; Actual Return</th>
                    <th style="padding: 16px 20px;">Driver &amp; Trip Code</th>
                    <th style="padding: 16px 20px;">Amount</th>
                    <th style="padding: 16px 20px;">Status</th>
                    <th style="padding: 16px 20px;">Payment</th>
                    <th style="padding: 16px 20px; text-align: right;">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($bookings as $b): 
                    $isDrv = (bool)($b['driver_required'] ?? $b['with_driver'] ?? 0);
                    $isOverdue = is_booking_overdue($b);
                    $hasReturned = (!empty($b['actual_return_date']) || $b['booking_status'] === 'returned');
                    $lateFeeVal = (float)($b['late_fee'] ?? 0);
                    $canReturn = !$isDrv && empty($b['actual_return_date']) && in_array($b['booking_status'], ['confirmed', 'ongoing']);
                ?>
                    <tr style="border-bottom: 1px solid var(--border-color); <?= $isOverdue ? 'background: rgba(239, 68, 68, 0.05);' : '' ?>">
                        <td style="padding: 16px 20px;">
                            <strong style="font-family: monospace; font-weight: 700; color: #38bdf8; font-size: 14px;">
                                <?= e($b['booking_code']) ?>
                            </strong>
                            <div style="font-size: 11px; color: var(--text-muted); margin-top: 2px;">
                                Booked: <?= format_date($b['created_at']) ?>
                            </div>
                            <?php if ($isOverdue): ?>
                                <span class="badge badge-danger" style="margin-top: 4px; display: inline-flex; font-size: 10px; font-weight: 700;">
                                    <i class="fa-solid fa-triangle-exclamation"></i> OVERDUE
                                </span>
                            <?php endif; ?>
                        </td>

                        <td style="padding: 16px 20px;">
                            <div style="font-weight: 600; color: #fff;">
                                <?= e($b['car_brand'] . ' ' . $b['car_name']) ?>
                            </div>
                            <div style="font-family: monospace; font-size: 12px; color: var(--text-muted);">
                                <?= e($b['license_plate']) ?>
                            </div>
                        </td>

                        <!-- Expected Schedule vs Actual Return Date -->
                        <td style="padding: 16px 20px; font-size: 12px; color: var(--text-secondary); max-width: 250px;">
                            <div>
                                <span style="color: var(--text-muted);">Pickup:</span> 
                                <strong style="color: #fff;"><?= format_datetime($b['pickup_datetime']) ?></strong>
                            </div>
                            <div>
                                <span style="color: var(--text-muted);">Exp. Return:</span> 
                                <strong style="color: <?= $isOverdue ? '#f87171' : '#fff' ?>;"><?= format_datetime($b['return_datetime']) ?></strong>
                            </div>

                            <div style="margin-top: 4px; padding-top: 4px; border-top: 1px dashed rgba(255,255,255,0.08);">
                                <?php if (!empty($b['actual_return_date'])): ?>
                                    <div style="color: #34d399; font-weight: 600;">
                                        <i class="fa-solid fa-circle-check"></i> Actual Return: <?= format_datetime($b['actual_return_date']) ?>
                                    </div>
                                    <?php if ($lateFeeVal > 0): ?>
                                        <div style="margin-top: 4px;">
                                            <span class="badge badge-danger" style="font-size: 10px; font-weight: 700; background: rgba(239, 68, 68, 0.15); border: 1px solid #ef4444; color: #f87171;">
                                                <i class="fa-solid fa-triangle-exclamation"></i> Late Fee: <?= format_currency($lateFeeVal) ?>
                                            </span>
                                        </div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <?php if ($isOverdue): 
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
                                            <i class="fa-solid fa-hourglass-start"></i> Actual Return: Not Returned
                                        </span>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </td>

                        <td style="padding: 16px 20px; font-size: 13px;">
                            <?php 
                            $isDrv = (bool)($b['driver_required'] ?? $b['with_driver'] ?? 0);
                            if ($isDrv): ?>
                                <?php if (!empty($b['driver_name'])): ?>
                                    <div style="color: #34d399; font-weight: 600;">
                                        <i class="fa-solid fa-user-check"></i> <?= e($b['driver_name']) ?>
                                    </div>
                                    <?php if (!empty($b['verification_code'])): ?>
                                        <?php if (($b['verification_code_status'] ?? 'pending') === 'verified'): ?>
                                            <div style="margin-top: 4px;">
                                                <span class="badge badge-success" style="font-size: 10px;">
                                                    <i class="fa-solid fa-shield-check"></i> Code Verified
                                                </span>
                                            </div>
                                        <?php else: ?>
                                            <div style="margin-top: 6px; background: rgba(56, 189, 248, 0.1); border: 1px dashed rgba(56, 189, 248, 0.4); border-radius: 6px; padding: 4px 8px; display: inline-block;">
                                                <div style="font-size: 10px; color: #38bdf8; font-weight: 700;">TRIP CODE:</div>
                                                <div style="font-family: monospace; font-size: 16px; font-weight: 800; color: #fff; letter-spacing: 2px;"><?= e($b['verification_code']) ?></div>
                                                <div style="font-size: 9px; color: var(--text-muted);">Give to driver at pickup</div>
                                            </div>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span style="color: #fbbf24; font-size: 12px;"><i class="fa-solid fa-clock"></i> Chauffeur Dispatch Pending</span>
                                <?php endif; ?>
                            <?php else: ?>
                                <span style="color: var(--text-muted);"><i class="fa-solid fa-user"></i> Self Drive</span>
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
                        </td>

                        <td style="padding: 16px 20px;">
                            <?= render_status_badge($b['booking_status']) ?>
                        </td>

                        <td style="padding: 16px 20px;">
                            <?= render_status_badge($b['payment_status']) ?>
                        </td>

                        <td style="padding: 16px 20px; text-align: right; white-space: nowrap;">
                            <!-- Return Vehicle Action Button for Active Bookings -->
                            <?php if ($canReturn): ?>
                                <?php $isEarlyReturn = (time() < strtotime($b['return_datetime'])); ?>
                                <form method="POST" action="bookings.php" style="display: inline-block; margin-right: 4px;" onsubmit="<?php if ($isEarlyReturn): ?>alert('Return not allowed before scheduled drop-off time.'); return false;<?php else: ?>return confirm('Confirm vehicle return for <?= e($b['car_brand'] . ' ' . $b['car_name']) ?> (Booking #<?= e($b['booking_code']) ?>)?<?= $isOverdue ? '\n\nWARNING: This return is overdue! Late fees will be calculated and applied at ₹500/day.' : '' ?>');<?php endif; ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="return_vehicle">
                                    <input type="hidden" name="booking_id" value="<?= $b['id'] ?>">
                                    <button type="submit" class="btn btn-primary btn-sm" style="background: linear-gradient(135deg, #10b981, #059669); font-weight: 700; padding: 6px 12px; font-size: 12px;" title="<?= $isEarlyReturn ? 'Return not allowed before scheduled drop-off time (' . format_datetime($b['return_datetime']) . ')' : 'Return vehicle now' ?>">
                                        <i class="fa-solid fa-rotate-left"></i> Return Vehicle
                                    </button>
                                </form>
                            <?php endif; ?>

                            <a href="invoice.php?booking_id=<?= $b['id'] ?>" class="btn btn-secondary btn-sm" style="padding: 6px 12px; font-size: 12px;">
                                <i class="fa-solid <?= ($b['payment_status'] === 'paid') ? 'fa-file-invoice' : 'fa-receipt' ?>"></i> <?= ($b['payment_status'] === 'paid') ? 'Tax Invoice' : 'Voucher' ?>
                            </a>

                            <?php if ($b['payment_status'] !== 'paid'): ?>
                                <a href="payment.php?booking_id=<?= $b['id'] ?>" class="btn btn-primary btn-sm" style="padding: 6px 12px; font-size: 12px; background: linear-gradient(135deg, #3b82f6, #1d4ed8); margin-left: 4px;">
                                    <i class="fa-solid fa-credit-card"></i> Pay Online
                                </a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
