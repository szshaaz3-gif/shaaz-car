<?php
/**
 * ==========================================================
 * Drivemate – Car Rental System (CRS)
 * Vehicle Catalog & Fleet Browser (Phase 3)
 * ==========================================================
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$pdo = getDBConnection();

// 1. Fetch Dynamic Dropdown Filter Data from Database
$categories = [];
$brands = [];
$seatsList = [];

try {
    $categories = $pdo->query("SELECT * FROM categories ORDER BY name ASC")->fetchAll();
    $brands = $pdo->query("SELECT DISTINCT brand FROM cars WHERE brand IS NOT NULL AND brand != '' ORDER BY brand ASC")->fetchAll(PDO::FETCH_COLUMN);
    $seatsList = $pdo->query("SELECT DISTINCT seating_capacity FROM cars WHERE seating_capacity > 0 ORDER BY seating_capacity ASC")->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {
    error_log("Catalog filter options error: " . $e->getMessage());
}

// 2. Extract Sanitized Query Parameters
$searchTerm        = trim(get('search', ''));
$selectedCategory  = (int)get('category', 0);
$selectedBrand     = trim(get('brand', ''));
$maxPrice          = (float)get('max_price', 0);
$selectedFuel      = trim(get('fuel', ''));
$selectedTrans     = trim(get('transmission', ''));
$selectedSeats     = (int)get('seats', 0);
$selectedSort      = trim(get('sort', 'default'));
$pickupDate        = trim(get('pickup_date', ''));
$pickupTime        = trim(get('pickup_time', '09:00'));
$returnDate        = trim(get('return_date', ''));
$returnTime        = trim(get('return_time', '18:00'));
$currentPage       = max(1, (int)get('page', 1));
$perPage           = 8;

// Prepare date-range evaluation window if specified
$filterPickup = null;
$filterReturn = null;
if (!empty($pickupDate) && !empty($returnDate)) {
    $filterPickup = $pickupDate . ' ' . ($pickupTime ?: '09:00') . ':00';
    $filterReturn = $returnDate . ' ' . ($returnTime ?: '18:00') . ':00';
}

// 3. Build Dynamic Prepared SQL Query with Safe Parameter Binding
$whereConditions = ["1=1"];
$params = [];

if (!empty($searchTerm)) {
    $whereConditions[] = "(c.name LIKE :search_name OR c.brand LIKE :search_brand OR c.license_plate LIKE :search_plate)";
    $params['search_name']  = '%' . $searchTerm . '%';
    $params['search_brand'] = '%' . $searchTerm . '%';
    $params['search_plate'] = '%' . $searchTerm . '%';
}

if ($selectedCategory > 0) {
    $whereConditions[] = "c.category_id = :category_id";
    $params['category_id'] = $selectedCategory;
}

if (!empty($selectedBrand)) {
    $whereConditions[] = "c.brand = :brand";
    $params['brand'] = $selectedBrand;
}

if ($maxPrice > 0) {
    $whereConditions[] = "c.daily_rate <= :max_price";
    $params['max_price'] = $maxPrice;
}

if (!empty($selectedFuel) && in_array($selectedFuel, ['Petrol', 'Diesel', 'Electric', 'Hybrid'])) {
    $whereConditions[] = "c.fuel_type = :fuel_type";
    $params['fuel_type'] = $selectedFuel;
}

if (!empty($selectedTrans) && in_array($selectedTrans, ['Automatic', 'Manual'])) {
    $whereConditions[] = "c.transmission = :transmission";
    $params['transmission'] = $selectedTrans;
}

if ($selectedSeats > 0) {
    $whereConditions[] = "c.seating_capacity = :seats";
    $params['seats'] = $selectedSeats;
}

$whereSql = implode(" AND ", $whereConditions);

// 4. Whitelisted Sorting Configuration
$sortOrderMap = [
    'default'    => 'c.daily_rate ASC, c.id ASC',
    'price_asc'  => 'c.daily_rate ASC',
    'price_desc' => 'c.daily_rate DESC',
    'newest'     => 'c.model_year DESC, c.id DESC',
    'name_asc'   => 'c.brand ASC, c.name ASC'
];
$orderBySql = $sortOrderMap[$selectedSort] ?? $sortOrderMap['default'];

// 5. Calculate Total Matching Records for Pagination
$countQuery = "
    SELECT COUNT(*) 
    FROM cars c 
    JOIN categories cat ON c.category_id = cat.id 
    WHERE {$whereSql}
";
$stmtCount = $pdo->prepare($countQuery);
$stmtCount->execute($params);
$totalRecords = (int)$stmtCount->fetchColumn();

$totalPages = max(1, (int)ceil($totalRecords / $perPage));
if ($currentPage > $totalPages) {
    $currentPage = $totalPages;
}
$offset = ($currentPage - 1) * $perPage;

// 6. Fetch Paginated Records
$recordsQuery = "
    SELECT c.*, cat.name AS category_name, cat.icon AS category_icon
    FROM cars c
    JOIN categories cat ON c.category_id = cat.id
    WHERE {$whereSql}
    ORDER BY {$orderBySql}
    LIMIT {$perPage} OFFSET {$offset}
";
$stmtCars = $pdo->prepare($recordsQuery);
$stmtCars->execute($params);
$cars = $stmtCars->fetchAll();

// Helper to build URL with preserved query parameters for pagination
function build_pagination_url(int $pageNumber): string {
    $queryParams = $_GET;
    $queryParams['page'] = $pageNumber;
    return 'cars.php?' . http_build_query($queryParams);
}

$pageTitle = "Explore Vehicle Fleet | Drivemate";
include __DIR__ . '/includes/header.php';
?>

<!-- Catalog Header & Breadcrumb -->
<div class="dashboard-header" style="margin-bottom: 25px;">
    <div class="dashboard-title">
        <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 6px; flex-wrap: wrap;">
            <span class="badge badge-info"><i class="fa-solid fa-car"></i> Fleet Inventory</span>
            <span class="badge badge-success"><i class="fa-solid fa-circle-check"></i> <?= $totalRecords ?> <?= $totalRecords === 1 ? 'Model' : 'Models' ?> Registered</span>
            <?php if (!empty($filterPickup)): ?>
                <span class="badge badge-warning"><i class="fa-solid fa-calendar-days"></i> Checking <?= date('d M Y', strtotime($pickupDate)) ?> &rarr; <?= date('d M Y', strtotime($returnDate)) ?></span>
            <?php else: ?>
                <span class="badge badge-secondary"><i class="fa-solid fa-clock"></i> Real-Time Live Availability</span>
            <?php endif; ?>
        </div>
        <h1>Explore Our Fleet</h1>
        <p>Choose from our meticulously maintained range of luxury sedans, rugged 4x4 SUVs, electric vehicles, and sports cars with real-time stock verification.</p>
    </div>
</div>

<!-- Search & Advanced Filter Controls -->
<div class="glass-card" style="margin-bottom: 35px; padding: 24px; border: 1px solid rgba(2, 132, 199, 0.25);">
    <form method="GET" action="cars.php" id="filterForm">
        <!-- Row 1: Search, Category, Brand, Max Daily Rate -->
        <div style="display: grid; grid-template-columns: 1.5fr 1fr 1fr 1fr; gap: 16px; margin-bottom: 16px;">
            <div>
                <label class="form-label" for="search"><i class="fa-solid fa-magnifying-glass" style="color: var(--primary);"></i> Search Model / Plate</label>
                <input type="text" id="search" name="search" class="form-control" placeholder="e.g. Fortuner, BMW, KA-01..." value="<?= e($searchTerm) ?>">
            </div>

            <div>
                <label class="form-label" for="category"><i class="fa-solid fa-layer-group" style="color: #38bdf8;"></i> Category</label>
                <select id="category" name="category" class="form-control">
                    <option value="">All Categories</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= $cat['id'] ?>" <?= ($selectedCategory == $cat['id']) ? 'selected' : '' ?>>
                            <?= e($cat['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label class="form-label" for="brand"><i class="fa-solid fa-tag" style="color: #fbbf24;"></i> Brand / Make</label>
                <select id="brand" name="brand" class="form-control">
                    <option value="">All Brands</option>
                    <?php foreach ($brands as $b): ?>
                        <option value="<?= e($b) ?>" <?= ($selectedBrand === $b) ? 'selected' : '' ?>>
                            <?= e($b) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label class="form-label" for="max_price"><i class="fa-solid fa-indian-rupee-sign" style="color: #34d399;"></i> Max Daily Rate (₹)</label>
                <input type="number" id="max_price" name="max_price" class="form-control" placeholder="e.g. 5000" min="0" step="100" value="<?= $maxPrice > 0 ? e($maxPrice) : '' ?>">
            </div>
        </div>

        <!-- Row 2: Date Filtering (Pickup & Return) for accurate dynamic availability calculation -->
        <div style="display: grid; grid-template-columns: 1fr 1fr 1fr 1fr; gap: 16px; margin-bottom: 16px; background: rgba(2, 132, 199, 0.05); padding: 14px 16px; border-radius: 12px; border: 1px dashed rgba(2, 132, 199, 0.3);">
            <div>
                <label class="form-label" for="filter_pickup_date" style="font-size: 12px;"><i class="fa-solid fa-calendar-plus" style="color: #38bdf8;"></i> Target Pickup Date</label>
                <input type="date" id="filter_pickup_date" name="pickup_date" class="form-control" value="<?= e($pickupDate) ?>">
            </div>

            <div>
                <label class="form-label" for="filter_pickup_time" style="font-size: 12px;"><i class="fa-solid fa-clock" style="color: #38bdf8;"></i> Pickup Time</label>
                <input type="time" id="filter_pickup_time" name="pickup_time" class="form-control" value="<?= e($pickupTime) ?>">
            </div>

            <div>
                <label class="form-label" for="filter_return_date" style="font-size: 12px;"><i class="fa-solid fa-calendar-check" style="color: #34d399;"></i> Target Return Date</label>
                <input type="date" id="filter_return_date" name="return_date" class="form-control" value="<?= e($returnDate) ?>">
            </div>

            <div>
                <label class="form-label" for="filter_return_time" style="font-size: 12px;"><i class="fa-solid fa-clock" style="color: #34d399;"></i> Return Time</label>
                <input type="time" id="filter_return_time" name="return_time" class="form-control" value="<?= e($returnTime) ?>">
            </div>
        </div>

        <!-- Row 3: Specs, Sorting & Action Buttons -->
        <div style="display: grid; grid-template-columns: 1fr 1fr 1fr 1.2fr auto; gap: 16px; align-items: flex-end;">
            <div>
                <label class="form-label" for="fuel"><i class="fa-solid fa-gas-pump" style="color: var(--primary);"></i> Fuel Type</label>
                <select id="fuel" name="fuel" class="form-control">
                    <option value="">All Fuel Types</option>
                    <option value="Petrol" <?= ($selectedFuel === 'Petrol') ? 'selected' : '' ?>>Petrol</option>
                    <option value="Diesel" <?= ($selectedFuel === 'Diesel') ? 'selected' : '' ?>>Diesel</option>
                    <option value="Electric" <?= ($selectedFuel === 'Electric') ? 'selected' : '' ?>>Electric</option>
                    <option value="Hybrid" <?= ($selectedFuel === 'Hybrid') ? 'selected' : '' ?>>Hybrid</option>
                </select>
            </div>

            <div>
                <label class="form-label" for="transmission"><i class="fa-solid fa-gear" style="color: var(--primary);"></i> Transmission</label>
                <select id="transmission" name="transmission" class="form-control">
                    <option value="">All Transmissions</option>
                    <option value="Automatic" <?= ($selectedTrans === 'Automatic') ? 'selected' : '' ?>>Automatic</option>
                    <option value="Manual" <?= ($selectedTrans === 'Manual') ? 'selected' : '' ?>>Manual</option>
                </select>
            </div>

            <div>
                <label class="form-label" for="seats"><i class="fa-solid fa-users" style="color: var(--primary);"></i> Capacity</label>
                <select id="seats" name="seats" class="form-control">
                    <option value="">Any Seating</option>
                    <?php foreach ($seatsList as $seat): ?>
                        <option value="<?= (int)$seat ?>" <?= ($selectedSeats == $seat) ? 'selected' : '' ?>>
                            <?= (int)$seat ?> Seats
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label class="form-label" for="sort"><i class="fa-solid fa-arrow-down-short-wide" style="color: #c084fc;"></i> Sort By</label>
                <select id="sort" name="sort" class="form-control">
                    <option value="default" <?= ($selectedSort === 'default') ? 'selected' : '' ?>>Price: Low to High (Default)</option>
                    <option value="price_desc" <?= ($selectedSort === 'price_desc') ? 'selected' : '' ?>>Price: High to Low</option>
                    <option value="newest" <?= ($selectedSort === 'newest') ? 'selected' : '' ?>>Newest Model Year</option>
                    <option value="name_asc" <?= ($selectedSort === 'name_asc') ? 'selected' : '' ?>>Vehicle Name: A to Z</option>
                </select>
            </div>

            <div style="display: flex; gap: 8px;">
                <button type="submit" class="btn btn-primary" style="padding: 12px 20px;">
                    <i class="fa-solid fa-filter"></i> Apply Filters
                </button>
                <a href="cars.php" class="btn btn-secondary" style="padding: 12px 18px;" title="Reset All Filters">
                    <i class="fa-solid fa-rotate-left"></i> Clear
                </a>
            </div>
        </div>
    </form>
</div>

<!-- Vehicles Grid Display -->
<?php if (empty($cars)): ?>
    <div class="glass-card" style="text-align: center; padding: 70px 20px; margin-bottom: 60px;">
        <div style="width: 70px; height: 70px; border-radius: 50%; background: rgba(2, 132, 199, 0.1); color: var(--primary); display: flex; align-items: center; justify-content: center; font-size: 32px; margin: 0 auto 20px auto;">
            <i class="fa-solid fa-car-tunnel"></i>
        </div>
        <h3 style="font-size: 22px; margin-bottom: 8px;">No Vehicles Matched Your Criteria</h3>
        <p style="color: var(--text-secondary); font-size: 15px; margin-bottom: 24px; max-width: 500px; margin-left: auto; margin-right: auto;">
            We couldn't find any vehicles matching your search or active filters. Try adjusting price thresholds or clearing some filters.
        </p>
        <a href="cars.php" class="btn btn-primary"><i class="fa-solid fa-rotate-left"></i> Clear All Filters</a>
    </div>
<?php else: ?>
    <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap: 28px; margin-bottom: 40px;">
        <?php foreach ($cars as $car): 
            $features = json_decode($car['features_json'] ?? '[]', true) ?: [];
            $stockInfo = get_car_stock_and_availability($car, $filterPickup, $filterReturn);
        ?>
            <div class="glass-card" style="display: flex; flex-direction: column; justify-content: space-between; padding: 0; overflow: hidden; border-radius: 16px; <?= $stockInfo['available_count'] <= 0 ? 'border: 1px solid rgba(239, 68, 68, 0.3);' : '' ?>">
                <!-- Car Header Image / Fallback Container -->
                <div style="position: relative;">
                    <?= render_car_image_card($car, $car['brand'] . ' ' . $car['name'], 'height: 190px;') ?>
                    
                    <!-- Top Category & Dynamic Status Badges Overlay -->
                    <div style="position: absolute; top: 14px; left: 14px; z-index: 2;">
                        <span class="badge badge-info" style="box-shadow: 0 4px 10px rgba(0,0,0,0.5);">
                            <i class="fa-solid <?= e($car['category_icon'] ?? 'fa-car') ?>"></i> <?= e($car['category_name']) ?>
                        </span>
                    </div>

                    <div style="position: absolute; top: 14px; right: 14px; z-index: 2;">
                        <?= render_status_badge($stockInfo['status_key']) ?>
                    </div>
                </div>

                <!-- Car Details & Specifications Body -->
                <div style="padding: 24px; flex-grow: 1; display: flex; flex-direction: column; justify-content: space-between;">
                    <div>
                        <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 4px;">
                            <div style="font-size: 12px; font-weight: 700; color: var(--primary); text-transform: uppercase; letter-spacing: 0.5px;">
                                <?= e($car['brand']) ?> &bull; <?= e($car['model_year']) ?>
                            </div>
                        </div>
                        <h3 style="font-size: 20px; margin-bottom: 12px; color: #fff; line-height: 1.3;">
                            <?= e($car['brand'] . ' ' . $car['name']) ?>
                        </h3>

                        <!-- Stock & Inventory Breakdown Strip -->
                        <div style="margin-bottom: 14px; background: rgba(255, 255, 255, 0.02); border: 1px solid var(--border-color); border-radius: 10px; padding: 8px 12px; display: flex; justify-content: space-between; align-items: center; font-size: 12px;">
                            <div title="Total fleet stock units for this model">
                                <span style="color: var(--text-muted);">Total Stock:</span>
                                <strong style="color: #fff; margin-left: 3px;"><?= (int)$stockInfo['total_stock'] ?></strong>
                            </div>
                            <div style="color: rgba(255,255,255,0.15);">|</div>
                            <div title="Units available for selected period">
                                <span style="color: var(--text-muted);">Available:</span>
                                <strong style="color: <?= $stockInfo['available_count'] > 0 ? '#34d399' : '#f87171' ?>; margin-left: 3px;"><?= (int)$stockInfo['available_count'] ?></strong>
                            </div>
                            <div style="color: rgba(255,255,255,0.15);">|</div>
                            <div title="Units currently reserved for selected period">
                                <span style="color: var(--text-muted);">Booked:</span>
                                <strong style="color: <?= $stockInfo['booked_count'] > 0 ? '#38bdf8' : 'var(--text-muted)' ?>; margin-left: 3px;"><?= (int)$stockInfo['booked_count'] ?></strong>
                            </div>
                        </div>

                        <!-- Key Specs 4-Pill Grid -->
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-bottom: 18px; font-size: 13px; color: var(--text-secondary);">
                            <div style="background: rgba(255, 255, 255, 0.03); padding: 8px 10px; border-radius: 8px; border: 1px solid var(--border-color); display: flex; align-items: center; gap: 6px;">
                                <i class="fa-solid fa-users" style="color: var(--primary);"></i>
                                <span><?= (int)$car['seating_capacity'] ?> Seats</span>
                            </div>
                            <div style="background: rgba(255, 255, 255, 0.03); padding: 8px 10px; border-radius: 8px; border: 1px solid var(--border-color); display: flex; align-items: center; gap: 6px;">
                                <i class="fa-solid fa-gas-pump" style="color: #fbbf24;"></i>
                                <span><?= e($car['fuel_type']) ?></span>
                            </div>
                            <div style="background: rgba(255, 255, 255, 0.03); padding: 8px 10px; border-radius: 8px; border: 1px solid var(--border-color); display: flex; align-items: center; gap: 6px;">
                                <i class="fa-solid fa-gear" style="color: #34d399;"></i>
                                <span><?= e($car['transmission']) ?></span>
                            </div>
                            <div style="background: rgba(255, 255, 255, 0.03); padding: 8px 10px; border-radius: 8px; border: 1px solid var(--border-color); display: flex; align-items: center; gap: 6px;">
                                <i class="fa-solid fa-tachometer-alt" style="color: #c084fc;"></i>
                                <span><?= e($car['mileage'] ?? 'Standard') ?></span>
                            </div>
                        </div>
                    </div>

                    <!-- Pricing Strip & Action Button -->
                    <div style="border-top: 1px solid var(--border-color); padding-top: 16px; margin-top: 8px;">
                        <div style="display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 14px;">
                            <div>
                                <span style="font-size: 11px; text-transform: uppercase; color: var(--text-muted); display: block;">Daily Rental</span>
                                <div style="font-size: 22px; font-weight: 800; font-family: 'Outfit', sans-serif; color: #fff;">
                                    <?= format_currency($car['daily_rate']) ?> <span style="font-size: 12px; color: var(--text-muted); font-weight: 400;">/day</span>
                                </div>
                            </div>
                            <div style="text-align: right;">
                                <span style="font-size: 11px; text-transform: uppercase; color: var(--text-muted); display: block;">Hourly Rate</span>
                                <div style="font-size: 14px; font-weight: 600; color: #38bdf8;">
                                    <?= format_currency($car['hourly_rate']) ?>/hr
                                </div>
                            </div>
                        </div>

                        <div style="display: flex; gap: 8px;">
                            <a href="car_detail.php?id=<?= (int)$car['id'] ?>" class="btn btn-secondary" style="flex: 1; padding: 11px; font-size: 13px; text-align: center;">
                                <i class="fa-solid fa-eye"></i> Details
                            </a>
                            <?php if ($stockInfo['is_bookable'] && $stockInfo['available_count'] > 0): ?>
                                <a href="book.php?car_id=<?= (int)$car['id'] ?><?= !empty($pickupDate) ? '&pickup_date=' . urlencode($pickupDate) . '&pickup_time=' . urlencode($pickupTime) . '&return_date=' . urlencode($returnDate) . '&return_time=' . urlencode($returnTime) : '' ?>" class="btn btn-primary" style="flex: 1.3; padding: 11px; font-size: 13px; text-align: center;">
                                    <i class="fa-solid fa-calendar-plus"></i> Book Now
                                </a>
                            <?php else: ?>
                                <button class="btn btn-secondary" style="flex: 1.3; padding: 11px; font-size: 13px; opacity: 0.6; cursor: not-allowed; text-align: center;" disabled>
                                    <i class="fa-solid fa-ban"></i> Fully Booked
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Pagination Controls -->
    <?php if ($totalPages > 1): ?>
        <div class="crs-pagination">
            <!-- Previous Link -->
            <?php if ($currentPage > 1): ?>
                <a href="<?= build_pagination_url($currentPage - 1) ?>" class="page-item" title="Previous Page">
                    <i class="fa-solid fa-angle-left"></i> Prev
                </a>
            <?php else: ?>
                <span class="page-item disabled"><i class="fa-solid fa-angle-left"></i> Prev</span>
            <?php endif; ?>

            <!-- Numbered Links -->
            <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                <a href="<?= build_pagination_url($i) ?>" class="page-item <?= ($i === $currentPage) ? 'active' : '' ?>">
                    <?= $i ?>
                </a>
            <?php endfor; ?>

            <!-- Next Link -->
            <?php if ($currentPage < $totalPages): ?>
                <a href="<?= build_pagination_url($currentPage + 1) ?>" class="page-item" title="Next Page">
                    Next <i class="fa-solid fa-angle-right"></i>
                </a>
            <?php else: ?>
                <span class="page-item disabled">Next <i class="fa-solid fa-angle-right"></i></span>
            <?php endif; ?>
        </div>
    <?php endif; ?>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
