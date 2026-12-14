<?php
/**
 * ==========================================================
 * Car Rental System (CRS) - Net Banking Gateway Simulation
 * ==========================================================
 * Simulates a bank's secure payment authorization gateway with
 * bank branding, 256-bit SSL badges, credentials / 2FA OTP verification,
 * and automated callback status reconciliation (Success & Failure).
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireCustomer();

$pdo = getDBConnection();
$userId = getLoggedInId();
$bookingId = (int)get('booking_id', post('booking_id', 0));
$bankCode  = strtoupper(trim(get('bank', post('bank', 'HDFC'))));

if ($bookingId <= 0) {
    redirect(url('customer/bookings.php'), 'Invalid reservation reference.', 'warning');
}

// Fetch booking record
$stmt = $pdo->prepare("
    SELECT b.*, c.name AS car_name, c.brand AS car_brand, c.license_plate,
           u.name AS user_name, u.email AS user_email, u.phone AS user_phone
    FROM bookings b
    JOIN cars c ON b.car_id = c.id
    JOIN users u ON b.user_id = u.id
    WHERE b.id = :id AND b.user_id = :user_id
    LIMIT 1
");
$stmt->execute(['id' => $bookingId, 'user_id' => $userId]);
$booking = $stmt->fetch();

if (!$booking) {
    redirect(url('customer/bookings.php'), 'Booking reservation not found.', 'danger');
}

if ($booking['payment_status'] === 'paid') {
    redirect(url('customer/invoice.php?booking_id=' . $booking['id']), 'This booking has already been paid in full.', 'info');
}

// Bank theme configurations
$banks = [
    'HDFC' => [
        'name'       => 'HDFC Bank Limited',
        'short_name' => 'HDFC Bank',
        'color'      => '#004c8f',
        'accent'     => '#ed232a',
        'icon'       => 'fa-building-columns'
    ],
    'SBI' => [
        'name'       => 'State Bank of India',
        'short_name' => 'SBI',
        'color'      => '#1d4f91',
        'accent'     => '#00a4e4',
        'icon'       => 'fa-landmark'
    ],
    'ICICI' => [
        'name'       => 'ICICI Bank',
        'short_name' => 'ICICI Bank',
        'color'      => '#b02a30',
        'accent'     => '#f58220',
        'icon'       => 'fa-building-columns'
    ],
    'AXIS' => [
        'name'       => 'Axis Bank',
        'short_name' => 'Axis Bank',
        'color'      => '#97144d',
        'accent'     => '#ae275f',
        'icon'       => 'fa-building-columns'
    ],
    'KOTAK' => [
        'name'       => 'Kotak Mahindra Bank',
        'short_name' => 'Kotak Bank',
        'color'      => '#e61e24',
        'accent'     => '#003366',
        'icon'       => 'fa-shield-halved'
    ],
    'PNB' => [
        'name'       => 'Punjab National Bank',
        'short_name' => 'PNB',
        'color'      => '#a21d22',
        'accent'     => '#f39200',
        'icon'       => 'fa-landmark'
    ]
];

$selectedBank = $banks[$bankCode] ?? [
    'name'       => $bankCode . ' Bank',
    'short_name' => $bankCode . ' Bank',
    'color'      => '#0f766e',
    'accent'     => '#14b8a6',
    'icon'       => 'fa-building-columns'
];

$error = null;

// ==========================================================
// 1. HANDLE SUCCESS CALLBACK (Authorize & Commit Payment)
// ==========================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action') === 'authorize_netbanking') {
    if (!validate_csrf_token()) {
        $error = "Security token mismatch or session expired.";
    } else {
        $customerId = trim(post('customer_id', ''));
        $otpCode    = trim(post('otp_code', ''));

        if (empty($customerId)) {
            $error = "Please provide your Net Banking Customer / User ID.";
        } elseif (empty($otpCode) || strlen($otpCode) < 4) {
            $error = "Please enter the 6-digit Security OTP sent to your registered mobile.";
        } else {
            try {
                $pdo->beginTransaction();

                // 1. Generate unique Net Banking Transaction ID
                $txnId = 'TXN_NB_' . $bankCode . '_' . strtoupper(bin2hex(random_bytes(5)));

                // 2. Insert into payments table
                $stmtPay = $pdo->prepare("
                    INSERT INTO payments (booking_id, transaction_id, payment_method, amount, payment_status, payment_date)
                    VALUES (:booking_id, :transaction_id, 'net_banking', :amount, 'paid', NOW())
                ");
                $stmtPay->execute([
                    'booking_id'     => $booking['id'],
                    'transaction_id' => $txnId,
                    'amount'         => $booking['total_amount']
                ]);

                // 3. Update booking status
                $stmtUpd = $pdo->prepare("
                    UPDATE bookings 
                    SET payment_status = 'paid', booking_status = 'confirmed' 
                    WHERE id = :id
                ");
                $stmtUpd->execute(['id' => $booking['id']]);

                // 4. Handle notifications & audit logging
                $isDriverRequired = (bool)($booking['driver_required'] ?? $booking['with_driver'] ?? 0);
                if ($isDriverRequired) {
                    create_notification(
                        (int)$booking['user_id'],
                        "Net Banking payment of " . format_currency($booking['total_amount']) . " confirmed for Booking #{$booking['booking_code']}. A certified chauffeur will be appointed by DRIVEMATE Dispatch shortly.",
                        "payment_success"
                    );
                } else {
                    create_notification(
                        (int)$booking['user_id'],
                        "Net Banking payment of " . format_currency($booking['total_amount']) . " confirmed for Booking #{$booking['booking_code']}. Your vehicle is ready for pickup!",
                        "payment_success"
                    );
                }

                log_audit_action(
                    (int)$booking['user_id'],
                    'payment_completed',
                    'booking',
                    (int)$booking['id'],
                    "Net Banking payment of " . format_currency($booking['total_amount']) . " authorized via {$selectedBank['name']}. Transaction ID: {$txnId}"
                );

                $pdo->commit();

                // Redirect to Tax Invoice & Receipt
                redirect(url('customer/invoice.php?booking_id=' . $booking['id']), "Net Banking payment of " . format_currency($booking['total_amount']) . " authorized by {$selectedBank['name']}! Official Tax Invoice & Receipt generated.", 'success');
            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log("Net Banking Gateway Error: " . $e->getMessage());
                $error = "Transaction failed during bank gateway reconciliation: " . $e->getMessage();
            }
        }
    }
}

// ==========================================================
// 2. HANDLE FAILURE CALLBACK / DECLINE SIMULATION
// ==========================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action') === 'decline_netbanking') {
    $declineReason = post('decline_reason', 'Bank server transaction decline or customer cancellation.');
    redirect(url('customer/payment.php?booking_id=' . $booking['id'] . '&error=' . urlencode("Bank Gateway Callback: Transaction was not completed ({$declineReason}). You may choose another payment method.")));
}

// Preset demo credentials for quick academic testing
$demoUserId = 'CR789042';
$demoOtp    = '839201';

$pageTitle = "Secure Net Banking Gateway - " . $selectedBank['name'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Outfit:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="<?= url('assets/css/style.css') ?>">
    <link rel="stylesheet" href="<?= url('assets/css/dashboard.css') ?>">
    <style>
        body {
            background: #090d16;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            font-family: 'Inter', sans-serif;
        }
        .bank-box {
            background: #0f172a;
            border: 1px solid rgba(255, 255, 255, 0.12);
            border-radius: 16px;
            width: 100%;
            max-width: 620px;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.7);
            overflow: hidden;
        }
        .bank-topbar {
            background: <?= e($selectedBank['color']) ?>;
            color: #fff;
            padding: 20px 28px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 3px solid <?= e($selectedBank['accent']) ?>;
        }
        .bank-badge {
            background: rgba(255, 255, 255, 0.18);
            border-radius: 20px;
            padding: 4px 12px;
            font-size: 11px;
            font-weight: 600;
            letter-spacing: 0.5px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
    </style>
</head>
<body>

<div class="bank-box">
    <!-- Bank Header -->
    <div class="bank-topbar">
        <div style="display: flex; align-items: center; gap: 12px;">
            <div style="width: 42px; height: 42px; background: rgba(255,255,255,0.2); border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 20px;">
                <i class="fa-solid <?= e($selectedBank['icon']) ?>"></i>
            </div>
            <div>
                <h2 style="font-size: 18px; font-weight: 800; font-family: 'Outfit', sans-serif; margin: 0;"><?= e($selectedBank['name']) ?></h2>
                <span style="font-size: 12px; opacity: 0.85;">Retail &amp; Corporate Net Banking</span>
            </div>
        </div>
        <div class="bank-badge">
            <i class="fa-solid fa-lock"></i> 256-Bit SSL Gateway
        </div>
    </div>

    <div style="padding: 28px;">
        <!-- Transaction Summary Box -->
        <div style="background: rgba(255, 255, 255, 0.03); border: 1px solid rgba(255, 255, 255, 0.08); border-radius: 12px; padding: 16px 20px; margin-bottom: 24px; display: flex; justify-content: space-between; align-items: center;">
            <div>
                <span style="font-size: 11px; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.5px;">Merchant Payment Request:</span>
                <div style="font-weight: 700; color: #fff; font-size: 14px; margin-top: 2px;">Drivemate Car Rentals</div>
                <div style="font-size: 12px; color: var(--text-secondary); font-family: monospace;">Booking Ref: <?= e($booking['booking_code']) ?></div>
            </div>
            <div style="text-align: right;">
                <span style="font-size: 11px; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.5px;">Amount to Debit:</span>
                <div style="font-size: 20px; font-weight: 800; font-family: 'Outfit', sans-serif; color: #34d399;">
                    <?= format_currency($booking['total_amount']) ?>
                </div>
            </div>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-danger" style="margin-bottom: 20px;">
                <i class="fa-solid fa-circle-exclamation" style="font-size: 18px;"></i>
                <div><?= e($error) ?></div>
            </div>
        <?php endif; ?>

        <!-- Net Banking Authentication Form (Success Callback) -->
        <form method="POST" action="bank_gateway.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="authorize_netbanking">
            <input type="hidden" name="booking_id" value="<?= $booking['id'] ?>">
            <input type="hidden" name="bank" value="<?= e($bankCode) ?>">

            <div class="form-group">
                <label class="form-label" for="customer_id">Customer / User ID <span style="color: #f87171;">*</span></label>
                <div style="position: relative;">
                    <input type="text" id="customer_id" name="customer_id" class="form-control" placeholder="Enter Net Banking ID" value="<?= e($demoUserId) ?>" required>
                    <i class="fa-solid fa-user" style="position: absolute; right: 14px; top: 14px; color: var(--text-muted);"></i>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" for="ipassword">IPIN / Password <span style="color: #f87171;">*</span></label>
                <div style="position: relative;">
                    <input type="password" id="ipassword" name="ipassword" class="form-control" placeholder="••••••••" value="demoPass@2026" required>
                    <i class="fa-solid fa-key" style="position: absolute; right: 14px; top: 14px; color: var(--text-muted);"></i>
                </div>
            </div>

            <div class="form-group">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                    <label class="form-label" for="otp_code" style="margin: 0;">2FA Security OTP <span style="color: #f87171;">*</span></label>
                    <span style="font-size: 11px; color: #38bdf8;">OTP sent to +91-XXXXXX<?= substr($booking['user_phone'], -4) ?></span>
                </div>
                <div style="display: flex; gap: 10px;">
                    <input type="text" id="otp_code" name="otp_code" class="form-control" placeholder="Enter 6-digit OTP" value="<?= e($demoOtp) ?>" maxlength="6" required style="letter-spacing: 4px; font-family: monospace; font-size: 16px; font-weight: 700; text-align: center;">
                    <button type="button" class="btn btn-secondary btn-sm" onclick="document.getElementById('otp_code').value='<?= $demoOtp ?>';" style="white-space: nowrap; font-size: 11px;">
                        <i class="fa-solid fa-wand-magic-sparkles"></i> Auto-Fill
                    </button>
                </div>
            </div>

            <div style="display: flex; gap: 12px; margin-top: 24px;">
                <button type="submit" class="btn btn-primary" style="flex: 2; padding: 12px; background: <?= e($selectedBank['color']) ?>; border-color: <?= e($selectedBank['accent']) ?>; font-weight: 700;">
                    <i class="fa-solid fa-shield-check"></i> Authorize &amp; Pay <?= format_currency($booking['total_amount']) ?>
                </button>
            </div>
        </form>

        <!-- Failure / Cancel Callback Form -->
        <div style="margin-top: 16px; display: flex; justify-content: space-between; align-items: center; border-top: 1px solid rgba(255,255,255,0.08); padding-top: 16px;">
            <form method="POST" action="bank_gateway.php" style="margin: 0;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="decline_netbanking">
                <input type="hidden" name="booking_id" value="<?= $booking['id'] ?>">
                <input type="hidden" name="decline_reason" value="User cancelled authorization at bank login">
                <button type="submit" class="btn btn-secondary btn-sm" style="font-size: 12px; color: var(--text-muted);">
                    <i class="fa-solid fa-arrow-left"></i> Cancel &amp; Return
                </button>
            </form>

            <form method="POST" action="bank_gateway.php" style="margin: 0;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="decline_netbanking">
                <input type="hidden" name="booking_id" value="<?= $booking['id'] ?>">
                <input type="hidden" name="decline_reason" value="Simulated Bank Server Error / Insufficient Funds">
                <button type="submit" class="btn btn-secondary btn-sm" style="font-size: 12px; color: #f87171; background: rgba(248, 113, 113, 0.1); border-color: rgba(248, 113, 113, 0.2);">
                    <i class="fa-solid fa-triangle-exclamation"></i> Simulate Bank Decline
                </button>
            </form>
        </div>

        <div style="text-align: center; margin-top: 20px; font-size: 11px; color: var(--text-muted);">
            <i class="fa-solid fa-lock"></i> Secured by <?= e($selectedBank['short_name']) ?> NetBanking Infrastructure &bull; RBI &amp; PCI-DSS Level 1 Compliant
        </div>
    </div>
</div>

</body>
</html>
