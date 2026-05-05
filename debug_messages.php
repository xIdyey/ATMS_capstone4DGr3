<?php
require_once __DIR__ . '/init.php';
require_once INCLUDES_PATH . '/auth.php';
require_once INCLUDES_PATH . '/helpers.php';

requireLogin();
$currentUserId = getUserId();

// Get counts
$messageCount = fetchOne($conn, "SELECT COUNT(*) as total FROM messages");
$attachmentCount = fetchOne($conn, "SELECT COUNT(*) as total FROM message_attachments");
$userCount = fetchOne($conn, "SELECT COUNT(*) as total FROM users WHERE status = 'active'");

// Check for orphaned data
$orphanedAttachments = fetchAll($conn, "
    SELECT ma.id, ma.message_id, ma.original_filename 
    FROM message_attachments ma 
    LEFT JOIN messages m ON ma.message_id = m.id 
    WHERE m.id IS NULL
");

$orphanedMessages = fetchAll($conn, "
    SELECT m.id, m.sender_id, m.receiver_id, m.created_at
    FROM messages m
    LEFT JOIN users u1 ON m.sender_id = u1.id
    LEFT JOIN users u2 ON m.receiver_id = u2.id
    WHERE u1.id IS NULL OR u2.id IS NULL
");

// Test AJAX endpoint
$selectedUserId = isset($_GET['test_user']) ? (int)$_GET['test_user'] : 0;
$testAjax = false;
if ($selectedUserId > 0) {
    $testMessages = fetchAll($conn, "
        SELECT m.id, m.sender_id, m.receiver_id, m.body, m.created_at
        FROM messages m
        WHERE (m.sender_id = ? AND m.receiver_id = ?) 
           OR (m.sender_id = ? AND m.receiver_id = ?)
        ORDER BY m.created_at ASC
        LIMIT 5
    ", "iiii", [$currentUserId, $selectedUserId, $selectedUserId, $currentUserId]);
    $testAjax = true;
}

?>
<!DOCTYPE html>
<html>
<head>
    <title>Messages Debug</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <div class="container mt-4">
        <h2><i class="fas fa-bug"></i> Messages Debug Report</h2>
        
        <div class="row mt-4">
            <div class="col-md-4">
                <div class="card">
                    <div class="card-body">
                        <h5 class="card-title">Database Stats</h5>
                        <ul class="list-unstyled">
                            <li><strong>Total Messages:</strong> <?= $messageCount['total'] ?></li>
                            <li><strong>Attachments:</strong> <?= $attachmentCount['total'] ?></li>
                            <li><strong>Active Users:</strong> <?= $userCount['total'] ?></li>
                        </ul>
                    </div>
                </div>
            </div>
            
            <div class="col-md-4">
                <div class="card">
                    <div class="card-body">
                        <h5 class="card-title">Data Integrity</h5>
                        <ul class="list-unstyled">
                            <li>
                                <strong>Orphaned Attachments:</strong> 
                                <span class="badge bg-<?= count($orphanedAttachments) > 0 ? 'danger' : 'success' ?>">
                                    <?= count($orphanedAttachments) ?>
                                </span>
                            </li>
                            <li>
                                <strong>Orphaned Messages:</strong> 
                                <span class="badge bg-<?= count($orphanedMessages) > 0 ? 'danger' : 'success' ?>">
                                    <?= count($orphanedMessages) ?>
                                </span>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
            
            <div class="col-md-4">
                <div class="card">
                    <div class="card-body">
                        <h5 class="card-title">JavaScript Check</h5>
                        <p id="jsStatus" class="text-danger">Checking...</p>
                        <p id="constants"></p>
                    </div>
                </div>
            </div>
        </div>
        
        <?php if (count($orphanedAttachments) > 0): ?>
            <div class="alert alert-warning mt-4">
                <h5><i class="fas fa-exclamation-triangle"></i> Found Orphaned Attachments</h5>
                <p>These attachments reference deleted messages:</p>
                <ul>
                    <?php foreach ($orphanedAttachments as $att): ?>
                        <li>ID: <?= $att['id'] ?> - Message ID: <?= $att['message_id'] ?> - File: <?= htmlspecialchars($att['original_filename']) ?></li>
                    <?php endforeach; ?>
                </ul>
                <form method="POST" style="display:inline;">
                    <button type="submit" name="clean_orphaned" class="btn btn-danger btn-sm">
                        <i class="fas fa-trash"></i> Clean Orphaned Attachments
                    </button>
                </form>
            </div>
        <?php endif; ?>
        
        <?php if (count($orphanedMessages) > 0): ?>
            <div class="alert alert-danger mt-4">
                <h5><i class="fas fa-exclamation-circle"></i> Found Orphaned Messages</h5>
                <p>These messages reference deleted users:</p>
                <ul>
                    <?php foreach ($orphanedMessages as $msg): ?>
                        <li>Message ID: <?= $msg['id'] ?> - Sender: <?= $msg['sender_id'] ?> - Receiver: <?= $msg['receiver_id'] ?></li>
                    <?php endforeach; ?>
                </ul>
                <form method="POST" style="display:inline;">
                    <button type="submit" name="clean_orphaned_messages" class="btn btn-danger btn-sm">
                        <i class="fas fa-trash"></i> Delete Orphaned Messages
                    </button>
                </form>
            </div>
        <?php endif; ?>
        
        <?php if ($testAjax): ?>
            <div class="card mt-4">
                <div class="card-body">
                    <h5>Test Messages Query</h5>
                    <p>Found <?= count($testMessages) ?> messages with user ID <?= $selectedUserId ?></p>
                    <?php if (count($testMessages) > 0): ?>
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>From</th>
                                    <th>To</th>
                                    <th>Body</th>
                                    <th>Created</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($testMessages as $msg): ?>
                                    <tr>
                                        <td><?= $msg['id'] ?></td>
                                        <td><?= $msg['sender_id'] ?></td>
                                        <td><?= $msg['receiver_id'] ?></td>
                                        <td><?= htmlspecialchars(substr($msg['body'], 0, 30)) ?></td>
                                        <td><?= $msg['created_at'] ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
        
        <div class="mt-4">
            <a href="messages.php" class="btn btn-primary">
                <i class="fas fa-arrow-left"></i> Back to Messages
            </a>
            <a href="?test_user=<?= $currentUserId == 1 ? 2 : 1 ?>" class="btn btn-secondary">
                <i class="fas fa-vial"></i> Test Query
            </a>
        </div>
    </div>
    
    <script>
        // Check if JavaScript is working
        document.getElementById('jsStatus').innerHTML = '<span class="text-success"><i class="fas fa-check"></i> JavaScript is working!</span>';
        
        // Try to access constants that should be defined on messages.php
        try {
            const constants = document.getElementById('constants');
            constants.innerHTML = '<small>Page-specific constants will only show on messages.php</small>';
        } catch (e) {
            document.getElementById('constants').innerHTML = '<span class="text-danger">Error: ' + e.message + '</span>';
        }
    </script>
</body>
</html>

<?php
// Handle cleanup
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['clean_orphaned'])) {
    executeQuery($conn, "DELETE FROM message_attachments WHERE message_id NOT IN (SELECT id FROM messages)");
    header('Location: debug_messages.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['clean_orphaned_messages'])) {
    executeQuery($conn, "DELETE FROM messages WHERE sender_id NOT IN (SELECT id FROM users) OR receiver_id NOT IN (SELECT id FROM users)");
    header('Location: debug_messages.php');
    exit;
}
?>
