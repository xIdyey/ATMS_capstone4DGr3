<?php
require_once __DIR__ . '/init.php';
require_once INCLUDES_PATH . '/auth.php';
require_once INCLUDES_PATH . '/helpers.php';

requireLogin();
// Update activity for presence tracking
if (function_exists('updateUserActivity')) {
    updateUserActivity($conn, getUserId());
}

$pageTitle = 'Messages';
$currentUserId = getUserId();
$currentUserRole = getUserRole();
$allowedPartnerRole = ($currentUserRole === 'admin') ? 'alumni' : 'admin';

function isAllowedMessagingPair($senderRole, $receiverRole) {
    return ($senderRole === 'admin' && $receiverRole === 'alumni') ||
           ($senderRole === 'alumni' && $receiverRole === 'admin');
}

// Get selected conversation user
$selectedUserId = (int)($_GET['user'] ?? 0);

// Handle AJAX delete single message
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_delete_message'])) {
    header('Content-Type: application/json');
    
    $csrf = $_POST['csrf_token'] ?? '';
    if (!verifyCSRFToken($csrf)) {
        echo json_encode(['success' => false, 'error' => 'Invalid CSRF token']);
        exit;
    }
    
    $message_id = (int)($_POST['message_id'] ?? 0);
    
    if (empty($message_id)) {
        echo json_encode(['success' => false, 'error' => 'Invalid message']);
        exit;
    }
    
    // Verify the message belongs to the current user (sender only can delete)
    $message = fetchOne($conn, "SELECT id, sender_id FROM messages WHERE id = ?", "i", [$message_id]);
    
    if (!$message) {
        echo json_encode(['success' => false, 'error' => 'Message not found']);
        exit;
    }
    
    if ((int)$message['sender_id'] !== (int)$currentUserId) {
        echo json_encode(['success' => false, 'error' => 'You can only delete your own messages']);
        exit;
    }
    
    // Delete message attachments first
    $attachments = fetchAll($conn, "SELECT file_path FROM message_attachments WHERE message_id = ?", "i", [$message_id]);
    foreach ($attachments as $att) {
        $filePath = __DIR__ . '/' . $att['file_path'];
        if (file_exists($filePath)) {
            @unlink($filePath);
        }
    }
    executeQuery($conn, "DELETE FROM message_attachments WHERE message_id = ?", "i", [$message_id]);
    
    // Delete the message
    $result = executeQuery($conn, "DELETE FROM messages WHERE id = ?", "i", [$message_id]);
    
    if ($result) {
        logActivity($conn, $currentUserId, 'delete_message', "Deleted message ID: $message_id");
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Failed to delete message']);
    }
    exit;
}

// Handle AJAX delete conversation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_delete_conversation'])) {
    header('Content-Type: application/json');
    
    $csrf = $_POST['csrf_token'] ?? '';
    if (!verifyCSRFToken($csrf)) {
        echo json_encode(['success' => false, 'error' => 'Invalid CSRF token']);
        exit;
    }
    
    $other_user_id = (int)($_POST['other_user_id'] ?? 0);
    
    if (empty($other_user_id)) {
        echo json_encode(['success' => false, 'error' => 'Invalid user']);
        exit;
    }
    
    // Delete all messages between current user and other user
    $deleteSql = "DELETE FROM messages WHERE 
                  (sender_id = ? AND receiver_id = ?) OR 
                  (sender_id = ? AND receiver_id = ?)";
    $result = executeQuery($conn, $deleteSql, "iiii", [
        $currentUserId, $other_user_id, 
        $other_user_id, $currentUserId
    ]);
    
    if ($result) {
        // Remove from temp conversations if present
        if (isset($_SESSION['temp_conversations']) && in_array($other_user_id, $_SESSION['temp_conversations'])) {
            $_SESSION['temp_conversations'] = array_values(array_diff($_SESSION['temp_conversations'], [$other_user_id]));
        }
        
        logActivity($conn, $currentUserId, 'delete_conversation', "Deleted conversation with user ID: $other_user_id");
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Failed to delete conversation']);
    }
    exit;
}

// Handle AJAX message send
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_send'])) {
    header('Content-Type: application/json');
    
    $csrf = $_POST['csrf_token'] ?? '';
    if (!verifyCSRFToken($csrf)) {
        echo json_encode(['success' => false, 'error' => 'Invalid CSRF token']);
        exit;
    }
    
    $receiver_id = (int)($_POST['receiver_id'] ?? 0);
    $message_text = sanitizeInput($_POST['message'] ?? '');
    $attachmentsJson = $_POST['attachments'] ?? '';
    
    // Allow sending if either message or attachments exist
    if (empty($receiver_id)) {
        echo json_encode(['success' => false, 'error' => 'Receiver required']);
        exit;
    }
    
    if (empty($message_text) && empty($attachmentsJson)) {
        echo json_encode(['success' => false, 'error' => 'Message or attachment required']);
        exit;
    }
    
    // Auto-generate subject for conversation continuity
    $subject = 'Chat'; 
    
    // Enforce role-based messaging restriction: admin <-> alumni only
    $receiver = fetchOne($conn, "SELECT role, status FROM users WHERE id = ?", "i", [$receiver_id]);
    if (!$receiver || $receiver['status'] !== 'active') {
        echo json_encode(['success' => false, 'error' => 'Receiver not found or inactive']);
        exit;
    }
    if (!isAllowedMessagingPair($currentUserRole, $receiver['role'])) {
        echo json_encode(['success' => false, 'error' => 'Messaging is only allowed between admins and alumni']);
        exit;
    }
    
    $sql = "INSERT INTO messages (sender_id, receiver_id, subject, body, is_read) VALUES (?, ?, ?, ?, 0)";
    $result = executeQuery($conn, $sql, "iiss", [$currentUserId, $receiver_id, $subject, $message_text]);
    
    if ($result) {
        $message_id = $conn->insert_id;
        
        // Handle attachments
        if (!empty($attachmentsJson)) {
            $attachments = json_decode($attachmentsJson, true);
            if (is_array($attachments)) {
                $attachSql = "INSERT INTO message_attachments (message_id, filename, original_filename, file_path, file_size, mime_type, file_type, uploaded_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
                foreach ($attachments as $att) {
                    executeQuery($conn, $attachSql, "isssisis", [
                        $message_id,
                        $att['filename'],
                        $att['original_filename'],
                        $att['file_path'],
                        $att['file_size'],
                        $att['mime_type'],
                        $att['file_type'],
                        $currentUserId
                    ]);
                }
            }
        }
        
logActivity($conn, $currentUserId, 'send_message', "Sent message to user ID: $receiver_id");
        
        // Remove from temp conversations since a real message was sent
        if (isset($_SESSION['temp_conversations']) && in_array($receiver_id, $_SESSION['temp_conversations'])) {
            $_SESSION['temp_conversations'] = array_values(array_diff($_SESSION['temp_conversations'], [$receiver_id]));
        }
        
        // Fetch the newly created message with attachments
        $newMessage = fetchOne($conn, "SELECT m.*, 
                                       u.email as sender_email,
                                       ap.first_name as sender_first_name, 
                                       ap.last_name as sender_last_name,
                                       ap.photo as sender_photo
                                FROM messages m
                                LEFT JOIN users u ON m.sender_id = u.id
                                LEFT JOIN alumni_profiles ap ON u.id = ap.user_id
                                WHERE m.id = ?", "i", [$message_id]);
        
        $newMessage['attachments'] = fetchAll($conn, "SELECT * FROM message_attachments WHERE message_id = ?", "i", [$message_id]);
        
        echo json_encode(['success' => true, 'message' => $newMessage]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Failed to send message']);
    }
    exit;
}

// Handle AJAX check for new messages
if (isset($_GET['ajax_get_new_messages']) && $_GET['ajax_get_new_messages'] == '1') {
    header('Content-Type: application/json');
    
    $other_user_id = (int)($_GET['user'] ?? 0);
    $after_id = (int)($_GET['after_id'] ?? 0);
    
    if (empty($other_user_id)) {
        echo json_encode(['success' => false, 'messages' => []]);
        exit;
    }
    
    // Enforce role-based conversation visibility
    $otherUser = fetchOne($conn, "SELECT role, status FROM users WHERE id = ?", "i", [$other_user_id]);
    if (!$otherUser || $otherUser['status'] !== 'active' || !isAllowedMessagingPair($currentUserRole, $otherUser['role'])) {
        echo json_encode(['success' => true, 'messages' => []]);
        exit;
    }
    
    // Get messages after the specified ID
    $newMessages = fetchAll($conn, "
        SELECT m.id, 
               CAST(m.sender_id AS SIGNED) as sender_id, 
               CAST(m.receiver_id AS SIGNED) as receiver_id,
               m.subject, m.body, m.is_read, m.created_at, m.updated_at, m.read_at,
               u.email as sender_email,
               ap.first_name as sender_first_name, 
               ap.last_name as sender_last_name,
               ap.photo as sender_photo
        FROM messages m
        LEFT JOIN users u ON m.sender_id = u.id
        LEFT JOIN alumni_profiles ap ON u.id = ap.user_id
        WHERE ((m.sender_id = ? AND m.receiver_id = ?) OR (m.sender_id = ? AND m.receiver_id = ?))
          AND m.id > ?
        GROUP BY m.id
        ORDER BY m.created_at ASC, m.id ASC
    ", "iiiii", [$currentUserId, $other_user_id, $other_user_id, $currentUserId, $after_id]);
    
    // Server-side deduplication
    $seenIds = [];
    $newMessages = array_filter($newMessages, function($msg) use (&$seenIds) {
        if (in_array($msg['id'], $seenIds)) {
            return false;
        }
        $seenIds[] = $msg['id'];
        return true;
    });
    $newMessages = array_values($newMessages); // Re-index array
    
    // Fetch attachments for each message
    foreach ($newMessages as &$msg) {
        $msg['attachments'] = fetchAll($conn, "SELECT * FROM message_attachments WHERE message_id = ?", "i", [$msg['id']]);
    }
    
    // Mark messages from other user as read
    if (!empty($newMessages)) {
        executeQuery($conn, "UPDATE messages SET is_read = 1, read_at = NOW() WHERE sender_id = ? AND receiver_id = ? AND is_read = 0", "ii", [$other_user_id, $currentUserId]);
    }
    
    echo json_encode(['success' => true, 'messages' => $newMessages]);
    exit;
}

// Handle AJAX get unread count
if (isset($_GET['ajax_unread_count']) && $_GET['ajax_unread_count'] == '1') {
    header('Content-Type: application/json');
    
    $total_unread = fetchOne($conn, "SELECT COUNT(*) as count FROM messages WHERE receiver_id = ? AND is_read = 0", "i", [$currentUserId]);
    
    echo json_encode([
        'success' => true,
        'unread_count' => $total_unread['count'] ?? 0
    ]);
    exit;
}

// Get all conversations (users we've messaged with)
$conversationsSql = "
    SELECT 
        conv.other_user_id,
        u.email,
        ap.first_name,
        ap.last_name,
        ap.photo,
        conv.last_message_time,
        (
            SELECT body FROM messages 
            WHERE (sender_id = conv.other_user_id AND receiver_id = ?) 
               OR (sender_id = ? AND receiver_id = conv.other_user_id)
            ORDER BY created_at DESC LIMIT 1
        ) AS last_message,
        (
            SELECT COUNT(*) FROM messages 
            WHERE sender_id = conv.other_user_id 
              AND receiver_id = ? 
              AND is_read = 0
        ) AS unread_count
    FROM (
        SELECT 
            CASE WHEN m.sender_id = ? THEN m.receiver_id ELSE m.sender_id END AS other_user_id,
            MAX(m.created_at) AS last_message_time
        FROM messages m
        WHERE m.sender_id = ? OR m.receiver_id = ?
        GROUP BY other_user_id
    ) conv
    JOIN users u ON conv.other_user_id = u.id AND u.status = 'active' AND u.role = ?
    LEFT JOIN alumni_profiles ap ON u.id = ap.user_id
    ORDER BY conv.last_message_time DESC
";
$conversations = fetchAll($conn, $conversationsSql, "iiiiiis", [
    $currentUserId, $currentUserId, $currentUserId, $currentUserId, 
    $currentUserId, $currentUserId, $allowedPartnerRole
]);

// Don't auto-select conversation - let user choose
// $selectedUserId is only set if provided via GET parameter

// Track temporary conversations in session
if (!isset($_SESSION['temp_conversations'])) {
    $_SESSION['temp_conversations'] = [];
}

// Add current selected user to temp conversations if not in database
if ($selectedUserId > 0) {
    $selectedUserCheck = fetchOne($conn, "SELECT id, role, status FROM users WHERE id = ?", "i", [$selectedUserId]);
    if (!$selectedUserCheck || $selectedUserCheck['status'] !== 'active' || !isAllowedMessagingPair($currentUserRole, $selectedUserCheck['role'])) {
        $_SESSION['error_message'] = 'You can only message users from the allowed role group.';
        header('Location: ' . baseUrl('messages.php'));
        exit;
    }
    
    $userInConversations = false;
    foreach ($conversations as $conv) {
        if ($conv['other_user_id'] == $selectedUserId) {
            $userInConversations = true;
            break;
        }
    }
    
    if (!$userInConversations) {
        // Add to session temp list
        if (!in_array($selectedUserId, $_SESSION['temp_conversations'])) {
            $_SESSION['temp_conversations'][] = $selectedUserId;
        }
    }
}

// Add all temp conversations to the list
if (!empty($_SESSION['temp_conversations'])) {
    $tempUserIds = array_diff($_SESSION['temp_conversations'], array_column($conversations, 'other_user_id'));
    
    if (!empty($tempUserIds)) {
        $placeholders = implode(',', array_fill(0, count($tempUserIds), '?'));
        $types = str_repeat('i', count($tempUserIds));
        
        $tempUsers = fetchAll($conn, "
            SELECT u.id as other_user_id, u.email, u.role, ap.first_name, ap.last_name, ap.photo
            FROM users u
            LEFT JOIN alumni_profiles ap ON u.id = ap.user_id
            WHERE u.id IN ($placeholders) AND u.status = 'active' AND u.role = ?
        ", $types . "s", array_merge($tempUserIds, [$allowedPartnerRole]));
        
        foreach ($tempUsers as $tempUser) {
            $tempUser['last_message_time'] = date('Y-m-d H:i:s');
            $tempUser['last_message'] = 'Start typing to begin conversation...';
            $tempUser['unread_count'] = 0;
            $tempUser['is_temp'] = true;
            array_unshift($conversations, $tempUser);
        }
    }
}

// Get messages for selected conversation
$conversationMessages = [];
$selectedUser = null;
if ($selectedUserId) {
$conversationMessages = fetchAll($conn, "
        SELECT m.id, 
               CAST(m.sender_id AS SIGNED) as sender_id, 
               CAST(m.receiver_id AS SIGNED) as receiver_id,
               m.subject, m.body, m.is_read, m.created_at, m.updated_at, m.read_at,
               u.email as sender_email,
               ap.first_name as sender_first_name, 
               ap.last_name as sender_last_name,
               ap.photo as sender_photo
        FROM messages m
        LEFT JOIN users u ON m.sender_id = u.id
        LEFT JOIN alumni_profiles ap ON u.id = ap.user_id
        WHERE (m.sender_id = ? AND m.receiver_id = ?) 
           OR (m.sender_id = ? AND m.receiver_id = ?)
        GROUP BY m.id
        ORDER BY m.created_at ASC, m.id ASC
    ", "iiii", [$currentUserId, $selectedUserId, $selectedUserId, $currentUserId]);
    
    // Server-side deduplication - remove any duplicates by ID
    $seenIds = [];
    $conversationMessages = array_filter($conversationMessages, function($msg) use (&$seenIds) {
        if (in_array($msg['id'], $seenIds)) {
            return false; // Skip duplicate
        }
        $seenIds[] = $msg['id'];
        return true;
    });
    
    // Fetch attachments for each message
    foreach ($conversationMessages as &$msg) {
        $msg['attachments'] = fetchAll($conn, "SELECT * FROM message_attachments WHERE message_id = ?", "i", [$msg['id']]);
    }
    
    // Get selected user info
    $selectedUser = fetchOne($conn, "
        SELECT u.id, u.email, u.role, ap.first_name, ap.last_name, ap.photo
        FROM users u
        LEFT JOIN alumni_profiles ap ON u.id = ap.user_id
        WHERE u.id = ? AND u.status = 'active'
    ", "i", [$selectedUserId]);
    
    // If selected user not found or inactive, redirect
    if (!$selectedUser) {
        $_SESSION['error_message'] = 'User not found or inactive';
        header('Location: ' . baseUrl('messages.php'));
        exit;
    }
    
    // Mark all messages from this user as read
    executeQuery($conn, "UPDATE messages SET is_read = 1, read_at = NOW() WHERE sender_id = ? AND receiver_id = ? AND is_read = 0", "ii", [$selectedUserId, $currentUserId]);
}

// Get all users for new conversation
$allUsers = fetchAll($conn, "SELECT u.id, u.email, u.role, ap.first_name, ap.last_name 
                              FROM users u 
                              LEFT JOIN alumni_profiles ap ON u.id = ap.user_id
                              WHERE u.id != ? AND u.status = 'active' AND u.role = ?
                              ORDER BY 
                                CASE 
                                    WHEN ap.first_name IS NOT NULL THEN ap.first_name
                                    WHEN ap.last_name IS NOT NULL THEN ap.last_name
                                    ELSE u.email
                                END,
                                ap.last_name, 
                                u.email", "is", [$currentUserId, $allowedPartnerRole]);

include 'includes/header.php';
?>

<style>
.messenger-container {
    height: calc(100vh - 120px);
    display: flex;
    background: white;
    border-radius: 8px;
    overflow: hidden;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
}

.conversations-sidebar {
    width: 350px;
    border-right: 1px solid #e0e0e0;
    display: flex;
    flex-direction: column;
    background: #f8f9fa;
}

.conversations-header {
    padding: 1rem;
    border-bottom: 1px solid #e0e0e0;
    background: white;
}

.conversations-search {
    padding: 0.5rem 1rem;
    background: white;
}

.conversations-list {
    flex: 1;
    overflow-y: auto;
}

.conversation-item {
    padding: 12px 16px;
    cursor: pointer;
    border-bottom: 1px solid #e9ecef;
    transition: all 0.2s;
    display: flex;
    align-items: center;
    gap: 12px;
    background: transparent;
}

.conversation-item:hover {
    background: #f0f2f5;
}

.conversation-item.active {
    background: #e7f3ff;
    border-left: 3px solid #0d6efd;
}

.conversation-item.unread {
    background: #f0f8ff;
}

.conv-avatar {
    width: 50px;
    height: 50px;
    border-radius: 50%;
    object-fit: cover;
    flex-shrink: 0;
}

.conv-info {
    flex: 1;
    min-width: 0;
}

.conv-name {
    font-weight: 600;
    margin: 0;
    font-size: 0.95rem;
    color: #050505;
}

.conv-last-message {
    color: #65676b;
    font-size: 0.85rem;
    margin: 0;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.conv-meta {
    text-align: right;
    flex-shrink: 0;
}

.conv-time {
    font-size: 0.75rem;
    color: #65676b;
}

.unread-badge {
    background: #0d6efd;
    color: white;
    border-radius: 50%;
    width: 20px;
    height: 20px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 0.75rem;
    font-weight: 600;
    margin-top: 4px;
}

.chat-area {
    flex: 1;
    display: flex;
    flex-direction: column;
    background: #fff;
}

.chat-header {
    padding: 1rem 1.5rem;
    border-bottom: 1px solid #e0e0e0;
    background: white;
    display: flex;
    align-items: center;
    gap: 12px;
}

.chat-user-info {
    flex: 1;
}

.chat-avatar {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    object-fit: cover;
}

.chat-user-info h5 {
    margin: 0;
    font-size: 1rem;
    font-weight: 600;
}

.chat-messages {
    flex: 1;
    overflow-y: auto;
    padding: 1.5rem;
    background: #ffffff;
}

.message-group {
    margin-bottom: 1rem;
    background: transparent !important;
    box-shadow: none !important;
}

.message-bubble {
    max-width: 60%;
    margin-bottom: 4px;
    display: inline-block;
    background: transparent !important;
    box-shadow: none !important;
}

.message-bubble.sent {
    float: right;
    clear: both;
    background: transparent !important;
    box-shadow: none !important;
}

.message-bubble.received {
    float: left;
    clear: both;
    background: transparent !important;
    box-shadow: none !important;
}

.message-content {
    padding: 8px 12px;
    border-radius: 18px;
    word-wrap: break-word;
    display: inline-block;
    box-shadow: none !important;
    position: relative;
}

.message-actions {
    position: absolute;
    top: -20px;
    right: 0;
    opacity: 0;
    transition: opacity 0.2s;
}

.message-bubble:hover .message-actions {
    opacity: 1;
}

.btn-delete-message {
    background: rgba(220, 53, 69, 0.9);
    color: white;
    border: none;
    border-radius: 50%;
    width: 24px;
    height: 24px;
    padding: 0;
    font-size: 12px;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
}

.btn-delete-message:hover {
    background: rgba(220, 53, 69, 1);
}

.message-bubble.sent .message-content {
    background: #0d6efd !important;
    color: #ffffff;
    border: 1px solid #0d6efd;
    border-bottom-right-radius: 4px;
    box-shadow: none !important;
}

.message-bubble.received .message-content {
    background: #e9ecef !important;
    color: #050505;
    border: 1px solid #d1d1d1;
    border-bottom-left-radius: 4px;
    box-shadow: none !important;
}

.message-time {
    font-size: 0.7rem;
    color: #65676b;
    margin: 2px 8px;
    display: block;
}

.message-bubble.sent .message-time {
    text-align: right;
}

.message-status {
    display: inline-block;
    margin-left: 4px;
    font-size: 0.75rem;
}

.message-status.read {
    color: #0d6efd;
}

.message-status.unread {
    color: #aaa;
}

.message-attachments {
    margin-top: 8px;
}

.message-attachment-item {
    margin: 4px 0;
}

.message-attachment-item.image-attachment {
    max-width: 400px;
}

.message-attachment-item img {
    max-width: 100%;
    max-height: 300px;
    border-radius: 8px;
    cursor: pointer;
    display: block;
    object-fit: contain;
}

.message-attachment-item img:hover {
    opacity: 0.9;
    transform: scale(1.02);
    transition: all 0.2s;
}

.message-attachment-item.file-attachment {
    max-width: 250px;
}

.message-attachment-item.file-attachment .btn {
    width: 100%;
    text-align: left;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.chat-input-area {
    padding: 1rem 1.5rem;
    border-top: 1px solid #e0e0e0;
    background: white;
}

.message-input-wrapper {
    display: flex;
    gap: 8px;
    align-items: flex-end;
}

.message-input {
    flex: 1;
    border: 1px solid #ccc;
    border-radius: 20px;
    padding: 10px 16px;
    resize: none;
    max-height: 150px;
    font-family: inherit;
}

.message-input:focus {
    outline: none;
    border-color: #0d6efd;
}

.btn-send {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: #0d6efd;
    color: white;
    border: none;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: all 0.2s;
}

.btn-send:hover {
    background: #0b5ed7;
    transform: scale(1.05);
}

.btn-send:disabled {
    background: #ccc;
    cursor: not-allowed;
}

.empty-chat {
    flex: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-direction: column;
    color: #65676b;
}

.empty-chat i {
    font-size: 4rem;
    margin-bottom: 1rem;
    opacity: 0.5;
}

@media (max-width: 768px) {
    .conversations-sidebar {
        width: 100%;
        display: none;
    }
    
    .conversations-sidebar.mobile-show {
        display: flex;
    }
    
    .chat-area {
        display: none;
    }
    
    .chat-area.mobile-show {
        display: flex;
    }
    
    .message-bubble {
        max-width: 80%;
    }
}

/* Image Viewer Modal */
#imageViewerModal .modal-dialog {
    max-width: 95vw;
}

#imageViewerModal .modal-content {
    background-color: rgba(0, 0, 0, 0.95) !important;
}

#imageViewerModal img {
    box-shadow: 0 4px 20px rgba(0, 0, 0, 0.5);
    transition: transform 0.3s ease;
}

#imageViewerModal img:hover {
    transform: scale(1.02);
}
</style>

<div class="container-fluid">
    <div class="row">
        <?php include 'includes/sidebar.php'; ?>
        
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3">
                <h1 class="h2"><i class="fas fa-comments text-primary"></i> Messages</h1>
                <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#newConversationModal">
                    <i class="fas fa-plus"></i> New Conversation
                </button>
            </div>
            
            <div class="messenger-container">
                <!-- Conversations Sidebar -->
                <div class="conversations-sidebar">
                    <div class="conversations-header">
                        <h5 class="mb-0">Conversations</h5>
                    </div>
                    
                    <div class="conversations-search">
                        <input type="text" class="form-control form-control-sm" id="conversationSearch" placeholder="Search conversations...">
                    </div>
                    
                    <div class="conversations-list">
                        <?php if (empty($conversations)): ?>
                            <div class="text-center py-5 text-muted">
                                <i class="fas fa-inbox fa-3x mb-3 opacity-50"></i>
                                <p>No conversations yet</p>
                                <small>Start a new conversation to get started</small>
                            </div>
                        <?php else: ?>
                            <?php foreach ($conversations as $conv): ?>
                                <div class="conversation-item <?= $conv['other_user_id'] == $selectedUserId ? 'active' : '' ?> <?= $conv['unread_count'] > 0 ? 'unread' : '' ?>" 
                                     onclick="navigateToConversation(<?= $conv['other_user_id'] ?>);">
                                    <?php 
                                    // Handle users without alumni profiles (e.g., admins)
                                    $convFirstName = $conv['first_name'] ?? '';
                                    $convLastName = $conv['last_name'] ?? '';
                                    $convEmail = $conv['email'] ?? 'User';
                                    $hasConvName = !empty($convFirstName) || !empty($convLastName);
                                    $convDisplayName = $hasConvName ? trim($convFirstName . ' ' . $convLastName) : $convEmail;
                                    
                                    $avatarUrl = $conv['photo'] 
                                        ? uploadUrl('photos/' . htmlspecialchars($conv['photo']))
                                        : "https://ui-avatars.com/api/?name=" . urlencode($convDisplayName) . "&size=100&background=0d6efd&color=fff";
                                    ?>
                                    <img src="<?= $avatarUrl ?>" alt="Avatar" class="conv-avatar" 
                                         onerror="this.src='https://ui-avatars.com/api/?name=<?= urlencode($convDisplayName) ?>&size=100&background=0d6efd&color=fff'">
                                    
                                    <div class="conv-info">
                                        <p class="conv-name"><?= htmlspecialchars($convDisplayName) ?></p>
                                        <p class="conv-last-message">
                                            <?= htmlspecialchars(substr($conv['last_message'] ?? '', 0, 40)) ?><?= strlen($conv['last_message'] ?? '') > 40 ? '...' : '' ?>
                                        </p>
                                    </div>
                                    
                                    <div class="conv-meta">
<div class="conv-time">
                                            <?php
                                            $time = strtotime($conv['last_message_time']);
                                            $diff = time() - $time;
                                            if ($diff < 0) {
                                                echo 'Just now';
                                            } elseif ($diff < 3600) {
                                                echo floor($diff / 60) . 'm';
                                            } elseif ($diff < 86400) {
                                                echo floor($diff / 3600) . 'h';
                                            } else {
                                                echo date('M j', $time);
                                            }
                                            ?>
                                        </div>
                                        <?php if ($conv['unread_count'] > 0): ?>
                                            <div class="unread-badge"><?= $conv['unread_count'] ?></div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Chat Area -->
                <div class="chat-area">
                    <?php if ($selectedUser): ?>
                        <!-- Chat Header -->
                        <div class="chat-header">
                            <?php 
                            // Handle users without alumni profiles (e.g., admins)
                            $selFirstName = $selectedUser['first_name'] ?? '';
                            $selLastName = $selectedUser['last_name'] ?? '';
                            $selEmail = $selectedUser['email'] ?? 'User';
                            $selHasName = !empty($selFirstName) || !empty($selLastName);
                            $selDisplayName = $selHasName ? trim($selFirstName . ' ' . $selLastName) : $selEmail;
                            
                            $chatAvatarUrl = $selectedUser['photo'] 
                                ? uploadUrl('photos/' . htmlspecialchars($selectedUser['photo']))
                                : "https://ui-avatars.com/api/?name=" . urlencode($selDisplayName) . "&size=80&background=0d6efd&color=fff";
                            ?>
                            <img src="<?= $chatAvatarUrl ?>" alt="Avatar" class="chat-avatar"
                                 onerror="this.src='https://ui-avatars.com/api/?name=<?= urlencode($selDisplayName) ?>&size=80&background=0d6efd&color=fff'">
                            <div class="chat-user-info flex-grow-1">
                                <h5><?= htmlspecialchars($selDisplayName) ?></h5>
                                <small class="text-muted"><?= htmlspecialchars($selEmail) ?></small>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-danger" onclick="deleteConversation(<?= $selectedUserId ?>)" title="Delete conversation">
                                <i class="fas fa-trash"></i>
                            </button>
                        </div>
                        
                        <!-- Chat Messages -->
                        <div class="chat-messages" id="chatMessages">
                            <?php foreach ($conversationMessages as $msg): ?>
<?php $isSent = ((int)$msg['sender_id']) === ((int)$currentUserId); ?>
                                <div class="message-group clearfix" data-message-id="<?= $msg['id'] ?>">
                                    <div class="message-bubble <?= $isSent ? 'sent' : 'received' ?>">
                                        <?php if ($isSent): ?>
                                        <div class="message-actions">
                                            <button class="btn-delete-message" onclick="deleteMessage(<?= $msg['id'] ?>)" title="Delete message">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </div>
                                        <?php endif; ?>
                                        <div class="message-content">
                                            <?php if (!empty($msg['body'])): ?>
                                                <?= nl2br(htmlspecialchars($msg['body'])) ?>
                                            <?php endif; ?>
                                            
                                            <?php if (!empty($msg['attachments'])): ?>
                                                <div class="message-attachments">
                                                    <?php foreach ($msg['attachments'] as $att): ?>
                                                        <?php 
                                                        // Check if file is an image by multiple methods
                                                        $isImage = false;
                                                        
                                                        // Method 1: Check file_type column
                                                        if (isset($att['file_type']) && $att['file_type'] === 'image') {
                                                            $isImage = true;
                                                        }
                                                        
                                                        // Method 2: Check mime_type
                                                        if (!$isImage && isset($att['mime_type']) && strpos($att['mime_type'], 'image/') === 0) {
                                                            $isImage = true;
                                                        }
                                                        
                                                        // Method 3: Check file extension
                                                        if (!$isImage) {
                                                            $filename = $att['original_filename'] ?? $att['filename'] ?? '';
                                                            $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
                                                            $imageExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg'];
                                                            if (in_array($ext, $imageExtensions)) {
                                                                $isImage = true;
                                                            }
                                                        }
                                                        ?>
                                                        
                                                        <?php if ($isImage): ?>
                                                            <div class="message-attachment-item image-attachment">
                                                                <img src="<?= BASE_URL ?>/<?= $att['file_path'] ?>" 
                                                                     alt="<?= htmlspecialchars($att['original_filename']) ?>"
                                                                     title="Click to view full size"
                                                                     loading="lazy"
                                                                     style="cursor: pointer;"
                                                                     onclick="viewImage('<?= BASE_URL ?>/<?= $att['file_path'] ?>', '<?= htmlspecialchars($att['original_filename']) ?>')"
                                                                     onerror="this.onerror=null; this.src='<?= BASE_URL ?>/public/images/image-error.png';">
                                                            </div>
                                                        <?php else: ?>
                                                            <div class="message-attachment-item file-attachment">
                                                                <a href="<?= BASE_URL ?>/<?= $att['file_path'] ?>" 
                                                                   class="btn btn-sm <?= $isSent ? 'btn-light' : 'btn-outline-primary' ?>"
                                                                   download="<?= htmlspecialchars($att['original_filename']) ?>"
                                                                   title="Download <?= htmlspecialchars($att['original_filename']) ?>"
                                                                   target="_blank">
                                                                    <i class="fas fa-download"></i> <?= htmlspecialchars($att['original_filename']) ?>
                                                                </a>
                                                            </div>
                                                        <?php endif; ?>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                        <span class="message-time">
                                            <?php
                                            $msgTime = strtotime($msg['created_at']);
                                            echo date('g:i A', $msgTime);
                                            
                                            // Show seen status for sent messages
                                            if ($isSent) {
                                                if ($msg['is_read']) {
                                                    echo ' <span class="message-status read" title="Seen">';
                                                    echo '<i class="fas fa-check-double"></i>';
                                                    echo '</span>';
                                                } else {
                                                    echo ' <span class="message-status unread" title="Sent">';
                                                    echo '<i class="fas fa-check"></i>';
                                                    echo '</span>';
                                                }
                                            }
                                            ?>
                                        </span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        
                        <!-- Chat Input -->
                        <div class="chat-input-area">
                            <div id="attachmentPreview" class="mb-2"></div>
                            <div class="message-input-wrapper">
                                <button type="button" class="btn btn-light" onclick="document.getElementById('chatFileInput').click()" title="Attach file">
                                    <i class="fas fa-paperclip"></i>
                                </button>
                                <input type="file" id="chatFileInput" class="d-none" multiple 
                                       accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.doc,.docx,.xls,.xlsx,.txt">
                                <textarea class="message-input" id="messageInput" 
                                          placeholder="Type a message..." rows="1"></textarea>
                                <button type="button" class="btn-send" id="sendBtn">
                                    <i class="fas fa-paper-plane"></i>
                                </button>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="empty-chat">
                            <i class="fas fa-comments"></i>
                            <h5>Select a conversation</h5>
                            <p>Choose a conversation from the list or start a new one</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>
</div>

<!-- New Conversation Modal -->
<div class="modal fade" id="newConversationModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">New Conversation</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <label class="form-label">Select User</label>
                <select class="form-select" id="newConvUserId">
                    <option value="">Choose a user...</option>
                    <?php foreach ($allUsers as $user): ?>
                        <?php 
                            $hasName = !empty($user['first_name']) || !empty($user['last_name']);
                            $displayName = $hasName 
                                ? trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')) 
                                : $user['email'];
                        ?>
                        <option value="<?= $user['id'] ?>">
                            <?= htmlspecialchars($displayName) ?>
                            <?php if ($hasName): ?>
                                (<?= htmlspecialchars($user['email']) ?>)
                            <?php endif; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary disabled" id="startChatBtn" disabled>Start Chat</button>
            </div>
        </div>
    </div>
</div>

<!-- Image Viewer Modal -->
<div class="modal fade" id="imageViewerModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content bg-transparent border-0">
            <div class="modal-header border-0 pb-0" style="position: absolute; top: 0; right: 0; z-index: 1050;">
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body text-center p-0">
                <img id="imageViewerImg" src="" alt="" class="img-fluid" style="max-height: 85vh; width: auto; border-radius: 8px;">
                <div class="mt-3">
                    <p id="imageViewerFilename" class="text-white mb-2"></p>
                    <a id="imageViewerDownload" href="" download="" class="btn btn-light btn-sm">
                        <i class="fas fa-download"></i> Download
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Messages Data -->
<div id="messages-data" style="display:none;" 
     data-current-user-id="<?= $currentUserId ?>" 
     data-selected-user-id="<?= $selectedUserId ?>" 
     data-csrf-token="<?= generateCSRFToken() ?>" 
     data-base-url="<?= BASE_URL ?>"></div>

<!-- Load Clean Messages Script -->
<script src="<?= baseUrl('public/js/messages-fixed.js') ?>?v=<?= time() ?>"></script>

<script>
// Image viewer function
function viewImage(imageUrl, filename) {
    const modal = new bootstrap.Modal(document.getElementById('imageViewerModal'));
    const img = document.getElementById('imageViewerImg');
    const filenameEl = document.getElementById('imageViewerFilename');
    const downloadLink = document.getElementById('imageViewerDownload');
    
    img.src = imageUrl;
    img.alt = filename;
    filenameEl.textContent = filename;
    downloadLink.href = imageUrl;
    downloadLink.download = filename;
    
    modal.show();
}

// Delete message function (needs PHP context)
function deleteMessage(messageId) {
    if (!confirm('Are you sure you want to delete this message?')) return;
    
    const formData = new FormData();
    formData.append('ajax_delete_message', '1');
    formData.append('csrf_token', '<?= generateCSRFToken() ?>');
    formData.append('message_id', messageId);
    
    fetch('messages.php', {
        method: 'POST',
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            const messageEl = document.querySelector(`[data-message-id="${messageId}"]`);
            if (messageEl) {
                messageEl.style.opacity = '0';
                setTimeout(() => messageEl.remove(), 300);
            }
        } else {
            alert('Failed to delete: ' + (data.error || 'Unknown error'));
        }
    })
    .catch(err => {
        alert('Failed to delete message');
        console.error(err);
    });
}

// Delete conversation function (needs PHP context)
function deleteConversation(userId) {
    if (!confirm('Are you sure you want to delete this entire conversation?')) return;
    
    const formData = new FormData();
    formData.append('ajax_delete_conversation', '1');
    formData.append('csrf_token', '<?= generateCSRFToken() ?>');
    formData.append('other_user_id', userId);
    
    fetch('messages.php', {
        method: 'POST',
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            window.location.href = 'messages.php';
        } else {
            alert('Failed to delete: ' + (data.error || 'Unknown error'));
        }
    })
    .catch(err => {
        alert('Failed to delete conversation');
        console.error(err);
    });
}
</script>

<?php include 'includes/footer.php'; ?>
