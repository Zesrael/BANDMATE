<?php
session_start();
require_once 'connectdb.php';
header('Content-Type: application/json');

if (!isset($_SESSION['unique_id']) || !isset($_SESSION['username'])) {
  echo json_encode(['count' => 0]);
  exit();
}

$meId = (int)$_SESSION['unique_id'];

// Ensure schema pieces exist (safe no-ops if already exist)
@$conn->query("ALTER TABLE follow_users ADD COLUMN IF NOT EXISTS created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP");
@$conn->query("ALTER TABLE users ADD COLUMN IF NOT EXISTS follow_seen_at TIMESTAMP NULL");

// Get user's last seen time for follow requests
$lastSeen = null;
if ($st = $conn->prepare('SELECT follow_seen_at FROM users WHERE unique_id = ? LIMIT 1')) {
  $st->bind_param('i', $meId);
  $st->execute();
  $st->bind_result($lastSeen);
  $st->fetch();
  $st->close();
}

// Count NEW accepted followers (status=1) created AFTER last seen
$count = 0;
if ($lastSeen === null || $lastSeen === '' || $lastSeen === '0000-00-00 00:00:00') {
  // First time: show all existing followers as "new"
  $sql = "SELECT COUNT(*) FROM follow_users f WHERE f.following_id = ? AND f.status = 1";
  if ($st = $conn->prepare($sql)) {
    $st->bind_param('i', $meId);
    $st->execute();
    $st->bind_result($count);
    $st->fetch();
    $st->close();
  }
} else {
  // Only followers after last seen
  $sql = "SELECT COUNT(*) FROM follow_users f WHERE f.following_id = ? AND f.status = 1 AND f.created_at > ?";
  if ($st = $conn->prepare($sql)) {
    $st->bind_param('is', $meId, $lastSeen);
    $st->execute();
    $st->bind_result($count);
    $st->fetch();
    $st->close();
  }
}

echo json_encode(['count' => (int)$count]);
