<?php
require_once __DIR__ . '/../init.php';
require_once INCLUDES_PATH . '/auth.php';

requireAdmin();

$pageTitle = 'Reports & Analytics';

// Get filter parameters
$filter_batch = $_GET['batch'] ?? '';
$filter_course = $_GET['course'] ?? '';
$filter_employment = $_GET['employment'] ?? '';

// Build WHERE clauses for filters
$where_conditions = [];
$filter_params = [];
$filter_types = '';

if (!empty($filter_batch)) {
    $where_conditions[] = "ap.batch_year = ?";
    $filter_params[] = $filter_batch;
    $filter_types .= "i";
}

if (!empty($filter_course)) {
    $where_conditions[] = "ap.course_id = ?";
    $filter_params[] = $filter_course;
    $filter_types .= "i";
}

if (!empty($filter_employment)) {
    if ($filter_employment == 'employed') {
        $where_conditions[] = "ap.is_employed = 1";
    } elseif ($filter_employment == 'unemployed') {
        $where_conditions[] = "(ap.is_employed = 0 OR ap.is_employed IS NULL)";
    }
}

$where_clause = !empty($where_conditions) ? "WHERE " . implode(" AND ", $where_conditions) : "";

// Get available batches and courses for filter dropdowns
$available_batches = fetchAll($conn, "SELECT DISTINCT batch_year FROM alumni_profiles WHERE batch_year IS NOT NULL ORDER BY batch_year DESC");
$available_courses = fetchAll($conn, "SELECT id, name, code FROM courses WHERE status = 'active' ORDER BY name");

// Get statistics using database views and queries with filters
if (!empty($where_clause)) {
    // Custom queries with filters
    $alumni_by_batch = fetchAll($conn, 
        "SELECT batch_year, COUNT(*) as total_alumni 
         FROM alumni_profiles ap 
         $where_clause 
         GROUP BY batch_year 
         ORDER BY batch_year DESC",
        $filter_types, $filter_params);
    
    $alumni_by_course = fetchAll($conn, 
        "SELECT c.name as course_name, COUNT(*) as total_alumni 
         FROM alumni_profiles ap 
         INNER JOIN courses c ON ap.course_id = c.id 
         $where_clause 
         GROUP BY c.id, c.name 
         ORDER BY total_alumni DESC",
        $filter_types, $filter_params);
} else {
    // Use views when no filters
    $alumni_by_batch = fetchAll($conn, "SELECT * FROM v_alumni_by_batch ORDER BY batch_year DESC");
    $alumni_by_course = fetchAll($conn, "SELECT * FROM v_alumni_by_course ORDER BY total_alumni DESC");
}

// User statistics with filters (CALCULATE THIS FIRST)
if (!empty($where_clause)) {
    $user_stats = [
        'total' => fetchOne($conn, "SELECT COUNT(DISTINCT u.id) as count FROM users u INNER JOIN alumni_profiles ap ON u.id = ap.user_id $where_clause", $filter_types, $filter_params)['count'],
        'active' => fetchOne($conn, "SELECT COUNT(DISTINCT u.id) as count FROM users u INNER JOIN alumni_profiles ap ON u.id = ap.user_id $where_clause AND u.status = 'active'", $filter_types, $filter_params)['count'],
        'pending' => fetchOne($conn, "SELECT COUNT(DISTINCT u.id) as count FROM users u INNER JOIN alumni_profiles ap ON u.id = ap.user_id $where_clause AND u.status = 'pending'", $filter_types, $filter_params)['count'],
        'alumni' => fetchOne($conn, "SELECT COUNT(DISTINCT u.id) as count FROM users u INNER JOIN alumni_profiles ap ON u.id = ap.user_id $where_clause AND u.role = 'alumni'", $filter_types, $filter_params)['count']
    ];
} else {
    $user_stats = [
        'total' => fetchOne($conn, "SELECT COUNT(*) as count FROM users")['count'],
        'active' => fetchOne($conn, "SELECT COUNT(*) as count FROM users WHERE status = 'active'")['count'],
        'pending' => fetchOne($conn, "SELECT COUNT(*) as count FROM users WHERE status = 'pending'")['count'],
        'alumni' => fetchOne($conn, "SELECT COUNT(*) as count FROM users WHERE role = 'alumni'")['count']
    ];
}

// Course/Job Match Statistics (Main Purpose of System)
if (!empty($where_clause)) {
    $course_match_stats = [
        'employed' => fetchOne($conn, 
            "SELECT COUNT(*) as count FROM alumni_profiles ap $where_clause AND is_employed = 1", 
            $filter_types, $filter_params)['count'],
        'matched' => fetchOne($conn, 
            "SELECT COUNT(*) as count FROM alumni_profiles ap $where_clause AND is_employed = 1 AND course_job_match = 1", 
            $filter_types, $filter_params)['count'],
        'mismatched' => fetchOne($conn, 
            "SELECT COUNT(*) as count FROM alumni_profiles ap $where_clause AND is_employed = 1 AND course_job_match = 0", 
            $filter_types, $filter_params)['count'],
        'unemployed' => fetchOne($conn, 
            "SELECT COUNT(*) as count FROM alumni_profiles ap $where_clause AND (is_employed = 0 OR is_employed IS NULL)", 
            $filter_types, $filter_params)['count']
    ];
} else {
    $course_match_stats = [
        'employed' => fetchOne($conn, "SELECT COUNT(*) as count FROM alumni_profiles WHERE is_employed = 1")['count'],
        'matched' => fetchOne($conn, "SELECT COUNT(*) as count FROM alumni_profiles WHERE is_employed = 1 AND course_job_match = 1")['count'],
        'mismatched' => fetchOne($conn, "SELECT COUNT(*) as count FROM alumni_profiles WHERE is_employed = 1 AND course_job_match = 0")['count'],
        'unemployed' => fetchOne($conn, "SELECT COUNT(*) as count FROM alumni_profiles WHERE is_employed = 0 OR is_employed IS NULL")['count']
    ];
}

// Calculate percentages (NOW $user_stats is defined)
$total_alumni_count = $user_stats['alumni'];
$course_match_stats['employed_percentage'] = $total_alumni_count > 0 ? round(($course_match_stats['employed'] / $total_alumni_count) * 100, 1) : 0;
$course_match_stats['unemployed_percentage'] = $total_alumni_count > 0 ? round(($course_match_stats['unemployed'] / $total_alumni_count) * 100, 1) : 0;

if ($course_match_stats['employed'] > 0) {
    $course_match_stats['matched_percentage'] = round(($course_match_stats['matched'] / $course_match_stats['employed']) * 100, 1);
    $course_match_stats['mismatched_percentage'] = round(($course_match_stats['mismatched'] / $course_match_stats['employed']) * 100, 1);
} else {
    $course_match_stats['matched_percentage'] = 0;
    $course_match_stats['mismatched_percentage'] = 0;
}

include '../includes/header.php';
?>

<style>
@media print {
    .no-print {
        display: none !important;
    }
    .sidebar {
        display: none !important;
    }
    main {
        margin-left: 0 !important;
        max-width: 100% !important;
    }
    .btn-toolbar {
        display: none !important;
    }
}

.stat-card {
    border-radius: 12px;
    transition: transform 0.2s ease, box-shadow 0.2s ease;
}

.stat-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 8px 25px rgba(0,0,0,0.15) !important;
}

.clickable-stat {
    cursor: pointer;
    transition: all 0.2s ease;
}

.clickable-stat:hover {
    transform: scale(1.05);
    box-shadow: 0 8px 20px rgba(0,0,0,0.2) !important;
}

.table-card {
    border-radius: 10px;
    border: none;
    box-shadow: 0 2px 10px rgba(0,0,0,0.08);
}

.clickable-batch {
    cursor: pointer;
    transition: background-color 0.2s ease;
}

.clickable-batch:hover {
    background-color: #f0f9ff !important;
}
</style>

<div class="container-fluid">
    <div class="row">
        <?php include '../includes/sidebar.php'; ?>
        
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2"><i class="fas fa-chart-bar text-primary"></i> Reports & Analytics</h1>
            </div>
            
            <!-- Filters -->
            <div class="card mb-4">
                <div class="card-body">
                    <form method="GET" action="" id="filterForm">
                        <div class="row g-3 align-items-end">
                            <div class="col-md-4">
                                <label for="batch" class="form-label">
                                    <i class="fas fa-calendar"></i> Filter by Batch Year
                                </label>
                                <select name="batch" id="batch" class="form-select" onchange="this.form.submit()">
                                    <option value="">All Batches</option>
                                    <?php foreach ($available_batches as $batch): ?>
                                        <option value="<?= $batch['batch_year'] ?>" <?= $filter_batch == $batch['batch_year'] ? 'selected' : '' ?>>
                                            <?= $batch['batch_year'] ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label for="course" class="form-label">
                                    <i class="fas fa-book"></i> Filter by Course
                                </label>
                                <select name="course" id="course" class="form-select" onchange="this.form.submit()">
                                    <option value="">All Courses</option>
                                    <?php foreach ($available_courses as $course): ?>
                                        <option value="<?= $course['id'] ?>" <?= $filter_course == $course['id'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($course['name']) ?> (<?= htmlspecialchars($course['code']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label for="employment" class="form-label">
                                    <i class="fas fa-briefcase"></i> Filter by Employment Status
                                </label>
                                <select name="employment" id="employment" class="form-select" onchange="this.form.submit()">
                                    <option value="">All Status</option>
                                    <option value="employed" <?= $filter_employment == 'employed' ? 'selected' : '' ?>>Employed</option>
                                    <option value="unemployed" <?= $filter_employment == 'unemployed' ? 'selected' : '' ?>>Unemployed</option>
                                </select>
                            </div>
                        </div>
                        <?php if (!empty($filter_batch) || !empty($filter_course) || !empty($filter_employment)): ?>
                            <div class="mt-3">
                                <strong>Active Filters:</strong>
                                <?php if (!empty($filter_batch)): ?>
                                    <span class="badge bg-primary">Batch: <?= $filter_batch ?></span>
                                <?php endif; ?>
                                <?php if (!empty($filter_course)): ?>
                                    <?php 
                                    $selected_course = array_filter($available_courses, function($c) use ($filter_course) {
                                        return $c['id'] == $filter_course;
                                    });
                                    $selected_course = reset($selected_course);
                                    ?>
                                    <span class="badge bg-primary">Course: <?= htmlspecialchars($selected_course['name'] ?? '') ?></span>
                                <?php endif; ?>
                                <?php if (!empty($filter_employment)): ?>
                                    <span class="badge bg-primary">Employment: <?= ucfirst($filter_employment) ?></span>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </form>
                </div>
            </div>
            
            <!-- Quick Stats Overview -->
            <div class="row mb-4">
                <div class="col-md-6">
                    <div class="card stat-card text-white" style="background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%); box-shadow: 0 4px 15px rgba(34, 197, 94, 0.3);">
                        <div class="card-body">
                            <h6 class="card-title">Total Users</h6>
                            <h2 class="display-6"><?= $user_stats['total'] ?></h2>
                            <small><?= $user_stats['active'] ?> active, <?= $user_stats['pending'] ?> pending</small>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card stat-card text-white" style="background: linear-gradient(135deg, #16a34a 0%, #15803d 100%); box-shadow: 0 4px 15px rgba(22, 163, 74, 0.3);">
                        <div class="card-body">
                            <h6 class="card-title">Total Alumni</h6>
                            <h2 class="display-6"><?= $user_stats['alumni'] ?></h2>
                            <small><?= count($alumni_by_course) ?> different programs</small>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Course/Job Match Overview (Main System Purpose) -->
            <div class="row mb-4">
                <div class="col-md-12">
                    <div class="card stat-card" style="border: 2px solid #22c55e;" id="employmentSection">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="fas fa-briefcase"></i> Course & Job Alignment Analysis</h5>
                            <small>Primary System Purpose: Track if alumni jobs match their educational background</small>
                        </div>
                        <div class="card-body">
                            <div class="row text-center">
                                <div class="col-md-3">
                                    <div class="card border-success clickable-stat" onclick="showAlumniList('matched')" title="Click to view alumni">
                                        <div class="card-body">
                                            <h2 class="text-success" style="font-size: 3rem;"><?= $course_match_stats['matched'] ?></h2>
                                            <h6 class="text-muted mb-1">Job Matches Course</h6>
                                            <div class="progress" style="height: 25px;">
                                                <div class="progress-bar bg-success" style="width: <?= $course_match_stats['matched_percentage'] ?>%">
                                                    <strong><?= $course_match_stats['matched_percentage'] ?>%</strong>
                                                </div>
                                            </div>
                                            <small class="text-muted">of employed alumni</small>
                                            <div class="mt-2"><small class="text-success"><i class="fas fa-hand-pointer"></i> Click to view</small></div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="card border-danger clickable-stat" onclick="showAlumniList('mismatched')" title="Click to view alumni">
                                        <div class="card-body">
                                            <h2 class="text-danger" style="font-size: 3rem;"><?= $course_match_stats['mismatched'] ?></h2>
                                            <h6 class="text-muted mb-1">Job Doesn't Match</h6>
                                            <div class="progress" style="height: 25px;">
                                                <div class="progress-bar bg-danger" style="width: <?= $course_match_stats['mismatched_percentage'] ?>%">
                                                    <strong><?= $course_match_stats['mismatched_percentage'] ?>%</strong>
                                                </div>
                                            </div>
                                            <small class="text-muted">of employed alumni</small>
                                            <div class="mt-2"><small class="text-danger"><i class="fas fa-hand-pointer"></i> Click to view</small></div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="card border-primary clickable-stat" onclick="showAlumniList('employed')" title="Click to view alumni">
                                        <div class="card-body">
                                            <h2 class="text-primary" style="font-size: 3rem;"><?= $course_match_stats['employed'] ?></h2>
                                            <h6 class="text-muted mb-1">Currently Employed</h6>
                                            <div class="progress" style="height: 25px;">
                                                <div class="progress-bar bg-primary" style="width: <?= $course_match_stats['employed_percentage'] ?>%">
                                                    <strong><?= $course_match_stats['employed_percentage'] ?>%</strong>
                                                </div>
                                            </div>
                                            <small class="text-muted">of total alumni</small>
                                            <div class="mt-2"><small class="text-primary"><i class="fas fa-hand-pointer"></i> Click to view</small></div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="card border-secondary clickable-stat" onclick="showAlumniList('unemployed')" title="Click to view alumni">
                                        <div class="card-body">
                                            <h2 class="text-secondary" style="font-size: 3rem;"><?= $course_match_stats['unemployed'] ?></h2>
                                            <h6 class="text-muted mb-1">Unemployed/Unknown</h6>
                                            <div class="progress" style="height: 25px;">
                                                <div class="progress-bar bg-secondary" style="width: <?= $course_match_stats['unemployed_percentage'] ?>%">
                                                    <strong><?= $course_match_stats['unemployed_percentage'] ?>%</strong>
                                                </div>
                                            </div>
                                            <small class="text-muted">of total alumni</small>
                                            <div class="mt-2"><small class="text-secondary"><i class="fas fa-hand-pointer"></i> Click to view</small></div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <?php if ($course_match_stats['employed'] > 0): ?>
                            <div class="row mt-4">
                                <div class="col-md-12">
                                    <div class="alert alert-info mb-0">
                                        <i class="fas fa-info-circle"></i> <strong>Analysis:</strong>
                                        Out of <?= $course_match_stats['employed'] ?> employed alumni, 
                                        <strong class="text-success"><?= $course_match_stats['matched'] ?> (<?= $course_match_stats['matched_percentage'] ?>%)</strong> are working in jobs that match their course, 
                                        while <strong class="text-danger"><?= $course_match_stats['mismatched'] ?> (<?= $course_match_stats['mismatched_percentage'] ?>%)</strong> are in different fields.
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Alumni by Batch Year -->
            <div class="row mb-4">
                <div class="col-md-6">
                    <div class="card table-card" id="batchYearSection">
                        <div class="card-header" style="background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%); border-bottom: 2px solid #e2e8f0;">
                            <h6 class="mb-0 fw-semibold text-dark"><i class="fas fa-graduation-cap text-primary"></i> Alumni by Batch Year</h6>
                        </div>
                        <div class="card-body p-0">
                            <?php if (empty($alumni_by_batch)): ?>
                                <p class="text-muted text-center py-4">No data available</p>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table table-hover mb-0">
                                        <thead style="background-color: #f8fafc;">
                                            <tr>
                                                <th class="fw-semibold" style="padding: 14px 20px;">Batch Year</th>
                                                <th class="fw-semibold text-center" style="padding: 14px 20px;">Alumni Count</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($alumni_by_batch as $batch): ?>
                                                <tr class="clickable-batch" onclick="showBatchYearAlumni(<?= $batch['batch_year'] ?>)" title="Click to view alumni">
                                                    <td style="padding: 12px 20px;">
                                                        <strong class="text-dark">
                                                            <i class="fas fa-calendar-alt text-primary me-2"></i>
                                                            <?= $batch['batch_year'] ?>
                                                        </strong>
                                                        <small class="text-muted ms-2"><i class="fas fa-hand-pointer"></i> Click to view</small>
                                                    </td>
                                                    <td class="text-center" style="padding: 12px 20px;">
                                                        <span class="badge bg-primary" style="font-size: 0.9rem; padding: 6px 12px;"><?= $batch['total_alumni'] ?></span>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                
                <!-- Alumni by Course -->
                <div class="col-md-6">
                    <div class="card table-card" id="byCourseSection">
                        <div class="card-header" style="background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%); border-bottom: 2px solid #e2e8f0;">
                            <h6 class="mb-0 fw-semibold text-dark"><i class="fas fa-book text-success"></i> Alumni by Course</h6>
                        </div>
                        <div class="card-body p-0">
                            <?php if (empty($alumni_by_course)): ?>
                                <p class="text-muted text-center py-4">No data available</p>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table table-hover mb-0">
                                        <thead style="background-color: #f8fafc;">
                                            <tr>
                                                <th class="fw-semibold" style="padding: 14px 20px;">Course</th>
                                                <th class="fw-semibold text-center" style="padding: 14px 20px;">Alumni Count</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($alumni_by_course as $course): ?>
                                                <tr>
                                                    <td style="padding: 12px 20px;">
                                                        <strong class="text-dark"><?= htmlspecialchars($course['course_name']) ?></strong>
                                                    </td>
                                                    <td class="text-center" style="padding: 12px 20px;">
                                                        <span class="badge bg-success" style="font-size: 0.9rem; padding: 6px 12px;"><?= $course['total_alumni'] ?></span>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
</div>

<!-- Alumni Details Modal -->
<div class="modal fade" id="alumniListModal" tabindex="-1" aria-labelledby="alumniListModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="alumniListModalLabel">
                    <i class="fas fa-users"></i> <span id="modalTitle"></span>
                </h5>
                <div>
                    <button class="btn btn-sm btn-outline-primary me-2" id="printModalBtn" onclick="printModalContent()" style="display: none;">
                        <i class="fas fa-print"></i> Print Report
                    </button>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
            </div>
            <div class="modal-body" id="alumniListContent">
                <div class="text-center py-5">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <p class="mt-3 text-muted">Loading alumni data...</p>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function printSection(sectionId) {
    const section = document.getElementById(sectionId);
    if (!section) return;
    
    const printWindow = window.open('', '', 'height=600,width=800');
    printWindow.document.write('<html><head><title>Print Report</title>');
    printWindow.document.write('<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">');
    printWindow.document.write('<style>');
    printWindow.document.write('body { padding: 20px; }');
    printWindow.document.write('.no-print { display: none !important; }');
    printWindow.document.write('.clickable-stat { cursor: default; }');
    printWindow.document.write('.clickable-stat:hover { transform: none; box-shadow: none !important; }');
    printWindow.document.write('</style>');
    printWindow.document.write('</head><body>');
    printWindow.document.write('<h3 class="mb-4">Alumni Tracking Management System - Report</h3>');
    printWindow.document.write(section.outerHTML);
    printWindow.document.write('</body></html>');
    printWindow.document.close();
    printWindow.focus();
    setTimeout(() => {
        printWindow.print();
        printWindow.close();
    }, 250);
}

function printModalContent() {
    const modalContent = document.getElementById('alumniListContent');
    const modalTitle = document.getElementById('modalTitle').textContent;
    if (!modalContent) return;
    
    const printWindow = window.open('', '', 'height=600,width=800');
    printWindow.document.write('<html><head><title>Print Report</title>');
    printWindow.document.write('<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">');
    printWindow.document.write('<style>');
    printWindow.document.write('body { padding: 20px; }');
    printWindow.document.write('table { width: 100%; }');
    printWindow.document.write('</style>');
    printWindow.document.write('</head><body>');
    printWindow.document.write('<h3 class="mb-4">' + modalTitle + '</h3>');
    printWindow.document.write(modalContent.innerHTML);
    printWindow.document.write('</body></html>');
    printWindow.document.close();
    printWindow.focus();
    setTimeout(() => {
        printWindow.print();
        printWindow.close();
    }, 250);
}

function showBatchYearAlumni(year) {
    const modalTitle = `Batch Year ${year} - All Alumni`;
    document.getElementById('modalTitle').textContent = modalTitle;
    
    // Show print button for batch year
    const printBtn = document.getElementById('printModalBtn');
    printBtn.style.display = 'inline-block';
    
    // Show modal
    const modal = new bootstrap.Modal(document.getElementById('alumniListModal'));
    modal.show();
    
    // Get current filters
    const urlParams = new URLSearchParams(window.location.search);
    const course = urlParams.get('course') || '';
    
    // Fetch alumni data for specific batch year
    fetch(`get_alumni_by_category.php?category=batch_year&year=${year}&course=${course}`)
        .then(response => response.json())
        .then(data => {
            if (data.error) {
                document.getElementById('alumniListContent').innerHTML = `
                    <div class="alert alert-danger">
                        <i class="fas fa-exclamation-circle"></i> ${data.error}
                    </div>
                `;
                return;
            }
            
            if (data.alumni.length === 0) {
                document.getElementById('alumniListContent').innerHTML = `
                    <div class="text-center py-5">
                        <i class="fas fa-inbox fa-4x text-muted mb-3"></i>
                        <p class="text-muted">No alumni found for batch year ${year}</p>
                    </div>
                `;
                return;
            }
            
            let html = `
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead class="table-light">
                            <tr>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Course</th>
                                <th>Employment Status</th>
                                <th>Current Position</th>
                                <th>Company</th>
                            </tr>
                        </thead>
                        <tbody>
            `;
            
            data.alumni.forEach(alumni => {
                const employmentBadge = alumni.is_employed ? 
                    '<span class="badge bg-success">Employed</span>' : 
                    '<span class="badge bg-secondary">Unemployed</span>';
                const matchBadge = alumni.is_employed && alumni.course_job_match === 1 ? 
                    '<span class="badge bg-success ms-1">Match</span>' : 
                    alumni.is_employed && alumni.course_job_match === 0 ? 
                    '<span class="badge bg-danger ms-1">Mismatch</span>' : '';
                
                html += `
                    <tr>
                        <td><strong>${alumni.first_name} ${alumni.last_name}</strong></td>
                        <td><small class="text-muted">${alumni.email || 'N/A'}</small></td>
                        <td>${alumni.course_name || 'N/A'}</td>
                        <td>${employmentBadge} ${matchBadge}</td>
                        <td>${alumni.current_position || 'N/A'}</td>
                        <td>${alumni.current_company || 'N/A'}</td>
                    </tr>
                `;
            });
            
            html += `
                        </tbody>
                    </table>
                </div>
                <div class="mt-3 text-muted">
                    <small>Total: ${data.alumni.length} alumni</small>
                </div>
            `;
            
            document.getElementById('alumniListContent').innerHTML = html;
        })
        .catch(error => {
            console.error('Error:', error);
            document.getElementById('alumniListContent').innerHTML = `
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-circle"></i> Failed to load alumni data. Please try again.
                </div>
            `;
        });
}

function showAlumniList(category) {
    const titles = {
        'matched': 'Alumni with Jobs Matching Their Course',
        'mismatched': 'Alumni with Jobs Not Matching Their Course',
        'employed': 'Currently Employed Alumni',
        'unemployed': 'Unemployed/Unknown Status Alumni'
    };
    
    document.getElementById('modalTitle').textContent = titles[category];
    
    // Show/hide print button based on category
    const printBtn = document.getElementById('printModalBtn');
    if (category === 'employed' || category === 'unemployed' || category === 'batch_year') {
        printBtn.style.display = 'inline-block';
    } else {
        printBtn.style.display = 'none';
    }
    
    // Show modal
    const modal = new bootstrap.Modal(document.getElementById('alumniListModal'));
    modal.show();
    
    // Get current filters
    const urlParams = new URLSearchParams(window.location.search);
    const batch = urlParams.get('batch') || '';
    const course = urlParams.get('course') || '';
    
    // Fetch alumni data
    fetch(`get_alumni_by_category.php?category=${category}&batch=${batch}&course=${course}`)
        .then(response => response.json())
        .then(data => {
            if (data.error) {
                document.getElementById('alumniListContent').innerHTML = `
                    <div class="alert alert-danger">
                        <i class="fas fa-exclamation-circle"></i> ${data.error}
                    </div>
                `;
                return;
            }
            
            if (data.alumni.length === 0) {
                document.getElementById('alumniListContent').innerHTML = `
                    <div class="text-center py-5">
                        <i class="fas fa-inbox fa-4x text-muted mb-3"></i>
                        <p class="text-muted">No alumni found in this category</p>
                    </div>
                `;
                return;
            }
            
            let html = `
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead class="table-light">
                            <tr>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Course</th>
                                <th>Batch Year</th>
                                ${category !== 'unemployed' ? '<th>Current Position</th><th>Company</th>' : ''}
                            </tr>
                        </thead>
                        <tbody>
            `;
            
            data.alumni.forEach(alumni => {
                html += `
                    <tr>
                        <td>
                            <strong>${alumni.first_name} ${alumni.last_name}</strong>
                            ${alumni.is_employed && alumni.course_job_match === 1 ? '<span class="badge bg-success ms-2">Match</span>' : ''}
                            ${alumni.is_employed && alumni.course_job_match === 0 ? '<span class="badge bg-danger ms-2">Mismatch</span>' : ''}
                        </td>
                        <td><small class="text-muted">${alumni.email || 'N/A'}</small></td>
                        <td>${alumni.course_name || 'N/A'}</td>
                        <td><span class="badge bg-secondary">${alumni.batch_year || 'N/A'}</span></td>
                        ${category !== 'unemployed' ? `
                            <td>${alumni.current_position || 'N/A'}</td>
                            <td>${alumni.current_company || 'N/A'}</td>
                        ` : ''}
                    </tr>
                `;
            });
            
            html += `
                        </tbody>
                    </table>
                </div>
                <div class="mt-3 text-muted">
                    <small>Total: ${data.alumni.length} alumni</small>
                </div>
            `;
            
            document.getElementById('alumniListContent').innerHTML = html;
        })
        .catch(error => {
            console.error('Error:', error);
            document.getElementById('alumniListContent').innerHTML = `
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-circle"></i> Failed to load alumni data. Please try again.
                </div>
            `;
        });
}
</script>

<?php include '../includes/footer.php'; ?>
