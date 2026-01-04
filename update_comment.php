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

$commentId = isset($_POST['comment_id']) ? (int)$_POST['comment_id'] : 0;
$text = isset($_POST['text']) ? trim($_POST['text']) : '';
$username = $_SESSION['username'];

if ($commentId <= 0 || $text === '') {
    echo json_encode(['success' => false, 'message' => 'Missing required fields.']);
    exit;
}

// Verify ownership first
$chk = $conn->prepare('SELECT username, comment FROM comments WHERE id = ? LIMIT 1');
if (!$chk) {
    echo json_encode(['success' => false, 'message' => 'Database error.']);
    exit;
}
$chk->bind_param('i', $commentId);
$chk->execute();
$chk->bind_result($ownerUsername, $existingComment);
if (!$chk->fetch()) {
    $chk->close();
    echo json_encode(['success' => false, 'message' => 'Comment not found.']);
    exit;
}
$chk->close();

if ($ownerUsername !== $username) {
    echo json_encode(['success' => false, 'message' => 'Not authorized to edit this comment.']);
    exit;
}

// Update comment (ownership verified). Treat no-change as success.
$stmt = $conn->prepare('UPDATE comments SET comment = ? WHERE id = ?');
if (!$stmt) {
    echo json_encode(['success' => false, 'message' => 'Database error.']);
    exit;
}
$stmt->bind_param('si', $text, $commentId);
if ($stmt->execute()) {
    $noChange = ($stmt->affected_rows === 0) && ($existingComment === $text);
    echo json_encode(['success' => true, 'text' => $text, 'comment_id' => $commentId, 'no_change' => $noChange]);
} else {
    echo json_encode(['success' => false, 'message' => 'Failed to update comment.']);
}

$stmt->close();
$conn->close();
