<?php
/**
 * Profile Diagnostic Page
 * Check if alumni profile has required data
 */
require_once __DIR__ . '/init.php';
require_once INCLUDES_PATH . '/auth.php';

requireLogin();

// Get user info
$user_id = getUserId();
$user_role = getUserRole();
$user_email = getUserEmail();

// Get alumni profile
$profile = fetchOne($conn, "SELECT * FROM alumni_profiles WHERE user_id = ?", "i", [$user_id]);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profile Diagnostic</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { padding: 2rem; background: #f8f9fa; }
        .diagnostic-card { margin-bottom: 1.5rem; }
        .status-good { color: #22c55e; font-weight: bold; }
        .status-bad { color: #ef4444; font-weight: bold; }
        .status-warning { color: #f59e0b; font-weight: bold; }
        pre { background: #fff; padding: 1rem; border: 1px solid #dee2e6; border-radius: 0.375rem; }
    </style>
</head>
<body>
    <div class="container">
        <div class="card">
            <div class="card-header bg-primary text-white">
                <h3 class="mb-0"><i class="fas fa-stethoscope"></i> Alumni Profile Diagnostic</h3>
            </div>
            <div class="card-body">
                
                <!-- Session Info -->
                <div class="diagnostic-card">
                    <h5>📋 Session Information</h5>
                    <table class="table table-bordered">
                        <tr>
                            <th width="30%">User ID</th>
                            <td><?= $user_id ?></td>
                        </tr>
                        <tr>
                            <th>Email</th>
                            <td><?= htmlspecialchars($user_email) ?></td>
                        </tr>
                        <tr>
                            <th>Role</th>
                            <td><span class="badge bg-<?= $user_role === 'alumni' ? 'primary' : 'danger' ?>"><?= htmlspecialchars($user_role) ?></span></td>
                        </tr>
                    </table>
                </div>

                <!-- Profile Check -->
                <div class="diagnostic-card">
                    <h5>👤 Alumni Profile Check</h5>
                    <?php if ($profile): ?>
                        <p class="status-good">✅ Alumni profile exists</p>
                        
                        <table class="table table-bordered">
                            <tr>
                                <th width="30%">Profile ID</th>
                                <td><?= $profile['id'] ?></td>
                            </tr>
                            <tr>
                                <th>Full Name</th>
                                <td><?= htmlspecialchars($profile['first_name'] . ' ' . $profile['last_name']) ?></td>
                            </tr>
                            <tr>
                                <th>Student ID</th>
                                <td><?= htmlspecialchars($profile['student_id'] ?? 'Not set') ?></td>
                            </tr>
                            <tr>
                                <th>Batch Year</th>
                                <td>
                                    <?php if (!empty($profile['batch_year'])): ?>
                                        <span class="status-good">✅ <?= htmlspecialchars($profile['batch_year']) ?></span>
                                    <?php else: ?>
                                        <span class="status-bad">❌ NOT SET - This is why classmates.php redirects!</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <tr>
                                <th>Course ID</th>
                                <td>
                                    <?php if (!empty($profile['course_id'])): ?>
                                        <span class="status-good">✅ <?= $profile['course_id'] ?></span>
                                    <?php else: ?>
                                        <span class="status-warning">⚠️ Not set</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        </table>

                        <h6>Full Profile Data:</h6>
                        <pre><?php print_r($profile); ?></pre>

                    <?php else: ?>
                        <p class="status-bad">❌ No alumni profile found for this user!</p>
                        <div class="alert alert-danger">
                            <strong>Issue:</strong> You don't have an alumni_profiles record. 
                            This means you cannot access classmates.php.
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Diagnosis & Solution -->
                <div class="diagnostic-card">
                    <h5>🔍 Diagnosis & Solution</h5>
                    <?php if (!$profile): ?>
                        <div class="alert alert-danger">
                            <h6>Problem: No Alumni Profile</h6>
                            <p>Your account exists but doesn't have an alumni profile record.</p>
                            <strong>Solution:</strong>
                            <ol>
                                <li>Go to <a href="profile.php">Profile Page</a></li>
                                <li>Complete your profile information</li>
                                <li>Save the profile</li>
                            </ol>
                        </div>
                    <?php elseif (empty($profile['batch_year'])): ?>
                        <div class="alert alert-warning">
                            <h6>Problem: Missing Batch Year</h6>
                            <p>Your profile exists but the <strong>batch_year</strong> field is empty.</p>
                            <strong>Solution:</strong>
                            <ol>
                                <li>Go to <a href="profile.php">Profile Page</a></li>
                                <li>Fill in your <strong>Batch Year</strong> (e.g., 2025)</li>
                                <li>Save the profile</li>
                                <li>Try accessing classmates.php again</li>
                            </ol>
                            <p class="mt-3">
                                <a href="profile.php" class="btn btn-primary">
                                    <i class="fas fa-user-edit"></i> Update My Profile
                                </a>
                            </p>
                        </div>
                    <?php else: ?>
                        <div class="alert alert-success">
                            <h6>✅ All Checks Passed!</h6>
                            <p>Your profile has all required information. Classmates.php should work.</p>
                            <p>
                                <a href="classmates.php" class="btn btn-success">
                                    <i class="fas fa-user-friends"></i> Go to My Classmates
                                </a>
                            </p>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Actions -->
                <div class="mt-4">
                    <a href="dashboard.php" class="btn btn-secondary">
                        <i class="fas fa-arrow-left"></i> Back to Dashboard
                    </a>
                    <a href="profile.php" class="btn btn-primary">
                        <i class="fas fa-user-edit"></i> Edit Profile
                    </a>
                    <a href="classmates.php" class="btn btn-success">
                        <i class="fas fa-user-friends"></i> Try Classmates Page
                    </a>
                </div>

            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</body>
</html>
