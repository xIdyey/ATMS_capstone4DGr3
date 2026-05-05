<?php
require_once __DIR__ . '/../init.php';
require_once INCLUDES_PATH . '/auth.php';
require_once INCLUDES_PATH . '/email.php';
require_once INCLUDES_PATH . '/ExcelReader.php';

// Check if user is admin
requireAdmin();

$success = '';
$error = '';
$import_results = [];

// Get invitation expiry days from settings (default 14 days)
$expiry_setting = fetchOne($conn, "SELECT value FROM settings WHERE `key` = 'invitation_expiry_days'", "", []);
$expiry_days = $expiry_setting ? (int)$expiry_setting['value'] : 14;

// Handle file upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['email_file'])) {
    $file = $_FILES['email_file'];
    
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
            $sent = 0;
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
                            if ($row_number === 1 && (strtolower($data[0]) === 'email' || stripos($data[0], 'email') !== false)) {
                                continue;
                            }
                            
                            // Extract columns
                            $email = trim($data[0] ?? '');
                            
                            // Skip empty rows
                            if (empty($email)) continue;
                            
                            // Validate email format
                            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                                $errors[] = "Row $row_number: Invalid email format '$email'";
                                $skipped++;
                                continue;
                            }
                            
                            // Check if email already exists in users table
                            $user_exists = fetchOne($conn, "SELECT id FROM users WHERE email = ?", "s", [$email]);
                            if ($user_exists) {
                                $errors[] = "Row $row_number: '$email' is already registered";
                                $skipped++;
                                continue;
                            }
                            
                            // Check if email already has a pending invitation
                            $pending_invite = fetchOne($conn, "SELECT id FROM alumni_email_invitations WHERE email = ? AND status = 'pending'", "s", [$email]);
                            if ($pending_invite) {
                                $errors[] = "Row $row_number: '$email' already has a pending invitation";
                                $skipped++;
                                continue;
                            }
                            
                            // Generate unique invitation token
                            $invitation_token = bin2hex(random_bytes(32)); // 64 characters
                            $expires_at = date('Y-m-d H:i:s', strtotime("+$expiry_days days"));
                            
                            // Insert invitation record
                            try {
                                $sql = "INSERT INTO alumni_email_invitations (email, invitation_token, created_by, expires_at) VALUES (?, ?, ?, ?)";
                                executeQuery($conn, $sql, "ssss", [
                                    $email,
                                    $invitation_token,
                                    $_SESSION['user_id'],
                                    $expires_at
                                ]);
                                
                                // Send invitation email
                                $email_sent = sendInvitationEmail($email, $invitation_token, $expiry_days);
                                
                                if ($email_sent) {
                                    // Update sent_at timestamp
                                    executeQuery($conn, "UPDATE alumni_email_invitations SET sent_at = NOW() WHERE invitation_token = ?", "s", [$invitation_token]);
                                    $imported++;
                                    $sent++;
                                } else {
                                    $imported++;
                                    $errors[] = "Row $row_number: Invitation created for '$email' but email failed to send";
                                }
                                
                            } catch (Exception $e) {
                                $errors[] = "Row $row_number: Failed to create invitation for '$email' - " . $e->getMessage();
                                $skipped++;
                            }
                        }
                        
                        $import_results = ['imported' => $imported, 'sent' => $sent, 'skipped' => $skipped, 'errors' => $errors];
                        if ($imported > 0) {
                            $success = "Successfully created $imported invitation(s)! $sent email(s) sent.";
                            logActivity($conn, $_SESSION['user_id'], 'import_alumni_invitations', "Imported $imported alumni email invitations, $sent emails sent");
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
                        if ($row_number === 1 && (strtolower($data[0]) === 'email' || stripos($data[0], 'email') !== false)) {
                            continue;
                        }
                        
                        // Extract columns
                        $email = trim($data[0] ?? '');
                        
                        // Skip empty rows
                        if (empty($email)) {
                            continue;
                        }
                        
                        // Validate email format
                        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                            $errors[] = "Row $row_number: Invalid email format '$email'";
                            $skipped++;
                            continue;
                        }
                        
                        // Check if email already exists in users table
                        $user_exists = fetchOne($conn, "SELECT id FROM users WHERE email = ?", "s", [$email]);
                        if ($user_exists) {
                            $errors[] = "Row $row_number: '$email' is already registered";
                            $skipped++;
                            continue;
                        }
                        
                        // Check if email already has a pending invitation
                        $pending_invite = fetchOne($conn, "SELECT id FROM alumni_email_invitations WHERE email = ? AND status = 'pending'", "s", [$email]);
                        if ($pending_invite) {
                            $errors[] = "Row $row_number: '$email' already has a pending invitation";
                            $skipped++;
                            continue;
                        }
                        
                        // Generate unique invitation token
                        $invitation_token = bin2hex(random_bytes(32)); // 64 characters
                        $expires_at = date('Y-m-d H:i:s', strtotime("+$expiry_days days"));
                        
                        // Insert invitation record
                        try {
                            $sql = "INSERT INTO alumni_email_invitations (email, invitation_token, created_by, expires_at) VALUES (?, ?, ?, ?)";
                            executeQuery($conn, $sql, "ssss", [
                                $email,
                                $invitation_token,
                                $_SESSION['user_id'],
                                $expires_at
                            ]);
                            
                            // Send invitation email
                            $email_sent = sendInvitationEmail($email, $invitation_token, $expiry_days);
                            
                            if ($email_sent) {
                                // Update sent_at timestamp
                                executeQuery($conn, "UPDATE alumni_email_invitations SET sent_at = NOW() WHERE invitation_token = ?", "s", [$invitation_token]);
                                $imported++;
                                $sent++;
                            } else {
                                $imported++;
                                $errors[] = "Row $row_number: Invitation created for '$email' but email failed to send";
                            }
                            
                        } catch (Exception $e) {
                            $errors[] = "Row $row_number: Failed to create invitation for '$email' - " . $e->getMessage();
                            $skipped++;
                        }
                    }
                    
                    fclose($handle);
                    
                    // Set results
                    $import_results = [
                        'imported' => $imported,
                        'sent' => $sent,
                        'skipped' => $skipped,
                        'errors' => $errors
                    ];
                    
                    if ($imported > 0) {
                        $success = "Successfully created $imported invitation(s)! $sent email(s) sent.";
                        
                        // Log activity
                        logActivity($conn, $_SESSION['user_id'], 'import_alumni_invitations', "Imported $imported alumni email invitations, $sent emails sent");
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

// Get statistics
$total_invitations = fetchOne($conn, "SELECT COUNT(*) as count FROM alumni_email_invitations", "", [])['count'];
$pending_invitations = fetchOne($conn, "SELECT COUNT(*) as count FROM alumni_email_invitations WHERE status = 'pending'", "", [])['count'];
$registered_invitations = fetchOne($conn, "SELECT COUNT(*) as count FROM alumni_email_invitations WHERE status = 'registered'", "", [])['count'];
$expired_invitations = fetchOne($conn, "SELECT COUNT(*) as count FROM alumni_email_invitations WHERE status = 'expired' OR (status = 'pending' AND expires_at < NOW())", "", [])['count'];

// Get recent invitations for display
$recent_invitations = fetchAll($conn, 
    "SELECT i.*, 
            u.email as registered_email, 
            ap.first_name as registered_first_name, 
            ap.last_name as registered_last_name,
            CASE 
                WHEN i.status = 'registered' THEN 'registered'
                WHEN i.status = 'pending' AND i.expires_at < NOW() THEN 'expired'
                ELSE i.status
            END as actual_status
     FROM alumni_email_invitations i
     LEFT JOIN users u ON i.registered_user_id = u.id 
     LEFT JOIN alumni_profiles ap ON u.id = ap.user_id
     ORDER BY i.created_at DESC 
     LIMIT 100", 
    "", 
    []
);
?>
<?php
$pageTitle = 'Invite Alumni via Email';
include '../includes/header.php';
?>
<style>
    :root {
        --primary-green: #22c55e;
        --dark-green: #16a34a;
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
                    <h1 class="h2"><i class="fas fa-envelope-open-text text-primary"></i> Invite Alumni via Email</h1>
                    <p class="text-muted mb-0">Bulk import email addresses and send invitation links to join the alumni system</p>
                </div>
                <div>
                    <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#importModal">
                        <i class="fas fa-file-import"></i> Import Emails
                    </button>
                </div>
            </div>

            <!-- Statistics Cards -->
            <div class="row mb-4">
                <div class="col-md-3">
                    <div class="card stats-card border-primary">
                        <div class="card-body text-center">
                            <i class="fas fa-envelope fa-2x text-primary mb-2"></i>
                            <h3 class="mb-0"><?= number_format($total_invitations) ?></h3>
                            <p class="text-muted mb-0">Total Invitations</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card stats-card border-warning">
                        <div class="card-body text-center">
                            <i class="fas fa-clock fa-2x text-warning mb-2"></i>
                            <h3 class="mb-0"><?= number_format($pending_invitations) ?></h3>
                            <p class="text-muted mb-0">Pending</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card stats-card border-success">
                        <div class="card-body text-center">
                            <i class="fas fa-user-check fa-2x text-success mb-2"></i>
                            <h3 class="mb-0"><?= number_format($registered_invitations) ?></h3>
                            <p class="text-muted mb-0">Registered</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card stats-card border-danger">
                        <div class="card-body text-center">
                            <i class="fas fa-times-circle fa-2x text-danger mb-2"></i>
                            <h3 class="mb-0"><?= number_format($expired_invitations) ?></h3>
                            <p class="text-muted mb-0">Expired</p>
                        </div>
                    </div>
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
                            <div class="col-md-4">
                                <h2 class="text-success"><?= $import_results['imported'] ?></h2>
                                <p>Invitations Created</p>
                            </div>
                            <div class="col-md-4">
                                <h2 class="text-primary"><?= $import_results['sent'] ?></h2>
                                <p>Emails Sent</p>
                            </div>
                            <div class="col-md-4">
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

            <!-- Invitations Table -->
            <div class="card mb-4">
                <div class="card-header bg-success text-white">
                    <h5 class="mb-0"><i class="fas fa-list"></i> Email Invitations (<?= number_format($total_invitations) ?> total)</h5>
                </div>
                <div class="card-body">
                    <!-- Search Section -->
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <div class="input-group">
                                <span class="input-group-text bg-light">
                                    <i class="fas fa-search"></i>
                                </span>
                                <input type="text" class="form-control" id="searchEmail" 
                                       placeholder="Search by email or name..." autocomplete="off">
                            </div>
                        </div>
                        <div class="col-md-3">
                            <select class="form-select" id="filterStatus">
                                <option value="all">All Status</option>
                                <option value="pending">Pending Only</option>
                                <option value="registered">Registered Only</option>
                                <option value="expired">Expired Only</option>
                            </select>
                        </div>
                    </div>
                    
                    <!-- Results Counter -->
                    <div class="mb-2">
                        <small class="text-muted">
                            Showing <strong><span id="visibleCount"><?= count($recent_invitations) ?></span></strong> 
                            of <strong><?= count($recent_invitations) ?></strong> invitations
                        </small>
                    </div>
                    
                    <?php if (count($recent_invitations) > 0): ?>
                        <div class="table-responsive">
                            <table class="table table-hover table-sm">
                                <thead class="table-light">
                                    <tr>
                                        <th>Email</th>
                                        <th>Status</th>
                                        <th>Sent Date</th>
                                        <th>Expires</th>
                                        <th>Registered User</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recent_invitations as $invitation): ?>
                                        <tr class="invitation-row" 
                                            data-email="<?= strtolower(htmlspecialchars($invitation['email'])) ?>" 
                                            data-status="<?= $invitation['actual_status'] ?>"
                                            data-name="">
                                            <td><strong><?= htmlspecialchars($invitation['email']) ?></strong></td>
                                            <td>
                                                <?php if ($invitation['actual_status'] === 'registered'): ?>
                                                    <span class="badge bg-success">Registered</span>
                                                <?php elseif ($invitation['actual_status'] === 'expired'): ?>
                                                    <span class="badge bg-danger">Expired</span>
                                                <?php else: ?>
                                                    <span class="badge bg-warning">Pending</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($invitation['sent_at']): ?>
                                                    <?= date('M d, Y', strtotime($invitation['sent_at'])) ?>
                                                <?php else: ?>
                                                    <span class="text-muted">Not sent</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($invitation['expires_at']): ?>
                                                    <?= date('M d, Y', strtotime($invitation['expires_at'])) ?>
                                                <?php else: ?>
                                                    <span class="text-muted">—</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($invitation['actual_status'] === 'registered' && $invitation['registered_first_name']): ?>
                                                    <?= htmlspecialchars($invitation['registered_first_name'] . ' ' . $invitation['registered_last_name']) ?>
                                                    <br><small class="text-muted"><?= htmlspecialchars($invitation['registered_email']) ?></small>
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
                            <p>No email invitations yet. Import your first batch above!</p>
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
                    <i class="fas fa-upload"></i> Upload Email List File
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form method="POST" enctype="multipart/form-data" id="uploadForm">
                    <div class="upload-area" id="uploadArea">
                        <i class="fas fa-cloud-upload-alt fa-3x text-success mb-3"></i>
                        <h5>Drag & Drop CSV or Excel file here</h5>
                        <p class="text-muted">or click to browse</p>
                        <input type="file" name="email_file" id="email_file" accept=".csv,.xlsx" hidden required>
                        <button type="button" class="btn btn-success mt-2" onclick="document.getElementById('email_file').click()">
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
                            <i class="fas fa-upload"></i> Import & Send Invitations
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
    const uploadArea = document.getElementById('uploadArea');
    const fileInput = document.getElementById('email_file');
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
    const searchInput = document.getElementById('searchEmail');
    const filterStatus = document.getElementById('filterStatus');
    const invitationRows = document.querySelectorAll('.invitation-row');
    const visibleCount = document.getElementById('visibleCount');
    
    function filterInvitations() {
        const searchTerm = searchInput.value.toLowerCase().trim();
        const statusFilter = filterStatus.value;
        let visibleRows = 0;
        
        invitationRows.forEach(row => {
            const email = row.dataset.email;
            const status = row.dataset.status;
            const name = row.dataset.name;
            
            // Check search match
            const matchesSearch = !searchTerm || 
                email.includes(searchTerm) || 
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
    }
    
    // Event listeners
    searchInput.addEventListener('input', filterInvitations);
    filterStatus.addEventListener('change', filterInvitations);
</script>

<?php include '../includes/footer.php'; ?>
