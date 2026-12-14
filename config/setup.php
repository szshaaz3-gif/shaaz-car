<?php
/**
 * ==========================================================
 * Car Rental System (CRS) - Database Setup & Installer Helpers
 * ==========================================================
 */

require_once __DIR__ . '/database.php';

/**
 * Checks if the target database exists on MySQL server.
 *
 * @return bool
 */
function databaseExists(): bool {
    try {
        $pdo = getDBConnection(false);
        $stmt = $pdo->prepare("SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = :dbname");
        $stmt->execute(['dbname' => DB_NAME]);
        return (bool)$stmt->fetch();
    } catch (Exception $e) {
        return false;
    }
}

/**
 * Checks if required core tables exist in the database.
 *
 * @return bool
 */
function tablesExist(): bool {
    if (!databaseExists()) {
        return false;
    }

    try {
        $pdo = getDBConnection(true);
        $stmt = $pdo->query("SHOW TABLES LIKE 'admins'");
        return (bool)$stmt->fetch();
    } catch (Exception $e) {
        return false;
    }
}

/**
 * Parses and executes an SQL file using PDO.
 *
 * @param string $filepath
 * @return array ['success' => bool, 'executed_queries' => int, 'error' => ?string]
 */
function executeSqlFile(string $filepath): array {
    if (!file_exists($filepath)) {
        return ['success' => false, 'executed_queries' => 0, 'error' => "SQL file not found at: {$filepath}"];
    }

    try {
        // Connect to server root first (in case database needs creation)
        $pdo = getDBConnection(false);

        $sqlContent = file_get_contents($filepath);
        if ($sqlContent === false) {
            return ['success' => false, 'executed_queries' => 0, 'error' => 'Unable to read SQL file content.'];
        }

        // Execute SQL script
        $pdo->exec($sqlContent);

        return [
            'success' => true,
            'executed_queries' => 1,
            'error' => null
        ];
    } catch (PDOException $e) {
        return [
            'success' => false,
            'executed_queries' => 0,
            'error' => $e->getMessage()
        ];
    }
}

/**
 * Retrieves summary statistics from database tables.
 *
 * @return array
 */
function getDatabaseStats(): array {
    if (!tablesExist()) {
        return [];
    }

    try {
        $pdo = getDBConnection(true);
        $stats = [];
        $tables = ['admins', 'users', 'drivers', 'categories', 'cars', 'bookings', 'trips', 'payments', 'reviews', 'contact_messages', 'notifications'];

        foreach ($tables as $table) {
            $stmt = $pdo->query("SELECT COUNT(*) AS total FROM `{$table}`");
            $row = $stmt->fetch();
            $stats[$table] = (int)($row['total'] ?? 0);
        }

        return $stats;
    } catch (Exception $e) {
        return [];
    }
}

/**
 * Verifies demo user credentials against database password_hash.
 *
 * @return array
 */
function verifyDemoAccounts(): array {
    if (!tablesExist()) {
        return [];
    }

    try {
        $pdo = getDBConnection(true);
        $results = [];

        // Check Admin
        $stmt = $pdo->prepare("SELECT email, password_hash FROM admins WHERE email = 'admin@carrental.com'");
        $stmt->execute();
        $admin = $stmt->fetch();
        $results['Admin'] = [
            'email' => 'admin@carrental.com',
            'tested_password' => 'Admin@123',
            'verified' => $admin && password_verify('Admin@123', $admin['password_hash'])
        ];

        // Check Customer
        $stmt = $pdo->prepare("SELECT email, password_hash FROM users WHERE email = 'john@example.com'");
        $stmt->execute();
        $user = $stmt->fetch();
        $results['Customer'] = [
            'email' => 'john@example.com',
            'tested_password' => 'User@123',
            'verified' => $user && password_verify('User@123', $user['password_hash'])
        ];

        // Check Driver
        $stmt = $pdo->prepare("SELECT email, password_hash FROM drivers WHERE email = 'driver1@carrental.com'");
        $stmt->execute();
        $driver = $stmt->fetch();
        $results['Driver'] = [
            'email' => 'driver1@carrental.com',
            'tested_password' => 'Driver@123',
            'verified' => $driver && password_verify('Driver@123', $driver['password_hash'])
        ];

        return $results;
    } catch (Exception $e) {
        return [];
    }
}
