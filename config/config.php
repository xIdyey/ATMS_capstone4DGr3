<?php
/**
 * Global Configuration File
 * Alumni Tracking Management System (ATMS)
 * 
 * This file contains application-wide settings and configurations
 */

// Prevent direct access
if (!defined('ATMS_INIT')) {
    define('ATMS_INIT', true);
}

// ==========================================
// APPLICATION SETTINGS
// ==========================================

// Application details
define('APP_NAME', 'Alumni Tracking Management System');
define('APP_SHORT_NAME', 'ATMS');
define('APP_VERSION', '1.0.0');
define('APP_ENV', 'development'); // development, production

// ==========================================
// PATH CONFIGURATION
// ==========================================

// Root directory - use ROOT_PATH from init.php if available, otherwise calculate
if (!defined('ROOT_PATH')) {
    define('ROOT_DIR', dirname(__DIR__));
} else {
    define('ROOT_DIR', ROOT_PATH);
}

// Dynamic base URL detection
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || $_SERVER['SERVER_PORT'] == 443) ? "https://" : "http://";
$host = $_SERVER['HTTP_HOST'];

// Detect base path - the application root directory
// For hosting: if init.php is in /public_html/, base_path should be ''
// For local: if init.php is in /xampp/htdocs/casptone-atms/, base_path should be '/casptone-atms'
$base_path = '';

// Try to detect from SCRIPT_NAME
if (isset($_SERVER['SCRIPT_NAME'])) {
    $script_name = $_SERVER['SCRIPT_NAME'];
    
    // Find where init.php is located relative to web root
    // If script is /admin/users.php and ROOT_DIR is /home/user/public_html
    // We need to find the common base
    
    // Get just the first directory level after domain
    // e.g., /casptone-atms/admin/users.php -> /casptone-atms
    //       /admin/users.php -> ''
    $parts = explode('/', trim($script_name, '/'));
    
    // Check if first part is a known application directory
    // OR if it's our application folder name (for local XAMPP)
    $known_dirs = ['admin', 'ajax', 'blogs', 'events', 'alumni', 'includes', 'config', 'public', 'uploads'];
    $app_folders = ['casptone-atms', 'capstone-atms', 'atms']; // Possible app folder names
    
    // If first part is an app folder, use it as base path
    if (count($parts) >= 1 && in_array($parts[0], $app_folders)) {
        $base_path = '/' . $parts[0];
    }
    // Otherwise if first part is NOT a known subdirectory, might be app folder
    elseif (count($parts) > 1 && !in_array($parts[0], $known_dirs)) {
        // First part is not a known subdirectory, so it's likely the app folder
        $base_path = '/' . $parts[0];
    }
    // Otherwise base_path remains '' (installed in root)
}

define('BASE_URL', $protocol . $host . $base_path);
define('BASE_PATH', $base_path);

// Key directories - use paths from init.php if available
if (!defined('CONFIG_PATH')) {
    define('CONFIG_DIR', ROOT_DIR . '/config');
    define('INCLUDES_DIR', ROOT_DIR . '/includes');
    define('PUBLIC_DIR', ROOT_DIR . '/public');
    define('UPLOADS_DIR', ROOT_DIR . '/uploads');
} else {
    define('CONFIG_DIR', CONFIG_PATH);
    define('INCLUDES_DIR', INCLUDES_PATH);
    define('PUBLIC_DIR', PUBLIC_PATH);
    define('UPLOADS_DIR', UPLOADS_PATH);
}

// Upload subdirectories (create them if they don't exist)
define('PHOTO_UPLOAD_DIR', UPLOADS_DIR . '/photos');
define('RESUME_UPLOAD_DIR', UPLOADS_DIR . '/resumes');
define('DOCUMENT_UPLOAD_DIR', UPLOADS_DIR . '/documents');
define('EVENT_UPLOAD_DIR', UPLOADS_DIR . '/events');
define('BLOG_UPLOAD_DIR', UPLOADS_DIR . '/blogs');
define('MESSAGE_ATTACHMENT_DIR', UPLOADS_DIR . '/message_attachments');
define('GRADUATION_PROOF_DIR', UPLOADS_DIR . '/graduation_proofs');

// ==========================================
// FILE UPLOAD SETTINGS
// ==========================================

define('MAX_FILE_SIZE', 5242880); // 5MB in bytes
define('ALLOWED_IMAGE_TYPES', ['image/jpeg', 'image/jpg', 'image/png', 'image/gif']);
define('ALLOWED_DOCUMENT_TYPES', ['application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document']);

// ==========================================
// PAGINATION SETTINGS
// ==========================================

define('ITEMS_PER_PAGE', 20);
define('ADMIN_ITEMS_PER_PAGE', 50);

// ==========================================
// SESSION SETTINGS
// ==========================================

define('SESSION_TIMEOUT', 7200); // 2 hours in seconds
define('SESSION_NAME', 'ATMS_SESSION');

// ==========================================
// EMAIL SETTINGS
// ==========================================
// NOTE: Detailed email config is in config/email_config.php

// For Hostinger: Use domain email OR disable SMTP to use server's mail()
define('SMTP_ENABLED', false); // Set to false to use Hostinger's mail() - best for avoiding spam
define('SMTP_HOST', 'smtp.hostinger.com'); // Hostinger SMTP (if using domain email)
define('SMTP_PORT', 587);
define('SMTP_ENCRYPTION', 'tls');
define('SMTP_USERNAME', 'noreply@bpc-atms.online'); // Domain email
define('SMTP_PASSWORD', 'your-email-password'); // Only needed if SMTP_ENABLED = true
define('SMTP_FROM_EMAIL', 'noreply@bpc-atms.online'); // Domain email
define('SMTP_FROM_NAME', APP_NAME);

// ==========================================
// SECURITY SETTINGS
// ==========================================

define('PASSWORD_MIN_LENGTH', 8);
define('PASSWORD_REQUIRE_UPPERCASE', true);
define('PASSWORD_REQUIRE_LOWERCASE', true);
define('PASSWORD_REQUIRE_NUMBER', true);
define('PASSWORD_REQUIRE_SPECIAL', false);

define('MAX_LOGIN_ATTEMPTS', 5);
define('LOGIN_LOCKOUT_TIME', 900); // 15 minutes

define('ENABLE_CSRF_PROTECTION', true);
define('ENABLE_CAPTCHA', false); // Set to true to enable reCAPTCHA
define('RECAPTCHA_SITE_KEY', '');
define('RECAPTCHA_SECRET_KEY', '');

// ==========================================
// SYSTEM SETTINGS
// ==========================================

define('ENABLE_REGISTRATION', true);
define('REQUIRE_EMAIL_VERIFICATION', true);
define('ENABLE_EVENT_REGISTRATION', true);
define('ENABLE_MESSAGING', true);

// Hybrid AI job matching (optional OpenAI-compatible endpoint)
if (!defined('JOB_MATCH_AI_ENABLED')) {
    define('JOB_MATCH_AI_ENABLED', !empty(getenv('JOB_MATCH_AI_API_KEY'))); // Auto-enable when API key exists; can still be overridden via env/constant
}
if (!defined('JOB_MATCH_AI_ENDPOINT')) {
    define('JOB_MATCH_AI_ENDPOINT', 'https://openrouter.ai/api/v1/chat/completions');
}
if (!defined('JOB_MATCH_AI_MODEL')) {
    define('JOB_MATCH_AI_MODEL', 'openai/gpt-4o-mini');
}
if (!defined('JOB_MATCH_AI_API_KEY')) {
    define('JOB_MATCH_AI_API_KEY', ''); // Prefer setting via environment variable JOB_MATCH_AI_API_KEY
}
if (!defined('JOB_MATCH_AI_TIMEOUT')) {
    define('JOB_MATCH_AI_TIMEOUT', 12);
}
if (!defined('JOB_MATCH_AI_FALLBACK_MIN_SCORE')) {
    define('JOB_MATCH_AI_FALLBACK_MIN_SCORE', 18); // Use AI only when rule score is ambiguous (lower bound)
}
if (!defined('JOB_MATCH_AI_FALLBACK_MAX_SCORE')) {
    define('JOB_MATCH_AI_FALLBACK_MAX_SCORE', 42); // Use AI only when rule score is ambiguous (upper bound)
}
if (!defined('JOB_MATCH_AI_MIN_CONFIDENCE')) {
    define('JOB_MATCH_AI_MIN_CONFIDENCE', 72); // Minimum AI confidence required to override rule-based result
}

define('DEFAULT_TIMEZONE', 'Asia/Manila');
define('DATE_FORMAT', 'F d, Y');
define('DATETIME_FORMAT', 'F d, Y g:i A');
define('TIME_FORMAT', 'g:i A');

// ==========================================
// SITE INFORMATION
// ==========================================

define('SITE_EMAIL', 'admin@atms.edu');
define('SITE_PHONE', '+1234567890');
define('SITE_ADDRESS', 'Your Institution Address');
define('SITE_DESCRIPTION', 'Alumni Tracking Management System for managing alumni data, events, and more.');

// ==========================================
// SOCIAL MEDIA
// ==========================================

define('FACEBOOK_URL', '');
define('TWITTER_URL', '');
define('LINKEDIN_URL', '');
define('INSTAGRAM_URL', '');

// ==========================================
// FUNCTIONS
// ==========================================

/**
 * Get base URL
 */
function baseUrl($path = '') {
    $path = ltrim($path, '/');
    return BASE_URL . ($path ? '/' . $path : '');
}

/**
 * Get asset URL
 */
function assetUrl($path) {
    $path = ltrim($path, '/');
    return BASE_URL . '/public/' . $path;
}

/**
 * Get upload URL
 */
function uploadUrl($path) {
    $path = ltrim($path, '/');
    return BASE_URL . '/public/uploads/' . $path;
}

/**
 * Redirect to URL
 */
function redirect($path = '') {
    header('Location: ' . baseUrl($path));
    exit();
}

/**
 * Get current page name
 */
function currentPage() {
    return basename($_SERVER['PHP_SELF']);
}

/**
 * Check if current page
 */
function isCurrentPage($page) {
    return currentPage() === $page;
}

/**
 * Format date
 */
function formatDate($date, $format = DATE_FORMAT) {
    if (!$date) return '-';
    return date($format, strtotime($date));
}

/**
 * Format datetime
 */
function formatDateTime($datetime, $format = DATETIME_FORMAT) {
    if (!$datetime) return '-';
    return date($format, strtotime($datetime));
}

/**
 * Time ago function
 */
function timeAgo($datetime) {
    $timestamp = strtotime($datetime);
    $difference = time() - $timestamp;
    
    if ($difference < 60) {
        return 'Just now';
    } elseif ($difference < 3600) {
        $minutes = floor($difference / 60);
        return $minutes . ' minute' . ($minutes > 1 ? 's' : '') . ' ago';
    } elseif ($difference < 86400) {
        $hours = floor($difference / 3600);
        return $hours . ' hour' . ($hours > 1 ? 's' : '') . ' ago';
    } elseif ($difference < 604800) {
        $days = floor($difference / 86400);
        return $days . ' day' . ($days > 1 ? 's' : '') . ' ago';
    } else {
        return date('M d, Y', $timestamp);
    }
}

/**
 * Generate random string
 */
function generateRandomString($length = 32) {
    return bin2hex(random_bytes($length / 2));
}

/**
 * Format file size
 */
function formatFileSize($bytes) {
    if ($bytes >= 1073741824) {
        return number_format($bytes / 1073741824, 2) . ' GB';
    } elseif ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . ' MB';
    } elseif ($bytes >= 1024) {
        return number_format($bytes / 1024, 2) . ' KB';
    } else {
        return $bytes . ' bytes';
    }
}

/**
 * Debug function (only in development)
 */
function dd($data) {
    if (APP_ENV === 'development') {
        echo '<pre>';
        var_dump($data);
        echo '</pre>';
        die();
    }
}

// Set timezone
date_default_timezone_set(DEFAULT_TIMEZONE);

// Configure session
if (session_status() == PHP_SESSION_NONE) {
    ini_set('session.name', SESSION_NAME);
    ini_set('session.cookie_httponly', 1);
    ini_set('session.cookie_secure', isset($_SERVER['HTTPS']));
    ini_set('session.gc_maxlifetime', SESSION_TIMEOUT);
    ini_set('session.cookie_lifetime', SESSION_TIMEOUT);
}

// Error reporting based on environment
if (APP_ENV === 'development') {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
} else {
    error_reporting(0);
    ini_set('display_errors', 0);
    ini_set('log_errors', 1);
    ini_set('error_log', ROOT_DIR . '/logs/error.log');
}

// Create upload directories if they don't exist
$upload_dirs = [
    UPLOADS_DIR,
    PHOTO_UPLOAD_DIR,
    RESUME_UPLOAD_DIR,
    DOCUMENT_UPLOAD_DIR,
    EVENT_UPLOAD_DIR,
    BLOG_UPLOAD_DIR,
    BLOG_UPLOAD_DIR . '/images',
    BLOG_UPLOAD_DIR . '/videos',
    MESSAGE_ATTACHMENT_DIR,
    GRADUATION_PROOF_DIR
];

foreach ($upload_dirs as $dir) {
    if (!file_exists($dir)) {
        @mkdir($dir, 0755, true);
        // Create index.php to prevent directory listing
        $index_file = $dir . '/index.php';
        if (!file_exists($index_file)) {
            @file_put_contents($index_file, '<?php header("HTTP/1.0 403 Forbidden"); exit; ?>');
        }
    }
}

// Include database configuration (if not already included by init.php)
if (!defined('DB_CONNECTED')) {
    require_once CONFIG_DIR . '/database.php';
}
?>
