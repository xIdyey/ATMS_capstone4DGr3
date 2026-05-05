<?php
require_once __DIR__ . '/../init.php';
require_once INCLUDES_PATH . '/auth.php';

requireLogin();

$pageTitle = 'Edit Blog Post';

$post_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($post_id <= 0) {
    setFlashMessage('Invalid blog post ID.', 'error');
    header('Location: index.php');
    exit;
}

// Get blog post
$blog = fetchOne($conn, "SELECT * FROM alumni_blogs WHERE id = ?", "i", [$post_id]);

if (!$blog) {
    setFlashMessage('Blog post not found.', 'error');
    header('Location: index.php');
    exit;
}

// Check authorization (only author can edit - admins can delete/unpublish but not edit)
if ($blog['user_id'] != getUserId()) {
    setFlashMessage('You are not authorized to edit this post. Only the author can edit their own content.', 'error');
    header('Location: view.php?slug=' . $blog['slug']);
    exit;
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim($_POST['title'] ?? '');
    $content = trim($_POST['content'] ?? '');
    $excerpt = trim($_POST['excerpt'] ?? '');
    $category = $_POST['category'] ?? 'Experience';
    $is_public = isset($_POST['is_public']) ? 1 : 0;
    $status = $_POST['status'] ?? 'draft';
    
    $errors = [];
    
    // Validation
    if (empty($title)) {
        $errors[] = 'Title is required';
    } elseif (strlen($title) > 255) {
        $errors[] = 'Title is too long (max 255 characters)';
    }
    
    if (empty($content)) {
        $errors[] = 'Content is required';
    }
    
    if (!empty($excerpt) && strlen($excerpt) > 500) {
        $errors[] = 'Excerpt is too long (max 500 characters)';
    }
    
    // Generate slug if title changed
    $slug = $blog['slug'];
    if ($title !== $blog['title']) {
        $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $title)));
        
        // Check if new slug already exists
        $existing = fetchOne($conn, "SELECT id FROM alumni_blogs WHERE slug = ? AND id != ?", "si", [$slug, $post_id]);
        if ($existing) {
            $slug .= '-' . time();
        }
    }
    
    if (empty($errors)) {
        // Handle featured image upload
        $featured_image = $blog['featured_image'];
        if (isset($_FILES['featured_image']) && $_FILES['featured_image']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['featured_image'];
            $allowed_types = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif'];
            $max_size = 5 * 1024 * 1024; // 5MB
            
            if (!in_array($file['type'], $allowed_types)) {
                $errors[] = 'Invalid featured image type. Only JPG, PNG, and GIF are allowed.';
            } elseif ($file['size'] > $max_size) {
                $errors[] = 'Featured image is too large. Maximum size is 5MB.';
            } else {
                // Delete old image if exists
                if ($featured_image && file_exists('../' . $featured_image)) {
                    unlink('../' . $featured_image);
                }
                
                $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
                $filename = 'blog_' . time() . '_' . uniqid() . '.' . $extension;
                $upload_path = '../uploads/blogs/images/' . $filename;
                
                if (move_uploaded_file($file['tmp_name'], $upload_path)) {
                    $featured_image = 'uploads/blogs/images/' . $filename;
                } else {
                    $errors[] = 'Failed to upload featured image.';
                }
            }
        }
        
        if (empty($errors)) {
            // Auto-generate excerpt if not provided
            if (empty($excerpt)) {
                $excerpt = substr(strip_tags($content), 0, 200);
            }
            
            // Set published_at if publishing for the first time
            $published_at = $blog['published_at'];
            if ($status === 'published' && empty($published_at)) {
                $published_at = date('Y-m-d H:i:s');
            }
            
            // Update blog post
            $sql = "UPDATE alumni_blogs SET 
                    title = ?, 
                    slug = ?, 
                    content = ?, 
                    excerpt = ?, 
                    featured_image = ?, 
                    category = ?, 
                    status = ?, 
                    is_public = ?, 
                    published_at = ?,
                    updated_at = CURRENT_TIMESTAMP
                    WHERE id = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param(
                "sssssssssi",
                $title,
                $slug,
                $content,
                $excerpt,
                $featured_image,
                $category,
                $status,
                $is_public,
                $published_at,
                $post_id
            );
            
            if ($stmt->execute()) {
                if ($status === 'published' && empty($blog['published_at'])) {
                    $msg = 'Blog post "' . htmlspecialchars($title) . '" has been published successfully!';
                } elseif ($status === 'published') {
                    $msg = 'Blog post "' . htmlspecialchars($title) . '" has been updated and republished!';
                } else {
                    $msg = 'Blog post "' . htmlspecialchars($title) . '" has been saved as draft.';
                }
                setFlashMessage($msg, 'success');
                header('Location: view.php?slug=' . $slug);
                exit;
            } else {
                $errors[] = 'Failed to update blog post. Please try again.';
            }
        }
    }
    
    if (!empty($errors)) {
        $error_msg = implode('<br>', $errors);
        setFlashMessage($error_msg, 'error');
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
                    <i class="fas fa-edit text-primary"></i> Edit Blog Post
                </h1>
                <div class="btn-toolbar mb-2 mb-md-0">
                    <a href="view.php?slug=<?= htmlspecialchars($blog['slug']) ?>" class="btn btn-outline-secondary">
                        <i class="fas fa-arrow-left"></i> Back to Post
                    </a>
                </div>
            </div>

            <div class="row">
                <div class="col-lg-9">
                    <div class="card shadow-sm">
                        <div class="card-body">
                            <form method="POST" enctype="multipart/form-data">
                                <!-- Title -->
                                <div class="mb-3">
                                    <label for="title" class="form-label">Title <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="title" name="title" 
                                           value="<?= htmlspecialchars($_POST['title'] ?? $blog['title']) ?>" required maxlength="255">
                                </div>

                                <!-- Category -->
                                <div class="mb-3">
                                    <label for="category" class="form-label">Category <span class="text-danger">*</span></label>
                                    <select class="form-select" id="category" name="category" required>
                                        <?php
                                        $current_cat = $_POST['category'] ?? $blog['category'];
                                        $categories = ['Experience', 'Motivation', 'Career Tips', 'Life Updates', 'Achievement', 'Other'];
                                        foreach ($categories as $cat):
                                        ?>
                                            <option value="<?= $cat ?>" <?= $current_cat == $cat ? 'selected' : '' ?>><?= $cat ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <!-- Excerpt -->
                                <div class="mb-3">
                                    <label for="excerpt" class="form-label">Excerpt (Optional)</label>
                                    <textarea class="form-control" id="excerpt" name="excerpt" rows="2" maxlength="500"><?= htmlspecialchars($_POST['excerpt'] ?? $blog['excerpt']) ?></textarea>
                                    <div class="form-text">Maximum 500 characters.</div>
                                </div>

                                <!-- Content -->
                                <div class="mb-3">
                                    <label for="content" class="form-label">Content <span class="text-danger">*</span></label>
                                    <textarea class="form-control" id="content" name="content" rows="15" required><?= htmlspecialchars($_POST['content'] ?? $blog['content']) ?></textarea>
                                </div>

                                <!-- Current Featured Image -->
                                <?php if ($blog['featured_image']): ?>
                                    <div class="mb-3">
                                        <label class="form-label">Current Featured Image</label>
                                        <div>
                                            <img src="../<?= htmlspecialchars($blog['featured_image']) ?>" 
                                                 class="img-thumbnail" style="max-height: 200px;" alt="Current featured image">
                                        </div>
                                    </div>
                                <?php endif; ?>

                                <!-- Featured Image Upload -->
                                <div class="mb-3">
                                    <label for="featured_image" class="form-label">
                                        <?= $blog['featured_image'] ? 'Replace Featured Image' : 'Featured Image' ?> (Optional)
                                    </label>
                                    <input type="file" class="form-control" id="featured_image" name="featured_image" 
                                           accept="image/jpeg,image/jpg,image/png,image/gif">
                                    <div class="form-text">Max 5MB. Supported: JPG, PNG, GIF</div>
                                    <div id="featured_preview" class="mt-2"></div>
                                </div>

                                <!-- Privacy -->
                                <div class="mb-3">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" id="is_public" name="is_public" 
                                               <?= (isset($_POST['is_public']) ? isset($_POST['is_public']) : $blog['is_public']) ? 'checked' : '' ?>>
                                        <label class="form-check-label" for="is_public">
                                            <i class="fas fa-globe text-primary"></i> Make this post public
                                        </label>
                                    </div>
                                </div>

                                <!-- Submit Buttons -->
                                <div class="d-flex gap-2">
                                    <button type="submit" name="status" value="published" class="btn btn-primary">
                                        <i class="fas fa-check"></i> <?= $blog['status'] === 'published' ? 'Update & Publish' : 'Publish Now' ?>
                                    </button>
                                    <button type="submit" name="status" value="draft" class="btn btn-outline-secondary">
                                        <i class="fas fa-save"></i> Save as Draft
                                    </button>
                                    <a href="view.php?slug=<?= htmlspecialchars($blog['slug']) ?>" class="btn btn-outline-danger">
                                        <i class="fas fa-times"></i> Cancel
                                    </a>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Sidebar -->
                <div class="col-lg-3">
                    <div class="card shadow-sm">
                        <div class="card-header bg-primary text-white">
                            <i class="fas fa-info-circle"></i> Post Info
                        </div>
                        <div class="card-body">
                            <p class="mb-2"><strong>Status:</strong> 
                                <span class="badge bg-<?= $blog['status'] === 'published' ? 'success' : 'warning' ?>">
                                    <?= ucfirst($blog['status']) ?>
                                </span>
                            </p>
                            <p class="mb-2"><strong>Created:</strong><br>
                                <small><?= date('M d, Y g:i A', strtotime($blog['created_at'])) ?></small>
                            </p>
                            <?php if ($blog['published_at']): ?>
                                <p class="mb-2"><strong>Published:</strong><br>
                                    <small><?= date('M d, Y g:i A', strtotime($blog['published_at'])) ?></small>
                                </p>
                            <?php endif; ?>
                            <p class="mb-2"><strong>Last Updated:</strong><br>
                                <small><?= date('M d, Y g:i A', strtotime($blog['updated_at'])) ?></small>
                            </p>
                            <hr>
                            <p class="mb-2"><strong>Stats:</strong></p>
                            <ul class="list-unstyled small">
                                <li><i class="fas fa-eye text-primary"></i> <?= number_format($blog['view_count']) ?> views</li>
                                <li><i class="fas fa-heart text-danger"></i> <?= number_format($blog['like_count']) ?> likes</li>
                                <li><i class="fas fa-comment text-success"></i> <?= number_format($blog['comment_count']) ?> comments</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
</div>

<script>
// Featured image preview
document.getElementById('featured_image').addEventListener('change', function(e) {
    const preview = document.getElementById('featured_preview');
    preview.innerHTML = '';
    
    if (this.files && this.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) {
            preview.innerHTML = `
                <img src="${e.target.result}" class="img-thumbnail" style="max-height: 200px;">
            `;
        };
        reader.readAsDataURL(this.files[0]);
    }
});
</script>

<?php include '../includes/footer.php'; ?>
