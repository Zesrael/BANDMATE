<?php
session_start();
header('Content-Type: application/json');
require_once 'connectdb.php';

$out = ['ok' => false];

// Admin guard
$isAdmin = isset($_SESSION['role']) && strtolower($_SESSION['role']) === 'admin';
if (!$isAdmin) { echo json_encode(['ok'=>false,'error'=>'Unauthorized']); exit(); }

$action = $_POST['action'] ?? '';

try {
  switch ($action) {
    case 'get': {
      $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
      if ($id <= 0) throw new Exception('Invalid id');

      // Detect optional media columns safely
      $hasImage = false; $hasVideo = false;
      if ($rs = $conn->query("SHOW COLUMNS FROM `posts` LIKE 'image'")) { $hasImage = $rs->num_rows > 0; $rs->close(); }
      if ($rs = $conn->query("SHOW COLUMNS FROM `posts` LIKE 'video'")) { $hasVideo = $rs->num_rows > 0; $rs->close(); }

      $select = "SELECT id, username AS author, content, created_at";
      if ($hasImage) { $select .= ", image"; }
      if ($hasVideo) { $select .= ", video"; }
      $select .= " FROM posts WHERE id = ? LIMIT 1";

      $stmt = $conn->prepare($select);
      if (!$stmt) throw new Exception('DB error');
      $stmt->bind_param('i', $id);
      $stmt->execute();
      $res = $stmt->get_result();
      $row = $res->fetch_assoc();
      $stmt->close();
      if (!$row) throw new Exception('Not found');
      $out = ['ok'=>true,'post'=>$row];
      break;
    }
    case 'delete': {
      $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
      if ($id <= 0) throw new Exception('Invalid id');
      $stmt = $conn->prepare("DELETE FROM posts WHERE id = ? LIMIT 1");
      if (!$stmt) throw new Exception('DB error');
      $stmt->bind_param('i', $id);
      $stmt->execute();
      $affected = $stmt->affected_rows;
      $stmt->close();
      if ($affected <= 0) throw new Exception('Delete failed');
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
