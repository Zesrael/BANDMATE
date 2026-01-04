<?php
session_start();
header('Content-Type: application/json');
include 'connectdb.php';

// Ensure authenticated user
if (!isset($_SESSION['username'])) {
    echo json_encode(['success' => false, 'message' => 'Not authenticated.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['post_id'])) {
    $postId = (int)$_POST['post_id'];
    $username = $_SESSION['username'];

    if ($postId <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid post id.']);
        exit;
    }

    $stmt = $conn->prepare('DELETE FROM posts WHERE id = ? AND username = ?');
    if (!$stmt) {
        echo json_encode(['success' => false, 'message' => 'Database error.']);
        exit;
    }
    $stmt->bind_param('is', $postId, $username);

    if ($stmt->execute() && $stmt->affected_rows > 0) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to delete the post or not authorized.']);
    }

    $stmt->close();
    $conn->close();
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request.']);
}
?>