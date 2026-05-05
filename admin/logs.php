<?php
require_once __DIR__ . '/../init.php';
require_once INCLUDES_PATH . '/auth.php';

requireAdmin();

$pageTitle = 'Activity Logs';

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$per_page = 50;
$offset = ($page - 1) * $per_page;

// Filters
$action_filter = $_GET['action'] ?? '';
$user_filter = $_GET['user_id'] ?? '';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';

// Build query
$where = ["al.action != 'send_message'"];
$params = [];
$types = '';

if ($action_filter) {
    $where[] = "al.action = ?";
    $params[] = $action_filter;
    $types .= 's';
}

if ($user_filter) {
    $where[] = "al.user_id = ?";
    $params[] = $user_filter;
    $types .= 'i';
}

if ($date_from) {
    $where[] = "DATE(al.created_at) >= ?";
    $params[] = $date_from;
    $types .= 's';
}

if ($date_to) {
    $where[] = "DATE(al.created_at) <= ?";
    $params[] = $date_to;
    $types .= 's';
}


$where_clause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

// Get logs
$sql = "SELECT al.*, 
               u.email as user_email,
               ap.first_name, ap.last_name
        FROM activity_logs al
        LEFT JOIN users u ON al.user_id = u.id
        LEFT JOIN alumni_profiles ap ON u.id = ap.user_id
        $where_clause
        ORDER BY al.created_at DESC
        LIMIT $per_page OFFSET $offset";
$logs = fetchAll($conn, $sql, $types, $params);

// Get total count for pagination
$count_sql = "SELECT COUNT(*) as total FROM activity_logs al $where_clause";
$total_logs = fetchOne($conn, $count_sql, $types, $params)['total'];
$total_pages = ceil($total_logs / $per_page);

// Get distinct actions for filter
$actions = fetchAll($conn, "SELECT DISTINCT action FROM activity_logs WHERE action != 'send_message' ORDER BY action");

// Get users for filter
$users = fetchAll($conn, "SELECT u.id, u.email, ap.first_name, ap.last_name 
                          FROM users u 
                          LEFT JOIN alumni_profiles ap ON u.id = ap.user_id
                          ORDER BY u.email");

// Action colors
$action_colors = [
    'login' => 'success',
    'logout' => 'secondary',
    'create' => 'primary',
    'update' => 'info',
    'delete' => 'danger',
    'approve' => 'success',
    'suspend' => 'warning',
    'register' => 'primary'
];

function getActionColor($action) {
    global $action_colors;
    foreach ($action_colors as $key => $color) {
        if (strpos($action, $key) !== false) {
            return $color;
        }
    }
    return 'secondary';
}

include '../includes/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <?php include '../includes/sidebar.php'; ?>
        
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2"><i class="fas fa-history text-primary"></i> Activity Logs</h1>
                <div class="btn-toolbar mb-2 mb-md-0">
                    <span class="text-muted me-3">Total: <?= number_format($total_logs) ?> logs</span>
                </div>
            </div>
            
            <!-- Filters -->
            <div class="card mb-4">
                <div class="card-body">
                    <form method="GET" class="row g-3" id="filterForm">
                        <div class="col-md-3">
                            <label class="form-label">Action</label>
                            <select class="form-select form-select-sm" name="action" onchange="this.form.submit()">
                                <option value="">All Actions</option>
                                <?php foreach ($actions as $act): ?>
                                    <option value="<?= htmlspecialchars($act['action']) ?>" 
                                            <?= $action_filter == $act['action'] ? 'selected' : '' ?>>
                                        <?= ucfirst(str_replace('_', ' ', $act['action'])) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">User</label>
                            <select class="form-select form-select-sm" name="user_id" onchange="this.form.submit()">
                                <option value="">All Users</option>
                                <?php foreach ($users as $user): ?>
                                    <option value="<?= $user['id'] ?>" <?= $user_filter == $user['id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($user['email']) ?>
                                        <?php if ($user['first_name']): ?>
                                            (<?= htmlspecialchars($user['first_name'] . ' ' . $user['last_name']) ?>)
                                        <?php endif; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Date From</label>
                            <input type="date" class="form-control form-control-sm" name="date_from" 
                                   value="<?= htmlspecialchars($date_from) ?>" onchange="this.form.submit()">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Date To</label>
                            <input type="date" class="form-control form-control-sm" name="date_to" 
                                   value="<?= htmlspecialchars($date_to) ?>" onchange="this.form.submit()">
                        </div>
                    </form>
                    <?php if ($action_filter || $user_filter || $date_from || $date_to): ?>
                        <div class="mt-2">
                            <a href="logs.php" class="btn btn-sm btn-outline-secondary">
                                <i class="fas fa-times"></i> Clear Filters
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Logs Table -->
            <div class="card">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th style="width: 25%;">Date/Time</th>
                                    <th style="width: 25%;">Action</th>
                                    <th style="width: 50%;">User</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($logs)): ?>
                                    <tr>
                                        <td colspan="3" class="text-center py-4">
                                            <i class="fas fa-inbox fa-3x text-muted mb-3 d-block"></i>
                                            <p class="text-muted">No logs found</p>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($logs as $log): ?>
                                        <tr>
                                            <td class="align-middle">
                                                <div class="d-flex flex-column">
                                                    <span class="fw-semibold"><?= date('M d, Y', strtotime($log['created_at'])) ?></span>
                                                    <small class="text-muted"><?= date('h:i A', strtotime($log['created_at'])) ?></small>
                                                </div>
                                            </td>
                                            <td class="align-middle">
                                                <span class="badge bg-<?= getActionColor($log['action']) ?> px-3 py-2">
                                                    <?= ucfirst(str_replace('_', ' ', $log['action'])) ?>
                                                </span>
                                            </td>
                                            <td class="align-middle">
                                                <div class="d-flex flex-column">
                                                    <?php if ($log['first_name']): ?>
                                                        <span class="fw-semibold"><?= htmlspecialchars($log['first_name'] . ' ' . $log['last_name']) ?></span>
                                                    <?php endif; ?>
                                                    <small class="text-muted"><?= htmlspecialchars($log['user_email'] ?: 'System') ?></small>
                                                    <?php if ($log['model_type']): ?>
                                                        <small class="text-muted fst-italic">
                                                            <?= htmlspecialchars($log['model_type']) ?> #<?= $log['model_id'] ?>
                                                        </small>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                
                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                    <div class="card-footer bg-white">
                        <nav>
                            <ul class="pagination pagination-sm mb-0 justify-content-center">
                                <?php if ($page > 1): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?page=<?= $page - 1 ?><?= $action_filter ? '&action=' . urlencode($action_filter) : '' ?><?= $user_filter ? '&user_id=' . $user_filter : '' ?><?= $date_from ? '&date_from=' . $date_from : '' ?><?= $date_to ? '&date_to=' . $date_to : '' ?>">Previous</a>
                                    </li>
                                <?php endif; ?>
                                
                                <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
                                    <li class="page-item <?= $i == $page ? 'active' : '' ?>">
                                        <a class="page-link" href="?page=<?= $i ?><?= $action_filter ? '&action=' . urlencode($action_filter) : '' ?><?= $user_filter ? '&user_id=' . $user_filter : '' ?><?= $date_from ? '&date_from=' . $date_from : '' ?><?= $date_to ? '&date_to=' . $date_to : '' ?>"><?= $i ?></a>
                                    </li>
                                <?php endfor; ?>
                                
                                <?php if ($page < $total_pages): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?page=<?= $page + 1 ?><?= $action_filter ? '&action=' . urlencode($action_filter) : '' ?><?= $user_filter ? '&user_id=' . $user_filter : '' ?><?= $date_from ? '&date_from=' . $date_from : '' ?><?= $date_to ? '&date_to=' . $date_to : '' ?>">Next</a>
                                    </li>
                                <?php endif; ?>
                            </ul>
                        </nav>
                        <div class="text-center mt-2">
                            <small class="text-muted">Showing page <?= $page ?> of <?= $total_pages ?> (<?= number_format($total_logs) ?> total logs)</small>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </main>
    </div>
</div>


<?php include '../includes/footer.php'; ?>
