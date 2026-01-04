<?php
session_start();
require_once 'connectdb.php';
header('Content-Type: application/json');

if (!isset($_SESSION['username'])) {
  echo json_encode(['count' => 0]);
  exit();
}

$owner = $_SESSION['username'];
$me = $owner;

// Ensure tables exist (safe no-ops)
$conn->query("CREATE TABLE IF NOT EXISTS group_applications (
  id INT AUTO_INCREMENT PRIMARY KEY,
  post_id INT NOT NULL,
  applicant_username VARCHAR(255) NOT NULL,
  status ENUM('pending','accepted','declined') NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_app (post_id, applicant_username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Add a last-seen marker for bands
@ $conn->query("ALTER TABLE users ADD COLUMN IF NOT EXISTS bands_seen_at TIMESTAMP NULL");

// 1) Pending applications to MY posts (as owner)
$countOwner = 0;
$sql = "SELECT COUNT(*)
          FROM group_applications ga
          JOIN posts p ON p.id = ga.post_id
         WHERE p.username = ? AND ga.status = 'pending'";
if ($stmt = $conn->prepare($sql)) {
  $stmt->bind_param('s', $owner);
  $stmt->execute();
  $stmt->bind_result($countOwner);
  $stmt->fetch();
  $stmt->close();
}

// 2) Newly accepted applications FOR ME (as applicant) since last seen
$lastSeen = null;
if ($st = $conn->prepare('SELECT bands_seen_at FROM users WHERE username = ? LIMIT 1')) {
  $st->bind_param('s', $me);
  $st->execute();
  $st->bind_result($lastSeen);
  $st->fetch();
  $st->close();
}
$countAccepted = 0;
if ($lastSeen === null || $lastSeen === '' || $lastSeen === '0000-00-00 00:00:00') {
  // First time: show all accepted as new
  $sql = "SELECT COUNT(*) FROM group_applications WHERE applicant_username = ? AND status = 'accepted'";
  if ($st = $conn->prepare($sql)) { $st->bind_param('s', $me); $st->execute(); $st->bind_result($countAccepted); $st->fetch(); $st->close(); }
} else {
  $sql = "SELECT COUNT(*) FROM group_applications WHERE applicant_username = ? AND status = 'accepted' AND decision_at IS NOT NULL AND decision_at > ?";
  if ($st = $conn->prepare($sql)) { $st->bind_param('ss', $me, $lastSeen); $st->execute(); $st->bind_result($countAccepted); $st->fetch(); $st->close(); }
}

echo json_encode(['count' => (int)($countOwner + $countAccepted)]);
