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
$invitation_data = null;
$invitation_token = $_GET['invite'] ?? '';

// Check if invitation token is provided
if (!empty($invitation_token)) {
    // Validate invitation token
    $invitation = fetchOne($conn, 
        "SELECT * FROM alumni_email_invitations 
         WHERE invitation_token = ? 
         AND status = 'pending' 
         AND expires_at > NOW()", 
        "s", 
        [$invitation_token]
    );
    
    if ($invitation) {
        // Valid invitation found
        $invitation_data = $invitation;
    } else {
        // Check if token exists but is expired or already used
        $expired_invitation = fetchOne($conn, 
            "SELECT * FROM alumni_email_invitations WHERE invitation_token = ?", 
            "s", 
            [$invitation_token]
        );
        
        if ($expired_invitation) {
            if ($expired_invitation['status'] === 'registered') {
                $error = 'This invitation has already been used. Please login with your existing account.';
            } elseif ($expired_invitation['expires_at'] < date('Y-m-d H:i:s')) {
                $error = 'This invitation link has expired. Please contact the administrator for a new invitation.';
            }
        } else {
            $error = 'Invalid invitation link. Please contact the administrator.';
        }
    }
}

// Create uploads directory if it doesn't exist
if (!file_exists('uploads/graduation_proofs')) {
    mkdir('uploads/graduation_proofs', 0777, true);
}

// Fetch courses for dropdown
$courses = fetchAll($conn, "SELECT id, name, code FROM courses WHERE status = 'active' ORDER BY name");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = sanitizeInput($_POST['email'] ?? '');
    $first_name = sanitizeInput($_POST['first_name'] ?? '');
    $middle_name = sanitizeInput($_POST['middle_name'] ?? '');
    $last_name = sanitizeInput($_POST['last_name'] ?? '');
    $date_of_birth = sanitizeInput($_POST['date_of_birth'] ?? '');
    $student_id = sanitizeInput($_POST['student_id'] ?? '');
    $batch_year = $_POST['batch_year'] ?? '';
    $course_id = $_POST['course_id'] ?? '';
    $section = sanitizeInput($_POST['section'] ?? '');
    $phone = sanitizeInput($_POST['phone'] ?? '');
    
    // Employment fields
    $is_employed = isset($_POST['is_employed']) && $_POST['is_employed'] == '1' ? 1 : 0;
    $date_employed = sanitizeInput($_POST['date_employed'] ?? '');
    $current_position = sanitizeInput($_POST['current_position'] ?? '');
    $employer_name = sanitizeInput($_POST['employer_name'] ?? '');
    $company_name = sanitizeInput($_POST['company_name'] ?? '');
    $company_address = sanitizeInput($_POST['company_address'] ?? '');
    $work_classification = sanitizeInput($_POST['work_classification'] ?? '');
    $work_classification_other = sanitizeInput($_POST['work_classification_other'] ?? '');
    $monthly_income = $_POST['monthly_income'] ?? '';
    $course_job_match = null;
    
    // Handle file upload
    $graduation_proof = null;
    if (isset($_FILES['graduation_proof']) && $_FILES['graduation_proof']['error'] === UPLOAD_ERR_OK) {
        $file = $_FILES['graduation_proof'];
        $allowed_types = ['image/jpeg', 'image/jpg', 'image/png', 'application/pdf'];
        $max_size = 5 * 1024 * 1024; // 5MB
        
        if (!in_array($file['type'], $allowed_types)) {
            $error = 'Invalid file type. Only JPG, PNG, and PDF files are allowed.';
        } elseif ($file['size'] > $max_size) {
            $error = 'File size exceeds 5MB limit.';
        } else {
            $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
            $filename = 'proof_' . time() . '_' . uniqid() . '.' . $extension;
            $upload_path = 'uploads/graduation_proofs/' . $filename;
            
            if (move_uploaded_file($file['tmp_name'], $upload_path)) {
                $graduation_proof = $upload_path;
            } else {
                $error = 'Failed to upload file. Please try again.';
            }
        }
    }
    
    // Validation - Check critical fields first
    if (empty($error) && (empty($email) || empty($first_name) || empty($last_name) || empty($date_of_birth) || empty($student_id) || empty($batch_year) || empty($course_id))) {
        $error = 'All required fields must be filled.';
    } elseif (!isValidEmail($email)) {
        $error = 'Invalid email format. Please enter a valid email address.';
    } elseif (empty($error)) {
        // Check if email already exists (early check to avoid processing invalid data)
        $check_email = fetchOne($conn, "SELECT id FROM users WHERE email = ?", "s", [$email]);
        if ($check_email) {
            $error = 'This email address is already registered. Please use a different email or try logging in.';
        }
    }
    
    // Continue validation if no error
    if (empty($error) && !preg_match('/^MA\d{8}$/', $student_id)) {
        $error = 'Invalid Student ID format. Must be MA + 8 digits.';
    } elseif (empty($error) && !empty($date_of_birth)) {
        // Validate birthdate format and ensure it's not in the future
        $date = DateTime::createFromFormat('Y-m-d', $date_of_birth);
        if (!$date || $date->format('Y-m-d') !== $date_of_birth) {
            $error = 'Invalid birthdate format. Please use YYYY-MM-DD format.';
        } elseif ($date > new DateTime()) {
            $error = 'Birthdate cannot be in the future.';
        } elseif ($date < new DateTime('1900-01-01')) {
            $error = 'Birthdate must be after January 1, 1900.';
        }
    } elseif (!empty($phone) && !preg_match('/^[0-9]{10,11}$/', $phone)) {
        $error = 'Contact number must be 10-11 digits.';
    } elseif ($is_employed) {
        // Validate employment fields if employed
        if (empty($date_employed) || empty($current_position) || empty($employer_name) || empty($company_name) || empty($company_address) || empty($work_classification) || empty($monthly_income)) {
            $error = 'All employment fields are required when you indicate you are employed.';
        } elseif ($date_employed > date('Y-m-d')) {
            $error = 'Date employed cannot be in the future.';
        } elseif ($work_classification == 'Others' && empty($work_classification_other)) {
            $error = 'Please specify the work classification.';
        }
    }
    
    if (empty($error)) {
        // Verify Student ID exists in valid_student_ids table and get associated data
        $valid_id = fetchOne($conn, "SELECT vs.*, c.id as course_db_id, c.name as course_name, c.code as course_code 
                                      FROM valid_student_ids vs 
                                      LEFT JOIN courses c ON (TRIM(vs.course) = TRIM(c.name) OR TRIM(vs.course) = TRIM(c.code) OR vs.course LIKE CONCAT('%', c.code, '%'))
                                      WHERE vs.student_id = ? AND vs.is_used = FALSE", "s", [$student_id]);
        
        if (!$valid_id) {
            $error = 'Invalid Student ID or this ID has already been used for registration. Please contact the administrator if you believe this is an error.';
        } else {
            // Verify personal details match the Student ID record
            $verification_errors = [];
            
            // Check first name (case-insensitive)
            if (!empty($valid_id['first_name']) && strcasecmp(trim($first_name), trim($valid_id['first_name'])) !== 0) {
                $verification_errors[] = 'First name does not match our records';
            }
            
            // Check last name (case-insensitive)
            if (!empty($valid_id['last_name']) && strcasecmp(trim($last_name), trim($valid_id['last_name'])) !== 0) {
                $verification_errors[] = 'Last name does not match our records';
            }
            
            // Check birthdate - normalize both dates for comparison
            if (!empty($valid_id['birthdate'])) {
                $input_date = date('Y-m-d', strtotime($date_of_birth));
                $db_date = date('Y-m-d', strtotime($valid_id['birthdate']));
                if ($input_date !== $db_date) {
                    $verification_errors[] = 'Birthdate does not match our records';
                }
            }
            
            // Check course (if course is stored in valid_student_ids and not NULL)
            if (!empty($valid_id['course']) && $valid_id['course'] !== null) {
                // Get the selected course details
                $selected_course = fetchOne($conn, "SELECT id, name, code FROM courses WHERE id = ?", "i", [$course_id]);
                
                if ($selected_course) {
                    // Check if course matches either by name or code
                    $course_matches = (
                        strcasecmp(trim($selected_course['name']), trim($valid_id['course'])) === 0 ||
                        strcasecmp(trim($selected_course['code']), trim($valid_id['course'])) === 0 ||
                        stripos($selected_course['name'], $valid_id['course']) !== false ||
                        stripos($valid_id['course'], $selected_course['code']) !== false
                    );
                    
                    if (!$course_matches) {
                        $verification_errors[] = 'Course does not match our records';
                    }
                }
            }
            
            // Check batch year (if year_graduated is stored and not NULL)
            if (!empty($valid_id['year_graduated']) && $valid_id['year_graduated'] !== null) {
                if ($batch_year != $valid_id['year_graduated']) {
                    $verification_errors[] = 'Batch year does not match our records';
                }
            }
            
            // If there are verification errors, show them
            if (!empty($verification_errors)) {
                $error = '<strong>Verification Failed:</strong> The information you provided does not match our records for this Student ID.<br><br>';
                $error .= '<strong>Issues found:</strong><ul>';
                foreach ($verification_errors as $ver_error) {
                    $error .= '<li>' . htmlspecialchars($ver_error) . '</li>';
                }
                $error .= '</ul>Please double-check your information or contact the administrator if you believe this is an error.';
            }
        }
        
        if (empty($error)) {
            // Check if student ID already exists in alumni profiles
            $check_student = fetchOne($conn, "SELECT id FROM alumni_profiles WHERE student_id = ?", "s", [$student_id]);
            if ($check_student) {
                $error = 'Student ID already registered.';
            } else {
                    // Auto-compute job-course match using AI-inspired matcher
                    $selected_course_for_match = fetchOne($conn, "SELECT name, code, description FROM courses WHERE id = ?", "i", [$course_id]);
                    if (!$selected_course_for_match) {
                        $error = 'Selected course is invalid. Please choose a valid course.';
                    } else {
                        if ($is_employed) {
                            $course_job_match = predictCourseJobMatch(
                                $selected_course_for_match['name'] ?? '',
                                $selected_course_for_match['code'] ?? '',
                                $current_position,
                                $company_name,
                                $employer_name,
                                $work_classification,
                                $work_classification_other,
                                $selected_course_for_match['description'] ?? ''
                            );
                            if ($course_job_match === null) {
                                $course_job_match = 0;
                            }
                        } else {
                            $course_job_match = null;
                        }
                    }

                    if (empty($error)) {
                    // Generate secure password
                    $generated_password = generateSecurePassword(12);
                    $hashed_password = hashPassword($generated_password);
                    
                    // Generate verification token
                    $verification_token = generateVerificationToken();
                    $token_expires = date('Y-m-d H:i:s', strtotime('+24 hours'));
                    
                    // Start transaction
                    $conn->begin_transaction();
                    
                    try {
                        // Insert user with verification token
                        $user_sql = "INSERT INTO users (email, password, role, status, verification_token, verification_token_expires) VALUES (?, ?, 'alumni', 'pending', ?, ?)";
                        $user_stmt = executeQuery($conn, $user_sql, "ssss", [$email, $hashed_password, $verification_token, $token_expires]);
                        $user_id = $conn->insert_id;
                        
                        // Insert alumni profile
                        $profile_sql = "INSERT INTO alumni_profiles (user_id, student_id, first_name, middle_name, last_name, date_of_birth, batch_year, section, course_id, phone, is_employed, date_employed, current_position, employer_name, current_company, company_address, work_classification, work_classification_other, monthly_income, course_job_match, graduation_proof) 
                                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                        $monthly_income_value = !empty($monthly_income) ? floatval($monthly_income) : null;
                        $date_employed_value = !empty($date_employed) ? $date_employed : null;
                        $date_of_birth_value = !empty($date_of_birth) ? $date_of_birth : null;
                        executeQuery($conn, $profile_sql, "isssssssisssssssssdis", [
                            $user_id, $student_id, $first_name, $middle_name, $last_name, $date_of_birth_value, $batch_year, $section, $course_id, $phone,
                            $is_employed, $date_employed_value, $current_position, $employer_name, $company_name, 
                            $company_address, $work_classification, $work_classification_other, $monthly_income_value, $course_job_match, $graduation_proof
                        ]);
                        
                        // Mark student ID as used
                        executeQuery($conn, "UPDATE valid_student_ids SET is_used = TRUE, used_by_user_id = ?, used_at = NOW() WHERE student_id = ?", 
                                    "is", [$user_id, $student_id]);
                        
                        // Mark invitation as registered if using invitation token
                        if (!empty($invitation_token) && $invitation_data) {
                            executeQuery($conn, 
                                "UPDATE alumni_email_invitations 
                                 SET status = 'registered', registered_at = NOW(), registered_user_id = ? 
                                 WHERE invitation_token = ?", 
                                "is", 
                                [$user_id, $invitation_token]
                            );
                        }
                        
                        // Send registration email with password and verification link
                        $full_name = trim($first_name . ' ' . $last_name);
                        $email_sent = sendRegistrationEmail($email, $full_name, $generated_password, $student_id, $verification_token);
                        
                        // Log activity
                        logActivity($conn, $user_id, 'registration', "New user registered: $email");
                        
                        // Commit transaction
                        $conn->commit();
                        
                        if ($email_sent) {
                            $success = 'Registration successful! A verification link and your password have been sent to your email address. <strong>IMPORTANT: Check your spam folder if you don\'t see the email in your inbox.</strong> If the email is in spam, please mark it as "Not Spam" to ensure you receive future emails from us.';
                        } else {
                            $success = 'Registration successful! However, we could not send the email. Please contact the administrator to receive your verification link and password.';
                        }
                    } catch (Exception $e) {
                        $conn->rollback();
                        $error = 'Registration failed. Please try again.';
                        error_log("Registration error: " . $e->getMessage());
                    }
                    }
            }
        }
    }
}

// Generate year options
$current_year = date('Y');
$years = range($current_year, 2024);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register - BPC Alumni Tracking Management System</title>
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
        .register-card {
            border-radius: 1.5rem;
            box-shadow: 0 15px 40px rgba(0,0,0,0.4);
            border: none;
            overflow: hidden;
            margin-top: 2rem;
            margin-bottom: 2rem;
        }
        .register-header {
            background: linear-gradient(135deg, var(--primary-green) 0%, var(--dark-green) 100%);
            color: white;
            padding: 2rem;
        }
        .btn-register-primary {
            background: linear-gradient(135deg, var(--primary-green) 0%, var(--dark-green) 100%);
            border: none;
            color: white;
            padding: 0.8rem;
            font-weight: 600;
            transition: all 0.3s;
        }
        .btn-register-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(34, 197, 94, 0.4);
            color: white;
        }
        .form-control:focus, .form-select:focus {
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
            z-index: 1000;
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
            <div class="col-md-8 col-lg-7">
                <div class="card register-card">
                    <div class="register-header text-center">
                        <img src="public/images/bpc-logo.png" alt="BPC Logo" style="width: 70px; height: 70px; object-fit: contain; margin-bottom: 1rem;"
                             onerror="this.style.display='none';">
                        <h3 class="mb-2" style="font-weight: bold;">Join BPC Alumni Network</h3>
                        <p class="mb-0 opacity-90">Bulacan Polytechnic College</p>
                        <div style="background: var(--yellow-accent); height: 3px; width: 60px; margin: 1rem auto 0;"></div>
                    </div>
                    
                    <div class="card-body p-4">
                        <?php if ($error): ?>
                            <div class="alert alert-danger alert-dismissible fade show">
                                <i class="fas fa-exclamation-triangle"></i> 
                                <?php 
                                // Allow HTML for verification errors (they are generated by us, not user input)
                                if (strpos($error, '<strong>Verification Failed:</strong>') !== false) {
                                    echo $error;
                                } else {
                                    echo htmlspecialchars($error);
                                }
                                ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($success): ?>
                            <div class="alert" style="background: var(--light-green); border: 2px solid var(--primary-green); color: var(--dark-green);">
                                <div class="text-center">
                                    <i class="fas fa-check-circle" style="font-size: 3rem; color: var(--primary-green); margin-bottom: 1rem;"></i>
                            <h5 style="color: var(--dark-green); font-weight: bold;">Registration Successful!</h5>
                                    <p><?= $success ?></p>
                                    
                                    <div class="alert alert-info mt-3" style="background: #dbeafe; border: 2px solid #3b82f6;">
                                        <h6 style="color: #1e40af;"><i class="fas fa-envelope"></i> Check Your Email</h6>
                                        <p style="color: #1e40af; margin-bottom: 0;">
                                            <strong>Important:</strong> You must verify your email address before you can login.
                                            <br>Click the verification link in the email we just sent you.
                                            <br><small>The link will expire in 24 hours.</small>
                                        </p>
                                    </div>
                                    
                                    <div class="alert alert-warning mt-2" style="background: #fef3c7; border: 2px solid #f59e0b;">
                                        <small style="color: #92400e;">
                                            <strong>📧 Didn't receive the email?</strong> Check your spam/junk folder.
                                            <br>If you still can't find it, contact the administrator.
                                        </small>
                                    </div>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="alert alert-light border mb-4">
                                <p class="mb-0" style="font-size: 0.9rem;">
                                    <i class="fas fa-info-circle text-primary"></i> All information will be verified against our alumni records.
                                </p>
                            </div>
                            
                            <form method="POST" action="" enctype="multipart/form-data">
                                <!-- Student ID - FIRST FIELD -->
                                <div class="mb-3">
                                    <label for="student_id" class="form-label">Student ID *</label>
                                    <input type="text" class="form-control" id="student_id" name="student_id" 
                                           required value="<?= htmlspecialchars($_POST['student_id'] ?? '') ?>"
                                           placeholder="MA12389001"
                                           pattern="MA[0-9]{8}"
                                           maxlength="10"
                                           title="Format: MA + 8 digits"
                                           autofocus>
                                    <small class="text-muted" id="student-id-help"><i class="fas fa-id-card"></i> Format: MA + 8 digits. Enter your Student ID to verify your alumni status.</small>
                                    <div id="student-id-feedback" class="invalid-feedback" style="display: none;"></div>
                                    
                                    <!-- Alumni Verification Status -->
                                    <div id="alumni-verification-badge" style="display: none; margin-top: 10px;"></div>
                                </div>
                                
                                <!-- Name Fields -->
                                <div class="row">
                                    <div class="col-md-4 mb-3">
                                        <label for="first_name" class="form-label">First Name * <span id="fname-match-indicator"></span></label>
                                        <input type="text" class="form-control" id="first_name" name="first_name" 
                                               required value="<?= htmlspecialchars($_POST['first_name'] ?? '') ?>">
                                        <small class="text-muted" id="fname-hint" style="display: none;"></small>
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label for="middle_name" class="form-label">Middle Name</label>
                                        <input type="text" class="form-control" id="middle_name" name="middle_name" 
                                               value="<?= htmlspecialchars($_POST['middle_name'] ?? '') ?>">
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label for="last_name" class="form-label">Last Name * <span id="lname-match-indicator"></span></label>
                                        <input type="text" class="form-control" id="last_name" name="last_name" 
                                               required value="<?= htmlspecialchars($_POST['last_name'] ?? '') ?>">
                                        <small class="text-muted" id="lname-hint" style="display: none;"></small>
                                    </div>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="date_of_birth" class="form-label">Birthdate * <span id="bdate-match-indicator"></span></label>
                                    <input type="date" class="form-control" id="date_of_birth" name="date_of_birth" 
                                           required value="<?= htmlspecialchars($_POST['date_of_birth'] ?? '') ?>"
                                           max="<?= date('Y-m-d') ?>" min="1900-01-01">
                                    <small class="text-muted" id="bdate-hint"><i class="fas fa-birthday-cake"></i> Matches our records</small>
                                </div>
                                
                <div class="row">
                    <div class="col-md-8 mb-3">
                        <label for="email" class="form-label">Email Address *
                            <?php if ($invitation_data): ?>
                                <span class="badge bg-success"><i class="fas fa-check"></i> Invited</span>
                            <?php endif; ?>
                        </label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-envelope"></i></span>
                            <input type="email" class="form-control" id="email" name="email" 
                                   required value="<?= htmlspecialchars($_POST['email'] ?? ($invitation_data['email'] ?? '')) ?>"
                                   <?= $invitation_data ? 'readonly' : '' ?>
                                   placeholder="yourname@example.com"
                                   title="Please enter a valid email address">
                        </div>
                        <div id="email-feedback" class="invalid-feedback" style="display: none;"></div>
                        <small class="text-muted" id="email-help"><i class="fas fa-info-circle"></i> Your password and verification link will be sent to this email address.</small>
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label for="phone" class="form-label">Contact Number</label>
                                        <input type="tel" class="form-control" id="phone" name="phone" 
                                               value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>"
                                               placeholder="e.g., 09123456789"
                                               pattern="[0-9]{10,11}" maxlength="11"
                                               title="Contact number must be 10-11 digits">
                                        <small class="text-muted">Please enter 10-11 digits.</small>
                                    </div>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="batch_year" class="form-label">Batch Year * <span id="year-match-indicator"></span></label>
                                    <select class="form-select" id="batch_year" name="batch_year" required>
                                        <option value="">Select Year</option>
                                        <?php foreach ($years as $year): ?>
                                            <option value="<?= $year ?>" <?= isset($_POST['batch_year']) && $_POST['batch_year'] == $year ? 'selected' : '' ?>>
                                                <?= $year ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <small class="text-muted" id="year-hint" style="display: none;"></small>
                                </div>
                                
                                <div class="row">
                                    <div class="col-md-8 mb-3">
                                        <label for="course_id" class="form-label">Course/Program * <span id="course-match-indicator"></span></label>
                                        <select class="form-select" id="course_id" name="course_id" required>
                                            <option value="">Select Course</option>
                                            <?php foreach ($courses as $course): ?>
                                                <option value="<?= $course['id'] ?>" <?= isset($_POST['course_id']) && $_POST['course_id'] == $course['id'] ? 'selected' : '' ?>>
                                                    <?= htmlspecialchars($course['code']) ?> - <?= htmlspecialchars($course['name']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <small class="text-muted" id="course-hint" style="display: none;"></small>
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label for="section" class="form-label">Section</label>
                                        <input type="text" class="form-control" id="section" name="section" 
                                               value="<?= htmlspecialchars($_POST['section'] ?? '') ?>"
                                               placeholder="e.g., A, B, C">
                                    </div>
                                </div>
                                
                                <!-- Verification Status Area -->
                                <div id="verification-status" class="alert" style="display: none; margin: 1.5rem 0; border-width: 2px; box-shadow: 0 2px 8px rgba(0,0,0,0.1);" role="alert"></div>
                                
                                <div class="mb-3">
                                    <label for="graduation_proof" class="form-label">
                                        <i class="fas fa-file-upload"></i> Graduation Proof (Optional)
                                    </label>
                                    <input type="file" class="form-control" id="graduation_proof" name="graduation_proof" 
                                           accept="image/jpeg,image/jpg,image/png,application/pdf">
                                    <small class="text-muted">
                                        Upload proof of graduation (ID, diploma, transcript, etc.) - Max 5MB (JPG, PNG, PDF)
                                    </small>
                                </div>
                                
                                <hr class="my-4">
                                
                                <div class="mb-3">
                                    <h6 class="mb-3" style="color: #16a34a;">
                                        <i class="fas fa-briefcase"></i> Employment Status
                                    </h6>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" id="is_employed" name="is_employed" 
                                               value="1" <?= isset($_POST['is_employed']) && $_POST['is_employed'] == '1' ? 'checked' : '' ?>
                                               onchange="toggleEmploymentFields()">
                                        <label class="form-check-label" for="is_employed">
                                            <strong>I am currently employed</strong>
                                        </label>
                                    </div>
                                    <small class="text-muted">Check this box if you are currently employed and fill in the employment details below.</small>
                                </div>
                                
                                <div id="employment_fields" style="display: none;">
                                    <div class="alert alert-info">
                                        <i class="fas fa-info-circle"></i> <strong>Note:</strong> All employment fields are required when you indicate you are employed.
                                    </div>
                                    
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label for="date_employed" class="form-label">Date Employed *</label>
                                            <input type="date" class="form-control employment-field" id="date_employed" name="date_employed" 
                                                   value="<?= htmlspecialchars($_POST['date_employed'] ?? '') ?>" max="<?= date('Y-m-d') ?>">
                                            <small class="text-muted">Cannot select future dates</small>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label for="current_position" class="form-label">Position/Designation/Occupation *</label>
                                            <input type="text" class="form-control employment-field" id="current_position" name="current_position" 
                                                   value="<?= htmlspecialchars($_POST['current_position'] ?? '') ?>"
                                                   placeholder="e.g., Software Engineer, Teacher, Manager">
                                        </div>
                                    </div>
                                    
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label for="employer_name" class="form-label">Name of Employer *</label>
                                            <input type="text" class="form-control employment-field" id="employer_name" name="employer_name" 
                                                   value="<?= htmlspecialchars($_POST['employer_name'] ?? '') ?>"
                                                   placeholder="e.g., John Doe, ABC Corporation">
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label for="company_name" class="form-label">Company Name *</label>
                                            <input type="text" class="form-control employment-field" id="company_name" name="company_name" 
                                                   value="<?= htmlspecialchars($_POST['company_name'] ?? '') ?>"
                                                   placeholder="e.g., ABC Corporation">
                                        </div>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label for="company_address" class="form-label">Company/Employer Address *</label>
                                        <textarea class="form-control employment-field" id="company_address" name="company_address" 
                                                  rows="2" placeholder="Enter complete company address"><?= htmlspecialchars($_POST['company_address'] ?? '') ?></textarea>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label for="work_classification" class="form-label">Classification of Work *</label>
                                        <select class="form-select employment-field" id="work_classification" name="work_classification" 
                                                onchange="toggleWorkClassificationOther()">
                                            <option value="">Select Classification</option>
                                            <option value="Wage and Salary Workers" <?= isset($_POST['work_classification']) && $_POST['work_classification'] == 'Wage and Salary Workers' ? 'selected' : '' ?>>Wage and Salary Workers</option>
                                            <option value="Self-employed without any paid employee" <?= isset($_POST['work_classification']) && $_POST['work_classification'] == 'Self-employed without any paid employee' ? 'selected' : '' ?>>Self-employed without any paid employee</option>
                                            <option value="Employer in Own Family-Operated Farm or Business" <?= isset($_POST['work_classification']) && $_POST['work_classification'] == 'Employer in Own Family-Operated Farm or Business' ? 'selected' : '' ?>>Employer in Own Family-Operated Farm or Business</option>
                                            <option value="Worked without pay in own family-operated farm or business" <?= isset($_POST['work_classification']) && $_POST['work_classification'] == 'Worked without pay in own family-operated farm or business' ? 'selected' : '' ?>>Worked without pay in own family-operated farm or business</option>
                                            <option value="Others" <?= isset($_POST['work_classification']) && $_POST['work_classification'] == 'Others' ? 'selected' : '' ?>>Others</option>
                                        </select>
                                    </div>
                                    
                                    <div class="mb-3" id="work_classification_other_div" style="display: none;">
                                        <label for="work_classification_other" class="form-label">Please Specify *</label>
                                        <input type="text" class="form-control" id="work_classification_other" name="work_classification_other" 
                                               value="<?= htmlspecialchars($_POST['work_classification_other'] ?? '') ?>"
                                               placeholder="Please specify other classification">
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label for="monthly_income" class="form-label">Monthly Income/Salary (₱) *</label>
                                        <input type="number" class="form-control employment-field" id="monthly_income" name="monthly_income" 
                                               value="<?= htmlspecialchars($_POST['monthly_income'] ?? '') ?>"
                                               placeholder="e.g., 25000" min="0" step="0.01">
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label class="form-label d-block">AI Course-Job Matching</label>
                                        <div class="alert alert-light border mb-0">
                                            <i class="fas fa-robot text-primary"></i>
                                            Match/mismatch is computed automatically by the system based on your course, position, employer, company, and work classification.
                                        </div>
                                    </div>
                                </div>
                                
                                <hr class="my-4">
                                
                                <div class="mb-3 form-check">
                                    <input type="checkbox" class="form-check-input" id="terms" required>
                                    <label class="form-check-label" for="terms">
                                        I agree to the <a href="#" data-bs-toggle="modal" data-bs-target="#termsModal" onclick="event.preventDefault()">Terms and Conditions</a> *
                                    </label>
                                </div>
                                
                                <button type="submit" class="btn btn-register-primary btn-lg w-100 mb-3">
                                    <i class="fas fa-user-plus"></i> Create My Account
                                </button>
                            </form>
                        <?php endif; ?>
                        
                        <?php if (!$success): ?>
                            <hr>
                            
                            <div class="text-center">
                                <p class="mb-2" style="color: #666;">Already have an account?</p>
                                <a href="login.php" class="btn btn-outline-success">
                                    <i class="fas fa-sign-in-alt"></i> Login Here
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Terms and Conditions Modal -->
    <div class="modal fade" id="termsModal" tabindex="-1" aria-labelledby="termsModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header" style="background: linear-gradient(135deg, var(--primary-green) 0%, var(--dark-green) 100%); color: white;">
                    <h5 class="modal-title" id="termsModalLabel">
                        <i class="fas fa-file-contract"></i> Terms and Conditions
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" style="font-size: 0.95rem; line-height: 1.6;">
                    <div class="text-center mb-4 pb-3 border-bottom">
                        <h5 class="text-success fw-bold mb-2">
                            <i class="fas fa-university"></i> Bulacan Polytechnic College
                        </h5>
                        <h6 class="text-muted">Alumni Tracking Management System</h6>
                        <small class="text-muted">Last Updated: January 2026</small>
                    </div>
                    
                    <div class="alert alert-warning mb-4">
                        <i class="fas fa-exclamation-triangle"></i> <strong>Important:</strong> Please read these terms carefully before registering. By creating an account, you acknowledge that you have read, understood, and agree to be bound by these Terms and Conditions.
                    </div>
                    
                    <!-- Section 1 -->
                    <div class="mb-4">
                        <h6 class="text-success fw-bold mb-3">
                            <i class="fas fa-handshake"></i> 1. Acceptance of Terms
                        </h6>
                        <p class="mb-2">By registering for and using the Bulacan Polytechnic College Alumni Tracking Management System ("ATMS" or "the System"), you agree to:</p>
                        <ul class="mb-0">
                            <li>Comply with all terms, conditions, and policies stated herein</li>
                            <li>Provide accurate, complete, and truthful information</li>
                            <li>Maintain the confidentiality of your account credentials</li>
                            <li>Accept responsibility for all activities under your account</li>
                        </ul>
                    </div>
                    
                    <!-- Section 2 -->
                    <div class="mb-4">
                        <h6 class="text-success fw-bold mb-3">
                            <i class="fas fa-user-check"></i> 2. Eligibility & Account Verification
                        </h6>
                        <p class="mb-2"><strong>Who Can Register:</strong></p>
                        <ul class="mb-3">
                            <li>Alumni who have graduated from Bulacan Polytechnic College</li>
                            <li>Individuals with valid Student ID issued by BPC</li>
                            <li>Current students in their final term (with verification)</li>
                        </ul>
                        <p class="mb-2"><strong>Verification Process:</strong></p>
                        <ul class="mb-0">
                            <li>All registrations must be verified using a valid BPC Student ID</li>
                            <li>Email verification is required to activate your account</li>
                            <li>BPC administrators reserve the right to approve or deny registrations</li>
                            <li>Providing false information may result in account suspension</li>
                        </ul>
                    </div>
                    
                    <!-- Section 3 -->
                    <div class="mb-4">
                        <h6 class="text-success fw-bold mb-3">
                            <i class="fas fa-shield-alt"></i> 3. Data Privacy & Protection
                        </h6>
                        <div class="alert alert-info mb-3">
                            <i class="fas fa-info-circle"></i> <strong>Data Privacy Act Compliance:</strong> This system complies with Republic Act No. 10173 (Data Privacy Act of 2012) and its Implementing Rules and Regulations.
                        </div>
                        <p class="mb-2"><strong>Information We Collect:</strong></p>
                        <ul class="mb-3">
                            <li><strong>Personal Information:</strong> Name, date of birth, contact details, address, profile photo</li>
                            <li><strong>Academic Records:</strong> Student ID, course/program, batch year, graduation date, academic achievements</li>
                            <li><strong>Employment Data:</strong> Current/past employment, position, company, salary range, job history</li>
                            <li><strong>Professional Information:</strong> Skills, certifications, achievements, career milestones</li>
                            <li><strong>System Usage:</strong> Login activity, messages, event registrations, interaction history</li>
                        </ul>
                        <p class="mb-2"><strong>How We Protect Your Data:</strong></p>
                        <ul class="mb-0">
                            <li>Encrypted data transmission using SSL/TLS protocols</li>
                            <li>Secure password hashing and authentication mechanisms</li>
                            <li>Regular security audits and system updates</li>
                            <li>Access controls and role-based permissions</li>
                            <li>Data backup and recovery procedures</li>
                        </ul>
                    </div>
                    
                    <!-- Section 4 -->
                    <div class="mb-4">
                        <h6 class="text-success fw-bold mb-3">
                            <i class="fas fa-bullseye"></i> 4. Purpose of Data Collection
                        </h6>
                        <p class="mb-2">Your information is collected and used for the following purposes:</p>
                        <ul class="mb-0">
                            <li><strong>Alumni Engagement:</strong> Maintain connection with BPC alumni community</li>
                            <li><strong>Career Services:</strong> Provide job opportunities, career guidance, and networking</li>
                            <li><strong>Events & Activities:</strong> Notify about reunions, seminars, and alumni events</li>
                            <li><strong>Research & Statistics:</strong> Generate reports for institutional development and CHED compliance</li>
                            <li><strong>Tracer Studies:</strong> Track graduate employment and career progression</li>
                            <li><strong>Communication:</strong> Send important announcements, newsletters, and updates</li>
                            <li><strong>Networking:</strong> Connect alumni for mentorship and collaboration opportunities</li>
                        </ul>
                    </div>
                    
                    <!-- Section 5 -->
                    <div class="mb-4">
                        <h6 class="text-success fw-bold mb-3">
                            <i class="fas fa-share-alt"></i> 5. Data Sharing & Disclosure
                        </h6>
                        <p class="mb-2"><strong>We Share Your Information With:</strong></p>
                        <ul class="mb-3">
                            <li><strong>BPC Administration:</strong> Authorized staff for system management and alumni services</li>
                            <li><strong>Other Alumni:</strong> Limited profile information for networking (name, batch, course)</li>
                            <li><strong>Employers:</strong> With your consent, for job opportunities and recruitment</li>
                            <li><strong>CHED & Regulators:</strong> Anonymized data for compliance and reporting</li>
                            <li><strong>Legal Authorities:</strong> When required by law or court order</li>
                        </ul>
                        <div class="alert alert-success mb-0">
                            <i class="fas fa-lock"></i> <strong>Your Privacy Matters:</strong> We will NEVER sell your personal information to third parties for marketing purposes.
                        </div>
                    </div>
                    
                    <!-- Section 6 -->
                    <div class="mb-4">
                        <h6 class="text-success fw-bold mb-3">
                            <i class="fas fa-user-shield"></i> 6. Your Rights as a Data Subject
                        </h6>
                        <p class="mb-2">Under the Data Privacy Act, you have the right to:</p>
                        <ul class="mb-0">
                            <li><strong>Access:</strong> Request a copy of your personal data we hold</li>
                            <li><strong>Rectification:</strong> Correct inaccurate or incomplete information</li>
                            <li><strong>Erasure:</strong> Request deletion of your account and data (subject to legal retention requirements)</li>
                            <li><strong>Portability:</strong> Receive your data in a structured, commonly used format</li>
                            <li><strong>Object:</strong> Opt-out of certain data processing activities</li>
                            <li><strong>Restriction:</strong> Limit how we use your personal information</li>
                            <li><strong>Withdraw Consent:</strong> Revoke permission for specific data uses at any time</li>
                        </ul>
                    </div>
                    
                    <!-- Section 7 -->
                    <div class="mb-4">
                        <h6 class="text-success fw-bold mb-3">
                            <i class="fas fa-tasks"></i> 7. User Responsibilities & Conduct
                        </h6>
                        <p class="mb-2"><strong>You Agree To:</strong></p>
                        <ul class="mb-3">
                            <li>Provide accurate, current, and complete information during registration</li>
                            <li>Keep your login credentials secure and confidential</li>
                            <li>Update your profile information when changes occur</li>
                            <li>Use the system in a professional and respectful manner</li>
                            <li>Respect the privacy and rights of other alumni users</li>
                            <li>Not impersonate others or create fake accounts</li>
                            <li>Not use the system for illegal or unauthorized purposes</li>
                        </ul>
                        <p class="mb-2"><strong>Prohibited Activities:</strong></p>
                        <ul class="mb-0">
                            <li>Posting offensive, defamatory, or inappropriate content</li>
                            <li>Spamming or sending unsolicited messages to other users</li>
                            <li>Attempting to breach system security or access unauthorized areas</li>
                            <li>Using automated tools or bots to access the system</li>
                            <li>Sharing or distributing malicious software</li>
                        </ul>
                    </div>
                    
                    <!-- Section 8 -->
                    <div class="mb-4">
                        <h6 class="text-success fw-bold mb-3">
                            <i class="fas fa-database"></i> 8. Data Retention & Deletion
                        </h6>
                        <p class="mb-2"><strong>Retention Period:</strong></p>
                        <ul class="mb-3">
                            <li>Active accounts: Data retained indefinitely while account is active</li>
                            <li>Inactive accounts: Data retained for up to 5 years after last login</li>
                            <li>Deleted accounts: Data permanently removed within 90 days (excluding legal obligations)</li>
                        </ul>
                        <p class="mb-2"><strong>Legal Requirements:</strong> Some data may be retained longer to comply with:</p>
                        <ul class="mb-0">
                            <li>Institutional record-keeping requirements</li>
                            <li>CHED compliance and reporting obligations</li>
                            <li>Legal proceedings or investigations</li>
                            <li>Audit and financial record requirements</li>
                        </ul>
                    </div>
                    
                    <!-- Section 9 -->
                    <div class="mb-4">
                        <h6 class="text-success fw-bold mb-3">
                            <i class="fas fa-ban"></i> 9. Account Suspension & Termination
                        </h6>
                        <p class="mb-2"><strong>We May Suspend or Terminate Your Account If:</strong></p>
                        <ul class="mb-3">
                            <li>You violate these Terms and Conditions</li>
                            <li>You provide false or misleading information</li>
                            <li>Your account is used for fraudulent activities</li>
                            <li>You engage in prohibited conduct</li>
                            <li>Required by law or regulatory authority</li>
                        </ul>
                        <p class="mb-0"><strong>Note:</strong> You may deactivate your account at any time through your account settings or by contacting the BPC Alumni Office.</p>
                    </div>
                    
                    <!-- Section 10 -->
                    <div class="mb-4">
                        <h6 class="text-success fw-bold mb-3">
                            <i class="fas fa-exclamation-circle"></i> 10. Limitation of Liability
                        </h6>
                        <p class="mb-0">The BPC Alumni Tracking Management System is provided "as is" without warranties of any kind. BPC shall not be liable for any indirect, incidental, special, or consequential damages arising from your use of the system, including but not limited to data loss, service interruptions, or system errors.</p>
                    </div>
                    
                    <!-- Section 11 -->
                    <div class="mb-4">
                        <h6 class="text-success fw-bold mb-3">
                            <i class="fas fa-edit"></i> 11. Changes to Terms & Conditions
                        </h6>
                        <p class="mb-0">BPC reserves the right to modify these Terms and Conditions at any time. Material changes will be communicated via email or system notification. Continued use of the system after changes constitutes acceptance of the updated terms. You are encouraged to review these terms periodically.</p>
                    </div>
                    
                    <!-- Section 12 -->
                    <div class="mb-4">
                        <h6 class="text-success fw-bold mb-3">
                            <i class="fas fa-phone-alt"></i> 12. Contact & Support
                        </h6>
                        <p class="mb-2">For questions, concerns, or to exercise your data privacy rights, please contact:</p>
                        <div class="card bg-light">
                            <div class="card-body">
                                <p class="mb-2"><strong><i class="fas fa-building"></i> BPC Alumni Office</strong></p>
                                <p class="mb-1"><i class="fas fa-envelope"></i> Email: alumni@bpc.edu.ph</p>
                                <p class="mb-1"><i class="fas fa-phone"></i> Phone: (044) 123-4567</p>
                                <p class="mb-0"><i class="fas fa-map-marker-alt"></i> Address: Bulacan Polytechnic College, Bulihan, Malolos</p>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Final Note -->
                    <div class="alert alert-primary mb-0">
                        <i class="fas fa-check-circle"></i> <strong>By clicking "I Agree" or creating an account, you acknowledge that you have read, understood, and agree to be bound by these Terms and Conditions and our Privacy Policy.</strong>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-success" onclick="acceptTerms()">
                        <i class="fas fa-check"></i> I Agree
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Auto-hide validation checkmarks after 3 seconds
        function autoHideValidationIcon(inputElement) {
            const parent = inputElement.closest('.mb-3');
            if (!parent) return;
            
            // Find any existing timeout and clear it
            if (inputElement.hideTimeout) {
                clearTimeout(inputElement.hideTimeout);
            }
            
            // Set new timeout to remove valid styling after 3 seconds
            inputElement.hideTimeout = setTimeout(function() {
                if (inputElement.classList.contains('is-valid')) {
                    inputElement.classList.remove('is-valid');
                }
            }, 3000);
        }
        
        // Show validation feedback
        function showValidation(inputElement, isValid, message = '') {
            inputElement.classList.remove('is-valid', 'is-invalid');
            
            if (isValid) {
                inputElement.classList.add('is-valid');
                autoHideValidationIcon(inputElement);
            } else if (message) {
                inputElement.classList.add('is-invalid');
            }
        }
        
        // Form validation
        (function() {
            'use strict';
            const forms = document.querySelectorAll('.needs-validation');
            Array.from(forms).forEach(function(form) {
                form.addEventListener('submit', function(event) {
                    if (!form.checkValidity()) {
                        event.preventDefault();
                        event.stopPropagation();
                    }
                    form.classList.add('was-validated');
                }, false);
            });
        })();
        
        // Email validation with real-time feedback and duplicate check
        const emailInput = document.getElementById('email');
        const emailFeedback = document.getElementById('email-feedback');
        const emailHelp = document.getElementById('email-help');
        let emailTimeout;
        let lastCheckedEmail = '';
        
        emailInput.addEventListener('input', function() {
            const email = this.value.trim().toLowerCase();
            
            // Clear previous timeout
            clearTimeout(emailTimeout);
            
            // Reset validation state
            emailInput.classList.remove('is-valid', 'is-invalid');
            if (emailFeedback) emailFeedback.style.display = 'none';
            if (emailHelp) emailHelp.style.display = 'block';
            
            if (!email) {
                this.setCustomValidity('');
                return;
            }
            
            // Check email format first
            const emailPattern = /^[a-z0-9._%+-]+@[a-z0-9.-]+\.[a-z]{2,}$/i;
            if (!emailPattern.test(email)) {
                if (email.includes('@')) {
                    this.setCustomValidity('Please enter a valid email address');
                    emailInput.classList.add('is-invalid');
                    if (emailFeedback) {
                        emailFeedback.textContent = 'Please enter a valid email address';
                        emailFeedback.style.display = 'block';
                    }
                    if (emailHelp) emailHelp.style.display = 'none';
                }
                return;
            }
            
            // Email format is valid, check availability
            // Avoid checking the same email multiple times
            if (email === lastCheckedEmail) {
                return;
            }
            
            // Show loading state
            if (emailHelp) {
                emailHelp.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Checking email availability...';
            }
            
            // Delay AJAX call to avoid too many requests
            emailTimeout = setTimeout(function() {
                checkEmailAvailability(email);
            }, 500);
        });
        
        // AJAX function to check email availability
        function checkEmailAvailability(email) {
            lastCheckedEmail = email;
            
            fetch('ajax/check_email.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: 'email=' + encodeURIComponent(email)
            })
            .then(response => response.json())
            .then(data => {
                if (emailHelp) {
                    emailHelp.innerHTML = '<i class="fas fa-envelope"></i> Your password and verification link will be sent to this email address.';
                }
                
                if (data.available) {
                    // Email is available
                    emailInput.classList.remove('is-invalid');
                    emailInput.classList.add('is-valid');
                    if (emailFeedback) emailFeedback.style.display = 'none';
                    if (emailHelp) emailHelp.style.display = 'block';
                    emailInput.setCustomValidity('');
                    
                    // Auto-hide checkmark after 3 seconds
                    autoHideValidationIcon(emailInput);
                } else {
                    // Email is already taken
                    emailInput.classList.remove('is-valid');
                    emailInput.classList.add('is-invalid');
                    if (emailFeedback) {
                        emailFeedback.textContent = data.message;
                        emailFeedback.style.display = 'block';
                    }
                    if (emailHelp) emailHelp.style.display = 'none';
                    emailInput.setCustomValidity(data.message);
                }
            })
            .catch(error => {
                console.error('Error checking email:', error);
                if (emailHelp) {
                    emailHelp.innerHTML = '<i class="fas fa-envelope"></i> Your password and verification link will be sent to this email address.';
                }
                emailInput.setCustomValidity('');
            });
        }
        
        // Student ID validation with AJAX
        const studentIdInput = document.getElementById('student_id');
        const studentIdFeedback = document.getElementById('student-id-feedback');
        const studentIdHelp = document.getElementById('student-id-help');
        let studentIdTimeout;
        let lastCheckedId = '';
        
        studentIdInput.addEventListener('input', function() {
            // Convert to uppercase
            let value = this.value.toUpperCase();
            this.value = value;
            
            // Clear previous timeout
            clearTimeout(studentIdTimeout);
            
            // Reset validation state
            studentIdInput.classList.remove('is-valid', 'is-invalid');
            studentIdFeedback.style.display = 'none';
            studentIdHelp.style.display = 'block';
            
            // Hide verification badge and clear alumni data
            document.getElementById('alumni-verification-badge').style.display = 'none';
            verifiedAlumniData = null;
            clearAllMatchIndicators();
            
            if (!value) {
                return;
            }
            
            // Check format first (MA + 8 digits)
            const pattern = /^MA\d{8}$/;
            if (value.length >= 2 && !pattern.test(value)) {
                if (value.length === 10 || value.length > 10) {
                    studentIdInput.classList.add('is-invalid');
                    studentIdFeedback.textContent = 'Invalid format. Must be MA + 8 digits';
                    studentIdFeedback.style.display = 'block';
                    studentIdHelp.style.display = 'none';
                }
                return;
            }
            
            // If format is valid and complete, check with database
            if (pattern.test(value)) {
                // Avoid checking the same ID multiple times
                if (value === lastCheckedId) {
                    return;
                }
                
                // Show loading state
                studentIdHelp.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Checking Student ID...';
                
                // Delay AJAX call to avoid too many requests
                studentIdTimeout = setTimeout(function() {
                    checkStudentId(value);
                }, 500);
            }
        });
        
        // Store alumni data from verified Student ID
        let verifiedAlumniData = null;
        
        // AJAX function to check student ID and fetch alumni data
        function checkStudentId(studentId) {
            lastCheckedId = studentId;
            
            fetch('ajax/check_student_id.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: 'student_id=' + encodeURIComponent(studentId)
            })
            .then(response => response.json())
            .then(data => {
                studentIdHelp.innerHTML = '<i class="fas fa-id-card"></i> Format: MA + 8 digits';
                const alumniVerificationBadge = document.getElementById('alumni-verification-badge');
                
                if (data.valid) {
                    // Valid student ID - Show verified badge
                    studentIdInput.classList.remove('is-invalid');
                    studentIdInput.classList.add('is-valid');
                    studentIdFeedback.style.display = 'none';
                    studentIdHelp.style.display = 'block';
                    // IMPORTANT: Clear any custom validity to allow form submission
                    studentIdInput.setCustomValidity('');
                    // Mark as valid for HTML5 validation
                    studentIdInput.setAttribute('data-verified', 'true');
                    
                    // Show alumni verification badge with checkmark
                    alumniVerificationBadge.innerHTML = `
                        <div class="alert alert-success mb-0" style="padding: 0.75rem; border-left: 4px solid #16a34a;">
                            <i class="fas fa-check-circle" style="color: #16a34a; font-size: 1.2rem;"></i>
                            <strong style="color: #16a34a;"> Verified Alumni</strong>
                            <p class="mb-0 mt-1" style="font-size: 0.85rem; color: #15803d;">
                                This Student ID is registered in our system. Please enter your details below to match with our records.
                            </p>
                        </div>
                    `;
                    alumniVerificationBadge.style.display = 'block';
                    
                    // Fetch the alumni data for real-time matching
                    fetchAlumniData(studentId);
                    
                } else {
                    // Invalid student ID - Show error badge
                    studentIdInput.classList.remove('is-valid');
                    studentIdInput.classList.add('is-invalid');
                    studentIdFeedback.textContent = data.message;
                    studentIdFeedback.style.display = 'block';
                    studentIdHelp.style.display = 'none';
                    studentIdInput.setCustomValidity(data.message);
                    
                    // Show not verified badge with cross
                    alumniVerificationBadge.innerHTML = `
                        <div class="alert alert-danger mb-0" style="padding: 0.75rem; border-left: 4px solid #dc2626;">
                            <i class="fas fa-times-circle" style="color: #dc2626; font-size: 1.2rem;"></i>
                            <strong style="color: #dc2626;"> Not Verified</strong>
                            <p class="mb-0 mt-1" style="font-size: 0.85rem; color: #991b1b;">
                                ${data.message}
                            </p>
                        </div>
                    `;
                    alumniVerificationBadge.style.display = 'block';
                    
                    // Clear alumni data
                    verifiedAlumniData = null;
                    clearAllMatchIndicators();
                }
            })
            .catch(error => {
                console.error('Error checking student ID:', error);
                studentIdHelp.innerHTML = '<i class="fas fa-id-card"></i> Format: MA + 8 digits';
                studentIdInput.setCustomValidity('');
                verifiedAlumniData = null;
            });
        }
        
        // Fetch alumni data for real-time matching
        function fetchAlumniData(studentId) {
            fetch('ajax/get_alumni_data.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: 'student_id=' + encodeURIComponent(studentId)
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    verifiedAlumniData = data.data;
                    console.log('Alumni data loaded:', verifiedAlumniData);
                    
                    // Trigger validation for already filled fields
                    validateField('first_name');
                    validateField('last_name');
                    validateField('date_of_birth');
                    validateField('course_id');
                    validateField('batch_year');
                }
            })
            .catch(error => {
                console.error('Error fetching alumni data:', error);
            });
        }
        
        // Clear all match indicators
        function clearAllMatchIndicators() {
            document.getElementById('fname-match-indicator').innerHTML = '';
            document.getElementById('lname-match-indicator').innerHTML = '';
            document.getElementById('bdate-match-indicator').innerHTML = '';
            document.getElementById('course-match-indicator').innerHTML = '';
            document.getElementById('year-match-indicator').innerHTML = '';
            
            document.getElementById('fname-hint').style.display = 'none';
            document.getElementById('lname-hint').style.display = 'none';
            document.getElementById('bdate-hint').style.display = 'block';
            document.getElementById('course-hint').style.display = 'none';
            document.getElementById('year-hint').style.display = 'none';
        }
        
        // Validate individual field against alumni data
        function validateField(fieldName) {
            if (!verifiedAlumniData) return;
            
            const field = document.getElementById(fieldName);
            const value = field.value.trim();
            
            if (!value) {
                // Field is empty, don't show indicator
                const indicator = document.getElementById(fieldName.replace('_', '') + '-match-indicator');
                if (indicator) indicator.innerHTML = '';
                return;
            }
            
            let matches = false;
            let expectedValue = '';
            let indicator, hint;
            
            switch(fieldName) {
                case 'first_name':
                    indicator = document.getElementById('fname-match-indicator');
                    hint = document.getElementById('fname-hint');
                    expectedValue = verifiedAlumniData.first_name || '';
                    matches = expectedValue && value.toLowerCase() === expectedValue.toLowerCase();
                    break;
                    
                case 'last_name':
                    indicator = document.getElementById('lname-match-indicator');
                    hint = document.getElementById('lname-hint');
                    expectedValue = verifiedAlumniData.last_name || '';
                    matches = expectedValue && value.toLowerCase() === expectedValue.toLowerCase();
                    break;
                    
                case 'date_of_birth':
                    indicator = document.getElementById('bdate-match-indicator');
                    hint = document.getElementById('bdate-hint');
                    expectedValue = verifiedAlumniData.birthdate || '';
                    // Normalize dates for comparison
                    if (expectedValue && value.match(/^\d{4}-\d{2}-\d{2}$/)) {
                        const dbDate = new Date(expectedValue).toISOString().split('T')[0];
                        const inputDate = new Date(value).toISOString().split('T')[0];
                        matches = dbDate === inputDate;
                    }
                    break;
                    
                case 'course_id':
                    indicator = document.getElementById('course-match-indicator');
                    hint = document.getElementById('course-hint');
                    const selectedOption = field.options[field.selectedIndex];
                    if (selectedOption && selectedOption.value) {
                        const courseText = selectedOption.text;
                        const expectedCourse = verifiedAlumniData.course || '';
                        // Check if course code or name matches
                        matches = expectedCourse && (courseText.toLowerCase().includes(expectedCourse.toLowerCase()) || 
                                                     expectedCourse.toLowerCase().includes(courseText.toLowerCase()));
                    }
                    break;
                    
                case 'batch_year':
                    indicator = document.getElementById('year-match-indicator');
                    hint = document.getElementById('year-hint');
                    expectedValue = verifiedAlumniData.year_graduated || '';
                    matches = expectedValue && value === expectedValue;
                    break;
            }
            
            // Update indicator
            if (indicator) {
                if (matches) {
                    indicator.innerHTML = '<i class="fas fa-check-circle" style="color: #16a34a; font-size: 1.1rem;" title="Matches our records"></i>';
                    field.classList.remove('is-invalid');
                    field.classList.add('is-valid');
                    // Clear any custom validity error
                    field.setCustomValidity('');
                    if (hint) {
                        hint.innerHTML = '<i class="fas fa-check"></i> Matches our records';
                        hint.style.color = '#16a34a';
                        hint.style.display = 'block';
                    }
                } else if (expectedValue) {
                    // Only mark invalid if there IS an expected value to match against
                    indicator.innerHTML = '<i class="fas fa-times-circle" style="color: #dc2626; font-size: 1.1rem;" title="Does not match our records"></i>';
                    field.classList.remove('is-valid');
                    field.classList.add('is-invalid');
                    // Don't set custom validity - this is just a warning, not a blocker
                    if (hint) {
                        hint.innerHTML = '<i class="fas fa-exclamation-triangle"></i> Does not match our records';
                        hint.style.color = '#dc2626';
                        hint.style.display = 'block';
                    }
                } else {
                    // No expected value - just clear validation states
                    field.classList.remove('is-valid', 'is-invalid');
                    field.setCustomValidity('');
                    indicator.innerHTML = '';
                    if (hint) hint.style.display = 'none';
                }
            }
        }
        
        // Add real-time validation for name and birthdate fields
        document.getElementById('first_name').addEventListener('input', function() {
            validateField('first_name');
        });
        
        document.getElementById('last_name').addEventListener('input', function() {
            validateField('last_name');
        });
        
        document.getElementById('date_of_birth').addEventListener('input', function() {
            validateField('date_of_birth');
        });
        
        document.getElementById('course_id').addEventListener('change', function() {
            validateField('course_id');
        });
        
        document.getElementById('batch_year').addEventListener('change', function() {
            validateField('batch_year');
        });
        
        // Add auto-hide to other input fields (but NOT for verified fields)
        const autoHideFields = ['phone', 'email'];
        autoHideFields.forEach(fieldId => {
            const field = document.getElementById(fieldId);
            if (field) {
                field.addEventListener('input', function() {
                    if (this.validity.valid && this.value.trim()) {
                        showValidation(this, true);
                    }
                });
            }
        });
        
        // Toggle employment fields visibility
        function toggleEmploymentFields() {
            const isEmployed = document.getElementById('is_employed').checked;
            const employmentFields = document.getElementById('employment_fields');
            const employmentInputs = document.querySelectorAll('.employment-field');
            
            if (isEmployed) {
                employmentFields.style.display = 'block';
                // Make employment fields required
                employmentInputs.forEach(input => {
                    input.required = true;
                });
                // Check if work classification is "Others"
                toggleWorkClassificationOther();
            } else {
                employmentFields.style.display = 'none';
                // Remove required attribute and clear values
                employmentInputs.forEach(input => {
                    input.required = false;
                    // Clear the input values
                    if (input.type === 'text' || input.type === 'date' || input.type === 'number' || input.tagName === 'TEXTAREA') {
                        input.value = '';
                    } else if (input.tagName === 'SELECT') {
                        input.selectedIndex = 0;
                    }
                });
            }
        }
        
        // Toggle work classification "Others" field
        function toggleWorkClassificationOther() {
            const workClassification = document.getElementById('work_classification').value;
            const otherDiv = document.getElementById('work_classification_other_div');
            const otherInput = document.getElementById('work_classification_other');
            
            if (workClassification === 'Others') {
                otherDiv.style.display = 'block';
                otherInput.required = true;
            } else {
                otherDiv.style.display = 'none';
                otherInput.required = false;
                otherInput.value = '';
            }
        }
        
        // Validate employment date (cannot be in the future)
        const dateEmployedInput = document.getElementById('date_employed');
        if (dateEmployedInput) {
            dateEmployedInput.addEventListener('change', function() {
                const today = new Date().toISOString().split('T')[0];
                if (this.value > today) {
                    alert('Date employed cannot be in the future!');
                    this.value = today;
                }
            });
        }
        
        // Check on page load if employment checkbox is checked (for form validation errors)
        document.addEventListener('DOMContentLoaded', function() {
            toggleEmploymentFields();
        });
        
        // Accept terms function
        function acceptTerms() {
            document.getElementById('terms').checked = true;
            bootstrap.Modal.getInstance(document.getElementById('termsModal')).hide();
        }
        
        // Birthdate validation - simple date input
        const birthdateInput = document.getElementById('date_of_birth');
        
        birthdateInput.addEventListener('change', function() {
            if (this.value) {
                // Clear any validation errors
                this.setCustomValidity('');
                this.classList.remove('is-invalid');
                
                // Trigger real-time validation
                setTimeout(() => validateField('date_of_birth'), 100);
            }
        });
        
        // ===== AUTOMATIC REAL-TIME VERIFICATION LOGIC =====
        const verificationStatus = document.getElementById('verification-status');
        const firstNameField = document.getElementById('first_name');
        const lastNameField = document.getElementById('last_name');
        const studentIdField = document.getElementById('student_id');
        const courseField = document.getElementById('course_id');
        const batchYearField = document.getElementById('batch_year');
        
        let isVerified = false;
        let verificationTimeout = null;
        let lastVerifiedData = '';
        
        // Partial verification - just check name and birthdate
        function partialVerify() {
            const studentId = studentIdField.value.trim();
            const firstName = firstNameField.value.trim();
            const lastName = lastNameField.value.trim();
            const dateOfBirth = birthdateInput.value.trim();
            
            // Need at least Student ID and name/birthdate to do partial check
            const hasBasicFields = studentId && firstName && lastName && dateOfBirth;
            const validFormat = /^MA\d{8}$/.test(studentId) && /^\d{4}-\d{2}-\d{2}$/.test(dateOfBirth);
            
            if (!hasBasicFields || !validFormat) {
                return; // Not ready yet
            }
            
            console.log('Doing partial verification (name + birthdate)...');
            
            // Show loading for partial verification
            verificationStatus.className = 'alert alert-info';
            verificationStatus.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Checking your name and birthdate...';
            verificationStatus.style.display = 'block';
            
            fetch('ajax/verify_student_info.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: new URLSearchParams({
                    student_id: studentId,
                    first_name: firstName,
                    last_name: lastName,
                    date_of_birth: dateOfBirth,
                    partial: 'true' // Flag for partial verification
                })
            })
            .then(response => response.json())
            .then(data => {
                console.log('Partial verification result:', data);
                
                if (data.success && data.verified) {
                    // Name and birthdate match!
                    verificationStatus.className = 'alert alert-success';
                    verificationStatus.innerHTML = `
                        <h6 class="alert-heading"><i class="fas fa-check-circle"></i> Name & Birthdate Verified!</h6>
                        <p class="mb-0">Your name and birthdate match our records. Please select your <strong>Course</strong> and <strong>Year Graduated</strong> to complete verification.</p>
                    `;
                    verificationStatus.style.display = 'block';
                    // Don't scroll - keep user focused on the form fields
                    
                    // Mark fields as valid
                    firstNameField.classList.remove('is-invalid');
                    firstNameField.classList.add('is-valid');
                    lastNameField.classList.remove('is-invalid');
                    lastNameField.classList.add('is-valid');
                    birthdateInput.classList.remove('is-invalid');
                    birthdateInput.classList.add('is-valid');
                } else {
                    // Some fields don't match
                    verificationStatus.className = 'alert alert-danger';
                    verificationStatus.innerHTML = `
                        <h6 class="alert-heading"><i class="fas fa-exclamation-triangle"></i> Verification Failed</h6>
                        <p class="mb-0">Some information does not match our alumni records. Please check the fields marked in red.</p>
                    `;
                    verificationStatus.style.display = 'block';
                    // Don't scroll - keep user focused on the form fields
                    
                    // Mark only the invalid fields
                    const invalidFields = data.invalid_fields || [];
                    console.log('Invalid fields:', invalidFields);
                    
                    // Reset all validation classes first
                    firstNameField.classList.remove('is-valid', 'is-invalid');
                    lastNameField.classList.remove('is-valid', 'is-invalid');
                    birthdateInput.classList.remove('is-valid', 'is-invalid');
                    
                    // Mark specific fields as invalid or valid
                    if (invalidFields.includes('first_name')) {
                        firstNameField.classList.add('is-invalid');
                    } else {
                        firstNameField.classList.add('is-valid');
                    }
                    
                    if (invalidFields.includes('last_name')) {
                        lastNameField.classList.add('is-invalid');
                    } else {
                        lastNameField.classList.add('is-valid');
                    }
                    
                    if (invalidFields.includes('birthdate')) {
                        birthdateInput.classList.add('is-invalid');
                    } else {
                        birthdateInput.classList.add('is-valid');
                    }
                }
            })
            .catch(error => {
                console.error('Partial verification error:', error);
            });
        }
        
        // Full verification - check all 6 fields
        function autoVerify() {
            const studentId = studentIdField.value.trim();
            const firstName = firstNameField.value.trim();
            const lastName = lastNameField.value.trim();
            const dateOfBirth = birthdateInput.value.trim();
            const courseId = courseField.value;
            const batchYear = batchYearField.value;
            
            console.log('autoVerify called:', { studentId, firstName, lastName, dateOfBirth, courseId, batchYear });
            
            // Check if all fields are filled and valid
            const allFilled = studentId && firstName && lastName && dateOfBirth && courseId && batchYear;
            const validFormat = /^MA\d{8}$/.test(studentId) && /^\d{4}-\d{2}-\d{2}$/.test(dateOfBirth);
            
            console.log('Validation check:', { allFilled, validFormat });
            
            if (!allFilled || !validFormat) {
                // Not ready for full verification - try partial
                console.log('Not ready for full verification - trying partial');
                const hasBasicFields = studentId && firstName && lastName && dateOfBirth;
                if (hasBasicFields && validFormat) {
                    partialVerify();
                } else {
                    isVerified = false;
                    verificationStatus.style.display = 'none';
                }
                return;
            }
            
            console.log('Starting full verification...');
            
            // Create a data signature to avoid duplicate verification
            const currentData = `${studentId}|${firstName}|${lastName}|${dateOfBirth}|${courseId}|${batchYear}`;
            if (currentData === lastVerifiedData) {
                // Already verified this exact data
                return;
            }
            
            // Show loading state
            verificationStatus.className = 'alert alert-info';
            verificationStatus.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Verifying your information...';
            verificationStatus.style.display = 'block';
            
            // Send AJAX request
            console.log('Sending verification request to server...');
            fetch('ajax/verify_student_info.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: new URLSearchParams({
                    student_id: studentId,
                    first_name: firstName,
                    last_name: lastName,
                    date_of_birth: dateOfBirth,
                    course_id: courseId,
                    batch_year: batchYear
                })
            })
            .then(response => {
                console.log('Response status:', response.status);
                if (!response.ok) {
                    throw new Error('HTTP error! status: ' + response.status);
                }
                return response.json();
            })
            .then(data => {
                console.log('Verification response:', data);
                // Remember this data signature
                lastVerifiedData = currentData;
                
                if (data.success && data.verified) {
                    // Verification successful!
                    isVerified = true;
                    console.log('Verification successful:', data);
                    
                    // Mark all fields as valid
                    firstNameField.classList.remove('is-invalid');
                    firstNameField.classList.add('is-valid');
                    lastNameField.classList.remove('is-invalid');
                    lastNameField.classList.add('is-valid');
                    birthdateInput.classList.remove('is-invalid');
                    birthdateInput.classList.add('is-valid');
                    courseField.classList.remove('is-invalid');
                    courseField.classList.add('is-valid');
                    batchYearField.classList.remove('is-invalid');
                    batchYearField.classList.add('is-valid');
                    
                    // Show verification status
                    verificationStatus.className = 'alert alert-success';
                    verificationStatus.innerHTML = `
                        <h6 class="alert-heading"><i class="fas fa-check-circle"></i> Verification Successful!</h6>
                        <p class="mb-0">${data.message}</p>
                    `;
                    verificationStatus.style.display = 'block';
                    
                    // Scroll to show verification status
                    verificationStatus.scrollIntoView({ behavior: 'smooth', block: 'center' });
                } else {
                    // Verification failed
                    isVerified = false;
                    verificationStatus.className = 'alert alert-danger';
                    
                    // Show which fields are wrong
                    let errorMsg = 'The following information does not match our records: ';
                    const invalidFields = data.invalid_fields || [];
                    const fieldNames = [];
                    
                    if (invalidFields.includes('first_name')) fieldNames.push('First Name');
                    if (invalidFields.includes('last_name')) fieldNames.push('Last Name');
                    if (invalidFields.includes('birthdate')) fieldNames.push('Birthdate');
                    if (invalidFields.includes('course')) fieldNames.push('Course');
                    if (invalidFields.includes('year')) fieldNames.push('Year Graduated');
                    
                    if (fieldNames.length > 0) {
                        errorMsg = 'Please correct the following: <strong>' + fieldNames.join(', ') + '</strong>';
                    } else {
                        errorMsg = 'The information provided does not match our records.';
                    }
                    
                    verificationStatus.innerHTML = `
                        <h6 class="alert-heading"><i class="fas fa-exclamation-triangle"></i> Verification Failed</h6>
                        <p class="mb-0">${errorMsg}</p>
                    `;
                    verificationStatus.style.display = 'block';
                    
                    // Mark invalid fields
                    if (invalidFields.includes('course')) {
                        courseField.classList.add('is-invalid');
                    }
                    if (invalidFields.includes('year')) {
                        batchYearField.classList.add('is-invalid');
                    }
                }
            })
            .catch(error => {
                console.error('Verification error:', error);
                isVerified = false;
                verificationStatus.className = 'alert alert-danger';
                verificationStatus.innerHTML = `
                    <h6 class="alert-heading"><i class="fas fa-exclamation-triangle"></i> Verification Error</h6>
                    <p class="mb-0">Unable to verify your information. Please check your internet connection and try again.</p>
                    <small class="text-muted">Error: ${error.message}</small>
                `;
                verificationStatus.style.display = 'block';
                verificationStatus.scrollIntoView({ behavior: 'smooth', block: 'center' });
            });
        }
        
        // Debounced verification trigger
        function triggerAutoVerify() {
            // Clear any pending verification
            if (verificationTimeout) {
                clearTimeout(verificationTimeout);
            }
            
            // Clear verification status immediately when user types
            isVerified = false;
            lastVerifiedData = '';
            verificationStatus.style.display = 'none';
            
            // Remove any validation classes from verified fields
            firstNameField.classList.remove('is-valid', 'is-invalid');
            lastNameField.classList.remove('is-valid', 'is-invalid');
            birthdateInput.classList.remove('is-valid', 'is-invalid');
            
            // Check if we have basic fields for partial verification
            const studentId = studentIdField.value.trim();
            const firstName = firstNameField.value.trim();
            const lastName = lastNameField.value.trim();
            const dateOfBirth = birthdateInput.value.trim();
            const courseId = courseField.value;
            const batchYear = batchYearField.value;
            
            const hasBasicFields = studentId && firstName && lastName && dateOfBirth;
            const hasAllFields = hasBasicFields && courseId && batchYear;
            const validFormat = /^MA\d{8}$/.test(studentId) && /^\d{4}-\d{2}-\d{2}$/.test(dateOfBirth);
            
            // Wait 600ms after user stops typing before verifying
            verificationTimeout = setTimeout(function() {
                if (hasAllFields && validFormat) {
                    // All fields filled - do full verification
                    autoVerify();
                } else if (hasBasicFields && validFormat) {
                    // Only basic fields filled - do partial verification
                    partialVerify();
                }
            }, 600);
        }
        
        // Add event listeners to all verification fields
        firstNameField.addEventListener('input', triggerAutoVerify);
        lastNameField.addEventListener('input', triggerAutoVerify);
        studentIdField.addEventListener('input', triggerAutoVerify);
        birthdateInput.addEventListener('input', triggerAutoVerify);
        birthdateInput.addEventListener('change', triggerAutoVerify); // Also on change (for calendar)
        courseField.addEventListener('change', triggerAutoVerify);
        batchYearField.addEventListener('change', triggerAutoVerify);
        
        // Also trigger on blur to catch cases where user tabs through fields
        // Trigger verification on blur if basic fields are filled
        const checkBasicFieldsFilled = function() {
            const studentId = studentIdField.value.trim();
            const firstName = firstNameField.value.trim();
            const lastName = lastNameField.value.trim();
            const dateOfBirth = birthdateInput.value.trim();
            const validFormat = /^MA\d{8}$/.test(studentId) && /^\d{4}-\d{2}-\d{2}$/.test(dateOfBirth);
            
            // If basic fields are filled, do partial verification immediately
            if (studentId && firstName && lastName && dateOfBirth && validFormat) {
                partialVerify();
            }
        };
        
        firstNameField.addEventListener('blur', checkBasicFieldsFilled);
        lastNameField.addEventListener('blur', checkBasicFieldsFilled);
        birthdateInput.addEventListener('blur', checkBasicFieldsFilled);
        
        // For course/year, trigger full verification
        courseField.addEventListener('blur', triggerAutoVerify);
        batchYearField.addEventListener('blur', triggerAutoVerify);
        
        // Check if all fields are filled on page load and trigger verification
        setTimeout(function() {
            const studentId = studentIdField.value.trim();
            const firstName = firstNameField.value.trim();
            const lastName = lastNameField.value.trim();
            const dateOfBirth = birthdateInput.value.trim();
            const courseId = courseField.value;
            const batchYear = batchYearField.value;
            
            if (studentId && firstName && lastName && dateOfBirth && courseId && batchYear) {
                console.log('All fields filled on page load, triggering verification...');
                triggerAutoVerify();
            }
        }, 500);
        
        // Prevent form submission if not verified
        const registrationForm = document.querySelector('.needs-validation');
        registrationForm.addEventListener('submit', function(e) {
            if (!isVerified) {
                e.preventDefault();
                e.stopPropagation();
                
                // Show error message
                verificationStatus.className = 'alert alert-warning';
                verificationStatus.innerHTML = `
                    <h6 class="alert-heading"><i class="fas fa-exclamation-triangle"></i> Verification Required</h6>
                    <p class="mb-0">Please wait for your Student ID, Name, Birthdate, Course, and Year Graduated to be verified before submitting.</p>
                `;
                verificationStatus.style.display = 'block';
                
                // Scroll to verification status
                verificationStatus.scrollIntoView({ behavior: 'smooth', block: 'center' });
                
                return false;
            }
        });
    </script>
</body>
</html>
