-- ==========================================================
-- Car Rental System (CRS) - Database Schema & Seed Data
-- MCA Final Year Academic Project
-- Target Database: car_rental_db
-- ==========================================================

CREATE DATABASE IF NOT EXISTS `car_rental_db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `car_rental_db`;

-- Disable Foreign Key checks during schema generation
SET FOREIGN_KEY_CHECKS = 0;

-- --------------------------------------------------------
-- 1. Table: admins
-- --------------------------------------------------------
DROP TABLE IF EXISTS `admins`;
CREATE TABLE `admins` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(50) NOT NULL UNIQUE,
    `email` VARCHAR(100) NOT NULL UNIQUE,
    `password_hash` VARCHAR(255) NOT NULL,
    `role` VARCHAR(30) NOT NULL DEFAULT 'superadmin',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 2. Table: users (Customers)
-- --------------------------------------------------------
DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(100) NOT NULL UNIQUE,
    `phone` VARCHAR(20) NOT NULL,
    `address` TEXT NULL,
    `driving_license_no` VARCHAR(50) NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `status` ENUM('pending', 'approved', 'rejected', 'blocked', 'active', 'inactive') NOT NULL DEFAULT 'pending',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 3. Table: drivers
-- --------------------------------------------------------
DROP TABLE IF EXISTS `drivers`;
CREATE TABLE `drivers` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(100) NOT NULL UNIQUE,
    `phone` VARCHAR(20) NOT NULL,
    `license_no` VARCHAR(50) NOT NULL UNIQUE,
    `experience_years` INT UNSIGNED NOT NULL DEFAULT 1,
    `status` ENUM('available', 'on_trip', 'off_duty', 'pending_approval', 'rejected') NOT NULL DEFAULT 'pending_approval',
    `password_hash` VARCHAR(255) NOT NULL,
    `rating` DECIMAL(3, 2) NOT NULL DEFAULT 5.00,
    `avatar` VARCHAR(255) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 4. Table: categories
-- --------------------------------------------------------
DROP TABLE IF EXISTS `categories`;
CREATE TABLE `categories` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(50) NOT NULL UNIQUE,
    `icon` VARCHAR(50) NULL,
    `description` TEXT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 5. Table: cars
-- --------------------------------------------------------
DROP TABLE IF EXISTS `cars`;
CREATE TABLE `cars` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `category_id` INT UNSIGNED NOT NULL,
    `name` VARCHAR(100) NOT NULL,
    `brand` VARCHAR(50) NOT NULL,
    `model_year` INT UNSIGNED NOT NULL,
    `license_plate` VARCHAR(30) NOT NULL UNIQUE,
    `rc_number` VARCHAR(100) NOT NULL UNIQUE,
    `insurance_no` VARCHAR(100) NOT NULL,
    `insurance_company` VARCHAR(100) NULL,
    `insurance_expiry_date` DATE NULL,
    `pollution_certificate_no` VARCHAR(100) NOT NULL,
    `puc_expiry_date` DATE NULL,
    `daily_rate` DECIMAL(10, 2) NOT NULL,
    `hourly_rate` DECIMAL(10, 2) NOT NULL,
    `seating_capacity` INT UNSIGNED NOT NULL DEFAULT 4,
    `fuel_type` ENUM('Petrol', 'Diesel', 'Electric', 'Hybrid') NOT NULL DEFAULT 'Petrol',
    `transmission` ENUM('Automatic', 'Manual') NOT NULL DEFAULT 'Automatic',
    `mileage` VARCHAR(30) NULL,
    `engine_capacity` VARCHAR(100) NULL,
    `features_json` JSON NULL,
    `stock_quantity` INT UNSIGNED NOT NULL DEFAULT 5,
    `status` ENUM('available', 'rented', 'maintenance') NOT NULL DEFAULT 'available',
    `main_image` VARCHAR(255) NULL,
    `gallery_json` JSON NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_cars_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 6. Table: bookings
-- --------------------------------------------------------
DROP TABLE IF EXISTS `bookings`;
CREATE TABLE `bookings` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `booking_code` VARCHAR(20) NOT NULL UNIQUE,
    `user_id` INT UNSIGNED NOT NULL,
    `car_id` INT UNSIGNED NOT NULL,
    `driver_id` INT UNSIGNED NULL,
    `pickup_datetime` DATETIME NOT NULL,
    `return_datetime` DATETIME NOT NULL,
    `actual_return_date` DATETIME NULL DEFAULT NULL,
    `pickup_location` VARCHAR(255) NOT NULL,
    `return_location` VARCHAR(255) NOT NULL,
    `with_driver` TINYINT(1) NOT NULL DEFAULT 0,
    `driver_required` TINYINT(1) NOT NULL DEFAULT 0,
    `total_days` INT UNSIGNED NOT NULL DEFAULT 1,
    `daily_rate` DECIMAL(10, 2) NOT NULL,
    `add_ons_cost` DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    `total_amount` DECIMAL(10, 2) NOT NULL,
    `late_fee` DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    `verification_code` VARCHAR(10) NULL DEFAULT NULL,
    `verification_code_status` ENUM('pending', 'verified', 'expired') NOT NULL DEFAULT 'pending',
    `code_verified_at` DATETIME NULL DEFAULT NULL,
    `failed_verification_attempts` INT UNSIGNED NOT NULL DEFAULT 0,
    `trip_start_datetime` DATETIME NULL DEFAULT NULL,
    `initial_odometer` INT UNSIGNED NULL DEFAULT NULL,
    `booking_status` ENUM('pending', 'confirmed', 'ongoing', 'completed', 'cancelled', 'returned') NOT NULL DEFAULT 'pending',
    `payment_status` ENUM('pending', 'paid', 'refunded') NOT NULL DEFAULT 'pending',
    `cancellation_reason` TEXT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_bookings_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_bookings_car` FOREIGN KEY (`car_id`) REFERENCES `cars` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_bookings_driver` FOREIGN KEY (`driver_id`) REFERENCES `drivers` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 7. Table: trips
-- --------------------------------------------------------
DROP TABLE IF EXISTS `trips`;
CREATE TABLE `trips` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `booking_id` INT UNSIGNED NOT NULL UNIQUE,
    `driver_id` INT UNSIGNED NOT NULL,
    `trip_status` ENUM('assigned', 'accepted', 'ongoing', 'completed', 'declined') NOT NULL DEFAULT 'assigned',
    `start_odometer` INT UNSIGNED NULL,
    `end_odometer` INT UNSIGNED NULL,
    `start_time` DATETIME NULL,
    `end_time` DATETIME NULL,
    `trip_notes` TEXT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_trips_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_trips_driver` FOREIGN KEY (`driver_id`) REFERENCES `drivers` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 8. Table: payments
-- --------------------------------------------------------
DROP TABLE IF EXISTS `payments`;
CREATE TABLE `payments` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `booking_id` INT UNSIGNED NOT NULL,
    `transaction_id` VARCHAR(50) NOT NULL UNIQUE,
    `payment_method` ENUM('credit_card', 'debit_card', 'upi', 'net_banking', 'cash') NOT NULL DEFAULT 'credit_card',
    `amount` DECIMAL(10, 2) NOT NULL,
    `payment_status` ENUM('pending', 'paid', 'refunded') NOT NULL DEFAULT 'paid',
    `payment_date` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_payments_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 9. Table: reviews
-- --------------------------------------------------------
DROP TABLE IF EXISTS `reviews`;
CREATE TABLE `reviews` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `car_id` INT UNSIGNED NOT NULL,
    `booking_id` INT UNSIGNED NULL,
    `rating` TINYINT UNSIGNED NOT NULL CHECK (`rating` BETWEEN 1 AND 5),
    `comment` TEXT NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_reviews_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_reviews_car` FOREIGN KEY (`car_id`) REFERENCES `cars` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_reviews_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 10. Table: contact_messages
-- --------------------------------------------------------
DROP TABLE IF EXISTS `contact_messages`;
CREATE TABLE `contact_messages` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(100) NOT NULL,
    `phone` VARCHAR(20) NULL,
    `subject` VARCHAR(150) NOT NULL,
    `message` TEXT NOT NULL,
    `status` ENUM('unread', 'read', 'resolved') NOT NULL DEFAULT 'unread',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 11. Table: notifications
-- --------------------------------------------------------
DROP TABLE IF EXISTS `notifications`;
CREATE TABLE `notifications` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 12. Table: audit_logs
-- --------------------------------------------------------
DROP TABLE IF EXISTS `audit_logs`;
CREATE TABLE `audit_logs` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Re-enable Foreign Key checks
SET FOREIGN_KEY_CHECKS = 1;

-- ==========================================================
-- SEED / DEMO DATA POPULATION
-- ==========================================================

-- 1. Admin Seed Data
-- Credentials: admin@carrental.com / Admin@123
INSERT INTO `admins` (`id`, `username`, `email`, `password_hash`, `role`) VALUES
(1, 'admin', 'admin@carrental.com', '$2y$10$5tt/PKTWrNJWWMOtnGnxTuQbcA9aKOPdXNI.xweNetY5iKMz6CDn2', 'superadmin');

-- 2. Customer Seed Data
-- Credentials: john@example.com / User@123 (Approved demo customer)
INSERT INTO `users` (`id`, `name`, `email`, `phone`, `address`, `driving_license_no`, `password_hash`, `status`) VALUES
(1, 'John Doe', 'john@example.com', '+919876543210', '124 MG Road, Bangalore, Karnataka', 'KL01-2024-1234567', '$2y$10$cbPyLMzjY9LerRt9H7Okr.D03/vQ3L9/Vw1FRsx38ZXY9AP2x.OSa', 'approved'),
(2, 'Sarah Jenkins', 'sarah@example.com', '+919845123456', '45 Park Avenue, Mumbai, Maharashtra', 'MH02-2023-7654321', '$2y$10$cbPyLMzjY9LerRt9H7Okr.D03/vQ3L9/Vw1FRsx38ZXY9AP2x.OSa', 'approved');

-- 3. Drivers Seed Data
-- Credentials: driver1@carrental.com / Driver@123
-- Credentials: driver2@carrental.com / Driver@123
INSERT INTO `drivers` (`id`, `name`, `email`, `phone`, `license_no`, `experience_years`, `status`, `password_hash`, `rating`, `avatar`) VALUES
(1, 'Rajesh Kumar', 'driver1@carrental.com', '+919811223344', 'DL04-2022-5566778', 6, 'available', '$2y$10$tsradms1.JXP.oyfdZYq..N9ggx36hyaycdeM7Gw.quGC5QUsEHDi', 4.90, 'assets/images/drivers/driver1.jpg'),
(2, 'Amit Sharma', 'driver2@carrental.com', '+919822334455', 'KA03-2021-9988112', 8, 'available', '$2y$10$tsradms1.JXP.oyfdZYq..N9ggx36hyaycdeM7Gw.quGC5QUsEHDi', 4.85, 'assets/images/drivers/driver2.jpg');

-- 4. Vehicle Categories (6 categories)
INSERT INTO `categories` (`id`, `name`, `icon`, `description`) VALUES
(1, 'SUV', 'fa-truck-monster', 'Spacious and rugged sports utility vehicles suitable for all terrain and family trips.'),
(2, 'Sedan', 'fa-car-side', 'Comfortable, sleek, and fuel-efficient luxury sedans for business and city travel.'),
(3, 'Luxury', 'fa-gem', 'High-end exotic vehicles delivering superior comfort, technology, and status.'),
(4, 'Hatchback', 'fa-car', 'Compact, nimble, and economical cars perfect for urban commute and tight parking.'),
(5, 'Electric', 'fa-bolt', 'Eco-friendly and silent electric vehicles offering state-of-the-art tech and low emissions.'),
(6, 'Convertible', 'fa-wind', 'Stylish open-top sports convertibles designed for exhilarating scenic journeys.');

-- 5. Cars Fleet (8+ vehicles with valid RC, Insurance, and Pollution Certificate Numbers)
INSERT INTO `cars` (`id`, `category_id`, `name`, `brand`, `model_year`, `license_plate`, `rc_number`, `insurance_no`, `insurance_company`, `insurance_expiry_date`, `pollution_certificate_no`, `puc_expiry_date`, `daily_rate`, `hourly_rate`, `seating_capacity`, `fuel_type`, `transmission`, `mileage`, `features_json`, `stock_quantity`, `status`, `main_image`, `gallery_json`) VALUES
(1, 1, 'Fortuner Legender', 'Toyota', 2024, 'KA-01-MJ-4040', 'KA01MJ4040', 'INS-HDFC-992014', 'HDFC ERGO', '2027-08-15', 'PUCKA20268801', '2027-04-10', 4500.00, 350.00, 7, 'Diesel', 'Automatic', '12 km/l', '["4x4 Drive", "Panoramic Sunroof", "Ventilated Seats", "Cruise Control", "Apple CarPlay", "7 Airbags"]', 5, 'available', 'assets/images/cars/fortuner.jpg', '["assets/images/cars/fortuner_1.jpg", "assets/images/cars/fortuner_2.jpg"]'),
(2, 2, 'City ZX', 'Honda', 2023, 'KA-03-AB-1234', 'KA03AB1234', 'INS-ICICI-881923', 'ICICI Lombard', '2027-06-20', 'PUCKA20268802', '2027-03-15', 2200.00, 180.00, 5, 'Petrol', 'Automatic', '18 km/l', '["Sunroof", "LaneWatch Camera", "Wireless Charging", "Touchscreen Audio", "Rear AC Vents"]', 4, 'available', 'assets/images/cars/city.jpg', '["assets/images/cars/city_1.jpg", "assets/images/cars/city_2.jpg"]'),
(3, 3, '5 Series 530d M Sport', 'BMW', 2024, 'KA-05-LUX-5555', 'KA05LU5555', 'INS-BAJAJ-772109', 'Bajaj Allianz', '2027-11-05', 'PUCKA20268803', '2027-05-20', 9500.00, 750.00, 5, 'Diesel', 'Automatic', '15 km/l', '["M Sport Aerodynamics", "Harman Kardon Audio", "Head-up Display", "Ambient Lighting", "Gesture Control"]', 3, 'available', 'assets/images/cars/bmw5.jpg', '["assets/images/cars/bmw5_1.jpg", "assets/images/cars/bmw5_2.jpg"]'),
(4, 3, 'C-Class C300d', 'Mercedes-Benz', 2024, 'KA-04-MB-0007', 'KA04MB0007', 'INS-TATA-661028', 'Tata AIG', '2027-09-12', 'PUCKA20268804', '2027-06-30', 10500.00, 800.00, 5, 'Diesel', 'Automatic', '16 km/l', '["Burmester 3D Surround", "Digital Light", "Active Parking Assist", "Panoramic Glass Roof"]', 3, 'available', 'assets/images/cars/mercedes_c.jpg', '["assets/images/cars/mercedes_c1.jpg"]'),
(5, 5, 'Model 3 Long Range', 'Tesla', 2024, 'KA-02-EV-9999', 'KA02EV9999', 'INS-CHOLA-551093', 'Cholamandalam MS', '2027-10-18', 'PUCKA20268805', '2027-07-22', 8000.00, 600.00, 5, 'Electric', 'Automatic', '550 km range', '["Autopilot", "15-inch Touchscreen", "Glass Roof", "Heated Seats", "Premium Sound"]', 5, 'available', 'assets/images/cars/tesla3.jpg', '["assets/images/cars/tesla3_1.jpg"]'),
(6, 1, 'Creta SX (O)', 'Hyundai', 2024, 'KA-01-CR-8822', 'KA01CR8822', 'INS-SBI-441029', 'SBI General', '2027-04-25', 'PUCKA20268806', '2027-02-14', 2800.00, 220.00, 5, 'Petrol', 'Automatic', '17 km/l', '["Bose Premium Sound", "Voice-Enabled Sunroof", "Air Purifier", "Tire Pressure Monitor"]', 6, 'available', 'assets/images/cars/creta.jpg', '["assets/images/cars/creta_1.jpg"]'),
(7, 4, 'Swift ZXi Plus', 'Maruti Suzuki', 2023, 'KA-02-SW-3412', 'KA02SW3412', 'INS-RELIANCE-331048', 'Reliance General', '2027-05-30', 'PUCKA20268807', '2027-03-01', 1500.00, 120.00, 5, 'Petrol', 'Manual', '22 km/l', '["SmartPlay Touchscreen", "Keyless Entry", "Rear Parking Camera", "Dual Front Airbags"]', 8, 'available', 'assets/images/cars/swift.jpg', '["assets/images/cars/swift_1.jpg"]'),
(8, 6, 'Mustang GT Fastback', 'Ford', 2023, 'KA-05-GT-1969', 'KA05GT1969', 'INS-IFFCO-221084', 'IFFCO Tokio', '2027-12-01', 'PUCKA20268808', '2027-08-19', 14000.00, 1100.00, 4, 'Petrol', 'Automatic', '8 km/l', '["5.0L V8 Engine", "Brembo Brakes", "Selectable Drive Modes", "Bang & Olufsen Audio"]', 2, 'available', 'assets/images/cars/mustang.jpg', '["assets/images/cars/mustang_1.jpg"]');

-- 6. Sample Booking
INSERT INTO `bookings` (`id`, `booking_code`, `user_id`, `car_id`, `driver_id`, `pickup_datetime`, `return_datetime`, `actual_return_date`, `pickup_location`, `return_location`, `with_driver`, `driver_required`, `total_days`, `daily_rate`, `add_ons_cost`, `total_amount`, `booking_status`, `payment_status`, `cancellation_reason`) VALUES
(1, 'CRS-2026-001', 1, 1, 1, '2026-08-25 09:00:00', '2026-08-27 18:00:00', '2026-08-27 17:45:00', 'Kempegowda International Airport, Bangalore', 'MG Road, Bangalore', 1, 1, 2, 4500.00, 1000.00, 10000.00, 'completed', 'paid', NULL);

-- 7. Sample Trip for Driver
INSERT INTO `trips` (`id`, `booking_id`, `driver_id`, `trip_status`, `start_odometer`, `end_odometer`, `start_time`, `end_time`, `trip_notes`) VALUES
(1, 1, 1, 'completed', 45200, 45450, '2026-08-25 09:00:00', '2026-08-27 17:45:00', 'VIP Guest airport pickup executed successfully. Vehicle returned in pristine condition.');

-- 8. Sample Payment
INSERT INTO `payments` (`id`, `booking_id`, `transaction_id`, `payment_method`, `amount`, `payment_status`, `payment_date`) VALUES
(1, 1, 'TXN_CRS_987654321', 'upi', 10000.00, 'paid', '2026-08-19 11:00:00');

-- 9. Sample Review
INSERT INTO `reviews` (`id`, `user_id`, `car_id`, `booking_id`, `rating`, `comment`) VALUES
(1, 1, 1, 1, 5, 'The Toyota Fortuner Legender was in pristine condition! Chauffeur Rajesh was polite and punctual. Highly recommended service.');

-- 10. Sample Contact Message
INSERT INTO `contact_messages` (`id`, `name`, `email`, `phone`, `subject`, `message`, `status`) VALUES
(1, 'Vikram Mehta', 'vikram@example.com', '+919988776655', 'Corporate Fleet Booking Inquiry', 'Hello, we would like to rent 3 luxury sedans for our annual corporate executive summit next month. Please share corporate rate card.', 'unread');

-- 11. Sample Notification
INSERT INTO `notifications` (`id`, `admin_id`, `user_id`, `message`, `notification_type`, `is_read`, `created_at`) VALUES
(1, NULL, 1, 'Welcome to Drivemate! Your customer registration has been verified & approved.', 'account_approved', 0, NOW());

-- 12. Sample Audit Log
INSERT INTO `audit_logs` (`id`, `admin_id`, `action_type`, `target_type`, `target_id`, `details`, `ip_address`, `created_at`) VALUES
(1, 1, 'customer_approved', 'user', 1, 'Customer John Doe (john@example.com) identity and driving license verified.', '127.0.0.1', NOW());
