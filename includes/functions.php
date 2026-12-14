<?php
/**
 * ==========================================================
 * Car Rental System (CRS) - Common Utility & Helper Functions
 * ==========================================================
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/auth.php';

/**
 * ----------------------------------------------------------
 * 1. SECURITY & SANITIZATION
 * ----------------------------------------------------------
 */

/**
 * Safely escapes output strings for HTML rendering (XSS protection).
 *
 * @param mixed $string
 * @return string
 */
function e(mixed $string): string {
    return htmlspecialchars((string)($string ?? ''), ENT_QUOTES, 'UTF-8');
}

/**
 * Generates and stores a unique CSRF token in the session if not present.
 *
 * @return string
 */
function generate_csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Returns a hidden HTML input containing the CSRF token.
 *
 * @return string
 */
function csrf_field(): string {
    $token = generate_csrf_token();
    return '<input type="hidden" name="csrf_token" value="' . e($token) . '">';
}

/**
 * Validates a submitted CSRF token against the session token.
 *
 * @param string|null $token
 * @return bool
 */
function validate_csrf_token(?string $token = null): bool {
    $token = $token ?? post('csrf_token');
    if (empty($token) || empty($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Validates CSRF token or aborts request with HTTP 403.
 *
 * @param string|null $token
 * @return void
 */
function validate_csrf_or_abort(?string $token = null): void {
    if (!validate_csrf_token($token)) {
        http_response_code(403);
        die('Invalid CSRF token.');
    }
}

/**
 * Sanitizes input strings by trimming whitespace and removing control chars.
 *
 * @param mixed $data
 * @return mixed
 */
function sanitize_input(mixed $data): mixed {
    if (is_array($data)) {
        return array_map('sanitize_input', $data);
    }
    if (is_string($data)) {
        return trim($data);
    }
    return $data;
}

/**
 * Retrieves a sanitized value from $_POST.
 *
 * @param string $key
 * @param mixed $default
 * @return mixed
 */
function post(string $key, mixed $default = null): mixed {
    if (isset($_POST[$key])) {
        return sanitize_input($_POST[$key]);
    }
    return $default;
}

/**
 * Retrieves a sanitized value from $_GET.
 *
 * @param string $key
 * @param mixed $default
 * @return mixed
 */
function get(string $key, mixed $default = null): mixed {
    if (isset($_GET[$key])) {
        return sanitize_input($_GET[$key]);
    }
    return $default;
}

/**
 * ----------------------------------------------------------
 * 2. FORMATTING & PRICING TIER HELPERS
 * ----------------------------------------------------------
 */

/**
 * Returns preset standard pickup and drop-off hubs.
 *
 * @return array
 */
function get_standard_locations(): array {
    return [
        'Kempegowda International Airport (BLR)',
        'MG Road Metro Station, Bangalore',
        'Indiranagar 100ft Road, Bangalore',
        'Koramangala 5th Block, Bangalore',
        'Whitefield ITPL Main Gate, Bangalore',
        'Electronic City Phase 1, Bangalore',
        'Yeshwantpur Railway Station, Bangalore',
        'Majestic Central Bus Terminal, Bangalore',
        'Custom Doorstep / Hotel Delivery'
    ];
}

/**
 * Calculates multi-tier rental rates (Hourly, Daily, Weekly, Monthly) for a vehicle.
 *
 * @param array $car
 * @return array
 */
function get_car_pricing_tiers(array $car): array {
    $daily = (float)($car['daily_rate'] ?? 2000);
    $hourly = (float)($car['hourly_rate'] ?? round($daily / 12));
    $weekly = round($daily * 7 * 0.85); // 15% discount for 7 days
    $monthly = round($daily * 30 * 0.70); // 30% discount for 30 days

    return [
        'hourly'        => $hourly,
        'daily'         => $daily,
        'weekly'        => $weekly,
        'weekly_daily'  => round($weekly / 7),
        'monthly'       => $monthly,
        'monthly_daily' => round($monthly / 30)
    ];
}

/**
 * Computes exact duration and itemized cost breakdown for a rental booking.
 *
 * @param array $car
 * @param string $pickupStr
 * @param string $returnStr
 * @param bool $withDriver
 * @param array $addOns e.g. ['insurance', 'gps', 'child_seat']
 * @return array
 */
function calculate_rental_quote(array $car, string $pickupStr, string $returnStr, bool $withDriver = false, array $addOns = []): array {
    $pickupTime = strtotime($pickupStr);
    $returnTime = strtotime($returnStr);

    if (!$pickupTime || !$returnTime || $returnTime <= $pickupTime) {
        $totalHours = 24;
    } else {
        $totalSeconds = $returnTime - $pickupTime;
        $totalHours = max(1, ceil($totalSeconds / 3600));
    }

    $days = ceil($totalHours / 24);
    $tiers = get_car_pricing_tiers($car);

    // Determine optimal pricing package
    $pricingPackage = 'daily';
    $baseCarCost = 0.0;

    if ($totalHours <= 12) {
        $pricingPackage = 'hourly';
        $baseCarCost = $totalHours * $tiers['hourly'];
    } elseif ($days >= 30) {
        $pricingPackage = 'monthly';
        $months = floor($days / 30);
        $remDays = $days % 30;
        $baseCarCost = ($months * $tiers['monthly']) + ($remDays * $tiers['monthly_daily']);
    } elseif ($days >= 7) {
        $pricingPackage = 'weekly';
        $weeks = floor($days / 7);
        $remDays = $days % 7;
        $baseCarCost = ($weeks * $tiers['weekly']) + ($remDays * $tiers['weekly_daily']);
    } else {
        $pricingPackage = 'daily';
        $baseCarCost = $days * $tiers['daily'];
    }

    // Driver Charges: ₹500 per day or ₹60 per hour
    $driverCost = 0.0;
    if ($withDriver) {
        $driverCost = ($pricingPackage === 'hourly') ? ($totalHours * 60) : ($days * 500);
    }

    // Add-on Costs
    $addOnsCost = 0.0;
    $addOnBreakdown = [];

    if (in_array('insurance', $addOns)) {
        $cost = $days * 350;
        $addOnsCost += $cost;
        $addOnBreakdown['Comprehensive Damage Insurance'] = $cost;
    }
    if (in_array('gps', $addOns)) {
        $cost = $days * 150;
        $addOnsCost += $cost;
        $addOnBreakdown['GPS Navigation Unit'] = $cost;
    }
    if (in_array('child_seat', $addOns)) {
        $cost = $days * 200;
        $addOnsCost += $cost;
        $addOnBreakdown['Child Safety Booster Seat'] = $cost;
    }

    $subtotal = $baseCarCost + $driverCost + $addOnsCost;
    $gst = round($subtotal * 0.05, 2); // 5% GST
    $totalAmount = round($subtotal + $gst, 2);

    return [
        'total_hours'     => $totalHours,
        'total_days'      => $days,
        'pricing_package' => $pricingPackage,
        'base_car_cost'   => round($baseCarCost, 2),
        'driver_cost'     => round($driverCost, 2),
        'add_ons_cost'    => round($addOnsCost, 2),
        'add_ons_list'    => $addOnBreakdown,
        'subtotal'        => round($subtotal, 2),
        'gst'             => $gst,
        'total_amount'    => $totalAmount
    ];
}

/**
 * Formats a monetary amount in Indian Rupees (INR).
 *
 * @param float|int|string $amount
 * @param int $decimals
 * @return string
 */
function format_currency(float|int|string $amount, int $decimals = 2): string {
    $num = (float)$amount;
    return '₹' . number_format($num, $decimals, '.', ',');
}

/**
 * Formats a date string into readable standard date.
 *
 * @param string|null $date
 * @param string $format Default: 'd M Y' (e.g. 25 Aug 2026)
 * @return string
 */
function format_date(?string $date, string $format = 'd M Y'): string {
    if (empty($date)) return 'N/A';
    $timestamp = strtotime($date);
    return $timestamp ? date($format, $timestamp) : 'N/A';
}

/**
 * Formats a datetime string into readable standard date & time.
 *
 * @param string|null $datetime
 * @param string $format Default: 'd M Y, h:i A' (e.g. 25 Aug 2026, 09:30 AM)
 * @return string
 */
function format_datetime(?string $datetime, string $format = 'd M Y, h:i A'): string {
    if (empty($datetime)) return 'N/A';
    $timestamp = strtotime($datetime);
    return $timestamp ? date($format, $timestamp) : 'N/A';
}

/**
 * Renders a stylized HTML status badge.
 *
 * @param string $status
 * @return string
 */
function render_status_badge(string $status): string {
    $statusLower = strtolower(trim($status));
    $badgeClass = 'badge-secondary';
    $icon = 'fa-circle-info';
    $label = ucfirst(str_replace('_', ' ', $status));

    switch ($statusLower) {
        // Positive / Available / Approved
        case 'active':
        case 'available':
        case 'confirmed':
        case 'completed':
        case 'paid':
        case 'resolved':
        case 'accepted':
        case 'approved':
        case 'returned':
            $badgeClass = 'badge-success';
            $icon = 'fa-circle-check';
            if ($statusLower === 'approved') {
                $icon = 'fa-user-check';
            } elseif ($statusLower === 'available') {
                $label = 'Available';
            }
            break;

        // Limited Availability / Pending / In-progress
        case 'limited':
        case 'limited_availability':
        case 'limited availability':
            $badgeClass = 'badge-warning';
            $icon = 'fa-triangle-exclamation';
            $label = 'Limited Availability';
            break;

        case 'pending':
        case 'pending_approval':
        case 'ongoing':
        case 'assigned':
        case 'on_trip':
        case 'unread':
            $badgeClass = 'badge-warning';
            $icon = 'fa-clock';
            if ($statusLower === 'pending_approval' || $statusLower === 'pending') {
                $icon = 'fa-user-clock';
            }
            break;

        // Fully Booked / Danger / Inactive / Cancelled / Rejected / Overdue / Maintenance
        case 'fully_booked':
        case 'fully booked':
        case 'booked':
            $badgeClass = 'badge-danger';
            $icon = 'fa-ban';
            $label = 'Fully Booked';
            break;

        case 'cancelled':
        case 'declined':
        case 'rejected':
        case 'blocked':
        case 'inactive':
        case 'maintenance':
        case 'refunded':
        case 'overdue':
            $badgeClass = 'badge-danger';
            $icon = 'fa-circle-xmark';
            if ($statusLower === 'rejected') {
                $icon = 'fa-user-xmark';
            } elseif ($statusLower === 'overdue') {
                $icon = 'fa-triangle-exclamation';
            } elseif ($statusLower === 'maintenance') {
                $icon = 'fa-screwdriver-wrench';
                $label = 'Under Maintenance';
            }
            break;

        // Neutral / Off-duty
        case 'off_duty':
        case 'rented':
        case 'read':
            $badgeClass = 'badge-info';
            $icon = 'fa-circle-dot';
            if ($statusLower === 'rented') {
                $icon = 'fa-car-side';
            }
            break;
    }

    return sprintf(
        '<span class="badge %s"><i class="fa-solid %s"></i> %s</span>',
        htmlspecialchars($badgeClass),
        htmlspecialchars($icon),
        htmlspecialchars($label)
    );
}

/**
 * ----------------------------------------------------------
 * 3. FLASH MESSAGES & NAVIGATION
 * ----------------------------------------------------------
 */

/**
 * Sets a session flash message.
 *
 * @param string $type 'success' | 'error' | 'warning' | 'info'
 * @param string $message
 */
function set_flash(string $type, string $message): void {
    $_SESSION['flash_message'] = [
        'type'    => $type,
        'message' => $message
    ];
}

/**
 * Checks if a flash message exists.
 *
 * @return bool
 */
function has_flash(): bool {
    return !empty($_SESSION['flash_message']);
}

/**
 * Retrieves and clears the current flash message.
 *
 * @return array|null ['type' => string, 'message' => string]
 */
function get_flash(): ?array {
    if (!has_flash()) {
        return null;
    }
    $flash = $_SESSION['flash_message'];
    unset($_SESSION['flash_message']);
    return $flash;
}

/**
 * Renders HTML for any pending flash message.
 */
function display_flash(): void {
    $flash = get_flash();
    if (!$flash) {
        return;
    }

    $type = $flash['type'] === 'error' ? 'danger' : $flash['type'];
    $icon = match ($type) {
        'success' => 'fa-circle-check',
        'danger'  => 'fa-circle-exclamation',
        'warning' => 'fa-triangle-exclamation',
        default   => 'fa-circle-info'
    };

    echo '<div class="alert alert-' . e($type) . ' flash-alert" style="margin-bottom: 24px; animation: fadeIn 0.3s ease;">';
    echo '<i class="fa-solid ' . $icon . '" style="font-size: 18px; margin-top: 2px;"></i>';
    echo '<div>' . e($flash['message']) . '</div>';
    echo '</div>';
}

/**
 * Redirects user to a specified URL with an optional flash message.
 *
 * @param string $url
 * @param string|null $flashMessage
 * @param string $flashType
 */
function redirect(string $url, ?string $flashMessage = null, string $flashType = 'info'): void {
    if ($flashMessage !== null) {
        set_flash($flashType, $flashMessage);
    }
    header("Location: " . $url);
    exit;
}

/**
 * Generates an application URL relative to the project root.
 *
 * @param string $path
 * @return string
 */
function url(string $path = ''): string {
    $root = getAppRootUrl();
    return $root . ltrim($path, '/');
}

/**
 * Returns safe image URL with dynamic fallback for vehicles.
 *
 * @param string|null $imagePath
 * @return string
 */
function get_car_image_url(?string $imagePath): string {
    if (!empty($imagePath)) {
        $realPath = __DIR__ . '/../' . ltrim($imagePath, '/');
        if (file_exists($realPath) && is_file($realPath)) {
            return url($imagePath);
        }
    }
    
    // Check if default car placeholder image exists
    $defaultPath = __DIR__ . '/../assets/images/cars/default-car.jpg';
    if (file_exists($defaultPath) && is_file($defaultPath)) {
        return url('assets/images/cars/default-car.jpg');
    }

    return '';
}

/**
 * Handles secure vehicle image file uploads with validation.
 *
 * @param array $file Array from $_FILES['main_image']
 * @param string|null $errorMsg By-reference error message
 * @param string|null $existingPath Path to existing image (for edit)
 * @param bool $isRequired Whether an image is mandatory
 * @return string|null Relative image path or null on failure
 */
function handle_car_image_upload(array $file, ?string &$errorMsg = null, ?string $existingPath = null, bool $isRequired = false): ?string {
    $uploadDir = __DIR__ . '/../assets/images/cars/';

    // Ensure upload directory exists
    if (!is_dir($uploadDir)) {
        @mkdir($uploadDir, 0777, true);
    }

    // Check if no file was uploaded
    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        if ($isRequired && empty($existingPath)) {
            $errorMsg = "Vehicle image is required. Please upload a clear photo of the car (JPG, PNG, or WEBP).";
            return null;
        }
        return $existingPath ?: 'assets/images/cars/default-car.jpg';
    }

    // Check for upload error codes
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $errorMsg = match ($file['error']) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => "Uploaded vehicle image exceeds maximum allowed file size.",
            UPLOAD_ERR_PARTIAL => "Image upload was interrupted. Please try again.",
            default => "Failed to upload vehicle image. Error code: " . $file['error']
        };
        return null;
    }

    // Check maximum file size (5MB)
    $maxBytes = 5 * 1024 * 1024;
    if ($file['size'] > $maxBytes) {
        $errorMsg = "Vehicle image is too large (" . round($file['size'] / 1024 / 1024, 2) . " MB). Maximum allowed size is 5 MB.";
        return null;
    }

    // Validate file extension
    $originalName = $file['name'] ?? '';
    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp'];

    if (!in_array($extension, $allowedExtensions, true)) {
        $errorMsg = "Invalid image file format (.{$extension}). Allowed formats are JPG, JPEG, PNG, and WEBP.";
        return null;
    }

    // Validate MIME type with finfo or getimagesize
    $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
    $mimeType = '';

    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);
    } elseif (function_exists('mime_content_type')) {
        $mimeType = mime_content_type($file['tmp_name']);
    }

    if (!empty($mimeType) && !in_array($mimeType, $allowedMimes, true)) {
        $errorMsg = "Security alert: The uploaded file is not a valid image format ({$mimeType}).";
        return null;
    }

    // Validate using getimagesize
    $imageInfo = @getimagesize($file['tmp_name']);
    if ($imageInfo === false) {
        $errorMsg = "Corrupted or invalid image file. Please upload a genuine photo.";
        return null;
    }

    // Generate unique sanitized filename
    $uniqueName = 'car_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . ($extension === 'jpeg' ? 'jpg' : $extension);
    $targetFilePath = $uploadDir . $uniqueName;

    if (!move_uploaded_file($file['tmp_name'], $targetFilePath)) {
        $errorMsg = "Internal server error: Could not save image to destination folder.";
        return null;
    }

    // If replacing an existing custom image, clean up old file if safe
    if (!empty($existingPath) && strpos($existingPath, 'assets/images/cars/car_') === 0) {
        $oldRealPath = __DIR__ . '/../' . ltrim($existingPath, '/');
        if (file_exists($oldRealPath) && is_file($oldRealPath)) {
            @unlink($oldRealPath);
        }
    }

    return 'assets/images/cars/' . $uniqueName;
}

/**
 * Renders stylized vehicle imagery with elegant fallback placeholder.
 *
 * @param array $car
 * @param string $alt
 * @param string $style
 * @return string
 */
function render_car_image_card(array $car, string $alt = '', string $style = ''): string {
    $imageUrl = get_car_image_url($car['main_image'] ?? null);
    $categoryIcon = e($car['category_icon'] ?? 'fa-car-side');
    $brand = e($car['brand'] ?? 'Drivemate');
    $name = e($car['name'] ?? 'Fleet');

    if (!empty($imageUrl)) {
        return '<img src="' . e($imageUrl) . '" alt="' . e($alt ?: "$brand $name") . '" style="' . e($style) . '" class="car-card-img" onerror="this.style.display=\'none\'; this.nextElementSibling.style.display=\'flex\';">' .
               '<div class="car-img-fallback" style="display:none; ' . e($style) . '"><i class="fa-solid ' . $categoryIcon . '"></i><span>' . $brand . ' ' . $name . '</span></div>';
    }

    return '<div class="car-img-fallback" style="' . e($style) . '"><i class="fa-solid ' . $categoryIcon . '"></i><span>' . $brand . ' ' . $name . '</span></div>';
}

/**
 * ----------------------------------------------------------
 * 4. NOTIFICATIONS & OVERDUE ENGINE
 * ----------------------------------------------------------
 */

/**
 * Creates a persistent notification in the database.
 *
 * @param int|null $userId User ID (null if broadcast/admin)
 * @param string $message Notification body text
 * @param string $type e.g. 'customer_registration', 'return_reminder', 'account_approved', 'general'
 * @param int|null $adminId Optional specific admin target
 * @return bool
 */
function create_notification(?int $userId, string $message, string $type = 'general', ?int $adminId = null): bool {
    try {
        $pdo = getDBConnection();
        $stmt = $pdo->prepare("
            INSERT INTO notifications (admin_id, user_id, message, notification_type, is_read)
            VALUES (:admin_id, :user_id, :message, :type, 0)
        ");
        return $stmt->execute([
            'admin_id' => $adminId,
            'user_id'  => $userId,
            'message'  => $message,
            'type'     => $type
        ]);
    } catch (Exception $e) {
        error_log("Create Notification Error: " . $e->getMessage());
        return false;
    }
}

/**
 * Returns total unread notifications count for Admin or specific User.
 *
 * @param int|null $userId
 * @param bool $isAdmin
 * @return int
 */
function get_unread_notifications_count(?int $userId = null, bool $isAdmin = false): int {
    try {
        $pdo = getDBConnection();
        if ($isAdmin) {
            $stmt = $pdo->query("SELECT COUNT(*) FROM notifications WHERE user_id IS NULL AND is_read = 0");
            return (int)$stmt->fetchColumn();
        } elseif ($userId !== null) {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = :uid AND is_read = 0");
            $stmt->execute(['uid' => $userId]);
            return (int)$stmt->fetchColumn();
        }
        return 0;
    } catch (Exception $e) {
        return 0;
    }
}

/**
 * Fetches notifications list for Admin or User.
 *
 * @param int|null $userId
 * @param bool $isAdmin
 * @param int $limit
 * @return array
 */
function get_notifications(?int $userId = null, bool $isAdmin = false, int $limit = 30): array {
    try {
        $pdo = getDBConnection();
        if ($isAdmin) {
            $stmt = $pdo->prepare("
                SELECT n.*, u.name AS user_name, u.email AS user_email, u.phone AS user_phone
                FROM notifications n
                LEFT JOIN users u ON n.user_id = u.id
                WHERE n.user_id IS NULL OR n.notification_type IN ('customer_registration', 'overdue_alert', 'trip_alert')
                ORDER BY n.id DESC
                LIMIT :limit
            ");
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll();
        } elseif ($userId !== null) {
            $stmt = $pdo->prepare("
                SELECT * FROM notifications 
                WHERE user_id = :uid 
                ORDER BY id DESC 
                LIMIT :limit
            ");
            $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll();
        }
        return [];
    } catch (Exception $e) {
        return [];
    }
}

/**
 * Marks a notification as read.
 *
 * @param int $notificationId
 * @param int|null $userId
 * @param bool $isAdmin
 * @return bool
 */
function mark_notification_as_read(int $notificationId, ?int $userId = null, bool $isAdmin = false): bool {
    try {
        $pdo = getDBConnection();
        if ($isAdmin) {
            $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE id = :id");
            return $stmt->execute(['id' => $notificationId]);
        } else {
            $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE id = :id AND user_id = :uid");
            return $stmt->execute(['id' => $notificationId, 'uid' => $userId]);
        }
    } catch (Exception $e) {
        return false;
    }
}

/**
 * Marks all notifications as read for Admin or User.
 *
 * @param int|null $userId
 * @param bool $isAdmin
 * @return bool
 */
function mark_all_notifications_as_read(?int $userId = null, bool $isAdmin = false): bool {
    try {
        $pdo = getDBConnection();
        if ($isAdmin) {
            return (bool)$pdo->exec("UPDATE notifications SET is_read = 1 WHERE user_id IS NULL OR notification_type = 'customer_registration'");
        } elseif ($userId !== null) {
            $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = :uid");
            return $stmt->execute(['uid' => $userId]);
        }
        return false;
    } catch (Exception $e) {
        return false;
    }
}

/**
 * Evaluates whether a booking is overdue for vehicle return.
 * Overdue condition: expected return passed, actual_return_date is NULL, and not completed/cancelled.
 *
 * @param array $booking
 * @return bool
 */
function is_booking_overdue(array $booking): bool {
    $status = strtolower($booking['booking_status'] ?? '');
    if (in_array($status, ['completed', 'cancelled', 'returned'])) {
        return false;
    }
    if (!empty($booking['actual_return_date'])) {
        return false;
    }
    $returnTime = strtotime($booking['return_datetime'] ?? '');
    if (!$returnTime) {
        return false;
    }
    return $returnTime < time();
}

/**
 * ----------------------------------------------------------
 * 5. STRICT INPUT VALIDATION & SANITIZATION ENGINE
 * ----------------------------------------------------------
 */

/**
 * Returns predefined list of official 2-letter Indian State and UT codes.
 *
 * @return array
 */
function get_valid_state_codes(): array {
    return [
        'AN', 'AP', 'AR', 'AS', 'BR', 'CG', 'CH', 'DD', 'DH', 'DL', 
        'DN', 'GA', 'GJ', 'HP', 'HR', 'JH', 'JK', 'KA', 'KL', 'LA', 
        'LD', 'MH', 'ML', 'MN', 'MP', 'MZ', 'NL', 'OD', 'OR', 'PB', 
        'PY', 'RJ', 'SK', 'TN', 'TR', 'TS', 'UK', 'UP', 'UT', 'WB'
    ];
}

/**
 * Returns predefined list of authorized vehicle insurance companies.
 *
 * @return array
 */
function get_predefined_insurers(): array {
    return [
        'HDFC ERGO',
        'ICICI Lombard',
        'Bajaj Allianz',
        'Tata AIG',
        'SBI General',
        'Reliance General',
        'Cholamandalam MS',
        'IFFCO Tokio',
        'New India Assurance',
        'National Insurance',
        'United India Insurance',
        'Oriental Insurance',
        'Go Digit',
        'Acko General Insurance',
        'Universal Sompo',
        'Future Generali',
        'Kotak Mahindra General',
        'Royal Sundaram',
        'Liberty General',
        'Shriram General',
        'Magma HDI'
    ];
}

/**
 * Validates, normalizes, and sanitizes user/driver/customer email addresses.
 *
 * Rules:
 * - Sanitizes whitespace and converts to standard lowercase.
 * - Enforces RFC 5322 compliance via FILTER_VALIDATE_EMAIL and strict regex.
 * - Validates local part (1-64 chars, no leading/trailing/consecutive dots).
 * - Validates domain part (3-255 chars, contains valid dots, valid label characters).
 * - Enforces valid Top-Level Domain (TLD) of at least 2 alphabetic characters (e.g., .com, .in, .org, .net, .co.in).
 * - Detects common misspelled/typo email domains (e.g., @gl.com, @gmai.com, @gil.com, @gamil.com, @yaho.com, @hotmial.com, @outlok.com)
 *   and provides helpful corrective feedback.
 *
 * @param string|null $rawEmail
 * @return array ['valid' => bool, 'normalized' => string, 'local' => string, 'domain' => string, 'error' => ?string]
 */
function validate_and_normalize_email(?string $rawEmail): array {
    $email = trim((string)($rawEmail ?? ''));

    if (empty($email)) {
        return [
            'valid'      => false,
            'normalized' => '',
            'local'      => '',
            'domain'     => '',
            'error'      => 'Email address is required.'
        ];
    }

    $normalized = strtolower($email);

    // Total length check (RFC 5321 max length 254 chars)
    if (strlen($normalized) > 254) {
        return [
            'valid'      => false,
            'normalized' => '',
            'local'      => '',
            'domain'     => '',
            'error'      => 'Email address is too long. Maximum allowed length is 254 characters.'
        ];
    }

    // Must contain exactly one '@' sign
    if (substr_count($normalized, '@') !== 1) {
        return [
            'valid'      => false,
            'normalized' => '',
            'local'      => '',
            'domain'     => '',
            'error'      => 'Invalid email format. Email must contain exactly one "@" symbol.'
        ];
    }

    list($localPart, $domainPart) = explode('@', $normalized, 2);

    // Validate Local Part
    if (empty($localPart) || strlen($localPart) > 64) {
        return [
            'valid'      => false,
            'normalized' => '',
            'local'      => $localPart,
            'domain'     => $domainPart,
            'error'      => 'Invalid email username. The portion before "@" must be between 1 and 64 characters.'
        ];
    }

    if (str_starts_with($localPart, '.') || str_ends_with($localPart, '.') || str_contains($localPart, '..')) {
        return [
            'valid'      => false,
            'normalized' => '',
            'local'      => $localPart,
            'domain'     => $domainPart,
            'error'      => 'Invalid email username. Username cannot start, end with, or contain consecutive dots.'
        ];
    }

    // Validate Domain Part
    if (empty($domainPart) || strlen($domainPart) > 255 || !str_contains($domainPart, '.')) {
        return [
            'valid'      => false,
            'normalized' => '',
            'local'      => $localPart,
            'domain'     => $domainPart,
            'error'      => 'Invalid email domain. Please provide a complete domain (e.g. name@example.com).'
        ];
    }

    // Standard PHP filter validation
    if (!filter_var($normalized, FILTER_VALIDATE_EMAIL)) {
        return [
            'valid'      => false,
            'normalized' => '',
            'local'      => $localPart,
            'domain'     => $domainPart,
            'error'      => 'Invalid email address format. Please enter a valid email address.'
        ];
    }

    // Strict Domain & TLD validation
    $domainLabels = explode('.', $domainPart);
    $tld = end($domainLabels);

    if (count($domainLabels) < 2 || strlen($tld) < 2 || !preg_match('/^[a-z]+$/', $tld)) {
        return [
            'valid'      => false,
            'normalized' => '',
            'local'      => $localPart,
            'domain'     => $domainPart,
            'error'      => "Invalid top-level domain '.{$tld}'. Email domain must end with a valid extension (e.g. .com, .in, .org, .net)."
        ];
    }

    foreach ($domainLabels as $label) {
        if (empty($label) || strlen($label) > 63 || !preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?$/', $label)) {
            return [
                'valid'      => false,
                'normalized' => '',
                'local'      => $localPart,
                'domain'     => $domainPart,
                'error'      => "Invalid domain component '{$label}' in email. Domain parts must be alphanumeric and cannot start or end with hyphens."
            ];
        }
    }

    // Typo domain detection dictionary
    $typoMap = [
        'g.com'         => 'gmail.com',
        'gm.com'        => 'gmail.com',
        'gl.com'        => 'gmail.com',
        'gil.com'       => 'gmail.com',
        'gmai.com'      => 'gmail.com',
        'gmal.com'      => 'gmail.com',
        'gmaill.com'    => 'gmail.com',
        'gamil.com'     => 'gmail.com',
        'gmial.com'     => 'gmail.com',
        'gma.com'       => 'gmail.com',
        'gmai.co'       => 'gmail.com',
        'gmaill.co'     => 'gmail.com',
        'gmai.in'       => 'gmail.com',
        'gmai.co.in'    => 'gmail.com',
        'gmai.org'      => 'gmail.com',
        'gmai.net'      => 'gmail.com',
        'gmail.co'      => 'gmail.com',
        'gmail.con'     => 'gmail.com',
        'gmail.cm'      => 'gmail.com',
        'gmail.om'      => 'gmail.com',
        'gmaill.in'     => 'gmail.com',
        'gmaill.co.in'  => 'gmail.com',
        'yaho.com'      => 'yahoo.com',
        'yahooo.com'    => 'yahoo.com',
        'yhoo.com'      => 'yahoo.com',
        'ymail.co'      => 'yahoo.com',
        'yahoo.co'      => 'yahoo.com',
        'yahoo.con'     => 'yahoo.com',
        'yahoo.cm'      => 'yahoo.com',
        'yaho.in'       => 'yahoo.in',
        'yaho.co.in'    => 'yahoo.co.in',
        'hotmial.com'   => 'hotmail.com',
        'hotmai.com'    => 'hotmail.com',
        'hotmaill.com'  => 'hotmail.com',
        'hotmil.com'    => 'hotmail.com',
        'hotmail.co'    => 'hotmail.com',
        'hotmail.con'   => 'hotmail.com',
        'outlok.com'    => 'outlook.com',
        'outluk.com'    => 'outlook.com',
        'outlokk.com'   => 'outlook.com',
        'outlook.co'    => 'outlook.com',
        'outlook.con'   => 'outlook.com',
        'icld.com'      => 'icloud.com',
        'iclou.com'     => 'icloud.com',
        'icloud.co'     => 'icloud.com',
        'icloud.con'    => 'icloud.com',
        'rediff.com'    => 'rediffmail.com',
        'redif.com'     => 'rediffmail.com',
        'rediffmai.com' => 'rediffmail.com'
    ];

    if (isset($typoMap[$domainPart])) {
        $suggested = $typoMap[$domainPart];
        return [
            'valid'      => false,
            'normalized' => '',
            'local'      => $localPart,
            'domain'     => $domainPart,
            'error'      => "Invalid or misspelled domain '@{$domainPart}'. Did you mean '@{$suggested}'? Please enter a valid email address."
        ];
    }

    return [
        'valid'      => true,
        'normalized' => $normalized,
        'local'      => $localPart,
        'domain'     => $domainPart,
        'error'      => null
    ];
}

/**
 * Validates and normalizes customer/driver phone numbers.
 * - Accepts only digits (0-9) with optional country code (+XX).
 * - Enforces length rules: 10 digits for local numbers, 11-15 digits for international (E.164).
 * - Handles local numbers with leading 0 (0XXXXXXXXXX) or local country code (91XXXXXXXXXX).
 * - Rejects malformed inputs (letters, special symbols, invalid starting digits, out-of-range length).
 * - Normalizes local 10-digit number to E.164 (+91XXXXXXXXXX) or international (+XXXXXXXXXXXX).
 *
 * @param string|null $rawPhone
 * @return array ['valid' => bool, 'normalized' => string, 'error' => ?string]
 */
function validate_and_normalize_phone(?string $rawPhone): array {
    $phone = trim((string)($rawPhone ?? ''));

    if (empty($phone)) {
        return ['valid' => false, 'normalized' => '', 'error' => 'Phone number is required.'];
    }

    // Check for illegal characters: only digits, leading +, spaces, hyphens, parentheses, dots
    if (!preg_match('/^\+?[0-9\s\-\.\(\)]+$/', $phone)) {
        return [
            'valid'      => false,
            'normalized' => '',
            'error'      => 'Phone number contains invalid characters. Only numeric digits (0-9) and optional country code (+) are allowed.'
        ];
    }

    // Check if '+' appears anywhere other than the first character
    if (strpos($phone, '+') !== false && strpos($phone, '+') !== 0) {
        return [
            'valid'      => false,
            'normalized' => '',
            'error'      => 'Country code (+) must only appear at the beginning of the phone number.'
        ];
    }

    $isInternational = str_starts_with($phone, '+');
    // Strip all non-digit formatting characters
    $digitsOnly = preg_replace('/[^0-9]/', '', $phone);
    $digitCount = strlen($digitsOnly);

    if ($isInternational) {
        // E.164 standard: 11 to 15 digits total (including country code)
        if ($digitCount < 11) {
            return [
                'valid'      => false,
                'normalized' => '',
                'error'      => "International phone number is too short ({$digitCount} digits). E.164 format requires 11 to 15 digits including country code."
            ];
        }
        if ($digitCount > 15) {
            return [
                'valid'      => false,
                'normalized' => '',
                'error'      => "International phone number exceeds maximum length ({$digitCount} digits). E.164 allows at most 15 digits."
            ];
        }

        // If international +91 number, enforce 10-digit Indian mobile starting digit
        if (str_starts_with($digitsOnly, '91') && $digitCount === 12) {
            $localPart = substr($digitsOnly, 2);
            if (!preg_match('/^[6-9][0-9]{9}$/', $localPart)) {
                return [
                    'valid'      => false,
                    'normalized' => '',
                    'error'      => 'Invalid Indian mobile number. Indian 10-digit mobile numbers must start with 6, 7, 8, or 9.'
                ];
            }
        }

        $normalized = '+' . $digitsOnly;
    } else {
        // Handle local numbers formatted with leading 0 (trunk) or 91 (prefix without +)
        if ($digitCount === 11 && str_starts_with($digitsOnly, '0')) {
            $digitsOnly = substr($digitsOnly, 1);
            $digitCount = strlen($digitsOnly);
        } elseif ($digitCount === 12 && str_starts_with($digitsOnly, '91')) {
            $digitsOnly = substr($digitsOnly, 2);
            $digitCount = strlen($digitsOnly);
        }

        if ($digitCount < 10) {
            return [
                'valid'      => false,
                'normalized' => '',
                'error'      => "Local phone number is too short ({$digitCount} digits). Must be exactly 10 digits."
            ];
        }
        if ($digitCount > 10) {
            return [
                'valid'      => false,
                'normalized' => '',
                'error'      => "Local phone number exceeds 10 digits ({$digitCount} digits). Please prefix with '+' and country code for international format."
            ];
        }

        // Validate standard Indian mobile starting digits (6, 7, 8, 9)
        if (!preg_match('/^[6-9][0-9]{9}$/', $digitsOnly)) {
            return [
                'valid'      => false,
                'normalized' => '',
                'error'      => 'Invalid local phone number. Indian 10-digit mobile numbers must start with 6, 7, 8, or 9.'
            ];
        }

        $normalized = '+91' . $digitsOnly;
    }

    return [
        'valid'      => true,
        'normalized' => $normalized,
        'error'      => null
    ];
}

/**
 * Validates and sanitizes Indian Driving License (DL) numbers.
 * Enforces structured format: [State Code]-[RTO Code]-[Year]-[Unique Number]
 * Example: KL01-2026-1234567
 *
 * Rules:
 * - State Code: 2 letters, validated against predefined list
 * - RTO Code: 2 digits (01-99)
 * - Year: 4 digits, realistic (2000 to current year)
 * - Unique Number: 6 to 8 digits, digits only
 *
 * @param string|null $rawDl
 * @return array ['valid' => bool, 'normalized' => string, 'state' => string, 'rto' => string, 'year' => string, 'unique' => string, 'error' => ?string]
 */
function validate_driving_license(?string $rawDl): array {
    $dl = trim((string)($rawDl ?? ''));

    if (empty($dl)) {
        return ['valid' => false, 'normalized' => '', 'state' => '', 'rto' => '', 'year' => '', 'unique' => '', 'error' => 'Driving license number is required.'];
    }

    // Sanitize input
    $cleanDl = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $dl));

    // Regex to match structured components: State(2) RTO(2) Year(4) Unique(6-8)
    if (!preg_match('/^([A-Z]{2})([0-9]{2})([0-9]{4})([0-9]{6,8})$/', $cleanDl, $matches)) {
        // Check if format with hyphens or spaces was intended
        return [
            'valid'      => false,
            'normalized' => '',
            'state'      => '',
            'rto'        => '',
            'year'       => '',
            'unique'     => '',
            'error'      => 'Invalid Driving License format. Expected format: [State Code]-[RTO Code]-[Year]-[Unique Number] (e.g. KL01-2026-1234567).'
        ];
    }

    $stateCode = $matches[1];
    $rtoCode   = $matches[2];
    $year      = (int)$matches[3];
    $uniqueNo  = $matches[4];

    // 1. Validate State Code
    $validStates = get_valid_state_codes();
    if (!in_array($stateCode, $validStates, true)) {
        return [
            'valid'      => false,
            'normalized' => '',
            'state'      => $stateCode,
            'rto'        => $rtoCode,
            'year'       => (string)$year,
            'unique'     => $uniqueNo,
            'error'      => "Invalid State Code '{$stateCode}' in Driving License. Please enter a valid 2-letter Indian state/UT code (e.g. KL, KA, DL, MH)."
        ];
    }

    // 2. Validate Year (2000 to current year)
    $currentYear = (int)date('Y');
    if ($year < 2000 || $year > $currentYear) {
        return [
            'valid'      => false,
            'normalized' => '',
            'state'      => $stateCode,
            'rto'        => $rtoCode,
            'year'       => (string)$year,
            'unique'     => $uniqueNo,
            'error'      => "Invalid License Issue Year '{$year}'. Year must be 4 digits between 2000 and current year ({$currentYear})."
        ];
    }

    // 3. Validate Unique Number Length (6-8 digits)
    $uniqueLen = strlen($uniqueNo);
    if ($uniqueLen < 6 || $uniqueLen > 8) {
        return [
            'valid'      => false,
            'normalized' => '',
            'state'      => $stateCode,
            'rto'        => $rtoCode,
            'year'       => (string)$year,
            'unique'     => $uniqueNo,
            'error'      => "Invalid unique number in Driving License ({$uniqueLen} digits). Must be between 6 and 8 digits."
        ];
    }

    $normalized = "{$stateCode}{$rtoCode}-{$year}-{$uniqueNo}";

    return [
        'valid'      => true,
        'normalized' => $normalized,
        'state'      => $stateCode,
        'rto'        => $rtoCode,
        'year'       => (string)$year,
        'unique'     => $uniqueNo,
        'error'      => null
    ];
}

/**
 * Validates and sanitizes Vehicle Registration Certificate (RC) numbers.
 * Enforces structured format: [State Code][RTO Code][Series][Number]
 * Example: KL01AB1234
 *
 * Rules:
 * - State Code: 2 letters, validated against predefined list
 * - RTO Code: 2 digits (01-99)
 * - Series: 1 or 2 letters (A-Z or AA-ZZ)
 * - Number: 4 digits (0001-9999)
 *
 * @param string|null $rawRc
 * @return array ['valid' => bool, 'normalized' => string, 'state' => string, 'rto' => string, 'series' => string, 'number' => string, 'error' => ?string]
 */
function validate_rc_number(?string $rawRc): array {
    $rc = trim((string)($rawRc ?? ''));

    if (empty($rc)) {
        return ['valid' => false, 'normalized' => '', 'state' => '', 'rto' => '', 'series' => '', 'number' => '', 'error' => 'RC Number is required.'];
    }

    // Sanitize input to uppercase alphanumeric
    $cleanRc = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $rc));

    // Structured Regex: State(2) RTO(2) Series(1-2) Number(4)
    if (!preg_match('/^([A-Z]{2})([0-9]{2})([A-Z]{1,2})([0-9]{4})$/', $cleanRc, $matches)) {
        return [
            'valid'      => false,
            'normalized' => '',
            'state'      => '',
            'rto'        => '',
            'series'     => '',
            'number'     => '',
            'error'      => "Invalid RC Number format. Expected format: [State Code][RTO Code][Series][Number] (e.g. KL01AB1234 or KA01MJ4040)."
        ];
    }

    $stateCode = $matches[1];
    $rtoCode   = $matches[2];
    $series    = $matches[3];
    $number    = $matches[4];

    // Validate State Code
    $validStates = get_valid_state_codes();
    if (!in_array($stateCode, $validStates, true)) {
        return [
            'valid'      => false,
            'normalized' => '',
            'state'      => $stateCode,
            'rto'        => $rtoCode,
            'series'     => $series,
            'number'     => $number,
            'error'      => "Invalid State Code '{$stateCode}' in RC Number. Must be a valid Indian state code (e.g. KL, KA, DL, MH)."
        ];
    }

    $normalized = "{$stateCode}{$rtoCode}{$series}{$number}";

    return [
        'valid'      => true,
        'normalized' => $normalized,
        'state'      => $stateCode,
        'rto'        => $rtoCode,
        'series'     => $series,
        'number'     => $number,
        'error'      => null
    ];
}

/**
 * Validates Pollution Under Control (PUC) certificate number and expiry date.
 *
 * Rules:
 * - Certificate Number: Alphanumeric (10-15 characters)
 * - Expiry Date: Must be a valid future date
 *
 * @param string|null $rawPuc
 * @param string|null $expiryDate YYYY-MM-DD
 * @return array ['valid' => bool, 'normalized' => string, 'expiry' => ?string, 'error' => ?string]
 */
function validate_puc_certificate(?string $rawPuc, ?string $expiryDate = null): array {
    $puc = trim((string)($rawPuc ?? ''));

    if (empty($puc)) {
        return ['valid' => false, 'normalized' => '', 'expiry' => null, 'error' => 'Pollution certificate (PUC) number is required.'];
    }

    // Clean alphanumeric characters with optional hyphens
    $cleanPuc = strtoupper(preg_replace('/[^A-Za-z0-9\-]/', '', $puc));
    $len = strlen(str_replace('-', '', $cleanPuc));

    if ($len < 10 || $len > 15) {
        return [
            'valid'      => false,
            'normalized' => '',
            'expiry'     => null,
            'error'      => "Pollution certificate number must be between 10 and 15 alphanumeric characters (found {$len})."
        ];
    }

    // Expiry date validation
    if (!empty($expiryDate)) {
        $expTime = strtotime($expiryDate);
        if (!$expTime) {
            return [
                'valid'      => false,
                'normalized' => $cleanPuc,
                'expiry'     => null,
                'error'      => 'Invalid PUC expiry date format. Please provide a valid date.'
            ];
        }

        $todayTime = strtotime(date('Y-m-d'));
        if ($expTime <= $todayTime) {
            return [
                'valid'      => false,
                'normalized' => $cleanPuc,
                'expiry'     => date('Y-m-d', $expTime),
                'error'      => 'Pollution certificate (PUC) has expired or is invalid. Expiry date must be in the future.'
            ];
        }
    }

    return [
        'valid'      => true,
        'normalized' => $cleanPuc,
        'expiry'     => !empty($expiryDate) ? date('Y-m-d', strtotime($expiryDate)) : null,
        'error'      => null
    ];
}

/**
 * Calculates late fees for a rental booking based on scheduled return vs actual return time.
 * Overdue rate defaults to ₹500 per day overdue (calendar day / 24-hour ceiling increments).
 *
 * @param string $expectedReturn Datetime string (e.g. '2026-09-10 10:00:00')
 * @param string|null $actualReturn Datetime string or null (defaults to current time if null)
 * @param float $dailyLateRate Daily penalty rate in INR (default: 500.00)
 * @return array ['is_overdue' => bool, 'overdue_days' => int, 'late_fee' => float, 'rate_per_day' => float, 'overdue_hours' => float]
 */
function calculate_late_fee(string $expectedReturn, ?string $actualReturn = null, float $dailyLateRate = 500.00): array {
    $expTimestamp = strtotime($expectedReturn);
    if (!$expTimestamp) {
        return [
            'is_overdue'    => false,
            'overdue_days'  => 0,
            'overdue_hours' => 0.0,
            'late_fee'      => 0.00,
            'rate_per_day'  => $dailyLateRate
        ];
    }

    $actualTimestamp = !empty($actualReturn) ? strtotime($actualReturn) : time();
    if (!$actualTimestamp || $actualTimestamp <= $expTimestamp) {
        return [
            'is_overdue'    => false,
            'overdue_days'  => 0,
            'overdue_hours' => 0.0,
            'late_fee'      => 0.00,
            'rate_per_day'  => $dailyLateRate
        ];
    }

    $diffSeconds = $actualTimestamp - $expTimestamp;
    $overdueHours = round($diffSeconds / 3600, 1);
    // Ceiling of 24-hour blocks (e.g., 1 hour late counts as 1 day overdue @ ₹500/day)
    $overdueDays = (int)max(1, ceil($diffSeconds / 86400));
    $lateFee = round($overdueDays * $dailyLateRate, 2);

    return [
        'is_overdue'    => true,
        'overdue_days'  => $overdueDays,
        'overdue_hours' => $overdueHours,
        'late_fee'      => $lateFee,
        'rate_per_day'  => $dailyLateRate
    ];
}

/**
 * Validates Insurance policy number, insurer name, and expiry date.
 *
 * Rules:
 * - Policy Number: Strictly alphanumeric (letters and numbers only, no spaces or special characters), 8 to 16 characters
 * - Insurer Name: Must be in predefined insurer list (optional if omitted)
 * - Expiry Date: Must be a valid future date (optional if omitted)
 *
 * @param string|null $rawPolicy
 * @param string|null $insurer
 * @param string|null $expiryDate YYYY-MM-DD
 * @return array ['valid' => bool, 'normalized' => string, 'insurer' => ?string, 'expiry' => ?string, 'error' => ?string]
 */
function validate_insurance_policy(?string $rawPolicy, ?string $insurer = null, ?string $expiryDate = null): array {
    $policy = trim((string)($rawPolicy ?? ''));

    if (empty($policy)) {
        return ['valid' => false, 'normalized' => '', 'insurer' => null, 'expiry' => null, 'error' => 'Insurance policy number is required.'];
    }

    // Strictly alphanumeric: letters and numbers only, no spaces or special characters
    if (!preg_match('/^[A-Za-z0-9]+$/', $policy)) {
        return [
            'valid'      => false,
            'normalized' => '',
            'insurer'    => null,
            'expiry'     => null,
            'error'      => 'Insurance policy number must be strictly alphanumeric (letters and numbers only, no spaces or special characters).'
        ];
    }

    $len = strlen($policy);
    if ($len < 8 || $len > 16) {
        return [
            'valid'      => false,
            'normalized' => '',
            'insurer'    => null,
            'expiry'     => null,
            'error'      => "Insurance policy number must be between 8 and 16 characters (found {$len})."
        ];
    }

    $cleanPolicy = strtoupper($policy);

    // Insurer validation
    if (!empty($insurer)) {
        $validInsurers = get_predefined_insurers();
        $matched = false;
        $cleanInput = trim($insurer);
        foreach ($validInsurers as $item) {
            if (strcasecmp($item, $cleanInput) === 0 || stripos($cleanInput, $item) !== false || stripos($item, $cleanInput) !== false) {
                $insurer = $item;
                $matched = true;
                break;
            }
        }
        if (!$matched) {
            return [
                'valid'      => false,
                'normalized' => $cleanPolicy,
                'insurer'    => null,
                'expiry'     => null,
                'error'      => "Selected insurer '{$insurer}' is not in the approved insurance provider list."
            ];
        }
    }

    // Expiry date validation
    if (!empty($expiryDate)) {
        $expTime = strtotime($expiryDate);
        if (!$expTime) {
            return [
                'valid'      => false,
                'normalized' => $cleanPolicy,
                'insurer'    => $insurer,
                'expiry'     => null,
                'error'      => 'Invalid insurance policy expiry date format.'
            ];
        }

        $todayTime = strtotime(date('Y-m-d'));
        if ($expTime <= $todayTime) {
            return [
                'valid'      => false,
                'normalized' => $cleanPolicy,
                'insurer'    => $insurer,
                'expiry'     => date('Y-m-d', $expTime),
                'error'      => 'Insurance policy has expired or is invalid. Expiry date must be in the future.'
            ];
        }
    }

    return [
        'valid'      => true,
        'normalized' => $cleanPolicy,
        'insurer'    => $insurer,
        'expiry'     => !empty($expiryDate) ? date('Y-m-d', strtotime($expiryDate)) : null,
        'error'      => null
    ];
}

/**
 * ----------------------------------------------------------
 * 6. AUDIT TRAIL LOGGING ENGINE
 * ----------------------------------------------------------
 */

/**
 * Records an immutable administrative audit action into the audit_logs table.
 *
 * @param int|null $adminId Admin performing the action (defaults to logged-in admin ID)
 * @param string $actionType e.g. 'customer_approved', 'customer_rejected', 'car_added', 'overdue_reminder_sent', 'vehicle_returned'
 * @param string $targetType e.g. 'user', 'driver', 'car', 'booking'
 * @param int|null $targetId Primary key of the affected entity
 * @param string $details Human-readable summary or JSON details
 * @return bool
 */
function log_audit_action(?int $adminId, string $actionType, string $targetType, ?int $targetId, string $details = ''): bool {
    try {
        $pdo = getDBConnection();
        if ($adminId === null && isLoggedIn() && getLoggedInRole() === 'admin') {
            $adminId = getLoggedInId();
        }

        $ipAddress = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        if (isset($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $ipAddress = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0];
        }

        $stmt = $pdo->prepare("
            INSERT INTO audit_logs (admin_id, action_type, target_type, target_id, details, ip_address, created_at)
            VALUES (:admin_id, :action_type, :target_type, :target_id, :details, :ip, NOW())
        ");

        return $stmt->execute([
            'admin_id'    => $adminId,
            'action_type' => $actionType,
            'target_type' => $targetType,
            'target_id'   => $targetId,
            'details'     => $details,
            'ip'          => $ipAddress
        ]);
    } catch (Exception $e) {
        error_log("Audit Log Error: " . $e->getMessage());
        return false;
    }
}

/**
 * Retrieves audit logs with optional filtering, search, and pagination.
 *
 * @param string|null $actionType
 * @param string|null $search
 * @param int $limit
 * @param int $offset
 * @return array
 */
function get_audit_logs(?string $actionType = null, ?string $search = null, int $limit = 50, int $offset = 0): array {
    try {
        $pdo = getDBConnection();
        $where = [];
        $params = [];

        if (!empty($actionType) && $actionType !== 'all') {
            $where[] = "a.action_type = :action_type";
            $params['action_type'] = $actionType;
        }

        if (!empty($search)) {
            $where[] = "(a.details LIKE :search OR adm.username LIKE :search OR a.target_type LIKE :search OR a.ip_address LIKE :search)";
            $params['search'] = "%{$search}%";
        }

        $whereClause = !empty($where) ? "WHERE " . implode(" AND ", $where) : "";

        $stmt = $pdo->prepare("
            SELECT a.*, adm.username AS admin_username, adm.email AS admin_email
            FROM audit_logs a
            LEFT JOIN admins adm ON a.admin_id = adm.id
            {$whereClause}
            ORDER BY a.id DESC
            LIMIT :limit OFFSET :offset
        ");

        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    } catch (Exception $e) {
        error_log("Fetch Audit Logs Error: " . $e->getMessage());
        return [];
    }
}

/**
 * Returns total count of audit logs matching filter.
 *
 * @param string|null $actionType
 * @param string|null $search
 * @return int
 */
function get_audit_logs_count(?string $actionType = null, ?string $search = null): int {
    try {
        $pdo = getDBConnection();
        $where = [];
        $params = [];

        if (!empty($actionType) && $actionType !== 'all') {
            $where[] = "a.action_type = :action_type";
            $params['action_type'] = $actionType;
        }

        if (!empty($search)) {
            $where[] = "(a.details LIKE :search OR a.target_type LIKE :search OR a.ip_address LIKE :search)";
            $params['search'] = "%{$search}%";
        }

        $whereClause = !empty($where) ? "WHERE " . implode(" AND ", $where) : "";

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM audit_logs a {$whereClause}");
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    } catch (Exception $e) {
        return 0;
    }
}

/**
 * ----------------------------------------------------------
 * 6. VEHICLE BOOKING AVAILABILITY & OVERLAP PREVENTION ENGINE
 * ------------------------------------------------------/**
 * Calculates real-time stock quantity, active booked units, available units,
 * and dynamic status for a vehicle across a specific date/time window.
 * 
 * Mathematical Overlap Condition:
 * (booking_pickup < window_return AND booking_return > window_pickup)
 * 
 * Active blocking statuses:
 * 'pending', 'confirmed', 'ongoing' (status NOT IN ('cancelled', 'completed', 'returned'))
 * 
 * @param int|array $carOrId Car ID (int) or Car record associative array
 * @param string|null $pickup Optional requested pickup datetime (e.g. '2026-09-20 09:00:00')
 * @param string|null $return Optional requested return datetime (e.g. '2026-09-22 18:00:00')
 * @param int|null $excludeBookingId Optional booking ID to exclude (for modifications/rescheduling)
 * @return array Multi-unit stock and availability dictionary
 */
function get_car_stock_and_availability($carOrId, ?string $pickup = null, ?string $return = null, ?int $excludeBookingId = null): array {
    try {
        $pdo = getDBConnection();
        $car = null;

        if (is_array($carOrId)) {
            $car = $carOrId;
            $carId = (int)($car['id'] ?? 0);
        } else {
            $carId = (int)$carOrId;
            $stmtCar = $pdo->prepare("SELECT id, name, brand, stock_quantity, status FROM cars WHERE id = :id LIMIT 1");
            $stmtCar->execute(['id' => $carId]);
            $car = $stmtCar->fetch(PDO::FETCH_ASSOC);
        }

        if (!$car) {
            return [
                'car_id'          => $carId,
                'total_stock'     => 0,
                'booked_count'    => 0,
                'available_count' => 0,
                'status_key'      => 'fully_booked',
                'status_label'    => 'Unavailable',
                'badge_class'     => 'badge-danger',
                'is_bookable'     => false,
                'pickup_window'   => null,
                'return_window'   => null
            ];
        }

        $totalStock = max(1, (int)($car['stock_quantity'] ?? 5));
        $carStatus  = strtolower(trim($car['status'] ?? 'available'));

        // Determine target evaluation window
        $hasCustomWindow = !empty($pickup) && !empty($return);
        if ($hasCustomWindow) {
            $pickupStr = date('Y-m-d H:i:s', strtotime($pickup));
            $returnStr = date('Y-m-d H:i:s', strtotime($return));
        } else {
            // General / Real-time snapshot window: currently active or overlapping the next 24 hours
            $pickupStr = date('Y-m-d H:i:s');
            $returnStr = date('Y-m-d H:i:s', strtotime('+24 hours'));
        }

        // Count active overlapping bookings for this vehicle
        $sql = "
            SELECT COUNT(*) AS booked_count
            FROM bookings
            WHERE car_id = :car_id
              AND booking_status NOT IN ('cancelled', 'completed', 'returned')
              AND (pickup_datetime < :window_return AND return_datetime > :window_pickup)
        ";
        $params = [
            'car_id'        => $carId,
            'window_pickup' => $pickupStr,
            'window_return' => $returnStr
        ];

        if ($excludeBookingId !== null && $excludeBookingId > 0) {
            $sql .= " AND id != :exclude_id";
            $params['exclude_id'] = $excludeBookingId;
        }

        $stmtCount = $pdo->prepare($sql);
        $stmtCount->execute($params);
        $bookedCount = (int)$stmtCount->fetchColumn();

        $availableCount = max(0, $totalStock - $bookedCount);

        // Determine Dynamic Availability Status
        if ($carStatus === 'maintenance') {
            $statusKey   = 'maintenance';
            $statusLabel = 'Under Maintenance';
            $badgeClass  = 'badge-danger';
            $isBookable  = false;
        } elseif ($availableCount <= 0) {
            $statusKey   = 'fully_booked';
            $statusLabel = 'Fully Booked';
            $badgeClass  = 'badge-danger';
            $isBookable  = false;
        } elseif (($availableCount <= 2 && $totalStock > 2) || ($availableCount < $totalStock)) {
            $statusKey   = 'limited';
            $statusLabel = 'Limited Availability';
            $badgeClass  = 'badge-warning';
            $isBookable  = true;
        } else {
            $statusKey   = 'available';
            $statusLabel = 'Available';
            $badgeClass  = 'badge-success';
            $isBookable  = true;
        }

        return [
            'car_id'          => $carId,
            'total_stock'     => $totalStock,
            'booked_count'    => $bookedCount,
            'available_count' => $availableCount,
            'status_key'      => $statusKey,
            'status_label'    => $statusLabel,
            'badge_class'     => $badgeClass,
            'is_bookable'     => $isBookable,
            'pickup_window'   => $hasCustomWindow ? $pickupStr : null,
            'return_window'   => $hasCustomWindow ? $returnStr : null
        ];
    } catch (Exception $e) {
        error_log("Get Car Stock and Availability Error: " . $e->getMessage());
        return [
            'car_id'          => (int)($carOrId['id'] ?? $carOrId),
            'total_stock'     => 1,
            'booked_count'    => 0,
            'available_count' => 1,
            'status_key'      => 'available',
            'status_label'    => 'Available',
            'badge_class'     => 'badge-success',
            'is_bookable'     => true,
            'pickup_window'   => null,
            'return_window'   => null
        ];
    }
}

/**
 * Checks whether booking requested period would exceed available vehicle stock.
 * 
 * Multi-Unit Stock Model:
 * If booked_units < total_stock -> Unit available (returns null)
 * If booked_units >= total_stock -> Fully booked (returns conflict details array)
 * 
 * @param int $carId Target vehicle ID
 * @param string $newPickup Requested pickup datetime (e.g. '2026-09-20 09:00:00')
 * @param string $newReturn Requested return datetime (e.g. '2026-09-22 18:00:00')
 * @param int|null $excludeBookingId Optional booking ID to exclude (for rescheduling/edits)
 * @return array|null Returns conflict information if stock exhausted, or null if available.
 */
function check_vehicle_booking_overlap(int $carId, string $newPickup, string $newReturn, ?int $excludeBookingId = null): ?array {
    try {
        $avail = get_car_stock_and_availability($carId, $newPickup, $newReturn, $excludeBookingId);

        if (!$avail['is_bookable'] || $avail['available_count'] <= 0) {
            // Fetch one of the conflicting active bookings for diagnostic details
            $pdo = getDBConnection();
            $pickupStr = date('Y-m-d H:i:s', strtotime($newPickup));
            $returnStr = date('Y-m-d H:i:s', strtotime($newReturn));

            $sql = "
                SELECT b.id, b.booking_code, b.user_id, b.car_id, b.pickup_datetime, b.return_datetime, 
                       b.booking_status, b.payment_status, u.name AS customer_name
                FROM bookings b
                LEFT JOIN users u ON b.user_id = u.id
                WHERE b.car_id = :car_id
                  AND b.booking_status NOT IN ('cancelled', 'completed', 'returned')
                  AND (b.pickup_datetime < :new_return AND b.return_datetime > :new_pickup)
            ";
            $params = [
                'car_id'     => $carId,
                'new_pickup' => $pickupStr,
                'new_return' => $returnStr
            ];
            if ($excludeBookingId !== null && $excludeBookingId > 0) {
                $sql .= " AND b.id != :exclude_id";
                $params['exclude_id'] = $excludeBookingId;
            }
            $sql .= " ORDER BY b.pickup_datetime ASC LIMIT 1";

            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $conflictRow = $stmt->fetch(PDO::FETCH_ASSOC);

            return array_merge($avail, $conflictRow ?: []);
        }

        return null;
    } catch (Exception $e) {
        error_log("Check Booking Overlap Error: " . $e->getMessage());
        return null;
    }
}

/**
 * Renders a stylized Stock & Unit Breakdown badge component for UI display.
 * 
 * @param int $totalStock Total units registered
 * @param int $availableCount Currently available units
 * @param int $bookedCount Currently booked units
 * @param string $statusKey Status code ('available', 'limited', 'fully_booked', 'maintenance')
 * @return string HTML markup for stock pill
 */
function render_stock_badge(int $totalStock, int $availableCount, int $bookedCount, string $statusKey = 'available'): string {
    $availColor = '#34d399';
    if ($availableCount <= 0) {
        $availColor = '#f87171';
    } elseif ($availableCount <= 2 && $totalStock > 2) {
        $availColor = '#fbbf24';
    }

    $bookedColor = $bookedCount > 0 ? '#38bdf8' : 'var(--text-muted)';

    return sprintf(
        '<div style="display: inline-flex; align-items: center; gap: 8px; font-size: 11px; background: rgba(255, 255, 255, 0.04); border: 1px solid var(--border-color); padding: 4px 10px; border-radius: 6px;">
            <span><span style="color: var(--text-muted);">Stock:</span> <strong style="color: #fff;">%d</strong></span>
            <span style="color: rgba(255,255,255,0.2);">&bull;</span>
            <span><span style="color: var(--text-muted);">Avail:</span> <strong style="color: %s;">%d</strong></span>
            <span style="color: rgba(255,255,255,0.2);">&bull;</span>
            <span><span style="color: var(--text-muted);">Booked:</span> <strong style="color: %s;">%d</strong></span>
        </div>',
        $totalStock,
        $availColor,
        $availableCount,
        $bookedColor,
        $bookedCount
    );
}

/**
 * Retrieves all upcoming active booked date ranges for a vehicle.
 *
 * @param int $carId Target vehicle ID
 * @return array List of booked intervals ['pickup' => string, 'return' => string, 'code' => string, 'status' => string]
 */
function get_car_booked_ranges(int $carId): array {
    try {
        $pdo = getDBConnection();
        $stmt = $pdo->prepare("
            SELECT id, booking_code, pickup_datetime, return_datetime, booking_status
            FROM bookings
            WHERE car_id = :car_id
              AND booking_status NOT IN ('cancelled', 'completed', 'returned')
              AND return_datetime >= NOW()
            ORDER BY pickup_datetime ASC
        ");
        $stmt->execute(['car_id' => $carId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log("Get Car Booked Ranges Error: " . $e->getMessage());
        return [];
    }
}

/**
 * Synchronizes booking and trip statuses based on pickup time for self-drive rentals.
 * Chauffeur bookings (with_driver = 1) require customer OTP verification by the assigned driver.
 *
 * @param PDO|null $pdo
 * @return void
 */
function sync_active_booking_statuses(?PDO $pdo = null): void {
    try {
        if ($pdo === null) {
            $pdo = getDBConnection();
        }
        $pdo->exec("
            UPDATE bookings 
            SET booking_status = 'ongoing' 
            WHERE booking_status = 'confirmed' 
              AND with_driver = 0
              AND driver_required = 0
              AND pickup_datetime <= NOW() 
              AND actual_return_date IS NULL
        ");
    } catch (Exception $e) {
        error_log("Status sync error: " . $e->getMessage());
    }
}

/**
 * Generates a unique, non-fixed, cryptographically random 6-digit Trip Verification Code (OTP).
 *
 * @return string 6-digit numeric string (e.g. '583214')
 */
function generate_trip_verification_code(): string {
    try {
        $pdo = getDBConnection();
        $maxAttempts = 10;
        
        for ($i = 0; $i < $maxAttempts; $i++) {
            // Generate random 6-digit integer from 100000 to 999999
            $code = (string)random_int(100000, 999999);
            
            // Verify uniqueness among active/pending bookings
            $stmt = $pdo->prepare("
                SELECT COUNT(*) 
                FROM bookings 
                WHERE verification_code = :code 
                  AND verification_code_status = 'pending'
                  AND booking_status NOT IN ('cancelled', 'completed', 'returned')
            ");
            $stmt->execute(['code' => $code]);
            if ((int)$stmt->fetchColumn() === 0) {
                return $code;
            }
        }
        
        return (string)random_int(100000, 999999);
    } catch (Exception $e) {
        error_log("OTP generation error: " . $e->getMessage());
        return (string)random_int(100000, 999999);
    }
}

/**
 * Retrieves all approved drivers with their real-time availability status for a target booking schedule.
 * Detects overlapping trips to prevent double-booking drivers.
 *
 * @param string $pickupDateTime Target pickup datetime (e.g. '2026-10-01 10:00:00')
 * @param string $returnDateTime Target return datetime (e.g. '2026-10-05 18:00:00')
 * @param int|null $excludeBookingId Optional booking ID to exclude (for modifications)
 * @return array List of drivers with 'is_available' flag and conflict metadata
 */
function get_available_drivers_for_schedule(?string $pickupDateTime, ?string $returnDateTime, ?int $excludeBookingId = null): array {
    try {
        if (empty($pickupDateTime) || empty($returnDateTime)) {
            return [];
        }
        $pdo = getDBConnection();
        $pickupTs = strtotime($pickupDateTime);
        $returnTs = strtotime($returnDateTime);
        if (!$pickupTs || !$returnTs) {
            return [];
        }
        $pickupStr = date('Y-m-d H:i:s', $pickupTs);
        $returnStr = date('Y-m-d H:i:s', $returnTs);

        // 1. Fetch all certified/approved drivers
        $drivers = $pdo->query("
            SELECT id, name, phone, license_no, experience_years, rating, status, avatar
            FROM drivers
            WHERE status NOT IN ('pending_approval', 'rejected')
            ORDER BY name ASC
        ")->fetchAll(PDO::FETCH_ASSOC);

        // 2. Fetch active overlapping bookings for drivers
        $sql = "
            SELECT b.driver_id, b.id AS booking_id, b.booking_code, b.pickup_datetime, b.return_datetime, b.booking_status
            FROM bookings b
            WHERE b.driver_id IS NOT NULL
              AND b.booking_status NOT IN ('cancelled', 'completed', 'returned')
              AND (b.pickup_datetime < :window_return AND b.return_datetime > :window_pickup)
        ";
        $params = [
            'window_pickup' => $pickupStr,
            'window_return' => $returnStr
        ];

        if ($excludeBookingId !== null && $excludeBookingId > 0) {
            $sql .= " AND b.id != :exclude_id";
            $params['exclude_id'] = $excludeBookingId;
        }

        $stmtOverlap = $pdo->prepare($sql);
        $stmtOverlap->execute($params);
        $overlaps = $stmtOverlap->fetchAll(PDO::FETCH_ASSOC);

        $busyDriverMap = [];
        foreach ($overlaps as $ov) {
            $did = (int)$ov['driver_id'];
            $busyDriverMap[$did] = $ov;
        }

        // 3. Annotate driver list with availability details
        foreach ($drivers as &$drv) {
            $did = (int)$drv['id'];
            if (isset($busyDriverMap[$did])) {
                $drv['is_available'] = false;
                $drv['conflict_booking'] = $busyDriverMap[$did];
                $drv['conflict_reason'] = "Booked for Booking #{$busyDriverMap[$did]['booking_code']} (" . date('d M H:i', strtotime($busyDriverMap[$did]['pickup_datetime'])) . " - " . date('d M H:i', strtotime($busyDriverMap[$did]['return_datetime'])) . ")";
            } else {
                $drv['is_available'] = true;
                $drv['conflict_booking'] = null;
                $drv['conflict_reason'] = null;
            }
        }
        unset($drv);

        // Sort: Available drivers first, then by rating desc
        usort($drivers, function($a, $b) {
            if ($a['is_available'] !== $b['is_available']) {
                return $a['is_available'] ? -1 : 1;
            }
            return (float)$b['rating'] <=> (float)$a['rating'];
        });

        return $drivers;
    } catch (Exception $e) {
        error_log("Get available drivers error: " . $e->getMessage());
        return [];
    }
}

/**
 * Checks if a specific driver is available for a requested schedule without conflicts.
 *
 * @param int $driverId
 * @param string|null $pickupDateTime
 * @param string|null $returnDateTime
 * @param int|null $excludeBookingId
 * @return bool
 */
function is_driver_available_for_schedule(int $driverId, ?string $pickupDateTime, ?string $returnDateTime, ?int $excludeBookingId = null): bool {
    try {
        if (empty($pickupDateTime) || empty($returnDateTime)) {
            return false;
        }
        $pdo = getDBConnection();
        $pickupTs = strtotime($pickupDateTime);
        $returnTs = strtotime($returnDateTime);
        if (!$pickupTs || !$returnTs) {
            return false;
        }
        $pickupStr = date('Y-m-d H:i:s', $pickupTs);
        $returnStr = date('Y-m-d H:i:s', $returnTs);

        // Check if driver is approved
        $stmtDrv = $pdo->prepare("SELECT status FROM drivers WHERE id = :id LIMIT 1");
        $stmtDrv->execute(['id' => $driverId]);
        $status = $stmtDrv->fetchColumn();
        if (!$status || in_array($status, ['pending_approval', 'rejected'])) {
            return false;
        }

        // Check overlapping bookings
        $sql = "
            SELECT COUNT(*) 
            FROM bookings
            WHERE driver_id = :driver_id
              AND booking_status NOT IN ('cancelled', 'completed', 'returned')
              AND (pickup_datetime < :window_return AND return_datetime > :window_pickup)
        ";
        $params = [
            'driver_id'     => $driverId,
            'window_pickup' => $pickupStr,
            'window_return' => $returnStr
        ];

        if ($excludeBookingId !== null && $excludeBookingId > 0) {
            $sql .= " AND id != :exclude_id";
            $params['exclude_id'] = $excludeBookingId;
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $conflictCount = (int)$stmt->fetchColumn();

        return ($conflictCount === 0);
    } catch (Exception $e) {
        error_log("Driver schedule check error: " . $e->getMessage());
        return false;
    }
}

/**
 * Strict Server-Side Trip Verification & Start Engine.
 *
 * @param int $tripId Target Trip ID
 * @param int $driverId Logged-in Driver ID
 * @param string $inputCode 6-digit code entered by driver
 * @param int $startOdometer Starting odometer reading
 * @param string|null $errorMsg Reference error string on failure
 * @return bool True on successful verification and trip start, false on failure
 */
function verify_trip_code(int $tripId, int $driverId, string $inputCode, int $startOdometer, ?string &$errorMsg = null): bool {
    $errorMsg = null;
    $cleanCode = trim($inputCode);

    if (empty($cleanCode) || strlen($cleanCode) !== 6 || !ctype_digit($cleanCode)) {
        $errorMsg = "Please enter a valid 6-digit numeric Trip Verification Code.";
        return false;
    }

    if ($startOdometer <= 0) {
        $errorMsg = "Please enter a valid initial odometer reading (greater than 0 km).";
        return false;
    }

    try {
        $pdo = getDBConnection();
        $pdo->beginTransaction();

        // 1. Lock trip and booking record for verification
        $stmt = $pdo->prepare("
            SELECT t.*, b.id AS b_id, b.booking_code, b.user_id, b.car_id, b.driver_id AS b_driver_id,
                   b.booking_status, b.verification_code, b.verification_code_status,
                   b.failed_verification_attempts, b.pickup_datetime, b.return_datetime,
                   u.name AS customer_name, u.phone AS customer_phone
            FROM trips t
            JOIN bookings b ON t.booking_id = b.id
            JOIN users u ON b.user_id = u.id
            WHERE t.id = :trip_id
            FOR UPDATE
        ");
        $stmt->execute(['trip_id' => $tripId]);
        $trip = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$trip) {
            $pdo->rollBack();
            $errorMsg = "Assigned trip record not found.";
            return false;
        }

        // 2. Security Check: Assigned Driver Match
        if ((int)$trip['driver_id'] !== $driverId || (int)$trip['b_driver_id'] !== $driverId) {
            $pdo->rollBack();
            $errorMsg = "Security Violation: You are not the assigned chauffeur for this booking.";
            return false;
        }

        // 3. State Transition Validation: ONLY Assigned or Accepted -> Ongoing is permitted
        if ($trip['trip_status'] === 'ongoing' || $trip['booking_status'] === 'ongoing') {
            $pdo->rollBack();
            $errorMsg = "Transition Violation: This trip is already Ongoing and cannot be started again.";
            return false;
        }

        if ($trip['trip_status'] === 'completed' || in_array($trip['booking_status'], ['completed', 'returned', 'cancelled'])) {
            $pdo->rollBack();
            $errorMsg = "Transition Violation: Cannot start a trip that is already completed or finalized.";
            return false;
        }

        if (!in_array($trip['trip_status'], ['assigned', 'accepted'])) {
            $pdo->rollBack();
            $errorMsg = "Transition Violation: Only Assigned trips can be started (Current Status: " . ucfirst($trip['trip_status']) . ").";
            return false;
        }

        // 4. Brute-Force Rate Limiting (Max 5 Failed Attempts)
        $failedAttempts = (int)($trip['failed_verification_attempts'] ?? 0);
        if ($failedAttempts >= 5) {
            $pdo->rollBack();
            $errorMsg = "Security Lockout: Maximum incorrect code attempts (5) exceeded. Trip start is locked. Please contact Drivemate Dispatch Support.";
            return false;
        }

        // 5. Check if verification code exists and is pending
        if (empty($trip['verification_code'])) {
            $pdo->rollBack();
            $errorMsg = "No verification code has been generated for this booking. Please contact Admin.";
            return false;
        }

        if ($trip['verification_code_status'] === 'verified') {
            $pdo->rollBack();
            $errorMsg = "This verification code has already been used and cannot be reused.";
            return false;
        }

        // 6. Compare Verification Code (Constant-time string comparison)
        if (!hash_equals((string)$trip['verification_code'], $cleanCode)) {
            // Increment failed attempts
            $pdo->prepare("
                UPDATE bookings 
                SET failed_verification_attempts = failed_verification_attempts + 1 
                WHERE id = :id
            ")->execute(['id' => $trip['b_id']]);

            $newFailed = $failedAttempts + 1;
            $remaining = max(0, 5 - $newFailed);

            log_audit_action(
                null,
                'invalid_trip_otp_attempt',
                'booking',
                $trip['b_id'],
                "Driver #{$driverId} entered invalid OTP for Booking #{$trip['booking_code']}. Attempt {$newFailed}/5."
            );

            $pdo->commit();
            $errorMsg = "Invalid Trip Verification Code. Please verify the 6-digit code with the customer. ({$remaining} attempt" . ($remaining === 1 ? '' : 's') . " remaining)";
            return false;
        }

        // 7. Successful Verification: Start Trip & Transition All Records
        $nowStr = date('Y-m-d H:i:s');

        // Update booking record
        $stmtUpdB = $pdo->prepare("
            UPDATE bookings 
            SET booking_status = 'ongoing',
                verification_code_status = 'verified',
                code_verified_at = :now_time,
                trip_start_datetime = :now_time2,
                initial_odometer = :start_odo
            WHERE id = :id
        ");
        $stmtUpdB->execute([
            'now_time'  => $nowStr,
            'now_time2' => $nowStr,
            'start_odo' => $startOdometer,
            'id'        => $trip['b_id']
        ]);

        // Update trip record
        $stmtUpdT = $pdo->prepare("
            UPDATE trips 
            SET trip_status = 'ongoing',
                start_time = :now_time,
                start_odometer = :start_odo
            WHERE id = :id
        ");
        $stmtUpdT->execute([
            'now_time'  => $nowStr,
            'start_odo' => $startOdometer,
            'id'        => $tripId
        ]);

        // Update driver status to on_trip
        $pdo->prepare("UPDATE drivers SET status = 'on_trip' WHERE id = :id")->execute(['id' => $driverId]);

        // Send customer notification
        create_notification(
            (int)$trip['user_id'],
            "Your chauffeur has verified your Trip Verification Code. Your journey (Booking #{$trip['booking_code']}) has officially started! Initial Odometer: {$startOdometer} km.",
            "trip_started"
        );

        // Log audit action
        log_audit_action(
            null,
            'trip_started_with_otp',
            'trip',
            $tripId,
            "Chauffeur #{$driverId} verified OTP code for Booking #{$trip['booking_code']} and started trip at odometer {$startOdometer} km."
        );

        $pdo->commit();
        return true;
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log("Verify trip code exception: " . $e->getMessage());
        $errorMsg = "An error occurred during verification. Please try again.";
        return false;
    }
}

/**
 * Renders stylized customer-facing Trip Verification Code badge component.
 *
 * @param string|null $code 6-digit OTP string
 * @param string $status 'pending' or 'verified'
 * @param string|null $verifiedAt Datetime of verification
 * @return string HTML card markup
 */
function render_verification_code_badge(?string $code, string $status = 'pending', ?string $verifiedAt = null): string {
    if (empty($code)) {
        return '<div style="background: rgba(245, 158, 11, 0.08); border: 1px dashed rgba(245, 158, 11, 0.3); border-radius: 10px; padding: 12px 16px; font-size: 13px; color: #fbbf24;">
            <i class="fa-solid fa-clock"></i> <strong>Chauffeur Assignment Pending:</strong> A 6-digit Trip Verification Code will be generated automatically once your driver is assigned.
        </div>';
    }

    if ($status === 'verified') {
        return sprintf(
            '<div style="background: rgba(16, 185, 129, 0.08); border: 1px solid rgba(16, 185, 129, 0.3); border-radius: 10px; padding: 12px 16px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px;">
                <div style="display: flex; align-items: center; gap: 10px;">
                    <div style="width: 36px; height: 36px; border-radius: 50%%; background: rgba(16, 185, 129, 0.2); color: #34d399; display: flex; align-items: center; justify-content: center; font-size: 16px;">
                        <i class="fa-solid fa-circle-check"></i>
                    </div>
                    <div>
                        <div style="font-size: 13px; font-weight: 700; color: #34d399;">Customer Verified &amp; Trip Started</div>
                        <div style="font-size: 11px; color: var(--text-muted);">Verified on %s</div>
                    </div>
                </div>
                <span class="badge badge-success"><i class="fa-solid fa-shield-check"></i> Code Used</span>
            </div>',
            $verifiedAt ? format_datetime($verifiedAt) : 'Trip Pickup'
        );
    }

    // Pending Verification (Ready for pickup handover)
    return sprintf(
        '<div style="background: linear-gradient(135deg, rgba(2, 132, 199, 0.12), rgba(16, 185, 129, 0.12)); border: 1px solid rgba(56, 189, 248, 0.4); border-radius: 12px; padding: 14px 18px; box-shadow: 0 4px 20px rgba(0,0,0,0.2);">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; flex-wrap: wrap; gap: 8px;">
                <span style="font-size: 11px; text-transform: uppercase; letter-spacing: 0.5px; color: #38bdf8; font-weight: 700;">
                    <i class="fa-solid fa-shield-halved"></i> Trip Verification Code
                </span>
                <span class="badge badge-warning" style="font-size: 11px;"><i class="fa-solid fa-key"></i> Required at Pickup</span>
            </div>
            <div style="display: flex; align-items: center; gap: 14px; flex-wrap: wrap; margin-bottom: 8px;">
                <div style="font-family: \'Outfit\', monospace; font-size: 28px; font-weight: 900; letter-spacing: 6px; color: #38bdf8; background: rgba(0,0,0,0.4); padding: 4px 16px; border-radius: 8px; border: 1px dashed rgba(56, 189, 248, 0.5);">
                    %s
                </div>
            </div>
            <div style="font-size: 12px; color: #f1f5f9; line-height: 1.4;">
                <i class="fa-solid fa-handshake" style="color: #34d399; margin-right: 4px;"></i> <strong>Give this 6-digit code to your assigned driver at pickup</strong> to start your trip.
            </div>
        </div>',
        htmlspecialchars($code, ENT_QUOTES, 'UTF-8')
    );
}






