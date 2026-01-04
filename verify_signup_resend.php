<?php
session_start();
require_once __DIR__ . '/connectdb.php';

if (empty($_SESSION['pending_signup'])) {
  header('Location: signup.php');
  exit;
}

$pending = $_SESSION['pending_signup'];
$firstName = $pending['firstname'];
$email = $pending['email'];

$code = random_int(100000, 999999);
$_SESSION['pending_signup']['code'] = $code;
$_SESSION['pending_signup']['sent_at'] = time();

$subject = 'Your BandMate verification code';
$message = "Hello $firstName,\n\nYour new verification code is: $code\nThis code will expire in 10 minutes.";
$headers = 'From: no-reply@bandmate.local';
@mail($email, $subject, $message, $headers);

// Simple feedback
echo '<!DOCTYPE html><html><head><meta charset="utf-8"><script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script></head><body>';
echo '<script>Swal.fire({icon:"success", title:"Code resent", text:"Please check your email.", confirmButtonColor:"#30DFAB"}).then(()=>{ history.back(); });</script>';
echo '</body></html>';
