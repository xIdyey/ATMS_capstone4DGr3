<?php
/**
 * Online Status Management
 * Alumni Tracking Management System (ATMS)
 * 
 * Handles user presence tracking and online/offline status
 */

/**
 * Update user activity timestamp
 * Call this on every page load for logged-in users
 */
function updateUserActivity($conn, $user_id) {
    if (!$user_id) return false;
    
    try {
        $session_id = session_id();
        $ip_address = '';
        $user_agent = '';
        
        // Update the users table to preserve last activity permanently
        $update_user_sql = "UPDATE users SET last_activity = NOW() WHERE id = ?";
        executeQuery($conn, $update_user_sql, "i", [$user_id]);
        
        // Check if session exists
        $existing = fetchOne($conn, 
            "SELECT id FROM user_sessions WHERE user_id = ? AND session_id = ?", 
            "is", 
            [$user_id, $session_id]
        );
        
        if ($existing) {
            // Update existing session
            $sql = "UPDATE user_sessions 
                    SET last_activity = NOW(), ip_address = ?, user_agent = ? 
                    WHERE user_id = ? AND session_id = ?";
            executeQuery($conn, $sql, "ssis", [$ip_address, $user_agent, $user_id, $session_id]);
        } else {
            // Create new session
            $sql = "INSERT INTO user_sessions (user_id, session_id, ip_address, user_agent, last_activity) 
                    VALUES (?, ?, ?, ?, NOW())";
            executeQuery($conn, $sql, "isss", [$user_id, $session_id, $ip_address, $user_agent]);
        }
        
        // Cleanup old sessions periodically (1% chance on each call)
        if (rand(1, 100) === 1) {
            cleanupInactiveSessions($conn);
        }
        
        return true;
    } catch (Exception $e) {
        // Log error but don't crash the system
        error_log("updateUserActivity error: " . $e->getMessage());
        return false;
    }
}

/**
 * Check if a specific user is online
 * Returns boolean
 */
function isUserOnline($conn, $user_id, $timeout_minutes = 5) {
    if (!$user_id) return false;
    
    $sql = "SELECT COUNT(*) as count FROM user_sessions 
            WHERE user_id = ? 
            AND last_activity >= DATE_SUB(NOW(), INTERVAL ? MINUTE)";
    
    $result = fetchOne($conn, $sql, "ii", [$user_id, $timeout_minutes]);
    
    return ($result['count'] ?? 0) > 0;
}

/**
 * Get user's online status with last activity
 * Returns array with 'is_online' and 'last_activity'
 */
function getUserOnlineStatus($conn, $user_id, $timeout_minutes = 5) {
    if (!$user_id) {
        return ['is_online' => false, 'last_activity' => null];
    }
    
    // Try to get from user_sessions first, fallback to users.last_activity
    $sql = "SELECT COALESCE(
                (SELECT last_activity FROM user_sessions WHERE user_id = ? ORDER BY last_activity DESC LIMIT 1),
                (SELECT last_activity FROM users WHERE id = ?)
            ) as last_activity";
    
    $result = fetchOne($conn, $sql, "ii", [$user_id, $user_id]);
    
    if (!$result || !$result['last_activity']) {
        return ['is_online' => false, 'last_activity' => null];
    }
    
    $last_activity = strtotime($result['last_activity']);
    $timeout_seconds = $timeout_minutes * 60;
    $is_online = (time() - $last_activity) <= $timeout_seconds;
    
    return [
        'is_online' => $is_online,
        'last_activity' => $result['last_activity']
    ];
}

/**
 * Get list of all currently online users
 * Returns array of user data
 * For non-admin users, only shows classmates (same batch year) and admins
 */
function getOnlineUsers($conn, $timeout_minutes = 5, $current_user_id = null) {
    // If no user ID provided, use the current logged-in user
    if ($current_user_id === null && function_exists('getUserId')) {
        $current_user_id = getUserId();
    }
    
    // Check if current user is admin
    $is_admin = function_exists('isAdmin') && isAdmin();
    
    $sql = "SELECT DISTINCT
                u.id,
                u.email,
                u.role,
                ap.first_name,
                ap.last_name,
                ap.photo,
                ap.batch_year,
                ap.current_position,
                ap.current_company,
                COALESCE(us.last_activity, u.last_activity) as last_activity
            FROM user_sessions us
            INNER JOIN users u ON us.user_id = u.id
            LEFT JOIN alumni_profiles ap ON u.id = ap.user_id
            WHERE us.last_activity >= DATE_SUB(NOW(), INTERVAL ? MINUTE)
            AND u.status = 'active'
            AND u.id != ?";
    
    $params = [$timeout_minutes, $current_user_id];
    $types = "ii";
    
    // If not admin, filter to only show classmates and admins
    if (!$is_admin && $current_user_id) {
        // Get current user's batch year
        $user_profile = fetchOne($conn, "SELECT batch_year FROM alumni_profiles WHERE user_id = ?", "i", [$current_user_id]);
        
        if ($user_profile && isset($user_profile['batch_year'])) {
            $sql .= " AND (u.role = 'admin' OR ap.batch_year = ?)";
            $params[] = $user_profile['batch_year'];
            $types .= "i";
        } else {
            // If no batch year found, only show admins
            $sql .= " AND u.role = 'admin'";
        }
    }
    
    $sql .= " GROUP BY u.id ORDER BY us.last_activity DESC";
    
    return fetchAll($conn, $sql, $types, $params);
}

/**
 * Get count of online users
 * For non-admin users, only counts classmates (same batch year) and admins
 */
function getOnlineUserCount($conn, $timeout_minutes = 5, $current_user_id = null) {
    // If no user ID provided, use the current logged-in user
    if ($current_user_id === null && function_exists('getUserId')) {
        $current_user_id = getUserId();
    }
    
    // Check if current user is admin
    $is_admin = function_exists('isAdmin') && isAdmin();
    
    $sql = "SELECT COUNT(DISTINCT us.user_id) as count 
            FROM user_sessions us
            INNER JOIN users u ON us.user_id = u.id
            LEFT JOIN alumni_profiles ap ON u.id = ap.user_id
            WHERE us.last_activity >= DATE_SUB(NOW(), INTERVAL ? MINUTE)
            AND u.id != ?";
    
    $params = [$timeout_minutes, $current_user_id];
    $types = "ii";
    
    // If not admin, filter to only count classmates and admins
    if (!$is_admin && $current_user_id) {
        // Get current user's batch year
        $user_profile = fetchOne($conn, "SELECT batch_year FROM alumni_profiles WHERE user_id = ?", "i", [$current_user_id]);
        
        if ($user_profile && isset($user_profile['batch_year'])) {
            $sql .= " AND (u.role = 'admin' OR ap.batch_year = ?)";
            $params[] = $user_profile['batch_year'];
            $types .= "i";
        } else {
            // If no batch year found, only count admins
            $sql .= " AND u.role = 'admin'";
        }
    }
    
    $result = fetchOne($conn, $sql, $types, $params);
    return $result['count'] ?? 0;
}

/**
 * Get online status for multiple users
 * Optimized for bulk checking
 * Returns associative array [user_id => is_online]
 */
function getMultipleUsersOnlineStatus($conn, $user_ids, $timeout_minutes = 5) {
    if (empty($user_ids)) return [];
    
    // Build placeholders for IN clause
    $placeholders = str_repeat('?,', count($user_ids) - 1) . '?';
    $params = array_merge($user_ids, [$timeout_minutes]);
    $types = str_repeat('i', count($user_ids)) . 'i';
    
    $sql = "SELECT DISTINCT user_id 
            FROM user_sessions 
            WHERE user_id IN ($placeholders) 
            AND last_activity >= DATE_SUB(NOW(), INTERVAL ? MINUTE)";
    
    $online_users = fetchAll($conn, $sql, $types, $params);
    
    // Create result array with all users set to false by default
    $result = array_fill_keys($user_ids, false);
    
    // Mark online users as true
    foreach ($online_users as $user) {
        $result[$user['user_id']] = true;
    }
    
    return $result;
}

/**
 * Remove inactive sessions
 * Call periodically to clean up old sessions
 */
function cleanupInactiveSessions($conn, $timeout_minutes = 5) {
    $sql = "DELETE FROM user_sessions 
            WHERE last_activity < DATE_SUB(NOW(), INTERVAL ? MINUTE)";
    
    return executeQuery($conn, $sql, "i", [$timeout_minutes]);
}

/**
 * Remove all sessions for a specific user
 * Useful for logout
 */
function removeUserSessions($conn, $user_id) {
    if (!$user_id) return false;
    
    $sql = "DELETE FROM user_sessions WHERE user_id = ?";
    return executeQuery($conn, $sql, "i", [$user_id]);
}

/**
 * Remove current session
 */
function removeCurrentSession($conn, $user_id) {
    if (!$user_id) return false;
    
    $session_id = session_id();
    $sql = "DELETE FROM user_sessions WHERE user_id = ? AND session_id = ?";
    return executeQuery($conn, $sql, "is", [$user_id, $session_id]);
}

/**
 * Get online status HTML badge
 * Returns HTML span with appropriate styling
 */
function getOnlineStatusBadge($is_online, $classes = '') {
    $status_class = $is_online ? 'online' : 'offline';
    $status_color = $is_online ? 'success' : 'secondary';
    $status_text = $is_online ? 'Online' : 'Offline';
    
    return "<span class='badge bg-{$status_color} {$classes} status-{$status_class}'>{$status_text}</span>";
}

/**
 * Get online status dot indicator
 * Returns HTML for a colored dot
 */
function getOnlineStatusDot($is_online, $size = 'sm') {
    $color = $is_online ? 'success' : 'secondary';
    $title = $is_online ? 'Online' : 'Offline';
    
    return "<span class='status-dot status-dot-{$size} bg-{$color}' title='{$title}'></span>";
}

/**
 * Get relative time string
 * Converts timestamp to "5 minutes ago" format
 * Now properly handles timezone (Philippines +08:00)
 */
if (!function_exists('getRelativeTime')) {
    function getRelativeTime($timestamp) {
        if (!$timestamp) return 'Never';
        
        // Convert database timestamp to Unix timestamp
        // The timestamp from database is already in server timezone (+08:00)
        $time = is_numeric($timestamp) ? $timestamp : strtotime($timestamp);
        
        if (!$time) return 'Never';
        
        // Get current time in the same timezone
        $now = time();
        $diff = $now - $time;
        
        // If difference is negative (future time due to timezone issues), show "Just now"
        if ($diff < 0) {
            return 'Active now';
        }
        
        if ($diff < 60) {
            return 'Active now';
        } elseif ($diff < 300) { // Less than 5 minutes
            $mins = floor($diff / 60);
            return $mins . ' minute' . ($mins > 1 ? 's' : '') . ' ago';
        } elseif ($diff < 3600) {
            $mins = floor($diff / 60);
            return $mins . ' minutes ago';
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
?>
