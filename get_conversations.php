<?php
session_start();
require_once 'connectdb.php';

header('Content-Type: application/json');

if (!isset($_SESSION['username']) || !isset($_SESSION['user_id'])) {
    echo json_encode([]);
    exit();
}

$currentUserId = (int)$_SESSION['user_id'];
$currentUsername = $_SESSION['username'];

/*
 Assumptions:
 - Messages are stored in `sendmessages` with columns:
   id, message, sender_username, receiver_username, created_at
 - Users table is `users` with: id, username, firstname, lastname, profile_picture
*/

// Get all counterpart usernames the current user has chatted with
$sql = "
    SELECT 
        CASE 
            WHEN sender_username = ? THEN receiver_username 
            ELSE sender_username 
        END AS other_username,
        MAX(created_at) AS last_time
    FROM sendmessages
    WHERE sender_username = ? OR receiver_username = ?
    GROUP BY other_username
    ORDER BY last_time DESC
";

$stmt = $conn->prepare($sql);
$stmt->bind_param('sss', $currentUsername, $currentUsername, $currentUsername);
$stmt->execute();
$result = $stmt->get_result();

$conversations = [];

// Ensure seen columns exist for unread tracking (safe no-ops if already exist)
@$conn->query("ALTER TABLE sendmessages ADD COLUMN IF NOT EXISTS seen TINYINT(1) NOT NULL DEFAULT 0");
@$conn->query("ALTER TABLE sendmessages ADD COLUMN IF NOT EXISTS seen_at TIMESTAMP NULL");

while ($row = $result->fetch_assoc()) {
    $otherUsername = $row['other_username'];

    // Fetch other user's basic info
    $u = $conn->prepare("SELECT id, username, firstname, lastname, profile_picture FROM users WHERE username = ? LIMIT 1");
    $u->bind_param('s', $otherUsername);
    $u->execute();
    $uRes = $u->get_result();
    $uRow = $uRes->fetch_assoc();
    $u->close();

    if (!$uRow) { continue; }

    $otherUserId = (int)$uRow['id'];
    $otherUserUsername = $uRow['username'];
    $firstname = $uRow['firstname'] ?? '';
    $lastname = $uRow['lastname'] ?? '';
    $profile = $uRow['profile_picture'] ?: 'images/default.jpg';

    // Build deterministic conversation id: u<minId>_u<maxId>
    $minId = min($currentUserId, $otherUserId);
    $maxId = max($currentUserId, $otherUserId);
    $conversationId = 'u' . $minId . '_u' . $maxId;

    // Last message preview and time
    $lm = $conn->prepare("SELECT message, created_at FROM sendmessages WHERE (sender_username = ? AND receiver_username = ?) OR (sender_username = ? AND receiver_username = ?) ORDER BY created_at DESC LIMIT 1");
    $lm->bind_param('ssss', $currentUsername, $otherUsername, $otherUsername, $currentUsername);
    $lm->execute();
    $lmRes = $lm->get_result();
    $lastMsg = $lmRes->fetch_assoc();
    $lm->close();

    // Unread per-user count
    $unread = 0;
    $uc = $conn->prepare("SELECT COUNT(*) FROM sendmessages WHERE receiver_username = ? AND sender_username = ? AND seen = 0");
    if ($uc) { $uc->bind_param('ss', $currentUsername, $otherUsername); $uc->execute(); $uc->bind_result($unread); $uc->fetch(); $uc->close(); }

    $conversations[] = [
        'conversation_id' => $conversationId,
        'other_user_id' => $otherUserId,
        'other_username' => $otherUserUsername,
        'firstname' => $firstname,
        'lastname' => $lastname,
        'profilePicture' => $profile,
        'last_message_preview' => $lastMsg['message'] ?? null,
        'last_message_time' => $lastMsg['created_at'] ?? null,
        'unread_count' => (int)$unread,
        'type' => 'dm'
    ];
}

$stmt->close();

// Also include group conversations where current user is a member
// Ensure group chat tables exist (safe no-ops)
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

// Sync: ensure any accepted memberships are reflected in group chat membership
// Map current user's memberships (group_members -> posts.owner -> groups_master) to conversations
// Ensure required tables for groups exist (safe if already exist)
$conn->query("CREATE TABLE IF NOT EXISTS groups_master (
  id INT AUTO_INCREMENT PRIMARY KEY,
  owner_username VARCHAR(255) NOT NULL UNIQUE,
  name VARCHAR(200) NOT NULL,
  description TEXT DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Find all owners for posts where current user is a member
$sync = $conn->prepare("SELECT DISTINCT p.username AS owner
                        FROM group_members gm
                        JOIN posts p ON p.id = gm.post_id
                        WHERE gm.member_username = ?");
if ($sync) {
    $sync->bind_param('s', $currentUsername);
    $sync->execute();
    $rs = $sync->get_result();
    while ($row = $rs->fetch_assoc()) {
        $ownerU = $row['owner'];
        // Ensure groups_master exists for this owner
        $gq = $conn->prepare("SELECT id, name FROM groups_master WHERE owner_username=? LIMIT 1");
        if ($gq) {
            $gq->bind_param('s', $ownerU);
            $gq->execute();
            $gq->bind_result($gid, $gname);
            if (!$gq->fetch()) { // create minimal group
                $gq->close();
                $autoName = 'Band of @' . $ownerU;
                $ig = $conn->prepare("INSERT INTO groups_master (owner_username, name, description) VALUES (?, ?, '')");
                if ($ig) { $ig->bind_param('ss', $ownerU, $autoName); $ig->execute(); $gid = $ig->insert_id; $gname = $autoName; $ig->close(); }
            } else { $gq->close(); }
            if ($gid) {
                // Ensure conversation exists
                $cst = $conn->prepare("SELECT id FROM group_conversations WHERE group_id=?");
                if ($cst) {
                    $cst->bind_param('i', $gid);
                    $cst->execute();
                    $cst->bind_result($cid);
                    if (!$cst->fetch()) { $cid = null; }
                    $cst->close();
                    if ($cid === null) {
                        $gn = $gname ?: ('Band of @' . $ownerU);
                        $insc = $conn->prepare("INSERT INTO group_conversations (group_id, name) VALUES (?, ?)");
                        if ($insc) { $insc->bind_param('is', $gid, $gn); $insc->execute(); $cid = $insc->insert_id; $insc->close(); }
                        if ($cid) {
                            $ownm = $conn->prepare("INSERT IGNORE INTO group_conversation_members (conversation_id, member_username) VALUES (?, ?)");
                            if ($ownm) { $ownm->bind_param('is', $cid, $ownerU); $ownm->execute(); $ownm->close(); }
                        }
                    }
                    if ($cid) {
                        // Ensure current user is a member of the conversation
                        $addm = $conn->prepare("INSERT IGNORE INTO group_conversation_members (conversation_id, member_username) VALUES (?, ?)");
                        if ($addm) { $addm->bind_param('is', $cid, $currentUsername); $addm->execute(); $addm->close(); }
                    }
                }
            }
        }
    }
    $sync->close();
}

$gs = $conn->prepare("SELECT gc.id AS cid, gc.name, MAX(gm.created_at) AS last_time
                       FROM group_conversations gc
                       JOIN group_conversation_members gcm ON gcm.conversation_id = gc.id
                       LEFT JOIN group_messages gm ON gm.conversation_id = gc.id
                       WHERE gcm.member_username = ?
                       GROUP BY gc.id, gc.name
                       ORDER BY (MAX(gm.created_at) IS NULL) ASC, MAX(gm.created_at) DESC");
if ($gs) {
    $gs->bind_param('s', $currentUsername);
    $gs->execute();
    $gRes = $gs->get_result();
    while ($g = $gRes->fetch_assoc()) {
        $cid = (int)$g['cid'];
        $name = $g['name'];
        // Get last message preview
        $lm = $conn->prepare("SELECT message, created_at FROM group_messages WHERE conversation_id=? ORDER BY created_at DESC LIMIT 1");
        if ($lm) {
            $lm->bind_param('i', $cid);
            $lm->execute();
            $lmRes = $lm->get_result();
            $last = $lmRes->fetch_assoc();
            $lm->close();
        } else { $last = null; }
        $conversations[] = [
            'conversation_id' => 'g' . $cid,
            'other_user_id' => null,
            'firstname' => $name,
            'lastname' => '',
            'profilePicture' => 'images/default.jpg',
            'last_message_preview' => $last['message'] ?? null,
            'last_message_time' => $last['created_at'] ?? null,
            'unread_count' => 0,
            'type' => 'group'
        ];
    }
    $gs->close();
}

echo json_encode($conversations);
