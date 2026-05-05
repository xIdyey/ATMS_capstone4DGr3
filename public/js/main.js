/**
 * Alumni Tracking Management System - Main JavaScript
 */

// DOM Ready
$(document).ready(function() {
    // Initialize tooltips
    var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl);
    });
    
    // Initialize popovers
    var popoverTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="popover"]'));
    var popoverList = popoverTriggerList.map(function (popoverTriggerEl) {
        return new bootstrap.Popover(popoverTriggerEl);
    });
    
    // Auto-hide alerts after 5 seconds
    setTimeout(function() {
        $('.alert').not('.alert-permanent').fadeOut('slow');
    }, 5000);
    
    // Confirm delete actions
    $('.delete-confirm').on('click', function(e) {
        if (!confirm('Are you sure you want to delete this item? This action cannot be undone.')) {
            e.preventDefault();
            return false;
        }
    });
    
    // Form validation feedback
    $('.needs-validation').on('submit', function(e) {
        if (!this.checkValidity()) {
            e.preventDefault();
            e.stopPropagation();
        }
        $(this).addClass('was-validated');
    });
    
    // Search box with enter key
    $('.search-box').on('keypress', function(e) {
        if (e.which === 13) {
            $(this).closest('form').submit();
        }
    });
    
    // File upload preview
    $('.file-input').on('change', function(e) {
        var fileName = e.target.files[0]?.name || 'Choose file';
        $(this).next('.custom-file-label').html(fileName);
    });
    
    // Image preview before upload
    $('#photo-upload').on('change', function(e) {
        var file = e.target.files[0];
        if (file) {
            var reader = new FileReader();
            reader.onload = function(e) {
                $('#photo-preview').attr('src', e.target.result).show();
            };
            reader.readAsDataURL(file);
        }
    });
    
    // DataTable initialization (if library is loaded)
    if ($.fn.DataTable) {
        $('.data-table').DataTable({
            responsive: true,
            pageLength: 20,
            order: [[0, 'desc']]
        });
    }
    
    // Active nav link
    var currentPath = window.location.pathname;
    var basePath = window.APP_CONFIG?.basePath || '';
    $('.sidebar .nav-link').each(function() {
        var href = $(this).attr('href');
        if (currentPath.includes(href) && href !== basePath + '/') {
            $('.sidebar .nav-link').removeClass('active');
            $(this).addClass('active');
        }
    });
});

/**
 * Show loading spinner
 */
function showLoading(button) {
    var originalText = button.html();
    button.data('original-text', originalText);
    button.html('<span class="spinner-border spinner-border-sm me-2"></span>Loading...');
    button.prop('disabled', true);
}

/**
 * Hide loading spinner
 */
function hideLoading(button) {
    var originalText = button.data('original-text');
    button.html(originalText);
    button.prop('disabled', false);
}

/**
 * Format date
 */
function formatDate(date) {
    var options = { year: 'numeric', month: 'long', day: 'numeric' };
    return new Date(date).toLocaleDateString('en-US', options);
}

/**
 * Confirm action with custom message
 */
function confirmAction(message) {
    return confirm(message || 'Are you sure you want to perform this action?');
}

/**
 * Show toast notification
 */
function showToast(message, type) {
    type = type || 'info';
    var bgClass = 'bg-' + type;
    
    var toast = $('<div class="toast-container position-fixed top-0 end-0 p-3">' +
        '<div class="toast show ' + bgClass + ' text-white" role="alert">' +
        '<div class="toast-header ' + bgClass + ' text-white">' +
        '<strong class="me-auto">Notification</strong>' +
        '<button type="button" class="btn-close btn-close-white" data-bs-dismiss="toast"></button>' +
        '</div>' +
        '<div class="toast-body">' + message + '</div>' +
        '</div></div>');
    
    $('body').append(toast);
    
    setTimeout(function() {
        toast.fadeOut(function() {
            $(this).remove();
        });
    }, 3000);
}

/**
 * AJAX form submission helper
 */
function submitAjaxForm(form, successCallback) {
    var formData = new FormData(form);
    var submitBtn = $(form).find('[type="submit"]');
    
    showLoading(submitBtn);
    
    $.ajax({
        url: $(form).attr('action'),
        type: 'POST',
        data: formData,
        processData: false,
        contentType: false,
        success: function(response) {
            hideLoading(submitBtn);
            if (successCallback) {
                successCallback(response);
            }
        },
        error: function(xhr, status, error) {
            hideLoading(submitBtn);
            showToast('An error occurred. Please try again.', 'danger');
            console.error(error);
        }
    });
}

/**
 * Copy to clipboard
 */
function copyToClipboard(text) {
    navigator.clipboard.writeText(text).then(function() {
        showToast('Copied to clipboard!', 'success');
    }, function(err) {
        console.error('Could not copy text: ', err);
    });
}

/**
 * Print section
 */
function printSection(elementId) {
    var content = document.getElementById(elementId).innerHTML;
    var printWindow = window.open('', '', 'height=600,width=800');
    printWindow.document.write('<html><head><title>Print</title>');
    printWindow.document.write('<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">');
    printWindow.document.write('</head><body>');
    printWindow.document.write(content);
    printWindow.document.write('</body></html>');
    printWindow.document.close();
    printWindow.print();
}
