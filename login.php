<?php
session_start();
include 'connectdb.php';

if (isset($_POST['logIn'])) {
    $userName = trim($_POST['username'] ?? '');
    $passwordRaw = $_POST['password'] ?? '';
    $password = md5($passwordRaw);
    $loginError = false;

    // Captcha removed
    $recaptchaResponse = null;
    $responseData = (object)['success' => true];
    
if (!$responseData->success) {
    // With captcha disabled, this branch will not run
    } else {

    // Query the database for user details (username or email if available)
    $hasEmail = false;
    if ($chk = $conn->query("SHOW COLUMNS FROM `users` LIKE 'gmail'")) { $hasEmail = $chk->num_rows > 0; $chk->close(); }
    if ($hasEmail) {
        $stmt = $conn->prepare("SELECT * FROM users WHERE (username = ? OR gmail = ?) AND password = ? LIMIT 1");
        $stmt->bind_param('sss', $userName, $userName, $password);
    } else {
        $stmt = $conn->prepare("SELECT * FROM users WHERE username = ? AND password = ? LIMIT 1");
        $stmt->bind_param('ss', $userName, $password);
    }
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();

        $_SESSION['user_id'] = $row['id'];
        $_SESSION['username'] = $row['username'];
        // Many pages require this session key
        if (isset($row['unique_id']) && $row['unique_id'] !== null) {
            $_SESSION['unique_id'] = $row['unique_id'];
        } else {
            // Fallback: if unique_id column is missing, use numeric id to keep app functional
            $_SESSION['unique_id'] = $row['id'];
        }
        // Set role if column exists, default to 'user'
        $_SESSION['role'] = isset($row['role']) && $row['role'] ? strtolower($row['role']) : 'user';


        // Store user data in session
        // $_SESSION['username'] = $row['username'];
        // $_SESSION['firstName'] = $row['firstName'];
        // $_SESSION['lastName'] = $row['lastName'];

        $_SESSION['userDetails'] = [
          'username' => $row['username'],
          'firstname' => $row['firstName'],
          'lastname' => $row['lastName'],
          // profile default?
          'profilePicture' => $row['profile_picture'] ?? 'images/default.jpg'
          // profile default?
      ];

        // If admin, go straight to admin dashboard
        if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') {
            header("location: admin_dashboard.php");
            exit();
        }

        // 1) Enforce verification status routing for regular users
        // Check columns
        $hasVerif = false; $hasCor = false; $hasIdF = false; $hasIdB = false;
        $col = $conn->prepare("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME IN ('verification_status','verification_cor','verification_id_front','verification_id_back')");
        if ($col) {
            $col->execute();
            $res = $col->get_result();
            if ($res) {
                while ($r = $res->fetch_assoc()) {
                    if ($r['COLUMN_NAME'] === 'verification_status') $hasVerif = true;
                    if ($r['COLUMN_NAME'] === 'verification_cor') $hasCor = true;
                    if ($r['COLUMN_NAME'] === 'verification_id_front') $hasIdF = true;
                    if ($r['COLUMN_NAME'] === 'verification_id_back') $hasIdB = true;
                }
            }
            $col->close();
        }

        if ($hasVerif) {
            $sql = "SELECT verification_status" .
                   ($hasCor ? ", verification_cor" : "") .
                   ($hasIdF ? ", verification_id_front" : "") .
                   ($hasIdB ? ", verification_id_back" : "") .
                   " FROM users WHERE id = ?";
            $st = $conn->prepare($sql);
            if ($st) {
                $st->bind_param('i', $row['id']);
                $st->execute();
                // bind
                if ($hasCor || $hasIdF || $hasIdB) {
                    $vstatus = $vcor = $vidf = $vidb = null;
                    $ref = new ReflectionClass('mysqli_stmt');
                    $method = $ref->getMethod('bind_result');
                    $bindArgs = [&$vstatus];
                    if ($hasCor) $bindArgs[] = &$vcor;
                    if ($hasIdF) $bindArgs[] = &$vidf;
                    if ($hasIdB) $bindArgs[] = &$vidb;
                    $method->invokeArgs($st, $bindArgs);
                } else {
                    $st->bind_result($vstatus);
                }
                $st->fetch();
                $st->close();

                $vn = strtolower(trim((string)$vstatus));
                $hasDocs = (!empty($vcor)) || (!empty($vidf) && !empty($vidb));
                if ($vstatus === null || $vn === '') {
                    header("location: verification_step1.php");
                    exit();
                }
                if ($vn === 'pending') {
                    $target = $hasDocs ? 'verification_waiting.php' : 'verification_step1.php';
                    header("location: $target");
                    exit();
                }
                if ($vn === 'rejected' || $vn === 'declined') {
                    header("location: verification_step1.php");
                    exit();
                }
                // approved/verified -> continue
            }
        }

        // Decide destination based on whether user has saved preferences
        $goToOnboarding = false;

        // Check if users table has preference columns
        $prefStmt = $conn->prepare("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME IN ('genres','instruments')");
        if ($prefStmt) {
            $prefStmt->execute();
            $prefStmt->store_result();
            $hasPrefCols = $prefStmt->num_rows > 0; // at least one of the columns exists
            $prefStmt->close();

            if ($hasPrefCols) {
                $checkPref = $conn->prepare("SELECT genres, instruments FROM users WHERE id = ?");
                if ($checkPref) {
                    $checkPref->bind_param("i", $row['id']);
                    $checkPref->execute();
                    $checkPref->bind_result($uGenres, $uInstruments);
                    $checkPref->fetch();
                    $checkPref->close();
                    if (empty($uGenres) && empty($uInstruments)) {
                        $goToOnboarding = true;
                    }
                }
            } else {
                // Fallback: if not onboarded this session, show onboarding once
                if (empty($_SESSION['onboarded'])) {
                    $goToOnboarding = true;
                }
            }
        }

        // Determine destination then honor optional safe ?next param
        $dest = $goToOnboarding ? "onboarding.php" : "dashboard.php";
        if (!empty($_GET['next'])) {
            $n = $_GET['next'];
            // Only allow relative in-app paths (prevent open redirects)
            if (strpos($n, 'http://') !== 0 && strpos($n, 'https://') !== 0 && strpos($n, '//') !== 0) {
                // normalize
                $dest = ltrim($n, '/');
            }
        }
        header("location: " . $dest);
        exit();
    } else {
        // invalid login
        $loginError = true;
    }
    if (isset($stmt)) { $stmt->close(); }
  }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>BandMate | Login</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700&display=swap">
  <style>
    :root {
      --bg: #0b0f14;
      --text: #e7eef7;
      --muted: #a7b4c8;
      --card: #121823;
      --line: rgba(255,255,255,.08);
      --accent: #6ee7b7;
      --accent-2: #60a5fa;
      --ring: rgba(110,231,183,.25);
    }
    * { box-sizing: border-box; }
    html, body { height: 100%; }
    body {
      margin: 0;
      font-family: 'Poppins', system-ui, -apple-system, Segoe UI, Roboto, Arial, sans-serif;
      color: var(--text);
      background:
        radial-gradient(1200px 800px at -10% -20%, rgba(96,165,250,.15), transparent 60%),
        radial-gradient(1000px 700px at 110% -10%, rgba(110,231,183,.12), transparent 60%),
        radial-gradient(900px 700px at 50% 120%, rgba(245,158,11,.10), transparent 60%),
        var(--bg);
      display: grid; place-items: center;
      -webkit-font-smoothing: antialiased;
      -moz-osx-font-smoothing: grayscale;
      padding: 24px;
    }
    .nav { position: fixed; top: 0; left: 0; right: 0; padding: 16px 24px; display: flex; justify-content: space-between; align-items: center; background: rgba(11,15,20,.5); border-bottom: 1px solid var(--line); backdrop-filter: blur(8px); }
    .brand { display: flex; gap: 10px; align-items: center; font-weight: 700; }
    .brand i { color: var(--accent-2); }
    .login-container { width: 100%; max-width: 420px; background: linear-gradient(180deg, rgba(255,255,255,.06), rgba(255,255,255,.02)); border: 1px solid var(--line); border-radius: 16px; box-shadow: 0 12px 30px -20px rgba(0,0,0,.8); padding: 28px; margin-top: 64px; }
    .logo { text-align: center; margin-bottom: 18px; }
    .logo h1 { font-size: 1.8rem; margin: 0; }
    .logo h1 .accent { color: var(--accent-2); font-weight: 700; }
    .logo p { color: var(--muted); font-size: .95rem; margin-top: 6px; }
    label { font-size: .9rem; color: var(--text); margin-bottom: 6px; display: block; }
    .form-control { width: 100%; padding: 12px 14px; border-radius: 10px; border: 1px solid var(--line); background: rgba(255,255,255,.04); color: var(--text); outline: none; transition: .2s; }
    .form-control:focus { border-color: rgba(96,165,250,.45); box-shadow: 0 0 0 3px rgba(96,165,250,.15); }
    .password-container { position: relative; }
    .toggle-password { position: absolute; right: 12px; top: 50%; transform: translateY(-50%); cursor: pointer; color: var(--muted); }
    .btn { width: 100%; padding: 12px 16px; border-radius: 12px; border: none; font-weight: 700; cursor: pointer; transition: .2s; margin-top: 8px; }
    .btn.primary { background: linear-gradient(135deg, var(--accent-2), var(--accent)); color: #0b0f14; box-shadow: 0 8px 22px -10px var(--ring); }
    .btn.primary:hover { filter: brightness(1.05); transform: translateY(-1px); }
    .links { display: flex; justify-content: space-between; margin-top: 12px; font-size: .9rem; }
    .links a { color: var(--muted); }
    .links a:hover { color: var(--text); }
    .signup-link { text-align: center; margin-top: 16px; color: var(--muted); }
    .signup-link a { color: var(--accent-2); }
    @media (max-width: 480px) { .login-container { padding: 20px; } }
  </style>
</head>
<body>
  <header class="nav">
    <div class="brand"><i class="fa-solid fa-music"></i> <span>BandMate</span></div>
    <div><a href="landingpage.php" style="color: var(--muted); text-decoration: none;">Back to Site</a></div>
  </header>
  <div class="login-container">
    <div class="logo">
      <h1><span class="accent">Welcome back</span></h1>
      <p>Log in to your account</p>
    </div>
    <?php if (!empty($loginError)): ?>
      <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
      <script>
        document.addEventListener('DOMContentLoaded', function(){
          Swal.fire({
            icon: 'error',
            title: 'Login failed',
            text: 'Invalid username/email or password. Please try again.',
            confirmButtonColor: '#30DFAB'
          });
        });
      </script>
    <?php endif; ?>
    <form action="login.php" method="POST">
      <div class="form-group">
        <label for="username">Username</label>
        <input type="text" id="username" name="username" class="form-control" placeholder="Enter your username" required>
      </div>
      
      <div class="form-group">
        <label for="password">Password</label>
        <div class="password-container">
          <input type="password" id="password" name="password" class="form-control" placeholder="Enter your password" required>
          <i class="toggle-password fas fa-eye" onclick="togglePasswordVisibility()"></i>
        </div>
      </div>
      
      
      
      <button type="submit" name="logIn" class="btn primary">Log In</button>
      
      <div class="links">
        <a href="#">Forgot password?</a>
        <a href="#">Need help?</a>
      </div>
    </form>
    
    <div class="signup-link">
      Don't have an account? <a href="signup.php">Create one</a>
    </div>
  </div>

  <script>
    function togglePasswordVisibility() {
      const passwordInput = document.getElementById('password');
      const icon = document.querySelector('.toggle-password');
      
      if (passwordInput.type === 'password') {
        passwordInput.type = 'text';
        icon.classList.remove('fa-eye');
        icon.classList.add('fa-eye-slash');
      } else {
        passwordInput.type = 'password';
        icon.classList.remove('fa-eye-slash');
        icon.classList.add('fa-eye');
      }
    }
  </script>
</body>
</html>