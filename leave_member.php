<?php
session_start();
require_once 'connectdb.php';
header('Content-Type: application/json');

if (!isset($_SESSION['username'])) { echo json_encode(['ok'=>false,'error'=>'auth_required']); exit(); }
$me = $_SESSION['username'];

$owner = isset($_POST['owner']) ? trim($_POST['owner']) : '';
$postId = isset($_POST['post_id']) ? (int)$_POST['post_id'] : 0;
if ($owner === '' && $postId <= 0) { echo json_encode(['ok'=>false,'error'=>'bad_params']); exit(); }

// If only post_id is provided, resolve owner
if ($owner === '' && $postId > 0) {
  $st = $conn->prepare('SELECT username FROM posts WHERE id=?');
  if (!$st) { echo json_encode(['ok'=>false,'error'=>'db_prepare']); exit(); }
  $st->bind_param('i', $postId);
  $st->execute();
  $st->bind_result($owner);
  $st->fetch();
  $st->close();
  if ($owner === '' || $owner === null) { echo json_encode(['ok'=>false,'error'=>'post_not_found']); exit(); }
}

// Remove membership entries for this owner only
// group_members
$del1 = $conn->prepare('DELETE gm FROM group_members gm JOIN posts p ON p.id = gm.post_id WHERE gm.member_username=? AND p.username=?');
if ($del1) { $del1->bind_param('ss', $me, $owner); $del1->execute(); $del1->close(); }

// group_conversation_members
$del2 = $conn->prepare('DELETE gcm FROM group_conversation_members gcm JOIN group_conversations gc ON gc.id = gcm.conversation_id JOIN groups_master gm ON gm.id = gc.group_id WHERE gcm.member_username=? AND gm.owner_username=?');
if ($del2) { $del2->bind_param('ss', $me, $owner); $del2->execute(); $del2->close(); }

// Also mark any accepted applications to this owner's posts as declined
$upd = $conn->prepare("UPDATE group_applications ga JOIN posts p ON p.id = ga.post_id SET ga.status='declined' WHERE ga.applicant_username=? AND p.username=? AND ga.status='accepted'");
if ($upd) { $upd->bind_param('ss', $me, $owner); $upd->execute(); $upd->close(); }

echo json_encode(['ok'=>true]);
