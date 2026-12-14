<?php
/**
 * ==========================================================
 * Car Rental System (CRS) - Database Configuration & Connection
 * ==========================================================
 * Uses PHP Data Objects (PDO) for secure, prepared statement
 * database interactions, preventing SQL injection vulnerabilities.
 */

// Database credentials are loaded from a private, untracked file when present.
// Create config/database.local.php on the server using database.local.php.example.
// Keep real credentials out of GitHub.
$localDatabaseConfigFile = __DIR__ . '/database.local.php';
$localDatabaseConfig = [];

if (is_file($localDatabaseConfigFile)) {
    $loadedDatabaseConfig = require $localDatabaseConfigFile;
    if (is_array($loadedDatabaseConfig)) {
        $localDatabaseConfig = $loadedDatabaseConfig;
    }
}

define('DB_HOST', (string)($localDatabaseConfig['host'] ?? 'localhost'));
define('DB_PORT', (int)($localDatabaseConfig['port'] ?? 3306));
define('DB_NAME', (string)($localDatabaseConfig['name'] ?? 'car_rental_db'));
define('DB_USER', (string)($localDatabaseConfig['user'] ?? 'root'));
define('DB_PASS', (string)($localDatabaseConfig['pass'] ?? ''));
define('DB_CHARSET', 'utf8mb4');

/**
 * Returns a reusable PDO Database Connection.
 *
 * @param bool $selectDb Whether to connect directly to the database or MySQL server root
 * @return PDO
 * @throws PDOException
 */
function getDBConnection(bool $selectDb = true): PDO {
    static $pdoInstance = null;

    // Reuse existing connection if connecting to main database
    if ($selectDb && $pdoInstance !== null) {
        return $pdoInstance;
    }

    $dsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ($selectDb ? ";dbname=" . DB_NAME : "") . ";charset=" . DB_CHARSET;

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES " . DB_CHARSET
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        if ($selectDb) {
            $pdoInstance = $pdo;
            ensureSchemaCompatibility($pdo);
        }
        return $pdo;
    } catch (PDOException $e) {
        // Safe error handling for development & academic presentation
        error_log("Database Connection Error: " . $e->getMessage());
        throw new PDOException("Database connection failed: " . $e->getMessage(), (int)$e->getCode());
    }
}

/**
 * Ensures runtime schema compatibility for dynamic fields (e.g. driver_required).
 *
 * @param PDO $pdo
 * @return void
 */
function ensureSchemaCompatibility(PDO $pdo): void {
    static $schemaChecked = false;
    if ($schemaChecked) return;
    $schemaChecked = true;

    try {
        // 1. Check bookings table
        $tblCheck = $pdo->query("SHOW TABLES LIKE 'bookings'")->fetch();
        if ($tblCheck) {
            // Check for driver_required column
            $colCheck = $pdo->query("SHOW COLUMNS FROM `bookings` LIKE 'driver_required'")->fetch();
            if (!$colCheck) {
                $pdo->exec("ALTER TABLE `bookings` ADD COLUMN `driver_required` TINYINT(1) NOT NULL DEFAULT 0 AFTER `with_driver`");
                $pdo->exec("UPDATE `bookings` SET `driver_required` = `with_driver`");
            }

            // Check for actual_return_date column
            $colReturn = $pdo->query("SHOW COLUMNS FROM `bookings` LIKE 'actual_return_date'")->fetch();
            if (!$colReturn) {
                $pdo->exec("ALTER TABLE `bookings` ADD COLUMN `actual_return_date` DATETIME NULL DEFAULT NULL AFTER `return_datetime`");
            }

            // Ensure booking_status enum includes 'returned'
            try {
                $pdo->exec("ALTER TABLE `bookings` MODIFY COLUMN `booking_status` ENUM('pending', 'confirmed', 'ongoing', 'completed', 'cancelled', 'returned') NOT NULL DEFAULT 'pending'");
            } catch (Exception $e) {}

            // Check for late_fee column
            $colLateFee = $pdo->query("SHOW COLUMNS FROM `bookings` LIKE 'late_fee'")->fetch();
            if (!$colLateFee) {
                $pdo->exec("ALTER TABLE `bookings` ADD COLUMN `late_fee` DECIMAL(10, 2) NOT NULL DEFAULT 0.00 AFTER `total_amount`");
            }
        }

        // 2. Check cars table for document verification fields
        $carsCheck = $pdo->query("SHOW TABLES LIKE 'cars'")->fetch();
        if ($carsCheck) {
            $colRC = $pdo->query("SHOW COLUMNS FROM `cars` LIKE 'rc_number'")->fetch();
            if (!$colRC) {
                $pdo->exec("ALTER TABLE `cars` ADD COLUMN `rc_number` VARCHAR(100) NULL AFTER `license_plate`");
                $pdo->exec("ALTER TABLE `cars` ADD COLUMN `insurance_no` VARCHAR(100) NULL AFTER `rc_number`");
                $pdo->exec("ALTER TABLE `cars` ADD COLUMN `pollution_certificate_no` VARCHAR(100) NULL AFTER `insurance_no`");
            }

            // Check for insurance_company, insurance_expiry_date, puc_expiry_date
            $colInsCo = $pdo->query("SHOW COLUMNS FROM `cars` LIKE 'insurance_company'")->fetch();
            if (!$colInsCo) {
                $pdo->exec("ALTER TABLE `cars` ADD COLUMN `insurance_company` VARCHAR(100) NULL AFTER `insurance_no`");
            }
            $colInsExp = $pdo->query("SHOW COLUMNS FROM `cars` LIKE 'insurance_expiry_date'")->fetch();
            if (!$colInsExp) {
                $pdo->exec("ALTER TABLE `cars` ADD COLUMN `insurance_expiry_date` DATE NULL AFTER `insurance_company`");
            }
            $colPucExp = $pdo->query("SHOW COLUMNS FROM `cars` LIKE 'puc_expiry_date'")->fetch();
            if (!$colPucExp) {
                $pdo->exec("ALTER TABLE `cars` ADD COLUMN `puc_expiry_date` DATE NULL AFTER `pollution_certificate_no`");
            }

            // Ensure insurance_no is strictly alphanumeric across all existing cars
            try {
                $pdo->exec("UPDATE `cars` SET `insurance_no` = UPPER(REPLACE(REPLACE(REPLACE(insurance_no, '-', ''), ' ', ''), '/', '')) WHERE `insurance_no` LIKE '%-%' OR `insurance_no` LIKE '% %' OR `insurance_no` LIKE '%/%'");
            } catch (Exception $e) {}

            // Populate/normalize vehicle documents for existing cars
            $cars = $pdo->query("SELECT id, license_plate, rc_number, insurance_company, insurance_expiry_date, puc_expiry_date FROM `cars`")->fetchAll();
            $stmtPopulate = $pdo->prepare("
                UPDATE `cars` 
                SET rc_number = :rc, 
                    insurance_no = :ins, 
                    insurance_company = :insco,
                    insurance_expiry_date = :insexp,
                    pollution_certificate_no = :puc,
                    puc_expiry_date = :pucexp
                WHERE id = :id
            ");

            $insurers = ['HDFC ERGO', 'ICICI Lombard', 'Bajaj Allianz', 'Tata AIG', 'SBI General', 'Reliance General', 'Cholamandalam MS', 'IFFCO Tokio'];

            foreach ($cars as $car) {
                $needsUpdate = empty($car['insurance_company']) || empty($car['insurance_expiry_date']) || empty($car['puc_expiry_date']);
                if ($needsUpdate) {
                    $cleanPlate = preg_replace('/[^A-Za-z0-9]/', '', $car['license_plate'] ?? ('CAR' . $car['id']));
                    $cleanPlateUpper = strtoupper($cleanPlate);
                    // Ensure RC number matches [State][RTO][Series][Number] format e.g. KA01MJ4040
                    $rcVal = !empty($car['rc_number']) && preg_match('/^[A-Z]{2}[0-9]{2}[A-Z]{1,2}[0-9]{4}$/', str_replace(['-', ' '], '', $car['rc_number'])) 
                        ? str_replace(['-', ' '], '', $car['rc_number']) 
                        : (substr($cleanPlateUpper, 0, 4) . 'AB' . str_pad((string)($car['id'] * 1111 % 9999 ?: 1234), 4, '0', STR_PAD_LEFT));
                    
                    $insurerVal = $insurers[($car['id'] - 1) % count($insurers)];
                    $insNo = 'INS' . str_pad((string)($car['id'] * 1234567 % 99999999 ?: 88192345), 8, '0', STR_PAD_LEFT);
                    $pucNo = 'PUC' . strtoupper(substr($rcVal, 0, 4)) . str_pad((string)($car['id'] * 7654), 4, '0', STR_PAD_LEFT);

                    $stmtPopulate->execute([
                        'rc'     => $rcVal,
                        'ins'    => $insNo,
                        'insco'  => $insurerVal,
                        'insexp' => date('Y-m-d', strtotime('+1 year')),
                        'puc'    => $pucNo,
                        'pucexp' => date('Y-m-d', strtotime('+6 months')),
                        'id'     => $car['id']
                    ]);
                }
            }

            // Check for engine_capacity column
            $colEngine = $pdo->query("SHOW COLUMNS FROM `cars` LIKE 'engine_capacity'")->fetch();
            if (!$colEngine) {
                try {
                    $pdo->exec("ALTER TABLE `cars` ADD COLUMN `engine_capacity` VARCHAR(100) NULL AFTER `mileage`");
                } catch (Exception $e) {}
            }

            // Check for stock_quantity column
            $colStock = $pdo->query("SHOW COLUMNS FROM `cars` LIKE 'stock_quantity'")->fetch();
            if (!$colStock) {
                try {
                    $pdo->exec("ALTER TABLE `cars` ADD COLUMN `stock_quantity` INT UNSIGNED NOT NULL DEFAULT 5 AFTER `features_json`");
                    $pdo->exec("UPDATE `cars` SET `stock_quantity` = 5 WHERE `stock_quantity` IS NULL OR `stock_quantity` = 0");
                } catch (Exception $e) {}
            }
            // 5. Check bookings table verification code columns
            $bookingsTableCheck = $pdo->query("SHOW TABLES LIKE 'bookings'")->fetch();
            if ($bookingsTableCheck) {
                $colVerif = $pdo->query("SHOW COLUMNS FROM `bookings` LIKE 'verification_code'")->fetch();
                if (!$colVerif) {
                    try {
                        $pdo->exec("ALTER TABLE `bookings` ADD COLUMN `verification_code` VARCHAR(10) NULL DEFAULT NULL AFTER `late_fee`");
                        $pdo->exec("ALTER TABLE `bookings` ADD COLUMN `verification_code_status` ENUM('pending', 'verified', 'expired') NOT NULL DEFAULT 'pending' AFTER `verification_code`");
                        $pdo->exec("ALTER TABLE `bookings` ADD COLUMN `code_verified_at` DATETIME NULL DEFAULT NULL AFTER `verification_code_status`");
                        $pdo->exec("ALTER TABLE `bookings` ADD COLUMN `failed_verification_attempts` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `code_verified_at`");
                        $pdo->exec("ALTER TABLE `bookings` ADD COLUMN `trip_start_datetime` DATETIME NULL DEFAULT NULL AFTER `failed_verification_attempts`");
                        $pdo->exec("ALTER TABLE `bookings` ADD COLUMN `initial_odometer` INT UNSIGNED NULL DEFAULT NULL AFTER `trip_start_datetime`");
                    } catch (Exception $e) {}
                }
            }
        }

        // 3. Check users table status enum
        $usersCheck = $pdo->query("SHOW TABLES LIKE 'users'")->fetch();
        if ($usersCheck) {
            try {
                $pdo->exec("ALTER TABLE `users` MODIFY COLUMN `status` ENUM('pending', 'approved', 'rejected', 'blocked', 'active', 'inactive') NOT NULL DEFAULT 'pending'");
            } catch (Exception $e) {}
        }

        // 4. Check notifications table
        $notifCheck = $pdo->query("SHOW TABLES LIKE 'notifications'")->fetch();
        if (!$notifCheck) {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS `notifications` (
                    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `admin_id` INT UNSIGNED NULL,
                    `user_id` INT UNSIGNED NULL,
                    `message` TEXT NOT NULL,
                    `notification_type` VARCHAR(50) NOT NULL,
                    `is_read` TINYINT(1) NOT NULL DEFAULT 0,
                    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    INDEX (`admin_id`),
                    INDEX (`user_id`),
                    INDEX (`is_read`),
                    CONSTRAINT `fk_notifications_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
        }

        // 5. Check audit_logs table
        $auditCheck = $pdo->query("SHOW TABLES LIKE 'audit_logs'")->fetch();
        if (!$auditCheck) {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS `audit_logs` (
                    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `admin_id` INT UNSIGNED NULL,
                    `action_type` VARCHAR(50) NOT NULL,
                    `target_type` VARCHAR(30) NOT NULL,
                    `target_id` INT UNSIGNED NULL,
                    `details` TEXT NULL,
                    `ip_address` VARCHAR(45) NULL,
                    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    INDEX (`admin_id`),
                    INDEX (`action_type`),
                    INDEX (`target_type`),
                    INDEX (`created_at`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
        }

        // 6. Synchronize ongoing trip / booking statuses for self-drive rentals
        // Note: Chauffeur trips (with_driver = 1) require customer OTP verification code entered by driver
        try {
            $pdo->exec("
                UPDATE bookings 
                SET booking_status = 'ongoing' 
                WHERE booking_status = 'confirmed' 
                  AND with_driver = 0 
                  AND driver_required = 0
                  AND pickup_datetime <= NOW() 
                  AND actual_return_date IS NULL
            ");
        } catch (Exception $e) {}
    } catch (Exception $e) {
        // Safe error logging
        error_log("Schema Compatibility Check Notice: " . $e->getMessage());
    }
}

