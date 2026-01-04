<?php
session_start();
require_once 'connectdb.php';
header('Content-Type: application/json');

if (!isset($_SESSION['username'])) {
    echo json_encode(['ok' => false, 'error' => 'auth']);
    exit();
}

$me = $_SESSION['username'];
$other = isset($_POST['other_username']) ? trim($_POST['other_username']) : '';
if ($other === '') {
    echo json_encode(['ok' => false, 'error' => 'missing_other']);
    exit();
}

// Ensure columns exist (safe if already present)
@$conn->query("ALTER TABLE sendmessages ADD COLUMN IF NOT EXISTS seen TINYINT(1) NOT NULL DEFAULT 0");
@$conn->query("ALTER TABLE sendmessages ADD COLUMN IF NOT EXISTS seen_at TIMESTAMP NULL");

$stmt = $conn->prepare("UPDATE sendmessages SET seen = 1, seen_at = NOW() WHERE receiver_username = ? AND sender_username = ? AND seen = 0");
if (!$stmt) {
    echo json_encode(['ok' => false, 'error' => 'db_prepare']);
    exit();
}
$stmt->bind_param('ss', $me, $other);
$stmt->execute();
$affected = $stmt->affected_rows;
$stmt->close();

echo json_encode(['ok' => true, 'updated' => (int)$affected]);
