<?php
session_start();
@ini_set('display_errors','0');
header('Content-Type: application/json');
require_once 'connectdb.php';

if (!isset($_SESSION['username'])) { echo json_encode(['ok'=>false,'error'=>'Unauthorized']); exit(); }

// Ensure table exists
$conn->query("CREATE TABLE IF NOT EXISTS reports (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  type ENUM('Post','User','Comment') NOT NULL,
  reporter_username VARCHAR(255) NOT NULL,
  target_label VARCHAR(255) NOT NULL,
  target_id INT NULL,
  target_username VARCHAR(255) NULL,
  reason VARCHAR(255) NOT NULL,
  status ENUM('Pending','Resolved','Dismissed') NOT NULL DEFAULT 'Pending',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  INDEX (target_username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
// In case table exists without new columns (best-effort)
@$conn->query("ALTER TABLE reports ADD COLUMN IF NOT EXISTS target_id INT NULL");
@$conn->query("ALTER TABLE reports ADD COLUMN IF NOT EXISTS target_username VARCHAR(255) NULL");

$type = $_POST['type'] ?? '';
$targetId = isset($_POST['target_id']) ? (int)$_POST['target_id'] : 0;
$reason = trim($_POST['reason'] ?? '');
$username = $_SESSION['username'];

$allowed = ['Post','Comment','User'];
if (!in_array($type, $allowed, true) || $targetId <= 0 || $reason === '') {
  echo json_encode(['ok'=>false,'error'=>'Invalid input']);
  exit();
}

$label = $type . ' #' . $targetId;

// Determine target_username based on report type
$targetUsername = null;
if ($type === 'Post') {
  if ($st = $conn->prepare('SELECT username FROM posts WHERE id = ? LIMIT 1')) {
    $st->bind_param('i', $targetId);
    $st->execute();
    $st->bind_result($tu);
    if ($st->fetch()) { $targetUsername = $tu; }
    $st->close();
  }
} elseif ($type === 'Comment') {
  if ($st = $conn->prepare('SELECT username FROM comments WHERE id = ? LIMIT 1')) {
    $st->bind_param('i', $targetId);
    $st->execute();
    $st->bind_result($tu);
    if ($st->fetch()) { $targetUsername = $tu; }
    $st->close();
  }
} elseif ($type === 'User') {
  // UI passes users.unique_id for user reports
  if ($st = $conn->prepare('SELECT username FROM users WHERE unique_id = ? LIMIT 1')) {
    $st->bind_param('i', $targetId);
    $st->execute();
    $st->bind_result($tu);
    if ($st->fetch()) { $targetUsername = $tu; }
    $st->close();
  }
}

$stmt = $conn->prepare('INSERT INTO reports (type, reporter_username, target_label, target_id, target_username, reason) VALUES (?,?,?,?,?,?)');
if (!$stmt) { echo json_encode(['ok'=>false,'error'=>'DB prepare failed']); exit(); }
$stmt->bind_param('sssiss', $type, $username, $label, $targetId, $targetUsername, $reason);
if ($stmt->execute()) {
  $id = $stmt->insert_id;
  $stmt->close();

  // If we have a target user, check total reports and warn at 3
  $cnt = null; $warningInserted = false;
  if ($targetUsername) {
    if ($cs = $conn->prepare('SELECT COUNT(*) FROM reports WHERE target_username = ?')) {
      $cs->bind_param('s', $targetUsername);
      $cs->execute();
      $cs->bind_result($cnt);
      $cs->fetch();
      $cs->close();

      if ((int)$cnt === 3) {
        // Ensure user_notifications exists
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

        // Insert warning notification
        if ($ns = $conn->prepare('INSERT INTO user_notifications (username, type, title, body) VALUES (?,?,?,?)')) {
          $ntype = 'report_warning';
          $title = 'Warning for reports';
          $body = 'You have been reported 3 times. If you are reported again, you may be suspended by an admin.';
          $ns->bind_param('ssss', $targetUsername, $ntype, $title, $body);
          if ($ns->execute()) { $warningInserted = true; }
          $ns->close();
        }
      }
    }
  }

  echo json_encode(['ok'=>true,'id'=>$id,'target_username'=>$targetUsername,'reports_count'=>($cnt===null?null:(int)$cnt),'warningInserted'=>$warningInserted]);
  exit();
} else {
  $err = $stmt->error;
  $stmt->close();
  echo json_encode(['ok'=>false,'error'=>'Insert failed: '.$err]);
  exit();
}
