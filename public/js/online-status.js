/**
 * Online Status Tracking
 * Alumni Tracking Management System (ATMS)
 * 
 * Handles real-time online/offline status updates
 */

(function() {
    'use strict';
    
    // Configuration
    const CONFIG = {
        activityUpdateInterval: 120000, // 2 minutes
        onlineUsersUpdateInterval: 60000, // 1 minute
        csrfToken: document.querySelector('meta[name="csrf-token"]')?.content || ''
    };
    
    // State
    let activityTimer = null;
    let onlineUsersTimer = null;
    let isActive = true;
    
    /**
     * Initialize online status tracking
     */
    function init() {
        // Update activity immediately
        updateUserActivity();
        
        // Start periodic activity updates
        startActivityHeartbeat();
        
        // Update online users list if element exists
        if (document.getElementById('online-users-widget')) {
            updateOnlineUsersList();
            startOnlineUsersUpdates();
        }
        
        // Track user activity (mouse movement, keyboard)
        trackUserActivity();
        
        // Handle page visibility changes
        handleVisibilityChange();
    }
    
    /**
     * Update user activity timestamp
     */
    function updateUserActivity() {
        if (!isActive) return;
        
        const basePath = window.APP_CONFIG?.basePath || '';
        fetch(basePath + '/ajax/update_activity.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: `csrf_token=${encodeURIComponent(CONFIG.csrfToken)}`
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                console.debug('Activity updated');
            }
        })
        .catch(error => {
            console.error('Failed to update activity:', error);
        });
    }
    
    /**
     * Start periodic activity heartbeat
     */
    function startActivityHeartbeat() {
        if (activityTimer) clearInterval(activityTimer);
        
        activityTimer = setInterval(() => {
            updateUserActivity();
        }, CONFIG.activityUpdateInterval);
    }
    
    /**
     * Stop activity heartbeat
     */
    function stopActivityHeartbeat() {
        if (activityTimer) {
            clearInterval(activityTimer);
            activityTimer = null;
        }
    }
    
    /**
     * Update online users list
     */
    function updateOnlineUsersList() {
        const basePath = window.APP_CONFIG?.basePath || '';
        fetch(basePath + '/ajax/get_online_users.php')
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    renderOnlineUsers(data.users, data.count);
                    updateOnlineStatusIndicators(data.users);
                }
            })
            .catch(error => {
                console.error('Failed to fetch online users:', error);
            });
    }
    
    /**
     * Start periodic online users updates
     */
    function startOnlineUsersUpdates() {
        if (onlineUsersTimer) clearInterval(onlineUsersTimer);
        
        onlineUsersTimer = setInterval(() => {
            updateOnlineUsersList();
        }, CONFIG.onlineUsersUpdateInterval);
    }
    
    /**
     * Stop online users updates
     */
    function stopOnlineUsersUpdates() {
        if (onlineUsersTimer) {
            clearInterval(onlineUsersTimer);
            onlineUsersTimer = null;
        }
    }
    
    /**
     * Render online users in the widget
     */
    function renderOnlineUsers(users, count) {
        const widget = document.getElementById('online-users-widget');
        
        // Update sidebar badge count
        const sidebarBadge = document.querySelector('.online-users-count');
        if (sidebarBadge) {
            sidebarBadge.textContent = count;
        }
        
        if (!widget) return;
        
        const countElement = widget.querySelector('.online-count');
        if (countElement) {
            countElement.textContent = count;
        }
        
        const listElement = widget.querySelector('.online-users-list');
        if (!listElement) return;
        
        if (users.length === 0) {
            listElement.innerHTML = '<div class="text-muted small p-3 text-center">No users online</div>';
            return;
        }
        
        const basePath = window.APP_CONFIG?.basePath || '';
        let html = '';
        users.slice(0, 10).forEach(user => {
            const photoUrl = user.photo ? `${basePath}/uploads/${user.photo}` : `${basePath}/public/images/default-avatar.svg`;
            html += `
                <div class="online-user-item d-flex align-items-center p-2 border-bottom">
                    <div class="avatar avatar-32 me-2">
                        <img src="${photoUrl}" alt="${user.name}" class="avatar-img" 
                             onerror="this.src='${basePath}/public/images/default-avatar.svg';">
                        <span class="status-dot status-dot-sm bg-success"></span>
                    </div>
                    <div class="flex-grow-1 min-width-0">
                        <div class="fw-semibold text-truncate small">${escapeHtml(user.name)}</div>
                        <div class="text-muted small">${user.role}</div>
                    </div>
                    <small class="text-muted">${user.relative_time}</small>
                </div>
            `;
        });
        
        if (users.length > 10) {
            html += `<div class="text-center p-2 small text-muted">And ${users.length - 10} more...</div>`;
        }
        
        listElement.innerHTML = html;
    }
    
    /**
     * Update online status indicators throughout the page
     */
    function updateOnlineStatusIndicators(users) {
        // Create a set of online user IDs for quick lookup
        const onlineUserIds = new Set(users.map(u => u.id.toString()));
        
        // Update all status indicators
        document.querySelectorAll('[data-user-id]').forEach(element => {
            const userId = element.getAttribute('data-user-id');
            const isOnline = onlineUserIds.has(userId);
            
            const statusDot = element.querySelector('.status-dot');
            if (statusDot) {
                statusDot.classList.remove('bg-success', 'bg-secondary');
                statusDot.classList.add(isOnline ? 'bg-success' : 'bg-secondary');
                statusDot.title = isOnline ? 'Online' : 'Offline';
            }
            
            const statusBadge = element.querySelector('.status-badge');
            if (statusBadge) {
                statusBadge.classList.remove('bg-success', 'bg-secondary');
                statusBadge.classList.add(isOnline ? 'bg-success' : 'bg-secondary');
                statusBadge.textContent = isOnline ? 'Online' : 'Offline';
            }
        });
    }
    
    /**
     * Track user activity for accurate presence
     */
    function trackUserActivity() {
        let activityTimeout = null;
        
        const resetActivityTimeout = () => {
            isActive = true;
            if (activityTimeout) clearTimeout(activityTimeout);
            
            // Consider user inactive after 5 minutes without activity
            activityTimeout = setTimeout(() => {
                isActive = false;
            }, 300000);
        };
        
        // Track various user activities
        ['mousedown', 'keydown', 'scroll', 'touchstart'].forEach(event => {
            document.addEventListener(event, resetActivityTimeout, { passive: true });
        });
        
        resetActivityTimeout();
    }
    
    /**
     * Handle page visibility changes
     */
    function handleVisibilityChange() {
        document.addEventListener('visibilitychange', () => {
            if (document.hidden) {
                // Page is hidden, stop updates
                stopActivityHeartbeat();
                stopOnlineUsersUpdates();
            } else {
                // Page is visible again, resume updates
                updateUserActivity();
                startActivityHeartbeat();
                
                if (document.getElementById('online-users-widget')) {
                    updateOnlineUsersList();
                    startOnlineUsersUpdates();
                }
            }
        });
    }
    
    /**
     * Escape HTML to prevent XSS
     */
    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }
    
    /**
     * Public API
     */
    window.OnlineStatus = {
        init: init,
        update: updateUserActivity,
        refresh: updateOnlineUsersList
    };
    
    // Auto-initialize when DOM is ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
    
})();
