<?php
/**
 * ==========================================================
 * Car Rental System (CRS) - Admin Notifications Center
 * ==========================================================
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireAdmin();

$pdo = getDBConnection();
$message = null;
$error = null;

// Handle Mark As Read Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf_token()) {
        $error = "Security session expired. Please refresh.";
    } else {
        $action = post('action');
        if ($action === 'mark_read') {
            $notifId = (int)post('notification_id');
            mark_notification_as_read($notifId, null, true);
            $message = "Notification marked as read.";
        } elseif ($action === 'mark_all_read') {
            mark_all_notifications_as_read(null, true);
            $message = "All notifications marked as read.";
        }
    }
}

// Fetch admin notifications
$notifications = get_notifications(null, true, 50);
$unreadCount = get_unread_notifications_count(null, true);

$pageTitle = "Admin Notifications Center";
include __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-header">
    <div class="dashboard-title">
        <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 4px;">
            <span class="badge badge-warning"><i class="fa-solid fa-bell"></i> Alerts &amp; Activities</span>
            <?php if ($unreadCount > 0): ?>
                <span class="badge badge-danger"><?= $unreadCount ?> Unread Alert<?= $unreadCount > 1 ? 's' : '' ?></span>
            <?php else: ?>
                <span class="badge badge-success"><i class="fa-solid fa-circle-check"></i> All Caught Up</span>
            <?php endif; ?>
        </div>
        <h1>System Notifications &amp; Alerts</h1>
        <p>Real-time audit alerts for customer registrations, overdue returns, and critical system events.</p>
    </div>
    <div>
        <?php if ($unreadCount > 0): ?>
            <form method="POST" action="notifications.php" style="display: inline-block;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="mark_all_read">
                <button type="submit" class="btn btn-secondary btn-sm">
                    <i class="fa-solid fa-envelope-open-text"></i> Mark All as Read
                </button>
            </form>
        <?php endif; ?>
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

<?php if (empty($notifications)): ?>
    <div class="glass-card" style="text-align: center; padding: 60px 20px;">
        <i class="fa-regular fa-bell-slash" style="font-size: 48px; color: var(--text-muted); margin-bottom: 16px;"></i>
        <h3 style="font-size: 20px; margin-bottom: 8px;">No Notifications</h3>
        <p style="color: var(--text-secondary); font-size: 14px;">You have no new alerts or activity logs at this moment.</p>
    </div>
<?php else: ?>
    <div class="glass-card" style="padding: 0; overflow-x: auto;">
        <div style="display: flex; flex-direction: column;">
            <?php foreach ($notifications as $n): 
                $isUnread = !(bool)$n['is_read'];
                $icon = match($n['notification_type']) {
                    'customer_registration' => 'fa-user-plus',
                    'overdue_alert', 'return_reminder' => 'fa-triangle-exclamation',
                    'vehicle_returned' => 'fa-car-side',
                    default => 'fa-circle-info'
                };
                $iconColor = match($n['notification_type']) {
                    'customer_registration' => '#fbbf24',
                    'overdue_alert', 'return_reminder' => '#f87171',
                    'vehicle_returned' => '#34d399',
                    default => '#38bdf8'
                };
            ?>
                <div style="display: flex; align-items: center; justify-content: space-between; padding: 20px 24px; border-bottom: 1px solid var(--border-color); <?= $isUnread ? 'background: rgba(245, 158, 11, 0.05);' : '' ?> flex-wrap: wrap; gap: 15px;">
                    <div style="display: flex; align-items: flex-start; gap: 16px; max-width: 800px;">
                        <div style="width: 42px; height: 42px; border-radius: 10px; background: rgba(255,255,255,0.05); border: 1px solid var(--border-color); display: flex; align-items: center; justify-content: center; font-size: 18px; color: <?= $iconColor ?>; flex-shrink: 0; margin-top: 2px;">
                            <i class="fa-solid <?= $icon ?>"></i>
                        </div>
                        <div>
                            <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 4px;">
                                <span class="badge" style="background: rgba(255,255,255,0.06); font-size: 11px; text-transform: uppercase;">
                                    <?= e(str_replace('_', ' ', $n['notification_type'])) ?>
                                </span>
                                <?php if ($isUnread): ?>
                                    <span class="badge badge-warning" style="font-size: 10px; font-weight: 700;">NEW</span>
                                <?php endif; ?>
                                <span style="font-size: 12px; color: var(--text-muted);">
                                    <i class="fa-regular fa-clock"></i> <?= format_datetime($n['created_at']) ?>
                                </span>
                            </div>
                            <div style="color: #fff; font-size: 14px; line-height: 1.5;">
                                <?= e($n['message']) ?>
                            </div>
                        </div>
                    </div>

                    <div style="display: flex; align-items: center; gap: 10px;">
                        <?php if ($n['notification_type'] === 'customer_registration'): ?>
                            <a href="<?= url('admin/users.php?status=pending') ?>" class="btn btn-primary btn-sm" style="font-size: 12px; padding: 6px 12px;">
                                <i class="fa-solid fa-user-check"></i> Review Customer
                            </a>
                        <?php endif; ?>

                        <?php if ($isUnread): ?>
                            <form method="POST" action="notifications.php" style="display: inline-block;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="mark_read">
                                <input type="hidden" name="notification_id" value="<?= $n['id'] ?>">
                                <button type="submit" class="btn btn-secondary btn-sm" title="Mark as Read" style="padding: 6px 10px; font-size: 12px;">
                                    <i class="fa-solid fa-check"></i> Read
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
