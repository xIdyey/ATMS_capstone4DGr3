<?php
require_once __DIR__ . '/../init.php';
require_once INCLUDES_PATH . '/auth.php';

requireAdmin();

$pageTitle = 'User Management';
$error = '';
$success = '';

// Handle user actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    $user_id = $_POST['user_id'] ?? 0;
    
    if ($action == 'activate' && $user_id) {
        // Clear suspension details when activating
        $result = executeQuery($conn, 
            "UPDATE users SET status = 'active', suspension_reason = NULL, suspended_by = NULL, suspended_at = NULL WHERE id = ?", 
            "i", 
            [$user_id]
        );
        if ($result) {
            logActivity($conn, getUserId(), 'activate_user', "Activated user ID: $user_id");
            $success = 'User activated successfully!';
        }
    } elseif ($action == 'delete' && $user_id) {
        $result = executeQuery($conn, "DELETE FROM users WHERE id = ? AND id != ?", "ii", [$user_id, getUserId()]);
        if ($result) {
            logActivity($conn, getUserId(), 'delete_user', "Deleted user ID: $user_id");
            $success = 'User deleted successfully!';
        }
    }
}

// Filters
$status_filter = $_GET['status'] ?? '';
$role_filter = $_GET['role'] ?? '';
$search = $_GET['search'] ?? '';

// Build query
$where = [];
$params = [];
$types = '';

if ($status_filter) {
    $where[] = "u.status = ?";
    $params[] = $status_filter;
    $types .= 's';
}

if ($role_filter) {
    $where[] = "u.role = ?";
    $params[] = $role_filter;
    $types .= 's';
}

if ($search) {
    $where[] = "(u.email LIKE ? OR ap.first_name LIKE ? OR ap.last_name LIKE ?)";
    $search_param = "%$search%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
    $types .= 'sss';
}

$where_clause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

// Get users
$sql = "SELECT u.*, 
               ap.first_name, ap.middle_name, ap.last_name, ap.batch_year, ap.section, ap.student_id, 
               ap.graduation_proof, ap.current_position, ap.monthly_income,
               c.name as course_name
        FROM users u
        LEFT JOIN alumni_profiles ap ON u.id = ap.user_id
        LEFT JOIN courses c ON ap.course_id = c.id
        $where_clause
        ORDER BY u.id ASC";
$users = fetchAll($conn, $sql, $types, $params);

// Get statistics
$stats = [];
$stats['total'] = fetchOne($conn, "SELECT COUNT(*) as count FROM users")['count'];
$stats['active'] = fetchOne($conn, "SELECT COUNT(*) as count FROM users WHERE status = 'active'")['count'];

include '../includes/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <?php include '../includes/sidebar.php'; ?>
        
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2"><i class="fas fa-users-cog text-primary"></i> User Management</h1>
            </div>
            
            <?php if ($success): ?>
                <div class="alert alert-success alert-dismissible fade show">
                    <i class="fas fa-check-circle"></i> <?= htmlspecialchars($success) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <!-- Statistics Cards -->
            <div class="row mb-4">
                <div class="col-md-6">
                    <div class="card text-white" style="background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%); box-shadow: 0 4px 15px rgba(34, 197, 94, 0.3);">
                        <div class="card-body">
                            <h6 class="card-title">Total Users</h6>
                            <h2 class="display-6"><?= $stats['total'] ?></h2>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card text-white" style="background: linear-gradient(135deg, #16a34a 0%, #15803d 100%); box-shadow: 0 4px 15px rgba(22, 163, 74, 0.3);">
                        <div class="card-body">
                            <h6 class="card-title">Active</h6>
                            <h2 class="display-6"><?= $stats['active'] ?></h2>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Filters -->
            <div class="card mb-4">
                <div class="card-body">
                    <form method="GET" class="row g-3" id="filterForm">
                        <div class="col-md-4">
                            <label class="form-label">Search</label>
                            <input type="text" class="form-control" name="search" id="searchInput"
                                   placeholder="Email or name..." value="<?= htmlspecialchars($search) ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Status</label>
                            <select class="form-select" name="status" onchange="this.form.submit()">
                                <option value="">All Status</option>
                                <option value="active" <?= $status_filter == 'active' ? 'selected' : '' ?>>Active</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Role</label>
                            <select class="form-select" name="role" onchange="this.form.submit()">
                                <option value="">All Roles</option>
                                <option value="admin" <?= $role_filter == 'admin' ? 'selected' : '' ?>>Admin</option>
                                <option value="alumni" <?= $role_filter == 'alumni' ? 'selected' : '' ?>>Alumni</option>
                            </select>
                        </div>
                    </form>
                </div>
            </div>
            
            <!-- Users Table -->
            <div class="card">
                <div class="card-header bg-white">
                    <h6 class="mb-0">All Users (<?= count($users) ?>)</h6>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>User</th>
                                    <th>Role</th>
                                    <th>Status</th>
                                    <th>Registered</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($users)): ?>
                                    <tr>
                                        <td colspan="5" class="text-center text-muted py-4">No users found</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($users as $user): ?>
                                        <tr>
                                            <td>
                                                <?php if ($user['first_name']): ?>
                                                    <div class="fw-bold"><?= htmlspecialchars($user['first_name'] . ' ' . $user['last_name']) ?></div>
                                                <?php endif; ?>
                                                <small class="text-muted"><?= htmlspecialchars($user['email']) ?></small>
                                                <?php if ($user['student_id']): ?>
                                                    <br><small class="badge bg-light text-dark"><?= htmlspecialchars($user['student_id']) ?></small>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge bg-<?= $user['role'] == 'admin' ? 'danger' : ($user['role'] == 'alumni' ? 'primary' : 'secondary') ?>">
                                                    <?= ucfirst($user['role']) ?>
                                                </span>
                                            </td>
                                            <td>
                                                <span class="badge bg-<?= $user['status'] == 'active' ? 'success' : ($user['status'] == 'pending' ? 'warning' : 'danger') ?>">
                                                    <?= ucfirst($user['status']) ?>
                                                </span>
                                            </td>
                                            <td>
                                                <small><?= date('M d, Y', strtotime($user['created_at'])) ?></small>
                                            </td>
                                            <td>
                                                <?php if ($user['id'] != getUserId()): ?>
                                                    <div class="dropdown">
                                                        <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" 
                                                                data-bs-toggle="dropdown">
                                                            Actions
                                                        </button>
                                                        <ul class="dropdown-menu">
                                                            <?php if ($user['role'] == 'alumni'): ?>
                                                                <li>
                                                                    <button type="button" class="dropdown-item text-primary" 
                                                                            data-bs-toggle="modal" data-bs-target="#viewUserModal<?= $user['id'] ?>">
                                                                        <i class="fas fa-eye"></i> View Details
                                                                    </button>
                                                                </li>
                                                            <?php endif; ?>
                                                            
                                                            <?php if ($user['status'] == 'suspended'): ?>
                                                                <li>
                                                                    <form method="POST" class="d-inline">
                                                                        <input type="hidden" name="action" value="activate">
                                                                        <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                                                                        <button type="submit" class="dropdown-item text-success">
                                                                            <i class="fas fa-check-circle"></i> Activate
                                                                        </button>
                                                                    </form>
                                                                </li>
                                                            <?php endif; ?>
                                                            <?php if ($user['role'] == 'alumni' || $user['status'] == 'suspended'): ?>
                                                                <li><hr class="dropdown-divider"></li>
                                                            <?php endif; ?>
                                                            <li>
                                                                <form method="POST" class="d-inline">
                                                                    <input type="hidden" name="action" value="delete">
                                                                    <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                                                                    <button type="submit" class="dropdown-item text-danger"
                                                                            onclick="return confirm('Delete this user permanently? This cannot be undone!')">
                                                                        <i class="fas fa-trash"></i> Delete
                                                                    </button>
                                                                </form>
                                                            </li>
                                                        </ul>
                                                    </div>
                                                <?php else: ?>
                                                    <span class="text-muted small">You</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </main>
    </div>
</div>

<!-- View User Modals -->
<?php foreach ($users as $user): ?>
    <?php if ($user['role'] == 'alumni' && $user['first_name']): ?>
        <div class="modal fade" id="viewUserModal<?= $user['id'] ?>" tabindex="-1">
            <div class="modal-dialog modal-lg">
                <div class="modal-content">
                    <div class="modal-header" style="background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%); color: white;">
                        <h5 class="modal-title"><i class="fas fa-user-graduate"></i> Alumni Details - Verification</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row">
                            <div class="col-md-12">
                                <h6 class="text-primary mb-3"><i class="fas fa-info-circle"></i> Personal Information</h6>
                                <table class="table table-borderless table-sm">
                                    <tr>
                                        <th style="width: 200px;">Full Name:</th>
                                        <td><strong><?php 
                                            $fullname = $user['first_name'];
                                            if (!empty($user['middle_name'])) {
                                                $fullname .= ' ' . $user['middle_name'];
                                            }
                                            $fullname .= ' ' . $user['last_name'];
                                            echo htmlspecialchars($fullname);
                                        ?></strong></td>
                                    </tr>
                                    <tr>
                                        <th>Student ID:</th>
                                        <td><span class="badge bg-primary"><?= htmlspecialchars($user['student_id'] ?? 'N/A') ?></span></td>
                                    </tr>
                                    <tr>
                                        <th>Email:</th>
                                        <td><?= htmlspecialchars($user['email']) ?></td>
                                    </tr>
                                    <tr>
                                        <th>Course:</th>
                                        <td><?= htmlspecialchars($user['course_name'] ?? 'N/A') ?></td>
                                    </tr>
                                    <tr>
                                        <th>Batch Year:</th>
                                        <td><span class="badge bg-secondary"><?= htmlspecialchars($user['batch_year'] ?? 'N/A') ?></span></td>
                                    </tr>
                                    <?php if (!empty($user['section'])): ?>
                                    <tr>
                                        <th>Section:</th>
                                        <td><span class="badge bg-info"><?= htmlspecialchars($user['section']) ?></span></td>
                                    </tr>
                                    <?php endif; ?>
                                    <tr>
                                        <th>Account Status:</th>
                                        <td>
                                            <span class="badge bg-<?= $user['status'] == 'active' ? 'success' : ($user['status'] == 'pending' ? 'warning' : 'danger') ?>">
                                                <?= ucfirst($user['status']) ?>
                                            </span>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th>Registration Date:</th>
                                        <td><?= date('F d, Y', strtotime($user['created_at'])) ?></td>
                                    </tr>
                                </table>
                                
                                <?php if (!empty($user['current_position']) || !empty($user['monthly_income'])): ?>
                                <hr>
                                <h6 class="text-primary mb-3"><i class="fas fa-briefcase"></i> Employment Information</h6>
                                <table class="table table-borderless table-sm">
                                    <?php if (!empty($user['current_position'])): ?>
                                    <tr>
                                        <th style="width: 200px;">Position:</th>
                                        <td><?= htmlspecialchars($user['current_position']) ?></td>
                                    </tr>
                                    <?php endif; ?>
                                    <?php if (!empty($user['monthly_income'])): ?>
                                    <tr>
                                        <th>Monthly Income:</th>
                                        <td>₱<?= number_format($user['monthly_income'], 2) ?></td>
                                    </tr>
                                    <?php endif; ?>
                                </table>
                                <?php endif; ?>
                                
                                <hr>
                                
                                <h6 class="text-primary mb-3"><i class="fas fa-file-image"></i> Graduation Proof</h6>
                                <?php 
                                $proof_user = fetchOne($conn, "SELECT graduation_proof FROM alumni_profiles WHERE user_id = ?", "i", [$user['id']]);
                                if ($proof_user && $proof_user['graduation_proof']): 
                                ?>
                                    <div class="text-center mb-3">
                                        <?php 
                                        $proof_path = '../' . $proof_user['graduation_proof'];
                                        $proof_extension = pathinfo($proof_user['graduation_proof'], PATHINFO_EXTENSION);
                                        if (in_array(strtolower($proof_extension), ['jpg', 'jpeg', 'png'])): 
                                        ?>
                                            <img src="<?= htmlspecialchars($proof_path) ?>" 
                                                 alt="Graduation Proof" 
                                                 class="img-fluid" 
                                                 style="max-height: 500px; border: 2px solid #22c55e; border-radius: 8px;">
                                            <div class="mt-2">
                                                <a href="<?= htmlspecialchars($proof_path) ?>" target="_blank" class="btn btn-sm btn-outline-primary">
                                                    <i class="fas fa-external-link-alt"></i> Open in New Tab
                                                </a>
                                            </div>
                                        <?php elseif (strtolower($proof_extension) === 'pdf'): ?>
                                            <div class="alert alert-info">
                                                <i class="fas fa-file-pdf" style="font-size: 3rem;"></i>
                                                <p class="mt-2 mb-2"><strong>PDF Document Uploaded</strong></p>
                                                <a href="<?= htmlspecialchars($proof_path) ?>" target="_blank" class="btn btn-primary">
                                                    <i class="fas fa-download"></i> View/Download PDF
                                                </a>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php else: ?>
                                    <div class="alert alert-warning">
                                        <i class="fas fa-exclamation-triangle"></i> <strong>No graduation proof uploaded</strong>
                                        <p class="mb-0 mt-2">This user did not upload any proof of graduation during registration.</p>
                                    </div>
                                <?php endif; ?>
                                
                                <?php if ($user['status'] == 'active'): ?>
                                    <div class="alert alert-success">
                                        <strong><i class="fas fa-check-circle"></i> Verified Alumni</strong><br>
                                        This user has been verified via email and is an active member.
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
<?php endforeach; ?>

<script>
    // Auto-submit search with debounce
    let searchTimeout;
    const searchInput = document.getElementById('searchInput');
    if (searchInput) {
        searchInput.addEventListener('input', function() {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(() => {
                this.form.submit();
            }, 500);
        });
    }
</script>

<?php include '../includes/footer.php'; ?>
