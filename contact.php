<?php
/**
 * ==========================================================
 * Drivemate – Car Rental System (CRS)
 * Contact Support & Inquiry Form (Phase 3)
 * ==========================================================
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$pdo = getDBConnection();
$name = '';
$email = '';
$phone = '';
$subject = '';
$message = '';
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 1. Validate CSRF Token
    if (!validate_csrf_token()) {
        $error = "Security session expired. Please refresh and try again.";
    } else {
        // 2. Sanitize and Extract Inputs
        $name    = post('name', '');
        $email   = post('email', '');
        $phone   = post('phone', '');
        $subject = post('subject', '');
        $message = post('message', '');

        // 3. Validation
        $emailCheck = validate_and_normalize_email($email);
        if (empty($name) || empty($email) || empty($subject) || empty($message)) {
            $error = "Please fill in all required fields marked with an asterisk (*).";
        } elseif (!$emailCheck['valid']) {
            $error = $emailCheck['error'];
        } else {
            $email = $emailCheck['normalized'];
            try {
                // 4. Insert into contact_messages table via PDO prepared statement
                $stmt = $pdo->prepare("
                    INSERT INTO contact_messages (name, email, phone, subject, message, status)
                    VALUES (:name, :email, :phone, :subject, :message, 'unread')
                ");
                $stmt->execute([
                    'name'    => $name,
                    'email'   => $email,
                    'phone'   => $phone,
                    'subject' => $subject,
                    'message' => $message
                ]);

                redirect(url('contact.php'), 'Thank you! Your message has been recorded. Our team will review your inquiry.', 'success');
            } catch (PDOException $e) {
                error_log("Contact submission error: " . $e->getMessage());
                $error = "A database error occurred. Please try again later.";
            }
        }
    }
}

$pageTitle = "Contact Support & Inquiries | Drivemate";
include __DIR__ . '/includes/header.php';
?>

<div class="dashboard-header" style="margin-bottom: 25px;">
    <div class="dashboard-title">
        <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 6px;">
            <span class="badge badge-info"><i class="fa-solid fa-envelope"></i> Get In Touch</span>
            <span class="badge badge-success"><i class="fa-solid fa-headset"></i> Support Center</span>
        </div>
        <h1>Contact Drivemate</h1>
        <p>Have questions about corporate fleet reservations, special inquiries? Send us a message.</p>
    </div>
</div>

<div style="display: grid; grid-template-columns: 1.2fr 1fr; gap: 35px; margin-bottom: 60px;">
    <!-- Contact Form Card -->
    <div class="glass-card">
        <h3 style="font-size: 20px; margin-bottom: 20px; display: flex; align-items: center; gap: 10px;">
            <i class="fa-solid fa-paper-plane" style="color: var(--primary);"></i> Send Us an Inquiry
        </h3>

        <?php if ($error): ?>
            <div class="alert alert-danger" style="margin-bottom: 20px;">
                <i class="fa-solid fa-circle-exclamation" style="font-size: 18px; margin-top: 2px;"></i>
                <div><?= e($error) ?></div>
            </div>
        <?php endif; ?>

        <form method="POST" action="contact.php">
            <?= csrf_field() ?>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="name">Your Name <span class="req">*</span></label>
                    <input type="text" id="name" name="name" class="form-control" placeholder="e.g. John Doe" value="<?= e($name) ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="email">Email Address <span class="req">*</span></label>
                    <input type="email" id="email" name="email" class="form-control" placeholder="john@example.com" value="<?= e($email) ?>" required>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="phone">Phone Number</label>
                    <input type="text" id="phone" name="phone" class="form-control" placeholder="+91 9876543210" value="<?= e($phone) ?>">
                </div>
                <div class="form-group">
                    <label class="form-label" for="subject">Subject <span class="req">*</span></label>
                    <input type="text" id="subject" name="subject" class="form-control" placeholder="e.g. Corporate Fleet Reservation" value="<?= e($subject) ?>" required>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" for="message">Message <span class="req">*</span></label>
                <textarea id="message" name="message" class="form-control" rows="4" placeholder="How can our support team assist you today?" required><?= e($message) ?></textarea>
            </div>

            <button type="submit" class="btn btn-primary" style="width: 100%; padding: 13px; font-size: 15px;">
                <i class="fa-solid fa-paper-plane"></i> Submit Message
            </button>
        </form>
    </div>

    <!-- Contact Info & Demo Notice Card -->
    <div>
        <div class="glass-card" style="margin-bottom: 24px;">
            <h3 style="font-size: 18px; margin-bottom: 16px; display: flex; align-items: center; gap: 8px;">
                <i class="fa-solid fa-location-dot" style="color: #38bdf8;"></i> Corporate Office (Demo)
            </h3>
            <p style="color: var(--text-secondary); font-size: 14px; line-height: 1.6; margin-bottom: 16px;">
                <strong>Drivemate Car Rental System</strong><br>
                124 MG Road, Tech Park, 4th Floor<br>
                Bangalore, Karnataka - 560001, India
            </p>
            <div style="font-size: 14px; color: var(--text-secondary); display: flex; flex-direction: column; gap: 10px;">
                <div><i class="fa-solid fa-phone" style="color: var(--primary); margin-right: 8px;"></i> +91 98765 43210 (Demo Contact)</div>
                <div><i class="fa-solid fa-envelope" style="color: var(--primary); margin-right: 8px;"></i> support@drivemate.com</div>
                <div><i class="fa-solid fa-clock" style="color: var(--primary); margin-right: 8px;"></i> Support Desk: Mon – Sat (09:00 AM – 08:00 PM)</div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
