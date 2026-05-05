<?php
require_once __DIR__ . '/../init.php';
require_once INCLUDES_PATH . '/auth.php';

requireLogin();

$pageTitle = 'Events';

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$per_page = 12;
$offset = ($page - 1) * $per_page;

// Filters
$search = $_GET['search'] ?? '';
$event_type = $_GET['event_type'] ?? '';
$status = $_GET['status'] ?? 'upcoming';

// Build query
$where = ["e.status = ?"];
$params = [$status];
$types = 's';

if ($search) {
    $where[] = "(e.title LIKE ? OR e.description LIKE ? OR e.location LIKE ?)";
    $search_param = "%$search%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
    $types .= 'sss';
}

if ($event_type) {
    $where[] = "e.event_type = ?";
    $params[] = $event_type;
    $types .= 's';
}

$where_clause = implode(' AND ', $where);

// Get total count
$count_sql = "SELECT COUNT(*) as count FROM events e WHERE $where_clause";
$total = fetchOne($conn, $count_sql, $types, $params)['count'] ?? 0;
$total_pages = ceil($total / $per_page);

// Get events
$sql = "SELECT e.*, 
               (SELECT COUNT(*) FROM event_registrations WHERE event_id = e.id AND status = 'registered') as registered_count,
               (SELECT COUNT(*) FROM event_registrations WHERE event_id = e.id AND user_id = ? AND status = 'registered') as is_registered
        FROM events e
        WHERE $where_clause
        ORDER BY e.event_date ASC
        LIMIT $per_page OFFSET $offset";
$events = fetchAll($conn, $sql, "i$types", array_merge([getUserId()], $params));

include '../includes/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <?php include '../includes/sidebar.php'; ?>
        
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2"><i class="fas fa-calendar-alt text-primary"></i> Events</h1>
                <div class="btn-toolbar mb-2 mb-md-0">
                    <?php if (isAdmin()): ?>
                        <a href="create.php" class="btn btn-sm btn-primary">
                            <i class="fas fa-plus"></i> Create Event
                        </a>
                    <?php endif; ?>
                    <a href="my-registrations.php" class="btn btn-sm btn-outline-primary ms-2">
                        <i class="fas fa-list"></i> My Registrations
                    </a>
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
                                <input type="text" class="form-control" name="search" id="searchInput"
                                       placeholder="Event title, location..." value="<?= htmlspecialchars($search) ?>">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Event Type</label>
                            <select class="form-select" name="event_type" onchange="this.form.submit()">
                                <option value="">All Types</option>
                                <option value="Conference" <?= $event_type == 'Conference' ? 'selected' : '' ?>>Conference</option>
                                <option value="Workshop" <?= $event_type == 'Workshop' ? 'selected' : '' ?>>Workshop</option>
                                <option value="Seminar" <?= $event_type == 'Seminar' ? 'selected' : '' ?>>Seminar</option>
                                <option value="Reunion" <?= $event_type == 'Reunion' ? 'selected' : '' ?>>Reunion</option>
                                <option value="Networking" <?= $event_type == 'Networking' ? 'selected' : '' ?>>Networking</option>
                                <option value="Social" <?= $event_type == 'Social' ? 'selected' : '' ?>>Social</option>
                                <option value="Other" <?= $event_type == 'Other' ? 'selected' : '' ?>>Other</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Status</label>
                            <select class="form-select" name="status" onchange="this.form.submit()">
                                <option value="upcoming" <?= $status == 'upcoming' ? 'selected' : '' ?>>Upcoming</option>
                                <option value="ongoing" <?= $status == 'ongoing' ? 'selected' : '' ?>>Ongoing</option>
                                <option value="completed" <?= $status == 'completed' ? 'selected' : '' ?>>Completed</option>
                                <option value="cancelled" <?= $status == 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                            </select>
                        </div>
                    </form>
                </div>
            </div>
            
            <!-- Results Summary -->
            <div class="d-flex justify-content-between align-items-center mb-3">
                <p class="text-muted mb-0">
                    <?= $total ?> event(s) found
                </p>
                <?php if ($search || $event_type || $status != 'upcoming'): ?>
                    <a href="index.php" class="btn btn-sm btn-outline-secondary">
                        <i class="fas fa-times"></i> Clear Filters
                    </a>
                <?php endif; ?>
            </div>
            
            <!-- Event Cards -->
            <?php if (empty($events)): ?>
                <div class="alert alert-info">
                    <i class="fas fa-info-circle"></i> No events found.
                </div>
            <?php else: ?>
                <div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-4">
                    <?php foreach ($events as $event): 
                        $event_date_obj = new DateTime($event['event_date']);
                        $is_past = $event_date_obj < new DateTime();
                        $is_full = $event['capacity'] && $event['registered_count'] >= $event['capacity'];
                        $reg_deadline_passed = $event['registration_deadline'] && strtotime($event['registration_deadline']) < time();
                    ?>
                        <div class="col">
                            <div class="card h-100 event-card">
                                <?php if ($event['image']): ?>
                                    <img src="../public/uploads/events/<?= htmlspecialchars($event['image']) ?>" 
                                         class="card-img-top" alt="Event Image" style="height: 200px; object-fit: cover;">
                                <?php else: ?>
                                    <div class="card-img-top bg-primary text-white d-flex align-items-center justify-content-center" 
                                         style="height: 200px;">
                                        <i class="fas fa-calendar-alt fa-4x opacity-50"></i>
                                    </div>
                                <?php endif; ?>
                                
                                <div class="card-body">
                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                        <span class="badge bg-<?= $event['event_type'] == 'Reunion' ? 'warning' : 'info' ?>">
                                            <?= htmlspecialchars($event['event_type']) ?>
                                        </span>
                                        <?php if ($event['is_featured']): ?>
                                            <span class="badge bg-danger">Featured</span>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <h5 class="card-title">
                                        <a href="view.php?id=<?= $event['id'] ?>" class="text-decoration-none">
                                            <?= htmlspecialchars($event['title']) ?>
                                        </a>
                                    </h5>
                                    
                                    <p class="card-text text-muted small mb-2">
                                        <?= htmlspecialchars(substr(strip_tags($event['description']), 0, 100)) ?>...
                                    </p>
                                    
                                    <div class="mb-2">
                                        <small class="text-primary">
                                            <i class="fas fa-calendar"></i> 
                                            <?= $event_date_obj->format('F d, Y') ?>
                                        </small>
                                        <?php if ($event['event_time']): ?>
                                            <small class="text-muted d-block">
                                                <i class="fas fa-clock"></i> 
                                                <?= date('g:i A', strtotime($event['event_time'])) ?>
                                            </small>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <?php if ($event['location']): ?>
                                        <small class="text-muted d-block mb-2">
                                            <i class="fas fa-map-marker-alt"></i> <?= htmlspecialchars($event['location']) ?>
                                        </small>
                                    <?php endif; ?>
                                    
                                    <?php if ($event['capacity']): ?>
                                        <div class="progress mb-2" style="height: 20px;">
                                            <div class="progress-bar <?= $is_full ? 'bg-danger' : 'bg-success' ?>" 
                                                 style="width: <?= min(100, ($event['registered_count'] / $event['capacity']) * 100) ?>%">
                                                <?= $event['registered_count'] ?> / <?= $event['capacity'] ?>
                                            </div>
                                        </div>
                                    <?php else: ?>
                                        <small class="text-muted">
                                            <i class="fas fa-users"></i> <?= $event['registered_count'] ?> registered
                                        </small>
                                    <?php endif; ?>
                                </div>
                                
                                <div class="card-footer bg-light">
                                    <?php if ($event['is_registered']): ?>
                                        <button class="btn btn-success btn-sm w-100" disabled>
                                            <i class="fas fa-check-circle"></i> Registered
                                        </button>
                                    <?php elseif ($is_past || $event['status'] == 'cancelled' || $is_full || $reg_deadline_passed): ?>
                                        <button class="btn btn-secondary btn-sm w-100" disabled>
                                            <i class="fas fa-times"></i> Registration Closed
                                        </button>
                                    <?php else: ?>
                                        <a href="view.php?id=<?= $event['id'] ?>" class="btn btn-primary btn-sm w-100">
                                            <i class="fas fa-eye"></i> View & Register
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            
            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
                <nav aria-label="Event pagination" class="mt-4">
                    <ul class="pagination justify-content-center">
                        <?php if ($page > 1): ?>
                            <li class="page-item">
                                <a class="page-link" href="?page=<?= $page - 1 ?>&search=<?= urlencode($search) ?>&event_type=<?= $event_type ?>&status=<?= $status ?>">
                                    <i class="fas fa-chevron-left"></i> Previous
                                </a>
                            </li>
                        <?php endif; ?>
                        
                        <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
                            <li class="page-item <?= $i == $page ? 'active' : '' ?>">
                                <a class="page-link" href="?page=<?= $i ?>&search=<?= urlencode($search) ?>&event_type=<?= $event_type ?>&status=<?= $status ?>">
                                    <?= $i ?>
                                </a>
                            </li>
                        <?php endfor; ?>
                        
                        <?php if ($page < $total_pages): ?>
                            <li class="page-item">
                                <a class="page-link" href="?page=<?= $page + 1 ?>&search=<?= urlencode($search) ?>&event_type=<?= $event_type ?>&status=<?= $status ?>">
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
.event-card {
    transition: all 0.3s ease;
}
.event-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 8px 16px rgba(0,0,0,0.15);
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
