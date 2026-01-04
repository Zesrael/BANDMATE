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
$type = isset($_POST['type']) ? trim($_POST['type']) : '';
$id = isset($_POST['id']) ? (int)$_POST['id'] : 0;

if (!in_array($type, ['like','comment'], true) || $id <= 0) {
  echo json_encode(['ok' => false, 'error' => 'Invalid input']);
  exit();
}

// Create dismissals table if needed
$conn->query("CREATE TABLE IF NOT EXISTS user_notification_dismissals (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(255) NOT NULL,
  source_type ENUM('like','comment') NOT NULL,
  source_id INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_user_source (username, source_type, source_id),
  INDEX (username, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

if ($stmt = $conn->prepare('INSERT IGNORE INTO user_notification_dismissals (username, source_type, source_id) VALUES (?,?,?)')) {
  $stmt->bind_param('ssi', $owner, $type, $id);
  if ($stmt->execute()) {
    $stmt->close();
    echo json_encode(['ok' => true]);
    exit();
  } else {
    $err = $stmt->error;
    $stmt->close();
    echo json_encode(['ok' => false, 'error' => 'Dismiss failed: ' . $err]);
    exit();
  }
}

echo json_encode(['ok' => false, 'error' => 'DB prepare failed']);
exit();
