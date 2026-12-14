<?php
/**
 * ==========================================================
 * Car Rental System (CRS) - Global Footer Template
 * ==========================================================
 */
?>
    </main>

    <footer class="crs-footer">
        <div class="container footer-inner">
            <div class="footer-grid">
                <!-- Brand & Bio -->
                <div class="footer-col footer-about">
                    <div class="footer-brand">
                        <div class="brand-logo-icon">
                            <i class="fa-solid fa-car-side"></i>
                        </div>
                        <span class="brand-name">Drive<span class="brand-accent">mate</span></span>
                    </div>
                    <p class="footer-desc">
                        Drivemate is a computerized enterprise Car Rental System offering luxury fleet reservations, verified professional chauffeurs, transparent pricing, and instant self-service booking.
                    </p>
                    <div class="footer-socials">
                        <a href="#" class="social-icon" aria-label="Facebook"><i class="fa-brands fa-facebook-f"></i></a>
                        <a href="#" class="social-icon" aria-label="Twitter"><i class="fa-brands fa-x-twitter"></i></a>
                        <a href="#" class="social-icon" aria-label="Instagram"><i class="fa-brands fa-instagram"></i></a>
                        <a href="#" class="social-icon" aria-label="LinkedIn"><i class="fa-brands fa-linkedin-in"></i></a>
                    </div>
                </div>

                <!-- Quick Navigation -->
                <div class="footer-col">
                    <h4 class="footer-heading">Quick Links</h4>
                    <ul class="footer-links">
                        <li><a href="<?= url('index.php') ?>"><i class="fa-solid fa-angle-right"></i> Home Portal</a></li>
                        <li><a href="<?= url('cars.php') ?>"><i class="fa-solid fa-angle-right"></i> Explore Fleet</a></li>
                        <li><a href="<?= url('about.php') ?>"><i class="fa-solid fa-angle-right"></i> About Drivemate</a></li>
                        <li><a href="<?= url('contact.php') ?>"><i class="fa-solid fa-angle-right"></i> Contact Support</a></li>
                        <li><a href="<?= url('install.php') ?>"><i class="fa-solid fa-angle-right"></i> System Diagnostics</a></li>
                    </ul>
                </div>

                <!-- Portal Logins -->
                <div class="footer-col">
                    <h4 class="footer-heading">Portals &amp; Access</h4>
                    <ul class="footer-links">
                        <li><a href="<?= url('login.php') ?>"><i class="fa-solid fa-user"></i> Customer Login</a></li>
                        <li><a href="<?= url('register.php') ?>"><i class="fa-solid fa-user-plus"></i> Customer Register</a></li>
                        <li><a href="<?= url('driver/login.php') ?>"><i class="fa-solid fa-id-card"></i> Driver Portal</a></li>
                        <li><a href="<?= url('admin/login.php') ?>"><i class="fa-solid fa-shield-halved"></i> Admin Portal</a></li>
                    </ul>
                </div>

                <!-- Contact & Support -->
                <div class="footer-col">
                    <h4 class="footer-heading">Contact Info (Demo)</h4>
                    <ul class="footer-contact">
                        <li>
                            <i class="fa-solid fa-location-dot"></i>
                            <span>124 MG Road, Tech Park, Bangalore, Karnataka - 560001</span>
                        </li>
                        <li>
                            <i class="fa-solid fa-phone"></i>
                            <span>+91 98765 43210 (Demo Helpline)</span>
                        </li>
                        <li>
                            <i class="fa-solid fa-envelope"></i>
                            <span>support@drivemate.com</span>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Bottom Copyright Bar -->
            <div class="footer-bottom">
                <div class="copyright-text">
                    &copy; <?= date('Y') ?> <strong>Drivemate Car Rental System (CRS)</strong>
                </div>
                <div class="footer-badge">
                    <i class="fa-solid fa-shield-check"></i> Secure SSL &bull; PDO Prepared Statements &bull; Bcrypt Encrypted
                </div>
            </div>
        </div>
    </footer>

    <!-- Global JavaScript File -->
    <script src="<?= url('assets/js/main.js') ?>"></script>
</body>
</html>
