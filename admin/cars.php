<?php
/**
 * ==========================================================
 * Drivemate – Car Rental System (CRS)
 * Admin Fleet Management, Vehicle Documents & Image Processing
 * ==========================================================
 * Provides complete CRUD operations for vehicle inventory:
 * - Add new vehicle with multipart image upload & live JS preview
 * - Mandatory vehicle document compliance (RC, Insurance, Pollution Certificate)
 * - Strict uniqueness validation for RC Number and License Plate
 * - Multi-tier pricing rates and technical specifications
 * - Edit vehicle with optional image replacement
 * - Interactive vehicle dossier view modal
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireAdmin();

$pdo = getDBConnection();
$message = null;
$error = null;

// ==========================================================
// HANDLE FORM SUBMISSIONS: ADD, EDIT, DELETE
// ==========================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf_token()) {
        $error = "Security session expired. Please refresh and try again.";
    } else {
        $action = post('action');
        $adminId = getLoggedInId();

        // ------------------------------------------------------
        // 1. ADD NEW VEHICLE
        // ------------------------------------------------------
        if ($action === 'add_car') {
            $categoryId       = (int)post('category_id', 0);
            $brand            = trim(post('brand', ''));
            $name             = trim(post('name', ''));
            $modelYear        = (int)post('model_year', (int)date('Y'));
            $licensePlate     = strtoupper(trim(post('license_plate', '')));
            $rcNumber         = strtoupper(trim(post('rc_number', '')));
            $insuranceNo      = strtoupper(trim(post('insurance_no', '')));
            $insuranceCompany = trim(post('insurance_company', ''));
            $insuranceExpiry  = trim(post('insurance_expiry_date', ''));
            $pucNo            = strtoupper(trim(post('pollution_certificate_no', '')));
            $pucExpiry        = trim(post('puc_expiry_date', ''));
            $dailyRate        = (float)post('daily_rate', 0);
            $hourlyRate       = (float)post('hourly_rate', 0);
            $seating          = (int)post('seating_capacity', 5);
            $fuelType         = post('fuel_type', 'Petrol');
            $transmission     = post('transmission', 'Automatic');
            $mileage          = trim(post('mileage', ''));
            $engineCapacity   = trim(post('engine_capacity', ''));
            $stockQuantity    = max(1, (int)post('stock_quantity', 5));
            $status           = post('status', 'available');
            $featuresRaw      = trim(post('features', ''));

            // Auto-compute hourly rate if omitted
            if ($hourlyRate <= 0 && $dailyRate > 0) {
                $hourlyRate = round($dailyRate / 12, 2);
            }

            // Document Validations
            $rcCheck = validate_rc_number($rcNumber);
            $insCheck = validate_insurance_policy($insuranceNo, $insuranceCompany, $insuranceExpiry);
            $pucCheck = validate_puc_certificate($pucNo, $pucExpiry);

            // Core Server-Side Validations
            if (empty($brand)) {
                $error = "Vehicle Brand / Make is required (e.g. Toyota, BMW, Hyundai).";
            } elseif (empty($name)) {
                $error = "Vehicle Model Name is required (e.g. Fortuner Legender, 5 Series).";
            } elseif ($categoryId <= 0) {
                $error = "Please select a valid vehicle category.";
            } elseif (empty($licensePlate)) {
                $error = "Registration / License Plate Number is required.";
            } elseif ($modelYear < 2000 || $modelYear > (int)date('Y') + 2) {
                $error = "Please enter a valid model manufacturing year.";
            } elseif (!$rcCheck['valid']) {
                $error = $rcCheck['error'];
            } elseif (!$insCheck['valid']) {
                $error = $insCheck['error'];
            } elseif (!$pucCheck['valid']) {
                $error = $pucCheck['error'];
            } elseif ($dailyRate <= 0) {
                $error = "Daily rental tariff must be greater than zero.";
            } elseif ($seating <= 0) {
                $error = "Seating capacity must be a positive number.";
            } else {
                $rcNumber = $rcCheck['normalized'];
                $insuranceNo = $insCheck['normalized'];
                $insuranceCompany = $insCheck['insurer'] ?: $insuranceCompany;
                $insuranceExpiry = $insCheck['expiry'];
                $pucNo = $pucCheck['normalized'];
                $pucExpiry = $pucCheck['expiry'];

                try {
                    // Check duplicate RC Number
                    $stmtChkRC = $pdo->prepare("SELECT id, brand, name FROM cars WHERE rc_number = :rc LIMIT 1");
                    $stmtChkRC->execute(['rc' => $rcNumber]);
                    $existingRC = $stmtChkRC->fetch();

                    // Check duplicate License Plate
                    $stmtChkPlate = $pdo->prepare("SELECT id, brand, name FROM cars WHERE license_plate = :plate LIMIT 1");
                    $stmtChkPlate->execute(['plate' => $licensePlate]);
                    $existingPlate = $stmtChkPlate->fetch();

                    if ($existingRC) {
                        $error = "Duplicate RC Error: The RC Number '{$rcNumber}' is already registered to vehicle #{$existingRC['id']} ({$existingRC['brand']} {$existingRC['name']}). RC Number must be unique.";
                    } elseif ($existingPlate) {
                        $error = "Duplicate License Plate: The plate number '{$licensePlate}' is already registered to vehicle #{$existingPlate['id']} ({$existingPlate['brand']} {$existingPlate['name']}).";
                    } else {
                        // Handle Vehicle Image Upload (Required on new car, with fallback allowed if needed)
                        $imageError = null;
                        $uploadedImage = null;

                        if (isset($_FILES['main_image']) && $_FILES['main_image']['error'] !== UPLOAD_ERR_NO_FILE) {
                            $uploadedImage = handle_car_image_upload($_FILES['main_image'], $imageError, null, true);
                        } else {
                            $uploadedImage = handle_car_image_upload($_FILES['main_image'] ?? [], $imageError, null, true);
                        }

                        if ($imageError) {
                            $error = $imageError;
                        } else {
                            // Prepare features JSON array
                            $featuresArray = array_filter(array_map('trim', explode(',', $featuresRaw)));
                            $featuresJson = !empty($featuresArray) ? json_encode(array_values($featuresArray)) : null;

                            $stmtInsert = $pdo->prepare("
                                INSERT INTO cars (
                                    category_id, brand, name, model_year, license_plate, 
                                    rc_number, insurance_no, insurance_company, insurance_expiry_date,
                                    pollution_certificate_no, puc_expiry_date,
                                    daily_rate, hourly_rate, seating_capacity, fuel_type, transmission, 
                                    mileage, engine_capacity, features_json, stock_quantity, status, main_image
                                ) VALUES (
                                    :cat_id, :brand, :name, :model_year, :license_plate,
                                    :rc_number, :insurance_no, :insurance_company, :insurance_expiry_date,
                                    :puc_no, :puc_expiry_date,
                                    :daily_rate, :hourly_rate, :seating, :fuel_type, :transmission,
                                    :mileage, :engine_capacity, :features_json, :stock_quantity, :status, :main_image
                                )
                            ");

                            $stmtInsert->execute([
                                'cat_id'                => $categoryId,
                                'brand'                 => $brand,
                                'name'                  => $name,
                                'model_year'            => $modelYear,
                                'license_plate'         => $licensePlate,
                                'rc_number'             => $rcNumber,
                                'insurance_no'          => $insuranceNo,
                                'insurance_company'     => $insuranceCompany,
                                'insurance_expiry_date' => $insuranceExpiry,
                                'puc_no'                => $pucNo,
                                'puc_expiry_date'       => $pucExpiry,
                                'daily_rate'            => $dailyRate,
                                'hourly_rate'           => $hourlyRate,
                                'seating'               => $seating,
                                'fuel_type'             => $fuelType,
                                'transmission'          => $transmission,
                                'mileage'               => $mileage,
                                'engine_capacity'       => $engineCapacity,
                                'features_json'         => $featuresJson,
                                'stock_quantity'        => $stockQuantity,
                                'status'                => $status,
                                'main_image'            => $uploadedImage ?: 'assets/images/cars/default-car.jpg'
                            ]);

                            $newCarId = (int)$pdo->lastInsertId();

                            // Record Audit Log Entry
                            log_audit_action(
                                $adminId,
                                'car_added',
                                'car',
                                $newCarId,
                                "Enrolled new vehicle '{$brand} {$name}' (#{$newCarId}, Stock: {$stockQuantity} units, RC: {$rcNumber}, Plate: {$licensePlate}, Insurer: {$insuranceCompany}, Ins. Exp: {$insuranceExpiry}, PUC Exp: {$pucExpiry})."
                            );

                            $message = "Vehicle added successfully. '{$brand} {$name}' (#{$newCarId}) is registered with {$stockQuantity} units in the fleet!";
                        }
                    }
                } catch (Exception $e) {
                    error_log("Add Car Error: " . $e->getMessage());
                    $error = "Database error: Could not add vehicle. " . $e->getMessage();
                }
            }
        }

        // ------------------------------------------------------
        // 2. EDIT VEHICLE
        // ------------------------------------------------------
        elseif ($action === 'edit_car') {
            $carId            = (int)post('car_id');
            $categoryId       = (int)post('category_id');
            $brand            = trim(post('brand', ''));
            $name             = trim(post('name', ''));
            $modelYear        = (int)post('model_year', (int)date('Y'));
            $licensePlate     = strtoupper(trim(post('license_plate', '')));
            $rcNumber         = strtoupper(trim(post('rc_number', '')));
            $insuranceNo      = strtoupper(trim(post('insurance_no', '')));
            $insuranceCompany = trim(post('insurance_company', ''));
            $insuranceExpiry  = trim(post('insurance_expiry_date', ''));
            $pucNo            = strtoupper(trim(post('pollution_certificate_no', '')));
            $pucExpiry        = trim(post('puc_expiry_date', ''));
            $dailyRate        = (float)post('daily_rate', 0);
            $hourlyRate       = (float)post('hourly_rate', 0);
            $seating          = (int)post('seating_capacity', 5);
            $fuelType         = post('fuel_type', 'Petrol');
            $transmission     = post('transmission', 'Automatic');
            $mileage          = trim(post('mileage', ''));
            $engineCapacity   = trim(post('engine_capacity', ''));
            $stockQuantity    = max(1, (int)post('stock_quantity', 1));
            $status           = post('status', 'available');
            $featuresRaw      = trim(post('features', ''));
            $existingImage    = trim(post('existing_image', ''));

            if ($hourlyRate <= 0 && $dailyRate > 0) {
                $hourlyRate = round($dailyRate / 12, 2);
            }

            // Document Validations
            $rcCheck = validate_rc_number($rcNumber);
            $insCheck = validate_insurance_policy($insuranceNo, $insuranceCompany, $insuranceExpiry);
            $pucCheck = validate_puc_certificate($pucNo, $pucExpiry);

            if ($carId <= 0 || empty($brand) || empty($name) || empty($licensePlate) || $categoryId <= 0) {
                $error = "Please fill in all core vehicle details.";
            } elseif (!$rcCheck['valid']) {
                $error = $rcCheck['error'];
            } elseif (!$insCheck['valid']) {
                $error = $insCheck['error'];
            } elseif (!$pucCheck['valid']) {
                $error = $pucCheck['error'];
            } elseif ($dailyRate <= 0) {
                $error = "Daily rental rate must be greater than zero.";
            } else {
                $rcNumber = $rcCheck['normalized'];
                $insuranceNo = $insCheck['normalized'];
                $insuranceCompany = $insCheck['insurer'] ?: $insuranceCompany;
                $insuranceExpiry = $insCheck['expiry'];
                $pucNo = $pucCheck['normalized'];
                $pucExpiry = $pucCheck['expiry'];

                try {
                    // Check duplicate RC excluding current car
                    $stmtChkRC = $pdo->prepare("SELECT id, brand, name FROM cars WHERE rc_number = :rc AND id != :id LIMIT 1");
                    $stmtChkRC->execute(['rc' => $rcNumber, 'id' => $carId]);
                    $existingRC = $stmtChkRC->fetch();

                    // Check duplicate License Plate excluding current car
                    $stmtChkPlate = $pdo->prepare("SELECT id, brand, name FROM cars WHERE license_plate = :plate AND id != :id LIMIT 1");
                    $stmtChkPlate->execute(['plate' => $licensePlate, 'id' => $carId]);
                    $existingPlate = $stmtChkPlate->fetch();

                    if ($existingRC) {
                        $error = "Duplicate Document Error: The RC Number '{$rcNumber}' is already registered to vehicle #{$existingRC['id']} ({$existingRC['brand']} {$existingRC['name']}).";
                    } elseif ($existingPlate) {
                        $error = "Duplicate License Plate: The plate number '{$licensePlate}' is already registered to vehicle #{$existingPlate['id']} ({$existingPlate['brand']} {$existingPlate['name']}).";
                    } else {
                        // Handle optional replacement image
                        $imageError = null;
                        $finalImage = $existingImage;

                        if (isset($_FILES['main_image']) && $_FILES['main_image']['error'] !== UPLOAD_ERR_NO_FILE) {
                            $finalImage = handle_car_image_upload($_FILES['main_image'], $imageError, $existingImage, false);
                        }

                        if ($imageError) {
                            $error = $imageError;
                        } else {
                            $featuresArray = array_filter(array_map('trim', explode(',', $featuresRaw)));
                            $featuresJson = !empty($featuresArray) ? json_encode(array_values($featuresArray)) : null;

                            $stmtUpd = $pdo->prepare("
                                UPDATE cars SET
                                    category_id = :cat_id, brand = :brand, name = :name, model_year = :model_year,
                                    license_plate = :license_plate, rc_number = :rc_number, insurance_no = :insurance_no,
                                    insurance_company = :insurance_company, insurance_expiry_date = :insurance_expiry_date,
                                    pollution_certificate_no = :puc_no, puc_expiry_date = :puc_expiry_date,
                                    daily_rate = :daily_rate, hourly_rate = :hourly_rate,
                                    seating_capacity = :seating, fuel_type = :fuel_type, transmission = :transmission,
                                    mileage = :mileage, engine_capacity = :engine_capacity, features_json = :features_json, 
                                    stock_quantity = :stock_quantity, status = :status, main_image = :main_image
                                WHERE id = :id
                            ");

                            $stmtUpd->execute([
                                'cat_id'                => $categoryId,
                                'brand'                 => $brand,
                                'name'                  => $name,
                                'model_year'            => $modelYear,
                                'license_plate'         => $licensePlate,
                                'rc_number'             => $rcNumber,
                                'insurance_no'          => $insuranceNo,
                                'insurance_company'     => $insuranceCompany,
                                'insurance_expiry_date' => $insuranceExpiry,
                                'puc_no'                => $pucNo,
                                'puc_expiry_date'       => $pucExpiry,
                                'daily_rate'            => $dailyRate,
                                'hourly_rate'           => $hourlyRate,
                                'seating'               => $seating,
                                'fuel_type'             => $fuelType,
                                'transmission'          => $transmission,
                                'mileage'               => $mileage,
                                'engine_capacity'       => $engineCapacity,
                                'features_json'         => $featuresJson,
                                'stock_quantity'        => $stockQuantity,
                                'status'                => $status,
                                'main_image'            => $finalImage ?: 'assets/images/cars/default-car.jpg',
                                'id'                    => $carId
                            ]);

                            // Record Audit Log Entry
                            log_audit_action(
                                $adminId,
                                'car_updated',
                                'car',
                                $carId,
                                "Updated vehicle specifications & stock for '{$brand} {$name}' (#{$carId}, Stock: {$stockQuantity} units, RC: {$rcNumber}, Insurer: {$insuranceCompany}, Exp: {$insuranceExpiry}, PUC Exp: {$pucExpiry})."
                            );

                            $message = "Vehicle details, stock ({$stockQuantity} units) and specifications for '{$brand} {$name}' (#{$carId}) updated successfully.";
                        }
                    }
                } catch (Exception $e) {
                    error_log("Edit Car Error: " . $e->getMessage());
                    $error = "Database error: Could not update vehicle details.";
                }
            }
        }

        // ------------------------------------------------------
        // 3. DELETE VEHICLE
        // ------------------------------------------------------
        elseif ($action === 'delete_car') {
            $carId = (int)post('car_id');
            try {
                // Check if car has active bookings
                $stmtChkBook = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE car_id = :id AND booking_status IN ('pending', 'confirmed', 'ongoing')");
                $stmtChkBook->execute(['id' => $carId]);
                $activeBookings = (int)$stmtChkBook->fetchColumn();

                if ($activeBookings > 0) {
                    $error = "Cannot delete this vehicle because it has {$activeBookings} active/ongoing booking reservation(s).";
                } else {
                    $stmtCarImg = $pdo->prepare("SELECT main_image FROM cars WHERE id = :id");
                    $stmtCarImg->execute(['id' => $carId]);
                    $oldImg = $stmtCarImg->fetchColumn();

                    $stmtDel = $pdo->prepare("DELETE FROM cars WHERE id = :id");
                    $stmtDel->execute(['id' => $carId]);

                    // Clean up custom image if safe
                    if (!empty($oldImg) && strpos($oldImg, 'assets/images/cars/car_') === 0) {
                        $oldRealPath = __DIR__ . '/../' . ltrim($oldImg, '/');
                        if (file_exists($oldRealPath) && is_file($oldRealPath)) {
                            @unlink($oldRealPath);
                        }
                    }

                    $message = "Vehicle #{$carId} has been removed from the fleet.";
                }
            } catch (Exception $e) {
                error_log("Delete Car Error: " . $e->getMessage());
                $error = "Cannot delete vehicle due to historical rental records.";
            }
        }
    }
}

// Fetch categories for forms dynamically
$categories = $pdo->query("SELECT id, name, icon FROM categories ORDER BY name ASC")->fetchAll();
$predefinedInsurers = get_predefined_insurers();
$minFutureDate = date('Y-m-d', strtotime('+1 day'));

// Fetch filter
$currentFilter = get('status', 'all');
$whereClause = "";
$params = [];

if ($currentFilter === 'available') {
    $whereClause = "WHERE c.status = 'available'";
} elseif ($currentFilter === 'rented') {
    $whereClause = "WHERE c.status = 'rented'";
} elseif ($currentFilter === 'maintenance') {
    $whereClause = "WHERE c.status = 'maintenance'";
}

$stmtCars = $pdo->prepare("
    SELECT c.*, cat.name AS category_name, cat.icon AS category_icon,
           COUNT(b.id) AS total_rentals
    FROM cars c
    JOIN categories cat ON c.category_id = cat.id
    LEFT JOIN bookings b ON c.id = b.car_id
    {$whereClause}
    GROUP BY c.id
    ORDER BY c.id DESC
");
$stmtCars->execute($params);
$cars = $stmtCars->fetchAll();

// Fleet KPI counts
$totalModels = (int)$pdo->query("SELECT COUNT(*) FROM cars")->fetchColumn();
$totalFleetUnits = (int)$pdo->query("SELECT IFNULL(SUM(stock_quantity), 0) FROM cars")->fetchColumn();
$activeBookedUnits = (int)$pdo->query("
    SELECT COUNT(*) FROM bookings 
    WHERE booking_status NOT IN ('cancelled', 'completed', 'returned')
      AND (pickup_datetime <= NOW() AND (actual_return_date IS NULL OR return_datetime >= NOW()))
")->fetchColumn();
$availFleetUnits = max(0, $totalFleetUnits - $activeBookedUnits);
$maintFleet = (int)$pdo->query("SELECT COUNT(*) FROM cars WHERE status = 'maintenance'")->fetchColumn();

$pageTitle = "Manage Vehicle Fleet & Documents";
include __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-header">
    <div class="dashboard-title">
        <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 4px; flex-wrap: wrap;">
            <span class="badge badge-warning"><i class="fa-solid fa-car"></i> Fleet Inventory</span>
            <span class="badge badge-success"><i class="fa-solid fa-layer-group"></i> <?= $totalFleetUnits ?> Total Units</span>
            <span class="badge badge-info"><i class="fa-solid fa-shield-halved"></i> Document Verified</span>
        </div>
        <h1>Vehicle Fleet Management</h1>
        <p>Register new vehicles, set inventory stock quantities, track real-time bookings &amp; availability, and enforce compliance documents.</p>
    </div>
    <div style="display: flex; gap: 10px; flex-wrap: wrap;">
        <button type="button" class="btn btn-primary btn-sm" onclick="openAddCarModal()" style="font-size: 14px; padding: 8px 18px; font-weight: 700; box-shadow: 0 4px 14px rgba(16, 185, 129, 0.4);">
            <i class="fa-solid fa-plus"></i> Add New Car
        </button>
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

<!-- Quick Fleet Filter Pills -->
<div style="display: flex; gap: 8px; margin-bottom: 20px; flex-wrap: wrap;">
    <a href="cars.php?status=all" class="btn btn-sm <?= ($currentFilter === 'all') ? 'btn-primary' : 'btn-secondary' ?>">
        All Models (<?= $totalModels ?> models / <?= $totalFleetUnits ?> units)
    </a>
    <a href="cars.php?status=available" class="btn btn-sm <?= ($currentFilter === 'available') ? 'btn-primary' : 'btn-secondary' ?>" style="<?= ($currentFilter === 'available') ? '' : 'color: #34d399;' ?>">
        <i class="fa-solid fa-circle-check"></i> Available Units (<?= $availFleetUnits ?>)
    </a>
    <a href="cars.php?status=rented" class="btn btn-sm <?= ($currentFilter === 'rented') ? 'btn-primary' : 'btn-secondary' ?>" style="<?= ($currentFilter === 'rented') ? '' : 'color: #38bdf8;' ?>">
        <i class="fa-solid fa-car-side"></i> Active Bookings (<?= $activeBookedUnits ?>)
    </a>
    <a href="cars.php?status=maintenance" class="btn btn-sm <?= ($currentFilter === 'maintenance') ? 'btn-primary' : 'btn-secondary' ?>" style="<?= ($currentFilter === 'maintenance') ? '' : 'color: #f87171;' ?>">
        <i class="fa-solid fa-screwdriver-wrench"></i> In Maintenance (<?= $maintFleet ?>)
    </a>
</div>

<div class="glass-card" style="padding: 0; overflow-x: auto;">
    <table style="width: 100%; border-collapse: collapse; font-size: 14px; text-align: left;">
        <thead>
            <tr style="background: rgba(255, 255, 255, 0.04); border-bottom: 1px solid var(--border-color); color: var(--text-muted); font-size: 12px; text-transform: uppercase;">
                <th style="padding: 16px 20px;">Thumbnail</th>
                <th style="padding: 16px 20px;">Vehicle Model</th>
                <th style="padding: 16px 20px;">Category</th>
                <th style="padding: 16px 20px;">Registration &amp; Compliance</th>
                <th style="padding: 16px 20px;">Powertrain Specs</th>
                <th style="padding: 16px 20px;">Rental Tariffs</th>
                <th style="padding: 16px 20px;">Stock &amp; Availability</th>
                <th style="padding: 16px 20px;">Status</th>
                <th style="padding: 16px 20px; text-align: right;">Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($cars)): ?>
                <tr>
                    <td colspan="9" style="text-align: center; padding: 40px; color: var(--text-muted);">
                        No vehicles found matching this filter. Click <strong>"+ Add New Car"</strong> above to register your first vehicle.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($cars as $car): 
                    $imgUrl = get_car_image_url($car['main_image']);
                    $insExpired = !empty($car['insurance_expiry_date']) && strtotime($car['insurance_expiry_date']) < strtotime('today');
                    $pucExpired = !empty($car['puc_expiry_date']) && strtotime($car['puc_expiry_date']) < strtotime('today');
                    $avail = get_car_stock_and_availability($car);
                ?>
                    <tr style="border-bottom: 1px solid var(--border-color);">
                        <!-- Thumbnail Column -->
                        <td style="padding: 14px 20px; width: 85px;">
                            <div style="width: 75px; height: 50px; border-radius: 8px; overflow: hidden; background: #0b1320; border: 1px solid var(--border-color); display: flex; align-items: center; justify-content: center;">
                                <?php if ($imgUrl): ?>
                                    <img src="<?= e($imgUrl) ?>" alt="<?= e($car['brand'] . ' ' . $car['name']) ?>" style="width: 100%; height: 100%; object-fit: cover;">
                                <?php else: ?>
                                    <i class="fa-solid fa-car" style="color: var(--text-muted); font-size: 20px;"></i>
                                <?php endif; ?>
                            </div>
                        </td>
                        
                        <!-- Vehicle Name & Model -->
                        <td style="padding: 16px 20px;">
                            <div style="font-weight: 700; color: #fff; font-size: 15px;">
                                <?= e($car['brand'] . ' ' . $car['name']) ?>
                            </div>
                            <div style="font-size: 12px; color: var(--text-secondary); margin-top: 2px;">
                                Model Year: <strong style="color: #fff;"><?= e($car['model_year']) ?></strong> &bull; #<?= $car['id'] ?>
                            </div>
                        </td>

                        <!-- Category -->
                        <td style="padding: 16px 20px;">
                            <span class="badge badge-info"><i class="fa-solid <?= e($car['category_icon'] ?? 'fa-car') ?>"></i> <?= e($car['category_name']) ?></span>
                        </td>

                        <!-- Registration & Documents -->
                        <td style="padding: 16px 20px; font-size: 12px;">
                            <div>
                                <span style="color: var(--text-muted);">Plate:</span> 
                                <strong style="font-family: monospace; color: #38bdf8; font-size: 13px;"><?= e($car['license_plate']) ?></strong>
                            </div>
                            <div style="margin-top: 2px;">
                                <span style="color: var(--text-muted); font-size: 11px;">RC:</span>
                                <span style="font-family: monospace; color: #34d399; font-weight: 600;"><?= e($car['rc_number'] ?: 'N/A') ?></span>
                            </div>
                            <div style="margin-top: 2px; font-size: 11px;">
                                <span style="color: var(--text-muted);">INS:</span>
                                <span style="color: #fbbf24;"><?= e($car['insurance_company'] ?: 'Insured') ?></span>
                                <?php if (!empty($car['insurance_expiry_date'])): ?>
                                    <span style="color: <?= $insExpired ? '#f87171' : '#a3e635' ?>; font-size: 10px;">(Exp: <?= date('d M Y', strtotime($car['insurance_expiry_date'])) ?>)</span>
                                <?php endif; ?>
                            </div>
                            <?php if (!empty($car['puc_expiry_date'])): ?>
                                <div style="margin-top: 1px; font-size: 11px;">
                                    <span style="color: var(--text-muted);">PUC:</span>
                                    <span style="color: <?= $pucExpired ? '#f87171' : '#38bdf8' ?>; font-size: 10px;">Exp <?= date('d M Y', strtotime($car['puc_expiry_date'])) ?></span>
                                </div>
                            <?php endif; ?>
                        </td>

                        <!-- Powertrain Specs -->
                        <td style="padding: 16px 20px; font-size: 12px; color: var(--text-secondary);">
                            <div><strong><?= e($car['fuel_type']) ?></strong> &bull; <?= e($car['transmission']) ?></div>
                            <div style="color: var(--text-muted); margin-top: 2px;">
                                <?= $car['seating_capacity'] ?> Seats &bull; <?= e($car['mileage'] ?: 'Standard') ?>
                            </div>
                            <?php if (!empty($car['engine_capacity'])): ?>
                                <div style="color: #a78bfa; font-size: 11px; margin-top: 2px;">
                                    <i class="fa-solid fa-gauge-high"></i> <?= e($car['engine_capacity']) ?>
                                </div>
                            <?php endif; ?>
                        </td>

                        <!-- Rental Tariffs -->
                        <td style="padding: 16px 20px; font-weight: 700; color: #38bdf8;">
                            <?= format_currency($car['daily_rate']) ?><small style="font-size: 11px; font-weight: 400; color: var(--text-muted);">/day</small>
                            <div style="font-size: 11px; color: var(--text-muted); font-weight: 400;"><?= format_currency($car['hourly_rate']) ?>/hr</div>
                        </td>

                        <!-- Stock & Availability Column -->
                        <td style="padding: 16px 20px;">
                            <div style="font-size: 13px;">
                                <div><span style="color: var(--text-muted); font-size: 11px; text-transform: uppercase;">Total Stock:</span> <strong style="color: #fff; font-size: 14px;"><?= $avail['total_stock'] ?> Units</strong></div>
                                <div style="margin-top: 4px; display: flex; align-items: center; gap: 6px;">
                                    <span style="color: var(--text-muted); font-size: 11px;">Avail:</span> <strong style="color: <?= $avail['available_count'] > 0 ? '#34d399' : '#f87171' ?>; font-size: 13px;"><?= $avail['available_count'] ?></strong>
                                    <span style="color: rgba(255,255,255,0.2);">&bull;</span>
                                    <span style="color: var(--text-muted); font-size: 11px;">Booked:</span> <strong style="color: <?= $avail['booked_count'] > 0 ? '#38bdf8' : 'var(--text-muted)' ?>; font-size: 13px;"><?= $avail['booked_count'] ?></strong>
                                </div>
                            </div>
                        </td>

                        <!-- Status -->
                        <td style="padding: 16px 20px;">
                            <?= render_status_badge($avail['status_key']) ?>
                        </td>

                        <!-- Actions -->
                        <td style="padding: 16px 20px; text-align: right; white-space: nowrap;">
                            <button type="button" class="btn btn-secondary btn-sm" onclick="openViewModal(<?= htmlspecialchars(json_encode($car), ENT_QUOTES, 'UTF-8') ?>)" title="View Vehicle Dossier" style="padding: 6px 10px; font-size: 12px;">
                                <i class="fa-solid fa-eye"></i>
                            </button>
                            <button type="button" class="btn btn-primary btn-sm" onclick="openEditModal(<?= htmlspecialchars(json_encode($car), ENT_QUOTES, 'UTF-8') ?>)" title="Edit Vehicle &amp; Image" style="padding: 6px 10px; font-size: 12px; margin-left: 4px;">
                                <i class="fa-solid fa-pen-to-square"></i>
                            </button>
                            <form method="POST" action="cars.php" style="display: inline-block; margin-left: 4px;" onsubmit="return confirm('Are you sure you want to remove vehicle <?= e($car['brand'] . ' ' . $car['name']) ?> from the fleet?');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete_car">
                                <input type="hidden" name="car_id" value="<?= $car['id'] ?>">
                                <button type="submit" class="btn btn-secondary btn-sm" title="Delete Vehicle" style="padding: 6px 10px; font-size: 12px; color: #f87171; border-color: rgba(239, 68, 68, 0.3);">
                                    <i class="fa-solid fa-trash"></i>
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- ==========================================================
     MODAL 1: ADD NEW CAR (Structured into Logical Sections A-F)
     ========================================================== -->
<div id="addCarModal" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.85); z-index: 9999; backdrop-filter: blur(10px); justify-content: center; align-items: center; padding: 20px; overflow-y: auto;">
    <div class="glass-card" style="background: #0f172a; border: 1px solid rgba(255,255,255,0.18); max-width: 820px; width: 100%; padding: 32px; margin: auto; max-height: 92vh; overflow-y: auto; box-shadow: 0 25px 60px rgba(0,0,0,0.8); border-radius: 18px;">
        
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; border-bottom: 1px solid var(--border-color); padding-bottom: 16px;">
            <div>
                <div style="font-size: 12px; color: #34d399; text-transform: uppercase; font-weight: 700; letter-spacing: 0.5px;">
                    <i class="fa-solid fa-circle-plus"></i> Fleet Enrollment
                </div>
                <h2 style="font-size: 22px; color: #fff; margin: 4px 0 0 0;">Register New Fleet Vehicle</h2>
            </div>
            <button type="button" onclick="closeAddCarModal()" style="background: rgba(255,255,255,0.06); border: 1px solid var(--border-color); color: #fff; width: 36px; height: 36px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 18px; cursor: pointer; transition: all 0.2s;">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <form method="POST" action="cars.php" enctype="multipart/form-data" id="addCarForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add_car">

            <!-- SECTION A: Basic Vehicle Information -->
            <div style="background: rgba(255,255,255,0.02); border: 1px solid var(--border-color); border-radius: 12px; padding: 18px; margin-bottom: 20px;">
                <div style="font-size: 13px; font-weight: 700; color: #38bdf8; text-transform: uppercase; margin-bottom: 14px; letter-spacing: 0.5px; display: flex; align-items: center; gap: 8px;">
                    <i class="fa-solid fa-car-side"></i> Section A &bull; Basic Vehicle Information
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="add_brand">Brand / Make <span class="req">*</span></label>
                        <input type="text" id="add_brand" name="brand" class="form-control" placeholder="e.g. Toyota, BMW, Mercedes-Benz" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="add_name">Model Name <span class="req">*</span></label>
                        <input type="text" id="add_name" name="name" class="form-control" placeholder="e.g. Fortuner Legender, C-Class, Creta" required>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="add_category">Vehicle Category <span class="req">*</span></label>
                        <select id="add_category" name="category_id" class="form-control" required>
                            <option value="">-- Select Category --</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= $cat['id'] ?>"><?= e($cat['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="add_year">Manufacturing Model Year <span class="req">*</span></label>
                        <input type="number" id="add_year" name="model_year" class="form-control" value="<?= date('Y') ?>" min="2010" max="<?= date('Y') + 2 ?>" required>
                    </div>
                </div>

                <div class="form-row" style="margin-bottom: 0;">
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label" for="add_plate">License Plate / Reg. Series <span class="req">*</span></label>
                        <input type="text" id="add_plate" name="license_plate" class="form-control" placeholder="e.g. KA01MJ4040 or KL07CD1234" required style="text-transform: uppercase; font-family: monospace; font-weight: 700;">
                        <small style="color: var(--text-muted); font-size: 11px; margin-top: 4px; display: block;">Primary vehicle registration identifier.</small>
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label" for="add_stock"><i class="fa-solid fa-boxes-stacked" style="color: #34d399;"></i> Total Stock Quantity <span class="req">*</span></label>
                        <input type="number" id="add_stock" name="stock_quantity" class="form-control" value="5" min="1" max="100" required style="font-weight: 700; color: #34d399;">
                        <small style="color: var(--text-muted); font-size: 11px; margin-top: 4px; display: block;">Units available for this model (e.g. 1, 3, 5, 10).</small>
                    </div>
                </div>
            </div>

            <!-- SECTION B: Vehicle Specifications & Performance -->
            <div style="background: rgba(255,255,255,0.02); border: 1px solid var(--border-color); border-radius: 12px; padding: 18px; margin-bottom: 20px;">
                <div style="font-size: 13px; font-weight: 700; color: #a78bfa; text-transform: uppercase; margin-bottom: 14px; letter-spacing: 0.5px; display: flex; align-items: center; gap: 8px;">
                    <i class="fa-solid fa-sliders"></i> Section B &bull; Vehicle Specifications
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="add_fuel">Fuel Type <span class="req">*</span></label>
                        <select id="add_fuel" name="fuel_type" class="form-control" required>
                            <option value="Petrol" selected>Petrol</option>
                            <option value="Diesel">Diesel</option>
                            <option value="Electric">Electric</option>
                            <option value="Hybrid">Hybrid</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="add_trans">Transmission <span class="req">*</span></label>
                        <select id="add_trans" name="transmission" class="form-control" required>
                            <option value="Automatic" selected>Automatic</option>
                            <option value="Manual">Manual</option>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="add_seating">Seating Capacity <span class="req">*</span></label>
                        <select id="add_seating" name="seating_capacity" class="form-control" required>
                            <option value="2">2 Seater (Coupe/Supercar)</option>
                            <option value="4">4 Seater</option>
                            <option value="5" selected>5 Seater (Sedan / Compact SUV)</option>
                            <option value="7">7 Seater (Full-Size SUV / MPV)</option>
                            <option value="8">8 Seater (Van / Luxury MPV)</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="add_mileage">Certified Mileage / Range</label>
                        <input type="text" id="add_mileage" name="mileage" class="form-control" placeholder="e.g. 14.2 km/l or 450 km range">
                    </div>
                </div>

                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label" for="add_engine">Engine Details / Capacity</label>
                    <input type="text" id="add_engine" name="engine_capacity" class="form-control" placeholder="e.g. 2.8L Turbocharged 4-Cylinder (201 BHP, 500 Nm)">
                </div>
            </div>

            <!-- SECTION C: Rental Pricing & Tariffs -->
            <div style="background: rgba(255,255,255,0.02); border: 1px solid var(--border-color); border-radius: 12px; padding: 18px; margin-bottom: 20px;">
                <div style="font-size: 13px; font-weight: 700; color: #34d399; text-transform: uppercase; margin-bottom: 14px; letter-spacing: 0.5px; display: flex; align-items: center; gap: 8px;">
                    <i class="fa-solid fa-tag"></i> Section C &bull; Rental Pricing &amp; Multi-Tier Tariffs
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="add_daily">Daily Tariff (₹) <span class="req">*</span></label>
                        <input type="number" step="0.01" id="add_daily" name="daily_rate" class="form-control" placeholder="e.g. 4500.00" required oninput="updatePricingTierPreviews('add')">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="add_hourly">Hourly Tariff (₹) <small style="color:var(--text-muted);">(Optional)</small></label>
                        <input type="number" step="0.01" id="add_hourly" name="hourly_rate" class="form-control" placeholder="Auto-calculated if blank">
                    </div>
                </div>

                <!-- Live Multi-Tier Pricing Preview -->
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 10px; background: rgba(0,0,0,0.3); padding: 12px; border-radius: 8px; font-size: 12px;">
                    <div>
                        <span style="color: var(--text-muted);">Hourly Rate:</span>
                        <div id="add_prev_hourly" style="font-weight: 700; color: #38bdf8;">₹0.00/hr</div>
                    </div>
                    <div>
                        <span style="color: var(--text-muted);">Daily Rate:</span>
                        <div id="add_prev_daily" style="font-weight: 700; color: #34d399;">₹0.00/day</div>
                    </div>
                    <div>
                        <span style="color: var(--text-muted);">Weekly (15% off):</span>
                        <div id="add_prev_weekly" style="font-weight: 700; color: #fbbf24;">₹0.00/wk</div>
                    </div>
                    <div>
                        <span style="color: var(--text-muted);">Monthly (30% off):</span>
                        <div id="add_prev_monthly" style="font-weight: 700; color: #c084fc;">₹0.00/mo</div>
                    </div>
                </div>
            </div>

            <!-- SECTION D: Mandatory Vehicle Documents & Compliance -->
            <div style="background: rgba(255,255,255,0.02); border: 1px solid var(--border-color); border-radius: 12px; padding: 18px; margin-bottom: 20px;">
                <div style="font-size: 13px; font-weight: 700; color: #fbbf24; text-transform: uppercase; margin-bottom: 14px; letter-spacing: 0.5px; display: flex; align-items: center; gap: 8px;">
                    <i class="fa-solid fa-file-shield"></i> Section D &bull; Mandatory Vehicle Documents (RTO / Compliance)
                </div>

                <div class="form-group">
                    <label class="form-label" for="add_rc">Registration Certificate (RC) Number <span class="req">*</span></label>
                    <input type="text" id="add_rc" name="rc_number" class="form-control" placeholder="e.g. KL07CD1234 or KA01MJ4040" pattern="^[A-Za-z]{2}[0-9]{2}[A-Za-z]{1,2}[0-9]{4}$" title="Standard RC format: 2-letter state code, 2-digit RTO, 1-2 letter series, 4 digits" required style="text-transform: uppercase; font-family: monospace; font-weight: 700;">
                    <small style="color: var(--text-muted); font-size: 11px; margin-top: 4px; display: block;">Format: State Code + RTO Code + Series + 4-digit Number (e.g. KL07CD1234).</small>
                </div>

                <!-- Insurance Details -->
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="add_ins">Insurance Policy Number <span class="req">*</span></label>
                        <input type="text" id="add_ins" name="insurance_no" class="form-control" placeholder="e.g. POL12345678, INS9876543210" pattern="^[A-Za-z0-9]{8,16}$" title="Strictly alphanumeric (letters and numbers only), 8 to 16 characters" required style="text-transform: uppercase; font-family: monospace;">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="add_ins_company">Insurance Provider <span class="req">*</span></label>
                        <select id="add_ins_company" name="insurance_company" class="form-control" required>
                            <option value="">-- Select Approved Insurer --</option>
                            <?php foreach ($predefinedInsurers as $ins): ?>
                                <option value="<?= e($ins) ?>"><?= e($ins) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="add_ins_expiry">Insurance Expiry Date <span class="req">*</span></label>
                        <input type="date" id="add_ins_expiry" name="insurance_expiry_date" class="form-control" min="<?= $minFutureDate ?>" required>
                        <small style="color: var(--text-muted); font-size: 11px;">Must be a future date.</small>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="add_puc">Pollution Certificate (PUC) No. <span class="req">*</span></label>
                        <input type="text" id="add_puc" name="pollution_certificate_no" class="form-control" placeholder="e.g. PUC1234567890" pattern="^[A-Za-z0-9\-]{10,15}$" title="Alphanumeric, 10 to 15 characters" required style="text-transform: uppercase; font-family: monospace;">
                    </div>
                </div>

                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label" for="add_puc_expiry">PUC Expiry Date <span class="req">*</span></label>
                    <input type="date" id="add_puc_expiry" name="puc_expiry_date" class="form-control" min="<?= $minFutureDate ?>" required>
                    <small style="color: var(--text-muted); font-size: 11px;">Must be a future date.</small>
                </div>
            </div>

            <!-- SECTION E: Vehicle Imagery & Live Preview -->
            <div style="background: rgba(255,255,255,0.02); border: 1px solid var(--border-color); border-radius: 12px; padding: 18px; margin-bottom: 20px;">
                <div style="font-size: 13px; font-weight: 700; color: #38bdf8; text-transform: uppercase; margin-bottom: 14px; letter-spacing: 0.5px; display: flex; align-items: center; gap: 8px;">
                    <i class="fa-solid fa-image"></i> Section E &bull; Vehicle Image Upload &amp; Live Preview
                </div>

                <div style="display: grid; grid-template-columns: 1.2fr 1fr; gap: 20px; align-items: center;">
                    <div>
                        <label class="form-label" for="add_image_file">Select Vehicle Photo <span class="req">*</span></label>
                        <input type="file" id="add_image_file" name="main_image" class="form-control" accept=".jpg,.jpeg,.png,.webp" required onchange="previewSelectedImage(this, 'add_preview_img', 'add_preview_placeholder')">
                        <small style="color: var(--text-muted); font-size: 11px; margin-top: 6px; display: block;">
                            <i class="fa-solid fa-circle-info"></i> Supported formats: JPG, JPEG, PNG, WEBP (Max: 5 MB). High resolution landscape photo recommended.
                        </small>
                    </div>

                    <!-- Live Image Preview Box -->
                    <div style="text-align: center;">
                        <div style="font-size: 11px; color: var(--text-muted); margin-bottom: 6px;">Selected Image Preview</div>
                        <div style="width: 100%; height: 130px; border-radius: 10px; background: #0b1320; border: 2px dashed rgba(255,255,255,0.15); display: flex; align-items: center; justify-content: center; overflow: hidden; position: relative;">
                            <img id="add_preview_img" src="" alt="Preview" style="display: none; width: 100%; height: 100%; object-fit: contain;">
                            <div id="add_preview_placeholder" style="color: var(--text-muted); font-size: 12px; display: flex; flex-direction: column; align-items: center; gap: 6px;">
                                <i class="fa-solid fa-cloud-arrow-up" style="font-size: 28px; color: #38bdf8;"></i>
                                <span>No file selected</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SECTION F: Features & Initial Status -->
            <div style="background: rgba(255,255,255,0.02); border: 1px solid var(--border-color); border-radius: 12px; padding: 18px; margin-bottom: 24px;">
                <div style="font-size: 13px; font-weight: 700; color: #34d399; text-transform: uppercase; margin-bottom: 14px; letter-spacing: 0.5px; display: flex; align-items: center; gap: 8px;">
                    <i class="fa-solid fa-check-double"></i> Section F &bull; Features &amp; Fleet Status
                </div>

                <div class="form-row">
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label" for="add_status">Initial Availability Status <span class="req">*</span></label>
                        <select id="add_status" name="status" class="form-control" required>
                            <option value="available" selected>Available for Rental (Ready)</option>
                            <option value="rented">Currently On Rental</option>
                            <option value="maintenance">Under Maintenance / Workshop</option>
                        </select>
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label" for="add_features">Key Feature Highlights <small style="color:var(--text-muted);">(Comma-separated)</small></label>
                        <input type="text" id="add_features" name="features" class="form-control" placeholder="Panoramic Sunroof, 360 Camera, 4x4 Drive, Apple CarPlay">
                    </div>
                </div>
            </div>

            <!-- Action Buttons -->
            <div style="display: flex; gap: 14px; margin-top: 10px;">
                <button type="submit" class="btn btn-primary" style="flex-grow: 1; padding: 12px; font-size: 15px; font-weight: 700; background: linear-gradient(135deg, #10b981, #059669); border: none; box-shadow: 0 4px 15px rgba(16, 185, 129, 0.4);">
                    <i class="fa-solid fa-check"></i> Register Vehicle &amp; Upload Image
                </button>
                <button type="button" class="btn btn-secondary" onclick="closeAddCarModal()" style="padding: 12px 24px;">
                    Cancel
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ==========================================================
     MODAL 2: EDIT VEHICLE & REPLACE IMAGE
     ========================================================== -->
<div id="editCarModal" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.85); z-index: 9999; backdrop-filter: blur(10px); justify-content: center; align-items: center; padding: 20px; overflow-y: auto;">
    <div class="glass-card" style="background: #0f172a; border: 1px solid rgba(255,255,255,0.18); max-width: 820px; width: 100%; padding: 32px; margin: auto; max-height: 92vh; overflow-y: auto; box-shadow: 0 25px 60px rgba(0,0,0,0.8); border-radius: 18px;">
        
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; border-bottom: 1px solid var(--border-color); padding-bottom: 16px;">
            <div>
                <div style="font-size: 12px; color: #fbbf24; text-transform: uppercase; font-weight: 700; letter-spacing: 0.5px;">
                    <i class="fa-solid fa-pen-to-square"></i> Fleet Modifier
                </div>
                <h2 style="font-size: 22px; color: #fff; margin: 4px 0 0 0;">Edit Vehicle &amp; Compliance Details</h2>
            </div>
            <button type="button" onclick="closeEditModal()" style="background: rgba(255,255,255,0.06); border: 1px solid var(--border-color); color: #fff; width: 36px; height: 36px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 18px; cursor: pointer;">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <form method="POST" action="cars.php" enctype="multipart/form-data" id="editCarForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="edit_car">
            <input type="hidden" name="car_id" id="edit_car_id">
            <input type="hidden" name="existing_image" id="edit_existing_image">

            <!-- Basic Info -->
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="edit_brand">Brand / Make <span class="req">*</span></label>
                    <input type="text" id="edit_brand" name="brand" class="form-control" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="edit_name">Model Name <span class="req">*</span></label>
                    <input type="text" id="edit_name" name="name" class="form-control" required>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="edit_category">Category <span class="req">*</span></label>
                    <select id="edit_category" name="category_id" class="form-control" required>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= $cat['id'] ?>"><?= e($cat['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="edit_year">Model Year <span class="req">*</span></label>
                    <input type="number" id="edit_year" name="model_year" class="form-control" required>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="edit_plate">License Plate <span class="req">*</span></label>
                    <input type="text" id="edit_plate" name="license_plate" class="form-control" required style="text-transform: uppercase; font-family: monospace; font-weight: 700;">
                </div>
                <div class="form-group">
                    <label class="form-label" for="edit_seating">Seating Capacity <span class="req">*</span></label>
                    <select id="edit_seating" name="seating_capacity" class="form-control">
                        <option value="2">2 Seater</option>
                        <option value="4">4 Seater</option>
                        <option value="5">5 Seater</option>
                        <option value="7">7 Seater</option>
                        <option value="8">8 Seater</option>
                    </select>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="edit_fuel">Fuel Type <span class="req">*</span></label>
                    <select id="edit_fuel" name="fuel_type" class="form-control">
                        <option value="Petrol">Petrol</option>
                        <option value="Diesel">Diesel</option>
                        <option value="Electric">Electric</option>
                        <option value="Hybrid">Hybrid</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="edit_trans">Transmission <span class="req">*</span></label>
                    <select id="edit_trans" name="transmission" class="form-control">
                        <option value="Automatic">Automatic</option>
                        <option value="Manual">Manual</option>
                    </select>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="edit_mileage">Mileage</label>
                    <input type="text" id="edit_mileage" name="mileage" class="form-control">
                </div>
                <div class="form-group">
                    <label class="form-label" for="edit_engine">Engine Details</label>
                    <input type="text" id="edit_engine" name="engine_capacity" class="form-control">
                </div>
            </div>

            <!-- Documents -->
            <div style="font-size: 13px; font-weight: 700; color: #fbbf24; text-transform: uppercase; margin: 18px 0 12px 0; letter-spacing: 0.5px;">
                <i class="fa-solid fa-file-shield"></i> Mandatory Compliance Documents
            </div>

            <div class="form-group">
                <label class="form-label" for="edit_rc">Registration Certificate (RC) Number <span class="req">*</span></label>
                <input type="text" id="edit_rc" name="rc_number" class="form-control" pattern="^[A-Za-z]{2}[0-9]{2}[A-Za-z]{1,2}[0-9]{4}$" title="Standard RC format: 2-letter state code, 2-digit RTO, 1-2 letter series, 4 digits" required style="text-transform: uppercase; font-family: monospace; font-weight: 700;">
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="edit_ins">Insurance Policy Number <span class="req">*</span></label>
                    <input type="text" id="edit_ins" name="insurance_no" class="form-control" placeholder="e.g. POL12345678, INS9876543210" pattern="^[A-Za-z0-9]{8,16}$" title="Strictly alphanumeric (letters and numbers only), 8 to 16 characters" required style="text-transform: uppercase; font-family: monospace;">
                </div>
                <div class="form-group">
                    <label class="form-label" for="edit_ins_company">Insurance Provider <span class="req">*</span></label>
                    <select id="edit_ins_company" name="insurance_company" class="form-control" required>
                        <option value="">-- Select Approved Insurer --</option>
                        <?php foreach ($predefinedInsurers as $ins): ?>
                            <option value="<?= e($ins) ?>"><?= e($ins) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="edit_ins_expiry">Insurance Expiry Date <span class="req">*</span></label>
                    <input type="date" id="edit_ins_expiry" name="insurance_expiry_date" class="form-control" min="<?= $minFutureDate ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="edit_puc">Pollution Certificate (PUC) <span class="req">*</span></label>
                    <input type="text" id="edit_puc" name="pollution_certificate_no" class="form-control" pattern="^[A-Za-z0-9\-]{10,15}$" title="Alphanumeric, 10 to 15 characters" required style="text-transform: uppercase; font-family: monospace;">
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" for="edit_puc_expiry">PUC Expiry Date <span class="req">*</span></label>
                <input type="date" id="edit_puc_expiry" name="puc_expiry_date" class="form-control" min="<?= $minFutureDate ?>" required>
            </div>

            <!-- Pricing -->
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="edit_daily">Daily Tariff (₹) <span class="req">*</span></label>
                    <input type="number" step="0.01" id="edit_daily" name="daily_rate" class="form-control" required oninput="updatePricingTierPreviews('edit')">
                </div>
                <div class="form-group">
                    <label class="form-label" for="edit_hourly">Hourly Tariff (₹) <span class="req">*</span></label>
                    <input type="number" step="0.01" id="edit_hourly" name="hourly_rate" class="form-control" required>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="edit_stock_quantity"><i class="fa-solid fa-boxes-stacked" style="color: #34d399;"></i> Inventory Stock Quantity <span class="req">*</span></label>
                    <input type="number" id="edit_stock_quantity" name="stock_quantity" class="form-control" min="1" max="100" required style="font-weight: 700; color: #34d399;">
                    <small style="color: var(--text-muted); font-size: 11px;">Total units in fleet for this model.</small>
                </div>
                <div class="form-group">
                    <label class="form-label" for="edit_status">Fleet Status <span class="req">*</span></label>
                    <select id="edit_status" name="status" class="form-control">
                        <option value="available">Available for Rental</option>
                        <option value="rented">Currently Rented</option>
                        <option value="maintenance">Under Maintenance</option>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" for="edit_features">Features (Comma-separated)</label>
                <input type="text" id="edit_features" name="features" class="form-control">
            </div>

            <!-- Vehicle Image Edit & Replacement Section -->
            <div style="background: rgba(255,255,255,0.02); border: 1px solid var(--border-color); border-radius: 12px; padding: 18px; margin: 18px 0;">
                <div style="font-size: 13px; font-weight: 700; color: #38bdf8; text-transform: uppercase; margin-bottom: 12px;">
                    <i class="fa-solid fa-image"></i> Vehicle Image (Upload New to Replace)
                </div>

                <div style="display: grid; grid-template-columns: 1.2fr 1fr; gap: 20px; align-items: center;">
                    <div>
                        <label class="form-label" for="edit_image_file">Select Replacement Photo <small style="color:var(--text-muted);">(Leave blank to keep existing)</small></label>
                        <input type="file" id="edit_image_file" name="main_image" class="form-control" accept=".jpg,.jpeg,.png,.webp" onchange="previewSelectedImage(this, 'edit_preview_img', 'edit_preview_placeholder')">
                    </div>
                    <div style="text-align: center;">
                        <div style="font-size: 11px; color: var(--text-muted); margin-bottom: 4px;">Current / Preview Image</div>
                        <div style="width: 100%; height: 120px; border-radius: 8px; background: #0b1320; border: 1px solid var(--border-color); display: flex; align-items: center; justify-content: center; overflow: hidden;">
                            <img id="edit_preview_img" src="" alt="Car Image" style="width: 100%; height: 100%; object-fit: contain;">
                            <div id="edit_preview_placeholder" style="display: none; color: var(--text-muted); font-size: 12px;">
                                No Image Available
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div style="display: flex; gap: 12px; margin-top: 24px;">
                <button type="submit" class="btn btn-primary" style="flex-grow: 1; padding: 12px; font-size: 15px; font-weight: 700;">
                    <i class="fa-solid fa-check"></i> Save Changes
                </button>
                <button type="button" class="btn btn-secondary" onclick="closeEditModal()" style="padding: 12px 24px;">
                    Cancel
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ==========================================================
     MODAL 3: VIEW VEHICLE & COMPLIANCE DOSSIER
     ========================================================== -->
<div id="viewCarModal" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.85); z-index: 9999; backdrop-filter: blur(10px); justify-content: center; align-items: center; padding: 20px;">
    <div class="glass-card" style="background: #0f172a; border: 1px solid rgba(255,255,255,0.18); max-width: 680px; width: 100%; padding: 30px; box-shadow: 0 25px 60px rgba(0,0,0,0.8); border-radius: 18px; max-height: 90vh; overflow-y: auto;">
        
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; border-bottom: 1px solid var(--border-color); padding-bottom: 12px;">
            <div>
                <span class="badge badge-info" id="viewCategoryBadge"></span>
                <h2 style="font-size: 22px; color: #fff; margin-top: 4px;" id="viewTitle"></h2>
            </div>
            <button type="button" onclick="closeViewModal()" style="background: rgba(255,255,255,0.06); border: 1px solid var(--border-color); color: #fff; width: 36px; height: 36px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 18px; cursor: pointer;">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <!-- Vehicle Image Showcase -->
        <div style="width: 100%; height: 220px; border-radius: 12px; background: #0b1320; border: 1px solid var(--border-color); margin-bottom: 18px; overflow: hidden; display: flex; align-items: center; justify-content: center;">
            <img id="viewImage" src="" alt="Car Image" style="width: 100%; height: 100%; object-fit: contain;">
        </div>

        <!-- Compliance Documents Box -->
        <div style="background: rgba(255,255,255,0.03); border: 1px solid var(--border-color); border-radius: 12px; padding: 16px; margin-bottom: 18px;">
            <div style="font-size: 12px; font-weight: 700; color: #fbbf24; text-transform: uppercase; margin-bottom: 10px; letter-spacing: 0.5px;">
                <i class="fa-solid fa-file-shield"></i> Official Document Verification Records
            </div>

            <div style="display: grid; grid-template-columns: 1fr; gap: 8px; font-size: 13px;">
                <div style="display: flex; justify-content: space-between; align-items: center; background: rgba(0,0,0,0.3); padding: 8px 12px; border-radius: 6px;">
                    <span style="color: var(--text-secondary);"><i class="fa-solid fa-id-card" style="color: #34d399;"></i> RC Number (Registration):</span>
                    <strong id="viewRc" style="font-family: monospace; color: #34d399;"></strong>
                </div>

                <div style="display: flex; justify-content: space-between; align-items: center; background: rgba(0,0,0,0.3); padding: 8px 12px; border-radius: 6px;">
                    <span style="color: var(--text-secondary);"><i class="fa-solid fa-shield-halved" style="color: #fbbf24;"></i> Insurance Policy:</span>
                    <div style="text-align: right;">
                        <strong id="viewIns" style="font-family: monospace; color: #fbbf24;"></strong>
                        <div id="viewInsMeta" style="font-size: 11px; color: var(--text-muted);"></div>
                    </div>
                </div>

                <div style="display: flex; justify-content: space-between; align-items: center; background: rgba(0,0,0,0.3); padding: 8px 12px; border-radius: 6px;">
                    <span style="color: var(--text-secondary);"><i class="fa-solid fa-smog" style="color: #a78bfa;"></i> Pollution (PUC) Certificate:</span>
                    <div style="text-align: right;">
                        <strong id="viewPuc" style="font-family: monospace; color: #a78bfa;"></strong>
                        <div id="viewPucMeta" style="font-size: 11px; color: var(--text-muted);"></div>
                    </div>
                </div>
            </div>
        </div>

        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; font-size: 13px; margin-bottom: 20px;">
            <div style="background: rgba(255,255,255,0.02); padding: 10px 14px; border-radius: 8px; border: 1px solid var(--border-color);">
                <div style="color: var(--text-muted); font-size: 11px;">Plate Registration</div>
                <div id="viewPlate" style="font-family: monospace; font-weight: 700; color: #38bdf8; font-size: 14px;"></div>
            </div>
            <div style="background: rgba(255,255,255,0.02); padding: 10px 14px; border-radius: 8px; border: 1px solid var(--border-color);">
                <div style="color: var(--text-muted); font-size: 11px;">Daily Rental Rate</div>
                <div id="viewRate" style="font-weight: 700; color: #38bdf8; font-size: 14px;"></div>
            </div>
            <div style="background: rgba(255,255,255,0.02); padding: 10px 14px; border-radius: 8px; border: 1px solid var(--border-color);">
                <div style="color: var(--text-muted); font-size: 11px;"><i class="fa-solid fa-boxes-stacked" style="color: #34d399;"></i> Inventory Stock Units</div>
                <div id="viewStock" style="color: #34d399; font-weight: 700; font-size: 14px;"></div>
            </div>
            <div style="background: rgba(255,255,255,0.02); padding: 10px 14px; border-radius: 8px; border: 1px solid var(--border-color);">
                <div style="color: var(--text-muted); font-size: 11px;">Fleet Status</div>
                <div id="viewStatus"></div>
            </div>
        </div>

        <button type="button" class="btn btn-secondary" onclick="closeViewModal()" style="width: 100%;">
            Close Dossier
        </button>
    </div>
</div>

<script>
// Live Image Preview Functionality
function previewSelectedImage(input, imgId, placeholderId) {
    const previewImg = document.getElementById(imgId);
    const placeholder = document.getElementById(placeholderId);
    
    if (input.files && input.files[0]) {
        const file = input.files[0];
        
        // Validate file size client-side (5MB)
        if (file.size > 5 * 1024 * 1024) {
            alert("File is too large (" + (file.size / 1024 / 1024).toFixed(2) + " MB). Maximum allowed size is 5 MB.");
            input.value = "";
            previewImg.style.display = "none";
            if (placeholder) placeholder.style.display = "flex";
            return;
        }

        const reader = new FileReader();
        reader.onload = function(e) {
            previewImg.src = e.target.result;
            previewImg.style.display = "block";
            if (placeholder) placeholder.style.display = "none";
        };
        reader.readAsDataURL(file);
    } else {
        previewImg.src = "";
        previewImg.style.display = "none";
        if (placeholder) placeholder.style.display = "flex";
    }
}

// Multi-Tier Pricing Preview Calculator
function updatePricingTierPreviews(prefix) {
    const dailyInput = document.getElementById(prefix + '_daily');
    const hourlyInput = document.getElementById(prefix + '_hourly');
    
    const dailyVal = parseFloat(dailyInput.value) || 0;
    
    let hourlyVal = parseFloat(hourlyInput.value) || 0;
    if (hourlyVal <= 0 && dailyVal > 0) {
        hourlyVal = Math.round(dailyVal / 12 * 100) / 100;
    }
    
    const weeklyVal = Math.round(dailyVal * 7 * 0.85 * 100) / 100;
    const monthlyVal = Math.round(dailyVal * 30 * 0.70 * 100) / 100;

    const elH = document.getElementById(prefix + '_prev_hourly');
    const elD = document.getElementById(prefix + '_prev_daily');
    const elW = document.getElementById(prefix + '_prev_weekly');
    const elM = document.getElementById(prefix + '_prev_monthly');

    if (elH) elH.innerText = '₹' + hourlyVal.toLocaleString('en-IN', {minimumFractionDigits: 2}) + '/hr';
    if (elD) elD.innerText = '₹' + dailyVal.toLocaleString('en-IN', {minimumFractionDigits: 2}) + '/day';
    if (elW) elW.innerText = '₹' + weeklyVal.toLocaleString('en-IN', {minimumFractionDigits: 2}) + '/wk';
    if (elM) elM.innerText = '₹' + monthlyVal.toLocaleString('en-IN', {minimumFractionDigits: 2}) + '/mo';
}

function openAddCarModal() {
    document.getElementById('addCarModal').style.display = 'flex';
    updatePricingTierPreviews('add');
}
function closeAddCarModal() {
    document.getElementById('addCarModal').style.display = 'none';
}

function openEditModal(car) {
    document.getElementById('edit_car_id').value = car.id;
    document.getElementById('edit_brand').value = car.brand;
    document.getElementById('edit_name').value = car.name;
    document.getElementById('edit_category').value = car.category_id;
    document.getElementById('edit_year').value = car.model_year;
    document.getElementById('edit_plate').value = car.license_plate;
    document.getElementById('edit_rc').value = car.rc_number || '';
    document.getElementById('edit_ins').value = car.insurance_no || '';
    document.getElementById('edit_ins_company').value = car.insurance_company || '';
    document.getElementById('edit_ins_expiry').value = car.insurance_expiry_date || '';
    document.getElementById('edit_puc').value = car.pollution_certificate_no || '';
    document.getElementById('edit_puc_expiry').value = car.puc_expiry_date || '';
    document.getElementById('edit_daily').value = car.daily_rate;
    document.getElementById('edit_hourly').value = car.hourly_rate;
    document.getElementById('edit_seating').value = car.seating_capacity;
    document.getElementById('edit_fuel').value = car.fuel_type;
    document.getElementById('edit_trans').value = car.transmission;
    document.getElementById('edit_mileage').value = car.mileage || '';
    document.getElementById('edit_engine').value = car.engine_capacity || '';
    document.getElementById('edit_stock_quantity').value = car.stock_quantity || 1;
    document.getElementById('edit_status').value = car.status;
    document.getElementById('edit_existing_image').value = car.main_image || '';

    // Show current image in edit modal
    const editImg = document.getElementById('edit_preview_img');
    const editPlc = document.getElementById('edit_preview_placeholder');
    if (car.main_image) {
        editImg.src = '<?= url('') ?>' + car.main_image.replace(/^\//, '');
        editImg.style.display = 'block';
        if (editPlc) editPlc.style.display = 'none';
    } else {
        editImg.src = '<?= url('assets/images/cars/default-car.jpg') ?>';
        editImg.style.display = 'block';
        if (editPlc) editPlc.style.display = 'none';
    }

    let featuresStr = '';
    if (car.features_json) {
        try {
            let feats = JSON.parse(car.features_json);
            if (Array.isArray(feats)) featuresStr = feats.join(', ');
        } catch(e){}
    }
    document.getElementById('edit_features').value = featuresStr;

    document.getElementById('editCarModal').style.display = 'flex';
    updatePricingTierPreviews('edit');
}
function closeEditModal() {
    document.getElementById('editCarModal').style.display = 'none';
}

function openViewModal(car) {
    document.getElementById('viewTitle').innerText = car.brand + ' ' + car.name + ' (' + car.model_year + ')';
    document.getElementById('viewCategoryBadge').innerText = car.category_name;
    document.getElementById('viewRc').innerText = car.rc_number || 'NOT SPECIFIED';
    document.getElementById('viewIns').innerText = car.insurance_no || 'NOT SPECIFIED';
    
    let insMeta = '';
    if (car.insurance_company) insMeta += car.insurance_company;
    if (car.insurance_expiry_date) insMeta += (insMeta ? ' • Exp: ' : 'Exp: ') + car.insurance_expiry_date;
    document.getElementById('viewInsMeta').innerText = insMeta || 'Valid';

    document.getElementById('viewPuc').innerText = car.pollution_certificate_no || 'NOT SPECIFIED';
    let pucMeta = car.puc_expiry_date ? 'Exp: ' + car.puc_expiry_date : 'Valid';
    document.getElementById('viewPucMeta').innerText = pucMeta;

    document.getElementById('viewPlate').innerText = car.license_plate;
    document.getElementById('viewRate').innerText = '₹' + parseFloat(car.daily_rate).toLocaleString('en-IN', {minimumFractionDigits: 2});
    
    let stockCount = parseInt(car.stock_quantity) || 1;
    document.getElementById('viewStock').innerText = stockCount + (stockCount === 1 ? ' Unit' : ' Units (Total Stock)');

    const viewImg = document.getElementById('viewImage');
    if (car.main_image) {
        viewImg.src = '<?= url('') ?>' + car.main_image.replace(/^\//, '');
    } else {
        viewImg.src = '<?= url('assets/images/cars/default-car.jpg') ?>';
    }

    let statusColor = car.status === 'available' ? '#34d399' : (car.status === 'rented' ? '#38bdf8' : '#f87171');
    document.getElementById('viewStatus').innerHTML = '<span style="color:' + statusColor + '; font-weight:700; text-transform:uppercase;">' + car.status + '</span>';

    document.getElementById('viewCarModal').style.display = 'flex';
}
function closeViewModal() {
    document.getElementById('viewCarModal').style.display = 'none';
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
