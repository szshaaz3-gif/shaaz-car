<?php
/**
 * End-to-End HTTP Simulation Test: Multi-Role Invoicing, Vehicle Return Flow, and Insurance Inputs
 */

$baseUrl = 'http://localhost/shaaz%20car';
$cookieCust = __DIR__ . '/cust_cookie.txt';
$cookieAdmin = __DIR__ . '/admin_cookie.txt';

if (file_exists($cookieCust)) @unlink($cookieCust);
if (file_exists($cookieAdmin)) @unlink($cookieAdmin);

function httpReq($url, $method = 'GET', $data = [], $cookieFile = null) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_HEADER, true);

    if ($cookieFile) {
        curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
    }

    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
    }

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $headers = substr($response, 0, $headerSize);
    $body = substr($response, $headerSize);
    $lastUrl = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    curl_close($ch);

    return [
        'code'    => $httpCode,
        'headers' => $headers,
        'body'    => $body,
        'url'     => $lastUrl
    ];
}

$passed = 0;
$failed = 0;

function assertHttp($title, $cond, $extra = '') {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$title}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$title}" . ($extra ? " -> {$extra}" : "") . "\n";
    }
}

echo "=================================================================\n";
echo "CRS END-TO-END HTTP WORKFLOW SIMULATION & INTEGRATION TEST\n";
echo "=================================================================\n\n";

require_once __DIR__ . '/../config/database.php';
$pdo = getDBConnection();
$pdo->exec("UPDATE users SET status = 'approved' WHERE email = 'john@example.com'");

// 1. Customer Login
echo "--- 1. Customer Authentication Flow ---\n";
$loginPage = httpReq("{$baseUrl}/login.php", 'GET', [], $cookieCust);
// Extract CSRF token
preg_match('/name="csrf_token"\s+value="([^"]+)"/', $loginPage['body'], $csrfM);
$csrfToken = $csrfM[1] ?? '';

$loginRes = httpReq("{$baseUrl}/login.php", 'POST', [
    'email'      => 'john@example.com',
    'password'   => 'User@123',
    'csrf_token' => $csrfToken
], $cookieCust);

echo "  [DEBUG] Login final URL: {$loginRes['url']}\n";
assertHttp("Customer successfully authenticated", strpos($loginRes['url'], 'dashboard.php') !== false || strpos($loginRes['body'], 'Welcome') !== false || strpos($loginRes['body'], 'My Bookings') !== false);


// 2. Customer View Bookings & Return Button
echo "\n--- 2. Customer Bookings & Return Workflow ---\n";
$bookingsRes = httpReq("{$baseUrl}/customer/bookings.php", 'GET', [], $cookieCust);
echo "  [DEBUG] Bookings final URL: {$bookingsRes['url']}\n";
assertHttp("Customer Bookings page rendered with HTTP 200", $bookingsRes['code'] === 200);
assertHttp("Bookings page contains 'My Rental Reservations'", strpos($bookingsRes['body'], 'My Rental Reservations') !== false, "Snippet: " . substr(strip_tags($bookingsRes['body']), 0, 150));

// Check if CSRF token and return form are present if there's an active booking
if (strpos($bookingsRes['body'], 'return_vehicle') !== false) {
    assertHttp("Return Vehicle action button rendered for active bookings", true);
} else {
    echo "  [INFO] No active unreturned booking currently in customer list, checking general return layout...\n";
}


// 3. Customer Tax Invoice Access
echo "\n--- 3. Customer Accessing Tax Invoice ---\n";
$invRes = httpReq("{$baseUrl}/customer/invoice.php?booking_id=1", 'GET', [], $cookieCust);
assertHttp("Customer accesses invoice.php without redirect to login", $invRes['code'] === 200 && strpos($invRes['url'], 'login.php') === false);
assertHttp("Invoice page contains invoice / voucher structure", strpos($invRes['body'], 'TAX INVOICE') !== false || strpos($invRes['body'], 'PICKUP VOUCHER') !== false || strpos($invRes['body'], 'Invoice reference') !== false);


// 4. Admin Login
echo "\n--- 4. Admin Authentication Flow ---\n";
$adminLoginPage = httpReq("{$baseUrl}/admin/login.php", 'GET', [], $cookieAdmin);
preg_match('/name="csrf_token"\s+value="([^"]+)"/', $adminLoginPage['body'], $adminCsrfM);
$adminCsrf = $adminCsrfM[1] ?? '';

$adminLoginRes = httpReq("{$baseUrl}/admin/login.php", 'POST', [
    'email'      => 'admin@carrental.com',
    'password'   => 'Admin@123',
    'csrf_token' => $adminCsrf
], $cookieAdmin);

assertHttp("Admin successfully authenticated", strpos($adminLoginRes['url'], 'index.php') !== false || strpos($adminLoginRes['body'], 'Superadmin') !== false || strpos($adminLoginRes['body'], 'Executive') !== false);


// 5. Admin Direct Tax Invoice Access (CRITICAL REQUIREMENT)
echo "\n--- 5. Admin Direct Access to customer/invoice.php (Multi-Role Guard) ---\n";
$adminInvRes = httpReq("{$baseUrl}/customer/invoice.php?booking_id=1", 'GET', [], $cookieAdmin);
assertHttp("Admin can view tax invoice page directly with HTTP 200", $adminInvRes['code'] === 200);
assertHttp("Admin is NOT redirected to home or login page", strpos($adminInvRes['url'], 'login.php') === false && strpos($adminInvRes['url'], 'index.php') === false);
assertHttp("Admin sees 'Back to Manage Bookings' navigation link", strpos($adminInvRes['body'], 'Back to Manage Bookings') !== false);


// 6. Admin Bookings & Returned Filter View
echo "\n--- 6. Admin Bookings View & Returned Filter ---\n";
$adminBookingsRes = httpReq("{$baseUrl}/admin/bookings.php?filter=returned", 'GET', [], $cookieAdmin);
assertHttp("Admin Bookings page rendered with HTTP 200", $adminBookingsRes['code'] === 200);
assertHttp("Admin Bookings contains 'Returned' filter tab", strpos($adminBookingsRes['body'], 'filter=returned') !== false);
assertHttp("Admin Bookings contains Invoice view links", strpos($adminBookingsRes['body'], 'customer/invoice.php?booking_id=') !== false);


// 7. Admin Cars Fleet & Insurance Policy Restrictions
echo "\n--- 7. Admin Cars Fleet Insurance Policy Format Restrictions ---\n";
$adminCarsRes = httpReq("{$baseUrl}/admin/cars.php", 'GET', [], $cookieAdmin);
assertHttp("Admin Cars page rendered with HTTP 200", $adminCarsRes['code'] === 200);
assertHttp("Add Car modal input has strict alphanumeric pattern ^[A-Za-z0-9]{8,16}$", strpos($adminCarsRes['body'], 'pattern="^[A-Za-z0-9]{8,16}$"') !== false);
assertHttp("Insurance input has clear alphanumeric placeholder (e.g. POL12345678)", strpos($adminCarsRes['body'], 'placeholder="e.g. POL12345678, INS9876543210"') !== false);

// Clean up cookie files
if (file_exists($cookieCust)) @unlink($cookieCust);
if (file_exists($cookieAdmin)) @unlink($cookieAdmin);

echo "\n=================================================================\n";
echo "HTTP INTEGRATION RESULTS: Passed: {$passed} | Failed: {$failed}\n";
echo "=================================================================\n";

exit($failed === 0 ? 0 : 1);
