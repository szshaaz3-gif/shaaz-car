<?php
/**
 * ==========================================================
 * Car Rental System (CRS) - Admin Customer Approval & Directory
 * ==========================================================
 * Provides complete customer account verification & approval workflow:
 * - Review pending customer applications
 * - Approve or Reject customer registrations
 * - Block or Unblock accounts
 * - Issue automated customer notifications upon status change
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireAdmin();

$pdo = getDBConnection();
$message = null;
$error = null;

// ==========================================================
// HANDLE CUSTOMER APPROVAL & STATUS ACTIONS
// ==========================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf_token()) {
        $error = "Security session expired. Please refresh and try again.";
    } else {
        $action = post('action');
        $userId = (int)post('user_id');
        $adminId = getLoggedInId();

        // Fetch user to confirm existence
        $stmtUser = $pdo->prepare("SELECT id, name, email, phone, driving_license_no FROM users WHERE id = :id LIMIT 1");
        $stmtUser->execute(['id' => $userId]);
        $targetUser = $stmtUser->fetch();

        if (!$targetUser) {
            $error = "Selected customer record not found.";
        } else {
            // 1. APPROVE CUSTOMER
            if ($action === 'approve_customer') {
                try {
                    $stmtApprove = $pdo->prepare("UPDATE users SET status = 'approved' WHERE id = :id");
                    $stmtApprove->execute(['id' => $userId]);

                    // Send customer notification
                    create_notification(
                        $userId,
                        "Your account registration has been approved by the administrator! You are now verified to reserve luxury vehicles.",
                        "account_approved"
                    );

                    // Record Audit Log Entry
                    log_audit_action(
                        $adminId,
                        'customer_approved',
                        'user',
                        $userId,
                        "Approved customer account for '{$targetUser['name']}' ({$targetUser['email']}, Phone: {$targetUser['phone']}, DL: {$targetUser['driving_license_no']})."
                    );

                    $message = "Customer account for '{$targetUser['name']}' ({$targetUser['email']}) has been APPROVED successfully!";
                } catch (Exception $e) {
                    error_log("Approve Customer Error: " . $e->getMessage());
                    $error = "Failed to approve customer account.";
                }
            }

            // 2. REJECT CUSTOMER
            elseif ($action === 'reject_customer') {
                try {
                    $stmtReject = $pdo->prepare("UPDATE users SET status = 'rejected' WHERE id = :id");
                    $stmtReject->execute(['id' => $userId]);

                    // Send customer notification
                    create_notification(
                        $userId,
                        "Your account registration was reviewed and rejected by the administrator. Please contact support.",
                        "account_rejected"
                    );

                    // Record Audit Log Entry
                    log_audit_action(
                        $adminId,
                        'customer_rejected',
                        'user',
                        $userId,
                        "Rejected customer registration for '{$targetUser['name']}' ({$targetUser['email']}, Phone: {$targetUser['phone']})."
                    );

                    $message = "Customer account for '{$targetUser['name']}' has been marked as REJECTED.";
                } catch (Exception $e) {
                    error_log("Reject Customer Error: " . $e->getMessage());
                    $error = "Failed to reject customer account.";
                }
            }

            // 3. BLOCK / SUSPEND CUSTOMER
            elseif ($action === 'block_customer') {
                try {
                    $stmtBlock = $pdo->prepare("UPDATE users SET status = 'blocked' WHERE id = :id");
                    $stmtBlock->execute(['id' => $userId]);

                    // Record Audit Log Entry
                    log_audit_action(
                        $adminId,
                        'customer_blocked',
                        'user',
                        $userId,
                        "Suspended/Blocked customer account for '{$targetUser['name']}' ({$targetUser['email']})."
                    );

                    $message = "Customer account for '{$targetUser['name']}' has been SUSPENDED/BLOCKED.";
                } catch (Exception $e) {
                    $error = "Failed to block customer account.";
                }
            }

            // 4. UNBLOCK / RE-ACTIVATE CUSTOMER
            elseif ($action === 'unblock_customer') {
                try {
                    $stmtUnblock = $pdo->prepare("UPDATE users SET status = 'approved' WHERE id = :id");
                    $stmtUnblock->execute(['id' => $userId]);

                    create_notification(
                        $userId,
                        "Your customer account has been re-activated by the administrator. You can now reserve fleet vehicles.",
                        "account_approved"
                    );

                    // Record Audit Log Entry
                    log_audit_action(
                        $adminId,
                        'customer_approved',
                        'user',
                        $userId,
                        "Unblocked/Re-activated customer account for '{$targetUser['name']}' ({$targetUser['email']})."
                    );

                    $message = "Customer account for '{$targetUser['name']}' has been RE-ACTIVATED successfully!";
                } catch (Exception $e) {
                    $error = "Failed to unblock customer account.";
                }
            }
        }
    }
}

// Filter logic
$currentFilter = get('status', 'all');
$whereClause = "";
$params = [];

if ($currentFilter === 'pending') {
    $whereClause = "WHERE u.status = 'pending'";
} elseif ($currentFilter === 'approved') {
    $whereClause = "WHERE u.status IN ('approved', 'active')";
} elseif ($currentFilter === 'rejected') {
    $whereClause = "WHERE u.status IN ('rejected', 'blocked', 'inactive')";
}

// Query all customers with booking statistics
$stmtUsers = $pdo->prepare("
    SELECT u.*, 
           COUNT(b.id) AS total_bookings,
           SUM(CASE WHEN (b.booking_status IN ('completed', 'returned') OR b.actual_return_date IS NOT NULL) THEN 1 ELSE 0 END) AS completed_rentals
    FROM users u
    LEFT JOIN bookings b ON u.id = b.user_id
    {$whereClause}
    GROUP BY u.id
    ORDER BY 
        CASE WHEN u.status = 'pending' THEN 0 ELSE 1 END,
        u.id DESC
");
$stmtUsers->execute($params);
$users = $stmtUsers->fetchAll();

// Calculate status metrics for filter tabs
$totalCount = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
$pendingCount = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE status = 'pending'")->fetchColumn();
$approvedCount = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE status IN ('approved', 'active')")->fetchColumn();
$rejectedCount = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE status IN ('rejected', 'blocked', 'inactive')")->fetchColumn();

$pageTitle = "Manage Customers & Approvals";
include __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-header">
    <div class="dashboard-title">
        <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 4px;">
            <span class="badge badge-warning"><i class="fa-solid fa-users"></i> Customer Registry</span>
            <?php if ($pendingCount > 0): ?>
                <span class="badge badge-warning" style="background: rgba(245, 158, 11, 0.2); border: 1px solid #f59e0b; color: #fbbf24; animation: pulse 2s infinite;">
                    <i class="fa-solid fa-user-clock"></i> <?= $pendingCount ?> Approval<?= $pendingCount > 1 ? 's' : '' ?> Pending
                </span>
            <?php else: ?>
                <span class="badge badge-success"><i class="fa-solid fa-circle-check"></i> Accounts Verified</span>
            <?php endif; ?>
        </div>
        <h1>Customer Account Management</h1>
        <p>Review new customer registrations, approve or decline portal access, and inspect driving credentials.</p>
    </div>
</div>

<?php if ($message): ?>
    <div class="alert alert-success" style="margin-bottom: 20px;">
        <i class="fa-solid fa-circle-check" style="font-size: 18px; margin-top: 2px;"></i>
        <div><?= e($message) ?></div>
    </div>
<?php endif; ?>

<?php if ($error): ?>
    <div class="alert alert-danger" style="margin-bottom: 20px;">
        <i class="fa-solid fa-circle-exclamation" style="font-size: 18px; margin-top: 2px;"></i>
        <div><?= e($error) ?></div>
    </div>
<?php endif; ?>

<?php if ($pendingCount > 0 && $currentFilter !== 'pending'): ?>
    <div class="alert alert-warning" style="margin-bottom: 24px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; background: rgba(245, 158, 11, 0.1); border: 1px solid rgba(245, 158, 11, 0.3);">
        <div style="display: flex; align-items: center; gap: 12px;">
            <i class="fa-solid fa-user-clock" style="font-size: 22px; color: #fbbf24;"></i>
            <div>
                <strong style="color: #fff;">Pending Customer Approvals:</strong> 
                You have <strong style="color: #fbbf24;"><?= $pendingCount ?> new registration<?= $pendingCount > 1 ? 's' : '' ?></strong> awaiting your review and approval.
            </div>
        </div>
        <a href="users.php?status=pending" class="btn btn-warning btn-sm" style="background: #f59e0b; color: #000; font-weight: 700; border: none;">
            <i class="fa-solid fa-user-check"></i> Review Pending Registrations
        </a>
    </div>
<?php endif; ?>

<!-- Filter Tabs -->
<div style="display: flex; gap: 8px; margin-bottom: 20px; flex-wrap: wrap;">
    <a href="users.php?status=all" class="btn btn-sm <?= ($currentFilter === 'all') ? 'btn-primary' : 'btn-secondary' ?>">
        All Customers (<?= $totalCount ?>)
    </a>
    <a href="users.php?status=pending" class="btn btn-sm <?= ($currentFilter === 'pending') ? 'btn-primary' : 'btn-secondary' ?>" style="<?= ($currentFilter === 'pending') ? '' : 'color: #fbbf24;' ?>">
        <i class="fa-solid fa-user-clock"></i> Pending Approval (<?= $pendingCount ?>)
    </a>
    <a href="users.php?status=approved" class="btn btn-sm <?= ($currentFilter === 'approved') ? 'btn-primary' : 'btn-secondary' ?>" style="<?= ($currentFilter === 'approved') ? '' : 'color: #34d399;' ?>">
        <i class="fa-solid fa-user-check"></i> Approved &amp; Active (<?= $approvedCount ?>)
    </a>
    <a href="users.php?status=rejected" class="btn btn-sm <?= ($currentFilter === 'rejected') ? 'btn-primary' : 'btn-secondary' ?>" style="<?= ($currentFilter === 'rejected') ? '' : 'color: #f87171;' ?>">
        <i class="fa-solid fa-user-xmark"></i> Rejected / Blocked (<?= $rejectedCount ?>)
    </a>
</div>

<div class="glass-card" style="padding: 0; overflow-x: auto;">
    <table style="width: 100%; border-collapse: collapse; font-size: 14px; text-align: left;">
        <thead>
            <tr style="background: rgba(255, 255, 255, 0.04); border-bottom: 1px solid var(--border-color); color: var(--text-muted); font-size: 12px; text-transform: uppercase;">
                <th style="padding: 16px 20px;">#ID</th>
                <th style="padding: 16px 20px;">Customer Name</th>
                <th style="padding: 16px 20px;">Contact (Email &amp; Phone)</th>
                <th style="padding: 16px 20px;">Driving License &amp; Address</th>
                <th style="padding: 16px 20px;">Registered Date</th>
                <th style="padding: 16px 20px;">Rental History</th>
                <th style="padding: 16px 20px;">Status</th>
                <th style="padding: 16px 20px; text-align: right;">Approval Action</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($users)): ?>
                <tr>
                    <td colspan="8" style="text-align: center; padding: 40px; color: var(--text-muted);">
                        No customer registrations found under this filter.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($users as $u): ?>
                    <tr style="border-bottom: 1px solid var(--border-color); <?= ($u['status'] === 'pending') ? 'background: rgba(245, 158, 11, 0.04);' : '' ?>">
                        <td style="padding: 16px 20px; font-weight: 700; color: var(--text-muted);">#<?= $u['id'] ?></td>
                        
                        <td style="padding: 16px 20px;">
                            <strong style="color: #fff; font-size: 15px;"><?= e($u['name']) ?></strong>
                            <?php if ($u['status'] === 'pending'): ?>
                                <div style="font-size: 11px; color: #fbbf24; font-weight: 600;"><i class="fa-solid fa-hourglass-half"></i> New Registration</div>
                            <?php endif; ?>
                        </td>

                        <td style="padding: 16px 20px; font-size: 13px;">
                            <div style="color: #38bdf8;"><i class="fa-solid fa-envelope"></i> <?= e($u['email']) ?></div>
                            <div style="color: var(--text-secondary); margin-top: 2px;"><i class="fa-solid fa-phone"></i> <?= e($u['phone']) ?></div>
                        </td>

                        <td style="padding: 16px 20px; font-size: 13px;">
                            <div>
                                <span style="color: var(--text-muted); font-size: 11px;">DL No:</span>
                                <strong style="font-family: monospace; color: #34d399;"><?= e($u['driving_license_no'] ?: 'Not Provided') ?></strong>
                            </div>
                            <div style="color: var(--text-muted); font-size: 11px; margin-top: 2px; max-width: 220px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;" title="<?= e($u['address'] ?? '') ?>">
                                <i class="fa-solid fa-location-dot"></i> <?= e($u['address'] ?: 'No address specified') ?>
                            </div>
                        </td>

                        <td style="padding: 16px 20px; font-size: 13px; color: var(--text-secondary);">
                            <?= format_datetime($u['created_at']) ?>
                        </td>

                        <td style="padding: 16px 20px;">
                            <span class="badge badge-info"><?= $u['total_bookings'] ?> Bookings</span>
                        </td>

                        <td style="padding: 16px 20px;">
                            <?= render_status_badge($u['status']) ?>
                        </td>

                        <td style="padding: 16px 20px; text-align: right; white-space: nowrap;">
                            <?php if ($u['status'] === 'pending'): ?>
                                <!-- Approve Button -->
                                <form method="POST" action="users.php" style="display: inline-block;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="approve_customer">
                                    <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                    <button type="submit" class="btn btn-primary btn-sm" style="background: linear-gradient(135deg, #10b981, #059669); font-weight: 700; padding: 6px 12px; font-size: 12px;">
                                        <i class="fa-solid fa-user-check"></i> Approve
                                    </button>
                                </form>

                                <!-- Reject Button -->
                                <form method="POST" action="users.php" style="display: inline-block; margin-left: 4px;" onsubmit="return confirm('Reject registration for customer <?= e($u['name']) ?>?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="reject_customer">
                                    <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                    <button type="submit" class="btn btn-secondary btn-sm" style="color: #f87171; border-color: rgba(239, 68, 68, 0.3); padding: 6px 12px; font-size: 12px;">
                                        <i class="fa-solid fa-user-xmark"></i> Reject
                                    </button>
                                </form>
                            <?php elseif ($u['status'] === 'approved' || $u['status'] === 'active'): ?>
                                <form method="POST" action="users.php" style="display: inline-block;" onsubmit="return confirm('Suspend/block customer <?= e($u['name']) ?>?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="block_customer">
                                    <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                    <button type="submit" class="btn btn-secondary btn-sm" style="color: #f87171; border-color: rgba(239, 68, 68, 0.3); padding: 6px 10px; font-size: 12px;" title="Suspend Customer Account">
                                        <i class="fa-solid fa-ban"></i> Suspend
                                    </button>
                                </form>
                            <?php else: ?>
                                <form method="POST" action="users.php" style="display: inline-block;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="approve_customer">
                                    <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                    <button type="submit" class="btn btn-secondary btn-sm" style="color: #34d399; border-color: rgba(16, 185, 129, 0.3); padding: 6px 10px; font-size: 12px;" title="Re-approve Customer">
                                        <i class="fa-solid fa-rotate-left"></i> Re-Approve
                                    </button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
