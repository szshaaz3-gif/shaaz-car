<?php
/**
 * ==========================================================
 * Car Rental System (CRS) - Administrator Logout Handler
 * ==========================================================
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

// Safe admin session destruction
logoutUser(url('admin/login.php'));
