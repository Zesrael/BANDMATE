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

// Expect conversation_id in the form u<id>_u<id> (DM) or g<id> (group)
if (!isset($_GET['conversation_id'])) {
    echo json_encode([]);
    exit();
}

$conv = $_GET['conversation_id'];
if (preg_match('/^u(\d+)_u(\d+)$/', $conv, $m)) {
    // Direct message between two users
    $idA = (int)$m[1];
    $idB = (int)$m[2];

    // Resolve user IDs to usernames
    $ids = [$idA, $idB];
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $types = str_repeat('i', count($ids));

    $stmt = $conn->prepare("SELECT id, username, profile_picture FROM users WHERE id IN ($placeholders)");
    $stmt->bind_param($types, ...$ids);
    $stmt->execute();
    $res = $stmt->get_result();

    $userById = [];
    while ($row = $res->fetch_assoc()) {
        $userById[(int)$row['id']] = [
            'username' => $row['username'],
            'profile' => $row['profile_picture'] ?: 'images/default.jpg'
        ];
    }
    $stmt->close();

    if (!isset($userById[$idA]) || !isset($userById[$idB])) {
        echo json_encode([]);
        exit();
    }

    $uA = $userById[$idA]['username'];
    $uB = $userById[$idB]['username'];

    // Fetch messages between the two users ordered by time
    $msg = $conn->prepare("SELECT message AS message_content, sender_username, receiver_username, created_at AS timestamp FROM sendmessages WHERE (sender_username = ? AND receiver_username = ?) OR (sender_username = ? AND receiver_username = ?) ORDER BY created_at ASC");
    $msg->bind_param('ssss', $uA, $uB, $uB, $uA);
    $msg->execute();
    $r = $msg->get_result();

    $out = [];
    while ($mrow = $r->fetch_assoc()) {
        $sender = $mrow['sender_username'] === $uA ? $idA : $idB;
        $out[] = [
            'message_content' => $mrow['message_content'],
            'sender_id' => $sender,
            'timestamp' => $mrow['timestamp'],
            'profilePicture' => $userById[$sender]['profile']
        ];
    }
    $msg->close();

    echo json_encode($out);
    exit();
}

if (preg_match('/^g(\d+)$/', $conv, $gm)) {
    // Group conversation
    $cid = (int)$gm[1];

    // Ensure tables (no-op if exist)
    $conn->query("CREATE TABLE IF NOT EXISTS group_conversations (id INT AUTO_INCREMENT PRIMARY KEY, group_id INT NOT NULL UNIQUE, name VARCHAR(200) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS group_conversation_members (id INT AUTO_INCREMENT PRIMARY KEY, conversation_id INT NOT NULL, member_username VARCHAR(255) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uniq_member (conversation_id, member_username)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS group_messages (id INT AUTO_INCREMENT PRIMARY KEY, conversation_id INT NOT NULL, sender_username VARCHAR(255) NOT NULL, message TEXT NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // Verify current user is a member of this conversation
    $chk = $conn->prepare("SELECT 1 FROM group_conversation_members WHERE conversation_id=? AND member_username=?");
    $chk->bind_param('is', $cid, $currentUsername);
    $chk->execute();
    $chk->store_result();
    if ($chk->num_rows === 0) { $chk->close(); echo json_encode([]); exit(); }
    $chk->close();

    // Fetch messages with sender user id and profile
    $msg = $conn->prepare("SELECT gm.message AS message_content, gm.sender_username, gm.created_at AS timestamp, u.id AS sender_id, COALESCE(u.profile_picture, 'images/default.jpg') AS profile FROM group_messages gm LEFT JOIN users u ON u.username = gm.sender_username WHERE gm.conversation_id=? ORDER BY gm.created_at ASC");
    $msg->bind_param('i', $cid);
    $msg->execute();
    $r = $msg->get_result();
    $out = [];
    while ($row = $r->fetch_assoc()) {
        $out[] = [
            'message_content' => $row['message_content'],
            'sender_id' => (int)($row['sender_id'] ?? 0),
            'timestamp' => $row['timestamp'],
            'profilePicture' => $row['profile']
        ];
    }
    $msg->close();
    echo json_encode($out);
    exit();
}

// Unknown conversation format
echo json_encode([]);
