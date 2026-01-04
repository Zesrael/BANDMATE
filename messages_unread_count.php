<?php
session_start();
require_once 'connectdb.php';
header('Content-Type: application/json');

if (!isset($_SESSION['username'])) {
    echo json_encode(['count' => 0]);
    exit();
}

$me = $_SESSION['username'];

// Ensure columns exist (safe if already present)
@$conn->query("ALTER TABLE sendmessages ADD COLUMN IF NOT EXISTS seen TINYINT(1) NOT NULL DEFAULT 0");
@$conn->query("ALTER TABLE sendmessages ADD COLUMN IF NOT EXISTS seen_at TIMESTAMP NULL");

$count = 0;
$stmt = $conn->prepare("SELECT COUNT(*) FROM sendmessages WHERE receiver_username = ? AND seen = 0");
if ($stmt) {
    $stmt->bind_param('s', $me);
    $stmt->execute();
    $stmt->bind_result($count);
    $stmt->fetch();
    $stmt->close();
}

echo json_encode(['count' => (int)$count]);
