<?php
/**
 * Email SMTP Configuration
 * Configure your Gmail SMTP settings here
 * 
 * NOTE: This file defines email-specific constants.
 * If constants are already defined in config/config.php, those take precedence.
 */

// SMTP Configuration - Only define if not already set
if (!defined('SMTP_ENABLED')) {
    define('SMTP_ENABLED', true); // ENABLED - Using Gmail SMTP
}

// Gmail SMTP Settings
if (!defined('SMTP_HOST')) {
    define('SMTP_HOST', 'smtp.gmail.com');
}
if (!defined('SMTP_PORT')) {
    define('SMTP_PORT', 587); // Use 587 for TLS
}
if (!defined('SMTP_SECURE')) {
    define('SMTP_SECURE', 'tls'); // TLS encryption
}
if (!defined('SMTP_AUTH')) {
    define('SMTP_AUTH', true);
}

// Gmail Account Settings for Admin
// NOTE: You need to generate an App Password from Gmail settings
// 1. Enable 2-factor authentication
// 2. Go to Google Account > Security > App Passwords
// 3. Generate a new app password and use it below
if (!defined('SMTP_USERNAME')) {
    define('SMTP_USERNAME', 'bpcatmsadmin@gmail.com'); // Admin Gmail account
}
if (!defined('SMTP_PASSWORD')) {
    define('SMTP_PASSWORD', 'your-app-password-here'); // REPLACE WITH GMAIL APP PASSWORD
}

// Email From Settings - Use your domain email for better deliverability
if (!defined('MAIL_FROM_EMAIL')) {
    define('MAIL_FROM_EMAIL', 'noreply@bpc-atms.online'); // Domain email - better deliverability
}
if (!defined('MAIL_FROM_NAME')) {
    define('MAIL_FROM_NAME', 'BPC Alumni System');
}
if (!defined('MAIL_REPLY_TO')) {
    define('MAIL_REPLY_TO', 'bpcatmsadmin@gmail.com'); // Replies can go to your Gmail
}

// Base URL for links in emails - Use existing BASE_URL if defined
// (This is already defined in config.php)

// Compatibility aliases - Map SMTP_FROM_* to MAIL_FROM_*
if (!defined('MAIL_FROM_EMAIL')) {
    if (defined('SMTP_FROM_EMAIL')) {
        define('MAIL_FROM_EMAIL', SMTP_FROM_EMAIL);
    } else {
        define('MAIL_FROM_EMAIL', 'noreply@atms.edu');
    }
}

if (!defined('MAIL_FROM_NAME')) {
    if (defined('SMTP_FROM_NAME')) {
        define('MAIL_FROM_NAME', SMTP_FROM_NAME);
    } elseif (defined('APP_NAME')) {
        define('MAIL_FROM_NAME', APP_NAME);
    } else {
        define('MAIL_FROM_NAME', 'BPC Alumni System');
    }
}

if (!defined('MAIL_REPLY_TO')) {
    define('MAIL_REPLY_TO', MAIL_FROM_EMAIL);
}

// Map SMTP_ENCRYPTION to SMTP_SECURE for PHPMailer compatibility
if (!defined('SMTP_SECURE')) {
    if (defined('SMTP_ENCRYPTION')) {
        define('SMTP_SECURE', SMTP_ENCRYPTION);
    } else {
        define('SMTP_SECURE', 'tls');
    }
}

// SMTP Authentication - default to true
if (!defined('SMTP_AUTH')) {
    define('SMTP_AUTH', true);
}

?>
