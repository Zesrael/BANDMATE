<?php
session_start();
include 'connectdb.php';

// Simple role gate: only admins allowed
$isAdmin = isset($_SESSION['role']) && strtolower($_SESSION['role']) === 'admin';
if (!$isAdmin) {
    header('Location: login.php');
    exit();
}

// Ensure soft-delete column exists to avoid SQL errors in queries below
$__chkDel = $conn->prepare("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'deleted_at'");
if ($__chkDel) {
  $__chkDel->execute();
  $__chkDel->store_result();
  $hasDeletedAt = $__chkDel->num_rows > 0;
  $__chkDel->close();
  if (!$hasDeletedAt) { @$conn->query("ALTER TABLE users ADD COLUMN deleted_at TIMESTAMP NULL DEFAULT NULL"); }
}

// Fetch quick stats (safe fallbacks)
$totalUsers = 0;
$activePosts = 0;
$pendingReports = 0; // Placeholder: if you add a reports table, compute real value
$pendingAccounts = 0; // Users with verification_status = 'Pending'

// Total users (exclude soft-deleted and admin accounts)
if ($res = $conn->query("SELECT COUNT(*) AS c FROM users WHERE deleted_at IS NULL AND COALESCE(role,'user') <> 'admin'")) {
    if ($row = $res->fetch_assoc()) { $totalUsers = (int)$row['c']; }
    $res->close();
}

// Active posts (last 30 days) as an example
if ($res = $conn->query("SELECT COUNT(*) AS c FROM posts WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)")) {
    if ($row = $res->fetch_assoc()) { $activePosts = (int)$row['c']; }
    $res->close();
}

// Users list with pagination
// Pagination (10 per page)
$limit = 10;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $limit;

$users = [];
// Check if verification_status column exists to avoid SQL errors on older DBs
$hasVerifCol = false;
if ($stmt = $conn->prepare("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'verification_status'")) {
    $stmt->execute();
    $stmt->store_result();
    $hasVerifCol = $stmt->num_rows > 0;
    $stmt->close();
}

// Compute Pending Accounts if column exists
if ($hasVerifCol) {
    if ($res = $conn->query("SELECT COUNT(*) AS c FROM users WHERE (deleted_at IS NULL) AND COALESCE(verification_status,'Pending') = 'Pending'")) {
        if ($row = $res->fetch_assoc()) { $pendingAccounts = (int)$row['c']; }
        $res->close();
    }
}

$sqlUsers = "SELECT id, username, email, status, profile_picture, firstname, lastname, IFNULL(role, 'user') AS role";
if ($hasVerifCol) { $sqlUsers .= ", verification_status"; }
$sqlUsers .= " FROM users WHERE (deleted_at IS NULL) AND COALESCE(role,'user') <> 'admin' ORDER BY id DESC";

// total count for pagination
$totalRows = 0;
if ($res = $conn->query("SELECT COUNT(*) AS c FROM users WHERE (deleted_at IS NULL) AND COALESCE(role,'user') <> 'admin'")) {
    if ($row = $res->fetch_assoc()) { $totalRows = (int)$row['c']; }
    $res->close();
}
$totalPages = max(1, (int)ceil($totalRows / $limit));

// fetch page
$sqlUsers .= " LIMIT $limit OFFSET $offset";

if ($res = $conn->query($sqlUsers)) {
    while ($row = $res->fetch_assoc()) { $users[] = $row; }
    $res->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>BandMate | Admin Dashboard</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap">
  <style>
    :root {
      --sidebar: #111827;
      --sidebar-active: #0b1220;
      --text: #111827;
      --muted: #6b7280;
      --card: #ffffff;
      --bg: #f3f4f6;
      --primary: #30DFAB;
      --danger: #ef4444;
      --warning: #f59e0b;
      --success: #10b981;
      --border: #e5e7eb;
    }
    * { box-sizing: border-box; }
    body { margin:0; font-family: Poppins, system-ui, -apple-system, Segoe UI, Roboto, sans-serif; background: var(--bg); color: var(--text); }
    .layout { display:flex; min-height: 100vh; }
    .sidebar { width: 240px; background: var(--sidebar); color: #fff; display:flex; flex-direction: column; }
    .brand { padding: 20px; font-weight: 700; font-size: 20px; border-bottom: 1px solid rgba(255,255,255,.08); }
    .nav a { display:flex; align-items:center; gap:10px; color:#cbd5e1; text-decoration:none; padding: 14px 18px; }
    .nav a:hover, .nav a.active { background: var(--sidebar-active); color:#fff; }
    .nav i { width: 22px; text-align: center; }
    .content { flex:1; padding: 24px; }
    .topbar { display:flex; justify-content: space-between; align-items:center; margin-bottom: 18px; }
    .title { font-size: 22px; font-weight: 700; }
    .stats { display:grid; grid-template-columns: repeat(4, minmax(180px, 1fr)); gap: 16px; margin-bottom: 18px; }
    .card { background: var(--card); border:1px solid var(--border); border-radius: 12px; padding: 16px; }
    .stat { display:flex; justify-content: space-between; align-items:center; }
    .stat .value { font-size: 28px; font-weight: 700; }
    .stat .label { color: var(--muted); font-size: 12px; }
    .user-panel { background: var(--card); border:1px solid var(--border); border-radius: 12px; }
    .panel-header { display:flex; gap:12px; align-items:center; justify-content: space-between; padding: 14px 16px; border-bottom:1px solid var(--border); }
    .search { display:flex; gap:10px; align-items:center; }
    .search input { padding:10px 12px; border:1px solid var(--border); border-radius: 8px; min-width:260px; }
    .table { width: 100%; border-collapse: collapse; }
    .table th, .table td { padding: 12px; border-top:1px solid var(--border); text-align: left; font-size: 14px; }
    .table th { background: #fafafa; color: #6b7280; font-weight: 600; }
    .badge { display:inline-block; padding: 4px 10px; border-radius: 999px; font-size: 12px; }
    .badge.success { background:#ecfdf5; color:#065f46; }
    .badge.warning { background:#fffbeb; color:#92400e; }
    .badge.muted { background:#f3f4f6; color:#374151; }
    .badge.danger { background:#fee2e2; color:#991b1b; }
    .badge.toggle { cursor: pointer; border: 1px solid var(--border); user-select: none; }
    .btn { padding: 6px 10px; border:1px solid var(--border); border-radius:8px; background:#fff; cursor:pointer; }
    .btn:hover { background:#f8fafc; }
    .btn.danger { border-color:#fecaca; color:#b91c1c; }
    .btn.primary { border-color:#bbf7d0; color:#065f46; }
    .icon-btn { width:36px; height:36px; border-radius:50%; display:inline-flex; align-items:center; justify-content:center; border:1px solid var(--border); background:#fff; cursor:pointer; }
    .icon-btn.edit { color:#374151; }
    .icon-btn.delete { color:#ffffff; background:#ef4444; border-color:#ef4444; }
    .icon-btn + .icon-btn { margin-left:8px; }
    .top-actions a { text-decoration:none; color:#111827; font-size: 14px; display:inline-flex; align-items:center; gap:6px; }

    /* Modal */
    .modal-backdrop { position:fixed; inset:0; background:rgba(0,0,0,.4); display:none; align-items:center; justify-content:center; z-index:50; }
    .modal { width: 100%; max-width: 520px; background:#fff; border:1px solid var(--border); border-radius:12px; overflow:hidden; }
    .modal header { padding:14px 16px; font-weight:600; border-bottom:1px solid var(--border); }
    .modal .body { padding:16px; }
    .modal .footer { display:flex; justify-content:flex-end; gap:10px; padding:12px 16px; border-top:1px solid var(--border); }
    .modal label { display:block; font-size:12px; color:#6b7280; margin-top:10px; }
    .modal input, .modal select { width:100%; padding:10px 12px; border:1px solid var(--border); border-radius:8px; margin-top:6px; }
    /* Status select */
    .status-select { padding:6px 10px; border:1px solid var(--border); border-radius:999px; background:#fff; font-size:12px; }
    .status-select.success { border-color:#bbf7d0; color:#065f46; background:#ecfdf5; }
    .status-select.warning { border-color:#fde68a; color:#92400e; background:#fffbeb; }
    /* Pagination */
    .pagination{display:flex;gap:8px;align-items:center;justify-content:flex-end;padding:12px 16px;border-top:1px solid var(--border)}
    .pagination a,.pagination span{padding:6px 10px;border:1px solid var(--border);border-radius:8px;text-decoration:none;color:#111827;background:#fff;font-size:14px}
    .pagination .disabled{opacity:.5;pointer-events:none}
    .pagination .active{border-color:#c7d2fe;background:#eef2ff}
    /* SweetAlert2 */
    .swal2-popup.swal2-bm { border-radius: 16px; border:1px solid var(--border); box-shadow: 0 12px 30px rgba(0,0,0,.12); }
    .swal2-title { font-family: inherit; font-weight: 700; color: var(--text); }
    .swal2-html-container { color: var(--muted); font-size: 14px; }
    .swal2-actions { gap: 10px; }
    .swal2-actions .btn { padding:8px 14px; border-radius:10px; }
    .swal2-icon.swal2-warning { border-color: var(--warning); color: var(--warning); }
    .swal2-icon.swal2-success { border-color: var(--success); color: var(--success); }
    .swal2-icon.swal2-error { border-color: var(--danger); color: var(--danger); }
  </style>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body>
  <div class="layout">
    <aside class="sidebar">
      <div class="brand">BandMate Admin</div>
      <nav class="nav">
        <a class="active" href="admin_dashboard.php"><i class="fa-solid fa-chart-line"></i> Dashboard</a>
        <a href="admin_verification.php"><i class="fa-solid fa-circle-check"></i> Verification</a>
        <a href="admin_posts.php"><i class="fa-regular fa-envelope"></i> Posts</a>
        <a href="admin_bands.php"><i class="fa-solid fa-people-group"></i> Bands</a>
        <a href="admin_reports.php"><i class="fa-solid fa-triangle-exclamation"></i> Reports</a>
        <a href="admin_settings.php"><i class="fa-solid fa-gear"></i> Settings</a>
      </nav>
    </aside>

    <main class="content">
      <div class="topbar">
        <div class="title"><i class="fa-solid fa-chart-line" style="margin-right:8px"></i> Admin Dashboard</div>
        <div class="top-actions">
          <a href="logout.php" class="logout-link"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
        </div>
      </div>

      <section class="stats">
        <div class="card stat">
          <div>
            <div class="value"><?php echo number_format($totalUsers); ?></div>
            <div class="label">Total Users</div>
          </div>
          <i class="fa-solid fa-users" style="font-size:28px;color:#11182755"></i>
        </div>
        <div class="card stat">
          <div>
            <div class="value"><?php echo number_format($activePosts); ?></div>
            <div class="label">Active Posts (30d)</div>
          </div>
          <i class="fa-regular fa-newspaper" style="font-size:28px;color:#11182755"></i>
        </div>
        <div class="card stat">
          <div>
            <div class="value"><?php echo number_format($pendingReports); ?></div>
            <div class="label">Pending Reports</div>
          </div>
          <i class="fa-solid fa-triangle-exclamation" style="font-size:28px;color:#11182755"></i>
        </div>
        <div class="card stat">
          <div>
            <div class="value"><?php echo number_format($pendingAccounts); ?></div>
            <div class="label">Pending Accounts</div>
          </div>
          <i class="fa-regular fa-id-badge" style="font-size:28px;color:#11182755"></i>
        </div>
      </section>

      <section class="user-panel">
        <div class="panel-header">
          <div style="font-weight:600">User Management</div>
          <div class="search">
            <input type="text" id="search" placeholder="Search users..." />
          </div>
        </div>
        <div style="overflow:auto;">
          <table class="table" id="usersTable">
            <thead>
              <tr>
                <th>ID</th>
                <th>Username</th>
                <th>Email</th>
                <th>Status</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($users as $u): ?>
                <tr>
                  <td><?php echo (int)$u['id']; ?></td>
                  <td><?php echo htmlspecialchars($u['username']); ?></td>
                  <td><?php echo htmlspecialchars($u['email'] ?? ''); ?></td>
                  <td>
                    <?php 
                      // Determine verification gate
                      $verifRaw = $hasVerifCol ? ($u['verification_status'] ?? null) : null;
                      $vn = strtolower(trim((string)$verifRaw));
                      if ($verifRaw === null || $vn === '') { $vn = 'pending'; }
                      $canChange = in_array($vn, ['approved','verified'], true);

                      $status = trim((string)($u['status'] ?? ''));
                      $selectClass = ($status === 'Active now') ? 'success' : (($status === 'Suspended') ? 'warning' : '');
                      $isAdminRow = (strtolower((string)($u['role'] ?? '')) === 'admin') || (strtolower((string)($u['username'] ?? '')) === 'admin');
                    ?>
                    <?php if ($isAdminRow): ?>
                      <span class="badge success">Active now</span>
                    <?php elseif ($vn === 'declined'): ?>
                      <span class="badge danger">Declined</span>
                    <?php elseif (!$canChange): ?>
                      <span class="badge warning">Pending</span>
                    <?php else: ?>
                      <select class="status-select <?php echo $selectClass; ?>" data-id="<?php echo (int)$u['id']; ?>">
                        <option value="Active now" <?php echo ($status === 'Active now') ? 'selected' : ''; ?>>Active now</option>
                        <option value="Suspended" <?php echo ($status === 'Suspended') ? 'selected' : ''; ?>>Suspended</option>
                      </select>
                    <?php endif; ?>
                  </td>
                  <td>
                    <?php if (!$isAdminRow): ?>
                      <button title="Edit" class="icon-btn edit btn-edit" data-id="<?php echo (int)$u['id']; ?>">
                        <i class="fa-regular fa-pen-to-square"></i>
                      </button>
                      <button title="Delete" class="icon-btn delete btn-delete" data-id="<?php echo (int)$u['id']; ?>">
                        <i class="fa-solid fa-trash-can"></i>
                      </button>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <div class="pagination">
          <?php $prev = max(1, $page-1); $next = min($totalPages, $page+1); ?>
          <a class="<?php echo ($page<=1)?'disabled':''; ?>" href="admin_dashboard.php?page=<?php echo $prev; ?>">Prev</a>
          <span class="active">Page <?php echo $page; ?> of <?php echo $totalPages; ?></span>
          <a class="<?php echo ($page>=$totalPages)?'disabled':''; ?>" href="admin_dashboard.php?page=<?php echo $next; ?>">Next</a>
        </div>
      </section>
    </main>
  </div>

  <!-- Edit Modal -->
  <div id="editModal" class="modal-backdrop">
    <div class="modal">
      <header>Edit User</header>
      <div class="body">
        <input type="hidden" id="edit_id">
        <label>Username
          <input type="text" id="edit_username" />
        </label>
        <label>Email
          <input type="email" id="edit_email" />
        </label>
      </div>
      <div class="footer">
        <button class="btn" id="btnCancelEdit">Cancel</button>
        <button class="btn primary" id="btnSaveEdit">Save</button>
      </div>
    </div>
  </div>

  <script>
    // Simple client-side filter
    const search = document.getElementById('search');
    const table = document.getElementById('usersTable').querySelector('tbody');
    search.addEventListener('input', function() {
      const q = this.value.toLowerCase();
      table.querySelectorAll('tr').forEach(tr => {
        tr.style.display = tr.textContent.toLowerCase().includes(q) ? '' : 'none';
      });
    });

    // Helper: post form data
    async function postAction(data) {
      const form = new URLSearchParams();
      for (const [k,v] of Object.entries(data)) form.append(k, v);
      const res = await fetch('admin_user_action.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: form.toString()
      });
      const text = await res.text();
      try {
        return JSON.parse(text);
      } catch (e) {
        throw new Error(`HTTP ${res.status} ${res.statusText} | Response: ${text?.slice(0,200)}`);
      }
    }

    // Status dropdown change -> set_status
    const Toast = Swal.mixin({
      toast: true,
      position: 'top-end',
      showConfirmButton: false,
      timer: 2000,
      timerProgressBar: true
    });
    const Confirm = Swal.mixin({
      customClass: {
        popup: 'swal2-bm',
        confirmButton: 'btn danger',
        cancelButton: 'btn'
      },
      buttonsStyling: false
    });

    document.querySelectorAll('.status-select').forEach(sel => {
      sel.addEventListener('change', async () => {
        const id = sel.getAttribute('data-id');
        const value = sel.value;
        const prev = sel.getAttribute('data-prev') || '';
        try {
          const out = await postAction({ action: 'set_status', id, value });
          if (!out.ok) throw new Error(out.error || 'Failed');
          // style
          sel.classList.remove('success','warning');
          if (out.status === 'Active now') sel.classList.add('success');
          else if (out.status === 'Suspended') sel.classList.add('warning');
          sel.setAttribute('data-prev', out.status);
          Toast.fire({ icon:'success', title: 'Status updated' });
        } catch (e) {
          Swal.fire({ icon:'error', title:'Update failed', text: e.message });
          // revert UI
          if (prev) sel.value = prev;
        }
      });
      // init prev
      sel.setAttribute('data-prev', sel.value);
    });

    // Modal helpers
    const editModal = document.getElementById('editModal');
    const editId = document.getElementById('edit_id');
    const editUsername = document.getElementById('edit_username');
    const editEmail = document.getElementById('edit_email');
    const btnCancelEdit = document.getElementById('btnCancelEdit');
    const btnSaveEdit = document.getElementById('btnSaveEdit');

    function openModal() { editModal.style.display = 'flex'; }
    function closeModal() { editModal.style.display = 'none'; }

    btnCancelEdit.addEventListener('click', () => closeModal());
    editModal.addEventListener('click', (e) => { if (e.target === editModal) closeModal(); });

    // Edit button
    document.querySelectorAll('.btn-edit').forEach(btn => {
      btn.addEventListener('click', async () => {
        const id = btn.getAttribute('data-id');
        try {
          const out = await postAction({ action: 'get', id });
          if (!out.ok) throw new Error(out.error || 'Failed');
          const u = out.user;
          editId.value = u.id;
          editUsername.value = u.username || '';
          editEmail.value = u.email || '';
          openModal();
        } catch (e) {
          Swal.fire({ icon:'error', title:'Load failed', text: e.message });
        }
      });
    });

    // Save edit
    btnSaveEdit.addEventListener('click', async () => {
      const id = editId.value;
      const username = editUsername.value.trim();
      const email = editEmail.value.trim();
      if (!username) { alert('Username required'); return; }
      try {
        const out = await postAction({ action: 'update', id, username, email });
        if (!out.ok) {
          const friendly = (out.error === 'username_taken') ? 'That username is already taken. Please choose another.' : (out.error || 'Failed');
          throw new Error(friendly);
        }
        // Update row in table (no Role column now)
        const row = Array.from(table.querySelectorAll('tr')).find(tr => tr.children[0].textContent.trim() === String(id));
        if (row) {
          row.children[1].textContent = username;
          row.children[2].textContent = email;
        }
        closeModal();
        Toast.fire({ icon:'success', title:'User updated' });
      } catch (e) {
        Swal.fire({ icon:'error', title:'Update failed', text: e.message });
      }
    });

    // Delete
    document.querySelectorAll('.btn-delete').forEach(btn => {
      btn.addEventListener('click', async () => {
        const id = btn.getAttribute('data-id');
        const res = await Confirm.fire({
          title: 'Delete this user?',
          text: 'This action cannot be undone.',
          icon: 'warning',
          showCancelButton: true,
          confirmButtonText: 'Yes, delete',
          cancelButtonText: 'Cancel'
        });
        if (!res.isConfirmed) return;
        try {
          const out = await postAction({ action: 'delete', id });
          if (!out.ok) throw new Error(out?.detail?.message || out.error || 'Failed');
          // remove row
          const row = btn.closest('tr');
          row.parentNode.removeChild(row);
          Toast.fire({ icon:'success', title:'User deleted' });
        } catch (e) {
          Swal.fire({ icon:'error', title:'Delete failed', text: e.message });
        }
      });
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
          // make confirm look danger/red for logout, same as delete
          customClass: { confirmButton: 'btn danger', cancelButton: 'btn', popup: 'swal2-bm' }
        });
        if (res.isConfirmed) {
          window.location.href = logoutLink.getAttribute('href');
        }
      });
    }
  </script>
</body>
</html>
