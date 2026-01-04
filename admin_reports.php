<?php
session_start();
require_once 'connectdb.php';

// Admin only
$isAdmin = isset($_SESSION['role']) && strtolower($_SESSION['role']) === 'admin';
if (!$isAdmin) { header('Location: login.php'); exit(); }

// Ensure reports table exists
$conn->query("CREATE TABLE IF NOT EXISTS reports (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  type ENUM('Post','User','Comment') NOT NULL,
  reporter_username VARCHAR(255) NOT NULL,
  target_label VARCHAR(255) NOT NULL,
  reason VARCHAR(255) NOT NULL,
  status ENUM('Pending','Resolved','Dismissed') NOT NULL DEFAULT 'Pending',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

// Pagination (10 per page)
$limit = 10;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $limit;

// Count total reports
$totalRows = 0;
if ($res = $conn->query("SELECT COUNT(*) AS c FROM reports")) {
  if ($row = $res->fetch_assoc()) { $totalRows = (int)$row['c']; }
  $res->close();
}
$totalPages = max(1, (int)ceil($totalRows / $limit));

// Fetch reports for current page
$rows = [];
$sql = "SELECT id, type, reporter_username, target_label, reason, status, DATE_FORMAT(created_at,'%m/%d/%y') AS date_fmt FROM reports ORDER BY id DESC LIMIT $limit OFFSET $offset";
if ($res = $conn->query($sql)) { while ($r = $res->fetch_assoc()) { $rows[] = $r; } $res->close(); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>BandMate | Admin Reports</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap">
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <style>
    :root { --sidebar:#111827; --sidebar-active:#0b1220; --text:#111827; --muted:#6b7280; --card:#ffffff; --bg:#f3f4f6; --border:#e5e7eb; --danger:#ef4444; --warning:#f59e0b; --success:#10b981; --primary:#30DFAB; }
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
    .panel{background:var(--card);border:1px solid var(--border);border-radius:12px}
    .panel-header{display:flex;justify-content:space-between;align-items:center;padding:14px 16px;border-bottom:1px solid var(--border)}
    .search input{padding:10px 12px;border:1px solid var(--border);border-radius:8px;min-width:260px}
    .table{width:100%;border-collapse:collapse}
    .table th,.table td{padding:12px;border-top:1px solid var(--border);text-align:left;font-size:14px;vertical-align:top}
    .table th{background:#e5e7eb;color:#374151;font-weight:600}
    .table td.reason{white-space:normal;word-break:break-word;max-width:320px}
    .btn{padding:6px 10px;border:1px solid var(--border);border-radius:8px;background:#fff;cursor:pointer}
    .btn:hover{background:#f8fafc}
    .badge{display:inline-block;padding:4px 10px;border-radius:999px;font-size:12px}
    .badge.pending{background:#fffbeb;color:#92400e}
    .badge.resolved{background:#ecfdf5;color:#065f46}
    .badge.dismissed{background:#fee2e2;color:#991b1b}

    .table-wrap{overflow:auto}
    /* Pagination */
    .pagination{display:flex;gap:8px;align-items:center;justify-content:flex-end;padding:12px 16px;border-top:1px solid var(--border)}
    .pagination a,.pagination span{padding:6px 10px;border:1px solid var(--border);border-radius:8px;text-decoration:none;color:#111827;background:#fff;font-size:14px}
    .pagination .disabled{opacity:.5;pointer-events:none}
    .pagination .active{border-color:#c7d2fe;background:#eef2ff}

    /* Modal */
    .modal-backdrop{position:fixed;inset:0;background:rgba(0,0,0,.45);display:none;align-items:center;justify-content:center;z-index:50}
    .modal{width:100%;max-width:560px;background:#fff;border:1px solid var(--border);border-radius:12px;overflow:hidden}
    .modal header{padding:14px 16px;font-weight:600;border-bottom:1px solid var(--border)}
    .modal .body{padding:16px; max-height:60vh; overflow:auto}
    #m_reason{white-space:pre-wrap;word-break:break-word;background:#f8fafc;border:1px solid var(--border);border-radius:10px;padding:10px;margin-top:4px;max-height:130px;overflow:auto;font-size:13px;line-height:1.5}
    .modal .footer{display:flex;justify-content:flex-end;gap:10px;padding:12px 16px;border-top:1px solid var(--border)}
    .muted{color:#6b7280}
    .media-preview img, .media-preview video{max-width:100%; border-radius:10px; margin-top:8px; display:block}
    /* SweetAlert2 theme */
    .swal2-popup.swal2-bm { border-radius: 16px; border:1px solid var(--border); box-shadow: 0 12px 30px rgba(0,0,0,.12); }
    .swal2-title { font-family: inherit; font-weight: 700; color: var(--text); }
    .swal2-html-container { color: var(--muted); font-size: 14px; }
    .swal2-actions { gap: 10px; }
    .swal2-actions .btn { padding:8px 14px; border-radius:10px; border:1px solid var(--border); background:#fff; }
    .btn.primary{ border-color:#bbf7d0; color:#065f46; }
    .btn.danger{ border-color:#fecaca; color:#b91c1c; }
  </style>
</head>
<body>
  <div class="layout">
    <aside class="sidebar">
      <div class="brand">BandMate Admin</div>
      <nav class="nav">
        <a href="admin_dashboard.php"><i class="fa-solid fa-chart-line"></i> Dashboard</a>
        <a href="admin_verification.php"><i class="fa-solid fa-circle-check"></i> Verification</a>
        <a href="admin_posts.php"><i class="fa-regular fa-envelope"></i> Posts</a>
        <a href="admin_bands.php"><i class="fa-solid fa-people-group"></i> Bands</a>
        <a class="active" href="admin_reports.php"><i class="fa-solid fa-triangle-exclamation"></i> Reports</a>
        <a href="admin_settings.php"><i class="fa-solid fa-gear"></i> Settings</a>
      </nav>
    </aside>

    <main class="content">
      <div class="topbar">
        <div class="title"><i class="fa-solid fa-triangle-exclamation" style="margin-right:8px"></i> Report Queue</div>
        <div class="top-actions">
          <a href="logout.php" class="logout-link"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
        </div>
      </div>

      <section class="panel">
        <div class="panel-header">
          <div style="font-weight:600">Report Queue</div>
          <div class="search"><input type="text" id="search" placeholder="Search reports"></div>
        </div>
        <div class="table-wrap">
          <table class="table" id="repTable">
            <thead>
              <tr>
                <th>Type</th>
                <th>Reported By</th>
                <th>Target</th>
                <th>Reason</th>
                <th>Status</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($rows as $r): $cls = strtolower($r['status']); ?>
                <tr data-id="<?php echo (int)$r['id']; ?>">
                  <td><?php echo htmlspecialchars($r['type']); ?></td>
                  <td><?php echo htmlspecialchars($r['reporter_username']); ?></td>
                  <td><?php echo htmlspecialchars($r['target_label']); ?></td>
                  <td class="reason"><?php echo htmlspecialchars($r['reason']); ?></td>
                  <td><span class="badge <?php echo $cls; ?>"><?php echo htmlspecialchars($r['status']); ?></span></td>
                  <td><button class="btn btn-review"><i class="fa-regular fa-eye" style="margin-right:6px"></i>Review</button></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <div class="pagination">
          <?php $prev = max(1, $page-1); $next = min($totalPages, $page+1); ?>
          <a class="<?php echo ($page<=1)?'disabled':''; ?>" href="admin_reports.php?page=<?php echo $prev; ?>">Prev</a>
          <span class="active">Page <?php echo $page; ?> of <?php echo $totalPages; ?></span>
          <a class="<?php echo ($page>=$totalPages)?'disabled':''; ?>" href="admin_reports.php?page=<?php echo $next; ?>">Next</a>
        </div>
      </section>

      <!-- Modal: Review report -->
      <div class="modal-backdrop" id="viewBackdrop">
        <div class="modal">
          <header>Review Report</header>
          <div class="body">
            <div class="muted" style="margin-bottom:6px">Type</div>
            <div id="m_type" style="font-weight:600"></div>
            <div class="muted" style="margin:12px 0 6px">Reported By</div>
            <div id="m_reporter"></div>
            <div class="muted" style="margin:12px 0 6px">Target</div>
            <div id="m_target"></div>
            <div class="muted" style="margin:12px 0 6px">Reason</div>
            <div id="m_reason"></div>
            <div id="m_media" class="media-preview"></div>
            <div class="muted" style="margin:12px 0 6px">Status</div>
            <div id="m_status"></div>
          </div>
          <div class="footer">
            <button class="btn" id="btnDismiss">Dismiss</button>
            <button class="btn" id="btnResolve">Resolve</button>
            <button class="btn" id="closeModal">Close</button>
          </div>
        </div>
      </div>

    </main>
  </div>

  <script>
    // SweetAlert2 helpers
    const Toast = Swal.mixin({ toast:true, position:'top-end', showConfirmButton:false, timer:2000, timerProgressBar:true });
    const Confirm = Swal.mixin({ buttonsStyling:false, customClass:{ popup:'swal2-bm', confirmButton:'btn primary', cancelButton:'btn' } });

    const search = document.getElementById('search');
    const tbody = document.querySelector('#repTable tbody');

    function rowById(id){ return tbody.querySelector(`tr[data-id="${id}"]`); }

    search.addEventListener('input', () => {
      const q = search.value.toLowerCase();
      tbody.querySelectorAll('tr').forEach(tr => {
        tr.style.display = tr.textContent.toLowerCase().includes(q) ? '' : 'none';
      });
    });

    async function postAction(data){
      const form = new URLSearchParams();
      Object.entries(data).forEach(([k,v]) => form.append(k,v));
      const res = await fetch('admin_report_action.php', { method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body: form.toString() });
      return res.json();
    }

    // Modal wiring
    const backdrop = document.getElementById('viewBackdrop');
    const m_type = document.getElementById('m_type');
    const m_reporter = document.getElementById('m_reporter');
    const m_target = document.getElementById('m_target');
    const m_reason = document.getElementById('m_reason');
    const m_status = document.getElementById('m_status');
    document.getElementById('closeModal').addEventListener('click',()=>{backdrop.style.display='none'});

    let currentId = null;

    tbody.querySelectorAll('.btn-review').forEach(btn => {
      btn.addEventListener('click', async () => {
        const id = btn.closest('tr').getAttribute('data-id');
        try {
          const out = await postAction({ action:'get', id });
          if(!out.ok) throw new Error(out.error||'Failed');
          currentId = id;
          m_type.textContent = out.report.type;
          m_reporter.textContent = out.report.reporter_username;
          m_target.textContent = out.report.target_label;
          m_reason.textContent = out.report.reason;
          m_status.textContent = out.report.status;
          // Render media if provided (when report type is Post)
          const media = document.getElementById('m_media');
          media.innerHTML = '';
          if (out.media) {
            if (out.media.video) {
              const v = document.createElement('video');
              v.src = out.media.video; v.controls = true; media.appendChild(v);
            }
            if (out.media.image) {
              const img = document.createElement('img');
              img.src = out.media.image; img.alt = 'Reported post image'; media.appendChild(img);
            }
          }
          backdrop.style.display = 'flex';
        } catch(e){ Swal.fire({ icon:'error', title:'Load failed', text: e.message }); }
      });
    });

    async function setStatus(value){
      if(!currentId) return;
      try{
        const out = await postAction({ action:'set_status', id: currentId, value });
        if(!out.ok) throw new Error(out.error||'Failed');
        const tr = rowById(currentId);
        if(tr){
          const td = tr.querySelector('td:nth-child(5)');
          const span = td.querySelector('span');
          span.textContent = value;
          span.className = 'badge ' + value.toLowerCase();
        }
        m_status.textContent = value;
        Toast.fire({ icon:'success', title: 'Status updated: '+value });
      }catch(e){ Swal.fire({ icon:'error', title:'Update failed', text: e.message }); }
    }

    document.getElementById('btnResolve').addEventListener('click', async ()=>{
      const res = await Confirm.fire({
        title: 'Mark as Resolved?',
        text: 'This report will be marked as Resolved.',
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Yes, resolve',
        cancelButtonText: 'Cancel',
        customClass: { confirmButton: 'btn primary', cancelButton: 'btn', popup: 'swal2-bm' }
      });
      if (res.isConfirmed) setStatus('Resolved');
    });
    document.getElementById('btnDismiss').addEventListener('click', async ()=>{
      const res = await Confirm.fire({
        title: 'Dismiss this report?',
        text: 'This report will be marked as Dismissed.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Yes, dismiss',
        cancelButtonText: 'Cancel',
        customClass: { confirmButton: 'btn danger', cancelButton: 'btn', popup: 'swal2-bm' }
      });
      if (res.isConfirmed) setStatus('Dismissed');
    });

    // Logout confirm (red)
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
