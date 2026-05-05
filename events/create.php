<?php
require_once __DIR__ . '/../init.php';
require_once INCLUDES_PATH . '/auth.php';

requireAdmin();

$pageTitle = 'Create Event';
$error = '';
$success = '';

// Check if editing
$edit_id = $_GET['edit'] ?? 0;
$event = null;

if ($edit_id) {
    $event = fetchOne($conn, "SELECT * FROM events WHERE id = ?", "i", [$edit_id]);
    if (!$event) {
        header('Location: index.php');
        exit();
    }
    $pageTitle = 'Edit Event';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = cleanInput($_POST['title'] ?? '');
    $description = cleanInput($_POST['description'] ?? '');
    $event_type = $_POST['event_type'] ?? '';
    $event_date = $_POST['event_date'] ?? '';
    $event_time = $_POST['event_time'] ?? null;
    $location = cleanInput($_POST['location'] ?? '');
    $capacity = (int)($_POST['capacity'] ?? 0);
    $status = $_POST['status'] ?? 'upcoming';
    
    // Auto-calculate registration deadline: one day before event date
    $registration_deadline = null;
    if (!empty($event_date)) {
        $event_datetime = new DateTime($event_date);
        $event_datetime->modify('-1 day');
        $registration_deadline = $event_datetime->format('Y-m-d');
    }
    
    // For new events, always set status to 'upcoming'
    if (!$edit_id) {
        $status = 'upcoming';
    }
    
    // Handle image upload
    $image = $event['image'] ?? null;
    if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
        $allowed = ['jpg', 'jpeg', 'png', 'gif'];
        $filename = $_FILES['image']['name'];
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        
        if (!in_array($ext, $allowed)) {
            $error = 'Invalid image format. Only JPG, PNG, and GIF allowed.';
        } elseif ($_FILES['image']['size'] > 5242880) { // 5MB
            $error = 'Image size must be less than 5MB.';
        } else {
            // Ensure upload directory exists
            $upload_dir = '../public/uploads/events/';
            if (!file_exists($upload_dir)) {
                mkdir($upload_dir, 0755, true);
            }
            
            $new_filename = 'event_' . uniqid() . '.' . $ext;
            $upload_path = $upload_dir . $new_filename;
            
            if (move_uploaded_file($_FILES['image']['tmp_name'], $upload_path)) {
                $image = $new_filename;
                
                // Delete old image if exists
                if ($event && $event['image'] && file_exists($upload_dir . $event['image'])) {
                    unlink($upload_dir . $event['image']);
                }
            } else {
                $error = 'Failed to upload image.';
            }
        }
    }
    
    // Validation
    if (!$error) {
        if (empty($title) || empty($description) || empty($event_type) || empty($event_date) || empty($location)) {
            $error = 'Please fill in all required fields.';
        } elseif ($capacity < 0) {
            $error = 'Capacity must be a positive number.';
        } else {
            if ($edit_id && $event) {
                // Update existing event
                $sql = "UPDATE events SET 
                        title = ?, description = ?, event_type = ?, event_date = ?, event_time = ?,
                        location = ?, capacity = ?, status = ?, registration_deadline = ?, image = ?
                        WHERE id = ?";
                $stmt = executeQuery($conn, $sql, "ssssssisssi", [
                    $title, $description, $event_type, $event_date, $event_time,
                    $location, $capacity, $status, $registration_deadline ?: null, $image, $edit_id
                ]);
                
                if ($stmt !== false) {
                    $stmt->close();
                    logActivity($conn, getUserId(), 'update_event', "Updated event: $title", 'events', $edit_id);
                    redirectWithMessage("view.php?id=$edit_id", 'success', 'Event updated successfully!');
                } else {
                    $error = 'Failed to update event. Please try again.';
                }
            } else {
                // Insert new event - status is always 'upcoming' for new events
                $sql = "INSERT INTO events (created_by, title, description, event_type, event_date, event_time,
                        location, capacity, status, registration_deadline, image)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                $stmt = executeQuery($conn, $sql, "issssssisss", [
                    getUserId(), $title, $description, $event_type, $event_date, $event_time,
                    $location, $capacity, $status, $registration_deadline ?: null, $image
                ]);
                
                if ($stmt !== false) {
                    $event_id = $conn->insert_id;
                    $stmt->close();
                    logActivity($conn, getUserId(), 'create_event', "Created new event: $title", 'events', $event_id);
                    redirectWithMessage("view.php?id=$event_id", 'success', 'Event created successfully!');
                } else {
                    $error = 'Failed to create event. Please try again.';
                }
            }
        }
    }
}

include '../includes/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <?php include '../includes/sidebar.php'; ?>
        
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2">
                    <i class="fas fa-calendar-plus text-primary"></i> 
                    <?= $edit_id ? 'Edit Event' : 'Create Event' ?>
                </h1>
                <div class="btn-toolbar mb-2 mb-md-0">
                    <a href="index.php" class="btn btn-sm btn-outline-secondary">
                        <i class="fas fa-arrow-left"></i> Back to Events
                    </a>
                </div>
            </div>
            
            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show">
                    <i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($error) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <div class="card">
                <div class="card-body">
                    <form method="POST" enctype="multipart/form-data">
                        <div class="row">
                            <div class="col-md-<?= $edit_id ? '8' : '12' ?> mb-3">
                                <label for="title" class="form-label">Event Title *</label>
                                <input type="text" class="form-control" id="title" name="title" required
                                       value="<?= htmlspecialchars($event['title'] ?? '') ?>"
                                       placeholder="e.g., Annual Alumni Homecoming 2025">
                            </div>
                            <?php if ($edit_id): ?>
                            <div class="col-md-4 mb-3">
                                <label for="status" class="form-label">Status *</label>
                                <select class="form-select" id="status" name="status" required>
                                    <option value="upcoming" <?= $event['status'] == 'upcoming' ? 'selected' : '' ?>>Upcoming</option>
                                    <option value="ongoing" <?= $event['status'] == 'ongoing' ? 'selected' : '' ?>>Ongoing</option>
                                    <option value="completed" <?= $event['status'] == 'completed' ? 'selected' : '' ?>>Completed</option>
                                    <option value="cancelled" <?= $event['status'] == 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                                </select>
                                <small class="text-muted">Change status based on event progress</small>
                            </div>
                            <?php else: ?>
                            <input type="hidden" name="status" value="upcoming">
                            <?php endif; ?>
                        </div>
                        
                        <div class="mb-3">
                            <label for="description" class="form-label">Event Description *</label>
                            <textarea class="form-control" id="description" name="description" rows="6" required
                                      placeholder="Describe the event, agenda, speakers, etc."><?= htmlspecialchars($event['description'] ?? '') ?></textarea>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label for="event_type" class="form-label">Event Type *</label>
                                <select class="form-select" id="event_type" name="event_type" required>
                                    <option value="">Select Type</option>
                                    <option value="Conference" <?= ($event && $event['event_type'] == 'Conference') ? 'selected' : '' ?>>Conference</option>
                                    <option value="Workshop" <?= ($event && $event['event_type'] == 'Workshop') ? 'selected' : '' ?>>Workshop</option>
                                    <option value="Seminar" <?= ($event && $event['event_type'] == 'Seminar') ? 'selected' : '' ?>>Seminar</option>
                                    <option value="Reunion" <?= ($event && $event['event_type'] == 'Reunion') ? 'selected' : '' ?>>Reunion</option>
                                    <option value="Networking" <?= ($event && $event['event_type'] == 'Networking') ? 'selected' : '' ?>>Networking</option>
                                    <option value="Social" <?= ($event && $event['event_type'] == 'Social') ? 'selected' : '' ?>>Social</option>
                                    <option value="Other" <?= ($event && $event['event_type'] == 'Other') ? 'selected' : '' ?>>Other</option>
                                </select>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label for="event_date" class="form-label">Event Date *</label>
                                <input type="date" class="form-control" id="event_date" name="event_date" required
                                       value="<?= $event['event_date'] ?? '' ?>"
                                       min="<?= date('Y-m-d') ?>">
                                <small class="text-muted">Select a future date for the event</small>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label for="event_time" class="form-label">Event Time</label>
                                <input type="time" class="form-control" id="event_time" name="event_time"
                                       value="<?= $event['event_time'] ?? '' ?>">
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-8 mb-3">
                                <label for="location" class="form-label">Location *</label>
                                <input type="text" class="form-control" id="location" name="location" required
                                       value="<?= htmlspecialchars($event['location'] ?? '') ?>"
                                       placeholder="e.g., Main Auditorium, Building A">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label for="capacity" class="form-label">Capacity</label>
                                <input type="number" class="form-control" id="capacity" name="capacity" min="0"
                                       value="<?= $event['capacity'] ?? 100 ?>"
                                       placeholder="Max participants">
                                <small class="text-muted">Registration closes 1 day before event</small>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label for="image" class="form-label">Event Image</label>
                            <?php if ($event && $event['image']): ?>
                                <div class="mb-2">
                                    <img src="/casptone-atms/public/uploads/events/<?= htmlspecialchars($event['image']) ?>" 
                                         alt="Current Image" class="img-thumbnail" style="max-width: 300px; height: auto;">
                                    <p class="text-muted small mt-2">Current image (upload new to replace)</p>
                                </div>
                            <?php endif; ?>
                            <input type="file" class="form-control" id="image" name="image" accept="image/*">
                            <small class="text-muted">Upload an event banner or poster. JPG, PNG, or GIF. Max 5MB.</small>
                        </div>
                        
                        <hr>
                        
                        <div class="d-flex justify-content-between">
                            <a href="index.php" class="btn btn-secondary">
                                <i class="fas fa-times"></i> Cancel
                            </a>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save"></i> <?= $edit_id ? 'Update Event' : 'Create Event' ?>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </main>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
