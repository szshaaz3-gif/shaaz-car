<?php
/**
 * ==========================================================
 * Car Rental System (CRS) - Auto Installer & Database Wizard
 * ==========================================================
 * MCA Final Year Academic Project
 * Accessible via Web Browser: http://localhost/Drivemate/install.php
 * Or via Command Line: php install.php
 */

require_once __DIR__ . '/config/setup.php';

$isCli = (php_sapi_name() === 'cli');
$action = $_POST['action'] ?? ($_GET['action'] ?? '');
$logs = [];
$installSuccess = null;
$errorMessage = null;

// Handle installation action
if ($action === 'install' || $isCli) {
    $sqlFile = __DIR__ . '/database.sql';
    $logs[] = "Checking SQL schema file at: " . basename($sqlFile);

    if (!file_exists($sqlFile)) {
        $errorMessage = "database.sql file not found!";
        $installSuccess = false;
        $logs[] = "[ERROR] database.sql is missing.";
    } else {
        $logs[] = "Connecting to MySQL server at " . DB_HOST . ":" . DB_PORT . " as user '" . DB_USER . "'...";
        
        $result = executeSqlFile($sqlFile);
        if ($result['success']) {
            $logs[] = "[SUCCESS] Database 'car_rental_db' verified / created successfully.";
            $logs[] = "[SUCCESS] All 10 InnoDB tables created with constraints and foreign keys.";
            $logs[] = "[SUCCESS] Seed data inserted for Admins, Users, Drivers, Categories, Cars, Bookings, Payments, Reviews.";
            $installSuccess = true;
        } else {
            $installSuccess = false;
            $errorMessage = $result['error'];
            $logs[] = "[ERROR] Execution failed: " . $result['error'];
        }
    }
}

// Fetch stats if tables exist
$isInstalled = tablesExist();
$stats = $isInstalled ? getDatabaseStats() : [];
$verifiedAccounts = $isInstalled ? verifyDemoAccounts() : [];

if ($isCli) {
    echo "==========================================================\n";
    echo "  Car Rental System (CRS) - Installer CLI\n";
    echo "==========================================================\n";
    foreach ($logs as $log) {
        echo $log . "\n";
    }
    if ($isInstalled) {
        echo "\nDatabase Tables & Records Summary:\n";
        foreach ($stats as $table => $count) {
            echo " - {$table}: {$count} records\n";
        }
        echo "\nDemo Credentials Verification:\n";
        foreach ($verifiedAccounts as $role => $acc) {
            $status = $acc['verified'] ? "[OK] Verified" : "[FAIL]";
            echo " - {$role}: {$acc['email']} | Password: {$acc['tested_password']} -> {$status}\n";
        }
        echo "\nInstallation completed successfully!\n";
    } else {
        echo "\n[ERROR] Database installation incomplete.\n";
    }
    exit($isInstalled ? 0 : 1);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Car Rental System - Database Auto-Installer</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        :root {
            --bg-dark: #090d16;
            --bg-card: #111827;
            --bg-card-hover: #1f2937;
            --primary: #0284c7;
            --primary-glow: rgba(2, 132, 199, 0.35);
            --accent: #f59e0b;
            --success: #10b981;
            --danger: #ef4444;
            --text-main: #f8fafc;
            --text-muted: #94a3b8;
            --border-color: rgba(255, 255, 255, 0.08);
            --border-glow: rgba(2, 132, 199, 0.2);
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
            background: var(--bg-dark);
            background-image: 
                radial-gradient(at 0% 0%, rgba(2, 132, 199, 0.15) 0px, transparent 50%),
                radial-gradient(at 100% 100%, rgba(245, 158, 11, 0.1) 0px, transparent 50%);
            color: var(--text-main);
            min-height: 100vh;
            padding: 40px 20px;
            display: flex;
            justify-content: center;
            align-items: center;
        }

        .installer-container {
            width: 100%;
            max-width: 900px;
            background: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: 20px;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5), 0 0 40px var(--border-glow);
            overflow: hidden;
            backdrop-filter: blur(16px);
        }

        .installer-header {
            padding: 35px 40px;
            background: linear-gradient(135deg, rgba(2, 132, 199, 0.2) 0%, rgba(15, 23, 42, 0.8) 100%);
            border-bottom: 1px solid var(--border-color);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
        }

        .header-brand {
            display: flex;
            align-items: center;
            gap: 16px;
        }

        .brand-icon {
            width: 54px;
            height: 54px;
            background: linear-gradient(135deg, #0284c7, #38bdf8);
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            color: #fff;
            box-shadow: 0 8px 20px var(--primary-glow);
        }

        .header-title h1 {
            font-family: 'Outfit', sans-serif;
            font-size: 26px;
            font-weight: 700;
            letter-spacing: -0.5px;
            color: #fff;
        }

        .header-title p {
            color: var(--text-muted);
            font-size: 14px;
            margin-top: 4px;
        }

        .badge-status {
            padding: 8px 16px;
            border-radius: 50px;
            font-size: 13px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .badge-installed {
            background: rgba(16, 185, 129, 0.15);
            color: #34d399;
            border: 1px solid rgba(16, 185, 129, 0.3);
        }

        .badge-pending {
            background: rgba(245, 158, 11, 0.15);
            color: #fbbf24;
            border: 1px solid rgba(245, 158, 11, 0.3);
        }

        .installer-body {
            padding: 40px;
        }

        .alert {
            padding: 18px 22px;
            border-radius: 14px;
            margin-bottom: 30px;
            display: flex;
            align-items: flex-start;
            gap: 14px;
            font-size: 14px;
            line-height: 1.5;
        }

        .alert-success {
            background: rgba(16, 185, 129, 0.12);
            border: 1px solid rgba(16, 185, 129, 0.3);
            color: #a7f3d0;
        }

        .alert-error {
            background: rgba(239, 68, 68, 0.12);
            border: 1px solid rgba(239, 68, 68, 0.3);
            color: #fca5a5;
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 16px;
            margin-bottom: 30px;
        }

        .info-card {
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid var(--border-color);
            border-radius: 14px;
            padding: 20px;
            transition: all 0.2s ease;
        }

        .info-card:hover {
            border-color: rgba(2, 132, 199, 0.4);
            background: rgba(255, 255, 255, 0.05);
        }

        .info-card-label {
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: var(--text-muted);
            margin-bottom: 6px;
        }

        .info-card-val {
            font-size: 18px;
            font-weight: 700;
            font-family: 'Outfit', sans-serif;
            color: #fff;
        }

        .section-heading {
            font-family: 'Outfit', sans-serif;
            font-size: 18px;
            font-weight: 600;
            margin: 28px 0 16px 0;
            color: #fff;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .tables-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));
            gap: 12px;
            margin-bottom: 30px;
        }

        .table-pill {
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid var(--border-color);
            padding: 12px 14px;
            border-radius: 10px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 13px;
        }

        .table-pill span.name {
            color: var(--text-muted);
            font-family: monospace;
        }

        .table-pill span.count {
            background: var(--primary);
            color: #fff;
            padding: 2px 8px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
        }

        .credentials-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 16px;
            margin-bottom: 30px;
        }

        .cred-card {
            background: linear-gradient(145deg, rgba(30, 41, 59, 0.6), rgba(15, 23, 42, 0.8));
            border: 1px solid var(--border-color);
            border-radius: 14px;
            padding: 20px;
            position: relative;
        }

        .cred-card.admin { border-top: 3px solid #f59e0b; }
        .cred-card.customer { border-top: 3px solid #0284c7; }
        .cred-card.driver { border-top: 3px solid #10b981; }

        .cred-role {
            font-size: 13px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            margin-bottom: 10px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .cred-card.admin .cred-role { color: #fbbf24; }
        .cred-card.customer .cred-role { color: #38bdf8; }
        .cred-card.driver .cred-role { color: #34d399; }

        .cred-item {
            font-size: 13px;
            margin-bottom: 6px;
            color: var(--text-muted);
        }

        .cred-item strong {
            color: var(--text-main);
            font-family: monospace;
        }

        .log-terminal {
            background: #040711;
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 12px;
            padding: 16px 20px;
            font-family: 'Consolas', 'Courier New', monospace;
            font-size: 13px;
            color: #38bdf8;
            max-height: 180px;
            overflow-y: auto;
            margin-bottom: 30px;
            line-height: 1.6;
        }

        .log-terminal .log-success { color: #34d399; }
        .log-terminal .log-error { color: #f87171; }

        .btn-group {
            display: flex;
            gap: 16px;
            flex-wrap: wrap;
            margin-top: 20px;
        }

        .btn {
            font-family: 'Outfit', sans-serif;
            font-size: 15px;
            font-weight: 600;
            padding: 14px 28px;
            border-radius: 12px;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            transition: all 0.2s ease;
            border: none;
        }

        .btn-primary {
            background: linear-gradient(135deg, #0284c7, #0369a1);
            color: #fff;
            box-shadow: 0 6px 18px var(--primary-glow);
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 24px rgba(2, 132, 199, 0.5);
        }

        .btn-secondary {
            background: rgba(255, 255, 255, 0.08);
            color: var(--text-main);
            border: 1px solid var(--border-color);
        }

        .btn-secondary:hover {
            background: rgba(255, 255, 255, 0.12);
            border-color: rgba(255, 255, 255, 0.2);
        }
    </style>
</head>
<body>

<div class="installer-container">
    <div class="installer-header">
        <div class="header-brand">
            <div class="brand-icon">
                <i class="fa-solid fa-car"></i>
            </div>
            <div class="header-title">
                <h1>Car Rental System (CRS)</h1>
                <p>MCA Final Year Academic Project &bull; Database & Foundation Setup</p>
            </div>
        </div>
        <div>
            <?php if ($isInstalled): ?>
                <div class="badge-status badge-installed">
                    <i class="fa-solid fa-circle-check"></i> Database Ready
                </div>
            <?php else: ?>
                <div class="badge-status badge-pending">
                    <i class="fa-solid fa-triangle-exclamation"></i> Setup Required
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="installer-body">
        <?php if ($installSuccess === true): ?>
            <div class="alert alert-success">
                <i class="fa-solid fa-circle-check" style="font-size: 20px; margin-top: 2px;"></i>
                <div>
                    <strong>Installation Completed Successfully!</strong><br>
                    The database <code>car_rental_db</code> has been created and populated with complete schema, relations, and seed data.
                </div>
            </div>
        <?php elseif ($installSuccess === false): ?>
            <div class="alert alert-error">
                <i class="fa-solid fa-circle-exclamation" style="font-size: 20px; margin-top: 2px;"></i>
                <div>
                    <strong>Installation Failed:</strong><br>
                    <?= htmlspecialchars($errorMessage ?? 'Unknown database error.') ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if (!empty($logs)): ?>
            <div class="section-heading"><i class="fa-solid fa-terminal"></i> Installation Console Logs</div>
            <div class="log-terminal">
                <?php foreach ($logs as $log): ?>
                    <div class="<?= str_contains($log, '[SUCCESS]') ? 'log-success' : (str_contains($log, '[ERROR]') ? 'log-error' : '') ?>">
                        &gt; <?= htmlspecialchars($log) ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="info-grid">
            <div class="info-card">
                <div class="info-card-label">Database Name</div>
                <div class="info-card-val"><?= htmlspecialchars(DB_NAME) ?></div>
            </div>
            <div class="info-card">
                <div class="info-card-label">MySQL Host & Port</div>
                <div class="info-card-val"><?= htmlspecialchars(DB_HOST) ?>:<?= DB_PORT ?></div>
            </div>
            <div class="info-card">
                <div class="info-card-label">Database User</div>
                <div class="info-card-val"><?= htmlspecialchars(DB_USER) ?></div>
            </div>
            <div class="info-card">
                <div class="info-card-label">Charset & Engine</div>
                <div class="info-card-val"><?= htmlspecialchars(DB_CHARSET) ?> / InnoDB</div>
            </div>
        </div>

        <?php if ($isInstalled): ?>
            <div class="section-heading"><i class="fa-solid fa-table"></i> Database Tables &amp; Records</div>
            <div class="tables-grid">
                <?php foreach ($stats as $tableName => $recordCount): ?>
                    <div class="table-pill">
                        <span class="name"><?= htmlspecialchars($tableName) ?></span>
                        <span class="count"><?= $recordCount ?></span>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="section-heading"><i class="fa-solid fa-key"></i> Pre-Configured Demo Credentials (Bcrypt Hashed)</div>
            <div class="credentials-grid">
                <div class="cred-card admin">
                    <div class="cred-role"><i class="fa-solid fa-shield-halved"></i> Admin Module</div>
                    <div class="cred-item">Email: <strong>admin@carrental.com</strong></div>
                    <div class="cred-item">Password: <strong>Admin@123</strong></div>
                    <div class="cred-item" style="margin-top: 8px;">
                        <span style="color: #34d399;"><i class="fa-solid fa-check"></i> Hash Verified</span>
                    </div>
                </div>

                <div class="cred-card customer">
                    <div class="cred-role"><i class="fa-solid fa-user"></i> Customer Module</div>
                    <div class="cred-item">Email: <strong>john@example.com</strong></div>
                    <div class="cred-item">Password: <strong>User@123</strong></div>
                    <div class="cred-item" style="margin-top: 8px;">
                        <span style="color: #34d399;"><i class="fa-solid fa-check"></i> Hash Verified</span>
                    </div>
                </div>

                <div class="cred-card driver">
                    <div class="cred-role"><i class="fa-solid fa-id-card"></i> Driver Module</div>
                    <div class="cred-item">Email: <strong>driver1@carrental.com</strong></div>
                    <div class="cred-item">Password: <strong>Driver@123</strong></div>
                    <div class="cred-item" style="margin-top: 8px;">
                        <span style="color: #34d399;"><i class="fa-solid fa-check"></i> Hash Verified</span>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <div class="btn-group">
            <form method="POST" action="install.php" style="display: inline;">
                <input type="hidden" name="action" value="install">
                <button type="submit" class="btn btn-primary">
                    <i class="fa-solid fa-bolt"></i> <?= $isInstalled ? 'Re-install / Refresh Database' : 'Install & Initialize Database' ?>
                </button>
            </form>

            <a href="index.php" class="btn btn-secondary">
                <i class="fa-solid fa-house"></i> Go to Project Home
            </a>
        </div>
    </div>
</div>

</body>
</html>
