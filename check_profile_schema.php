<?php
require_once __DIR__ . '/init.php';

// Get the structure of alumni_profiles table
$result = $conn->query("DESCRIBE alumni_profiles");

echo "<h3>Alumni Profiles Table Structure:</h3>";
echo "<table border='1' cellpadding='5'>";
echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th></tr>";

$columns = [];
while ($row = $result->fetch_assoc()) {
    echo "<tr>";
    echo "<td>{$row['Field']}</td>";
    echo "<td>{$row['Type']}</td>";
    echo "<td>{$row['Null']}</td>";
    echo "<td>{$row['Key']}</td>";
    echo "<td>{$row['Default']}</td>";
    echo "</tr>";
    $columns[] = $row['Field'];
}
echo "</table>";

echo "<h3>Columns expected by profile.php update query:</h3>";
$expected_columns = [
    'first_name',
    'last_name', 
    'middle_name',
    'gender',
    'date_of_birth',
    'phone',
    'alternate_phone',
    'address',
    'city',
    'state',
    'country',
    'postal_code',
    'bio',
    'current_position',
    'monthly_income',
    'current_company',
    'date_employed',
    'employer_name',
    'company_address',
    'work_classification',
    'work_classification_other',
    'course_job_match',
    'linkedin_url',
    'facebook_url',
    'twitter_url',
    'website_url',
    'skills',
    'achievements',
    'is_employed'
];

echo "<ul>";
foreach ($expected_columns as $col) {
    $exists = in_array($col, $columns);
    $status = $exists ? '✓' : '✗ MISSING';
    echo "<li style='color: " . ($exists ? 'green' : 'red') . "'>{$status} {$col}</li>";
}
echo "</ul>";

echo "<h3>Extra columns in database not in update query:</h3>";
$extra = array_diff($columns, $expected_columns);
if (empty($extra)) {
    echo "<p>None</p>";
} else {
    echo "<ul>";
    foreach ($extra as $col) {
        echo "<li>{$col}</li>";
    }
    echo "</ul>";
}
?>
