<?php
/**
 * ==========================================================
 * Drivemate – Car Rental System (CRS)
 * Main Public Landing Portal & Fleet Showcase (Phase 3)
 * ==========================================================

 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$pdo = getDBConnection();

// 1. Fetch Categories with Dynamic Vehicle Count
$categories = [];
try {
    $stmtCat = $pdo->query("
        SELECT cat.*, COUNT(c.id) AS total_vehicles
        FROM categories cat
        LEFT JOIN cars c ON cat.id = c.category_id AND c.status = 'available'
        GROUP BY cat.id
        ORDER BY cat.id ASC
    ");
    $categories = $stmtCat->fetchAll();
} catch (Exception $e) {
    error_log("Homepage categories error: " . $e->getMessage());
}

// 2. Fetch Top Featured Available Fleet Vehicles
$featuredCars = [];
try {
    $stmtFeatured = $pdo->query("
        SELECT c.*, cat.name AS category_name, cat.icon AS category_icon
        FROM cars c
        JOIN categories cat ON c.category_id = cat.id
        WHERE c.status = 'available'
        ORDER BY c.daily_rate DESC
        LIMIT 4
    ");
    $featuredCars = $stmtFeatured->fetchAll();
} catch (Exception $e) {
    error_log("Homepage featured cars error: " . $e->getMessage());
}

// 3. Available Cars for the Hero Quick Selector
$allAvailableCars = [];
try {
    $allAvailableCars = $pdo->query("
        SELECT id, brand, name, daily_rate 
        FROM cars 
        WHERE status = 'available' 
        ORDER BY brand ASC, name ASC
    ")->fetchAll();
} catch (Exception $e) {}

$pageTitle = "Drivemate – Premium Car Rental & Chauffeur Mobility";
include __DIR__ . '/includes/header.php';
?>

<!-- 1. Drivemate Hero Section -->
<section class="hero-section" style="padding: 40px 0 60px 0; text-align: center;">
    <div style="max-width: 900px; margin: 0 auto;">
        <div style="display: inline-flex; align-items: center; gap: 8px; padding: 6px 18px; background: rgba(16, 185, 129, 0.15); border: 1px solid rgba(16, 185, 129, 0.35); border-radius: 50px; color: #34d399; font-size: 13px; font-weight: 600; margin-bottom: 22px;">
            <i class="fa-solid fa-car-side"></i> Drivemate &bull;
        </div>
        
        <h1 style="font-size: 48px; line-height: 1.2; letter-spacing: -1px; margin-bottom: 20px; font-family: 'Outfit', sans-serif;">
            Drive Your Ambition With <span style="background: linear-gradient(135deg, #10b981, #34d399); -webkit-background-clip: text; -webkit-text-fill-color: transparent;">Drivemate</span>
        </h1>
        
        <p style="color: var(--text-secondary); font-size: 17px; line-height: 1.7; margin-bottom: 35px; max-width: 760px; margin-left: auto; margin-right: auto;">
            A computerized car rental management system designed to streamline vehicle reservations, provide transparent multi-tier tariffs, and automate chauffeur duty scheduling.
        </p>

        <!-- Quick Vehicle Finder & Hub Selection Widget -->
        <div class="glass-card" style="background: rgba(12, 28, 23, 0.95); border: 1px solid rgba(16, 185, 129, 0.35); box-shadow: 0 20px 50px rgba(0,0,0,0.5); padding: 28px; border-radius: 18px; margin-bottom: 35px; text-align: left;">
            <div style="font-size: 13px; font-weight: 700; color: #34d399; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 16px;">
                <i class="fa-solid fa-magnifying-glass-location"></i> Quick Fleet Finder &bull; Select Route &amp; Model
            </div>

            <form method="GET" action="cars.php">
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; align-items: flex-end;">
                    <div>
                        <label class="form-label" for="hero_pickup" style="font-size: 12px; color: var(--text-muted);"><i class="fa-solid fa-location-dot" style="color: #34d399;"></i> Pickup Hub</label>
                        <select id="hero_pickup" name="pickup_location" class="form-control" style="background: #06110d; border-color: rgba(255,255,255,0.15);">
                            <?php foreach (get_standard_locations() as $loc): ?>
                                <option value="<?= e($loc) ?>"><?= e($loc) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label class="form-label" for="hero_cat" style="font-size: 12px; color: var(--text-muted);"><i class="fa-solid fa-layer-group" style="color: #34d399;"></i> Vehicle Category</label>
                        <select id="hero_cat" name="category" class="form-control" style="background: #06110d; border-color: rgba(255,255,255,0.15);">
                            <option value="">All Categories</option>
                            <?php foreach ($categories as $c): ?>
                                <option value="<?= $c['id'] ?>"><?= e($c['name']) ?> (<?= $c['total_vehicles'] ?> available)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label class="form-label" for="hero_fuel" style="font-size: 12px; color: var(--text-muted);"><i class="fa-solid fa-gas-pump" style="color: #fbbf24;"></i> Fuel Type</label>
                        <select id="hero_fuel" name="fuel" class="form-control" style="background: #06110d; border-color: rgba(255,255,255,0.15);">
                            <option value="">Any Fuel Type</option>
                            <option value="Petrol">Petrol</option>
                            <option value="Diesel">Diesel</option>
                            <option value="Electric">Electric</option>
                            <option value="Hybrid">Hybrid</option>
                        </select>
                    </div>

                    <div>
                        <button type="submit" class="btn btn-primary" style="width: 100%; padding: 13px; font-size: 15px;">
                            <i class="fa-solid fa-magnifying-glass"></i> Find Available Cars
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <!-- Action CTA Buttons -->
        <div style="display: flex; justify-content: center; gap: 16px; flex-wrap: wrap;">
            <a href="<?= url('cars.php') ?>" class="btn btn-primary" style="padding: 14px 32px; font-size: 16px;">
                <i class="fa-solid fa-car"></i> Explore Entire Fleet
            </a>
            <?php if (!isLoggedIn()): ?>
                <a href="<?= url('register.php') ?>" class="btn btn-secondary" style="padding: 14px 28px; font-size: 16px;">
                    <i class="fa-solid fa-user-plus"></i> Customer Sign Up
                </a>
            <?php else: ?>
                <a href="<?= url(getLoggedInRole() . '/dashboard.php') ?>" class="btn btn-secondary" style="padding: 14px 28px; font-size: 16px;">
                    <i class="fa-solid fa-gauge"></i> Go to Dashboard
                </a>
            <?php endif; ?>
            <a href="<?= url('admin/login.php') ?>" class="btn btn-secondary" style="padding: 14px 24px; font-size: 16px; color: #fbbf24; border-color: rgba(245, 158, 11, 0.3);">
                <i class="fa-solid fa-shield-halved"></i> Admin Portal
            </a>
        </div>
    </div>
</section>

<!-- 2. Vehicle Categories Showcase -->
<?php if (!empty($categories)): ?>
<section style="margin: 50px 0;">
    <div style="text-align: center; margin-bottom: 35px;">
        <div style="color: var(--primary); font-weight: 700; font-size: 13px; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 6px;">
            Vehicle Classifications
        </div>
        <h2 style="font-size: 32px;">Browse By Category</h2>
        <p style="color: var(--text-secondary); font-size: 15px; margin-top: 6px;">Explore our versatile collection of luxury, executive, and economic rental vehicles.</p>
    </div>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 24px;">
        <?php foreach ($categories as $cat): ?>
            <div class="glass-card" style="padding: 26px; transition: var(--transition);">
                <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 18px;">
                    <div style="width: 52px; height: 52px; border-radius: 14px; background: rgba(2, 132, 199, 0.12); color: #38bdf8; display: flex; align-items: center; justify-content: center; font-size: 22px;">
                        <i class="fa-solid <?= e($cat['icon'] ?: 'fa-car') ?>"></i>
                    </div>
                    <span class="badge badge-info"><?= $cat['total_vehicles'] ?> In Fleet</span>
                </div>

                <h3 style="font-size: 20px; margin-bottom: 8px;"><?= e($cat['name']) ?></h3>
                <p style="color: var(--text-secondary); font-size: 14px; line-height: 1.6; margin-bottom: 18px;">
                    <?= e($cat['description']) ?>
                </p>

                <a href="<?= url('cars.php?category=' . $cat['id']) ?>" style="font-size: 13px; font-weight: 600; color: var(--primary); display: inline-flex; align-items: center; gap: 6px;">
                    View Available <?= e($cat['name']) ?>s <i class="fa-solid fa-arrow-right"></i>
                </a>
            </div>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<!-- 3. Featured Fleet Vehicles Section -->
<?php if (!empty($featuredCars)): ?>
<section style="margin: 60px 0;">
    <div style="display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 35px; flex-wrap: wrap; gap: 16px;">
        <div>
            <div style="color: var(--primary); font-weight: 700; font-size: 13px; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 6px;">
                Handpicked Premium Fleet
            </div>
            <h2 style="font-size: 32px; margin: 0;">Featured Vehicles</h2>
        </div>
        <a href="<?= url('cars.php') ?>" class="btn btn-secondary btn-sm">
            View All Vehicles <i class="fa-solid fa-arrow-right"></i>
        </a>
    </div>

    <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 24px;">
        <?php foreach ($featuredCars as $fCar): 
            $fStock = get_car_stock_and_availability($fCar);
        ?>
            <div class="glass-card" style="display: flex; flex-direction: column; justify-content: space-between; padding: 0; overflow: hidden; border-radius: 16px;">
                <div style="position: relative;">
                    <?= render_car_image_card($fCar, $fCar['brand'] . ' ' . $fCar['name'], 'height: 180px;') ?>
                    <div style="position: absolute; top: 12px; left: 12px; z-index: 2;">
                        <span class="badge badge-info" style="font-size: 11px;"><i class="fa-solid <?= e($fCar['category_icon'] ?? 'fa-car') ?>"></i> <?= e($fCar['category_name']) ?></span>
                    </div>
                    <div style="position: absolute; top: 12px; right: 12px; z-index: 2;">
                        <?= render_status_badge($fStock['status_key']) ?>
                    </div>
                </div>

                <div style="padding: 20px; flex-grow: 1; display: flex; flex-direction: column; justify-content: space-between;">
                    <div>
                        <div style="font-size: 12px; color: var(--primary); font-weight: 700; text-transform: uppercase;"><?= e($fCar['brand']) ?> &bull; <?= e($fCar['model_year']) ?></div>
                        <h4 style="font-size: 18px; margin: 4px 0 10px 0;"><?= e($fCar['brand'] . ' ' . $fCar['name']) ?></h4>

                        <!-- Stock Badge -->
                        <div style="margin-bottom: 12px;">
                            <?= render_stock_badge($fStock['total_stock'], $fStock['available_count'], $fStock['booked_count'], $fStock['status_key']) ?>
                        </div>

                        <div style="display: flex; gap: 8px; flex-wrap: wrap; font-size: 12px; color: var(--text-secondary); margin-bottom: 14px;">
                            <span><i class="fa-solid fa-users" style="color: var(--primary);"></i> <?= (int)$fCar['seating_capacity'] ?> Seats</span> &bull;
                            <span><i class="fa-solid fa-gas-pump" style="color: #fbbf24;"></i> <?= e($fCar['fuel_type']) ?></span> &bull;
                            <span><i class="fa-solid fa-gear" style="color: #34d399;"></i> <?= e($fCar['transmission']) ?></span>
                        </div>
                    </div>

                    <div style="border-top: 1px solid var(--border-color); padding-top: 14px;">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
                            <div>
                                <span style="font-size: 11px; color: var(--text-muted); display: block;">Daily Rate</span>
                                <strong style="font-size: 18px; color: #fff; font-family: 'Outfit', sans-serif;"><?= format_currency($fCar['daily_rate']) ?></strong>
                            </div>
                            <span style="font-size: 12px; color: #38bdf8; font-weight: 600;"><?= format_currency($fCar['hourly_rate']) ?>/hr</span>
                        </div>

                        <a href="car_detail.php?id=<?= (int)$fCar['id'] ?>" class="btn btn-primary btn-sm" style="width: 100%;">
                            <i class="fa-solid fa-eye"></i> View Details
                        </a>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<!-- 4. Why Choose Drivemate -->
<section style="margin: 60px 0;">
    <div style="text-align: center; margin-bottom: 40px;">
        <div style="color: var(--primary); font-weight: 700; font-size: 13px; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 6px;">
            System Advantages
        </div>
        <h2 style="font-size: 32px;">Why Choose Drivemate</h2>
        <p style="color: var(--text-secondary); font-size: 15px; margin-top: 6px;">Engineered for seamless digital mobility, automated scheduling, and reliability.</p>
    </div>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 24px;">
        <div class="glass-card" style="text-align: center; padding: 30px;">
            <div style="width: 56px; height: 56px; border-radius: 14px; background: rgba(16, 185, 129, 0.12); color: #34d399; display: flex; align-items: center; justify-content: center; font-size: 24px; margin: 0 auto 18px auto;">
                <i class="fa-solid fa-wallet"></i>
            </div>
            <h4 style="font-size: 18px; margin-bottom: 10px;">Transparent Pricing</h4>
            <p style="color: var(--text-secondary); font-size: 14px;">Instant multi-tier hourly, daily, weekly, and monthly rates calculated dynamically with zero hidden fees.</p>
        </div>

        <div class="glass-card" style="text-align: center; padding: 30px;">
            <div style="width: 56px; height: 56px; border-radius: 14px; background: rgba(2, 132, 199, 0.12); color: #38bdf8; display: flex; align-items: center; justify-content: center; font-size: 24px; margin: 0 auto 18px auto;">
                <i class="fa-solid fa-user-tie"></i>
            </div>
            <h4 style="font-size: 18px; margin-bottom: 10px;">Professional Chauffeurs</h4>
            <p style="color: var(--text-secondary); font-size: 14px;">Select self-drive freedom or assign verified commercial drivers with trip odometer tracking.</p>
        </div>

        <div class="glass-card" style="text-align: center; padding: 30px;">
            <div style="width: 56px; height: 56px; border-radius: 14px; background: rgba(245, 158, 11, 0.12); color: #fbbf24; display: flex; align-items: center; justify-content: center; font-size: 24px; margin: 0 auto 18px auto;">
                <i class="fa-solid fa-shield-halved"></i>
            </div>
            <h4 style="font-size: 18px; margin-bottom: 10px;">Enterprise Security</h4>
            <p style="color: var(--text-secondary); font-size: 14px;">Built with PDO prepared statements, Bcrypt encrypted authentication, and robust role-based access control.</p>
        </div>

        <div class="glass-card" style="text-align: center; padding: 30px;">
            <div style="width: 56px; height: 56px; border-radius: 14px; background: rgba(168, 85, 247, 0.12); color: #c084fc; display: flex; align-items: center; justify-content: center; font-size: 24px; margin: 0 auto 18px auto;">
                <i class="fa-solid fa-file-invoice-dollar"></i>
            </div>
            <h4 style="font-size: 18px; margin-bottom: 10px;">Instant Digital Invoicing</h4>
            <p style="color: var(--text-secondary); font-size: 14px;">Complete printable tax receipts with itemized pricing, GST calculations, and transaction records.</p>
        </div>
    </div>
</section>

<!-- 5. Academic System Overview -->
<section style="margin: 60px 0 80px 0;">
    <div class="glass-card" style="background: linear-gradient(145deg, rgba(17, 24, 39, 0.9), rgba(15, 23, 42, 0.95)); padding: 35px;">
        <div style="display: grid; grid-template-columns: 1.2fr 1fr; gap: 40px; align-items: center;">
            <div>
                <div style="color: var(--primary); font-weight: 700; font-size: 13px; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 8px;">
                    MCA Final Year Project Architecture
                </div>
                <h2 style="font-size: 28px; margin-bottom: 14px;">Computerized Car Rental Management System</h2>
                <p style="color: var(--text-secondary); font-size: 15px; line-height: 1.7; margin-bottom: 14px;">
                    Drivemate replaces traditional paperwork by centralizing vehicle fleets, customer profiles, reservation schedules, driver assignments, and financial logs.
                </p>
                <p style="color: var(--text-secondary); font-size: 15px; line-height: 1.7; margin-bottom: 20px;">
                    The system features three distinct user portals: <strong>Admin Management</strong>, <strong>Customer Self-Service</strong>, and <strong>Driver Workstation</strong>.
                </p>
                <a href="<?= url('about.php') ?>" class="btn btn-primary btn-sm">
                    Read Detailed Project Documentation <i class="fa-solid fa-arrow-right"></i>
                </a>
            </div>

            <div style="background: rgba(255, 255, 255, 0.02); border: 1px solid var(--border-color); border-radius: 14px; padding: 24px;">
                <h3 style="font-size: 17px; margin-bottom: 16px; color: #fff;"><i class="fa-solid fa-network-wired" style="color: var(--primary);"></i> Core System Modules</h3>
                <div style="display: flex; flex-direction: column; gap: 14px;">
                    <div style="display: flex; gap: 12px; align-items: flex-start;">
                        <div style="width: 32px; height: 32px; border-radius: 8px; background: rgba(245, 158, 11, 0.15); color: #fbbf24; display: flex; align-items: center; justify-content: center; font-size: 14px; flex-shrink: 0;">
                            <i class="fa-solid fa-shield-halved"></i>
                        </div>
                        <div>
                            <strong style="font-size: 14px; color: #fff;">1. Admin Portal</strong>
                            <div style="font-size: 13px; color: var(--text-secondary);">Manage fleet inventory, categories, driver rosters, user accounts, and financial accounting.</div>
                        </div>
                    </div>

                    <div style="display: flex; gap: 12px; align-items: flex-start;">
                        <div style="width: 32px; height: 32px; border-radius: 8px; background: rgba(2, 132, 199, 0.15); color: #38bdf8; display: flex; align-items: center; justify-content: center; font-size: 14px; flex-shrink: 0;">
                            <i class="fa-solid fa-user"></i>
                        </div>
                        <div>
                            <strong style="font-size: 14px; color: #fff;">2. Customer Portal</strong>
                            <div style="font-size: 13px; color: var(--text-secondary);">Browse catalog, filter by specs, calculate rates, review customer feedback, and book vehicles.</div>
                        </div>
                    </div>

                    <div style="display: flex; gap: 12px; align-items: flex-start;">
                        <div style="width: 32px; height: 32px; border-radius: 8px; background: rgba(16, 185, 129, 0.15); color: #34d399; display: flex; align-items: center; justify-content: center; font-size: 14px; flex-shrink: 0;">
                            <i class="fa-solid fa-id-card"></i>
                        </div>
                        <div>
                            <strong style="font-size: 14px; color: #fff;">3. Driver Portal</strong>
                            <div style="font-size: 13px; color: var(--text-secondary);">Review assigned routes, accept/decline trips, record odometer readings, and finish trips.</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<?php include __DIR__ . '/includes/footer.php'; ?>
