<?php
session_start();
header('Content-Type: application/json');
require_once __DIR__ . '/connectdb.php';
require_once __DIR__ . '/rating_utils.php';

$response = ['success' => false, 'message' => 'Unknown error'];

if (!$conn || $conn->connect_error) {
    echo json_encode(['success' => false, 'message' => 'Database connection failed']);
    exit;
}

ensure_user_ratings_table($conn);

$current_user_id = isset($_SESSION['unique_id']) ? (int)$_SESSION['unique_id'] : 0;
if (!$current_user_id) {
    echo json_encode(['success' => false, 'message' => 'You must be logged in to rate users.']);
    exit;
}

$rated_user_id = isset($_POST['rated_user_id']) ? (int)$_POST['rated_user_id'] : 0;
$rating = isset($_POST['rating']) ? (int)$_POST['rating'] : 0;

if ($rated_user_id <= 0 || $rating < 1 || $rating > 5) {
    echo json_encode(['success' => false, 'message' => 'Invalid rating data.']);
    exit;
}

if ($rated_user_id === $current_user_id) {
    echo json_encode(['success' => false, 'message' => 'You cannot rate yourself.']);
    exit;
}

$stmt = $conn->prepare("INSERT INTO user_ratings (rated_user_id, rater_user_id, rating, created_at, updated_at)
VALUES (?, ?, ?, NOW(), NOW())
ON DUPLICATE KEY UPDATE rating = VALUES(rating), updated_at = NOW()");

if (!$stmt) {
    echo json_encode(['success' => false, 'message' => 'Failed to prepare rating statement.']);
    exit;
}

$stmt->bind_param('iii', $rated_user_id, $current_user_id, $rating);

if (!$stmt->execute()) {
    $stmt->close();
    echo json_encode(['success' => false, 'message' => 'Failed to save rating.']);
    exit;
}

$stmt->close();

$meta = get_rating_meta($conn, $rated_user_id);

echo json_encode([
    'success' => true,
    'avg_rating' => $meta['weighted'],
    'rating_count' => (int)$meta['count'],
    'user_rating' => $rating,
]);
exit;
