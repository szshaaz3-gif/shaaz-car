<?php
/**
 * ==========================================================
 * Drivemate – Car Rental System (CRS)
 * About Drivemate & System Architecture (Phase 3)
 * ==========================================================

 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$pageTitle = "About Drivemate – System Purpose & Architecture";
include __DIR__ . '/includes/header.php';
?>

<div class="dashboard-header" style="margin-bottom: 30px;">
    <div class="dashboard-title">
        <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 6px;">
        </div>
        <h1>About Drivemate</h1>
        <p>A computerized automotive rental platform developed to automate traditional car rental workflows and eliminate paperwork.</p>
    </div>
</div>

<!-- Project Overview -->
<div class="glass-card" style="margin-bottom: 35px; line-height: 1.8;">
    <h2 style="font-size: 24px; margin-bottom: 16px; color: #fff; display: flex; align-items: center; gap: 10px;">
        <i class="fa-solid fa-car-side" style="color: var(--primary);"></i> System Purpose &amp; Motivation
    </h2>
    <p style="color: var(--text-secondary); font-size: 15px; margin-bottom: 16px;">
        The <strong>Drivemate Car Rental System (CRS)</strong> is a computerized web platform developed to automate manual car rental operations and provide a centralized, reliable, and error-free rental environment. Traditional car rental agencies rely heavily on manual ledger entries, physical contracts, and telephone-based driver assignments, which often lead to scheduling conflicts, billing inaccuracies, and slow customer service.
    </p>
    <p style="color: var(--text-secondary); font-size: 15px; margin-bottom: 16px;">
        <strong>Drivemate</strong> overcomes these challenges by centralizing vehicle fleets, customer profiles, reservation calendars, and chauffeur rosters into a single secure relational database (`car_rental_db`). The system provides real-time vehicle availability tracking, automated multi-tier tariff calculations, and structured workflows for administrators, customers, and drivers.
    </p>
    <p style="color: var(--text-secondary); font-size: 15px; margin: 0;">
        Overall, the system improves operational efficiency, enhances data integrity, and delivers a transparent and user-friendly experience for customers seeking both self-drive and chauffeur-driven vehicle rentals.
    </p>
</div>

<!-- System Functional Modules Grid -->
<div style="margin-bottom: 40px;">
    <div style="text-align: center; margin-bottom: 30px;">
        <div style="color: var(--primary); font-weight: 700; font-size: 13px; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 6px;">
            System Functional Modules
        </div>
        <h2 style="font-size: 28px;">Core Capabilities &amp; Workflows</h2>
    </div>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 24px;">
        <!-- 1. Customer Self-Service -->
        <div class="glass-card">
            <div style="width: 48px; height: 48px; border-radius: 12px; background: rgba(2, 132, 199, 0.15); color: #38bdf8; display: flex; align-items: center; justify-content: center; font-size: 22px; margin-bottom: 16px;">
                <i class="fa-solid fa-user"></i>
            </div>
            <h3 style="font-size: 18px; margin-bottom: 10px;">1. Customer Self-Service</h3>
            <p style="color: var(--text-secondary); font-size: 14px; line-height: 1.6;">
                Enables customers to register, verify their driving licenses, search the fleet by brand or category, compare hourly and daily tariffs, choose self-drive or chauffeur options, and download printable tax invoices.
            </p>
        </div>

        <!-- 2. Vehicle Catalog & Inventory -->
        <div class="glass-card">
            <div style="width: 48px; height: 48px; border-radius: 12px; background: rgba(16, 185, 129, 0.15); color: #34d399; display: flex; align-items: center; justify-content: center; font-size: 22px; margin-bottom: 16px;">
                <i class="fa-solid fa-car"></i>
            </div>
            <h3 style="font-size: 18px; margin-bottom: 10px;">2. Vehicle Fleet &amp; Specifications</h3>
            <p style="color: var(--text-secondary); font-size: 14px; line-height: 1.6;">
                Comprehensive inventory catalog supporting multi-criteria filtering (fuel, transmission, capacity, price range), technical specifications, decoded JSON equipment features, and real-time status management (Available, Rented, Maintenance).
            </p>
        </div>

        <!-- 3. Driver Management & Trip Execution -->
        <div class="glass-card">
            <div style="width: 48px; height: 48px; border-radius: 12px; background: rgba(245, 158, 11, 0.15); color: #fbbf24; display: flex; align-items: center; justify-content: center; font-size: 22px; margin-bottom: 16px;">
                <i class="fa-solid fa-id-card"></i>
            </div>
            <h3 style="font-size: 18px; margin-bottom: 10px;">3. Driver Workstation</h3>
            <p style="color: var(--text-secondary); font-size: 14px; line-height: 1.6;">
                Dedicated portal for professional chauffeurs to receive assigned trip itineraries, accept or decline rides, log starting and ending odometer meter readings, and view passenger performance ratings.
            </p>
        </div>

        <!-- 4. Administrator Control Center -->
        <div class="glass-card">
            <div style="width: 48px; height: 48px; border-radius: 12px; background: rgba(168, 85, 247, 0.15); color: #c084fc; display: flex; align-items: center; justify-content: center; font-size: 22px; margin-bottom: 16px;">
                <i class="fa-solid fa-shield-halved"></i>
            </div>
            <h3 style="font-size: 18px; margin-bottom: 10px;">4. Administrator Control</h3>
            <p style="color: var(--text-secondary); font-size: 14px; line-height: 1.6;">
                Central command center offering complete administrative oversight of vehicle models, categories, user directory, driver rosters, booking approval, driver assignment, and financial revenue tracking.
            </p>
        </div>

        <!-- 5. Multi-Tier Pricing & Billing -->
        <div class="glass-card">
            <div style="width: 48px; height: 48px; border-radius: 12px; background: rgba(239, 68, 68, 0.15); color: #f87171; display: flex; align-items: center; justify-content: center; font-size: 22px; margin-bottom: 16px;">
                <i class="fa-solid fa-calculator"></i>
            </div>
            <h3 style="font-size: 18px; margin-bottom: 10px;">5. Multi-Tier Pricing Engine</h3>
            <p style="color: var(--text-secondary); font-size: 14px; line-height: 1.6;">
                Dynamic rate calculation engine supporting hourly rates, daily tariffs, discounted weekly packages (15% off), and monthly long-term rentals (30% off) with automated GST and add-on cost breakdown.
            </p>
        </div>

        <!-- 6. Security & Data Integrity -->
        <div class="glass-card">
            <div style="width: 48px; height: 48px; border-radius: 12px; background: rgba(2, 132, 199, 0.15); color: #38bdf8; display: flex; align-items: center; justify-content: center; font-size: 22px; margin-bottom: 16px;">
                <i class="fa-solid fa-lock"></i>
            </div>
            <h3 style="font-size: 18px; margin-bottom: 10px;">6. Enterprise Security</h3>
            <p style="color: var(--text-secondary); font-size: 14px; line-height: 1.6;">
                Engineered following secure coding standards including PDO prepared statements, native Bcrypt password hashing (`password_hash`), session fixation countermeasures, CSRF validation tokens, and strict role guards.
            </p>
        </div>
    </div>
</div>


<?php include __DIR__ . '/includes/footer.php'; ?>
