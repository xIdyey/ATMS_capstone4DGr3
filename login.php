<?php
require_once __DIR__ . '/init.php';
require_once INCLUDES_PATH . '/auth.php';

// Redirect if already logged in
if (isLoggedIn()) {
    header('Location: dashboard.php');
    exit();
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login_identifier = sanitizeInput($_POST['login_identifier'] ?? '');
    $password = $_POST['password'] ?? '';
    
    if (empty($login_identifier) || empty($password)) {
        $error = 'Please enter both email/student ID and password.';
    } else {
        // Check user credentials - allow login with email OR student ID
        // First try to find user by email (regardless of status)
        $sql = "SELECT u.* FROM users u WHERE u.email = ?";
        $user = fetchOne($conn, $sql, "s", [$login_identifier]);
        
        // If not found by email, try to find by student ID (for alumni)
        if (!$user) {
            $sql = "SELECT u.* FROM users u 
                    INNER JOIN alumni_profiles ap ON u.id = ap.user_id 
                    WHERE ap.student_id = ?";
            $user = fetchOne($conn, $sql, "s", [$login_identifier]);
        }
        
        if ($user && verifyPassword($password, $user['password'])) {
            // Check if email is verified (if REQUIRE_EMAIL_VERIFICATION is enabled)
            if (defined('REQUIRE_EMAIL_VERIFICATION') && REQUIRE_EMAIL_VERIFICATION && $user['status'] === 'pending' && empty($user['email_verified_at'])) {
                $error = 'Please verify your email address before logging in. Check your email for the verification link.';
                logActivity($conn, $user['id'], 'unverified_login_attempt', 'Login attempt for unverified email: ' . $login_identifier);
            } elseif ($user['status'] === 'pending') {
                $error = 'Your account is pending approval by an administrator. Please wait for verification.';
                logActivity($conn, $user['id'], 'pending_login_attempt', 'Login attempt for pending account: ' . $login_identifier);
            } elseif ($user['status'] === 'suspended') {
                // Show detailed suspension reason
                $suspension_info = '';
                if (!empty($user['suspension_reason'])) {
                    $suspension_info = '<br><br><strong>Reason:</strong><br>' . nl2br(htmlspecialchars($user['suspension_reason']));
                }
                if (!empty($user['suspended_at'])) {
                    $suspension_info .= '<br><br><small class="text-muted">Suspended on: ' . date('F d, Y \a\t g:i A', strtotime($user['suspended_at'])) . '</small>';
                }
                $error = '<strong>Your account has been suspended.</strong>' . $suspension_info . '<br><br>If you believe this is an error or need assistance, please email the administrator at: <a href="mailto:bpcatmsadmin@gmail.com" class="alert-link"><strong>bpcatmsadmin@gmail.com</strong></a>';
                logActivity($conn, $user['id'], 'suspended_login_attempt', 'Login attempt for suspended account: ' . $login_identifier);
            } elseif ($user['status'] === 'inactive') {
                $error = 'Your account has been deactivated. Please contact the administrator.';
                logActivity($conn, $user['id'], 'inactive_login_attempt', 'Login attempt for inactive account: ' . $login_identifier);
            } elseif ($user['status'] === 'active') {
                loginUser($conn, $user);
                
                // Redirect to intended page or dashboard
                $redirect = $_SESSION['redirect_after_login'] ?? 'dashboard.php';
                unset($_SESSION['redirect_after_login']);
                header("Location: $redirect");
                exit();
            } else {
                $error = 'Invalid account status. Please contact the administrator.';
            }
        } else {
            $error = 'Invalid email/student ID or password.';
            logActivity($conn, null, 'failed_login', 'Failed login attempt for: ' . $login_identifier);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - BPC Alumni Tracking Management System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="public/css/style.css" rel="stylesheet">
    <style>
        :root {
            --primary-green: #22c55e;
            --dark-green: #16a34a;
            --light-green: #dcfce7;
            --yellow-accent: #fde047;
            --bg-light: #f0fdf4;
        }
        body {
            background: linear-gradient(135deg, #16a34a 0%, #15803d 50%, #14532d 100%);
            min-height: 100vh;
            padding: 3rem 0;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            position: relative;
        }
        .login-card {
            border-radius: 1.5rem;
            box-shadow: 0 15px 40px rgba(0,0,0,0.4);
            border: none;
            overflow: hidden;
            margin-top: 2rem;
        }
        .login-header {
            background: linear-gradient(135deg, var(--primary-green) 0%, var(--dark-green) 100%);
            color: white;
            padding: 2.5rem 2rem;
        }
        .btn-login-primary {
            background: linear-gradient(135deg, var(--primary-green) 0%, var(--dark-green) 100%);
            border: none;
            color: white;
            padding: 0.8rem;
            font-weight: 600;
            transition: all 0.3s;
        }
        .btn-login-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(34, 197, 94, 0.4);
            color: white;
        }
        .form-control:focus {
            border-color: var(--primary-green);
            box-shadow: 0 0 0 0.2rem rgba(34, 197, 94, 0.25);
        }
        .back-home {
            position: absolute;
            top: 2rem;
            left: 2rem;
            color: white;
            text-decoration: none;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.3s;
        }
        .back-home:hover {
            color: var(--yellow-accent);
        }
        /* Hide browser's native password reveal icon */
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
    </style>
</head>
<body>
    <a href="index.php" class="back-home">
        <i class="fas fa-arrow-left"></i> Back to Home
    </a>
    
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-6 col-lg-5">
                <div class="card login-card">
                    <div class="login-header text-center">
                        <img src="public/images/bpc-logo.png" alt="BPC Logo" style="width: 80px; height: 80px; object-fit: contain; margin-bottom: 1rem;"
                             onerror="this.style.display='none';">
                        <h3 class="mb-2" style="font-weight: bold;">BULACAN POLYTECHNIC COLLEGE</h3>
                        <p class="mb-0 opacity-90" style="font-size: 1rem;">Alumni Tracking Management System</p>
                        <div style="background: var(--yellow-accent); height: 3px; width: 60px; margin: 1rem auto 0;"></div>
                    </div>
                    
                    <div class="card-body p-4">
                        <?php if ($error): ?>
                            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                <i class="fas fa-exclamation-triangle"></i> <?= $error ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>
                        
                        <form method="POST" action="">
                            <div class="mb-3">
                                <label for="login_identifier" class="form-label">
                                    <i class="fas fa-user"></i> Email or Student ID
                                </label>
                                <input type="text" class="form-control form-control-lg" id="login_identifier" name="login_identifier" 
                                       required value="<?= htmlspecialchars($login_identifier ?? '') ?>" 
                                       placeholder="Enter your email or student ID">
                                <small class="text-muted">Alumni can login using email or student ID (e.g., MA-12345678)</small>
                            </div>
                            
                            <div class="mb-3">
                                <label for="password" class="form-label">
                                    <i class="fas fa-lock"></i> Password
                                </label>
                                <div class="input-group">
                                    <input type="password" class="form-control form-control-lg" id="password" name="password" 
                                           required placeholder="Enter your password">
                                    <button class="btn btn-outline-secondary" type="button" id="togglePassword" 
                                            style="border: 1px solid #ced4da;">
                                        <i class="fas fa-eye" id="togglePasswordIcon"></i>
                                    </button>
                                </div>
                            </div>
                            
                            <div class="mb-3 form-check">
                                <input type="checkbox" class="form-check-input" id="remember">
                                <label class="form-check-label" for="remember">Remember me</label>
                            </div>
                            
                            <button type="submit" class="btn btn-login-primary btn-lg w-100 mb-3">
                                <i class="fas fa-sign-in-alt"></i> Login to Your Account
                            </button>
                        </form>
                        
                        <div class="text-center mb-3">
                            <a href="forgot-password.php" class="text-decoration-none" style="color: var(--dark-green); font-weight: 600;">
                                <i class="fas fa-key"></i> Forgot Password?
                            </a>
                        </div>
                        
                        <hr>
                        
                        <div class="text-center">
                            <p class="mb-2" style="color: #666;">Don't have an account?</p>
                            <a href="register.php" class="btn btn-outline-success">
                                <i class="fas fa-user-plus"></i> Create an Account
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Toggle password visibility
        const togglePassword = document.getElementById('togglePassword');
        const passwordInput = document.getElementById('password');
        const togglePasswordIcon = document.getElementById('togglePasswordIcon');
        
        if (togglePassword) {
            togglePassword.addEventListener('click', function() {
                const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
                passwordInput.setAttribute('type', type);
                
                // Toggle icon
                if (type === 'text') {
                    togglePasswordIcon.classList.remove('fa-eye');
                    togglePasswordIcon.classList.add('fa-eye-slash');
                } else {
                    togglePasswordIcon.classList.remove('fa-eye-slash');
                    togglePasswordIcon.classList.add('fa-eye');
                }
            });
        }
        
        // Student ID validation and formatting
        const loginIdentifier = document.getElementById('login_identifier');
        if (loginIdentifier) {
            loginIdentifier.addEventListener('input', function(e) {
                let value = e.target.value.toUpperCase();
                
                // If it looks like a student ID (starts with MA), enforce format
                if (value.startsWith('MA')) {
                    // Remove any non-digit characters after MA
                    value = 'MA' + value.substring(2).replace(/\D/g, '');
                    
                    // Limit to MA + 8 digits
                    if (value.length > 10) {
                        value = value.substring(0, 10);
                    }
                    
                    e.target.value = value;
                }
            });
            
            // Validate on form submit
            const form = loginIdentifier.closest('form');
            if (form) {
                form.addEventListener('submit', function(e) {
                    const value = loginIdentifier.value.trim();
                    
                    // If it starts with MA, validate format
                    if (value.startsWith('MA')) {
                        const pattern = /^MA\d{8}$/;
                        if (!pattern.test(value)) {
                            e.preventDefault();
                            alert('Invalid Student ID format. Must be MA followed by exactly 8 digits (e.g., MA12345678)');
                            loginIdentifier.focus();
                        }
                    }
                });
            }
        }
    </script>
</body>
</html>
