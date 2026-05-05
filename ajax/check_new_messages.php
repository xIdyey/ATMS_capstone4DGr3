<?php
/**
 * AJAX Endpoint: Check New Messages
 * Returns count of unread messages for the current user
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
    $user_id = getUserId();
    
    // Get unread message count
    $unread_result = fetchOne($conn, 
        "SELECT COUNT(*) as count FROM messages 
         WHERE receiver_id = ? AND is_read = 0 AND deleted_by_receiver = 0", 
        "i", 
        [$user_id]
    );
    $unread_count = $unread_result['count'] ?? 0;
    
    // Get latest unread messages (last 5)
    $latest_messages = fetchAll($conn,
        "SELECT m.id, m.subject, m.created_at, m.sender_id,
                u.email as sender_email,
                ap.first_name as sender_first_name,
                ap.last_name as sender_last_name
         FROM messages m
         LEFT JOIN users u ON m.sender_id = u.id
         LEFT JOIN alumni_profiles ap ON u.id = ap.user_id
         WHERE m.receiver_id = ? AND m.is_read = 0 AND m.deleted_by_receiver = 0
         ORDER BY m.created_at DESC
         LIMIT 5",
        "i",
        [$user_id]
    );
    
    // Format messages
    $formatted_messages = array_map(function($msg) {
        $sender_name = 'Unknown';
        if (!empty($msg['sender_first_name']) && !empty($msg['sender_last_name'])) {
            $sender_name = $msg['sender_first_name'] . ' ' . $msg['sender_last_name'];
        } elseif (!empty($msg['sender_email'])) {
            $sender_name = $msg['sender_email'];
        }
        
        return [
            'id' => $msg['id'],
            'sender_name' => $sender_name,
            'subject' => $msg['subject'],
            'created_at' => $msg['created_at'],
            'time_ago' => getRelativeTime($msg['created_at'])
        ];
    }, $latest_messages);
    
    echo json_encode([
        'success' => true,
        'unread_count' => $unread_count,
        'latest_messages' => $formatted_messages,
        'timestamp' => time()
    ]);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Server error']);
    error_log('Check new messages error: ' . $e->getMessage());
}

closeConnection($conn);
?>
