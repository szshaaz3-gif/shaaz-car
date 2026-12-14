<?php
/**
 * ==========================================================
 * Car Rental System (CRS) - Vehicle Booking Wizard
 * ==========================================================
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

// Require customer authentication to complete booking
if (!isLoggedIn()) {
    $redirectCar = (int)get('car_id', 0);
    redirect(url('login.php'), 'Please sign in to your customer account to reserve a vehicle.', 'info');
}

requireCustomer();

$pdo = getDBConnection();
$userId = getLoggedInId();
$user = getLoggedInUser();

// Fetch customer profile details
$stmtUser = $pdo->prepare("SELECT * FROM users WHERE id = :id LIMIT 1");
$stmtUser->execute(['id' => $userId]);
$profile = $stmtUser->fetch();

// Retrieve selected vehicle
$carId = (int)post('car_id', get('car_id', 0));
if ($carId <= 0) {
    redirect(url('cars.php'), 'Please select a vehicle to book.', 'warning');
}

$stmtCar = $pdo->prepare("
    SELECT c.*, cat.name AS category_name, cat.icon AS category_icon
    FROM cars c
    JOIN categories cat ON c.category_id = cat.id
    WHERE c.id = :id
    LIMIT 1
");
$stmtCar->execute(['id' => $carId]);
$car = $stmtCar->fetch();

if (!$car) {
    redirect(url('cars.php'), 'Selected vehicle not found.', 'danger');
}

$pricingTiers = get_car_pricing_tiers($car);
$locations = get_standard_locations();
$upcomingBookings = get_car_booked_ranges($carId);

$errors = [];
$pickupLocation = post('pickup_location', $locations[0]);
$returnLocation = post('return_location', $locations[0]);
$customPickup = post('custom_pickup', '');
$customReturn = post('custom_return', '');
$pickupDateTime = post('pickup_datetime', date('Y-m-d\TH:i', strtotime('+1 day 09:00')));
$returnDateTime = post('return_datetime', date('Y-m-d\TH:i', strtotime('+3 days 18:00')));
$withDriver = (int)post('with_driver', 0);
$selectedAddons = post('addons', []);
if (!is_array($selectedAddons)) $selectedAddons = [];

// Real-time stock & availability evaluation for requested schedule
$currentAvailability = get_car_stock_and_availability($car, $pickupDateTime, $returnDateTime);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action') === 'submit_booking') {
    if (!validate_csrf_token()) {
        $errors[] = "Security session expired. Please refresh and try again.";
    }

    $actualPickup = ($pickupLocation === 'Custom Doorstep / Hotel Delivery' && !empty($customPickup)) ? $customPickup : $pickupLocation;
    $actualReturn = ($returnLocation === 'Custom Doorstep / Hotel Delivery' && !empty($customReturn)) ? $customReturn : $returnLocation;

    if (empty($actualPickup)) {
        $errors[] = "Please specify a valid pickup location.";
    }
    if (empty($actualReturn)) {
        $errors[] = "Please specify a valid return drop-off location.";
    }

    $pickupTimestamp = strtotime($pickupDateTime);
    $returnTimestamp = strtotime($returnDateTime);

    if (!$pickupTimestamp || !$returnTimestamp) {
        $errors[] = "Please enter valid pickup and return dates.";
    } elseif ($pickupTimestamp < time() - 300) {
        $errors[] = "Pickup date and time cannot be in the past.";
    } elseif ($returnTimestamp <= $pickupTimestamp) {
        $errors[] = "Return date and time must be after the pickup date and time.";
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $pickupStr = date('Y-m-d H:i:s', $pickupTimestamp);
            $returnStr = date('Y-m-d H:i:s', $returnTimestamp);

            // 1. Lock the vehicle record for update to serialize concurrent reservation requests
            $stmtLock = $pdo->prepare("SELECT id, name, brand, status, stock_quantity, daily_rate FROM cars WHERE id = :id FOR UPDATE");
            $stmtLock->execute(['id' => $carId]);
            $lockedCar = $stmtLock->fetch(PDO::FETCH_ASSOC);

            if (!$lockedCar) {
                $pdo->rollBack();
                $errors[] = "The selected vehicle was not found.";
            } elseif ($lockedCar['status'] === 'maintenance') {
                $pdo->rollBack();
                $errors[] = "This vehicle is currently undergoing scheduled maintenance and cannot be reserved.";
            } else {
                // 2. Overlap & Multi-Unit Stock Validation across all active bookings
                // Overlap condition: (new_pickup < existing_return AND new_return > existing_pickup)
                $stockQty = max(1, (int)($lockedCar['stock_quantity'] ?? 5));

                $stmtCountActive = $pdo->prepare("
                    SELECT COUNT(*) 
                    FROM bookings
                    WHERE car_id = :car_id
                      AND booking_status NOT IN ('cancelled', 'completed', 'returned')
                      AND (pickup_datetime < :new_return AND return_datetime > :new_pickup)
                ");
                $stmtCountActive->execute([
                    'car_id'     => $carId,
                    'new_pickup' => $pickupStr,
                    'new_return' => $returnStr
                ]);
                $activeOverlapping = (int)$stmtCountActive->fetchColumn();

                if ($activeOverlapping >= $stockQty) {
                    $pdo->rollBack();
                    $errors[] = "This vehicle is Fully Booked for your chosen rental schedule ({$activeOverlapping} of {$stockQty} units already reserved). Please select different dates or choose another vehicle.";
                } else {
                    // 3. Duplicate Submission / Rapid Refresh Guard
                    $stmtDup = $pdo->prepare("
                        SELECT id, booking_code FROM bookings
                        WHERE user_id = :user_id 
                          AND car_id = :car_id
                          AND pickup_datetime = :pickup
                          AND return_datetime = :return
                          AND created_at >= NOW() - INTERVAL 30 SECOND
                        LIMIT 1
                    ");
                    $stmtDup->execute([
                        'user_id' => $userId,
                        'car_id'  => $carId,
                        'pickup'  => $pickupStr,
                        'return'  => $returnStr
                    ]);
                    $existingRecent = $stmtDup->fetch();

                    if ($existingRecent) {
                        $pdo->rollBack();
                        redirect(url('customer/payment.php?booking_id=' . (int)$existingRecent['id']), 'Your reservation is already in progress. Please complete payment.', 'info');
                    } else {
                        // Compute official quote on server
                        $quote = calculate_rental_quote($lockedCar, $pickupDateTime, $returnDateTime, (bool)$withDriver, $selectedAddons);

                        // Generate Unique Booking Reference Code
                        $bookingCode = 'CRS-' . date('Y') . '-' . strtoupper(substr(uniqid(), -5));

                        $insertStmt = $pdo->prepare("
                            INSERT INTO bookings (
                                booking_code, user_id, car_id, driver_id,
                                pickup_datetime, return_datetime, pickup_location, return_location,
                                with_driver, driver_required, total_days, daily_rate, add_ons_cost, total_amount,
                                booking_status, payment_status
                            ) VALUES (
                                :booking_code, :user_id, :car_id, NULL,
                                :pickup_datetime, :return_datetime, :pickup_location, :return_location,
                                :with_driver, :driver_required, :total_days, :daily_rate, :add_ons_cost, :total_amount,
                                'pending', 'pending'
                            )
                        ");

                        $insertStmt->execute([
                            'booking_code'    => $bookingCode,
                            'user_id'         => $userId,
                            'car_id'          => $carId,
                            'pickup_datetime' => $pickupStr,
                            'return_datetime' => $returnStr,
                            'pickup_location' => $actualPickup,
                            'return_location' => $actualReturn,
                            'with_driver'     => $withDriver,
                            'driver_required' => $withDriver,
                            'total_days'      => $quote['total_days'],
                            'daily_rate'      => $lockedCar['daily_rate'],
                            'add_ons_cost'    => $quote['add_ons_cost'] + $quote['driver_cost'],
                            'total_amount'    => $quote['total_amount']
                        ]);

                        $bookingId = (int)$pdo->lastInsertId();

                        $pdo->commit();

                        // Redirect to Payment Gateway
                        redirect(url('customer/payment.php?booking_id=' . $bookingId), 'Reservation created! Please complete payment to confirm your booking.', 'success');
                    }
                }
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Booking error: " . $e->getMessage());
            $errors[] = "A database error occurred while creating your reservation. Please try again.";
        }
    }
}

$pageTitle = "Reserve " . $car['brand'] . ' ' . $car['name'];
include __DIR__ . '/includes/header.php';
?>

<div class="dashboard-header" style="margin-bottom: 25px;">
    <div class="dashboard-title">
        <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 4px;">
            <span class="badge badge-info"><i class="fa-solid fa-calendar-check"></i> Booking Wizard</span>
            <span class="badge badge-success"><i class="fa-solid fa-bolt"></i> Instant Confirmation</span>
        </div>
        <h1>Configure Your Rental Itinerary</h1>
        <p>Select pickup &amp; drop-off locations, rental schedule, chauffeur assistance, and optional add-ons.</p>
    </div>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger" style="margin-bottom: 24px;">
        <i class="fa-solid fa-circle-exclamation" style="font-size: 20px; margin-top: 2px;"></i>
        <div>
            <ul style="margin: 0; padding-left: 18px;">
                <?php foreach ($errors as $err): ?>
                    <li><?= e($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>

<form method="POST" action="book.php" id="bookingForm">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="submit_booking">
    <input type="hidden" name="car_id" value="<?= $car['id'] ?>">

    <div style="display: grid; grid-template-columns: 1.6fr 1fr; gap: 30px; margin-bottom: 60px;">
        
        <!-- Left Column: Form Controls -->
        <div>
            <!-- 1. Selected Car Banner -->
            <div class="glass-card" style="margin-bottom: 24px; padding: 20px; display: flex; align-items: center; justify-content: space-between; gap: 20px; flex-wrap: wrap;">
                <div style="display: flex; align-items: center; gap: 16px;">
                    <div style="width: 54px; height: 54px; border-radius: 12px; background: rgba(2, 132, 199, 0.15); color: #38bdf8; display: flex; align-items: center; justify-content: center; font-size: 24px;">
                        <i class="fa-solid fa-car-side"></i>
                    </div>
                    <div>
                        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 4px;">
                            <span class="badge badge-info" style="font-size: 11px;"><i class="fa-solid <?= e($car['category_icon'] ?? 'fa-car') ?>"></i> <?= e($car['category_name']) ?></span>
                            <?= render_status_badge($currentAvailability['status_key']) ?>
                            <?= render_stock_badge($currentAvailability['total_stock'], $currentAvailability['available_count'], $currentAvailability['booked_count'], $currentAvailability['status_key']) ?>
                        </div>
                        <h3 style="font-size: 20px; margin: 2px 0;"><?= e($car['brand'] . ' ' . $car['name']) ?> (<?= e($car['model_year']) ?>)</h3>
                        <span style="font-size: 13px; color: var(--text-secondary);"><?= e($car['fuel_type']) ?> &bull; <?= e($car['transmission']) ?> &bull; <?= $car['seating_capacity'] ?> Seats &bull; <?= e($car['license_plate']) ?></span>
                    </div>
                </div>
                <a href="cars.php" class="btn btn-secondary btn-sm"><i class="fa-solid fa-rotate"></i> Change Car</a>
            </div>

            <?php if (!$currentAvailability['is_bookable'] || $currentAvailability['available_count'] <= 0): ?>
                <div class="alert alert-danger" style="margin-bottom: 24px;">
                    <i class="fa-solid fa-ban" style="font-size: 22px; margin-top: 2px;"></i>
                    <div>
                        <strong>Unit Notice: Fully Booked for Selected Dates</strong><br>
                        All <?= $currentAvailability['total_stock'] ?> units of this vehicle model are currently reserved during your selected period. You may still customize your dates below or choose another model.
                    </div>
                </div>
            <?php endif; ?>

            <!-- 2. Pickup & Drop Locations -->
            <div class="glass-card" style="margin-bottom: 24px;">
                <h3 style="font-size: 18px; margin-bottom: 18px;"><i class="fa-solid fa-location-dot" style="color: #38bdf8;"></i> 1. Pickup &amp; Drop-off Locations</h3>
                
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="pickup_location">Pickup Location Hub <span class="req">*</span></label>
                        <select id="pickup_location" name="pickup_location" class="form-control" onchange="toggleCustomLoc('pickup')">
                            <?php foreach ($locations as $loc): ?>
                                <option value="<?= e($loc) ?>" <?= ($pickupLocation === $loc) ? 'selected' : '' ?>><?= e($loc) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="return_location">Drop-off / Return Hub <span class="req">*</span></label>
                        <select id="return_location" name="return_location" class="form-control" onchange="toggleCustomLoc('return')">
                            <?php foreach ($locations as $loc): ?>
                                <option value="<?= e($loc) ?>" <?= ($returnLocation === $loc) ? 'selected' : '' ?>><?= e($loc) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div id="customPickupWrapper" style="display: <?= ($pickupLocation === 'Custom Doorstep / Hotel Delivery') ? 'block' : 'none' ?>; margin-bottom: 16px;">
                    <label class="form-label" for="custom_pickup">Enter Complete Doorstep Pickup Address <span class="req">*</span></label>
                    <input type="text" id="custom_pickup" name="custom_pickup" class="form-control" placeholder="House/Flat No, Landmark, Area, City, PIN" value="<?= e($customPickup) ?>">
                </div>

                <div id="customReturnWrapper" style="display: <?= ($returnLocation === 'Custom Doorstep / Hotel Delivery') ? 'block' : 'none' ?>; margin-bottom: 16px;">
                    <label class="form-label" for="custom_return">Enter Complete Doorstep Drop-off Address <span class="req">*</span></label>
                    <input type="text" id="custom_return" name="custom_return" class="form-control" placeholder="House/Flat No, Landmark, Area, City, PIN" value="<?= e($customReturn) ?>">
                </div>
            </div>

            <!-- 3. Schedule Date & Time -->
            <div class="glass-card" style="margin-bottom: 24px;">
                <h3 style="font-size: 18px; margin-bottom: 18px;"><i class="fa-solid fa-clock" style="color: #fbbf24;"></i> 2. Rental Schedule &amp; Duration</h3>
                
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="pickup_datetime">Pickup Date &amp; Time <span class="req">*</span></label>
                        <input type="datetime-local" id="pickup_datetime" name="pickup_datetime" class="form-control" value="<?= e($pickupDateTime) ?>" required onchange="calculateLiveQuote()">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="return_datetime">Return Date &amp; Time <span class="req">*</span></label>
                        <input type="datetime-local" id="return_datetime" name="return_datetime" class="form-control" value="<?= e($returnDateTime) ?>" required onchange="calculateLiveQuote()">
                    </div>
                </div>

                <!-- Multi-Tier Pricing Preview Pills -->
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 10px; margin-top: 10px;">
                    <div style="background: rgba(255, 255, 255, 0.03); border: 1px solid var(--border-color); border-radius: 8px; padding: 10px; text-align: center;">
                        <span style="font-size: 10px; text-transform: uppercase; color: var(--text-muted); display: block;">Hourly Rate</span>
                        <strong style="color: #38bdf8; font-size: 14px;"><?= format_currency($pricingTiers['hourly']) ?>/hr</strong>
                    </div>
                    <div style="background: rgba(255, 255, 255, 0.03); border: 1px solid var(--border-color); border-radius: 8px; padding: 10px; text-align: center;">
                        <span style="font-size: 10px; text-transform: uppercase; color: var(--text-muted); display: block;">Daily Rate</span>
                        <strong style="color: #fff; font-size: 14px;"><?= format_currency($pricingTiers['daily']) ?>/day</strong>
                    </div>
                    <div style="background: rgba(245, 158, 11, 0.08); border: 1px solid rgba(245, 158, 11, 0.3); border-radius: 8px; padding: 10px; text-align: center;">
                        <span style="font-size: 10px; text-transform: uppercase; color: #fbbf24; display: block;">Weekly (15% OFF)</span>
                        <strong style="color: #fbbf24; font-size: 14px;"><?= format_currency($pricingTiers['weekly_daily']) ?>/day</strong>
                    </div>
                    <div style="background: rgba(16, 185, 129, 0.08); border: 1px solid rgba(16, 185, 129, 0.3); border-radius: 8px; padding: 10px; text-align: center;">
                        <span style="font-size: 10px; text-transform: uppercase; color: #34d399; display: block;">Monthly (30% OFF)</span>
                        <strong style="color: #34d399; font-size: 14px;"><?= format_currency($pricingTiers['monthly_daily']) ?>/day</strong>
                    </div>
                </div>

                <?php if (!empty($upcomingBookings)): ?>
                    <div style="background: rgba(245, 158, 11, 0.06); border: 1px dashed rgba(245, 158, 11, 0.35); border-radius: 10px; padding: 14px 16px; margin-top: 16px; font-size: 13px;">
                        <div style="font-weight: 700; color: #fbbf24; margin-bottom: 8px; display: flex; align-items: center; gap: 8px;">
                            <i class="fa-solid fa-calendar-xmark"></i> Existing Reserved Timeframes for This Vehicle:
                        </div>
                        <div style="color: var(--text-secondary); font-size: 12px; margin-bottom: 8px;">
                            Please select a pickup and return schedule that does not overlap with existing confirmed or pending reservations:
                        </div>
                        <div style="display: flex; flex-direction: column; gap: 6px;">
                            <?php foreach ($upcomingBookings as $bk): ?>
                                <div style="display: flex; align-items: center; justify-content: space-between; background: rgba(0,0,0,0.25); padding: 6px 12px; border-radius: 6px; font-size: 12px;">
                                    <span>
                                        <i class="fa-solid fa-clock" style="color: #fbbf24; margin-right: 6px;"></i>
                                        <strong style="color: #fff;"><?= format_datetime($bk['pickup_datetime']) ?></strong> &rarr; <strong style="color: #fff;"><?= format_datetime($bk['return_datetime']) ?></strong>
                                    </span>
                                    <span class="badge badge-warning" style="font-size: 10px; padding: 2px 6px;">
                                        <?= e(ucfirst($bk['booking_status'])) ?>
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- 4. Chauffeur / Driver Selection -->
            <div class="glass-card" style="margin-bottom: 24px;">
                <h3 style="font-size: 18px; margin-bottom: 18px;"><i class="fa-solid fa-id-card" style="color: #34d399;"></i> 3. Select Driving Mode (User Choice)</h3>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                    <!-- Option A: Self-Drive -->
                    <label style="background: rgba(255, 255, 255, 0.03); border: 1px solid var(--border-color); border-radius: 12px; padding: 18px; cursor: pointer; display: flex; gap: 12px; align-items: flex-start; transition: all 0.2s;">
                        <input type="radio" name="with_driver" value="0" <?= ($withDriver == 0) ? 'checked' : '' ?> style="margin-top: 4px;" onchange="calculateLiveQuote()">
                        <div>
                            <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 4px;">
                                <span class="badge badge-info" style="font-size: 10px; padding: 2px 6px;">Option A</span>
                                <strong style="color: #fff; font-size: 15px;">Self-Drive Rental</strong>
                            </div>
                            <span style="font-size: 12px; color: var(--text-secondary); line-height: 1.5; display: block;">
                                Drive yourself. No driver assigned. Uses verified customer license: <code><?= e($profile['driving_license_no'] ?? 'On File') ?></code>
                            </span>
                        </div>
                    </label>

                    <!-- Option B: With Driver -->
                    <label style="background: rgba(16, 185, 129, 0.05); border: 1px solid rgba(16, 185, 129, 0.3); border-radius: 12px; padding: 18px; cursor: pointer; display: flex; gap: 12px; align-items: flex-start; transition: all 0.2s;">
                        <input type="radio" name="with_driver" value="1" <?= ($withDriver == 1) ? 'checked' : '' ?> style="margin-top: 4px;" onchange="calculateLiveQuote()">
                        <div>
                            <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 4px;">
                                <span class="badge badge-success" style="font-size: 10px; padding: 2px 6px;">Option B</span>
                                <strong style="color: #34d399; font-size: 15px;">With Professional Driver</strong>
                            </div>
                            <span style="font-size: 12px; color: var(--text-secondary); line-height: 1.5; display: block;">
                                Booking requires driver assignment. Certified chauffeur appointed (+₹500/day or ₹60/hr).
                            </span>
                        </div>
                    </label>
                </div>
            </div>

            <!-- 5. Optional Add-ons -->
            <div class="glass-card">
                <h3 style="font-size: 18px; margin-bottom: 18px;"><i class="fa-solid fa-puzzle-piece" style="color: #c084fc;"></i> 4. Value-Added Services &amp; Protection</h3>

                <div style="display: flex; flex-direction: column; gap: 12px;">
                    <label style="background: rgba(255, 255, 255, 0.02); border: 1px solid var(--border-color); border-radius: 10px; padding: 14px 18px; display: flex; justify-content: space-between; align-items: center; cursor: pointer;">
                        <div style="display: flex; gap: 12px; align-items: center;">
                            <input type="checkbox" name="addons[]" value="insurance" <?= in_array('insurance', $selectedAddons) ? 'checked' : '' ?> onchange="calculateLiveQuote()">
                            <div>
                                <strong style="color: #fff; font-size: 14px;">Zero-Liability Comprehensive Damage Waiver</strong>
                                <div style="font-size: 12px; color: var(--text-muted);">Covers accidental exterior damage and glass/tire incidents</div>
                            </div>
                        </div>
                        <span style="font-weight: 700; color: #38bdf8; font-size: 13px;">+₹350/day</span>
                    </label>

                    <label style="background: rgba(255, 255, 255, 0.02); border: 1px solid var(--border-color); border-radius: 10px; padding: 14px 18px; display: flex; justify-content: space-between; align-items: center; cursor: pointer;">
                        <div style="display: flex; gap: 12px; align-items: center;">
                            <input type="checkbox" name="addons[]" value="gps" <?= in_array('gps', $selectedAddons) ? 'checked' : '' ?> onchange="calculateLiveQuote()">
                            <div>
                                <strong style="color: #fff; font-size: 14px;">High-Precision GPS Satellite Navigator Unit</strong>
                                <div style="font-size: 12px; color: var(--text-muted);">Real-time offline route guidance with live speed warnings</div>
                            </div>
                        </div>
                        <span style="font-weight: 700; color: #38bdf8; font-size: 13px;">+₹150/day</span>
                    </label>

                    <label style="background: rgba(255, 255, 255, 0.02); border: 1px solid var(--border-color); border-radius: 10px; padding: 14px 18px; display: flex; justify-content: space-between; align-items: center; cursor: pointer;">
                        <div style="display: flex; gap: 12px; align-items: center;">
                            <input type="checkbox" name="addons[]" value="child_seat" <?= in_array('child_seat', $selectedAddons) ? 'checked' : '' ?> onchange="calculateLiveQuote()">
                            <div>
                                <strong style="color: #fff; font-size: 14px;">ISOFIX Child Safety Booster Seat</strong>
                                <div style="font-size: 12px; color: var(--text-muted);">Padded safety seat suitable for toddlers (0-4 years)</div>
                            </div>
                        </div>
                        <span style="font-weight: 700; color: #38bdf8; font-size: 13px;">+₹200/day</span>
                    </label>
                </div>
            </div>
        </div>

        <!-- Right Column: Live Sticky Cost Summary Card -->
        <div>
            <div class="glass-card" style="position: sticky; top: 100px; border-top: 4px solid var(--primary);">
                <h3 style="font-size: 18px; margin-bottom: 16px;"><i class="fa-solid fa-receipt" style="color: var(--primary);"></i> Price Breakdown</h3>

                <!-- Live Duration Pill -->
                <div style="background: rgba(2, 132, 199, 0.12); border: 1px solid rgba(2, 132, 199, 0.3); border-radius: 10px; padding: 12px 16px; margin-bottom: 20px;">
                    <span style="font-size: 11px; text-transform: uppercase; color: var(--text-muted); display: block;">Total Rental Duration</span>
                    <strong id="liveDuration" style="font-size: 16px; color: #38bdf8;">Calculating...</strong>
                    <div id="livePackageTag" style="font-size: 12px; color: #34d399; font-weight: 600; margin-top: 2px;">Standard Daily Package</div>
                </div>

                <div style="display: flex; flex-direction: column; gap: 12px; font-size: 14px; border-bottom: 1px solid var(--border-color); padding-bottom: 16px; margin-bottom: 16px;">
                    <div style="display: flex; justify-content: space-between;">
                        <span style="color: var(--text-secondary);">Base Vehicle Rental</span>
                        <strong id="liveBaseCost" style="color: #fff;">₹0.00</strong>
                    </div>

                    <div style="display: flex; justify-content: space-between;">
                        <span style="color: var(--text-secondary);">Chauffeur / Driver Fee</span>
                        <strong id="liveDriverCost" style="color: #fff;">₹0.00</strong>
                    </div>

                    <div style="display: flex; justify-content: space-between;">
                        <span style="color: var(--text-secondary);">Selected Protection &amp; Add-ons</span>
                        <strong id="liveAddonsCost" style="color: #fff;">₹0.00</strong>
                    </div>

                    <div style="display: flex; justify-content: space-between;">
                        <span style="color: var(--text-secondary);">GST &amp; Service Tax (5%)</span>
                        <strong id="liveGst" style="color: #fff;">₹0.00</strong>
                    </div>
                </div>

                <!-- Grand Total -->
                <div style="display: flex; justify-content: space-between; align-items: baseline; margin-bottom: 24px;">
                    <span style="font-size: 16px; font-weight: 600; color: #fff;">Estimated Total</span>
                    <div style="text-align: right;">
                        <div id="liveGrandTotal" style="font-size: 28px; font-weight: 800; font-family: 'Outfit', sans-serif; color: #38bdf8;">
                            ₹0.00
                        </div>
                        <span style="font-size: 11px; color: var(--text-muted);">Inclusive of all taxes &amp; insurance</span>
                    </div>
                </div>

                <button type="submit" id="submitBookingBtn" class="btn btn-primary" style="width: 100%; padding: 14px; font-size: 16px;">
                    <i class="fa-solid fa-lock"></i> Proceed to Secure Payment
                </button>

                <div style="text-align: center; margin-top: 16px; font-size: 12px; color: var(--text-muted);">
                    <i class="fa-solid fa-shield-check" style="color: #34d399;"></i> 256-Bit Encrypted &bull; No Hidden Charges
                </div>
            </div>
        </div>
    </div>
</form>

<script>
document.getElementById('bookingForm')?.addEventListener('submit', function() {
    const btn = document.getElementById('submitBookingBtn');
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Reserving Vehicle...';
    }
});
</script>

<script>
const CAR_DAILY_RATE = <?= (float)$car['daily_rate'] ?>;
const CAR_HOURLY_RATE = <?= (float)$pricingTiers['hourly'] ?>;
const CAR_WEEKLY_RATE = <?= (float)$pricingTiers['weekly'] ?>;
const CAR_MONTHLY_RATE = <?= (float)$pricingTiers['monthly'] ?>;

function toggleCustomLoc(type) {
    const select = document.getElementById(type + '_location');
    const wrapper = document.getElementById('custom' + (type === 'pickup' ? 'Pickup' : 'Return') + 'Wrapper');
    if (select.value === 'Custom Doorstep / Hotel Delivery') {
        wrapper.style.display = 'block';
    } else {
        wrapper.style.display = 'none';
    }
}

function calculateLiveQuote() {
    const pickupVal = document.getElementById('pickup_datetime').value;
    const returnVal = document.getElementById('return_datetime').value;

    if (!pickupVal || !returnVal) return;

    const pickup = new Date(pickupVal);
    const returnDate = new Date(returnVal);

    let diffMs = returnDate - pickup;
    if (diffMs <= 0) diffMs = 3600000 * 24; // Default to 24h if invalid

    const totalHours = Math.max(1, Math.ceil(diffMs / (1000 * 60 * 60)));
    const totalDays = Math.ceil(totalHours / 24);

    let packageTag = "Standard Daily Package";
    let baseCarCost = 0;

    if (totalHours <= 12) {
        packageTag = "Short-Trip Hourly Package (" + totalHours + " Hours)";
        baseCarCost = totalHours * CAR_HOURLY_RATE;
    } else if (totalDays >= 30) {
        packageTag = "Monthly Package (30% Long-Term Discount Applied)";
        const months = Math.floor(totalDays / 30);
        const remDays = totalDays % 30;
        baseCarCost = (months * CAR_MONTHLY_RATE) + (remDays * (CAR_MONTHLY_RATE / 30));
    } else if (totalDays >= 7) {
        packageTag = "Weekly Package (15% Multi-Day Discount Applied)";
        const weeks = Math.floor(totalDays / 7);
        const remDays = totalDays % 7;
        baseCarCost = (weeks * CAR_WEEKLY_RATE) + (remDays * (CAR_WEEKLY_RATE / 7));
    } else {
        packageTag = "Standard Daily Package (" + totalDays + " Days)";
        baseCarCost = totalDays * CAR_DAILY_RATE;
    }

    // Driver Fee
    const withDriverRadio = document.querySelector('input[name="with_driver"]:checked');
    const withDriver = withDriverRadio ? parseInt(withDriverRadio.value) : 0;
    let driverCost = 0;
    if (withDriver === 1) {
        driverCost = (totalHours <= 12) ? (totalHours * 60) : (totalDays * 500);
    }

    // Addons
    let addonsCost = 0;
    if (document.querySelector('input[value="insurance"]:checked')) addonsCost += (totalDays * 350);
    if (document.querySelector('input[value="gps"]:checked')) addonsCost += (totalDays * 150);
    if (document.querySelector('input[value="child_seat"]:checked')) addonsCost += (totalDays * 200);

    const subtotal = baseCarCost + driverCost + addonsCost;
    const gst = subtotal * 0.05;
    const grandTotal = subtotal + gst;

    // Update UI
    let durationText = "";
    if (totalHours <= 12) {
        durationText = totalHours + " Hours";
    } else if (totalDays === 1) {
        durationText = "1 Day (" + totalHours + " Hours)";
    } else {
        durationText = totalDays + " Days (" + totalHours + " Hours)";
    }

    document.getElementById('liveDuration').innerText = durationText;
    document.getElementById('livePackageTag').innerText = packageTag;
    document.getElementById('liveBaseCost').innerText = '₹' + baseCarCost.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    document.getElementById('liveDriverCost').innerText = '₹' + driverCost.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    document.getElementById('liveAddonsCost').innerText = '₹' + addonsCost.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    document.getElementById('liveGst').innerText = '₹' + gst.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    document.getElementById('liveGrandTotal').innerText = '₹' + grandTotal.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});
}

document.addEventListener('DOMContentLoaded', () => {
    calculateLiveQuote();
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
