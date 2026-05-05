<?php
require_once __DIR__ . '/init.php';
require_once INCLUDES_PATH . '/auth.php';
require_once INCLUDES_PATH . '/email.php';

// Redirect if already logged in
if (isLoggedIn()) {
    header('Location: dashboard.php');
    exit();
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = sanitizeInput($_POST['identifier'] ?? '');
    
    if (empty($identifier)) {
        $error = 'Email or Student ID is required.';
    } else {
        // Check if user exists - try email first
        $user = fetchOne($conn, "SELECT u.id, u.email, CONCAT(ap.first_name, ' ', ap.last_name) as name FROM users u LEFT JOIN alumni_profiles ap ON u.id = ap.user_id WHERE u.email = ?", "s", [$identifier]);
        
        // If not found by email, try student ID (for alumni)
        if (!$user) {
            $sql = "SELECT u.id, u.email, CONCAT(ap.first_name, ' ', ap.last_name) as name FROM users u 
                    INNER JOIN alumni_profiles ap ON u.id = ap.user_id 
                    WHERE ap.student_id = ?";
            $user = fetchOne($conn, $sql, "s", [$identifier]);
        }
        
        if ($user) {
            // Generate reset token
            $token = bin2hex(random_bytes(32));
            $expires_at = date('Y-m-d H:i:s', strtotime('+1 hour'));
            
            // Use the email from the user record (important for student ID logins)
            $user_email = $user['email'];
            
            // Delete any existing tokens for this email
            executeQuery($conn, "DELETE FROM password_resets WHERE email = ?", "s", [$user_email]);
            
            // Insert new token
            $sql = "INSERT INTO password_resets (email, token, expires_at) VALUES (?, ?, ?)";
            $result = executeQuery($conn, $sql, "sss", [$user_email, $token, $expires_at]);
            
            if ($result) {
                // Log activity
                logActivity($conn, $user['id'], 'request_password_reset', "Requested password reset");
                
                // Send password reset email
                $user_name = $user['name'] ?? 'User';
                $email_sent = sendPasswordResetEmail($user_email, $user_name, $token);
                
                if ($email_sent) {
                    $success = "Password reset link has been sent to your email address. Please check your inbox (and spam folder) for the reset link. The link will expire in 1 hour.";
                } else {
                    $error = 'Failed to send reset email. Please try again or contact the administrator.';
                }
            } else {
                $error = 'Failed to process request. Please try again.';
            }
        } else {
            // Don't reveal that the email doesn't exist (security best practice)
            $success = "If an account exists with that email, a password reset link has been sent.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password - BPC ATMS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="<?= assetUrl('css/style.css') ?>" rel="stylesheet">
    <style>
        :root {
            --primary-green: #22c55e;
            --dark-green: #16a34a;
            --light-green: #dcfce7;
            --yellow-accent: #fde047;
        }
        body {
            background: linear-gradient(135deg, #16a34a 0%, #15803d 50%, #14532d 100%);
            min-height: 100vh;
            padding: 3rem 0;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            position: relative;
        }
        .forgot-card {
            border-radius: 1.5rem;
            box-shadow: 0 15px 40px rgba(0,0,0,0.4);
            border: none;
            margin-top: 3rem;
        }
        .btn-primary {
            background: linear-gradient(135deg, var(--primary-green) 0%, var(--dark-green) 100%);
            border: none;
        }
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(34, 197, 94, 0.4);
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
    </style>
</head>
<body>
    <a href="login.php" class="back-home">
        <i class="fas fa-arrow-left"></i> Back to Login
    </a>
    
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-5">
                <div class="card forgot-card">
                    <div class="card-body p-5">
                        <div class="text-center mb-4">
                            <i class="fas fa-key fa-3x mb-3" style="color: var(--primary-green);"></i>
                            <h3 style="color: var(--dark-green); font-weight: bold;">Forgot Password?</h3>
                            <p class="text-muted">Enter your email or student ID to receive a reset link</p>
                        </div>
                        
                        <?php if ($error): ?>
                            <div class="alert alert-danger">
                                <i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($error) ?>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($success): ?>
                            <div class="alert alert-success">
                                <i class="fas fa-check-circle"></i> <?= $success ?>
                            </div>
                            <div class="text-center mt-3">
                                <a href="login.php" class="btn btn-outline-secondary">
                                    <i class="fas fa-arrow-left"></i> Back to Login
                                </a>
                            </div>
                        <?php else: ?>
                            <form method="POST">
                                <div class="mb-3">
                                    <label for="identifier" class="form-label">Email or Student ID</label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="fas fa-user"></i></span>
                                        <input type="text" class="form-control" id="identifier" name="identifier" required
                                               placeholder="Enter your email or student ID">
                                    </div>
                                    <small class="text-muted">e.g., your@email.com or MA-12345678</small>
                                </div>
                                
                                <button type="submit" class="btn btn-primary w-100" style="padding: 0.8rem; font-weight: 600;">
                                    <i class="fas fa-paper-plane"></i> Send Reset Link
                                </button>
                            </form>
                            
                            <div class="text-center mt-3">
                                <a href="login.php" class="btn btn-outline-success">
                                    <i class="fas fa-arrow-left"></i> Back to Login
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="text-center mt-3">
                    <p style="color: white;">
                        Don't have an account? <a href="register.php" style="color: var(--yellow-accent); font-weight: 600; text-decoration: underline;">Register here</a>
                    </p>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
