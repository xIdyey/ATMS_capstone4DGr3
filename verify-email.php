<?php
require_once __DIR__ . '/init.php';
require_once INCLUDES_PATH . '/auth.php';

// Redirect if already logged in
if (isLoggedIn()) {
    header('Location: dashboard.php');
    exit();
}

$message = '';
$messageType = ''; // 'success' or 'error'
$verified = false;

// Check if token is provided
if (isset($_GET['token']) && !empty($_GET['token'])) {
    $token = sanitizeInput($_GET['token']);
    
    // Find user with this verification token
    $sql = "SELECT id, email, status, verification_token_expires FROM users 
            WHERE verification_token = ? AND status = 'pending'";
    $user = fetchOne($conn, $sql, "s", [$token]);
    
    if ($user) {
        // Check if token has expired
        $now = new DateTime();
        $expires = new DateTime($user['verification_token_expires']);
        
        if ($now > $expires) {
            $messageType = 'error';
            $message = 'Verification link has expired. Please contact the administrator to resend the verification email.';
        } else {
            // Token is valid, verify the user
            $update_sql = "UPDATE users 
                          SET status = 'active', 
                              email_verified_at = NOW(), 
                              verification_token = NULL, 
                              verification_token_expires = NULL 
                          WHERE id = ?";
            
            if (executeQuery($conn, $update_sql, "i", [$user['id']])) {
                // Log the verification
                logActivity($conn, $user['id'], 'email_verification', 'Email verified successfully');
                
                $verified = true;
                $messageType = 'success';
                $message = 'Your email has been verified successfully! You can now login to your account.';
            } else {
                $messageType = 'error';
                $message = 'An error occurred during verification. Please try again or contact support.';
            }
        }
    } else {
        $messageType = 'error';
        $message = 'Invalid or expired verification link. The account may already be verified.';
    }
} else {
    $messageType = 'error';
    $message = 'No verification token provided.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Email Verification - BPC Alumni Tracking Management System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="public/css/style.css" rel="stylesheet">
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
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2rem 0;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .verification-card {
            border-radius: 1.5rem;
            box-shadow: 0 15px 40px rgba(0,0,0,0.4);
            border: none;
            overflow: hidden;
            max-width: 600px;
            width: 100%;
        }
        .verification-header {
            background: linear-gradient(135deg, var(--primary-green) 0%, var(--dark-green) 100%);
            color: white;
            padding: 2rem;
            text-align: center;
        }
        .verification-body {
            background: white;
            padding: 3rem 2rem;
            text-align: center;
        }
        .success-icon {
            font-size: 5rem;
            color: var(--primary-green);
            margin-bottom: 1.5rem;
            animation: scaleIn 0.5s ease-out;
        }
        .error-icon {
            font-size: 5rem;
            color: #dc2626;
            margin-bottom: 1.5rem;
            animation: shake 0.5s ease-out;
        }
        @keyframes scaleIn {
            from {
                transform: scale(0);
                opacity: 0;
            }
            to {
                transform: scale(1);
                opacity: 1;
            }
        }
        @keyframes shake {
            0%, 100% { transform: translateX(0); }
            25% { transform: translateX(-10px); }
            75% { transform: translateX(10px); }
        }
        .btn-login {
            background: linear-gradient(135deg, var(--primary-green) 0%, var(--dark-green) 100%);
            border: none;
            color: white;
            padding: 0.8rem 2rem;
            font-weight: 600;
            transition: all 0.3s;
            border-radius: 0.5rem;
        }
        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(34, 197, 94, 0.4);
            color: white;
        }
        .btn-home {
            background: white;
            border: 2px solid var(--primary-green);
            color: var(--primary-green);
            padding: 0.8rem 2rem;
            font-weight: 600;
            transition: all 0.3s;
            border-radius: 0.5rem;
        }
        .btn-home:hover {
            background: var(--light-green);
            color: var(--dark-green);
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-8 col-lg-6">
                <div class="card verification-card">
                    <div class="verification-header">
                        <img src="public/images/bpc-logo.png" alt="BPC Logo" style="width: 70px; height: 70px; object-fit: contain; margin-bottom: 1rem;"
                             onerror="this.style.display='none';">
                        <h3 class="mb-2" style="font-weight: bold;">Email Verification</h3>
                        <p class="mb-0 opacity-90">Bulacan Polytechnic College</p>
                        <div style="background: var(--yellow-accent); height: 3px; width: 60px; margin: 1rem auto 0;"></div>
                    </div>
                    
                    <div class="verification-body">
                        <?php if ($messageType === 'success'): ?>
                            <div class="success-icon">
                                <i class="fas fa-check-circle"></i>
                            </div>
                            <h4 style="color: var(--dark-green); font-weight: bold; margin-bottom: 1rem;">
                                Verification Successful!
                            </h4>
                            <p style="color: #666; font-size: 1.1rem; margin-bottom: 2rem;">
                                <?= htmlspecialchars($message) ?>
                            </p>
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle"></i>
                                <strong>Next Step:</strong> Use your Gmail address and the password sent to your email to login.
                            </div>
                            <a href="login.php" class="btn btn-login btn-lg mt-3">
                                <i class="fas fa-sign-in-alt"></i> Login to Your Account
                            </a>
                        <?php else: ?>
                            <div class="error-icon">
                                <i class="fas fa-times-circle"></i>
                            </div>
                            <h4 style="color: #dc2626; font-weight: bold; margin-bottom: 1rem;">
                                Verification Failed
                            </h4>
                            <p style="color: #666; font-size: 1.1rem; margin-bottom: 2rem;">
                                <?= htmlspecialchars($message) ?>
                            </p>
                            <div class="alert alert-warning">
                                <i class="fas fa-exclamation-triangle"></i>
                                <strong>Need Help?</strong> Please contact the administrator if you continue to have issues.
                            </div>
                            <div class="mt-3">
                                <a href="index.php" class="btn btn-home me-2">
                                    <i class="fas fa-home"></i> Back to Home
                                </a>
                                <a href="login.php" class="btn btn-login">
                                    <i class="fas fa-sign-in-alt"></i> Try Login
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
