<?php
session_start();
require_once 'connectdb.php';
if (!isset($_SESSION['username'])) { header('Location: login.php'); exit(); }
$owner = $_SESSION['username'];

$member = isset($_POST['member_username']) ? trim($_POST['member_username']) : '';
if ($member === '') { header('Location: groups.php?kick_err=Invalid+member'); exit(); }
if ($member === $owner) { header('Location: groups.php?kick_err=You+cannot+remove+the+leader'); exit(); }

// Verify owner actually has a group
$gid = null; $gname = null;
$gstmt = $conn->prepare("SELECT id, name FROM groups_master WHERE owner_username=? LIMIT 1");
if ($gstmt) {
  $gstmt->bind_param('s', $owner);
  $gstmt->execute();
  $gstmt->bind_result($gid, $gname);
  $gstmt->fetch();
  $gstmt->close();
}
if (!$gid) { header('Location: groups.php?kick_err=You+do+not+own+a+band'); exit(); }

// Remove from group_members across all posts owned by the leader
$removed = false;
$del = $conn->prepare("DELETE gm FROM group_members gm JOIN posts p ON p.id = gm.post_id WHERE p.username=? AND gm.member_username=?");
if ($del) { $del->bind_param('ss', $owner, $member); $del->execute(); $removed = ($del->affected_rows > 0) || $removed; $del->close(); }

// Remove from group chat membership if conversation exists
$cid = null;
$cq = $conn->prepare("SELECT id FROM group_conversations WHERE group_id=? LIMIT 1");
if ($cq) { $cq->bind_param('i', $gid); $cq->execute(); $cq->bind_result($cid); $cq->fetch(); $cq->close(); }
if ($cid) {
  $delm = $conn->prepare("DELETE FROM group_conversation_members WHERE conversation_id=? AND member_username=?");
  if ($delm) { $delm->bind_param('is', $cid, $member); $delm->execute(); $removed = ($delm->affected_rows > 0) || $removed; $delm->close(); }
}

// Update accepted applications to declined so the member no longer sees the band
$upd = $conn->prepare("UPDATE group_applications ga JOIN posts p ON p.id = ga.post_id SET ga.status='declined' WHERE p.username=? AND ga.applicant_username=? AND ga.status='accepted'");
if ($upd) { $upd->bind_param('ss', $owner, $member); $upd->execute(); $upd->close(); }

if ($removed) {
  // Create notifications table if not exists (defensive)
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

  // Insert system notification for the kicked member
  $title = 'Removed from band';
  $body  = 'You were removed from the band ' . ($gname ?: 'your band') . '.';
  $ins = $conn->prepare("INSERT INTO user_notifications (username, type, title, body, actor_username, group_id, group_name) VALUES (?,?,?,?,?,?,?)");
  if ($ins) {
    $t = 'kicked';
    $ins->bind_param('sssssis', $member, $t, $title, $body, $owner, $gid, $gname);
    $ins->execute();
    $ins->close();
  }

  header('Location: groups.php?kick_ok=1');
} else {
  header('Location: groups.php?kick_err=Member+not+found+in+your+band');
}
exit();
