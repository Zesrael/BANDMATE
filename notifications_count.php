<?php
session_start();
require_once 'connectdb.php';

header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

if (!isset($_SESSION['username'])) {
  http_response_code(401);
  echo json_encode(['count' => 0]);
  exit();
}

$owner = $_SESSION['username'];
$lastSeen = isset($_SESSION['notifications_last_seen']) ? $_SESSION['notifications_last_seen'] : null;
// Fallback to cookie if session missing
if (!$lastSeen && isset($_COOKIE['notifications_last_seen'])) {
  $lastSeen = $_COOKIE['notifications_last_seen'];
}

// Optional: allow client to pass last-seen override via GET ls
if (isset($_GET['ls']) && $_GET['ls']) {
  $lsRaw = $_GET['ls'];
  // Normalize ISO to Y-m-d H:i:s if needed
  $ts = strtotime($lsRaw);
  if ($ts !== false) {
    $lsNorm = date('Y-m-d H:i:s', $ts);
    // Use the most recent of cookie/session vs provided
    if (!$lastSeen || strtotime($lsNorm) > strtotime($lastSeen)) {
      $lastSeen = $lsNorm;
    }
  }
}

// If never opened the modal before, don't flood with old items. Start at 0 until new events arrive.
if (!$lastSeen) {
  echo json_encode(['count' => 0]);
  exit();
}

// Count likes on owner's posts since last seen, excluding self actions
$likesCount = 0;
// Ensure dismissals table exists (defensive)
$conn->query("CREATE TABLE IF NOT EXISTS user_notification_dismissals (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(255) NOT NULL,
  source_type ENUM('like','comment') NOT NULL,
  source_id INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_user_source (username, source_type, source_id),
  INDEX (username, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$sqlLikes = "SELECT COUNT(*) AS cnt
              FROM likes l
              JOIN posts p ON p.id = l.post_id
             WHERE p.username = ?
               AND l.username <> ?
               AND l.created_at > ?
               AND NOT EXISTS (
                 SELECT 1 FROM user_notification_dismissals d
                  WHERE d.username = ? AND d.source_type = 'like' AND d.source_id = l.id
               )";
if ($stmt = $conn->prepare($sqlLikes)) {
  $stmt->bind_param('ssss', $owner, $owner, $lastSeen, $owner);
  $stmt->execute();
  $stmt->bind_result($cnt);
  if ($stmt->fetch()) { $likesCount = (int)$cnt; }
  $stmt->close();
}

// Count comments on owner's posts since last seen, excluding self actions
$commentsCount = 0;
$sqlComments = "SELECT COUNT(*) AS cnt
                  FROM comments c
                  JOIN posts p ON p.id = c.post_id
                 WHERE p.username = ?
                   AND c.username <> ?
                   AND c.created_at > ?
                   AND NOT EXISTS (
                     SELECT 1 FROM user_notification_dismissals d
                      WHERE d.username = ? AND d.source_type = 'comment' AND d.source_id = c.id
                   )";
if ($stmt = $conn->prepare($sqlComments)) {
  $stmt->bind_param('ssss', $owner, $owner, $lastSeen, $owner);
  $stmt->execute();
  $stmt->bind_result($cnt);
  if ($stmt->fetch()) { $commentsCount = (int)$cnt; }
  $stmt->close();
}

$sysCount = 0;
// Count system notifications (e.g., kicked) since last seen
$sqlSys = "SELECT COUNT(*) AS cnt FROM user_notifications WHERE username = ? AND created_at > ?";
if ($stmt = $conn->prepare($sqlSys)) {
  $stmt->bind_param('ss', $owner, $lastSeen);
  $stmt->execute();
  $stmt->bind_result($cnt);
  if ($stmt->fetch()) { $sysCount = (int)$cnt; }
  $stmt->close();
}

$total = $likesCount + $commentsCount + $sysCount;
echo json_encode(['count' => $total]);
exit();
