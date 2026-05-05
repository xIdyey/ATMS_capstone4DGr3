<?php
/**
 * AJAX Endpoint: Mark All Messages as Read
 * Marks all unread messages for the current user as read
 */

require_once __DIR__ . '/../init.php';
require_once '../includes/auth.php';

header('Content-Type: application/json');

// Check if user is logged in
if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

// Verify CSRF token
$csrf = $_POST['csrf_token'] ?? '';
if (!verifyCSRFToken($csrf)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Invalid CSRF token']);
    exit;
}

try {
    $user_id = getUserId();
    
    // Mark all unread messages as read
    $sql = "UPDATE messages 
            SET is_read = 1, read_at = NOW() 
            WHERE receiver_id = ? 
            AND is_read = 0 
            AND deleted_by_receiver = 0";
    
    $result = executeQuery($conn, $sql, "i", [$user_id]);
    
    if ($result) {
        // Get the count of marked messages
        $count = $conn->affected_rows;
        
        // Log activity
        logActivity($conn, $user_id, 'mark_all_read', "Marked $count messages as read");
        
        echo json_encode([
            'success' => true,
            'count' => $count,
            'message' => $count > 0 ? "$count message(s) marked as read" : "No unread messages"
        ]);
    } else {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Failed to mark messages as read']);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Server error']);
    error_log('Mark all messages read error: ' . $e->getMessage());
}

closeConnection($conn);
?>
