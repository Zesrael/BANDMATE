<?php
session_start();
require_once 'connectdb.php';
if (!isset($_SESSION['username'])) { header('Location: login.php'); exit(); }
$username = $_SESSION['username'];

// Ensure groups_master table
// Create groups_master without UNIQUE so a user can own multiple bands
$conn->query("CREATE TABLE IF NOT EXISTS groups_master (
  id INT AUTO_INCREMENT PRIMARY KEY,
  owner_username VARCHAR(255) NOT NULL,
  name VARCHAR(200) NOT NULL,
  description TEXT NULL,
  instruments TEXT NULL,
  genre VARCHAR(255) NULL,
  profile_picture VARCHAR(255) NULL DEFAULT 'images/Bands.jpg',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Add missing columns if they don't exist
@$conn->query("ALTER TABLE groups_master ADD COLUMN IF NOT EXISTS profile_picture VARCHAR(255) NULL DEFAULT 'images/Bands.jpg'");
@$conn->query("ALTER TABLE groups_master ADD COLUMN IF NOT EXISTS instruments TEXT NULL");
@$conn->query("ALTER TABLE groups_master ADD COLUMN IF NOT EXISTS genre VARCHAR(255) NULL");
// In case an older schema had UNIQUE on owner_username, drop only UNIQUE index safely
$idxRes = $conn->query("SELECT INDEX_NAME FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME='groups_master' AND COLUMN_NAME='owner_username' AND NON_UNIQUE = 0");
if ($idxRes && $idxRes->num_rows > 0) {
  while ($r = $idxRes->fetch_assoc()) {
    $iname = $r['INDEX_NAME'];
    if ($iname && $iname !== 'PRIMARY') { $conn->query("ALTER TABLE groups_master DROP INDEX `".$conn->real_escape_string($iname)."`"); }
  }
}
// Ensure non-unique index exists (avoid duplicate errors)
$hasIdx = false;
if ($r = $conn->query("SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME='groups_master' AND INDEX_NAME='idx_owner' LIMIT 1")) {
  $hasIdx = $r->num_rows > 0; $r->close();
}
if (!$hasIdx) { $conn->query("ALTER TABLE groups_master ADD INDEX idx_owner (owner_username)"); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    $instruments = trim($_POST['instruments'] ?? '');
    $genre = trim($_POST['genre'] ?? '');
    if ($name === '') { header('Location: groups.php?cg_err=noname'); exit(); }

    // Handle profile picture upload
    $profilePicture = 'images/Bands.jpg'; // Default band image
    if (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] == UPLOAD_ERR_OK) {
        $targetDir = 'uploads/';
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0777, true);
        }
        $fileExtension = strtolower(pathinfo($_FILES['profile_picture']['name'], PATHINFO_EXTENSION));
        $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif'];
        if (in_array($fileExtension, $allowedExtensions)) {
            $fileName = 'band_' . time() . '_' . rand(1000, 9999) . '.' . $fileExtension;
            $targetPath = $targetDir . $fileName;
            if (move_uploaded_file($_FILES['profile_picture']['tmp_name'], $targetPath)) {
                $profilePicture = $targetPath;
            }
        }
    }

    // Allow multiple groups per owner and allow creation regardless of existing memberships

    $stmt = $conn->prepare("INSERT INTO groups_master (owner_username, name, description, instruments, genre, profile_picture) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->bind_param('ssssss', $username, $name, $desc, $instruments, $genre, $profilePicture);
    $stmt->execute();
    $newGroupId = $stmt->insert_id;
    $stmt->close();

    // Ensure group chat tables
    $conn->query("CREATE TABLE IF NOT EXISTS group_conversations (
      id INT AUTO_INCREMENT PRIMARY KEY,
      group_id INT NOT NULL UNIQUE,
      name VARCHAR(200) NOT NULL,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS group_conversation_members (
      id INT AUTO_INCREMENT PRIMARY KEY,
      conversation_id INT NOT NULL,
      member_username VARCHAR(255) NOT NULL,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      UNIQUE KEY uniq_member (conversation_id, member_username)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS group_messages (
      id INT AUTO_INCREMENT PRIMARY KEY,
      conversation_id INT NOT NULL,
      sender_username VARCHAR(255) NOT NULL,
      message TEXT NOT NULL,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // Create conversation for the group (if not exists) and add owner
    $gc = $conn->prepare("INSERT INTO group_conversations (group_id, name) VALUES (?, ?) ON DUPLICATE KEY UPDATE name=VALUES(name)");
    if ($gc) {
      $gc->bind_param('is', $newGroupId, $name);
      $gc->execute();
      $conversationId = $gc->insert_id;
      // If duplicate (existing), fetch its id
      if ($conversationId === 0) {
        $getId = $conn->prepare("SELECT id FROM group_conversations WHERE group_id=?");
        $getId->bind_param('i', $newGroupId);
        $getId->execute();
        $getId->bind_result($conversationId);
        $getId->fetch();
        $getId->close();
      }
      $gc->close();

      $addOwner = $conn->prepare("INSERT IGNORE INTO group_conversation_members (conversation_id, member_username) VALUES (?, ?)");
      if ($addOwner) { $addOwner->bind_param('is', $conversationId, $username); $addOwner->execute(); $addOwner->close(); }
    }

    header('Location: groups.php?cg_ok=1');
    exit();
}

header('Location: groups.php');
exit();
