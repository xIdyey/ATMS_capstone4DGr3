<?php
require_once __DIR__ . '/../init.php';

header('Content-Type: application/json');

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$student_id = sanitizeInput($_POST['student_id'] ?? '');
$first_name = sanitizeInput($_POST['first_name'] ?? '');
$last_name = sanitizeInput($_POST['last_name'] ?? '');
$date_of_birth = sanitizeInput($_POST['date_of_birth'] ?? '');
$course_id = $_POST['course_id'] ?? '';
$batch_year = $_POST['batch_year'] ?? '';
$is_partial = isset($_POST['partial']) && $_POST['partial'] === 'true';

// For partial verification, only need basic fields
if ($is_partial) {
    if (empty($student_id) || empty($first_name) || empty($last_name) || empty($date_of_birth)) {
        echo json_encode([
            'success' => false, 
            'message' => 'Please fill in Student ID, First Name, Last Name, and Birthdate'
        ]);
        exit;
    }
} else {
    // For full verification, need all fields
    if (empty($student_id) || empty($first_name) || empty($last_name) || empty($date_of_birth) || empty($course_id) || empty($batch_year)) {
        echo json_encode([
            'success' => false, 
            'message' => 'Please fill in all required fields (Student ID, First Name, Last Name, Birthdate, Course, and Year Graduated) to verify'
        ]);
        exit;
    }
}

// Validate Student ID format
if (!preg_match('/^MA\d{8}$/', $student_id)) {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid Student ID format'
    ]);
    exit;
}

// Validate birthdate format
$date = DateTime::createFromFormat('Y-m-d', $date_of_birth);
if (!$date || $date->format('Y-m-d') !== $date_of_birth) {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid birthdate format'
    ]);
    exit;
}

// Check if Student ID exists and is not used
$valid_id = fetchOne($conn, "SELECT vs.*, c.id as course_db_id, c.name as course_name, c.code as course_code 
                              FROM valid_student_ids vs 
                              LEFT JOIN courses c ON (TRIM(vs.course) = TRIM(c.name) OR TRIM(vs.course) = TRIM(c.code) OR vs.course LIKE CONCAT('%', c.code, '%'))
                              WHERE vs.student_id = ?", "s", [$student_id]);

if (!$valid_id) {
    echo json_encode([
        'success' => false,
        'message' => 'Student ID not found in our records'
    ]);
    exit;
}

// Check if already used
if ($valid_id['is_used']) {
    echo json_encode([
        'success' => false,
        'message' => 'This Student ID has already been used for registration'
    ]);
    exit;
}

// Get the selected course details (only for full verification)
if (!$is_partial) {
    $selected_course = fetchOne($conn, "SELECT id, name, code FROM courses WHERE id = ?", "i", [$course_id]);
    
    if (!$selected_course) {
        echo json_encode([
            'success' => false,
            'verified' => false,
            'message' => 'Invalid course selected'
        ]);
        exit;
    }
}

// Verify all details match
$errors = [];
$verified_fields = [];

// Check first name (case-insensitive)
if (!empty($valid_id['first_name'])) {
    if (strcasecmp(trim($first_name), trim($valid_id['first_name'])) !== 0) {
        $errors[] = 'First name does not match our records';
    } else {
        $verified_fields[] = 'First name';
    }
} else {
    $errors[] = 'First name not found in records';
}

// Check last name (case-insensitive)
if (!empty($valid_id['last_name'])) {
    if (strcasecmp(trim($last_name), trim($valid_id['last_name'])) !== 0) {
        $errors[] = 'Last name does not match our records';
    } else {
        $verified_fields[] = 'Last name';
    }
} else {
    $errors[] = 'Last name not found in records';
}

// Check birthdate - must match exactly
if (!empty($valid_id['birthdate'])) {
    // Normalize both dates to ensure exact comparison
    $db_date = date('Y-m-d', strtotime($valid_id['birthdate']));
    $input_date = date('Y-m-d', strtotime($date_of_birth));
    
    if ($db_date !== $input_date) {
        $errors[] = 'Birthdate does not match our records';
    } else {
        $verified_fields[] = 'Birthdate';
    }
} else {
    $errors[] = 'Birthdate not found in records';
}

// Only check course and year for full verification
if (!$is_partial) {
    // Check course (compare with imported course data)
    if (!empty($valid_id['course'])) {
        $course_matches = (
            strcasecmp(trim($selected_course['name']), trim($valid_id['course'])) === 0 ||
            strcasecmp(trim($selected_course['code']), trim($valid_id['course'])) === 0 ||
            stripos($valid_id['course'], $selected_course['code']) !== false
        );
        
        if (!$course_matches) {
            $errors[] = 'Course/Program does not match our records';
        } else {
            $verified_fields[] = 'Course';
        }
    } else {
        $errors[] = 'Course not found in records';
    }
    
    // Check year graduated
    if (!empty($valid_id['year_graduated'])) {
        if ($batch_year != $valid_id['year_graduated']) {
            $errors[] = 'Year graduated does not match our records';
        } else {
            $verified_fields[] = 'Year graduated';
        }
    } else {
        $errors[] = 'Year graduated not found in records';
    }
}

// If there are verification errors
if (!empty($errors)) {
    // Return which specific fields are invalid
    $invalid_fields = [];
    foreach ($errors as $error) {
        if (stripos($error, 'First name') !== false) {
            $invalid_fields[] = 'first_name';
        }
        if (stripos($error, 'Last name') !== false) {
            $invalid_fields[] = 'last_name';
        }
        if (stripos($error, 'Birthdate') !== false || stripos($error, 'birthdate') !== false) {
            $invalid_fields[] = 'birthdate';
        }
        if (stripos($error, 'Course') !== false) {
            $invalid_fields[] = 'course';
        }
        if (stripos($error, 'Year') !== false) {
            $invalid_fields[] = 'year';
        }
    }
    
    echo json_encode([
        'success' => false,
        'verified' => false,
        'message' => 'Verification failed',
        'errors' => $errors,
        'invalid_fields' => array_unique($invalid_fields)
    ]);
    exit;
}

// All checks passed!
if ($is_partial) {
    $verified_msg = 'Name and birthdate verified! Please select Course and Year Graduated to complete verification.';
} else {
    $verified_msg = 'All information verified! Your details match our alumni records. You may proceed with registration.';
}

echo json_encode([
    'success' => true,
    'verified' => true,
    'message' => $verified_msg,
    'verified_fields' => $verified_fields,
    'is_partial' => $is_partial
]);
