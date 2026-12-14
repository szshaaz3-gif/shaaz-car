<?php
/**
 * ==========================================================
 * Car Rental System (CRS) - Global Header Template
 * ==========================================================
 */

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/functions.php';

$title = isset($pageTitle) ? e($pageTitle) . " | Drivemate Car Rental" : "Drivemate - Car Rental System (CRS)";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $title ?></title>
    
    <!-- Google Fonts: Outfit & Plus Jakarta Sans -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    
    <!-- Font Awesome Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    
    <!-- Core & Dashboard Stylesheets -->
    <link rel="stylesheet" href="<?= url('assets/css/style.css') ?>">
    <link rel="stylesheet" href="<?= url('assets/css/dashboard.css') ?>">
</head>
<body>
    <?php
    if (!isset($hideNavbar) || !$hideNavbar) {
        include __DIR__ . '/navbar.php';
    }
    ?>

    <!-- Main Content Container Wrapper -->
    <main class="main-content">
        <div class="container" style="padding-top: 20px;">
            <?php display_flash(); ?>
        </div>
