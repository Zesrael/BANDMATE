<?php
session_start();
header('Content-Type: application/json');
require_once 'connectdb.php';

// Admin guard
$isAdmin = isset($_SESSION['role']) && strtolower($_SESSION['role']) === 'admin';
if (!$isAdmin) { echo json_encode(['ok'=>false,'error'=>'Unauthorized']); exit(); }

// Ensure table exists for API-only calls
$conn->query("CREATE TABLE IF NOT EXISTS reports (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  type ENUM('Post','User','Comment') NOT NULL,
  reporter_username VARCHAR(255) NOT NULL,
  target_label VARCHAR(255) NOT NULL,
  reason VARCHAR(255) NOT NULL,
  status ENUM('Pending','Resolved','Dismissed') NOT NULL DEFAULT 'Pending',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

$action = $_POST['action'] ?? '';
$out = ['ok'=>false];

try {
  switch ($action) {
    case 'get': {
      $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
      if ($id <= 0) throw new Exception('Invalid id');
      $stmt = $conn->prepare("SELECT id, type, reporter_username, target_label, reason, status, created_at FROM reports WHERE id = ? LIMIT 1");
      if (!$stmt) throw new Exception('DB error');
      $stmt->bind_param('i', $id);
      $stmt->execute();
      $res = $stmt->get_result();
      $row = $res->fetch_assoc();
      $stmt->close();
      if (!$row) throw new Exception('Not found');

      // Optionally attach media when the report targets a Post
      $media = ['image'=>null,'video'=>null];
      if (isset($row['type']) && strtolower($row['type']) === 'post') {
        // Try to parse post id from target_label (e.g., "Post #87")
        $label = (string)$row['target_label'];
        if (preg_match('/#(\d+)/', $label, $m)) {
          $postId = (int)$m[1];
          if ($postId > 0) {
            $hasImage = false; $hasVideo = false;
            if ($rs = $conn->query("SHOW COLUMNS FROM `posts` LIKE 'image'")) { $hasImage = $rs->num_rows > 0; $rs->close(); }
            if ($rs = $conn->query("SHOW COLUMNS FROM `posts` LIKE 'video'")) { $hasVideo = $rs->num_rows > 0; $rs->close(); }
            $sel = "SELECT ";
            $fields = [];
            if ($hasImage) $fields[] = 'image';
            if ($hasVideo) $fields[] = 'video';
            if (!empty($fields)) {
              $sel .= implode(',', $fields) . " FROM posts WHERE id=? LIMIT 1";
              $ps = $conn->prepare($sel);
              if ($ps) {
                $ps->bind_param('i', $postId);
                $ps->execute();
                $r = $ps->get_result()->fetch_assoc();
                $ps->close();
                if ($r) {
                  $media['image'] = $r['image'] ?? null;
                  $media['video'] = $r['video'] ?? null;
                }
              }
            }
          }
        }
      }

      $out = ['ok'=>true, 'report'=>$row, 'media'=>$media];
      break;
    }
    case 'set_status': {
      $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
      $value = $_POST['value'] ?? '';
      if ($id <= 0) throw new Exception('Invalid id');
      $allowed = ['Pending','Resolved','Dismissed'];
      if (!in_array($value, $allowed, true)) throw new Exception('Invalid status');
      $stmt = $conn->prepare("UPDATE reports SET status=? WHERE id=? LIMIT 1");
      if (!$stmt) throw new Exception('DB error');
      $stmt->bind_param('si', $value, $id);
      $stmt->execute();
      $affected = $stmt->affected_rows;
      $stmt->close();
      if ($affected < 0) throw new Exception('Update failed');
      $out = ['ok'=>true];
      break;
    }
    default:
      throw new Exception('Unknown action');
  }
} catch (Exception $e) {
  $out = ['ok'=>false, 'error'=>$e->getMessage()];
}

echo json_encode($out);
