<?php
session_start();
require_once 'connectdb.php';
if (!isset($_SESSION['username'])) { header('Location: login.php'); exit(); }
$username = $_SESSION['username'];

// Ensure tables exist (safe guards)
$conn->query("CREATE TABLE IF NOT EXISTS group_members (
  id INT AUTO_INCREMENT PRIMARY KEY,
  post_id INT NOT NULL,
  member_username VARCHAR(255) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_mem (post_id, member_username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$conn->query("CREATE TABLE IF NOT EXISTS group_conversation_members (
  id INT AUTO_INCREMENT PRIMARY KEY,
  conversation_id INT NOT NULL,
  member_username VARCHAR(255) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_member (conversation_id, member_username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// If the user owns a group, block leaving (they should delete or transfer ownership)
$owns = 0;
$chk = $conn->prepare("SELECT 1 FROM groups_master WHERE owner_username=? LIMIT 1");
if ($chk) { $chk->bind_param('s', $username); $chk->execute(); $chk->store_result(); $owns = (int)$chk->num_rows; $chk->close(); }
if ($owns > 0) { header('Location: groups.php?cg_err=owner_cannot_leave'); exit(); }

// Remove from all group memberships and group chats
$del1 = $conn->prepare("DELETE FROM group_members WHERE member_username=?");
if ($del1) { $del1->bind_param('s', $username); $del1->execute(); $del1->close(); }
$del2 = $conn->prepare("DELETE FROM group_conversation_members WHERE member_username=?");
if ($del2) { $del2->bind_param('s', $username); $del2->execute(); $del2->close(); }

// Remove any application records by this user to avoid showing 'Declined' after leaving
$delApps = $conn->prepare("DELETE FROM group_applications WHERE applicant_username=?");
if ($delApps) { $delApps->bind_param('s', $username); $delApps->execute(); $delApps->close(); }

header('Location: groups.php?left_ok=1');
exit();
