<?php
session_start();
require_once 'connectdb.php';

header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
@ini_set('display_errors','0');

if (!isset($_SESSION['username'])) {
  http_response_code(401);
  echo json_encode([]);
  exit();
}

$owner = $_SESSION['username'];
$limit = 30;

// Dismissals table (defensive)
$conn->query("CREATE TABLE IF NOT EXISTS user_notification_dismissals (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(255) NOT NULL,
  source_type ENUM('like','comment') NOT NULL,
  source_id INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_user_source (username, source_type, source_id),
  INDEX (username, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Likes on owner's posts (include like row id, exclude dismissed)
$likesSql = "
  SELECT 'like' AS type,
         l.created_at,
         l.username AS actor_username,
         u.firstname, u.lastname, u.profile_picture AS actor_picture,
         p.id AS post_id,
         NULL AS comment_preview,
         l.id AS row_id
    FROM likes l
    JOIN posts p ON p.id = l.post_id
    LEFT JOIN users u ON u.username = l.username
   WHERE p.username = ?
     AND NOT EXISTS (
       SELECT 1 FROM user_notification_dismissals d
        WHERE d.username = ? AND d.source_type = 'like' AND d.source_id = l.id
     )
   ORDER BY l.created_at DESC
   LIMIT ?
";

// Comments on owner's posts (include comment row id, exclude dismissed)
$commentsSql = "
  SELECT 'comment' AS type,
         c.created_at,
         c.username AS actor_username,
         u.firstname, u.lastname, u.profile_picture AS actor_picture,
         p.id AS post_id,
         SUBSTRING(c.comment,1,120) AS comment_preview,
         c.id AS row_id
    FROM comments c
    JOIN posts p ON p.id = c.post_id
    LEFT JOIN users u ON u.username = c.username
   WHERE p.username = ?
     AND NOT EXISTS (
       SELECT 1 FROM user_notification_dismissals d
        WHERE d.username = ? AND d.source_type = 'comment' AND d.source_id = c.id
     )
   ORDER BY c.created_at DESC
   LIMIT ?
";

$items = [];

// Ensure system notifications table exists (defensive)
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

// Fetch likes
if ($stmt = $conn->prepare($likesSql)) {
  $stmt->bind_param('ssi', $owner, $owner, $limit);
  $stmt->execute();
  $stmt->bind_result($type, $created, $actorU, $fn, $ln, $pic, $postId, $cp, $rowId);
  while ($stmt->fetch()) {
    $items[] = [
      'id' => (int)$rowId,
      'type' => 'like',
      'created_at' => $created,
      'actor_username' => $actorU,
      'actor_display' => trim(($fn ?: '') . ' ' . ($ln ?: '')) ?: $actorU,
      'actor_picture' => ($pic ?: 'images/Bands.jpg'),
      'post_id' => (int)$postId,
      'comment_preview' => null
    ];
  }
  $stmt->close();
}

// Fetch comments
if ($stmt = $conn->prepare($commentsSql)) {
  $stmt->bind_param('ssi', $owner, $owner, $limit);
  $stmt->execute();
  $stmt->bind_result($type, $created, $actorU, $fn, $ln, $pic, $postId, $commentPrev, $rowId);
  while ($stmt->fetch()) {
    $items[] = [
      'id' => (int)$rowId,
      'type' => 'comment',
      'created_at' => $created,
      'actor_username' => $actorU,
      'actor_display' => trim(($fn ?: '') . ' ' . ($ln ?: '')) ?: $actorU,
      'actor_picture' => ($pic ?: 'images/Bands.jpg'),
      'post_id' => (int)$postId,
      'comment_preview' => $commentPrev
    ];
  }
  $stmt->close();
}

// Fetch system notifications for the user (include id)
if ($stmt = $conn->prepare("SELECT id, type, created_at, actor_username, title, body, group_id, group_name FROM user_notifications WHERE username = ? ORDER BY created_at DESC LIMIT ?")) {
  $stmt->bind_param('si', $owner, $limit);
  $stmt->execute();
  $stmt->bind_result($sid, $stype, $screated, $sactor, $stitle, $sbody, $sgid, $sgname);
  while ($stmt->fetch()) {
    $items[] = [
      'id' => (int)$sid,
      'type' => $stype, // e.g., 'kicked'
      'created_at' => $screated,
      'actor_username' => $sactor,
      'actor_display' => $sactor,
      'actor_picture' => 'images/Bands.jpg',
      'post_id' => null,
      'comment_preview' => null,
      'title' => $stitle,
      'body' => $sbody,
      'group_id' => $sgid,
      'group_name' => $sgname
    ];
  }
  $stmt->close();
}

// Optionally exclude self-actions
$items = array_values(array_filter($items, function($i) use ($owner){
  return ($i['actor_username'] ?? '') !== $owner; // hide self-likes/comments
}));

// Sort by created_at DESC across both sources
usort($items, function($a,$b){ return strcmp($b['created_at'],$a['created_at']); });

// Limit overall
$items = array_slice($items, 0, $limit);

echo json_encode($items);
exit();
