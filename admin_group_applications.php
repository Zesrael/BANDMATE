<?php
session_start();
require_once 'connectdb.php';
require_once 'rating_utils.php';
if (!isset($_SESSION['username'])) { header('Location: login.php'); exit(); }
$owner = $_SESSION['username'];

// Ensure tables
$conn->query("CREATE TABLE IF NOT EXISTS group_applications (
  id INT AUTO_INCREMENT PRIMARY KEY,
  post_id INT NOT NULL,
  applicant_username VARCHAR(255) NOT NULL,
  desired_role VARCHAR(100) NULL,
  experience_level VARCHAR(50) NULL,
  availability VARCHAR(50) NULL,
  years_experience INT NULL,
  note TEXT NULL,
  status ENUM('pending','accepted','declined') NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_app (post_id, applicant_username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Ensure all optional columns exist (for older databases)
foreach (['desired_role','experience_level','availability','years_experience','note'] as $c) {
  $chk = $conn->prepare("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME='group_applications' AND COLUMN_NAME=?");
  if ($chk) {
    $chk->bind_param('s', $c); $chk->execute(); $chk->store_result();
    if ($chk->num_rows === 0) {
      if ($c==='years_experience') $conn->query("ALTER TABLE group_applications ADD COLUMN years_experience INT NULL");
      elseif ($c==='note') $conn->query("ALTER TABLE group_applications ADD COLUMN note TEXT NULL");
      elseif ($c==='experience_level') $conn->query("ALTER TABLE group_applications ADD COLUMN experience_level VARCHAR(50) NULL");
      elseif ($c==='availability') $conn->query("ALTER TABLE group_applications ADD COLUMN availability VARCHAR(50) NULL");
      else $conn->query("ALTER TABLE group_applications ADD COLUMN desired_role VARCHAR(100) NULL");
    }
    $chk->close();
  }
}
$conn->query("CREATE TABLE IF NOT EXISTS group_members (
  id INT AUTO_INCREMENT PRIMARY KEY,
  post_id INT NOT NULL,
  member_username VARCHAR(255) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_mem (post_id, member_username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Fetch pending + recent apps for posts I own
$sql = "SELECT ga.id, ga.post_id, ga.applicant_username, ga.status, ga.created_at,
               ga.desired_role, ga.experience_level, ga.availability, ga.years_experience, ga.note,
               u.firstname, u.lastname, u.profile_picture,
               p.content, p.instrument
          FROM group_applications ga
          JOIN posts p ON p.id = ga.post_id
          JOIN users u ON u.username = ga.applicant_username
         WHERE p.username = ?
         ORDER BY ga.created_at DESC";
$stmt = $conn->prepare($sql);
$stmt->bind_param('s', $owner);
$stmt->execute();
$apps = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$applicantIds = [];
foreach ($apps as $a) {
  if (!empty($a['applicant_username'])) {
    $applicantIds[] = $a['applicant_username'];
  }
}

$userIdMap = [];
$ratingMeta = [];
if (!empty($applicantIds)) {
  $placeholders = implode(',', array_fill(0, count($applicantIds), '?'));
  $types = str_repeat('s', count($applicantIds));
  $sqlRatings = "SELECT u.unique_id, u.username FROM users u WHERE u.username IN ($placeholders)";
  $stmtUsers = $conn->prepare($sqlRatings);
  if ($stmtUsers) {
    $stmtUsers->bind_param($types, ...$applicantIds);
    $stmtUsers->execute();
    $res = $stmtUsers->get_result();
    while ($row = $res->fetch_assoc()) {
      $userIdMap[$row['username']] = (int)$row['unique_id'];
    }
    $stmtUsers->close();
    if (!empty($userIdMap)) {
      $ratingMeta = get_rating_meta_bulk($conn, array_values($userIdMap));
    }
  }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Manage Applications - BandMate</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <style>
    :root{ --primary:#30DFAB; --border:#e6eef0; --text:#173136; --muted:#5b7a84; }
    body{ margin:0; font-family:'Poppins',sans-serif; color:var(--text); background:#f7fbfc; }
    .container{ max-width:1100px; margin:20px auto; padding:0 16px; }
    .card{ background:#fff; border:1px solid var(--border); border-radius:14px; padding:14px; margin-bottom:14px; display:flex; align-items:center; gap:12px; }
    .card img{ width:56px; height:56px; border-radius:50%; object-fit:cover; }
    .meta{ font-size:12px; color:var(--muted); }
    .btn{ border:none; padding:8px 12px; border-radius:8px; font-weight:600; cursor:pointer; transition: filter .15s ease; }
    .btn:disabled{ opacity:.6; cursor:not-allowed; }
    .accept{ background:#6c757d; color:#fff; }
    .accept:hover{ filter: brightness(0.95); }
    .decline{ background:#f3e6e6; color:#842029; border:1px solid #f5c2c7; }
    .decline:hover{ filter: brightness(0.97); }
    .badge{ padding:4px 10px; border-radius:999px; font-size:12px; display:inline-flex; align-items:center; width:fit-content; }
    .pending{ background:#fff7e6; color:#b35a00; border:1px solid #ffd699; }
    .accepted{ background:#e8fff6; color:#0f5132; border:1px solid #b7f0da; }
    .declined{ background:#ffe8e8; color:#842029; border:1px solid #f5c2c7; }
    .rating-badge { padding:2px 8px; border-radius:999px; font-size:11px; font-weight:600; text-transform:uppercase; }
    .rating-badge--newbie { background:#e2e8f0; color:#475569; }
    .rating-badge--beginner { background:#fee2e2; color:#b91c1c; }
    .rating-badge--intermediate { background:#fef3c7; color:#b45309; }
    .rating-badge--advanced { background:#dcfce7; color:#15803d; }
    .rating-badge--professional { background:#dbeafe; color:#1d4ed8; }
  </style>
</head>
<body>
<?php include_once 'component/navs.php'; ?>
<div class="container">
  <h1><i class="fa-solid fa-inbox"></i> Applications to Your Posts</h1>
  <?php if (empty($apps)): ?>
    <div style="color:#5b7a84">No applications yet.</div>
  <?php else: ?>
    <?php foreach ($apps as $a): ?>
      <div class="card">
        <a href="userprofile.php?username=<?php echo urlencode($a['applicant_username']); ?>" style="text-decoration:none; color:inherit;">
          <img src="<?php echo htmlspecialchars($a['profile_picture'] ?: 'images/default.jpg'); ?>" alt="">
        </a>
        <?php
          $badgeMeta = ['label' => 'Newbie', 'class' => 'rating-badge rating-badge--newbie'];
          if (!empty($a['applicant_username']) && !empty($userIdMap[$a['applicant_username']])) {
            $uid = (int)$userIdMap[$a['applicant_username']];
            if (isset($ratingMeta[$uid])) {
              $badgeMeta = get_rating_badge_meta($ratingMeta[$uid]['weighted'], $ratingMeta[$uid]['count']);
            }
          }
        ?>
        <div style="flex:1;">
          <div style="font-weight:600; display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
            <a href="userprofile.php?username=<?php echo urlencode($a['applicant_username']); ?>" style="text-decoration:none; color:inherit;">@<?php echo htmlspecialchars($a['applicant_username']); ?></a>
            <span class="<?php echo $badgeMeta['class']; ?>"><?php echo $badgeMeta['label']; ?></span>
            <span>applied to Post #<?php echo (int)$a['post_id']; ?> (<?php echo htmlspecialchars($a['instrument']?:'Band'); ?>)</span>
          </div>
          <div class="meta">Submitted <?php echo date('M d, Y g:i a', strtotime($a['created_at'])); ?></div>
          <div style="margin-top:6px; font-size:13px; line-height:1.5;">
            <?php if (!empty($a['desired_role'])): ?><div><strong>Role:</strong> <?php echo htmlspecialchars($a['desired_role']); ?></div><?php endif; ?>
            <?php if (!empty($a['experience_level'])): ?><div><strong>Experience:</strong> <?php echo htmlspecialchars($a['experience_level']); ?></div><?php endif; ?>
            <?php if (!empty($a['availability'])): ?><div><strong>Availability:</strong> <?php echo htmlspecialchars($a['availability']); ?></div><?php endif; ?>
            <?php if ($a['years_experience'] !== null): ?>
              <?php $total = (int)$a['years_experience']; $yy = intdiv($total, 12); $mm = $total % 12; ?>
              <div><strong>Experience time:</strong> <?php echo ($yy>0? $yy.' yr'.($yy>1?'s':'') : '0 yr'); ?><?php echo ($mm>0? ' '.$mm.' mo'.($mm>1?'s':'') : ''); ?></div>
            <?php endif; ?>
            <?php if (!empty($a['note'])): ?><div><strong>Note:</strong> <?php echo nl2br(htmlspecialchars($a['note'])); ?></div><?php endif; ?>
          </div>
          <div class="badge <?php echo $a['status']; ?>" style="margin-top:6px; text-transform:capitalize;"><?php echo $a['status']; ?></div>
        </div>
        <form method="post" action="admin_group_app_action.php" style="display:flex; gap:8px;">
          <input type="hidden" name="id" value="<?php echo (int)$a['id']; ?>">
          <button class="btn accept" name="action" value="accept" <?php echo $a['status']==='accepted'?'disabled':''; ?>>Accept</button>
          <button class="btn decline" name="action" value="decline" <?php echo $a['status']==='declined'?'disabled':''; ?>>Decline</button>
        </form>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
</div>
<script>
  // SweetAlert2 helpers
  const toast = Swal.mixin({ toast:true, position:'top-end', showConfirmButton:false, timer:2000, timerProgressBar:true });
  const showToast = (icon, title) => toast.fire({ icon, title });
  const swalConfirm = async ({ title, text, confirmText = 'Yes', confirmButtonColor = '#6c757d' }) => {
    return Swal.fire({
      title,
      text,
      icon: 'question',
      showCancelButton: true,
      confirmButtonText: confirmText,
      cancelButtonText: 'Cancel',
      reverseButtons: true,
      focusCancel: true,
      confirmButtonColor,
      cancelButtonColor: '#e0e0e0',
      color: '#173136',
    });
  };

  // Intercept Accept/Decline buttons
  document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('form[action="admin_group_app_action.php"] .accept').forEach(btn => {
      if (btn.disabled) return;
      btn.addEventListener('click', async (e) => {
        e.preventDefault();
        const res = await swalConfirm({ title: 'Accept this application?', text: 'The user will be added to your band.', confirmText: 'Accept' });
        if (res.isConfirmed) {
          const form = btn.closest('form');
          if (form.requestSubmit) {
            form.requestSubmit(btn);
          } else {
            // Fallback: add hidden action mirroring the button value
            const hidden = document.createElement('input');
            hidden.type = 'hidden'; hidden.name = 'action'; hidden.value = btn.value || 'accept';
            form.appendChild(hidden);
            form.submit();
          }
        }
      });
    });
    document.querySelectorAll('form[action="admin_group_app_action.php"] .decline').forEach(btn => {
      if (btn.disabled) return;
      btn.addEventListener('click', async (e) => {
        e.preventDefault();
        const res = await swalConfirm({ title: 'Decline this application?', text: 'This action cannot be undone.', confirmText: 'Decline', confirmButtonColor: '#e57373' });
        if (res.isConfirmed) {
          const form = btn.closest('form');
          if (form.requestSubmit) {
            form.requestSubmit(btn);
          } else {
            const hidden = document.createElement('input');
            hidden.type = 'hidden'; hidden.name = 'action'; hidden.value = btn.value || 'decline';
            form.appendChild(hidden);
            form.submit();
          }
        }
      });
    });
  });
</script>
</body>
</html>
