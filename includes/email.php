<?php
/**
 * Email Helper Functions
 * Alumni Tracking Management System (ATMS)
 */

// Load email configuration
require_once __DIR__ . '/../config/email_config.php';

// Load PHPMailer if available
if (file_exists(__DIR__ . '/../vendor/autoload.php')) {
    require_once __DIR__ . '/../vendor/autoload.php';
}

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

/**
 * Generate a secure verification token
 * @return string Generated token
 */
function generateVerificationToken() {
    return bin2hex(random_bytes(32)); // 64 character token
}

/**
 * Generate a secure random password
 * @param int $length Password length
 * @return string Generated password
 */
function generateSecurePassword($length = 12) {
    $uppercase = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $lowercase = 'abcdefghijklmnopqrstuvwxyz';
    $numbers = '0123456789';
    $special = '!@#$%^&*';
    
    $all = $uppercase . $lowercase . $numbers . $special;
    
    $password = '';
    // Ensure at least one of each type
    $password .= $uppercase[random_int(0, strlen($uppercase) - 1)];
    $password .= $lowercase[random_int(0, strlen($lowercase) - 1)];
    $password .= $numbers[random_int(0, strlen($numbers) - 1)];
    $password .= $special[random_int(0, strlen($special) - 1)];
    
    // Fill the rest randomly
    for ($i = 4; $i < $length; $i++) {
        $password .= $all[random_int(0, strlen($all) - 1)];
    }
    
    // Shuffle the password
    return str_shuffle($password);
}

/**
 * Send email using PHPMailer with SMTP or fallback to PHP mail()
 * @param string $to Recipient email
 * @param string $subject Email subject
 * @param string $htmlBody HTML body content
 * @param string $plainBody Plain text body (optional)
 * @return bool Success status
 */
function sendEmail($to, $subject, $htmlBody, $plainBody = '') {
    // Check if PHPMailer is available and SMTP is enabled
    if (defined('SMTP_ENABLED') && SMTP_ENABLED && class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
        return sendEmailViaSMTP($to, $subject, $htmlBody, $plainBody);
    } else {
        // Fallback to PHP mail() function
        return sendEmailViaPHPMail($to, $subject, $htmlBody);
    }
}

/**
 * Send email using PHPMailer with SMTP
 * @param string $to Recipient email
 * @param string $subject Email subject
 * @param string $htmlBody HTML body content
 * @param string $plainBody Plain text body (optional)
 * @return bool Success status
 */
function sendEmailViaSMTP($to, $subject, $htmlBody, $plainBody = '') {
    try {
        $mail = new PHPMailer(true);
        
        // Server settings
        $mail->isSMTP();
        $mail->Host       = SMTP_HOST;
        $mail->SMTPAuth   = SMTP_AUTH;
        $mail->Username   = SMTP_USERNAME;
        $mail->Password   = SMTP_PASSWORD;
        $mail->SMTPSecure = SMTP_SECURE;
        $mail->Port       = SMTP_PORT;
        $mail->CharSet    = 'UTF-8';
        $mail->Encoding   = 'quoted-printable'; // Better spam score than base64
        
        // Enable verbose debug output (comment out in production)
        // $mail->SMTPDebug = SMTP::DEBUG_SERVER;
        
        // Recipients - Use consistent organizational name
        $mail->setFrom(MAIL_FROM_EMAIL, MAIL_FROM_NAME);
        $mail->addAddress($to);
        $mail->addReplyTo(MAIL_REPLY_TO, MAIL_FROM_NAME);
        
        // Headers for better deliverability
        $mail->Priority = 3; // Normal priority
        $mail->XMailer = ' '; // Hide X-Mailer to avoid detection
        
        // DKIM signing happens automatically when using Gmail SMTP
        // SPF check passes when using Gmail's servers
        
        // Content
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $htmlBody;
        $mail->AltBody = $plainBody ?: strip_tags($htmlBody);
        
        // Send email
        $success = $mail->send();
        
        if ($success) {
            error_log("Email sent successfully via SMTP to: $to - Subject: $subject");
        }
        
        return $success;
        
    } catch (Exception $e) {
        error_log("PHPMailer Error: {$mail->ErrorInfo}");
        error_log("Exception: {$e->getMessage()}");
        return false;
    }
}

/**
 * Send email using PHP mail() function (fallback)
 * @param string $to Recipient email
 * @param string $subject Email subject
 * @param string $htmlBody HTML body content
 * @return bool Success status
 */
function sendEmailViaPHPMail($to, $subject, $htmlBody) {
    // Set headers
    $headers = [];
    $headers[] = 'MIME-Version: 1.0';
    $headers[] = 'Content-type: text/html; charset=utf-8';
    $headers[] = 'From: ' . MAIL_FROM_NAME . ' <' . MAIL_FROM_EMAIL . '>';
    $headers[] = 'Reply-To: ' . MAIL_REPLY_TO;
    $headers[] = 'X-Mailer: PHP/' . phpversion();
    $headers[] = 'X-Entity-Ref-ID: BPC-ATMS-' . time();
    // DO NOT use Precedence: bulk or Auto-Submitted for transactional emails
    
    // Send email
    $success = mail($to, $subject, $htmlBody, implode("\r\n", $headers));
    
    // Log email attempt
    if ($success) {
        error_log("Email sent successfully via PHP mail() to: $to - Subject: $subject");
    } else {
        error_log("Failed to send email to: $to - Subject: $subject");
    }
    
    return $success;
}

/**
 * Send registration email with auto-generated password and verification link
 * @param string $email User email
 * @param string $name User full name
 * @param string $password Generated password
 * @param string $studentId Student ID
 * @param string $verificationToken Verification token
 * @return bool Success status
 */
function sendRegistrationEmail($email, $name, $password, $studentId, $verificationToken = null) {
    // Simple, non-promotional subject line
    $firstName = explode(' ', $name)[0];
    $subject = 'Welcome to BPC Alumni System';
    
    // Generate verification link if token is provided
    $verificationLink = '';
    $verificationSection = '';
    if ($verificationToken) {
        $verificationLink = BASE_URL . '/verify-email.php?token=' . urlencode($verificationToken);
        $verificationSection = '
                <table width="100%" cellpadding="0" cellspacing="0" style="margin: 22px 0;">
                    <tr>
                        <td style="background: #e8f5e9; padding: 25px 20px; border: 1px solid #a5d6a7; text-align: center;">
                            <p style="margin: 0 0 18px 0; color: #333333; font-size: 14px;">Please activate your account by clicking the button below:</p>
                            <table cellpadding="0" cellspacing="0" style="margin: 0 auto;">
                                <tr>
                                    <td style="background: #16a34a; padding: 0;">
                                        <a href="' . $verificationLink . '" style="display: inline-block; background: #16a34a; color: #ffffff; font-size: 15px; text-decoration: none; padding: 13px 35px;">Activate My Account</a>
                                    </td>
                                </tr>
                            </table>
                            <p style="margin: 15px 0 0 0; color: #666666; font-size: 12px;">This activation link will expire in 24 hours.</p>
                        </td>
                    </tr>
                </table>';
    }
    
    $linkSection = '';
    if ($verificationLink) {
        $linkSection = '
                <p style="color: #666666; font-size: 12px; margin-top: 20px;">If the button doesn\'t work, copy and paste this link:<br>
                <a href="' . $verificationLink . '" style="color: #16a34a; word-break: break-all; text-decoration: underline;">' . $verificationLink . '</a></p>';
    } else {
        $linkSection = '
                <center>
                    <a href="' . BASE_URL . '/login.php" class="button">Login to Your Account</a>
                </center>';
    }
    
    // Clean plain text version
    $plainText = "Hello " . $name . ",\n\n";
    $plainText .= "Your account for the BPC Alumni System has been created.\n\n";
    $plainText .= "Login Details:\n";
    $plainText .= "Student ID: " . $studentId . "\n";
    $plainText .= "Email: " . $email . "\n";
    $plainText .= "Password: " . $password . "\n\n";
    if ($verificationToken) {
        $verificationLink = BASE_URL . '/verify-email.php?token=' . urlencode($verificationToken);
        $plainText .= "Activate your account:\n";
        $plainText .= $verificationLink . "\n\n";
        $plainText .= "This link expires in 24 hours.\n\n";
    }
    $plainText .= "After logging in, please change your password.\n\n";
    $plainText .= "If you did not request this account, please ignore this email.\n\n";
    $plainText .= "Thank you,\nBPC Alumni System\nBulacan Polytechnic College";
    
    // Create simple, trustworthy HTML email
    $activationText = '';
    if ($verificationToken) {
        $verificationLink = BASE_URL . '/verify-email.php?token=' . urlencode($verificationToken);
        $activationText = '<div style="margin: 20px 0; padding: 20px; background: #f8f9fa; border: 1px solid #dee2e6; border-radius: 4px;">
                <p style="margin: 0 0 15px 0; font-size: 14px; color: #333333;">To complete your registration, please verify your email address:</p>
                <p style="margin: 0;"><a href="' . $verificationLink . '" style="color: #0066cc; text-decoration: underline;">' . $verificationLink . '</a></p>
                <p style="margin: 10px 0 0 0; font-size: 12px; color: #666666;">This link will expire in 24 hours.</p>
            </div>';
    }
    
    $htmlBody = '
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
</head>
<body style="font-family: Arial, sans-serif; font-size: 14px; line-height: 1.5; color: #000000; margin: 0; padding: 20px;">
    <div style="max-width: 600px; margin: 0 auto; background: #ffffff;">
        <div style="background: #16a34a; padding: 20px; text-align: center;">
            <h2 style="margin: 0; color: #ffffff; font-size: 20px;">BPC Alumni System</h2>
        </div>
        
        <div style="padding: 30px; border: 1px solid #e0e0e0;">
            <p>Hello ' . htmlspecialchars($name) . ',</p>
            
            <p>Your account has been created. Here are your login details:</p>
            
            <div style="background: #f5f5f5; padding: 15px; margin: 15px 0;">
                <p style="margin: 5px 0;"><strong>Student ID:</strong> ' . htmlspecialchars($studentId) . '</p>
                <p style="margin: 5px 0;"><strong>Email:</strong> ' . htmlspecialchars($email) . '</p>
                <p style="margin: 5px 0;"><strong>Password:</strong> ' . htmlspecialchars($password) . '</p>
            </div>
            
            ' . $activationText . '
            
            <p>Please change your password after logging in.</p>
            
            <p style="margin-top: 30px; font-size: 12px; color: #666666;">
                Bulacan Polytechnic College<br>
                Alumni Tracking Management System
            </p>
        </div>
    </div>
</body>
</html>
    ';
    
    return sendEmail($email, $subject, $htmlBody, $plainText);
}

/**
 * Validate if email is a Gmail address
 * @param string $email Email to validate
 * @return bool True if valid Gmail
 */
function isGmailAddress($email) {
    $email = strtolower(trim($email));
    return preg_match('/^[a-z0-9._%+-]+@gmail\.com$/i', $email) === 1;
}

/**
 * Send password reset email
 * @param string $email User email
 * @param string $name User name
 * @param string $resetToken Reset token
 * @return bool Success status
 */
function sendPasswordResetEmail($email, $name, $resetToken) {
    $resetLink = BASE_URL . '/reset-password.php?token=' . urlencode($resetToken);
    $subject = 'Password Reset Request - BPC Alumni System';
    
    $htmlBody = '
    <!DOCTYPE html>
    <html>
    <head>
        <style>
            body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
            .container { max-width: 600px; margin: 0 auto; padding: 20px; }
            .header { background: #16a34a; color: white; padding: 20px; text-align: center; }
            .content { background: #f9f9f9; padding: 30px; border: 1px solid #ddd; }
            .button { display: inline-block; background: #16a34a; color: white; padding: 12px 30px; text-decoration: none; border-radius: 5px; margin: 20px 0; }
            .footer { background: #f3f4f6; padding: 15px; text-align: center; font-size: 12px; color: #666; }
        </style>
    </head>
    <body>
        <div class="container">
            <div class="header">
                <h2>Password Reset Request</h2>
            </div>
            <div class="content">
                <p>Hello ' . htmlspecialchars($name) . ',</p>
                <p>We received a request to reset your password. Click the button below to create a new password:</p>
                <center>
                    <a href="' . $resetLink . '" class="button">Reset Password</a>
                </center>
                <p><small>Or copy this link: ' . $resetLink . '</small></p>
                <p>This link will expire in 1 hour.</p>
                <p>If you did not request this reset, please ignore this email.</p>
            </div>
            <div class="footer">
                <p>BPC Alumni System &copy; ' . date('Y') . '</p>
            </div>
        </div>
    </body>
    </html>
    ';
    
    return sendEmail($email, $subject, $htmlBody);
}

/**
 * Send invitation email to prospective alumni
 * @param string $email Recipient email
 * @param string $invitationToken Unique invitation token
 * @param int $expiryDays Number of days until expiration
 * @return bool Success status
 */
function sendInvitationEmail($email, $invitationToken, $expiryDays = 14) {
    // Generate invitation link
    $invitationLink = BASE_URL . '/register.php?invite=' . urlencode($invitationToken);
    
    // Generic greeting
    $name = 'there';
    
    // Simple, non-promotional subject line (similar to verification email)
    $subject = 'Complete Your BPC Alumni Registration';
    
    // Clean plain text version
    $plainText = "Hello " . $name . ",\n\n";
    $plainText .= "You have been invited to register for the Bulacan Polytechnic College Alumni System.\n\n";
    $plainText .= "Complete your registration:\n";
    $plainText .= $invitationLink . "\n\n";
    $plainText .= "This link expires in " . $expiryDays . " days.\n\n";
    $plainText .= "After registration, you will receive a verification email to activate your account.\n\n";
    $plainText .= "If you did not request this invitation, you may safely ignore this email.\n\n";
    $plainText .= "Thank you,\nBPC Alumni System\nBulacan Polytechnic College";
    
    // Simple, trustworthy HTML email (matching registration email style)
    $htmlBody = '
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
</head>
<body style="font-family: Arial, sans-serif; font-size: 14px; line-height: 1.5; color: #000000; margin: 0; padding: 20px;">
    <div style="max-width: 600px; margin: 0 auto; background: #ffffff;">
        <div style="background: #16a34a; padding: 20px; text-align: center;">
            <h2 style="margin: 0; color: #ffffff; font-size: 20px;">BPC Alumni System</h2>
        </div>
        
        <div style="padding: 30px; border: 1px solid #e0e0e0;">
            <p>Hello ' . $name . ',</p>
            
            <p>You have been invited to register for the Bulacan Polytechnic College Alumni Tracking Management System.</p>
            
            <p>To complete your registration, please click the link below:</p>
            
            <div style="margin: 20px 0; padding: 20px; background: #f8f9fa; border: 1px solid #dee2e6; border-radius: 4px;">
                <p style="margin: 0 0 15px 0; font-size: 14px; color: #333333;">Click here to register:</p>
                <p style="margin: 0;"><a href="' . $invitationLink . '" style="color: #0066cc; text-decoration: underline;">' . $invitationLink . '</a></p>
                <p style="margin: 10px 0 0 0; font-size: 12px; color: #666666;">This link will expire in ' . $expiryDays . ' days.</p>
            </div>
            
            <p><strong>What happens next?</strong></p>
            <ul style="color: #333333; line-height: 1.8;">
                <li>Click the registration link above</li>
                <li>Fill out the registration form with your details</li>
                <li>You will receive a verification email to activate your account</li>
                <li>Verify your email and login to access the system</li>
            </ul>
            
            <p style="font-size: 13px; color: #666666;">If you did not expect this invitation, you may safely ignore this email.</p>
            
            <p style="margin-top: 30px; font-size: 12px; color: #666666;">
                Bulacan Polytechnic College<br>
                Alumni Tracking Management System
            </p>
        </div>
    </div>
</body>
</html>
    ';
    
    return sendEmail($email, $subject, $htmlBody, $plainText);
}
?>
