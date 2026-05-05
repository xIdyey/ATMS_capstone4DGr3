<?php
require_once __DIR__ . '/init.php';
require_once INCLUDES_PATH . '/auth.php';

requireLogin();

$pageTitle = 'Announcements';

// Admin actions: create/update/delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isAdmin()) {
    $action = $_POST['action'] ?? '';
    $csrf = $_POST['csrf_token'] ?? '';
    if (!verifyCSRFToken($csrf)) {
        redirectWithMessage('announcements.php', 'danger', 'Invalid CSRF token.');
    }

    if ($action === 'create') {
        $title = sanitizeInput($_POST['title'] ?? '');
        $content = $_POST['content'] ?? '';
        $category = $_POST['category'] ?? 'General';
        $is_pinned = isset($_POST['is_pinned']) ? 1 : 0;
        // Automatic priority: urgent if pinned, normal otherwise
        $priority = $is_pinned ? 'urgent' : 'normal';

        if (!$title || !$content) {
            redirectWithMessage('announcements.php', 'danger', 'Title and content are required.');
        }

        $sql = "INSERT INTO announcements (title, content, category, priority, is_pinned, created_by, published_at, status) VALUES (?, ?, ?, ?, ?, ?, NOW(), 'published')";
        $types = 'ssssii';
        $params = [$title, $content, $category, $priority, $is_pinned, getUserId()];
        executeQuery($conn, $sql, $types, $params);
        redirectWithMessage('announcements.php', 'success', 'Announcement published.');
    } elseif ($action === 'update') {
        $id = (int)($_POST['id'] ?? 0);
        $title = sanitizeInput($_POST['title'] ?? '');
        $content = $_POST['content'] ?? '';
        $category = $_POST['category'] ?? 'General';
        $is_pinned = isset($_POST['is_pinned']) ? 1 : 0;
        // Automatic priority: urgent if pinned, normal otherwise
        $priority = $is_pinned ? 'urgent' : 'normal';

        if ($id <= 0) {
            redirectWithMessage('announcements.php', 'danger', 'Invalid announcement.');
        }

        $sql = "UPDATE announcements SET title = ?, content = ?, category = ?, priority = ?, is_pinned = ? WHERE id = ?";
        executeQuery($conn, $sql, 'ssssii', [$title, $content, $category, $priority, $is_pinned, $id]);
        redirectWithMessage('announcements.php', 'success', 'Announcement updated.');
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            executeQuery($conn, "DELETE FROM announcements WHERE id = ?", 'i', [$id]);
            redirectWithMessage('announcements.php', 'success', 'Announcement deleted.');
        } else {
            redirectWithMessage('announcements.php', 'danger', 'Invalid announcement.');
        }
    }
}

$csrfToken = generateCSRFToken();

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$per_page = 10;
$offset = ($page - 1) * $per_page;

// Filters
$category = $_GET['category'] ?? '';

// Build query
$where = ["a.status = 'published'", "(a.expires_at IS NULL OR a.expires_at > NOW())"];
$params = [];
$types = '';

if ($category) {
    $where[] = "a.category = ?";
    $params[] = $category;
    $types .= 's';
}

$where_clause = implode(' AND ', $where);

// Get total count
$count_sql = "SELECT COUNT(*) as count FROM announcements a WHERE $where_clause";
$total = fetchOne($conn, $count_sql, $types, $params)['count'] ?? 0;
$total_pages = ceil($total / $per_page);

// Get announcements
$sql = "SELECT a.*, u.email as creator_email
        FROM announcements a
        LEFT JOIN users u ON a.created_by = u.id
        WHERE $where_clause
        ORDER BY a.is_pinned DESC, a.published_at DESC
        LIMIT $per_page OFFSET $offset";
$announcements = fetchAll($conn, $sql, $types, $params);

include 'includes/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <?php include 'includes/sidebar.php'; ?>
        
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2"><i class="fas fa-bullhorn text-primary"></i> Announcements</h1>
                <?php if (isAdmin()): ?>
                    <div class="btn-toolbar mb-2 mb-md-0">
                        <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#createModal">
                            <i class="fas fa-plus"></i> Create Announcement
                        </button>
                    </div>
                <?php endif; ?>
            </div>
            
            <!-- Filters -->
            <div class="card mb-4">
                <div class="card-body">
                    <form method="GET" id="filterForm">
                        <label class="form-label">Category</label>
                        <select class="form-select" name="category" onchange="this.form.submit()">
                            <option value="">All Categories</option>
                            <option value="General" <?= $category == 'General' ? 'selected' : '' ?>>General</option>
                            <option value="Academic" <?= $category == 'Academic' ? 'selected' : '' ?>>Academic</option>
                            <option value="Event" <?= $category == 'Event' ? 'selected' : '' ?>>Event</option>
                            <option value="Maintenance" <?= $category == 'Maintenance' ? 'selected' : '' ?>>Maintenance</option>
                        </select>
                    </form>
                </div>
            </div>
            
            <!-- Announcements List -->
            <?php if (empty($announcements)): ?>
                <div class="alert alert-info">
                    <i class="fas fa-info-circle"></i> No announcements at this time.
                </div>
            <?php else: ?>
                <?php foreach ($announcements as $announcement): ?>
                    <div class="card mb-3 announcement-card <?= $announcement['is_pinned'] ? 'border-primary' : '' ?>" 
                         style="cursor: pointer;" 
                         onclick="showAnnouncementModal(<?= htmlspecialchars(json_encode($announcement), ENT_QUOTES, 'UTF-8') ?>)">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-start">
                                <div class="flex-grow-1">
                                    <div class="d-flex align-items-center mb-2">
                                        <?php if ($announcement['is_pinned']): ?>
                                            <i class="fas fa-thumbtack text-primary me-2"></i>
                                        <?php endif; ?>
                                        <h5 class="card-title mb-0"><?= htmlspecialchars($announcement['title']) ?></h5>
                                    </div>
                                    
                                    <div class="mb-2">
                                        <span class="badge bg-<?= $announcement['priority'] === 'urgent' ? 'danger' : ($announcement['priority'] === 'high' ? 'warning' : ($announcement['priority'] === 'low' ? 'secondary' : 'info')) ?> me-1">
                                            <?= ucfirst($announcement['priority']) ?>
                                        </span>
                                        <span class="badge bg-light text-dark">
                                            <?= htmlspecialchars($announcement['category']) ?>
                                        </span>
                                    </div>
                                    
                                    <p class="card-text"><?= nl2br(htmlspecialchars($announcement['content'])) ?></p>
                                    
                                    <small class="text-muted">
                                        <i class="fas fa-clock"></i> 
                                        Published on <?= date('F d, Y \a\t g:i A', strtotime($announcement['published_at'])) ?>
                                        <?php if ($announcement['expires_at']): ?>
                                            | Expires: <?= date('F d, Y', strtotime($announcement['expires_at'])) ?>
                                        <?php endif; ?>
                                    </small>
                                </div>
                                
                                <?php if (isAdmin()): ?>
                                    <div class="dropdown ms-2" onclick="event.stopPropagation();">
                                        <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" 
                                                data-bs-toggle="dropdown">
                                            <i class="fas fa-ellipsis-v"></i>
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end">
                                            <li>
                                                <a class="dropdown-item" href="#" onclick='openEditModal(<?= json_encode($announcement) ?>)'>
                                                    <i class="fas fa-edit"></i> Edit
                                                </a>
                                            </li>
                                            <li>
                                                <form method="POST" onsubmit="return confirm('Delete this announcement?');">
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
                                                    <input type="hidden" name="id" value="<?= $announcement['id'] ?>">
                                                    <button type="submit" class="dropdown-item text-danger">
                                                        <i class="fas fa-trash"></i> Delete
                                                    </button>
                                                </form>
                                            </li>
                                        </ul>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
            
            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
                <nav aria-label="Announcements pagination">
                    <ul class="pagination justify-content-center">
                        <?php if ($page > 1): ?>
                            <li class="page-item">
                                <a class="page-link" href="?page=<?= $page - 1 ?>&category=<?= $category ?>">
                                    <i class="fas fa-chevron-left"></i> Previous
                                </a>
                            </li>
                        <?php endif; ?>
                        
                        <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
                            <li class="page-item <?= $i == $page ? 'active' : '' ?>">
                                <a class="page-link" href="?page=<?= $i ?>&category=<?= $category ?>">
                                    <?= $i ?>
                                </a>
                            </li>
                        <?php endfor; ?>
                        
                        <?php if ($page < $total_pages): ?>
                            <li class="page-item">
                                <a class="page-link" href="?page=<?= $page + 1 ?>&category=<?= $category ?>">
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
.announcement-card {
    transition: all 0.3s ease;
}
.announcement-card:hover {
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
    transform: translateY(-2px);
    background-color: #f0fdf4;
}
.announcement-card.border-primary {
    border-width: 2px;
}
</style>

<!-- View Announcement Modal -->
<div class="modal fade" id="viewAnnouncementModal" tabindex="-1" aria-labelledby="viewAnnouncementModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <div class="w-100">
                    <div class="d-flex justify-content-between align-items-start">
                        <div class="flex-grow-1">
                            <div class="d-flex align-items-center">
                                <span id="viewPinnedIcon" class="d-none">
                                    <i class="fas fa-thumbtack text-primary me-2"></i>
                                </span>
                                <h5 class="modal-title mb-0" id="viewAnnouncementModalLabel"></h5>
                            </div>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="mt-2">
                        <span id="viewAnnouncementPriority" class="badge"></span>
                        <span id="viewAnnouncementCategory" class="badge bg-light text-dark ms-2"></span>
                    </div>
                </div>
            </div>
            <div class="modal-body">
                <div id="viewAnnouncementContent" style="white-space: pre-wrap;"></div>
                <hr>
                <div class="d-flex justify-content-between align-items-center">
                    <small class="text-muted">
                        <i class="fas fa-clock"></i> Published on <span id="viewAnnouncementDate"></span>
                    </small>
                    <small class="text-muted" id="viewAnnouncementExpires"></small>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
function showAnnouncementModal(announcement) {
    // Set title
    document.getElementById('viewAnnouncementModalLabel').textContent = announcement.title;
    
    // Show/hide pinned icon
    const pinnedIcon = document.getElementById('viewPinnedIcon');
    if (announcement.is_pinned == 1) {
        pinnedIcon.classList.remove('d-none');
    } else {
        pinnedIcon.classList.add('d-none');
    }
    
    // Set priority badge
    const priorityBadge = document.getElementById('viewAnnouncementPriority');
    priorityBadge.textContent = announcement.priority.charAt(0).toUpperCase() + announcement.priority.slice(1);
    
    let priorityClass = 'bg-info';
    if (announcement.priority === 'urgent') priorityClass = 'bg-danger';
    else if (announcement.priority === 'high') priorityClass = 'bg-warning';
    else if (announcement.priority === 'low') priorityClass = 'bg-secondary';
    
    priorityBadge.className = 'badge ' + priorityClass;
    
    // Set category
    document.getElementById('viewAnnouncementCategory').textContent = announcement.category;
    
    // Set content
    document.getElementById('viewAnnouncementContent').textContent = announcement.content;
    
    // Set published date
    const date = new Date(announcement.published_at);
    const options = { year: 'numeric', month: 'long', day: 'numeric', hour: '2-digit', minute: '2-digit' };
    document.getElementById('viewAnnouncementDate').textContent = date.toLocaleDateString('en-US', options);
    
    // Set expires date
    const expiresEl = document.getElementById('viewAnnouncementExpires');
    if (announcement.expires_at) {
        const expiresDate = new Date(announcement.expires_at);
        expiresEl.innerHTML = '<i class="fas fa-calendar-times"></i> Expires: ' + 
            expiresDate.toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: 'numeric' });
    } else {
        expiresEl.textContent = '';
    }
    
    // Show modal
    const modal = new bootstrap.Modal(document.getElementById('viewAnnouncementModal'));
    modal.show();
}
</script>

<?php if (isAdmin()): ?>
<!-- Create Announcement Modal -->
<div class="modal fade" id="createModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="action" value="create">
                <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-bullhorn"></i> Create Announcement</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label">Title *</label>
                            <input type="text" class="form-control" name="title" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Category</label>
                            <select class="form-select" name="category">
                                <option>General</option>
                                <option>Academic</option>
                                <option>Event</option>
                                <option>Maintenance</option>
                            </select>
                        </div>
                        <div class="col-md-12">
                            <label class="form-label">Content *</label>
                            <textarea class="form-control" name="content" rows="6" required></textarea>
                        </div>
                        <div class="col-md-12">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="is_pinned" id="createPinned">
                                <label class="form-check-label" for="createPinned">
                                    <i class="fas fa-thumbtack"></i> Pin announcement (will be marked as urgent)
                                </label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-check"></i> Publish</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Announcement Modal -->
<div class="modal fade" id="editModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
                <input type="hidden" name="id" id="edit_id">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-edit"></i> Edit Announcement</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label">Title *</label>
                            <input type="text" class="form-control" name="title" id="edit_title" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Category</label>
                            <select class="form-select" name="category" id="edit_category">
                                <option>General</option>
                                <option>Academic</option>
                                <option>Event</option>
                                <option>Maintenance</option>
                            </select>
                        </div>
                        <div class="col-md-12">
                            <label class="form-label">Content *</label>
                            <textarea class="form-control" name="content" id="edit_content" rows="6" required></textarea>
                        </div>
                        <div class="col-md-12">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="is_pinned" id="edit_pinned">
                                <label class="form-check-label" for="edit_pinned">
                                    <i class="fas fa-thumbtack"></i> Pin announcement (will be marked as urgent)
                                </label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function openEditModal(a){
    const modal = new bootstrap.Modal(document.getElementById('editModal'));
    document.getElementById('edit_id').value = a.id;
    document.getElementById('edit_title').value = a.title;
    document.getElementById('edit_category').value = a.category;
    document.getElementById('edit_content').value = a.content;
    document.getElementById('edit_pinned').checked = a.is_pinned == 1;
    modal.show();
}
</script>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>
