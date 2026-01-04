<?php
session_start();
require_once 'connectdb.php';
if (!isset($_SESSION['username'])) { header('Location: login.php'); exit(); }
$owner = $_SESSION['username'];

$id = isset($_POST['id']) ? intval($_POST['id']) : 0;
$action = isset($_POST['action']) ? $_POST['action'] : '';

if ($id <= 0 || !in_array($action, ['accept','decline'], true)) {
    http_response_code(400);
    echo 'Invalid request';
    exit();
}

// Ensure tables
$conn->query("CREATE TABLE IF NOT EXISTS group_applications (
  id INT AUTO_INCREMENT PRIMARY KEY,
  post_id INT NOT NULL,
  applicant_username VARCHAR(255) NOT NULL,
  status ENUM('pending','accepted','declined') NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  decision_at TIMESTAMP NULL DEFAULT NULL,
  UNIQUE KEY uniq_app (post_id, applicant_username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
// Ensure decision_at exists for older schemas
$decisionExists = false;
if ($res = $conn->query("SHOW COLUMNS FROM group_applications LIKE 'decision_at'")) {
    $decisionExists = $res->num_rows > 0;
    $res->close();
}
if (!$decisionExists) {
    $conn->query("ALTER TABLE group_applications ADD COLUMN decision_at TIMESTAMP NULL DEFAULT NULL");
}
$conn->query("CREATE TABLE IF NOT EXISTS group_members (
  id INT AUTO_INCREMENT PRIMARY KEY,
  post_id INT NOT NULL,
  member_username VARCHAR(255) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_mem (post_id, member_username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Verify the application belongs to a post owned by current user
$sql = "SELECT ga.post_id, ga.applicant_username, p.username AS owner
          FROM group_applications ga
          JOIN posts p ON p.id = ga.post_id
         WHERE ga.id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param('i', $id);
$stmt->execute();
$stmt->bind_result($postId, $applicant, $postOwner);
$ok = $stmt->fetch();
$stmt->close();

if (!$ok || $postOwner !== $owner) {
    http_response_code(403);
    echo 'Not authorized';
    exit();
}

if ($action === 'accept') {
    // Mark accepted
    $stmt = $conn->prepare("UPDATE group_applications SET status='accepted', decision_at = NOW() WHERE id=?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $stmt->close();
    // Add to members
    $stmt = $conn->prepare("INSERT IGNORE INTO group_members (post_id, member_username) VALUES (?, ?)");
    $stmt->bind_param('is', $postId, $applicant);
    $stmt->execute();
    $stmt->close();
    // Also add to group chat conversation; ensure group exists for owner
    // Find owner's group id
    $gstmt = $conn->prepare("SELECT id, name FROM groups_master WHERE owner_username=? LIMIT 1");
    if ($gstmt) {
        $gstmt->bind_param('s', $owner);
        $gstmt->execute();
        $gstmt->bind_result($gid, $gname);
        if (!$gstmt->fetch()) {
            // Auto-create groups_master for owner if missing
            $gstmt->close();
            $autoName = 'Group of @' . $owner;
            $insg = $conn->prepare("INSERT INTO groups_master (owner_username, name, description) VALUES (?, ?, '')");
            if ($insg) { $insg->bind_param('ss', $owner, $autoName); $insg->execute(); $gid = $insg->insert_id; $gname = $autoName; $insg->close(); }
        } else {
            $gstmt->close();
        }

        if ($gid) {
            // Find/create conversation for this group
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

            // Get conversation id
            $cst = $conn->prepare("SELECT id FROM group_conversations WHERE group_id=?");
            $cst->bind_param('i', $gid);
            $cst->execute();
            $cst->bind_result($cid);
            if (!$cst->fetch()) { $cid = null; }
            $cst->close();
            if ($cid === null) {
                // Create it with group name from groups_master (or fallback)
                $gn = $gname ?: ('Group of @' . $owner);
                $insc = $conn->prepare("INSERT INTO group_conversations (group_id, name) VALUES (?, ?)");
                if ($insc) { $insc->bind_param('is', $gid, $gn); $insc->execute(); $cid = $insc->insert_id; $insc->close(); }
                // Ensure owner is a member as well
                if ($cid) {
                    $ownm = $conn->prepare("INSERT IGNORE INTO group_conversation_members (conversation_id, member_username) VALUES (?, ?)");
                    if ($ownm) { $ownm->bind_param('is', $cid, $owner); $ownm->execute(); $ownm->close(); }
                }
            }
            if ($cid) {
                $addm = $conn->prepare("INSERT IGNORE INTO group_conversation_members (conversation_id, member_username) VALUES (?, ?)");
                if ($addm) { $addm->bind_param('is', $cid, $applicant); $addm->execute(); $addm->close(); }
            }
        }
    }
} else {
    // decline
    $stmt = $conn->prepare("UPDATE group_applications SET status='declined', decision_at = NOW() WHERE id=?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $stmt->close();
}

header('Location: admin_group_applications.php');
exit();
