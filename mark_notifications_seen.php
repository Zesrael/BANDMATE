<?php
session_start();
header('Content-Type: application/json');

// Use database time to avoid timezone/clock drift issues
require_once 'connectdb.php';
$now = null;
if ($res = $conn->query("SELECT NOW() AS nowts")) {
  if ($row = $res->fetch_assoc()) { $now = $row['nowts']; }
  $res->close();
}
if (!$now) { $now = date('Y-m-d H:i:s'); }

// Mark current time as the last seen moment for notifications
$_SESSION['notifications_last_seen'] = $now;
// Also set a cookie for persistence across page reloads/new PHP sessions
// Cookie lasts 30 days
setcookie('notifications_last_seen', $_SESSION['notifications_last_seen'], time() + (86400 * 30), '/');

echo json_encode(['success' => true, 'last_seen' => $_SESSION['notifications_last_seen']]);
exit();
