<?php
require_once __DIR__ . '/../init.php';
require_once INCLUDES_PATH . '/auth.php';

requireLogin();
requireAlumni();

$pageTitle = 'My Blog Posts';

// Get alumni profile
$alumni = fetchOne($conn, "SELECT id FROM alumni_profiles WHERE user_id = ?", "i", [getUserId()]);

// Handle delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_post'])) {
    $post_id = (int)$_POST['post_id'];
    
    // Verify ownership
    $post = fetchOne($conn, "SELECT * FROM alumni_blogs WHERE id = ? AND author_id = ?", 
                     "ii", [$post_id, $alumni['id']]);
    
    if ($post) {
        // Delete associated files
        if ($post['featured_image'] && file_exists('../' . $post['featured_image'])) {
            unlink('../' . $post['featured_image']);
        }
        
        // Get and delete media files
        $media_files = fetchAll($conn, "SELECT file_path FROM blog_media WHERE blog_id = ?", "i", [$post_id]);
        foreach ($media_files as $media) {
            if (file_exists('../' . $media['file_path'])) {
                unlink('../' . $media['file_path']);
            }
        }
        
        // Delete post (cascades to media and comments)
        $conn->query("DELETE FROM alumni_blogs WHERE id = $post_id");
        
        setFlashMessage('Blog post "' . htmlspecialchars($post['title']) . '" has been deleted.', 'info');
    }
    header('Location: my-posts.php');
    exit;
}

// Get all posts by this author
$my_posts = fetchAll($conn, "SELECT * FROM alumni_blogs WHERE author_id = ? ORDER BY created_at DESC", 
                     "i", [$alumni['id']]);

// Calculate stats
$total_posts = count($my_posts);
$published_posts = count(array_filter($my_posts, fn($p) => $p['status'] === 'published'));
$draft_posts = count(array_filter($my_posts, fn($p) => $p['status'] === 'draft'));
$total_views = array_sum(array_column($my_posts, 'view_count'));
$total_likes = array_sum(array_column($my_posts, 'like_count'));
$total_comments = array_sum(array_column($my_posts, 'comment_count'));

include '../includes/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <?php include '../includes/sidebar.php'; ?>
        
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2">
                    <i class="fas fa-list text-primary"></i> My Blog Posts
                </h1>
                <div class="btn-toolbar mb-2 mb-md-0">
                    <a href="create.php" class="btn btn-primary">
                        <i class="fas fa-plus"></i> Create New Post
                    </a>
                    <a href="index.php" class="btn btn-outline-secondary ms-2">
                        <i class="fas fa-arrow-left"></i> Back to Blogs
                    </a>
                </div>
            </div>

            <!-- Statistics -->
            <div class="row mb-4">
                <div class="col-md-3">
                    <div class="card border-primary">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="text-muted mb-0">Total Posts</h6>
                                    <h3 class="mb-0"><?= $total_posts ?></h3>
                                </div>
                                <i class="fas fa-file-alt fa-2x text-primary opacity-50"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card border-success">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="text-muted mb-0">Published</h6>
                                    <h3 class="mb-0"><?= $published_posts ?></h3>
                                </div>
                                <i class="fas fa-check-circle fa-2x text-success opacity-50"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card border-warning">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="text-muted mb-0">Drafts</h6>
                                    <h3 class="mb-0"><?= $draft_posts ?></h3>
                                </div>
                                <i class="fas fa-edit fa-2x text-warning opacity-50"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card border-info">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="text-muted mb-0">Total Views</h6>
                                    <h3 class="mb-0"><?= number_format($total_views) ?></h3>
                                </div>
                                <i class="fas fa-eye fa-2x text-info opacity-50"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Engagement Stats -->
            <div class="row mb-4">
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-body">
                            <h6 class="text-muted mb-3">Engagement Overview</h6>
                            <div class="d-flex justify-content-around">
                                <div class="text-center">
                                    <i class="fas fa-heart fa-2x text-danger mb-2"></i>
                                    <div><strong><?= number_format($total_likes) ?></strong></div>
                                    <div class="small text-muted">Total Likes</div>
                                </div>
                                <div class="text-center">
                                    <i class="fas fa-comment fa-2x text-primary mb-2"></i>
                                    <div><strong><?= number_format($total_comments) ?></strong></div>
                                    <div class="small text-muted">Total Comments</div>
                                </div>
                                <div class="text-center">
                                    <i class="fas fa-chart-line fa-2x text-success mb-2"></i>
                                    <div><strong><?= $total_posts > 0 ? number_format($total_views / $total_posts, 1) : 0 ?></strong></div>
                                    <div class="small text-muted">Avg Views/Post</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Posts List -->
            <?php if (empty($my_posts)): ?>
                <div class="alert alert-info">
                    <i class="fas fa-info-circle"></i> You haven't created any blog posts yet. 
                    <a href="create.php" class="alert-link">Create your first post!</a>
                </div>
            <?php else: ?>
                <div class="card shadow-sm">
                    <div class="card-header bg-light">
                        <h5 class="mb-0">All Posts</h5>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Title</th>
                                    <th>Category</th>
                                    <th>Status</th>
                                    <th>Stats</th>
                                    <th>Date</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($my_posts as $post): ?>
                                    <tr>
                                        <td>
                                            <a href="view.php?slug=<?= htmlspecialchars($post['slug']) ?>" class="text-decoration-none">
                                                <?= htmlspecialchars($post['title']) ?>
                                            </a>
                                            <?php if ($post['is_featured']): ?>
                                                <span class="badge bg-warning text-dark ms-1">
                                                    <i class="fas fa-star"></i>
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="badge bg-primary"><?= htmlspecialchars($post['category']) ?></span>
                                        </td>
                                        <td>
                                            <?php if ($post['status'] === 'published'): ?>
                                                <span class="badge bg-success">Published</span>
                                            <?php elseif ($post['status'] === 'draft'): ?>
                                                <span class="badge bg-warning text-dark">Draft</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary"><?= ucfirst($post['status']) ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <small class="text-muted">
                                                <i class="fas fa-eye"></i> <?= number_format($post['view_count']) ?> •
                                                <i class="fas fa-heart"></i> <?= number_format($post['like_count']) ?> •
                                                <i class="fas fa-comment"></i> <?= number_format($post['comment_count']) ?>
                                            </small>
                                        </td>
                                        <td>
                                            <small class="text-muted">
                                                <?= date('M d, Y', strtotime($post['published_at'] ?? $post['created_at'])) ?>
                                            </small>
                                        </td>
                                        <td>
                                            <div class="btn-group btn-group-sm">
                                                <a href="view.php?slug=<?= htmlspecialchars($post['slug']) ?>" 
                                                   class="btn btn-outline-primary" title="View">
                                                    <i class="fas fa-eye"></i>
                                                </a>
                                                <a href="edit.php?id=<?= $post['id'] ?>" 
                                                   class="btn btn-outline-secondary" title="Edit">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                                <button type="button" class="btn btn-outline-danger" 
                                                        onclick="confirmDelete(<?= $post['id'] ?>, '<?= htmlspecialchars(addslashes($post['title'])) ?>')" 
                                                        title="Delete">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>
        </main>
    </div>
</div>

<!-- Delete Confirmation Modal -->
<div class="modal fade" id="deleteModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title"><i class="fas fa-exclamation-triangle"></i> Confirm Delete</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to delete this blog post?</p>
                <p class="fw-bold" id="deletePostTitle"></p>
                <p class="text-danger small">This action cannot be undone. All comments and media will also be deleted.</p>
            </div>
            <div class="modal-footer">
                <form method="POST" id="deleteForm">
                    <input type="hidden" name="post_id" id="deletePostId">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="delete_post" class="btn btn-danger">
                        <i class="fas fa-trash"></i> Delete Post
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
function confirmDelete(postId, postTitle) {
    document.getElementById('deletePostId').value = postId;
    document.getElementById('deletePostTitle').textContent = postTitle;
    new bootstrap.Modal(document.getElementById('deleteModal')).show();
}
</script>

<?php include '../includes/footer.php'; ?>
