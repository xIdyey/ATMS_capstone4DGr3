<?php
require_once __DIR__ . '/../init.php';
require_once INCLUDES_PATH . '/auth.php';

requireAdmin();

$pageTitle = 'Edit Alumni Profile';
$error = '';
$success = '';

// Get alumni ID from URL
$alumni_id = $_GET['id'] ?? 0;

if (!$alumni_id) {
    header('Location: users.php');
    exit();
}

// Get user and alumni profile
$user = fetchOne($conn, "SELECT * FROM users WHERE id = ? AND role = 'alumni'", "i", [$alumni_id]);

if (!$user) {
    header('Location: users.php');
    exit();
}

$alumni_profile = fetchOne($conn, "SELECT ap.*, c.name as course_name, c.code as course_code, c.description as course_description 
                                    FROM alumni_profiles ap 
                                    LEFT JOIN courses c ON ap.course_id = c.id 
                                    WHERE ap.user_id = ?", "i", [$alumni_id]);

if (!$alumni_profile) {
    $error = 'Alumni profile not found.';
}

// Get courses for dropdown
$courses = fetchAll($conn, "SELECT id, name, code FROM courses WHERE status = 'active' ORDER BY name");

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $alumni_profile) {
    // Capture old values for audit logging
    $old_values = [];
    $new_values = [];
    $changes = [];
    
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
    
    // Track changes for audit log
    if ($alumni_profile['first_name'] != $first_name) {
        $changes[] = "First name: '{$alumni_profile['first_name']}' → '$first_name'";
    }
    if ($alumni_profile['last_name'] != $last_name) {
        $changes[] = "Last name: '{$alumni_profile['last_name']}' → '$last_name'";
    }
    if ($alumni_profile['phone'] != $phone) {
        $changes[] = "Phone updated";
    }
    if ($alumni_profile['current_position'] != $current_position) {
        $changes[] = "Position: '{$alumni_profile['current_position']}' → '$current_position'";
    }
    if ($alumni_profile['current_company'] != $current_company) {
        $changes[] = "Company: '{$alumni_profile['current_company']}' → '$current_company'";
    }
    if ($alumni_profile['is_employed'] != $is_employed) {
        $changes[] = "Employment status: " . ($is_employed ? "Now employed" : "No longer employed");
    }
    if ($alumni_profile['date_employed'] != $date_employed) {
        $changes[] = "Date employed updated";
    }
    if ($alumni_profile['employer_name'] != $employer_name) {
        $changes[] = "Employer name updated";
    }
    if ($alumni_profile['work_classification'] != $work_classification) {
        $changes[] = "Work classification updated";
    }
    if (isset($alumni_profile['course_job_match']) && $alumni_profile['course_job_match'] !== $course_job_match) {
        $old_match = $alumni_profile['course_job_match'] === 1 ? 'Match' : ($alumni_profile['course_job_match'] === 0 ? 'Mismatch' : 'Unknown');
        $new_match = $course_job_match === 1 ? 'Match' : ($course_job_match === 0 ? 'Mismatch' : 'Unknown');
        $changes[] = "Job-Course Match: '$old_match' → '$new_match'";
    }
    
    // Handle photo upload
    if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
        $file = $_FILES['photo'];
        $allowed_types = ['image/jpeg', 'image/png', 'image/jpg'];
        $max_size = 5 * 1024 * 1024; // 5MB
        
        if (!in_array($file['type'], $allowed_types)) {
            $error = 'Invalid image type. Please upload JPEG or PNG.';
        } elseif ($file['size'] > $max_size) {
            $error = 'Image too large. Maximum size is 5MB.';
        } else {
            $upload_dir = '../public/uploads/photos/';
            $file_extension = pathinfo($file['name'], PATHINFO_EXTENSION);
            $new_filename = 'profile_' . $alumni_id . '_' . time() . '.' . $file_extension;
            $upload_path = $upload_dir . $new_filename;
            
            if (move_uploaded_file($file['tmp_name'], $upload_path)) {
                // Delete old photo if exists
                if ($alumni_profile['photo'] && file_exists($upload_dir . $alumni_profile['photo'])) {
                    unlink($upload_dir . $alumni_profile['photo']);
                }
                // Update photo in database
                executeQuery($conn, "UPDATE alumni_profiles SET photo = ? WHERE user_id = ?", 
                            "si", [$new_filename, $alumni_id]);
                $changes[] = "Profile photo updated";
            }
        }
    }
    
    if (empty($error)) {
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
        $date_employed_value = !empty($date_employed) ? $date_employed : null;
        $result = executeQuery($conn, $sql, "ssssssssssssssdsssssssisssssii", [
            $first_name, $last_name, $middle_name, $gender, $date_of_birth ?: null,
            $phone, $alternate_phone, $address, $city, $state, $country, $postal_code,
            $bio, $current_position, $monthly_income_value, $current_company,
            $date_employed_value, $employer_name, $company_address,
            $work_classification, $work_classification_other, $course_job_match,
            $linkedin_url, $facebook_url, $twitter_url, $website_url,
            $skills, $achievements, $is_employed, $alumni_id
        ]);
        
        if ($result) {
            // Log the admin edit activity with details
            $admin_name = getUserName();
            $alumni_name = "$first_name $last_name";
            $change_summary = !empty($changes) ? implode("; ", $changes) : "Profile updated";
            
            logActivity($conn, getUserId(), 'admin_edit_alumni', 
                       "Admin '$admin_name' edited alumni profile of '$alumni_name'. Changes: $change_summary", 
                       'alumni_profile', $alumni_id);
            
            // Redirect back to edit page to allow further edits
            redirectWithMessage('edit-alumni.php?id=' . $alumni_id, 'success', 'Alumni profile updated successfully!');
        } else {
            $error = 'Failed to update profile. Please try again.';
        }
    }
}

// Refresh alumni profile after update
if ($alumni_profile) {
    $alumni_profile = fetchOne($conn, "SELECT ap.*, c.name as course_name, c.code as course_code, c.description as course_description 
                                        FROM alumni_profiles ap 
                                        LEFT JOIN courses c ON ap.course_id = c.id 
                                        WHERE ap.user_id = ?", "i", [$alumni_id]);
}

// Get employment history
$employment_history = [];
if ($alumni_profile) {
    $employment_history = fetchAll($conn, "SELECT * FROM employment_history 
                                            WHERE alumni_id = ? 
                                            ORDER BY is_current DESC, start_date DESC", 
                                    "i", [$alumni_profile['id']]);
}

include '../includes/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <?php include '../includes/sidebar.php'; ?>
        
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2"><i class="fas fa-user-edit text-primary"></i> Edit Alumni Profile</h1>
                <div class="btn-toolbar mb-2 mb-md-0">
                    <a href="users.php" class="btn btn-sm btn-secondary">
                        <i class="fas fa-arrow-left"></i> Back to Users
                    </a>
                </div>
            </div>
            
            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show">
                    <i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($error) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if ($success): ?>
                <div class="alert alert-success alert-dismissible fade show">
                    <i class="fas fa-check-circle"></i> <?= htmlspecialchars($success) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if ($alumni_profile): ?>
                <div class="alert alert-info mb-4">
                    <i class="fas fa-info-circle"></i> <strong>Note:</strong> You are editing the profile of 
                    <strong><?= htmlspecialchars($alumni_profile['first_name'] . ' ' . $alumni_profile['last_name']) ?></strong> 
                    (<?= htmlspecialchars($user['email']) ?>). All changes will be logged for audit purposes.
                </div>
                
                <form method="POST" action="" enctype="multipart/form-data">
                    <div class="card mb-4">
                        <div class="card-header bg-white">
                            <h5 class="mb-0">Personal Information</h5>
                        </div>
                        <div class="card-body">
                            <div class="row mb-3">
                                <div class="col-md-12 text-center mb-3">
                                    <?php if ($alumni_profile['photo']): ?>
                                        <img src="<?= uploadUrl('photos/' . htmlspecialchars($alumni_profile['photo'])) ?>" 
                                             class="profile-img" alt="Profile Photo">
                                    <?php else: ?>
                                        <div class="profile-img bg-primary text-white d-flex align-items-center justify-content-center mx-auto">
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
                                        <div id="photoPreview" class="mt-2"></div>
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
                                    <small class="text-muted">Optional: Income information is kept confidential</small>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label d-block"><strong>AI Course-Job Matching</strong></label>
                                    <div class="alert alert-light border mb-2">
                                        <i class="fas fa-robot text-primary"></i> Job-course match is automatically computed when you save this profile.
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
                                <small class="text-muted">List professional skills, separated by commas</small>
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
                    
                    <div class="d-flex justify-content-between mb-4">
                        <a href="users.php" class="btn btn-secondary">
                            <i class="fas fa-times"></i> Cancel
                        </a>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> Save Changes
                        </button>
                    </div>
                </form>
                
                <!-- Employment History -->
                <div class="card mb-4">
                    <div class="card-header bg-white">
                        <h5 class="mb-0"><i class="fas fa-briefcase text-primary"></i> Employment History</h5>
                        <small class="text-muted d-block mt-1">
                            <i class="fas fa-info-circle"></i> As admin, you can only view and delete employment history. Alumni manage their own entries.
                        </small>
                    </div>
                    <div class="card-body">
                        <?php if (empty($employment_history)): ?>
                            <p class="text-muted">No employment history added yet. The alumni can add entries from their profile page.</p>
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
                                        <div>
                                            <button class="btn btn-sm btn-outline-danger" onclick="deleteEmployment(<?= $job['id'] ?>)" title="Delete entry">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            <?php else: ?>
                <div class="alert alert-warning">
                    <i class="fas fa-exclamation-triangle"></i> Alumni profile not found.
                </div>
            <?php endif; ?>
        </main>
    </div>
</div>

<script>
// Toggle employment fields visibility
function toggleEmploymentFields() {
    const isEmployed = document.getElementById('is_employed').checked;
    const employmentFields = document.getElementById('employment_fields');
    if (employmentFields) {
        employmentFields.style.display = isEmployed ? '' : 'none';
    }
}

// Toggle work classification other field
function toggleWorkClassificationOther() {
    const workClassification = document.getElementById('work_classification').value;
    const otherDiv = document.getElementById('work_classification_other_div');
    if (otherDiv) {
        otherDiv.style.display = workClassification === 'Others' ? '' : 'none';
    }
}

// Photo preview functionality
function previewPhoto(input) {
    const preview = document.querySelector('.profile-img');
    const previewDiv = document.getElementById('photoPreview');
    
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        
        reader.onload = function(e) {
            if (preview.tagName === 'IMG') {
                preview.src = e.target.result;
            } else {
                // If it's a div placeholder, replace with img
                const newImg = document.createElement('img');
                newImg.src = e.target.result;
                newImg.className = 'profile-img';
                newImg.alt = 'Profile Photo';
                preview.parentNode.replaceChild(newImg, preview);
            }
            
            // Show filename
            previewDiv.innerHTML = '<small class="text-success"><i class="fas fa-check-circle"></i> ' + input.files[0].name + ' selected</small>';
        };
        
        reader.readAsDataURL(input.files[0]);
    }
}

// Admin can only delete employment history entries (moderation)
function deleteEmployment(id) {
    if (!confirm('Are you sure you want to delete this employment history entry? This action cannot be undone.')) {
        return;
    }
    
    const formData = new FormData();
    formData.append('action', 'delete');
    formData.append('id', id);
    formData.append('user_id', <?= $alumni_id ?>);
    
    fetch('../ajax/employment-history.php', {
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

<?php include '../includes/footer.php'; ?>
