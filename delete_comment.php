<?php
session_start();
header('Content-Type: application/json');

require_once 'connectdb.php';

// Ensure user is logged in
if (!isset($_SESSION['username'])) {
    echo json_encode(['success' => false, 'error' => 'Not authenticated']);
    exit();
}

$username = $_SESSION['username'];
$commentId = isset($_POST['comment_id']) ? (int)$_POST['comment_id'] : 0;

if ($commentId <= 0) {
    echo json_encode(['success' => false, 'error' => 'Invalid comment_id']);
    exit();
}

// Find the comment owner
$commentOwner = null;
$postId = null;
$postOwner = null;
if ($stmt = $conn->prepare('SELECT c.username AS comment_owner, c.post_id, p.username AS post_owner FROM comments c JOIN posts p ON c.post_id = p.id WHERE c.id = ?')) {
    $stmt->bind_param('i', $commentId);
    $stmt->execute();
    $stmt->bind_result($commentOwner, $postId, $postOwner);
    $stmt->fetch();
    $stmt->close();
}

if (!$commentOwner) {
    echo json_encode(['success' => false, 'error' => 'Comment not found']);
    exit();
}

// Allow if current user is comment owner OR post owner
if (!($commentOwner === $username || $postOwner === $username)) {
    echo json_encode(['success' => false, 'error' => 'Not authorized to delete this comment']);
    exit();
}

// Delete the comment
if ($del = $conn->prepare('DELETE FROM comments WHERE id = ?')) {
    $del->bind_param('i', $commentId);
    if ($del->execute()) {
        $del->close();
        echo json_encode(['success' => true, 'post_id' => (int)$postId, 'deleted_id' => (int)$commentId]);
        exit();
    } else {
        $err = $del->error;
        $del->close();
        echo json_encode(['success' => false, 'error' => 'Failed to delete: ' . $err]);
        exit();
    }
}

echo json_encode(['success' => false, 'error' => 'Server error']);
exit();
