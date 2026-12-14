<?php
/**
 * ==========================================================
 * Drivemate – Car Rental System (CRS)
 * Vehicle Detail View & Technical Specifications (Phase 3)
 * ==========================================================
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

// Safe integer casting for vehicle ID
$carId = (int)get('id', 0);
if ($carId <= 0) {
    redirect(url('cars.php'), 'Please select a valid vehicle to view details.', 'warning');
}

$pdo = getDBConnection();

// Fetch vehicle record with category details using prepared statement
$stmt = $pdo->prepare("
    SELECT c.*, cat.name AS category_name, cat.icon AS category_icon, cat.description AS category_desc
    FROM cars c
    JOIN categories cat ON c.category_id = cat.id
    WHERE c.id = :id
    LIMIT 1
");
$stmt->execute(['id' => $carId]);
$car = $stmt->fetch();

if (!$car) {
    redirect(url('cars.php'), 'The requested vehicle could not be found in our fleet.', 'danger');
}

// Decode JSON features safely
$features = [];
if (!empty($car['features_json'])) {
    $decoded = json_decode($car['features_json'], true);
    if (is_array($decoded)) {
        $features = $decoded;
    }
}

// Decode gallery images safely
$galleryImages = [];
if (!empty($car['gallery_json'])) {
    $decodedGallery = json_decode($car['gallery_json'], true);
    if (is_array($decodedGallery)) {
        $galleryImages = $decodedGallery;
    }
}

// Fetch verified customer reviews
$stmtRev = $pdo->prepare("
    SELECT r.*, u.name AS user_name
    FROM reviews r
    JOIN users u ON r.user_id = u.id
    WHERE r.car_id = :car_id
    ORDER BY r.created_at DESC
");
$stmtRev->execute(['car_id' => $carId]);
$reviews = $stmtRev->fetchAll();

// Calculate review metrics
$reviewCount = count($reviews);
$averageRating = 0.0;
if ($reviewCount > 0) {
    $totalStars = 0;
    foreach ($reviews as $rev) {
        $totalStars += (int)$rev['rating'];
    }
    $averageRating = round($totalStars / $reviewCount, 1);
}

// Compute multi-tier pricing
$pricingTiers = get_car_pricing_tiers($car);

// Compute multi-unit stock & real-time availability
$stockInfo = get_car_stock_and_availability($car);

// Book button destination logic:
// If guest -> redirect to login.php with redirect parameter
// If logged in customer -> link toward book.php
$loggedIn = isLoggedIn();
$isCustomer = ($loggedIn && getLoggedInRole() === 'customer');

if (!$loggedIn) {
    $bookButtonUrl = url('login.php?redirect=' . urlencode('car_detail.php?id=' . $carId));
} else {
    $bookButtonUrl = url('book.php?car_id=' . $carId);
}

$pageTitle = $car['brand'] . ' ' . $car['name'] . ' – Specifications | Drivemate';
include __DIR__ . '/includes/header.php';
?>

<!-- Breadcrumb Navigation -->
<div style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
    <a href="<?= url('cars.php') ?>" class="btn btn-secondary btn-sm">
        <i class="fa-solid fa-arrow-left"></i> Back to Fleet Catalog
    </a>

    <div style="display: flex; align-items: center; gap: 10px;">
        <span class="badge badge-info"><i class="fa-solid <?= e($car['category_icon'] ?? 'fa-car') ?>"></i> <?= e($car['category_name']) ?></span>
        <?= render_status_badge($stockInfo['status_key']) ?>
    </div>
</div>

<div style="display: grid; grid-template-columns: 1.5fr 1fr; gap: 30px; margin-bottom: 60px;">
    <!-- Left Column: Vehicle Overview, Gallery, Specs & Reviews -->
    <div>
        <!-- Main Vehicle Showcase Card -->
        <div class="glass-card" style="margin-bottom: 24px; padding: 0; overflow: hidden; border-radius: 18px;">
            <!-- Gallery & Main Image Preview Area -->
            <div style="background: linear-gradient(135deg, rgba(15, 23, 42, 0.95), rgba(2, 132, 199, 0.2)), #090d16; padding: 35px 24px; text-align: center; border-bottom: 1px solid var(--border-color); position: relative;">
                <div style="max-width: 500px; margin: 0 auto 20px auto; min-height: 220px; display: flex; align-items: center; justify-content: center;">
                    <?= render_car_image_card($car, $car['brand'] . ' ' . $car['name'], 'max-height: 240px; object-fit: contain; width: auto; max-width: 100%;') ?>
                </div>

                <h1 style="font-size: 32px; margin-bottom: 6px;"><?= e($car['brand'] . ' ' . $car['name']) ?></h1>
                <p style="color: var(--text-secondary); font-size: 14px;">
                    Model Year: <strong style="color: #fff;"><?= e($car['model_year']) ?></strong> &bull; 
                    License Plate: <span style="font-family: monospace; color: #38bdf8;"><?= e($car['license_plate']) ?></span> &bull; 
                    Category: <strong style="color: #fff;"><?= e($car['category_name']) ?></strong>
                </p>

                <!-- Rating Summary Badge -->
                <div style="display: inline-flex; align-items: center; gap: 8px; margin-top: 14px; background: rgba(245, 158, 11, 0.12); border: 1px solid rgba(245, 158, 11, 0.3); padding: 6px 16px; border-radius: 50px; color: #fbbf24; font-size: 14px; font-weight: 600;">
                    <i class="fa-solid fa-star"></i>
                    <span><?= $reviewCount > 0 ? $averageRating . ' / 5.0' : 'New to Fleet' ?></span>
                    <span style="color: var(--text-muted); font-size: 12px; font-weight: 400;">(<?= $reviewCount ?> <?= $reviewCount === 1 ? 'review' : 'reviews' ?>)</span>
                </div>
            </div>

            <!-- Technical Specifications Grid -->
            <div style="padding: 30px;">
                <h3 style="font-size: 20px; margin-bottom: 18px; display: flex; align-items: center; gap: 10px;">
                    <i class="fa-solid fa-sliders" style="color: var(--primary);"></i> Technical Specifications
                </h3>

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 16px; margin-bottom: 30px;">
                    <div style="background: rgba(255, 255, 255, 0.03); border: 1px solid var(--border-color); border-radius: 12px; padding: 16px;">
                        <span style="font-size: 11px; text-transform: uppercase; color: var(--text-muted); letter-spacing: 0.5px;">Fuel Type</span>
                        <div style="font-size: 16px; font-weight: 600; color: #fff; margin-top: 4px; display: flex; align-items: center; gap: 8px;">
                            <i class="fa-solid fa-gas-pump" style="color: #fbbf24;"></i> <?= e($car['fuel_type']) ?>
                        </div>
                    </div>

                    <div style="background: rgba(255, 255, 255, 0.03); border: 1px solid var(--border-color); border-radius: 12px; padding: 16px;">
                        <span style="font-size: 11px; text-transform: uppercase; color: var(--text-muted); letter-spacing: 0.5px;">Transmission</span>
                        <div style="font-size: 16px; font-weight: 600; color: #fff; margin-top: 4px; display: flex; align-items: center; gap: 8px;">
                            <i class="fa-solid fa-gear" style="color: #34d399;"></i> <?= e($car['transmission']) ?>
                        </div>
                    </div>

                    <div style="background: rgba(255, 255, 255, 0.03); border: 1px solid var(--border-color); border-radius: 12px; padding: 16px;">
                        <span style="font-size: 11px; text-transform: uppercase; color: var(--text-muted); letter-spacing: 0.5px;">Seating Capacity</span>
                        <div style="font-size: 16px; font-weight: 600; color: #fff; margin-top: 4px; display: flex; align-items: center; gap: 8px;">
                            <i class="fa-solid fa-users" style="color: var(--primary);"></i> <?= (int)$car['seating_capacity'] ?> Persons
                        </div>
                    </div>

                    <div style="background: rgba(255, 255, 255, 0.03); border: 1px solid var(--border-color); border-radius: 12px; padding: 16px;">
                        <span style="font-size: 11px; text-transform: uppercase; color: var(--text-muted); letter-spacing: 0.5px;">Fuel Efficiency</span>
                        <div style="font-size: 16px; font-weight: 600; color: #fff; margin-top: 4px; display: flex; align-items: center; gap: 8px;">
                            <i class="fa-solid fa-gauge-high" style="color: #c084fc;"></i> <?= e($car['mileage'] ?? 'Standard') ?>
                        </div>
                    </div>

                    <?php if (!empty($car['engine_capacity'])): ?>
                        <div style="background: rgba(255, 255, 255, 0.03); border: 1px solid var(--border-color); border-radius: 12px; padding: 16px;">
                            <span style="font-size: 11px; text-transform: uppercase; color: var(--text-muted); letter-spacing: 0.5px;">Engine / Powertrain</span>
                            <div style="font-size: 15px; font-weight: 600; color: #38bdf8; margin-top: 4px; display: flex; align-items: center; gap: 8px;">
                                <i class="fa-solid fa-bolt" style="color: #38bdf8;"></i> <?= e($car['engine_capacity']) ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Fleet Stock & Dynamic Availability Breakdown -->
                <div style="background: rgba(2, 132, 199, 0.06); border: 1px solid rgba(2, 132, 199, 0.25); border-radius: 14px; padding: 20px; margin-bottom: 26px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; flex-wrap: wrap; gap: 8px;">
                        <h4 style="font-size: 15px; margin: 0; color: #38bdf8; display: flex; align-items: center; gap: 8px;">
                            <i class="fa-solid fa-boxes-stacked"></i> Fleet Inventory &amp; Live Availability
                        </h4>
                        <?= render_status_badge($stockInfo['status_key']) ?>
                    </div>

                    <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; text-align: center;">
                        <div style="background: rgba(255, 255, 255, 0.03); border: 1px solid var(--border-color); border-radius: 10px; padding: 12px;">
                            <span style="font-size: 11px; text-transform: uppercase; color: var(--text-muted); display: block;">Total Stock</span>
                            <strong style="font-size: 22px; font-weight: 800; color: #fff; font-family: 'Outfit', sans-serif;"><?= (int)$stockInfo['total_stock'] ?></strong>
                            <span style="font-size: 11px; color: var(--text-muted); display: block;">Units In Fleet</span>
                        </div>

                        <div style="background: rgba(16, 185, 129, 0.08); border: 1px solid rgba(16, 185, 129, 0.3); border-radius: 10px; padding: 12px;">
                            <span style="font-size: 11px; text-transform: uppercase; color: #34d399; display: block;">Available</span>
                            <strong style="font-size: 22px; font-weight: 800; color: <?= $stockInfo['available_count'] > 0 ? '#34d399' : '#f87171' ?>; font-family: 'Outfit', sans-serif;"><?= (int)$stockInfo['available_count'] ?></strong>
                            <span style="font-size: 11px; color: var(--text-muted); display: block;">Ready to Book</span>
                        </div>

                        <div style="background: rgba(56, 189, 248, 0.08); border: 1px solid rgba(56, 189, 248, 0.3); border-radius: 10px; padding: 12px;">
                            <span style="font-size: 11px; text-transform: uppercase; color: #38bdf8; display: block;">Booked</span>
                            <strong style="font-size: 22px; font-weight: 800; color: <?= $stockInfo['booked_count'] > 0 ? '#38bdf8' : 'var(--text-muted)' ?>; font-family: 'Outfit', sans-serif;"><?= (int)$stockInfo['booked_count'] ?></strong>
                            <span style="font-size: 11px; color: var(--text-muted); display: block;">On Trip / Reserved</span>
                        </div>
                    </div>
                </div>

                <!-- Decoded Features & Equipment Badges -->
                <h3 style="font-size: 20px; margin: 0 0 16px 0; display: flex; align-items: center; gap: 10px;">
                    <i class="fa-solid fa-list-check" style="color: #38bdf8;"></i> Vehicle Features &amp; Amenities
                </h3>

                <?php if (empty($features)): ?>
                    <p style="color: var(--text-secondary); font-size: 14px;">Standard factory equipment included.</p>
                <?php else: ?>
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px;">
                        <?php foreach ($features as $feat): ?>
                            <div style="display: flex; align-items: center; gap: 10px; font-size: 14px; color: var(--text-secondary); background: rgba(255, 255, 255, 0.02); padding: 12px 16px; border-radius: 10px; border: 1px solid var(--border-color);">
                                <i class="fa-solid fa-circle-check" style="color: #34d399; font-size: 15px;"></i>
                                <span style="color: #f1f5f9;"><?= e($feat) ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Verified Reviews Section -->
        <div class="glass-card">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h3 style="font-size: 20px; margin: 0; display: flex; align-items: center; gap: 10px;">
                    <i class="fa-solid fa-star" style="color: #fbbf24;"></i> Verified Customer Reviews
                </h3>
                <span class="badge badge-info"><?= $reviewCount ?> <?= $reviewCount === 1 ? 'Review' : 'Reviews' ?></span>
            </div>

            <?php if (empty($reviews)): ?>
                <div style="text-align: center; padding: 40px 20px; background: rgba(255, 255, 255, 0.02); border-radius: 12px; border: 1px dashed var(--border-color);">
                    <i class="fa-solid fa-comments" style="font-size: 36px; color: var(--text-muted); margin-bottom: 12px;"></i>
                    <p style="color: var(--text-secondary); font-size: 14px; margin: 0;">No reviews recorded yet for this vehicle.</p>
                </div>
            <?php else: ?>
                <div style="display: flex; flex-direction: column; gap: 14px;">
                    <?php foreach ($reviews as $rev): 
                        $rating = max(1, min(5, (int)$rev['rating']));
                    ?>
                        <div style="background: rgba(255, 255, 255, 0.02); border: 1px solid var(--border-color); border-radius: 12px; padding: 18px;">
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                                <strong style="font-size: 15px; color: #fff; display: flex; align-items: center; gap: 8px;">
                                    <i class="fa-solid fa-circle-user" style="color: var(--primary);"></i> <?= e($rev['user_name']) ?>
                                </strong>
                                <div style="color: #fbbf24; font-size: 13px;">
                                    <?php for ($i = 1; $i <= 5; $i++): ?>
                                        <i class="fa-<?= ($i <= $rating) ? 'solid' : 'regular' ?> fa-star"></i>
                                    <?php endfor; ?>
                                </div>
                            </div>
                            <p style="color: var(--text-secondary); font-size: 14px; line-height: 1.6; margin-bottom: 8px;">
                                <?= e($rev['comment']) ?>
                            </p>
                            <span style="font-size: 12px; color: var(--text-muted); display: block;">
                                <i class="fa-solid fa-calendar" style="margin-right: 4px;"></i> <?= format_date($rev['created_at']) ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Right Column: Calculated Rental Pricing & Reservation Action Card -->
    <div>
        <div class="glass-card" style="position: sticky; top: 100px; border-top: 4px solid var(--primary); border-radius: 18px;">
            <div style="display: flex; justify-content: space-between; align-items: flex-start;">
                <div>
                    <div style="font-size: 12px; text-transform: uppercase; color: var(--text-muted); letter-spacing: 0.5px;">Standard Daily Tariff</div>
                    <div style="font-size: 34px; font-weight: 800; font-family: 'Outfit', sans-serif; color: #fff; margin: 4px 0 16px 0;">
                        <?= format_currency($car['daily_rate']) ?> <span style="font-size: 14px; color: var(--text-muted); font-weight: 400;">/ 24 Hours</span>
                    </div>
                </div>
                <div>
                    <?= render_status_badge($stockInfo['status_key']) ?>
                </div>
            </div>

            <!-- Stock Availability Banner -->
            <div style="margin-bottom: 18px; background: rgba(255, 255, 255, 0.02); border: 1px solid var(--border-color); border-radius: 10px; padding: 10px 14px; display: flex; justify-content: space-between; align-items: center; font-size: 12px;">
                <div>
                    <span style="color: var(--text-muted);">Total Stock:</span>
                    <strong style="color: #fff; margin-left: 4px;"><?= (int)$stockInfo['total_stock'] ?></strong>
                </div>
                <div style="color: rgba(255,255,255,0.15);">|</div>
                <div>
                    <span style="color: var(--text-muted);">Available:</span>
                    <strong style="color: <?= $stockInfo['available_count'] > 0 ? '#34d399' : '#f87171' ?>; margin-left: 4px;"><?= (int)$stockInfo['available_count'] ?></strong>
                </div>
                <div style="color: rgba(255,255,255,0.15);">|</div>
                <div>
                    <span style="color: var(--text-muted);">Booked:</span>
                    <strong style="color: <?= $stockInfo['booked_count'] > 0 ? '#38bdf8' : 'var(--text-muted)' ?>; margin-left: 4px;"><?= (int)$stockInfo['booked_count'] ?></strong>
                </div>
            </div>

            <?php if ($stockInfo['status_key'] === 'limited'): ?>
                <div style="margin-bottom: 16px; padding: 10px 14px; background: rgba(245, 158, 11, 0.1); border: 1px solid rgba(245, 158, 11, 0.3); border-radius: 10px; color: #fbbf24; font-size: 12px; display: flex; align-items: center; gap: 8px;">
                    <i class="fa-solid fa-triangle-exclamation"></i>
                    <span><strong>High Demand:</strong> Only <?= (int)$stockInfo['available_count'] ?> of <?= (int)$stockInfo['total_stock'] ?> units currently unreserved!</span>
                </div>
            <?php endif; ?>

            <!-- Multi-Tier Pricing Breakdown Cards -->
            <div style="margin-bottom: 24px;">
                <div style="font-size: 13px; font-weight: 700; color: #38bdf8; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 12px;">
                    <i class="fa-solid fa-tags"></i> Calculated Rental Rates
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                    <div style="background: rgba(255, 255, 255, 0.03); border: 1px solid var(--border-color); border-radius: 10px; padding: 12px;">
                        <span style="font-size: 11px; text-transform: uppercase; color: var(--text-muted); display: block;">Hourly Rate</span>
                        <strong style="color: #38bdf8; font-size: 16px;"><?= format_currency($pricingTiers['hourly']) ?></strong><span style="font-size: 11px; color: var(--text-muted);">/hr</span>
                    </div>

                    <div style="background: rgba(255, 255, 255, 0.03); border: 1px solid var(--border-color); border-radius: 10px; padding: 12px;">
                        <span style="font-size: 11px; text-transform: uppercase; color: var(--text-muted); display: block;">Daily Rate</span>
                        <strong style="color: #fff; font-size: 16px;"><?= format_currency($pricingTiers['daily']) ?></strong><span style="font-size: 11px; color: var(--text-muted);">/day</span>
                    </div>

                    <div style="background: rgba(245, 158, 11, 0.08); border: 1px solid rgba(245, 158, 11, 0.3); border-radius: 10px; padding: 12px;">
                        <span style="font-size: 11px; text-transform: uppercase; color: #fbbf24; display: block;">Weekly (15% OFF)</span>
                        <strong style="color: #fbbf24; font-size: 16px;"><?= format_currency($pricingTiers['weekly']) ?></strong><span style="font-size: 11px; color: var(--text-muted);">/wk</span>
                    </div>

                    <div style="background: rgba(16, 185, 129, 0.08); border: 1px solid rgba(16, 185, 129, 0.3); border-radius: 10px; padding: 12px;">
                        <span style="font-size: 11px; text-transform: uppercase; color: #34d399; display: block;">Monthly (30% OFF)</span>
                        <strong style="color: #34d399; font-size: 16px;"><?= format_currency($pricingTiers['monthly']) ?></strong><span style="font-size: 11px; color: var(--text-muted);">/mo</span>
                    </div>
                </div>
            </div>

            <!-- Key Inclusions -->
            <div style="border-top: 1px solid var(--border-color); padding-top: 18px; margin-bottom: 24px;">
                <h4 style="font-size: 14px; margin-bottom: 12px; color: #fff;"><i class="fa-solid fa-shield-halved" style="color: #34d399;"></i> Rental Package Inclusions</h4>
                <ul style="list-style: none; padding: 0; margin: 0; font-size: 13px; color: var(--text-secondary);">
                    <li style="margin-bottom: 8px; display: flex; align-items: center; gap: 8px;"><i class="fa-solid fa-circle-check" style="color: #34d399;"></i> Doorstep / Hub Pickup &amp; Return</li>
                    <li style="margin-bottom: 8px; display: flex; align-items: center; gap: 8px;"><i class="fa-solid fa-circle-check" style="color: #34d399;"></i> Verified Professional Chauffeur Option</li>
                    <li style="margin-bottom: 8px; display: flex; align-items: center; gap: 8px;"><i class="fa-solid fa-circle-check" style="color: #34d399;"></i> Comprehensive Insurance Coverage</li>
                    <li style="margin-bottom: 8px; display: flex; align-items: center; gap: 8px;"><i class="fa-solid fa-circle-check" style="color: #34d399;"></i> Clean, sanitized vehicle delivery</li>
                </ul>
            </div>

            <!-- "Book This Car" Action Button & Authentication Gate -->
            <?php if ($stockInfo['is_bookable'] && $stockInfo['available_count'] > 0): ?>
                <?php if (!$loggedIn): ?>
                    <a href="<?= $bookButtonUrl ?>" class="btn btn-primary" style="width: 100%; padding: 14px; font-size: 16px;">
                        <i class="fa-solid fa-right-to-bracket"></i> Sign In to Book This Car
                    </a>
                    <div style="font-size: 12px; color: var(--text-muted); text-align: center; margin-top: 10px;">
                        New to Drivemate? <a href="<?= url('register.php') ?>" style="color: var(--primary);">Create an account</a>
                    </div>
                <?php else: ?>
                    <a href="<?= $bookButtonUrl ?>" class="btn btn-primary" style="width: 100%; padding: 14px; font-size: 16px;">
                        <i class="fa-solid fa-calendar-check"></i> Book This Car
                    </a>
                    <div style="font-size: 12px; color: var(--text-muted); text-align: center; margin-top: 10px;">
                        Logged in as <strong style="color: #fff;"><?= e(getLoggedInUser()['name'] ?? 'Customer') ?></strong>
                    </div>
                <?php endif; ?>

                <?php 
                $upcomingBookings = get_car_booked_ranges($carId);
                if (!empty($upcomingBookings)): 
                ?>
                    <div style="margin-top: 20px; padding: 12px 14px; background: rgba(245, 158, 11, 0.06); border: 1px dashed rgba(245, 158, 11, 0.35); border-radius: 10px; font-size: 12px;">
                        <div style="color: #fbbf24; font-weight: 700; margin-bottom: 6px; display: flex; align-items: center; gap: 6px;">
                            <i class="fa-solid fa-calendar-xmark"></i> Active / Upcoming Bookings (<?= count($upcomingBookings) ?>):
                        </div>
                        <ul style="margin: 0; padding-left: 16px; color: var(--text-secondary); line-height: 1.5;">
                            <?php foreach (array_slice($upcomingBookings, 0, 3) as $bk): ?>
                                <li><?= format_datetime($bk['pickup_datetime']) ?> &rarr; <?= format_datetime($bk['return_datetime']) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
            <?php else: ?>
                <button class="btn btn-secondary" style="width: 100%; padding: 14px; font-size: 15px; cursor: not-allowed; opacity: 0.6;" disabled>
                    <i class="fa-solid fa-ban"></i> <?= e($stockInfo['status_label']) ?>
                </button>
                <div style="font-size: 12px; color: #f87171; text-align: center; margin-top: 10px; line-height: 1.4;">
                    <?php if ($stockInfo['status_key'] === 'maintenance'): ?>
                        This vehicle is currently undergoing maintenance.
                    <?php else: ?>
                        All <?= (int)$stockInfo['total_stock'] ?> units of this model are currently booked. Please select another vehicle or check alternate dates.
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
