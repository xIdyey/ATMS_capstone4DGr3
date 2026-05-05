<?php
require_once __DIR__ . '/init.php';
require_once INCLUDES_PATH . '/auth.php';
require_once INCLUDES_PATH . '/helpers.php';

requireLogin();
$currentUserId = getUserId();

// Check for duplicate message entries
$duplicates = fetchAll($conn, "
    SELECT 
        sender_id, 
        receiver_id, 
        body, 
        created_at,
        COUNT(*) as count,
        GROUP_CONCAT(id) as message_ids
    FROM messages
    GROUP BY sender_id, receiver_id, body, DATE_FORMAT(created_at, '%Y-%m-%d %H:%i:%s')
    HAVING count > 1
    ORDER BY created_at DESC
");

$totalMessages = fetchOne($conn, "SELECT COUNT(*) as total FROM messages");
$yourMessages = fetchOne($conn, "SELECT COUNT(*) as total FROM messages WHERE sender_id = ? OR receiver_id = ?", "ii", [$currentUserId, $currentUserId]);

?>
<!DOCTYPE html>
<html>
<head>
    <title>Duplicate Messages Check</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <div class="container mt-5">
        <h2>Message Duplication Diagnostic</h2>
        
        <div class="alert alert-info mt-4">
            <strong>Database Statistics:</strong><br>
            Total messages in database: <?= $totalMessages['total'] ?><br>
            Your messages (sent/received): <?= $yourMessages['total'] ?>
        </div>
        
        <?php if (empty($duplicates)): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> <strong>No duplicate messages found in database!</strong><br>
                The duplication issue is likely in the JavaScript rendering, not the database.
            </div>
        <?php else: ?>
            <div class="alert alert-warning">
                <i class="fas fa-exclamation-triangle"></i> <strong>Found <?= count($duplicates) ?> potential duplicate message groups!</strong>
            </div>
            
            <table class="table table-bordered mt-3">
                <thead>
                    <tr>
                        <th>Message IDs</th>
                        <th>Sender ID</th>
                        <th>Receiver ID</th>
                        <th>Message Body</th>
                        <th>Created At</th>
                        <th>Count</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($duplicates as $dup): ?>
                        <tr>
                            <td><code><?= htmlspecialchars($dup['message_ids']) ?></code></td>
                            <td><?= $dup['sender_id'] ?></td>
                            <td><?= $dup['receiver_id'] ?></td>
                            <td><?= htmlspecialchars(substr($dup['body'], 0, 50)) ?><?= strlen($dup['body']) > 50 ? '...' : '' ?></td>
                            <td><?= $dup['created_at'] ?></td>
                            <td><span class="badge bg-danger"><?= $dup['count'] ?>x</span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
        
        <a href="messages.php" class="btn btn-primary mt-3">← Back to Messages</a>
    </div>
</body>
</html>
