<?php
/**
 * ==========================================================
 * Car Rental System (CRS) - Security & Compliance Audit Trail
 * ==========================================================
 * Provides complete audit logging and traceability for all administrative actions:
 * - Customer approvals, rejections, blocks & activations
 * - Driver approvals, rejections, additions, edits & deletions
 * - Vehicle fleet enrollments, specification edits & deletions
 * - Chauffeur assignments & booking status changes
 * - Vehicle return check-ins & customer overdue return reminders
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireAdmin();

$pdo = getDBConnection();

// Filters & Pagination
$actionFilter = get('action_type', 'all');
$targetFilter = get('target_type', 'all');
$searchQuery  = trim(get('q', ''));
$page         = max(1, (int)get('page', 1));
$limit        = 25;
$offset       = ($page - 1) * $limit;

// Build query
$where = [];
$params = [];

if ($actionFilter !== 'all' && !empty($actionFilter)) {
    $where[] = "al.action_type = :action_type";
    $params['action_type'] = $actionFilter;
}

if ($targetFilter !== 'all' && !empty($targetFilter)) {
    $where[] = "al.target_type = :target_type";
    $params['target_type'] = $targetFilter;
}

if (!empty($searchQuery)) {
    $where[] = "(al.details LIKE :search OR adm.username LIKE :search2 OR adm.email LIKE :search3 OR al.ip_address LIKE :search4)";
    $params['search'] = "%{$searchQuery}%";
    $params['search2'] = "%{$searchQuery}%";
    $params['search3'] = "%{$searchQuery}%";
    $params['search4'] = "%{$searchQuery}%";
}

$whereSql = !empty($where) ? "WHERE " . implode(" AND ", $where) : "";

// Total count for pagination
$countSql = "
    SELECT COUNT(*) 
    FROM audit_logs al
    LEFT JOIN admins adm ON al.admin_id = adm.id
    {$whereSql}
";
$stmtCount = $pdo->prepare($countSql);
$stmtCount->execute($params);
$totalRecords = (int)$stmtCount->fetchColumn();
$totalPages = max(1, ceil($totalRecords / $limit));

// Fetch paginated logs
$dataSql = "
    SELECT al.*, adm.username AS admin_name, adm.email AS admin_email, adm.role AS admin_role
    FROM audit_logs al
    LEFT JOIN admins adm ON al.admin_id = adm.id
    {$whereSql}
    ORDER BY al.id DESC
    LIMIT :limit OFFSET :offset
";
$stmtLogs = $pdo->prepare($dataSql);
foreach ($params as $k => $v) {
    $stmtLogs->bindValue($k, $v);
}
$stmtLogs->bindValue('limit', $limit, PDO::PARAM_INT);
$stmtLogs->bindValue('offset', $offset, PDO::PARAM_INT);
$stmtLogs->execute();
$auditLogs = $stmtLogs->fetchAll();

// KPIs
$totalLogsCount = (int)$pdo->query("SELECT COUNT(*) FROM audit_logs")->fetchColumn();
$todayLogsCount = (int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE DATE(created_at) = CURDATE()")->fetchColumn();
$approvalCount = (int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action_type IN ('customer_approved', 'driver_approved')")->fetchColumn();
$reminderCount = (int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action_type IN ('overdue_reminder_sent', 'vehicle_returned')")->fetchColumn();

// Action types list for dropdown filter
$actionTypesList = [
    'customer_approved'       => 'Customer Approved',
    'customer_rejected'       => 'Customer Rejected',
    'customer_blocked'        => 'Customer Blocked',
    'customer_activated'      => 'Customer Activated',
    'driver_approved'         => 'Driver Approved',
    'driver_rejected'         => 'Driver Rejected',
    'driver_added'            => 'Driver Enrolled',
    'driver_updated'          => 'Driver Updated',
    'driver_deleted'          => 'Driver Deleted',
    'car_added'               => 'Vehicle Added',
    'car_updated'             => 'Vehicle Updated',
    'car_deleted'             => 'Vehicle Deleted',
    'driver_assigned'         => 'Chauffeur Dispatched',
    'booking_status_updated'  => 'Booking Status Changed',
    'vehicle_returned'        => 'Vehicle Return Recorded',
    'overdue_reminder_sent'   => 'Overdue Reminder Sent'
];

$pageTitle = "Audit Trail & Compliance Logs";
include __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-header">
    <div class="dashboard-title">
        <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 4px; flex-wrap: wrap;">
            <span class="badge badge-warning"><i class="fa-solid fa-clipboard-check"></i> System Audit Log</span>
            <span class="badge badge-success"><i class="fa-solid fa-shield-halved"></i> Immutable Compliance Record</span>
            <span class="badge badge-info"><i class="fa-solid fa-clock-rotate-left"></i> Real-time Activity</span>
        </div>
        <h1>Security &amp; Administrative Audit Trail</h1>
        <p>Comprehensive, timestamped activity trail tracking customer verifications, driver approvals, fleet compliance, car returns, and overdue reminder dispatches.</p>
    </div>
</div>

<!-- KPI Cards Grid -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 20px; margin-bottom: 24px;">
    <div class="glass-card" style="padding: 20px; display: flex; align-items: center; gap: 16px;">
        <div style="width: 48px; height: 48px; border-radius: 12px; background: rgba(56, 189, 248, 0.15); display: flex; align-items: center; justify-content: center; font-size: 22px; color: #38bdf8;">
            <i class="fa-solid fa-list-check"></i>
        </div>
        <div>
            <div style="font-size: 24px; font-weight: 800; color: #fff;"><?= number_format($totalLogsCount) ?></div>
            <div style="font-size: 12px; color: var(--text-secondary); text-transform: uppercase; letter-spacing: 0.5px;">Total Logged Events</div>
        </div>
    </div>

    <div class="glass-card" style="padding: 20px; display: flex; align-items: center; gap: 16px;">
        <div style="width: 48px; height: 48px; border-radius: 12px; background: rgba(16, 185, 129, 0.15); display: flex; align-items: center; justify-content: center; font-size: 22px; color: #34d399;">
            <i class="fa-solid fa-calendar-day"></i>
        </div>
        <div>
            <div style="font-size: 24px; font-weight: 800; color: #34d399;"><?= number_format($todayLogsCount) ?></div>
            <div style="font-size: 12px; color: var(--text-secondary); text-transform: uppercase; letter-spacing: 0.5px;">Today's Admin Actions</div>
        </div>
    </div>

    <div class="glass-card" style="padding: 20px; display: flex; align-items: center; gap: 16px;">
        <div style="width: 48px; height: 48px; border-radius: 12px; background: rgba(245, 158, 11, 0.15); display: flex; align-items: center; justify-content: center; font-size: 22px; color: #fbbf24;">
            <i class="fa-solid fa-user-check"></i>
        </div>
        <div>
            <div style="font-size: 24px; font-weight: 800; color: #fbbf24;"><?= number_format($approvalCount) ?></div>
            <div style="font-size: 12px; color: var(--text-secondary); text-transform: uppercase; letter-spacing: 0.5px;">Approvals Executed</div>
        </div>
    </div>

    <div class="glass-card" style="padding: 20px; display: flex; align-items: center; gap: 16px;">
        <div style="width: 48px; height: 48px; border-radius: 12px; background: rgba(168, 85, 247, 0.15); display: flex; align-items: center; justify-content: center; font-size: 22px; color: #c084fc;">
            <i class="fa-solid fa-bell"></i>
        </div>
        <div>
            <div style="font-size: 24px; font-weight: 800; color: #c084fc;"><?= number_format($reminderCount) ?></div>
            <div style="font-size: 12px; color: var(--text-secondary); text-transform: uppercase; letter-spacing: 0.5px;">Returns &amp; Reminders</div>
        </div>
    </div>
</div>

<!-- Filters Bar -->
<div class="glass-card" style="padding: 20px; margin-bottom: 24px;">
    <form method="GET" action="audit_logs.php" style="display: grid; grid-template-columns: 2fr 1.2fr 1fr auto auto; gap: 14px; align-items: flex-end;">
        <div class="form-group" style="margin-bottom: 0;">
            <label class="form-label" style="font-size: 12px;">Search Details, Admin, IP Address</label>
            <input type="text" name="q" value="<?= e($searchQuery) ?>" class="form-control" placeholder="Search keywords...">
        </div>

        <div class="form-group" style="margin-bottom: 0;">
            <label class="form-label" style="font-size: 12px;">Action Type</label>
            <select name="action_type" class="form-control">
                <option value="all">All Action Types</option>
                <?php foreach ($actionTypesList as $k => $label): ?>
                    <option value="<?= e($k) ?>" <?= ($actionFilter === $k) ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group" style="margin-bottom: 0;">
            <label class="form-label" style="font-size: 12px;">Target Entity</label>
            <select name="target_type" class="form-control">
                <option value="all">All Entities</option>
                <option value="user" <?= ($targetFilter === 'user') ? 'selected' : '' ?>>Customer / User</option>
                <option value="driver" <?= ($targetFilter === 'driver') ? 'selected' : '' ?>>Chauffeur / Driver</option>
                <option value="car" <?= ($targetFilter === 'car') ? 'selected' : '' ?>>Vehicle Fleet</option>
                <option value="booking" <?= ($targetFilter === 'booking') ? 'selected' : '' ?>>Booking / Trip</option>
            </select>
        </div>

        <button type="submit" class="btn btn-primary" style="height: 42px; padding: 0 20px; font-weight: 700;">
            <i class="fa-solid fa-filter"></i> Filter
        </button>

        <?php if ($actionFilter !== 'all' || $targetFilter !== 'all' || !empty($searchQuery)): ?>
            <a href="audit_logs.php" class="btn btn-secondary" style="height: 42px; padding: 0 16px; display: flex; align-items: center; justify-content: center;" title="Reset Filters">
                <i class="fa-solid fa-rotate-left"></i>
            </a>
        <?php endif; ?>
    </form>
</div>

<!-- Logs Table -->
<div class="glass-card" style="padding: 0; overflow-x: auto;">
    <table style="width: 100%; border-collapse: collapse; font-size: 14px; text-align: left;">
        <thead>
            <tr style="background: rgba(255, 255, 255, 0.04); border-bottom: 1px solid var(--border-color); color: var(--text-muted); font-size: 12px; text-transform: uppercase;">
                <th style="padding: 16px 20px; width: 170px;">Timestamp</th>
                <th style="padding: 16px 20px; width: 180px;">Administrator</th>
                <th style="padding: 16px 20px; width: 190px;">Action Performed</th>
                <th style="padding: 16px 20px; width: 140px;">Target Entity</th>
                <th style="padding: 16px 20px;">Audit Description &amp; Details</th>
                <th style="padding: 16px 20px; width: 130px; text-align: right;">IP Address</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($auditLogs)): ?>
                <tr>
                    <td colspan="6" style="text-align: center; padding: 50px 20px; color: var(--text-muted);">
                        <i class="fa-solid fa-file-circle-check" style="font-size: 32px; color: rgba(255,255,255,0.1); margin-bottom: 12px; display: block;"></i>
                        No audit records found matching the specified filter criteria.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($auditLogs as $log): 
                    $action = $log['action_type'];
                    $badgeStyle = "background: rgba(56, 189, 248, 0.15); color: #38bdf8; border: 1px solid rgba(56, 189, 248, 0.3);";
                    $icon = "fa-circle-info";

                    if (strpos($action, 'approved') !== false || strpos($action, 'activated') !== false || strpos($action, 'returned') !== false) {
                        $badgeStyle = "background: rgba(16, 185, 129, 0.15); color: #34d399; border: 1px solid rgba(16, 185, 129, 0.3);";
                        $icon = "fa-circle-check";
                    } elseif (strpos($action, 'rejected') !== false || strpos($action, 'blocked') !== false || strpos($action, 'deleted') !== false) {
                        $badgeStyle = "background: rgba(239, 68, 68, 0.15); color: #f87171; border: 1px solid rgba(239, 68, 68, 0.3);";
                        $icon = "fa-circle-xmark";
                    } elseif (strpos($action, 'reminder') !== false) {
                        $badgeStyle = "background: rgba(245, 158, 11, 0.15); color: #fbbf24; border: 1px solid rgba(245, 158, 11, 0.3);";
                        $icon = "fa-bell";
                    } elseif (strpos($action, 'driver') !== false) {
                        $badgeStyle = "background: rgba(168, 85, 247, 0.15); color: #c084fc; border: 1px solid rgba(168, 85, 247, 0.3);";
                        $icon = "fa-user-tie";
                    }
                ?>
                    <tr style="border-bottom: 1px solid var(--border-color);">
                        <!-- Timestamp -->
                        <td style="padding: 16px 20px; font-size: 13px;">
                            <div style="font-weight: 700; color: #fff;">
                                <?= date('d M Y', strtotime($log['created_at'])) ?>
                            </div>
                            <div style="font-size: 11px; font-family: monospace; color: var(--text-muted); margin-top: 2px;">
                                <i class="fa-solid fa-clock"></i> <?= date('h:i:s A', strtotime($log['created_at'])) ?>
                            </div>
                        </td>

                        <!-- Administrator -->
                        <td style="padding: 16px 20px;">
                            <div style="font-weight: 600; color: #fff;">
                                <?= e($log['admin_name'] ?: 'Admin #' . $log['admin_id']) ?>
                            </div>
                            <div style="font-size: 11px; color: var(--text-secondary);">
                                <?= e($log['admin_email'] ?: 'System Role') ?>
                            </div>
                        </td>

                        <!-- Action Performed -->
                        <td style="padding: 16px 20px;">
                            <span class="badge" style="<?= $badgeStyle ?> font-size: 11px; display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px;">
                                <i class="fa-solid <?= $icon ?>"></i>
                                <?= e(ucwords(str_replace('_', ' ', $log['action_type']))) ?>
                            </span>
                        </td>

                        <!-- Target Entity -->
                        <td style="padding: 16px 20px; font-size: 12px;">
                            <div style="text-transform: uppercase; font-weight: 700; color: #38bdf8; letter-spacing: 0.5px;">
                                <?= e($log['target_type']) ?>
                            </div>
                            <?php if ($log['target_id']): ?>
                                <div style="font-family: monospace; color: var(--text-muted); font-size: 11px;">
                                    Ref ID #<?= (int)$log['target_id'] ?>
                                </div>
                            <?php endif; ?>
                        </td>

                        <!-- Details -->
                        <td style="padding: 16px 20px; font-size: 13px; color: var(--text-primary); line-height: 1.5;">
                            <?= e($log['details']) ?>
                        </td>

                        <!-- IP Address -->
                        <td style="padding: 16px 20px; text-align: right; font-family: monospace; font-size: 12px; color: var(--text-muted);">
                            <?= e($log['ip_address'] ?: '127.0.0.1') ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- Pagination Controls -->
<?php if ($totalPages > 1): ?>
    <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 24px; flex-wrap: wrap; gap: 14px;">
        <div style="font-size: 13px; color: var(--text-secondary);">
            Showing page <strong><?= $page ?></strong> of <strong><?= $totalPages ?></strong> (Total <strong><?= $totalRecords ?></strong> audit events)
        </div>

        <div style="display: flex; gap: 6px;">
            <?php if ($page > 1): ?>
                <a href="audit_logs.php?page=<?= $page - 1 ?>&action_type=<?= urlencode($actionFilter) ?>&target_type=<?= urlencode($targetFilter) ?>&q=<?= urlencode($searchQuery) ?>" class="btn btn-secondary btn-sm">
                    <i class="fa-solid fa-chevron-left"></i> Previous
                </a>
            <?php endif; ?>

            <?php for ($p = max(1, $page - 2); $p <= min($totalPages, $page + 2); $p++): ?>
                <a href="audit_logs.php?page=<?= $p ?>&action_type=<?= urlencode($actionFilter) ?>&target_type=<?= urlencode($targetFilter) ?>&q=<?= urlencode($searchQuery) ?>" class="btn btn-sm <?= ($p === $page) ? 'btn-primary' : 'btn-secondary' ?>">
                    <?= $p ?>
                </a>
            <?php endfor; ?>

            <?php if ($page < $totalPages): ?>
                <a href="audit_logs.php?page=<?= $page + 1 ?>&action_type=<?= urlencode($actionFilter) ?>&target_type=<?= urlencode($targetFilter) ?>&q=<?= urlencode($searchQuery) ?>" class="btn btn-secondary btn-sm">
                    Next <i class="fa-solid fa-chevron-right"></i>
                </a>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
