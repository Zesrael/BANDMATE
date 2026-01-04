<?php
session_start();
require_once __DIR__ . '/connectdb.php';

$inputCode = isset($_POST['code']) ? trim($_POST['code']) : '';
if ($inputCode === '' || !preg_match('/^[0-9]{6}$/', $inputCode)) {
  echo '<!DOCTYPE html><html><head><meta charset="utf-8"><script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script></head><body>';
  echo '<script>Swal.fire({icon:"error", title:"Invalid code", text:"Please enter the 6-digit code sent to your email.", confirmButtonColor:"#30DFAB"}).then(()=>{ history.back(); });</script>';
  echo '</body></html>';
  exit;
}

if (empty($_SESSION['pending_signup'])) {
  echo '<!DOCTYPE html><html><head><meta charset="utf-8"><script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script></head><body>';
  echo '<script>Swal.fire({icon:"error", title:"Session expired", text:"Please start the sign up again.", confirmButtonColor:"#30DFAB"}).then(()=>{ window.location.href="signup.php"; });</script>';
  echo '</body></html>';
  exit;
}

$pending = $_SESSION['pending_signup'];
$realCode = (string)($pending['code'] ?? '');
$sentAt = (int)($pending['sent_at'] ?? 0);
$age = time() - $sentAt;

if ($age > 600) { // 10 minutes expiry
  unset($_SESSION['pending_signup']);
  echo '<!DOCTYPE html><html><head><meta charset="utf-8"><script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script></head><body>';
  echo '<script>Swal.fire({icon:"error", title:"Code expired", text:"Please restart the sign up and request a new code.", confirmButtonColor:"#30DFAB"}).then(()=>{ window.location.href="signup.php"; });</script>';
  echo '</body></html>';
  exit;
}

if ($inputCode !== (string)$realCode) {
  echo '<!DOCTYPE html><html><head><meta charset="utf-8"><script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script></head><body>';
  echo '<script>Swal.fire({icon:"error", title:"Incorrect code", text:"The code you entered is incorrect.", confirmButtonColor:"#30DFAB"}).then(()=>{ history.back(); });</script>';
  echo '</body></html>';
  exit;
}

// Insert the user now that code is correct
$random_id = rand(time(), 10000000);
$status = 'Active now';
$profilePicture = 'images/default.jpg';

$firstname = $pending['firstname'];
$lastname = $pending['lastname'];
$email = $pending['email'];
$phone = $pending['phonenumber'];
$birthday = $pending['birthday'];
$gender = $pending['gender'];
$username = $pending['username'];
$hashedPassword = $pending['password_md5'];

// First, ensure the birthday column exists in the users table
@$conn->query("ALTER TABLE users ADD COLUMN IF NOT EXISTS birthday DATE NULL");

$insert = $conn->prepare("INSERT INTO users (unique_id, firstname, lastname, email, phonenumber, birthday, username, password, profile_picture, status, gender) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
if ($insert) {
  // unique_id is int, all others are strings
  $insert->bind_param('issssssssss', $random_id, $firstname, $lastname, $email, $phone, $birthday, $username, $hashedPassword, $profilePicture, $status, $gender);
  $ok = $insert->execute();
  $insert->close();
  unset($_SESSION['pending_signup']);

  if ($ok) {
    echo '<!DOCTYPE html><html><head><meta charset="utf-8"><script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script></head><body>';
    echo '<script>Swal.fire({icon:"success", title:"Verified", text:"Your account has been created.", confirmButtonColor:"#30DFAB"}).then(()=>{ window.location.href="login.php"; });</script>';
    echo '</body></html>';
    exit;
  }
}

// Fallback error
echo '<!DOCTYPE html><html><head><meta charset="utf-8"><script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script></head><body>';
echo '<script>Swal.fire({icon:"error", title:"Registration error", text:"Please try again.", confirmButtonColor:"#30DFAB"}).then(()=>{ window.location.href="signup.php"; });</script>';
echo '</body></html>';
