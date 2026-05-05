<?php
require_once __DIR__ . '/../init.php';
require_once INCLUDES_PATH . '/auth.php';

requireAdmin();

header('Content-Type: application/json');

$category = $_GET['category'] ?? '';
$filter_batch = $_GET['batch'] ?? '';
$filter_course = $_GET['course'] ?? '';
$year = $_GET['year'] ?? '';

// Build WHERE clauses for filters
$where_conditions = [];
$filter_params = [];
$filter_types = '';

// Category-specific conditions
switch ($category) {
    case 'matched':
        $where_conditions[] = "ap.is_employed = 1";
        $where_conditions[] = "ap.course_job_match = 1";
        break;
    case 'mismatched':
        $where_conditions[] = "ap.is_employed = 1";
        $where_conditions[] = "ap.course_job_match = 0";
        break;
    case 'employed':
        $where_conditions[] = "ap.is_employed = 1";
        break;
    case 'unemployed':
        $where_conditions[] = "(ap.is_employed = 0 OR ap.is_employed IS NULL)";
        break;
    case 'batch_year':
        // For batch year category, we need the year parameter
        if (empty($year)) {
            echo json_encode(['error' => 'Year parameter is required for batch_year category']);
            exit;
        }
        $where_conditions[] = "ap.batch_year = ?";
        $filter_params[] = $year;
        $filter_types .= "i";
        break;
    default:
        echo json_encode(['error' => 'Invalid category']);
        exit;
}

// Add batch filter if provided
if (!empty($filter_batch)) {
    $where_conditions[] = "ap.batch_year = ?";
    $filter_params[] = $filter_batch;
    $filter_types .= "i";
}

// Add course filter if provided
if (!empty($filter_course)) {
    $where_conditions[] = "ap.course_id = ?";
    $filter_params[] = $filter_course;
    $filter_types .= "i";
}

$where_clause = "WHERE " . implode(" AND ", $where_conditions);

// Fetch alumni data
$sql = "SELECT 
            ap.id,
            ap.first_name,
            ap.last_name,
            ap.batch_year,
            ap.current_position,
            ap.current_company,
            ap.is_employed,
            ap.course_job_match,
            u.email,
            c.name as course_name,
            c.code as course_code
        FROM alumni_profiles ap
        LEFT JOIN users u ON ap.user_id = u.id
        LEFT JOIN courses c ON ap.course_id = c.id
        $where_clause
        ORDER BY ap.last_name, ap.first_name";

$alumni = fetchAll($conn, $sql, $filter_types, $filter_params);

echo json_encode([
    'alumni' => $alumni,
    'category' => $category,
    'total' => count($alumni)
]);
