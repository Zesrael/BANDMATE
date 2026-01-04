<?php
session_start();
require_once 'connectdb.php';

header('Content-Type: application/json');

if (!isset($_SESSION['username'])) {
    http_response_code(401);
    echo json_encode(['success'=>false,'error'=>'auth_required']);
    exit();
}

// Ensure table exists (safety)
$conn->query("CREATE TABLE IF NOT EXISTS groups_master (
  id INT AUTO_INCREMENT PRIMARY KEY,
  owner_username VARCHAR(255) NOT NULL UNIQUE,
  name VARCHAR(200) NOT NULL,
  description TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$q = isset($_GET['q']) ? trim($_GET['q']) : '';
// Show only 5 newest bands when query is empty; otherwise allow up to 50 matches
$limit = ($q === '') ? 5 : 50;

$sql = "SELECT g.id, g.name, COALESCE(g.description,'') AS description, g.owner_username,
               g.created_at,
               COALESCE(u.firstname,'') AS firstname, COALESCE(u.lastname,'') AS lastname,
               u.profile_picture, u.id AS user_id
        FROM groups_master g
        LEFT JOIN users u ON u.username = g.owner_username";
$params = [];
$types = '';

if ($q !== '') {
    $sql .= " WHERE g.name LIKE ? OR g.description LIKE ? OR g.owner_username LIKE ? OR CONCAT(COALESCE(u.firstname,''),' ',COALESCE(u.lastname,'')) LIKE ?";
    $like = "%$q%";
    $params = [$like, $like, $like, $like];
    $types = 'ssss';
}
$sql .= " ORDER BY g.created_at DESC LIMIT ?";
$params[] = $limit;
$types .= 'i';

$stmt = $conn->prepare($sql);
if (!$stmt) {
    echo json_encode(['success'=>false,'error'=>'db_prepare_failed']);
    exit();
}

$stmt->bind_param($types, ...$params);
$stmt->execute();
$res = $stmt->get_result();
$rows = [];
while ($row = $res->fetch_assoc()) {
    if (empty($row['profile_picture'])) $row['profile_picture'] = 'images/default.jpg';
    $rows[] = $row;
}
$stmt->close();

echo json_encode(['success'=>true,'bands'=>$rows]);
