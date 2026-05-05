/**
 * Clean Messages System - Simplified and Working
 */

// Global variables
window.MESSAGES = {
    currentUserId: null,
    selectedUserId: null,
    csrfToken: null,
    baseUrl: null,
    attachments: [],
    lastMessageId: 0,
    displayedMessageIds: new Set(),
    isPolling: false,
    isSending: false
};

// Initialize on page load
document.addEventListener('DOMContentLoaded', function() {
    console.log('=== Messages System Initializing ===');
    initializeMessages();
});

function initializeMessages() {
    // Get data from page
    const dataEl = document.getElementById('messages-data');
    if (dataEl) {
        MESSAGES.currentUserId = parseInt(dataEl.dataset.currentUserId);
        MESSAGES.selectedUserId = parseInt(dataEl.dataset.selectedUserId);
        MESSAGES.csrfToken = dataEl.dataset.csrfToken;
        MESSAGES.baseUrl = dataEl.dataset.baseUrl;
    }
    
    console.log('Messages initialized:', {
        currentUser: MESSAGES.currentUserId,
        selectedUser: MESSAGES.selectedUserId
    });
    
    // Setup event listeners
    setupEventListeners();
    
    // Initialize existing messages
    initExistingMessages();
    
    // Start polling if user selected
    if (MESSAGES.selectedUserId > 0) {
        scrollToBottom();
        startPolling();
    }
}

function setupEventListeners() {
    // Message input
    const messageInput = document.getElementById('messageInput');
    if (messageInput) {
        messageInput.addEventListener('input', function() {
            this.style.height = 'auto';
            this.style.height = this.scrollHeight + 'px';
            updateSendButton();
        });
        
        messageInput.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                sendMessage();
            }
        });
    }
    
    // Send button
    const sendBtn = document.getElementById('sendBtn');
    if (sendBtn) {
        sendBtn.addEventListener('click', function(e) {
            e.preventDefault();
            sendMessage();
        });
    }
    
    // New conversation modal
    const newConvSelect = document.getElementById('newConvUserId');
    if (newConvSelect) {
        newConvSelect.addEventListener('change', function() {
            const startBtn = document.getElementById('startChatBtn');
            if (startBtn) {
                const hasValue = this.value && this.value !== '' && this.value !== '0';
                startBtn.disabled = !hasValue;
                
                // Also toggle CSS class
                if (hasValue) {
                    startBtn.classList.remove('disabled');
                } else {
                    startBtn.classList.add('disabled');
                }
                
                console.log('User selection changed:', {
                    value: this.value,
                    hasValue: hasValue,
                    buttonDisabled: startBtn.disabled,
                    buttonClasses: startBtn.className
                });
            }
        });
    }
    
    // Start chat button - attach multiple ways to be sure
    const startChatBtn = document.getElementById('startChatBtn');
    if (startChatBtn) {
        // Remove any existing onclick
        startChatBtn.removeAttribute('onclick');
        
        // Add click listener
        startChatBtn.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            console.log('Start Chat button clicked!');
            
            // Check if button is disabled
            if (this.disabled || this.classList.contains('disabled')) {
                console.log('Button is disabled, ignoring click');
                return false;
            }
            
            startNewConversation();
            return false;
        });
        
        console.log('Start Chat button listener attached');
    }
    
    // File attachment
    const fileInput = document.getElementById('chatFileInput');
    if (fileInput) {
        fileInput.addEventListener('change', function(e) {
            const files = Array.from(e.target.files);
            files.forEach(file => {
                if (MESSAGES.attachments.length >= 5) {
                    alert('Maximum 5 files allowed');
                    return;
                }
                uploadAttachment(file);
            });
            this.value = '';
        });
    }
    
    // Attach button - trigger file input
    const attachButtons = document.querySelectorAll('[onclick*="chatFileInput"]');
    attachButtons.forEach(btn => {
        btn.removeAttribute('onclick');
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            if (fileInput) fileInput.click();
        });
    });
    
    // Modal reset on open
    const newConvModal = document.getElementById('newConversationModal');
    if (newConvModal) {
        newConvModal.addEventListener('show.bs.modal', function() {
            console.log('Modal opening - resetting form');
            const select = document.getElementById('newConvUserId');
            const startBtn = document.getElementById('startChatBtn');
            if (select) {
                select.value = '';
                select.selectedIndex = 0;
            }
            if (startBtn) {
                startBtn.disabled = true;
                startBtn.innerHTML = 'Start Chat';
                startBtn.classList.remove('disabled');
                console.log('Start button reset:', {
                    disabled: startBtn.disabled,
                    html: startBtn.innerHTML
                });
            }
        });
        
        // Also log when modal is shown
        newConvModal.addEventListener('shown.bs.modal', function() {
            console.log('Modal fully shown');
            const startBtn = document.getElementById('startChatBtn');
            if (startBtn) {
                console.log('Button state after shown:', {
                    disabled: startBtn.disabled,
                    html: startBtn.innerHTML
                });
            }
        });
    }
    
    console.log('Event listeners setup complete');
}

function initExistingMessages() {
    const messages = document.querySelectorAll('.message-group');
    const seenIds = new Set();
    
    messages.forEach(msg => {
        const id = msg.dataset.messageId;
        if (id) {
            // If we've already seen this ID, remove the duplicate from DOM
            if (seenIds.has(id)) {
                console.warn('Duplicate message detected on load, removing:', id);
                msg.remove();
                return;
            }
            
            seenIds.add(id);
            MESSAGES.displayedMessageIds.add(id);
            MESSAGES.lastMessageId = Math.max(MESSAGES.lastMessageId, parseInt(id));
        }
    });
    console.log('Initialized ' + seenIds.size + ' unique messages (removed ' + (messages.length - seenIds.size) + ' duplicates)');
}

function updateSendButton() {
    const input = document.getElementById('messageInput');
    const sendBtn = document.getElementById('sendBtn');
    
    if (!input || !sendBtn) return;
    
    const hasMessage = input.value.trim().length > 0;
    const hasAttachments = MESSAGES.attachments.length > 0;
    const hasUser = MESSAGES.selectedUserId > 0;
    
    sendBtn.disabled = (!hasMessage && !hasAttachments) || !hasUser;
}

function sendMessage() {
    if (MESSAGES.isSending) {
        console.log('Already sending, please wait');
        return;
    }
    
    const input = document.getElementById('messageInput');
    const sendBtn = document.getElementById('sendBtn');
    
    if (!input || !sendBtn) {
        console.error('Required elements not found');
        return;
    }
    
    const message = input.value.trim();
    
    if (!message && MESSAGES.attachments.length === 0) {
        console.log('No message to send');
        return;
    }
    
    if (MESSAGES.selectedUserId <= 0) {
        alert('Please select a user to message');
        return;
    }
    
    console.log('=== Sending Message ===');
    console.log('To user:', MESSAGES.selectedUserId);
    console.log('Message:', message);
    
    MESSAGES.isSending = true;
    sendBtn.disabled = true;
    sendBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
    
    // Save for restoration on error
    const savedMessage = message;
    const savedAttachments = [...MESSAGES.attachments];
    
    // Clear immediately for UX
    input.value = '';
    input.style.height = 'auto';
    MESSAGES.attachments = [];
    
    // Clear attachment preview
    const previewDiv = document.getElementById('attachmentPreview');
    if (previewDiv) previewDiv.innerHTML = '';
    
    const formData = new FormData();
    formData.append('ajax_send', '1');
    formData.append('csrf_token', MESSAGES.csrfToken);
    formData.append('receiver_id', MESSAGES.selectedUserId);
    formData.append('message', savedMessage);
    formData.append('attachments', JSON.stringify(savedAttachments));
    
    fetch('messages.php', {
        method: 'POST',
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        console.log('Send response:', data);
        
        if (data.success && data.message) {
            addMessageToUI(data.message);
            MESSAGES.lastMessageId = Math.max(MESSAGES.lastMessageId, parseInt(data.message.id));
            scrollToBottom(true);
        } else {
            alert('Failed to send: ' + (data.error || 'Unknown error'));
            input.value = savedMessage;
            MESSAGES.attachments = savedAttachments;
            restoreAttachmentPreviews(savedAttachments);
        }
    })
    .catch(err => {
        console.error('Send error:', err);
        alert('Failed to send message');
        input.value = savedMessage;
        MESSAGES.attachments = savedAttachments;
        restoreAttachmentPreviews(savedAttachments);
    })
    .finally(() => {
        sendBtn.innerHTML = '<i class="fas fa-paper-plane"></i>';
        MESSAGES.isSending = false;
        updateSendButton();
    });
}

function addMessageToUI(msg) {
    const msgId = msg.id.toString();
    
    if (MESSAGES.displayedMessageIds.has(msgId)) {
        console.log('Message already displayed:', msgId);
        return false;
    }
    
    MESSAGES.displayedMessageIds.add(msgId);
    
    const messagesDiv = document.getElementById('chatMessages');
    if (!messagesDiv) return false;
    
    const isSent = parseInt(msg.sender_id) === MESSAGES.currentUserId;
    
    const msgDiv = document.createElement('div');
    msgDiv.className = 'message-group clearfix';
    msgDiv.dataset.messageId = msgId;
    
    const bodyHtml = msg.body ? msg.body.replace(/\n/g, '<br>') : '';
    const time = new Date().toLocaleTimeString('en-US', {hour: 'numeric', minute: '2-digit'});
    
    // Build attachments HTML
    let attachmentsHtml = '';
    if (msg.attachments && msg.attachments.length > 0) {
        attachmentsHtml = '<div class="message-attachments" style="margin-top: 8px;">';
        msg.attachments.forEach(att => {
            const isImage = isImageFile(att);
            if (isImage) {
                const imgUrl = (MESSAGES.baseUrl || '') + '/' + att.file_path;
                attachmentsHtml += `
                    <div class="message-attachment-item image-attachment" style="max-width: 400px; margin: 4px 0;">
                        <img src="${escapeHtml(imgUrl)}" 
                             alt="${escapeHtml(att.original_filename)}" 
                             style="max-width: 100%; max-height: 300px; border-radius: 8px; cursor: pointer; display: block; object-fit: contain;"
                             onclick="viewImage('${escapeHtml(imgUrl)}', '${escapeHtml(att.original_filename)}')"
                             loading="lazy">
                    </div>`;
            } else {
                const fileUrl = (MESSAGES.baseUrl || '') + '/' + att.file_path;
                attachmentsHtml += `
                    <div class="message-attachment-item file-attachment" style="max-width: 250px; margin: 4px 0;">
                        <a href="${escapeHtml(fileUrl)}" 
                           class="btn btn-sm ${isSent ? 'btn-light' : 'btn-outline-primary'}" 
                           download="${escapeHtml(att.original_filename)}"
                           target="_blank"
                           style="width: 100%; text-align: left; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                            <i class="fas fa-download"></i> ${escapeHtml(att.original_filename)}
                        </a>
                    </div>`;
            }
        });
        attachmentsHtml += '</div>';
    }
    
    msgDiv.innerHTML = `
        <div class="message-bubble ${isSent ? 'sent' : 'received'}">
            <div class="message-content">
                ${bodyHtml}
                ${attachmentsHtml}
            </div>
            <span class="message-time">
                ${time}
                ${isSent ? '<span class="message-status unread"><i class="fas fa-check"></i></span>' : ''}
            </span>
        </div>
    `;
    
    messagesDiv.appendChild(msgDiv);
    console.log('Added message to UI:', msgId);
    return true;
}

function isImageFile(attachment) {
    if (attachment.file_type === 'image') return true;
    if (attachment.mime_type && attachment.mime_type.startsWith('image/')) return true;
    
    const filename = attachment.original_filename || attachment.filename || '';
    const ext = filename.split('.').pop().toLowerCase();
    return ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg'].includes(ext);
}

function scrollToBottom(smooth = false) {
    const messagesDiv = document.getElementById('chatMessages');
    if (messagesDiv) {
        if (smooth) {
            messagesDiv.scrollTo({
                top: messagesDiv.scrollHeight,
                behavior: 'smooth'
            });
        } else {
            messagesDiv.scrollTop = messagesDiv.scrollHeight;
        }
    }
}

function startNewConversation() {
    const select = document.getElementById('newConvUserId');
    const startBtn = document.getElementById('startChatBtn');
    
    if (!select) {
        console.error('Select element not found');
        alert('Error: Could not find user selection');
        return false;
    }
    
    const userId = select.value;
    
    if (!userId || userId === '' || userId === '0') {
        alert('Please select a user');
        select.focus();
        return false;
    }
    
    console.log('=== Starting New Conversation ===');
    console.log('With user:', userId);
    
    // Disable button
    if (startBtn) {
        startBtn.disabled = true;
        startBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Starting...';
    }
    
    // Close modal properly
    const modalEl = document.getElementById('newConversationModal');
    if (modalEl) {
        const modal = bootstrap.Modal.getInstance(modalEl);
        if (modal) {
            modal.hide();
        } else {
            // If no instance, hide backdrop manually
            modalEl.classList.remove('show');
            const backdrop = document.querySelector('.modal-backdrop');
            if (backdrop) backdrop.remove();
        }
    }
    
    // Navigate after short delay
    setTimeout(function() {
        console.log('Navigating to:', 'messages.php?user=' + userId);
        window.location.href = 'messages.php?user=' + userId;
    }, 200);
    
    return false;
}

function startPolling() {
    if (MESSAGES.isPolling) return;
    if (MESSAGES.selectedUserId <= 0) return;
    
    MESSAGES.isPolling = true;
    console.log('Starting message polling');
    
    setInterval(checkForNewMessages, 2000);
}

function checkForNewMessages() {
    if (MESSAGES.isSending) return;
    if (MESSAGES.selectedUserId <= 0) return;
    
    const url = `messages.php?ajax_get_new_messages=1&user=${MESSAGES.selectedUserId}&after_id=${MESSAGES.lastMessageId}&t=${Date.now()}`;
    
    fetch(url)
        .then(r => r.json())
        .then(data => {
            if (data.success && data.messages && data.messages.length > 0) {
                data.messages.forEach(msg => {
                    if (addMessageToUI(msg)) {
                        MESSAGES.lastMessageId = Math.max(MESSAGES.lastMessageId, parseInt(msg.id));
                    }
                });
                scrollToBottom(true);
            }
        })
        .catch(err => {
            console.error('Poll error:', err);
        });
}

// File attachment functions
function uploadAttachment(file) {
    const formData = new FormData();
    formData.append('attachment', file);
    formData.append('csrf_token', MESSAGES.csrfToken);
    
    const previewDiv = document.getElementById('attachmentPreview');
    if (!previewDiv) {
        console.error('Attachment preview div not found');
        return;
    }
    
    const tempId = 'temp_' + Date.now();
    const tempEl = document.createElement('div');
    tempEl.id = tempId;
    tempEl.className = 'alert alert-info py-1 px-2 d-inline-flex align-items-center me-2 mb-2';
    tempEl.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i><small>' + escapeHtml(file.name) + '</small>';
    previewDiv.appendChild(tempEl);
    
    // Get base URL for ajax call
    const ajaxUrl = MESSAGES.baseUrl ? MESSAGES.baseUrl + '/ajax/upload_message_attachment.php' : 'ajax/upload_message_attachment.php';
    
    fetch(ajaxUrl, {
        method: 'POST',
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        const temp = document.getElementById(tempId);
        if (temp) temp.remove();
        
        if (data.success) {
            MESSAGES.attachments.push(data.attachment);
            showAttachmentPreview(data.attachment);
            updateSendButton();
        } else {
            alert('Upload failed: ' + (data.error || 'Unknown error'));
        }
    })
    .catch(err => {
        const temp = document.getElementById(tempId);
        if (temp) temp.remove();
        alert('Upload failed: ' + err.message);
        console.error('Upload error:', err);
    });
}

function showAttachmentPreview(att) {
    const previewDiv = document.getElementById('attachmentPreview');
    if (!previewDiv) return;
    
    const el = document.createElement('div');
    el.className = 'alert alert-success py-1 px-2 d-inline-flex align-items-center me-2 mb-2';
    el.setAttribute('data-filename', att.filename);
    
    const icon = att.file_type === 'image' ? 'image' : 'file';
    el.innerHTML = `
        <i class="fas fa-${icon} me-2"></i>
        <small>${escapeHtml(att.original_filename)}</small>
        <button type="button" class="btn-close btn-close-sm ms-2" onclick="removeAttachment('${att.filename}')"></button>
    `;
    previewDiv.appendChild(el);
    updateSendButton();
}

function removeAttachment(filename) {
    MESSAGES.attachments = MESSAGES.attachments.filter(a => a.filename !== filename);
    
    const previewDiv = document.getElementById('attachmentPreview');
    if (previewDiv) {
        const el = previewDiv.querySelector(`[data-filename="${filename}"]`);
        if (el) el.remove();
    }
    
    updateSendButton();
}

function restoreAttachmentPreviews(attachments) {
    const previewDiv = document.getElementById('attachmentPreview');
    if (!previewDiv) return;
    
    previewDiv.innerHTML = '';
    attachments.forEach(att => showAttachmentPreview(att));
}

function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

// Expose functions globally
window.startNewConversation = startNewConversation;
window.navigateToConversation = function(userId) {
    window.location.href = 'messages.php?user=' + userId;
};
window.removeAttachment = removeAttachment;

// Note: viewImage is defined in messages.php inline script
// to have access to Bootstrap modal instance

console.log('Messages script loaded');
