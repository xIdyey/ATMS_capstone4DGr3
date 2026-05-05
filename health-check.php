<?php
/**
 * Health Check Script
 * Verifies that online status and messaging enhancements are properly set up
 */

require_once 'config/database.php';

$checks = [];
$allPassed = true;

// Check 1: Database connection
try {
    $conn->query("SELECT 1");
    $checks[] = ['name' => 'Database Connection', 'status' => 'PASS', 'message' => 'Connected successfully'];
} catch (Exception $e) {
    $checks[] = ['name' => 'Database Connection', 'status' => 'FAIL', 'message' => $e->getMessage()];
    $allPassed = false;
}

// Check 2: user_sessions table exists
try {
    $result = $conn->query("SHOW TABLES LIKE 'user_sessions'");
    if ($result->num_rows > 0) {
        $checks[] = ['name' => 'user_sessions Table', 'status' => 'PASS', 'message' => 'Table exists'];
    } else {
        $checks[] = ['name' => 'user_sessions Table', 'status' => 'FAIL', 'message' => 'Table does not exist. Run migration.'];
        $allPassed = false;
    }
} catch (Exception $e) {
    $checks[] = ['name' => 'user_sessions Table', 'status' => 'FAIL', 'message' => $e->getMessage()];
    $allPassed = false;
}

// Check 3: messages table has new columns
try {
    $result = $conn->query("SHOW COLUMNS FROM messages LIKE 'deleted_by_sender'");
    if ($result->num_rows > 0) {
        $checks[] = ['name' => 'Messages Table Enhanced', 'status' => 'PASS', 'message' => 'New columns exist'];
    } else {
        $checks[] = ['name' => 'Messages Table Enhanced', 'status' => 'WARN', 'message' => 'New columns not found. May need migration.'];
    }
} catch (Exception $e) {
    $checks[] = ['name' => 'Messages Table Enhanced', 'status' => 'FAIL', 'message' => $e->getMessage()];
}

// Check 4: v_online_users view exists
try {
    $result = $conn->query("SHOW FULL TABLES WHERE Table_type = 'VIEW' AND Tables_in_atms_db = 'v_online_users'");
    if ($result->num_rows > 0) {
        $checks[] = ['name' => 'v_online_users View', 'status' => 'PASS', 'message' => 'View exists'];
    } else {
        $checks[] = ['name' => 'v_online_users View', 'status' => 'WARN', 'message' => 'View not found. May need migration.'];
    }
} catch (Exception $e) {
    $checks[] = ['name' => 'v_online_users View', 'status' => 'WARN', 'message' => $e->getMessage()];
}

// Check 5: online status settings
try {
    $result = fetchOne($conn, "SELECT * FROM settings WHERE `key` = 'enable_online_status'");
    if ($result) {
        $checks[] = ['name' => 'Online Status Settings', 'status' => 'PASS', 'message' => 'Settings configured'];
    } else {
        $checks[] = ['name' => 'Online Status Settings', 'status' => 'WARN', 'message' => 'Settings not found. May need migration.'];
    }
} catch (Exception $e) {
    $checks[] = ['name' => 'Online Status Settings', 'status' => 'WARN', 'message' => $e->getMessage()];
}

// Check 6: Critical files exist
$files = [
    'includes/online_status.php' => 'Online Status Functions',
    'ajax/get_online_users.php' => 'Get Online Users Endpoint',
    'ajax/update_activity.php' => 'Update Activity Endpoint',
    'ajax/mark_all_messages_read.php' => 'Mark All Read Endpoint',
    'public/js/online-status.js' => 'Online Status JavaScript',
    'public/js/messaging.js' => 'Messaging JavaScript',
    'online-users.php' => 'Online Users Page'
];

foreach ($files as $file => $name) {
    if (file_exists(__DIR__ . '/' . $file)) {
        $checks[] = ['name' => $name, 'status' => 'PASS', 'message' => 'File exists'];
    } else {
        $checks[] = ['name' => $name, 'status' => 'FAIL', 'message' => 'File not found: ' . $file];
        $allPassed = false;
    }
}

// Output results
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Health Check - ATMS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%);
            min-height: 100vh;
            padding: 2rem 0;
        }
        .health-check-container {
            max-width: 900px;
            margin: 0 auto;
        }
        .check-item {
            transition: all 0.3s ease;
        }
        .check-item:hover {
            transform: translateX(5px);
        }
        .status-pass {
            color: #22c55e;
        }
        .status-fail {
            color: #ef4444;
        }
        .status-warn {
            color: #f59e0b;
        }
    </style>
</head>
<body>
    <div class="health-check-container">
        <div class="card shadow-lg">
            <div class="card-header bg-white border-bottom">
                <div class="d-flex justify-content-between align-items-center">
                    <h1 class="h3 mb-0">
                        <i class="fas fa-heartbeat text-primary"></i> System Health Check
                    </h1>
                    <div>
                        <?php if ($allPassed): ?>
                            <span class="badge bg-success fs-6">
                                <i class="fas fa-check-circle"></i> All Checks Passed
                            </span>
                        <?php else: ?>
                            <span class="badge bg-danger fs-6">
                                <i class="fas fa-exclamation-triangle"></i> Some Checks Failed
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="card-body p-0">
                <div class="list-group list-group-flush">
                    <?php foreach ($checks as $check): ?>
                        <div class="list-group-item check-item">
                            <div class="d-flex align-items-start gap-3">
                                <div class="flex-shrink-0 fs-4">
                                    <?php if ($check['status'] === 'PASS'): ?>
                                        <i class="fas fa-check-circle status-pass"></i>
                                    <?php elseif ($check['status'] === 'FAIL'): ?>
                                        <i class="fas fa-times-circle status-fail"></i>
                                    <?php else: ?>
                                        <i class="fas fa-exclamation-circle status-warn"></i>
                                    <?php endif; ?>
                                </div>
                                <div class="flex-grow-1">
                                    <h6 class="mb-1"><?= htmlspecialchars($check['name']) ?></h6>
                                    <p class="mb-0 text-muted small">
                                        <span class="badge bg-<?= $check['status'] === 'PASS' ? 'success' : ($check['status'] === 'FAIL' ? 'danger' : 'warning') ?> me-2">
                                            <?= $check['status'] ?>
                                        </span>
                                        <?= htmlspecialchars($check['message']) ?>
                                    </p>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="card-footer bg-white">
                <div class="d-flex justify-content-between align-items-center">
                    <small class="text-muted">
                        <i class="fas fa-clock"></i> Last checked: <?= date('Y-m-d H:i:s') ?>
                    </small>
                    <div class="btn-group">
                        <button onclick="location.reload()" class="btn btn-sm btn-outline-primary">
                            <i class="fas fa-sync-alt"></i> Refresh
                        </button>
                        <a href="dashboard.php" class="btn btn-sm btn-primary">
                            <i class="fas fa-home"></i> Go to Dashboard
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <?php if (!$allPassed): ?>
        <div class="alert alert-warning mt-4">
            <h5><i class="fas fa-info-circle"></i> Next Steps</h5>
            <ol class="mb-0">
                <li>Run the database migration:
                    <code>database/migrations/verify_and_run_online_status.sql</code>
                </li>
                <li>Check that all required files are present</li>
                <li>Verify your database connection settings</li>
                <li>Refresh this page to re-check</li>
            </ol>
        </div>
        <?php else: ?>
        <div class="alert alert-success mt-4">
            <h5><i class="fas fa-check-circle"></i> All Systems Operational!</h5>
            <p class="mb-0">Your online status tracking and enhanced messaging features are properly configured and ready to use.</p>
            <hr>
            <div class="d-flex gap-2 mt-2">
                <a href="online-users.php" class="btn btn-sm btn-success">
                    <i class="fas fa-users"></i> View Online Users
                </a>
                <a href="messages.php" class="btn btn-sm btn-primary">
                    <i class="fas fa-envelope"></i> Go to Messages
                </a>
                <a href="ENHANCEMENTS_README.md" class="btn btn-sm btn-info" target="_blank">
                    <i class="fas fa-book"></i> Read Documentation
                </a>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
