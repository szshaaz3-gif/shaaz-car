<?php
/**
 * ==========================================================
 * Car Rental System (CRS) - Admin Categories Management
 * ==========================================================
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireAdmin();

$pdo = getDBConnection();
$categories = $pdo->query("
    SELECT cat.*, COUNT(c.id) AS total_cars
    FROM categories cat
    LEFT JOIN cars c ON cat.id = c.category_id
    GROUP BY cat.id
    ORDER BY cat.id ASC
")->fetchAll();

$pageTitle = "Vehicle Categories";
include __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-header">
    <div class="dashboard-title">
        <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 4px;">
            <span class="badge badge-warning"><i class="fa-solid fa-layer-group"></i> Fleet Categories</span>
            <span class="badge badge-success"><?= count($categories) ?> Active Types</span>
        </div>
        <h1>Vehicle Categories</h1>
        <p>Classify rental inventory into categories like SUV, Sedan, Luxury, Electric, etc.</p>
    </div>
</div>

<div class="glass-card" style="padding: 0; overflow-x: auto;">
    <table style="width: 100%; border-collapse: collapse; font-size: 14px; text-align: left;">
        <thead>
            <tr style="background: rgba(255, 255, 255, 0.04); border-bottom: 1px solid var(--border-color); color: var(--text-muted); font-size: 12px; text-transform: uppercase;">
                <th style="padding: 16px 20px;">#ID</th>
                <th style="padding: 16px 20px;">Category Name</th>
                <th style="padding: 16px 20px;">Icon</th>
                <th style="padding: 16px 20px;">Description</th>
                <th style="padding: 16px 20px;">Vehicles In Fleet</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($categories as $cat): ?>
                <tr style="border-bottom: 1px solid var(--border-color);">
                    <td style="padding: 16px 20px; font-weight: 700; color: var(--text-muted);">#<?= $cat['id'] ?></td>
                    <td style="padding: 16px 20px; font-weight: 600; color: #fff;">
                        <?= e($cat['name']) ?>
                    </td>
                    <td style="padding: 16px 20px; color: var(--primary);">
                        <i class="fa-solid <?= e($cat['icon'] ?: 'fa-car') ?>" style="font-size: 18px;"></i>
                    </td>
                    <td style="padding: 16px 20px; font-size: 13px; color: var(--text-secondary); max-width: 400px;">
                        <?= e($cat['description']) ?>
                    </td>
                    <td style="padding: 16px 20px;">
                        <span class="badge badge-info"><?= $cat['total_cars'] ?> Cars</span>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
