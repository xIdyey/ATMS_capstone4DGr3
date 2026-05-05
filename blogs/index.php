<?php
require_once __DIR__ . '/../init.php';
require_once INCLUDES_PATH . '/auth.php';

// Blogs are publicly accessible - no login required

$pageTitle = 'Alumni Blogs';

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$per_page = 12;
$offset = ($page - 1) * $per_page;

// Filters
$search = $_GET['search'] ?? '';
$category = $_GET['category'] ?? '';
$sort = $_GET['sort'] ?? 'recent';

// Build query
$where = ["ab.status = 'published'"];
$params = [];
$types = '';

// Show all published blogs - no privacy filter needed as per requirement

if ($search) {
    $where[] = "(ab.title LIKE ? OR ab.content LIKE ? OR ab.excerpt LIKE ?)";
    $search_param = "%$search%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
    $types .= 'sss';
}

if ($category) {
    $where[] = "ab.category = ?";
    $params[] = $category;
    $types .= 's';
}

$where_clause = implode(' AND ', $where);

// Sort options
$order_by = match($sort) {
    'popular' => 'ab.view_count DESC, ab.published_at DESC',
    'liked' => 'ab.like_count DESC, ab.published_at DESC',
    'commented' => 'ab.comment_count DESC, ab.published_at DESC',
    default => 'ab.published_at DESC'
};

// Get total count
$count_sql = "SELECT COUNT(*) as count FROM alumni_blogs ab WHERE $where_clause";
$total = fetchOne($conn, $count_sql, $types, $params)['count'] ?? 0;
$total_pages = ceil($total / $per_page);

// Get blogs
$sql = "SELECT 
            ab.*,
            CONCAT(ap.first_name, ' ', ap.last_name) as author_name,
            ap.photo as author_photo,
            ap.current_position,
            ap.batch_year,
            c.code as course_code
        FROM alumni_blogs ab
        JOIN alumni_profiles ap ON ab.author_id = ap.id
        JOIN courses c ON ap.course_id = c.id
        WHERE $where_clause
        ORDER BY $order_by
        LIMIT $per_page OFFSET $offset";
$blogs = fetchAll($conn, $sql, $types, $params);

// Get categories for filter
$categories = ['Experience', 'Motivation', 'Career Tips', 'Life Updates', 'Achievement', 'Other'];

// Get featured blogs
$featured_blogs = fetchAll($conn, "SELECT 
            ab.*,
            CONCAT(ap.first_name, ' ', ap.last_name) as author_name,
            ap.photo as author_photo
        FROM alumni_blogs ab
        JOIN alumni_profiles ap ON ab.author_id = ap.id
        WHERE ab.is_featured = 1 AND ab.status = 'published'
        ORDER BY ab.published_at DESC
        LIMIT 3");

include '../includes/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <?php include '../includes/sidebar.php'; ?>
        
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
            <!-- Header -->
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2">
                    <i class="fas fa-pen-fancy text-primary"></i> Alumni Blogs & Experiences
                </h1>
                <div class="btn-toolbar mb-2 mb-md-0">
                    <?php if (isAlumni()): ?>
                        <a href="create.php" class="btn btn-primary">
                            <i class="fas fa-plus"></i> Share Your Story
                        </a>
                        <a href="my-posts.php" class="btn btn-outline-secondary ms-2">
                            <i class="fas fa-list"></i> My Posts
                        </a>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Featured Blogs -->
            <?php if (!empty($featured_blogs) && !$search && !$category): ?>
                <div class="mb-4">
                    <h4 class="mb-3"><i class="fas fa-star text-warning"></i> Featured Stories</h4>
                    <div class="row g-4">
                        <?php foreach ($featured_blogs as $featured): ?>
                            <div class="col-md-4">
                                <div class="card h-100 shadow-sm border-warning border-2">
                                    <?php if ($featured['featured_image']): ?>
                                        <img src="../<?= htmlspecialchars($featured['featured_image']) ?>" 
                                             class="card-img-top" style="height: 200px; object-fit: cover;" 
                                             alt="<?= htmlspecialchars($featured['title']) ?>">
                                    <?php else: ?>
                                        <div class="bg-gradient text-white d-flex align-items-center justify-content-center" 
                                             style="height: 200px; background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%);">
                                            <i class="fas fa-pen-fancy fa-4x opacity-50"></i>
                                        </div>
                                    <?php endif; ?>
                                    <div class="card-body">
                                        <span class="badge bg-warning text-dark mb-2">Featured</span>
                                        <h5 class="card-title">
                                            <a href="view.php?slug=<?= htmlspecialchars($featured['slug']) ?>" class="text-decoration-none">
                                                <?= htmlspecialchars($featured['title']) ?>
                                            </a>
                                        </h5>
                                        <p class="card-text text-muted small">
                                            <?= htmlspecialchars(substr($featured['excerpt'] ?? $featured['content'], 0, 100)) ?>...
                                        </p>
                                    </div>
                                    <div class="card-footer bg-light">
                                        <div class="d-flex align-items-center justify-content-between">
                                            <small class="text-muted">
                                                <i class="fas fa-user-circle"></i> <?= htmlspecialchars($featured['author_name']) ?>
                                            </small>
                                            <small class="text-muted">
                                                <i class="fas fa-eye"></i> <?= number_format($featured['view_count']) ?>
                                            </small>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Search and Filters -->
            <div class="card mb-4">
                <div class="card-body">
                    <form method="GET" id="filterForm" class="row g-3">
                        <div class="col-md-5">
                            <label class="form-label">Search</label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="fas fa-search"></i></span>
                                <input type="text" class="form-control" name="search" id="searchInput"
                                       placeholder="Search blogs..." value="<?= htmlspecialchars($search) ?>">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Category</label>
                            <select class="form-select" name="category" onchange="this.form.submit()">
                                <option value="">All Categories</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= $cat ?>" <?= $category == $cat ? 'selected' : '' ?>>
                                        <?= $cat ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Sort By</label>
                            <select class="form-select" name="sort" onchange="this.form.submit()">
                                <option value="recent" <?= $sort == 'recent' ? 'selected' : '' ?>>Most Recent</option>
                                <option value="popular" <?= $sort == 'popular' ? 'selected' : '' ?>>Most Viewed</option>
                                <option value="liked" <?= $sort == 'liked' ? 'selected' : '' ?>>Most Liked</option>
                                <option value="commented" <?= $sort == 'commented' ? 'selected' : '' ?>>Most Discussed</option>
                            </select>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Results Summary -->
            <div class="d-flex justify-content-between align-items-center mb-3">
                <p class="text-muted mb-0">
                    Showing <?= $total > 0 ? (($page - 1) * $per_page + 1) : 0 ?> to <?= min($page * $per_page, $total) ?> of <?= $total ?> blogs
                </p>
                <?php if ($search || $category): ?>
                    <a href="index.php" class="btn btn-sm btn-outline-secondary">
                        <i class="fas fa-times"></i> Clear Filters
                    </a>
                <?php endif; ?>
            </div>

            <!-- Blog Grid -->
            <?php if (empty($blogs)): ?>
                <div class="alert alert-info">
                    <i class="fas fa-info-circle"></i> No blogs found. 
                    <?php if (isAlumni()): ?>
                        <a href="create.php">Be the first to share your story!</a>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-4 mb-4">
                    <?php foreach ($blogs as $blog): ?>
                        <div class="col">
                            <div class="card h-100 blog-card shadow-sm">
                                <?php if ($blog['featured_image']): ?>
                                    <img src="../<?= htmlspecialchars($blog['featured_image']) ?>" 
                                         class="card-img-top" style="height: 200px; object-fit: cover;" 
                                         alt="<?= htmlspecialchars($blog['title']) ?>">
                                <?php else: ?>
                                    <div class="bg-gradient text-white d-flex align-items-center justify-content-center" 
                                         style="height: 200px; background: linear-gradient(135deg, #a7f3d0 0%, #6ee7b7 100%);">
                                        <i class="fas fa-file-alt fa-3x" style="color: #16a34a; opacity: 0.7;"></i>
                                    </div>
                                <?php endif; ?>
                                <div class="card-body">
                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                        <span class="badge bg-primary"><?= htmlspecialchars($blog['category']) ?></span>
                                        <?php if (!$blog['is_public']): ?>
                                            <span class="badge bg-secondary">
                                                <i class="fas fa-lock"></i> Alumni Only
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <h5 class="card-title">
                                        <a href="view.php?slug=<?= htmlspecialchars($blog['slug']) ?>" class="text-decoration-none">
                                            <?= htmlspecialchars($blog['title']) ?>
                                        </a>
                                    </h5>
                                    <p class="card-text text-muted small mb-3">
                                        <?= htmlspecialchars(substr($blog['excerpt'] ?? $blog['content'], 0, 120)) ?>...
                                    </p>
                                    
                                    <!-- Author Info -->
                                    <div class="d-flex align-items-center mb-3">
                                        <?php if ($blog['author_photo']): ?>
                                            <img src="<?= uploadUrl('photos/' . htmlspecialchars($blog['author_photo'])) ?>" 
                                                 class="rounded-circle me-2" width="30" height="30" 
                                                 style="object-fit: cover;" alt="Author">
                                        <?php else: ?>
                                            <div class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center me-2" 
                                                 style="width: 30px; height: 30px; font-size: 14px;">
                                                <?= strtoupper(substr($blog['author_name'], 0, 1)) ?>
                                            </div>
                                        <?php endif; ?>
                                        <div>
                                            <div class="small fw-bold"><?= htmlspecialchars($blog['author_name']) ?></div>
                                            <div class="text-muted" style="font-size: 0.75rem;">
                                                <?= htmlspecialchars($blog['current_position'] ?? 'Alumni') ?> • Class of <?= $blog['batch_year'] ?>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Engagement Stats -->
                                    <div class="d-flex justify-content-between text-muted small">
                                        <span><i class="fas fa-eye"></i> <?= number_format($blog['view_count']) ?></span>
                                        <span><i class="fas fa-heart"></i> <?= number_format($blog['like_count']) ?></span>
                                        <span><i class="fas fa-comment"></i> <?= number_format($blog['comment_count']) ?></span>
                                        <span><i class="fas fa-calendar"></i> <?= date('M d, Y', strtotime($blog['published_at'])) ?></span>
                                    </div>
                                </div>
                                <div class="card-footer bg-light">
                                    <a href="view.php?slug=<?= htmlspecialchars($blog['slug']) ?>" 
                                       class="btn btn-sm btn-outline-primary w-100">
                                        Read More <i class="fas fa-arrow-right"></i>
                                    </a>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
                <nav aria-label="Blog pagination">
                    <ul class="pagination justify-content-center">
                        <?php if ($page > 1): ?>
                            <li class="page-item">
                                <a class="page-link" href="?page=<?= $page - 1 ?>&search=<?= urlencode($search) ?>&category=<?= urlencode($category) ?>&sort=<?= $sort ?>">
                                    <i class="fas fa-chevron-left"></i> Previous
                                </a>
                            </li>
                        <?php endif; ?>
                        
                        <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
                            <li class="page-item <?= $i == $page ? 'active' : '' ?>">
                                <a class="page-link" href="?page=<?= $i ?>&search=<?= urlencode($search) ?>&category=<?= urlencode($category) ?>&sort=<?= $sort ?>">
                                    <?= $i ?>
                                </a>
                            </li>
                        <?php endfor; ?>
                        
                        <?php if ($page < $total_pages): ?>
                            <li class="page-item">
                                <a class="page-link" href="?page=<?= $page + 1 ?>&search=<?= urlencode($search) ?>&category=<?= urlencode($category) ?>&sort=<?= $sort ?>">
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
.blog-card {
    transition: all 0.3s ease;
    border: 1px solid rgba(0,0,0,0.125);
}
.blog-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 12px 24px rgba(0,0,0,0.15) !important;
    border-color: #22c55e;
}
.card-title a {
    color: #1a202c;
}
.card-title a:hover {
    color: #16a34a;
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
