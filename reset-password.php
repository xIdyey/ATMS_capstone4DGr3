<?php
require_once __DIR__ . '/init.php';
require_once INCLUDES_PATH . '/auth.php';
require_once INCLUDES_PATH . '/validation.php';

// Redirect if already logged in
if (isLoggedIn()) {
    header('Location: dashboard.php');
    exit();
}

$error = '';
$success = '';
$token = $_GET['token'] ?? '';
$valid_token = false;

// Verify token
if ($token) {
    $reset = fetchOne($conn, "SELECT * FROM password_resets WHERE token = ? AND expires_at > NOW()", "s", [$token]);
    
    if ($reset) {
        $valid_token = true;
        
        // Handle password reset
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $password = $_POST['password'] ?? '';
            $confirm_password = $_POST['confirm_password'] ?? '';
            
            if (empty($password) || empty($confirm_password)) {
                $error = 'All fields are required.';
            } elseif ($password !== $confirm_password) {
                $error = 'Passwords do not match.';
            } elseif (!validatePassword($password)) {
                $error = 'Password must contain ' . getPasswordRequirements() . '.';
            } else {
                // Update password
                $hashed_password = hashPassword($password);
                $result = executeQuery($conn, "UPDATE users SET password = ? WHERE email = ?", 
                                      "ss", [$hashed_password, $reset['email']]);
                
                if ($result) {
                    // Delete the reset token
                    executeQuery($conn, "DELETE FROM password_resets WHERE token = ?", "s", [$token]);
                    
                    // Get user for logging
                    $user = fetchOne($conn, "SELECT id FROM users WHERE email = ?", "s", [$reset['email']]);
                    logActivity($conn, $user['id'], 'password_reset', "Password reset successfully");
                    
                    $success = 'Password reset successful! You can now login with your new password.';
                } else {
                    $error = 'Failed to reset password. Please try again.';
                }
            }
        }
    } else {
        $error = 'Invalid or expired reset link. Please request a new one.';
    }
} else {
    $error = 'No reset token provided.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password - BPC Alumni Tracking Management System</title>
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
        .reset-card {
            border-radius: 1.5rem;
            box-shadow: 0 15px 40px rgba(0,0,0,0.4);
            border: none;
            overflow: hidden;
            margin-top: 2rem;
        }
        .reset-header {
            background: linear-gradient(135deg, var(--primary-green) 0%, var(--dark-green) 100%);
            color: white;
            padding: 2.5rem 2rem;
        }
        .btn-reset-primary {
            background: linear-gradient(135deg, var(--primary-green) 0%, var(--dark-green) 100%);
            border: none;
            color: white;
            padding: 0.8rem;
            font-weight: 600;
            transition: all 0.3s;
        }
        .btn-reset-primary:hover {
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
    <a href="login.php" class="back-home">
        <i class="fas fa-arrow-left"></i> Back to Login
    </a>
    
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-6 col-lg-5">
                <div class="card reset-card">
                    <div class="reset-header text-center">
                        <img src="public/images/bpc-logo.png" alt="BPC Logo" style="width: 70px; height: 70px; object-fit: contain; margin-bottom: 1rem;"
                             onerror="this.style.display='none';">
                        <h3 class="mb-2" style="font-weight: bold;">Reset Your Password</h3>
                        <p class="mb-0 opacity-90">Bulacan Polytechnic College</p>
                        <div style="background: var(--yellow-accent); height: 3px; width: 60px; margin: 1rem auto 0;"></div>
                    </div>
                    
                    <div class="card-body p-4">
                        <?php if ($error): ?>
                            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                <i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($error) ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                            <?php if (!$valid_token): ?>
                                <div class="text-center mt-3">
                                    <a href="forgot-password.php" class="btn btn-reset-primary me-2">
                                        <i class="fas fa-redo"></i> Request New Link
                                    </a>
                                    <a href="login.php" class="btn btn-outline-success">
                                        <i class="fas fa-arrow-left"></i> Back to Login
                                    </a>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>
                        
                        <?php if ($success): ?>
                            <div class="alert" style="background: var(--light-green); border: 2px solid var(--primary-green); color: var(--dark-green);">
                                <div class="text-center">
                                    <i class="fas fa-check-circle" style="font-size: 3rem; color: var(--primary-green); margin-bottom: 1rem;"></i>
                                    <h5 style="color: var(--dark-green); font-weight: bold;">Password Reset Successful!</h5>
                                    <p><?= htmlspecialchars($success) ?></p>
                                </div>
                            </div>
                            <div class="text-center mt-3">
                                <a href="login.php" class="btn btn-reset-primary btn-lg">
                                    <i class="fas fa-sign-in-alt"></i> Login Now
                                </a>
                            </div>
                        <?php elseif ($valid_token): ?>
                            <form method="POST">
                                <div class="mb-3">
                                    <label for="password" class="form-label">
                                        <i class="fas fa-lock"></i> New Password
                                    </label>
                                    <div class="input-group">
                                        <input type="password" class="form-control form-control-lg" id="password" name="password" required
                                               placeholder="Enter new password" minlength="<?= PASSWORD_MIN_LENGTH ?>">
                                        <button class="btn btn-outline-secondary" type="button" id="togglePassword" 
                                                style="border: 1px solid #ced4da;">
                                            <i class="fas fa-eye" id="togglePasswordIcon"></i>
                                        </button>
                                    </div>
                                    <small class="text-muted"><i class="fas fa-info-circle"></i> <?= getPasswordRequirements() ?></small>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="confirm_password" class="form-label">
                                        <i class="fas fa-lock"></i> Confirm Password
                                    </label>
                                    <div class="input-group">
                                        <input type="password" class="form-control form-control-lg" id="confirm_password" name="confirm_password" required
                                               placeholder="Confirm new password">
                                        <button class="btn btn-outline-secondary" type="button" id="toggleConfirmPassword" 
                                                style="border: 1px solid #ced4da;">
                                            <i class="fas fa-eye" id="toggleConfirmPasswordIcon"></i>
                                        </button>
                                    </div>
                                </div>
                                
                                <button type="submit" class="btn btn-reset-primary btn-lg w-100 mb-3">
                                    <i class="fas fa-check"></i> Reset Password
                                </button>
                            </form>
                        <?php endif; ?>
                        
                        <?php if (!$success): ?>
                            <hr>
                            <div class="text-center">
                                <a href="login.php" class="btn btn-outline-success">
                                    <i class="fas fa-arrow-left"></i> Back to Login
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Toggle password visibility for new password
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
        
        // Toggle password visibility for confirm password
        const toggleConfirmPassword = document.getElementById('toggleConfirmPassword');
        const confirmPasswordInput = document.getElementById('confirm_password');
        const toggleConfirmPasswordIcon = document.getElementById('toggleConfirmPasswordIcon');
        
        if (toggleConfirmPassword) {
            toggleConfirmPassword.addEventListener('click', function() {
                const type = confirmPasswordInput.getAttribute('type') === 'password' ? 'text' : 'password';
                confirmPasswordInput.setAttribute('type', type);
                
                // Toggle icon
                if (type === 'text') {
                    toggleConfirmPasswordIcon.classList.remove('fa-eye');
                    toggleConfirmPasswordIcon.classList.add('fa-eye-slash');
                } else {
                    toggleConfirmPasswordIcon.classList.remove('fa-eye-slash');
                    toggleConfirmPasswordIcon.classList.add('fa-eye');
                }
            });
        }
        
        // Real-time password match validation
        if (passwordInput && confirmPasswordInput) {
            confirmPasswordInput.addEventListener('input', function() {
                if (this.value.length > 0) {
                    if (this.value === passwordInput.value) {
                        this.classList.remove('is-invalid');
                        this.classList.add('is-valid');
                    } else {
                        this.classList.remove('is-valid');
                        this.classList.add('is-invalid');
                    }
                } else {
                    this.classList.remove('is-valid', 'is-invalid');
                }
            });
        }
    </script>
</body>
</html>
