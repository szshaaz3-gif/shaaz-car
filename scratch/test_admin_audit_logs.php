<?php
require_once __DIR__ . '/../includes/auth.php';
$_SESSION['user_id'] = 1;
$_SESSION['user_role'] = 'admin';
$_SESSION['username'] = 'admin';
$_SESSION['user_name'] = 'Administrator';
$_SESSION['user_email'] = 'admin@carrental.com';

require_once __DIR__ . '/../admin/audit_logs.php';
