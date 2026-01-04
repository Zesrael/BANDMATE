<?php
session_start();
include 'connectdb.php';

// Admin gate
$isAdmin = isset($_SESSION['role']) && strtolower($_SESSION['role']) === 'admin';
if (!$isAdmin) { header('Location: login.php'); exit(); }

// Ensure tables exist (safe)
$conn->query("CREATE TABLE IF NOT EXISTS groups_master (
  id INT AUTO_INCREMENT PRIMARY KEY,
  owner_username VARCHAR(255) NOT NULL UNIQUE,
  name VARCHAR(200) NOT NULL,
  description TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$conn->query("CREATE TABLE IF NOT EXISTS group_members (
  id INT AUTO_INCREMENT PRIMARY KEY,
  post_id INT NOT NULL,
  member_username VARCHAR(255) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_mem (post_id, member_username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// JSON actions: delete/update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
  header('Content-Type: application/json');
  $action = $_POST['action'];
  try {
    if ($action === 'delete') {
      $id = (int)($_POST['id'] ?? 0);
      if ($id <= 0) throw new Exception('Invalid ID');
      // Delete band: remove record from groups_master; leave posts/members as-is
      $stmt = $conn->prepare('DELETE FROM groups_master WHERE id = ?');
      $stmt->bind_param('i', $id);
      if (!$stmt->execute()) throw new Exception('Delete failed');
      $stmt->close();
      echo json_encode(['ok' => true]);
      exit();
    }
    if ($action === 'update') {
      $id = (int)($_POST['id'] ?? 0);
      $name = trim((string)($_POST['name'] ?? ''));
      $desc = (string)($_POST['description'] ?? '');
      if ($id <= 0 || $name === '') throw new Exception('Invalid input');
      $stmt = $conn->prepare('UPDATE groups_master SET name = ?, description = ? WHERE id = ?');
      $stmt->bind_param('ssi', $name, $desc, $id);
      if (!$stmt->execute()) throw new Exception('Update failed');
      $stmt->close();
      echo json_encode(['ok' => true]);
      exit();
    }
    echo json_encode(['ok' => false, 'error' => 'unknown_action']);
    exit();
  } catch (Exception $e) {
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    exit();
  }
}

// Pagination and search
$limit = 10;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $limit;
$q = isset($_GET['q']) ? trim($_GET['q']) : '';

$where = '';
$params = [];
$types = '';
if ($q !== '') {
  $where = 'WHERE (gm.name LIKE ? OR gm.owner_username LIKE ?)';
  $like = '%' . $q . '%';
  $params = [$like, $like];
  $types = 'ss';
}

// Total count
$totalRows = 0;
$sqlCount = 'SELECT COUNT(*) AS c FROM groups_master gm ' . $where;
if ($stmt = $conn->prepare($sqlCount)) {
  if ($types) { $stmt->bind_param($types, ...$params); }
  $stmt->execute();
  $res = $stmt->get_result();
  if ($row = $res->fetch_assoc()) { $totalRows = (int)$row['c']; }
  $stmt->close();
}
$totalPages = max(1, (int)ceil($totalRows / $limit));

// Fetch bands with aggregates: member count and posts count
$sql = 'SELECT gm.id, gm.name, gm.description, gm.owner_username, gm.created_at,
        (SELECT COUNT(DISTINCT gm2.member_username)
           FROM posts p2
           JOIN group_members gm2 ON gm2.post_id = p2.id
          WHERE p2.username = gm.owner_username) AS member_count,
        (SELECT COUNT(*) FROM posts p3 WHERE p3.username = gm.owner_username) AS posts_count
        FROM groups_master gm ' . $where . ' ORDER BY gm.created_at DESC LIMIT ? OFFSET ?';

$bands = [];
if ($stmt = $conn->prepare($sql)) {
  if ($types) {
    $types2 = $types . 'ii';
    $params2 = array_merge($params, [$limit, $offset]);
    $stmt->bind_param($types2, ...$params2);
  } else {
    $stmt->bind_param('ii', $limit, $offset);
  }
  $stmt->execute();
  $res = $stmt->get_result();
  while ($row = $res->fetch_assoc()) { $bands[] = $row; }
  $stmt->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>BandMate | Admin Bands</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap">
  <style>
    :root { --sidebar:#111827; --sidebar-active:#0b1220; --text:#111827; --muted:#6b7280; --card:#fff; --bg:#f3f4f6; --border:#e5e7eb; --primary:#30DFAB; --danger:#ef4444; }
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
    .panel{background:var(--card);border:1px solid var(--border);border-radius:12px}
    .panel .header{display:flex;align-items:center;justify-content:space-between;padding:14px 16px;border-bottom:1px solid var(--border)}
    .search{display:flex;gap:10px;align-items:center}
    .search input{padding:10px 12px;border:1px solid var(--border);border-radius:8px;min-width:260px}
    .table{width:100%;border-collapse:collapse}
    .table th,.table td{padding:12px;border-top:1px solid var(--border);text-align:left;font-size:14px}
    .table th{background:#fafafa;color:#6b7280;font-weight:600}
    .icon-btn{width:36px;height:36px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;border:1px solid var(--border);background:#fff;cursor:pointer}
    .icon-btn.delete{color:#ffffff;background:#ef4444;border-color:#ef4444}
    .icon-btn + .icon-btn{margin-left:8px}
    .pagination{display:flex;gap:8px;align-items:center;justify-content:flex-end;padding:12px 16px;border-top:1px solid var(--border)}
    .pagination a,.pagination span{padding:6px 10px;border:1px solid var(--border);border-radius:8px;text-decoration:none;color:#111827;background:#fff;font-size:14px}
    .pagination .disabled{opacity:.5;pointer-events:none}
    .pagination .active{border-color:#c7d2fe;background:#eef2ff}
    /* Modal */
    .modal-backdrop{position:fixed;inset:0;background:rgba(0,0,0,.4);display:none;align-items:center;justify-content:center;z-index:50}
    .modal{width:100%;max-width:520px;background:#fff;border:1px solid var(--border);border-radius:12px;overflow:hidden}
    .modal header{padding:14px 16px;font-weight:600;border-bottom:1px solid var(--border)}
    .modal .body{padding:16px}
    .modal .footer{display:flex;justify-content:flex-end;gap:10px;padding:12px 16px;border-top:1px solid var(--border)}
    .modal label{display:block;font-size:12px;color:#6b7280;margin-top:10px}
    .modal input,.modal textarea{width:100%;padding:10px 12px;border:1px solid var(--border);border-radius:8px;margin-top:6px}
    .btn{padding:8px 14px;border:1px solid var(--border);border-radius:10px;background:#fff;cursor:pointer}
    .btn.primary{border-color:#bbf7d0;color:#065f46}
    .btn.danger{border-color:#fecaca;color:#b91c1c}
  </style>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body>
  <div class="layout">
    <aside class="sidebar">
      <div class="brand">BandMate Admin</div>
      <nav class="nav">
        <a href="admin_dashboard.php"><i class="fa-solid fa-chart-line"></i> Dashboard</a>
        <a href="admin_verification.php"><i class="fa-solid fa-circle-check"></i> Verification</a>
        <a href="admin_posts.php"><i class="fa-regular fa-envelope"></i> Posts</a>
        <a class="active" href="admin_bands.php"><i class="fa-solid fa-people-group"></i> Bands</a>
        <a href="admin_reports.php"><i class="fa-solid fa-triangle-exclamation"></i> Reports</a>
        <a href="admin_settings.php"><i class="fa-solid fa-gear"></i> Settings</a>
      </nav>
    </aside>

    <main class="content">
      <div class="topbar">
        <div class="title"><i class="fa-solid fa-people-group" style="margin-right:8px"></i> Bands Management</div>
        <div><a href="logout.php" class="btn">Logout</a></div>
      </div>

      <section class="panel">
        <div class="header">
          <div style="font-weight:600">All Bands</div>
          <form method="get" class="search" action="admin_bands.php">
            <input type="text" name="q" value="<?php echo htmlspecialchars($q); ?>" placeholder="Search by band or owner..." />
            <button class="btn" type="submit">Search</button>
          </form>
        </div>
        <div style="overflow:auto;">
          <table class="table" id="bandsTable">
            <thead>
              <tr>
                <th>ID</th>
                <th>Name</th>
                <th>Owner</th>
                <th>Members</th>
                <th>Posts</th>
                <th>Created</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($bands as $b): ?>
              <tr data-id="<?php echo (int)$b['id']; ?>">
                <td><?php echo (int)$b['id']; ?></td>
                <td class="band-name"><?php echo htmlspecialchars($b['name']); ?></td>
                <td><?php echo htmlspecialchars($b['owner_username']); ?></td>
                <td><?php echo (int)($b['member_count'] ?? 0); ?></td>
                <td><?php echo (int)($b['posts_count'] ?? 0); ?></td>
                <td><?php echo date('M d, Y', strtotime($b['created_at'])); ?></td>
                <td>
                  <button class="icon-btn" title="Edit" onclick="openEdit(<?php echo (int)$b['id']; ?>, '<?php echo htmlspecialchars(addslashes($b['name'])); ?>', `<?php echo htmlspecialchars($b['description'] ?? '', ENT_QUOTES); ?>`)"><i class="fa-regular fa-pen-to-square"></i></button>
                  <button class="icon-btn delete" title="Delete" onclick="confirmDelete(<?php echo (int)$b['id']; ?>)"><i class="fa-solid fa-trash-can"></i></button>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <div class="pagination">
          <?php $prev = max(1, $page-1); $next = min($totalPages, $page+1); ?>
          <a class="<?php echo ($page<=1)?'disabled':''; ?>" href="admin_bands.php?page=<?php echo $prev; ?>&q=<?php echo urlencode($q); ?>">Prev</a>
          <span class="active">Page <?php echo $page; ?> of <?php echo $totalPages; ?></span>
          <a class="<?php echo ($page>=$totalPages)?'disabled':''; ?>" href="admin_bands.php?page=<?php echo $next; ?>&q=<?php echo urlencode($q); ?>">Next</a>
        </div>
      </section>
    </main>
  </div>

  <!-- Edit Modal -->
  <div id="editModal" class="modal-backdrop">
    <div class="modal">
      <header>Edit Band</header>
      <div class="body">
        <input type="hidden" id="edit_id">
        <label>Name
          <input type="text" id="edit_name" />
        </label>
        <label>Description
          <textarea id="edit_description" rows="4"></textarea>
        </label>
      </div>
      <div class="footer">
        <button class="btn" onclick="closeEdit()">Cancel</button>
        <button class="btn primary" onclick="saveEdit()">Save</button>
      </div>
    </div>
  </div>

  <script>
    const editModal = document.getElementById('editModal');
    const editId = document.getElementById('edit_id');
    const editName = document.getElementById('edit_name');
    const editDesc = document.getElementById('edit_description');

    function openEdit(id, name, desc){
      editId.value = id;
      editName.value = name || '';
      editDesc.value = (desc || '').replace(/\\n/g, '\n');
      editModal.style.display = 'flex';
    }
    function closeEdit(){ editModal.style.display = 'none'; }
    editModal.addEventListener('click', (e)=>{ if(e.target === editModal) closeEdit(); });

    async function postAction(data){
      const form = new URLSearchParams();
      for (const [k,v] of Object.entries(data)) form.append(k, v);
      const res = await fetch('admin_bands.php', { method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body: form.toString() });
      const text = await res.text();
      try { return JSON.parse(text); } catch { throw new Error('Invalid response: '+text.slice(0,200)); }
    }

    async function saveEdit(){
      const id = editId.value;
      const name = editName.value.trim();
      const description = editDesc.value;
      if (!name){ alert('Name is required'); return; }
      try {
        const out = await postAction({ action:'update', id, name, description });
        if (!out.ok) throw new Error(out.error || 'Failed');
        // Update row UI
        const row = document.querySelector(`tr[data-id="${id}"]`);
        if (row) row.querySelector('.band-name').textContent = name;
        closeEdit();
        Swal.fire({ icon:'success', title:'Band updated', timer:1600, showConfirmButton:false });
      } catch (e) {
        Swal.fire({ icon:'error', title:'Update failed', text: e.message });
      }
    }

    async function confirmDelete(id){
      const res = await Swal.fire({
        title: 'Delete this band?',
        text: 'This action cannot be undone.',
        icon: 'warning', showCancelButton: true,
        confirmButtonText: 'Yes, delete', cancelButtonText: 'Cancel'
      });
      if (!res.isConfirmed) return;
      try {
        const out = await postAction({ action:'delete', id });
        if (!out.ok) throw new Error(out.error || 'Failed');
        const row = document.querySelector(`tr[data-id="${id}"]`);
        if (row) row.parentNode.removeChild(row);
        Swal.fire({ icon:'success', title:'Band deleted', timer:1600, showConfirmButton:false });
      } catch (e) {
        Swal.fire({ icon:'error', title:'Delete failed', text: e.message });
      }
    }
  </script>
</body>
</html>
