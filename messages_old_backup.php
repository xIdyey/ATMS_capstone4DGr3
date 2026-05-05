<?php
require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/online_status.php';

requireLogin();
// Update activity for presence tracking
if (function_exists('updateUserActivity')) {
    updateUserActivity($conn, getUserId());
}

$pageTitle = 'Messages';
$error = '';
$success = '';

// Handle message actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $csrf = $_POST['csrf_token'] ?? '';
    if (!verifyCSRFToken($csrf)) {
        $error = 'Invalid CSRF token.';
    } else {
        if ($action === 'send') {
        $receiver_id = (int)($_POST['recipient_id'] ?? 0);
        $subject = sanitizeInput($_POST['subject'] ?? '');
        $body = sanitizeInput($_POST['message'] ?? '');
        $attachmentsJson = $_POST['attachments'] ?? '';

        if (empty($receiver_id) || empty($subject) || empty($body)) {
            $error = 'All fields are required.';
        } else {
            $sql = "INSERT INTO messages (sender_id, receiver_id, subject, body, is_read) VALUES (?, ?, ?, ?, 0)";
            $result = executeQuery($conn, $sql, "iiss", [getUserId(), $receiver_id, $subject, $body]);

            if ($result) {
                $message_id = $conn->insert_id;
                
                // Handle attachments if any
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
                                getUserId()
                            ]);
                        }
                    }
                }
                
                logActivity($conn, getUserId(), 'send_message', "Sent message to user ID: $receiver_id");
                $success = 'Message sent successfully!';
            } else {
                $error = 'Failed to send message.';
            }
        }
    } elseif ($action === 'mark_read') {
        $message_id = (int)($_POST['message_id'] ?? 0);
        executeQuery($conn, "UPDATE messages SET is_read = 1, read_at = NOW() WHERE id = ? AND receiver_id = ?", "ii", [$message_id, getUserId()]);
    } elseif ($action === 'delete') {
        $message_id = (int)($_POST['message_id'] ?? 0);
        executeQuery($conn, "DELETE FROM messages WHERE id = ? AND (sender_id = ? OR receiver_id = ?)", "iii", [$message_id, getUserId(), getUserId()]);
        $success = 'Message deleted successfully!';
    } elseif ($action === 'reply') {
        $reply_to_id = (int)($_POST['reply_to_id'] ?? 0);
        $reply_body = sanitizeInput($_POST['message'] ?? '');
        $attachmentsJson = $_POST['attachments'] ?? '';

        // Get original message
        $original = fetchOne($conn, "SELECT * FROM messages WHERE id = ?", "i", [$reply_to_id]);

        if ($original && !empty($reply_body)) {
            $subject = 'Re: ' . $original['subject'];
            $other_party_id = ($original['sender_id'] == getUserId()) ? $original['receiver_id'] : $original['sender_id'];

            $sql = "INSERT INTO messages (sender_id, receiver_id, subject, body, parent_message_id, is_read) VALUES (?, ?, ?, ?, ?, 0)";
            $result = executeQuery($conn, $sql, "iissi", [getUserId(), $other_party_id, $subject, $reply_body, $reply_to_id]);

            if ($result) {
                $message_id = $conn->insert_id;
                
                // Handle attachments if any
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
                                getUserId()
                            ]);
                        }
                    }
                }
                
                $success = 'Reply sent successfully!';
            } else {
                $error = 'Failed to send reply.';
            }
        }
    }
    }
}

$csrfToken = generateCSRFToken();

// Get view type
$view = $_GET['view'] ?? 'inbox';
$message_id = (int)($_GET['id'] ?? 0);

// Get unread count
$unread_count = fetchOne($conn, "SELECT COUNT(*) as count FROM messages WHERE receiver_id = ? AND is_read = 0", "i", [getUserId()])['count'] ?? 0;

// Get messages based on view
if ($view === 'inbox') {
    $messages = fetchAll($conn, "SELECT m.*, 
                                u.email as sender_email,
                                ap.first_name as sender_first_name, 
                                ap.last_name as sender_last_name
                                FROM messages m
                                LEFT JOIN users u ON m.sender_id = u.id
                                LEFT JOIN alumni_profiles ap ON u.id = ap.user_id
                                WHERE m.receiver_id = ?
                                ORDER BY m.created_at DESC", "i", [getUserId()]);
} elseif ($view === 'sent') {
    $messages = fetchAll($conn, "SELECT m.*, 
                                u.email as recipient_email,
                                ap.first_name as recipient_first_name, 
                                ap.last_name as recipient_last_name
                                FROM messages m
                                LEFT JOIN users u ON m.receiver_id = u.id
                                LEFT JOIN alumni_profiles ap ON u.id = ap.user_id
                                WHERE m.sender_id = ?
                                ORDER BY m.created_at DESC", "i", [getUserId()]);
} elseif ($view === 'single' && $message_id) {
    $message = fetchOne($conn, "SELECT m.*, 
                                u1.email as sender_email,
                                ap1.first_name as sender_first_name, 
                                ap1.last_name as sender_last_name,
                                u2.email as recipient_email,
                                ap2.first_name as recipient_first_name, 
                                ap2.last_name as recipient_last_name
                                FROM messages m
                                LEFT JOIN users u1 ON m.sender_id = u1.id
                                LEFT JOIN alumni_profiles ap1 ON u1.id = ap1.user_id
                                LEFT JOIN users u2 ON m.receiver_id = u2.id
                                LEFT JOIN alumni_profiles ap2 ON u2.id = ap2.user_id
                                WHERE m.id = ? AND (m.sender_id = ? OR m.receiver_id = ?)", "iii", [$message_id, getUserId(), getUserId()]);

    // Mark as read if recipient
    if ($message && $message['receiver_id'] == getUserId() && (int)$message['is_read'] === 0) {
        executeQuery($conn, "UPDATE messages SET is_read = 1, read_at = NOW() WHERE id = ?", "i", [$message_id]);
    }
    
    // Fetch attachments for this message
    if ($message) {
        $attachments = fetchAll($conn, "SELECT * FROM message_attachments WHERE message_id = ? ORDER BY created_at ASC", "i", [$message_id]);
    }
}

// Get all users for compose
$users = fetchAll($conn, "SELECT u.id, u.email, u.role, ap.first_name, ap.last_name 
                          FROM users u 
                          LEFT JOIN alumni_profiles ap ON u.id = ap.user_id
                          WHERE u.id != ? AND u.status = 'active'
                          ORDER BY u.email", "i", [getUserId()]);

// Helper function for relative time if not exists
if (!function_exists('getRelativeTime')) {
    function getRelativeTime($timestamp) {
        if (!$timestamp) return 'Never';
        
        $time = is_numeric($timestamp) ? $timestamp : strtotime($timestamp);
        $diff = time() - $time;
        
        if ($diff < 60) {
            return 'Just now';
        } elseif ($diff < 3600) {
            $mins = floor($diff / 60);
            return $mins . ' minute' . ($mins > 1 ? 's' : '') . ' ago';
        } elseif ($diff < 86400) {
            $hours = floor($diff / 3600);
            return $hours . ' hour' . ($hours > 1 ? 's' : '') . ' ago';
        } elseif ($diff < 604800) {
            $days = floor($diff / 86400);
            return $days . ' day' . ($days > 1 ? 's' : '') . ' ago';
        } else {
            return date('M j, Y', $time);
        }
    }
}

include 'includes/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <?php include 'includes/sidebar.php'; ?>
            
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
            <!-- Messenger Header -->
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2"><i class="fas fa-envelope text-primary"></i> Messages</h1>
                <div class="btn-toolbar mb-2 mb-md-0">
                    <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#composeModal">
                        <i class="fas fa-plus"></i> Compose
                    </button>
                </div>
            </div>
            
            <!-- Alerts -->
            <?php if ($success): ?>
                <div class="alert alert-success alert-dismissible fade show mb-3">
                    <i class="fas fa-check-circle"></i> <?= htmlspecialchars($success) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show mb-3">
                    <i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($error) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <!-- Message Tabs -->
            <div class="row mb-3">
                <div class="col-12">
                    <ul class="nav nav-tabs">
                        <li class="nav-item">
                            <a class="nav-link <?= $view === 'inbox' ? 'active' : '' ?>" href="messages.php?view=inbox">
                                <i class="fas fa-inbox"></i> Inbox
                                <?php if ($unread_count > 0): ?>
                                    <span class="badge bg-danger ms-1"><?= $unread_count ?></span>
                                <?php endif; ?>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= $view === 'sent' ? 'active' : '' ?>" href="messages.php?view=sent">
                                <i class="fas fa-paper-plane"></i> Sent
                            </a>
                        </li>
                    </ul>
                </div>
            </div>
                    
            <!-- Messages List -->
            <div class="row">
                <div class="col-12">
                    <?php if (empty($messages)): ?>
                        <div class="card">
                            <div class="card-body text-center py-5">
                                <i class="fas fa-envelope fa-4x text-muted mb-3"></i>
                                <p class="text-muted">No messages yet</p>
                                <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#composeModal">
                                    <i class="fas fa-plus"></i> Compose Message
                                </button>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="card">
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table table-hover mb-0">
                                        <thead class="table-light">
                                            <tr>
                                                <th style="width: 50px;"></th>
                                                <th><?= $view === 'inbox' ? 'From' : 'To' ?></th>
                                                <th>Subject</th>
                                                <th style="width: 150px;">Date</th>
                                                <th style="width: 100px;">Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($messages as $msg): ?>
                                                <?php 
                                                $is_unread = ((int)$msg['is_read'] === 0 && $view === 'inbox');
                                                $row_class = $is_unread ? 'table-primary' : '';
                                                ?>
                                                <tr class="<?= $row_class ?>">
                                                    <td class="text-center">
                                                        <?php if ($is_unread): ?>
                                                            <i class="fas fa-circle text-primary" style="font-size: 0.5rem;"></i>
                                                        <?php else: ?>
                                                            <i class="far fa-envelope-open text-muted"></i>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="<?= $is_unread ? 'fw-bold' : '' ?>">
                                                        <?php if ($view === 'inbox'): ?>
                                                            <?= $msg['sender_first_name'] ? htmlspecialchars($msg['sender_first_name'] . ' ' . $msg['sender_last_name']) : htmlspecialchars($msg['sender_email']) ?>
                                                        <?php else: ?>
                                                            <?= $msg['recipient_first_name'] ? htmlspecialchars($msg['recipient_first_name'] . ' ' . $msg['recipient_last_name']) : htmlspecialchars($msg['recipient_email']) ?>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="<?= $is_unread ? 'fw-bold' : '' ?>">
                                                        <a href="messages.php?view=single&id=<?= $msg['id'] ?>" class="text-decoration-none text-dark">
                                                            <?= htmlspecialchars($msg['subject']) ?>
                                                        </a>
                                                        <br>
                                                        <small class="text-muted"><?= htmlspecialchars(substr(strip_tags($msg['body']), 0, 60)) ?><?= strlen($msg['body']) > 60 ? '...' : '' ?></small>
                                                    </td>
                                                    <td>
                                                        <small class="text-muted"><?= getRelativeTime($msg['created_at']) ?></small>
                                                    </td>
                                                    <td>
                                                        <a href="messages.php?view=single&id=<?= $msg['id'] ?>" class="btn btn-sm btn-outline-primary">
                                                            <i class="fas fa-eye"></i>
                                                        </a>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <!-- Single Message View -->
            <?php if ($view === 'single' && !empty($message)): ?>
                <div class="row">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                                <div>
                                    <a href="messages.php?view=inbox" class="btn btn-sm btn-outline-secondary me-2">
                                        <i class="fas fa-arrow-left"></i> Back
                                    </a>
                                    <strong><?= htmlspecialchars($message['subject']) ?></strong>
                                </div>
                                <small class="text-muted"><?= date('F d, Y \a\t g:i A', strtotime($message['created_at'])) ?></small>
                            </div>
                            <div class="card-body">
                                <div class="mb-4 pb-3 border-bottom">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div>
                                            <h6 class="mb-1">
                                                <?php if ($message['sender_id'] == getUserId()): ?>
                                                    To: <?= $message['recipient_first_name'] ? htmlspecialchars($message['recipient_first_name'] . ' ' . $message['recipient_last_name']) : htmlspecialchars($message['recipient_email']) ?>
                                                <?php else: ?>
                                                    From: <?= $message['sender_first_name'] ? htmlspecialchars($message['sender_first_name'] . ' ' . $message['sender_last_name']) : htmlspecialchars($message['sender_email']) ?>
                                                <?php endif; ?>
                                            </h6>
                                            <small class="text-muted"><?= getRelativeTime($message['created_at']) ?></small>
                                        </div>
                                        <?php if ((int)$message['is_read'] === 1 && $message['sender_id'] == getUserId()): ?>
                                            <span class="badge bg-success"><i class="fas fa-check-double"></i> Read</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="mb-4">
                                    <?= nl2br(htmlspecialchars($message['body'])) ?>
                                </div>
                                
                                <!-- Attachments -->
                                <?php if (!empty($attachments)): ?>
                                    <div class="mb-4">
                                        <h6 class="text-muted mb-3"><i class="fas fa-paperclip"></i> Attachments (<?= count($attachments) ?>)</h6>
                                        <div class="row g-3">
                                            <?php foreach ($attachments as $att): ?>
                                                <div class="col-md-6 col-lg-4">
                                                    <div class="card attachment-card">
                                                        <div class="card-body p-3">
                                                            <?php if ($att['file_type'] === 'image'): ?>
                                                                <div class="attachment-preview mb-2" style="height: 150px; background: #f8f9fa; border-radius: 8px; overflow: hidden; position: relative;">
                                                                    <img src="/casptone-atms/<?= htmlspecialchars($att['file_path']) ?>" 
                                                                         alt="<?= htmlspecialchars($att['original_filename']) ?>"
                                                                         style="width: 100%; height: 100%; object-fit: cover; cursor: pointer;"
                                                                         onclick="window.open('/casptone-atms/<?= htmlspecialchars($att['file_path']) ?>', '_blank')">
                                                                </div>
                                                            <?php else: ?>
                                                                <div class="attachment-preview mb-2" style="height: 150px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); border-radius: 8px; display: flex; align-items: center; justify-content: center;">
                                                                    <?php
                                                                    $ext = pathinfo($att['original_filename'], PATHINFO_EXTENSION);
                                                                    $iconClass = match(strtolower($ext)) {
                                                                        'pdf' => 'fa-file-pdf text-danger',
                                                                        'doc', 'docx' => 'fa-file-word text-primary',
                                                                        'xls', 'xlsx' => 'fa-file-excel text-success',
                                                                        'txt' => 'fa-file-alt text-secondary',
                                                                        default => 'fa-file text-secondary'
                                                                    };
                                                                    ?>
                                                                    <i class="fas <?= $iconClass ?>" style="font-size: 4rem; opacity: 0.9;"></i>
                                                                </div>
                                                            <?php endif; ?>
                                                            <div class="text-truncate small fw-semibold mb-1" title="<?= htmlspecialchars($att['original_filename']) ?>">
                                                                <?= htmlspecialchars($att['original_filename']) ?>
                                                            </div>
                                                            <div class="d-flex justify-content-between align-items-center">
                                                                <small class="text-muted"><?= number_format($att['file_size'] / 1024, 1) ?> KB</small>
                                                                <a href="/casptone-atms/<?= htmlspecialchars($att['file_path']) ?>" 
                                                                   class="btn btn-sm btn-outline-primary" 
                                                                   download="<?= htmlspecialchars($att['original_filename']) ?>">
                                                                    <i class="fas fa-download"></i>
                                                                </a>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endif; ?>
                                
                                <div class="border-top pt-3">
                                    <form method="POST">
                                        <input type="hidden" name="action" value="reply">
                                        <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
                                        <input type="hidden" name="reply_to_id" value="<?= $message['id'] ?>">
                                        <div class="mb-3">
                                            <label class="form-label fw-semibold">Reply:</label>
                                            <textarea class="form-control" name="message" rows="4" placeholder="Type your reply..." required></textarea>
                                        </div>
                                        
                                        <!-- Reply Attachments -->
                                        <div class="mb-3">
                                            <label class="form-label">
                                                <i class="fas fa-paperclip"></i> Attachments (Optional)
                                                <small class="text-muted">- Max 5 files, 10MB each</small>
                                            </label>
                                            <div class="file-upload-area" id="replyFileUploadArea" 
                                                 style="border: 2px dashed #dee2e6; border-radius: 8px; padding: 15px; text-align: center; cursor: pointer; transition: all 0.3s;"
                                                 ondragover="event.preventDefault(); this.style.borderColor='#0d6efd'; this.style.background='#f8f9fa';"
                                                 ondragleave="this.style.borderColor='#dee2e6'; this.style.background='white';"
                                                 ondrop="handleFileDrop(event, 'reply');">
                                                <i class="fas fa-cloud-upload-alt fa-lg text-muted mb-1"></i>
                                                <p class="mb-1 small">Drag & drop or click to attach files</p>
                                                <input type="file" id="replyFileInput" 
                                                       class="d-none" 
                                                       multiple 
                                                       accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.doc,.docx,.xls,.xlsx,.txt"
                                                       onchange="handleFileSelect(event, 'reply');">
                                            </div>
                                            <div id="replyFileList" class="mt-2"></div>
                                            <input type="hidden" name="attachments" id="replyAttachmentsData">
                                        </div>
                                        <div class="d-flex gap-2">
                                            <button type="submit" class="btn btn-primary">
                                                <i class="fas fa-reply"></i> Send Reply
                                            </button>
                                            <button type="button" class="btn btn-outline-danger" 
                                                    onclick="if(confirm('Delete this message?')) { const form = document.createElement('form'); form.method = 'POST'; form.innerHTML = '<input name=\"action\" value=\"delete\"><input name=\"csrf_token\" value=\"<?= $csrfToken ?>\"><input name=\"message_id\" value=\"<?= $message['id'] ?>\">'; document.body.appendChild(form); form.submit(); }">
                                                <i class="fas fa-trash"></i> Delete
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </main>
    </div>
</div>

<!-- Compose Modal -->
<div class="modal fade" id="composeModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
<form method="POST">
                <input type="hidden" name="action" value="send">
                <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-envelope"></i> Compose Message</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="recipient_id" class="form-label">To *</label>
                        <select class="form-select" name="recipient_id" required>
                            <option value="">Select recipient...</option>
                            <?php foreach ($users as $user): ?>
                                <option value="<?= $user['id'] ?>">
                                    <?php if ($user['first_name']): ?>
                                        <?= htmlspecialchars($user['first_name'] . ' ' . $user['last_name']) ?> -
                                    <?php endif; ?>
                                    <?= htmlspecialchars($user['email']) ?> (<?= ucfirst($user['role']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="subject" class="form-label">Subject *</label>
                        <input type="text" class="form-control" name="subject" required>
                    </div>
                    <div class="mb-3">
                        <label for="message" class="form-label">Message *</label>
                        <textarea class="form-control" name="message" rows="6" required></textarea>
                    </div>
                    
                    <!-- File Attachments -->
                    <div class="mb-3">
                        <label class="form-label">
                            <i class="fas fa-paperclip"></i> Attachments (Optional)
                            <small class="text-muted">- Max 5 files, 10MB each</small>
                        </label>
                        <div class="file-upload-area" id="composeFileUploadArea" 
                             style="border: 2px dashed #dee2e6; border-radius: 8px; padding: 20px; text-align: center; cursor: pointer; transition: all 0.3s;"
                             ondragover="event.preventDefault(); this.style.borderColor='#0d6efd'; this.style.background='#f8f9fa';"
                             ondragleave="this.style.borderColor='#dee2e6'; this.style.background='white';"
                             ondrop="handleFileDrop(event, 'compose');">
                            <i class="fas fa-cloud-upload-alt fa-2x text-muted mb-2"></i>
                            <p class="mb-2">Drag & drop files here or click to browse</p>
                            <small class="text-muted">Supported: Images (JPG, PNG, GIF, WEBP), Documents (PDF, DOC, DOCX, XLS, XLSX, TXT)</small>
                            <input type="file" id="composeFileInput" 
                                   class="d-none" 
                                   multiple 
                                   accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.doc,.docx,.xls,.xlsx,.txt"
                                   onchange="handleFileSelect(event, 'compose');">
                        </div>
                        <div id="composeFileList" class="mt-3"></div>
                        <input type="hidden" name="attachments" id="composeAttachmentsData">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-paper-plane"></i> Send Message</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Message attachment handling
const attachmentsByContext = {
    compose: [],
    reply: []
};

const MAX_FILES = 5;
const MAX_FILE_SIZE = 10 * 1024 * 1024; // 10MB

// Make upload area clickable
document.getElementById('composeFileUploadArea')?.addEventListener('click', function() {
    document.getElementById('composeFileInput').click();
});

document.getElementById('replyFileUploadArea')?.addEventListener('click', function() {
    document.getElementById('replyFileInput').click();
});

function handleFileSelect(event, context) {
    const files = Array.from(event.target.files);
    processFiles(files, context);
}

function handleFileDrop(event, context) {
    event.preventDefault();
    event.stopPropagation();
    
    const area = document.getElementById(context + 'FileUploadArea');
    area.style.borderColor = '#dee2e6';
    area.style.background = 'white';
    
    const files = Array.from(event.dataTransfer.files);
    processFiles(files, context);
}

function processFiles(files, context) {
    const currentAttachments = attachmentsByContext[context];
    
    if (currentAttachments.length + files.length > MAX_FILES) {
        showToast(`You can only attach up to ${MAX_FILES} files`, 'warning');
        return;
    }
    
    files.forEach(file => {
        if (file.size > MAX_FILE_SIZE) {
            showToast(`File "${file.name}" exceeds 10MB limit`, 'warning');
            return;
        }
        
        uploadFile(file, context);
    });
}

function uploadFile(file, context) {
    const formData = new FormData();
    formData.append('attachment', file);
    formData.append('csrf_token', '<?= generateCSRFToken() ?>');
    
    // Show upload indicator
    const listDiv = document.getElementById(context + 'FileList');
    const tempId = 'temp_' + Date.now();
    const uploadItem = document.createElement('div');
    uploadItem.id = tempId;
    uploadItem.className = 'alert alert-info d-flex align-items-center py-2 px-3 mb-2';
    uploadItem.innerHTML = `
        <i class="fas fa-spinner fa-spin me-2"></i>
        <span class="flex-grow-1 text-truncate">${escapeHtml(file.name)}</span>
        <small class="text-muted ms-2">Uploading...</small>
    `;
    listDiv.appendChild(uploadItem);
    
    fetch('/casptone-atms/ajax/upload_message_attachment.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        document.getElementById(tempId)?.remove();
        
        if (data.success) {
            attachmentsByContext[context].push(data.attachment);
            updateAttachmentsList(context);
            updateAttachmentsData(context);
            showToast('File uploaded successfully', 'success');
        } else {
            showToast('Upload failed: ' + data.error, 'danger');
        }
    })
    .catch(error => {
        document.getElementById(tempId)?.remove();
        console.error('Upload error:', error);
        showToast('Upload failed', 'danger');
    });
}

function updateAttachmentsList(context) {
    const listDiv = document.getElementById(context + 'FileList');
    const attachments = attachmentsByContext[context];
    
    if (attachments.length === 0) {
        listDiv.innerHTML = '';
        return;
    }
    
    listDiv.innerHTML = attachments.map((att, index) => {
        const sizeKB = (att.file_size / 1024).toFixed(1);
        const icon = att.file_type === 'image' ? 'fa-image text-primary' : 'fa-file-alt text-secondary';
        
        return `
            <div class="alert alert-success d-flex align-items-center py-2 px-3 mb-2" data-attachment-index="${index}">
                <i class="fas ${icon} me-2"></i>
                <span class="flex-grow-1 text-truncate" title="${escapeHtml(att.original_filename)}">
                    ${escapeHtml(att.original_filename)}
                </span>
                <small class="text-muted ms-2">${sizeKB} KB</small>
                <button type="button" class="btn btn-sm btn-link text-danger ms-2 p-0" 
                        onclick="removeAttachment(${index}, '${context}')" 
                        title="Remove">
                    <i class="fas fa-times"></i>
                </button>
            </div>
        `;
    }).join('');
}

function removeAttachment(index, context) {
    attachmentsByContext[context].splice(index, 1);
    updateAttachmentsList(context);
    updateAttachmentsData(context);
}

function updateAttachmentsData(context) {
    const hiddenInput = document.getElementById(context + 'AttachmentsData');
    if (hiddenInput) {
        hiddenInput.value = JSON.stringify(attachmentsByContext[context]);
    }
}

function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

function showToast(message, type = 'info') {
    const toastHtml = `
        <div class="toast align-items-center text-white bg-${type} border-0" role="alert" aria-live="assertive" aria-atomic="true">
            <div class="d-flex">
                <div class="toast-body">
                    ${escapeHtml(message)}
                </div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
            </div>
        </div>
    `;
    
    let container = document.querySelector('.toast-container');
    if (!container) {
        container = document.createElement('div');
        container.className = 'toast-container position-fixed top-0 end-0 p-3';
        container.style.zIndex = '9999';
        document.body.appendChild(container);
    }
    
    const wrapper = document.createElement('div');
    wrapper.innerHTML = toastHtml;
    const toast = wrapper.firstElementChild;
    container.appendChild(toast);
    
    const bsToast = new bootstrap.Toast(toast, { delay: 3000 });
    bsToast.show();
    
    toast.addEventListener('hidden.bs.toast', () => toast.remove());
}
</script>

<?php include 'includes/footer.php'; ?>
