<?php
session_start();
require_once 'connectdb.php';
header('Content-Type: application/json');
if (!isset($_SESSION['username'])) { echo json_encode(['ok'=>false,'error'=>'auth']); exit(); }
$me = $_SESSION['username'];

$groupId = isset($_GET['group_id']) ? (int)$_GET['group_id'] : 0;
$postId  = isset($_GET['post_id']) ? (int)$_GET['post_id'] : 0;
$owner   = isset($_GET['owner']) ? trim($_GET['owner']) : '';
if ($groupId <= 0 && $postId <= 0 && $owner === '') { echo json_encode(['ok'=>false,'error'=>'bad_params']); exit(); }

// Ensure minimal tables
$conn->query("CREATE TABLE IF NOT EXISTS groups_master ( id INT AUTO_INCREMENT PRIMARY KEY, owner_username VARCHAR(255) NOT NULL, name VARCHAR(200) NOT NULL, description TEXT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$conn->query("CREATE TABLE IF NOT EXISTS group_conversations ( id INT AUTO_INCREMENT PRIMARY KEY, group_id INT NOT NULL UNIQUE, name VARCHAR(200) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$conn->query("CREATE TABLE IF NOT EXISTS group_conversation_members ( id INT AUTO_INCREMENT PRIMARY KEY, conversation_id INT NOT NULL, member_username VARCHAR(255) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uniq_member (conversation_id, member_username) ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Load group information by priority: explicit group_id -> owner -> post owner
$groupRow = null;
if ($groupId > 0) {
  $gs = $conn->prepare('SELECT g.id, g.owner_username, g.name, COALESCE(g.description, "") AS description, COALESCE(g.instruments, "") AS instruments, COALESCE(g.genre, "") AS genre, COALESCE(g.profile_picture, "images/Bands.jpg") AS profile_picture, COALESCE(u.firstname, "") AS firstname, COALESCE(u.lastname, "") AS lastname, COALESCE(u.profile_picture, "images/default.jpg") AS owner_picture FROM groups_master g LEFT JOIN users u ON u.username = g.owner_username WHERE g.id=? LIMIT 1');
  if ($gs) {
    $gs->bind_param('i', $groupId);
    $gs->execute();
    $res = $gs->get_result();
    $groupRow = $res ? $res->fetch_assoc() : null;
    $gs->close();
  }
}

// If not found yet, determine owner via post or direct param
if (!$groupRow) {
  if ($owner === '' && $postId > 0) {
    $st = $conn->prepare('SELECT username FROM posts WHERE id=?');
    if (!$st) { echo json_encode(['ok'=>false,'error'=>'db']); exit(); }
    $st->bind_param('i', $postId);
    $st->execute();
    $st->bind_result($owner);
    $st->fetch();
    $st->close();
  }
  if ($owner === null || $owner === '') { echo json_encode(['ok'=>false,'error'=>'post_not_found']); exit(); }

  $gs = $conn->prepare('SELECT g.id, g.owner_username, g.name, COALESCE(g.description, "") AS description, COALESCE(g.instruments, "") AS instruments, COALESCE(g.genre, "") AS genre, COALESCE(g.profile_picture, "images/Bands.jpg") AS profile_picture, COALESCE(u.firstname, "") AS firstname, COALESCE(u.lastname, "") AS lastname, COALESCE(u.profile_picture, "images/default.jpg") AS owner_picture FROM groups_master g LEFT JOIN users u ON u.username = g.owner_username WHERE g.owner_username=? ORDER BY g.created_at DESC LIMIT 1');
  if ($gs) {
    $gs->bind_param('s', $owner);
    $gs->execute();
    $res = $gs->get_result();
    $groupRow = $res ? $res->fetch_assoc() : null;
    $gs->close();
  }
}

if (!$groupRow) { echo json_encode(['ok'=>false,'error'=>'no_group']); exit(); }

$gid = (int)$groupRow['id'];
$owner = $groupRow['owner_username'];
$gname = $groupRow['name'];
$gdesc = $groupRow['description'];
$ginstruments = $groupRow['instruments'];
$ggenre = $groupRow['genre'];
$gpic = $groupRow['profile_picture'];
$ownerFirst = $groupRow['firstname'];
$ownerLast = $groupRow['lastname'];
$ownerPic = $groupRow['owner_picture'];
$groupId = $gid;

// Conversation id
$cid = 0;
$cs = $conn->prepare('SELECT id FROM group_conversations WHERE group_id=?');
if ($cs) { $cs->bind_param('i',$gid); $cs->execute(); $cs->bind_result($cid); $cs->fetch(); $cs->close(); }

// If no conversation yet, create one on the fly
if (!$cid) {
  $ins = $conn->prepare('INSERT INTO group_conversations (group_id, name) VALUES (?, ?)');
  if ($ins) { $ins->bind_param('is', $gid, $gname); $ins->execute(); $cid = $ins->insert_id; $ins->close(); }
  // Ensure owner is a member
  if ($cid) {
    $ownm = $conn->prepare('INSERT IGNORE INTO group_conversation_members (conversation_id, member_username) VALUES (?, ?)');
    if ($ownm) { $ownm->bind_param('is', $cid, $owner); $ownm->execute(); $ownm->close(); }
  }
}

// Members list
$members = [];
if ($cid) {
  $sql = "SELECT m.member_username AS username, COALESCE(u.firstname,'') AS firstname, COALESCE(u.lastname,'') AS lastname, COALESCE(u.profile_picture,'images/default.jpg') AS profile_picture FROM group_conversation_members m LEFT JOIN users u ON u.username = m.member_username WHERE m.conversation_id = ? ORDER BY m.member_username";
  $ms = $conn->prepare($sql);
  if ($ms) {
    $ms->bind_param('i', $cid);
    $ms->execute();
    $r = $ms->get_result();
    while ($row = $r->fetch_assoc()) {
      $row['is_owner'] = ($row['username'] === $owner);
      $members[] = $row;
    }
    $ms->close();
  }
}

// Determine joined_by_me
$joinedByMe = false;
if ($cid) {
  $chk = $conn->prepare('SELECT 1 FROM group_conversation_members WHERE conversation_id=? AND member_username=?');
  if ($chk) { $chk->bind_param('is', $cid, $me); $chk->execute(); $chk->store_result(); $joinedByMe = $chk->num_rows > 0; $chk->close(); }
}

echo json_encode([
  'ok' => true,
  'group' => [
    'id' => $gid,
    'name' => $gname,
    'owner' => $owner,
    'description' => $gdesc,
    'instruments' => $ginstruments,
    'genre' => $ggenre,
    'profile_picture' => $gpic,
    'conversation_id' => $cid,
  ],
  'leader' => [
    'username' => $owner,
    'firstname' => $ownerFirst,
    'lastname' => $ownerLast,
    'profile_picture' => $ownerPic,
  ],
  'members' => $members,
  'joined_by_me' => $joinedByMe,
  'viewer_is_owner' => ($owner === $me),
]);
