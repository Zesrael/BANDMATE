<?php
session_start();
require_once 'connectdb.php';
if (!isset($_SESSION['username'])) { header('Location: login.php'); exit(); }
$username = $_SESSION['username'];

// Ensure tables
$conn->query("CREATE TABLE IF NOT EXISTS group_applications (
  id INT AUTO_INCREMENT PRIMARY KEY,
  post_id INT NOT NULL,
  applicant_username VARCHAR(255) NOT NULL,
  status ENUM('pending','accepted','declined') NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_app (post_id, applicant_username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$conn->query("CREATE TABLE IF NOT EXISTS groups_master (
  id INT AUTO_INCREMENT PRIMARY KEY,
  owner_username VARCHAR(255) NOT NULL,
  name VARCHAR(200) NOT NULL,
  description TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
// Ensure we don't have a UNIQUE index on owner_username anymore; drop only UNIQUE indexes if they exist
$idxRes = $conn->query("SELECT INDEX_NAME FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME='groups_master' AND COLUMN_NAME='owner_username' AND NON_UNIQUE = 0");
if ($idxRes && $idxRes->num_rows > 0) {
  while ($r = $idxRes->fetch_assoc()) {
    $iname = $r['INDEX_NAME'];
    if ($iname && $iname !== 'PRIMARY') { @$conn->query("ALTER TABLE groups_master DROP INDEX `".$conn->real_escape_string($iname)."`"); }
  }
}
// Ensure a non-unique index exists for performance (avoid duplicate key errors)
$hasIdx = false;
if ($r = $conn->query("SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME='groups_master' AND INDEX_NAME='idx_owner' LIMIT 1")) {
  $hasIdx = $r->num_rows > 0; $r->close();
}
if (!$hasIdx) {
  $conn->query("ALTER TABLE groups_master ADD INDEX idx_owner (owner_username)");
}
$conn->query("CREATE TABLE IF NOT EXISTS group_members (
  id INT AUTO_INCREMENT PRIMARY KEY,
  post_id INT NOT NULL,
  member_username VARCHAR(255) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_mem (post_id, member_username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Fetch my applications
$conn->query("INSERT IGNORE INTO group_members (post_id, member_username)
              SELECT ga.post_id, ga.applicant_username
                FROM group_applications ga
               WHERE ga.status='accepted'");
$apps = [];
$stmt = $conn->prepare("SELECT ga.id, ga.post_id, ga.status, ga.created_at,
       p.content, p.instrument, p.image, u.firstname, u.lastname
  FROM group_applications ga
  JOIN posts p ON p.id = ga.post_id
  JOIN users u ON u.username = p.username
 WHERE ga.applicant_username = ? AND ga.status = 'pending'
 ORDER BY ga.created_at DESC");
if ($stmt) {
  $stmt->bind_param('s', $username);
  $stmt->execute();
  $stmt->bind_result($ga_id, $ga_post_id, $ga_status, $ga_created,
                     $p_content, $p_instrument, $p_image, $u_first, $u_last);
  while ($stmt->fetch()) {
    $apps[] = [
      'id' => $ga_id,
      'post_id' => $ga_post_id,
      'status' => $ga_status,
      'created_at' => $ga_created,
      'content' => $p_content,
      'instrument' => $p_instrument,
      'image' => $p_image,
      'firstname' => $u_first,
      'lastname' => $u_last,
    ];
  }
  $stmt->close();
}

// Fetch my groups strictly by membership (do not treat owning posts as auto-membership)
$memberships = [];
$stmt = $conn->prepare("SELECT p.id AS post_id,
       gm.created_at AS joined_at,
       p.content, p.instrument, p.image,
       owner.username AS owner_username, owner.firstname, owner.lastname
  FROM group_members gm
  JOIN posts p ON gm.post_id = p.id
  JOIN users owner ON owner.username = p.username
 WHERE gm.member_username = ?
 ORDER BY gm.created_at DESC");
if ($stmt) {
  $stmt->bind_param('s', $username);
  $stmt->execute();
  $stmt->bind_result($gm_post_id, $gm_joined, $p_content2, $p_instrument2, $p_image2, $o_username, $o_first, $o_last);
  while ($stmt->fetch()) {
    $memberships[] = [
      'post_id' => $gm_post_id,
      'created_at' => $gm_joined,
      'content' => $p_content2,
      'instrument' => $p_instrument2,
      'image' => $p_image2,
      'owner_username' => $o_username,
      'owner_firstname' => $o_first,
      'owner_lastname' => $o_last,
    ];
  }
  $stmt->close();
}

// Also include groups where I have been accepted but not yet inserted into group_members
$accepted = [];
$stmt = $conn->prepare("SELECT p.id AS post_id, ga.created_at AS joined_at,
       p.content, p.instrument, p.image,
       owner.username AS owner_username, owner.firstname, owner.lastname
  FROM group_applications ga
  JOIN posts p ON p.id = ga.post_id
  JOIN users owner ON owner.username = p.username
 WHERE ga.applicant_username = ? AND ga.status = 'accepted'");
if ($stmt) {
  $stmt->bind_param('s', $username);
  $stmt->execute();
  $stmt->bind_result($ap_post_id, $ap_joined, $ap_content, $ap_instr, $ap_image, $ap_owner_user, $ap_owner_first, $ap_owner_last);
  while ($stmt->fetch()) {
    $accepted[] = [
      'post_id' => $ap_post_id,
      'created_at' => $ap_joined,
      'content' => $ap_content,
      'instrument' => $ap_instr,
      'image' => $ap_image,
      'owner_username' => $ap_owner_user,
      'owner_firstname' => $ap_owner_first,
      'owner_lastname' => $ap_owner_last,
    ];
  }
  $stmt->close();
}

// Merge and de-duplicate by post_id
$byPost = [];
foreach ($memberships as $m) { $byPost[$m['post_id']] = $m; }
foreach ($accepted as $m) { $byPost[$m['post_id']] = $m; }
$memberships = array_values($byPost);

?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Bands - BandMate</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <style>
    :root{ --primary-color:#6c757d; --secondary-color:#2A9D8F; --text:#173136; --muted:#5b7a84; --border:#e6eef0; }
    *{ box-sizing:border-box; }
    body{ margin:0; font-family:'Poppins',sans-serif; color:var(--text); background:#f7fbfc; }
    .container{ max-width:1100px; margin:20px auto; padding:0 16px; }
    h1{ margin:8px 0 16px; }
    .section{ background:#fff; border:1px solid var(--border); border-radius:16px; padding:16px; margin-bottom:16px; }
    .row{ display:grid; grid-template-columns: 1fr 1fr; gap:16px; }
    .card{ border:1px solid var(--border); border-radius:12px; padding:12px; display:flex; gap:12px; align-items:center; max-width:100%; overflow:hidden; }
    .card img{ width:64px; height:64px; border-radius:8px; object-fit:cover; background:#eef3f3; }
    .meta{ font-size:13px; color:var(--muted); }
    .badge{ display:inline-block; padding:4px 8px; border-radius:999px; font-size:12px; font-weight:600; }
    .badge.pending{ background:#fff7e6; color:#b35a00; border:1px solid #ffd699; }
    .badge.accepted{ background:#e8fff6; color:#0f5132; border:1px solid #b7f0da; }
    .badge.declined{ background:#ffe8e8; color:#842029; border:1px solid #f5c2c7; }
    .empty{ text-align:center; color:var(--muted); padding:24px; }
    @media(max-width:900px){ .row{ grid-template-columns:1fr; } }

    /* Unified Buttons */
    .btn{ display:inline-flex; align-items:center; gap:8px; padding:8px 14px; border:none; border-radius:8px; font-weight:600; cursor:pointer; text-decoration:none; width:auto; }
    .btn-primary{ background:var(--primary-color); color:#fff; }
    .btn-primary:hover{ filter:brightness(0.95); }
    .btn-muted{ background:#eef3f3; color:var(--text); }
    .btn-muted:hover{ filter:brightness(0.97); }
    .btn-danger{ background:#ffe8e8; color:#842029; }
    .btn-danger:hover{ filter:brightness(0.97); }
    .btn-sm{ padding:6px 12px; font-size:13px; border-radius:6px; }
    .btn-center{ justify-self:center; }
    /* Ensure SweetAlert2 appears above this page's modal */
    .swal2-container{ z-index: 200000 !important; }
    
    /* Tag Selection Styles */
    .tag-option {
      display: inline-block;
      padding: 8px 16px;
      background: #f3f4f6;
      border: 1px solid var(--border);
      border-radius: 20px;
      cursor: pointer;
      font-size: 14px;
      color: var(--text);
      transition: all 0.2s ease;
      user-select: none;
    }
    .tag-option:hover {
      background: #e5e7eb;
      border-color: var(--primary-color);
    }
    .tag-option.selected {
      background: var(--primary-color);
      color: white;
      border-color: var(--primary-color);
    }
    /* Both genre and instruments use the same grey color when selected */
    .tag-option.selected {
      background: #6b7280;
      color: white;
      border-color: #6b7280;
    }
  </style>
</head>
<body>
<?php include_once 'component/navs.php'; ?>
<div class="container">
  <h1><i class="fa-solid fa-people-group"></i> Bands</h1>

  <?php
  // Ensure all columns exist before selecting them
  @$conn->query("ALTER TABLE groups_master ADD COLUMN IF NOT EXISTS profile_picture VARCHAR(255) NULL DEFAULT 'images/Bands.jpg'");
  @$conn->query("ALTER TABLE groups_master ADD COLUMN IF NOT EXISTS instruments TEXT NULL");
  @$conn->query("ALTER TABLE groups_master ADD COLUMN IF NOT EXISTS genre VARCHAR(255) NULL");
  
  // Fetch ALL groups I own (multiple allowed)
  $ownedGroups = [];
  $stmt = $conn->prepare("SELECT id, name, description, instruments, genre, profile_picture, created_at FROM groups_master WHERE owner_username=? ORDER BY created_at DESC");
  if ($stmt) {
    $stmt->bind_param('s', $username);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
      $ownedGroups[] = $row;
    }
    $stmt->close();
  }
  ?>

  <?php if (!empty($_GET['cg_ok']) || !empty($_GET['cg_err']) || !empty($_GET['cg_updated']) || !empty($_GET['cg_deleted']) || !empty($_GET['left_ok']) || !empty($_GET['kick_ok']) || !empty($_GET['kick_err'])): ?>
    <script>
      document.addEventListener('DOMContentLoaded', ()=>{
        const params = new URLSearchParams(window.location.search);
        if (params.get('cg_ok')) {
          Swal.fire({ icon:'success', title:'Band created', timer:1600, showConfirmButton:false });
        }
        if (params.get('left_ok')) {
          Swal.fire({ icon:'success', title:'Left band', timer:1600, showConfirmButton:false });
        }
        if (params.get('cg_updated')) {
          Swal.fire({ icon:'success', title:'Band updated', timer:1600, showConfirmButton:false });
        }
        if (params.get('cg_deleted')) {
          Swal.fire({ icon:'success', title:'Band deleted', timer:1600, showConfirmButton:false });
        }
        if (params.get('cg_err')) {
          Swal.fire({ icon:'error', title:'Action failed', text: params.get('cg_err') || 'Please try again.' });
        }
        if (params.get('kick_ok')) {
          Swal.fire({ icon:'success', title:'Member removed', timer:1600, showConfirmButton:false });
        }
        if (params.get('kick_err')) {
          Swal.fire({ icon:'error', title:'Failed to remove member', text: params.get('kick_err') || 'Please try again.' });
        }
        // Clean query params after showing
        window.history.replaceState({}, document.title, window.location.pathname);
      });
    </script>
  <?php endif; ?>

  <!-- Navigation Tabs -->
  <div class="tabs-container" style="margin-bottom: 20px;">
    <div class="tabs" style="display: flex; border-bottom: 2px solid #e5e7eb; margin-bottom: 20px;">
      <button class="tab-btn active" data-tab="my-bands" style="padding: 12px 24px; border: none; background: none; cursor: pointer; border-bottom: 3px solid var(--primary-color); color: var(--primary-color); font-weight: 600;">My Bands</button>
      <button class="tab-btn" data-tab="joined-bands" style="padding: 12px 24px; border: none; background: none; cursor: pointer; border-bottom: 3px solid transparent; color: #6b7280;">Bands I Joined</button>
      <button class="tab-btn" data-tab="my-applications" style="padding: 12px 24px; border: none; background: none; cursor: pointer; border-bottom: 3px solid transparent; color: #6b7280;">My Applications</button>
      <button class="tab-btn" data-tab="applications-to-posts" style="padding: 12px 24px; border: none; background: none; cursor: pointer; border-bottom: 3px solid transparent; color: #6b7280;">Applications To My Posts</button>
    </div>
  </div>

  <!-- My Bands Tab Content -->
  <div class="tab-content" id="my-bands-content">
    <div class="section">
      <div style="display:flex; justify-content:space-between; align-items:center; gap:12px;">
        <h3 style="margin:0; font-size:30px; display:flex; align-items:center; gap:12px;">
          <i class="fa-solid fa-people-group" style="color:var(--primary-color);"></i>
          My Bands
        </h3>
        <button class="btn btn-primary btn-sm" id="toggleCreateBand" type="button"><i class="fa-solid fa-plus"></i> Create Band</button>
      </div>

      <div id="create-band-form" style="display:none; margin-top:16px;">
        <form method="post" action="create_group.php" enctype="multipart/form-data" style="display:flex; flex-wrap:wrap; gap:20px; align-items:flex-start;">
          <div style="flex:1; min-width:260px; display:grid; gap:10px;">
            <input type="text" name="name" placeholder="Band name" required style="padding:10px;border:1px solid var(--border);border-radius:8px;">
            <textarea name="description" rows="3" placeholder="Description (optional)" style="padding:10px;border:1px solid var(--border);border-radius:8px;"></textarea>
            <div style="display:flex; flex-direction:column; gap:6px;">
              <label style="font-size:14px; color:var(--muted);">Band Profile Picture (optional)</label>
              <input type="file" name="profile_picture" accept="image/*" style="padding:8px;border:1px solid var(--border);border-radius:8px;">
            </div>
            <button class="btn btn-primary btn-sm" style="justify-self:start;">Create Band</button>
          </div>

          <div style="flex:1; min-width:260px; display:grid; gap:16px;">
            <!-- Genre Selection -->
            <div>
              <label style="font-size:14px; color:var(--muted); margin-bottom:8px; display:block;">Genre</label>
              <div class="tag-selection" data-field="genre" style="display:flex; flex-wrap:wrap; gap:8px; margin-bottom:10px;">
                <span class="tag-option" data-value="Rock">Rock</span>
                <span class="tag-option" data-value="Pop">Pop</span>
                <span class="tag-option" data-value="Jazz">Jazz</span>
                <span class="tag-option" data-value="Blues">Blues</span>
                <span class="tag-option" data-value="R&B">R&B</span>
                <span class="tag-option" data-value="Heavy Metal">Heavy Metal</span>
                <span class="tag-option" data-value="Alternative Rock">Alternative Rock</span>
                <span class="tag-option" data-value="Disco">Disco</span>
                <span class="tag-option" data-value="Classical Music">Classical Music</span>
                <span class="tag-option" data-value="Progressive Rock">Progressive Rock</span>
                <span class="tag-option" data-value="Indie Rock">Indie Rock</span>
                <span class="tag-option" data-value="Other">Other</span>
              </div>
              <input type="hidden" name="genre" id="genre-input">
              <input type="text" id="genre-other-input" placeholder="Please specify genre..." style="display:none; padding:10px; border:1px solid var(--border); border-radius:8px; margin-top:8px; width:100%;">
            </div>

            <!-- Instruments Selection -->
            <div>
              <label style="font-size:14px; color:var(--muted); margin-bottom:8px; display:block;">Instruments</label>
              <div class="tag-selection" data-field="instruments" style="display:flex; flex-wrap:wrap; gap:8px; margin-bottom:10px;">
                <span class="tag-option" data-value="Drums">Drums</span>
                <span class="tag-option" data-value="Violin">Violin</span>
                <span class="tag-option" data-value="Keyboard">Keyboard</span>
                <span class="tag-option" data-value="Electric Guitar">Electric Guitar</span>
                <span class="tag-option" data-value="Acoustic Guitar">Acoustic Guitar</span>
                <span class="tag-option" data-value="Bass Guitar">Bass Guitar</span>
                <span class="tag-option" data-value="Saxophone">Saxophone</span>
                <span class="tag-option" data-value="Other">Other</span>
              </div>
              <input type="hidden" name="instruments" id="instruments-input">
              <input type="text" id="instruments-other-input" placeholder="Please specify instruments..." style="display:none; padding:10px; border:1px solid var(--border); border-radius:8px; margin-top:8px; width:100%;">
            </div>
          </div>
        </form>
      </div>

      <div id="my-bands-list" style="margin-top:16px;">
      <?php if (!empty($ownedGroups)): ?>
      <div class="row">
        <?php foreach ($ownedGroups as $g): ?>
          <div class="card">
            <?php 
            $bandPicture = !empty($g['profile_picture']) ? $g['profile_picture'] : 'images/Bands.jpg';
            ?>
            <img src="<?php echo htmlspecialchars($bandPicture); ?>" alt="Band Picture" style="width:64px; height:64px; border-radius:8px; object-fit:cover; background:#eef3f3;">
            <div style="flex:1; min-width:0; overflow:hidden;">
              <div style="font-weight:600; display:flex; justify-content:space-between; align-items:center; gap:10px;">
                <span><?php echo htmlspecialchars($g['name']); ?></span>
                <span style="display:flex; gap:8px;">
                  <button class="btn btn-muted btn-sm view-band" type="button" data-owner="<?php echo htmlspecialchars($username); ?>" data-post-id="" data-group-id="<?php echo (int)$g['id']; ?>" data-role="owner"><i class="fa-solid fa-users"></i> View</button>
                  <form method="post" action="update_group.php" style="display:inline;">
                    <input type="hidden" name="id" value="<?php echo (int)$g['id']; ?>">
                    <button class="btn btn-muted btn-sm" type="submit" name="edit" value="1"><i class="fa-solid fa-pen"></i> Edit</button>
                  </form>
                  <button class="btn btn-danger btn-sm" onclick="confirmDeleteGroup(<?php echo (int)$g['id']; ?>)"><i class="fa-solid fa-trash"></i> Delete</button>
                </span>
              </div>
              <div class="meta">Created <?php echo date('M d, Y', strtotime($g['created_at'])); ?></div>
              <div style="margin-top:6px; color:#555; word-wrap:break-word; overflow-wrap:break-word; word-break:break-all; max-width:100%; overflow:hidden;">
                <?php if ($g['description']): ?>
                  <?php 
                    $description = htmlspecialchars($g['description']);
                    $maxLength = 100; // Maximum characters to show
                    if (strlen($description) > $maxLength): 
                      $truncated = substr($description, 0, $maxLength);
                      $remaining = substr($description, $maxLength);
                  ?>
                    <span class="description-text"><?php echo nl2br($truncated); ?></span><span class="description-more" style="display:none;"><?php echo nl2br($remaining); ?></span>
                    <a href="#" class="see-more-link" style="color:#30DFAB; font-size:12px; text-decoration:none;" onclick="toggleDescription(this); return false;">...see more</a>
                  <?php else: ?>
                    <?php echo nl2br($description); ?>
                  <?php endif; ?>
                <?php else: ?>
                  <span style="color:#777;">No description</span>
                <?php endif; ?>
              </div>
              <?php if (!empty($g['instruments'])): ?>
                <div style="margin-top:4px; font-size:13px; color:#666;"><strong>Instruments:</strong> <?php echo htmlspecialchars($g['instruments']); ?></div>
              <?php endif; ?>
              <?php if (!empty($g['genre'])): ?>
                <div style="margin-top:2px; font-size:13px; color:#666;"><strong>Genre:</strong> <?php echo htmlspecialchars($g['genre']); ?></div>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
      <?php else: ?>
        <div class="empty">You don't own any bands yet.</div>
      <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- Bands I Joined Tab Content -->
  <div class="tab-content" id="joined-bands-content" style="display: none;">
    <div class="section">
      <h3>Bands I Joined</h3>
      <div class="empty">This feature will be implemented soon.</div>
    </div>
  </div>

  <!-- My Applications Tab Content -->
  <div class="tab-content" id="my-applications-content" style="display: none;">
    <div class="section">
      <h3>My Applications</h3>
      <div class="empty">This feature will be implemented soon.</div>
    </div>
  </div>

  <!-- Applications To My Posts Tab Content -->
  <div class="tab-content" id="applications-to-posts-content" style="display: none;">
    <?php
  // Applications to my posts (as owner)
  $ownerApps = [];
  $stmt = $conn->prepare("SELECT ga.id, ga.post_id, ga.applicant_username, ga.status, ga.created_at,
                                 ga.desired_role, ga.experience_level, ga.availability, ga.years_experience, ga.note,
                                 u.firstname, u.lastname, u.profile_picture,
                                 p.instrument
                            FROM group_applications ga
                            JOIN posts p ON p.id = ga.post_id
                            JOIN users u ON u.username = ga.applicant_username
                           WHERE p.username = ? AND ga.status = 'pending'
                           ORDER BY ga.created_at DESC");
  if ($stmt) {
    $stmt->bind_param('s', $username);
    $stmt->execute();
    $stmt->bind_result($oa_id, $oa_post_id, $oa_user, $oa_status, $oa_created,
                       $oa_role, $oa_level, $oa_avail, $oa_years, $oa_note,
                       $oa_first, $oa_last, $oa_pic, $oa_instr);
    while ($stmt->fetch()) {
      $ownerApps[] = [
        'id' => $oa_id,
        'post_id' => $oa_post_id,
        'applicant_username' => $oa_user,
        'status' => $oa_status,
        'created_at' => $oa_created,
        'desired_role' => $oa_role,
        'experience_level' => $oa_level,
        'availability' => $oa_avail,
        'years_experience' => $oa_years,
        'note' => $oa_note,
        'firstname' => $oa_first,
        'lastname' => $oa_last,
        'profile_picture' => $oa_pic,
        'instrument' => $oa_instr,
      ];
    }
    $stmt->close();
  }
  ?>

  <?php if (!empty($ownedGroups)): ?>
    <div class="section">
      <h3>Applications To My Posts</h3>
      <?php if (empty($ownerApps)): ?>
        <div class="empty">No one has applied to your posts yet.</div>
      <?php else: ?>
        <div class="row">
          <?php foreach ($ownerApps as $a): ?>
            <div class="card">
              <a href="userprofile.php?username=<?php echo urlencode($a['applicant_username']); ?>" style="text-decoration:none; color:inherit;">
                <img src="<?php echo htmlspecialchars($a['profile_picture'] ?: 'images/default.jpg'); ?>" alt="">
              </a>
              <div style="flex:1;">
                <div style="font-weight:600;">
                  <?php 
                    $full = trim(($a['firstname']?:'').' '.($a['lastname']?:''));
                    $display = $full !== '' ? $full : ('@'.$a['applicant_username']);
                  ?>
                  <a href="userprofile.php?username=<?php echo urlencode($a['applicant_username']); ?>" style="text-decoration:none; color:inherit;">
                    <?php echo htmlspecialchars($display); ?>
                  </a>
                </div>
                <div class="meta">Submitted <?php echo date('M d, Y', strtotime($a['created_at'])); ?></div>
                <div class="badge <?php echo $a['status']; ?>"><?php echo ucfirst($a['status']); ?></div>
                <div style="margin-top:8px; font-size:13px; line-height:1.5;">
                  <?php if (!empty($a['desired_role'])): ?><div><strong>Role:</strong> <?php echo htmlspecialchars($a['desired_role']); ?></div><?php endif; ?>
                  <?php if (!empty($a['experience_level'])): ?><div><strong>Experience:</strong> <?php echo htmlspecialchars($a['experience_level']); ?></div><?php endif; ?>
                  <?php if (!empty($a['availability'])): ?><div><strong>Availability:</strong> <?php echo htmlspecialchars($a['availability']); ?></div><?php endif; ?>
                  <?php if ($a['years_experience'] !== null): ?>
                    <?php $total = (int)$a['years_experience']; $yy = intdiv($total, 12); $mm = $total % 12; ?>
                    <div><strong>Experience time:</strong> <?php echo ($yy>0? $yy.' yr'.($yy>1?'s':'') : '0 yr'); ?><?php echo ($mm>0? ' '.$mm.' mo'.($mm>1?'s':'') : ''); ?></div>
                  <?php endif; ?>
                  <?php if (!empty($a['note'])): ?><div><strong>Note:</strong> <?php echo nl2br(htmlspecialchars($a['note'])); ?></div><?php endif; ?>
                </div>
              </div>
              <a class="btn btn-muted" href="admin_group_applications.php">Manage</a>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  <?php endif; ?>
    </div>
  </div>

<script>
// SweetAlert2 helpers (consistent with dashboard)
const swalConfirm = async ({
  title = 'Are you sure?',
  text = 'This action cannot be undone.',
  confirmText = 'Yes',
  cancelText = 'Cancel',
  icon = 'warning',
  confirmButtonColor = '#30DFAB',
} = {}) => {
  return Swal.fire({
    title,
    text,
    icon,
    showCancelButton: true,
    confirmButtonText: confirmText,
    cancelButtonText: cancelText,
    reverseButtons: true,
    focusCancel: true,
    confirmButtonColor,
    cancelButtonColor: '#e0e0e0',
    color: '#173136',
  });
};

const toast = Swal.mixin({ toast:true, position:'top-end', showConfirmButton:false, timer:2000, timerProgressBar:true });
const showToast = (icon, title) => toast.fire({ icon, title });

function toggleEditGroup(force){
  const form = document.getElementById('editGroupForm');
  if (!form) return;
  if (typeof force === 'boolean') form.style.display = force ? 'grid' : 'none';
  else form.style.display = (form.style.display === 'none' || !form.style.display) ? 'grid' : 'none';
}
function confirmDeleteGroup(){
  swalConfirm({ title:'Delete band?', text:'This action cannot be undone.', confirmText:'Delete', confirmButtonColor:'#e57373' })
    .then(res=>{ if(res.isConfirmed){ window.location.href = 'delete_group.php'; }});
}
function confirmLeaveGroup(){
  swalConfirm({ title:'Leave this band?', text:'You will be removed from the band and its group chat.', confirmText:'Leave', confirmButtonColor:'#e57373' })
    .then(res=>{ if(res.isConfirmed){ window.location.href = 'leave_group.php'; }});
}

// Confirm kick member
document.addEventListener('DOMContentLoaded', ()=>{
  document.querySelectorAll('.kick-btn').forEach(btn=>{
    btn.addEventListener('click', async (e)=>{
      e.preventDefault();
      const uname = btn.getAttribute('data-username') || 'this member';
      const res = await swalConfirm({ title: 'Remove member?', text: `You are about to remove ${uname} from the band and group chat.`, confirmText: 'Remove', confirmButtonColor: '#e57373' });
      if (res.isConfirmed) {
        const form = btn.closest('form');
        if (form) form.submit();
      }
    });
  });
  // View band modal
  document.querySelectorAll('.view-band').forEach(btn=>{
    btn.addEventListener('click', async ()=>{
      const owner = btn.getAttribute('data-owner');
      const postId = btn.getAttribute('data-post-id');
      const groupId = btn.getAttribute('data-group-id');
      const role = btn.getAttribute('data-role') || '';
      try{
        const params = new URLSearchParams();
        if (groupId) params.set('group_id', groupId);
        if (!groupId && owner) params.set('owner', owner);
        if (!groupId && postId) params.set('post_id', postId);
        const url = `get_group_overview.php?${params.toString()}`;
        const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
        const data = await res.json();
        if(!data.ok) throw new Error(data.error||'Failed');
        // Attach context for later (used by Leave)
        data._owner = owner;
        data._postId = postId;
        data._groupId = groupId;
        data._role = role;
        openBandModal(data);
        // Mark bands as seen so the navbar badge clears to 0
        try {
          await fetch('mark_bands_seen.php', { method:'POST' });
          // Ask navbar to refresh the Bands badge immediately
          window.dispatchEvent(new Event('refresh-bands-badge'));
        } catch(_) {}
      }catch(e){ alert('Failed to load band: '+ e.message); }
    });
  });
  // Close modal when clicking on the backdrop (outside the dialog)
  const bm = document.getElementById('bandJoinedModal');
  if (bm) {
    bm.addEventListener('click', (e)=>{ if (e.target === bm) closeBandModal(); });
  }
});

function openBandModal(payload){
  const m = document.getElementById('bandJoinedModal');
  if(!m) return;
  const g = payload.group||{};
  m.querySelector('#bm_title').textContent = g.name || ('Band of @'+(g.owner||''));
  const pic = m.querySelector('#bm_picture');
  if (pic) pic.src = g.profile_picture || 'images/Bands.jpg';
  const desc = m.querySelector('#bm_description');
  if (desc) {
    desc.textContent = g.description ? g.description : 'No description provided.';
  }
  const meta = m.querySelector('#bm_meta');
  if (meta) {
    const chips = [];
    if (g.instruments) chips.push(`<span style="background:#eef3f3; padding:4px 10px; border-radius:999px;">Instruments: ${escapeHtml(g.instruments)}</span>`);
    if (g.genre) chips.push(`<span style="background:#eef3f3; padding:4px 10px; border-radius:999px;">Genre: ${escapeHtml(g.genre)}</span>`);
    meta.innerHTML = chips.join('');
  }
  const list = m.querySelector('#bm_members');
  list.innerHTML = '';
  const arr = payload.members||[];
  if(!arr.length){ list.innerHTML = '<div class="empty">No members yet.</div>'; }
  else{
    arr.forEach(mem=>{
      const nm = (mem.firstname||'')+' '+(mem.lastname||'');
      const display = nm.trim()!=='' ? nm : ('@'+(mem.username||''));
      const item = document.createElement('div');
      item.className = 'card';
      item.style = 'align-items:center; gap:12px;';
      item.innerHTML = `<img src="${mem.profile_picture||'images/default.jpg'}" style="width:40px;height:40px;border-radius:50%;object-fit:cover;">`+
                       `<div style="flex:1;min-width:0;"><div style="font-weight:600; display:flex; align-items:center; gap:6px;">${escapeHtml(display)}${mem.is_owner ? '<span style="font-size:11px; background:#e8fff6; color:#0f5132; padding:2px 6px; border-radius:999px;">Leader</span>' : ''}</div><div class="meta">@${escapeHtml(mem.username||'')}</div></div>`;
      list.appendChild(item);
    });
  }
  const leaveBtn = m.querySelector('#bm_leave');
  if (leaveBtn) {
    const viewerIsOwner = payload.viewer_is_owner === true || (payload._role === 'owner');
    leaveBtn.style.display = viewerIsOwner ? 'none' : (payload.joined_by_me ? 'inline-flex' : 'none');
    leaveBtn.onclick = async ()=>{
      const res = await swalConfirm({ title:'Leave this band?', text:'You will be removed from this band and its group chat.', confirmText:'Leave', confirmButtonColor:'#e57373' });
      if(!res.isConfirmed) return;
      try{
        const form = new URLSearchParams();
        const owner = (payload._owner || g.owner || '');
        const postId = (payload._postId || '');
        if (owner) form.set('owner', owner);
        if (postId) form.set('post_id', String(postId));
        const r = await fetch('leave_member.php', { method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body: form.toString() });
        const out = await r.json().catch(()=>({ok:false}));
        if(out && out.ok){
          // Optimistically remove the card from Bands I Joined without full reload
          const selector = postId ? `.view-band[data-owner="${CSS.escape(owner)}"][data-post-id="${CSS.escape(String(postId))}"]` : `.view-band[data-group-id="${CSS.escape(String(g.id||''))}"]`;
          const btn = document.querySelector(selector);
          if (btn) {
            const card = btn.closest('.card');
            if (card && card.parentElement) card.parentElement.removeChild(card);
          }
          m.style.display='none';
        }
        else{ Swal.fire({icon:'error', title:'Failed to leave', text:'Please try again.'}); }
      }catch(err){ Swal.fire({icon:'error', title:'Network error', text: err.message}); }
    };
  }
  m.style.display = 'flex';
}

function closeBandModal(){
  const m = document.getElementById('bandJoinedModal');
  if (m) m.style.display='none';
}

function escapeHtml(s){
  return String(s||'').replace(/[&<>"']/g, (c)=>({"&":"&amp;","<":"&lt;",">":"&gt;","\"":"&quot;","'":"&#39;"}[c]));
}
</script>

<!-- Band Details Modal -->
<div id="bandJoinedModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,.45); z-index:10050; align-items:center; justify-content:center;">
  <div style="background:#fff; width:min(760px, 92vw); border-radius:12px; overflow:hidden; box-shadow:0 16px 40px rgba(0,0,0,.2);">
    <div style="display:flex; align-items:center; justify-content:space-between; padding:14px 16px; border-bottom:1px solid #eef3f3;">
      <h3 id="bm_title" style="margin:0; font-size:18px;">Band</h3>
      <div style="display:flex; gap:8px;">
        <button id="bm_leave" class="btn btn-danger btn-sm" title="Leave this band" style="display:none;">Leave</button>
        <button class="btn btn-muted btn-sm" onclick="closeBandModal()">Close</button>
      </div>
    </div>
    <div style="padding:16px; max-height:70vh; overflow:auto; display:flex; flex-direction:column; gap:18px;">
      <div id="bm_overview" style="display:flex; gap:16px; align-items:center;">
        <img id="bm_picture" src="images/Bands.jpg" alt="Band" style="width:72px; height:72px; border-radius:12px; object-fit:cover; background:#eef3f3;">
        <div style="flex:1; min-width:0;">
          <div id="bm_description" style="color:#4b5d63; font-size:14px; margin-bottom:8px;"></div>
          <div id="bm_meta" style="display:flex; flex-wrap:wrap; gap:10px; font-size:13px; color:#5b7a84;"></div>
        </div>
      </div>
      <div>
        <h4 style="margin:0 0 10px; font-size:16px;">Members</h4>
        <div id="bm_members" style="display:flex; flex-direction:column; gap:10px;"></div>
      </div>
    </div>
  </div>
</div>

<script>
// Tag Selection Functionality
document.addEventListener('DOMContentLoaded', function() {
  const tagSelections = document.querySelectorAll('.tag-selection');
  const toggleCreateBtn = document.getElementById('toggleCreateBand');
  const createBandForm = document.getElementById('create-band-form');
  const myBandsList = document.getElementById('my-bands-list');

  if (toggleCreateBtn && createBandForm && myBandsList) {
    toggleCreateBtn.addEventListener('click', function() {
      const isVisible = createBandForm.style.display === 'block';
      createBandForm.style.display = isVisible ? 'none' : 'block';
      myBandsList.style.display = isVisible ? 'block' : 'none';
      this.innerHTML = isVisible
        ? '<i class="fa-solid fa-plus"></i> Create Band'
        : '<i class="fa-solid fa-xmark"></i> Cancel';
    });
  }

  tagSelections.forEach(selection => {
    const field = selection.getAttribute('data-field');
    const hiddenInput = document.getElementById(field + '-input');
    const otherInput = document.getElementById(field + '-other-input');
    const tags = selection.querySelectorAll('.tag-option');
    
    // Handle other input changes
    if (otherInput) {
      otherInput.addEventListener('input', function() {
        if (field === 'genre') {
          // For genre, combine other input with selected tags
          const selectedTags = selection.querySelectorAll('.tag-option.selected:not([data-value="Other"])');
          const tagValues = Array.from(selectedTags).map(t => t.getAttribute('data-value'));
          if (this.value.trim()) {
            tagValues.push(this.value.trim());
          }
          hiddenInput.value = tagValues.join(', ');
        } else if (field === 'instruments') {
          // For instruments, combine other input with selected tags
          const selectedTags = selection.querySelectorAll('.tag-option.selected:not([data-value="Other"])');
          const tagValues = Array.from(selectedTags).map(t => t.getAttribute('data-value'));
          if (this.value.trim()) {
            tagValues.push(this.value.trim());
          }
          hiddenInput.value = tagValues.join(', ');
        }
      });
    }
    
    tags.forEach(tag => {
      tag.addEventListener('click', function() {
        const value = this.getAttribute('data-value');
        
        if (field === 'genre') {
          // Multiple selection for genre (same as instruments)
          this.classList.toggle('selected');
          
          // Show/hide other input based on Other selection
          const otherSelected = selection.querySelector('.tag-option[data-value="Other"].selected');
          if (otherSelected) {
            otherInput.style.display = 'block';
          } else {
            otherInput.style.display = 'none';
            otherInput.value = '';
          }
          
          // Update hidden input
          const selectedTags = selection.querySelectorAll('.tag-option.selected:not([data-value="Other"])');
          const tagValues = Array.from(selectedTags).map(t => t.getAttribute('data-value'));
          if (otherInput.value.trim()) {
            tagValues.push(otherInput.value.trim());
          }
          hiddenInput.value = tagValues.join(', ');
        } else if (field === 'instruments') {
          // Multiple selection for instruments
          this.classList.toggle('selected');
          
          // Show/hide other input based on Other selection
          const otherSelected = selection.querySelector('.tag-option[data-value="Other"].selected');
          if (otherSelected) {
            otherInput.style.display = 'block';
          } else {
            otherInput.style.display = 'none';
            otherInput.value = '';
          }
          
          // Update hidden input
          const selectedTags = selection.querySelectorAll('.tag-option.selected:not([data-value="Other"])');
          const tagValues = Array.from(selectedTags).map(t => t.getAttribute('data-value'));
          if (otherInput.value.trim()) {
            tagValues.push(otherInput.value.trim());
          }
          hiddenInput.value = tagValues.join(', ');
        }
      });
    });
  });
});

// Tab functionality
document.addEventListener('DOMContentLoaded', function() {
  const tabButtons = document.querySelectorAll('.tab-btn');
  const tabContents = document.querySelectorAll('.tab-content');
  
  tabButtons.forEach(button => {
    button.addEventListener('click', function() {
      const targetTab = this.getAttribute('data-tab');
      
      // Remove active class from all buttons
      tabButtons.forEach(btn => {
        btn.classList.remove('active');
        btn.style.borderBottomColor = 'transparent';
        btn.style.color = '#6b7280';
        btn.style.fontWeight = 'normal';
      });
      
      // Add active class to clicked button
      this.classList.add('active');
      this.style.borderBottomColor = 'var(--primary-color)';
      this.style.color = 'var(--primary-color)';
      this.style.fontWeight = '600';
      
      // Hide all tab contents
      tabContents.forEach(content => {
        content.style.display = 'none';
      });
      
      // Show target tab content
      const targetContent = document.getElementById(targetTab + '-content');
      if (targetContent) {
        targetContent.style.display = 'block';
      }
    });
  });
});

// Toggle description function
function toggleDescription(link) {
  const descriptionMore = link.previousElementSibling;
  const isExpanded = descriptionMore.style.display !== 'none';
  
  if (isExpanded) {
    descriptionMore.style.display = 'none';
    link.textContent = '...see more';
  } else {
    descriptionMore.style.display = 'inline';
    link.textContent = 'see less';
  }
}
</script>
</body>
</html>
