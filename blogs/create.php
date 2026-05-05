<?php
require_once __DIR__ . '/../init.php';
require_once INCLUDES_PATH . '/auth.php';

requireLogin();
requireAlumni(); // Only alumni can create blog posts

$pageTitle = 'Create Blog Post';

// Get alumni profile
$alumni = fetchOne($conn, "SELECT * FROM alumni_profiles WHERE user_id = ?", "i", [getUserId()]);

if (!$alumni) {
    setFlashMessage('You need to complete your alumni profile first.', 'error');
    header('Location: ../profile.php');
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
    
    // Generate slug from title
    $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $title)));
    
    // Check if slug already exists
    $existing = fetchOne($conn, "SELECT id FROM alumni_blogs WHERE slug = ?", "s", [$slug]);
    if ($existing) {
        $slug .= '-' . time();
    }
    
    if (empty($errors)) {
        // Handle featured image upload
        $featured_image = null;
        if (isset($_FILES['featured_image']) && $_FILES['featured_image']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['featured_image'];
            $allowed_types = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif'];
            $max_size = 5 * 1024 * 1024; // 5MB
            
            if (!in_array($file['type'], $allowed_types)) {
                $errors[] = 'Invalid featured image type. Only JPG, PNG, and GIF are allowed.';
            } elseif ($file['size'] > $max_size) {
                $errors[] = 'Featured image is too large. Maximum size is 5MB.';
            } else {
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
            
            // Set published_at if publishing
            $published_at = ($status === 'published') ? date('Y-m-d H:i:s') : null;
            
            // Insert blog post
            $sql = "INSERT INTO alumni_blogs (author_id, user_id, title, slug, content, excerpt, featured_image, category, status, is_public, published_at) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param(
                "iisssssssis",
                $alumni['id'],
                getUserId(),
                $title,
                $slug,
                $content,
                $excerpt,
                $featured_image,
                $category,
                $status,
                $is_public,
                $published_at
            );
            
            if ($stmt->execute()) {
                $blog_id = $conn->insert_id;
                
                // Handle additional media uploads
                if (isset($_FILES['media']) && is_array($_FILES['media']['name'])) {
                    $media_count = count($_FILES['media']['name']);
                    for ($i = 0; $i < $media_count; $i++) {
                        if ($_FILES['media']['error'][$i] === UPLOAD_ERR_OK) {
                            $media_file = [
                                'name' => $_FILES['media']['name'][$i],
                                'type' => $_FILES['media']['type'][$i],
                                'tmp_name' => $_FILES['media']['tmp_name'][$i],
                                'size' => $_FILES['media']['size'][$i]
                            ];
                            
                            // Determine media type
                            $is_image = strpos($media_file['type'], 'image/') === 0;
                            $is_video = strpos($media_file['type'], 'video/') === 0;
                            
                            if ($is_image || $is_video) {
                                $media_type = $is_image ? 'image' : 'video';
                                $max_media_size = $is_image ? (5 * 1024 * 1024) : (20 * 1024 * 1024);
                                
                                if ($media_file['size'] <= $max_media_size) {
                                    $extension = pathinfo($media_file['name'], PATHINFO_EXTENSION);
                                    $media_filename = 'media_' . time() . '_' . uniqid() . '.' . $extension;
                                    $media_dir = $is_image ? 'images' : 'videos';
                                    $media_path = "../uploads/blogs/$media_dir/" . $media_filename;
                                    
                                    if (move_uploaded_file($media_file['tmp_name'], $media_path)) {
                                        $file_path = "uploads/blogs/$media_dir/" . $media_filename;
                                        $media_sql = "INSERT INTO blog_media (blog_id, media_type, filename, original_filename, file_path, file_size, mime_type, display_order) 
                                                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
                                        $media_stmt = $conn->prepare($media_sql);
                                        $media_stmt->bind_param(
                                            "issssiis",
                                            $blog_id,
                                            $media_type,
                                            $media_filename,
                                            $media_file['name'],
                                            $file_path,
                                            $media_file['size'],
                                            $media_file['type'],
                                            $i
                                        );
                                        $media_stmt->execute();
                                    }
                                }
                            }
                        }
                    }
                }
                
                if ($status === 'published') {
                    $msg = 'Blog post "' . htmlspecialchars($title) . '" has been created and published!';
                } else {
                    $msg = 'Blog post "' . htmlspecialchars($title) . '" has been saved as draft.';
                }
                setFlashMessage($msg, 'success');
                header('Location: view.php?slug=' . $slug);
                exit;
            } else {
                $errors[] = 'Failed to create blog post. Please try again.';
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
                    <i class="fas fa-pen text-primary"></i> Share Your Story
                </h1>
                <div class="btn-toolbar mb-2 mb-md-0">
                    <a href="index.php" class="btn btn-outline-secondary">
                        <i class="fas fa-arrow-left"></i> Back to Blogs
                    </a>
                </div>
            </div>

            <div class="row">
                <div class="col-lg-8">
                    <div class="card shadow-sm">
                        <div class="card-body">
                            <form method="POST" enctype="multipart/form-data">
                                <!-- Title -->
                                <div class="mb-3">
                                    <label for="title" class="form-label">Title <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="title" name="title" 
                                           value="<?= htmlspecialchars($_POST['title'] ?? '') ?>" required maxlength="255"
                                           placeholder="Give your story a compelling title...">
                                    <div class="form-text">Maximum 255 characters</div>
                                </div>

                                <!-- Category -->
                                <div class="mb-3">
                                    <label for="category" class="form-label">Category <span class="text-danger">*</span></label>
                                    <select class="form-select" id="category" name="category" required>
                                        <option value="Experience" <?= ($_POST['category'] ?? '') == 'Experience' ? 'selected' : '' ?>>Experience</option>
                                        <option value="Motivation" <?= ($_POST['category'] ?? '') == 'Motivation' ? 'selected' : '' ?>>Motivation</option>
                                        <option value="Career Tips" <?= ($_POST['category'] ?? '') == 'Career Tips' ? 'selected' : '' ?>>Career Tips</option>
                                        <option value="Life Updates" <?= ($_POST['category'] ?? '') == 'Life Updates' ? 'selected' : '' ?>>Life Updates</option>
                                        <option value="Achievement" <?= ($_POST['category'] ?? '') == 'Achievement' ? 'selected' : '' ?>>Achievement</option>
                                        <option value="Other" <?= ($_POST['category'] ?? '') == 'Other' ? 'selected' : '' ?>>Other</option>
                                    </select>
                                </div>

                                <!-- Excerpt -->
                                <div class="mb-3">
                                    <label for="excerpt" class="form-label">Excerpt (Optional)</label>
                                    <textarea class="form-control" id="excerpt" name="excerpt" rows="2" maxlength="500"
                                              placeholder="A short summary of your post (optional - will be auto-generated if left blank)"><?= htmlspecialchars($_POST['excerpt'] ?? '') ?></textarea>
                                    <div class="form-text">Maximum 500 characters. This will appear in blog listings.</div>
                                </div>

                                <!-- Content -->
                                <div class="mb-3">
                                    <label for="content" class="form-label">Content <span class="text-danger">*</span></label>
                                    <textarea class="form-control" id="content" name="content" rows="15" required
                                              placeholder="Share your story, experiences, or insights..."><?= htmlspecialchars($_POST['content'] ?? '') ?></textarea>
                                    <div class="form-text">Write your full story here. You can use paragraphs for better readability.</div>
                                </div>

                                <!-- Featured Image -->
                                <div class="mb-3">
                                    <label for="featured_image" class="form-label">Featured Image (Optional)</label>
                                    <input type="file" class="form-control" id="featured_image" name="featured_image" 
                                           accept="image/jpeg,image/jpg,image/png,image/gif">
                                    <div class="form-text">Main image for your blog post. Max 5MB. Supported: JPG, PNG, GIF</div>
                                    <div id="featured_preview" class="mt-2"></div>
                                </div>

                                <!-- Additional Media -->
                                <div class="mb-3">
                                    <label for="media" class="form-label">Additional Media (Optional)</label>
                                    <input type="file" class="form-control" id="media" name="media[]" multiple
                                           accept="image/jpeg,image/jpg,image/png,image/gif,video/mp4,video/webm">
                                    <div class="form-text">Add more images (max 5MB each) or videos (max 20MB each) to your post.</div>
                                    <div id="media_preview" class="mt-2 row g-2"></div>
                                </div>

                                <!-- Privacy -->
                                <div class="mb-3">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" id="is_public" name="is_public" 
                                               <?= isset($_POST['is_public']) || !isset($_POST['title']) ? 'checked' : '' ?>>
                                        <label class="form-check-label" for="is_public">
                                            <i class="fas fa-globe text-primary"></i> Make this post public
                                        </label>
                                        <div class="form-text">If unchecked, only alumni members can view this post.</div>
                                    </div>
                                </div>

                                <!-- Submit Buttons -->
                                <div class="d-flex gap-2">
                                    <button type="submit" name="status" value="published" class="btn btn-primary">
                                        <i class="fas fa-paper-plane"></i> Publish Now
                                    </button>
                                    <button type="submit" name="status" value="draft" class="btn btn-outline-secondary">
                                        <i class="fas fa-save"></i> Save as Draft
                                    </button>
                                    <a href="index.php" class="btn btn-outline-danger">
                                        <i class="fas fa-times"></i> Cancel
                                    </a>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Tips Sidebar -->
                <div class="col-lg-4">
                    <div class="card shadow-sm mb-3">
                        <div class="card-header bg-primary text-white">
                            <i class="fas fa-lightbulb"></i> Writing Tips
                        </div>
                        <div class="card-body">
                            <ul class="small mb-0">
                                <li class="mb-2">Be authentic and share your genuine experiences</li>
                                <li class="mb-2">Use paragraphs to break up long content</li>
                                <li class="mb-2">Include specific examples and details</li>
                                <li class="mb-2">Add relevant images or videos to enhance your story</li>
                                <li class="mb-2">Proofread before publishing</li>
                                <li class="mb-0">Consider how your story can inspire or help others</li>
                            </ul>
                        </div>
                    </div>

                    <div class="card shadow-sm">
                        <div class="card-header bg-success text-white">
                            <i class="fas fa-info-circle"></i> Guidelines
                        </div>
                        <div class="card-body small">
                            <p><strong>Do:</strong></p>
                            <ul class="mb-2">
                                <li>Share your professional journey</li>
                                <li>Offer career advice</li>
                                <li>Celebrate achievements</li>
                                <li>Motivate fellow alumni</li>
                            </ul>
                            <p><strong>Don't:</strong></p>
                            <ul class="mb-0">
                                <li>Post inappropriate content</li>
                                <li>Share false information</li>
                                <li>Violate privacy of others</li>
                                <li>Use offensive language</li>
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

// Additional media preview
document.getElementById('media').addEventListener('change', function(e) {
    const preview = document.getElementById('media_preview');
    preview.innerHTML = '';
    
    if (this.files) {
        Array.from(this.files).forEach((file, index) => {
            const isImage = file.type.startsWith('image/');
            const isVideo = file.type.startsWith('video/');
            
            if (isImage) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    const col = document.createElement('div');
                    col.className = 'col-4';
                    col.innerHTML = `
                        <img src="${e.target.result}" class="img-thumbnail" style="height: 100px; object-fit: cover;">
                        <div class="small text-muted">${file.name}</div>
                    `;
                    preview.appendChild(col);
                };
                reader.readAsDataURL(file);
            } else if (isVideo) {
                const col = document.createElement('div');
                col.className = 'col-4';
                col.innerHTML = `
                    <div class="border rounded p-2 text-center" style="height: 100px; display: flex; align-items: center; justify-content: center;">
                        <i class="fas fa-video fa-2x text-primary"></i>
                    </div>
                    <div class="small text-muted">${file.name}</div>
                `;
                preview.appendChild(col);
            }
        });
    }
});
</script>

<?php include '../includes/footer.php'; ?>
