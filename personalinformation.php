<?php 
session_start();
include 'connectdb.php';

if (!isset($_SESSION['username'])) {
  header("location: login.php");
  exit();
}

$username = $_SESSION['username'];

// Ensure gender column exists (safe alter)
$conn->query("ALTER TABLE users ADD COLUMN IF NOT EXISTS gender VARCHAR(20) NULL");

// Handle form submission
$successMsg = '';
$errorMsg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $newFirst = trim($_POST['firstname'] ?? '');
  $newLast = trim($_POST['lastname'] ?? '');
  $newEmail = trim($_POST['email'] ?? '');
  $newPhone = trim($_POST['phonenumber'] ?? '');
  $newGender = trim($_POST['gender'] ?? '');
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
        $hashed = md5($newPassword); // NOTE: keep consistent with existing codebase
        $sql = "UPDATE users SET firstname=?, lastname=?, email=?, phonenumber=?, gender=?, username=?, password=? WHERE username=?";
        $st = $conn->prepare($sql);
        $st->bind_param('ssssssss', $newFirst, $newLast, $newEmail, $newPhone, $newGender, $newUsername, $hashed, $username);
      } else {
        $sql = "UPDATE users SET firstname=?, lastname=?, email=?, phonenumber=?, gender=?, username=? WHERE username=?";
        $st = $conn->prepare($sql);
        $st->bind_param('sssssss', $newFirst, $newLast, $newEmail, $newPhone, $newGender, $newUsername, $username);
      }
      if ($st && $st->execute()) {
        // If username changed, update session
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

// Fetch current values for form
$stmt = $conn -> prepare("SELECT firstname, lastname, email, phonenumber, gender, username, profile_picture FROM users WHERE username = ?");
$stmt -> bind_param("s", $username);
$stmt -> execute();
$stmt -> bind_result($firstName, $lastName, $email, $phone, $gender, $curUsername, $profilePicture);
$stmt -> fetch();
$stmt -> close();

$defaultProfilePicture = "images/default.jpg";
$profilePicture = $profilePicture ? $profilePicture : $defaultProfilePicture;
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap">
  <title>Edit Personal Information</title>

  <style>
    * {
      font-family: 'Poppins', sans-serif;
    }

    .edit-profile {
        width: 100%;
        margin-left: -8px;
        margin-top: -8px;
        display: inline-flex;
        align-items: center;
        font-weight: bold;
        font-size: 16px;
        color: #FFFFFF;
        text-decoration: none;
        background-color: black;
        padding: 10px;
    }

    .camera {
      color: red;
      font-size: 30px;
      margin-left: -60px;
      margin-top: 170px;
    }

    .header {
      margin: 20px 20px;
      display: flex;
      justify-content: center;
      align-items: center;
    }
    .form { max-width: 720px; margin: 0 auto; background:#fff; border-radius:12px; box-shadow: 0 4px 12px rgba(0,0,0,.08); padding: 20px; }
    .row { display:flex; gap:12px; }
    .row > div { flex:1; }
    label { display:block; font-size:13px; color:#6b7b7e; margin-bottom:6px; }
    input[type=text], input[type=email], input[type=password] { width:100%; padding:10px 12px; border:1px solid #E0E0E0; border-radius:8px; }
    .actions { margin-top:14px; display:flex; gap:10px; }
    .btn { background:#30DFAB; color:#173136; border:none; padding:10px 14px; border-radius:8px; cursor:pointer; font-weight:600; }
    .msg { margin: 10px auto; max-width:720px; }
    .msg .ok { background:#e6fbf4; color:#0f5132; border:1px solid #badbcc; padding:10px 12px; border-radius:8px; }
    .msg .err { background:#fdecec; color:#842029; border:1px solid #f5c2c7; padding:10px 12px; border-radius:8px; }
  </style>

</head>
<body>
<a href="editprofile.php" class="edit-profile"><i class="fa-solid fa-arrow-left"></i>&nbsp;Edit Profile</a>

<div class="container">
  <div class="header">
    <img id="profileImage" src="<?php echo htmlspecialchars($profilePicture); ?>" width="150" height="150" style="border-radius: 50%;">
    <label for="fileInput">
      <i class="fa-solid fa-camera camera" style="cursor: pointer;"></i>
    </label>
    <input type="file" id="fileInput" style="display: none;" accept="image/*">
  </div>
  <?php if ($successMsg): ?><div class="msg"><div class="ok"><?php echo htmlspecialchars($successMsg); ?></div></div><?php endif; ?>
  <?php if ($errorMsg): ?><div class="msg"><div class="err"><?php echo htmlspecialchars($errorMsg); ?></div></div><?php endif; ?>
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
        <label>Gender</label>
        <div style="display:flex; gap:10px;">
          <label><input type="radio" name="gender" value="Female" <?php echo ($gender==='Female')?'checked':''; ?>> Female</label>
          <label><input type="radio" name="gender" value="Male" <?php echo ($gender==='Male')?'checked':''; ?>> Male</label>
          <label><input type="radio" name="gender" value="Other" <?php echo ($gender==='Other')?'checked':''; ?>> Other</label>
        </div>
      </div>
      <div>
        <label>Username</label>
        <input type="text" name="username" value="<?php echo htmlspecialchars($curUsername); ?>" required>
      </div>
    </div>
    <div class="row" style="margin-top:10px;">
      <div>
        <label>Password</label>
        <input type="password" name="password" placeholder="Leave blank to keep current">
      </div>
      <div>
        <label>Confirm Password</label>
        <input type="password" name="confirm_password" placeholder="Confirm new password">
      </div>
    </div>
    <div class="actions">
      <button type="submit" class="btn">Save Changes</button>
      <a class="btn" href="editprofile.php" style="background:#eef3f3;">Back</a>
    </div>
  </form>
</div>

<script>
  document.getElementById("fileInput").addEventListener('change', function() {
    if (this.files && this.files[0]) {
      let formData  = new FormData();
      formData.append("profile_picture", this.files[0]);

      fetch("upload_profile.php", {
        method: "POST",
        body: formData
      })
      .then(response => response.json())
      .then(data => {
        if (data.success) {
          document.getElementById("profileImage").src = data.newImageUrl;
        } else {
          alert("Failed to upload image.");
        }
      })
      .catch(error => console.error("Error:", error));
    }
  })
</script>
</body>
</html>