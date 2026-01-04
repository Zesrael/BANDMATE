<?php
session_start();
require_once 'connectdb.php';

// Any logged-in user can access settings
if (empty($_SESSION['username'])) { header('Location: login.php'); exit(); }

// Get current admin profile (by session username if available)
$admin = ['username' => 'admin', 'email' => ''];
if (!empty($_SESSION['username'])) {
  $u = $_SESSION['username'];
  if ($stmt = $conn->prepare("SELECT username, email FROM users WHERE username = ? LIMIT 1")) {
    $stmt->bind_param('s', $u);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($row = $res->fetch_assoc()) { $admin = $row; }
    $stmt->close();
  }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>BandMate | Admin Settings</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap">
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <style>
    :root { --sidebar:#111827; --sidebar-active:#0b1220; --text:#111827; --muted:#6b7280; --card:#ffffff; --bg:#f3f4f6; --border:#e5e7eb; --primary:#30DFAB; --danger:#ef4444; --warning:#f59e0b; --success:#10b981; }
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

    .panel{background:var(--card);border:1px solid var(--border);border-radius:12px; overflow:hidden; max-width: 720px; margin: 0 auto; box-shadow: 0 6px 18px rgba(0,0,0,.04)}
    .panel header{display:flex;align-items:center;gap:10px;padding:12px 14px;border-bottom:1px solid var(--border);font-weight:600; background:#fafafa}
    .panel .row{display:grid;grid-template-columns:200px 1fr;align-items:center;gap:0;border-top:1px solid var(--border)}
    .panel .row:first-of-type{border-top:none}
    .panel .cell{padding:10px 14px}
    .muted{color:#6b7280}
    .stack-sm{display:flex;gap:10px;align-items:center}
    .field{display:flex;align-items:center;gap:10px; width:100%; max-width: 420px}
    .input{flex:1; min-width: 0; padding:10px 12px;border:1px solid var(--border);border-radius:8px; font-size:13px; background:#fff}
    .input:focus{outline:none; border-color:#c7f0e4; box-shadow:0 0 0 3px rgba(48,223,171,.15)}
    .btn{padding:8px 12px;border:1px solid var(--border);border-radius:8px;background:#fff;cursor:pointer; font-size:13px; transition: all .15s ease}
    .btn:hover{background:#f8fafc}
    .btn.primary{background: rgba(17,24,39,.06); border-color: var(--sidebar); color: var(--sidebar)}
    .btn.primary:hover{background: rgba(17,24,39,.12)}
    .btn.danger{ border-color:#fecaca; color:#b91c1c; }
    .note{font-size:12px;color:#6b7280}
    .input-wrap{position:relative; flex:1}
    .input-wrap .toggle-eye{position:absolute; right:8px; top:50%; transform:translateY(-50%); width:34px; height:34px; display:inline-flex; align-items:center; justify-content:center; border:1px solid var(--border); background:#fff; border-radius:8px; cursor:pointer; color:#374151}
    .input-wrap .toggle-eye:hover{background:#f8fafc}
    @media (max-width:680px){
      .panel{margin:0 8px}
      .panel .row{grid-template-columns:140px 1fr}
      .field{max-width:100%}
    }

    /* SweetAlert2 theme */
    .swal2-popup.swal2-bm { border-radius: 16px; border:1px solid var(--border); box-shadow: 0 12px 30px rgba(0,0,0,.12); }
    .swal2-title { font-family: inherit; font-weight: 700; color: var(--text); }
    .swal2-html-container { color: var(--muted); font-size: 14px; }
    .swal2-actions { gap: 10px; }
    .swal2-actions .btn { padding:8px 14px; border-radius:10px; border:1px solid var(--border); background:#fff; }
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
        <a href="admin_reports.php"><i class="fa-solid fa-triangle-exclamation"></i> Reports</a>
        <a class="active" href="admin_settings.php"><i class="fa-solid fa-gear"></i> Settings</a>
      </nav>
    </aside>

    <main class="content">
      <div class="topbar">
        <div class="title"><i class="fa-solid fa-screwdriver-wrench" style="margin-right:8px"></i> Settings</div>
        <div class="top-actions">
          <a href="logout.php" class="logout-link"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
        </div>
      </div>

      <section class="panel">
        <header><i class="fa-solid fa-user-gear"></i> Profile Settings</header>
        <div class="row">
          <div class="cell muted"><i class="fa-solid fa-user" style="margin-right:6px"></i> Admin name:</div>
          <div class="cell" id="cell-username"><?php echo htmlspecialchars($admin['username']); ?></div>
        </div>
        <div class="row">
          <div class="cell muted"><i class="fa-solid fa-envelope" style="margin-right:6px"></i> Email</div>
          <div class="cell">
            <div class="field">
              <input class="input" id="email" type="email" value="<?php echo htmlspecialchars($admin['email']); ?>" placeholder="admin@email.com" />
              <button class="btn primary" id="saveEmail">Save</button>
            </div>
            <div class="note">We’ll only use this for account recovery and notifications.</div>
          </div>
        </div>
        <div class="row">
          <div class="cell muted"><i class="fa-solid fa-key" style="margin-right:6px"></i> Change Password</div>
          <div class="cell">
            <div class="field">
              <div class="input-wrap">
                <input class="input" id="pwd1" type="password" placeholder="New password" />
                <button type="button" class="toggle-eye" data-target="pwd1" aria-label="Show password"><i class="fa-regular fa-eye"></i></button>
              </div>
              <div class="input-wrap">
                <input class="input" id="pwd2" type="password" placeholder="Confirm password" />
                <button type="button" class="toggle-eye" data-target="pwd2" aria-label="Show password"><i class="fa-regular fa-eye"></i></button>
              </div>
              <button class="btn primary" id="savePwd">Change</button>
            </div>
          </div>
        </div>
      </section>
    </main>
  </div>

  <script>
    // SweetAlert2 helpers
    const Toast = Swal.mixin({ toast:true, position:'top-end', showConfirmButton:false, timer:2000, timerProgressBar:true });
    const Confirm = Swal.mixin({ buttonsStyling:false, customClass:{ popup:'swal2-bm', confirmButton:'btn primary', cancelButton:'btn' } });

    async function postAction(data){
      const form = new URLSearchParams();
      Object.entries(data).forEach(([k,v]) => form.append(k,v));
      const res = await fetch('admin_settings_action.php', { method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body: form.toString() });
      return res.json();
    }

    document.getElementById('saveEmail').addEventListener('click', async () => {
      const email = document.getElementById('email').value.trim();
      if(!email) { Swal.fire({ icon:'warning', title:'Email is required' }); return; }
      try{
        const out = await postAction({ action:'set_email', email });
        if(!out.ok) throw new Error(out.error||'Failed');
        Toast.fire({ icon:'success', title:'Email updated' });
      }catch(e){ Swal.fire({ icon:'error', title:'Update failed', text: e.message }); }
    });

    document.getElementById('savePwd').addEventListener('click', async () => {
      const p1 = document.getElementById('pwd1').value;
      const p2 = document.getElementById('pwd2').value;
      if(!p1 || !p2) { Swal.fire({ icon:'warning', title:'Enter both passwords' }); return; }
      if(p1 !== p2) { Swal.fire({ icon:'warning', title:'Passwords do not match' }); return; }
      try{
        const out = await postAction({ action:'set_password', password:p1 });
        if(!out.ok) throw new Error(out.error||'Failed');
        document.getElementById('pwd1').value='';
        document.getElementById('pwd2').value='';
        Toast.fire({ icon:'success', title:'Password updated' });
      }catch(e){ Swal.fire({ icon:'error', title:'Update failed', text: e.message }); }
    });

    // Toggle password visibility
    document.querySelectorAll('.toggle-eye').forEach(btn => {
      const targetId = btn.getAttribute('data-target');
      const input = document.getElementById(targetId);
      if (!input) return;
      btn.addEventListener('click', () => {
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.innerHTML = show ? '<i class="fa-regular fa-eye-slash"></i>' : '<i class="fa-regular fa-eye"></i>';
        btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
      });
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
