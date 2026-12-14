<?php
/**
 * ==========================================================
 * Car Rental System (CRS) - Admin Payments & Financial Audits
 * ==========================================================
 * Provides complete transaction logging, revenue tracking,
 * and counter cash collection verification for Cash on Pickup.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireAdmin();

$pdo = getDBConnection();
$message = null;
$error = null;

// ==========================================================
// HANDLE ADMIN CASH COLLECTION VERIFICATION
// ==========================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action') === 'confirm_cash_payment') {
    if (!validate_csrf_token()) {
        $error = "Security session expired. Please refresh and try again.";
    } else {
        $paymentId = (int)post('payment_id');
        $bookingId = (int)post('booking_id');

        try {
            $pdo->beginTransaction();

            // 1. Mark payment as 'paid'
            $stmtPay = $pdo->prepare("
                UPDATE payments 
                SET payment_status = 'paid', payment_date = NOW() 
                WHERE id = :id OR booking_id = :booking_id
            ");
            $stmtPay->execute(['id' => $paymentId, 'booking_id' => $bookingId]);

            // 2. Mark booking as 'paid'
            $stmtBook = $pdo->prepare("
                UPDATE bookings 
                SET payment_status = 'paid' 
                WHERE id = :booking_id
            ");
            $stmtBook->execute(['booking_id' => $bookingId]);

            $pdo->commit();
            $message = "Cash payment for Booking #{$bookingId} has been successfully verified & marked as PAID IN FULL! The official Tax Receipt is now unlocked for the customer.";
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Cash payment confirmation error: " . $e->getMessage());
            $error = "Failed to confirm payment: " . $e->getMessage();
        }
    }
}

// Filter logic
$statusFilter = get('status', 'all');
$whereClause = "";
$params = [];

if ($statusFilter === 'paid') {
    $whereClause = "WHERE p.payment_status = 'paid'";
} elseif ($statusFilter === 'pending') {
    $whereClause = "WHERE p.payment_status = 'pending'";
} elseif ($statusFilter === 'refunded') {
    $whereClause = "WHERE p.payment_status = 'refunded'";
}

$stmt = $pdo->prepare("
    SELECT p.*, p.id AS payment_id, p.payment_method AS method, p.payment_status AS status,
           b.booking_code, b.total_amount AS booking_amount,
           u.name AS user_name, u.phone AS user_phone, u.email AS user_email,
           c.name AS car_name, c.brand AS car_brand
    FROM payments p
    JOIN bookings b ON p.booking_id = b.id
    JOIN users u ON b.user_id = u.id
    JOIN cars c ON b.car_id = c.id
    {$whereClause}
    ORDER BY p.id DESC
");
$stmt->execute($params);
$payments = $stmt->fetchAll();

$totalRevenue = (float)$pdo->query("SELECT SUM(amount) FROM payments WHERE payment_status = 'paid'")->fetchColumn();
$pendingCash  = (float)$pdo->query("SELECT SUM(amount) FROM payments WHERE payment_status = 'pending'")->fetchColumn();
$pendingCount = (int)$pdo->query("SELECT COUNT(*) FROM payments WHERE payment_status = 'pending'")->fetchColumn();
$totalCount   = (int)$pdo->query("SELECT COUNT(*) FROM payments")->fetchColumn();

$pageTitle = "Financial Transactions & Revenue Audits";
include __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-header">
    <div class="dashboard-title">
        <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 4px;">
            <span class="badge badge-warning"><i class="fa-solid fa-receipt"></i> Financial Auditing</span>
            <?php if ($pendingCount > 0): ?>
                <span class="badge badge-warning" style="background: rgba(245, 158, 11, 0.2); color: #fbbf24; border: 1px solid #f59e0b;">
                    <i class="fa-solid fa-hand-holding-dollar"></i> <?= $pendingCount ?> Cash Collection<?= $pendingCount > 1 ? 's' : '' ?> Pending
                </span>
            <?php endif; ?>
        </div>
        <h1>Transactions &amp; Payments</h1>
        <p>Audit trail of all online and cash rental payment transactions with real-time status management.</p>
    </div>
</div>

<?php if ($message): ?>
    <div class="alert alert-success" style="margin-bottom: 24px;">
        <i class="fa-solid fa-circle-check" style="font-size: 20px;"></i>
        <div><?= e($message) ?></div>
    </div>
<?php endif; ?>

<?php if ($error): ?>
    <div class="alert alert-danger" style="margin-bottom: 24px;">
        <i class="fa-solid fa-circle-exclamation" style="font-size: 20px;"></i>
        <div><?= e($error) ?></div>
    </div>
<?php endif; ?>

<!-- Financial Metrics Grid -->
<div class="stat-cards-grid" style="margin-bottom: 24px;">
    <div class="stat-card">
        <div class="stat-card-icon" style="background: rgba(16, 185, 129, 0.15); color: #34d399;">
            <i class="fa-solid fa-wallet"></i>
        </div>
        <div class="stat-card-val"><?= format_currency($totalRevenue) ?></div>
        <div class="stat-card-label">Total Realized Revenue (Paid)</div>
    </div>

    <div class="stat-card">
        <div class="stat-card-icon" style="background: rgba(245, 158, 11, 0.15); color: #fbbf24;">
            <i class="fa-solid fa-hourglass-half"></i>
        </div>
        <div class="stat-card-val"><?= format_currency($pendingCash) ?></div>
        <div class="stat-card-label">Pending Counter Collections (<?= $pendingCount ?>)</div>
    </div>

    <div class="stat-card">
        <div class="stat-card-icon" style="background: rgba(2, 132, 199, 0.15); color: #38bdf8;">
            <i class="fa-solid fa-receipt"></i>
        </div>
        <div class="stat-card-val"><?= count($payments) ?> / <?= $totalCount ?></div>
        <div class="stat-card-label">Filtered Transaction Records</div>
    </div>
</div>

<!-- Status Filters -->
<div style="display: flex; gap: 10px; margin-bottom: 20px; flex-wrap: wrap;">
    <a href="<?= url('admin/payments.php') ?>" class="btn btn-sm <?= ($statusFilter === 'all') ? 'btn-primary' : 'btn-secondary' ?>">
        All (<?= $totalCount ?>)
    </a>
    <a href="<?= url('admin/payments.php?status=paid') ?>" class="btn btn-sm <?= ($statusFilter === 'paid') ? 'btn-primary' : 'btn-secondary' ?>" style="<?= ($statusFilter === 'paid') ? 'background: #10b981;' : '' ?>">
        <i class="fa-solid fa-circle-check"></i> Paid in Full
    </a>
    <a href="<?= url('admin/payments.php?status=pending') ?>" class="btn btn-sm <?= ($statusFilter === 'pending') ? 'btn-primary' : 'btn-secondary' ?>" style="<?= ($statusFilter === 'pending') ? 'background: #f59e0b; color: #000;' : '' ?>">
        <i class="fa-solid fa-clock"></i> Pending Counter (<?= $pendingCount ?>)
    </a>
</div>

<?php if (empty($payments)): ?>
    <div class="glass-card" style="text-align: center; padding: 60px 20px;">
        <i class="fa-solid fa-receipt" style="font-size: 48px; color: var(--text-muted); margin-bottom: 16px;"></i>
        <h3 style="font-size: 20px; margin-bottom: 8px;">No Payments Found</h3>
        <p style="color: var(--text-secondary); font-size: 14px;">No transaction records match the selected filter.</p>
    </div>
<?php else: ?>
    <div class="glass-card" style="padding: 0; overflow-x: auto;">
        <table style="width: 100%; border-collapse: collapse; font-size: 13px; text-align: left;">
            <thead>
                <tr style="background: rgba(255, 255, 255, 0.04); border-bottom: 1px solid var(--border-color); color: var(--text-muted); font-size: 11px; text-transform: uppercase;">
                    <th style="padding: 14px 18px;">Txn ID / Ref</th>
                    <th style="padding: 14px 18px;">Booking</th>
                    <th style="padding: 14px 18px;">Customer</th>
                    <th style="padding: 14px 18px;">Vehicle</th>
                    <th style="padding: 14px 18px;">Method</th>
                    <th style="padding: 14px 18px;">Amount</th>
                    <th style="padding: 14px 18px;">Status</th>
                    <th style="padding: 14px 18px;">Date</th>
                    <th style="padding: 14px 18px; text-align: right;">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($payments as $p): ?>
                    <tr style="border-bottom: 1px solid var(--border-color);">
                        <td style="padding: 14px 18px; font-family: monospace; font-weight: 700; color: #38bdf8;">
                            <?= e($p['transaction_id']) ?>
                        </td>
                        <td style="padding: 14px 18px; font-family: monospace; font-weight: 600;">
                            <a href="<?= url('customer/invoice.php?booking_id=' . $p['booking_id']) ?>" target="_blank" style="color: #fff; text-decoration: underline;">
                                <?= e($p['booking_code']) ?>
                            </a>
                        </td>
                        <td style="padding: 14px 18px;">
                            <div style="font-weight: 600; color: #fff;"><?= e($p['user_name']) ?></div>
                            <div style="font-size: 11px; color: var(--text-muted);"><?= e($p['user_phone']) ?></div>
                        </td>
                        <td style="padding: 14px 18px; color: var(--text-secondary);">
                            <?= e($p['car_brand'] . ' ' . $p['car_name']) ?>
                        </td>
                        <td style="padding: 14px 18px;">
                            <span class="badge badge-info" style="font-size: 11px; text-transform: uppercase;">
                                <?= e(str_replace('_', ' ', $p['payment_method'])) ?>
                            </span>
                        </td>
                        <td style="padding: 14px 18px; font-weight: 700; color: #fff; font-size: 14px;">
                            <?= format_currency($p['amount']) ?>
                        </td>
                        <td style="padding: 14px 18px;">
                            <?= render_status_badge($p['payment_status']) ?>
                        </td>
                        <td style="padding: 14px 18px; font-size: 12px; color: var(--text-muted);">
                            <?= format_datetime($p['payment_date']) ?>
                        </td>
                        <td style="padding: 14px 18px; text-align: right; white-space: nowrap;">
                            <?php if ($p['payment_status'] === 'pending'): ?>
                                <form method="POST" action="payments.php" style="display: inline-block; margin: 0;" onsubmit="return confirm('Confirm receipt of cash for Booking #<?= $p['booking_id'] ?>? This will mark the booking as PAID and unlock the official Tax Receipt.');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="confirm_cash_payment">
                                    <input type="hidden" name="payment_id" value="<?= $p['id'] ?>">
                                    <input type="hidden" name="booking_id" value="<?= $p['booking_id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-primary" style="background: linear-gradient(135deg, #10b981, #059669); font-size: 11px; padding: 6px 12px;">
                                        <i class="fa-solid fa-hand-holding-dollar"></i> Collect Cash &amp; Confirm
                                    </button>
                                </form>
                            <?php else: ?>
                                <a href="<?= url('customer/invoice.php?booking_id=' . $p['booking_id']) ?>" target="_blank" class="btn btn-secondary btn-sm" style="font-size: 11px; padding: 5px 10px;">
                                    <i class="fa-solid fa-file-invoice"></i> View Tax Invoice
                                </a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
