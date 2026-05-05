<?php
/**
 * AJAX Email Availability Check
 * Checks if an email is already registered
 */

require_once __DIR__ . '/../init.php';
require_once INCLUDES_PATH . '/helpers.php';

// Set JSON header
header('Content-Type: application/json');

// Check if AJAX request
if (!isset($_SERVER['HTTP_X_REQUESTED_WITH']) || strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) !== 'xmlhttprequest') {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid request']);
    exit;
}

// Get email from POST
$email = trim($_POST['email'] ?? '');

// Validate email format
if (empty($email)) {
    echo json_encode([
        'available' => false,
        'message' => 'Please enter an email address.'
    ]);
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode([
        'available' => false,
        'message' => 'Please enter a valid email address.'
    ]);
    exit;
}

// Check if email exists in database
$check_email = fetchOne($conn, "SELECT id FROM users WHERE email = ?", "s", [$email]);

if ($check_email) {
    echo json_encode([
        'available' => false,
        'message' => 'This email address is already registered. Please use a different email or try logging in.'
    ]);
} else {
    echo json_encode([
        'available' => true,
        'message' => 'Email is available.'
    ]);
}
?>
