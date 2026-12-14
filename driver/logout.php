<?php
/**
 * ==========================================================
 * Car Rental System (CRS) - Driver Logout Handler
 * ==========================================================
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

// Safe driver session destruction
logoutUser(url('driver/login.php'));
