<?php
session_start();
require_once 'connectdb.php';
header('Content-Type: application/json');

if (!isset($_SESSION['username']) || !isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Not logged in']);
    exit();
}

$currentUserId = (int)$_SESSION['user_id'];
$currentUsername = $_SESSION['username'];

// Expect FormData: conversation_id, message_content
$conversationId = isset($_POST['conversation_id']) ? $_POST['conversation_id'] : null;
$messageContent = isset($_POST['message_content']) ? trim($_POST['message_content']) : '';

if (!$conversationId || $messageContent === '') {
    echo json_encode(['success' => false, 'message' => 'Missing fields']);
    exit();
}

// Handle group conversations: g<id>
if (preg_match('/^g(\d+)$/', $conversationId, $gm)) {
    $cid = (int)$gm[1];
    // Ensure tables exist
    $conn->query("CREATE TABLE IF NOT EXISTS group_conversations (id INT AUTO_INCREMENT PRIMARY KEY, group_id INT NOT NULL UNIQUE, name VARCHAR(200) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS group_conversation_members (id INT AUTO_INCREMENT PRIMARY KEY, conversation_id INT NOT NULL, member_username VARCHAR(255) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uniq_member (conversation_id, member_username)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS group_messages (id INT AUTO_INCREMENT PRIMARY KEY, conversation_id INT NOT NULL, sender_username VARCHAR(255) NOT NULL, message TEXT NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // Verify membership
    $chk = $conn->prepare("SELECT 1 FROM group_conversation_members WHERE conversation_id=? AND member_username=?");
    $chk->bind_param('is', $cid, $currentUsername);
    $chk->execute();
    $chk->store_result();
    if ($chk->num_rows === 0) { $chk->close(); echo json_encode(['success' => false, 'message' => 'Not a member']); exit(); }
    $chk->close();

    $ins = $conn->prepare("INSERT INTO group_messages (conversation_id, sender_username, message, created_at) VALUES (?, ?, ?, NOW())");
    $ins->bind_param('iss', $cid, $currentUsername, $messageContent);
    $ok = $ins->execute();
    $err = $ins->error;
    $ins->close();
    echo json_encode(['success' => $ok, 'message' => $ok ? 'sent' : ('db_error: ' . $err)]);
    exit();
}

// Otherwise, handle direct messages: u<id>_u<id>
if (!preg_match('/^u(\d+)_u(\d+)$/', $conversationId, $m)) {
    echo json_encode(['success' => false, 'message' => 'Invalid conversation id']);
    exit();
}
$idA = (int)$m[1];
$idB = (int)$m[2];

// Resolve users to usernames
$ids = [$idA, $idB];
$placeholders = implode(',', array_fill(0, count($ids), '?'));
$types = str_repeat('i', count($ids));

$stmt = $conn->prepare("SELECT id, username FROM users WHERE id IN ($placeholders)");
$stmt->bind_param($types, ...$ids);
$stmt->execute();
$res = $stmt->get_result();

$usernamesById = [];
while ($row = $res->fetch_assoc()) {
    $usernamesById[(int)$row['id']] = $row['username'];
}
$stmt->close();

if (!isset($usernamesById[$idA]) || !isset($usernamesById[$idB])) {
    echo json_encode(['success' => false, 'message' => 'Users not found']);
    exit();
}

// Determine receiver based on current session user
if ($currentUserId !== $idA && $currentUserId !== $idB) {
    echo json_encode(['success' => false, 'message' => 'User not in conversation']);
    exit();
}

$senderUsername = $currentUsername;
$receiverId = ($currentUserId === $idA) ? $idB : $idA;
$receiverUsername = $usernamesById[$receiverId];

$ins = $conn->prepare("INSERT INTO sendmessages (message, sender_username, receiver_username, created_at) VALUES (?, ?, ?, NOW())");
$ins->bind_param('sss', $messageContent, $senderUsername, $receiverUsername);
$ok = $ins->execute();
$err = $ins->error;
$ins->close();

echo json_encode(['success' => $ok, 'message' => $ok ? 'sent' : ('db_error: ' . $err)]);
?>