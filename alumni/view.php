<?php
require_once __DIR__ . '/../init.php';
require_once INCLUDES_PATH . '/auth.php';
require_once '../includes/online_status.php';

requireLogin();

$pageTitle = 'Alumni Profile';

// Get alumni ID or user ID from URL
$alumni_id = $_GET['id'] ?? 0;
$user_id_param = $_GET['user_id'] ?? 0;

// Fetch alumni profile with course and user info
$sql = "SELECT ap.*, c.name as course_name, c.code as course_code, c.department, 
               c.degree_level, u.email, u.status as user_status, u.role as user_role, ap.is_verified
        FROM alumni_profiles ap
        JOIN courses c ON ap.course_id = c.id
        JOIN users u ON ap.user_id = u.id
        WHERE ";

// Support both profile ID and user ID
if ($user_id_param > 0) {
    $sql .= "ap.user_id = ?";
    $alumni = fetchOne($conn, $sql, "i", [$user_id_param]);
} else {
    $sql .= "ap.id = ?";
    $alumni = fetchOne($conn, $sql, "i", [$alumni_id]);
}

if (!$alumni) {
    header('Location: ' . baseUrl('dashboard.php'));
    exit();
}

// Access control: Only admins, the profile owner, or classmates can view
if (!isAdmin() && getUserId() != $alumni['user_id']) {
    // Check if viewer is a classmate (same batch year)
    $viewer_profile = fetchOne($conn, "SELECT batch_year FROM alumni_profiles WHERE user_id = ?", "i", [getUserId()]);
    
    // Allow if profile being viewed is an admin
    if ($alumni['user_role'] === 'admin') {
        // Admins can be viewed by everyone
    }
    // Check if same batch year
    elseif (!$viewer_profile || !isset($viewer_profile['batch_year']) || $viewer_profile['batch_year'] != $alumni['batch_year']) {
        // Not a classmate, redirect to 403
        header('Location: ' . baseUrl('403.php'));
        exit();
    }
}

// Get user's online status
$online_status = getUserOnlineStatus($conn, $alumni['user_id'], 5);

// Fetch employment history
$employment_sql = "SELECT * FROM employment_history 
                   WHERE alumni_id = ? 
                   ORDER BY is_current DESC, start_date DESC";
$employment = fetchAll($conn, $employment_sql, "i", [$alumni_id]);

// Log activity
logActivity($conn, getUserId(), 'view_profile', "Viewed alumni profile: {$alumni['first_name']} {$alumni['last_name']}", 'alumni_profiles', $alumni_id);

include '../includes/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <?php include '../includes/sidebar.php'; ?>
        
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2">
                    <i class="fas fa-user-graduate text-primary"></i> Alumni Profile
                </h1>
                <div class="btn-toolbar mb-2 mb-md-0">
                    <a href="index.php" class="btn btn-sm btn-outline-secondary">
                        <i class="fas fa-arrow-left"></i> Back to Directory
                    </a>
                    <?php if (isAdmin()): ?>
                        <a href="../admin/edit-alumni.php?id=<?= $alumni['user_id'] ?>" class="btn btn-sm btn-primary ms-2">
                            <i class="fas fa-edit"></i> Edit Profile
                        </a>
                    <?php elseif (getUserId() == $alumni['user_id']): ?>
                        <a href="../profile.php?edit=1" class="btn btn-sm btn-primary ms-2">
                            <i class="fas fa-edit"></i> Edit Profile
                        </a>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Profile Header -->
            <div class="card mb-4">
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-3 text-center">
                            <div class="profile-photo-container position-relative d-inline-block mb-3">
                                <?php if ($alumni['photo']): ?>
                                    <img src="<?= uploadUrl('photos/' . htmlspecialchars($alumni['photo'])) ?>" 
                                         class="img-fluid rounded-circle profile-img" alt="Profile Photo">
                                <?php else: ?>
                                    <div class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center mx-auto" 
                                         style="width: 150px; height: 150px; font-size: 60px; font-weight: bold;">
                                        <?= strtoupper(substr($alumni['first_name'], 0, 1)) ?>
                                    </div>
                                <?php endif; ?>
                                <?php if ($online_status['is_online']): ?>
                                    <span class="status-indicator-large bg-success" title="Online now"></span>
                                <?php endif; ?>
                            </div>
                            
                            <?php if ($alumni['user_status'] === 'active' || $alumni['is_verified']): ?>
                                <div class="mb-2">
                                    <span class="badge bg-success">
                                        <i class="fas fa-check-circle"></i> Verified
                                    </span>
                                </div>
                            <?php endif; ?>
                            
                            <!-- Social Links -->
                            <div class="mt-3">
                                <?php if ($alumni['linkedin_url'] && $alumni['linkedin_url'] != '0'): ?>
                                    <a href="<?= htmlspecialchars($alumni['linkedin_url']) ?>" target="_blank" class="btn btn-sm btn-outline-primary me-1">
                                        <i class="fab fa-linkedin"></i>
                                    </a>
                                <?php endif; ?>
                                <?php if ($alumni['facebook_url'] && $alumni['facebook_url'] != '0'): ?>
                                    <a href="<?= htmlspecialchars($alumni['facebook_url']) ?>" target="_blank" class="btn btn-sm btn-outline-primary me-1">
                                        <i class="fab fa-facebook"></i>
                                    </a>
                                <?php endif; ?>
                                <?php if ($alumni['twitter_url'] && $alumni['twitter_url'] != '0'): ?>
                                    <a href="<?= htmlspecialchars($alumni['twitter_url']) ?>" target="_blank" class="btn btn-sm btn-outline-info me-1">
                                        <i class="fab fa-twitter"></i>
                                    </a>
                                <?php endif; ?>
                                <?php if ($alumni['website_url'] && $alumni['website_url'] != '0'): ?>
                                    <a href="<?= htmlspecialchars($alumni['website_url']) ?>" target="_blank" class="btn btn-sm btn-outline-secondary">
                                        <i class="fas fa-globe"></i>
                                    </a>
                                <?php endif; ?>
                            </div>
                            
                        </div>
                        
                        <div class="col-md-9">
                            <div class="d-flex align-items-center gap-2 mb-2">
                                <h2 class="mb-0">
                                    <?= htmlspecialchars($alumni['first_name'] . ' ' . $alumni['last_name']) ?>
                                    <?php if ($alumni['middle_name']): ?>
                                        <?= htmlspecialchars($alumni['middle_name'][0]) ?>.
                                    <?php endif; ?>
                                </h2>
                                <?php if ($online_status['is_online']): ?>
                                    <span class="badge bg-success">
                                        <i class="fas fa-circle" style="font-size: 0.5rem;"></i> Online
                                    </span>
                                <?php elseif ($online_status['last_activity']): ?>
                                    <span class="badge bg-secondary" title="Last seen: <?= getRelativeTime($online_status['last_activity']) ?>">
                                        <i class="fas fa-circle" style="font-size: 0.5rem;"></i> Offline
                                    </span>
                                <?php endif; ?>
                            </div>
                            
                            <?php if ($alumni['is_employed'] && $alumni['current_position']): ?>
                                <h5 class="text-primary mb-1">
                                    <i class="fas fa-briefcase"></i> <?= htmlspecialchars($alumni['current_position']) ?>
                                </h5>
                            <?php endif; ?>
                            
                            <?php if ($alumni['current_company']): ?>
                                <p class="text-muted mb-3">
                                    <i class="fas fa-building"></i> <?= htmlspecialchars($alumni['current_company']) ?>
                                </p>
                            <?php endif; ?>
                            
                            <hr>
                            
                            <div class="row">
                                <div class="col-md-6">
                                    <p class="mb-2">
                                        <strong><i class="fas fa-id-card text-primary"></i> Student ID:</strong> 
                                        <?= htmlspecialchars($alumni['student_id']) ?>
                                    </p>
                                    <p class="mb-2">
                                        <strong><i class="fas fa-graduation-cap text-primary"></i> Course:</strong> 
                                        <?= htmlspecialchars($alumni['course_name']) ?> (<?= htmlspecialchars($alumni['course_code']) ?>)
                                    </p>
                                    <p class="mb-2">
                                        <strong><i class="fas fa-calendar text-primary"></i> Batch:</strong> 
                                        Class of <?= $alumni['batch_year'] ?>
                                    </p>
                                    <p class="mb-2">
                                        <strong><i class="fas fa-certificate text-primary"></i> Graduated:</strong> 
                                        <?= $alumni['graduation_date'] ? date('F Y', strtotime($alumni['graduation_date'])) : 'N/A' ?>
                                    </p>
                                </div>
                                
                                <div class="col-md-6">
                                    <?php if ($alumni['phone']): ?>
                                        <p class="mb-2">
                                            <strong><i class="fas fa-phone text-primary"></i> Phone:</strong> 
                                            <?= htmlspecialchars($alumni['phone']) ?>
                                        </p>
                                    <?php endif; ?>
                                    <p class="mb-2">
                                        <strong><i class="fas fa-envelope text-primary"></i> Email:</strong> 
                                        <a href="mailto:<?= htmlspecialchars($alumni['email']) ?>">
                                            <?= htmlspecialchars($alumni['email']) ?>
                                        </a>
                                    </p>
                                    <?php if ($alumni['city'] || $alumni['country']): ?>
                                        <p class="mb-2">
                                            <strong><i class="fas fa-map-marker-alt text-primary"></i> Location:</strong> 
                                            <?= htmlspecialchars(implode(', ', array_filter([$alumni['city'], $alumni['state'], $alumni['country']]))) ?>
                                        </p>
                                    <?php endif; ?>
                                    <?php if ($alumni['gender']): ?>
                                        <p class="mb-2">
                                            <strong><i class="fas fa-user text-primary"></i> Gender:</strong> 
                                            <?= htmlspecialchars($alumni['gender']) ?>
                                        </p>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <?php if ($alumni['bio']): ?>
                                <hr>
                                <h6 class="text-primary"><i class="fas fa-info-circle"></i> About</h6>
                                <p><?= nl2br(htmlspecialchars($alumni['bio'])) ?></p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Employment History -->
            <?php if (!empty($employment)): ?>
            <div class="card mb-4">
                <div class="card-header bg-white">
                    <h5 class="mb-0"><i class="fas fa-briefcase text-primary"></i> Employment History</h5>
                </div>
                <div class="card-body">
                    <div class="timeline">
                        <?php foreach ($employment as $job): ?>
                            <div class="mb-4 pb-3 border-bottom">
                                <div class="d-flex justify-content-between">
                                    <h6 class="mb-1">
                                        <?= htmlspecialchars($job['position']) ?>
                                        <?php if ($job['is_current']): ?>
                                            <span class="badge bg-success ms-2">Current</span>
                                        <?php endif; ?>
                                    </h6>
                                    <span class="text-muted small">
                                        <?= date('M Y', strtotime($job['start_date'])) ?> - 
                                        <?= $job['end_date'] ? date('M Y', strtotime($job['end_date'])) : 'Present' ?>
                                    </span>
                                </div>
                                <p class="text-primary mb-2">
                                    <i class="fas fa-building"></i> <?= htmlspecialchars($job['company_name']) ?>
                                </p>
                                <p class="text-muted small mb-2">
                                    <i class="fas fa-tag"></i> <?= htmlspecialchars($job['employment_type']) ?>
                                    <?php if ($job['location']): ?>
                                        | <i class="fas fa-map-marker-alt"></i> <?= htmlspecialchars($job['location']) ?>
                                    <?php endif; ?>
                                </p>
                                <?php if ($job['description']): ?>
                                    <p class="mb-1"><?= nl2br(htmlspecialchars($job['description'])) ?></p>
                                <?php endif; ?>
                                <?php if ($job['achievements']): ?>
                                    <div class="mt-2">
                                        <strong class="text-success">Key Achievements:</strong>
                                        <p class="mb-0"><?= nl2br(htmlspecialchars($job['achievements'])) ?></p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- Skills & Achievements -->
            <div class="row">
                <?php if ($alumni['skills']): ?>
                <div class="col-md-6 mb-4">
                    <div class="card h-100">
                        <div class="card-header bg-white">
                            <h5 class="mb-0"><i class="fas fa-cogs text-primary"></i> Skills</h5>
                        </div>
                        <div class="card-body">
                            <p><?= nl2br(htmlspecialchars($alumni['skills'])) ?></p>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                
                <?php if ($alumni['achievements']): ?>
                <div class="col-md-6 mb-4">
                    <div class="card h-100">
                        <div class="card-header bg-white">
                            <h5 class="mb-0"><i class="fas fa-trophy text-primary"></i> Achievements</h5>
                        </div>
                        <div class="card-body">
                            <p><?= nl2br(htmlspecialchars($alumni['achievements'])) ?></p>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </main>
    </div>
</div>

<style>
/* Profile Photo Container */
.profile-photo-container {
    position: relative;
    overflow: visible;
}

/* Large Online Status Indicator for Profile Page */
.status-indicator-large {
    position: absolute;
    bottom: 5px;
    right: 5px;
    width: 24px;
    height: 24px;
    border-radius: 50%;
    border: 4px solid white;
    box-shadow: 0 0 0 1px rgba(0, 0, 0, 0.15), 0 2px 6px rgba(0, 0, 0, 0.25);
    z-index: 10;
}

.profile-img {
    width: 150px;
    height: 150px;
    object-fit: cover;
    border: 4px solid white;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
}
</style>

<?php include '../includes/footer.php'; ?>
