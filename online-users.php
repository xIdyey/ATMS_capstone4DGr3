<?php
require_once __DIR__ . '/init.php';
require_once INCLUDES_PATH . '/auth.php';
require_once INCLUDES_PATH . '/online_status.php';

requireLogin();

// Update user activity
if (function_exists('updateUserActivity')) {
    updateUserActivity($conn, getUserId());
}

$pageTitle = 'Online Users';

// Get online users (5 minute timeout)
$online_users = getOnlineUsers($conn, 5);
$total_online = count($online_users);

// Get all users with their online status
// For non-admin users, filter to only show classmates (same batch year) and admins
$all_users_sql = "SELECT 
    u.id,
    u.email,
    u.role,
    ap.first_name,
    ap.last_name,
    ap.photo,
    ap.current_position,
    ap.current_company,
    ap.batch_year,
    COALESCE(us.last_activity, u.last_activity) as last_activity,
    CASE 
        WHEN us.last_activity >= DATE_SUB(NOW(), INTERVAL 5 MINUTE) THEN 1
        ELSE 0
    END as is_online
FROM users u
LEFT JOIN alumni_profiles ap ON u.id = ap.user_id
LEFT JOIN (
    SELECT user_id, MAX(last_activity) as last_activity
    FROM user_sessions
    GROUP BY user_id
) us ON u.id = us.user_id
WHERE u.status = 'active' AND u.id != ?";

$params = [getUserId()];
$types = "i";

// If not admin, filter to only show classmates and admins
if (!isAdmin()) {
    $user_profile = fetchOne($conn, "SELECT batch_year FROM alumni_profiles WHERE user_id = ?", "i", [getUserId()]);
    
    if ($user_profile && isset($user_profile['batch_year'])) {
        $all_users_sql .= " AND (u.role = 'admin' OR ap.batch_year = ?)";
        $params[] = $user_profile['batch_year'];
        $types .= "i";
    } else {
        // If no batch year found, only show admins
        $all_users_sql .= " AND u.role = 'admin'";
    }
}

$all_users_sql .= " ORDER BY is_online DESC, us.last_activity DESC, ap.first_name ASC";

$all_users = fetchAll($conn, $all_users_sql, $types, $params);

include 'includes/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <?php include 'includes/sidebar.php'; ?>
        
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2">
                    <i class="fas fa-users text-success"></i> Online Users
                </h1>
                <div class="btn-toolbar mb-2 mb-md-0">
                    <div class="d-flex align-items-center gap-3">
                        <div class="d-flex align-items-center gap-2">
                            <span class="status-dot status-dot-md bg-success"></span>
                            <span class="fw-semibold"><?= $total_online ?> Online Now</span>
                        </div>
                        <button class="btn btn-sm btn-outline-primary" onclick="location.reload()">
                            <i class="fas fa-sync-alt"></i> Refresh
                        </button>
                    </div>
                </div>
            </div>

            <!-- Currently Online Section -->
            <?php if (!empty($online_users)): ?>
            <div class="row mb-4">
                <div class="col-12">
                    <div class="card">
                        <div class="card-header bg-white">
                            <h5 class="mb-0">
                                <i class="fas fa-circle text-success me-2" style="font-size: 0.7rem;"></i>
                                Currently Active (<?= $total_online ?>)
                            </h5>
                        </div>
                        <div class="card-body p-3">
                            <div class="row g-3">
                                <?php foreach ($online_users as $user): ?>
                                <div class="col-md-6 col-lg-4">
                                    <div class="card border h-100 hover-shadow">
                                        <div class="card-body">
<div class="d-flex align-items-start gap-3">
                                                <div class="avatar avatar-60">
                                                    <?php 
                                                    $photo_url = !empty($user['photo']) 
                                                        ? uploadUrl('photos/' . htmlspecialchars($user['photo'])) 
                                                        : assetUrl('images/default-avatar.svg');
                                                    ?>
                                                    <img src="<?= $photo_url ?>" alt="<?= htmlspecialchars($user['first_name'] ?? $user['email']) ?>" 
                                                         class="avatar-img"
                                                         onerror="this.src='<?= assetUrl('images/default-avatar.svg') ?>';">
                                                    <span class="status-dot status-dot-md bg-success" title="Online"></span>
                                                </div>
                                                <div class="flex-grow-1 min-width-0">
                                                    <h6 class="mb-1 fw-bold text-truncate">
                                                        <?php 
                                                        if (!empty($user['first_name'])) {
                                                            echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']);
                                                        } else {
                                                            echo htmlspecialchars($user['email']);
                                                        }
                                                        ?>
                                                    </h6>
                                                    <p class="text-muted small mb-1">
                                                        <span class="badge bg-<?= $user['role'] === 'admin' ? 'danger' : 'primary' ?>"><?= ucfirst($user['role']) ?></span>
                                                    </p>
                                                    <?php if (!empty($user['current_position'])): ?>
                                                    <p class="text-muted small mb-1 text-truncate" title="<?= htmlspecialchars($user['current_position']) ?>">
                                                        <i class="fas fa-briefcase"></i> <?= htmlspecialchars($user['current_position']) ?>
                                                    </p>
                                                    <?php endif; ?>
                                                    <p class="text-muted small mb-2">
                                                        <i class="fas fa-clock"></i> 
                                                        <span data-last-activity="<?= $user['last_activity'] ? strtotime($user['last_activity']) : 0 ?>">
                                                            <?= getRelativeTime($user['last_activity']) ?>
                                                        </span>
                                                    </p>
                                                <?php if ($user['role'] === 'alumni'): ?>
                                                <div class="d-flex gap-2">
                                                    <a href="<?= baseUrl('alumni/view.php?user_id=' . $user['id']) ?>" class="btn btn-sm btn-outline-secondary">
                                                        <i class="fas fa-user"></i> Profile
                                                    </a>
                                                </div>
                                                <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- All Users Section -->
            <div class="row">
                <div class="col-12">
                    <div class="card">
                        <div class="card-header bg-white">
                            <div class="d-flex justify-content-between align-items-center">
                                <h5 class="mb-0">
                                    <i class="fas fa-users text-primary me-2"></i>
                                    All Users
                                </h5>
                                <div class="input-group input-group-sm" style="width: 300px;">
                                    <span class="input-group-text bg-white"><i class="fas fa-search"></i></span>
                                    <input type="text" class="form-control" id="user-search" placeholder="Search users...">
                                </div>
                            </div>
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-hover mb-0">
                                    <thead>
                                        <tr>
                                            <th>User</th>
                                            <th>Role</th>
                                            <th>Position</th>
                                            <th>Batch Year</th>
                                            <th>Status</th>
                                            <th>Last Activity</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody id="users-table-body">
                                        <?php foreach ($all_users as $user): ?>
                                        <tr data-searchable="<?= htmlspecialchars(strtolower(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '') . ' ' . $user['email'] . ' ' . ($user['current_position'] ?? ''))) ?>">
                                            <td>
<div class="d-flex align-items-center gap-2">
                                                    <div class="avatar avatar-32">
                                                        <?php 
                                                        $photo_url = !empty($user['photo']) 
                                                            ? uploadUrl('photos/' . htmlspecialchars($user['photo'])) 
                                                            : assetUrl('images/default-avatar.svg');
                                                        ?>
                                                        <img src="<?= $photo_url ?>" alt="" class="avatar-img"
                                                             onerror="this.src='<?= assetUrl('images/default-avatar.svg') ?>';">
                                                        <span class="status-dot status-dot-sm <?= (int)$user['is_online'] ? 'bg-success' : 'bg-secondary' ?>"></span>
                                                    </div>
                                                    <div>
                                                        <div class="fw-semibold">
                                                            <?php 
                                                            if (!empty($user['first_name'])) {
                                                                echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']);
                                                            } else {
                                                                echo htmlspecialchars($user['email']);
                                                            }
                                                            ?>
                                                        </div>
                                                        <small class="text-muted"><?= htmlspecialchars($user['email']) ?></small>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                <span class="badge bg-<?= $user['role'] === 'admin' ? 'danger' : 'primary' ?>">
                                                    <?= ucfirst($user['role']) ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if (!empty($user['current_position'])): ?>
                                                    <div class="text-truncate" style="max-width: 200px;" title="<?= htmlspecialchars($user['current_position']) ?>">
                                                        <?= htmlspecialchars($user['current_position']) ?>
                                                    </div>
                                                    <?php if (!empty($user['current_company'])): ?>
                                                        <small class="text-muted"><?= htmlspecialchars($user['current_company']) ?></small>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <span class="text-muted">-</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?= !empty($user['batch_year']) ? $user['batch_year'] : '<span class="text-muted">-</span>' ?>
                                            </td>
                                            <td>
                                                <?php if ((int)$user['is_online']): ?>
                                                    <span class="badge bg-success">
                                                        <i class="fas fa-circle" style="font-size: 0.5rem;"></i> Online
                                                    </span>
                                                <?php else: ?>
                                                    <span class="badge bg-secondary">Offline</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($user['last_activity']): ?>
                                                    <small data-last-activity="<?= strtotime($user['last_activity']) ?>">
                                                        <?= getRelativeTime($user['last_activity']) ?>
                                                    </small>
                                                <?php else: ?>
                                                    <small class="text-muted">Never</small>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($user['role'] === 'alumni'): ?>
                                                <a href="<?= baseUrl('alumni/view.php?user_id=' . $user['id']) ?>" 
                                                   class="btn btn-sm btn-outline-secondary" title="View Profile">
                                                    <i class="fas fa-user"></i>
                                                </a>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
</div>

<style>
/* Avatar Styles */
.avatar {
    position: relative !important;
    display: inline-block;
    flex-shrink: 0;
    overflow: visible !important;
}

.avatar-60 {
    width: 60px;
    height: 60px;
}

.avatar-32 {
    width: 32px;
    height: 32px;
}

.avatar-img {
    width: 100%;
    height: 100%;
    border-radius: 50%;
    object-fit: cover;
    display: block;
    border: 2px solid #e9ecef;
}

/* Status Dot Styles - Must be visible on avatar */
.status-dot {
    position: absolute !important;
    border-radius: 50%;
    border: 2px solid white;
    box-shadow: 0 0 0 1px rgba(0, 0, 0, 0.15), 0 2px 4px rgba(0, 0, 0, 0.2);
    z-index: 100 !important;
    pointer-events: none;
}

.status-dot-sm {
    width: 12px !important;
    height: 12px !important;
    bottom: -2px !important;
    right: -2px !important;
    border-width: 2px !important;
}

.status-dot-md {
    width: 16px !important;
    height: 16px !important;
    bottom: -2px !important;
    right: -2px !important;
    border-width: 3px !important;
}

.hover-shadow {
    transition: all 0.3s ease;
}
.hover-shadow:hover {
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
    transform: translateY(-2px);
}
</style>

<script>
// Search functionality
document.getElementById('user-search')?.addEventListener('input', function(e) {
    const query = e.target.value.toLowerCase().trim();
    const rows = document.querySelectorAll('#users-table-body tr');
    
    rows.forEach(row => {
        const searchable = row.getAttribute('data-searchable') || '';
        if (searchable.includes(query) || query === '') {
            row.style.display = '';
        } else {
            row.style.display = 'none';
        }
    });
});

// Update activity timestamps in real-time without page reload
function updateActivityTimestamps() {
    document.querySelectorAll('[data-last-activity]').forEach(element => {
        const timestamp = parseInt(element.dataset.lastActivity);
        if (!timestamp) return;
        
        const now = Math.floor(Date.now() / 1000);
        const diff = now - timestamp;
        let timeText = '';
        
        // Handle negative diff (timezone issues) - show "Active now"
        if (diff < 0 || diff < 60) {
            timeText = 'Active now';
        } else if (diff < 300) {
            const mins = Math.floor(diff / 60);
            timeText = mins + ' minute' + (mins > 1 ? 's' : '') + ' ago';
        } else if (diff < 3600) {
            const mins = Math.floor(diff / 60);
            timeText = mins + ' minutes ago';
        } else if (diff < 86400) {
            const hours = Math.floor(diff / 3600);
            timeText = hours + ' hour' + (hours > 1 ? 's' : '') + ' ago';
        } else if (diff < 604800) {
            const days = Math.floor(diff / 86400);
            timeText = days + ' day' + (days > 1 ? 's' : '') + ' ago';
        } else {
            const date = new Date(timestamp * 1000);
            timeText = date.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
        }
        
        element.textContent = timeText;
    });
}

// Update timestamps every 10 seconds
setInterval(updateActivityTimestamps, 10000);
updateActivityTimestamps();

// Send activity heartbeat every 30 seconds
let csrfToken = '<?= generateCSRFToken() ?>';

function sendActivityHeartbeat() {
    fetch('<?= baseUrl('ajax/update_activity.php') ?>', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: 'csrf_token=' + encodeURIComponent(csrfToken)
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            console.log('Activity updated at ' + new Date().toLocaleTimeString());
        }
    })
    .catch(err => console.error('Activity heartbeat failed:', err));
}

// Send heartbeat every 30 seconds
setInterval(sendActivityHeartbeat, 30000);
sendActivityHeartbeat(); // Send immediately on page load

// Auto-refresh user list every 10 seconds via AJAX (no full reload) for real-time status
function refreshUserList() {
    fetch(window.location.href, {
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        }
    })
    .then(r => r.text())
    .then(html => {
        const parser = new DOMParser();
        const doc = parser.parseFromString(html, 'text/html');
        
        // Update online count
        const newOnlineCount = doc.querySelector('.fw-semibold');
        const currentOnlineCount = document.querySelector('.fw-semibold');
        if (newOnlineCount && currentOnlineCount) {
            currentOnlineCount.textContent = newOnlineCount.textContent;
        }
        
        // Update tables
        const newTable = doc.querySelector('#users-table-body');
        const currentTable = document.querySelector('#users-table-body');
        if (newTable && currentTable) {
            currentTable.innerHTML = newTable.innerHTML;
        }
        
        // Update activity timestamps
        updateActivityTimestamps();
    })
    .catch(err => console.error('Refresh failed:', err));
}

setInterval(refreshUserList, 10000); // Refresh every 10 seconds for real-time status updates
</script>

<?php include 'includes/footer.php'; ?>
