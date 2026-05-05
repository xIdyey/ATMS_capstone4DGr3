/**
 * Messaging System
 * Alumni Tracking Management System (ATMS)
 * 
 * Handles real-time message notifications and messaging UI
 */

(function() {
    'use strict';
    
    // Configuration
    const CONFIG = {
        messageCheckInterval: 30000, // 30 seconds
        csrfToken: document.querySelector('meta[name="csrf-token"]')?.content || ''
    };
    
    // State
    let messageTimer = null;
    let lastUnreadCount = 0;
    let notificationSound = null;
    
    /**
     * Initialize messaging system
     */
    function init() {
        // Check for new messages immediately
        checkNewMessages();
        
        // Start periodic message checking
        startMessagePolling();
        
        // Initialize notification sound
        initNotificationSound();
        
        // Handle page visibility changes
        handleVisibilityChange();
        
        // Initialize message UI enhancements if on messages page
        if (document.getElementById('messages-page')) {
            initMessagingUI();
            initMarkAllRead();
        }
    }
    
    /**
     * Check for new messages
     */
    function checkNewMessages() {
        const basePath = window.APP_CONFIG?.basePath || '';
        fetch(basePath + '/ajax/check_new_messages.php')
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    updateUnreadCount(data.unread_count);
                    
                    // Show notification if new messages arrived
                    if (data.unread_count > lastUnreadCount && lastUnreadCount > 0) {
                        showNewMessageNotification(data.latest_messages[0]);
                    }
                    
                    lastUnreadCount = data.unread_count;
                }
            })
            .catch(error => {
                console.error('Failed to check messages:', error);
            });
    }
    
    /**
     * Start periodic message polling
     */
    function startMessagePolling() {
        if (messageTimer) clearInterval(messageTimer);
        
        messageTimer = setInterval(() => {
            checkNewMessages();
        }, CONFIG.messageCheckInterval);
    }
    
    /**
     * Stop message polling
     */
    function stopMessagePolling() {
        if (messageTimer) {
            clearInterval(messageTimer);
            messageTimer = null;
        }
    }
    
    /**
     * Update unread message count in UI
     */
    function updateUnreadCount(count) {
        // Update badge in navigation
        const badge = document.querySelector('.messages-badge, .unread-messages-badge');
        if (badge) {
            if (count > 0) {
                badge.textContent = count > 99 ? '99+' : count;
                badge.style.display = 'inline-block';
                badge.classList.add('bg-danger');
            } else {
                badge.style.display = 'none';
            }
        }
        
        // Update page title if on messages page
        if (document.getElementById('messages-page') && count > 0) {
            document.title = `(${count}) Messages - ATMS`;
        }
    }
    
    /**
     * Show new message notification
     */
    function showNewMessageNotification(message) {
        if (!message) return;
        
        // Play notification sound
        playNotificationSound();
        
        // Show browser notification if permitted
        if ('Notification' in window && Notification.permission === 'granted') {
            const basePath = window.APP_CONFIG?.basePath || '';
            new Notification('New Message', {
                body: `From ${message.sender_name}: ${message.subject}`,
                icon: basePath + '/public/images/logo.png',
                tag: 'new-message'
            });
        }
        
        // Show toast notification
        showToast(`New message from ${message.sender_name}`, 'info');
    }
    
    /**
     * Initialize notification sound
     */
    function initNotificationSound() {
        const basePath = window.APP_CONFIG?.basePath || '';
        notificationSound = new Audio(basePath + '/public/sounds/notification.mp3');
        notificationSound.volume = 0.5;
    }
    
    /**
     * Play notification sound
     */
    function playNotificationSound() {
        if (notificationSound) {
            notificationSound.play().catch(err => {
                console.debug('Could not play notification sound:', err);
            });
        }
    }
    
    /**
     * Show toast notification
     */
    function showToast(message, type = 'info') {
        // Create toast element
        const toast = document.createElement('div');
        toast.className = `toast align-items-center text-white bg-${type === 'info' ? 'primary' : type} border-0`;
        toast.setAttribute('role', 'alert');
        toast.setAttribute('aria-live', 'assertive');
        toast.setAttribute('aria-atomic', 'true');
        
        toast.innerHTML = `
            <div class="d-flex">
                <div class="toast-body">
                    <i class="fas fa-envelope me-2"></i>${escapeHtml(message)}
                </div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
            </div>
        `;
        
        // Add to toast container
        let container = document.querySelector('.toast-container');
        if (!container) {
            container = document.createElement('div');
            container.className = 'toast-container position-fixed top-0 end-0 p-3';
            container.style.zIndex = '9999';
            document.body.appendChild(container);
        }
        
        container.appendChild(toast);
        
        // Show toast using Bootstrap
        const bsToast = new bootstrap.Toast(toast, { delay: 5000 });
        bsToast.show();
        
        // Remove from DOM after hidden
        toast.addEventListener('hidden.bs.toast', () => {
            toast.remove();
        });
    }
    
    /**
     * Handle page visibility changes
     */
    function handleVisibilityChange() {
        document.addEventListener('visibilitychange', () => {
            if (document.hidden) {
                stopMessagePolling();
            } else {
                checkNewMessages();
                startMessagePolling();
            }
        });
    }
    
    /**
     * Initialize messaging UI enhancements
     */
    function initMessagingUI() {
        // Auto-scroll to bottom in conversation view
        const messageThread = document.querySelector('.message-thread');
        if (messageThread) {
            messageThread.scrollTop = messageThread.scrollHeight;
        }
        
        // Add search functionality
        initMessageSearch();
        
        // Add keyboard shortcuts
        initKeyboardShortcuts();
        
        // Auto-refresh messages
        initAutoRefresh();
    }
    
    /**
     * Initialize message search
     */
    function initMessageSearch() {
        const searchInput = document.getElementById('message-search');
        if (!searchInput) return;
        
        searchInput.addEventListener('input', debounce(function() {
            const query = this.value.toLowerCase().trim();
            const messages = document.querySelectorAll('.message-list-item');
            let visibleCount = 0;
            
            messages.forEach(msg => {
                const searchableText = msg.getAttribute('data-searchable') || msg.textContent.toLowerCase();
                if (searchableText.includes(query) || query === '') {
                    msg.style.display = '';
                    visibleCount++;
                } else {
                    msg.style.display = 'none';
                }
            });
            
            // Show "no results" message if needed
            const messageList = document.querySelector('.message-list-view');
            if (messageList) {
                let noResults = messageList.querySelector('.no-search-results');
                if (visibleCount === 0 && query !== '') {
                    if (!noResults) {
                        noResults = document.createElement('div');
                        noResults.className = 'no-search-results text-center py-4';
                        noResults.innerHTML = `
                            <i class="fas fa-search fa-2x text-muted mb-2"></i>
                            <p class="text-muted">No messages found for "${escapeHtml(query)}"</p>
                        `;
                        messageList.appendChild(noResults);
                    }
                } else if (noResults) {
                    noResults.remove();
                }
            }
        }, 300));
    }
    
    /**
     * Initialize keyboard shortcuts
     */
    function initKeyboardShortcuts() {
        document.addEventListener('keydown', (e) => {
            // Ctrl/Cmd + M = Compose new message
            if ((e.ctrlKey || e.metaKey) && e.key === 'm') {
                e.preventDefault();
                const composeBtn = document.querySelector('[data-bs-target="#composeModal"]');
                if (composeBtn) composeBtn.click();
            }
            
            // Ctrl/Cmd + R = Reply
            if ((e.ctrlKey || e.metaKey) && e.key === 'r') {
                e.preventDefault();
                const replyBtn = document.querySelector('[data-bs-target="#replyModal"]');
                if (replyBtn) replyBtn.click();
            }
        });
    }
    
    /**
     * Initialize mark all as read button
     */
    function initMarkAllRead() {
        const markAllBtn = document.getElementById('mark-all-read');
        if (!markAllBtn) return;
        
        markAllBtn.addEventListener('click', function() {
            if (!confirm('Mark all messages as read?')) return;
            
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
            if (!csrfToken) return;
            
            // Disable button and show loading
            markAllBtn.disabled = true;
            markAllBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
            
            const basePath = window.APP_CONFIG?.basePath || '';
            fetch(basePath + '/ajax/mark_all_messages_read.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `csrf_token=${encodeURIComponent(csrfToken)}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Remove unread styling from all messages
                    document.querySelectorAll('.message-list-item.unread').forEach(item => {
                        item.classList.remove('unread');
                        item.querySelector('.fw-bold')?.classList.remove('fw-bold');
                        item.querySelector('.badge.bg-primary')?.remove();
                    });
                    
                    // Update unread count
                    updateUnreadCount(0);
                    
                    showToast('All messages marked as read', 'success');
                } else {
                    showToast('Failed to mark messages as read', 'danger');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showToast('An error occurred', 'danger');
            })
            .finally(() => {
                markAllBtn.disabled = false;
                markAllBtn.innerHTML = '<i class="fas fa-check-double"></i>';
            });
        });
    }
    
    /**
     * Initialize auto-refresh for messages page
     */
    function initAutoRefresh() {
        // Refresh messages list every minute if on inbox/sent view
        setInterval(() => {
            const isListView = document.querySelector('.message-list-view');
            if (isListView && !document.hidden) {
                // Optionally reload the page or use AJAX to refresh
                console.debug('Auto-refresh messages');
            }
        }, 60000);
    }
    
    /**
     * Request notification permission
     */
    function requestNotificationPermission() {
        if ('Notification' in window && Notification.permission === 'default') {
            Notification.requestPermission();
        }
    }
    
    /**
     * Debounce function
     */
    function debounce(func, wait) {
        let timeout;
        return function executedFunction(...args) {
            const later = () => {
                clearTimeout(timeout);
                func.apply(this, args);
            };
            clearTimeout(timeout);
            timeout = setTimeout(later, wait);
        };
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
    window.Messaging = {
        init: init,
        check: checkNewMessages,
        requestPermission: requestNotificationPermission
    };
    
    // Auto-initialize when DOM is ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
    
})();
