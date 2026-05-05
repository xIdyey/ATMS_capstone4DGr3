<?php
require_once __DIR__ . '/init.php';
require_once INCLUDES_PATH . '/auth.php';
require_once INCLUDES_PATH . '/validation.php';

requireLogin();

$pageTitle = 'Account Settings';
$error = '';
$success = '';

// Handle settings update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'change_password') {
        $current_password = $_POST['current_password'] ?? '';
        $new_password = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        
        if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
            $error = 'All password fields are required.';
        } else {
            // Verify current password
            $user = fetchOne($conn, "SELECT password FROM users WHERE id = ?", "i", [getUserId()]);
            
            if (!verifyPassword($current_password, $user['password'])) {
                $error = 'Current password is incorrect.';
            } elseif ($new_password !== $confirm_password) {
                $error = 'New passwords do not match.';
            } elseif (!validatePassword($new_password)) {
                $error = 'Password must contain ' . getPasswordRequirements() . '.';
            } else {
                $hashed = hashPassword($new_password);
                $result = executeQuery($conn, "UPDATE users SET password = ? WHERE id = ?", "si", [$hashed, getUserId()]);
                
                if ($result) {
                    logActivity($conn, getUserId(), 'change_password', "Changed account password");
                    $success = 'Password changed successfully!';
                } else {
                    $error = 'Failed to change password.';
                }
            }
        }
    }
}

// Get user info with suspension details
$user = fetchOne($conn, 
    "SELECT u.*, admin.email as suspended_by_email 
     FROM users u 
     LEFT JOIN users admin ON u.suspended_by = admin.id 
     WHERE u.id = ?", 
    "i", 
    [getUserId()]
);

include 'includes/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <?php include 'includes/sidebar.php'; ?>
        
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2"><i class="fas fa-cog text-primary"></i> Account Settings</h1>
            </div>
            
            <style>
                /* Hide browser's native password reveal button */
                input[type="password"]::-ms-reveal,
                input[type="password"]::-ms-clear {
                    display: none;
                }
                
                input[type="password"]::-webkit-credentials-auto-fill-button,
                input[type="password"]::-webkit-contacts-auto-fill-button {
                    visibility: hidden;
                    pointer-events: none;
                    position: absolute;
                    right: 0;
                }
                
                /* Chrome, Safari, Edge */
                input[type="password"]::-webkit-textfield-decoration-container {
                    visibility: hidden;
                    pointer-events: none;
                }
                
                /* Ensure our custom toggle button is always visible */
                .input-group .btn-outline-secondary {
                    border-left: 0;
                }
                
                .input-group .form-control:focus {
                    border-right: 0;
                }
                
                .input-group .form-control:focus + .btn-outline-secondary {
                    border-color: #86b7fe;
                }
            </style>
            
            <?php if ($success): ?>
                <div class="alert alert-success alert-dismissible fade show">
                    <i class="fas fa-check-circle"></i> <?= htmlspecialchars($success) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show">
                    <i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($error) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if ($user['status'] === 'suspended'): ?>
                <div class="alert alert-danger">
                    <h5 class="alert-heading"><i class="fas fa-ban"></i> Account Suspended</h5>
                    <p class="mb-2">Your account has been suspended and you have limited access to the system.</p>
                    <?php if (!empty($user['suspension_reason'])): ?>
                        <hr>
                        <p class="mb-2"><strong>Reason for Suspension:</strong></p>
                        <div class="bg-white p-3 rounded">
                            <?= nl2br(htmlspecialchars($user['suspension_reason'])) ?>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($user['suspended_at'])): ?>
                        <hr>
                        <p class="mb-0"><small class="text-muted">Suspended on: <?= date('F d, Y \a\t g:i A', strtotime($user['suspended_at'])) ?></small></p>
                    <?php endif; ?>
                    <hr>
                    <p class="mb-0"><strong>Need Help?</strong> If you believe this suspension is an error, please contact the administrator at <a href="mailto:<?= SITE_EMAIL ?>" class="text-white"><u><?= SITE_EMAIL ?></u></a></p>
                </div>
            <?php endif; ?>
            
            <div class="row">
                <div class="col-md-8">
                    <!-- Account Information -->
                    <div class="card mb-4">
                        <div class="card-header bg-white">
                            <h6 class="mb-0"><i class="fas fa-user"></i> Account Information</h6>
                        </div>
                        <div class="card-body">
                            <table class="table table-borderless">
                                <tr>
                                    <th style="width: 150px;">Email:</th>
                                    <td><?= htmlspecialchars($user['email']) ?></td>
                                </tr>
                                <tr>
                                    <th>Role:</th>
                                    <td>
                                        <span class="badge bg-primary"><?= ucfirst($user['role']) ?></span>
                                    </td>
                                </tr>
                                <tr>
                                    <th>Status:</th>
                                    <td>
                                        <span class="badge bg-<?= $user['status'] === 'active' ? 'success' : 'warning' ?>">
                                            <?= ucfirst($user['status']) ?>
                                        </span>
                                    </td>
                                </tr>
                                <tr>
                                    <th>Member Since:</th>
                                    <td><?= date('F d, Y', strtotime($user['created_at'])) ?></td>
                                </tr>
                                <tr>
                                    <th>Last Login:</th>
                                    <td><?= $user['last_login'] ? date('F d, Y h:i A', strtotime($user['last_login'])) : 'Never' ?></td>
                                </tr>
                            </table>
                        </div>
                    </div>
                    
                    <!-- Change Password -->
                    <div class="card mb-4">
                        <div class="card-header bg-white">
                            <h6 class="mb-0"><i class="fas fa-lock"></i> Change Password</h6>
                        </div>
                        <div class="card-body">
                            <form method="POST">
                                <input type="hidden" name="action" value="change_password">
                                
                                <div class="mb-3">
                                    <label for="current_password" class="form-label">Current Password</label>
                                    <div class="input-group">
                                        <input type="password" class="form-control" id="current_password" name="current_password" required>
                                        <button class="btn btn-outline-secondary" type="button" id="toggle-current-password">
                                            <i class="fas fa-eye" id="toggle-current-icon"></i>
                                        </button>
                                    </div>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="new_password" class="form-label">New Password</label>
                                    <div class="input-group">
                                        <input type="password" class="form-control" id="new_password" name="new_password" required minlength="<?= PASSWORD_MIN_LENGTH ?>">
                                        <button class="btn btn-outline-secondary" type="button" id="toggle-new-password">
                                            <i class="fas fa-eye" id="toggle-new-icon"></i>
                                        </button>
                                    </div>
                                    
                                    <!-- Password Strength Indicator -->
                                    <div id="password-strength" class="mt-2" style="display: none;">
                                        <div class="progress" style="height: 5px;">
                                            <div id="strength-bar" class="progress-bar" role="progressbar" style="width: 0%"></div>
                                        </div>
                                        <small id="strength-text" class="text-muted"></small>
                                    </div>
                                    
                                    <!-- Real-time Requirements Check -->
                                    <div id="password-requirements" class="mt-2" style="display: none;">
                                        <small class="d-block">
                                            <span id="req-length" class="text-muted">
                                                <i class="fas fa-circle"></i> At least <?= PASSWORD_MIN_LENGTH ?> characters
                                            </span>
                                        </small>
                                        <?php if (PASSWORD_REQUIRE_UPPERCASE): ?>
                                        <small class="d-block">
                                            <span id="req-uppercase" class="text-muted">
                                                <i class="fas fa-circle"></i> One uppercase letter
                                            </span>
                                        </small>
                                        <?php endif; ?>
                                        <?php if (PASSWORD_REQUIRE_LOWERCASE): ?>
                                        <small class="d-block">
                                            <span id="req-lowercase" class="text-muted">
                                                <i class="fas fa-circle"></i> One lowercase letter
                                            </span>
                                        </small>
                                        <?php endif; ?>
                                        <?php if (PASSWORD_REQUIRE_NUMBER): ?>
                                        <small class="d-block">
                                            <span id="req-number" class="text-muted">
                                                <i class="fas fa-circle"></i> One number
                                            </span>
                                        </small>
                                        <?php endif; ?>
                                        <?php if (PASSWORD_REQUIRE_SPECIAL): ?>
                                        <small class="d-block">
                                            <span id="req-special" class="text-muted">
                                                <i class="fas fa-circle"></i> One special character
                                            </span>
                                        </small>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="confirm_password" class="form-label">Confirm New Password</label>
                                    <div class="input-group">
                                        <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
                                        <button class="btn btn-outline-secondary" type="button" id="toggle-confirm-password">
                                            <i class="fas fa-eye" id="toggle-confirm-icon"></i>
                                        </button>
                                    </div>
                                    <div id="password-match" class="mt-2" style="display: none;">
                                        <small id="match-text"></small>
                                    </div>
                                </div>
                                
                                <button type="submit" class="btn btn-primary" id="submit-btn" disabled>
                                    <i class="fas fa-save"></i> Change Password
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-4">
                    <!-- Quick Links -->
                    <div class="card mb-4">
                        <div class="card-header bg-white">
                            <h6 class="mb-0"><i class="fas fa-link"></i> Quick Links</h6>
                        </div>
                        <div class="list-group list-group-flush">
                            <?php if (isAdmin()): ?>
                                <a href="admin/users.php" class="list-group-item list-group-item-action">
                                    <i class="fas fa-users-cog"></i> User Management
                                </a>
                                <a href="admin/reports.php" class="list-group-item list-group-item-action">
                                    <i class="fas fa-chart-bar"></i> Reports
                                </a>
                                <a href="admin/logs.php" class="list-group-item list-group-item-action">
                                    <i class="fas fa-history"></i> Activity Logs
                                </a>
                            <?php elseif (isAlumni()): ?>
                                <a href="profile.php" class="list-group-item list-group-item-action">
                                    <i class="fas fa-user"></i> Edit Profile
                                </a>
                                <a href="messages.php" class="list-group-item list-group-item-action">
                                    <i class="fas fa-envelope"></i> Messages
                                </a>
                            <?php endif; ?>
                            <a href="<?= baseUrl() ?>" class="list-group-item list-group-item-action">
                                <i class="fas fa-home"></i> Back to Dashboard
                            </a>
                        </div>
                    </div>
                    
                    <!-- Password Requirements -->
                    <div class="card mb-4">
                        <div class="card-header bg-white">
                            <h6 class="mb-0"><i class="fas fa-key"></i> Password Requirements</h6>
                        </div>
                        <div class="card-body">
                            <ul class="small mb-0">
                                <li>At least <?= PASSWORD_MIN_LENGTH ?> characters long</li>
                                <?php if (PASSWORD_REQUIRE_UPPERCASE): ?>
                                <li>One uppercase letter (A-Z)</li>
                                <?php endif; ?>
                                <?php if (PASSWORD_REQUIRE_LOWERCASE): ?>
                                <li>One lowercase letter (a-z)</li>
                                <?php endif; ?>
                                <?php if (PASSWORD_REQUIRE_NUMBER): ?>
                                <li>One number (0-9)</li>
                                <?php endif; ?>
                                <?php if (PASSWORD_REQUIRE_SPECIAL): ?>
                                <li>One special character (!@#$%^&*)</li>
                                <?php endif; ?>
                            </ul>
                        </div>
                    </div>
                    
                    <!-- Security Tips -->
                    <div class="card">
                        <div class="card-header bg-white">
                            <h6 class="mb-0"><i class="fas fa-shield-alt"></i> Security Tips</h6>
                        </div>
                        <div class="card-body">
                            <ul class="small mb-0">
                                <li>Use a strong, unique password</li>
                                <li>Change your password regularly</li>
                                <li>Never share your password</li>
                                <li>Log out when using shared computers</li>
                                <li>Be cautious of phishing attempts</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
</div>

<script>
// Password validation configuration from PHP
const passwordConfig = {
    minLength: <?= PASSWORD_MIN_LENGTH ?>,
    requireUppercase: <?= PASSWORD_REQUIRE_UPPERCASE ? 'true' : 'false' ?>,
    requireLowercase: <?= PASSWORD_REQUIRE_LOWERCASE ? 'true' : 'false' ?>,
    requireNumber: <?= PASSWORD_REQUIRE_NUMBER ? 'true' : 'false' ?>,
    requireSpecial: <?= PASSWORD_REQUIRE_SPECIAL ? 'true' : 'false' ?>
};

const newPasswordInput = document.getElementById('new_password');
const confirmPasswordInput = document.getElementById('confirm_password');
const submitBtn = document.getElementById('submit-btn');

let passwordValid = false;
let passwordsMatch = false;

// Real-time password validation
if (newPasswordInput) {
    newPasswordInput.addEventListener('input', function() {
        const password = this.value;
        
        if (password.length > 0) {
            document.getElementById('password-strength').style.display = 'block';
            document.getElementById('password-requirements').style.display = 'block';
            
            // Check each requirement
            let metRequirements = 0;
            let totalRequirements = 1; // Minimum length is always required
            
            // Length check
            const lengthMet = password.length >= passwordConfig.minLength;
            updateRequirement('req-length', lengthMet);
            if (lengthMet) metRequirements++;
            
            // Uppercase check
            if (passwordConfig.requireUppercase) {
                totalRequirements++;
                const uppercaseMet = /[A-Z]/.test(password);
                updateRequirement('req-uppercase', uppercaseMet);
                if (uppercaseMet) metRequirements++;
            }
            
            // Lowercase check
            if (passwordConfig.requireLowercase) {
                totalRequirements++;
                const lowercaseMet = /[a-z]/.test(password);
                updateRequirement('req-lowercase', lowercaseMet);
                if (lowercaseMet) metRequirements++;
            }
            
            // Number check
            if (passwordConfig.requireNumber) {
                totalRequirements++;
                const numberMet = /[0-9]/.test(password);
                updateRequirement('req-number', numberMet);
                if (numberMet) metRequirements++;
            }
            
            // Special character check
            if (passwordConfig.requireSpecial) {
                totalRequirements++;
                const specialMet = /[^A-Za-z0-9]/.test(password);
                updateRequirement('req-special', specialMet);
                if (specialMet) metRequirements++;
            }
            
            // Update strength bar
            const percentage = (metRequirements / totalRequirements) * 100;
            const strengthBar = document.getElementById('strength-bar');
            const strengthText = document.getElementById('strength-text');
            
            strengthBar.style.width = percentage + '%';
            
            if (percentage < 40) {
                strengthBar.className = 'progress-bar bg-danger';
                strengthText.textContent = 'Weak password';
                strengthText.className = 'text-danger';
                passwordValid = false;
            } else if (percentage < 80) {
                strengthBar.className = 'progress-bar bg-warning';
                strengthText.textContent = 'Medium password';
                strengthText.className = 'text-warning';
                passwordValid = false;
            } else {
                strengthBar.className = 'progress-bar bg-success';
                strengthText.textContent = 'Strong password';
                strengthText.className = 'text-success';
                passwordValid = (metRequirements === totalRequirements);
            }
        } else {
            document.getElementById('password-strength').style.display = 'none';
            document.getElementById('password-requirements').style.display = 'none';
            passwordValid = false;
        }
        
        // Check if confirm password matches
        if (confirmPasswordInput.value.length > 0) {
            checkPasswordMatch();
        }
        
        updateSubmitButton();
    });
}

// Real-time password match validation
if (confirmPasswordInput) {
    confirmPasswordInput.addEventListener('input', function() {
        checkPasswordMatch();
        updateSubmitButton();
    });
}

function updateRequirement(elementId, met) {
    const element = document.getElementById(elementId);
    if (element) {
        const span = element;
        const icon = span.querySelector('i');
        
        if (met) {
            span.className = 'text-success';
            icon.className = 'fas fa-check-circle';
        } else {
            span.className = 'text-muted';
            icon.className = 'fas fa-circle';
        }
    }
}

function checkPasswordMatch() {
    const password = newPasswordInput.value;
    const confirmPassword = confirmPasswordInput.value;
    const matchDiv = document.getElementById('password-match');
    const matchText = document.getElementById('match-text');
    
    if (confirmPassword.length > 0) {
        matchDiv.style.display = 'block';
        
        if (password === confirmPassword) {
            matchText.innerHTML = '<i class="fas fa-check-circle text-success"></i> Passwords match';
            matchText.className = 'text-success';
            confirmPasswordInput.classList.remove('is-invalid');
            confirmPasswordInput.classList.add('is-valid');
            passwordsMatch = true;
        } else {
            matchText.innerHTML = '<i class="fas fa-times-circle text-danger"></i> Passwords do not match';
            matchText.className = 'text-danger';
            confirmPasswordInput.classList.remove('is-valid');
            confirmPasswordInput.classList.add('is-invalid');
            passwordsMatch = false;
        }
    } else {
        matchDiv.style.display = 'none';
        confirmPasswordInput.classList.remove('is-valid', 'is-invalid');
        passwordsMatch = false;
    }
}

function updateSubmitButton() {
    if (passwordValid && passwordsMatch) {
        submitBtn.disabled = false;
        submitBtn.classList.remove('btn-secondary');
        submitBtn.classList.add('btn-primary');
    } else {
        submitBtn.disabled = true;
        submitBtn.classList.remove('btn-primary');
        submitBtn.classList.add('btn-secondary');
    }
}

// Password visibility toggle functionality
function setupPasswordToggle(toggleButtonId, passwordInputId, iconId) {
    const toggleBtn = document.getElementById(toggleButtonId);
    const passwordInput = document.getElementById(passwordInputId);
    const icon = document.getElementById(iconId);
    
    if (toggleBtn && passwordInput && icon) {
        toggleBtn.addEventListener('click', function(e) {
            e.preventDefault();
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                passwordInput.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        });
    }
}

// Setup all password toggles
setupPasswordToggle('toggle-current-password', 'current_password', 'toggle-current-icon');
setupPasswordToggle('toggle-new-password', 'new_password', 'toggle-new-icon');
setupPasswordToggle('toggle-confirm-password', 'confirm_password', 'toggle-confirm-icon');
</script>

<?php include 'includes/footer.php'; ?>
