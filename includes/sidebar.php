<?php
/**
 * Sidebar Navigation Component
 * Alumni Tracking Management System (ATMS)
 * 
 * This sidebar provides role-based navigation for the ATMS application.
 * 
 * Structure:
 * - Dashboard (all users)
 * - ADMINISTRATION PANEL (admin only): User Management, Courses, Reports, Activity Logs
 * - MY PROFILE (alumni only): View Profile, My Blog Posts
 * - COMMUNITY (all users): Alumni Directory, Announcements, Blogs, Messages, Online Users
 * 
 * Features:
 * - Real-time unread message count badge
 * - Real-time online user count badge
 * - Role-based menu rendering (Admin vs Alumni)
 * - Responsive design for mobile devices
 * - Green-themed styling matching BPC branding
 * 
 * @version 2.2
 * @date 2025-12-13
 * @improvements Added defensive role checking to prevent menu confusion
 */

// Verify user session and role consistency
if (!isLoggedIn()) {
    header('Location: ' . baseUrl('login.php'));
    exit();
}

// Log role for debugging (only in development)
if (defined('APP_ENV') && APP_ENV === 'development') {
    error_log('Sidebar rendering for user: ' . getUserId() . ' with role: ' . getUserRole());
}

// Get online user count for sidebar badge
if (!isset($sidebar_online_count)) {
    // Load online_status.php if not already loaded
    if (!function_exists('getOnlineUserCount')) {
        $online_status_path = __DIR__ . '/online_status.php';
        if (file_exists($online_status_path)) {
            require_once $online_status_path;
        }
    }
    
    // Get count from database
    if (function_exists('getOnlineUserCount') && isset($conn)) {
        $sidebar_online_count = getOnlineUserCount($conn, 5);
    } else {
        $sidebar_online_count = 0;
    }
}

// Helper function to check if current page matches the link
function isActivePage($url) {
    // Get current page URI and remove query string
    $current = strtok($_SERVER['REQUEST_URI'], '?');
    
    // Normalize both URLs (remove trailing slashes)
    $url = rtrim($url, '/');
    $current = rtrim($current, '/');
    
    // Exact match
    if ($current === $url) {
        return true;
    }
    
    // Special case for root/dashboard
    if ($url === BASE_PATH || $url === BASE_PATH . '/dashboard.php') {
        return ($current === BASE_PATH || 
                $current === BASE_PATH . '/index.php' || 
                $current === BASE_PATH . '/dashboard.php');
    }
    
    // Handle directory URLs with index.php
    // Example: /casptone-atms/alumni/ should match /casptone-atms/alumni/index.php
    if ($current === $url . '/index.php') {
        return true;
    }
    
    return false;
}
?>
<nav id="sidebarMenu" class="col-md-3 col-lg-2 d-md-block sidebar collapse" style="background: linear-gradient(180deg, #f0fdf4 0%, #dcfce7 100%); border-right: 2px solid #a7f3d0;">
    <div class="position-sticky pt-3">
        <ul class="nav flex-column">
            <li class="nav-item">
                <a class="nav-link <?= isActivePage(BASE_PATH . '/') || isActivePage(BASE_PATH . '/dashboard.php') ? 'active' : '' ?>" href="<?= baseUrl('dashboard.php') ?>">
                    <i class="fas fa-home text-success"></i> Dashboard
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= isActivePage(BASE_PATH . '/settings.php') ? 'active' : '' ?>" href="<?= baseUrl('settings.php') ?>">
                    <i class="fas fa-cog text-success"></i> Settings
                </a>
            </li>
            
            <?php if (isAdmin() && !isAlumni()): ?>
            <!-- Admin Menu -->
            <li class="nav-item">
                <h6 class="sidebar-heading d-flex justify-content-between align-items-center px-3 mt-4 mb-1 text-muted">
                    <span>ADMINISTRATION PANEL</span>
                </h6>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= isActivePage(BASE_PATH . '/admin/users.php') ? 'active' : '' ?>" href="<?= baseUrl('admin/users.php') ?>">
                    <i class="fas fa-users-cog text-success"></i> User Management
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= isActivePage(BASE_PATH . '/admin/courses.php') ? 'active' : '' ?>" href="<?= baseUrl('admin/courses.php') ?>">
                    <i class="fas fa-book text-success"></i> Courses
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= isActivePage(BASE_PATH . '/admin/import-students.php') ? 'active' : '' ?>" href="<?= baseUrl('admin/import-students.php') ?>">
                    <i class="fas fa-user-check text-success"></i> Alumni Verification
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= isActivePage(BASE_PATH . '/admin/import-alumni-emails.php') ? 'active' : '' ?>" href="<?= baseUrl('admin/import-alumni-emails.php') ?>">
                    <i class="fas fa-envelope-open-text text-success"></i> Invite Alumni via Email
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= isActivePage(BASE_PATH . '/admin/reports.php') ? 'active' : '' ?>" href="<?= baseUrl('admin/reports.php') ?>">
                    <i class="fas fa-chart-bar text-success"></i> Reports
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= isActivePage(BASE_PATH . '/admin/logs.php') ? 'active' : '' ?>" href="<?= baseUrl('admin/logs.php') ?>">
                    <i class="fas fa-history text-success"></i> Activity Logs
                </a>
            </li>
            <?php endif; ?>
            
            <?php if (isAlumni() && !isAdmin()): ?>
            <!-- Alumni Profile Menu -->
            <li class="nav-item">
                <h6 class="sidebar-heading d-flex justify-content-between align-items-center px-3 mt-4 mb-1 text-muted">
                    <span>MY PROFILE</span>
                </h6>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= isActivePage(BASE_PATH . '/profile.php') ? 'active' : '' ?>" href="<?= baseUrl('profile.php') ?>">
                    <i class="fas fa-user-circle text-success"></i> View Profile
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= isActivePage(BASE_PATH . '/classmates.php') ? 'active' : '' ?>" href="<?= baseUrl('classmates.php') ?>">
                    <i class="fas fa-user-friends text-success"></i> My Batchmates
                </a>
            </li>
            <?php endif; ?>
            
            <!-- Community Menu (for all users) -->
            <li class="nav-item">
                <h6 class="sidebar-heading d-flex justify-content-between align-items-center px-3 mt-4 mb-1 text-muted">
                    <span>COMMUNITY</span>
                </h6>
            </li>
            <?php if (isAdmin() && !isAlumni()): ?>
            <li class="nav-item">
                <a class="nav-link <?= isActivePage(BASE_PATH . '/alumni/') || isActivePage(BASE_PATH . '/alumni/index.php') ? 'active' : '' ?>" href="<?= baseUrl('alumni/') ?>">
                    <i class="fas fa-user-graduate text-success"></i> Alumni Directory
                </a>
            </li>
            <?php endif; ?>
            <li class="nav-item">
                <a class="nav-link <?= isActivePage(BASE_PATH . '/announcements.php') ? 'active' : '' ?>" href="<?= baseUrl('announcements.php') ?>">
                    <i class="fas fa-bullhorn text-success"></i> Announcements
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= isActivePage(BASE_PATH . '/messages.php') ? 'active' : '' ?>" href="<?= baseUrl('messages.php') ?>">
                    <i class="fas fa-envelope text-success"></i> Messages
                    <span class="badge bg-danger ms-2 d-none" id="messages-unread-badge">0</span>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= isActivePage(BASE_PATH . '/online-users.php') ? 'active' : '' ?>" href="<?= baseUrl('online-users.php') ?>">
                    <i class="fas fa-circle text-success"></i> Online Users
                    <span class="badge bg-success ms-2 online-users-count"><?= $sidebar_online_count ?></span>
                </a>
            </li>
        </ul>
    </div>
<script>
(function(){
    // Fix sidebar active state - ensure only ONE nav-link is active
    const currentPath = window.location.pathname;
    const sidebarLinks = document.querySelectorAll('#sidebarMenu .nav-link');
    
    function normalizePath(path) {
        if (!path) return '';
        return path.replace(/\/+$/, '') || '/';
    }
    
    // Remove all active classes first
    sidebarLinks.forEach(link => link.classList.remove('active'));
    
    // Find the best matching link
    let bestMatch = null;
    let bestMatchLength = 0;
    
    sidebarLinks.forEach(link => {
        const href = link.getAttribute('href');
        if (!href) return;
        
        // Normalize paths and safely handle relative/absolute URLs
        let currentNormalized = normalizePath(currentPath);
        let linkPath = '';
        
        try {
            linkPath = normalizePath(new URL(href, window.location.origin).pathname);
        } catch (e) {
            linkPath = normalizePath(href);
        }
        
        // Exact match
        if (linkPath === currentNormalized) {
            if (linkPath.length > bestMatchLength) {
                bestMatch = link;
                bestMatchLength = linkPath.length;
            }
        }
        // Check if current path is in the directory
        else if (currentNormalized.startsWith(linkPath + '/')) {
            if (linkPath.length > bestMatchLength) {
                bestMatch = link;
                bestMatchLength = linkPath.length;
            }
        }
    });
    
    // Apply active class to best match
    if (bestMatch) {
        bestMatch.classList.add('active');
    } else {
        // Default to dashboard if no match
        const dashboardLink = document.querySelector('#sidebarMenu .nav-link[href="<?= baseUrl('dashboard.php') ?>"]');
        if (dashboardLink && (currentPath === '<?= BASE_PATH ?>/' || currentPath === '<?= BASE_PATH ?>/dashboard.php')) {
            dashboardLink.classList.add('active');
        }
    }
    
    // Immediate visual feedback on click
    sidebarLinks.forEach(link => {
        link.addEventListener('click', () => {
            sidebarLinks.forEach(item => item.classList.remove('clicked'));
            link.classList.add('clicked');
        });
    });
    
    // Message badge handling
    const badge = document.getElementById('messages-unread-badge');
    
    function updateBadge(count){
        if (!badge) return;
        if (count > 0){
            badge.textContent = count;
            badge.classList.remove('d-none');
        } else {
            badge.classList.add('d-none');
        }
    }

    async function fetchUnread(){
        try {
            const res = await fetch('<?= baseUrl('ajax/check_new_messages.php') ?>', { credentials: 'same-origin' });
            if (!res.ok) return;
            const data = await res.json();
            if (data && data.success){
                updateBadge(Number(data.unread_count||0));
            }
        } catch(e){ /* noop */ }
    }

    // initial + poll every 20s
    fetchUnread();
    setInterval(fetchUnread, 20000);
})();
</script>
</nav>
