<?php
session_start();
require_once 'connectdb.php';
if (!isset($_SESSION['username'])) { header('Location: login.php'); exit(); }

$groupId = isset($_GET['group_id']) ? (int)$_GET['group_id'] : 0;
if ($groupId <= 0) { header('Location: search.php'); exit(); }

// Ensure required tables (safety)
$conn->query("CREATE TABLE IF NOT EXISTS groups_master (
  id INT AUTO_INCREMENT PRIMARY KEY,
  owner_username VARCHAR(255) NOT NULL UNIQUE,
  name VARCHAR(200) NOT NULL,
  description TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$conn->query("CREATE TABLE IF NOT EXISTS group_conversations (
  id INT AUTO_INCREMENT PRIMARY KEY,
  group_id INT NOT NULL UNIQUE,
  name VARCHAR(200) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$conn->query("CREATE TABLE IF NOT EXISTS group_conversation_members (
  id INT AUTO_INCREMENT PRIMARY KEY,
  conversation_id INT NOT NULL,
  member_username VARCHAR(255) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_member (conversation_id, member_username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Fetch group details + owner
$group = null;
$stmt = $conn->prepare("SELECT g.id, g.name, COALESCE(g.description,'') AS description, g.owner_username,
                               COALESCE(u.firstname,'') AS firstname, COALESCE(u.lastname,'') AS lastname,
                               u.profile_picture
                          FROM groups_master g
                     LEFT JOIN users u ON u.username = g.owner_username
                         WHERE g.id = ?");
if ($stmt) {
  $stmt->bind_param('i', $groupId);
  $stmt->execute();
  $res = $stmt->get_result();
  $group = $res->fetch_assoc();
  $stmt->close();
}
if (!$group) { http_response_code(404); echo '<!DOCTYPE html><html><body><p>Band not found.</p></body></html>'; exit(); }

// Fetch conversation id for this group
$conversationId = 0;
$gc = $conn->prepare("SELECT id FROM group_conversations WHERE group_id=?");
if ($gc) { $gc->bind_param('i', $groupId); $gc->execute(); $gc->bind_result($conversationId); $gc->fetch(); $gc->close(); }

// Fetch members from conversation members
$members = [];
$ownerUsername = $group['owner_username'];
if ($conversationId > 0) {
  // We'll also fetch the member's role based on their latest accepted application to any post by this band's owner
  $sql = "SELECT m.member_username AS username,
                 COALESCE(u.firstname,'') AS firstname,
                 COALESCE(u.lastname,'') AS lastname,
                 COALESCE(u.profile_picture,'images/default.jpg') AS profile_picture,
                 (
                   SELECT ga.desired_role
                   FROM group_applications ga
                   JOIN posts p ON p.id = ga.post_id
                   WHERE ga.applicant_username = m.member_username
                     AND p.username = ?
                     AND ga.status = 'accepted'
                   ORDER BY ga.created_at DESC
                   LIMIT 1
                 ) AS role
            FROM group_conversation_members m
       LEFT JOIN users u ON u.username = m.member_username
           WHERE m.conversation_id = ?";
  $ms = $conn->prepare($sql);
  if ($ms) {
    $ms->bind_param('si', $ownerUsername, $conversationId);
    $ms->execute();
    $r = $ms->get_result();
    while ($row = $r->fetch_assoc()) { $members[] = $row; }
    $ms->close();
  }
}

// NEW LOGIC: Check if user can apply
$currentUser = $_SESSION['username'];
$isOwner = ($currentUser === $group['owner_username']);
$memberUsernames = array_column($members, 'username');
$isMember = in_array($currentUser, $memberUsernames);

$canApply = false;
$latestPostId = 0;

if (!$isOwner && !$isMember) {
    // Ensure 'status' column exists before querying it.
    $check_col = $conn->query("SHOW COLUMNS FROM `posts` LIKE 'status'");
    if ($check_col && $check_col->num_rows == 0) {
        $conn->query("ALTER TABLE `posts` ADD `status` VARCHAR(50) NOT NULL DEFAULT 'open'");
    }

    // Normalize legacy rows where status might be NULL/empty (treat as open)
    if ($ownerUsername) {
        $clean = $conn->prepare("UPDATE posts SET status='open' WHERE username = ? AND (status IS NULL OR status='')");
        if ($clean) {
            $clean->bind_param('s', $ownerUsername);
            $clean->execute();
            $clean->close();
        }
    }

    // Find the latest OPEN post from the group owner to apply to
    $stmt = $conn->prepare("SELECT id FROM posts WHERE username = ? AND (status = 'open' OR status IS NULL OR status = '') ORDER BY created_at DESC LIMIT 1");
    if ($stmt) {
        $stmt->bind_param('s', $group['owner_username']);
        $stmt->execute();
        $stmt->bind_result($latestPostId);
        if ($stmt->fetch()) {
            $canApply = true;
        }
        $stmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Band Details - <?php echo htmlspecialchars($group['name']); ?></title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700&display=swap">
  <style>
    :root{ --primary-color:#6c757d; --secondary-color:#2A9D8F; --text:#173136; --muted:#5b7a84; --border:#e6eef0; }
    body { font-family: 'Poppins', sans-serif; background:#F5F5F5; color:var(--text); margin:0; }
    .container { max-width: 1000px; margin: 20px auto; padding: 16px; }
    .card { background:#fff; border-radius:12px; box-shadow: 0 4px 12px rgba(0,0,0,.08); padding:24px; }
    .header { display:flex; align-items:center; gap:14px; }
    .avatar { width:64px; height:64px; border-radius:50%; object-fit:cover; }
    .title { font-weight:700; font-size:20px; }
    .muted { color:#6b7b7e; font-size:13px; }
    .section-title { margin-top:20px; font-size:16px; font-weight:600; border-top:1px solid #eee; padding-top:20px; }
    .members { display:flex; flex-direction:column; gap:10px; margin-top:10px; }
    .member { display:flex; gap:12px; align-items:center; padding:10px; border-radius:10px; background:#fafafa; }
    .member img { width:40px; height:40px; border-radius:50%; object-fit:cover; }
    /* Unified Buttons (match groups.php) */
    .btn{ display:inline-flex; align-items:center; gap:8px; padding:8px 14px; border:none; border-radius:8px; font-weight:600; cursor:pointer; text-decoration:none; }
    .btn-primary{ background:var(--primary-color); color:#fff; }
    .btn-primary:hover{ filter:brightness(0.95); }
    .btn-muted{ background:#eef3f3; color:var(--text); }
    .btn-muted:hover{ filter:brightness(0.97); }
    .btn-danger{ background:#ffe8e8; color:#842029; }
    .btn-danger:hover{ filter:brightness(0.97); }
    .modal-container { position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.5); display: flex; align-items: center; justify-content: center; }
    .modal-content { background: #fff; padding: 20px 25px; border-radius: 12px; width: 92%; max-width: 720px; position: relative; box-shadow: 0 5px 15px rgba(0,0,0,.2); }
    .modal-content h2 { margin-top: 0; }
    .close-btn { position: absolute; top: 10px; right: 15px; font-size: 24px; font-weight: bold; cursor: pointer; color: #aaa; }
    .close-btn:hover { color: #333; }
    .form-group { margin-bottom: 15px; }
    .form-group label { display: block; margin-bottom: 6px; font-weight: 600; font-size: 14px; }
    .form-group input, .form-group select, .form-group textarea { width: 100%; padding: 12px; border-radius: 10px; border: 1px solid #ddd; font-family: 'Poppins', sans-serif; font-size: 14px; background:#fff; box-sizing: border-box; min-width: 0; }
    .form-group textarea { resize: vertical; min-height: 110px; }
    .grid { display: grid; grid-template-columns: 1fr; gap: 14px; }
    @media (min-width: 640px) { .grid.two { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    .full { grid-column: 1 / -1; }
  </style>
</head>
<body>
  <?php include_once 'component/navs.php'; ?>
  <div class="container">
    <div class="card">
      <div class="header">
        <img class="avatar" src="<?php echo htmlspecialchars($group['profile_picture'] ?: 'images/default.jpg'); ?>" alt="">
        <div>
          <div class="title"><?php echo htmlspecialchars($group['name']); ?></div>
          <?php 
            $owner = trim(($group['firstname']?:'').' '.($group['lastname']?:''));
            $owner = $owner !== '' ? $owner : ('@'.$group['owner_username']);
          ?>
          <div class="muted">Leader: <?php echo htmlspecialchars($owner); ?></div>
        </div>
        <div style="margin-left: auto;">
          <?php if ($canApply && $latestPostId > 0): ?>
            <button id="applyBtn" class="btn btn-primary btn-sm">Join Group</button>
          <?php endif; ?>
        </div>
      </div>
      <?php if (!empty($group['description'])): ?>
        <div style="margin-top:10px; line-height:1.5; word-wrap:break-word; overflow-wrap:break-word; word-break:break-all; max-width:100%; overflow:hidden;">
          <?php 
            $description = htmlspecialchars($group['description']);
            $maxLength = 200; // Maximum characters to show
            if (strlen($description) > $maxLength): 
              $truncated = substr($description, 0, $maxLength);
              $remaining = substr($description, $maxLength);
          ?>
            <span class="description-text"><?php echo nl2br($truncated); ?></span><span class="description-more" style="display:none;"><?php echo nl2br($remaining); ?></span>
            <a href="#" class="see-more-link" style="color:#30DFAB; font-size:12px; text-decoration:none;" onclick="toggleDescription(this); return false;">...see more</a>
          <?php else: ?>
            <?php echo nl2br($description); ?>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <div class="section-title">Members</div>
      <?php if (empty($members)): ?>
        <div class="muted">No members yet.</div>
      <?php else: ?>
        <div class="members">
          <?php foreach ($members as $m): ?>
            <div class="member">
              <img src="<?php echo htmlspecialchars($m['profile_picture'] ?: 'images/default.jpg'); ?>" alt="">
              <div>
                <?php $nm = trim(($m['firstname']?:'').' '.($m['lastname']?:'')); ?>
                <div style="font-weight:600;"><?php echo htmlspecialchars($nm !== '' ? $nm : ('@'.$m['username'])); ?></div>
                <div class="muted">@<?php echo htmlspecialchars($m['username']); ?><?php if (!empty($m['role'])): ?> • Role: <?php echo htmlspecialchars($m['role']); ?><?php endif; ?></div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <?php if ($canApply && $latestPostId > 0): ?>
  <div id="applyModal" class="modal-container" style="display:none;">
      <div class="modal-content">
          <span class="close-btn">&times;</span>
          <h2>Join <?php echo htmlspecialchars($group['name']); ?></h2>
          <form action="apply_to_group.php" method="POST">
              <input type="hidden" name="post_id" value="<?php echo $latestPostId; ?>">

              <div class="grid two">
                <div class="form-group">
                  <label for="desired_role">Desired role</label>
                  <select name="desired_role" id="desired_role" required>
                    <option value="" disabled selected>Select a role</option>
                    <option value="Vocalist">Vocalist</option>
                    <option value="Guitarist">Guitarist</option>
                    <option value="Bassist">Bassist</option>
                    <option value="Drummer">Drummer</option>
                    <option value="Keyboardist">Keyboardist</option>
                    <option value="Producer">Producer</option>
                    <option value="Songwriter">Songwriter</option>
                    <option value="DJ">DJ</option>
                    <option value="Other">Other</option>
                  </select>
                </div>

                <div class="form-group">
                  <label for="gv_availability_day">Availability day</label>
                  <select id="gv_availability_day">
                      <option value="" disabled selected>Select day</option>
                      <option value="Monday">Monday</option>
                      <option value="Tuesday">Tuesday</option>
                      <option value="Wednesday">Wednesday</option>
                      <option value="Thursday">Thursday</option>
                      <option value="Friday">Friday</option>
                      <option value="Saturday">Saturday</option>
                      <option value="Sunday">Sunday</option>
                  </select>
                </div>
                <div class="form-group">
                  <label for="gv_availability_start">Start time</label>
                  <input type="time" id="gv_availability_start">
                </div>
                <div class="form-group">
                  <label for="gv_availability_end">End time</label>
                  <input type="time" id="gv_availability_end">
                </div>
                <div class="form-group" style="display:flex; align-items:flex-end;">
                  <button type="button" class="btn btn-dark" style="width:100%;" id="gv_addAvailabilitySlot">Add</button>
                </div>
                <div class="form-group full" id="gv_availabilitySummary" style="display:none; margin-top:8px; padding:12px; border:1px solid #dbe4ea; border-radius:10px; background:#f0f4f8;">
                  <div style="font-weight:600; font-size:14px; color:#173136; margin-bottom:8px;">Availability slots</div>
                  <div id="gv_availabilityList" style="display:flex; flex-direction:column; gap:8px;"></div>
                </div>
                <div class="form-group full">
                  <label for="note">Short note</label>
                  <textarea name="note" id="note" rows="4" placeholder="Tell the band a bit about your background and why you're a good fit..."></textarea>
                </div>
                <input type="hidden" name="availability_slots" id="gv_availabilitySlotsInput" value="">
              </div>

              <button type="submit" class="btn btn-primary btn-sm">Submit Application</button>
          </form>
      </div>
  </div>
  <?php endif; ?>

  <script>
  document.addEventListener('DOMContentLoaded', function() {
      const applyBtn = document.getElementById('applyBtn');
      const modal = document.getElementById('applyModal');
      if (!modal) return;
      const closeBtn = modal.querySelector('.close-btn');
      const form = modal.querySelector('form');

      const daySelect = document.getElementById('gv_availability_day');
      const startInput = document.getElementById('gv_availability_start');
      const endInput = document.getElementById('gv_availability_end');
      const addBtn = document.getElementById('gv_addAvailabilitySlot');
      const summaryBox = document.getElementById('gv_availabilitySummary');
      const listBox = document.getElementById('gv_availabilityList');
      const hiddenInput = document.getElementById('gv_availabilitySlotsInput');
      let availabilitySlots = [];

      function formatTime(value){
          if (!value) return '';
          const [hourStr, minute] = value.split(':');
          let hour = parseInt(hourStr, 10);
          const suffix = hour >= 12 ? 'PM' : 'AM';
          hour = hour % 12;
          if (hour === 0) hour = 12;
          return `${hour}:${minute} ${suffix}`;
      }

      function renderSlots(){
          if (!summaryBox || !listBox) return;
          if (!availabilitySlots.length){
              summaryBox.style.display = 'none';
              listBox.innerHTML = '';
              hiddenInput.value = '';
              return;
          }
          summaryBox.style.display = 'block';
          listBox.innerHTML = '';
          availabilitySlots.forEach((slot, index) => {
              const item = document.createElement('div');
              item.style.display = 'flex';
              item.style.justifyContent = 'space-between';
              item.style.alignItems = 'center';
              const label = document.createElement('div');
              label.textContent = `${slot.day} • ${formatTime(slot.start)} - ${formatTime(slot.end)}`;
              const removeBtn = document.createElement('button');
              removeBtn.type = 'button';
              removeBtn.textContent = 'Remove';
              removeBtn.style.background = '#eef1f3';
              removeBtn.style.border = '1px solid #d0d8dc';
              removeBtn.style.borderRadius = '999px';
              removeBtn.style.padding = '4px 12px';
              removeBtn.style.fontSize = '12px';
              removeBtn.style.cursor = 'pointer';
              removeBtn.addEventListener('click', () => {
                  availabilitySlots.splice(index, 1);
                  renderSlots();
              });
              item.appendChild(label);
              item.appendChild(removeBtn);
              listBox.appendChild(item);
          });
          hiddenInput.value = JSON.stringify(availabilitySlots);
      }

      function clearInputs(){
          if (daySelect) daySelect.value = '';
          if (startInput) startInput.value = '';
          if (endInput) endInput.value = '';
      }

      function addSlot(){
          const day = daySelect ? daySelect.value : '';
          const start = startInput ? startInput.value : '';
          const end = endInput ? endInput.value : '';
          if (!day || !start || !end){
              alert('Please select a day and both start/end times.');
              return;
          }
          if (start >= end){
              alert('End time must be later than start time.');
              return;
          }
          availabilitySlots.push({ day, start, end });
          renderSlots();
          clearInputs();
      }

      if (addBtn){
          addBtn.addEventListener('click', addSlot);
      }

      if (form){
          form.addEventListener('submit', function(e){
              if (!availabilitySlots.length){
                  e.preventDefault();
                  alert('Please add at least one availability slot.');
                  return;
              }
              hiddenInput.value = JSON.stringify(availabilitySlots);
          });
      }

      if (applyBtn) {
          applyBtn.addEventListener('click', () => {
              modal.style.display = 'flex';
          });
      }

      if (closeBtn) {
          closeBtn.addEventListener('click', () => {
              modal.style.display = 'none';
          });
      }

      window.addEventListener('click', (event) => {
          if (event.target == modal) {
              modal.style.display = 'none';
          }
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
