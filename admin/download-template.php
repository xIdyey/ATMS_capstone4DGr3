<?php
require_once __DIR__ . '/../init.php';
require_once INCLUDES_PATH . '/auth.php';

// Check if user is admin
requireAdmin();

// Determine template type
$type = $_GET['type'] ?? 'student';

// Set headers for CSV download
header('Content-Type: text/csv');
header('Pragma: no-cache');
header('Expires: 0');

// Create CSV output
$output = fopen('php://output', 'w');

if ($type === 'email') {
    // Email invitation template
    header('Content-Disposition: attachment; filename="alumni_email_invitations_template.csv"');
    
    // Add header row
    fputcsv($output, ['email']);
    
    // Add sample data (examples)
    fputcsv($output, ['john.doe@example.com']);
    fputcsv($output, ['jane.smith@example.com']);
    fputcsv($output, ['alumni2023@gmail.com']);
    fputcsv($output, ['bpc.graduate@yahoo.com']);
    fputcsv($output, ['alumni.member@outlook.com']);
    
    // Add instructions as comments (will show in Excel)
    fputcsv($output, ['']);
    fputcsv($output, ['# Instructions:']);
    fputcsv($output, ['# 1. Delete these instruction rows before uploading']);
    fputcsv($output, ['# 2. Keep the header row (email)']);
    fputcsv($output, ['# 3. Use valid email addresses']);
    fputcsv($output, ['# 4. One email per row']);
    fputcsv($output, ['# 5. Save as CSV or XLSX file']);
    fputcsv($output, ['# 6. Upload via Invite Alumni via Email page']);
}
    // Student ID template (default)
    header('Content-Disposition: attachment; filename="student_ids_template.csv"');
    
    // Add header row with all fields including section
    fputcsv($output, ['student_id', 'first_name', 'last_name', 'course', 'section', 'year_graduated', 'birthday']);
    
    // Add sample data (examples)
    fputcsv($output, ['MA12389001', 'Juan', 'Dela Cruz', 'ACT', 'A', '2025', '2000-01-15']);
    fputcsv($output, ['MA12389002', 'Maria', 'Santos', 'BSIT', 'B', '2025', '1999-05-20']);
    fputcsv($output, ['MA12389003', 'Pedro', 'Reyes', 'BSCS', 'A', '2024', '1998-12-10']);
    
    // Add instructions as comments (will show in Excel)
    fputcsv($output, ['', '', '', '', '', '', '']);
    fputcsv($output, ['# Instructions:', '', '', '', '', '', '']);
    fputcsv($output, ['# 1. Delete these instruction rows before uploading', '', '', '', '', '', '']);
    fputcsv($output, ['# 2. Keep the header row (student_id, first_name, last_name, course, section, year_graduated, birthday)', '', '', '', '', '', '']);
    fputcsv($output, ['# 3. Student ID Format: MA followed by 8 digits (e.g., MA20231234)', '', '', '', '', '', '']);
    fputcsv($output, ['# 4. Birthday Format: YYYY-MM-DD (e.g., 2000-01-15)', '', '', '', '', '', '']);
    fputcsv($output, ['# 5. Year Graduated: 4-digit year (e.g., 2025)', '', '', '', '', '', '']);
    fputcsv($output, ['# 6. Section: Student section (e.g., A, B, C)', '', '', '', '', '', '']);
    fputcsv($output, ['# 7. Save as CSV or XLSX file', '', '', '', '', '', '']);
    fputcsv($output, ['# 8. Upload via Import Alumni Info page', '', '', '', '', '', '']);
}

fclose($output);
exit();
