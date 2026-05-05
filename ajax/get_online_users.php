<?php
/**
 * AJAX Endpoint: Get Online Users
 * Returns a list of currently online users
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

try {
    $timeout_minutes = 5;
    $online_users = getOnlineUsers($conn, $timeout_minutes);
    $total_count = count($online_users);
    
    // Format the response
    $formatted_users = array_map(function($user) {
        $display_name = 'Unknown';
        if (!empty($user['first_name']) && !empty($user['last_name'])) {
            $display_name = $user['first_name'] . ' ' . $user['last_name'];
        } elseif (!empty($user['email'])) {
            $display_name = $user['email'];
        }
        
        return [
            'id' => $user['id'],
            'name' => $display_name,
            'email' => $user['email'],
            'role' => ucfirst($user['role']),
            'photo' => $user['photo'] ?? null,
            'last_activity' => $user['last_activity'],
            'relative_time' => getRelativeTime($user['last_activity'])
        ];
    }, $online_users);
    
    echo json_encode([
        'success' => true,
        'count' => $total_count,
        'users' => $formatted_users,
        'timestamp' => time()
    ]);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Server error']);
    error_log('Get online users error: ' . $e->getMessage());
}

closeConnection($conn);
?>
