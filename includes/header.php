<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?? 'ATMS' ?> - Alumni Tracking Management System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="<?= assetUrl('css/style.css') ?>" rel="stylesheet">
    <link href="<?= assetUrl('css/messaging.css') ?>" rel="stylesheet">
    <meta name="csrf-token" content="<?= htmlspecialchars(generateCSRFToken()) ?>">
    <script>
        // Global configuration for JavaScript
        window.APP_CONFIG = {
            basePath: '<?= BASE_PATH ?>',
            baseUrl: '<?= BASE_URL ?>'
        };
    </script>
    <style>
        .navbar-custom {
            background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%);
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
        }
        .navbar-brand-custom {
            display: flex;
            align-items: center;
            gap: 1rem;
            text-decoration: none;
        }
        .navbar-brand-custom:hover {
            opacity: 0.9;
        }
        .user-dropdown .dropdown-toggle {
            background: rgba(253, 224, 71, 0.2);
            border: 2px solid #fde047;
            color: white;
            border-radius: 25px;
            padding: 0.5rem 1.2rem;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        .user-dropdown .dropdown-toggle:hover {
            background: #fde047;
            color: #16a34a;
            border-color: #fde047;
        }
        /* Mobile responsive logo */
        @media (max-width: 768px) {
            .navbar-brand-custom > div:first-child {
                padding: 3px !important;
            }
            .navbar-brand-custom > div:first-child img {
                width: 35px !important;
                height: 35px !important;
            }
            .navbar-brand-custom > div:last-child > div {
                font-size: 0.9rem !important;
            }
            .navbar-brand-custom > div:last-child small {
                font-size: 0.65rem !important;
            }
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-custom navbar-dark sticky-top">
        <div class="container-fluid px-4">
            <a class="navbar-brand-custom" href="<?= baseUrl('dashboard.php') ?>">
                <div style="flex-shrink: 0; background: white; border-radius: 8px; padding: 5px; 
                            box-shadow: 0 2px 8px rgba(0,0,0,0.15); display: flex; align-items: center; justify-content: center;">
                    <img src="<?= assetUrl('images/bpc-logo.png') ?>" alt="BPC Logo"
                         style="width: 45px; height: 45px; object-fit: contain; display: block;"
                         onerror="this.parentElement.style.display='none';">
                </div>
                <div style="line-height: 1.3;">
                    <div style="color: white; font-weight: bold; font-size: 1.15rem; line-height: 1.2; letter-spacing: -0.3px;">
                        BULACAN POLYTECHNIC COLLEGE
                    </div>
                    <small style="color: rgba(255,255,255,0.95); font-size: 0.75rem; font-style: italic; font-weight: 500;">
                        Alumni Tracking Management System
                    </small>
                </div>
            </a>
            <div class="d-flex align-items-center gap-3">
                <span class="navbar-text text-white d-none d-md-block">
                    <i class="fas fa-user-circle text-white"></i> Welcome, <strong><?= getUserName() ?></strong>
                </span>
                <div class="dropdown user-dropdown">
                    <button class="btn dropdown-toggle" type="button" id="userDropdown" data-bs-toggle="dropdown">
                        <i class="fas fa-cog"></i> <span class="d-none d-sm-inline">Menu</span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <?php if (isAlumni()): ?>
                            <li><a class="dropdown-item" href="<?= baseUrl('profile.php') ?>"><i class="fas fa-user"></i> My Profile</a></li>
                        <?php endif; ?>
                        <li><a class="dropdown-item" href="<?= baseUrl('settings.php') ?>"><i class="fas fa-cog"></i> Account Settings</a></li>
                        <?php if (isAdmin()): ?>
                            <li><a class="dropdown-item" href="<?= baseUrl('admin/users.php') ?>"><i class="fas fa-users-cog"></i> User Management</a></li>
                        <?php endif; ?>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item text-danger" href="<?= baseUrl('logout.php') ?>"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
                    </ul>
                </div>
            </div>
        </div>
    </nav>
    
    <?php
    $flash = getFlashMessage();
    if ($flash && isset($flash['message']) && !empty(trim($flash['message']))):
        // Map flash types to Bootstrap alert types
        $alertType = $flash['type'];
        if ($alertType === 'error') {
            $alertType = 'danger';
        }
    ?>
        <!-- Toast Notification -->
        <div class="toast-notification">
            <div class="alert alert-<?= htmlspecialchars($alertType) ?> alert-dismissible fade show" role="alert" id="flashAlert">
                <?php if ($flash['type'] === 'success'): ?>
                    <i class="fas fa-check-circle"></i>
                <?php elseif ($flash['type'] === 'error' || $flash['type'] === 'danger'): ?>
                    <i class="fas fa-exclamation-triangle"></i>
                <?php elseif ($flash['type'] === 'warning'): ?>
                    <i class="fas fa-exclamation-circle"></i>
                <?php else: ?>
                    <i class="fas fa-info-circle"></i>
                <?php endif; ?>
                <strong><?= htmlspecialchars($flash['message']) ?></strong>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        </div>
        <script>
        // Auto-dismiss flash message after 5 seconds
        (function() {
            const toastContainer = document.querySelector('.toast-notification');
            const alert = document.getElementById('flashAlert');
            
            if (toastContainer && alert) {
                // Auto-dismiss after 5 seconds
                setTimeout(function() {
                    // Add fade-out animation
                    toastContainer.classList.add('fade-out');
                    
                    // Remove from DOM after animation completes
                    setTimeout(function() {
                        toastContainer.remove();
                    }, 400); // Match animation duration
                }, 5000);
                
                // Also remove when close button is clicked
                const closeBtn = alert.querySelector('.btn-close');
                if (closeBtn) {
                    closeBtn.addEventListener('click', function() {
                        toastContainer.classList.add('fade-out');
                        setTimeout(function() {
                            toastContainer.remove();
                        }, 400);
                    });
                }
            }
        })();
        </script>
    <?php endif; ?>
