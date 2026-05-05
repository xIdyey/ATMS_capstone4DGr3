<?php
require_once __DIR__ . '/../init.php';
require_once INCLUDES_PATH . '/auth.php';

// Blogs are publicly accessible - no login required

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
        WHERE ab.slug = ?";
$blog = fetchOne($conn, $sql, "s", [$slug]);

if (!$blog) {
    setFlashMessage('Blog post not found.', 'error');
    header('Location: index.php');
    exit;
}

// Check if published (guests can only see published posts)
if ($blog['status'] !== 'published') {
    // Allow author and admin to see unpublished posts
    if (!isLoggedIn() || ($blog['user_id'] != getUserId() && !isAdmin())) {
        setFlashMessage('Blog post not found.', 'error');
        header('Location: index.php');
        exit;
    }
}

// All published blogs are now public - no privacy filter

// Increment view count (only once per session)
$view_key = 'blog_viewed_' . $blog['id'];
if (!isset($_SESSION[$view_key])) {
    $conn->query("UPDATE alumni_blogs SET view_count = view_count + 1 WHERE id = " . $blog['id']);
    $_SESSION[$view_key] = true;
    $blog['view_count']++;
}

// Check if user liked this post
$user_liked = false;
if (getUserId()) {
    $like_check = fetchOne($conn, "SELECT id FROM blog_likes WHERE blog_id = ? AND user_id = ?", 
                           "ii", [$blog['id'], getUserId()]);
    $user_liked = !empty($like_check);
}

// Get blog media
$media = fetchAll($conn, "SELECT * FROM blog_media WHERE blog_id = ? ORDER BY display_order", "i", [$blog['id']]);

// Get comments
$comments = fetchAll($conn, "SELECT 
                bc.*,
                CONCAT(ap.first_name, ' ', ap.last_name) as commenter_name,
                ap.photo as commenter_photo,
                u.role as commenter_role
            FROM blog_comments bc
            JOIN users u ON bc.user_id = u.id
            LEFT JOIN alumni_profiles ap ON u.id = ap.user_id
            WHERE bc.blog_id = ? AND bc.status = 'approved' AND bc.parent_comment_id IS NULL
            ORDER BY bc.created_at DESC", "i", [$blog['id']]);

// Get replies for each comment
foreach ($comments as &$comment) {
    $comment['replies'] = fetchAll($conn, "SELECT 
                bc.*,
                CONCAT(ap.first_name, ' ', ap.last_name) as commenter_name,
                ap.photo as commenter_photo,
                u.role as commenter_role
            FROM blog_comments bc
            JOIN users u ON bc.user_id = u.id
            LEFT JOIN alumni_profiles ap ON u.id = ap.user_id
            WHERE bc.blog_id = ? AND bc.parent_comment_id = ? AND bc.status = 'approved'
            ORDER BY bc.created_at ASC", "ii", [$blog['id'], $comment['id']]);
}

// Handle admin actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isAdmin()) {
    // Unpublish blog
    if (isset($_POST['unpublish_blog'])) {
        $result = executeQuery($conn, "UPDATE alumni_blogs SET status = 'draft' WHERE id = ?", "i", [$blog['id']]);
        if ($result) {
            logActivity($conn, getUserId(), 'unpublish_blog', "Unpublished blog post: {$blog['title']}", 'alumni_blogs', $blog['id']);
            setFlashMessage('Blog post "' . htmlspecialchars($blog['title']) . '" has been unpublished and moved to drafts.', 'warning');
            header('Location: index.php');
            exit;
        }
    }
    
    // Delete blog
    if (isset($_POST['delete_blog'])) {
        // Delete blog media first
        $media = fetchAll($conn, "SELECT file_path FROM blog_media WHERE blog_id = ?", "i", [$blog['id']]);
        foreach ($media as $m) {
            if (file_exists('../' . $m['file_path'])) {
                unlink('../' . $m['file_path']);
            }
        }
        executeQuery($conn, "DELETE FROM blog_media WHERE blog_id = ?", "i", [$blog['id']]);
        
        // Delete featured image
        if ($blog['featured_image'] && file_exists('../' . $blog['featured_image'])) {
            unlink('../' . $blog['featured_image']);
        }
        
        // Delete comments and likes
        executeQuery($conn, "DELETE FROM blog_comments WHERE blog_id = ?", "i", [$blog['id']]);
        executeQuery($conn, "DELETE FROM blog_likes WHERE blog_id = ?", "i", [$blog['id']]);
        
        // Delete blog post
        $result = executeQuery($conn, "DELETE FROM alumni_blogs WHERE id = ?", "i", [$blog['id']]);
        if ($result) {
            logActivity($conn, getUserId(), 'delete_blog', "Deleted blog post: {$blog['title']}", 'alumni_blogs', $blog['id']);
            setFlashMessage('Blog post "' . htmlspecialchars($blog['title']) . '" has been permanently deleted.', 'info');
            header('Location: index.php');
            exit;
        }
    }
}

// Handle comment submission (must be logged in to comment)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_comment']) && isLoggedIn()) {
    $comment_text = trim($_POST['comment'] ?? '');
    $parent_id = !empty($_POST['parent_id']) ? (int)$_POST['parent_id'] : null;
    
    if (!empty($comment_text)) {
        $insert_sql = "INSERT INTO blog_comments (blog_id, user_id, parent_comment_id, comment) VALUES (?, ?, ?, ?)";
        $stmt = $conn->prepare($insert_sql);
        $stmt->bind_param("iiis", $blog['id'], getUserId(), $parent_id, $comment_text);
        
        if ($stmt->execute()) {
            // Update comment count
            $conn->query("UPDATE alumni_blogs SET comment_count = comment_count + 1 WHERE id = " . $blog['id']);
            setFlashMessage('Comment posted successfully!', 'success');
            header('Location: view.php?slug=' . $slug);
            exit;
        }
    }
}

$pageTitle = htmlspecialchars($blog['title']);
include '../includes/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <?php include '../includes/sidebar.php'; ?>
        
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
            <div class="py-4">
                <!-- Back Button and Actions -->
                <div class="mb-3 d-flex justify-content-between align-items-center">
                    <div>
                        <a href="index.php" class="btn btn-outline-secondary btn-sm">
                            <i class="fas fa-arrow-left"></i> Back to Blogs
                        </a>
                        
                        <!-- Author can edit their own post -->
                        <?php if ($blog['user_id'] == getUserId()): ?>
                            <a href="edit.php?id=<?= $blog['id'] ?>" class="btn btn-outline-primary btn-sm">
                                <i class="fas fa-edit"></i> Edit Post
                            </a>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Admin moderation controls -->
                    <?php if (isAdmin() && $blog['user_id'] != getUserId()): ?>
                        <div class="btn-group" role="group">
                            <span class="badge bg-info me-2 align-self-center">
                                <i class="fas fa-shield-alt"></i> Admin Controls
                            </span>
                            
                            <?php if ($blog['status'] === 'published'): ?>
                                <button type="button" class="btn btn-warning btn-sm" 
                                        data-bs-toggle="modal" data-bs-target="#unpublishModal">
                                    <i class="fas fa-eye-slash"></i> Unpublish
                                </button>
                            <?php endif; ?>
                            
                            <button type="button" class="btn btn-danger btn-sm" 
                                    data-bs-toggle="modal" data-bs-target="#deleteModal">
                                <i class="fas fa-trash"></i> Delete
                            </button>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="row">
                    <!-- Main Content -->
                    <div class="col-lg-8">
                        <article class="card shadow-sm mb-4">
                            <!-- Featured Image -->
                            <?php if ($blog['featured_image']): ?>
                                <img src="../<?= htmlspecialchars($blog['featured_image']) ?>" 
                                     class="card-img-top" style="max-height: 400px; object-fit: cover;" 
                                     alt="<?= htmlspecialchars($blog['title']) ?>">
                            <?php endif; ?>
                            
                            <div class="card-body">
                                <!-- Category and Status Badges -->
                                <div class="mb-3">
                                    <span class="badge bg-primary"><?= htmlspecialchars($blog['category']) ?></span>
                                    <?php if ($blog['status'] === 'draft'): ?>
                                        <span class="badge bg-warning text-dark">Draft</span>
                                    <?php endif; ?>
                                    <?php if ($blog['is_featured']): ?>
                                        <span class="badge bg-warning text-dark">
                                            <i class="fas fa-star"></i> Featured
                                        </span>
                                    <?php endif; ?>
                                    <?php if (!$blog['is_public']): ?>
                                        <span class="badge bg-secondary">
                                            <i class="fas fa-lock"></i> Alumni Only
                                        </span>
                                    <?php endif; ?>
                                </div>

                                <!-- Title -->
                                <h1 class="card-title mb-3"><?= htmlspecialchars($blog['title']) ?></h1>

                                <!-- Meta Info -->
                                <div class="text-muted small mb-4 d-flex flex-wrap gap-3">
                                    <span><i class="fas fa-calendar"></i> <?= date('F d, Y', strtotime($blog['published_at'] ?? $blog['created_at'])) ?></span>
                                    <span><i class="fas fa-eye"></i> <?= number_format($blog['view_count']) ?> views</span>
                                    <span><i class="fas fa-heart"></i> <?= number_format($blog['like_count']) ?> likes</span>
                                    <span><i class="fas fa-comment"></i> <?= number_format($blog['comment_count']) ?> comments</span>
                                </div>

                                <!-- Content -->
                                <div class="blog-content mb-4">
                                    <?= nl2br(htmlspecialchars($blog['content'])) ?>
                                </div>

                                <!-- Additional Media Gallery -->
                                <?php if (!empty($media)): ?>
                                    <div class="mt-4">
                                        <h5>Media Gallery</h5>
                                        <div class="row g-3">
                                            <?php foreach ($media as $m): ?>
                                                <div class="col-md-6">
                                                    <?php if ($m['media_type'] === 'image'): ?>
                                                        <img src="../<?= htmlspecialchars($m['file_path']) ?>" 
                                                             class="img-fluid rounded shadow-sm" 
                                                             alt="<?= htmlspecialchars($m['caption'] ?? '') ?>"
                                                             style="cursor: pointer;" 
                                                             onclick="window.open('../<?= htmlspecialchars($m['file_path']) ?>', '_blank')">
                                                    <?php else: ?>
                                                        <video controls class="w-100 rounded shadow-sm">
                                                            <source src="../<?= htmlspecialchars($m['file_path']) ?>" 
                                                                    type="<?= htmlspecialchars($m['mime_type']) ?>">
                                                            Your browser does not support the video tag.
                                                        </video>
                                                    <?php endif; ?>
                                                    <?php if ($m['caption']): ?>
                                                        <p class="text-muted small mt-1"><?= htmlspecialchars($m['caption']) ?></p>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endif; ?>

                                <!-- Engagement Buttons -->
                                <div class="mt-4 pt-3 border-top">
                                    <button class="btn btn-outline-danger like-btn <?= $user_liked ? 'active' : '' ?>" 
                                            data-blog-id="<?= $blog['id'] ?>" <?= $user_liked ? 'data-liked="true"' : '' ?>>
                                        <i class="fas fa-heart"></i> 
                                        <span class="like-text"><?= $user_liked ? 'Liked' : 'Like' ?></span>
                                        (<span class="like-count"><?= $blog['like_count'] ?></span>)
                                    </button>
                                    <button class="btn btn-outline-primary" onclick="document.getElementById('comment-form').scrollIntoView({behavior: 'smooth'})">
                                        <i class="fas fa-comment"></i> Comment
                                    </button>
                                </div>
                            </div>
                        </article>

                        <!-- Comments Section -->
                        <div class="card shadow-sm">
                            <div class="card-header bg-light">
                                <h5 class="mb-0">
                                    <i class="fas fa-comments"></i> Comments (<?= count($comments) ?>)
                                </h5>
                            </div>
                            <div class="card-body">
                                <!-- Comment Form -->
                                <form method="POST" id="comment-form" class="mb-4">
                                    <input type="hidden" name="parent_id" id="parent_id" value="">
                                    <div class="mb-2">
                                        <label for="comment" class="form-label">Leave a comment</label>
                                        <textarea class="form-control" id="comment" name="comment" rows="3" 
                                                  placeholder="Share your thoughts..." required></textarea>
                                    </div>
                                    <button type="submit" name="add_comment" class="btn btn-primary btn-sm">
                                        <i class="fas fa-paper-plane"></i> Post Comment
                                    </button>
                                    <button type="button" class="btn btn-outline-secondary btn-sm cancel-reply" style="display:none;">
                                        Cancel Reply
                                    </button>
                                </form>

                                <!-- Comments List -->
                                <?php if (empty($comments)): ?>
                                    <p class="text-muted text-center py-4">No comments yet. Be the first to comment!</p>
                                <?php else: ?>
                                    <div class="comments-list">
                                        <?php foreach ($comments as $comment): ?>
                                            <div class="comment mb-3 pb-3 border-bottom">
                                                <div class="d-flex">
                                                    <!-- Commenter Avatar -->
                                                    <div class="flex-shrink-0">
                                                        <?php if ($comment['commenter_photo']): ?>
                                                            <img src="<?= uploadUrl('photos/' . htmlspecialchars($comment['commenter_photo'])) ?>" 
                                                                 class="rounded-circle" width="40" height="40" 
                                                                 style="object-fit: cover;" alt="Commenter">
                                                        <?php else: ?>
                                                            <div class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center" 
                                                                 style="width: 40px; height: 40px;">
                                                                <?= strtoupper(substr($comment['commenter_name'] ?? 'U', 0, 1)) ?>
                                                            </div>
                                                        <?php endif; ?>
                                                    </div>
                                                    
                                                    <div class="flex-grow-1 ms-3">
                                                        <div class="d-flex justify-content-between align-items-start">
                                                            <div>
                                                                <strong><?= htmlspecialchars($comment['commenter_name'] ?? 'User') ?></strong>
                                                                <span class="badge bg-secondary ms-1"><?= ucfirst($comment['commenter_role']) ?></span>
                                                                <div class="text-muted small">
                                                                    <?= date('F d, Y \a\t g:i A', strtotime($comment['created_at'])) ?>
                                                                </div>
                                                            </div>
                                                        </div>
                                                        <p class="mb-2 mt-2"><?= nl2br(htmlspecialchars($comment['comment'])) ?></p>
                                                        <button class="btn btn-sm btn-link p-0 reply-btn" data-comment-id="<?= $comment['id'] ?>" 
                                                                data-commenter="<?= htmlspecialchars($comment['commenter_name']) ?>">
                                                            <i class="fas fa-reply"></i> Reply
                                                        </button>

                                                        <!-- Replies -->
                                                        <?php if (!empty($comment['replies'])): ?>
                                                            <div class="replies ms-4 mt-3">
                                                                <?php foreach ($comment['replies'] as $reply): ?>
                                                                    <div class="reply mb-3 pb-2 border-bottom">
                                                                        <div class="d-flex">
                                                                            <div class="flex-shrink-0">
                                                                                <?php if ($reply['commenter_photo']): ?>
                                                                                    <img src="<?= uploadUrl('photos/' . htmlspecialchars($reply['commenter_photo'])) ?>" 
                                                                                         class="rounded-circle" width="32" height="32" 
                                                                                         style="object-fit: cover;" alt="Commenter">
                                                                                <?php else: ?>
                                                                                    <div class="rounded-circle bg-success text-white d-flex align-items-center justify-content-center" 
                                                                                         style="width: 32px; height: 32px; font-size: 14px;">
                                                                                        <?= strtoupper(substr($reply['commenter_name'] ?? 'U', 0, 1)) ?>
                                                                                    </div>
                                                                                <?php endif; ?>
                                                                            </div>
                                                                            <div class="flex-grow-1 ms-2">
                                                                                <strong class="small"><?= htmlspecialchars($reply['commenter_name'] ?? 'User') ?></strong>
                                                                                <span class="badge bg-secondary ms-1" style="font-size: 0.65rem;"><?= ucfirst($reply['commenter_role']) ?></span>
                                                                                <div class="text-muted small">
                                                                                    <?= date('M d, Y \a\t g:i A', strtotime($reply['created_at'])) ?>
                                                                                </div>
                                                                                <p class="mb-0 mt-1 small"><?= nl2br(htmlspecialchars($reply['comment'])) ?></p>
                                                                            </div>
                                                                        </div>
                                                                    </div>
                                                                <?php endforeach; ?>
                                                            </div>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Sidebar -->
                    <div class="col-lg-4">
                        <!-- Author Info -->
                        <div class="card shadow-sm mb-3">
                            <div class="card-header bg-primary text-white">
                                <i class="fas fa-user"></i> About the Author
                            </div>
                            <div class="card-body text-center">
                                <?php if ($blog['author_photo']): ?>
                                    <img src="<?= uploadUrl('photos/' . htmlspecialchars($blog['author_photo'])) ?>" 
                                         class="rounded-circle mb-3" width="80" height="80" 
                                         style="object-fit: cover;" alt="Author">
                                <?php else: ?>
                                    <div class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center mx-auto mb-3" 
                                         style="width: 80px; height: 80px; font-size: 32px;">
                                        <?= strtoupper(substr($blog['author_name'], 0, 1)) ?>
                                    </div>
                                <?php endif; ?>
                                <h5><?= htmlspecialchars($blog['author_name']) ?></h5>
                                <p class="text-muted small mb-2">
                                    <?= htmlspecialchars($blog['current_position'] ?? 'Alumni') ?>
                                    <?php if ($blog['current_company']): ?>
                                        <br>@ <?= htmlspecialchars($blog['current_company']) ?>
                                    <?php endif; ?>
                                </p>
                                <p class="text-muted small">
                                    <i class="fas fa-graduation-cap"></i> <?= htmlspecialchars($blog['course_code']) ?> • Class of <?= $blog['batch_year'] ?>
                                </p>
                                <?php if ($blog['author_bio']): ?>
                                    <p class="small"><?= htmlspecialchars(substr($blog['author_bio'], 0, 150)) ?>...</p>
                                <?php endif; ?>
                                <a href="../alumni/view.php?id=<?= $blog['author_id'] ?>" class="btn btn-sm btn-outline-primary">
                                    View Profile
                                </a>
                            </div>
                        </div>

                        <!-- More from this author -->
                        <?php
                        $more_posts = fetchAll($conn, "SELECT id, title, slug, published_at, view_count 
                                                      FROM alumni_blogs 
                                                      WHERE author_id = ? AND id != ? AND status = 'published'
                                                      ORDER BY published_at DESC LIMIT 3", 
                                              "ii", [$blog['author_id'], $blog['id']]);
                        ?>
                        <?php if (!empty($more_posts)): ?>
                            <div class="card shadow-sm">
                                <div class="card-header bg-light">
                                    <i class="fas fa-list"></i> More from <?= explode(' ', $blog['author_name'])[0] ?>
                                </div>
                                <div class="list-group list-group-flush">
                                    <?php foreach ($more_posts as $post): ?>
                                        <a href="view.php?slug=<?= htmlspecialchars($post['slug']) ?>" 
                                           class="list-group-item list-group-item-action">
                                            <div class="fw-bold small"><?= htmlspecialchars($post['title']) ?></div>
                                            <div class="text-muted" style="font-size: 0.75rem;">
                                                <?= date('M d, Y', strtotime($post['published_at'])) ?> • 
                                                <?= number_format($post['view_count']) ?> views
                                            </div>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </main>
    </div>
</div>

<style>
.blog-content {
    font-size: 1.1rem;
    line-height: 1.8;
}
.like-btn.active {
    background-color: #dc3545;
    color: white;
    border-color: #dc3545;
}
.comment, .reply {
    transition: background-color 0.2s;
}
.comment:hover, .reply:hover {
    background-color: #f8f9fa;
}
</style>

<script>
// Like button functionality
document.querySelectorAll('.like-btn').forEach(btn => {
    btn.addEventListener('click', async function() {
        const blogId = this.dataset.blogId;
        const isLiked = this.dataset.liked === 'true';
        
        try {
            const response = await fetch('../ajax/blog_like.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: `blog_id=${blogId}&action=${isLiked ? 'unlike' : 'like'}`
            });
            
            const data = await response.json();
            
            if (data.success) {
                this.dataset.liked = data.liked ? 'true' : 'false';
                this.classList.toggle('active', data.liked);
                this.querySelector('.like-text').textContent = data.liked ? 'Liked' : 'Like';
                this.querySelector('.like-count').textContent = data.like_count;
            }
        } catch (error) {
            console.error('Error:', error);
        }
    });
});

// Reply button functionality
document.querySelectorAll('.reply-btn').forEach(btn => {
    btn.addEventListener('click', function() {
        const commentId = this.dataset.commentId;
        const commenterName = this.dataset.commenter;
        
        document.getElementById('parent_id').value = commentId;
        document.getElementById('comment').placeholder = `Replying to ${commenterName}...`;
        document.getElementById('comment').focus();
        document.querySelector('.cancel-reply').style.display = 'inline-block';
    });
});

// Cancel reply
document.querySelector('.cancel-reply').addEventListener('click', function() {
    document.getElementById('parent_id').value = '';
    document.getElementById('comment').placeholder = 'Share your thoughts...';
    this.style.display = 'none';
});
</script>

<!-- Admin Moderation Modals -->
<?php if (isAdmin() && $blog['user_id'] != getUserId()): ?>

<!-- Unpublish Modal -->
<div class="modal fade" id="unpublishModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-warning">
                <h5 class="modal-title">
                    <i class="fas fa-eye-slash"></i> Unpublish Blog Post
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info">
                    <i class="fas fa-info-circle"></i> <strong>What does unpublishing do?</strong>
                    <ul class="mb-0 mt-2">
                        <li>Hides the post from public view</li>
                        <li>Changes status to "Draft"</li>
                        <li>Author can still edit and republish</li>
                        <li>Does NOT delete the post permanently</li>
                    </ul>
                </div>
                <p class="mb-2"><strong>Post Title:</strong> <?= htmlspecialchars($blog['title']) ?></p>
                <p class="mb-2"><strong>Author:</strong> <?= htmlspecialchars($blog['author_name']) ?></p>
                <p class="text-muted">Are you sure you want to unpublish this blog post?</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <form method="POST" style="display: inline;">
                    <input type="hidden" name="unpublish_blog" value="1">
                    <button type="submit" class="btn btn-warning">
                        <i class="fas fa-eye-slash"></i> Unpublish Post
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Delete Modal -->
<div class="modal fade" id="deleteModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title">
                    <i class="fas fa-exclamation-triangle"></i> Delete Blog Post
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-triangle"></i> <strong>Warning: This action cannot be undone!</strong>
                    <ul class="mb-0 mt-2">
                        <li>Permanently deletes the blog post</li>
                        <li>Deletes all comments and likes</li>
                        <li>Removes all uploaded images/media</li>
                        <li>Author cannot recover this post</li>
                    </ul>
                </div>
                <p class="mb-2"><strong>Post Title:</strong> <?= htmlspecialchars($blog['title']) ?></p>
                <p class="mb-2"><strong>Author:</strong> <?= htmlspecialchars($blog['author_name']) ?></p>
                <p class="mb-2"><strong>Published:</strong> <?= date('F d, Y', strtotime($blog['published_at'] ?? $blog['created_at'])) ?></p>
                <p class="mb-3"><strong>Stats:</strong> <?= number_format($blog['view_count']) ?> views, <?= number_format($blog['like_count']) ?> likes, <?= number_format($blog['comment_count']) ?> comments</p>
                
                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" id="confirmDelete" required>
                    <label class="form-check-label" for="confirmDelete">
                        I understand this action is permanent and cannot be undone
                    </label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <form method="POST" style="display: inline;" id="deleteForm">
                    <input type="hidden" name="delete_blog" value="1">
                    <button type="submit" class="btn btn-danger" id="deleteBtn" disabled>
                        <i class="fas fa-trash"></i> Permanently Delete
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
// Enable delete button only when checkbox is checked
document.getElementById('confirmDelete')?.addEventListener('change', function() {
    document.getElementById('deleteBtn').disabled = !this.checked;
});

// Reset checkbox when modal is closed
document.getElementById('deleteModal')?.addEventListener('hidden.bs.modal', function() {
    document.getElementById('confirmDelete').checked = false;
    document.getElementById('deleteBtn').disabled = true;
});
</script>

<?php endif; ?>

<?php include '../includes/footer.php'; ?>
