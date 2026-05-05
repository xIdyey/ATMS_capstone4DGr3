<?php
require_once __DIR__ . '/init.php';
require_once INCLUDES_PATH . '/auth.php';

// Redirect if already logged in
if (isLoggedIn()) {
    header('Location: dashboard.php');
    exit();
}


// Get total counts for stats display
$totalAlumni = fetchOne($conn, "SELECT COUNT(*) as count FROM alumni_profiles ap LEFT JOIN users u ON ap.user_id = u.id WHERE u.status = 'active'")['count'] ?? 0;
$employedAlumni = fetchOne($conn, "SELECT COUNT(*) as count FROM alumni_profiles WHERE is_employed = TRUE")['count'] ?? 0;
$employmentRate = $totalAlumni > 0 ? round(($employedAlumni / $totalAlumni) * 100) : 0;
$totalBlogs = fetchOne($conn, "SELECT COUNT(*) as count FROM alumni_blogs WHERE status = 'published'")['count'] ?? 0;

// Fetch recent public announcements
$recentAnnouncements = fetchAll($conn, "SELECT * FROM announcements 
        WHERE status = 'published' 
        AND (expires_at IS NULL OR expires_at > NOW())
        ORDER BY is_pinned DESC, priority DESC, published_at DESC 
        LIMIT 3");

// Fetch recent public blogs
$recentBlogs = fetchAll($conn, "SELECT 
            ab.*,
            CONCAT(ap.first_name, ' ', ap.last_name) as author_name,
            ap.photo as author_photo,
            ap.batch_year,
            c.code as course_code
        FROM alumni_blogs ab
        JOIN alumni_profiles ap ON ab.author_id = ap.id
        JOIN courses c ON ap.course_id = c.id
        WHERE ab.status = 'published' AND ab.is_public = 1
        ORDER BY ab.published_at DESC
        LIMIT 3");

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>BPC - Alumni Tracking Management System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary-green: #22c55e;
            --dark-green: #16a34a;
            --light-green: #dcfce7;
            --yellow-accent: #fde047;
            --bg-light: #f0fdf4;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: var(--bg-light);
        }
        
        /* Header Styles */
        .navbar-custom {
            background-color: white;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
            position: sticky;
            top: 0;
            z-index: 1000;
        }
        
        .logo-badge {
            background: linear-gradient(135deg, var(--primary-green) 0%, var(--dark-green) 100%);
            color: white;
            padding: 1.2rem 1.8rem;
            border-radius: 50%;
            font-weight: bold;
            font-size: 1.3rem;
            display: inline-block;
            transform: rotate(-5deg);
            box-shadow: 0 6px 20px rgba(34, 197, 94, 0.4);
            transition: all 0.3s ease;
        }
        
        .logo-badge:hover {
            transform: rotate(-5deg) scale(1.05);
            box-shadow: 0 8px 25px rgba(34, 197, 94, 0.5);
        }
        
        .nav-link-custom:hover {
            background: rgba(253, 224, 71, 0.2) !important;
            color: var(--yellow-accent) !important;
        }
        
        .nav-link-custom.active:hover {
            background: var(--yellow-accent) !important;
            color: #333 !important;
        }
        
        .btn-login, .btn-register {
            border-radius: 25px;
            padding: 0.7rem 1.8rem;
            font-weight: 600;
            transition: all 0.3s ease;
            font-size: 0.95rem;
            border: none;
        }
        
        .btn-login {
            background: var(--dark-green);
            color: white;
            box-shadow: 0 2px 8px rgba(22, 163, 74, 0.3);
        }
        
        .btn-login:hover {
            background: var(--primary-green);
            color: white;
            box-shadow: 0 4px 12px rgba(34, 197, 94, 0.4);
            transform: translateY(-1px);
        }
        
        .btn-register {
            background: var(--yellow-accent);
            color: #333;
            box-shadow: 0 2px 8px rgba(253, 224, 71, 0.3);
        }
        
        .btn-register:hover {
            background: #facc15;
            box-shadow: 0 4px 12px rgba(250, 204, 21, 0.4);
            transform: translateY(-1px);
        }
        
        /* Hero Section / Carousel */
        .hero-section {
            background: linear-gradient(135deg, var(--primary-green) 0%, var(--dark-green) 100%);
            padding: 3rem 0;
            margin-top: 0;
            border-radius: 0;
            position: relative;
            overflow: hidden;
        }
        
        .carousel-item {
            min-height: 500px;
        }
        
        .carousel-caption-custom {
            background: rgba(0, 0, 0, 0.7);
            backdrop-filter: blur(10px);
            padding: 2.5rem;
            border-radius: 20px;
            position: absolute;
            bottom: 3rem;
            left: 5%;
            right: 5%;
            text-align: left;
            max-width: 900px;
        }
        
        .carousel-caption-custom h1 {
            color: var(--yellow-accent);
            font-size: 3rem;
            font-weight: bold;
            text-transform: uppercase;
            margin-bottom: 1rem;
            text-shadow: 2px 2px 4px rgba(0,0,0,0.3);
        }
        
        .carousel-caption-custom p {
            color: white;
            font-size: 1.1rem;
            margin-bottom: 1rem;
        }
        
        .carousel-control-prev, .carousel-control-next {
            width: 80px;
            height: 80px;
            background: var(--primary-green);
            border-radius: 15px;
            top: 50%;
            transform: translateY(-50%);
            opacity: 0.8;
        }
        
        .carousel-control-prev {
            left: 1rem;
        }
        
        .carousel-control-next {
            right: 1rem;
        }
        
        .carousel-control-prev:hover, .carousel-control-next:hover {
            opacity: 1;
        }
        
        .carousel-indicators {
            bottom: 1rem;
        }
        
        .carousel-indicators [data-bs-target] {
            width: 12px;
            height: 12px;
            border-radius: 50%;
            margin: 0 5px;
            background-color: rgba(255, 255, 255, 0.5);
            border: 2px solid var(--yellow-accent);
        }
        
        .carousel-indicators .active {
            background-color: var(--yellow-accent);
            width: 40px;
            border-radius: 6px;
        }
        
        /* Event Cards */
        .event-card {
            background: linear-gradient(135deg, #a7f3d0 0%, var(--light-green) 100%);
            border-radius: 20px;
            padding: 2rem;
            margin: 1rem 0;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            height: 100%;
        }
        
        .event-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.15);
        }
        
        .event-card h4 {
            color: var(--dark-green);
            font-weight: bold;
            margin-bottom: 1rem;
        }
        
        .event-card img {
            width: 100%;
            height: 150px;
            object-fit: cover;
            border-radius: 15px;
            margin-bottom: 1rem;
        }
        
        .event-card .read-more {
            color: var(--dark-green);
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .event-card .read-more:hover {
            color: var(--primary-green);
        }
        
        /* Alumni Cards */
        .alumni-card {
            background: linear-gradient(135deg, #a7f3d0 0%, var(--light-green) 100%);
            border-radius: 20px;
            padding: 2rem;
            margin: 1rem 0;
            text-align: center;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            transition: transform 0.3s ease;
            height: 100%;
        }
        
        .alumni-card:hover {
            transform: scale(1.05);
        }
        
        .alumni-card img {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            object-fit: cover;
            margin-bottom: 1rem;
            border: 4px solid white;
            box-shadow: 0 4px 10px rgba(0,0,0,0.1);
        }
        
        .alumni-card h5 {
            color: var(--dark-green);
            font-weight: bold;
            margin-bottom: 0.5rem;
        }
        
        .alumni-card .position {
            color: #333;
            font-weight: 600;
            margin-bottom: 1rem;
        }
        
        .alumni-card .bio {
            color: #555;
            font-size: 0.9rem;
            margin-bottom: 1rem;
            display: -webkit-box;
            -webkit-line-clamp: 3;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }
        
        .alumni-card .date {
            color: #666;
            font-size: 0.85rem;
        }
        
        .alumni-card .read-more {
            color: var(--dark-green);
            text-decoration: none;
            font-weight: 600;
        }
        
        /* Blog Cards */
        .blog-card {
            background: white;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            height: 100%;
            display: flex;
            flex-direction: column;
        }
        
        .blog-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.15);
        }
        
        .blog-card-img {
            width: 100%;
            height: 200px;
            object-fit: cover;
        }
        
        .blog-card-body {
            padding: 1.5rem;
            flex: 1;
            display: flex;
            flex-direction: column;
        }
        
        .blog-category-badge {
            background: var(--yellow-accent);
            color: #333;
            padding: 0.3rem 0.8rem;
            border-radius: 15px;
            font-size: 0.8rem;
            font-weight: 600;
            display: inline-block;
            margin-bottom: 0.8rem;
        }
        
        .blog-card-title {
            color: var(--dark-green);
            font-weight: bold;
            font-size: 1.3rem;
            margin-bottom: 0.8rem;
            text-decoration: none;
            display: block;
        }
        
        .blog-card-title:hover {
            color: var(--primary-green);
        }
        
        .blog-card-excerpt {
            color: #666;
            font-size: 0.95rem;
            line-height: 1.6;
            margin-bottom: 1rem;
            flex: 1;
        }
        
        .blog-card-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding-top: 1rem;
            border-top: 1px solid #eee;
            margin-top: auto;
        }
        
        .blog-author-info {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .blog-author-avatar {
            width: 35px;
            height: 35px;
            border-radius: 50%;
            object-fit: cover;
        }
        
        .blog-stats {
            color: #999;
            font-size: 0.85rem;
        }
        
        .blog-stats i {
            margin-right: 0.3rem;
        }
        
        /* Section Headers */
        .section-header {
            text-align: center;
            margin: 4rem 0 3rem 0;
        }
        
        .section-header h2 {
            color: var(--dark-green);
            font-weight: bold;
            font-size: 2.5rem;
            margin-bottom: 1rem;
        }
        
        .section-header p {
            color: #666;
            font-size: 1.1rem;
        }
        
        /* See More Button */
        .btn-see-more {
            background: linear-gradient(135deg, var(--primary-green) 0%, var(--dark-green) 100%);
            color: white;
            border: none;
            border-radius: 50px;
            padding: 1rem 3rem;
            font-size: 1.3rem;
            font-weight: bold;
            box-shadow: 0 8px 20px rgba(34, 197, 94, 0.4);
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-block;
        }
        
        .btn-see-more:hover {
            transform: translateY(-3px);
            box-shadow: 0 12px 30px rgba(34, 197, 94, 0.5);
            color: white;
        }
        
        
        
        .event-counter {
            position: absolute;
            top: 2rem;
            right: 2rem;
            background: rgba(0, 0, 0, 0.7);
            color: var(--yellow-accent);
            padding: 0.8rem 1.5rem;
            border-radius: 25px;
            font-weight: 600;
            backdrop-filter: blur(10px);
            z-index: 10;
        }
        
        @media (max-width: 768px) {
            .carousel-caption-custom h1 {
                font-size: 1.5rem;
            }
            .carousel-caption-custom {
                left: 1rem;
                right: 1rem;
                padding: 1.5rem;
                bottom: 2rem;
            }
            .carousel-caption-custom div {
                flex-direction: column !important;
                align-items: flex-start !important;
                gap: 0.5rem !important;
            }
            .event-counter {
                top: 1rem;
                right: 1rem;
                padding: 0.5rem 1rem;
                font-size: 0.85rem;
            }
            /* Mobile header adjustments */
            .navbar-custom {
                padding: 1.5rem 0 !important;
            }
            .navbar-custom .col-md-6:first-child img {
                width: 55px !important;
                height: 55px !important;
            }
            .navbar-custom .col-md-6:first-child h1 {
                font-size: 1.2rem !important;
                letter-spacing: -0.2px !important;
            }
            .navbar-custom .col-md-6:first-child p {
                font-size: 0.75rem !important;
            }
            .navbar-custom .col-md-6:last-child {
                text-align: center !important;
            }
            .navbar-custom .col-md-6:last-child > div {
                align-items: center !important;
            }
        }
    </style>
</head>
<body>
    <!-- Main Navigation -->
    <nav class="navbar-custom" style="padding: 2rem 0;">
        <div class="container">
            <div class="row w-100 align-items-center g-3">
                <div class="col-md-6 col-lg-6">
                    <div class="d-flex align-items-center" style="gap: 1rem;">
                        <div style="flex-shrink: 0;">
                            <img src="public/images/bpc-logo.png" alt="BPC Logo" 
                                 style="width: 75px; height: 75px; object-fit: contain; 
                                        filter: drop-shadow(0 3px 8px rgba(0,0,0,0.15));"
                                 onerror="this.style.display='none';">
                        </div>
                        <div style="line-height: 1.4;">
                            <h1 class="mb-0" style="color: var(--dark-green); font-weight: 700; font-size: 1.6rem; line-height: 1.3; letter-spacing: -0.3px;">
                                BULACAN POLYTECHNIC COLLEGE
                            </h1>
                            <p class="mb-0" style="color: var(--primary-green); font-size: 0.85rem; margin-top: 0.3rem; font-style: italic; font-weight: 500;">
                                Your Partner to Reach the World.
                            </p>
                        </div>
                    </div>
                </div>
                <div class="col-md-6 col-lg-6">
                    <div class="d-flex flex-column align-items-end" style="gap: 1rem;">
                        <div class="d-flex align-items-center" style="gap: 0.8rem;">
                            <i class="fas fa-phone-alt" style="color: var(--yellow-accent); font-size: 1.6rem; transform: rotate(20deg);"></i>
                            <div class="text-start">
                                <small style="color: #666; font-size: 0.8rem; display: block; margin-bottom: 0.15rem;">Need Help? Call us</small>
                                <strong style="color: var(--dark-green); font-size: 1.05rem; line-height: 1.2;">(044) 802 6716 / (044) 796 2306</strong>
                            </div>
                        </div>
                        <div class="d-flex" style="gap: 0.8rem;">
                            <a href="login.php" class="btn btn-login">
                                <i class="fas fa-sign-in-alt"></i> Login
                            </a>
                            <a href="register.php" class="btn btn-register">
                                <i class="fas fa-user-plus"></i> Join Now
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </nav>
    
    <!-- Enhanced Hero Section -->
    <div class="container-fluid px-0">
        <div class="hero-section text-center text-white" style="padding: 4rem 2rem 5rem 2rem;">
            <div style="max-width: 1100px; margin: 0 auto;">
                <!-- Main Title -->
                <i class="fas fa-graduation-cap" style="font-size: 5rem; margin-bottom: 1.5rem; opacity: 0.95; animation: float 3s ease-in-out infinite;"></i>
                <h1 style="font-size: 3.5rem; font-weight: 700; margin-bottom: 1rem; text-shadow: 2px 2px 8px rgba(0,0,0,0.3); letter-spacing: -1px;">Welcome to BPC</h1>
                <h2 style="font-size: 2rem; margin-bottom: 1rem; font-weight: 500; opacity: 0.95;">Alumni Tracking Management System</h2>
                <p style="font-size: 1.2rem; margin-bottom: 0; opacity: 0.9; line-height: 1.7; max-width: 700px; margin-left: auto; margin-right: auto;">Stay connected with your alma mater, discover career opportunities, and engage with fellow alumni</p>
            </div>
        </div>
    </div>
    
    <!-- Floating Animation -->
    <style>
        @keyframes float {
            0%, 100% { transform: translateY(0px); }
            50% { transform: translateY(-15px); }
        }
    </style>
    
    <!-- Benefits Section -->
    <div class="container mt-5 py-5">
        <div class="section-header">
            <h2>Why Join Our Alumni Network?</h2>
            <p style="font-size: 1.15rem;">Discover the benefits of staying connected</p>
        </div>
        <div class="row text-center mb-4">
            <div class="col-lg-4 col-md-6 mb-4">
                <div style="padding: 2rem; background: white; border-radius: 15px; box-shadow: 0 4px 15px rgba(0,0,0,0.08); height: 100%; transition: all 0.3s;" 
                     onmouseover="this.style.transform='translateY(-10px)'; this.style.boxShadow='0 8px 25px rgba(34,197,94,0.2)'" 
                     onmouseout="this.style.transform='translateY(0)'; this.style.boxShadow='0 4px 15px rgba(0,0,0,0.08)'">
                    <i class="fas fa-calendar-alt" style="font-size: 3.5rem; color: var(--primary-green); margin-bottom: 1.5rem;"></i>
                    <h5 style="color: var(--dark-green); font-weight: bold; font-size: 1.2rem; margin-bottom: 1rem;">Networking Events</h5>
                    <p style="color: #666; font-size: 1rem; line-height: 1.6;">Attend reunions, workshops, and social gatherings</p>
                </div>
            </div>
            <div class="col-lg-4 col-md-6 mb-4">
                <div style="padding: 2rem; background: white; border-radius: 15px; box-shadow: 0 4px 15px rgba(0,0,0,0.08); height: 100%; transition: all 0.3s;" 
                     onmouseover="this.style.transform='translateY(-10px)'; this.style.boxShadow='0 8px 25px rgba(34,197,94,0.2)'" 
                     onmouseout="this.style.transform='translateY(0)'; this.style.boxShadow='0 4px 15px rgba(0,0,0,0.08)'">
                    <i class="fas fa-users" style="font-size: 3.5rem; color: var(--primary-green); margin-bottom: 1.5rem;"></i>
                    <h5 style="color: var(--dark-green); font-weight: bold; font-size: 1.2rem; margin-bottom: 1rem;">Connect & Collaborate</h5>
                    <p style="color: #666; font-size: 1rem; line-height: 1.6;">Build relationships with fellow graduates</p>
                </div>
            </div>
            <div class="col-lg-4 col-md-6 mb-4">
                <div style="padding: 2rem; background: white; border-radius: 15px; box-shadow: 0 4px 15px rgba(0,0,0,0.08); height: 100%; transition: all 0.3s;" 
                     onmouseover="this.style.transform='translateY(-10px)'; this.style.boxShadow='0 8px 25px rgba(34,197,94,0.2)'" 
                     onmouseout="this.style.transform='translateY(0)'; this.style.boxShadow='0 4px 15px rgba(0,0,0,0.08)'">
                    <i class="fas fa-bell" style="font-size: 3.5rem; color: var(--primary-green); margin-bottom: 1.5rem;"></i>
                    <h5 style="color: var(--dark-green); font-weight: bold; font-size: 1.2rem; margin-bottom: 1rem;">Stay Informed</h5>
                    <p style="color: #666; font-size: 1rem; line-height: 1.6;">Get updates on news, events, and opportunities</p>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Announcements Section -->
    <?php if (!empty($recentAnnouncements)): ?>
    <div class="container py-5">
        <div class="section-header">
            <h2><i class="fas fa-bullhorn"></i> Latest Announcements</h2>
            <p style="font-size: 1.15rem;">Stay updated with important news and updates from BPC</p>
        </div>
        <div class="row g-4">
            <?php foreach ($recentAnnouncements as $announcement): ?>
                <div class="col-md-4">
                    <div style="background: white; border-radius: 20px; padding: 2rem; box-shadow: 0 4px 15px rgba(0,0,0,0.1); transition: all 0.3s; height: 100%; display: flex; flex-direction: column; position: relative; overflow: hidden;"
                         onmouseover="this.style.transform='translateY(-5px)'; this.style.boxShadow='0 8px 25px rgba(0,0,0,0.15)'"
                         onmouseout="this.style.transform='translateY(0)'; this.style.boxShadow='0 4px 15px rgba(0,0,0,0.1)'">
                        <!-- Priority stripe -->
                        <div style="position: absolute; top: 0; left: 0; right: 0; height: 5px; background: <?= $announcement['priority'] === 'urgent' ? '#ef4444' : ($announcement['priority'] === 'high' ? '#f59e0b' : 'var(--primary-green)') ?>;"></div>
                        
                        <div style="display: flex; justify-content: space-between; align-items: start; margin-bottom: 1rem; margin-top: 0.5rem;">
                            <span style="background: <?= $announcement['priority'] === 'urgent' ? '#fee2e2' : ($announcement['priority'] === 'high' ? '#fef3c7' : 'var(--light-green)') ?>; 
                                       color: <?= $announcement['priority'] === 'urgent' ? '#dc2626' : ($announcement['priority'] === 'high' ? '#d97706' : 'var(--dark-green)') ?>; 
                                       padding: 0.3rem 0.9rem; border-radius: 15px; font-size: 0.8rem; font-weight: 700; text-transform: uppercase;">
                                <?= ucfirst($announcement['priority']) ?>
                            </span>
                            <span style="background: var(--light-green); color: var(--dark-green); padding: 0.3rem 0.8rem; border-radius: 15px; font-size: 0.8rem; font-weight: 600;">
                                <?= htmlspecialchars($announcement['category']) ?>
                            </span>
                        </div>
                        
                        <?php if ($announcement['is_pinned']): ?>
                            <div style="display: inline-flex; align-items: center; gap: 0.4rem; background: var(--yellow-accent); color: #333; padding: 0.3rem 0.8rem; border-radius: 15px; font-size: 0.75rem; font-weight: 600; margin-bottom: 1rem; width: fit-content;">
                                <i class="fas fa-thumbtack"></i> Pinned
                            </div>
                        <?php endif; ?>
                        
                        <h4 style="color: var(--dark-green); font-weight: bold; margin-bottom: 1rem; font-size: 1.3rem;">
                            <?= htmlspecialchars($announcement['title']) ?>
                        </h4>
                        
                        <p style="color: #666; line-height: 1.6; margin-bottom: 1.5rem; flex: 1;">
                            <?= htmlspecialchars(substr(strip_tags($announcement['content']), 0, 150)) ?>...
                        </p>
                        
                        <div style="display: flex; justify-content: between; align-items: center; padding-top: 1rem; border-top: 1px solid #eee; margin-top: auto;">
                            <small style="color: #999; display: flex; align-items: center; gap: 0.4rem;">
                                <i class="fas fa-clock"></i> <?= date('M d, Y', strtotime($announcement['published_at'])) ?>
                            </small>
                        </div>
                        
                        <div style="text-align: center; margin-top: 1rem;">
                            <small style="color: #999; font-size: 0.85rem;">
                                <i class="fas fa-lock"></i> Login to view full announcement
                            </small>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="text-center mt-4">
            <p style="color: #666; font-size: 1rem;">
                Want to stay updated with all announcements?
                <a href="login.php" style="color: var(--primary-green); font-weight: 600; text-decoration: none;">
                    Login now <i class="fas fa-arrow-right"></i>
                </a>
            </p>
        </div>
    </div>
    <?php endif; ?>
    
    <!-- Alumni Blogs Section -->
    <?php if (!empty($recentBlogs)): ?>
    <div id="blogs" class="container py-5">
        <div class="section-header">
            <h2><i class="fas fa-pen-fancy"></i> Alumni Stories & Experiences</h2>
            <p style="font-size: 1.15rem;">Read inspiring stories and experiences from our BPC alumni community</p>
        </div>
        <div class="row g-4">
            <?php foreach ($recentBlogs as $blog): ?>
                <div class="col-md-4">
                    <div class="blog-card">
                        <?php if ($blog['featured_image']): ?>
                            <img src="<?= htmlspecialchars($blog['featured_image']) ?>" 
                                 alt="<?= htmlspecialchars($blog['title']) ?>"
                                 class="blog-card-img"
                                 onerror="this.src='https://via.placeholder.com/400x200/22c55e/ffffff?text=Blog+Post'">
                        <?php else: ?>
                            <div style="width: 100%; height: 200px; background: linear-gradient(135deg, var(--primary-green), var(--dark-green)); display: flex; align-items: center; justify-content: center;">
                                <i class="fas fa-pen-fancy" style="font-size: 4rem; color: white; opacity: 0.5;"></i>
                            </div>
                        <?php endif; ?>
                        <div class="blog-card-body">
                            <span class="blog-category-badge"><?= htmlspecialchars($blog['category']) ?></span>
                            <a href="public-blog.php?slug=<?= htmlspecialchars($blog['slug']) ?>" class="blog-card-title">
                                <?= htmlspecialchars($blog['title']) ?>
                            </a>
                            <p class="blog-card-excerpt">
                                <?= htmlspecialchars(substr($blog['excerpt'] ?? strip_tags($blog['content']), 0, 120)) ?>...
                            </p>
                            <div class="blog-card-footer">
                                <div class="blog-author-info">
                                    <?php 
                                    $authorPhotoPath = 'https://ui-avatars.com/api/?name=' . urlencode($blog['author_name']) . '&size=70&background=22c55e&color=fff';
                                    if ($blog['author_photo']) {
                                        $authorPhotoPath = 'public/uploads/photos/' . htmlspecialchars($blog['author_photo']);
                                    }
                                    ?>
                                    <img src="<?= $authorPhotoPath ?>" 
                                         alt="<?= htmlspecialchars($blog['author_name']) ?>"
                                         class="blog-author-avatar"
                                         onerror="this.src='https://ui-avatars.com/api/?name=<?= urlencode($blog['author_name']) ?>&size=70&background=22c55e&color=fff'">
                                    <div>
                                        <small style="color: #333; font-weight: 600; display: block;"><?= htmlspecialchars($blog['author_name']) ?></small>
                                        <small style="color: #999; font-size: 0.75rem;">Class of <?= htmlspecialchars($blog['batch_year']) ?></small>
                                    </div>
                                </div>
                                <div class="blog-stats">
                                    <i class="fas fa-eye"></i><?= number_format($blog['view_count']) ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="text-center mt-5">
            <p style="color: #666; font-size: 1.1rem; margin-bottom: 1.5rem;">
                Want to read more stories or share your own experience?
            </p>
            <a href="register.php" class="btn btn-lg" style="background: var(--primary-green); color: white; border-radius: 30px; padding: 1rem 2.5rem; font-weight: bold; text-decoration: none; box-shadow: 0 4px 15px rgba(34,197,94,0.3);">
                <i class="fas fa-user-plus"></i> Join Our Community
            </a>
        </div>
    </div>
    <?php endif; ?>
    
    <!-- Past Events Section -->
    <?php if (!empty($pastEvents)): ?>
    <div class="container py-5">
        <div class="section-header">
            <h2>Recent Events & Activities</h2>
            <p style="font-size: 1.15rem;">Highlights from our alumni community</p>
        </div>
        <div class="row g-4">
            <?php foreach ($pastEvents as $event): ?>
                <div class="col-md-6">
                    <div class="event-card">
                        <?php if ($event['image']): ?>
                            <img src="public/uploads/events/<?= htmlspecialchars($event['image']) ?>" 
                                 alt="<?= htmlspecialchars($event['title']) ?>">
                        <?php else: ?>
                            <div style="width: 100%; height: 150px; background: linear-gradient(135deg, var(--primary-green), var(--dark-green)); border-radius: 15px; margin-bottom: 1rem; display: flex; align-items: center; justify-content: center;">
                                <i class="fas fa-calendar-alt" style="font-size: 3rem; color: white; opacity: 0.5;"></i>
                            </div>
                        <?php endif; ?>
                        <h4><?= htmlspecialchars($event['title']) ?></h4>
                        <p style="color: #666; margin-bottom: 0.5rem;">
                            <i class="fas fa-calendar"></i> <?= date('F d, Y', strtotime($event['event_date'])) ?>
                        </p>
                        <p><?= htmlspecialchars(substr(strip_tags($event['description']), 0, 150)) ?>...</p>
                        <small class="text-muted"><i class="fas fa-lock"></i> Login required to view full details</small>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>
    
    <!-- Call to Action Section -->
    <div class="container text-center my-5 py-5">
        <div style="background: linear-gradient(135deg, var(--primary-green) 0%, var(--dark-green) 100%); padding: 4rem 3rem; border-radius: 30px; color: white; box-shadow: 0 10px 40px rgba(34,197,94,0.3);">
            <h2 style="font-weight: bold; font-size: 2.5rem; margin-bottom: 1.5rem;">Ready to Join the BPC Alumni Network?</h2>
            <p style="font-size: 1.2rem; margin-bottom: 3rem; opacity: 0.9; max-width: 700px; margin-left: auto; margin-right: auto; line-height: 1.6;">Connect with fellow graduates, discover opportunities, and stay updated with events</p>
            <a href="register.php" class="btn btn-lg" style="background: var(--yellow-accent); color: #333; border-radius: 30px; padding: 1.2rem 3.5rem; font-weight: bold; text-decoration: none; margin: 0.5rem; box-shadow: 0 6px 20px rgba(0,0,0,0.2); font-size: 1.1rem;">
                <i class="fas fa-user-plus"></i> Get Started
            </a>
            <div style="margin-top: 1.5rem;">
                <small style="color: rgba(255,255,255,0.9); font-size: 1rem;">Already a member? <a href="login.php" style="color: var(--yellow-accent); text-decoration: underline; font-weight: 600;">Login here</a></small>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Enhanced carousel auto-play functionality
        document.addEventListener('DOMContentLoaded', function() {
            const carousel = document.getElementById('heroCarousel');
            if (carousel) {
                const bsCarousel = new bootstrap.Carousel(carousel, {
                    interval: 5000, // 5 seconds per slide
                    ride: 'carousel',
                    pause: 'hover', // Pause on hover
                    wrap: true // Loop continuously
                });
                
                // Auto-start the carousel
                bsCarousel.cycle();
                
                // Add smooth transition on manual navigation
                carousel.addEventListener('slide.bs.carousel', function () {
                    // Pause briefly then resume
                    setTimeout(function() {
                        bsCarousel.cycle();
                    }, 100);
                });
            }
        });
    </script>
</body>
</html>
