<?php
require_once __DIR__ . '/../init.php';

requireLogin();

header('Content-Type: application/json');

$action = $_POST['action'] ?? '';
$response = ['success' => false, 'message' => ''];

// Get alumni profile details with course context for AI matching
function getAlumniProfileWithCourse($conn, $user_id) {
    return fetchOne($conn, "SELECT ap.id, c.name as course_name, c.code as course_code, c.description as course_description
                            FROM alumni_profiles ap
                            LEFT JOIN courses c ON ap.course_id = c.id
                            WHERE ap.user_id = ?", "i", [$user_id]);
}

// Check if user has permission to add/edit employment history
function canEditEmployment($conn, $user_id, $target_user_id) {
    // Only alumni can add/edit their own employment history
    // Admins cannot add or edit (data authenticity)
    return $user_id == $target_user_id;
}

// Check if user has permission to delete employment history
function canDeleteEmployment($conn, $user_id, $target_user_id) {
    // Alumni can delete their own
    if ($user_id == $target_user_id) {
        return true;
    }
    // Admin can delete for moderation purposes
    if (isAdmin()) {
        return true;
    }
    return false;
}

try {
    if ($action === 'add') {
        $target_user_id = intval($_POST['user_id'] ?? 0);
        $position = sanitizeInput($_POST['position'] ?? '');
        $employer_name = sanitizeInput($_POST['employer_name'] ?? '');
        $company_name = sanitizeInput($_POST['company_name'] ?? '');
        $company_address = sanitizeInput($_POST['company_address'] ?? '');
        $employment_type = $_POST['employment_type'] ?? '';
        $location = sanitizeInput($_POST['location'] ?? '');
        $work_classification = $_POST['work_classification'] ?? '';
        $work_classification_other = sanitizeInput($_POST['work_classification_other'] ?? '');
        $monthly_income = $_POST['monthly_income'] ?? '';
        $start_date = $_POST['start_date'] ?? '';
        $end_date = $_POST['end_date'] ?? null;
        $is_current = isset($_POST['is_current']) ? 1 : 0;
        $description = sanitizeInput($_POST['description'] ?? '');
        $achievements = sanitizeInput($_POST['achievements'] ?? '');
        
        // Validate required fields
        if (empty($position) || empty($employer_name) || empty($company_name) || empty($company_address) || 
            empty($employment_type) || empty($work_classification) || empty($monthly_income) || 
            empty($start_date)) {
            throw new Exception('Please fill in all required fields.');
        }
        
        // Validate dates
        $today = date('Y-m-d');
        if ($start_date > $today) {
            throw new Exception('Start date cannot be in the future.');
        }
        
        if ($end_date && $end_date > $today) {
            throw new Exception('End date cannot be in the future.');
        }
        
        if (!$is_current && $end_date && $end_date < $start_date) {
            throw new Exception('End date cannot be before start date.');
        }
        
        // Validate work classification "Others"
        if ($work_classification == 'Others' && empty($work_classification_other)) {
            throw new Exception('Please specify the work classification.');
        }
        
        // Check permission
        if (!canEditEmployment($conn, getUserId(), $target_user_id)) {
            throw new Exception('You do not have permission to perform this action.');
        }
        
        // Get alumni profile and course context
        $alumni_profile = getAlumniProfileWithCourse($conn, $target_user_id);
        if (!$alumni_profile || empty($alumni_profile['id'])) {
            throw new Exception('Alumni profile not found.');
        }
        
        $alumni_id = intval($alumni_profile['id']);
        
        // Auto-compute course-job match (AI-inspired)
        $course_job_match = predictCourseJobMatch(
            $alumni_profile['course_name'] ?? '',
            $alumni_profile['course_code'] ?? '',
            $position,
            $company_name,
            $employer_name,
            $work_classification,
            $work_classification_other,
            $alumni_profile['course_description'] ?? ''
        );
        if ($course_job_match === null) {
            $course_job_match = 0;
        }
        
        // If this is marked as current, set all other jobs to not current
        if ($is_current) {
            executeQuery($conn, "UPDATE employment_history SET is_current = 0 WHERE alumni_id = ?", "i", [$alumni_id]);
        }
        
        // Insert employment history
        $sql = "INSERT INTO employment_history (alumni_id, position, employer_name, company_name, company_address, 
                employment_type, location, work_classification, work_classification_other, monthly_income, 
                course_job_match, start_date, end_date, is_current, description, achievements) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        
        $monthly_income_value = !empty($monthly_income) ? floatval($monthly_income) : null;
        
        $result = executeQuery($conn, $sql, "issssssssdississ", [
            $alumni_id, $position, $employer_name, $company_name, $company_address,
            $employment_type, $location, $work_classification, $work_classification_other, 
            $monthly_income_value, $course_job_match, $start_date, $end_date ?: null, $is_current, $description, $achievements
        ]);
        
        if ($result) {
            logActivity($conn, getUserId(), 'add_employment', "Added employment: $position at $company_name", 'employment_history', $conn->insert_id);
            $response['success'] = true;
            $response['message'] = 'Employment history added successfully!';
        } else {
            throw new Exception('Failed to add employment history.');
        }
        
    } elseif ($action === 'edit') {
        $id = intval($_POST['id'] ?? 0);
        $target_user_id = intval($_POST['user_id'] ?? 0);
        $position = sanitizeInput($_POST['position'] ?? '');
        $employer_name = sanitizeInput($_POST['employer_name'] ?? '');
        $company_name = sanitizeInput($_POST['company_name'] ?? '');
        $company_address = sanitizeInput($_POST['company_address'] ?? '');
        $employment_type = $_POST['employment_type'] ?? '';
        $location = sanitizeInput($_POST['location'] ?? '');
        $work_classification = $_POST['work_classification'] ?? '';
        $work_classification_other = sanitizeInput($_POST['work_classification_other'] ?? '');
        $monthly_income = $_POST['monthly_income'] ?? '';
        $start_date = $_POST['start_date'] ?? '';
        $end_date = $_POST['end_date'] ?? null;
        $is_current = isset($_POST['is_current']) ? 1 : 0;
        $description = sanitizeInput($_POST['description'] ?? '');
        $achievements = sanitizeInput($_POST['achievements'] ?? '');
        
        // Validate required fields
        if (empty($position) || empty($employer_name) || empty($company_name) || empty($company_address) || 
            empty($employment_type) || empty($work_classification) || empty($monthly_income) || 
            empty($start_date)) {
            throw new Exception('Please fill in all required fields.');
        }
        
        // Validate dates
        $today = date('Y-m-d');
        if ($start_date > $today) {
            throw new Exception('Start date cannot be in the future.');
        }
        
        if ($end_date && $end_date > $today) {
            throw new Exception('End date cannot be in the future.');
        }
        
        if (!$is_current && $end_date && $end_date < $start_date) {
            throw new Exception('End date cannot be before start date.');
        }
        
        // Validate work classification "Others"
        if ($work_classification == 'Others' && empty($work_classification_other)) {
            throw new Exception('Please specify the work classification.');
        }
        
        // Check permission
        if (!canEditEmployment($conn, getUserId(), $target_user_id)) {
            throw new Exception('You do not have permission to perform this action.');
        }
        
        // Get alumni profile and course context
        $alumni_profile = getAlumniProfileWithCourse($conn, $target_user_id);
        if (!$alumni_profile || empty($alumni_profile['id'])) {
            throw new Exception('Alumni profile not found.');
        }
        
        $alumni_id = intval($alumni_profile['id']);
        
        // Auto-compute course-job match (AI-inspired)
        $course_job_match = predictCourseJobMatch(
            $alumni_profile['course_name'] ?? '',
            $alumni_profile['course_code'] ?? '',
            $position,
            $company_name,
            $employer_name,
            $work_classification,
            $work_classification_other,
            $alumni_profile['course_description'] ?? ''
        );
        if ($course_job_match === null) {
            $course_job_match = 0;
        }
        
        // If this is marked as current, set all other jobs to not current
        if ($is_current) {
            executeQuery($conn, "UPDATE employment_history SET is_current = 0 WHERE alumni_id = ? AND id != ?", "ii", [$alumni_id, $id]);
        }
        
        // Update employment history
        $sql = "UPDATE employment_history SET position = ?, employer_name = ?, company_name = ?, company_address = ?, 
                employment_type = ?, location = ?, work_classification = ?, work_classification_other = ?, 
                monthly_income = ?, course_job_match = ?, start_date = ?, end_date = ?, is_current = ?, 
                description = ?, achievements = ? 
                WHERE id = ? AND alumni_id = ?";
        
        $monthly_income_value = !empty($monthly_income) ? floatval($monthly_income) : null;
        
        $result = executeQuery($conn, $sql, "ssssssssdississii", [
            $position, $employer_name, $company_name, $company_address,
            $employment_type, $location, $work_classification, $work_classification_other,
            $monthly_income_value, $course_job_match, $start_date, $end_date ?: null, $is_current,
            $description, $achievements, $id, $alumni_id
        ]);
        
        if ($result) {
            logActivity($conn, getUserId(), 'edit_employment', "Updated employment: $position at $company_name", 'employment_history', $id);
            $response['success'] = true;
            $response['message'] = 'Employment history updated successfully!';
        } else {
            throw new Exception('Failed to update employment history.');
        }
        
    } elseif ($action === 'delete') {
        $id = intval($_POST['id'] ?? 0);
        $target_user_id = intval($_POST['user_id'] ?? 0);
        
        // Check permission (alumni can delete own, admins can delete for moderation)
        if (!canDeleteEmployment($conn, getUserId(), $target_user_id)) {
            throw new Exception('You do not have permission to perform this action.');
        }
        
        // Get alumni profile
        $alumni_profile = getAlumniProfileWithCourse($conn, $target_user_id);
        if (!$alumni_profile || empty($alumni_profile['id'])) {
            throw new Exception('Alumni profile not found.');
        }
        $alumni_id = intval($alumni_profile['id']);
        
        // Delete employment history
        $result = executeQuery($conn, "DELETE FROM employment_history WHERE id = ? AND alumni_id = ?", "ii", [$id, $alumni_id]);
        
        if ($result) {
            logActivity($conn, getUserId(), 'delete_employment', "Deleted employment history entry", 'employment_history', $id);
            $response['success'] = true;
            $response['message'] = 'Employment history deleted successfully!';
        } else {
            throw new Exception('Failed to delete employment history.');
        }
        
    } elseif ($action === 'get') {
        $target_user_id = intval($_POST['user_id'] ?? 0);
        $id = intval($_POST['id'] ?? 0);
        
        // Check permission
        if (!canEditEmployment($conn, getUserId(), $target_user_id)) {
            throw new Exception('You do not have permission to perform this action.');
        }
        
        // Get alumni profile
        $alumni_profile = getAlumniProfileWithCourse($conn, $target_user_id);
        if (!$alumni_profile || empty($alumni_profile['id'])) {
            throw new Exception('Alumni profile not found.');
        }
        $alumni_id = intval($alumni_profile['id']);
        
        // Get employment record
        $employment = fetchOne($conn, "SELECT * FROM employment_history WHERE id = ? AND alumni_id = ?", "ii", [$id, $alumni_id]);
        
        if ($employment) {
            $response['success'] = true;
            $response['data'] = $employment;
        } else {
            throw new Exception('Employment history not found.');
        }
        
    } else {
        throw new Exception('Invalid action.');
    }
    
} catch (Exception $e) {
    $response['message'] = $e->getMessage();
}

echo json_encode($response);
?>
