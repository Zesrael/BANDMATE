<?php 
session_start();
include 'connectdb.php';

if (!isset($_SESSION['username'])) {
  header("location: login.php");
  exit();
}

$username = $_SESSION['username'];

// Handle form submit
$successMsg = '';
$errorMsg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $newFirst = trim($_POST['firstname'] ?? '');
  $newLast = trim($_POST['lastname'] ?? '');
  $newEmail = trim($_POST['email'] ?? '');
  $newPhone = trim($_POST['phonenumber'] ?? '');
  $newUsername = trim($_POST['username'] ?? '');
  $newPassword = $_POST['password'] ?? '';
  $newPassword2 = $_POST['confirm_password'] ?? '';

  if ($newFirst === '' || $newLast === '' || $newEmail === '' || $newUsername === '') {
    $errorMsg = 'Please fill in First Name, Last Name, Email, and Username.';
  } else if ($newPassword !== '' && $newPassword !== $newPassword2) {
    $errorMsg = 'Passwords do not match.';
  } else {
    // If username changed, ensure unique
    if ($newUsername !== $username) {
      $chk = $conn->prepare("SELECT 1 FROM users WHERE username=? LIMIT 1");
      if ($chk) {
        $chk->bind_param('s', $newUsername);
        $chk->execute();
        $chk->store_result();
        if ($chk->num_rows > 0) { $errorMsg = 'Username is already taken.'; }
        $chk->close();
      }
    }

    if ($errorMsg === '') {
      if ($newPassword !== '') {
        $hashed = md5($newPassword); // keep consistent with current codebase
        $sql = "UPDATE users SET firstname=?, lastname=?, email=?, phonenumber=?, username=?, password=? WHERE username=?";
        $st = $conn->prepare($sql);
        $st->bind_param('sssssss', $newFirst, $newLast, $newEmail, $newPhone, $newUsername, $hashed, $username);
      } else {
        $sql = "UPDATE users SET firstname=?, lastname=?, email=?, phonenumber=?, username=? WHERE username=?";
        $st = $conn->prepare($sql);
        $st->bind_param('ssssss', $newFirst, $newLast, $newEmail, $newPhone, $newUsername, $username);
      }
      if ($st && $st->execute()) {
        if ($newUsername !== $username) {
          $_SESSION['username'] = $newUsername;
          $username = $newUsername;
        }
        $successMsg = 'Profile updated successfully.';
      } else {
        $errorMsg = 'Failed to update profile.';
      }
      if ($st) $st->close();
    }
  }
}

// Fetch current values for display
$stmt = $conn->prepare("SELECT firstname, lastname, email, phonenumber, username, profile_picture FROM users WHERE username = ?");
$stmt->bind_param("s", $username);
$stmt->execute();
$stmt->bind_result($firstName, $lastName, $email, $phone, $curUsername, $profilePicture);
$stmt->fetch();
$stmt->close();

$defaultProfilePicture = "images/default.jpg";
$profilePicture = $profilePicture ? $profilePicture : $defaultProfilePicture;
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap">
  <title>Edit Profile | BandMate</title>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <style>
    :root {
      --primary-color: #4361ee;
      --primary-dark: #3a56d4;
      --text-color: #2b2d42;
      --light-gray: #f8f9fa;
      --medium-gray: #e9ecef;
      --dark-gray: #6c757d;
      --border-color: #e1e1e1;
      --card-bg: #ffffff;
      --section-bg: #f5f7fa;
    }
    
    * {
      margin: 0;
      padding: 0;
      box-sizing: border-box;
    }
    
    body {
      font-family: 'Poppins', sans-serif;
      background-color: var(--section-bg);
      color: var(--text-color);
      line-height: 1.6;
    }

    .header-bar {
      color: #e7eef7;
      padding: 15px 20px;
      display: flex;
      align-items: center;
      position: sticky;
      top: 0;
      z-index: 100;
      box-shadow: 0 2px 10px rgba(0, 0, 0, 0.22);
      background: linear-gradient(90deg, rgba(9,12,17,.9), rgba(11,15,20,.72) 40%, rgba(14,20,25,.78));
      border-bottom: 1px solid rgba(255,255,255,.06);
    }

    .back-button {
      color: #e7eef7;
      text-decoration: none;
      font-weight: 500;
      display: flex;
      align-items: center;
      gap: 8px;
      transition: opacity 0.2s;
    }

    .back-button:hover {
      opacity: 0.8;
    }

    .back-button i {
      font-size: 18px;
    }

    .profile-container {
      max-width: 800px;
      margin: 20px auto;
      padding: 0 20px;
    }

    .profile-card {
      background-color: var(--card-bg);
      border-radius: 12px;
      box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
      padding: 20px;
      margin-bottom: 20px;
      display: flex;
      align-items: center;
    }

    .profile-avatar {
      width: 100px;
      height: 100px;
      border-radius: 50%;
      object-fit: cover;
      border: 3px solid white;
      box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
      margin-right: 20px;
    }

    .profile-info h2 {
      font-size: 24px;
      font-weight: 600;
      margin-bottom: 5px;
    }

    .profile-info p {
      color: var(--dark-gray);
      font-size: 14px;
    }

    .settings-container {
      background-color: var(--card-bg);
      border-radius: 12px;
      box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
      overflow: hidden;
    }

    .settings-item {
      display: flex;
      align-items: center;
      padding: 18px 20px;
      border-bottom: 1px solid var(--border-color);
      text-decoration: none;
      color: var(--text-color);
      transition: background-color 0.2s;
    }

    .settings-item:last-child {
      border-bottom: none;
    }

    .settings-item:hover {
      background-color: var(--light-gray);
    }

    .settings-icon {
      width: 40px;
      height: 40px;
      border-radius: 50%;
      background-color: rgba(67, 97, 238, 0.1);
      display: flex;
      align-items: center;
      justify-content: center;
      margin-right: 15px;
      color: var(--primary-color);
      font-size: 18px;
    }

    .settings-details {
      flex: 1;
    }

    .settings-details h3 {
      font-size: 16px;
      font-weight: 500;
      margin-bottom: 3px;
    }

    .settings-details p {
      font-size: 13px;
      color: var(--dark-gray);
    }

    .settings-arrow {
      color: var(--dark-gray);
      font-size: 14px;
    }

    @media (max-width: 600px) {
      .profile-card {
        flex-direction: column;
        text-align: center;
        padding: 25px 20px;
      }
      
      .profile-avatar {
        margin-right: 0;
        margin-bottom: 15px;
      }
      
      .profile-info {
        text-align: center;
      }
    }
    .form { max-width: 800px; margin: 0 auto 24px; background:#fff; border-radius:12px; box-shadow:0 4px 12px rgba(0,0,0,.05); padding:20px; }
    .row { display:flex; gap:12px; }
    .row > div { flex:1; }
    label { display:block; font-size:13px; color:#6c757d; margin-bottom:6px; }
    input[type=text], input[type=email], input[type=password] { width:100%; padding:10px 12px; border:1px solid var(--border-color); border-radius:8px; }
    /* Make some inputs narrower when needed */
    input.narrow { max-width: 300px; }
    .actions { margin-top:14px; display:flex; gap:10px; }
    .btn { background:#6c757d; color:#fff; border:none; padding:10px 14px; border-radius:8px; cursor:pointer; font-weight:600; }
    .btn:hover { filter: brightness(0.95); }
    .btn.secondary { background:#eef3f3; color:#173136; border:1px solid #e0e0e0; }
    .msg { margin: 10px auto; max-width:800px; }
    .msg .ok { background:#e6fbf4; color:#0f5132; border:1px solid #badbcc; padding:10px 12px; border-radius:8px; }
    .msg .err { background:#fdecec; color:#842029; border:1px solid #f5c2c7; padding:10px 12px; border-radius:8px; }
  </style>
</head>
<body>
  <div class="header-bar">
    <a href="profile.php" class="back-button">
      <i class="fas fa-arrow-left"></i>
      <span>Edit Profile</span>
    </a>
  </div>
  
  <div class="profile-container">
    <div class="profile-card">
      <img id="profileImage" src="<?php echo htmlspecialchars($profilePicture); ?>" alt="Profile Picture" class="profile-avatar">
      <div class="profile-info">
        <h2><?php echo htmlspecialchars($firstName . ' ' . $lastName); ?></h2>
        <p>Update your profile information</p>
      </div>
    </div>
    

    <form class="form" method="post" action="">
      <div class="row">
        <div>
          <label>First Name</label>
          <input type="text" name="firstname" value="<?php echo htmlspecialchars($firstName); ?>" required>
        </div>
        <div>
          <label>Last Name</label>
          <input type="text" name="lastname" value="<?php echo htmlspecialchars($lastName); ?>" required>
        </div>
      </div>
      <div class="row" style="margin-top:10px;">
        <div>
          <label>Email</label>
          <input type="email" name="email" value="<?php echo htmlspecialchars($email); ?>" required>
        </div>
        <div>
          <label>Contact Number</label>
          <input type="text" name="phonenumber" value="<?php echo htmlspecialchars($phone); ?>">
        </div>
      </div>
      <div class="row" style="margin-top:10px;">
        <div>
          <label>Username</label>
          <input type="text" class="narrow" name="username" value="<?php echo htmlspecialchars($curUsername); ?>" required>
        </div>
      </div>
      <div class="row" style="margin-top:10px;">
        <div>
          <label>New Password</label>
          <input type="password" name="password" placeholder="New password">
        </div>
        <div>
          <label>Confirm New Password</label>
          <input type="password" name="confirm_password" placeholder="Confirm new password">
        </div>
      </div>
      <div class="actions">
        <button type="submit" class="btn">Save Changes</button>
        <a href="profile.php" class="btn secondary">Back</a>
      </div>
    </form>
  </div>
  <script>
    // SweetAlert2 helpers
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

    // Inline profile picture upload (same endpoint)
    document.addEventListener('DOMContentLoaded', function(){
      // Show save result as toast
      const hadSuccess = <?php echo json_encode(!empty($successMsg)); ?>;
      const hadError = <?php echo json_encode(!empty($errorMsg)); ?>;
      if (hadSuccess) showToast('success', 'Profile updated successfully.');
      if (hadError) showToast('error', 'Failed to update profile.');

      const avatar = document.getElementById('profileImage');
      // Click to trigger file input
      const hidden = document.createElement('input');
      hidden.type = 'file';
      hidden.accept = 'image/*';
      hidden.style.display = 'none';
      document.body.appendChild(hidden);
      avatar.style.cursor = 'pointer';
      avatar.addEventListener('click', ()=> hidden.click());
      hidden.addEventListener('change', function(){
        if (this.files && this.files[0]) {
          const fd = new FormData();
          fd.append('profile_picture', this.files[0]);
          fetch('upload_profile.php', { method:'POST', body: fd })
            .then(r=>r.json()).then(data=>{
              if (data.success && data.newImageUrl) {
                avatar.src = data.newImageUrl;
                showToast('success', 'Profile photo updated.');
              } else {
                showToast('error', 'Failed to upload image.');
              }
            }).catch(()=> showToast('error', 'Failed to upload image.'));
        }
      });
    });
  </script>
</body>
</html>