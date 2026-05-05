<?php
/**
 * Helper Functions
 * Alumni Tracking Management System (ATMS)
 * 
 * Common utility functions used throughout the application
 */

/**
 * Truncate string to specified length
 */
function truncate($string, $length = 100, $append = '...') {
    if (strlen($string) <= $length) {
        return $string;
    }
    return substr($string, 0, $length) . $append;
}

/**
 * Detect phrase concepts from loose word order and close lexical variants
 */
function hasFuzzyPhraseConceptMatch($context, $phrase, $context_lexical_tokens = null) {
    $normalized_context = normalizeJobMatchText($context);
    if ($normalized_context === '') {
        return false;
    }
    
    $phrase_tokens = extractJobMatchTokens($phrase);
    if (empty($phrase_tokens)) {
        return false;
    }
    
    if (!is_array($context_lexical_tokens)) {
        $context_lexical_tokens = extractJobMatchTokens($normalized_context);
    }
    if (empty($context_lexical_tokens)) {
        return false;
    }
    
    if (count($phrase_tokens) === 1) {
        return fuzzyTokenCoverage($phrase_tokens, $context_lexical_tokens, 0.90) >= 1.0;
    }
    
    $coverage = fuzzyTokenCoverage($phrase_tokens, $context_lexical_tokens, 0.72);
    if ($coverage >= 0.85) {
        return true;
    }
    
    // Allow medium fuzzy phrase coverage when raw phrase substring also appears
    return $coverage >= 0.66 && contextHasCoursePattern($normalized_context, $phrase);
}

/**
 * Generate slug from string
 */
function generateSlug($string) {
    $string = strtolower($string);
    $string = preg_replace('/[^a-z0-9\-]/', '-', $string);
    $string = preg_replace('/-+/', '-', $string);
    return trim($string, '-');
}

/**
 * Check if string starts with
 */
function startsWith($haystack, $needle) {
    return strpos($haystack, $needle) === 0;
}

/**
 * Check if string ends with
 */
function endsWith($haystack, $needle) {
    $length = strlen($needle);
    if ($length == 0) {
        return true;
    }
    return (substr($haystack, -$length) === $needle);
}

/**
 * Get file extension
 */
function getFileExtension($filename) {
    return strtolower(pathinfo($filename, PATHINFO_EXTENSION));
}

/**
 * Validate and upload file
 */
function uploadFile($file, $upload_dir, $allowed_types, $max_size = MAX_FILE_SIZE) {
    $result = [
        'success' => false,
        'message' => '',
        'filename' => null
    ];
    
    // Check if file was uploaded
    if (!isset($file) || $file['error'] !== UPLOAD_ERR_OK) {
        $result['message'] = 'No file uploaded or upload error.';
        return $result;
    }
    
    // Check file size
    if ($file['size'] > $max_size) {
        $result['message'] = 'File size exceeds maximum allowed size of ' . formatFileSize($max_size);
        return $result;
    }
    
    // Check file type
    $file_type = mime_content_type($file['tmp_name']);
    if (!in_array($file_type, $allowed_types)) {
        $result['message'] = 'Invalid file type.';
        return $result;
    }
    
    // Generate unique filename
    $extension = getFileExtension($file['name']);
    $new_filename = generateRandomString(32) . '.' . $extension;
    $target_path = $upload_dir . '/' . $new_filename;
    
    // Create directory if doesn't exist
    if (!file_exists($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }
    
    // Move uploaded file
    if (move_uploaded_file($file['tmp_name'], $target_path)) {
        $result['success'] = true;
        $result['filename'] = $new_filename;
        $result['message'] = 'File uploaded successfully.';
    } else {
        $result['message'] = 'Failed to move uploaded file.';
    }
    
    return $result;
}

/**
 * Delete file if exists
 */
function deleteFile($file_path) {
    if (file_exists($file_path)) {
        return unlink($file_path);
    }
    return false;
}

/**
 * Get user initials
 */
function getUserInitials($first_name, $last_name) {
    $initials = '';
    if ($first_name) {
        $initials .= strtoupper(substr($first_name, 0, 1));
    }
    if ($last_name) {
        $initials .= strtoupper(substr($last_name, 0, 1));
    }
    return $initials ?: 'U';
}

/**
 * Generate pagination HTML
 */
function renderPagination($current_page, $total_pages, $base_url, $query_params = []) {
    if ($total_pages <= 1) {
        return '';
    }
    
    $html = '<nav aria-label="Page navigation"><ul class="pagination justify-content-center">';
    
    // Previous button
    if ($current_page > 1) {
        $params = array_merge($query_params, ['page' => $current_page - 1]);
        $url = $base_url . '?' . http_build_query($params);
        $html .= '<li class="page-item"><a class="page-link" href="' . $url . '"><i class="fas fa-chevron-left"></i> Previous</a></li>';
    }
    
    // Page numbers
    $start = max(1, $current_page - 2);
    $end = min($total_pages, $current_page + 2);
    
    for ($i = $start; $i <= $end; $i++) {
        $params = array_merge($query_params, ['page' => $i]);
        $url = $base_url . '?' . http_build_query($params);
        $active = $i == $current_page ? ' active' : '';
        $html .= '<li class="page-item' . $active . '"><a class="page-link" href="' . $url . '">' . $i . '</a></li>';
    }
    
    // Next button
    if ($current_page < $total_pages) {
        $params = array_merge($query_params, ['page' => $current_page + 1]);
        $url = $base_url . '?' . http_build_query($params);
        $html .= '<li class="page-item"><a class="page-link" href="' . $url . '">Next <i class="fas fa-chevron-right"></i></a></li>';
    }
    
    $html .= '</ul></nav>';
    return $html;
}

/**
 * Generate random color for avatars
 */
function getRandomColor() {
    $colors = [
        '#3498db', '#2ecc71', '#e74c3c', '#f39c12', '#9b59b6',
        '#1abc9c', '#34495e', '#16a085', '#27ae60', '#2980b9',
        '#8e44ad', '#c0392b', '#d35400', '#7f8c8d'
    ];
    return $colors[array_rand($colors)];
}

/**
 * Create avatar placeholder HTML
 */
function createAvatarPlaceholder($name, $size = 'md') {
    $initials = getUserInitials($name, '');
    $color = getRandomColor();
    
    $sizes = [
        'sm' => 'width: 32px; height: 32px; font-size: 14px;',
        'md' => 'width: 50px; height: 50px; font-size: 20px;',
        'lg' => 'width: 100px; height: 100px; font-size: 40px;',
        'xl' => 'width: 150px; height: 150px; font-size: 60px;'
    ];
    
    $style = isset($sizes[$size]) ? $sizes[$size] : $sizes['md'];
    
    return '<div class="avatar-placeholder rounded-circle d-flex align-items-center justify-content-center text-white fw-bold" 
                 style="' . $style . ' background-color: ' . $color . ';">' . 
                 htmlspecialchars($initials) . 
            '</div>';
}

/**
 * Get badge class by priority
 */
function getPriorityBadgeClass($priority) {
    $classes = [
        'urgent' => 'danger',
        'high' => 'warning',
        'normal' => 'info',
        'low' => 'secondary'
    ];
    return 'bg-' . ($classes[$priority] ?? 'secondary');
}

/**
 * Get status badge class
 */
function getStatusBadgeClass($status) {
    $classes = [
        'active' => 'success',
        'inactive' => 'secondary',
        'pending' => 'warning',
        'suspended' => 'danger',
        'open' => 'success',
        'closed' => 'secondary',
        'filled' => 'info',
        'upcoming' => 'primary',
        'ongoing' => 'success',
        'completed' => 'secondary',
        'cancelled' => 'danger'
    ];
    return 'bg-' . ($classes[$status] ?? 'secondary');
}

/**
 * Format phone number
 */
function formatPhoneNumber($phone) {
    if (!$phone) return '-';
    // Simple formatting - can be customized
    $phone = preg_replace('/[^0-9]/', '', $phone);
    if (strlen($phone) == 10) {
        return '(' . substr($phone, 0, 3) . ') ' . substr($phone, 3, 3) . '-' . substr($phone, 6);
    }
    return $phone;
}

/**
 * Generate breadcrumbs
 */
function renderBreadcrumbs($items) {
    $html = '<nav aria-label="breadcrumb"><ol class="breadcrumb">';
    $count = count($items);
    
    foreach ($items as $index => $item) {
        $is_active = ($index == $count - 1);
        
        if ($is_active) {
            $html .= '<li class="breadcrumb-item active" aria-current="page">' . htmlspecialchars($item['title']) . '</li>';
        } else {
            $html .= '<li class="breadcrumb-item"><a href="' . htmlspecialchars($item['url']) . '">' . htmlspecialchars($item['title']) . '</a></li>';
        }
    }
    
    $html .= '</ol></nav>';
    return $html;
}

/**
 * Generate alert HTML
 */
function renderAlert($type, $message, $dismissible = true) {
    $icons = [
        'success' => 'check-circle',
        'danger' => 'exclamation-triangle',
        'warning' => 'exclamation-circle',
        'info' => 'info-circle'
    ];
    
    $icon = $icons[$type] ?? 'info-circle';
    $dismissible_class = $dismissible ? ' alert-dismissible fade show' : '';
    
    $html = '<div class="alert alert-' . $type . $dismissible_class . '" role="alert">';
    $html .= '<i class="fas fa-' . $icon . '"></i> ' . $message;
    
    if ($dismissible) {
        $html .= '<button type="button" class="btn-close" data-bs-dismiss="alert"></button>';
    }
    
    $html .= '</div>';
    return $html;
}

/**
 * Check if user has permission
 */
function hasPermission($required_role) {
    if (!isLoggedIn()) {
        return false;
    }
    
    $user_role = getUserRole();
    
    // Admin has all permissions
    if ($user_role === 'admin') {
        return true;
    }
    
    // Check specific role
    return $user_role === $required_role;
}

/**
 * Export data to CSV
 */
function exportToCSV($data, $filename, $headers = []) {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    
    $output = fopen('php://output', 'w');
    
    // Write headers if provided
    if (!empty($headers)) {
        fputcsv($output, $headers);
    } elseif (!empty($data)) {
        // Use first row keys as headers
        fputcsv($output, array_keys($data[0]));
    }
    
    // Write data
    foreach ($data as $row) {
        fputcsv($output, $row);
    }
    
    fclose($output);
    exit();
}

/**
 * Calculate age from date of birth
 */
function calculateAge($date_of_birth) {
    if (!$date_of_birth) return null;
    
    $dob = new DateTime($date_of_birth);
    $now = new DateTime();
    $age = $now->diff($dob);
    
    return $age->y;
}

/**
 * Get years range for select dropdown
 */
function getYearsRange($start_year = null, $end_year = null, $reverse = true) {
    $start_year = $start_year ?? (date('Y') - 50);
    $end_year = $end_year ?? date('Y');
    
    $years = range($start_year, $end_year);
    
    if ($reverse) {
        $years = array_reverse($years);
    }
    
    return $years;
}

/**
 * Get month names
 */
function getMonthNames() {
    return [
        1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April',
        5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August',
        9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December'
    ];
}

/**
 * Normalize text for AI-like job matching analysis
 */
function normalizeJobMatchText($text) {
    $text = html_entity_decode((string)($text ?? ''), ENT_QUOTES, 'UTF-8');
    $text = strtolower($text);
    $text = preg_replace('/[^a-z0-9\s]/', ' ', $text);
    $text = preg_replace('/\s+/', ' ', trim($text));
    return $text;
}

/**
 * Basic stemming for matching variants (developer/developing, accounting/accountant, etc.)
 */
function stemJobMatchToken($token) {
    $token = (string)$token;
    $len = strlen($token);
    
    if ($len <= 4) {
        return $token;
    }
    
    $suffixes = ['ization', 'ations', 'ation', 'ments', 'ment', 'ingly', 'ings', 'ing', 'edly', 'ed', 'ers', 'er', 'ors', 'or', 'ions', 'ion', 'ies', 'es', 's'];
    
    foreach ($suffixes as $suffix) {
        if ($len - strlen($suffix) >= 3 && substr($token, -strlen($suffix)) === $suffix) {
            if ($suffix === 'ies') {
                return substr($token, 0, -3) . 'y';
            }
            return substr($token, 0, -strlen($suffix));
        }
    }
    
    return $token;
}
/**
 * Canonicalize related terms to reduce strict exact-word dependency
 */
function canonicalizeJobMatchToken($token) {
    $token = normalizeJobMatchText($token);
    if ($token === '') {
        return '';
    }
    
    $direct_map = [
        'systems' => 'system',
        'systemic' => 'system',
        'analysis' => 'analyst',
        'analytics' => 'analyst',
        'analy' => 'analyst',
        'application' => 'software',
        'applications' => 'software',
        'app' => 'software',
        'developer' => 'programmer',
        'develop' => 'programmer',
        'development' => 'programmer',
        'coding' => 'programmer',
        'coder' => 'programmer',
        'programming' => 'programmer',
        'administrator' => 'admin',
        'administration' => 'admin',
        'administer' => 'admin',
        'technician' => 'support',
        'helpdesk' => 'support',
        'supporting' => 'support',
        'assistance' => 'support',
        'databases' => 'database',
        'sql' => 'database',
        'dba' => 'database',
        'bookkeeper' => 'accounting',
        'bookkeeping' => 'accounting',
        'accountant' => 'accounting',
        'accountancy' => 'accounting',
        'accounts' => 'accounting',
        'auditor' => 'audit',
        'auditing' => 'audit',
        'financial' => 'finance',
        'financing' => 'finance',
        'payables' => 'payable',
        'receivables' => 'receivable',
        'clerical' => 'clerk',
        'secretarial' => 'secretary',
        'documentation' => 'document',
        'documents' => 'document',
        'teachers' => 'teacher',
        'teaching' => 'teacher',
        'educator' => 'teacher',
        'faculty' => 'teacher',
        'instructors' => 'instructor',
        'training' => 'trainer',
        'trainings' => 'trainer',
        'tesda' => 'trainer',
        'customs' => 'custom',
        'brokerage' => 'broker',
        'importation' => 'import',
        'exportation' => 'export',
        'logistics' => 'logistic',
        'shipping' => 'logistic',
        'freight' => 'logistic',
        'warehousing' => 'warehouse',
        'coordinating' => 'coordinator',
        'coordination' => 'coordinator',
        'qa' => 'quality',
        'testing' => 'tester',
        'testers' => 'tester'
    ];
    
    if (isset($direct_map[$token])) {
        return $direct_map[$token];
    }
    
    $stemmed = stemJobMatchToken($token);
    $stemmed_map = [
        'analysi' => 'analyst',
        'analy' => 'analyst',
        'analytic' => 'analyst',
        'program' => 'programmer',
        'develop' => 'programmer',
        'administrat' => 'admin',
        'applicat' => 'software',
        'technic' => 'support',
        'assist' => 'support',
        'databas' => 'database',
        'account' => 'accounting',
        'bookkeep' => 'accounting',
        'financ' => 'finance',
        'educat' => 'teacher',
        'instruct' => 'instructor',
        'train' => 'trainer',
        'coordinat' => 'coordinator',
        'logist' => 'logistic',
        'custom' => 'custom',
        'payabl' => 'payable',
        'receiv' => 'receivable',
        'test' => 'tester'
    ];
    
    return $stemmed_map[$stemmed] ?? $stemmed;
}
/**
 * Keep meaningful short tokens for role matching
 */
function shouldKeepShortJobMatchToken($token) {
    $informative_short_tokens = ['it', 'ai', 'qa', 'ui', 'ux', 'hr', 'bi', 'ml', 'ap', 'ar'];
    return in_array(normalizeJobMatchText($token), $informative_short_tokens, true);
}

/**
 * Extract useful normalized tokens for matching
 */
function extractJobMatchTokens($text) {
    $stop_words = [
        'and', 'the', 'for', 'with', 'from', 'into', 'that', 'this', 'are', 'was',
        'have', 'has', 'had', 'your', 'you', 'our', 'their', 'work', 'works',
        'worker', 'job', 'position', 'designation', 'current', 'company', 'name', 'employee',
        'role', 'title', 'currently', 'working', 'presently',
        'college', 'course', 'program', 'degree', 'own', 'without', 'paid', 'other',
        'inc', 'corp', 'corporation', 'ltd', 'llc', 'co'
    ];
    
    $tokens = preg_split('/\s+/', normalizeJobMatchText($text));
    $clean = [];
    
    foreach ($tokens as $token) {
        if (strlen($token) < 3 && !shouldKeepShortJobMatchToken($token)) {
            continue;
        }
        if (in_array($token, $stop_words, true)) {
            continue;
        }
        $canonical_token = canonicalizeJobMatchToken($token);
        if ($canonical_token === '' || in_array($canonical_token, $stop_words, true)) {
            continue;
        }
        $clean[] = $canonical_token;
    }
    
    return array_values(array_unique($clean));
}

/**
 * Phrase-level alias map for role synonym awareness
 */
function getJobMatchPhraseAliasMap() {
    return [
        'systems analyst' => [
            'system analyst',
            'systems analyst',
            'business system analyst',
            'business systems analyst',
            'work system analyst',
            'work systems analyst',
            'systems analysis officer',
            'system analyst officer',
            'systems analyst role',
            'it systems analyst',
            'it system analyst',
            'information systems analyst',
            'system analysis',
            'systems analysis'
        ],
        'business analyst' => [
            'business analyst',
            'business analysis',
            'functional analyst',
            'requirements and business analyst',
            'process analyst',
            'requirements analyst'
        ],
        'software developer' => [
            'software developer',
            'software engineer',
            'software programmer',
            'application developer',
            'application engineer',
            'application programmer',
            'web developer',
            'frontend developer',
            'front end developer',
            'backend developer',
            'back end developer',
            'full stack developer',
            'fullstack developer',
            'programmer'
        ],
        'it support' => [
            'it support',
            'technical support',
            'system support',
            'help desk',
            'helpdesk',
            'service desk',
            'desktop support',
            'technical assistant',
            'it specialist'
        ],
        'qa tester' => [
            'qa tester',
            'quality assurance',
            'quality assurance tester',
            'quality analyst',
            'test analyst',
            'software tester'
        ],
        'database specialist' => [
            'database specialist',
            'database administrator',
            'database admin',
            'database officer',
            'sql developer',
            'dba'
        ],
        'administrative assistant' => [
            'admin assistant',
            'office assistant',
            'administrative aide',
            'administrative associate',
            'administrative staff',
            'executive assistant',
            'virtual assistant'
        ],
        'records officer' => [
            'records clerk',
            'records custodian',
            'records management officer',
            'document controller',
            'document control officer',
            'documentation officer'
        ],
        'office coordinator' => [
            'office coordinator',
            'office operations coordinator',
            'operations assistant',
            'office staff',
            'office administrator'
        ],
        'accounting assistant' => [
            'accounting aide',
            'accounts assistant',
            'accounting clerk',
            'accounting staff',
            'junior accountant'
        ],
        'accounts payable specialist' => [
            'accounts payable clerk',
            'accounts payable officer',
            'ap specialist',
            'payables specialist',
            'payables officer'
        ],
        'accounts receivable specialist' => [
            'accounts receivable clerk',
            'accounts receivable officer',
            'ar specialist',
            'receivables specialist',
            'billing and collections specialist'
        ],
        'audit associate' => [
            'audit staff',
            'audit analyst',
            'audit assistant',
            'internal audit assistant',
            'compliance audit associate'
        ],
        'payroll specialist' => [
            'payroll officer',
            'payroll assistant',
            'compensation specialist',
            'salary specialist',
            'payroll administrator'
        ],
        'tvl instructor' => [
            'technical vocational instructor',
            'technical vocational teacher',
            'tvet instructor',
            'skills instructor',
            'trade instructor',
            'vocational instructor',
            'tesda instructor'
        ],
        'skills trainer' => [
            'technical trainer',
            'vocational trainer',
            'tesda trainer',
            'industry trainer',
            'skills development trainer'
        ],
        'academic coordinator' => [
            'program coordinator',
            'curriculum coordinator',
            'training coordinator',
            'faculty coordinator',
            'education coordinator'
        ],
        'computer technician' => [
            'computer support technician',
            'pc technician',
            'hardware technician',
            'it technician',
            'service technician'
        ],
        'help desk technician' => [
            'help desk support',
            'helpdesk technician',
            'service desk technician',
            'it helpdesk',
            'desktop support technician'
        ],
        'network technician' => [
            'network support technician',
            'network support staff',
            'network assistant',
            'network operations technician',
            'network support specialist'
        ],
        'customs broker' => [
            'licensed customs broker',
            'custom broker',
            'brokerage specialist',
            'customs declarant',
            'customs entry specialist'
        ],
        'customs documentation specialist' => [
            'customs documentation officer',
            'import export documentation officer',
            'trade documentation specialist',
            'documentation specialist customs',
            'shipping documentation specialist'
        ],
        'import export officer' => [
            'import officer',
            'export officer',
            'import export specialist',
            'trade operations officer',
            'import export coordinator'
        ],
        'logistics coordinator' => [
            'supply chain coordinator',
            'freight coordinator',
            'shipping coordinator',
            'distribution coordinator',
            'logistics officer'
        ],
        'trade compliance officer' => [
            'customs compliance officer',
            'import export compliance officer',
            'regulatory compliance officer',
            'trade compliance analyst',
            'compliance officer import export'
        ]
    ];
}

/**
 * Extract lexical + phrase-concept tokens for stronger synonym matching
 */
function extractJobMatchConceptTokens($text) {
    $normalized_text = normalizeJobMatchText($text);
    if ($normalized_text === '') {
        return [];
    }
    
    $tokens = extractJobMatchTokens($normalized_text);
    $lexical_tokens = extractJobMatchLexicalTokens($tokens);
    
    foreach (getJobMatchPhraseAliasMap() as $canonical_phrase => $aliases) {
        $candidate_phrases = array_merge([$canonical_phrase], $aliases);
        foreach ($candidate_phrases as $phrase) {
            if (!contextHasCoursePattern($normalized_text, $phrase) && !hasFuzzyPhraseConceptMatch($normalized_text, $phrase, $lexical_tokens)) {
                continue;
            }
            $concept_token = 'phrase_' . str_replace(' ', '_', normalizeJobMatchText($canonical_phrase));
            $tokens[] = $concept_token;
            $tokens = array_merge($tokens, extractJobMatchTokens($canonical_phrase));
            break;
        }
    }
    
    return array_values(array_unique($tokens));
}

/**
 * Keep only phrase-concept tokens
 */
function extractJobMatchPhraseConceptTokens($tokens) {
    $concepts = [];
    foreach ((array)$tokens as $token) {
        $token = (string)$token;
        if (strpos($token, 'phrase_') === 0) {
            $concepts[] = $token;
        }
    }
    return array_values(array_unique($concepts));
}

/**
 * Keep only lexical tokens (exclude phrase-concept tokens)
 */
function extractJobMatchLexicalTokens($tokens) {
    $lexical = [];
    foreach ((array)$tokens as $token) {
        $token = (string)$token;
        if ($token === '' || strpos($token, 'phrase_') === 0) {
            continue;
        }
        $lexical[] = $token;
    }
    return array_values(array_unique($lexical));
}

/**
 * Safely check if a normalized context contains a course pattern
 */
function contextHasCoursePattern($context, $pattern) {
    $normalized_context = normalizeJobMatchText($context);
    $normalized_pattern = normalizeJobMatchText($pattern);
    
    if ($normalized_context === '' || $normalized_pattern === '') {
        return false;
    }
    
    // Use word-boundary matching for short tokens/codes (e.g., BSIS, ACT)
    if (strpos($normalized_pattern, ' ') === false && strlen($normalized_pattern) <= 5) {
        return (bool)preg_match('/\\b' . preg_quote($normalized_pattern, '/') . '\\b/', $normalized_context);
    }
    
    return strpos($normalized_context, $normalized_pattern) !== false;
}

/**
 * Get domain keywords by course/program context
 */
function getCourseDomainKeywords($course_name, $course_code = '', $course_description = '') {
    $context = normalizeJobMatchText($course_name . ' ' . $course_code . ' ' . $course_description);
    $keywords = [];
    
    // Course-specific keywords aligned with ATMS schema courses
    $schema_course_map = [
        'bsom' => ['office administration', 'administrative assistant', 'office coordinator', 'office assistant', 'executive assistant', 'records officer', 'records clerk', 'document controller', 'secretary', 'admin officer', 'operations assistant', 'office staff'],
        'office management' => ['office administration', 'administrative assistant', 'office coordinator', 'office assistant', 'executive assistant', 'records officer', 'records clerk', 'document controller', 'secretary', 'admin officer', 'operations assistant', 'office staff'],
        'bsais' => ['accounting', 'bookkeeping', 'accounting assistant', 'accounts payable specialist', 'accounts receivable specialist', 'audit associate', 'auditor', 'finance', 'financial analyst', 'payroll specialist', 'tax', 'erp', 'quickbooks', 'treasury assistant'],
        'accounting information system' => ['accounting', 'bookkeeping', 'accounting assistant', 'accounts payable specialist', 'accounts receivable specialist', 'audit associate', 'auditor', 'finance', 'financial analyst', 'payroll specialist', 'tax', 'erp', 'quickbooks', 'treasury assistant'],
        'btvted' => ['teacher', 'instructor', 'tvl instructor', 'skills trainer', 'technical vocational instructor', 'educator', 'faculty', 'tesda trainer', 'assessor', 'curriculum coordinator', 'academic coordinator', 'vocational training', 'lab instructor'],
        'technical vocational teacher education' => ['teacher', 'instructor', 'tvl instructor', 'skills trainer', 'technical vocational instructor', 'educator', 'faculty', 'tesda trainer', 'assessor', 'curriculum coordinator', 'academic coordinator', 'vocational training', 'lab instructor'],
        'bsis' => ['systems analyst', 'business analyst', 'software developer', 'application developer', 'programmer', 'database specialist', 'it support', 'web developer', 'qa tester', 'project coordinator', 'application support', 'full stack developer', 'system administrator', 'data analyst'],
        'information system' => ['systems analyst', 'business analyst', 'software developer', 'application developer', 'programmer', 'database specialist', 'it support', 'web developer', 'qa tester', 'project coordinator', 'application support', 'full stack developer', 'system administrator', 'data analyst'],
        'act' => ['computer technician', 'help desk technician', 'it support', 'technical support', 'network technician', 'network support technician', 'hardware technician', 'service technician', 'system support', 'computer operator', 'desktop support technician', 'it assistant'],
        'associate in computer technology' => ['computer technician', 'help desk technician', 'it support', 'technical support', 'network technician', 'network support technician', 'hardware technician', 'service technician', 'system support', 'computer operator', 'desktop support technician', 'it assistant'],
        'bsca' => ['customs broker', 'customs documentation specialist', 'import export officer', 'trade compliance officer', 'logistics coordinator', 'freight coordinator', 'tariff analyst', 'brokerage specialist', 'compliance', 'supply chain', 'shipping', 'warehouse coordinator', 'customs officer', 'import', 'export'],
        'customs administration' => ['customs broker', 'customs documentation specialist', 'import export officer', 'trade compliance officer', 'logistics coordinator', 'freight coordinator', 'tariff analyst', 'brokerage specialist', 'compliance', 'supply chain', 'shipping', 'warehouse coordinator', 'customs officer', 'import', 'export']
    ];
    
    foreach ($schema_course_map as $course_pattern => $domain_keywords) {
        if (contextHasCoursePattern($context, $course_pattern)) {
            $keywords = array_merge($keywords, $domain_keywords);
        }
    }
    
    $domain_map = [
        'information technology' => ['software', 'developer', 'programmer', 'coding', 'web', 'system', 'network', 'database', 'it support', 'analyst', 'qa', 'testing', 'devops', 'cybersecurity', 'helpdesk'],
        'computer science' => ['software', 'developer', 'programmer', 'algorithm', 'data', 'machine learning', 'engineering', 'system', 'backend', 'frontend', 'fullstack', 'ai', 'analytics'],
        'computer engineering' => ['hardware', 'network', 'systems', 'embedded', 'engineering', 'technical', 'electronics', 'firmware', 'microcontroller', 'automation'],
        'accountancy' => ['accounting', 'bookkeeping', 'audit', 'tax', 'finance', 'payroll', 'auditor', 'treasury', 'compliance'],
        'business administration' => ['management', 'operations', 'sales', 'marketing', 'supervisor', 'manager', 'admin', 'business', 'hr', 'logistics', 'procurement'],
        'marketing' => ['marketing', 'branding', 'advertising', 'sales', 'digital marketing', 'social media', 'campaign', 'seo', 'content'],
        'education' => ['teacher', 'teaching', 'instructor', 'educator', 'school', 'academic', 'trainer', 'faculty', 'curriculum'],
        'hospitality' => ['hotel', 'restaurant', 'hospitality', 'service', 'guest', 'front office', 'tourism', 'food service', 'housekeeping'],
        'tourism' => ['travel', 'tour', 'tourism', 'hospitality', 'reservation', 'guide', 'airline', 'ticketing', 'itinerary'],
        'engineering' => ['engineer', 'technical', 'design', 'construction', 'maintenance', 'quality', 'manufacturing', 'cad', 'project engineer'],
        'nursing' => ['nurse', 'clinical', 'healthcare', 'hospital', 'medical', 'patient', 'health', 'caregiver', 'clinic'],
        'criminology' => ['police', 'law enforcement', 'security', 'investigation', 'crime', 'public safety', 'forensic', 'corrections']
    ];
    
    foreach ($domain_map as $course_pattern => $domain_keywords) {
        if (contextHasCoursePattern($context, $course_pattern)) {
            $keywords = array_merge($keywords, $domain_keywords);
        }
    }
    
    // Extra course-code hints
    if (preg_match('/\bit\b/', $context) || strpos($context, 'bsit') !== false) {
        $keywords = array_merge($keywords, ['software', 'developer', 'programmer', 'it support', 'network', 'database', 'web']);
    }
    if (strpos($context, 'bscs') !== false) {
        $keywords = array_merge($keywords, ['software', 'programmer', 'developer', 'data', 'engineering']);
    }
    if (strpos($context, 'bsba') !== false) {
        $keywords = array_merge($keywords, ['management', 'operations', 'sales', 'admin', 'business']);
    }
    if (strpos($context, 'bsa') !== false) {
        $keywords = array_merge($keywords, ['accounting', 'audit', 'tax', 'finance']);
    }
    
    // Use informative course-description terms (e.g., "import-export regulations")
    $description_tokens = extractJobMatchTokens($course_description);
    $description_noise = ['bachelor', 'associate', 'science', 'education', 'management', 'information', 'system', 'systems', 'technical', 'vocational', 'program', 'degree', 'studies', 'study'];
    foreach ($description_tokens as $token) {
        if (strlen($token) >= 4 && !in_array($token, $description_noise, true) && !is_numeric($token)) {
            $keywords[] = $token;
        }
    }

    // Adaptive role-title variants for broader matching in all courses
    $adaptive_tokens = array_merge(extractJobMatchTokens($course_name), $description_tokens);
    $adaptive_noise = ['bachelor', 'associate', 'science', 'arts', 'studies', 'study', 'program', 'degree', 'course', 'college', 'department', 'major', 'minor', 'information', 'system', 'systems', 'technology', 'technical', 'vocational', 'education', 'management', 'business', 'public', 'professional'];
    $adaptive_role_suffixes = ['assistant', 'officer', 'coordinator', 'specialist', 'associate', 'technician', 'analyst', 'instructor', 'trainer'];
    $adaptive_focus_tokens = [];
    foreach ($adaptive_tokens as $token) {
        if (strlen($token) >= 4 && !in_array($token, $adaptive_noise, true) && !is_numeric($token)) {
            $adaptive_focus_tokens[] = $token;
        }
    }
    $adaptive_focus_tokens = array_slice(array_values(array_unique($adaptive_focus_tokens)), 0, 8);
    foreach ($adaptive_focus_tokens as $token) {
        foreach ($adaptive_role_suffixes as $suffix) {
            if ($token === $suffix) {
                continue;
            }
            $keywords[] = $token . ' ' . $suffix;
        }
    }
    
    return array_values(array_unique($keywords));
}

/**
 * Similarity score between two normalized/stemmed tokens (0 to 1)
 */
function jobMatchTokenSimilarity($token_a, $token_b) {
    $a = canonicalizeJobMatchToken(normalizeJobMatchText($token_a));
    $b = canonicalizeJobMatchToken(normalizeJobMatchText($token_b));
    
    if ($a === '' || $b === '') {
        return 0.0;
    }
    if ($a === $b) {
        return 1.0;
    }
    
    // Prefix similarity for close variants (analyst/analytics, support/supporting)
    if (strlen($a) >= 4 && strlen($b) >= 4 && (strpos($a, $b) === 0 || strpos($b, $a) === 0)) {
        return 0.88;
    }
    
    $distance = levenshtein($a, $b);
    $max_len = max(strlen($a), strlen($b));
    if ($max_len <= 0) {
        return 0.0;
    }
    
    return max(0.0, min(1.0, 1 - ($distance / $max_len)));
}

/**
 * Fuzzy token-coverage ratio for phrases (0 to 1)
 */
function fuzzyTokenCoverage($needle_tokens, $haystack_tokens, $threshold = 0.78) {
    $needle = array_values(array_unique($needle_tokens));
    $haystack = array_values(array_unique($haystack_tokens));
    
    if (empty($needle) || empty($haystack)) {
        return 0.0;
    }
    
    $matched = 0;
    $used_indexes = [];
    
    foreach ($needle as $needle_token) {
        $best_index = null;
        $best_similarity = 0.0;
        
        foreach ($haystack as $idx => $candidate_token) {
            if (isset($used_indexes[$idx])) {
                continue;
            }
            $similarity = jobMatchTokenSimilarity($needle_token, $candidate_token);
            if ($similarity > $best_similarity) {
                $best_similarity = $similarity;
                $best_index = $idx;
            }
        }
        
        if ($best_index !== null && $best_similarity >= $threshold) {
            $matched++;
            $used_indexes[$best_index] = true;
        }
    }
    
    return $matched / max(1, count($needle));
}

/**
 * Build weighted keyword score from a text source
 */
function scoreKeywordHits($text, $keywords, $weight = 1.0) {
    $text = normalizeJobMatchText($text);
    if ($text === '' || empty($keywords)) {
        return 0;
    }
    
    $text_tokens = extractJobMatchConceptTokens($text);
    $text_lexical_tokens = extractJobMatchLexicalTokens($text_tokens);
    $text_phrase_tokens = extractJobMatchPhraseConceptTokens($text_tokens);
    $score = 0;
    
    foreach ($keywords as $keyword) {
        $keyword_tokens = extractJobMatchConceptTokens($keyword);
        $keyword_lexical_tokens = extractJobMatchLexicalTokens($keyword_tokens);
        $keyword_phrase_tokens = extractJobMatchPhraseConceptTokens($keyword_tokens);
        
        if (empty($keyword_lexical_tokens) && empty($keyword_phrase_tokens)) {
            continue;
        }
        
        if (!empty($keyword_phrase_tokens) && !empty($text_phrase_tokens)) {
            $phrase_overlap = array_intersect($keyword_phrase_tokens, $text_phrase_tokens);
            if (!empty($phrase_overlap)) {
                $score += 12 * $weight;
                continue;
            }
        }
        
        // Single-word keyword matching
        if (count($keyword_lexical_tokens) === 1) {
            $kw = $keyword_lexical_tokens[0];
            if (in_array($kw, $text_lexical_tokens, true)) {
                $score += 8 * $weight;
                continue;
            }
            
            $best_similarity = 0.0;
            foreach ($text_lexical_tokens as $text_token) {
                $best_similarity = max($best_similarity, jobMatchTokenSimilarity($kw, $text_token));
            }
            
            if ($best_similarity >= 0.90) {
                $score += 6 * $weight;
            } elseif ($best_similarity >= 0.80) {
                $score += 4 * $weight;
            }
            continue;
        }
        
        // Phrase/role keyword matching (fuzzy token coverage)
        $coverage = fuzzyTokenCoverage($keyword_lexical_tokens, $text_lexical_tokens, 0.74);
        if ($coverage >= 1.0) {
            $score += 14 * $weight;
        } elseif ($coverage >= 0.70) {
            $score += 10 * $weight;
        } elseif ($coverage >= 0.50) {
            $score += 6 * $weight;
        }
    }
    
    return $score;
}

/**
 * Highest fuzzy phrase coverage between source text and candidate role keywords
 */
function getBestKeywordPhraseCoverage($text, $keywords) {
    $text_lexical_tokens = extractJobMatchLexicalTokens(extractJobMatchConceptTokens($text));
    if (empty($text_lexical_tokens) || empty($keywords)) {
        return 0.0;
    }
    
    $best_coverage = 0.0;
    
    foreach ((array)$keywords as $keyword) {
        $keyword_lexical_tokens = extractJobMatchLexicalTokens(extractJobMatchConceptTokens($keyword));
        if (count($keyword_lexical_tokens) < 2) {
            continue;
        }
        
        $coverage = fuzzyTokenCoverage($keyword_lexical_tokens, $text_lexical_tokens, 0.72);
        if ($coverage > $best_coverage) {
            $best_coverage = $coverage;
        }
        
        if ($best_coverage >= 1.0) {
            break;
        }
    }
    
    return $best_coverage;
}

/**
 * Jaccard similarity for token sets
 */
function jaccardSimilarity($tokens_a, $tokens_b) {
    $a = array_values(array_unique($tokens_a));
    $b = array_values(array_unique($tokens_b));
    
    if (empty($a) || empty($b)) {
        return 0.0;
    }
    
    $intersection = array_intersect($a, $b);
    $union = array_unique(array_merge($a, $b));
    
    return empty($union) ? 0.0 : (count($intersection) / count($union));
}
/**
 * Convert mixed config values to boolean
 */
function toJobMatchBoolean($value, $default = false) {
    if (is_bool($value)) {
        return $value;
    }
    
    $normalized = strtolower(trim((string)$value));
    if ($normalized === '') {
        return $default;
    }
    
    if (in_array($normalized, ['1', 'true', 'yes', 'on'], true)) {
        return true;
    }
    if (in_array($normalized, ['0', 'false', 'no', 'off'], true)) {
        return false;
    }
    
    return $default;
}

/**
 * Read external AI config for job matching from env and constants
 */
function getJobMatchAIConfig() {
    $enabled_env = getenv('JOB_MATCH_AI_ENABLED');
    $endpoint_env = getenv('JOB_MATCH_AI_ENDPOINT');
    $model_env = getenv('JOB_MATCH_AI_MODEL');
    $key_env = getenv('JOB_MATCH_AI_API_KEY');
    $timeout_env = getenv('JOB_MATCH_AI_TIMEOUT');
    $fallback_min_env = getenv('JOB_MATCH_AI_FALLBACK_MIN_SCORE');
    $fallback_max_env = getenv('JOB_MATCH_AI_FALLBACK_MAX_SCORE');
    $min_confidence_env = getenv('JOB_MATCH_AI_MIN_CONFIDENCE');
    
    $enabled = toJobMatchBoolean(
        $enabled_env !== false ? $enabled_env : (defined('JOB_MATCH_AI_ENABLED') ? JOB_MATCH_AI_ENABLED : false),
        false
    );
    $endpoint = trim((string)($endpoint_env !== false ? $endpoint_env : (defined('JOB_MATCH_AI_ENDPOINT') ? JOB_MATCH_AI_ENDPOINT : '')));
    $model = trim((string)($model_env !== false ? $model_env : (defined('JOB_MATCH_AI_MODEL') ? JOB_MATCH_AI_MODEL : '')));
    $api_key = trim((string)($key_env !== false ? $key_env : (defined('JOB_MATCH_AI_API_KEY') ? JOB_MATCH_AI_API_KEY : '')));
    $timeout = (int)($timeout_env !== false ? $timeout_env : (defined('JOB_MATCH_AI_TIMEOUT') ? JOB_MATCH_AI_TIMEOUT : 10));
    $fallback_min_score = (int)($fallback_min_env !== false ? $fallback_min_env : (defined('JOB_MATCH_AI_FALLBACK_MIN_SCORE') ? JOB_MATCH_AI_FALLBACK_MIN_SCORE : 18));
    $fallback_max_score = (int)($fallback_max_env !== false ? $fallback_max_env : (defined('JOB_MATCH_AI_FALLBACK_MAX_SCORE') ? JOB_MATCH_AI_FALLBACK_MAX_SCORE : 42));
    $min_confidence = (int)($min_confidence_env !== false ? $min_confidence_env : (defined('JOB_MATCH_AI_MIN_CONFIDENCE') ? JOB_MATCH_AI_MIN_CONFIDENCE : 72));
    
    if ($timeout < 3) {
        $timeout = 10;
    }
    if ($fallback_min_score < 0) {
        $fallback_min_score = 18;
    }
    if ($fallback_max_score < $fallback_min_score) {
        $fallback_max_score = $fallback_min_score + 10;
    }
    $min_confidence = max(55, min(95, $min_confidence));
    
    return [
        'enabled' => $enabled,
        'endpoint' => $endpoint,
        'model' => $model,
        'api_key' => $api_key,
        'timeout' => $timeout,
        'fallback_min_score' => $fallback_min_score,
        'fallback_max_score' => $fallback_max_score,
        'min_confidence' => $min_confidence
    ];
}

/**
 * Parse first JSON object in text
 */
function extractJSONFromText($text) {
    if (!is_string($text) || trim($text) === '') {
        return null;
    }
    
    $decoded = json_decode($text, true);
    if (is_array($decoded)) {
        return $decoded;
    }
    
    $start = strpos($text, '{');
    $end = strrpos($text, '}');
    if ($start === false || $end === false || $end <= $start) {
        return null;
    }
    
    $candidate = substr($text, $start, $end - $start + 1);
    $candidate_decoded = json_decode($candidate, true);
    return is_array($candidate_decoded) ? $candidate_decoded : null;
}

/**
 * Optional external AI decision for course-job matching
 */
function requestExternalJobMatchDecision($course_name, $course_code, $course_description, $current_position, $company_name, $employer_name, $work_classification, $work_classification_other) {
    $cfg = getJobMatchAIConfig();
    if (!$cfg['enabled'] || $cfg['endpoint'] === '' || $cfg['model'] === '' || $cfg['api_key'] === '') {
        return null;
    }
    if (!function_exists('curl_init')) {
        return null;
    }
    
    $payload = [
        'model' => $cfg['model'],
        'temperature' => 0.1,
        'max_tokens' => 220,
        'messages' => [
            [
                'role' => 'system',
                'content' => 'You are an expert job-course alignment classifier for alumni outcomes. Consider close semantic matches, plural/singular variants, and role synonyms. Return STRICT JSON only with keys: match (1 or 0), confidence (0-100), reason (short string).'
            ],
            [
                'role' => 'user',
                'content' => json_encode([
                    'course_name' => $course_name,
                    'course_code' => $course_code,
                    'course_description' => $course_description,
                    'job_title' => $current_position,
                    'company_name' => $company_name,
                    'employer_name' => $employer_name,
                    'work_classification' => $work_classification,
                    'work_classification_other' => $work_classification_other
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            ]
        ]
    ];
    
    $headers = [
        'Content-Type: application/json',
        'Authorization: Bearer ' . $cfg['api_key']
    ];
    
    if (strpos($cfg['endpoint'], 'openrouter.ai') !== false) {
        $headers[] = 'HTTP-Referer: ' . (defined('BASE_URL') ? BASE_URL : 'http://localhost');
        $headers[] = 'X-Title: ATMS Job Match';
    }
    
    $ch = curl_init($cfg['endpoint']);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => $cfg['timeout']
    ]);
    
    $response_raw = curl_exec($ch);
    if ($response_raw === false) {
        curl_close($ch);
        return null;
    }
    
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($http_code < 200 || $http_code >= 300) {
        return null;
    }
    
    $response = json_decode($response_raw, true);
    if (!is_array($response)) {
        return null;
    }
    
    // Support either OpenAI-like responses or direct JSON outputs
    $decision = null;
    if (isset($response['choices'][0]['message']['content'])) {
        $decision = extractJSONFromText($response['choices'][0]['message']['content']);
    } elseif (isset($response['match'])) {
        $decision = $response;
    }
    
    if (!is_array($decision)) {
        return null;
    }
    
    $match = null;
    if (isset($decision['match']) && is_numeric($decision['match'])) {
        $match = ((int)$decision['match'] === 1) ? 1 : 0;
    } elseif (isset($decision['match']) && is_string($decision['match'])) {
        $normalized_match = strtolower(trim($decision['match']));
        if (in_array($normalized_match, ['1', 'match', 'matched', 'related', 'aligned', 'true', 'yes'], true)) {
            $match = 1;
        } elseif (in_array($normalized_match, ['0', 'mismatch', 'unrelated', 'not matched', 'not aligned', 'false', 'no'], true)) {
            $match = 0;
        }
    }
    
    if ($match === null) {
        return null;
    }
    
    $confidence = isset($decision['confidence']) ? (int)$decision['confidence'] : 60;
    $confidence = max(0, min(100, $confidence));
    
    $reason = '';
    if (isset($decision['reason']) && is_string($decision['reason'])) {
        $reason = substr(trim($decision['reason']), 0, 220);
    }
    
    return [
        'match' => $match,
        'confidence' => $confidence,
        'reason' => $reason
    ];
}
/**
 * AI-inspired rule-based predictor for course-job alignment
 * Returns: 1 (match), 0 (mismatch), or null when insufficient data
 */
function predictCourseJobMatch($course_name, $course_code, $current_position, $company_name = '', $employer_name = '', $work_classification = '', $work_classification_other = '', $course_description = '') {
    $course_text = normalizeJobMatchText($course_name . ' ' . $course_code . ' ' . $course_description);
    $job_text = normalizeJobMatchText(implode(' ', [
        $current_position,
        $company_name,
        $employer_name,
        $work_classification,
        $work_classification_other
    ]));
    
    if ($course_text === '' || $job_text === '') {
        return null;
    }
    
    $score = 0;
    $course_code_token = normalizeJobMatchText($course_code);
    $position_text = normalizeJobMatchText($current_position);
    $company_text = normalizeJobMatchText($company_name . ' ' . $employer_name);
    $classification_text = normalizeJobMatchText($work_classification . ' ' . $work_classification_other);
    
    // Signal 1: direct course code match in title/employer details
    if ($course_code_token !== '' && preg_match('/\\b' . preg_quote($course_code_token, '/') . '\\b/', $position_text . ' ' . $company_text)) {
        $score += 40;
    }
    
    // Signal 2: token overlap between course/program text and job details
    $course_tokens = extractJobMatchConceptTokens($course_text);
    $job_tokens = extractJobMatchConceptTokens($job_text);
    $position_tokens = extractJobMatchConceptTokens($position_text);
    $course_lexical_tokens = extractJobMatchLexicalTokens($course_tokens);
    $job_lexical_tokens = extractJobMatchLexicalTokens($job_tokens);
    $position_lexical_tokens = extractJobMatchLexicalTokens($position_tokens);
    $position_phrase_tokens = extractJobMatchPhraseConceptTokens($position_tokens);
    
    if (!empty($course_lexical_tokens) && !empty($job_lexical_tokens)) {
        $coverage = fuzzyTokenCoverage($course_lexical_tokens, $job_lexical_tokens, 0.80);
        
        if ($coverage >= 0.50) {
            $score += 34;
        } elseif ($coverage >= 0.30) {
            $score += 24;
        } elseif ($coverage >= 0.12) {
            $score += 14;
        }
    }
    
    // Signal 3: domain keyword hits
    $domain_keywords = getCourseDomainKeywords($course_name, $course_code, $course_description);
    $position_domain_score = min(40, scoreKeywordHits($position_text, $domain_keywords, 1.8));
    $company_domain_score = min(20, scoreKeywordHits($company_text, $domain_keywords, 1.0));
    $classification_domain_score = min(12, scoreKeywordHits($classification_text, $domain_keywords, 1.1));
    $score += $position_domain_score;
    $score += $company_domain_score;
    $score += $classification_domain_score;
    
    $position_role_coverage = getBestKeywordPhraseCoverage($position_text, $domain_keywords);
    if ($position_role_coverage >= 1.0) {
        $score += 12;
    } elseif ($position_role_coverage >= 0.85) {
        $score += 8;
    } elseif ($position_role_coverage >= 0.70) {
        $score += 5;
    }
    
    $domain_phrase_tokens = [];
    foreach ($domain_keywords as $domain_keyword) {
        $domain_keyword_tokens = extractJobMatchConceptTokens($domain_keyword);
        $domain_phrase_tokens = array_merge($domain_phrase_tokens, extractJobMatchPhraseConceptTokens($domain_keyword_tokens));
    }
    $domain_phrase_tokens = array_values(array_unique($domain_phrase_tokens));
    
    if (!empty($position_phrase_tokens) && !empty($domain_phrase_tokens)) {
        $shared_role_concepts = array_intersect($position_phrase_tokens, $domain_phrase_tokens);
        if (!empty($shared_role_concepts)) {
            $score += 16;
        }
    }
    
    // Signal 3b: overlap between course description terms and job tokens
    $course_description_tokens = extractJobMatchLexicalTokens(extractJobMatchConceptTokens($course_description));
    if (!empty($course_description_tokens) && !empty($job_lexical_tokens)) {
        $description_overlap = array_intersect($course_description_tokens, $job_lexical_tokens);
        if (count($description_overlap) >= 3) {
            $score += 14;
        } elseif (count($description_overlap) >= 2) {
            $score += 9;
        } elseif (count($description_overlap) >= 1) {
            $score += 4;
        }
    }
    
    // Signal 4: semantic proximity between course and position tokens
    $title_similarity = jaccardSimilarity($course_lexical_tokens, $position_lexical_tokens);
    if ($title_similarity >= 0.45) {
        $score += 20;
    } elseif ($title_similarity >= 0.30) {
        $score += 12;
    } elseif ($title_similarity >= 0.15) {
        $score += 6;
    }
    
    // Signal 5: close phrase resemblance between course and position title
    if (!empty($course_lexical_tokens) && !empty($position_lexical_tokens)) {
        $best_token_similarity = 0.0;
        foreach ($course_lexical_tokens as $course_token) {
            if (strlen($course_token) < 4) {
                continue;
            }
            foreach ($position_lexical_tokens as $position_token) {
                $best_token_similarity = max($best_token_similarity, jobMatchTokenSimilarity($course_token, $position_token));
            }
        }
        
        if ($best_token_similarity >= 0.92) {
            $score += 12;
        } elseif ($best_token_similarity >= 0.82) {
            $score += 8;
        }
    }

    $rule_based_match = $score >= 26 ? 1 : 0;
    if ($rule_based_match === 0 && $position_role_coverage >= 0.90 && $position_domain_score >= 14) {
        $rule_based_match = 1;
    }
    
    // Optional external AI fallback only for ambiguous rule-based scores
    $ai_config = getJobMatchAIConfig();
    $score_in_ambiguous_window = $score >= $ai_config['fallback_min_score'] && $score <= $ai_config['fallback_max_score'];
    $near_miss_with_strong_role_signal = $rule_based_match === 0 && $position_role_coverage >= 0.70 && $position_domain_score >= 10;
    $should_use_ai_fallback = $ai_config['enabled']
        && ($score_in_ambiguous_window || $near_miss_with_strong_role_signal);
    
    if ($should_use_ai_fallback) {
        $ai_decision = requestExternalJobMatchDecision(
            $course_name,
            $course_code,
            $course_description,
            $current_position,
            $company_name,
            $employer_name,
            $work_classification,
            $work_classification_other
        );
        
        if (is_array($ai_decision) && isset($ai_decision['match'])) {
            $ai_match = (int)$ai_decision['match'] === 1 ? 1 : 0;
            $ai_confidence = isset($ai_decision['confidence']) ? (int)$ai_decision['confidence'] : 60;
            
            if ($ai_confidence >= $ai_config['min_confidence']) {
                return $ai_match;
            }
            
            if ($ai_confidence >= 60) {
                if ($ai_match === 1 && $score >= max(14, $ai_config['fallback_min_score'] - 6)) {
                    return 1;
                }
                if ($ai_match === 1 && $near_miss_with_strong_role_signal) {
                    return 1;
                }
                if ($ai_match === 0 && $score <= min(46, $ai_config['fallback_max_score'] + 6)) {
                    return 0;
                }
            }
        }
    }
    
    return $rule_based_match;
}

/**
 * Send JSON response
 */
function jsonResponse($data, $status_code = 200) {
    http_response_code($status_code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit();
}

/**
 * Log debug message
 */
function logDebug($message, $data = null) {
    if (APP_ENV === 'development') {
        $log = '[' . date('Y-m-d H:i:s') . '] ' . $message;
        if ($data) {
            $log .= ' | Data: ' . print_r($data, true);
        }
        error_log($log . PHP_EOL, 3, ROOT_DIR . '/logs/debug.log');
    }
}
?>
