<?php
session_start();
if (!isset($_SESSION['username'])) { header('Location: login.php'); exit(); }
$username = $_SESSION['username'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Verification - Waiting</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap">
  <style>
    :root { --border:#e5e7eb; --card:#fff; --bg:#f3f4f6; --muted:#6b7280; --primary:#111827; }
    body{margin:0;font-family:Poppins,system-ui;background:var(--bg);color:#111827}
    .wrap{max-width:860px;margin:28px auto;background:#fff;border:1px solid var(--border);border-radius:12px;overflow:hidden}
    header{padding:18px 20px;border-bottom:1px solid var(--border);font-weight:700;font-size:18px}
    .content{padding:28px 22px;text-align:center}
    .steps{display:flex;gap:90px;align-items:center;justify-content:center;margin-bottom:10px}
    .step{display:flex;align-items:center;gap:10px;color:#374151}
    .step .circle{width:34px;height:34px;border-radius:50%;border:2px solid #374151;display:flex;align-items:center;justify-content:center;font-weight:700}
    .muted{color:var(--muted)}
    .btn{padding:10px 14px;border-radius:8px;border:1px solid var(--border);background:#111827;color:#fff;cursor:pointer}
    .center{display:flex;flex-direction:column;align-items:center;gap:10px;margin-top:110px}
  </style>
</head>
<body>
  <div class="wrap">
    <header>Verification • Waiting</header>
    <div class="content">
      <div class="steps">
        <div class="step" style="opacity:.5"><div class="circle">1</div> <div>
          <div style="font-weight:600">Upload</div>
          <div class="muted" style="font-size:12px">COR or ID (front & back)</div></div></div>
        <div class="step"><div class="circle">2</div> <div>
          <div style="font-weight:600">Waiting for Approval</div>
          <div class="muted" style="font-size:12px">Hi <?php echo htmlspecialchars($username); ?>!</div></div></div>
      </div>

      <div class="center">
        <h2 style="margin:0">Waiting for Approval</h2>
        <div class="muted" style="max-width:540px;margin-bottom:50px">
          Thanks for submitting! Please wait for admins to activate your account. You can sign out for now and come back later.
        </div>
        <a class="btn" href="logout.php"><i class="fa-solid fa-right-from-bracket" style="margin-right:6px"></i> Sign Out</a>
      </div>
    </div>
  </div>
</body>
</html>
