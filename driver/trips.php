<?php
/**
 * ==========================================================
 * Car Rental System (CRS) - Driver Trip Execution Workflow
 * ==========================================================
 * Strictly Enforced 3-Stage Lifecycle:
 * Stage 1: Assigned  -> [Enter OTP] [Initial Odometer] [Start Trip] -> Transitions to Ongoing ONLY
 * Stage 2: Ongoing   -> [Live Route Details] [Initial Odo Display] [Final Odometer Input] [Complete Trip] -> Transitions to Completed ONLY
 * Stage 3: Completed -> [Finalized Telemetry Summary & Distance Travelled Calculation (Final - Initial)]
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireDriver();

$pdo = getDBConnection();
$driverId = getLoggedInId();
$message = null;
$error = null;

// Handle Driver Trip Status Actions (Accept, Decline, Start, Complete)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf_token()) {
        $error = "Security session expired. Please refresh and try again.";
    } else {
        $tripId = (int)post('trip_id');
        $action = post('trip_action');

        if ($action === 'accept') {
            try {
                $stmt = $pdo->prepare("UPDATE trips SET trip_status = 'accepted' WHERE id = :id AND driver_id = :driver_id AND trip_status = 'assigned'");
                $stmt->execute(['id' => $tripId, 'driver_id' => $driverId]);
                if ($stmt->rowCount() > 0) {
                    redirect(url('driver/trips.php'), "Trip assignment accepted! When you meet the passenger at pickup, enter their 6-digit Trip Verification Code to start the journey.", 'info');
                } else {
                    $error = "Unable to accept trip. It may already be accepted or started.";
                }
            } catch (Exception $e) {
                error_log("Driver accept trip error: " . $e->getMessage());
                $error = "Failed to accept trip.";
            }
        } elseif ($action === 'decline') {
            try {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare("UPDATE trips SET trip_status = 'declined' WHERE id = :id AND driver_id = :driver_id AND trip_status IN ('assigned', 'accepted')");
                $stmt->execute(['id' => $tripId, 'driver_id' => $driverId]);
                
                if ($stmt->rowCount() > 0) {
                    // Set driver back to available
                    $pdo->prepare("UPDATE drivers SET status = 'available' WHERE id = :id")->execute(['id' => $driverId]);
                    $pdo->commit();
                    redirect(url('driver/trips.php'), "Trip assignment declined. Dispatch has been notified.", 'warning');
                } else {
                    $pdo->rollBack();
                    $error = "Unable to decline trip in its current state.";
                }
            } catch (Exception $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                error_log("Driver decline trip error: " . $e->getMessage());
                $error = "Failed to decline trip.";
            }
        } elseif ($action === 'start') {
            // ==========================================================
            // STAGE 1 -> STAGE 2: Assigned/Accepted -> Ongoing ONLY
            // ==========================================================
            $verifCode = trim(post('verification_code', ''));
            $startOdo  = (int)post('start_odometer', 0);

            $verifError = null;
            $ok = verify_trip_code($tripId, $driverId, $verifCode, $startOdo, $verifError);

            if ($ok) {
                redirect(url('driver/trips.php'), "Trip started successfully! Status is now ONGOING. Initial Odometer: " . number_format($startOdo) . " km recorded. Drive safely to destination.", 'success');
            } else {
                $error = $verifError ?: "Invalid Trip Verification Code.";
            }
        } elseif ($action === 'complete') {
            // ==========================================================
            // STAGE 2 -> STAGE 3: Ongoing -> Completed ONLY
            // ==========================================================
            $endOdo = (int)post('end_odometer', 0);
            $notes  = trim(post('trip_notes', 'Journey completed smoothly.'));

            try {
                $pdo->beginTransaction();

                // Fetch current trip state with row lock
                $stmtGetTrip = $pdo->prepare("
                    SELECT t.*, b.booking_code, b.user_id, b.car_id, b.booking_status
                    FROM trips t
                    JOIN bookings b ON t.booking_id = b.id
                    WHERE t.id = :id AND t.driver_id = :did
                    FOR UPDATE
                ");
                $stmtGetTrip->execute(['id' => $tripId, 'did' => $driverId]);
                $tripRow = $stmtGetTrip->fetch(PDO::FETCH_ASSOC);

                if (!$tripRow) {
                    $pdo->rollBack();
                    $error = "Assigned trip record not found or not appointed to you.";
                } elseif (in_array($tripRow['trip_status'], ['assigned', 'accepted'])) {
                    $pdo->rollBack();
                    $error = "Transition Violation: Trip has not been started yet. You must verify the customer OTP and click 'Start Trip' before completing it.";
                } elseif ($tripRow['trip_status'] === 'completed') {
                    $pdo->rollBack();
                    $error = "Transition Violation: This trip has already been completed and finalized.";
                } elseif ($tripRow['trip_status'] !== 'ongoing') {
                    $pdo->rollBack();
                    $error = "Transition Violation: Invalid trip state for completion (Current Status: " . ucfirst($tripRow['trip_status']) . "). Only Ongoing trips can be completed.";
                } else {
                    $startOdoVal = (int)($tripRow['start_odometer'] ?? 0);

                    if ($endOdo <= 0) {
                        $pdo->rollBack();
                        $error = "Please enter a valid final closing odometer reading (greater than 0 km).";
                    } elseif ($startOdoVal > 0 && $endOdo < $startOdoVal) {
                        $pdo->rollBack();
                        $error = "Validation Error: Final closing odometer (" . number_format($endOdo) . " km) cannot be less than initial start odometer (" . number_format($startOdoVal) . " km).";
                    } else {
                        $distanceTravelled = max(0, $endOdo - $startOdoVal);

                        // 1. Update Trip Record to Completed
                        $stmtUpdTrip = $pdo->prepare("
                            UPDATE trips 
                            SET trip_status = 'completed', 
                                end_odometer = :end_odo, 
                                end_time = NOW(), 
                                trip_notes = :notes 
                            WHERE id = :id AND driver_id = :did
                        ");
                        $stmtUpdTrip->execute([
                            'end_odo' => $endOdo,
                            'notes'   => $notes,
                            'id'      => $tripId,
                            'did'     => $driverId
                        ]);

                        // 2. Update Booking Record to Completed
                        $bookingId = (int)$tripRow['booking_id'];
                        $pdo->prepare("
                            UPDATE bookings 
                            SET booking_status = 'completed', 
                                actual_return_date = IFNULL(actual_return_date, NOW()) 
                            WHERE id = :b_id
                        ")->execute(['b_id' => $bookingId]);

                        // 3. Set Car Status back to Available
                        $carId = (int)$tripRow['car_id'];
                        if ($carId > 0) {
                            $pdo->prepare("UPDATE cars SET status = 'available' WHERE id = :car_id")->execute(['car_id' => $carId]);
                        }

                        // 4. Free Driver Status to Available
                        $pdo->prepare("UPDATE drivers SET status = 'available' WHERE id = :did")->execute(['did' => $driverId]);

                        // 5. Send Customer Journey Completion Notification
                        create_notification(
                            (int)$tripRow['user_id'],
                            "Your chauffeur journey for Booking #{$tripRow['booking_code']} has concluded. Final Odometer: " . number_format($endOdo) . " km (Distance: " . number_format($distanceTravelled) . " km). Thank you for choosing DRIVEMATE!",
                            "trip_completed"
                        );

                        // 6. Log System Audit Action
                        log_audit_action(
                            $driverId,
                            'trip_completed',
                            'trip',
                            $tripId,
                            "Chauffeur #{$driverId} completed trip #{$tripId} for Booking #{$tripRow['booking_code']}. Initial Odo: {$startOdoVal} km, Final Odo: {$endOdo} km, Distance Travelled: {$distanceTravelled} km."
                        );

                        $pdo->commit();
                        redirect(url('driver/trips.php'), "Journey finalized and completed! Final Odometer: " . number_format($endOdo) . " km | Total Distance Travelled: " . number_format($distanceTravelled) . " km. Chauffeur status reset to Available.", 'success');
                    }
                }
            } catch (Exception $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                error_log("Driver complete trip error: " . $e->getMessage());
                $error = "An error occurred while completing the trip: " . $e->getMessage();
            }
        }
    }
}

// Fetch all trips for logged-in driver (strictly excluding customer verification_code for confidentiality)
$stmt = $pdo->prepare("
    SELECT t.*, b.booking_code, b.pickup_location, b.return_location, b.pickup_datetime, b.return_datetime, b.total_amount,
           b.verification_code_status, b.failed_verification_attempts, b.trip_start_datetime,
           u.name AS customer_name, u.phone AS customer_phone, u.email AS customer_email,
           c.name AS car_name, c.brand AS car_brand, c.license_plate, c.fuel_type
    FROM trips t
    JOIN bookings b ON t.booking_id = b.id
    JOIN users u ON b.user_id = u.id
    JOIN cars c ON b.car_id = c.id
    WHERE t.driver_id = :driver_id
    ORDER BY t.id DESC
");
$stmt->execute(['driver_id' => $driverId]);
$trips = $stmt->fetchAll();

$pageTitle = "Driver Assigned Journeys";
include __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-header">
    <div class="dashboard-title">
        <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 4px;">
            <span class="badge badge-success"><i class="fa-solid fa-id-card"></i> Chauffeur Roster</span>
            <span class="badge badge-info"><?= count($trips) ?> Total Assigned Journeys</span>
        </div>
        <h1>Assigned Driver Trips &amp; Route Execution</h1>
        <p>Enforced 3-stage lifecycle: <strong>Assigned</strong> (Verify OTP) &rarr; <strong>Ongoing</strong> (Live on Route) &rarr; <strong>Completed</strong> (Final Handover).</p>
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

<?php if (empty($trips)): ?>
    <div class="glass-card" style="text-align: center; padding: 60px 20px;">
        <i class="fa-solid fa-route" style="font-size: 48px; color: var(--text-muted); margin-bottom: 16px;"></i>
        <h3 style="font-size: 20px; margin-bottom: 8px;">No Assigned Trips Right Now</h3>
        <p style="color: var(--text-secondary); font-size: 14px;">When an administrator appoints a customer reservation to you, it will appear here immediately.</p>
    </div>
<?php else: ?>
    <div style="display: flex; flex-direction: column; gap: 24px; margin-bottom: 60px;">
        <?php foreach ($trips as $t): 
            $status = $t['trip_status'];
            $isAssigned  = in_array($status, ['assigned', 'accepted']);
            $isOngoing   = ($status === 'ongoing');
            $isCompleted = ($status === 'completed');

            $borderColor = $isOngoing ? '#38bdf8' : ($isCompleted ? '#10b981' : '#fbbf24');
            $distanceKm  = ($isCompleted && $t['end_odometer'] && $t['start_odometer']) 
                ? max(0, (int)$t['end_odometer'] - (int)$t['start_odometer']) 
                : null;
        ?>
            <div class="glass-card" style="padding: 24px; border-left: 4px solid <?= $borderColor ?>; <?= $isOngoing ? 'box-shadow: 0 0 24px rgba(56, 189, 248, 0.2); border-color: rgba(56, 189, 248, 0.4);' : '' ?>">
                
                <!-- Card Header -->
                <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 16px; flex-wrap: wrap; gap: 10px;">
                    <div>
                        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                            <span style="font-family: monospace; font-size: 16px; font-weight: 700; color: #38bdf8;"><?= e($t['booking_code']) ?></span>
                            
                            <?php if ($isAssigned): ?>
                                <span class="badge badge-warning" style="background: rgba(245, 158, 11, 0.15); color: #fbbf24; border-color: rgba(245, 158, 11, 0.3); font-size: 12px; padding: 4px 10px;">
                                    <i class="fa-solid fa-clock"></i> Status: Assigned (Pending Pickup)
                                </span>
                            <?php elseif ($isOngoing): ?>
                                <span class="badge badge-info" style="background: rgba(56, 189, 248, 0.2); color: #38bdf8; border-color: #38bdf8; font-weight: 700; font-size: 12px; padding: 4px 12px;">
                                    <i class="fa-solid fa-satellite-dish"></i> Status: Ongoing &mdash; Live on Route
                                </span>
                            <?php elseif ($isCompleted): ?>
                                <span class="badge badge-success" style="background: rgba(16, 185, 129, 0.2); color: #34d399; border-color: #34d399; font-size: 12px; padding: 4px 10px;">
                                    <i class="fa-solid fa-circle-check"></i> Status: Completed
                                </span>
                            <?php else: ?>
                                <?= render_status_badge($status) ?>
                            <?php endif; ?>
                        </div>
                        <h3 style="font-size: 20px; color: #fff; margin-top: 6px;">
                            <?= e($t['car_brand'] . ' ' . $t['car_name']) ?> 
                            <span style="font-size: 13px; color: var(--text-muted); font-family: monospace;">(<?= e($t['license_plate']) ?>)</span>
                        </h3>
                    </div>

                    <div style="text-align: right;">
                        <span style="font-size: 12px; color: var(--text-muted);">Pickup Scheduled:</span>
                        <strong style="color: #fff; display: block; font-size: 14px;"><?= format_datetime($t['pickup_datetime']) ?></strong>
                    </div>
                </div>

                <!-- Trip Details Grid -->
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; background: rgba(255, 255, 255, 0.02); border: 1px solid var(--border-color); border-radius: 12px; padding: 16px; margin-bottom: 20px;">
                    <div>
                        <span style="font-size: 11px; text-transform: uppercase; color: var(--text-muted); letter-spacing: 0.5px;">Passenger Info:</span>
                        <div style="font-weight: 600; color: #fff; margin-top: 2px;"><?= e($t['customer_name']) ?></div>
                        <div style="font-size: 13px; color: #38bdf8;"><i class="fa-solid fa-phone"></i> <?= e($t['customer_phone']) ?></div>
                    </div>

                    <div>
                        <span style="font-size: 11px; text-transform: uppercase; color: var(--text-muted); letter-spacing: 0.5px;">Pickup Hub:</span>
                        <div style="font-size: 13px; color: #fff; margin-top: 2px;"><i class="fa-solid fa-location-dot" style="color: #34d399;"></i> <?= e($t['pickup_location']) ?></div>
                    </div>

                    <div>
                        <span style="font-size: 11px; text-transform: uppercase; color: var(--text-muted); letter-spacing: 0.5px;">Destination / Return:</span>
                        <div style="font-size: 13px; color: #fff; margin-top: 2px;"><i class="fa-solid fa-flag-checkered" style="color: #f87171;"></i> <?= e($t['return_location']) ?></div>
                    </div>

                    <div>
                        <span style="font-size: 11px; text-transform: uppercase; color: var(--text-muted); letter-spacing: 0.5px;">Odometer Telemetry:</span>
                        <div style="font-size: 13px; color: #fff; margin-top: 2px;">
                            Start: <strong><?= $t['start_odometer'] ? number_format((int)$t['start_odometer']) . ' km' : '<span style="color: #fbbf24;">Pending Pickup</span>' ?></strong>
                            <?php if ($t['end_odometer']): ?>
                                &nbsp;|&nbsp; End: <strong><?= number_format((int)$t['end_odometer']) ?> km</strong>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Stage-Specific Action / Telemetry Panel -->
                <div style="width: 100%;">
                    <?php if ($isAssigned): ?>
                        <!-- ======================================================= -->
                        <!-- STAGE 1: ASSIGNED (START TRIP WITH CUSTOMER OTP)        -->
                        <!-- ======================================================= -->
                        <div style="background: rgba(2, 132, 199, 0.06); border: 1px solid rgba(56, 189, 248, 0.25); border-radius: 12px; padding: 20px;">
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; flex-wrap: wrap; gap: 8px;">
                                <div style="font-size: 14px; font-weight: 700; color: #38bdf8; display: flex; align-items: center; gap: 8px;">
                                    <i class="fa-solid fa-shield-halved"></i> Stage 1: Customer Pickup Verification &amp; Start Trip
                                </div>
                                <span style="font-size: 12px; color: var(--text-secondary);">
                                    <i class="fa-solid fa-circle-info" style="color: #fbbf24;"></i> Ask the passenger for their 6-digit Trip Code
                                </span>
                            </div>

                            <form method="POST" action="trips.php" style="display: grid; grid-template-columns: 1.2fr 1.2fr auto; gap: 14px; align-items: flex-end;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="trip_id" value="<?= $t['id'] ?>">
                                <input type="hidden" name="trip_action" value="start">
                                
                                <div>
                                    <label class="form-label" style="font-size: 11px; margin-bottom: 4px; color: var(--text-muted);">
                                        <i class="fa-solid fa-key" style="color: #fbbf24;"></i> Enter Trip Verification Code <span class="req">*</span>
                                    </label>
                                    <input type="text" name="verification_code" class="form-control" placeholder="6-digit code (e.g. 583214)" maxlength="6" pattern="[0-9]{6}" required style="letter-spacing: 3px; font-weight: 800; color: #38bdf8; font-family: monospace; padding: 10px 14px;">
                                </div>

                                <div>
                                    <label class="form-label" style="font-size: 11px; margin-bottom: 4px; color: var(--text-muted);">
                                        <i class="fa-solid fa-gauge-high" style="color: #34d399;"></i> Initial Odometer Reading (km) <span class="req">*</span>
                                    </label>
                                    <input type="number" name="start_odometer" class="form-control" placeholder="e.g. 45200" min="1" required style="font-weight: 700; padding: 10px 14px;">
                                </div>

                                <div>
                                    <button type="submit" class="btn btn-primary" style="padding: 11px 24px; font-size: 14px; background: linear-gradient(135deg, #10b981, #059669); border: none; font-weight: 700; display: inline-flex; align-items: center; gap: 8px;">
                                        <i class="fa-solid fa-play"></i> Start Trip
                                    </button>
                                </div>
                            </form>
                        </div>

                    <?php elseif ($isOngoing): ?>
                        <!-- ======================================================= -->
                        <!-- STAGE 2: ONGOING TRIP (COMPLETE TRIP WITH FINAL ODOMETER) -->
                        <!-- ======================================================= -->
                        <div style="background: rgba(14, 165, 233, 0.08); border: 1px solid rgba(56, 189, 248, 0.35); border-radius: 12px; padding: 20px;">
                            
                            <!-- Ongoing Live Status Banner -->
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; flex-wrap: wrap; gap: 10px; background: rgba(56, 189, 248, 0.1); border: 1px solid rgba(56, 189, 248, 0.25); border-radius: 8px; padding: 12px 16px;">
                                <div style="display: flex; align-items: center; gap: 10px;">
                                    <span style="display: inline-block; width: 10px; height: 10px; border-radius: 50%; background: #38bdf8; box-shadow: 0 0 10px #38bdf8;"></span>
                                    <strong style="color: #38bdf8; font-size: 14px;">Stage 2: Live Route in Progress &mdash; En Route to Destination</strong>
                                </div>
                                <div style="font-size: 13px; color: #fff;">
                                    Pickup Initial Odometer: <strong style="color: #38bdf8; font-family: monospace; font-size: 14px;"><?= number_format((int)$t['start_odometer']) ?> km</strong>
                                    <?php if (!empty($t['start_time'])): ?>
                                        &nbsp;|&nbsp; Started: <strong><?= date('h:i A, d M', strtotime($t['start_time'])) ?></strong>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div style="margin-bottom: 14px; font-size: 12px; color: var(--text-secondary);">
                                <i class="fa-solid fa-info-circle" style="color: #fbbf24;"></i> When you arrive at the destination with the passenger, enter the final vehicle odometer reading below to conclude the journey.
                            </div>

                            <form method="POST" action="trips.php" id="complete_form_<?= $t['id'] ?>" onsubmit="return confirm('Confirm Destination Arrival:\n\nAre you sure you have arrived at the destination and want to finalize this trip with closing odometer reading?');" style="display: grid; grid-template-columns: 1.2fr 1.8fr auto; gap: 14px; align-items: flex-end;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="trip_id" value="<?= $t['id'] ?>">
                                <input type="hidden" name="trip_action" value="complete">
                                
                                <div>
                                    <label class="form-label" style="font-size: 11px; margin-bottom: 4px; color: var(--text-muted);">
                                        <i class="fa-solid fa-gauge-high" style="color: #34d399;"></i> Final / Closing Odometer (km) <span class="req">*</span>
                                    </label>
                                    <input type="number" name="end_odometer" id="end_odo_<?= $t['id'] ?>" class="form-control" placeholder="e.g. <?= (int)$t['start_odometer'] + 25 ?>" min="<?= (int)$t['start_odometer'] ?>" required style="font-weight: 700; padding: 10px 14px;" oninput="updateDistanceCalc(<?= $t['id'] ?>, <?= (int)$t['start_odometer'] ?>)">
                                    <small id="dist_preview_<?= $t['id'] ?>" style="display: block; font-size: 11px; color: #38bdf8; margin-top: 4px; font-weight: 600;">
                                        Start: <?= number_format((int)$t['start_odometer']) ?> km
                                    </small>
                                </div>

                                <div>
                                    <label class="form-label" style="font-size: 11px; margin-bottom: 4px; color: var(--text-muted);">
                                        <i class="fa-solid fa-clipboard-list" style="color: #38bdf8;"></i> Trip Notes / Fuel &amp; Toll Remarks
                                    </label>
                                    <input type="text" name="trip_notes" class="form-control" placeholder="e.g. Arrived on time, fuel tank 80%, smooth journey" style="padding: 10px 14px; font-size: 13px;">
                                </div>

                                <div>
                                    <button type="submit" class="btn btn-primary" style="padding: 11px 24px; font-size: 14px; background: linear-gradient(135deg, #10b981, #059669); border: none; font-weight: 700; display: inline-flex; align-items: center; gap: 8px;">
                                        <i class="fa-solid fa-flag-checkered"></i> Complete Trip
                                    </button>
                                </div>
                            </form>
                        </div>

                    <?php elseif ($isCompleted): ?>
                        <!-- ======================================================= -->
                        <!-- STAGE 3: COMPLETED (FINALIZED SUMMARY & LOGGED DATA)   -->
                        <!-- ======================================================= -->
                        <div style="background: rgba(16, 185, 129, 0.05); border: 1px solid rgba(16, 185, 129, 0.25); border-radius: 12px; padding: 18px;">
                            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px;">
                                <div style="display: flex; align-items: center; gap: 18px; flex-wrap: wrap;">
                                    <div>
                                        <span style="font-size: 11px; text-transform: uppercase; color: var(--text-muted);">Initial Odometer:</span>
                                        <div style="font-size: 14px; font-weight: 700; color: #fff; font-family: monospace;"><?= number_format((int)$t['start_odometer']) ?> km</div>
                                    </div>
                                    <div style="color: var(--text-muted); font-size: 16px;">&rarr;</div>
                                    <div>
                                        <span style="font-size: 11px; text-transform: uppercase; color: var(--text-muted);">Final Odometer:</span>
                                        <div style="font-size: 14px; font-weight: 700; color: #fff; font-family: monospace;"><?= number_format((int)$t['end_odometer']) ?> km</div>
                                    </div>
                                    <div style="background: rgba(56, 189, 248, 0.15); border: 1px solid rgba(56, 189, 248, 0.4); padding: 6px 14px; border-radius: 8px;">
                                        <span style="font-size: 11px; text-transform: uppercase; color: #38bdf8; display: block;">Distance Travelled:</span>
                                        <strong style="font-size: 16px; color: #38bdf8; font-family: monospace;"><?= number_format((int)$distanceKm) ?> km</strong>
                                    </div>
                                    <?php if (!empty($t['trip_notes'])): ?>
                                        <div style="font-size: 12px; color: var(--text-secondary); max-width: 320px;">
                                            <i class="fa-solid fa-note-sticky" style="color: #fbbf24;"></i> <?= e($t['trip_notes']) ?>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <div style="display: flex; align-items: center; gap: 8px;">
                                    <span class="badge badge-success" style="padding: 8px 18px; font-size: 13px; font-weight: 700; background: rgba(16, 185, 129, 0.2); border: 1px solid #10b981; color: #34d399;">
                                        <i class="fa-solid fa-circle-check"></i> Journey Finalized &amp; Logged
                                    </span>
                                </div>
                            </div>
                        </div>

                    <?php endif; ?>
                </div>

            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<script>
function updateDistanceCalc(tripId, startOdo) {
    const endInput = document.getElementById('end_odo_' + tripId);
    const preview  = document.getElementById('dist_preview_' + tripId);
    if (!endInput || !preview) return;

    const endVal = parseInt(endInput.value, 10);
    if (isNaN(endVal)) {
        preview.textContent = 'Start: ' + startOdo.toLocaleString() + ' km';
        preview.style.color = '#38bdf8';
    } else if (endVal < startOdo) {
        preview.textContent = 'Final odometer cannot be less than start (' + startOdo.toLocaleString() + ' km)';
        preview.style.color = '#f87171';
    } else {
        const diff = endVal - startOdo;
        preview.textContent = 'Distance: ' + diff.toLocaleString() + ' km';
        preview.style.color = '#34d399';
    }
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
