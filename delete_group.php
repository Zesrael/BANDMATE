<?php
session_start();
require_once 'connectdb.php';
if (!isset($_SESSION['username'])) { header('Location: login.php'); exit(); }
$username = $_SESSION['username'];

// Ensure tables exist
$conn->query("CREATE TABLE IF NOT EXISTS groups_master (
  id INT AUTO_INCREMENT PRIMARY KEY,
  owner_username VARCHAR(255) NOT NULL UNIQUE,
  name VARCHAR(200) NOT NULL,
  description TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
// Related group chat tables
$conn->query("CREATE TABLE IF NOT EXISTS group_conversations (id INT AUTO_INCREMENT PRIMARY KEY, group_id INT NOT NULL UNIQUE, name VARCHAR(200) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$conn->query("CREATE TABLE IF NOT EXISTS group_conversation_members (id INT AUTO_INCREMENT PRIMARY KEY, conversation_id INT NOT NULL, member_username VARCHAR(255) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uniq_member (conversation_id, member_username)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$conn->query("CREATE TABLE IF NOT EXISTS group_messages (id INT AUTO_INCREMENT PRIMARY KEY, conversation_id INT NOT NULL, sender_username VARCHAR(255) NOT NULL, message TEXT NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
// Membership/application tables
$conn->query("CREATE TABLE IF NOT EXISTS group_members (id INT AUTO_INCREMENT PRIMARY KEY, post_id INT NOT NULL, member_username VARCHAR(255) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uniq_mem (post_id, member_username)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$conn->query("CREATE TABLE IF NOT EXISTS group_applications (id INT AUTO_INCREMENT PRIMARY KEY, post_id INT NOT NULL, applicant_username VARCHAR(255) NOT NULL, status ENUM('pending','accepted','declined') NOT NULL DEFAULT 'pending', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uniq_app (post_id, applicant_username)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Find my group id
$gid = null;
$stmt = $conn->prepare('SELECT id FROM groups_master WHERE owner_username=?');
if ($stmt) {
  $stmt->bind_param('s', $username);
  $stmt->execute();
  $stmt->bind_result($gid);
  $stmt->fetch();
  $stmt->close();
}

if (!$gid) { header('Location: groups.php?cg_err=nothing_to_delete'); exit(); }

// Clean up group conversation (messages + members + conversation row)
$cid = null;
$cst = $conn->prepare('SELECT id FROM group_conversations WHERE group_id=?');
if ($cst) { $cst->bind_param('i', $gid); $cst->execute(); $cst->bind_result($cid); if (!$cst->fetch()) { $cid = null; } $cst->close(); }
if ($cid) {
  $delMsg = $conn->prepare('DELETE FROM group_messages WHERE conversation_id=?');
  if ($delMsg) { $delMsg->bind_param('i', $cid); $delMsg->execute(); $delMsg->close(); }
  $delMem = $conn->prepare('DELETE FROM group_conversation_members WHERE conversation_id=?');
  if ($delMem) { $delMem->bind_param('i', $cid); $delMem->execute(); $delMem->close(); }
  $delConv = $conn->prepare('DELETE FROM group_conversations WHERE id=?');
  if ($delConv) { $delConv->bind_param('i', $cid); $delConv->execute(); $delConv->close(); }
}

// Remove all group memberships and applications tied to the owner's posts
// Identify all post IDs owned by this user
$postIds = [];
$pst = $conn->prepare('SELECT id FROM posts WHERE username=?');
if ($pst) { $pst->bind_param('s', $username); $pst->execute(); $res = $pst->get_result(); while ($r = $res->fetch_assoc()) { $postIds[] = (int)$r['id']; } $pst->close(); }
if (!empty($postIds)) {
  $in = implode(',', array_fill(0, count($postIds), '?'));
  $types = str_repeat('i', count($postIds));
  $sql1 = $conn->prepare("DELETE FROM group_members WHERE post_id IN ($in)");
  if ($sql1) { $sql1->bind_param($types, ...$postIds); $sql1->execute(); $sql1->close(); }
  $sql2 = $conn->prepare("DELETE FROM group_applications WHERE post_id IN ($in)");
  if ($sql2) { $sql2->bind_param($types, ...$postIds); $sql2->execute(); $sql2->close(); }
}

// Finally delete the group master row
$stmt = $conn->prepare('DELETE FROM groups_master WHERE id=? AND owner_username=?');
if ($stmt) { $stmt->bind_param('is', $gid, $username); $stmt->execute(); $stmt->close(); }

header('Location: groups.php?cg_deleted=1');
exit();
