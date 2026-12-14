<?php
/**
 * ==========================================================
 * Car Rental System (CRS) - Authentication & Role Middleware
 * ==========================================================
 * Provides secure session initialization, role-based access control,
 * and user session management for Admin, Customer, and Driver.
 */

if (session_status() === PHP_SESSION_NONE) {
    // Configure secure session parameters
    ini_set('session.cookie_httponly', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_samesite', 'Lax');
    session_start();
}

/**
 * Starts or ensures a secure session is active.
 */
function startSecureSession(): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}

/**
 * Checks if any user is currently logged in.
 *
 * @return bool
 */
function isLoggedIn(): bool {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_role']);
}

/**
 * Returns the role of the currently logged-in user ('admin', 'customer', 'driver', or null).
 *
 * @return string|null
 */
function getLoggedInRole(): ?string {
    return $_SESSION['user_role'] ?? null;
}

/**
 * Returns the currently logged-in user array/data from session.
 *
 * @return array|null
 */
function getLoggedInUser(): ?array {
    if (!isLoggedIn()) {
        return null;
    }
    return [
        'id'       => $_SESSION['user_id'] ?? null,
        'name'     => $_SESSION['user_name'] ?? 'User',
        'email'    => $_SESSION['user_email'] ?? '',
        'role'     => $_SESSION['user_role'] ?? '',
        'username' => $_SESSION['username'] ?? null,
        'phone'    => $_SESSION['user_phone'] ?? '',
        'avatar'   => $_SESSION['user_avatar'] ?? null
    ];
}

/**
 * Returns the current logged-in user ID.
 *
 * @return int|null
 */
function getLoggedInId(): ?int {
    return isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
}

/**
 * Alias for getLoggedInId().
 *
 * @return int|null
 */
function getCurrentUserId(): ?int {
    return getLoggedInId();
}

/**
 * Creates a secure session for an authenticated user.
 *
 * @param array $user User database record
 * @param string $role Role: 'admin' | 'customer' | 'driver'
 */
function loginUser(array $user, string $role): void {
    // Prevent session fixation by regenerating session ID
    if (!headers_sent()) {
        session_regenerate_id(true);
    }

    $_SESSION['user_id']    = $user['id'];
    $_SESSION['user_role']  = $role;
    $_SESSION['user_email'] = $user['email'];

    if ($role === 'admin') {
        $_SESSION['username']  = $user['username'];
        $_SESSION['user_name'] = $user['username'];
    } elseif ($role === 'driver') {
        $_SESSION['user_name']   = $user['name'];
        $_SESSION['user_phone']  = $user['phone'] ?? '';
        $_SESSION['user_avatar'] = $user['avatar'] ?? null;
    } else { // customer
        $_SESSION['user_name']  = $user['name'];
        $_SESSION['user_phone'] = $user['phone'] ?? '';
    }

    $_SESSION['login_time'] = time();
}

/**
 * Destroys user session and logs them out.
 *
 * @param string $redirectUrl Target URL to redirect to after logout
 */
function logoutUser(string $redirectUrl = 'login.php'): void {
    $_SESSION = [];

    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params["path"],
            $params["domain"],
            $params["secure"],
            $params["httponly"]
        );
    }

    session_destroy();
    header("Location: " . $redirectUrl);
    exit;
}

/**
 * Requires the user to be logged in with any role.
 * Redirects to the appropriate login page if not.
 *
 * @param string $redirectUrl
 */
function requireLogin(string $redirectUrl = '../login.php'): void {
    if (!isLoggedIn()) {
        header("Location: " . $redirectUrl);
        exit;
    }
}

/**
 * Requires the logged-in user to have the 'admin' role.
 * Prevents customers and drivers from accessing admin areas.
 */
function requireAdmin(): void {
    if (!isLoggedIn() || getLoggedInRole() !== 'admin') {
        // If not logged in as admin, redirect to admin login
        header("Location: " . getAppRootUrl() . "admin/login.php");
        exit;
    }
}

/**
 * Requires the logged-in user to have the 'customer' role.
 * Prevents admins and drivers from accessing customer-specific areas.
 */
function requireCustomer(): void {
    if (!isLoggedIn() || getLoggedInRole() !== 'customer') {
        header("Location: " . getAppRootUrl() . "login.php");
        exit;
    }
}

/**
 * Requires the logged-in user to have the 'driver' role.
 * Prevents customers and admins from accessing driver-specific areas.
 */
function requireDriver(): void {
    if (!isLoggedIn() || getLoggedInRole() !== 'driver') {
        header("Location: " . getAppRootUrl() . "driver/login.php");
        exit;
    }
}

/**
 * Helper to compute application root URL path dynamically.
 * Works seamlessly whether deployed in root or subdirectory (e.g. /Drivemate/).
 *
 * @return string
 */
function getAppRootUrl(): string {
    if (defined('APP_URL')) {
        return APP_URL;
    }
    
    // In CLI environment default to '/'
    if (php_sapi_name() === 'cli' || !isset($_SERVER['SCRIPT_NAME'])) {
        return '/';
    }

    $scriptName = $_SERVER['SCRIPT_NAME'];
    // Find the position of known subdirectories if inside them
    $subdirs = ['/admin/', '/customer/', '/driver/', '/includes/'];
    foreach ($subdirs as $subdir) {
        $pos = strpos($scriptName, $subdir);
        if ($pos !== false) {
            return substr($scriptName, 0, $pos + 1);
        }
    }

    // Default root path from script dirname
    $dir = dirname($scriptName);
    $dir = str_replace('\\', '/', $dir);
    if ($dir === '/' || $dir === '.') {
        return '/';
    }
    return rtrim($dir, '/') . '/';
}
