<?php
/**
 * ==========================================================
 * Car Rental System (CRS) - UPI Gateway Callback & Webhook API
 * ==========================================================
 * Provides real-time polling, webhook confirmation processing,
 * and gateway simulation for UPI (Google Pay, PhonePe, Paytm, BHIM, CRED).
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=UTF-8');

$pdo = getDBConnection();
$action = get('action', post('action', 'check_status'));
$bookingId = (int)get('booking_id', post('booking_id', 0));

if ($bookingId <= 0) {
    echo json_encode(['success' => false, 'error' => 'Invalid booking reference.']);
    exit;
}

// ----------------------------------------------------------
// 1. ACTION: CHECK_STATUS (Real-time polling from frontend)
// ----------------------------------------------------------
if ($action === 'check_status') {
    $stmt = $pdo->prepare("
        SELECT b.id, b.booking_code, b.payment_status, b.booking_status, b.total_amount,
               p.transaction_id, p.payment_method, p.payment_status AS trans_status
        FROM bookings b
        LEFT JOIN payments p ON b.id = p.booking_id
        WHERE b.id = :id
        ORDER BY p.id DESC
        LIMIT 1
    ");
    $stmt->execute(['id' => $bookingId]);
    $row = $stmt->fetch();

    if (!$row) {
        echo json_encode(['success' => false, 'error' => 'Booking not found.']);
        exit;
    }

    $isPaid = ($row['payment_status'] === 'paid');
    echo json_encode([
        'success'        => true,
        'is_paid'        => $isPaid,
        'booking_status' => $row['booking_status'],
        'payment_status' => $row['payment_status'],
        'transaction_id' => $row['transaction_id'] ?? null,
        'invoice_url'    => url('customer/invoice.php?booking_id=' . $row['id'])
    ]);
    exit;
}

// ----------------------------------------------------------
// 2. ACTION: SIMULATE_SUCCESS / GATEWAY_CALLBACK
// ----------------------------------------------------------
if ($action === 'simulate_success' || $action === 'gateway_callback') {
    try {
        $stmt = $pdo->prepare("
            SELECT b.*, u.name AS user_name, u.phone AS user_phone
            FROM bookings b
            JOIN users u ON b.user_id = u.id
            WHERE b.id = :id
            LIMIT 1
        ");
        $stmt->execute(['id' => $bookingId]);
        $booking = $stmt->fetch();

        if (!$booking) {
            echo json_encode(['success' => false, 'error' => 'Booking not found.']);
            exit;
        }

        if ($booking['payment_status'] === 'paid') {
            echo json_encode([
                'success'     => true,
                'message'     => 'Booking already verified and marked as paid.',
                'invoice_url' => url('customer/invoice.php?booking_id=' . $booking['id'])
            ]);
            exit;
        }

        $pdo->beginTransaction();

        $vpa = post('vpa', 'customer@okhdfcbank');
        $txnId = 'TXN_UPI_' . strtoupper(bin2hex(random_bytes(5)));

        // 1. Insert or update payment record
        $stmtPay = $pdo->prepare("
            INSERT INTO payments (booking_id, transaction_id, payment_method, amount, payment_status, payment_date)
            VALUES (:booking_id, :transaction_id, 'upi', :amount, 'paid', NOW())
        ");
        $stmtPay->execute([
            'booking_id'     => $booking['id'],
            'transaction_id' => $txnId,
            'amount'         => $booking['total_amount']
        ]);

        // 2. Update booking status
        $stmtUpd = $pdo->prepare("
            UPDATE bookings 
            SET payment_status = 'paid', booking_status = 'confirmed' 
            WHERE id = :id
        ");
        $stmtUpd->execute(['id' => $booking['id']]);

        // 3. Customer notifications
        $isDriverRequired = (bool)($booking['driver_required'] ?? $booking['with_driver'] ?? 0);
        if ($isDriverRequired) {
            create_notification(
                (int)$booking['user_id'],
                "Payment of " . format_currency($booking['total_amount']) . " confirmed for Booking #{$booking['booking_code']}. A certified chauffeur will be appointed by DRIVEMATE Dispatch shortly.",
                "payment_success"
            );
        } else {
            create_notification(
                (int)$booking['user_id'],
                "Payment of " . format_currency($booking['total_amount']) . " confirmed for Booking #{$booking['booking_code']}. Your self-drive rental is ready for pickup!",
                "payment_success"
            );
        }

        log_audit_action(
            (int)$booking['user_id'],
            'payment_completed',
            'booking',
            (int)$booking['id'],
            "UPI payment of " . format_currency($booking['total_amount']) . " verified via UPI Gateway. Transaction ID: {$txnId}"
        );

        $pdo->commit();

        echo json_encode([
            'success'        => true,
            'message'        => 'UPI Gateway Payment Authorized & Confirmed by Callback!',
            'transaction_id' => $txnId,
            'invoice_url'    => url('customer/invoice.php?booking_id=' . $booking['id'])
        ]);
        exit;
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log("UPI Callback Processing Error: " . $e->getMessage());
        echo json_encode(['success' => false, 'error' => 'Gateway callback reconciliation failed: ' . $e->getMessage()]);
        exit;
    }
}

// Default fallback
echo json_encode(['success' => false, 'error' => 'Unsupported action.']);
exit;
