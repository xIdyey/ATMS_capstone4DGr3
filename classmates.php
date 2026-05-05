<?php
require_once __DIR__ . '/init.php';
require_once INCLUDES_PATH . '/auth.php';
require_once INCLUDES_PATH . '/helpers.php';

requireLogin();

$pageTitle = 'My Batchmates';

// Only alumni can access this page
if (!isAlumni()) {
    header('Location: dashboard.php');
    exit();
}

// Get current user's batch year
$user_profile = fetchOne($conn, "SELECT batch_year, course_id FROM alumni_profiles WHERE user_id = ?", "i", [getUserId()]);

// Check if user has a profile with batch year
if (!$user_profile) {
    // User doesn't have an alumni profile - this shouldn't happen but handle gracefully
    setFlashMessage('error', 'Your profile is incomplete. Please update your profile information.');
    header('Location: profile.php');
    exit();
}

if (!isset($user_profile['batch_year']) || empty($user_profile['batch_year'])) {
    // User profile exists but no batch year set
    setFlashMessage('warning', 'Please complete your profile by adding your batch year to view your classmates.');
    header('Location: profile.php');
    exit();
}

$user_batch_year = $user_profile['batch_year'];
$user_course_id = $user_profile['course_id'];

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$per_page = 20;
$offset = ($page - 1) * $per_page;

// Filters
$search = $_GET['search'] ?? '';
$course = $_GET['course'] ?? '';

// Build query - show only classmates (same batch year) and exclude self
$where = ["ap.batch_year = ?", "u.status = 'active'", "u.id != ?"];
$params = [$user_batch_year, getUserId()];
$types = 'ii';

if ($search) {
    $where[] = "(CONCAT(ap.first_name, ' ', ap.last_name) LIKE ? OR ap.current_company LIKE ?)";
    $search_param = "%$search%";
    $params[] = $search_param;
    $params[] = $search_param;
    $types .= 'ss';
}

if ($course) {
    $where[] = "ap.course_id = ?";
    $params[] = $course;
    $types .= 'i';
}

$where_clause = implode(' AND ', $where);

// Get total count
$count_sql = "SELECT COUNT(*) as count FROM alumni_profiles ap 
              JOIN users u ON ap.user_id = u.id 
              WHERE $where_clause";
$total = fetchOne($conn, $count_sql, $types, $params)['count'] ?? 0;
$total_pages = ceil($total / $per_page);

// Get classmates
$sql = "SELECT ap.*, c.name as course_name, c.code as course_code, c.department, u.email 
        FROM alumni_profiles ap 
        JOIN courses c ON ap.course_id = c.id 
        JOIN users u ON ap.user_id = u.id 
        WHERE $where_clause 
        ORDER BY ap.last_name, ap.first_name 
        LIMIT $per_page OFFSET $offset";
$classmates = fetchAll($conn, $sql, $types, $params);

// Get filter options (courses from the same batch year)
$courses = fetchAll($conn, "SELECT DISTINCT c.id, c.name, c.code 
                            FROM courses c 
                            JOIN alumni_profiles ap ON c.id = ap.course_id 
                            WHERE ap.batch_year = ? AND c.status = 'active' 
                            ORDER BY c.name", "i", [$user_batch_year]);

include 'includes/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <?php include 'includes/sidebar.php'; ?>
        
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2"><i class="fas fa-user-friends text-primary"></i> My Batchmates</h1>
                <div class="btn-toolbar mb-2 mb-md-0">
                    <span class="badge bg-primary" style="font-size: 1rem; padding: 0.5rem 1rem;">
                        Class of <?= $user_batch_year ?>
                    </span>
                </div>
            </div>
            
            <!-- Search and Filters -->
            <div class="card mb-4">
                <div class="card-body">
                    <form method="GET" id="filterForm" class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label">Search</label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="fas fa-search"></i></span>
                                <input type="text" class="form-control" name="search" id="searchInput" placeholder="Name or company..." value="<?= htmlspecialchars($search) ?>">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Course</label>
                            <select class="form-select" name="course" onchange="this.form.submit()">
                                <option value="">All Courses</option>
                                <?php foreach ($courses as $c): ?>
                                    <option value="<?= $c['id'] ?>" <?= $course == $c['id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($c['code']) ?> - <?= htmlspecialchars($c['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </form>
                </div>
            </div>
            
            <!-- Results Summary -->
            <div class="d-flex justify-content-between align-items-center mb-3">
                <p class="text-muted mb-0">
                    Showing <?= $total > 0 ? (($page - 1) * $per_page + 1) : 0 ?> to <?= min($page * $per_page, $total) ?> of <?= $total ?> batchmates
                </p>
                <?php if ($search || $course): ?>
                    <a href="classmates.php" class="btn btn-sm btn-outline-secondary">
                        <i class="fas fa-times"></i> Clear Filters
                    </a>
                <?php endif; ?>
            </div>
            
            <!-- Classmates Cards -->
            <?php if (empty($classmates)): ?>
                <div class="alert alert-info">
                    <i class="fas fa-info-circle"></i> No batchmates found matching your criteria.
                </div>
            <?php else: ?>
                <div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-4 mb-4">
                    <?php foreach ($classmates as $classmate): ?>
                        <div class="col">
                            <div class="card h-100 classmate-card">
                                <div class="card-body">
                                    <div class="d-flex align-items-start">
                                        <div class="flex-shrink-0">
                                            <?php if ($classmate['photo']): ?>
                                                <img src="public/uploads/photos/<?= htmlspecialchars($classmate['photo']) ?>" 
                                                     class="rounded-circle" width="60" height="60" alt="Profile" style="object-fit: cover;">
                                            <?php else: ?>
                                                <div class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center" 
                                                     style="width: 60px; height: 60px; font-size: 24px; font-weight: bold;">
                                                    <?= strtoupper(substr($classmate['first_name'], 0, 1)) ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                        <div class="flex-grow-1 ms-3">
                                            <h5 class="card-title mb-1">
                                                <a href="alumni/view.php?id=<?= $classmate['id'] ?>" class="text-decoration-none">
                                                    <?= htmlspecialchars($classmate['first_name'] . ' ' . $classmate['last_name']) ?>
                                                </a>
                                            </h5>
                                            <p class="text-muted small mb-2">
                                                <i class="fas fa-graduation-cap"></i> 
                                                <?= htmlspecialchars($classmate['course_code']) ?> • Class of <?= $classmate['batch_year'] ?>
                                            </p>
                                            <?php if ($classmate['is_employed'] && $classmate['current_company']): ?>
                                                <p class="mb-1">
                                                    <strong class="text-primary"><?= htmlspecialchars($classmate['current_position'] ?? 'Professional') ?></strong>
                                                </p>
                                                <p class="text-muted small mb-2">
                                                    <i class="fas fa-building"></i> <?= htmlspecialchars($classmate['current_company']) ?>
                                                </p>
                                            <?php endif; ?>
                                            <?php if ($classmate['city'] || $classmate['country']): ?>
                                                <p class="text-muted small mb-0">
                                                    <i class="fas fa-map-marker-alt"></i> 
                                                    <?= htmlspecialchars(implode(', ', array_filter([$classmate['city'], $classmate['country']]))) ?>
                                                </p>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                                <div class="card-footer bg-light">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <span class="badge bg-info"><?= htmlspecialchars($classmate['department']) ?></span>
                                        <div>
                                            <a href="alumni/view.php?id=<?= $classmate['id'] ?>" class="btn btn-sm btn-outline-primary">
                                                View Profile <i class="fas fa-arrow-right"></i>
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            
            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
                <nav aria-label="Classmates pagination">
                    <ul class="pagination justify-content-center">
                        <?php if ($page > 1): ?>
                            <li class="page-item">
                                <a class="page-link" href="?page=<?= $page - 1 ?>&search=<?= urlencode($search) ?>&course=<?= $course ?>">
                                    <i class="fas fa-chevron-left"></i> Previous
                                </a>
                            </li>
                        <?php endif; ?>
                        
                        <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
                            <li class="page-item <?= $i == $page ? 'active' : '' ?>">
                                <a class="page-link" href="?page=<?= $i ?>&search=<?= urlencode($search) ?>&course=<?= $course ?>">
                                    <?= $i ?>
                                </a>
                            </li>
                        <?php endfor; ?>
                        
                        <?php if ($page < $total_pages): ?>
                            <li class="page-item">
                                <a class="page-link" href="?page=<?= $page + 1 ?>&search=<?= urlencode($search) ?>&course=<?= $course ?>">
                                    Next <i class="fas fa-chevron-right"></i>
                                </a>
                            </li>
                        <?php endif; ?>
                    </ul>
                </nav>
            <?php endif; ?>
        </main>
    </div>
</div>

<style>
.classmate-card {
    transition: all 0.3s ease;
}
.classmate-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 8px 16px rgba(0,0,0,0.1);
}
</style>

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

<?php include 'includes/footer.php'; ?>
