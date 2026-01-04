<?php
session_start();
require_once 'connectdb.php';

// Only admins
$isAdmin = isset($_SESSION['role']) && strtolower($_SESSION['role']) === 'admin';
if (!$isAdmin) { header('Location: login.php'); exit(); }

// Ensure verification_status exists (Pending by default)
$__chk = $conn->prepare("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'verification_status'");
$hasVS = false;
if ($__chk) { $__chk->execute(); $__chk->store_result(); $hasVS = $__chk->num_rows > 0; $__chk->close(); }
if (!$hasVS) { $conn->query("ALTER TABLE users ADD COLUMN verification_status VARCHAR(20) NOT NULL DEFAULT 'Pending'"); }

// Pagination (10 per page) for Pending/Declined verifications
$limit = 10;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $limit;

// Count total matching users
$totalRows = 0;
$cntSql = "SELECT COUNT(*) AS c FROM users WHERE COALESCE(verification_status,'Pending') IN ('Pending','Declined')";
if ($res = $conn->query($cntSql)) { if ($row = $res->fetch_assoc()) { $totalRows = (int)$row['c']; } $res->close(); }
$totalPages = max(1, (int)ceil($totalRows / $limit));

// Fetch current page users
$users = [];
$sql = "SELECT id, username, email, IFNULL(verification_status,'Pending') AS verification_status
        FROM users
        WHERE COALESCE(verification_status,'Pending') IN ('Pending','Declined')
        ORDER BY id DESC LIMIT $limit OFFSET $offset";
if ($res = $conn->query($sql)) { while ($row = $res->fetch_assoc()) { $users[] = $row; } $res->close(); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>BandMate | Admin Verification</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap">
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <style>
    :root { --sidebar:#111827; --sidebar-active:#0b1220; --text:#111827; --muted:#6b7280; --card:#ffffff; --bg:#f3f4f6; --border:#e5e7eb; --success:#10b981; --danger:#ef4444; --warning:#f59e0b; --primary:#30DFAB; }
    *{box-sizing:border-box}
    body{margin:0;font-family:Poppins,system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:var(--bg);color:var(--text)}
    .layout{display:flex;min-height:100vh}
    .sidebar{width:240px;background:var(--sidebar);color:#fff;display:flex;flex-direction:column}
    .brand{padding:20px;font-weight:700;font-size:20px;border-bottom:1px solid rgba(255,255,255,.08)}
    .nav a{display:flex;align-items:center;gap:10px;color:#cbd5e1;text-decoration:none;padding:14px 18px}
    .nav a:hover,.nav a.active{background:var(--sidebar-active);color:#fff}
    .nav i{width:22px;text-align:center}
    .content{flex:1;padding:24px}
    .topbar{display:flex;justify-content:space-between;align-items:center;margin-bottom:18px}
    .title{font-size:22px;font-weight:700}
    .top-actions a{ text-decoration:none; color:#111827; font-size:14px; display:inline-flex; align-items:center; gap:6px }
    .panel{background:var(--card);border:1px solid var(--border);border-radius:12px;}
    .panel-header{display:flex;justify-content:space-between;align-items:center;padding:14px 16px;border-bottom:1px solid var(--border)}
    .search input{padding:10px 12px;border:1px solid var(--border);border-radius:8px;min-width:260px}
    .table{width:100%;border-collapse:collapse}
    .table th,.table td{padding:12px;border-top:1px solid var(--border);text-align:left;font-size:14px}
    .table th{background:#fafafa;color:#6b7280;font-weight:600}
    .badge{display:inline-block;padding:4px 10px;border-radius:999px;font-size:12px}
    .badge.pending{background:#fffbeb;color:#92400e}
    .badge.verified{background:#ecfdf5;color:#065f46}
    .badge.declined{background:#fee2e2;color:#991b1b}
    .btn{padding:6px 10px;border:1px solid var(--border);border-radius:8px;background:#fff;cursor:pointer}
    .btn:hover{background:#f8fafc}
    .btn.primary{ border-color:#bbf7d0; color:#065f46; }
    .grid{display:grid;grid-template-columns:1fr;gap:16px;padding:16px}
    @media(min-width:920px){.grid{grid-template-columns:1fr 1fr}}
    .details{background:#fff;border:1px solid var(--border);border-radius:12px;margin-top:16px}
    .details .head{padding:12px 16px;background:#f3f4f6;border-bottom:1px solid var(--border);font-weight:600;border-top-left-radius:12px;border-top-right-radius:12px}
    .attachments{display:flex;gap:16px;flex-wrap:wrap;padding:16px}
    .att{border:1px dashed var(--border);border-radius:8px;padding:8px;display:flex;flex-direction:column;align-items:center;justify-content:center;width:180px;min-height:140px;background:#fafafa}
    .att img{max-width:100%; max-height:120px; border-radius:6px; display:block}
    .att .cap{margin-top:6px; font-size:12px; color:#374151}
    .actions{display:flex;gap:10px;align-items:center;padding:0 16px 16px}
    .action-verify{border-color:#bbf7d0;color:#065f46}
    .action-decline{border-color:#fecaca;color:#b91c1c}
    /* Pagination */
    .pagination{display:flex;gap:8px;align-items:center;justify-content:flex-end;padding:12px 16px;border-top:1px solid var(--border)}
    .pagination a,.pagination span{padding:6px 10px;border:1px solid var(--border);border-radius:8px;text-decoration:none;color:#111827;background:#fff;font-size:14px}
    .pagination .disabled{opacity:.5;pointer-events:none}
    .pagination .active{border-color:#c7d2fe;background:#eef2ff}
    /* SweetAlert2 theme to match dashboard */
    .swal2-popup.swal2-bm { border-radius: 16px; border:1px solid var(--border); box-shadow: 0 12px 30px rgba(0,0,0,.12); }
    .swal2-title { font-family: inherit; font-weight: 700; color: var(--text); }
    .swal2-html-container { color: var(--muted); font-size: 14px; }
    .swal2-actions { gap: 10px; }
    .swal2-actions .btn { padding:8px 14px; border-radius:10px; }
    .swal2-icon.swal2-warning { border-color: var(--warning); color: var(--warning); }
    .swal2-icon.swal2-success { border-color: var(--success); color: var(--success); }
    .swal2-icon.swal2-error { border-color: var(--danger); color: var(--danger); }
    /* Modal styles */
    .modal-overlay{position:fixed;inset:0;background:rgba(0,0,0,.5);display:none;align-items:center;justify-content:center;z-index:1000}
    .modal{background:#fff;border:1px solid var(--border);border-radius:12px;width:min(720px,92vw);max-height:90vh;display:flex;flex-direction:column;box-shadow:0 10px 30px rgba(0,0,0,.15)}
    .modal-header{display:flex;align-items:center;justify-content:space-between;padding:12px 16px;border-bottom:1px solid var(--border);font-weight:600}
    .modal-body{padding:0}
    .info{padding:16px; display:grid; grid-template-columns: 1fr 1fr; gap:12px; border-bottom:1px solid var(--border)}
    .info .label{font-size:12px; color:#6b7280}
    .info .value{font-weight:500}
    .modal-footer{display:flex;gap:10px;align-items:center;justify-content:flex-end;padding:12px 16px;border-top:1px solid var(--border)}
    .btn-close{border-color:var(--border);color:#374151}
  </style>
</head>
<body>
  <div class="layout">
    <aside class="sidebar">
      <div class="brand">BandMate Admin</div>
      <nav class="nav">
        <a href="admin_dashboard.php"><i class="fa-solid fa-chart-line"></i> Dashboard</a>
        <a class="active" href="admin_verification.php"><i class="fa-solid fa-circle-check"></i> Verification</a>
        <a href="admin_posts.php"><i class="fa-regular fa-envelope"></i> Posts</a>
        <a href="admin_bands.php"><i class="fa-solid fa-people-group"></i> Bands</a>
        <a href="admin_reports.php"><i class="fa-solid fa-triangle-exclamation"></i> Reports</a>
        <a href="admin_settings.php"><i class="fa-solid fa-gear"></i> Settings</a>
      </nav>
    </aside>

    <main class="content">
      <div class="topbar">
        <div class="title"><i class="fa-solid fa-circle-check" style="margin-right:8px"></i> Admin Verification</div>
        <div class="top-actions">
          <a href="logout.php" class="logout-link"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
        </div>
      </div>

      <section class="panel">
        <div class="panel-header">
          <div style="font-weight:600">User Verification</div>
          <div class="search"><input type="text" id="search" placeholder="Search users..."></div>
        </div>
        <div style="overflow:auto;">
          <table class="table" id="verifyTable">
            <thead>
              <tr>
                <th>Username</th>
                <th>Email</th>
                <th>Status</th>
                <th>Action (Click View to Verify)</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($users as $u): $vs = $u['verification_status']; $cls = ($vs==='Verified'?'verified':($vs==='Declined'?'declined':'pending')); $icon = ($vs==='Verified'?'fa-solid fa-circle-check':($vs==='Declined'?'fa-regular fa-circle-xmark':'fa-regular fa-clock')); ?>
                <tr data-id="<?php echo (int)$u['id']; ?>">
                  <td class="col-username"><?php echo htmlspecialchars($u['username']); ?></td>
                  <td class="col-email"><?php echo htmlspecialchars($u['email'] ?? ''); ?></td>
                  <td class="col-status"><span class="badge <?php echo $cls; ?>"><i class="<?php echo $icon; ?>" style="margin-right:6px"></i><?php echo htmlspecialchars($vs); ?></span></td>
                  <td><button class="btn btn-view"><i class="fa-regular fa-eye" style="margin-right:6px"></i>View to Verify</button></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <div class="pagination">
          <?php $prev = max(1, $page-1); $next = min($totalPages, $page+1); ?>
          <a class="<?php echo ($page<=1)?'disabled':''; ?>" href="admin_verification.php?page=<?php echo $prev; ?>">Prev</a>
          <span class="active">Page <?php echo $page; ?> of <?php echo $totalPages; ?></span>
          <a class="<?php echo ($page>=$totalPages)?'disabled':''; ?>" href="admin_verification.php?page=<?php echo $next; ?>">Next</a>
        </div>
      </section>

      <!-- Modal Overlay for View -->
      <div class="modal-overlay" id="verifyModal" style="display:none;">
        <div class="modal" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
          <div class="modal-header">
            <div id="modalTitle">Username: <span id="d_username"></span></div>
            <button class="btn btn-close" id="modalClose"><i class="fa-solid fa-xmark"></i></button>
          </div>
          <div class="modal-body">
            <div class="info">
              <div>
                <div class="label">Full Name</div>
                <div class="value" id="d_fullname">—</div>
              </div>
              <div>
                <div class="label">Email</div>
                <div class="value" id="d_email">—</div>
              </div>
              <div>
                <div class="label">Birthday</div>
                <div class="value" id="d_birthday">—</div>
              </div>
              <div>
                <div class="label">Status</div>
                <div class="value"><span class="badge pending" id="d_status_badge">Pending</span></div>
              </div>
            </div>
            <div class="attachments" id="attachments">
              <div class="att">No attachments</div>
            </div>
          </div>
          <div class="modal-footer">
            <button class="btn action-verify" id="btnVerify"><i class="fa-regular fa-circle-check"></i> Verify</button>
            <button class="btn action-decline" id="btnDecline"><i class="fa-regular fa-circle-xmark"></i> Decline</button>
          </div>
        </div>
      </div>
    </main>
  </div>

  <script>
    // SweetAlert2 helpers
    const Confirm = Swal.mixin({
      buttonsStyling: false,
      customClass: { confirmButton: 'btn', cancelButton: 'btn', popup: 'swal2-bm' }
    });
    const Toast = Swal.mixin({ toast: true, position: 'top-end', showConfirmButton: false, timer: 1800, timerProgressBar: true });

    const search = document.getElementById('search');
    const tbody = document.querySelector('#verifyTable tbody');
    const modal = document.getElementById('verifyModal');
    const modalClose = document.getElementById('modalClose');
    const dUsername = document.getElementById('d_username');
    const attachments = document.getElementById('attachments');
    const dEmail = document.getElementById('d_email');
    const dFullname = document.getElementById('d_fullname');
    const dBirthday = document.getElementById('d_birthday');
    const dStatusBadge = document.getElementById('d_status_badge');
    const btnVerify = document.getElementById('btnVerify');
    const btnDecline = document.getElementById('btnDecline');
    let currentId = null;

    search.addEventListener('input', () => {
      const q = search.value.toLowerCase();
      tbody.querySelectorAll('tr').forEach(tr => {
        tr.style.display = tr.textContent.toLowerCase().includes(q) ? '' : 'none';
      });
    });

    function rowById(id) { return tbody.querySelector(`tr[data-id="${id}"]`); }

    async function postAction(data) {
      const form = new URLSearchParams();
      Object.entries(data).forEach(([k,v]) => form.append(k,v));
      const res = await fetch('admin_user_action.php', { method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body: form.toString() });
      return res.json();
    }

    function openDetails(user) {
      currentId = String(user.id);
      dUsername.textContent = user.username || '';
      dEmail.textContent = user.email || '—';
      
      // Display full name
      const firstName = user.firstname || '';
      const lastName = user.lastname || '';
      const fullName = (firstName + ' ' + lastName).trim() || '—';
      dFullname.textContent = fullName;
      
      // Display birthday
      dBirthday.textContent = user.birthday || '—';
      attachments.innerHTML = '';
      const list = Array.isArray(user.attachments) ? user.attachments : [];
      if (list.length) {
        list.forEach(a => {
          const div = document.createElement('div');
          div.className = 'att';
          const url = a.url || '';
          const name = a.name || 'Attachment';
          const lower = url.toLowerCase();
          if (lower.endsWith('.pdf')) {
            const link = document.createElement('a');
            link.href = url; link.target = '_blank'; link.rel = 'noopener';
            link.textContent = 'Open PDF';
            const cap = document.createElement('div'); cap.className = 'cap'; cap.textContent = name;
            div.appendChild(link);
            div.appendChild(cap);
          } else {
            const img = document.createElement('img');
            img.src = url; img.alt = name;
            const cap = document.createElement('div'); cap.className = 'cap'; cap.textContent = name;
            div.appendChild(img);
            div.appendChild(cap);
          }
          attachments.appendChild(div);
        });
      } else {
        const div = document.createElement('div');
        div.className = 'att';
        div.textContent = 'No attachments';
        attachments.appendChild(div);
      }
      const vs = (user.verification_status || 'Pending');
      // Allow actions for Pending or Declined; disable only when already Verified
      const isVerified = (vs === 'Verified');
      btnVerify.disabled = isVerified;
      btnDecline.disabled = isVerified;
      // set modal badge
      dStatusBadge.textContent = vs;
      dStatusBadge.classList.remove('verified','declined','pending');
      dStatusBadge.classList.add(vs==='Verified'?'verified':(vs==='Declined'?'declined':'pending'));
      modal.style.display = 'flex';
    }

    function closeModal(){
      modal.style.display = 'none';
      currentId = null;
    }
    modalClose.addEventListener('click', closeModal);
    modal.addEventListener('click', (e)=>{ if(e.target === modal) closeModal(); });
    document.addEventListener('keydown', (e)=>{ if(e.key === 'Escape' && modal.style.display !== 'none'){ closeModal(); }});

    // View buttons
    tbody.querySelectorAll('.btn-view').forEach(btn => {
      btn.addEventListener('click', async () => {
        const id = btn.closest('tr').getAttribute('data-id');
        try {
          const out = await postAction({ action: 'get_verification', id });
          if (!out.ok) throw new Error(out.error || 'Failed');
          openDetails(out.user);
        } catch (e) { Swal.fire({ icon:'error', title:'Load failed', text: e.message }); }
      });
    });

    // Verify / Decline
    async function setVS(value) {
      if (!currentId) return;
      try {
        const out = await postAction({ action: 'set_verification_status', id: currentId, value });
        if (!out.ok) throw new Error(out.error || 'Failed');
        const row = rowById(currentId);
        if (row) {
          const td = row.querySelector('.col-status');
          const span = td.querySelector('span');
          if (value === 'Verified') {
            // Remove from list when verified
            row.remove();
            if (tbody.querySelectorAll('tr').length === 0) {
              const tr = document.createElement('tr');
              const td0 = document.createElement('td');
              td0.colSpan = 4;
              td0.style.textAlign = 'center';
              td0.textContent = 'No pending/declined verifications.';
              tr.appendChild(td0);
              tbody.appendChild(tr);
            }
          } else {
            // Keep row visible (Declined or Pending) and update badge
            if (span) {
              span.textContent = value;
              span.classList.remove('verified','declined','pending');
              span.classList.add(value==='Declined' ? 'declined' : 'pending');
            }
          }
        }
        Toast.fire({ icon:'success', title: 'Status updated: ' + value });
        closeModal();
      } catch (e) { Swal.fire({ icon:'error', title:'Update failed', text: e.message }); }
    }

    document.getElementById('btnVerify').addEventListener('click', async () => {
      const res = await Confirm.fire({
        title: 'Verify this user?',
        text: 'This will mark the account as Verified.',
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Yes, verify',
        cancelButtonText: 'Cancel',
        customClass: { confirmButton: 'btn primary', cancelButton: 'btn', popup: 'swal2-bm' }
      });
      if (res.isConfirmed) setVS('Verified');
    });
    document.getElementById('btnDecline').addEventListener('click', async () => {
      const res = await Confirm.fire({
        title: 'Decline verification?',
        text: 'The account will be marked as Declined.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Yes, decline',
        cancelButtonText: 'Cancel',
        customClass: { confirmButton: 'btn danger', cancelButton: 'btn', popup: 'swal2-bm' }
      });
      if (res.isConfirmed) setVS('Declined');
    });

    // Logout confirm
    const logoutLink = document.querySelector('.logout-link');
    if (logoutLink) {
      logoutLink.addEventListener('click', async (e) => {
        e.preventDefault();
        const res = await Confirm.fire({
          title: 'Logout?',
          text: 'You will be signed out of the admin dashboard.',
          icon: 'warning',
          showCancelButton: true,
          confirmButtonText: 'Yes, logout',
          cancelButtonText: 'Cancel',
          customClass: { confirmButton: 'btn danger', cancelButton: 'btn', popup: 'swal2-bm' }
        });
        if (res.isConfirmed) window.location.href = logoutLink.getAttribute('href');
      });
    }
  </script>
</body>
</html>
