<?php
ob_start(); // Start output buffering to prevent header errors
require_once __DIR__ . '/init.php';
require_once INCLUDES_PATH . '/auth.php';

requireLogin();

// Only alumni can access profile page
if (!isAlumni()) {
    header('Location: ' . baseUrl('settings.php'));
    exit();
}

$pageTitle = 'My Profile';
$error = '';
$success = '';
$edit_mode = isset($_GET['edit']) && $_GET['edit'] == '1';

$user_id = getUserId();
$user = fetchOne($conn, "SELECT * FROM users WHERE id = ?", "i", [$user_id]);

// Get alumni profile if exists
$alumni_profile = null;
if (isAlumni() || $user['role'] == 'alumni') {
    $alumni_profile = fetchOne($conn, "SELECT ap.*, c.name as course_name, c.code as course_code, c.description as course_description 
                                        FROM alumni_profiles ap 
                                        LEFT JOIN courses c ON ap.course_id = c.id 
                                        WHERE ap.user_id = ?", "i", [$user_id]);
}

// Get courses for dropdown
$courses = fetchAll($conn, "SELECT id, name, code FROM courses WHERE status = 'active' ORDER BY name");

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $edit_mode) {
    if ($alumni_profile) {
        // Update alumni profile
        $first_name = sanitizeInput($_POST['first_name'] ?? '');
        $last_name = sanitizeInput($_POST['last_name'] ?? '');
        $middle_name = sanitizeInput($_POST['middle_name'] ?? '');
        $gender = $_POST['gender'] ?? '';
        $date_of_birth = $_POST['date_of_birth'] ?? '';
        $phone = sanitizeInput($_POST['phone'] ?? '');
        $alternate_phone = sanitizeInput($_POST['alternate_phone'] ?? '');
        $address = sanitizeInput($_POST['address'] ?? '');
        $city = sanitizeInput($_POST['city'] ?? '');
        $state = sanitizeInput($_POST['state'] ?? '');
        $country = sanitizeInput($_POST['country'] ?? '');
        $postal_code = sanitizeInput($_POST['postal_code'] ?? '');
        $bio = sanitizeInput($_POST['bio'] ?? '');
        $current_position = sanitizeInput($_POST['current_position'] ?? '');
        $monthly_income = $_POST['monthly_income'] ?? '';
        $current_company = sanitizeInput($_POST['current_company'] ?? '');
        $date_employed = sanitizeInput($_POST['date_employed'] ?? '');
        $employer_name = sanitizeInput($_POST['employer_name'] ?? '');
        $company_address = sanitizeInput($_POST['company_address'] ?? '');
        $work_classification = sanitizeInput($_POST['work_classification'] ?? '');
        $work_classification_other = sanitizeInput($_POST['work_classification_other'] ?? '');
        $linkedin_url = sanitizeInput($_POST['linkedin_url'] ?? '');
        $facebook_url = sanitizeInput($_POST['facebook_url'] ?? '');
        $twitter_url = sanitizeInput($_POST['twitter_url'] ?? '');
        $website_url = sanitizeInput($_POST['website_url'] ?? '');
        
        // Filter out "0" values from social URLs (treat as empty)
        $linkedin_url = ($linkedin_url === '0') ? '' : $linkedin_url;
        $facebook_url = ($facebook_url === '0') ? '' : $facebook_url;
        $twitter_url = ($twitter_url === '0') ? '' : $twitter_url;
        $website_url = ($website_url === '0') ? '' : $website_url;
        $skills = sanitizeInput($_POST['skills'] ?? '');
        $achievements = sanitizeInput($_POST['achievements'] ?? '');
        $is_employed = isset($_POST['is_employed']) ? 1 : 0;
        $course_job_match = null;
        
        if ($is_employed) {
            $course_job_match = predictCourseJobMatch(
                $alumni_profile['course_name'] ?? '',
                $alumni_profile['course_code'] ?? '',
                $current_position,
                $current_company,
                $employer_name,
                $work_classification,
                $work_classification_other,
                $alumni_profile['course_description'] ?? ''
            );
            if ($course_job_match === null) {
                $course_job_match = 0;
            }
        }
        
        // Handle photo upload
        $photo_updated = false;
        if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['photo'];
            $allowed_types = ['image/jpeg', 'image/png', 'image/jpg'];
            $max_size = 5 * 1024 * 1024; // 5MB
            
            if (!in_array($file['type'], $allowed_types)) {
                $error = 'Invalid image type. Please upload JPEG or PNG.';
            } elseif ($file['size'] > $max_size) {
                $error = 'Image too large. Maximum size is 5MB.';
            } else {
                $upload_dir = 'public/uploads/photos/';
                $file_extension = pathinfo($file['name'], PATHINFO_EXTENSION);
                $new_filename = 'profile_' . $user_id . '_' . time() . '.' . $file_extension;
                $upload_path = $upload_dir . $new_filename;
                
                // Ensure upload directory exists
                if (!file_exists($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }
                
                if (move_uploaded_file($file['tmp_name'], $upload_path)) {
                    // Delete old photo if exists
                    if ($alumni_profile['photo'] && file_exists($upload_dir . $alumni_profile['photo'])) {
                        unlink($upload_dir . $alumni_profile['photo']);
                    }
                    // Update photo in database
                    $photo_stmt = executeQuery($conn, "UPDATE alumni_profiles SET photo = ? WHERE user_id = ?", 
                                "si", [$new_filename, $user_id]);
                    if ($photo_stmt !== false) {
                        $photo_stmt->close();
                        $photo_updated = true;
                    }
                } else {
                    $error = 'Failed to upload photo. Please try again.';
                }
            }
        }
        
        if (empty($error)) {
            // Always include all fields (same as admin version)
            $sql = "UPDATE alumni_profiles SET 
                    first_name = ?, last_name = ?, middle_name = ?, gender = ?,
                    date_of_birth = ?, phone = ?, alternate_phone = ?, address = ?,
                    city = ?, state = ?, country = ?, postal_code = ?, bio = ?,
                    current_position = ?, monthly_income = ?, current_company = ?,
                    date_employed = ?, employer_name = ?, company_address = ?,
                    work_classification = ?, work_classification_other = ?, course_job_match = ?,
                    linkedin_url = ?, facebook_url = ?, twitter_url = ?, website_url = ?,
                    skills = ?, achievements = ?, is_employed = ?
                    WHERE user_id = ?";
            
            $monthly_income_value = !empty($monthly_income) ? floatval($monthly_income) : 0.00;
            $date_of_birth_value = !empty($date_of_birth) ? $date_of_birth : null;
            $date_employed_value = !empty($date_employed) ? $date_employed : null;
            $course_job_match_value = $course_job_match !== null ? intval($course_job_match) : 0;
            
            // Type string: 5s (names+gender+dob) + 7s(phone-postal) + 2s(bio-position) + 1d(income) + 1s(company) + 3s(date-address) + 2s(work class) + 1i(match) + 4s(social) + 2s(skills-achieve) + 2i(employed-userid) = 30 total
            $params = [
                $first_name, $last_name, $middle_name, $gender, $date_of_birth_value,
                $phone, $alternate_phone, $address, $city, $state, $country, $postal_code,
                $bio, $current_position, $monthly_income_value, $current_company,
                $date_employed_value, $employer_name, $company_address,
                $work_classification, $work_classification_other, $course_job_match_value,
                $linkedin_url, $facebook_url, $twitter_url, $website_url,
                $skills, $achievements, $is_employed, $user_id
            ];
            
            $types = "ssssssssssssssdsssssssisssssii";
            
            // Debug logging
            error_log("=== Profile Update Debug ===");
            error_log("Type string: " . $types);
            error_log("Type length: " . strlen($types));
            error_log("Param count: " . count($params));
            error_log("Params: " . print_r($params, true));
            
            if (strlen($types) !== count($params)) {
                error_log("ERROR: Mismatch! Types=" . strlen($types) . ", Params=" . count($params));
                die("Parameter count mismatch. Check error log for details.");
            }
            
            $stmt = executeQuery($conn, $sql, $types, $params);
            
            if ($stmt !== false) {
                $stmt->close();
                logActivity($conn, $user_id, 'update_profile', 'Updated profile information');
                redirectWithMessage(baseUrl('profile.php'), 'success', 'Profile updated successfully!');
            } else {
                // If photo was updated but profile data update failed, show appropriate message
                if ($photo_updated) {
                    redirectWithMessage(baseUrl('profile.php'), 'warning', 'Photo updated successfully, but some profile data failed to update. Please try again.');
                } else {
                    $error = 'Failed to update profile. Please try again.';
                }
            }
        } elseif ($photo_updated) {
            // If only photo was updated (no other profile changes or error in validation)
            logActivity($conn, $user_id, 'update_profile', 'Updated profile photo');
            redirectWithMessage(baseUrl('profile.php'), 'success', 'Profile photo updated successfully!');
        }
    }
}

// Refresh alumni profile after update
if ($alumni_profile) {
    $alumni_profile = fetchOne($conn, "SELECT ap.*, c.name as course_name, c.code as course_code, c.description as course_description 
                                        FROM alumni_profiles ap 
                                        LEFT JOIN courses c ON ap.course_id = c.id 
                                        WHERE ap.user_id = ?", "i", [$user_id]);
}

// Get employment history
$employment_history = [];
if ($alumni_profile) {
    $employment_history = fetchAll($conn, "SELECT * FROM employment_history 
                                            WHERE alumni_id = ? 
                                            ORDER BY is_current DESC, start_date DESC", 
                                    "i", [$alumni_profile['id']]);
}

include 'includes/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <?php include 'includes/sidebar.php'; ?>
        
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2"><i class="fas fa-user text-primary"></i> My Profile</h1>
                <div class="btn-toolbar mb-2 mb-md-0">
                    <?php if ($edit_mode): ?>
                        <a href="profile.php" class="btn btn-sm btn-secondary">
                            <i class="fas fa-times"></i> Cancel
                        </a>
                    <?php else: ?>
                        <a href="profile.php?edit=1" class="btn btn-sm btn-primary">
                            <i class="fas fa-edit"></i> Edit Profile
                        </a>
                    <?php endif; ?>
                </div>
            </div>
            
            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show">
                    <i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($error) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if ($alumni_profile): ?>
                <?php if ($edit_mode): ?>
                    <!-- Edit Mode -->
                    <form method="POST" action="" enctype="multipart/form-data">
                        <div class="card mb-4">
                            <div class="card-header bg-white">
                                <h5 class="mb-0">Personal Information</h5>
                            </div>
                            <div class="card-body">
                                <div class="row mb-3">
                                    <div class="col-md-12 text-center mb-3">
                                        <?php if ($alumni_profile['photo']): ?>
                                            <img src="public/uploads/photos/<?= htmlspecialchars($alumni_profile['photo']) ?>" 
                                                 class="profile-img" id="profileImagePreview" alt="Profile Photo">
                                        <?php else: ?>
                                            <div class="profile-img bg-primary text-white d-flex align-items-center justify-content-center mx-auto" id="profileImagePreview">
                                                <span style="font-size: 60px; font-weight: bold;">
                                                    <?= strtoupper(substr($alumni_profile['first_name'], 0, 1)) ?>
                                                </span>
                                            </div>
                                        <?php endif; ?>
                                        <div class="mt-3">
                                            <label for="photo" class="btn btn-outline-primary btn-sm">
                                                <i class="fas fa-camera"></i> Change Photo
                                            </label>
                                            <input type="file" class="d-none" id="photo" name="photo" accept="image/*" onchange="previewPhoto(this)">
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="row">
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">First Name *</label>
                                        <input type="text" class="form-control" name="first_name" required
                                               value="<?= htmlspecialchars($alumni_profile['first_name']) ?>">
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">Middle Name</label>
                                        <input type="text" class="form-control" name="middle_name"
                                               value="<?= htmlspecialchars($alumni_profile['middle_name'] ?? '') ?>">
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">Last Name *</label>
                                        <input type="text" class="form-control" name="last_name" required
                                               value="<?= htmlspecialchars($alumni_profile['last_name']) ?>">
                                    </div>
                                </div>
                                
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Gender</label>
                                        <select class="form-select" name="gender">
                                            <option value="">Select Gender</option>
                                            <option value="Male" <?= $alumni_profile['gender'] == 'Male' ? 'selected' : '' ?>>Male</option>
                                            <option value="Female" <?= $alumni_profile['gender'] == 'Female' ? 'selected' : '' ?>>Female</option>
                                            <option value="Other" <?= $alumni_profile['gender'] == 'Other' ? 'selected' : '' ?>>Other</option>
                                            <option value="Prefer not to say" <?= $alumni_profile['gender'] == 'Prefer not to say' ? 'selected' : '' ?>>Prefer not to say</option>
                                        </select>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Date of Birth</label>
                                        <input type="date" class="form-control" name="date_of_birth"
                                               value="<?= $alumni_profile['date_of_birth'] ?? '' ?>">
                                    </div>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label">Bio</label>
                                    <textarea class="form-control" name="bio" rows="3"><?= htmlspecialchars($alumni_profile['bio'] ?? '') ?></textarea>
                                </div>
                            </div>
                        </div>
                        
                        <div class="card mb-4">
                            <div class="card-header bg-white">
                                <h5 class="mb-0">Contact Information</h5>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Phone</label>
                                        <input type="tel" class="form-control" name="phone"
                                               value="<?= htmlspecialchars($alumni_profile['phone'] ?? '') ?>">
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Alternate Phone</label>
                                        <input type="tel" class="form-control" name="alternate_phone"
                                               value="<?= htmlspecialchars($alumni_profile['alternate_phone'] ?? '') ?>">
                                    </div>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label">Address</label>
                                    <textarea class="form-control" name="address" rows="2"><?= htmlspecialchars($alumni_profile['address'] ?? '') ?></textarea>
                                </div>
                                
                                <div class="row">
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">City</label>
                                        <input type="text" class="form-control" name="city"
                                               value="<?= htmlspecialchars($alumni_profile['city'] ?? '') ?>">
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">State/Province</label>
                                        <input type="text" class="form-control" name="state"
                                               value="<?= htmlspecialchars($alumni_profile['state'] ?? '') ?>">
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">Postal Code</label>
                                        <input type="text" class="form-control" name="postal_code"
                                               value="<?= htmlspecialchars($alumni_profile['postal_code'] ?? '') ?>">
                                    </div>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label">Country</label>
                                    <input type="text" class="form-control" name="country"
                                           value="<?= htmlspecialchars($alumni_profile['country'] ?? 'Philippines') ?>">
                                </div>
                            </div>
                        </div>
                        
                        <div class="card mb-4">
                            <div class="card-header bg-white">
                                <h5 class="mb-0"><i class="fas fa-briefcase"></i> Employment Information</h5>
                                <small class="text-muted">This information is used for job matching reports and statistics</small>
                            </div>
                            <div class="card-body">
                                <div class="mb-3">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="is_employed" id="is_employed"
                                               <?= $alumni_profile['is_employed'] ? 'checked' : '' ?>
                                               onchange="toggleEmploymentFields()">
                                        <label class="form-check-label" for="is_employed">
                                            <strong>Currently Employed</strong>
                                        </label>
                                    </div>
                                </div>
                                
                                <div id="employment_fields" style="<?= $alumni_profile['is_employed'] ? '' : 'display: none;' ?>">
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Date Employed</label>
                                            <input type="date" class="form-control" name="date_employed"
                                                   value="<?= htmlspecialchars($alumni_profile['date_employed'] ?? '') ?>"
                                                   max="<?= date('Y-m-d') ?>">
                                            <small class="text-muted">When did employment start?</small>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Current Position/Designation</label>
                                            <input type="text" class="form-control" name="current_position"
                                                   value="<?= htmlspecialchars($alumni_profile['current_position'] ?? '') ?>"
                                                   placeholder="e.g., Software Engineer, Teacher, Manager">
                                        </div>
                                    </div>
                                    
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Name of Employer</label>
                                            <input type="text" class="form-control" name="employer_name"
                                                   value="<?= htmlspecialchars($alumni_profile['employer_name'] ?? '') ?>"
                                                   placeholder="e.g., John Doe, ABC Corporation">
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Current Company</label>
                                            <input type="text" class="form-control" name="current_company"
                                                   value="<?= htmlspecialchars($alumni_profile['current_company'] ?? '') ?>"
                                                   placeholder="e.g., ABC Corporation">
                                        </div>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label class="form-label">Company/Employer Address</label>
                                        <textarea class="form-control" name="company_address" rows="2"
                                                  placeholder="Complete company address"><?= htmlspecialchars($alumni_profile['company_address'] ?? '') ?></textarea>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label class="form-label">Classification of Work</label>
                                        <select class="form-select" name="work_classification" id="work_classification"
                                                onchange="toggleWorkClassificationOther()">
                                            <option value="">Select Classification</option>
                                            <option value="Wage and Salary Workers" <?= ($alumni_profile['work_classification'] ?? '') == 'Wage and Salary Workers' ? 'selected' : '' ?>>Wage and Salary Workers</option>
                                            <option value="Self-employed without any paid employee" <?= ($alumni_profile['work_classification'] ?? '') == 'Self-employed without any paid employee' ? 'selected' : '' ?>>Self-employed without any paid employee</option>
                                            <option value="Employer in Own Family-Operated Farm or Business" <?= ($alumni_profile['work_classification'] ?? '') == 'Employer in Own Family-Operated Farm or Business' ? 'selected' : '' ?>>Employer in Own Family-Operated Farm or Business</option>
                                            <option value="Worked without pay in own family-operated farm or business" <?= ($alumni_profile['work_classification'] ?? '') == 'Worked without pay in own family-operated farm or business' ? 'selected' : '' ?>>Worked without pay in own family-operated farm or business</option>
                                            <option value="Others" <?= ($alumni_profile['work_classification'] ?? '') == 'Others' ? 'selected' : '' ?>>Others</option>
                                        </select>
                                    </div>
                                    
                                    <div class="mb-3" id="work_classification_other_div" style="<?= ($alumni_profile['work_classification'] ?? '') == 'Others' ? '' : 'display: none;' ?>">
                                        <label class="form-label">Please Specify</label>
                                        <input type="text" class="form-control" name="work_classification_other"
                                               value="<?= htmlspecialchars($alumni_profile['work_classification_other'] ?? '') ?>"
                                               placeholder="Please specify other classification">
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label class="form-label">Monthly Income/Salary (₱)</label>
                                        <input type="number" class="form-control" name="monthly_income"
                                               value="<?= htmlspecialchars($alumni_profile['monthly_income'] ?? '') ?>"
                                               placeholder="e.g., 25000" min="0" step="0.01">
                                        <small class="text-muted">Optional: Your income information is kept confidential</small>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label class="form-label d-block"><strong>AI Course-Job Matching</strong></label>
                                        <div class="alert alert-light border mb-2">
                                            <i class="fas fa-robot text-primary"></i> Job-course match is automatically computed when you save your profile.
                                        </div>
                                        <div class="small text-muted">
                                            Current stored result:
                                            <?php if (isset($alumni_profile['course_job_match']) && $alumni_profile['course_job_match'] !== null): ?>
                                                <?php if ($alumni_profile['course_job_match'] == 1): ?>
                                                    <span class="badge bg-success"><i class="fas fa-check-circle"></i> Match</span>
                                                <?php else: ?>
                                                    <span class="badge bg-danger"><i class="fas fa-times-circle"></i> Mismatch</span>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="badge bg-secondary">Not yet classified</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="card mb-4">
                            <div class="card-header bg-white">
                                <h5 class="mb-0">Professional Details</h5>
                            </div>
                            <div class="card-body">
                                <div class="mb-3">
                                    <label class="form-label">Skills</label>
                                    <textarea class="form-control" name="skills" rows="3"><?= htmlspecialchars($alumni_profile['skills'] ?? '') ?></textarea>
                                    <small class="text-muted">List your professional skills, separated by commas</small>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label">Achievements</label>
                                    <textarea class="form-control" name="achievements" rows="3"><?= htmlspecialchars($alumni_profile['achievements'] ?? '') ?></textarea>
                                </div>
                            </div>
                        </div>
                        
                        <div class="card mb-4">
                            <div class="card-header bg-white">
                                <h5 class="mb-0">Social Links</h5>
                            </div>
                            <div class="card-body">
                                <div class="mb-3">
                                    <label class="form-label"><i class="fab fa-linkedin text-primary"></i> LinkedIn URL</label>
                                    <input type="url" class="form-control" name="linkedin_url"
                                           value="<?= htmlspecialchars(($alumni_profile['linkedin_url'] ?? '') == '0' ? '' : ($alumni_profile['linkedin_url'] ?? '')) ?>"
                                           placeholder="https://linkedin.com/in/yourprofile">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label"><i class="fab fa-facebook text-primary"></i> Facebook URL</label>
                                    <input type="url" class="form-control" name="facebook_url"
                                           value="<?= htmlspecialchars(($alumni_profile['facebook_url'] ?? '') == '0' ? '' : ($alumni_profile['facebook_url'] ?? '')) ?>"
                                           placeholder="https://facebook.com/yourprofile">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label"><i class="fab fa-twitter text-info"></i> Twitter URL</label>
                                    <input type="url" class="form-control" name="twitter_url"
                                           value="<?= htmlspecialchars(($alumni_profile['twitter_url'] ?? '') == '0' ? '' : ($alumni_profile['twitter_url'] ?? '')) ?>"
                                           placeholder="https://twitter.com/yourprofile">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label"><i class="fas fa-globe text-secondary"></i> Website URL</label>
                                    <input type="url" class="form-control" name="website_url"
                                           value="<?= htmlspecialchars(($alumni_profile['website_url'] ?? '') == '0' ? '' : ($alumni_profile['website_url'] ?? '')) ?>"
                                           placeholder="https://yourwebsite.com">
                                </div>
                            </div>
                        </div>
                        
                        <div class="d-flex justify-content-between">
                            <a href="profile.php" class="btn btn-secondary">
                                <i class="fas fa-times"></i> Cancel
                            </a>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save"></i> Save Changes
                            </button>
                        </div>
                    </form>
                <?php else: ?>
                    <!-- View Mode -->
                    <div class="card mb-4">
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-3 text-center">
                                    <?php if ($alumni_profile['photo']): ?>
                                        <img src="public/uploads/photos/<?= htmlspecialchars($alumni_profile['photo']) ?>" 
                                             class="profile-img" alt="Profile Photo">
                                    <?php else: ?>
                                        <div class="profile-img bg-primary text-white d-flex align-items-center justify-content-center mx-auto">
                                            <span style="font-size: 60px; font-weight: bold;">
                                                <?= strtoupper(substr($alumni_profile['first_name'], 0, 1)) ?>
                                            </span>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <?php if ($user['status'] === 'active' || $alumni_profile['is_verified']): ?>
                                        <div class="mt-2">
                                            <span class="badge bg-success">
                                                <i class="fas fa-check-circle"></i> Verified
                                            </span>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                
                                <div class="col-md-9">
                                    <h2><?= htmlspecialchars($alumni_profile['first_name'] . ' ' . $alumni_profile['last_name']) ?></h2>
                                    <?php if ($alumni_profile['current_position']): ?>
                                        <h5 class="text-primary"><?= htmlspecialchars($alumni_profile['current_position']) ?></h5>
                                    <?php endif; ?>
                                    <?php if ($alumni_profile['current_company']): ?>
                                        <p class="text-muted"><i class="fas fa-building"></i> <?= htmlspecialchars($alumni_profile['current_company']) ?></p>
                                    <?php endif; ?>
                                    
                                    <?php if ($alumni_profile['bio']): ?>
                                        <p class="mt-3"><?= nl2br(htmlspecialchars($alumni_profile['bio'])) ?></p>
                                    <?php endif; ?>
                                    
                                    <div class="mt-3">
                                        <?php if ($alumni_profile['linkedin_url'] && $alumni_profile['linkedin_url'] != '0'): ?>
                                            <a href="<?= htmlspecialchars($alumni_profile['linkedin_url']) ?>" target="_blank" 
                                               class="btn btn-sm btn-outline-primary me-1">
                                                <i class="fab fa-linkedin"></i>
                                            </a>
                                        <?php endif; ?>
                                        <?php if ($alumni_profile['facebook_url'] && $alumni_profile['facebook_url'] != '0'): ?>
                                            <a href="<?= htmlspecialchars($alumni_profile['facebook_url']) ?>" target="_blank" 
                                               class="btn btn-sm btn-outline-primary me-1">
                                                <i class="fab fa-facebook"></i>
                                            </a>
                                        <?php endif; ?>
                                        <?php if ($alumni_profile['twitter_url'] && $alumni_profile['twitter_url'] != '0'): ?>
                                            <a href="<?= htmlspecialchars($alumni_profile['twitter_url']) ?>" target="_blank" 
                                               class="btn btn-sm btn-outline-info me-1">
                                                <i class="fab fa-twitter"></i>
                                            </a>
                                        <?php endif; ?>
                                        <?php if ($alumni_profile['website_url'] && $alumni_profile['website_url'] != '0'): ?>
                                            <a href="<?= htmlspecialchars($alumni_profile['website_url']) ?>" target="_blank" 
                                               class="btn btn-sm btn-outline-secondary">
                                                <i class="fas fa-globe"></i>
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-4">
                            <div class="card h-100">
                                <div class="card-header bg-white">
                                    <h6 class="mb-0"><i class="fas fa-info-circle text-primary"></i> Basic Information</h6>
                                </div>
                                <div class="card-body">
                                    <p><strong>Email:</strong> <?= htmlspecialchars($user['email']) ?></p>
                                    <p><strong>Student ID:</strong> <?= htmlspecialchars($alumni_profile['student_id']) ?></p>
                                    <p><strong>Course:</strong> <?= htmlspecialchars($alumni_profile['course_name']) ?></p>
                                    <p><strong>Batch:</strong> Class of <?= $alumni_profile['batch_year'] ?></p>
                                    <p><strong>Section:</strong> <?= $alumni_profile['section'] ? htmlspecialchars($alumni_profile['section']) : '<span class="text-muted">Not specified</span>' ?></p>
                                    <p><strong>Gender:</strong> <?= $alumni_profile['gender'] ? htmlspecialchars($alumni_profile['gender']) : '<span class="text-muted">Not specified</span>' ?></p>
                                    <p><strong>Date of Birth:</strong> <?= $alumni_profile['date_of_birth'] ? date('M d, Y', strtotime($alumni_profile['date_of_birth'])) : '<span class="text-muted">Not specified</span>' ?></p>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-md-6 mb-4">
                            <div class="card h-100">
                                <div class="card-header bg-white">
                                    <h6 class="mb-0"><i class="fas fa-phone text-primary"></i> Contact Information</h6>
                                </div>
                                <div class="card-body">
                                    <p><strong>Phone:</strong> <?= $alumni_profile['phone'] ? htmlspecialchars($alumni_profile['phone']) : '<span class="text-muted">Not specified</span>' ?></p>
                                    <p><strong>Alternate Phone:</strong> <?= $alumni_profile['alternate_phone'] ? htmlspecialchars($alumni_profile['alternate_phone']) : '<span class="text-muted">Not specified</span>' ?></p>
                                    <p><strong>Address:</strong><br><?= $alumni_profile['address'] ? nl2br(htmlspecialchars($alumni_profile['address'])) : '<span class="text-muted">Not specified</span>' ?></p>
                                    <p><strong>City:</strong> <?= $alumni_profile['city'] ? htmlspecialchars($alumni_profile['city']) : '<span class="text-muted">Not specified</span>' ?></p>
                                    <p><strong>State/Province:</strong> <?= $alumni_profile['state'] ? htmlspecialchars($alumni_profile['state']) : '<span class="text-muted">Not specified</span>' ?></p>
                                    <p><strong>Country:</strong> <?= $alumni_profile['country'] ? htmlspecialchars($alumni_profile['country']) : '<span class="text-muted">Not specified</span>' ?></p>
                                    <p><strong>Postal Code:</strong> <?= $alumni_profile['postal_code'] ? htmlspecialchars($alumni_profile['postal_code']) : '<span class="text-muted">Not specified</span>' ?></p>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Employment Information -->
                    <div class="row">
                        <div class="col-md-12 mb-4">
                            <div class="card">
                                <div class="card-header bg-white">
                                    <h6 class="mb-0"><i class="fas fa-briefcase text-primary"></i> Employment Information</h6>
                                </div>
                                <div class="card-body">
                                    <p><strong>Employment Status:</strong> <?= $alumni_profile['is_employed'] ? '<span class="badge bg-success">Employed</span>' : '<span class="badge bg-secondary">Not Employed</span>' ?></p>
                                    
                                    <?php if ($alumni_profile['is_employed']): ?>
                                        <p><strong>Date Employed:</strong> <?= $alumni_profile['date_employed'] ? date('M d, Y', strtotime($alumni_profile['date_employed'])) : '<span class="text-muted">Not specified</span>' ?></p>
                                        <p><strong>Current Position/Designation:</strong> <?= $alumni_profile['current_position'] ? htmlspecialchars($alumni_profile['current_position']) : '<span class="text-muted">Not specified</span>' ?></p>
                                        <p><strong>Name of Employer:</strong> <?= $alumni_profile['employer_name'] ? htmlspecialchars($alumni_profile['employer_name']) : '<span class="text-muted">Not specified</span>' ?></p>
                                        <p><strong>Current Company:</strong> <?= $alumni_profile['current_company'] ? htmlspecialchars($alumni_profile['current_company']) : '<span class="text-muted">Not specified</span>' ?></p>
                                        <p><strong>Company/Employer Address:</strong> <?= $alumni_profile['company_address'] ? nl2br(htmlspecialchars($alumni_profile['company_address'])) : '<span class="text-muted">Not specified</span>' ?></p>
                                        <p><strong>Classification of Work:</strong> 
                                            <?php 
                                            if ($alumni_profile['work_classification']) {
                                                echo htmlspecialchars($alumni_profile['work_classification']);
                                                if ($alumni_profile['work_classification'] == 'Others' && $alumni_profile['work_classification_other']) {
                                                    echo ' - ' . htmlspecialchars($alumni_profile['work_classification_other']);
                                                }
                                            } else {
                                                echo '<span class="text-muted">Not specified</span>';
                                            }
                                            ?>
                                        </p>
                                        <p><strong>Monthly Income/Salary (₱):</strong> <?= ($alumni_profile['monthly_income'] && $alumni_profile['monthly_income'] > 0) ? '₱' . number_format($alumni_profile['monthly_income'], 2) : '<span class="text-muted">Not specified</span>' ?></p>
                                        <p><strong>Job Match with Course:</strong> 
                                            <?php 
                                            if (isset($alumni_profile['course_job_match']) && $alumni_profile['course_job_match'] !== null) {
                                                if ($alumni_profile['course_job_match'] == 1) {
                                                    echo '<span class="badge bg-success"><i class="fas fa-check-circle"></i> Yes, it matches/relates</span>';
                                                } else {
                                                    echo '<span class="badge bg-danger"><i class="fas fa-times-circle"></i> No, it doesn\'t match</span>';
                                                }
                                            } else {
                                                echo '<span class="text-muted">Not specified</span>';
                                            }
                                            ?>
                                        </p>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Professional Details -->
                    <div class="row">
                        <div class="col-md-6 mb-4">
                            <div class="card h-100">
                                <div class="card-header bg-white">
                                    <h6 class="mb-0"><i class="fas fa-cogs text-primary"></i> Skills</h6>
                                </div>
                                <div class="card-body">
                                    <?= $alumni_profile['skills'] ? nl2br(htmlspecialchars($alumni_profile['skills'])) : '<span class="text-muted">No skills listed yet</span>' ?>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-md-6 mb-4">
                            <div class="card h-100">
                                <div class="card-header bg-white">
                                    <h6 class="mb-0"><i class="fas fa-trophy text-primary"></i> Achievements</h6>
                                </div>
                                <div class="card-body">
                                    <?= $alumni_profile['achievements'] ? nl2br(htmlspecialchars($alumni_profile['achievements'])) : '<span class="text-muted">No achievements listed yet</span>' ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Social Links -->
                    <div class="card mb-4">
                        <div class="card-header bg-white">
                            <h6 class="mb-0"><i class="fas fa-link text-primary"></i> Social Links</h6>
                        </div>
                        <div class="card-body">
                            <p><strong><i class="fab fa-linkedin text-primary"></i> LinkedIn:</strong> 
                                <?= ($alumni_profile['linkedin_url'] && $alumni_profile['linkedin_url'] != '0') ? '<a href="' . htmlspecialchars($alumni_profile['linkedin_url']) . '" target="_blank">' . htmlspecialchars($alumni_profile['linkedin_url']) . '</a>' : '<span class="text-muted">Not specified</span>' ?>
                            </p>
                            <p><strong><i class="fab fa-facebook text-primary"></i> Facebook:</strong> 
                                <?= ($alumni_profile['facebook_url'] && $alumni_profile['facebook_url'] != '0') ? '<a href="' . htmlspecialchars($alumni_profile['facebook_url']) . '" target="_blank">' . htmlspecialchars($alumni_profile['facebook_url']) . '</a>' : '<span class="text-muted">Not specified</span>' ?>
                            </p>
                            <p><strong><i class="fab fa-twitter text-info"></i> Twitter:</strong> 
                                <?= ($alumni_profile['twitter_url'] && $alumni_profile['twitter_url'] != '0') ? '<a href="' . htmlspecialchars($alumni_profile['twitter_url']) . '" target="_blank">' . htmlspecialchars($alumni_profile['twitter_url']) . '</a>' : '<span class="text-muted">Not specified</span>' ?>
                            </p>
                            <p><strong><i class="fas fa-globe text-secondary"></i> Website:</strong> 
                                <?= ($alumni_profile['website_url'] && $alumni_profile['website_url'] != '0') ? '<a href="' . htmlspecialchars($alumni_profile['website_url']) . '" target="_blank">' . htmlspecialchars($alumni_profile['website_url']) . '</a>' : '<span class="text-muted">Not specified</span>' ?>
                            </p>
                        </div>
                    </div>
                    
                    <!-- Employment History -->
                    <div class="card mb-4">
                        <div class="card-header bg-white d-flex justify-content-between align-items-center">
                            <h6 class="mb-0"><i class="fas fa-briefcase text-primary"></i> Employment History</h6>
                            <button class="btn btn-sm btn-primary" onclick="showEmploymentModal()">
                                <i class="fas fa-plus"></i> Add Employment
                            </button>
                        </div>
                        <div class="card-body" id="employment-list">
                            <?php if (empty($employment_history)): ?>
                                <p class="text-muted">No employment history added yet.</p>
                            <?php else: ?>
                                <?php foreach ($employment_history as $job): ?>
                                    <div class="border-bottom pb-3 mb-3">
                                        <div class="d-flex justify-content-between align-items-start">
                                            <div>
                                                <h6 class="mb-1">
                                                    <?= htmlspecialchars($job['position']) ?>
                                                    <?php if ($job['is_current']): ?>
                                                        <span class="badge bg-success ms-2">Current</span>
                                                    <?php endif; ?>
                                                </h6>
                                                <p class="text-primary mb-1">
                                                    <i class="fas fa-building"></i> <?= htmlspecialchars($job['company_name']) ?>
                                                </p>
                                                <p class="text-muted small mb-2">
                                                    <i class="fas fa-calendar"></i> 
                                                    <?= date('M Y', strtotime($job['start_date'])) ?> - 
                                                    <?= $job['end_date'] ? date('M Y', strtotime($job['end_date'])) : 'Present' ?>
                                                    | <i class="fas fa-tag"></i> <?= htmlspecialchars($job['employment_type']) ?>
                                                    <?php if ($job['location']): ?>
                                                        | <i class="fas fa-map-marker-alt"></i> <?= htmlspecialchars($job['location']) ?>
                                                    <?php endif; ?>
                                                </p>
                                                <?php if ($job['description']): ?>
                                                    <p class="mb-1"><?= nl2br(htmlspecialchars($job['description'])) ?></p>
                                                <?php endif; ?>
                                                <?php if ($job['achievements']): ?>
                                                    <div class="mt-2">
                                                        <strong class="text-success">Key Achievements:</strong>
                                                        <p class="mb-0"><?= nl2br(htmlspecialchars($job['achievements'])) ?></p>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                            <div class="btn-group">
                                                <button class="btn btn-sm btn-outline-primary" onclick="editEmployment(<?= $job['id'] ?>)">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <button class="btn btn-sm btn-outline-danger" onclick="deleteEmployment(<?= $job['id'] ?>)">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
            <?php else: ?>
                <!-- No profile exists -->
                <div class="alert alert-warning">
                    <i class="fas fa-exclamation-triangle"></i> 
                    Your alumni profile is not yet set up. Please contact the administrator.
                </div>
            <?php endif; ?>
        </main>
    </div>
</div>

<!-- Employment History Modal -->
<div class="modal fade" id="employmentModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="employmentModalTitle">Add Employment History</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="employmentForm">
                <input type="hidden" id="employment_id" name="id">
                <input type="hidden" name="user_id" value="<?= $user_id ?>">
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Position/Designation *</label>
                            <input type="text" class="form-control" name="position" required placeholder="e.g., Software Engineer, Teacher">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Employer Name *</label>
                            <input type="text" class="form-control" name="employer_name" required placeholder="Name of employer/supervisor">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Company Name *</label>
                            <input type="text" class="form-control" name="company_name" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Employment Type *</label>
                            <select class="form-select" name="employment_type" required>
                                <option value="">Select Type</option>
                                <option value="Full-time">Full-time</option>
                                <option value="Part-time">Part-time</option>
                                <option value="Contract">Contract</option>
                                <option value="Freelance">Freelance</option>
                                <option value="Internship">Internship</option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Company Address *</label>
                        <textarea class="form-control" name="company_address" rows="2" required placeholder="Complete company address"></textarea>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Location (City, Country)</label>
                            <input type="text" class="form-control" name="location" placeholder="e.g., Manila, Philippines">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Monthly Income (₱) *</label>
                            <input type="number" class="form-control" name="monthly_income" required placeholder="e.g., 25000" min="0" step="0.01">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Classification of Work *</label>
                        <select class="form-select" name="work_classification" id="work_classification" required onchange="toggleWorkClassOther()">
                            <option value="">Select Classification</option>
                            <option value="Wage and Salary Workers">Wage and Salary Workers</option>
                            <option value="Self-employed without any paid employee">Self-employed without any paid employee</option>
                            <option value="Employer in Own Family-Operated Farm or Business">Employer in Own Family-Operated Farm or Business</option>
                            <option value="Worked without pay in own family-operated farm or business">Worked without pay in own family-operated farm or business</option>
                            <option value="Others">Others</option>
                        </select>
                    </div>
                    <div class="mb-3" id="work_class_other_div" style="display: none;">
                        <label class="form-label">Please Specify *</label>
                        <input type="text" class="form-control" name="work_classification_other" id="work_classification_other" placeholder="Specify other classification">
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Start Date *</label>
                            <input type="date" class="form-control" name="start_date" id="start_date" required max="<?= date('Y-m-d') ?>">
                            <small class="text-muted">Cannot select future dates</small>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">End Date</label>
                            <input type="date" class="form-control" name="end_date" id="end_date" max="<?= date('Y-m-d') ?>">
                            <small class="text-muted" id="end_date_hint">Must be after start date</small>
                            <div class="form-check mt-2">
                                <input class="form-check-input" type="checkbox" name="is_current" id="is_current">
                                <label class="form-check-label" for="is_current">
                                    I currently work here
                                </label>
                            </div>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">AI Course-Job Matching</label>
                        <div class="alert alert-light border mb-0">
                            <i class="fas fa-robot text-primary"></i> Match/mismatch is automatically computed from your course and job details.
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Job Description</label>
                        <textarea class="form-control" name="description" rows="3" placeholder="Describe your responsibilities and duties"></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Key Achievements</label>
                        <textarea class="form-control" name="achievements" rows="3" placeholder="Notable accomplishments in this role"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
let employmentModal;

document.addEventListener('DOMContentLoaded', function() {
    employmentModal = new bootstrap.Modal(document.getElementById('employmentModal'));
    
    const startDateInput = document.querySelector('[name="start_date"]');
    const endDateInput = document.getElementById('end_date');
    const isCurrentCheckbox = document.getElementById('is_current');
    
    // Validate start date (cannot be in the future)
    startDateInput.addEventListener('change', function() {
        const today = new Date().toISOString().split('T')[0];
        if (this.value > today) {
            alert('Start date cannot be in the future!');
            this.value = today;
        }
        // Update end date minimum
        if (this.value) {
            endDateInput.min = this.value;
        }
    });
    
    // Validate end date (must be after start date and not in future)
    endDateInput.addEventListener('change', function() {
        const startDate = startDateInput.value;
        const endDate = this.value;
        const today = new Date().toISOString().split('T')[0];
        
        if (endDate > today) {
            alert('End date cannot be in the future!');
            this.value = today;
            return;
        }
        
        if (startDate && endDate && endDate < startDate) {
            alert('End date cannot be before start date!');
            this.value = '';
        }
    });
    
    // Toggle end date field based on "currently work here" checkbox
    isCurrentCheckbox.addEventListener('change', function() {
        endDateInput.disabled = this.checked;
        if (this.checked) {
            endDateInput.value = '';
        }
    });
    
    // Handle form submission
    document.getElementById('employmentForm').addEventListener('submit', function(e) {
        e.preventDefault();
        
        // Validate dates before submission
        const startDate = startDateInput.value;
        const endDate = endDateInput.value;
        const today = new Date().toISOString().split('T')[0];
        const isCurrentJob = isCurrentCheckbox.checked;
        
        // Check if start date is in the future
        if (startDate > today) {
            alert('Start date cannot be in the future!');
            return false;
        }
        
        // Check if end date is in the future
        if (endDate && endDate > today) {
            alert('End date cannot be in the future!');
            return false;
        }
        
        // Check if end date is before start date
        if (!isCurrentJob && endDate && startDate && endDate < startDate) {
            alert('End date cannot be before start date!');
            return false;
        }
        
        const formData = new FormData(this);
        const employmentId = document.getElementById('employment_id').value;
        formData.append('action', employmentId ? 'edit' : 'add');
        
        fetch('ajax/employment-history.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                employmentModal.hide();
                location.reload();
            } else {
                alert(data.message || 'An error occurred');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('An error occurred. Please try again.');
        });
    });
    
    // Photo preview functionality
    window.previewPhoto = function(input) {
        if (input.files && input.files[0]) {
            const reader = new FileReader();
            reader.onload = function(e) {
                const preview = document.getElementById('profileImagePreview');
                if (preview.tagName === 'IMG') {
                    preview.src = e.target.result;
                } else {
                    // Replace div with img
                    const img = document.createElement('img');
                    img.src = e.target.result;
                    img.className = 'profile-img';
                    img.id = 'profileImagePreview';
                    img.alt = 'Profile Photo';
                    preview.replaceWith(img);
                }
            };
            reader.readAsDataURL(input.files[0]);
        }
    };
});

// Toggle employment fields visibility
function toggleEmploymentFields() {
    const isEmployed = document.getElementById('is_employed').checked;
    const employmentFields = document.getElementById('employment_fields');
    if (employmentFields) {
        employmentFields.style.display = isEmployed ? '' : 'none';
    }
}

// Toggle work classification other field (for main profile form)
function toggleWorkClassificationOther() {
    const workClassification = document.getElementById('work_classification');
    if (!workClassification) return;
    
    const otherDiv = document.getElementById('work_classification_other_div');
    if (otherDiv) {
        otherDiv.style.display = workClassification.value === 'Others' ? '' : 'none';
    }
}

// Toggle work classification other field (for employment history modal)
function toggleWorkClassOther() {
    const workClass = document.getElementById('work_classification').value;
    const otherDiv = document.getElementById('work_class_other_div');
    const otherInput = document.getElementById('work_classification_other');
    
    if (workClass === 'Others') {
        otherDiv.style.display = 'block';
        otherInput.required = true;
    } else {
        otherDiv.style.display = 'none';
        otherInput.required = false;
        otherInput.value = '';
    }
}

function showEmploymentModal() {
    document.getElementById('employmentForm').reset();
    document.getElementById('employment_id').value = '';
    document.getElementById('employmentModalTitle').textContent = 'Add Employment History';
    document.getElementById('end_date').disabled = false;
    document.getElementById('work_class_other_div').style.display = 'none';
    document.getElementById('work_classification_other').required = false;
    employmentModal.show();
}

function editEmployment(id) {
    const formData = new FormData();
    formData.append('action', 'get');
    formData.append('id', id);
    formData.append('user_id', <?= $user_id ?>);
    
    fetch('ajax/employment-history.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            const employment = data.data;
            document.getElementById('employment_id').value = employment.id;
            document.querySelector('[name="position"]').value = employment.position;
            document.querySelector('[name="employer_name"]').value = employment.employer_name || '';
            document.querySelector('[name="company_name"]').value = employment.company_name;
            document.querySelector('[name="company_address"]').value = employment.company_address || '';
            document.querySelector('[name="employment_type"]').value = employment.employment_type;
            document.querySelector('[name="location"]').value = employment.location || '';
            document.querySelector('[name="work_classification"]').value = employment.work_classification || '';
            document.querySelector('[name="work_classification_other"]').value = employment.work_classification_other || '';
            document.querySelector('[name="monthly_income"]').value = employment.monthly_income || '';
            
            document.querySelector('[name="start_date"]').value = employment.start_date;
            document.querySelector('[name="end_date"]').value = employment.end_date || '';
            document.querySelector('[name="description"]').value = employment.description || '';
            document.querySelector('[name="achievements"]').value = employment.achievements || '';
            document.getElementById('is_current').checked = employment.is_current == 1;
            document.getElementById('end_date').disabled = employment.is_current == 1;
            
            // Toggle work classification other field
            toggleWorkClassOther();
            
            document.getElementById('employmentModalTitle').textContent = 'Edit Employment History';
            employmentModal.show();
        } else {
            alert(data.message || 'Failed to load employment data');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert('An error occurred. Please try again.');
    });
}

function deleteEmployment(id) {
    if (!confirm('Are you sure you want to delete this employment history?')) {
        return;
    }
    
    const formData = new FormData();
    formData.append('action', 'delete');
    formData.append('id', id);
    formData.append('user_id', <?= $user_id ?>);
    
    fetch('ajax/employment-history.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            location.reload();
        } else {
            alert(data.message || 'Failed to delete employment history');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert('An error occurred. Please try again.');
    });
}
</script>

<?php 
ob_end_flush(); // Flush output buffer
include 'includes/footer.php'; 
?>
