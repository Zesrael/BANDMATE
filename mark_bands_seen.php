<?php
session_start();
require_once 'connectdb.php';
header('Content-Type: application/json');

if (!isset($_SESSION['username'])) { echo json_encode(['ok'=>false,'error'=>'auth']); exit(); }
$me = $_SESSION['username'];

// Ensure column exists (MySQL 8+ supports IF NOT EXISTS)
@$conn->query("ALTER TABLE users ADD COLUMN IF NOT EXISTS bands_seen_at TIMESTAMP NULL");

$st = $conn->prepare('UPDATE users SET bands_seen_at = NOW() WHERE username = ?');
if ($st) { $st->bind_param('s', $me); $st->execute(); $st->close(); }

echo json_encode(['ok'=>true, 'at'=>date('c')]);
