<?php
session_start();
@ini_set('display_errors','0');
header('Content-Type: application/json');
require_once 'connectdb.php';

if (!isset($_SESSION['username'])) {
  http_response_code(401);
  echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
  exit();
}

$owner = $_SESSION['username'];
$id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
if ($id <= 0) {
  echo json_encode(['ok' => false, 'error' => 'Invalid id']);
  exit();
}

// Defensive: ensure table exists
$conn->query("CREATE TABLE IF NOT EXISTS user_notifications (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(255) NOT NULL,
  type VARCHAR(50) NOT NULL,
  title VARCHAR(255) NULL,
  body TEXT NULL,
  actor_username VARCHAR(255) NULL,
  group_id INT NULL,
  group_name VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (username, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

if ($stmt = $conn->prepare('DELETE FROM user_notifications WHERE id = ? AND username = ?')) {
  $stmt->bind_param('is', $id, $owner);
  if ($stmt->execute()) {
    $affected = $stmt->affected_rows;
    $stmt->close();
    if ($affected > 0) {
      echo json_encode(['ok' => true]);
    } else {
      echo json_encode(['ok' => false, 'error' => 'Not found']);
    }
    exit();
  } else {
    $err = $stmt->error;
    $stmt->close();
    echo json_encode(['ok' => false, 'error' => 'Delete failed: ' . $err]);
    exit();
  }
}

echo json_encode(['ok' => false, 'error' => 'DB prepare failed']);
exit();
