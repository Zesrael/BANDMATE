<?php
require_once __DIR__ . '/require_login.php';
require_once __DIR__ . '/require_user.php';
require_once 'connectdb.php';

$username = $_SESSION['username'];

// Ensure columns exist (cross-version safe)
function column_exists($conn, $table, $column) {
  $stmt = $conn->prepare("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
  if (!$stmt) return false;
  $stmt->bind_param('ss', $table, $column);
  $stmt->execute();
  $stmt->store_result();
  $exists = $stmt->num_rows > 0;
  $stmt->close();
  return $exists;
}

if (!column_exists($conn, 'users', 'address')) {
  @mysqli_query($conn, "ALTER TABLE users ADD COLUMN address VARCHAR(255) DEFAULT NULL");
}
if (!column_exists($conn, 'users', 'course')) {
  @mysqli_query($conn, "ALTER TABLE users ADD COLUMN course VARCHAR(255) DEFAULT NULL");
}
if (!column_exists($conn, 'users', 'year_level')) {
  @mysqli_query($conn, "ALTER TABLE users ADD COLUMN year_level VARCHAR(50) DEFAULT NULL");
}

$activeTab = isset($_GET['tab']) && in_array($_GET['tab'], ['address','course'], true) ? $_GET['tab'] : 'address';

// Fetch current values
$address = '';
$course = '';
$yearLevel = '';
if ($stmt = $conn->prepare('SELECT address, course, year_level FROM users WHERE username=? LIMIT 1')) {
  $stmt->bind_param('s', $username);
  $stmt->execute();
  $stmt->bind_result($address, $course, $yearLevel);
  $stmt->fetch();
  $stmt->close();
}

$success = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $which = $_POST['which'] ?? '';
  if ($which === 'address') {
    $val = trim($_POST['address'] ?? '');
    if ($st = $conn->prepare('UPDATE users SET address=? WHERE username=?')) {
      $st->bind_param('ss', $val, $username);
      if ($st->execute()) { $success = 'Address updated successfully.'; $address = $val; $activeTab = 'address'; }
      else { $error = 'Failed to update Address.'; }
      $st->close();
    } else { $error = 'Failed to prepare update statement.'; }
  } else if ($which === 'course') {
    $val = trim($_POST['course'] ?? '');
    $yl  = trim($_POST['year_level'] ?? '');
    if ($st = $conn->prepare('UPDATE users SET course=?, year_level=? WHERE username=?')) {
      $st->bind_param('sss', $val, $yl, $username);
      if ($st->execute()) { $success = 'Course and Year Level updated successfully.'; $course = $val; $yearLevel = $yl; $activeTab = 'course'; }
      else { $error = 'Failed to update Course and Year Level.'; }
      $st->close();
    } else { $error = 'Failed to prepare update statement.'; }
  }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Address & Course</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap">
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <style>
    :root { --primary:#6c757d; --muted:#6c757d; --text:#2b2d42; --bg:#f5f7fa; --border:#e9ecef; }
    *{ box-sizing:border-box; }
    body{ margin:0; font-family:'Poppins',sans-serif; background:var(--bg); color:var(--text); }
    .container{ max-width:720px; margin:30px auto; padding:0 16px; }
    .card{ background:#fff; border-radius:14px; padding:0; box-shadow:0 10px 30px rgba(0,0,0,.06); overflow:hidden; }
    .tabs{ display:flex; border-bottom:1px solid var(--border); background: #fff; }
    .tab{ flex:1; text-align:center; padding:14px 12px; cursor:pointer; font-weight:600; color:#5b636a; text-decoration:none; }
    .tab.active{ color:#1f2937; border-bottom:3px solid #5b636a; }
    .content{ padding:20px; }
    .label{ font-size:13px; color:var(--muted); margin-bottom:6px; display:block; }
    input[type=text]{ width:100%; padding:12px; border:1px solid var(--border); border-radius:10px; }
    .footer{ margin-top:16px; display:flex; gap:10px; }
    .btn{ padding:10px 16px; border:none; border-radius:10px; background:#5b636a; color:#fff; font-weight:600; cursor:pointer; }
    .btn.secondary{ background:#eef3f3; color:#173136; }
  </style>
</head>
<body>
  <div class="container">
    <div class="card">
      <div class="tabs">
        <a class="tab <?php echo $activeTab==='address'?'active':''; ?>" href="details.php?tab=address"><i class="fa-solid fa-location-dot"></i> Address</a>
        <a class="tab <?php echo $activeTab==='course'?'active':''; ?>" href="details.php?tab=course"><i class="fa-solid fa-graduation-cap"></i> Course</a>
      </div>
      <div class="content">
        <?php if ($activeTab === 'address'): ?>
          <form method="POST">
            <input type="hidden" name="which" value="address" />
            <label class="label">Address</label>
            <input type="text" name="address" value="<?php echo htmlspecialchars($address ?? ''); ?>" placeholder="e.g., Cabanatuan City, Nueva Ecija" />
            <div class="footer">
              <button class="btn" type="submit">Save</button>
              <a class="btn secondary" href="profile.php">Back</a>
            </div>
          </form>
        <?php else: ?>
          <form method="POST">
            <input type="hidden" name="which" value="course" />
            <label class="label">Course</label>
            <input type="text" name="course" value="<?php echo htmlspecialchars($course ?? ''); ?>" placeholder="e.g., BSIT" />
            <label class="label" style="margin-top:12px;">Year Level</label>
            <input type="text" name="year_level" value="<?php echo htmlspecialchars($yearLevel ?? ''); ?>" placeholder="e.g., 1st Year / 2nd Year" />
            <div class="footer">
              <button class="btn" type="submit">Save</button>
              <a class="btn secondary" href="profile.php">Back</a>
            </div>
          </form>
        <?php endif; ?>
      </div>
    </div>
  </div>
  <script>
    const toast = Swal.mixin({ toast:true, position:'top-end', showConfirmButton:false, timer:2000, timerProgressBar:true });
    const showToast = (icon, title) => toast.fire({ icon, title });
    document.addEventListener('DOMContentLoaded', () => {
      const ok = <?php echo json_encode(!empty($success)); ?>;
      const err = <?php echo json_encode(!empty($error)); ?>;
      if (ok) showToast('success', <?php echo json_encode($success); ?>);
      if (err) showToast('error', <?php echo json_encode($error); ?>);
    });
  </script>
</body>
</html>
