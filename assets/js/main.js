/**
 * ==========================================================
 * Car Rental System (CRS) - Core Frontend JavaScript
 * ==========================================================
 */

document.addEventListener('DOMContentLoaded', () => {
    // 1. Mobile Navigation Toggle Handler
    const navToggle = document.getElementById('navToggle');
    const navMenu = document.getElementById('navMenu');

    if (navToggle && navMenu) {
        navToggle.addEventListener('click', () => {
            navMenu.classList.toggle('open');
            const icon = navToggle.querySelector('i');
            if (icon) {
                if (navMenu.classList.contains('open')) {
                    icon.classList.remove('fa-bars');
                    icon.classList.add('fa-xmark');
                } else {
                    icon.classList.remove('fa-xmark');
                    icon.classList.add('fa-bars');
                }
            }
        });
    }

    // 2. Auto Dismiss Flash Alerts after 5 seconds
    const flashAlerts = document.querySelectorAll('.flash-alert');
    flashAlerts.forEach(alert => {
        setTimeout(() => {
            alert.style.transition = 'opacity 0.5s ease, transform 0.5s ease';
            alert.style.opacity = '0';
            alert.style.transform = 'translateY(-10px)';
            setTimeout(() => alert.remove(), 500);
        }, 5000);
    });

    // 3. Client-side Real-time Email Typo & Format Validation
    const emailTypoMap = {
        'g.com': 'gmail.com',
        'gm.com': 'gmail.com',
        'gl.com': 'gmail.com',
        'gil.com': 'gmail.com',
        'gmai.com': 'gmail.com',
        'gmal.com': 'gmail.com',
        'gmaill.com': 'gmail.com',
        'gamil.com': 'gmail.com',
        'gmial.com': 'gmail.com',
        'gma.com': 'gmail.com',
        'gmai.co': 'gmail.com',
        'gmaill.co': 'gmail.com',
        'gmai.in': 'gmail.com',
        'gmai.co.in': 'gmail.com',
        'gmai.org': 'gmail.com',
        'gmai.net': 'gmail.com',
        'gmail.co': 'gmail.com',
        'gmail.con': 'gmail.com',
        'gmail.cm': 'gmail.com',
        'gmail.om': 'gmail.com',
        'gmaill.in': 'gmail.com',
        'gmaill.co.in': 'gmail.com',
        'yaho.com': 'yahoo.com',
        'yahooo.com': 'yahoo.com',
        'yhoo.com': 'yahoo.com',
        'ymail.co': 'yahoo.com',
        'yahoo.co': 'yahoo.com',
        'yahoo.con': 'yahoo.com',
        'yahoo.cm': 'yahoo.com',
        'yaho.in': 'yahoo.in',
        'yaho.co.in': 'yahoo.co.in',
        'hotmial.com': 'hotmail.com',
        'hotmai.com': 'hotmail.com',
        'hotmaill.com': 'hotmail.com',
        'hotmil.com': 'hotmail.com',
        'hotmail.co': 'hotmail.com',
        'hotmail.con': 'hotmail.com',
        'outlok.com': 'outlook.com',
        'outluk.com': 'outlook.com',
        'outlokk.com': 'outlook.com',
        'outlook.co': 'outlook.com',
        'outlook.con': 'outlook.com',
        'icld.com': 'icloud.com',
        'iclou.com': 'icloud.com',
        'icloud.co': 'icloud.com',
        'icloud.con': 'icloud.com',
        'rediff.com': 'rediffmail.com',
        'redif.com': 'rediffmail.com',
        'rediffmai.com': 'rediffmail.com'
    };

    document.querySelectorAll('input[type="email"]').forEach(input => {
        const checkEmailInput = () => {
            const val = input.value.trim().toLowerCase();
            if (!val || !val.includes('@')) {
                input.setCustomValidity('');
                return;
            }
            const parts = val.split('@');
            if (parts.length === 2) {
                const domain = parts[1];
                if (emailTypoMap[domain]) {
                    const suggested = emailTypoMap[domain];
                    input.setCustomValidity(`Did you mean @${suggested}? Please enter a valid email.`);
                    return;
                }
            }
            input.setCustomValidity('');
        };

        input.addEventListener('input', checkEmailInput);
        input.addEventListener('blur', checkEmailInput);
    });
});
