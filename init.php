<?php
/**
 * Initialization File
 * This file MUST be included first in every PHP file
 * Handles path configuration for both local and hosting environments
 */

// Prevent direct access
if (!defined('ATMS_INIT')) {
    define('ATMS_INIT', true);
}

// Define the absolute root directory
// This will work both in XAMPP (C:\xampp\htdocs\casptone-atms) and hosting (/home/user/public_html)
define('ROOT_PATH', __DIR__);

// Define directory paths
define('CONFIG_PATH', ROOT_PATH . '/config');
define('INCLUDES_PATH', ROOT_PATH . '/includes');
define('PUBLIC_PATH', ROOT_PATH . '/public');
define('UPLOADS_PATH', ROOT_PATH . '/uploads');
define('ADMIN_PATH', ROOT_PATH . '/admin');
define('AJAX_PATH', ROOT_PATH . '/ajax');
define('BLOGS_PATH', ROOT_PATH . '/blogs');
define('EVENTS_PATH', ROOT_PATH . '/events');
define('ALUMNI_PATH', ROOT_PATH . '/alumni');

// Create a helper function to include files safely
function require_app_file($relativePath) {
    $fullPath = ROOT_PATH . '/' . ltrim($relativePath, '/');
    if (file_exists($fullPath)) {
        require_once $fullPath;
        return true;
    }
    error_log("ATMS Error: File not found - $fullPath");
    return false;
}

// Auto-start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Include core configuration files
require_once CONFIG_PATH . '/config.php';
require_once CONFIG_PATH . '/database.php';

// Include helper functions and authentication
require_once INCLUDES_PATH . '/auth.php';
require_once INCLUDES_PATH . '/helpers.php';
?>
