<?php
require_once __DIR__ . '/../init.php';

header('Content-Type: application/json');

// Check if user is logged in
if (!isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'You must be logged in to like posts.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit;
}

$blog_id = isset($_POST['blog_id']) ? (int)$_POST['blog_id'] : 0;
$action = $_POST['action'] ?? '';

if ($blog_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid blog ID.']);
    exit;
}

// Verify blog exists
$blog = fetchOne($conn, "SELECT id FROM alumni_blogs WHERE id = ?", "i", [$blog_id]);
if (!$blog) {
    echo json_encode(['success' => false, 'message' => 'Blog post not found.']);
    exit;
}

$user_id = getUserId();

// Check if user already liked this post
$existing_like = fetchOne($conn, "SELECT id FROM blog_likes WHERE blog_id = ? AND user_id = ?", 
                          "ii", [$blog_id, $user_id]);

if ($action === 'like' && !$existing_like) {
    // Add like
    $stmt = $conn->prepare("INSERT INTO blog_likes (blog_id, user_id) VALUES (?, ?)");
    $stmt->bind_param("ii", $blog_id, $user_id);
    $stmt->execute();
    
    // Update like count
    $conn->query("UPDATE alumni_blogs SET like_count = like_count + 1 WHERE id = $blog_id");
    
    $liked = true;
} elseif ($action === 'unlike' && $existing_like) {
    // Remove like
    $conn->query("DELETE FROM blog_likes WHERE blog_id = $blog_id AND user_id = $user_id");
    
    // Update like count
    $conn->query("UPDATE alumni_blogs SET like_count = GREATEST(like_count - 1, 0) WHERE id = $blog_id");
    
    $liked = false;
} else {
    $liked = !empty($existing_like);
}

// Get updated like count
$blog = fetchOne($conn, "SELECT like_count FROM alumni_blogs WHERE id = ?", "i", [$blog_id]);

echo json_encode([
    'success' => true,
    'liked' => $liked,
    'like_count' => $blog['like_count']
]);
?>
