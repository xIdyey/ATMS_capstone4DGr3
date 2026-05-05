<?php
require_once __DIR__ . '/../init.php';
require_once INCLUDES_PATH . '/auth.php';
require_once INCLUDES_PATH . '/ExcelReader.php';

// Check if user is admin
requireAdmin();

$success = '';
$error = '';
$import_results = [];

// Handle file upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['student_file'])) {
    $file = $_FILES['student_file'];
    
    // Validate file upload
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error = 'File upload failed. Please try again.';
    } elseif ($file['size'] > 5 * 1024 * 1024) { // 5MB limit
        $error = 'File size exceeds 5MB limit.';
    } else {
        $file_extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        
        // Accept CSV and Excel files
        if (!in_array($file_extension, ['csv', 'xlsx', 'xls'])) {
            $error = 'Invalid file type. Please upload a CSV or Excel file (.csv, .xlsx, .xls)';
        } else {
            // Process the file
            $imported = 0;
            $skipped = 0;
            $errors = [];
            
            // For Excel files, use custom ExcelReader
            if ($file_extension === 'xlsx') {
                try {
                    $excel = new ExcelReader($file['tmp_name']);
                    $excelRows = $excel->getRows();
                    
                    if ($excelRows === false) {
                        $error = 'Failed to parse Excel file. Please ensure it is a valid .xlsx file.';
                    } else {
                        $row_number = 0;
                        
                        foreach ($excelRows as $data) {
                            $row_number++;
                            
                            // Skip header row
                            if ($row_number === 1 && (strtolower($data[0]) === 'student_id' || strtolower($data[0]) === 'student id')) {
                                continue;
                            }
                            
                            // Extract all columns
                            $student_id = trim($data[0] ?? '');
                            $first_name = trim($data[1] ?? '');
                            $last_name = trim($data[2] ?? '');
                            $course = trim($data[3] ?? '');
                            $section = trim($data[4] ?? '');
                            $year_graduated = trim($data[5] ?? '');
                            $birthdate = trim($data[6] ?? '');
                            
                            // Skip empty rows
                            if (empty($student_id)) continue;
                            
                            // Validate student ID format
                            if (!preg_match('/^MA\d{8}$/', $student_id)) {
                                $errors[] = "Row $row_number: Invalid student ID format '$student_id' (must be MA + 8 digits)";
                                $skipped++;
                                continue;
                            }
                            
                            // Validate year_graduated if provided
                            if (!empty($year_graduated) && !preg_match('/^\d{4}$/', $year_graduated)) {
                                $errors[] = "Row $row_number: Invalid year format '$year_graduated' for $student_id";
                                $skipped++;
                                continue;
                            }
                            
                            // Validate and format birthdate if provided
                            $birthdate_formatted = null;
                            if (!empty($birthdate)) {
                                // Check if it's an Excel date serial number (numeric)
                                if (is_numeric($birthdate)) {
                                    // Excel date serial number (days since 1900-01-01)
                                    // Subtract 25569 to convert to Unix timestamp days, then multiply by 86400 (seconds in a day)
                                    $unix_timestamp = ($birthdate - 25569) * 86400;
                                    $birthdate_formatted = date('Y-m-d', $unix_timestamp);
                                } else {
                                    // Try to parse date string - prefer ISO format YYYY-MM-DD to avoid ambiguity
                                    $date = DateTime::createFromFormat('Y-m-d', $birthdate);
                                    
                                    if (!$date) {
                                        // Try DD/MM/YYYY format (common in many countries)
                                        $date = DateTime::createFromFormat('d/m/Y', $birthdate);
                                    }
                                    if (!$date) {
                                        // Try MM/DD/YYYY format (American)
                                        $date = DateTime::createFromFormat('m/d/Y', $birthdate);
                                    }
                                    
                                    if ($date) {
                                        $birthdate_formatted = $date->format('Y-m-d');
                                    } else {
                                        // Invalid date format - log error
                                        $errors[] = "Row $row_number: Invalid birthdate format '$birthdate' for $student_id. Use YYYY-MM-DD format.";
                                    }
                                }
                            }
                            
                            // Check if exists
                            $exists = fetchOne($conn, "SELECT id FROM valid_student_ids WHERE student_id = ?", "s", [$student_id]);
                            if ($exists) {
                                $errors[] = "Row $row_number: '$student_id' already exists";
                                $skipped++;
                                continue;
                            }
                            
                            // Insert with all fields
                            try {
                                $sql = "INSERT INTO valid_student_ids (student_id, first_name, last_name, course, section, year_graduated, birthdate) VALUES (?, ?, ?, ?, ?, ?, ?)";
                                executeQuery($conn, $sql, "sssssss", [
                                    $student_id,
                                    !empty($first_name) ? $first_name : null,
                                    !empty($last_name) ? $last_name : null,
                                    !empty($course) ? $course : null,
                                    !empty($section) ? $section : null,
                                    !empty($year_graduated) ? $year_graduated : null,
                                    $birthdate_formatted
                                ]);
                                $imported++;
                            } catch (Exception $e) {
                                $errors[] = "Row $row_number: Failed to insert '$student_id' - " . $e->getMessage();
                                $skipped++;
                            }
                        }
                        
                        $import_results = ['imported' => $imported, 'skipped' => $skipped, 'errors' => $errors];
                        if ($imported > 0) {
                            $success = "Successfully imported $imported student ID(s) from Excel!";
                            logActivity($conn, $_SESSION['user_id'], 'import_student_ids', "Imported $imported student IDs from Excel");
                        }
                        if ($skipped > 0) {
                            $error = "$skipped row(s) were skipped. See details below.";
                        }
                    }
                } catch (Exception $e) {
                    $error = 'Excel processing error: ' . $e->getMessage();
                }
            } elseif ($file_extension === 'xls') {
                // Old Excel format - ask for CSV conversion
                $error = 'Old Excel format (.xls) not supported. Please save as .xlsx or .csv format.';
            } else {
                // Process CSV file
                if (($handle = fopen($file['tmp_name'], 'r')) !== FALSE) {
                    $row_number = 0;
                    
                    // Read CSV file
                    while (($data = fgetcsv($handle, 1000, ',')) !== FALSE) {
                        $row_number++;
                        
                        // Skip header row
                        if ($row_number === 1 && (strtolower($data[0]) === 'student_id' || strtolower($data[0]) === 'student id')) {
                            continue;
                        }
                        
                        // Extract all columns
                        $student_id = trim($data[0] ?? '');
                        $first_name = trim($data[1] ?? '');
                        $last_name = trim($data[2] ?? '');
                        $course = trim($data[3] ?? '');
                        $section = trim($data[4] ?? '');
                        $year_graduated = trim($data[5] ?? '');
                        $birthdate = trim($data[6] ?? '');
                        
                        // Skip empty rows
                        if (empty($student_id)) {
                            continue;
                        }
                        
                        // Validate student ID format
                        if (!preg_match('/^MA\d{8}$/', $student_id)) {
                            $errors[] = "Row $row_number: Invalid student ID format '$student_id' (must be MA + 8 digits)";
                            $skipped++;
                            continue;
                        }
                        
                        // Validate year_graduated if provided
                        if (!empty($year_graduated) && !preg_match('/^\d{4}$/', $year_graduated)) {
                            $errors[] = "Row $row_number: Invalid year format '$year_graduated' for $student_id";
                            $skipped++;
                            continue;
                        }
                        
                        // Validate and format birthdate if provided
                        $birthdate_formatted = null;
                        if (!empty($birthdate)) {
                            // Check if it's an Excel date serial number (numeric)
                            if (is_numeric($birthdate)) {
                                // Excel date serial number (days since 1900-01-01)
                                // Subtract 25569 to convert to Unix timestamp days, then multiply by 86400 (seconds in a day)
                                $unix_timestamp = ($birthdate - 25569) * 86400;
                                $birthdate_formatted = date('Y-m-d', $unix_timestamp);
                            } else {
                                // Try to parse date string - prefer ISO format YYYY-MM-DD to avoid ambiguity
                                $date = DateTime::createFromFormat('Y-m-d', $birthdate);
                                
                                if (!$date) {
                                    // Try DD/MM/YYYY format (common in many countries)
                                    $date = DateTime::createFromFormat('d/m/Y', $birthdate);
                                }
                                if (!$date) {
                                    // Try MM/DD/YYYY format (American)
                                    $date = DateTime::createFromFormat('m/d/Y', $birthdate);
                                }
                                
                                if ($date) {
                                    $birthdate_formatted = $date->format('Y-m-d');
                                } else {
                                    // Invalid date format - log error
                                    $errors[] = "Row $row_number: Invalid birthdate format '$birthdate' for $student_id. Use YYYY-MM-DD format.";
                                }
                            }
                        }
                        
                        // Check if already exists
                        $exists = fetchOne($conn, "SELECT id FROM valid_student_ids WHERE student_id = ?", "s", [$student_id]);
                        
                        if ($exists) {
                            $errors[] = "Row $row_number: '$student_id' already exists in database";
                            $skipped++;
                            continue;
                        }
                        
                        // Insert into database with all fields
                        try {
                            $sql = "INSERT INTO valid_student_ids (student_id, first_name, last_name, course, section, year_graduated, birthdate) VALUES (?, ?, ?, ?, ?, ?, ?)";
                            executeQuery($conn, $sql, "sssssss", [
                                $student_id,
                                !empty($first_name) ? $first_name : null,
                                !empty($last_name) ? $last_name : null,
                                !empty($course) ? $course : null,
                                !empty($section) ? $section : null,
                                !empty($year_graduated) ? $year_graduated : null,
                                $birthdate_formatted
                            ]);
                            $imported++;
                        } catch (Exception $e) {
                            $errors[] = "Row $row_number: Failed to insert '$student_id' - " . $e->getMessage();
                            $skipped++;
                        }
                    }
                    
                    fclose($handle);
                    
                    // Set results
                    $import_results = [
                        'imported' => $imported,
                        'skipped' => $skipped,
                        'errors' => $errors
                    ];
                    
                    if ($imported > 0) {
                        $success = "Successfully imported $imported student ID(s)!";
                        
                        // Log activity
                        logActivity($conn, $_SESSION['user_id'], 'import_student_ids', "Imported $imported student IDs");
                    }
                    
                    if ($skipped > 0) {
                        $error = "$skipped row(s) were skipped. See details below.";
                    }
                    
                } else {
                    $error = 'Failed to open CSV file. Please check the file format.';
                }
            }
        }
    }
}

// Get count of current valid IDs
$total_valid_ids = fetchOne($conn, "SELECT COUNT(*) as count FROM valid_student_ids", "", [])['count'];
$unused_ids = fetchOne($conn, "SELECT COUNT(*) as count FROM valid_student_ids WHERE is_used = FALSE", "", [])['count'];
$used_ids = $total_valid_ids - $unused_ids;

// Get recent student IDs for display
$recent_ids = fetchAll($conn, 
    "SELECT vs.*, 
            ap.first_name as registered_first_name, 
            ap.last_name as registered_last_name, 
            u.email 
     FROM valid_student_ids vs 
     LEFT JOIN users u ON vs.used_by_user_id = u.id 
     LEFT JOIN alumni_profiles ap ON u.id = ap.user_id
     ORDER BY vs.created_at DESC 
     LIMIT 100", 
    "", 
    []
);
?>
<?php
$pageTitle = 'Alumni Management';
include '../includes/header.php';
?>
<style>
        :root {
            --primary-green: #22c55e;
            --dark-green: #16a34a;
        }
        .import-card {
            border-left: 4px solid var(--primary-green);
        }
        .stats-card {
            border-radius: 10px;
            transition: transform 0.2s;
        }
        .stats-card:hover {
            transform: translateY(-5px);
        }
        .upload-area {
            border: 2px dashed var(--primary-green);
            border-radius: 10px;
            padding: 3rem;
            text-align: center;
            background: #f8fffe;
            cursor: pointer;
            transition: all 0.3s;
        }
        .upload-area:hover {
            background: #f0fdf4;
            border-color: var(--dark-green);
        }
        .upload-area.dragover {
            background: #dcfce7;
            border-color: var(--dark-green);
        }
    </style>

<div class="container-fluid">
    <div class="row">
        <?php include '../includes/sidebar.php'; ?>
        
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <div>
                    <h1 class="h2"><i class="fas fa-user-check text-primary"></i> Alumni Management</h1>
                    <p class="text-muted mb-0">Verify and manage alumni registration through student ID validation</p>
                </div>
                <div>
                    <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#importModal">
                        <i class="fas fa-file-import"></i> Import Alumni Info's
                    </button>
                </div>
            </div>
        
        <!-- Database Content Table -->
        <div class="card mb-4">
            <div class="card-header bg-success text-white">
                <h5 class="mb-0"><i class="fas fa-list"></i> Alumni List (<?= number_format($total_valid_ids) ?> total)</h5>
            </div>
            <div class="card-body">
                <!-- Search and Filter Section -->
                <div class="row mb-3">
                    <div class="col-md-6">
                        <div class="input-group">
                            <span class="input-group-text bg-light">
                                <i class="fas fa-search"></i>
                            </span>
                            <input type="text" class="form-control" id="searchStudentID" 
                                   placeholder="Search by Student ID or Name..." autocomplete="off">
                        </div>
                    </div>
                    <div class="col-md-3">
                        <select class="form-select" id="filterStatus">
                            <option value="all">All Status</option>
                            <option value="available">Available Only</option>
                            <option value="used">Used Only</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <button class="btn btn-outline-secondary w-100" id="clearFiltersBtn" 
                                onclick="clearFilters()" style="display: none;">
                            <i class="fas fa-times"></i> Clear Filters
                        </button>
                    </div>
                </div>
                
                <!-- Results Counter -->
                <div class="mb-2">
                    <small class="text-muted">
                        Showing <strong><span id="visibleCount"><?= count($recent_ids) ?></span></strong> 
                        of <strong><?= count($recent_ids) ?></strong> student IDs
                    </small>
                </div>
                <?php if (count($recent_ids) > 0): ?>
                    <div class="table-responsive">
                        <table class="table table-hover table-sm">
                            <thead class="table-light">
                                <tr>
                                    <th>Student ID</th>
                                    <th>Name</th>
                                    <th>Course</th>
                                    <th>Section</th>
                                    <th>Year Graduated</th>
                                    <th>Birthdate</th>
                                    <th>Status</th>
                                    <th>Registered By</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recent_ids as $index => $id_record): ?>
                                    <tr class="student-row" 
                                        data-student-id="<?= strtolower(htmlspecialchars($id_record['student_id'])) ?>" 
                                        data-status="<?= $id_record['is_used'] ? 'used' : 'available' ?>"
                                        data-name="<?= strtolower(htmlspecialchars(($id_record['first_name'] ?? '') . ' ' . ($id_record['last_name'] ?? '') . ' ' . ($id_record['registered_first_name'] ?? '') . ' ' . ($id_record['registered_last_name'] ?? ''))) ?>">
                                        <td><strong><?= htmlspecialchars($id_record['student_id']) ?></strong></td>
                                        <td>
                                            <?php if (!empty($id_record['first_name']) || !empty($id_record['last_name'])): ?>
                                                <?= htmlspecialchars(trim(($id_record['first_name'] ?? '') . ' ' . ($id_record['last_name'] ?? ''))) ?>
                                            <?php else: ?>
                                                <span class="text-muted">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (!empty($id_record['course'])): ?>
                                                <?= htmlspecialchars($id_record['course']) ?>
                                            <?php else: ?>
                                                <span class="text-muted">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (!empty($id_record['section'])): ?>
                                                <?= htmlspecialchars($id_record['section']) ?>
                                            <?php else: ?>
                                                <span class="text-muted">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (!empty($id_record['year_graduated'])): ?>
                                                <?= htmlspecialchars($id_record['year_graduated']) ?>
                                            <?php else: ?>
                                                <span class="text-muted">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (!empty($id_record['birthdate'])): ?>
                                                <?= date('M d, Y', strtotime($id_record['birthdate'])) ?>
                                            <?php else: ?>
                                                <span class="text-muted">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($id_record['is_used']): ?>
                                                <span class="badge bg-secondary">Used</span>
                                            <?php else: ?>
                                                <span class="badge bg-success">Available</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($id_record['is_used'] && $id_record['registered_first_name']): ?>
                                                <?= htmlspecialchars($id_record['registered_first_name'] . ' ' . $id_record['registered_last_name']) ?>
                                                <br><small class="text-muted"><?= htmlspecialchars($id_record['email']) ?></small>
                                            <?php else: ?>
                                                <span class="text-muted">—</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="text-center py-4 text-muted">
                        <i class="fas fa-inbox fa-3x mb-3"></i>
                        <p>No student IDs in database yet. Import your first batch above!</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        
        <?php if ($success): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <i class="fas fa-check-circle"></i> <?= htmlspecialchars($success) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($error) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <!-- Import Results -->
        <?php if (!empty($import_results)): ?>
            <div class="card mb-4">
                <div class="card-header bg-info text-white">
                    <h5 class="mb-0"><i class="fas fa-chart-bar"></i> Import Results</h5>
                </div>
                <div class="card-body">
                    <div class="row text-center">
                        <div class="col-md-6">
                            <h2 class="text-success"><?= $import_results['imported'] ?></h2>
                            <p>Successfully Imported</p>
                        </div>
                        <div class="col-md-6">
                            <h2 class="text-warning"><?= $import_results['skipped'] ?></h2>
                            <p>Skipped/Errors</p>
                        </div>
                    </div>
                    
                    <?php if (!empty($import_results['errors'])): ?>
                        <hr>
                        <h6 class="text-danger"><i class="fas fa-exclamation-circle"></i> Error Details:</h6>
                        <div class="alert alert-warning" style="max-height: 300px; overflow-y: auto;">
                            <ul class="mb-0">
                                <?php foreach ($import_results['errors'] as $err): ?>
                                    <li><?= htmlspecialchars($err) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
    </div>
        </main>
    </div>
</div>

<!-- Import Modal -->
<div class="modal fade" id="importModal" tabindex="-1" aria-labelledby="importModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title" id="importModalLabel">
                    <i class="fas fa-upload"></i> Upload Student IDs File
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form method="POST" enctype="multipart/form-data" id="uploadForm">
                    <div class="upload-area" id="uploadArea">
                        <i class="fas fa-cloud-upload-alt fa-3x text-success mb-3"></i>
                        <h5>Drag & Drop CSV or Excel file here</h5>
                        <p class="text-muted">or click to browse</p>
                        <input type="file" name="student_file" id="student_file" accept=".csv,.xlsx" hidden required>
                        <button type="button" class="btn btn-success mt-2" onclick="document.getElementById('student_file').click()">
                            <i class="fas fa-folder-open"></i> Browse Files
                        </button>
                    </div>
                    
                    <div id="fileInfo" class="mt-3" style="display: none;">
                        <div class="alert alert-info">
                            <i class="fas fa-file-csv"></i> <strong>Selected file:</strong> <span id="fileName"></span>
                            <button type="button" class="btn-close float-end" onclick="clearFile()"></button>
                        </div>
                    </div>
                    
                    <div class="d-grid gap-2 mt-3">
                        <button type="submit" class="btn btn-success btn-lg" id="uploadBtn" disabled>
                            <i class="fas fa-upload"></i> Import Alumni Info's
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
        const uploadArea = document.getElementById('uploadArea');
        const fileInput = document.getElementById('student_file');
        const fileInfo = document.getElementById('fileInfo');
        const fileName = document.getElementById('fileName');
        const uploadBtn = document.getElementById('uploadBtn');
        
        // File input change
        fileInput.addEventListener('change', function() {
            if (this.files.length > 0) {
                fileName.textContent = this.files[0].name;
                fileInfo.style.display = 'block';
                uploadBtn.disabled = false;
            }
        });
        
        // Drag and drop
        uploadArea.addEventListener('dragover', function(e) {
            e.preventDefault();
            uploadArea.classList.add('dragover');
        });
        
        uploadArea.addEventListener('dragleave', function() {
            uploadArea.classList.remove('dragover');
        });
        
        uploadArea.addEventListener('drop', function(e) {
            e.preventDefault();
            uploadArea.classList.remove('dragover');
            
            if (e.dataTransfer.files.length > 0) {
                fileInput.files = e.dataTransfer.files;
                fileName.textContent = e.dataTransfer.files[0].name;
                fileInfo.style.display = 'block';
                uploadBtn.disabled = false;
            }
        });
        
        // Clear file
        function clearFile() {
            fileInput.value = '';
            fileInfo.style.display = 'none';
            uploadBtn.disabled = true;
        }
        
        // Click to upload
        uploadArea.addEventListener('click', function(e) {
            if (e.target.tagName !== 'BUTTON') {
                fileInput.click();
            }
        });
        
        // Search and Filter Functionality
        const searchInput = document.getElementById('searchStudentID');
        const filterStatus = document.getElementById('filterStatus');
        const studentRows = document.querySelectorAll('.student-row');
        const visibleCount = document.getElementById('visibleCount');
        const clearFiltersBtn = document.getElementById('clearFiltersBtn');
        
        function filterStudentIDs() {
            const searchTerm = searchInput.value.toLowerCase().trim();
            const statusFilter = filterStatus.value;
            let visibleRows = 0;
            
            // Show/hide clear filters button
            const hasActiveFilters = searchTerm !== '' || statusFilter !== 'all';
            clearFiltersBtn.style.display = hasActiveFilters ? 'block' : 'none';
            
            studentRows.forEach(row => {
                const studentId = row.dataset.studentId;
                const status = row.dataset.status;
                const name = row.dataset.name;
                
                // Check search match
                const matchesSearch = !searchTerm || 
                    studentId.includes(searchTerm) || 
                    name.includes(searchTerm);
                
                // Check status filter
                const matchesStatus = statusFilter === 'all' || status === statusFilter;
                
                // Show or hide row
                if (matchesSearch && matchesStatus) {
                    row.style.display = '';
                    visibleRows++;
                } else {
                    row.style.display = 'none';
                }
            });
            
            // Update visible count
            visibleCount.textContent = visibleRows;
            
            // Show "no results" message if needed
            showNoResultsMessage(visibleRows === 0);
        }
        
        function showNoResultsMessage(show) {
            let noResultsRow = document.getElementById('noResultsRow');
            
            if (show) {
                if (!noResultsRow) {
                    noResultsRow = document.createElement('tr');
                    noResultsRow.id = 'noResultsRow';
                    noResultsRow.innerHTML = `
                        <td colspan="4" class="text-center py-4 text-muted">
                            <i class="fas fa-search fa-2x mb-2 d-block"></i>
                            <p>No student IDs match your search criteria</p>
                        </td>
                    `;
                    document.querySelector('tbody').appendChild(noResultsRow);
                }
            } else {
                if (noResultsRow) {
                    noResultsRow.remove();
                }
            }
        }
        
        function clearFilters() {
            searchInput.value = '';
            filterStatus.value = 'all';
            
            // Clear all highlights
            studentRows.forEach(row => {
                const cells = row.querySelectorAll('td');
                cells.forEach(cell => {
                    if (cell.dataset.original) {
                        cell.innerHTML = cell.dataset.original;
                    }
                });
            });
            
            filterStudentIDs();
            // Button will hide automatically via filterStudentIDs()
        }
        
        // Event listeners
        searchInput.addEventListener('input', filterStudentIDs);
        filterStatus.addEventListener('change', filterStudentIDs);
        
        // Add keyboard shortcut: Ctrl/Cmd + F to focus search
        document.addEventListener('keydown', function(e) {
            if ((e.ctrlKey || e.metaKey) && e.key === 'f') {
                e.preventDefault();
                searchInput.focus();
            }
        });
        
        // Highlight search term in results
        searchInput.addEventListener('input', function() {
            const term = this.value.toLowerCase();
            if (term.length >= 2) {
                studentRows.forEach(row => {
                    const cells = row.querySelectorAll('td');
                    cells.forEach(cell => {
                        // Store original content if not stored
                        if (!cell.dataset.original) {
                            cell.dataset.original = cell.innerHTML;
                        }
                        
                        // Restore original content
                        cell.innerHTML = cell.dataset.original;
                        
                        // Highlight matching text
                        if (term && cell.textContent.toLowerCase().includes(term)) {
                            const regex = new RegExp(`(${term})`, 'gi');
                            cell.innerHTML = cell.innerHTML.replace(regex, '<mark class="bg-warning">$1</mark>');
                        }
                    });
                });
            } else {
                // Clear highlights
                studentRows.forEach(row => {
                    const cells = row.querySelectorAll('td');
                    cells.forEach(cell => {
                        if (cell.dataset.original) {
                            cell.innerHTML = cell.dataset.original;
                        }
                    });
                });
            }
        });
    </script>

<?php include '../includes/footer.php'; ?>
