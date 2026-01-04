<?php
session_start();
header('Content-Type: application/json');
require_once __DIR__ . '/connectdb.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit;
}

if (!isset($_SESSION['username'])) {
    echo json_encode(['success' => false, 'message' => 'Not authenticated.']);
    exit;
}

$postId = isset($_POST['post_id']) ? (int)$_POST['post_id'] : 0;
$content = isset($_POST['content']) ? trim($_POST['content']) : '';
$username = $_SESSION['username'];

if ($postId <= 0 || $content === '') {
    echo json_encode(['success' => false, 'message' => 'Missing required fields.']);
    exit;
}

// Update only if the current user owns the post
$stmt = $conn->prepare('UPDATE posts SET content = ? WHERE id = ? AND username = ?');
if (!$stmt) {
    echo json_encode(['success' => false, 'message' => 'Database error.']);
    exit;
}
$stmt->bind_param('sis', $content, $postId, $username);

if ($stmt->execute() && $stmt->affected_rows > 0) {
    echo json_encode(['success' => true, 'content' => $content]);
} else {
    echo json_encode(['success' => false, 'message' => 'Failed to update post or not authorized.']);
}

$stmt->close();
$conn->close();
