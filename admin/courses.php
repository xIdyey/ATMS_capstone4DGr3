<?php
require_once __DIR__ . '/../init.php';
require_once INCLUDES_PATH . '/auth.php';

requireAdmin();

$pageTitle = 'Course Management';
$error = '';
$success = '';

// Handle course actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'add') {
        $name = cleanInput($_POST['name'] ?? '');
        $code = cleanInput($_POST['code'] ?? '');
        $description = cleanInput($_POST['description'] ?? '');
        $department = cleanInput($_POST['department'] ?? '');
        
        if (empty($name) || empty($code)) {
            $error = 'Course name and code are required.';
        } else {
            // Check if code already exists
            $existing = fetchOne($conn, "SELECT id FROM courses WHERE code = ?", "s", [$code]);
            if ($existing) {
                $error = 'Course code already exists.';
            } else {
                $sql = "INSERT INTO courses (name, code, description, department) VALUES (?, ?, ?, ?)";
                $result = executeQuery($conn, $sql, "ssss", [$name, $code, $description, $department]);
                
                if ($result) {
                    logActivity($conn, getUserId(), 'create_course', "Created course: $name");
                    $success = 'Course added successfully!';
                } else {
                    $error = 'Failed to add course.';
                }
            }
        }
    } elseif ($action === 'edit') {
        $course_id = $_POST['course_id'] ?? 0;
        $name = cleanInput($_POST['name'] ?? '');
        $code = cleanInput($_POST['code'] ?? '');
        $description = cleanInput($_POST['description'] ?? '');
        $department = cleanInput($_POST['department'] ?? '');
        
        if (empty($name) || empty($code)) {
            $error = 'Course name and code are required.';
        } else {
            // Check if code already exists for other courses
            $existing = fetchOne($conn, "SELECT id FROM courses WHERE code = ? AND id != ?", "si", [$code, $course_id]);
            if ($existing) {
                $error = 'Course code already exists.';
            } else {
                $sql = "UPDATE courses SET name = ?, code = ?, description = ?, department = ? WHERE id = ?";
                $result = executeQuery($conn, $sql, "ssssi", [$name, $code, $description, $department, $course_id]);
                
                if ($result) {
                    logActivity($conn, getUserId(), 'update_course', "Updated course: $name");
                    $success = 'Course updated successfully!';
                } else {
                    $error = 'Failed to update course.';
                }
            }
        }
    } elseif ($action === 'delete') {
        $course_id = $_POST['course_id'] ?? 0;
        
        // Check if any alumni are associated with this course
        $count = fetchOne($conn, "SELECT COUNT(*) as count FROM alumni_profiles WHERE course_id = ?", "i", [$course_id])['count'];
        
        if ($count > 0) {
            $error = "Cannot delete course. $count alumni are associated with this course.";
        } else {
            $result = executeQuery($conn, "DELETE FROM courses WHERE id = ?", "i", [$course_id]);
            if ($result) {
                logActivity($conn, getUserId(), 'delete_course', "Deleted course ID: $course_id");
                $success = 'Course deleted successfully!';
            } else {
                $error = 'Failed to delete course.';
            }
        }
    }
}

// Get all courses with alumni count
$sql = "SELECT c.*, 
               COUNT(ap.id) as alumni_count
        FROM courses c
        LEFT JOIN alumni_profiles ap ON c.id = ap.course_id
        GROUP BY c.id
        ORDER BY c.name ASC";
$courses = fetchAll($conn, $sql);

include '../includes/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <?php include '../includes/sidebar.php'; ?>
        
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2"><i class="fas fa-book text-primary"></i> Course Management</h1>
                <div class="btn-toolbar mb-2 mb-md-0">
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addCourseModal">
                        <i class="fas fa-plus"></i> Add Course
                    </button>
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
            
            <!-- Statistics -->
            <div class="row mb-4">
                <div class="col-md-4">
                    <div class="card text-white" style="background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%); box-shadow: 0 4px 15px rgba(34, 197, 94, 0.3);">
                        <div class="card-body">
                            <h6 class="card-title">Total Courses</h6>
                            <h2 class="display-6"><?= count($courses) ?></h2>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card text-white" style="background: linear-gradient(135deg, #16a34a 0%, #15803d 100%); box-shadow: 0 4px 15px rgba(22, 163, 74, 0.3);">
                        <div class="card-body">
                            <h6 class="card-title">Active Programs</h6>
                            <h2 class="display-6"><?= count(array_filter($courses, fn($c) => $c['alumni_count'] > 0)) ?></h2>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card" style="background: linear-gradient(135deg, #fde047 0%, #facc15 100%); box-shadow: 0 4px 15px rgba(253, 224, 71, 0.3);">
                        <div class="card-body">
                            <h6 class="card-title" style="color: #333;">Total Alumni</h6>
                            <h2 class="display-6" style="color: #333;"><?= array_sum(array_column($courses, 'alumni_count')) ?></h2>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Courses Table -->
            <div class="card">
                <div class="card-header bg-white">
                    <h6 class="mb-0">All Courses (<?= count($courses) ?>)</h6>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Code</th>
                                    <th>Name</th>
                                    <th>Department</th>
                                    <th>Description</th>
                                    <th>Alumni Count</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($courses)): ?>
                                    <tr>
                                        <td colspan="6" class="text-center py-4">
                                            <i class="fas fa-inbox fa-3x text-muted mb-3 d-block"></i>
                                            <p class="text-muted">No courses found. Add your first course!</p>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($courses as $course): ?>
                                        <tr>
                                            <td><strong><?= htmlspecialchars($course['code']) ?></strong></td>
                                            <td><?= htmlspecialchars($course['name']) ?></td>
                                            <td><?= htmlspecialchars($course['department'] ?: '-') ?></td>
                                            <td><?= htmlspecialchars(substr($course['description'] ?: 'No description', 0, 50)) ?><?= strlen($course['description']) > 50 ? '...' : '' ?></td>
                                            <td>
                                                <span class="badge bg-primary"><?= $course['alumni_count'] ?> Alumni</span>
                                            </td>
                                            <td>
                                                <button class="btn btn-sm btn-outline-primary" 
                                                        onclick='editCourse(<?= $course['id'] ?>, <?= json_encode($course['name'] ?? '') ?>, <?= json_encode($course['code'] ?? '') ?>, <?= json_encode($course['description'] ?? '') ?>, <?= json_encode($course['department'] ?? '') ?>)'>
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <?php if ($course['alumni_count'] == 0): ?>
                                                    <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this course?');">
                                                        <input type="hidden" name="action" value="delete">
                                                        <input type="hidden" name="course_id" value="<?= $course['id'] ?>">
                                                        <button type="submit" class="btn btn-sm btn-outline-danger">
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                    </form>
                                                <?php else: ?>
                                                    <button class="btn btn-sm btn-outline-secondary" disabled title="Cannot delete course with alumni">
                                                        <i class="fas fa-lock"></i>
                                                    </button>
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

<!-- Add Course Modal -->
<div class="modal fade" id="addCourseModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="action" value="add">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-plus-circle"></i> Add New Course</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="name" class="form-label">Course Name *</label>
                        <input type="text" class="form-control" name="name" required placeholder="e.g., Bachelor of Science in Computer Science">
                    </div>
                    <div class="mb-3">
                        <label for="code" class="form-label">Course Code *</label>
                        <input type="text" class="form-control" name="code" required placeholder="e.g., BSCS">
                    </div>
                    <div class="mb-3">
                        <label for="department" class="form-label">Department</label>
                        <input type="text" class="form-control" name="department" placeholder="e.g., College of Computer Studies">
                    </div>
                    <div class="mb-3">
                        <label for="description" class="form-label">Description</label>
                        <textarea class="form-control" name="description" rows="3" placeholder="Brief description of the course"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Add Course</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Course Modal -->
<div class="modal fade" id="editCourseModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="course_id" id="edit_course_id">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-edit"></i> Edit Course</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="edit_name" class="form-label">Course Name *</label>
                        <input type="text" class="form-control" name="name" id="edit_name" required>
                    </div>
                    <div class="mb-3">
                        <label for="edit_code" class="form-label">Course Code *</label>
                        <input type="text" class="form-control" name="code" id="edit_code" required>
                    </div>
                    <div class="mb-3">
                        <label for="edit_department" class="form-label">Department</label>
                        <input type="text" class="form-control" name="department" id="edit_department">
                    </div>
                    <div class="mb-3">
                        <label for="edit_description" class="form-label">Description</label>
                        <textarea class="form-control" name="description" id="edit_description" rows="3"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Update Course</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function editCourse(id, name, code, description, department) {
    document.getElementById('edit_course_id').value = id;
    document.getElementById('edit_name').value = name;
    document.getElementById('edit_code').value = code;
    document.getElementById('edit_description').value = description;
    document.getElementById('edit_department').value = department;
    new bootstrap.Modal(document.getElementById('editCourseModal')).show();
}
</script>

<?php include '../includes/footer.php'; ?>
