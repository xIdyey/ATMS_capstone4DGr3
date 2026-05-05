<?php
/**
 * AJAX Endpoint to Check Student ID Validity
 * Returns JSON response indicating if student ID is valid and available
 */

require_once __DIR__ . '/../init.php';

header('Content-Type: application/json');

// Check if request is AJAX
if (!isset($_SERVER['HTTP_X_REQUESTED_WITH']) || strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) != 'xmlhttprequest') {
    http_response_code(403);
    echo json_encode(['error' => 'Invalid request']);
    exit();
}

// Get student ID from request
$student_id = $_POST['student_id'] ?? '';

// Validate format: MA + 8 digits
if (empty($student_id)) {
    echo json_encode([
        'valid' => false,
        'message' => 'Please enter a Student ID'
    ]);
    exit();
}

if (!preg_match('/^MA\d{8}$/', $student_id)) {
    echo json_encode([
        'valid' => false,
        'message' => 'Invalid format. Must be MA + 8 digits'
    ]);
    exit();
}

// Check if student ID exists in valid_student_ids table and is not used
$stmt = $conn->prepare("SELECT id, is_used FROM valid_student_ids WHERE student_id = ?");
$stmt->bind_param("s", $student_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo json_encode([
        'valid' => false,
        'message' => 'Student ID not found. Please contact the administrator to register your Student ID.'
    ]);
    exit();
}

$row = $result->fetch_assoc();

if ($row['is_used']) {
    echo json_encode([
        'valid' => false,
        'message' => 'This Student ID has already been used for registration.'
    ]);
    exit();
}

// Check if already registered in alumni_profiles
$check_stmt = $conn->prepare("SELECT id FROM alumni_profiles WHERE student_id = ?");
$check_stmt->bind_param("s", $student_id);
$check_stmt->execute();
$check_result = $check_stmt->get_result();

if ($check_result->num_rows > 0) {
    echo json_encode([
        'valid' => false,
        'message' => 'This Student ID has already been registered.'
    ]);
    exit();
}

// Student ID is valid and available
echo json_encode([
    'valid' => true,
    'message' => 'Valid Student ID'
]);

$stmt->close();
$check_stmt->close();
$conn->close();
?>
