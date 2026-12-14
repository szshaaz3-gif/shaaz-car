<?php
/**
 * ==========================================================
 * Car Rental System (CRS) - Printable Tax Invoice & Receipt
 * ==========================================================
 * Strict Receipt Generation Rule:
 * - Official "TAX INVOICE & RECEIPT" generated only when payment status = 'paid' (Success).
 * - When payment is pending (e.g. Cash on Pickup), a "BOOKING CONFIRMATION & PICKUP VOUCHER" is rendered instead.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

// Allow both Customer and Admin roles to access invoice
if (!isLoggedIn()) {
    redirect(url('login.php'), 'Please log in to view the tax invoice.', 'warning');
}

$userRole = getLoggedInRole();
if (!in_array($userRole, ['admin', 'customer'])) {
    redirect(url('login.php'), 'Access denied. Authorized roles only.', 'danger');
}

$isAdmin = ($userRole === 'admin');
$userId = getLoggedInId();
$bookingId = (int)get('booking_id', 0);
$backUrl = $isAdmin ? url('admin/bookings.php') : url('customer/bookings.php');
$backLabel = $isAdmin ? 'Back to Manage Bookings' : 'Back to My Bookings';

if ($bookingId <= 0) {
    redirect($backUrl, 'Invalid invoice reference.', 'warning');
}

$pdo = getDBConnection();

if ($isAdmin) {
    $stmt = $pdo->prepare("
        SELECT b.*, c.name AS car_name, c.brand AS car_brand, c.license_plate, c.fuel_type, c.transmission,
               u.name AS user_name, u.email AS user_email, u.phone AS user_phone, u.address AS user_address, u.driving_license_no,
               d.name AS driver_name, d.phone AS driver_phone, d.license_no AS driver_license,
               p.transaction_id, p.payment_method, p.payment_date, p.amount AS paid_amount, p.payment_status AS trans_status
        FROM bookings b
        JOIN cars c ON b.car_id = c.id
        JOIN users u ON b.user_id = u.id
        LEFT JOIN drivers d ON b.driver_id = d.id
        LEFT JOIN payments p ON b.id = p.booking_id
        WHERE b.id = :id
        ORDER BY p.id DESC
        LIMIT 1
    ");
    $stmt->execute(['id' => $bookingId]);
} else {
    $stmt = $pdo->prepare("
        SELECT b.*, c.name AS car_name, c.brand AS car_brand, c.license_plate, c.fuel_type, c.transmission,
               u.name AS user_name, u.email AS user_email, u.phone AS user_phone, u.address AS user_address, u.driving_license_no,
               d.name AS driver_name, d.phone AS driver_phone, d.license_no AS driver_license,
               p.transaction_id, p.payment_method, p.payment_date, p.amount AS paid_amount, p.payment_status AS trans_status
        FROM bookings b
        JOIN cars c ON b.car_id = c.id
        JOIN users u ON b.user_id = u.id
        LEFT JOIN drivers d ON b.driver_id = d.id
        LEFT JOIN payments p ON b.id = p.booking_id
        WHERE b.id = :id AND b.user_id = :user_id
        ORDER BY p.id DESC
        LIMIT 1
    ");
    $stmt->execute(['id' => $bookingId, 'user_id' => $userId]);
}
$inv = $stmt->fetch();

if (!$inv) {
    redirect($backUrl, 'Invoice reference not found.', 'danger');
}

$isPaid = ($inv['payment_status'] === 'paid');
$docTitle = $isPaid ? "TAX INVOICE & OFFICIAL RECEIPT" : "BOOKING CONFIRMATION & PICKUP VOUCHER";
$invoiceNumber = ($isPaid ? 'INV-' : 'VOUCHER-') . date('Y', strtotime($inv['created_at'])) . '-' . strtoupper(substr(md5($inv['booking_code']), 0, 8));

$pageTitle = $docTitle . " - " . $inv['booking_code'];
include __DIR__ . '/../includes/header.php';
?>

<div class="no-print" style="margin-bottom: 24px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
    <a href="<?= $backUrl ?>" class="btn btn-secondary btn-sm">
        <i class="fa-solid fa-arrow-left"></i> <?= $backLabel ?>
    </a>

    <div style="display: flex; gap: 10px; align-items: center;">
        <?php if (!$isPaid): ?>
            <a href="<?= url('customer/payment.php?booking_id=' . $inv['id']) ?>" class="btn btn-primary btn-sm" style="background: linear-gradient(135deg, #10b981, #059669);">
                <i class="fa-solid fa-credit-card"></i> Pay Online Now
            </a>
        <?php endif; ?>
        <button onclick="window.print()" class="btn btn-primary btn-sm" style="background: linear-gradient(135deg, #10b981, #059669);">
            <i class="fa-solid fa-print"></i> Print / Save as PDF
        </button>
    </div>
</div>

<?php if (!$isPaid): ?>
    <div class="alert alert-warning no-print" style="margin-bottom: 24px; background: rgba(245, 158, 11, 0.1); border: 1px solid rgba(245, 158, 11, 0.3);">
        <i class="fa-solid fa-hourglass-half" style="font-size: 24px; color: #fbbf24; margin-top: 2px;"></i>
        <div>
            <strong style="color: #fff; font-size: 15px;">Payment Status: Pending at Pickup Counter</strong><br>
            <span style="color: var(--text-secondary); font-size: 13px; line-height: 1.5;">
                Your vehicle reservation is confirmed. Please present this <strong>Pickup Voucher</strong> at the counter and settle <strong><?= format_currency($inv['total_amount']) ?></strong> in cash or POS swipe upon vehicle handover. The official <strong>Tax Invoice &amp; Receipt (Paid in Full)</strong> will be generated once payment is confirmed.
            </span>
        </div>
    </div>
<?php else: ?>
    <div class="alert alert-success no-print" style="margin-bottom: 24px;">
        <i class="fa-solid fa-circle-check" style="font-size: 22px;"></i>
        <div>
            <strong>Payment Status: Success &bull; Verified &amp; Paid in Full</strong><br>
            <span style="font-size: 13px;">Official Tax Invoice &amp; Receipt has been generated and validated with Transaction ID: <strong style="font-family: monospace;"><?= e($inv['transaction_id'] ?? 'TXN_VERIFIED') ?></strong></span>
        </div>
    </div>
<?php endif; ?>

<!-- Invoice / Voucher Paper Container -->
<div class="glass-card invoice-paper" style="background: #0f172a; color: #fff; border: 1px solid rgba(255,255,255,0.12); padding: 45px; border-radius: 16px; max-width: 900px; margin: 0 auto 60px auto; position: relative; overflow: hidden;">
    
    <!-- Watermark for Pending Voucher -->
    <?php if (!$isPaid): ?>
        <div style="position: absolute; top: 40%; left: 50%; transform: translate(-50%, -50%) rotate(-30deg); font-size: 60px; font-weight: 900; color: rgba(245, 158, 11, 0.06); letter-spacing: 6px; pointer-events: none; text-transform: uppercase; white-space: nowrap; z-index: 0;">
            PAYMENT PENDING
        </div>
    <?php else: ?>
        <div style="position: absolute; top: 40%; left: 50%; transform: translate(-50%, -50%) rotate(-30deg); font-size: 70px; font-weight: 900; color: rgba(16, 185, 129, 0.05); letter-spacing: 8px; pointer-events: none; text-transform: uppercase; white-space: nowrap; z-index: 0;">
            PAID IN FULL
        </div>
    <?php endif; ?>

    <div style="position: relative; z-index: 1;">
        <!-- Header -->
        <div style="display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid var(--border-color); padding-bottom: 25px; margin-bottom: 25px; flex-wrap: wrap; gap: 20px;">
            <div>
                <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 8px;">
                    <div class="brand-logo-icon" style="width: 44px; height: 44px; font-size: 20px;">
                        <i class="fa-solid fa-car-side"></i>
                    </div>
                    <span class="brand-name" style="font-size: 26px;">Drive<span class="brand-accent">mate</span></span>
                </div>
                <p style="color: var(--text-secondary); font-size: 13px; line-height: 1.5; margin: 0;">
                    Drivemate Car Rental Services Pvt Ltd<br>
                    124 MG Road, Tech Park, Bangalore, Karnataka - 560001<br>
                    GSTIN: <strong>29ABCDE1234F1Z5</strong> &bull; PAN: <strong>ABCDE1234F</strong> &bull; CIN: <strong>U63040KA2026PTC123456</strong>
                </p>
            </div>

            <div style="text-align: right;">
                <h2 style="font-size: 20px; color: <?= $isPaid ? '#34d399' : '#fbbf24' ?>; font-family: 'Outfit', sans-serif; margin-bottom: 6px;"><?= e($docTitle) ?></h2>
                <div style="font-size: 14px; font-family: monospace; color: #fff; font-weight: 700;"><?= e($invoiceNumber) ?></div>
                <div style="font-size: 13px; color: var(--text-secondary); margin-top: 4px;">
                    Issued Date: <strong><?= format_date($inv['created_at']) ?></strong><br>
                    Status: 
                    <?php if ($isPaid): ?>
                        <span class="badge badge-success" style="font-size: 11px;"><i class="fa-solid fa-circle-check"></i> PAID IN FULL (SUCCESS)</span>
                    <?php else: ?>
                        <span class="badge badge-warning" style="font-size: 11px; background: rgba(245, 158, 11, 0.2); color: #fbbf24; border: 1px solid #f59e0b;"><i class="fa-solid fa-clock"></i> PAYMENT PENDING AT COUNTER</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Customer & Reservation Meta Grid -->
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 24px; margin-bottom: 25px; background: rgba(255, 255, 255, 0.02); border: 1px solid var(--border-color); border-radius: 12px; padding: 20px;">
            <div>
                <span style="font-size: 11px; text-transform: uppercase; color: var(--text-muted); font-weight: 700; letter-spacing: 0.5px;">Billed To / Customer Details:</span>
                <h3 style="font-size: 17px; color: #fff; margin: 4px 0;"><?= e($inv['user_name']) ?></h3>
                <div style="font-size: 13px; color: var(--text-secondary); line-height: 1.6;">
                    <div><i class="fa-solid fa-envelope" style="color: var(--primary); width: 16px;"></i> <?= e($inv['user_email']) ?></div>
                    <div><i class="fa-solid fa-phone" style="color: var(--primary); width: 16px;"></i> <?= e($inv['user_phone']) ?></div>
                    <div><i class="fa-solid fa-id-card" style="color: var(--primary); width: 16px;"></i> Driving License: <strong><?= e($inv['driving_license_no'] ?: 'Verified on File') ?></strong></div>
                    <div><i class="fa-solid fa-location-dot" style="color: var(--primary); width: 16px;"></i> <?= e($inv['user_address'] ?: 'Customer Address on Record') ?></div>
                </div>
            </div>

            <div>
                <span style="font-size: 11px; text-transform: uppercase; color: var(--text-muted); font-weight: 700; letter-spacing: 0.5px;">Reservation &amp; Vehicle Itinerary:</span>
                <h3 style="font-size: 17px; color: #38bdf8; margin: 4px 0;"><?= e($inv['car_brand'] . ' ' . $inv['car_name']) ?></h3>
                <div style="font-size: 13px; color: var(--text-secondary); line-height: 1.6;">
                    <div>Booking Code: <strong style="font-family: monospace; color: #fff;"><?= e($inv['booking_code']) ?></strong></div>
                    <div>License Plate: <strong style="font-family: monospace; color: #fff;"><?= e($inv['license_plate']) ?></strong></div>
                    <div>Pickup: <strong><?= e($inv['pickup_location']) ?></strong> (<?= format_datetime($inv['pickup_datetime']) ?>)</div>
                    <div>Scheduled Return: <strong><?= e($inv['return_location']) ?></strong> (<?= format_datetime($inv['return_datetime']) ?>)</div>
                    <?php if (!empty($inv['actual_return_date'])): ?>
                        <div style="color: #34d399; font-weight: 600;">
                            <i class="fa-solid fa-circle-check"></i> Actual Return: <strong><?= format_datetime($inv['actual_return_date']) ?></strong>
                        </div>
                    <?php endif; ?>
                    <div>
                        Driving Mode: 
                        <?php 
                        $isDriverReq = (bool)($inv['driver_required'] ?? $inv['with_driver'] ?? 0);
                        if ($isDriverReq): ?>
                            <strong style="color: #34d399;">
                                <i class="fa-solid fa-user-tie"></i> Option B: Chauffeur Service Included
                                <?= !empty($inv['driver_name']) ? ' (Driver: ' . e($inv['driver_name']) . ' &bull; ' . e($inv['driver_phone']) . ')' : ' (Awaiting Chauffeur Dispatch)' ?>
                            </strong>
                            <?php if (!empty($inv['verification_code'])): ?>
                                <div style="margin-top: 8px; padding: 6px 12px; background: rgba(56, 189, 248, 0.1); border: 1px dashed rgba(56, 189, 248, 0.4); border-radius: 8px; display: inline-block;">
                                    <span style="color: #38bdf8; font-size: 11px; font-weight: 700; text-transform: uppercase;">Trip Verification Code:</span>
                                    <strong style="font-family: monospace; font-size: 16px; color: #fff; letter-spacing: 2px; margin-left: 6px;"><?= e($inv['verification_code']) ?></strong>
                                    <span style="font-size: 11px; color: var(--text-muted); margin-left: 6px;">
                                        <?= ($inv['verification_code_status'] ?? 'pending') === 'verified' ? '(&#10004; Verified at pickup)' : '(Handover to driver at pickup)' ?>
                                    </span>
                                </div>
                            <?php endif; ?>
                        <?php else: ?>
                            <strong style="color: #38bdf8;"><i class="fa-solid fa-user"></i> Option A: Self-Drive (No Driver Required)</strong>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Itemized Tariff Table -->
        <table style="width: 100%; border-collapse: collapse; margin-bottom: 25px; font-size: 14px;">
            <thead>
                <tr style="background: rgba(255, 255, 255, 0.06); border-top: 1px solid var(--border-color); border-bottom: 1px solid var(--border-color); text-transform: uppercase; font-size: 12px; color: var(--text-muted);">
                    <th style="padding: 12px 14px; text-align: left;">Item &amp; Description</th>
                    <th style="padding: 12px 14px; text-align: center;">Duration</th>
                    <th style="padding: 12px 14px; text-align: right;">Unit Rate</th>
                    <th style="padding: 12px 14px; text-align: right;">Amount (INR)</th>
                </tr>
            </thead>
            <tbody>
                <tr style="border-bottom: 1px solid var(--border-color);">
                    <td style="padding: 14px;">
                        <strong style="color: #fff;"><?= e($inv['car_brand'] . ' ' . $inv['car_name']) ?> Vehicle Rental</strong>
                        <div style="font-size: 12px; color: var(--text-muted);"><?= e($inv['fuel_type']) ?> &bull; <?= e($inv['transmission']) ?> &bull; Standard Tier Booking</div>
                    </td>
                    <td style="padding: 14px; text-align: center; color: var(--text-secondary);"><?= $inv['total_days'] ?> Day<?= $inv['total_days'] > 1 ? 's' : '' ?></td>
                    <td style="padding: 14px; text-align: right; color: var(--text-secondary);"><?= format_currency($inv['daily_rate']) ?>/day</td>
                    <td style="padding: 14px; text-align: right; font-weight: 600; color: #fff;">
                        <?= format_currency($inv['total_days'] * $inv['daily_rate']) ?>
                    </td>
                </tr>

                <?php if ($inv['add_ons_cost'] > 0): ?>
                    <tr style="border-bottom: 1px solid var(--border-color);">
                        <td style="padding: 14px;">
                            <strong style="color: #fff;">Chauffeur Service &amp; Add-on Allowances</strong>
                            <div style="font-size: 12px; color: var(--text-muted);">Professional verified chauffeur allowance &amp; protection</div>
                        </td>
                        <td style="padding: 14px; text-align: center; color: var(--text-secondary);"><?= $inv['total_days'] ?> Day<?= $inv['total_days'] > 1 ? 's' : '' ?></td>
                        <td style="padding: 14px; text-align: right; color: var(--text-secondary);">Combined</td>
                        <td style="padding: 14px; text-align: right; font-weight: 600; color: #fff;">
                            <?= format_currency($inv['add_ons_cost']) ?>
                        </td>
                    </tr>
                <?php endif; ?>

                <?php if (!empty($inv['late_fee']) && (float)$inv['late_fee'] > 0): ?>
                    <tr style="border-bottom: 1px solid var(--border-color); background: rgba(239, 68, 68, 0.05);">
                        <td style="padding: 14px;">
                            <strong style="color: #f87171;"><i class="fa-solid fa-triangle-exclamation"></i> Overdue Vehicle Return Late Fee</strong>
                            <div style="font-size: 12px; color: var(--text-muted);">Penalty applied for delayed vehicle return (@ ₹500/day overdue)</div>
                        </td>
                        <td style="padding: 14px; text-align: center; color: #f87171;">Late Penalty</td>
                        <td style="padding: 14px; text-align: right; color: #f87171;">₹500/day</td>
                        <td style="padding: 14px; text-align: right; font-weight: 700; color: #f87171;">
                            + <?= format_currency($inv['late_fee']) ?>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <?php 
                $lateFeeAmt = (float)($inv['late_fee'] ?? 0);
                $finalTotal = (float)$inv['total_amount'] + $lateFeeAmt;
                ?>
                <tr>
                    <td colspan="3" style="padding: 8px 14px; text-align: right; color: var(--text-secondary);">Base Rental (Taxable Value):</td>
                    <td style="padding: 8px 14px; text-align: right; font-weight: 600; color: #fff;"><?= format_currency($inv['total_amount'] / 1.05) ?></td>
                </tr>
                <tr>
                    <td colspan="3" style="padding: 6px 14px; text-align: right; color: var(--text-secondary);">Goods &amp; Services Tax (GST 5% - CGST 2.5% + SGST 2.5%):</td>
                    <td style="padding: 6px 14px; text-align: right; font-weight: 600; color: #fff;"><?= format_currency($inv['total_amount'] - ($inv['total_amount'] / 1.05)) ?></td>
                </tr>
                <?php if ($lateFeeAmt > 0): ?>
                    <tr>
                        <td colspan="3" style="padding: 6px 14px; text-align: right; color: #f87171;">Overdue Return Late Fee:</td>
                        <td style="padding: 6px 14px; text-align: right; font-weight: 700; color: #f87171;">+ <?= format_currency($lateFeeAmt) ?></td>
                    </tr>
                <?php endif; ?>
                <tr style="border-top: 2px solid var(--border-color);">
                    <td colspan="3" style="padding: 14px; text-align: right; font-size: 15px; font-weight: 700; color: #fff;"><?= $isPaid ? 'Total Invoice Value:' : 'Total Amount Due at Pickup:' ?></td>
                    <td style="padding: 14px; text-align: right; font-size: 22px; font-weight: 800; font-family: 'Outfit', sans-serif; color: <?= $isPaid ? '#34d399' : '#fbbf24' ?>;">
                        <?= format_currency($finalTotal) ?>
                    </td>
                </tr>
            </tfoot>
        </table>

        <!-- Transaction Audit Box -->
        <div style="background: <?= $isPaid ? 'rgba(16, 185, 129, 0.08)' : 'rgba(245, 158, 11, 0.08)' ?>; border: 1px dashed <?= $isPaid ? 'rgba(16, 185, 129, 0.3)' : 'rgba(245, 158, 11, 0.3)' ?>; border-radius: 12px; padding: 18px 24px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px;">
            <div>
                <span style="font-size: 11px; text-transform: uppercase; color: <?= $isPaid ? '#34d399' : '#fbbf24' ?>; font-weight: 700;">
                    <?= $isPaid ? 'Electronic Payment Audit Verification:' : 'Counter Settlement Record:' ?>
                </span>
                <div style="font-size: 14px; color: #fff; margin-top: 2px;">
                    Transaction Reference: <strong style="font-family: monospace; color: #38bdf8;"><?= e($inv['transaction_id'] ?? 'PENDING_CASH_COLLECTION') ?></strong>
                </div>
                <div style="font-size: 12px; color: var(--text-muted); margin-top: 2px;">
                    Method: <strong><?= strtoupper(e(str_replace('_', ' ', $inv['payment_method'] ?? 'CASH/COUNTER'))) ?></strong> &bull; Status: <strong style="color: <?= $isPaid ? '#34d399' : '#fbbf24' ?>;"><?= $isPaid ? 'PAID &amp; CONFIRMED (SUCCESS)' : 'PENDING COUNTER SETTLEMENT' ?></strong>
                    <?php if ($isPaid && !empty($inv['payment_date'])): ?>
                        &bull; Paid At: <strong><?= format_datetime($inv['payment_date']) ?></strong>
                    <?php endif; ?>
                </div>
            </div>

            <div style="text-align: right;">
                <div style="font-size: 11px; color: var(--text-muted); margin-bottom: 4px;">Authorized Seal &amp; Signature</div>
                <div style="width: 140px; height: 35px; border-bottom: 1px solid var(--border-color); display: inline-flex; align-items: center; justify-content: center; font-family: 'Outfit', cursive; font-size: 14px; color: #38bdf8;">
                    Drivemate Accounts
                </div>
            </div>
        </div>
    </div>
</div>

<style>
@media print {
    body {
        background: #ffffff !important;
        color: #000000 !important;
    }
    .no-print, .crs-navbar, .crs-footer {
        display: none !important;
    }
    .invoice-paper {
        background: #ffffff !important;
        color: #000000 !important;
        border: none !important;
        box-shadow: none !important;
        padding: 0 !important;
        margin: 0 !important;
        max-width: 100% !important;
    }
    .invoice-paper * {
        color: #000000 !important;
    }
    .brand-name {
        color: #000000 !important;
    }
    .brand-accent {
        color: #059669 !important;
    }
}
</style>

<?php include __DIR__ . '/../includes/footer.php'; ?>
