<?php
session_start();
require_once __DIR__ . '/connectdb.php';

// Collect inputs from signup form
$firstName = trim($_POST['fName'] ?? '');
$lastName = trim($_POST['lName'] ?? '');
$email = trim($_POST['email'] ?? '');
$phone = trim($_POST['phonenumber'] ?? '');
$birthday = trim($_POST['birthday'] ?? '');
$gender = trim($_POST['gender'] ?? '');
$username = trim($_POST['username'] ?? '');
$password = (string)($_POST['password'] ?? '');
$confirm = (string)($_POST['confirm_password'] ?? '');

// Basic server validation (mirror frontend)
$errors = [];
if ($firstName === '' || $lastName === '' || $email === '' || $phone === '' || $birthday === '' || $username === '' || $password === '' || $confirm === '') {
  $errors[] = 'All fields are required.';
}
if (!preg_match('/^[0-9]{11}$/', $phone)) {
  $errors[] = 'Contact Number must be exactly 11 digits.';
}
$birthdayDate = DateTime::createFromFormat('Y-m-d', $birthday);
$birthdayParseErrors = DateTime::getLastErrors();
if (!$birthdayDate || ($birthdayParseErrors['warning_count'] ?? 0) > 0 || ($birthdayParseErrors['error_count'] ?? 0) > 0) {
  $errors[] = 'Birthday must be a valid date.';
} else {
  $birthdayDate->setTime(0, 0, 0);
  $today = new DateTime('today');
  if ($birthdayDate > $today) {
    $errors[] = 'Birthday cannot be in the future.';
  }
}
if ($password !== $confirm) {
  $errors[] = 'Passwords do not match.';
}
// relaxed: >=8 chars, letters+numbers
if (!preg_match('/^(?=.*[A-Za-z])(?=.*\d)[A-Za-z\d]{8,}$/', $password)) {
  $errors[] = 'Password must be at least 8 characters and include both letters and numbers.';
}

if (!empty($errors)) {
  // Show a quick SweetAlert and go back to signup
  echo '<!DOCTYPE html><html><head><meta charset="utf-8"><script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script></head><body>';
  echo '<script>Swal.fire({icon:"error", title:"Invalid details", html:"'.htmlspecialchars(implode('<br>', $errors)).'", confirmButtonColor:"#30DFAB"}).then(()=>{ history.back(); });</script>';
  echo '</body></html>';
  exit;
}

// Prevent duplicate usernames fast
$exists = false;
if ($st = $conn->prepare('SELECT 1 FROM users WHERE username=? LIMIT 1')) { $st->bind_param('s',$username); $st->execute(); $st->store_result(); $exists = $st->num_rows>0; $st->close(); }
if ($exists) {
  echo '<!DOCTYPE html><html><head><meta charset="utf-8"><script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script></head><body>';
  echo '<script>Swal.fire({icon:"error", title:"Sign up failed", text:"Username already exists. Please choose a different one.", confirmButtonColor:"#30DFAB"}).then(()=>{ history.back(); });</script>';
  echo '</body></html>';
  exit;
}

// Generate verification code and store form data temporarily in session
$code = random_int(100000, 999999);
$_SESSION['pending_signup'] = [
  'firstname' => $firstName,
  'lastname' => $lastName,
  'email' => $email,
  'phonenumber' => $phone,
  'birthday' => $birthday,
  'gender' => $gender,
  'username' => $username,
  'password_md5' => md5($password), // keeping parity with current hashing
  'code' => $code,
  'sent_at' => time(),
];

// Send email via SMTP if enabled; fallback to mail()
$subject = 'Your BandMate verification code';
$message = "Hello $firstName,\n\nYour verification code is: $code\nThis code will expire in 10 minutes.\n\nIf you did not request this, please ignore this email.";
$sent = false;
$cfgFile = __DIR__ . '/php/mailer_config.php';
if (file_exists($cfgFile)) {
  $cfg = require $cfgFile;
  if (!empty($cfg['enabled'])) {
    require_once __DIR__ . '/php/smtp_mailer.php';
    $sent = smtp_send($email, $subject, $message, $cfg);
  }
}
if (!$sent) {
  $headers = 'From: no-reply@bandmate.local';
  @mail($email, $subject, $message, $headers);
}
$showCodeHint = !$sent && (empty($cfg['enabled']));

?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Verify your email</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700&display=swap">
  <style>
    body{margin:0;font-family:Poppins,system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:#0b0f14;color:#e7eef7;display:grid;place-items:center;padding:24px}
    .card{width:100%;max-width:420px;background:linear-gradient(180deg,rgba(255,255,255,.06),rgba(255,255,255,.02));border:1px solid rgba(255,255,255,.08);border-radius:16px;padding:24px;box-shadow:0 12px 30px -20px rgba(0,0,0,.8)}
    input{width:100%;padding:12px 14px;border-radius:10px;border:1px solid rgba(255,255,255,.08);background:rgba(255,255,255,.04);color:#e7eef7;outline:none;margin-top:10px}
    .btn{width:100%;padding:12px 14px;border:none;border-radius:12px;font-weight:700;cursor:pointer;background:linear-gradient(135deg,#60a5fa,#6ee7b7);color:#0b0f14;margin-top:12px}
    .muted{color:#a7b4c8}
    .row{display:flex;gap:10px}
  </style>
</head>
<body>
  <div class="card">
    <h2 style="margin:0 0 6px">Verify your email</h2>
    <p class="muted" style="margin:0 0 10px">We sent a 6-digit code to <strong><?php echo htmlspecialchars($email); ?></strong>. Enter it below to continue.</p>
    <form action="verify_signup_action.php" method="POST">
      <input type="text" name="code" placeholder="Enter 6-digit code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required>
      <button class="btn" type="submit">Verify Email</button>
    </form>
    <form action="verify_signup_resend.php" method="POST" class="row">
      <button class="btn" type="submit" style="flex:1; background:transparent; color:#e7eef7; border:1px solid rgba(255,255,255,.18);">Resend code</button>
      <a href="signup.php" class="btn" style="flex:1; text-align:center; display:inline-block; text-decoration:none;">Edit info</a>
    </form>
    <p class="muted" style="margin-top:10px; text-align:center">Code may take up to a minute.</p>
    <?php if (!empty($showCodeHint)): ?>
      <p class="muted" style="margin:6px 0 0; text-align:center">For local/dev setups without mail configured, your code is: <strong><?php echo (int)$code; ?></strong></p>
    <?php endif; ?>
  </div>
</body>
</html>
