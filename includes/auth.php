<?php
/**
 * Authentication & Session Management
 * Alumni Tracking Management System (ATMS)
 */

// Start session if not already started
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Include online status functions
require_once __DIR__ . '/online_status.php';

/**
 * Check if user is logged in
 */
function isLoggedIn() {
    return isset($_SESSION['user_id']) && isset($_SESSION['user_email']);
}

/**
 * Require login - redirect if not logged in
 */
function requireLogin() {
    if (!isLoggedIn()) {
        $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'];
        $basePath = defined('BASE_PATH') ? BASE_PATH : '';
        header('Location: ' . $basePath . '/login.php');
        exit();
    }
    
    // Update user activity on every page load
    global $conn;
    if (isset($conn) && function_exists('updateUserActivity')) {
        updateUserActivity($conn, getUserId());
    }
}

/**
 * Check if user is admin
 */
function isAdmin() {
    return isLoggedIn() && isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin';
}

/**
 * Check if user is alumni
 */
function isAlumni() {
    return isLoggedIn() && isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'alumni';
}

/**
 * Require admin access
 */
function requireAdmin() {
    requireLogin();
    if (!isAdmin()) {
        $basePath = defined('BASE_PATH') ? BASE_PATH : '';
        header('Location: ' . $basePath . '/dashboard.php');
        exit();
    }
}

/**
 * Require alumni access
 */
function requireAlumni() {
    requireLogin();
    if (!isAlumni()) {
        $basePath = defined('BASE_PATH') ? BASE_PATH : '';
        header('Location: ' . $basePath . '/dashboard.php');
        exit();
    }
}

/**
 * Get current user ID
 */
function getUserId() {
    return $_SESSION['user_id'] ?? null;
}

/**
 * Get current user email
 */
function getUserEmail() {
    return $_SESSION['user_email'] ?? null;
}

/**
 * Get current user role
 */
function getUserRole() {
    return $_SESSION['user_role'] ?? 'visitor';
}

/**
 * Get current user name
 */
function getUserName() {
    return $_SESSION['user_name'] ?? 'Guest';
}

/**
 * Login user
 */
function loginUser($conn, $user) {
    // Prevent session fixation and ensure a fresh session id per login
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }

    $_SESSION['user_id'] = $user['id'];
    $_SESSION['user_email'] = $user['email'];
    $_SESSION['user_role'] = $user['role'];
    $_SESSION['user_status'] = $user['status'];
    
    // Get user's name if alumni
    if ($user['role'] === 'alumni') {
        $profile = fetchOne($conn, "SELECT first_name, last_name FROM alumni_profiles WHERE user_id = ?", "i", [$user['id']]);
        if ($profile) {
            $_SESSION['user_name'] = $profile['first_name'] . ' ' . $profile['last_name'];
        }
    } else {
        $_SESSION['user_name'] = ucfirst($user['role']);
    }
    
    // Update last login timestamp
    executeQuery($conn, "UPDATE users SET last_login = NOW() WHERE id = ?", "i", [$user['id']]);
    
    // Log activity
    logActivity($conn, $user['id'], 'login', 'User logged in');
    
    // Update online status (if online_status.php is available)
    if (function_exists('updateUserActivity')) {
        updateUserActivity($conn, $user['id']);
    }
    
    return true;
}

/**
 * Logout user
 */
function logoutUser($conn) {
    if (isLoggedIn()) {
        $user_id = getUserId();
        logActivity($conn, $user_id, 'logout', 'User logged out');
        
        // Remove current session immediately so user shows as offline in real-time
        if (function_exists('removeCurrentSession')) {
            removeCurrentSession($conn, $user_id);
        }
    }
    
    // Clear the PHP session
    session_unset();
    session_destroy();
    
    $basePath = defined('BASE_PATH') ? BASE_PATH : '';
    header('Location: ' . $basePath . '/login.php');
    exit();
}

/**
 * Verify password
 */
function verifyPassword($password, $hash) {
    return password_verify($password, $hash);
}

/**
 * Hash password
 */
function hashPassword($password) {
    return password_hash($password, PASSWORD_BCRYPT);
}

/**
 * Generate CSRF token
 */
function generateCSRFToken() {
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Verify CSRF token
 */
function verifyCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Log user activity
 */
function logActivity($conn, $user_id, $action, $description, $model_type = null, $model_id = null) {
    // IP address and user agent removed for privacy
    $ip = '';
    $user_agent = '';
    
    $sql = "INSERT INTO activity_logs (user_id, action, description, model_type, model_id, ip_address, user_agent) 
            VALUES (?, ?, ?, ?, ?, ?, ?)";
    
    executeQuery($conn, $sql, "isssiss", [$user_id, $action, $description, $model_type, $model_id, $ip, $user_agent]);
}

/**
 * Set flash message
 */
function setFlashMessage($type, $message) {
    $_SESSION['flash_message'] = [
        'type' => $type, // success, error, warning, info
        'message' => $message
    ];
}

/**
 * Get and clear flash message
 */
function getFlashMessage() {
    if (isset($_SESSION['flash_message'])) {
        $flash = $_SESSION['flash_message'];
        unset($_SESSION['flash_message']);
        return $flash;
    }
    return null;
}

/**
 * Validate email format
 */
function isValidEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Sanitize input for display (with HTML encoding)
 */
function sanitizeInput($data) {
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
    return $data;
}

/**
 * Clean input for database storage (without HTML encoding)
 * Use this when saving to database to prevent double-encoding
 */
function cleanInput($data) {
    $data = trim($data);
    $data = stripslashes($data);
    return $data;
}

/**
 * Redirect with message
 */
function redirectWithMessage($url, $type, $message) {
    setFlashMessage($type, $message);
    header("Location: $url");
    exit();
}
?>
