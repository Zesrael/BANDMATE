<?php
session_start();
require_once 'connectdb.php';

// Require login
if (!isset($_SESSION['unique_id']) || !isset($_SESSION['username'])) {
  header('Location: login.php');
  exit();
}

// Determine which user's lists to view: ?username= optional, defaults to logged-in user
$viewUsername = isset($_GET['username']) ? trim($_GET['username']) : $_SESSION['username'];
// Always resolve the user ID from the username to avoid mismatch
if ($stmt = $conn->prepare("SELECT unique_id FROM users WHERE username = ? LIMIT 1")) {
  $stmt->bind_param('s', $viewUsername);
  $stmt->execute();
  $stmt->bind_result($uid);
  if ($stmt->fetch()) {
    $viewUserId = (int)$uid;
  } else {
    http_response_code(404);
    echo "User not found: @" . htmlspecialchars($viewUsername);
    exit();
  }
  $stmt->close();
}

// Fetch following (people the viewed user follows, accepted only)
$following = [];
if ($stmt = $conn->prepare("SELECT u.unique_id, u.username, u.firstname, u.lastname, u.profile_picture
                             FROM follow_users f
                             JOIN users u ON u.unique_id = f.following_id
                             WHERE f.follower_id = ? AND f.status = 1 AND f.follower_id <> f.following_id
                             ORDER BY u.firstname, u.lastname")) {
  $stmt->bind_param('i', $viewUserId);
  $stmt->execute();
  $res = $stmt->get_result();
  while ($row = $res->fetch_assoc()) { $following[] = $row; }
  $stmt->close();
}

// Fetch followers (for the count on the toggle)
$followers = [];
if ($stmt = $conn->prepare("SELECT u.unique_id FROM follow_users f JOIN users u ON u.unique_id = f.follower_id WHERE f.following_id = ? AND f.status = 1 AND f.follower_id <> f.following_id")) {
  $stmt->bind_param('i', $viewUserId);
  $stmt->execute();
  $res = $stmt->get_result();
  while ($row = $res->fetch_assoc()) { $followers[] = $row; }
  $stmt->close();
}

$followersCount = count($followers);
$followingCount = count($following);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap">
  <title>Following - @<?php echo htmlspecialchars($viewUsername); ?></title>

  <style>
    * {
      margin: 0;
      padding: 0;
      box-sizing: border-box;
    }

    body {
      font-family: 'Poppins', sans-serif;
    }

    .navbar {
      display: flex;
      align-items: center;
      background-color: #30DFAB;
      padding: 10px 20px;
      position: relative;
    }

    .navbar .logo {
      font-size: 24px;
      font-weight: bold;
      color: #000000;
      flex: 1;
    }

    .navbar .icons {
      display: flex;
      gap: 50px;
      position: absolute;
      left: 50%;
      transform: translate(-50%);
    }

    .navbar .icons i {
      font-size: 25px;
      width: 50px;
      cursor: pointer;
      color: #000000;
    }

    .toggle-wrapper {
      display: flex;
      justify-content: center;
      width: 100%;
      margin-top: 10px;
    }

    .toggle-container {
      display: flex;
      width: 250px;
      border-radius: 25px;
      overflow: hidden;
      border: 2px solid #000000;
    }

    .toggle-button {
      flex: 1;
      padding: 10px;
      text-align: center;
      font-weight: bold;
      cursor: pointer;
    }

    .followers {
      background-color: #FFFFFFFF;
      border-radius: 25px 0 0 25px;
    }

    .followers a {
      text-decoration: none;
      color: #000000;
    }

    .following {
      background-color: #D9D9D9;
      border-radius: 0 25px 25px 0;
    }

    .following a {
      text-decoration: none;
      color: #000000;
    }

    .parent-container {
      display: flex;
      justify-content: center;
      align-items: center;
    }

    .followers-container {
      width: 100vh;
      height: 70vh;
      background-color: #E5E5E5;
      padding: 20px;
      border-radius: 15px;
      box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);
      margin-top: 5px;
    }

    .followers-header {
      font-weight: bold;
      display: flex;
      align-items: center;
      gap: 10px;
      margin-bottom: 15px;
    }

    .followers-header {
      display: flex;
      padding: 10px;
      margin-bottom: 15px;
    }

    .followers-header i{
      font-size: 25px;
      color: #000000;
    }

    .follower-card {
      display: flex;
      align-items: center;
      background: #FFFFFFFF;
      padding: 10px;
      border-radius: 15px;
      box-shadow: 0 2px 5px rgba(0, 0, 0, 0.5);
      margin-bottom: 15px;
    }

    .follower-card i {
      font-size: 30px;
      color: #000000;
      margin-right: 10px;
    }

    .follower-name  {
      font-weight: bold;
    }

    .no-followers {
      text-align: center;
      font-weight: bold;
      color: #000000;
      margin-top: 100px;
    }

    @media (max-width: 600px) {
      .navbar {
        flex-direction: column;
        align-items: center;
      }
      .icons {
        margin-top: 10px;
      }
      .toggle-container {
        width: 90%;
      }

      .navbar .logo {
        padding-top: 30px;
      }
    }
  </style>
</head>
<body>
  <?php include 'component/navs.php'; ?>

  <div class="toggle-wrapper">
    <div class="toggle-container">
      <div class="toggle-button followers"><a href="contact.php?username=<?php echo urlencode($viewUsername); ?>"><?php echo (int)$followersCount; ?> Followers</a></div>
      <div class="toggle-button following"><?php echo (int)$followingCount; ?> Following</div>
    </div>
  </div>

  <div class="parent-container">
    <div class="followers-container">
      <div class="followers-header">
        <i class="fa-solid fa-user-check"></i><h4>Following</h4>
      </div>

      <?php if (empty($following)): ?>
        <div class="no-followers">@<?php echo htmlspecialchars($viewUsername); ?> is not following anyone</div>
      <?php else: ?>
        <?php foreach ($following as $u): ?>
          <div class="follower-card">
            <img src="<?php echo htmlspecialchars($u['profile_picture'] ?: 'images/default.jpg'); ?>" alt="Avatar" style="width:36px;height:36px;border-radius:50%;object-fit:cover;margin-right:10px;">
            <div>
              <div class="follower-name"><?php echo htmlspecialchars(trim(($u['firstname'] ?: '') . ' ' . ($u['lastname'] ?: '')) ?: '@' . $u['username']); ?></div>
              <div style="font-size:12px;color:#666;">@<?php echo htmlspecialchars($u['username']); ?></div>
            </div>
            <div style="margin-left:auto; display:flex; gap:8px;">
              <a href="userprofile.php?username=<?php echo urlencode($u['username']); ?>" style="text-decoration:none;background:#f1f3f5;border:1px solid #e9ecef;border-radius:8px;padding:6px 10px;color:#173136;">View</a>
              <a href="message.php?username=<?php echo urlencode($u['username']); ?>" style="text-decoration:none;background:#0d1b2a;color:#fff;border-radius:8px;padding:6px 10px;">Message</a>
            </div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>

</body>
</html>