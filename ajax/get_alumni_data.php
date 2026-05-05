<?php
/**
 * AJAX Endpoint to Fetch Alumni Data for Real-Time Matching
 * Returns alumni information from valid_student_ids table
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
if (empty($student_id) || !preg_match('/^MA\d{8}$/', $student_id)) {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid Student ID format'
    ]);
    exit();
}

// Fetch alumni data from valid_student_ids table
$query = "SELECT 
            student_id,
            first_name,
            last_name,
            birthdate,
            course,
            year_graduated,
            is_used
          FROM valid_student_ids 
          WHERE student_id = ?";

$stmt = $conn->prepare($query);
$stmt->bind_param("s", $student_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo json_encode([
        'success' => false,
        'message' => 'Student ID not found in our records'
    ]);
    exit();
}

$alumni_data = $result->fetch_assoc();

// Return the alumni data
echo json_encode([
    'success' => true,
    'data' => [
        'student_id' => $alumni_data['student_id'],
        'first_name' => $alumni_data['first_name'],
        'last_name' => $alumni_data['last_name'],
        'birthdate' => $alumni_data['birthdate'],
        'course' => $alumni_data['course'],
        'year_graduated' => $alumni_data['year_graduated']
    ]
]);

$stmt->close();
$conn->close();
?>
