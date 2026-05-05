<?php
require_once __DIR__ . '/../init.php';
require_once INCLUDES_PATH . '/auth.php';

requireAdmin();

$pageTitle = 'Alumni Directory';

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$per_page = 15;
$offset = ($page - 1) * $per_page;

// Filters
$search = $_GET['search'] ?? '';
$batch = $_GET['batch'] ?? '';
$course = $_GET['course'] ?? '';

// Build query
$where = ["u.status = 'active'"];
$params = [];
$types = '';

if ($search) {
    $where[] = "(CONCAT(ap.first_name, ' ', ap.last_name) LIKE ? OR ap.current_company LIKE ?)";
    $search_param = "%$search%";
    $params[] = $search_param;
    $params[] = $search_param;
    $types .= 'ss';
}

if ($batch) {
    $where[] = "ap.batch_year = ?";
    $params[] = $batch;
    $types .= 'i';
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

// Get alumni
$sql = "SELECT ap.id, ap.user_id, ap.first_name, ap.last_name, ap.middle_name, ap.photo, 
               ap.batch_year, ap.course_id, ap.current_position, ap.current_company, 
               ap.is_employed, ap.city, ap.country, 
               c.name as course_name, c.code as course_code, c.department, u.email 
        FROM alumni_profiles ap 
        JOIN courses c ON ap.course_id = c.id 
        JOIN users u ON ap.user_id = u.id 
        WHERE $where_clause 
        ORDER BY ap.last_name, ap.first_name 
        LIMIT $per_page OFFSET $offset";
$alumni = fetchAll($conn, $sql, $types, $params);

// Get filter options
$courses = fetchAll($conn, "SELECT id, name, code FROM courses WHERE status = 'active' ORDER BY name");
$batches = fetchAll($conn, "SELECT DISTINCT batch_year FROM alumni_profiles ORDER BY batch_year DESC");

include '../includes/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <?php include '../includes/sidebar.php'; ?>
        
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2"><i class="fas fa-user-graduate text-primary"></i> Alumni Directory</h1>
                <div class="btn-toolbar mb-2 mb-md-0">
                    <?php if (isAdmin()): ?>
                        <a href="export.php" class="btn btn-sm btn-outline-secondary">
                            <i class="fas fa-file-export"></i> Export
                        </a>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Search and Filters -->
            <div class="card mb-4">
                <div class="card-body">
                    <form method="GET" id="filterForm" class="row g-3">
                        <div class="col-md-5">
                            <label class="form-label">Search</label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="fas fa-search"></i></span>
                                <input type="text" class="form-control" name="search" id="searchInput" placeholder="Name or company..." value="<?= htmlspecialchars($search) ?>">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Batch Year</label>
                            <select class="form-select" name="batch" onchange="this.form.submit()">
                                <option value="">All Batches</option>
                                <?php foreach ($batches as $b): ?>
                                    <option value="<?= $b['batch_year'] ?>" <?= $batch == $b['batch_year'] ? 'selected' : '' ?>>
                                        <?= $b['batch_year'] ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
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
                    Showing <?= $total > 0 ? (($page - 1) * $per_page + 1) : 0 ?> to <?= min($page * $per_page, $total) ?> of <?= $total ?> alumni
                </p>
                <?php if ($search || $batch || $course): ?>
                    <a href="index.php" class="btn btn-sm btn-outline-secondary">
                        <i class="fas fa-times"></i> Clear Filters
                    </a>
                <?php endif; ?>
            </div>
            
            <!-- Alumni Cards -->
            <?php if (empty($alumni)): ?>
                <div class="alert alert-info">
                    <i class="fas fa-info-circle"></i> No alumni found matching your criteria.
                </div>
            <?php else: ?>
                <div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-4 mb-4">
                    <?php foreach ($alumni as $alum): ?>
                        <div class="col">
                            <div class="card h-100 alumni-card">
                                <div class="card-body">
                                    <div class="d-flex align-items-start">
                                        <div class="flex-shrink-0">
                                            <?php if ($alum['photo']): ?>
                                                <img src="<?= uploadUrl('photos/' . htmlspecialchars($alum['photo'])) ?>" 
                                                     class="rounded-circle" width="60" height="60" alt="Profile" style="object-fit: cover;">
                                            <?php else: ?>
                                                <div class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center" 
                                                     style="width: 60px; height: 60px; font-size: 24px; font-weight: bold;">
                                                    <?= strtoupper(substr($alum['first_name'], 0, 1)) ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                        <div class="flex-grow-1 ms-3">
                                            <h5 class="card-title mb-1">
                                                <a href="view.php?id=<?= $alum['id'] ?>" class="text-decoration-none">
                                                    <?= htmlspecialchars($alum['first_name'] . ' ' . $alum['last_name']) ?>
                                                </a>
                                            </h5>
                                            <p class="text-muted small mb-2">
                                                <i class="fas fa-graduation-cap"></i> 
                                                <?= htmlspecialchars($alum['course_code']) ?> • Class of <?= $alum['batch_year'] ?>
                                            </p>
                                            <?php if ($alum['is_employed'] && $alum['current_company']): ?>
                                                <p class="mb-1">
                                                    <strong class="text-primary"><?= htmlspecialchars($alum['current_position'] ?? 'Professional') ?></strong>
                                                </p>
                                                <p class="text-muted small mb-2">
                                                    <i class="fas fa-building"></i> <?= htmlspecialchars($alum['current_company']) ?>
                                                </p>
                                            <?php endif; ?>
                                            <?php if ($alum['city'] || $alum['country']): ?>
                                                <p class="text-muted small mb-0">
                                                    <i class="fas fa-map-marker-alt"></i> 
                                                    <?= htmlspecialchars(implode(', ', array_filter([$alum['city'], $alum['country']]))) ?>
                                                </p>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                                <div class="card-footer bg-light">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <span class="badge bg-info"><?= htmlspecialchars($alum['department']) ?></span>
                                        <a href="view.php?id=<?= $alum['id'] ?>" class="btn btn-sm btn-outline-primary">
                                            View Profile <i class="fas fa-arrow-right"></i>
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            
            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
                <nav aria-label="Alumni pagination">
                    <ul class="pagination justify-content-center">
                        <?php if ($page > 1): ?>
                            <li class="page-item">
                                <a class="page-link" href="?page=<?= $page - 1 ?>&search=<?= urlencode($search) ?>&batch=<?= $batch ?>&course=<?= $course ?>">
                                    <i class="fas fa-chevron-left"></i> Previous
                                </a>
                            </li>
                        <?php endif; ?>
                        
                        <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
                            <li class="page-item <?= $i == $page ? 'active' : '' ?>">
                                <a class="page-link" href="?page=<?= $i ?>&search=<?= urlencode($search) ?>&batch=<?= $batch ?>&course=<?= $course ?>">
                                    <?= $i ?>
                                </a>
                            </li>
                        <?php endfor; ?>
                        
                        <?php if ($page < $total_pages): ?>
                            <li class="page-item">
                                <a class="page-link" href="?page=<?= $page + 1 ?>&search=<?= urlencode($search) ?>&batch=<?= $batch ?>&course=<?= $course ?>">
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
.alumni-card {
    transition: all 0.3s ease;
}
.alumni-card:hover {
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

<?php include '../includes/footer.php'; ?>
