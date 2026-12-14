<?php
/**
 * ==========================================================
 * Car Rental System (CRS) - Customer Logout Handler
 * ==========================================================
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

// Safe session termination and redirect
logoutUser(url('login.php'));
