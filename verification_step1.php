<?php
session_start();
require_once 'connectdb.php';

// Require logged-in user
if (!isset($_SESSION['username'])) {
    header('Location: login.php');
    exit();
}

$username = $_SESSION['username'];

// Ensure needed columns exist
function ensure_column($conn, $table, $column, $definition) {
    $sql = "SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?";
    if ($stmt = $conn->prepare($sql)) {
        $stmt->bind_param('ss', $table, $column);
        $stmt->execute();
        $stmt->store_result();
        $exists = $stmt->num_rows > 0;
        $stmt->close();
        if (!$exists) {
            $conn->query("ALTER TABLE `".$conn->real_escape_string($table)."` ADD COLUMN `".$conn->real_escape_string($column)."` $definition");
        }
    }
}

ensure_column($conn, 'users', 'verification_status', "VARCHAR(20) NULL DEFAULT NULL");
ensure_column($conn, 'users', 'verification_id_front', "VARCHAR(255) NULL");
ensure_column($conn, 'users', 'verification_id_back', "VARCHAR(255) NULL");
ensure_column($conn, 'users', 'verification_cor', "VARCHAR(255) NULL");

// Fetch user id
$user_id = 0;
if ($stmt = $conn->prepare("SELECT id FROM users WHERE username = ?")) {
    $stmt->bind_param('s', $username);
    $stmt->execute();
    $stmt->bind_result($user_id);
    $stmt->fetch();
    $stmt->close();
}
if ($user_id <= 0) { header('Location: login.php'); exit(); }

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $hasCOR = isset($_FILES['cor']) && $_FILES['cor']['error'] !== UPLOAD_ERR_NO_FILE;
    $hasIDFront = isset($_FILES['id_front']) && $_FILES['id_front']['error'] !== UPLOAD_ERR_NO_FILE;
    $hasIDBack = isset($_FILES['id_back']) && $_FILES['id_back']['error'] !== UPLOAD_ERR_NO_FILE;

    if (!($hasCOR && $hasIDFront && $hasIDBack)) {
        $err = 'Please upload your Certificate of Registration and both sides of your ID.';
    } else {
        $allowed = ['image/jpeg','image/png','image/webp','application/pdf'];
        $saved_cor = null; $saved_front = null; $saved_back = null;
        $uploadDir = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR;
        if (!is_dir($uploadDir)) { @mkdir($uploadDir, 0777, true); }
        $ts = time();

        function save_file($file, $prefix, $user_id, $ts, $uploadDir, $allowed, &$err) {
            if ($file['error'] !== UPLOAD_ERR_OK) { $err = 'Upload failed with error code ' . $file['error']; return null; }
            $type = mime_content_type($file['tmp_name']);
            if ($type === false) { $type = $file['type']; }
            if (!in_array($type, $allowed)) { $err = 'File type not allowed.'; return null; }
            $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
            if (!$ext) { $ext = ($type === 'application/pdf') ? 'pdf' : 'jpg'; }
            $fname = $prefix . '_' . $user_id . '_' . $ts . '_' . bin2hex(random_bytes(4)) . '.' . strtolower($ext);
            $target = $uploadDir . $fname;
            if (!move_uploaded_file($file['tmp_name'], $target)) { $err = 'Failed to save file.'; return null; }
            return 'uploads/' . $fname;
        }

        if (!$err && $hasCOR) {
            $saved_cor = save_file($_FILES['cor'], 'cor', $user_id, $ts, $uploadDir, $allowed, $err);
        }
        if (!$err && $hasIDFront) {
            $saved_front = save_file($_FILES['id_front'], 'id_front', $user_id, $ts, $uploadDir, $allowed, $err);
        }
        if (!$err && $hasIDBack) {
            $saved_back = save_file($_FILES['id_back'], 'id_back', $user_id, $ts, $uploadDir, $allowed, $err);
        }

        if (!$err) {
            // Update user record and set Pending
            $stmt = $conn->prepare("UPDATE users SET verification_status='Pending', verification_id_front = COALESCE(?, verification_id_front), verification_id_back = COALESCE(?, verification_id_back), verification_cor = COALESCE(?, verification_cor) WHERE id = ?");
            if ($stmt) {
                $stmt->bind_param('sssi', $saved_front, $saved_back, $saved_cor, $user_id);
                @$stmt->execute();
                $stmt->close();
            }
            header('Location: verification_waiting.php');
            exit();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Verification - Step 1</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap">
  <style>
    :root { --sidebar:#111827; --border:#e5e7eb; --card:#fff; --bg:#f3f4f6; --primary:#30DFAB; --muted:#6b7280; }
    *{box-sizing:border-box} body{margin:0;font-family:Poppins,system-ui;-webkit-font-smoothing:antialiased;background:var(--bg);color:#111827}
    .container{max-width:920px;margin:32px auto;background:var(--card);border:1px solid var(--border);border-radius:12px;overflow:hidden}
    header{padding:18px 20px;border-bottom:1px solid var(--border);font-weight:700;font-size:18px;display:flex;align-items:center;gap:8px}
    .content{padding:20px}
    .steps{display:flex;gap:90px;align-items:center;justify-content:center;margin:8px 0 22px}
    .step{display:flex;align-items:center;gap:10px;color:#374151}
    .step .circle{width:34px;height:34px;border-radius:50%;border:2px solid #374151;display:flex;align-items:center;justify-content:center;font-weight:700}
    .muted{color:var(--muted);font-size:12px}
    .grid{display:grid;grid-template-columns:1fr 1fr;gap:16px}
    .card{border:1px solid var(--border);border-radius:10px;padding:14px}
    label{display:block;font-size:12px;color:#6b7280;margin-bottom:6px}
    input[type=file]{width:100%;padding:10px;border:1px dashed var(--border);border-radius:10px;background:#fafafa}
    .or{display:flex;align-items:center;gap:12px;justify-content:center;margin:10px 0}
    .or::before,.or::after{content:"";flex:1;height:1px;background:var(--border)}
    .submit{margin-top:16px;display:flex;justify-content:flex-end}
    button{padding:10px 14px;border-radius:8px;border:1px solid var(--border);background:#111827;color:#fff;cursor:pointer}
    button:disabled{opacity:.6;cursor:not-allowed}
    .error{background:#fef2f2;border:1px solid #fecaca;color:#991b1b;padding:10px;border-radius:8px;margin-bottom:12px}
  </style>
</head>
<body>
  <div class="container">
    <header><i class="fa-regular fa-id-card"></i> Verification • Step 1</header>
    <div class="content">
      <div class="steps">
        <div class="step"><div class="circle">1</div> <div>
          <div style="font-weight:600">Upload</div>
          <div class="muted">COR or ID (front & back)</div></div></div>
        <div class="step" style="opacity:.5"><div class="circle">2</div> <div>
          <div style="font-weight:600">Waiting</div>
          <div class="muted">For Admin Approval</div></div></div>
      </div>

      <?php if ($err): ?>
        <div class="error"><?php echo htmlspecialchars($err); ?></div>
      <?php endif; ?>

      <form method="post" enctype="multipart/form-data" id="verifyForm">
        <div class="grid">
          <div class="card">
            <div style="font-weight:600;margin-bottom:6px">Certificate of Registration *</div>
            <label>Upload COR (PDF or image)</label>
            <input type="file" name="cor" id="cor" accept="image/*,application/pdf" />
          </div>
          <div class="card">
            <div style="font-weight:600;margin-bottom:6px">ID Pictures *</div>
            <label>Front</label>
            <input type="file" name="id_front" id="id_front" accept="image/*" />
            <div style="height:8px"></div>
            <label>Back</label>
            <input type="file" name="id_back" id="id_back" accept="image/*" />
          </div>
        </div>
        <div class="muted" style="margin-top:10px">All three uploads are required: COR plus ID front and back.</div>
        <div class="submit">
          <button type="submit" id="nextBtn" disabled><i class="fa-solid fa-arrow-right" style="margin-right:6px"></i> Next</button>
        </div>
      </form>
    </div>
  </div>
  <script>
    (function(){
      const cor = document.getElementById('cor');
      const f = document.getElementById('id_front');
      const b = document.getElementById('id_back');
      const nextBtn = document.getElementById('nextBtn');

      function validate(){
        const hasCOR = cor && cor.files && cor.files.length > 0;
        const hasFront = f && f.files && f.files.length > 0;
        const hasBack = b && b.files && b.files.length > 0;
        const ok = hasCOR && hasFront && hasBack;
        nextBtn.disabled = !ok;
      }
      ['change','input'].forEach(evt => {
        cor.addEventListener(evt, validate);
        f.addEventListener(evt, validate);
        b.addEventListener(evt, validate);
      });
      validate();
    })();
  </script>
</body>
</html>
