<?php
/**
 * AJAX Endpoint: Update User Activity
 * Updates the user's last activity timestamp for online status tracking
 */

require_once __DIR__ . '/../init.php';
require_once '../includes/auth.php';
require_once '../includes/online_status.php';

header('Content-Type: application/json');

// Check if user is logged in
if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

// Verify CSRF token
$csrf = $_POST['csrf_token'] ?? $_GET['csrf_token'] ?? '';
if (!verifyCSRFToken($csrf)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Invalid CSRF token']);
    exit;
}

try {
    $user_id = getUserId();
    $result = updateUserActivity($conn, $user_id);
    
    if ($result) {
        echo json_encode([
            'success' => true,
            'timestamp' => time(),
            'user_id' => $user_id
        ]);
    } else {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Failed to update activity']);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Server error']);
    error_log('Update activity error: ' . $e->getMessage());
}

closeConnection($conn);
?>
