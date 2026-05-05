<?php
require_once __DIR__ . '/../init.php';
require_once INCLUDES_PATH . '/auth.php';

requireLogin();

$pageTitle = 'My Event Registrations';
$error = '';
$success = '';

// Handle cancellation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'cancel') {
        $registration_id = $_POST['registration_id'] ?? 0;
        $cancellation_reason = $_POST['cancellation_reason'] ?? '';
        
        // Validate cancellation reason
        if (empty(trim($cancellation_reason))) {
            $error = 'Cancellation reason is required.';
        } else {
            // Verify registration belongs to user
            $reg = fetchOne($conn, "SELECT * FROM event_registrations WHERE id = ? AND user_id = ?", 
                           "ii", [$registration_id, getUserId()]);
            
            if ($reg) {
                // Update status to cancelled instead of deleting
                $result = executeQuery($conn, "UPDATE event_registrations SET status = 'cancelled', cancellation_reason = ?, cancelled_at = NOW() WHERE id = ?", 
                                      "si", [$cancellation_reason, $registration_id]);
                
                if ($result) {
                    logActivity($conn, getUserId(), 'cancel_event', "Cancelled event registration #$registration_id", 'events', $reg['event_id']);
                    $success = 'Event registration cancelled successfully!';
                } else {
                    $error = 'Failed to cancel registration.';
                }
            } else {
                $error = 'Invalid registration.';
            }
        }
    }
}

// Get user's registrations
$sql = "SELECT er.*, 
               e.title, e.description, e.event_type, e.event_date, e.location,
               e.status as event_status, e.capacity,
               (SELECT COUNT(*) FROM event_registrations WHERE event_id = e.id AND status = 'registered') as registered_count
        FROM event_registrations er
        JOIN events e ON er.event_id = e.id
        WHERE er.user_id = ? AND er.status = 'registered'
        ORDER BY e.event_date DESC";
$registrations = fetchAll($conn, $sql, "i", [getUserId()]);

// Separate into upcoming and past
$upcoming = array_filter($registrations, fn($r) => strtotime($r['event_date']) >= strtotime('today'));
$past = array_filter($registrations, fn($r) => strtotime($r['event_date']) < strtotime('today'));

include '../includes/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <?php include '../includes/sidebar.php'; ?>
        
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2"><i class="fas fa-calendar-check text-primary"></i> My Event Registrations</h1>
                <div class="btn-toolbar mb-2 mb-md-0">
                    <a href="index.php" class="btn btn-sm btn-outline-secondary">
                        <i class="fas fa-arrow-left"></i> Back to Events
                    </a>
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
                    <div class="card bg-primary text-white">
                        <div class="card-body text-center">
                            <h3><?= count($registrations) ?></h3>
                            <small>Total Registrations</small>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card bg-success text-white">
                        <div class="card-body text-center">
                            <h3><?= count($upcoming) ?></h3>
                            <small>Upcoming Events</small>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card bg-info text-white">
                        <div class="card-body text-center">
                            <h3><?= count($past) ?></h3>
                            <small>Past Events</small>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Upcoming Events -->
            <?php if (!empty($upcoming)): ?>
                <h5 class="mb-3"><i class="fas fa-calendar-day"></i> Upcoming Events</h5>
                <div class="row mb-4">
                    <?php foreach ($upcoming as $reg): ?>
                        <div class="col-md-6 mb-3">
                            <div class="card h-100 border-<?= $reg['event_status'] === 'upcoming' ? 'primary' : 'secondary' ?>">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                        <h5 class="card-title mb-0"><?= htmlspecialchars($reg['title']) ?></h5>
                                        <span class="badge bg-<?= $reg['event_type'] === 'seminar' ? 'primary' : ($reg['event_type'] === 'workshop' ? 'success' : 'info') ?>">
                                            <?= ucfirst($reg['event_type']) ?>
                                        </span>
                                    </div>
                                    
                                    <p class="card-text text-muted small">
                                        <?= htmlspecialchars(substr($reg['description'], 0, 100)) ?>...
                                    </p>
                                    
                                    <div class="mb-2">
                                        <i class="fas fa-calendar text-muted"></i>
                                        <strong><?= date('F d, Y', strtotime($reg['event_date'])) ?></strong>
                                        at <?= date('h:i A', strtotime($reg['event_date'])) ?>
                                    </div>
                                    
                                    <div class="mb-2">
                                        <i class="fas fa-map-marker-alt text-muted"></i>
                                        <?= htmlspecialchars($reg['location']) ?>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <i class="fas fa-users text-muted"></i>
                                        <?= $reg['registered_count'] ?> / <?= $reg['capacity'] ?> registered
                                    </div>
                                    
                                    <div class="d-flex justify-content-between align-items-center">
                                        <small class="text-muted">
                                            Registered: <?= date('M d, Y', strtotime($reg['registered_at'])) ?>
                                        </small>
                                        <div>
                                            <a href="view.php?id=<?= $reg['event_id'] ?>" class="btn btn-sm btn-primary">
                                                <i class="fas fa-eye"></i> View
                                            </a>
                                            <?php if ($reg['event_status'] === 'upcoming'): ?>
                                                <button type="button" class="btn btn-sm btn-danger" 
                                                        data-bs-toggle="modal" 
                                                        data-bs-target="#cancelModal<?= $reg['id'] ?>">
                                                    <i class="fas fa-times"></i> Cancel
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                
                <!-- Cancellation Modals for Upcoming Events -->
                <?php foreach ($upcoming as $reg): ?>
                    <?php if ($reg['event_status'] === 'upcoming'): ?>
                        <div class="modal fade" id="cancelModal<?= $reg['id'] ?>" tabindex="-1" aria-labelledby="cancelModalLabel<?= $reg['id'] ?>" aria-hidden="true">
                            <div class="modal-dialog">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h5 class="modal-title" id="cancelModalLabel<?= $reg['id'] ?>">
                                            <i class="fas fa-exclamation-triangle text-warning"></i> Cancel Event Registration
                                        </h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                    </div>
                                    <form method="POST" action="" class="cancel-form">
                                        <div class="modal-body">
                                            <input type="hidden" name="action" value="cancel">
                                            <input type="hidden" name="registration_id" value="<?= $reg['id'] ?>">
                                            <div class="alert alert-warning">
                                                <strong>Event:</strong> <?= htmlspecialchars($reg['title']) ?><br>
                                                <i class="fas fa-info-circle"></i> Please provide a reason for canceling your registration.
                                            </div>
                                            <div class="mb-3">
                                                <label for="cancellation_reason_<?= $reg['id'] ?>" class="form-label">Cancellation Reason <span class="text-danger">*</span></label>
                                                <textarea class="form-control cancellation-reason" id="cancellation_reason_<?= $reg['id'] ?>" 
                                                          name="cancellation_reason" rows="4" required 
                                                          placeholder="Please explain why you need to cancel your registration..."
                                                          minlength="10" maxlength="500"></textarea>
                                                <small class="text-muted">Minimum 10 characters required</small>
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                                                <i class="fas fa-times"></i> Keep Registration
                                            </button>
                                            <button type="submit" class="btn btn-danger">
                                                <i class="fas fa-check"></i> Confirm Cancellation
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                <?php endforeach; ?>
            <?php endif; ?>
            
            <!-- Past Events -->
            <?php if (!empty($past)): ?>
                <h5 class="mb-3"><i class="fas fa-history"></i> Past Events</h5>
                <div class="row mb-4">
                    <?php foreach ($past as $reg): ?>
                        <div class="col-md-6 mb-3">
                            <div class="card h-100 border-secondary opacity-75">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                        <h5 class="card-title mb-0"><?= htmlspecialchars($reg['title']) ?></h5>
                                        <span class="badge bg-secondary">
                                            <?= ucfirst($reg['event_type']) ?>
                                        </span>
                                    </div>
                                    
                                    <p class="card-text text-muted small">
                                        <?= htmlspecialchars(substr($reg['description'], 0, 100)) ?>...
                                    </p>
                                    
                                    <div class="mb-2">
                                        <i class="fas fa-calendar text-muted"></i>
                                        <?= date('F d, Y', strtotime($reg['event_date'])) ?>
                                        at <?= date('h:i A', strtotime($reg['event_date'])) ?>
                                    </div>
                                    
                                    <div class="mb-2">
                                        <i class="fas fa-map-marker-alt text-muted"></i>
                                        <?= htmlspecialchars($reg['location']) ?>
                                    </div>
                                    
                                    <div class="d-flex justify-content-between align-items-center">
                                        <small class="text-muted">
                                            Attended
                                        </small>
                                        <a href="view.php?id=<?= $reg['event_id'] ?>" class="btn btn-sm btn-outline-secondary">
                                            <i class="fas fa-eye"></i> View Details
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            
            <!-- No Registrations -->
            <?php if (empty($registrations)): ?>
                <div class="card">
                    <div class="card-body text-center py-5">
                        <i class="fas fa-calendar-times fa-4x text-muted mb-3"></i>
                        <h5>No Event Registrations</h5>
                        <p class="text-muted">You haven't registered for any events yet.</p>
                        <a href="index.php" class="btn btn-primary">
                            <i class="fas fa-calendar-plus"></i> Browse Events
                        </a>
                    </div>
                </div>
            <?php endif; ?>
        </main>
    </div>
</div>

<script>
// Form validation for all cancellation forms
document.querySelectorAll('.cancel-form').forEach(form => {
    form.addEventListener('submit', function(e) {
        const textarea = this.querySelector('.cancellation-reason');
        const reason = textarea.value.trim();
        if (reason.length < 10) {
            e.preventDefault();
            alert('Please provide a cancellation reason with at least 10 characters.');
            textarea.focus();
            return false;
        }
    });
});
</script>

<?php include '../includes/footer.php'; ?>
