<?php
require_once __DIR__ . '/init.php';
require_once INCLUDES_PATH . '/auth.php';
require_once INCLUDES_PATH . '/helpers.php';

requireLogin();
// Update user activity for online status tracking
if (function_exists('updateUserActivity')) {
    updateUserActivity($conn, getUserId());
}

$pageTitle = 'Dashboard';

// Get statistics
$stats = [];
$stats['total_alumni'] = fetchOne($conn, "SELECT COUNT(*) as count FROM alumni_profiles")['count'] ?? 0;
$stats['total_users'] = fetchOne($conn, "SELECT COUNT(*) as count FROM users WHERE status = 'active'")['count'] ?? 0;
$stats['pending_users'] = fetchOne($conn, "SELECT COUNT(*) as count FROM users WHERE status = 'pending'")['count'] ?? 0;

// For alumni users, get their statistics
if (isAlumni()) {
    $user_profile = fetchOne($conn, "SELECT batch_year FROM alumni_profiles WHERE user_id = ?", "i", [getUserId()]);
    if ($user_profile && isset($user_profile['batch_year'])) {
        // Count classmates excluding the current user
        $stats['classmates'] = fetchOne($conn, "SELECT COUNT(*) as count FROM alumni_profiles ap JOIN users u ON ap.user_id = u.id WHERE ap.batch_year = ? AND u.id != ? AND u.status = 'active'", "ii", [$user_profile['batch_year'], getUserId()])['count'] ?? 0;
        $stats['user_batch_year'] = $user_profile['batch_year'];
    } else {
        $stats['classmates'] = 0;
        $stats['user_batch_year'] = null;
    }
}

// Get recent announcements
$announcements = fetchAll($conn, "SELECT * FROM announcements WHERE status = 'published' AND (expires_at IS NULL OR expires_at > NOW()) ORDER BY is_pinned DESC, published_at DESC LIMIT 5");


// Get recent activity for admin
$recentActivity = [];
if (isAdmin()) {
    $recentActivity = fetchAll($conn, "SELECT al.*, u.email FROM activity_logs al LEFT JOIN users u ON al.user_id = u.id WHERE al.action != 'send_message' ORDER BY al.created_at DESC LIMIT 10");
}

include 'includes/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <!-- Sidebar -->
        <?php include 'includes/sidebar.php'; ?>
        
        <!-- Main Content -->
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2"><i class="fas fa-home text-success"></i> Dashboard</h1>
                <div class="btn-toolbar mb-2 mb-md-0">
                    <div class="btn-group me-2">
                        <button type="button" class="btn btn-sm btn-outline-secondary">
                            <i class="fas fa-calendar"></i> Today
                        </button>
                    </div>
                </div>
            </div>
            
            <!-- Statistics Cards -->
            <div class="row mb-4">
                <?php if (isAdmin()): ?>
                <!-- Admin Cards -->
                <div class="col-xl-4 col-md-6 mb-4">
                    <div class="card text-white" style="background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%); box-shadow: 0 8px 20px rgba(34, 197, 94, 0.3);">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="card-title text-white mb-0">Total Alumni</h6>
                                    <h2 class="display-6 mt-2"><?= number_format($stats['total_alumni']) ?></h2>
                                </div>
                                <div>
                                    <i class="fas fa-user-graduate fa-3x opacity-50"></i>
                                </div>
                            </div>
                        </div>
                        <div class="card-footer border-0" style="background: rgba(22, 163, 74, 0.8);">
                            <a href="alumni/" class="text-white text-decoration-none small">
                                View directory <i class="fas fa-arrow-right"></i>
                            </a>
                        </div>
                    </div>
                </div>
                
                <div class="col-xl-4 col-md-6 mb-4">
                    <div class="card text-white" style="background: linear-gradient(135deg, #16a34a 0%, #15803d 100%); box-shadow: 0 8px 20px rgba(22, 163, 74, 0.3);">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="card-title text-white mb-0">Active Users</h6>
                                    <h2 class="display-6 mt-2"><?= number_format($stats['total_users']) ?></h2>
                                </div>
                                <div>
                                    <i class="fas fa-users fa-3x opacity-50"></i>
                                </div>
                            </div>
                        </div>
                        <div class="card-footer border-0" style="background: rgba(21, 128, 61, 0.8);">
                            <a href="admin/users.php" class="text-white text-decoration-none small">
                                Manage users <i class="fas fa-arrow-right"></i>
                            </a>
                        </div>
                    </div>
                </div>
                
                <div class="col-xl-4 col-md-6 mb-4">
                    <div class="card text-white" style="background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); box-shadow: 0 8px 20px rgba(245, 158, 11, 0.3);">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="card-title text-white mb-0">Pending Approvals</h6>
                                    <h2 class="display-6 mt-2"><?= number_format($stats['pending_users']) ?></h2>
                                </div>
                                <div>
                                    <i class="fas fa-user-clock fa-3x opacity-50"></i>
                                </div>
                            </div>
                        </div>
                        <div class="card-footer border-0" style="background: rgba(217, 119, 6, 0.8);">
                            <a href="admin/users.php?status=pending" class="text-white text-decoration-none small">
                                Review users <i class="fas fa-arrow-right"></i>
                            </a>
                        </div>
                    </div>
                </div>
                
                <?php elseif (isAlumni()): ?>
                <!-- Alumni Cards -->
                <div class="col-xl-4 col-md-6 mb-4">
                    <div class="card text-white clickable-card" style="background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%); box-shadow: 0 8px 20px rgba(34, 197, 94, 0.3); cursor: pointer; transition: transform 0.2s, box-shadow 0.2s;" 
                         onclick="window.location.href='classmates.php'" 
                         onmouseover="this.style.transform='translateY(-5px)'; this.style.boxShadow='0 12px 28px rgba(34, 197, 94, 0.4)';" 
                         onmouseout="this.style.transform='translateY(0)'; this.style.boxShadow='0 8px 20px rgba(34, 197, 94, 0.3)';">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="card-title text-white mb-0">My Batchmates</h6>
                                    <h2 class="display-6 mt-2"><?= number_format($stats['classmates']) ?></h2>
                                </div>
                                <div>
                                    <i class="fas fa-user-graduate fa-3x opacity-50"></i>
                                </div>
                            </div>
                        </div>
                        <div class="card-footer border-0" style="background: rgba(22, 163, 74, 0.8);">
                            <span class="text-white text-decoration-none small">
                                <?php if ($stats['user_batch_year']): ?>
                                    Class of <?= $stats['user_batch_year'] ?> <i class="fas fa-arrow-right"></i>
                                <?php else: ?>
                                    View batchmates <i class="fas fa-arrow-right"></i>
                                <?php endif; ?>
                            </span>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
            
            <!-- Announcements and Users Online -->
            <div class="row">
                <div class="col-md-6 mb-4">
                    <div class="card h-100">
                        <div class="card-header bg-white d-flex justify-content-between align-items-center">
                            <h5 class="mb-0"><i class="fas fa-bullhorn text-primary"></i> Recent Announcements</h5>
                            <a href="announcements.php" class="btn btn-sm btn-outline-primary">View All</a>
                        </div>
                        <div class="card-body">
                            <?php if (empty($announcements)): ?>
                                <p class="text-muted">No announcements at this time.</p>
                            <?php else: ?>
                                <?php foreach ($announcements as $announcement): ?>
                                    <div class="mb-3 pb-3 border-bottom announcement-item" style="cursor: pointer;" 
                                         onclick="showAnnouncementModal(<?= htmlspecialchars(json_encode($announcement), ENT_QUOTES, 'UTF-8') ?>)">
                                        <div class="d-flex justify-content-between">
                                            <h6 class="mb-1"><?= htmlspecialchars($announcement['title']) ?></h6>
                                            <span class="badge bg-<?= $announcement['priority'] === 'urgent' ? 'danger' : ($announcement['priority'] === 'high' ? 'warning' : 'secondary') ?>">
                                                <?= ucfirst($announcement['priority']) ?>
                                            </span>
                                        </div>
                                        <p class="text-muted small mb-1"><?= substr(strip_tags($announcement['content']), 0, 120) ?>...</p>
                                        <div class="d-flex justify-content-between align-items-center">
                                            <small class="text-muted">
                                                <i class="fas fa-clock"></i> <?= date('M d, Y', strtotime($announcement['published_at'])) ?>
                                            </small>
                                            <span class="badge bg-light text-dark"><?= $announcement['category'] ?></span>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-6 mb-4">
                    <div class="card h-100">
                        <div class="card-header bg-white d-flex justify-content-between align-items-center">
                            <h5 class="mb-0"><i class="fas fa-circle text-success"></i> Users Online Now</h5>
                            <span class="badge bg-success online-count">0</span>
                        </div>
                        <div class="card-body p-0" id="online-users-widget">
                            <div class="online-users-list">
                                <div class="text-muted small p-3 text-center">Loading...</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <?php if (isAdmin() && !empty($recentActivity)): ?>
            <!-- Recent Activity (Admin Only) -->
            <div class="row">
                <div class="col-12 mb-4">
                    <div class="card">
                        <div class="card-header bg-white">
                            <h5 class="mb-0"><i class="fas fa-history text-info"></i> Recent Activity</h5>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead class="table-light">
                                        <tr>
                                            <th style="width: 40%;">User</th>
                                            <th style="width: 30%;">Action</th>
                                            <th style="width: 30%;">Time</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($recentActivity as $activity): ?>
                                            <tr>
                                                <td class="align-middle"><?= htmlspecialchars($activity['email'] ?? 'System') ?></td>
                                                <td class="align-middle">
                                                    <span class="badge bg-secondary px-3 py-2">
                                                        <?= ucfirst(str_replace('_', ' ', htmlspecialchars($activity['action']))) ?>
                                                    </span>
                                                </td>
                                                <td class="align-middle">
                                                    <small class="text-muted"><?= date('M d, Y h:i A', strtotime($activity['created_at'])) ?></small>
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
            <?php endif; ?>
        </main>
    </div>
</div>

<!-- Announcement Modal -->
<div class="modal fade" id="announcementModal" tabindex="-1" aria-labelledby="announcementModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <div class="w-100">
                    <div class="d-flex justify-content-between align-items-start">
                        <h5 class="modal-title" id="announcementModalLabel"></h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="mt-2">
                        <span id="announcementPriority" class="badge"></span>
                        <span id="announcementCategory" class="badge bg-light text-dark ms-2"></span>
                    </div>
                </div>
            </div>
            <div class="modal-body">
                <div id="announcementContent"></div>
                <hr>
                <small class="text-muted">
                    <i class="fas fa-clock"></i> Published on <span id="announcementDate"></span>
                </small>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<style>
.announcement-item:hover {
    background-color: #f0fdf4;
    border-radius: 8px;
    padding: 8px;
    margin-left: -8px;
    margin-right: -8px;
    transition: all 0.2s ease;
}
</style>

<script>
function showAnnouncementModal(announcement) {
    // Set title
    document.getElementById('announcementModalLabel').textContent = announcement.title;
    
    // Set priority badge
    const priorityBadge = document.getElementById('announcementPriority');
    priorityBadge.textContent = announcement.priority.charAt(0).toUpperCase() + announcement.priority.slice(1);
    priorityBadge.className = 'badge bg-' + 
        (announcement.priority === 'urgent' ? 'danger' : 
         announcement.priority === 'high' ? 'warning' : 'secondary');
    
    // Set category
    document.getElementById('announcementCategory').textContent = announcement.category;
    
    // Set content
    document.getElementById('announcementContent').innerHTML = announcement.content;
    
    // Set date
    const date = new Date(announcement.published_at);
    const options = { year: 'numeric', month: 'long', day: 'numeric', hour: '2-digit', minute: '2-digit' };
    document.getElementById('announcementDate').textContent = date.toLocaleDateString('en-US', options);
    
    // Show modal
    const modal = new bootstrap.Modal(document.getElementById('announcementModal'));
    modal.show();
}
</script>

<?php include 'includes/footer.php'; ?>
