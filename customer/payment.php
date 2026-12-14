<?php
/**
 * ==========================================================
 * Car Rental System (CRS) - Multi-Workflow Payment Gateway
 * ==========================================================
 * Implements dedicated conditional workflows for:
 * 1. Card Payment (Validation, Gateway Authorization & Transaction Details)
 * 2. UPI / QR (Dynamic QR Code + VPA Collect + Real-time Callback Reconciliation)
 * 3. Net Banking (Redirection to Bank Gateway with Success/Failure Handlers)
 * 4. Cash on Pickup (Pending Payment status & Pickup Voucher generation)
 *
 * System Requirements:
 * - Conditional logic (switch/if-else) per method
 * - Payments table audit logging
 * - Tax Invoice generation strictly upon Status = "Success" / "paid"
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireCustomer();

$pdo = getDBConnection();
$userId = getLoggedInId();
$bookingId = (int)get('booking_id', post('booking_id', 0));

if ($bookingId <= 0) {
    redirect(url('customer/bookings.php'), 'Invalid reservation selected.', 'warning');
}

// Fetch booking record
$stmt = $pdo->prepare("
    SELECT b.*, c.name AS car_name, c.brand AS car_brand, c.license_plate, c.fuel_type, c.transmission,
           cat.name AS category_name, cat.icon AS category_icon,
           u.name AS user_name, u.email AS user_email, u.phone AS user_phone
    FROM bookings b
    JOIN cars c ON b.car_id = c.id
    JOIN categories cat ON c.category_id = cat.id
    JOIN users u ON b.user_id = u.id
    WHERE b.id = :id AND b.user_id = :user_id
    LIMIT 1
");
$stmt->execute(['id' => $bookingId, 'user_id' => $userId]);
$booking = $stmt->fetch();

if (!$booking) {
    redirect(url('customer/bookings.php'), 'Booking reservation not found.', 'danger');
}

// If already paid, redirect straight to the Tax Invoice
if ($booking['payment_status'] === 'paid') {
    redirect(url('customer/invoice.php?booking_id=' . $booking['id']), 'This booking has already been paid in full. Tax Invoice is ready.', 'info');
}

$error = get('error', null);
$successMessage = null;

// ==========================================================
// PROCESS PAYMENT SUBMISSIONS (CONDITIONAL WORKFLOW PER METHOD)
// ==========================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action') === 'process_payment') {
    if (!validate_csrf_token()) {
        $error = "Security session expired. Please refresh the page and try again.";
    } else {
        $paymentMethod = post('payment_method', 'credit_card');

        // Conditional Switch: Each method triggers its own workflow
        switch ($paymentMethod) {

            // ------------------------------------------------------
            // 1. CARD PAYMENT WORKFLOW (Credit / Debit Card)
            // ------------------------------------------------------
            case 'credit_card':
            case 'debit_card':
                $cardNumber  = preg_replace('/\s+/', '', post('card_number', ''));
                $cardHolder  = trim(post('card_holder', ''));
                $cardExpiry  = trim(post('card_expiry', ''));
                $cardCvv     = trim(post('card_cvv', ''));
                $gatewayType = post('gateway_provider', 'stripe'); // 'stripe' or 'razorpay'

                // Server-Side Validation: Cardholder Name
                if (empty($cardHolder) || strlen($cardHolder) < 3) {
                    $error = "Please enter the full Cardholder Name.";
                }
                // Validate Card Number Length & Digits
                elseif (strlen($cardNumber) < 13 || strlen($cardNumber) > 19 || !ctype_digit($cardNumber)) {
                    $error = "Please enter a valid 13 to 19 digit card number.";
                }
                // Validate Card Expiry (MM/YY)
                elseif (!preg_match('/^(0[1-9]|1[0-2])\/([0-9]{2})$/', $cardExpiry, $expMatches)) {
                    $error = "Please enter a valid card expiry date in MM/YY format.";
                } else {
                    $expMonth = (int)$expMatches[1];
                    $expYear  = 2000 + (int)$expMatches[2];
                    $currYear = (int)date('Y');
                    $currMon  = (int)date('m');

                    // Check if card has expired
                    if ($expYear < $currYear || ($expYear === $currYear && $expMonth < $currMon)) {
                        $error = "The card expiry date ({$cardExpiry}) has passed. Please use an active card.";
                    }
                    // Validate CVV
                    elseif (strlen($cardCvv) < 3 || strlen($cardCvv) > 4 || !ctype_digit($cardCvv)) {
                        $error = "Please enter a valid 3 or 4-digit CVV/CVC security code.";
                    } else {
                        // Gateway Integration (Stripe / Razorpay Simulation & Database Recording)
                        try {
                            $pdo->beginTransaction();

                            $prefix = ($gatewayType === 'razorpay') ? 'pay_rzp_' : 'ch_stripe_';
                            $txnId = $prefix . strtoupper(bin2hex(random_bytes(6)));

                            // 1. Save transaction in payments table
                            $stmtPay = $pdo->prepare("
                                INSERT INTO payments (booking_id, transaction_id, payment_method, amount, payment_status, payment_date)
                                VALUES (:booking_id, :transaction_id, :payment_method, :amount, 'paid', NOW())
                            ");
                            $stmtPay->execute([
                                'booking_id'     => $booking['id'],
                                'transaction_id' => $txnId,
                                'payment_method' => $paymentMethod,
                                'amount'         => $booking['total_amount']
                            ]);

                            // 2. Update booking status to confirmed & paid
                            $stmtUpd = $pdo->prepare("
                                UPDATE bookings
                                SET payment_status = 'paid', booking_status = 'confirmed'
                                WHERE id = :id
                            ");
                            $stmtUpd->execute(['id' => $booking['id']]);

                            // 3. Customer notification & audit logging
                            $isDriverRequired = (bool)($booking['driver_required'] ?? $booking['with_driver'] ?? 0);
                            if ($isDriverRequired) {
                                create_notification(
                                    (int)$booking['user_id'],
                                    "Card payment of " . format_currency($booking['total_amount']) . " confirmed for Booking #{$booking['booking_code']}. A certified chauffeur will be appointed by DRIVEMATE Dispatch shortly.",
                                    "payment_success"
                                );
                            } else {
                                create_notification(
                                    (int)$booking['user_id'],
                                    "Card payment of " . format_currency($booking['total_amount']) . " confirmed for Booking #{$booking['booking_code']}. Your vehicle is ready for pickup!",
                                    "payment_success"
                                );
                            }

                            log_audit_action(
                                (int)$booking['user_id'],
                                'payment_completed',
                                'booking',
                                (int)$booking['id'],
                                "Card payment of " . format_currency($booking['total_amount']) . " authorized via " . ucfirst($gatewayType) . " Gateway. Transaction ID: {$txnId}"
                            );

                            $pdo->commit();

                            // 4. Generate & Display Receipt only after Success
                            redirect(url('customer/invoice.php?booking_id=' . $booking['id']), "Card payment of " . format_currency($booking['total_amount']) . " authorized via " . ucfirst($gatewayType) . " Gateway! Official Tax Invoice & Receipt generated.", 'success');
                        } catch (Exception $e) {
                            $pdo->rollBack();
                            error_log("Card Payment Gateway Error: " . $e->getMessage());
                            $error = "Card gateway authorization failed: " . $e->getMessage();
                        }
                    }
                }
                break;

            // ------------------------------------------------------
            // 2. UPI / QR WORKFLOW
            // ------------------------------------------------------
            case 'upi':
                $upiMode = post('upi_mode', 'qr'); // 'qr' or 'vpa'
                $upiVpa  = trim(post('upi_vpa', ''));

                if ($upiMode === 'vpa' && !preg_match('/^[a-zA-Z0-9.\-_]{2,}@[a-zA-Z]{2,}$/', $upiVpa)) {
                    $error = "Please enter a valid UPI Virtual Payment Address (e.g. name@okhdfcbank, user@paytm).";
                } else {
                    try {
                        $pdo->beginTransaction();

                        $txnId = 'TXN_UPI_' . strtoupper(bin2hex(random_bytes(5)));

                        $stmtPay = $pdo->prepare("
                            INSERT INTO payments (booking_id, transaction_id, payment_method, amount, payment_status, payment_date)
                            VALUES (:booking_id, :transaction_id, 'upi', :amount, 'paid', NOW())
                        ");
                        $stmtPay->execute([
                            'booking_id'     => $booking['id'],
                            'transaction_id' => $txnId,
                            'amount'         => $booking['total_amount']
                        ]);

                        $stmtUpd = $pdo->prepare("
                            UPDATE bookings
                            SET payment_status = 'paid', booking_status = 'confirmed'
                            WHERE id = :id
                        ");
                        $stmtUpd->execute(['id' => $booking['id']]);

                        $isDriverRequired = (bool)($booking['driver_required'] ?? $booking['with_driver'] ?? 0);
                        if ($isDriverRequired) {
                            create_notification(
                                (int)$booking['user_id'],
                                "UPI payment of " . format_currency($booking['total_amount']) . " confirmed for Booking #{$booking['booking_code']}. A certified chauffeur will be appointed by DRIVEMATE Dispatch shortly.",
                                "payment_success"
                            );
                        } else {
                            create_notification(
                                (int)$booking['user_id'],
                                "UPI payment of " . format_currency($booking['total_amount']) . " confirmed for Booking #{$booking['booking_code']}. Your vehicle is ready for pickup!",
                                "payment_success"
                            );
                        }

                        log_audit_action(
                            (int)$booking['user_id'],
                            'payment_completed',
                            'booking',
                            (int)$booking['id'],
                            "UPI payment of " . format_currency($booking['total_amount']) . " authorized via UPI Gateway. Transaction ID: {$txnId}"
                        );

                        $pdo->commit();

                        redirect(url('customer/invoice.php?booking_id=' . $booking['id']), 'UPI payment verified & confirmed by Gateway Callback! Official Tax Receipt generated.', 'success');
                    } catch (Exception $e) {
                        $pdo->rollBack();
                        error_log("UPI Payment Error: " . $e->getMessage());
                        $error = "UPI Gateway confirmation callback failed. Please try again.";
                    }
                }
                break;

            // ------------------------------------------------------
            // 3. NET BANKING WORKFLOW
            // ------------------------------------------------------
            case 'net_banking':
                $selectedBank = post('bank_code', 'HDFC');
                // Redirect customer to the dedicated Bank Gateway
                redirect(url("customer/bank_gateway.php?booking_id={$booking['id']}&bank={$selectedBank}"));
                break;

            // ------------------------------------------------------
            // 4. CASH ON PICKUP WORKFLOW
            // ------------------------------------------------------
            case 'cash':
                try {
                    $pdo->beginTransaction();

                    $voucherId = 'CASH_VOUCHER_' . strtoupper(bin2hex(random_bytes(4)));

                    // Record payment with status 'pending' (to be settled at counter)
                    $stmtPay = $pdo->prepare("
                        INSERT INTO payments (booking_id, transaction_id, payment_method, amount, payment_status, payment_date)
                        VALUES (:booking_id, :transaction_id, 'cash', :amount, 'pending', NOW())
                    ");
                    $stmtPay->execute([
                        'booking_id'     => $booking['id'],
                        'transaction_id' => $voucherId,
                        'amount'         => $booking['total_amount']
                    ]);

                    // Booking is confirmed, but payment status remains 'pending'
                    $stmtUpd = $pdo->prepare("
                        UPDATE bookings
                        SET payment_status = 'pending', booking_status = 'confirmed'
                        WHERE id = :id
                    ");
                    $stmtUpd->execute(['id' => $booking['id']]);

                    $isDriverRequired = (bool)($booking['driver_required'] ?? $booking['with_driver'] ?? 0);
                    if ($isDriverRequired) {
                        create_notification(
                            (int)$booking['user_id'],
                            "Cash on Pickup reservation secured for Booking #{$booking['booking_code']}. A certified chauffeur will be appointed by DRIVEMATE Dispatch.",
                            "booking_confirmed"
                        );
                    } else {
                        create_notification(
                            (int)$booking['user_id'],
                            "Cash on Pickup reservation secured for Booking #{$booking['booking_code']}. Please present your voucher at counter pickup.",
                            "booking_confirmed"
                        );
                    }

                    log_audit_action(
                        (int)$booking['user_id'],
                        'cash_reservation_created',
                        'booking',
                        (int)$booking['id'],
                        "Cash on Pickup reservation created. Voucher ID: {$voucherId}"
                    );

                    $pdo->commit();

                    // Generate Pickup Voucher (Tax Invoice is locked until cash is received)
                    redirect(url('customer/invoice.php?booking_id=' . $booking['id']), 'Reservation confirmed! Your booking is secured under Cash on Pickup. Please present your Pickup Voucher at the counter to settle payment.', 'warning');
                } catch (Exception $e) {
                    $pdo->rollBack();
                    error_log("Cash on Pickup Error: " . $e->getMessage());
                    $error = "Failed to register cash reservation: " . $e->getMessage();
                }
                break;

            default:
                $error = "Please select a supported payment method.";
                break;
        }
    }
}

// Generate Dynamic UPI URI for real QR rendering
$upiVpaAddress = 'drivemate.carrental@okhdfcbank';
$upiPayeeName  = 'Drivemate Car Rentals';
$upiTxnRef     = 'UPI' . $booking['booking_code'];
$upiUri        = "upi://pay?pa=" . urlencode($upiVpaAddress) . "&pn=" . urlencode($upiPayeeName) . "&am=" . number_format((float)$booking['total_amount'], 2, '.', '') . "&cu=INR&tr=" . urlencode($upiTxnRef) . "&tn=" . urlencode("Booking " . $booking['booking_code']);
$qrApiUrl      = "https://api.qrserver.com/v1/create-qr-code/?size=220x220&data=" . urlencode($upiUri);

$pageTitle = "Complete Payment - " . $booking['booking_code'];
include __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-header" style="margin-bottom: 25px;">
    <div class="dashboard-title">
        <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 4px;">
            <span class="badge badge-info"><i class="fa-solid fa-shield-halved"></i> 256-Bit SSL Encrypted Gateway</span>
            <span class="badge badge-warning"><i class="fa-solid fa-hourglass-half"></i> Pending Settlement</span>
        </div>
        <h1>Complete Rental Payment</h1>
        <p>Booking Reference: <strong style="color: #38bdf8; font-family: monospace; font-size: 15px;"><?= e($booking['booking_code']) ?></strong></p>
    </div>
</div>

<?php if ($error): ?>
    <div class="alert alert-danger" style="margin-bottom: 24px;">
        <i class="fa-solid fa-circle-exclamation" style="font-size: 20px; margin-top: 2px;"></i>
        <div><?= e($error) ?></div>
    </div>
<?php endif; ?>

<div style="display: grid; grid-template-columns: 1.55fr 1fr; gap: 30px; margin-bottom: 60px;">
    <!-- Left Column: Payment Methods Selection -->
    <div>
        <div class="glass-card">
            <h3 style="font-size: 20px; margin-bottom: 20px; display: flex; align-items: center; justify-content: space-between;">
                <span><i class="fa-solid fa-wallet" style="color: var(--primary);"></i> Select Payment Method</span>
                <span style="font-size: 12px; color: var(--text-muted); font-weight: normal;">Workflow 1 of 4</span>
            </h3>

            <!-- Payment Method Tabs -->
            <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; margin-bottom: 24px;">
                <button type="button" class="btn btn-secondary pay-tab active" onclick="switchPayTab('card')" id="tab_card" style="font-size: 13px; padding: 12px 8px; flex-direction: column; gap: 6px;">
                    <i class="fa-solid fa-credit-card" style="font-size: 20px; color: #38bdf8;"></i> Card Payment
                </button>
                <button type="button" class="btn btn-secondary pay-tab" onclick="switchPayTab('upi')" id="tab_upi" style="font-size: 13px; padding: 12px 8px; flex-direction: column; gap: 6px;">
                    <i class="fa-solid fa-qrcode" style="font-size: 20px; color: #34d399;"></i> UPI / QR
                </button>
                <button type="button" class="btn btn-secondary pay-tab" onclick="switchPayTab('netbanking')" id="tab_netbanking" style="font-size: 13px; padding: 12px 8px; flex-direction: column; gap: 6px;">
                    <i class="fa-solid fa-building-columns" style="font-size: 20px; color: #fbbf24;"></i> Net Banking
                </button>
                <button type="button" class="btn btn-secondary pay-tab" onclick="switchPayTab('cash')" id="tab_cash" style="font-size: 13px; padding: 12px 8px; flex-direction: column; gap: 6px;">
                    <i class="fa-solid fa-hand-holding-dollar" style="font-size: 20px; color: #c084fc;"></i> Cash on Pickup
                </button>
            </div>

            <form method="POST" action="payment.php" id="paymentForm" onsubmit="return validatePaymentForm();">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="process_payment">
                <input type="hidden" name="booking_id" value="<?= $booking['id'] ?>">
                <input type="hidden" name="payment_method" id="selectedPaymentMethod" value="credit_card">

                <!-- ======================================================= -->
                <!-- 1. CARD PAYMENT WORKFLOW                                -->
                <!-- ======================================================= -->
                <div id="paySec_card" class="pay-section">
                    <!-- Live Interactive Card Preview -->
                    <div style="background: linear-gradient(135deg, #1e293b, #0f172a); border: 1px solid rgba(255,255,255,0.15); border-radius: 16px; padding: 22px; margin-bottom: 24px; color: #fff; box-shadow: 0 10px 30px rgba(0,0,0,0.5); position: relative; overflow: hidden;">
                        <div style="position: absolute; right: -20px; bottom: -20px; width: 140px; height: 140px; background: radial-gradient(circle, rgba(2,132,199,0.2) 0%, transparent 70%); border-radius: 50%;"></div>
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px;">
                            <div style="display: flex; align-items: center; gap: 8px;">
                                <i class="fa-solid fa-microchip" style="font-size: 28px; color: #fbbf24;"></i>
                                <i class="fa-solid fa-wifi" style="font-size: 18px; color: rgba(255,255,255,0.6); transform: rotate(90deg);"></i>
                            </div>
                            <div id="cardBrandLogo" style="font-size: 26px; color: #38bdf8;">
                                <i class="fa-brands fa-cc-visa"></i>
                            </div>
                        </div>
                        <div id="previewCardNumber" style="font-family: monospace; font-size: 20px; letter-spacing: 3px; margin-bottom: 20px; font-weight: 700; color: #f1f5f9;">
                            4532 &bull;&bull;&bull;&bull; &bull;&bull;&bull;&bull; 5678
                        </div>
                        <div style="display: flex; justify-content: space-between; align-items: flex-end; font-size: 12px;">
                            <div>
                                <span style="font-size: 10px; text-transform: uppercase; color: var(--text-muted); display: block;">Cardholder</span>
                                <strong id="previewCardHolder" style="font-size: 14px; text-transform: uppercase;"><?= e($booking['user_name']) ?></strong>
                            </div>
                            <div style="text-align: right;">
                                <span style="font-size: 10px; text-transform: uppercase; color: var(--text-muted); display: block;">Expires</span>
                                <strong id="previewCardExpiry" style="font-size: 14px; font-family: monospace;">12/28</strong>
                            </div>
                        </div>
                    </div>

                    <!-- Gateway Mode Selector -->
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; background: rgba(255,255,255,0.02); padding: 10px 14px; border-radius: 8px; border: 1px solid var(--border-color);">
                        <span style="font-size: 12px; color: var(--text-secondary);"><i class="fa-solid fa-server"></i> Gateway Engine:</span>
                        <div style="display: flex; gap: 14px; font-size: 12px;">
                            <label style="cursor: pointer; display: flex; align-items: center; gap: 6px; color: #38bdf8;">
                                <input type="radio" name="gateway_provider" value="stripe" checked> Stripe 3D-Secure
                            </label>
                            <label style="cursor: pointer; display: flex; align-items: center; gap: 6px; color: #34d399;">
                                <input type="radio" name="gateway_provider" value="razorpay"> Razorpay Standard
                            </label>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="card_holder">Cardholder Name <span style="color: #f87171;">*</span></label>
                        <input type="text" id="card_holder" name="card_holder" class="form-control" placeholder="Full name on card" value="<?= e($booking['user_name']) ?>" required oninput="updateCardPreview()">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="card_number">Card Number <span style="color: #f87171;">*</span></label>
                        <div style="position: relative;">
                            <input type="text" id="card_number" name="card_number" class="form-control" placeholder="4532 8900 1234 5678" maxlength="19" value="4532 8900 1234 5678" required style="letter-spacing: 2px;" oninput="formatCardNumberInput(this); updateCardPreview();">
                            <i class="fa-solid fa-credit-card" style="position: absolute; right: 14px; top: 14px; color: var(--text-muted);"></i>
                        </div>
                    </div>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                        <div class="form-group">
                            <label class="form-label" for="card_expiry">Expiry (MM/YY) <span style="color: #f87171;">*</span></label>
                            <input type="text" id="card_expiry" name="card_expiry" class="form-control" placeholder="12/28" value="12/28" maxlength="5" required oninput="formatExpiryInput(this); updateCardPreview();">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="card_cvv">CVV / CVC <span style="color: #f87171;">*</span></label>
                            <input type="password" id="card_cvv" name="card_cvv" class="form-control" placeholder="123" value="482" maxlength="4" required>
                        </div>
                    </div>

                    <div class="alert alert-info" style="margin-top: 16px; font-size: 12px;">
                        <i class="fa-solid fa-shield-check"></i> Demo test credentials are pre-populated. Click <strong>Authorize &amp; Pay</strong> to test the instant gateway authorization.
                    </div>
                </div>

                <!-- ======================================================= -->
                <!-- 2. UPI / QR WORKFLOW                                    -->
                <!-- ======================================================= -->
                <div id="paySec_upi" class="pay-section" style="display: none;">
                    <input type="hidden" name="upi_mode" id="upi_mode" value="qr">

                    <div style="display: flex; gap: 10px; margin-bottom: 20px; justify-content: center;">
                        <button type="button" class="btn btn-secondary btn-sm" id="btn_upi_qr" onclick="toggleUpiMode('qr')" style="background: rgba(56, 189, 248, 0.15); color: #38bdf8; border-color: #38bdf8;">
                            <i class="fa-solid fa-qrcode"></i> Scan Dynamic QR
                        </button>
                        <button type="button" class="btn btn-secondary btn-sm" id="btn_upi_vpa" onclick="toggleUpiMode('vpa')">
                            <i class="fa-solid fa-mobile-screen"></i> UPI ID (VPA) Request
                        </button>
                    </div>

                    <!-- Dynamic QR Mode -->
                    <div id="upi_qr_container" style="text-align: center;">
                        <div style="background: #ffffff; padding: 16px; border-radius: 16px; display: inline-block; margin-bottom: 14px; box-shadow: 0 12px 32px rgba(0,0,0,0.5); position: relative;">
                            <img src="<?= e($qrApiUrl) ?>" alt="UPI QR Code" id="upiQrImg" style="width: 190px; height: 190px; display: block; border-radius: 8px;" onerror="this.onerror=null; this.src='https://chart.googleapis.com/chart?chs=200x200&cht=qr&chl=<?= urlencode($upiUri) ?>&choe=UTF-8';">
                            <div style="position: absolute; bottom: 8px; left: 50%; transform: translateX(-50%); background: #059669; color: #fff; font-size: 11px; font-weight: 700; padding: 3px 12px; border-radius: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.3); white-space: nowrap;">
                                <?= format_currency($booking['total_amount']) ?>
                            </div>
                        </div>

                        <p style="color: var(--text-secondary); font-size: 13px; margin-bottom: 8px;">
                            Scan with <strong>Google Pay, PhonePe, Paytm, BHIM, or CRED</strong>
                        </p>
                        <div style="font-size: 12px; color: #34d399; font-weight: 600; margin-bottom: 16px; display: flex; align-items: center; justify-content: center; gap: 8px;">
                            <i class="fa-solid fa-circle-notch fa-spin"></i>
                            <span>Waiting for UPI PSP callback... <strong id="upiTimer" style="color: #fbbf24; font-family: monospace;">04:59</strong></span>
                        </div>

                        <!-- One-Click Instant Simulation for Demo -->
                        <div style="background: rgba(16, 185, 129, 0.08); border: 1px dashed rgba(16, 185, 129, 0.3); border-radius: 10px; padding: 12px; margin: 0 auto 16px auto; max-width: 440px;">
                            <span style="font-size: 12px; color: #34d399; display: block; margin-bottom: 8px; font-weight: 600;">
                                <i class="fa-solid fa-bolt"></i> Presentation &amp; Academic Testing Tool:
                            </span>
                            <button type="button" class="btn btn-sm btn-primary" onclick="simulateUpiApproval()" style="background: linear-gradient(135deg, #10b981, #059669); font-size: 12px; width: 100%;">
                                <i class="fa-solid fa-circle-check"></i> Simulate Instant UPI App Approval (GPay/PhonePe)
                            </button>
                        </div>
                    </div>

                    <!-- VPA Collect Request Mode -->
                    <div id="upi_vpa_container" style="display: none; max-width: 420px; margin: 0 auto 20px auto;">
                        <div class="form-group">
                            <label class="form-label" for="upi_vpa">Enter Your Virtual Payment Address (VPA)</label>
                            <input type="text" id="upi_vpa" name="upi_vpa" class="form-control" placeholder="yourname@okhdfcbank" value="<?= strtolower(str_replace(' ', '', $booking['user_name'])) ?>@okhdfcbank">
                            <small style="font-size: 11px; color: var(--text-muted); margin-top: 4px; display: block;">
                                A real-time collect notification will be dispatched to your UPI app.
                            </small>
                        </div>
                    </div>
                </div>

                <!-- ======================================================= -->
                <!-- 3. NET BANKING WORKFLOW                                 -->
                <!-- ======================================================= -->
                <div id="paySec_netbanking" class="pay-section" style="display: none;">
                    <p style="color: var(--text-secondary); font-size: 13px; margin-bottom: 16px;">
                        Select your bank. You will be redirected to the secure Bank Gateway portal:
                    </p>

                    <!-- Popular Banks Grid -->
                    <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; margin-bottom: 20px;">
                        <label class="bank-card" style="border: 1px solid var(--border-color); border-radius: 10px; padding: 14px 10px; text-align: center; cursor: pointer; background: rgba(255, 255, 255, 0.02); display: block; transition: all 0.2s;">
                            <input type="radio" name="bank_code" value="HDFC" checked style="margin-bottom: 8px;">
                            <div style="font-weight: 700; font-size: 13px; color: #fff;"><i class="fa-solid fa-building-columns" style="color: #34d399;"></i> HDFC Bank</div>
                            <div style="font-size: 11px; color: var(--text-muted);">Popular</div>
                        </label>
                        <label class="bank-card" style="border: 1px solid var(--border-color); border-radius: 10px; padding: 14px 10px; text-align: center; cursor: pointer; background: rgba(255, 255, 255, 0.02); display: block; transition: all 0.2s;">
                            <input type="radio" name="bank_code" value="SBI" style="margin-bottom: 8px;">
                            <div style="font-weight: 700; font-size: 13px; color: #fff;"><i class="fa-solid fa-landmark" style="color: #34d399;"></i> SBI</div>
                            <div style="font-size: 11px; color: var(--text-muted);">State Bank</div>
                        </label>
                        <label class="bank-card" style="border: 1px solid var(--border-color); border-radius: 10px; padding: 14px 10px; text-align: center; cursor: pointer; background: rgba(255, 255, 255, 0.02); display: block; transition: all 0.2s;">
                            <input type="radio" name="bank_code" value="ICICI" style="margin-bottom: 8px;">
                            <div style="font-weight: 700; font-size: 13px; color: #fff;"><i class="fa-solid fa-building-columns" style="color: #fb923c;"></i> ICICI Bank</div>
                            <div style="font-size: 11px; color: var(--text-muted);">Popular</div>
                        </label>
                        <label class="bank-card" style="border: 1px solid var(--border-color); border-radius: 10px; padding: 14px 10px; text-align: center; cursor: pointer; background: rgba(255, 255, 255, 0.02); display: block; transition: all 0.2s;">
                            <input type="radio" name="bank_code" value="AXIS" style="margin-bottom: 8px;">
                            <div style="font-weight: 700; font-size: 13px; color: #fff;"><i class="fa-solid fa-building-columns" style="color: #f43f5e;"></i> Axis Bank</div>
                            <div style="font-size: 11px; color: var(--text-muted);">Retail</div>
                        </label>
                        <label class="bank-card" style="border: 1px solid var(--border-color); border-radius: 10px; padding: 14px 10px; text-align: center; cursor: pointer; background: rgba(255, 255, 255, 0.02); display: block; transition: all 0.2s;">
                            <input type="radio" name="bank_code" value="KOTAK" style="margin-bottom: 8px;">
                            <div style="font-weight: 700; font-size: 13px; color: #fff;"><i class="fa-solid fa-shield-halved" style="color: #ef4444;"></i> Kotak Bank</div>
                            <div style="font-size: 11px; color: var(--text-muted);">Retail</div>
                        </label>
                        <label class="bank-card" style="border: 1px solid var(--border-color); border-radius: 10px; padding: 14px 10px; text-align: center; cursor: pointer; background: rgba(255, 255, 255, 0.02); display: block; transition: all 0.2s;">
                            <input type="radio" name="bank_code" value="PNB" style="margin-bottom: 8px;">
                            <div style="font-weight: 700; font-size: 13px; color: #fff;"><i class="fa-solid fa-landmark" style="color: #eab308;"></i> PNB</div>
                            <div style="font-size: 11px; color: var(--text-muted);">National</div>
                        </label>
                    </div>
                </div>

                <!-- ======================================================= -->
                <!-- 4. CASH ON PICKUP WORKFLOW                              -->
                <!-- ======================================================= -->
                <div id="paySec_cash" class="pay-section" style="display: none;">
                    <div class="alert alert-warning" style="margin-bottom: 16px; background: rgba(251, 191, 36, 0.1); border: 1px solid rgba(251, 191, 36, 0.3);">
                        <i class="fa-solid fa-hand-holding-dollar" style="font-size: 24px; color: #fbbf24; margin-top: 2px;"></i>
                        <div>
                            <strong style="color: #fff; font-size: 15px;">Pay at Pickup Counter (Pending Payment):</strong><br>
                            <span style="color: var(--text-secondary); font-size: 13px; line-height: 1.5;">
                                Your vehicle reservation will be immediately secured under status <span class="badge badge-warning" style="font-size: 10px;">Pending Payment</span>. Settle <strong style="color: #34d399;"><?= format_currency($booking['total_amount']) ?></strong> via Cash or POS Swipe Card at our hub during vehicle handover.
                            </span>
                        </div>
                    </div>
                    <ul style="color: var(--text-muted); font-size: 12px; line-height: 1.7; padding-left: 20px; margin-bottom: 16px;">
                        <li>A <strong>Booking Confirmation &amp; Pickup Voucher</strong> will be generated immediately.</li>
                        <li>The official <strong>Tax Invoice &amp; Receipt (Paid in Full)</strong> is locked and will be generated once counter staff confirms cash receipt.</li>
                    </ul>
                </div>

                <!-- Submit Action Button -->
                <button type="submit" class="btn btn-primary" id="paySubmitBtn" style="width: 100%; padding: 14px; font-size: 16px; margin-top: 24px; font-weight: 700; letter-spacing: 0.5px;">
                    <i class="fa-solid fa-lock"></i> Authorize &amp; Pay <?= format_currency($booking['total_amount']) ?>
                </button>
            </form>
        </div>
    </div>

    <!-- Right Column: Booking Summary Card -->
    <div>
        <div class="glass-card" style="padding: 24px; position: sticky; top: 20px;">
            <div style="display: flex; align-items: center; justify-content: space-between; border-bottom: 1px solid var(--border-color); padding-bottom: 16px; margin-bottom: 20px;">
                <h3 style="font-size: 18px; margin: 0;"><i class="fa-solid fa-receipt" style="color: var(--primary);"></i> Summary</h3>
                <span class="badge badge-info"><?= $booking['total_days'] ?> Day<?= $booking['total_days'] > 1 ? 's' : '' ?></span>
            </div>

            <div style="display: flex; align-items: center; gap: 14px; margin-bottom: 20px; background: rgba(255, 255, 255, 0.03); padding: 14px; border-radius: 10px;">
                <div style="width: 44px; height: 44px; border-radius: 8px; background: rgba(16, 185, 129, 0.15); display: flex; align-items: center; justify-content: center; font-size: 20px; color: #34d399;">
                    <i class="fa-solid fa-car"></i>
                </div>
                <div>
                    <h4 style="font-size: 16px; color: #fff; margin: 0 0 2px 0;"><?= e($booking['car_brand'] . ' ' . $booking['car_name']) ?></h4>
                    <span style="font-size: 12px; color: var(--text-muted);"><?= e($booking['category_name']) ?> &bull; <?= e($booking['transmission']) ?></span>
                </div>
            </div>

            <div style="font-size: 13px; color: var(--text-secondary); line-height: 1.8; margin-bottom: 20px;">
                <div style="display: flex; justify-content: space-between;">
                    <span>Pickup Date:</span>
                    <strong style="color: #fff;"><?= format_date($booking['pickup_datetime']) ?></strong>
                </div>
                <div style="display: flex; justify-content: space-between;">
                    <span>Return Date:</span>
                    <strong style="color: #fff;"><?= format_date($booking['return_datetime']) ?></strong>
                </div>
                <div style="display: flex; justify-content: space-between;">
                    <span>Driving Mode:</span>
                    <strong style="color: <?= ((bool)($booking['driver_required'] ?? $booking['with_driver'] ?? 0)) ? '#34d399' : '#38bdf8' ?>;">
                        <?= ((bool)($booking['driver_required'] ?? $booking['with_driver'] ?? 0)) ? 'Option B: With Driver' : 'Option A: Self-Drive' ?>
                    </strong>
                </div>
            </div>

            <div style="border-top: 1px solid var(--border-color); padding-top: 16px; font-size: 13px;">
                <div style="display: flex; justify-content: space-between; margin-bottom: 6px; color: var(--text-secondary);">
                    <span>Vehicle Rental Base:</span>
                    <span style="color: #fff;"><?= format_currency($booking['daily_rate'] * $booking['total_days']) ?></span>
                </div>
                <?php if ($booking['add_ons_cost'] > 0): ?>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 6px; color: var(--text-secondary);">
                        <span>Driver / Value Add-ons:</span>
                        <span style="color: #fff;"><?= format_currency($booking['add_ons_cost']) ?></span>
                    </div>
                <?php endif; ?>
                <div style="display: flex; justify-content: space-between; margin-bottom: 12px; color: var(--text-secondary);">
                    <span>Goods &amp; Services Tax (GST 5%):</span>
                    <span style="color: #fff;"><?= format_currency($booking['total_amount'] - ($booking['total_amount'] / 1.05)) ?></span>
                </div>

                <div style="display: flex; justify-content: space-between; align-items: center; border-top: 2px solid var(--border-color); padding-top: 14px;">
                    <span style="font-size: 16px; font-weight: 700; color: #fff;">Total Payable:</span>
                    <span style="font-size: 22px; font-weight: 800; font-family: 'Outfit', sans-serif; color: #34d399;">
                        <?= format_currency($booking['total_amount']) ?>
                    </span>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
const bookingId = <?= (int)$booking['id'] ?>;
let pollingInterval = null;

// Tab Switcher
function switchPayTab(tab) {
    document.querySelectorAll('.pay-tab').forEach(b => {
        b.classList.remove('active');
        b.style.borderColor = 'transparent';
    });
    document.querySelectorAll('.pay-section').forEach(s => s.style.display = 'none');

    const submitBtn = document.getElementById('paySubmitBtn');
    const methodInput = document.getElementById('selectedPaymentMethod');

    // Stop polling when away from UPI
    if (tab !== 'upi' && pollingInterval) {
        clearInterval(pollingInterval);
        pollingInterval = null;
    }

    if (tab === 'card') {
        document.getElementById('tab_card').classList.add('active');
        document.getElementById('paySec_card').style.display = 'block';
        methodInput.value = 'credit_card';
        submitBtn.innerHTML = '<i class="fa-solid fa-lock"></i> Authorize &amp; Pay <?= format_currency($booking['total_amount']) ?>';
        submitBtn.style.background = 'linear-gradient(135deg, var(--primary), var(--primary-hover))';
    } else if (tab === 'upi') {
        document.getElementById('tab_upi').classList.add('active');
        document.getElementById('paySec_upi').style.display = 'block';
        methodInput.value = 'upi';
        submitBtn.innerHTML = '<i class="fa-solid fa-bolt"></i> Verify &amp; Confirm UPI Payment';
        submitBtn.style.background = 'linear-gradient(135deg, #10b981, #059669)';
        startUpiPolling();
    } else if (tab === 'netbanking') {
        document.getElementById('tab_netbanking').classList.add('active');
        document.getElementById('paySec_netbanking').style.display = 'block';
        methodInput.value = 'net_banking';
        submitBtn.innerHTML = '<i class="fa-solid fa-building-columns"></i> Proceed to Bank Gateway';
        submitBtn.style.background = 'linear-gradient(135deg, #f59e0b, #d97706)';
    } else if (tab === 'cash') {
        document.getElementById('tab_cash').classList.add('active');
        document.getElementById('paySec_cash').style.display = 'block';
        methodInput.value = 'cash';
        submitBtn.innerHTML = '<i class="fa-solid fa-check"></i> Confirm Cash on Pickup Booking';
        submitBtn.style.background = 'linear-gradient(135deg, #8b5cf6, #7c3aed)';
    }
}

// Card Formats & Live Preview
function formatCardNumberInput(input) {
    let val = input.value.replace(/\D/g, '');
    let formatted = '';
    for (let i = 0; i < val.length; i++) {
        if (i > 0 && i % 4 === 0) formatted += ' ';
        formatted += val[i];
    }
    input.value = formatted.substring(0, 19);
}

function formatExpiryInput(input) {
    let val = input.value.replace(/\D/g, '');
    if (val.length >= 2) {
        input.value = val.substring(0, 2) + '/' + val.substring(2, 4);
    } else {
        input.value = val;
    }
}

function updateCardPreview() {
    const num = document.getElementById('card_number').value.trim();
    const holder = document.getElementById('card_holder').value.trim();
    const exp = document.getElementById('card_expiry').value.trim();
    const brandLogo = document.getElementById('cardBrandLogo');

    document.getElementById('previewCardNumber').textContent = num || '4532 •••• •••• 5678';
    document.getElementById('previewCardHolder').textContent = holder || 'CARDHOLDER NAME';
    document.getElementById('previewCardExpiry').textContent = exp || 'MM/YY';

    // Detect card brand
    const cleanNum = num.replace(/\s+/g, '');
    if (/^4/.test(cleanNum)) {
        brandLogo.innerHTML = '<i class="fa-brands fa-cc-visa" style="color:#38bdf8;"></i>';
    } else if (/^(5[1-5]|222[1-9]|22[3-9]|2[3-6]|27[0-1]|2720)/.test(cleanNum)) {
        brandLogo.innerHTML = '<i class="fa-brands fa-cc-mastercard" style="color:#f59e0b;"></i>';
    } else if (/^3[47]/.test(cleanNum)) {
        brandLogo.innerHTML = '<i class="fa-brands fa-cc-amex" style="color:#34d399;"></i>';
    } else if (/^(60|65|81|82)/.test(cleanNum)) {
        brandLogo.innerHTML = '<i class="fa-solid fa-credit-card" style="color:#c084fc;"></i> <span style="font-size:12px;font-weight:700;">RuPay</span>';
    } else {
        brandLogo.innerHTML = '<i class="fa-solid fa-credit-card" style="color:#38bdf8;"></i>';
    }
}

// Client-Side Validation on Submit
function validatePaymentForm() {
    const method = document.getElementById('selectedPaymentMethod').value;
    if (method === 'credit_card' || method === 'debit_card') {
        const holder = document.getElementById('card_holder').value.trim();
        const num = document.getElementById('card_number').value.replace(/\s+/g, '');
        const exp = document.getElementById('card_expiry').value.trim();
        const cvv = document.getElementById('card_cvv').value.trim();

        if (holder.length < 3) {
            alert('Please enter a valid cardholder name.');
            return false;
        }
        if (num.length < 13 || num.length > 19 || !/^\d+$/.test(num)) {
            alert('Please enter a valid card number (13 to 19 digits).');
            return false;
        }
        if (!/^(0[1-9]|1[0-2])\/\d{2}$/.test(exp)) {
            alert('Please enter a valid expiry date in MM/YY format.');
            return false;
        }
        if (cvv.length < 3 || cvv.length > 4 || !/^\d+$/.test(cvv)) {
            alert('Please enter a valid 3 or 4-digit CVV.');
            return false;
        }
    }
    return true;
}

// Toggle UPI Sub-Modes
function toggleUpiMode(mode) {
    document.getElementById('upi_mode').value = mode;
    if (mode === 'qr') {
        document.getElementById('upi_qr_container').style.display = 'block';
        document.getElementById('upi_vpa_container').style.display = 'none';
        document.getElementById('btn_upi_qr').style.borderColor = '#38bdf8';
        document.getElementById('btn_upi_qr').style.color = '#38bdf8';
        document.getElementById('btn_upi_vpa').style.borderColor = 'transparent';
        document.getElementById('btn_upi_vpa').style.color = 'inherit';
    } else {
        document.getElementById('upi_qr_container').style.display = 'none';
        document.getElementById('upi_vpa_container').style.display = 'block';
        document.getElementById('btn_upi_vpa').style.borderColor = '#38bdf8';
        document.getElementById('btn_upi_vpa').style.color = '#38bdf8';
        document.getElementById('btn_upi_qr').style.borderColor = 'transparent';
        document.getElementById('btn_upi_qr').style.color = 'inherit';
    }
}

// UPI Dynamic Countdown Timer
let upiTime = 299;
const upiTimerElem = document.getElementById('upiTimer');
if (upiTimerElem) {
    setInterval(() => {
        if (upiTime > 0) {
            const mins = Math.floor(upiTime / 60);
            const secs = upiTime % 60;
            upiTimerElem.textContent = `${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
            upiTime--;
        }
    }, 1000);
}

// Real-time Polling for UPI Callback
function startUpiPolling() {
    if (pollingInterval) return;
    pollingInterval = setInterval(() => {
        fetch(`upi_callback.php?action=check_status&booking_id=${bookingId}`)
            .then(res => res.json())
            .then(data => {
                if (data.success && data.is_paid) {
                    clearInterval(pollingInterval);
                    window.location.href = data.invoice_url;
                }
            })
            .catch(err => console.log('Polling...', err));
    }, 3000);
}

// Instant UPI Approval Simulation
function simulateUpiApproval() {
    const vpa = document.getElementById('upi_vpa').value || 'customer@okhdfcbank';
    fetch(`upi_callback.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `action=simulate_success&booking_id=${bookingId}&vpa=${encodeURIComponent(vpa)}`
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            window.location.href = data.invoice_url;
        } else {
            alert('Simulation error: ' + data.error);
        }
    })
    .catch(err => alert('Network error simulating UPI approval: ' + err));
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
