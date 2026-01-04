<?php
session_start();
header('Content-Type: application/json');
require_once 'connectdb.php';

// Any logged-in user can update their own settings
if (empty($_SESSION['username'])) { echo json_encode(['ok'=>false,'error'=>'Unauthorized']); exit(); }

$username = $_SESSION['username'] ?? null;
if(!$username){ echo json_encode(['ok'=>false,'error'=>'Missing session']); exit(); }

$action = $_POST['action'] ?? '';
$out = ['ok'=>false];

try{
  switch($action){
    case 'set_email': {
      $email = trim($_POST['email'] ?? '');
      if(!$email) throw new Exception('Email required');
      if(!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new Exception('Invalid email');
      $stmt = $conn->prepare("UPDATE users SET email=? WHERE username=? LIMIT 1");
      if(!$stmt) throw new Exception('DB error');
      $stmt->bind_param('ss', $email, $username);
      $stmt->execute();
      $stmt->close();
      $out = ['ok'=>true];
      break;
    }
    case 'set_password': {
      $password = $_POST['password'] ?? '';
      if(strlen($password) < 6) throw new Exception('Password too short');
      // Keep existing scheme (MD5-like hashes in DB) if used elsewhere.
      $hashed = md5($password);
      $stmt = $conn->prepare("UPDATE users SET password=? WHERE username=? LIMIT 1");
      if(!$stmt) throw new Exception('DB error');
      $stmt->bind_param('ss', $hashed, $username);
      $stmt->execute();
      $stmt->close();
      $out = ['ok'=>true];
      break;
    }
    default:
      throw new Exception('Unknown action');
  }
}catch(Exception $e){
  $out = ['ok'=>false, 'error'=>$e->getMessage()];
}

echo json_encode($out);
