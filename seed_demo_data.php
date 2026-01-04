<?php
session_start();
require_once __DIR__ . '/connectdb.php';

// Only allow admins or local usage; you can relax this if needed
// if (!isset($_SESSION['role']) || strtolower($_SESSION['role']) !== 'admin') { http_response_code(403); exit('Forbidden'); }

function column_exists($conn, $table, $column) {
  $stmt = $conn->prepare("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
  if (!$stmt) return false;
  $stmt->bind_param('ss', $table, $column);
  $stmt->execute();
  $stmt->store_result();
  $exists = $stmt->num_rows > 0;
  $stmt->close();
  return $exists;
}

// Ensure optional columns/tables
if (!column_exists($conn, 'users', 'genres')) {
  @mysqli_query($conn, "ALTER TABLE users ADD COLUMN genres VARCHAR(255) DEFAULT NULL");
}
if (!column_exists($conn, 'users', 'instruments')) {
  @mysqli_query($conn, "ALTER TABLE users ADD COLUMN instruments VARCHAR(255) DEFAULT NULL");
}

// Ensure bands tables exist (as in admin_bands.php)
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

$genreOptions = [
  'Rock','Pop','Jazz','Blues','R&B','Heavy Metal','Alternative Rock','Disco','Classical Music','Progressive Rock','Indie Rock','Other'
];
$instrumentOptions = [
  'Drums','Violin','Keyboard','Electric Guitar','Acoustic Guitar','Bass Guitar','Saxophone','Other'
];

$demoUsers = [];
for ($i=1; $i<=10; $i++) {
  $demoUsers[] = [
    'firstname' => 'Demo',
    'lastname' => 'User'.$i,
    'email' => 'demo'.$i.'@example.com',
    'phonenumber' => '9'.str_pad((string)rand(100000000,999999999), 9, '0', STR_PAD_LEFT),
    'username' => 'demo'.str_pad((string)$i, 2, '0', STR_PAD_LEFT),
    'password' => md5('password'), // consistent with current app
    'profile_picture' => 'images/default.jpg',
    'status' => 'Active now',
  ];
}

$createdUsers = 0; $skippedUsers = 0; $postCount = 0; $bandCreated = 0; $likeCount = 0; $commentCount = 0;
$postIds = [];

// Insert users if not exists
$checkUserStmt = $conn->prepare('SELECT 1 FROM users WHERE username=? LIMIT 1');
$insertUserStmt = $conn->prepare('INSERT INTO users (unique_id, firstname, lastname, email, phonenumber, username, password, profile_picture, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
$updatePrefsStmt = $conn->prepare('UPDATE users SET genres=?, instruments=? WHERE username=?');

foreach ($demoUsers as $u) {
  $checkUserStmt->bind_param('s', $u['username']);
  $checkUserStmt->execute();
  $checkUserStmt->store_result();
  $exists = $checkUserStmt->num_rows > 0;
  $checkUserStmt->free_result();

  if ($exists) { $skippedUsers++; }
  else {
    $uniqueId = rand(time(), 2000000000);
    $insertUserStmt->bind_param(
      'isssissss',
      $uniqueId,
      $u['firstname'],
      $u['lastname'],
      $u['email'],
      $u['phonenumber'],
      $u['username'],
      $u['password'],
      $u['profile_picture'],
      $u['status']
    );
    if ($insertUserStmt->execute()) { $createdUsers++; }
  }

  // Assign 3 unique random genres and instruments per user
  $g = $genreOptions; shuffle($g); $genres = implode(',', array_slice($g, 0, 3));
  $iopts = $instrumentOptions; shuffle($iopts); $insts = implode(',', array_slice($iopts, 0, 3));
  $updatePrefsStmt->bind_param('sss', $genres, $insts, $u['username']);
  $updatePrefsStmt->execute();
}

$checkUserStmt->close();
$insertUserStmt->close();
$updatePrefsStmt->close();

// Create band per user (owner_username unique)
$insBandStmt = $conn->prepare('INSERT IGNORE INTO groups_master (owner_username, name, description) VALUES (?,?,?)');
foreach ($demoUsers as $u) {
  $name = ucfirst($u['username'])." Band";
  $desc = "Official band of ".$u['username'];
  $insBandStmt->bind_param('sss', $u['username'], $name, $desc);
  if ($insBandStmt->execute() && $conn->affected_rows > 0) { $bandCreated++; }
}
$insBandStmt->close();

// Create 2 posts per user with varied content and instrument
$sampleContents = [
  'Looking for jam tonight!','Practice session highlights','New riff ideas','Covering a classic tune','Need a bassist for gig','Songwriting vibes','Sharing my latest loop','Warm-up scales today','Beat experiment','Chill practice set'
];
$insPost = $conn->prepare('INSERT INTO posts (user_id, content, image, username, instrument, like_count) VALUES (NULL, ?, NULL, ?, ?, 0)');
foreach ($demoUsers as $u) {
  for ($k=0; $k<2; $k++) {
    $content = $sampleContents[array_rand($sampleContents)];
    $instrument = $instrumentOptions[array_rand($instrumentOptions)];
    $insPost->bind_param('sss', $content, $u['username'], $instrument);
    if ($insPost->execute()) { $postCount++; $postIds[] = $conn->insert_id; }
  }
}
$insPost->close();

// Random likes across posts from demo users; avoid liking own post sometimes
$insLike = $conn->prepare('INSERT INTO likes (post_id, username) VALUES (?, ?)');
$updLikeCount = $conn->prepare('UPDATE posts SET like_count = like_count + 1 WHERE id = ?');
foreach ($postIds as $pid) {
  // each post gets 1-6 likes randomly
  $likeUsers = $demoUsers; shuffle($likeUsers);
  $n = rand(1, 6);
  $picked = array_slice($likeUsers, 0, $n);
  foreach ($picked as $u) {
    // prevent duplicate like by unique constraint absence: check first
    $ck = $conn->prepare('SELECT 1 FROM likes WHERE post_id=? AND username=? LIMIT 1');
    $ck->bind_param('is', $pid, $u['username']);
    $ck->execute(); $ck->store_result();
    if ($ck->num_rows === 0) {
      $insLike->bind_param('is', $pid, $u['username']);
      if ($insLike->execute()) { $likeCount++; $updLikeCount->bind_param('i', $pid); $updLikeCount->execute(); }
    }
    $ck->close();
  }
}
$insLike->close();
$updLikeCount->close();

// Random comments across posts
$sampleComments = [
  'Nice!','Great tone!','Love this riff','Solid groove','Sounds awesome','Let’s jam!','🔥🔥🔥','Clean playing','Rhythm is tight','Keep it up!','This slaps','Smooth!','Amazing vibe'
];
$insComment = $conn->prepare('INSERT INTO comments (post_id, username, comment) VALUES (?,?,?)');
foreach ($postIds as $pid) {
  $n = rand(0, 4); // 0-4 comments per post
  for ($c=0; $c<$n; $c++) {
    $user = $demoUsers[array_rand($demoUsers)]['username'];
    $text = $sampleComments[array_rand($sampleComments)];
    $insComment->bind_param('iss', $pid, $user, $text);
    if ($insComment->execute()) { $commentCount++; }
  }
}
$insComment->close();

// Output SweetAlert2 summary
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Seed Demo Data</title>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <style>body{font-family:Arial,Helvetica,sans-serif;}</style>
</head>
<body>
<script>
  const summary = `Demo data seeding complete.\n
  Users created: <?php echo (int)$createdUsers; ?> (skipped: <?php echo (int)$skippedUsers; ?>)\n
  Bands created: <?php echo (int)$bandCreated; ?>\n
  Posts created: <?php echo (int)$postCount; ?>\n
  Likes added: <?php echo (int)$likeCount; ?>\n
  Comments added: <?php echo (int)$commentCount; ?>`;
  Swal.fire({ icon:'success', title:'Seeding finished', text: summary })
    .then(()=>{ window.location.href = 'dashboard.php'; });
</script>
</body>
</html>
