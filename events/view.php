<?php
require_once __DIR__ . '/../init.php';
require_once INCLUDES_PATH . '/auth.php';

requireLogin();

$pageTitle = 'Event Details';
$event_id = $_GET['id'] ?? 0;

// Fetch event details
$sql = "SELECT e.*, u.email as creator_email,
               (SELECT COUNT(*) FROM event_registrations WHERE event_id = e.id AND status = 'registered') as registered_count,
               (SELECT COUNT(*) FROM event_registrations WHERE event_id = e.id AND user_id = ? AND status = 'registered') as is_registered
        FROM events e
        LEFT JOIN users u ON e.created_by = u.id
        WHERE e.id = ?";
$event = fetchOne($conn, $sql, "ii", [getUserId(), $event_id]);

if (!$event) {
    header('Location: index.php');
    exit();
}

// Handle registration
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    
    if ($action == 'register' && !$event['is_registered']) {
        // Check if registration is still open
        $reg_deadline_passed = $event['registration_deadline'] && strtotime($event['registration_deadline']) < time();
        $is_full = $event['capacity'] && $event['registered_count'] >= $event['capacity'];
        $event_passed = strtotime($event['event_date']) < time();
        
        if (!$reg_deadline_passed && !$is_full && !$event_passed && $event['status'] == 'upcoming') {
            // Check if there's an existing cancelled registration
            $existing = fetchOne($conn, 
                "SELECT id FROM event_registrations WHERE event_id = ? AND user_id = ?",
                "ii", [$event_id, getUserId()]);
            
            if ($existing) {
                // Update existing registration back to 'registered'
                $sql = "UPDATE event_registrations SET status = 'registered', cancellation_reason = NULL, cancelled_at = NULL, registration_date = NOW() WHERE event_id = ? AND user_id = ?";
                $result = executeQuery($conn, $sql, "ii", [$event_id, getUserId()]);
                $registration_id = $existing['id'];
            } else {
                // Insert new registration
                $sql = "INSERT INTO event_registrations (event_id, user_id, status) VALUES (?, ?, 'registered')";
                $result = executeQuery($conn, $sql, "ii", [$event_id, getUserId()]);
                $registration_id = $conn->insert_id;
            }
            
            if ($result) {
                logActivity($conn, getUserId(), 'register_event', "Registered for event: {$event['title']}", 'event_registrations', $registration_id);
                redirectWithMessage("view.php?id=$event_id", 'success', 'Successfully registered for the event!');
            }
        }
    } elseif ($action == 'unregister' && $event['is_registered']) {
        $cancellation_reason = $_POST['cancellation_reason'] ?? '';
        
        if (empty(trim($cancellation_reason))) {
            redirectWithMessage("view.php?id=$event_id", 'error', 'Cancellation reason is required.');
        }
        
        // Update registration status to cancelled instead of deleting
        $sql = "UPDATE event_registrations SET status = 'cancelled', cancellation_reason = ?, cancelled_at = NOW() WHERE event_id = ? AND user_id = ?";
        $result = executeQuery($conn, $sql, "sii", [$cancellation_reason, $event_id, getUserId()]);
        
        if ($result) {
            logActivity($conn, getUserId(), 'unregister_event', "Cancelled registration for event: {$event['title']}", 'events', $event_id);
            redirectWithMessage("view.php?id=$event_id", 'info', 'Registration cancelled.');
        }
    }
}

$event_date_obj = new DateTime($event['event_date']);
$is_past = $event_date_obj < new DateTime();
$is_full = $event['capacity'] && $event['registered_count'] >= $event['capacity'];
$reg_deadline_passed = $event['registration_deadline'] && strtotime($event['registration_deadline']) < time();
$can_register = !$is_past && !$is_full && !$reg_deadline_passed && $event['status'] == 'upcoming';

include '../includes/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <?php include '../includes/sidebar.php'; ?>
        
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2"><i class="fas fa-calendar-alt text-primary"></i> Event Details</h1>
                <div class="btn-toolbar mb-2 mb-md-0">
                    <a href="index.php" class="btn btn-sm btn-outline-secondary">
                        <i class="fas fa-arrow-left"></i> Back to Events
                    </a>
                    <?php if (isAdmin()): ?>
                        <a href="create.php?edit=<?= $event_id ?>" class="btn btn-sm btn-primary ms-2">
                            <i class="fas fa-edit"></i> Edit Event
                        </a>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Event Image -->
            <?php if ($event['image']): ?>
                <div class="mb-4">
                    <img src="../public/uploads/events/<?= htmlspecialchars($event['image']) ?>" 
                         class="img-fluid rounded" alt="Event Image" style="max-height: 400px; width: 100%; object-fit: cover;">
                </div>
            <?php endif; ?>
            
            <!-- Event Header -->
            <div class="card mb-4">
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-8">
                            <h2 class="mb-3"><?= htmlspecialchars($event['title']) ?></h2>
                            
                            <div class="mb-3">
                                <span class="badge bg-<?= $event['event_type'] == 'Reunion' ? 'warning' : 'info' ?> me-1">
                                    <?= htmlspecialchars($event['event_type']) ?>
                                </span>
                                <span class="badge bg-<?= $event['status'] == 'upcoming' ? 'success' : ($event['status'] == 'completed' ? 'secondary' : 'danger') ?>">
                                    <?= ucfirst($event['status']) ?>
                                </span>
                                <?php if ($event['is_featured']): ?>
                                    <span class="badge bg-danger">Featured</span>
                                <?php endif; ?>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-6">
                                    <p class="mb-2">
                                        <strong><i class="fas fa-calendar text-primary"></i> Date:</strong> 
                                        <?= $event_date_obj->format('l, F d, Y') ?>
                                    </p>
                                    <?php if ($event['event_time']): ?>
                                        <p class="mb-2">
                                            <strong><i class="fas fa-clock text-primary"></i> Time:</strong> 
                                            <?= date('g:i A', strtotime($event['event_time'])) ?>
                                            <?php if ($event['end_time']): ?>
                                                - <?= date('g:i A', strtotime($event['end_time'])) ?>
                                            <?php endif; ?>
                                        </p>
                                    <?php endif; ?>
                                    <?php if ($event['location']): ?>
                                        <p class="mb-2">
                                            <strong><i class="fas fa-map-marker-alt text-primary"></i> Location:</strong> 
                                            <?= htmlspecialchars($event['location']) ?>
                                        </p>
                                    <?php endif; ?>
                                    <?php if ($event['venue']): ?>
                                        <p class="mb-2">
                                            <strong><i class="fas fa-building text-primary"></i> Venue:</strong> 
                                            <?= htmlspecialchars($event['venue']) ?>
                                        </p>
                                    <?php endif; ?>
                                </div>
                                <div class="col-md-6">
                                    <?php if ($event['capacity']): ?>
                                        <p class="mb-2">
                                            <strong><i class="fas fa-users text-primary"></i> Capacity:</strong> 
                                            <?= $event['registered_count'] ?> / <?= $event['capacity'] ?>
                                            <?php if ($is_full): ?>
                                                <span class="badge bg-danger ms-1">Full</span>
                                            <?php endif; ?>
                                        </p>
                                        <div class="progress mb-3" style="height: 25px;">
                                            <div class="progress-bar <?= $is_full ? 'bg-danger' : 'bg-success' ?>" 
                                                 style="width: <?= min(100, ($event['registered_count'] / $event['capacity']) * 100) ?>%">
                                                <?= number_format(($event['registered_count'] / $event['capacity']) * 100, 1) ?>%
                                            </div>
                                        </div>
                                    <?php else: ?>
                                        <p class="mb-2">
                                            <strong><i class="fas fa-users text-primary"></i> Registered:</strong> 
                                            <?= $event['registered_count'] ?> participants
                                        </p>
                                    <?php endif; ?>
                                    
                                    <?php if ($event['registration_deadline']): ?>
                                        <p class="mb-2">
                                            <strong><i class="fas fa-calendar-times text-primary"></i> Registration Deadline:</strong> 
                                            <?= date('F d, Y', strtotime($event['registration_deadline'])) ?>
                                            <?php if ($reg_deadline_passed): ?>
                                                <span class="badge bg-danger">Passed</span>
                                            <?php endif; ?>
                                        </p>
                                    <?php endif; ?>
                                    
                                    <p class="mb-2">
                                        <strong><i class="fas fa-globe text-primary"></i> Access:</strong> 
                                        <?= $event['is_public'] ? 'Public Event' : 'Private Event' ?>
                                    </p>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-md-4 text-center">
                            <?php if ($event['is_registered']): ?>
                                <div class="alert alert-success">
                                    <i class="fas fa-check-circle fa-2x mb-2"></i>
                                    <h6>You're Registered!</h6>
                                </div>
                                <button type="button" class="btn btn-outline-danger w-100" data-bs-toggle="modal" data-bs-target="#cancelModal">
                                    <i class="fas fa-times"></i> Cancel Registration
                                </button>
                            <?php elseif ($can_register): ?>
                                <form method="POST" action="">
                                    <input type="hidden" name="action" value="register">
                                    <button type="submit" class="btn btn-success btn-lg w-100 mb-2">
                                        <i class="fas fa-check-circle"></i> Register Now
                                    </button>
                                </form>
                                <small class="text-muted">Free registration</small>
                            <?php else: ?>
                                <button class="btn btn-secondary btn-lg w-100" disabled>
                                    <i class="fas fa-times"></i> Registration Closed
                                </button>
                                <?php if ($is_full): ?>
                                    <small class="text-danger">Event is at full capacity</small>
                                <?php elseif ($is_past): ?>
                                    <small class="text-muted">Event has passed</small>
                                <?php elseif ($reg_deadline_passed): ?>
                                    <small class="text-muted">Registration deadline passed</small>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Event Description -->
            <div class="card mb-4">
                <div class="card-header bg-white">
                    <h5 class="mb-0"><i class="fas fa-align-left text-primary"></i> About This Event</h5>
                </div>
                <div class="card-body">
                    <?= nl2br(htmlspecialchars($event['description'])) ?>
                </div>
            </div>
            
            <!-- Registered Participants (if public) -->
            <?php if ($event['is_public'] && $event['registered_count'] > 0): ?>
                <?php
                $participants = fetchAll($conn, 
                    "SELECT u.email, ap.first_name, ap.last_name, ap.photo, ap.current_position, ap.current_company
                     FROM event_registrations er
                     JOIN users u ON er.user_id = u.id
                     LEFT JOIN alumni_profiles ap ON u.id = ap.user_id
                     WHERE er.event_id = ? AND er.status = 'registered'
                     ORDER BY er.registration_date DESC
                     LIMIT 20", 
                    "i", [$event_id]);
                ?>
                <?php if (!empty($participants)): ?>
                    <div class="card">
                        <div class="card-header bg-white">
                            <h5 class="mb-0"><i class="fas fa-users text-primary"></i> Registered Participants (<?= $event['registered_count'] ?>)</h5>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <?php foreach ($participants as $participant): ?>
                                    <div class="col-md-6 mb-3">
                                        <div class="d-flex align-items-center">
                                            <?php if ($participant['photo']): ?>
                                                <img src="<?= uploadUrl('photos/' . htmlspecialchars($participant['photo'])) ?>" 
                                                     class="rounded-circle me-2" width="40" height="40" style="object-fit: cover;">
                                            <?php else: ?>
                                                <div class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center me-2" 
                                                     style="width: 40px; height: 40px; font-weight: bold;">
                                                    <?= strtoupper(substr($participant['first_name'] ?? 'U', 0, 1)) ?>
                                                </div>
                                            <?php endif; ?>
                                            <div>
                                                <div class="fw-bold">
                                                    <?= htmlspecialchars(($participant['first_name'] ?? '') . ' ' . ($participant['last_name'] ?? '')) ?>
                                                </div>
                                                <?php if ($participant['current_position']): ?>
                                                    <small class="text-muted">
                                                        <?= htmlspecialchars($participant['current_position']) ?>
                                                        <?php if ($participant['current_company']): ?>
                                                            at <?= htmlspecialchars($participant['current_company']) ?>
                                                        <?php endif; ?>
                                                    </small>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <?php if ($event['registered_count'] > 20): ?>
                                <p class="text-center text-muted mb-0">And <?= $event['registered_count'] - 20 ?> more...</p>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </main>
    </div>
</div>

<!-- Cancellation Modal -->
<div class="modal fade" id="cancelModal" tabindex="-1" aria-labelledby="cancelModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="cancelModalLabel">
                    <i class="fas fa-exclamation-triangle text-warning"></i> Cancel Event Registration
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" action="" id="cancelForm">
                <div class="modal-body">
                    <input type="hidden" name="action" value="unregister">
                    <div class="alert alert-warning">
                        <i class="fas fa-info-circle"></i> Please provide a reason for canceling your registration.
                    </div>
                    <div class="mb-3">
                        <label for="cancellation_reason" class="form-label">Cancellation Reason <span class="text-danger">*</span></label>
                        <textarea class="form-control" id="cancellation_reason" name="cancellation_reason" 
                                  rows="4" required placeholder="Please explain why you need to cancel your registration..."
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

<script>
// Form validation for cancellation reason
document.getElementById('cancelForm')?.addEventListener('submit', function(e) {
    const reason = document.getElementById('cancellation_reason').value.trim();
    if (reason.length < 10) {
        e.preventDefault();
        alert('Please provide a cancellation reason with at least 10 characters.');
        return false;
    }
});
</script>

<?php include '../includes/footer.php'; ?>
