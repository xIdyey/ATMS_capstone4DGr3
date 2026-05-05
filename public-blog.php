<?php
require_once 'config/database.php';
require_once 'includes/auth.php';

$slug = $_GET['slug'] ?? '';

if (empty($slug)) {
    header('Location: index.php');
    exit;
}

// Get blog post
$sql = "SELECT 
            ab.*,
            CONCAT(ap.first_name, ' ', ap.last_name) as author_name,
            ap.photo as author_photo,
            ap.current_position,
            ap.current_company,
            ap.batch_year,
            ap.bio as author_bio,
            c.name as course_name,
            c.code as course_code
        FROM alumni_blogs ab
        JOIN alumni_profiles ap ON ab.author_id = ap.id
        JOIN courses c ON ap.course_id = c.id
        WHERE ab.slug = ? AND ab.status = 'published' AND ab.is_public = 1";
$blog = fetchOne($conn, $sql, "s", [$slug]);

if (!$blog) {
    header('Location: index.php');
    exit;
}

// Increment view count (only once per session)
$view_key = 'blog_viewed_' . $blog['id'];
if (!isset($_SESSION[$view_key])) {
    $conn->query("UPDATE alumni_blogs SET view_count = view_count + 1 WHERE id = " . $blog['id']);
    $_SESSION[$view_key] = true;
    $blog['view_count']++;
}

// Get blog media
$media = fetchAll($conn, "SELECT * FROM blog_media WHERE blog_id = ? ORDER BY display_order", "i", [$blog['id']]);

// Get more posts from same author
$more_posts = fetchAll($conn, "SELECT 
            ab.*,
            CONCAT(ap.first_name, ' ', ap.last_name) as author_name
        FROM alumni_blogs ab
        JOIN alumni_profiles ap ON ab.author_id = ap.id
        WHERE ab.status = 'published' AND ab.is_public = 1 AND ab.id != ?
        ORDER BY ab.published_at DESC
        LIMIT 3", "i", [$blog['id']]);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($blog['title']) ?> - BPC Alumni Blog</title>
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
        
        .navbar-custom {
            background-color: white;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
            padding: 2rem 0;
            position: sticky;
            top: 0;
            z-index: 1000;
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
        
        .blog-header {
            background: linear-gradient(135deg, var(--primary-green) 0%, var(--dark-green) 100%);
            color: white;
            padding: 3rem 0;
            margin-bottom: 2rem;
        }
        
        .blog-content {
            background: white;
            border-radius: 15px;
            padding: 3rem;
            margin-bottom: 2rem;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
        }
        
        .blog-content img {
            max-width: 100%;
            height: auto;
            border-radius: 10px;
            margin: 1.5rem 0;
        }
        
        .blog-content p {
            line-height: 1.8;
            font-size: 1.1rem;
            margin-bottom: 1.5rem;
            color: #333;
        }
        
        .author-card {
            background: linear-gradient(135deg, #a7f3d0 0%, var(--light-green) 100%);
            border-radius: 15px;
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
        }
        
        .author-photo {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            object-fit: cover;
            border: 4px solid white;
            box-shadow: 0 4px 10px rgba(0,0,0,0.1);
        }
        
        .category-badge {
            background: var(--yellow-accent);
            color: #333;
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-weight: 600;
            display: inline-block;
            margin-bottom: 1rem;
        }
        
        .stats {
            display: flex;
            gap: 2rem;
            margin-top: 1rem;
            color: white;
        }
        
        .stats i {
            color: var(--yellow-accent);
        }
        
        .more-posts-card {
            background: white;
            border-radius: 10px;
            padding: 1rem;
            margin-bottom: 1rem;
            transition: transform 0.3s, box-shadow 0.3s;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
        }
        
        .more-posts-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 4px 15px rgba(0,0,0,0.15);
        }
        
        .btn-login-cta {
            background: var(--yellow-accent);
            color: #333;
            padding: 1rem 2rem;
            border-radius: 25px;
            border: none;
            font-weight: 600;
            text-decoration: none;
            display: inline-block;
            transition: all 0.3s;
        }
        
        .btn-login-cta:hover {
            background: #facc15;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.2);
        }
        
        .sidebar-sticky {
            position: sticky;
            top: 2rem;
        }
        
        .breadcrumb-custom {
            background: white;
            padding: 1rem 0;
            border-bottom: 1px solid #eee;
        }
        
        .breadcrumb-custom a {
            color: var(--dark-green);
            text-decoration: none;
            font-weight: 600;
            transition: color 0.3s;
        }
        
        .breadcrumb-custom a:hover {
            color: var(--primary-green);
        }
        
        .breadcrumb-custom .separator {
            color: #999;
            margin: 0 0.5rem;
        }
        
        @media (max-width: 768px) {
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
            .blog-header h1 {
                font-size: 1.8rem !important;
            }
            .blog-header .stats {
                flex-direction: column;
                gap: 0.5rem !important;
                align-items: flex-start;
            }
            .blog-content {
                padding: 2rem 1.5rem !important;
            }
            .breadcrumb-custom {
                font-size: 0.85rem;
            }
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar-custom">
        <div class="container">
            <div class="row w-100 align-items-center g-3">
                <div class="col-md-6 col-lg-6">
                    <div class="d-flex align-items-center" style="gap: 1rem;">
                        <div style="flex-shrink: 0;">
                            <a href="index.php" style="text-decoration: none;">
                                <img src="public/images/bpc-logo.png" alt="BPC Logo" 
                                     style="width: 75px; height: 75px; object-fit: contain; 
                                            filter: drop-shadow(0 3px 8px rgba(0,0,0,0.15));"
                                     onerror="this.style.display='none';">
                            </a>
                        </div>
                        <div style="line-height: 1.4;">
                            <a href="index.php" style="text-decoration: none;">
                                <h1 class="mb-0" style="color: var(--dark-green); font-weight: 700; font-size: 1.6rem; line-height: 1.3; letter-spacing: -0.3px;">
                                    BULACAN POLYTECHNIC COLLEGE
                                </h1>
                                <p class="mb-0" style="color: var(--primary-green); font-size: 0.85rem; margin-top: 0.3rem; font-style: italic; font-weight: 500;">
                                    Your Partner to Reach the World.
                                </p>
                            </a>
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
                            <?php if (!isLoggedIn()): ?>
                                <a href="login.php" class="btn btn-login">
                                    <i class="fas fa-sign-in-alt"></i> Login
                                </a>
                                <a href="register.php" class="btn btn-register">
                                    <i class="fas fa-user-plus"></i> Join Now
                                </a>
                            <?php else: ?>
                                <a href="dashboard.php" class="btn btn-login">
                                    <i class="fas fa-tachometer-alt"></i> Go to Dashboard
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </nav>
    
    <!-- Breadcrumb -->
    <div class="breadcrumb-custom">
        <div class="container">
            <a href="index.php"><i class="fas fa-home"></i> Home</a>
            <span class="separator">/</span>
            <a href="index.php#blogs">Alumni Blogs</a>
            <span class="separator">/</span>
            <span style="color: #666;"><?= htmlspecialchars(substr($blog['title'], 0, 50)) ?><?= strlen($blog['title']) > 50 ? '...' : '' ?></span>
        </div>
    </div>
    
    <!-- Blog Header -->
    <div class="blog-header">
        <div class="container">
            <div class="row">
                <div class="col-lg-10 mx-auto">
                    <span class="category-badge"><?= htmlspecialchars($blog['category']) ?></span>
                    <h1 style="font-size: 2.5rem; font-weight: bold; margin-bottom: 1rem;">
                        <?= htmlspecialchars($blog['title']) ?>
                    </h1>
                    <?php if ($blog['excerpt']): ?>
                        <p style="font-size: 1.2rem; opacity: 0.9; margin-bottom: 1.5rem;">
                            <?= htmlspecialchars($blog['excerpt']) ?>
                        </p>
                    <?php endif; ?>
                    <div class="stats">
                        <span><i class="fas fa-calendar"></i> <?= date('F d, Y', strtotime($blog['published_at'])) ?></span>
                        <span><i class="fas fa-eye"></i> <?= number_format($blog['view_count']) ?> views</span>
                        <span><i class="fas fa-heart"></i> <?= number_format($blog['like_count']) ?> likes</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Blog Content -->
    <div class="container mb-5">
        <div class="row">
            <div class="col-lg-8">
                <!-- Featured Image -->
                <?php if ($blog['featured_image']): ?>
                    <img src="<?= htmlspecialchars($blog['featured_image']) ?>" 
                         alt="<?= htmlspecialchars($blog['title']) ?>"
                         style="width: 100%; height: 400px; object-fit: cover; border-radius: 15px; margin-bottom: 2rem;">
                <?php endif; ?>
                
                <!-- Main Content -->
                <div class="blog-content">
                    <?= nl2br(htmlspecialchars($blog['content'])) ?>
                    
                    <!-- Additional Media -->
                    <?php if (!empty($media)): ?>
                        <div class="mt-4">
                            <div class="row g-3">
                                <?php foreach ($media as $m): ?>
                                    <?php if ($m['media_type'] === 'image'): ?>
                                        <div class="col-md-6">
                                            <img src="../<?= htmlspecialchars($m['file_path']) ?>" 
                                                 alt="<?= htmlspecialchars($m['caption'] ?? '') ?>"
                                                 class="img-fluid rounded">
                                            <?php if ($m['caption']): ?>
                                                <p class="text-muted small text-center mt-2"><?= htmlspecialchars($m['caption']) ?></p>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
                
                <!-- Call to Action for Guests -->
                <?php if (!isLoggedIn()): ?>
                    <div class="alert alert-info" style="background: linear-gradient(135deg, var(--light-green) 0%, #a7f3d0 100%); border: none; border-radius: 15px; padding: 2rem;">
                        <h5 style="color: var(--dark-green);">
                            <i class="fas fa-star"></i> Want to engage with this post?
                        </h5>
                        <p style="color: #333; margin-bottom: 1.5rem;">
                            Join our alumni network to like, comment, and share your own experiences!
                        </p>
                        <a href="register.php" class="btn-login-cta">
                            <i class="fas fa-user-plus"></i> Join BPC Alumni Network
                        </a>
                        <span class="ms-3">Already a member? <a href="login.php" style="color: var(--dark-green); font-weight: 600;">Login here</a></span>
                    </div>
                <?php endif; ?>
            </div>
            
            <!-- Sidebar -->
            <div class="col-lg-4">
                <div class="sidebar-sticky">
                    <!-- Author Card -->
                    <div class="author-card">
                        <div class="text-center mb-3">
                            <?php 
                            $authorPhotoPath = 'https://ui-avatars.com/api/?name=' . urlencode($blog['author_name']) . '&size=200&background=22c55e&color=fff';
                            if ($blog['author_photo']) {
                                $authorPhotoPath = 'public/uploads/photos/' . htmlspecialchars($blog['author_photo']);
                            }
                            ?>
                            <img src="<?= $authorPhotoPath ?>" 
                                 alt="<?= htmlspecialchars($blog['author_name']) ?>"
                                 class="author-photo"
                                 onerror="this.src='https://ui-avatars.com/api/?name=<?= urlencode($blog['author_name']) ?>&size=200&background=22c55e&color=fff'">
                        </div>
                        <h5 class="text-center" style="color: var(--dark-green); font-weight: bold;">
                            <?= htmlspecialchars($blog['author_name']) ?>
                        </h5>
                        <?php if ($blog['current_position']): ?>
                            <p class="text-center mb-1" style="color: #333; font-weight: 600;">
                                <?= htmlspecialchars($blog['current_position']) ?>
                            </p>
                        <?php endif; ?>
                        <?php if ($blog['current_company']): ?>
                            <p class="text-center mb-2" style="color: #666;">
                                <i class="fas fa-building"></i> <?= htmlspecialchars($blog['current_company']) ?>
                            </p>
                        <?php endif; ?>
                        <p class="text-center mb-3" style="color: #666; font-size: 0.9rem;">
                            <i class="fas fa-graduation-cap"></i> <?= htmlspecialchars($blog['course_code']) ?> - Class of <?= htmlspecialchars($blog['batch_year']) ?>
                        </p>
                        <?php if ($blog['author_bio']): ?>
                            <p style="color: #666; font-size: 0.9rem; line-height: 1.6;">
                                <?= htmlspecialchars(substr($blog['author_bio'], 0, 150)) ?>...
                            </p>
                        <?php endif; ?>
                    </div>
                    
                    <!-- More Posts -->
                    <?php if (!empty($more_posts)): ?>
                        <div class="mb-4">
                            <h5 style="color: var(--dark-green); font-weight: bold; margin-bottom: 1rem;">
                                <i class="fas fa-newspaper"></i> More Alumni Stories
                            </h5>
                            <?php foreach ($more_posts as $post): ?>
                                <a href="public-blog.php?slug=<?= htmlspecialchars($post['slug']) ?>" style="text-decoration: none; color: inherit;">
                                    <div class="more-posts-card">
                                        <h6 style="color: var(--dark-green); margin-bottom: 0.5rem;">
                                            <?= htmlspecialchars($post['title']) ?>
                                        </h6>
                                        <small class="text-muted">
                                            <i class="fas fa-user"></i> <?= htmlspecialchars($post['author_name']) ?>
                                        </small>
                                        <br>
                                        <small class="text-muted">
                                            <i class="fas fa-eye"></i> <?= number_format($post['view_count']) ?> views
                                        </small>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
