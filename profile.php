<?php
// Central guards
require_once __DIR__ . '/require_login.php';
require_once __DIR__ . '/require_user.php';
require_once __DIR__ . '/rating_utils.php';

include 'connectdb.php';
if (!$conn) {
  die("Database connection failed: " . $conn->connect_error);
}

ensure_user_ratings_table($conn);

$username = $_SESSION['username'];

// Ensure optional columns exist so queries won't fail (cross-version safe)
if (!function_exists('column_exists')) {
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
}
if (!column_exists($conn, 'users', 'address')) {
  @mysqli_query($conn, "ALTER TABLE users ADD COLUMN address VARCHAR(255) DEFAULT NULL");
}
if (!column_exists($conn, 'users', 'course')) {
  @mysqli_query($conn, "ALTER TABLE users ADD COLUMN course VARCHAR(255) DEFAULT NULL");
}
if (!column_exists($conn, 'users', 'year_level')) {
  @mysqli_query($conn, "ALTER TABLE users ADD COLUMN year_level VARCHAR(50) DEFAULT NULL");
}

$hasInstrumentCol = column_exists($conn, 'users', 'instruments');
$hasGenreCol = column_exists($conn, 'users', 'genres');
$prefSql = "SELECT unique_id, firstname, lastname, profile_picture, address, course, year_level".
  ($hasInstrumentCol ? ", instruments" : "") .
  ($hasGenreCol ? ", genres" : "") .
  " FROM users WHERE username = ?";
$stmt = $conn->prepare($prefSql);
$stmt->bind_param("s", $username); 
$stmt->execute();
if ($hasInstrumentCol && $hasGenreCol) {
  $stmt->bind_result($userId, $firstName, $lastName, $profilePicture, $address, $course, $yearLevel, $userInstrumentsCsv, $userGenresCsv);
} elseif ($hasInstrumentCol) {
  $stmt->bind_result($userId, $firstName, $lastName, $profilePicture, $address, $course, $yearLevel, $userInstrumentsCsv);
} elseif ($hasGenreCol) {
  $stmt->bind_result($userId, $firstName, $lastName, $profilePicture, $address, $course, $yearLevel, $userGenresCsv);
} else {
  $stmt->bind_result($userId, $firstName, $lastName, $profilePicture, $address, $course, $yearLevel);
}
$stmt->fetch();
$stmt->close();

$primaryInstrument = '';
$userInstrumentsCsv = $userInstrumentsCsv ?? '';
$userGenresCsv = $userGenresCsv ?? '';
if (!empty($userInstrumentsCsv)) {
  $userInstrumentList = array_filter(array_map('trim', explode(',', $userInstrumentsCsv)));
  if (!empty($userInstrumentList)) {
    $primaryInstrument = $userInstrumentList[0];
  }
}

if (!$firstName || !$lastName){
  $firstName = "Unknown";
  $lastName = "Unknown";
}

$defaultProfilePicture = "images/default.jpg";
$profilePicture = !empty($profilePicture) ? $profilePicture : $defaultProfilePicture;

$avgRating = null;
$ratingCount = 0;
$ratingSum = 0.0;
if (!empty($userId)) {
  $ratingMeta = get_rating_meta($conn, (int)$userId);
  $avgRating = $ratingMeta['weighted'];
  $ratingCount = $ratingMeta['count'];
  $ratingSum = $ratingMeta['sum'];
}

$ratingBadge = get_rating_badge_meta($avgRating, (int)$ratingCount, $ratingSum);
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap">
  <title>BandMate - Profile</title>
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
      --hover-bg: #f5f5f5;
    }
    
    * {
      margin: 0;
      padding: 0;
      box-sizing: border-box;
    }
    
    body {
      font-family: 'Poppins', sans-serif;
      background-color: #f5f7fa;
      color: var(--text-color);
      line-height: 1.6;
    }

    .container {
      max-width: 1200px;
      margin: 0 auto;
      padding: 20px;
    }

    .profile-header {
      display: flex;
      align-items: center;
      padding: 30px 0;
      border-bottom: 1px solid var(--border-color);
      margin-bottom: 20px;
    }

    .profile-avatar {
      width: 120px;
      height: 120px;
      border-radius: 50%;
      object-fit: cover;
      margin-right: 30px;
      border: 3px solid white;
      box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
    }

    .profile-info h2 {
      font-size: 28px;
      font-weight: 600;
      margin-bottom: 5px;
      color: var(--text-color);
    }

    .profile-info p {
      color: var(--dark-gray);
      font-size: 16px;
      margin-bottom: 15px;
    }

    .profile-menu {
      background: white;
      border-radius: 12px;
      box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
      overflow: hidden;
      margin-top: 20px;
    }

    .rating-summary {
      margin-top: 8px;
      display: flex;
      align-items: center;
      gap: 10px;
      color: var(--dark-gray);
    }

    .rating-stars {
      display: inline-flex;
      gap: 4px;
      font-size: 19px;
      color: #f6b817;
    }

    .rating-stars i {
      line-height: 1;
    }

    .rating-badge {
      padding: 4px 10px;
      border-radius: 999px;
      font-size: 12px;
      font-weight: 600;
      text-transform: uppercase;
    }

    .rating-badge--newbie { background:#e2e8f0; color:#475569; }
    .rating-badge--beginner { background:#fee2e2; color:#b91c1c; }
    .rating-badge--intermediate { background:#fef3c7; color:#b45309; }
    .rating-badge--advanced { background:#dcfce7; color:#15803d; }
    .rating-badge--professional { background:#dbeafe; color:#1d4ed8; }

    /* Recent Posts */
    .section { margin-top: 28px; }
    .section h3 { font-size: 18px; font-weight: 600; margin-bottom: 12px; color: var(--text-color); }
    .card { background:#fff; border-radius:12px; box-shadow:0 4px 12px rgba(0,0,0,.05); overflow:hidden; }
    .post-list { display:flex; flex-direction:column; }
    .post-item { display:flex; gap:14px; padding:14px 16px; border-bottom:1px solid var(--border-color); align-items:flex-start; }
    .post-item:last-child { border-bottom: none; }
    .post-thumb { width:64px; height:64px; border-radius:8px; object-fit:cover; background:#f1f5f9; flex:0 0 auto; }
    .post-content { display:flex; flex-direction:column; gap:6px; min-width:0; }
    .post-text { font-size:14px; color:#334155; word-break:break-word; }
    /* Clamp long text with See more */
    .post-text.clamped{ display:-webkit-box; -webkit-line-clamp:6; -webkit-box-orient:vertical; overflow:hidden; }
    .see-more-btn{ background:transparent; color:#6c63ff; border:none; font-weight:600; cursor:pointer; padding:0; font-size:13px; }
    .post-meta { font-size:12px; color:#64748b; }

    .menu-item {
      display: flex;
      align-items: center;
      padding: 18px 25px;
      transition: all 0.2s ease;
      border-bottom: 1px solid var(--border-color);
      text-decoration: none;
      color: var(--text-color);
    }

    .menu-item:last-child {
      border-bottom: none;
    }

    .menu-item:hover {
      background-color: var(--hover-bg);
    }

    .menu-item i {
      font-size: 20px;
      width: 30px;
      color: var(--primary-color);
      margin-right: 15px;
    }

    .menu-item h4 {
      font-size: 16px;
      font-weight: 500;
      flex: 1;
    }

    .menu-item .arrow {
      color: var(--dark-gray);
      font-size: 14px;
    }

    .divider {
      height: 8px;
      background-color: var(--light-gray);
      border: none;
      margin: 0;
    }

    .logout-item {
      color: #e63946;
    }

    .logout-item i {
      color: #e63946;
    }

    @media (max-width: 768px) {
      .profile-header {
        flex-direction: column;
        text-align: center;
        padding: 20px 0;
      }
      
      .profile-avatar {
        margin-right: 0;
        margin-bottom: 20px;
      }
      
      .profile-info {
        text-align: center;
      }
    }
  </style>
</head>
<body>
  <?php include_once 'component/navs.php'; ?>
  
  <div class="container">
    <div class="profile-header">
      <img src="<?php echo htmlspecialchars($profilePicture); ?>" alt="Profile Picture" class="profile-avatar">
      <div class="profile-info">
        <h2 style="display:flex; gap:12px; align-items:center; flex-wrap:wrap;">
          <span><?php echo htmlspecialchars($firstName . ' ' . $lastName); ?></span>
          <?php if ($primaryInstrument): ?>
            <span style="font-size:0.85rem; background:#e0f2fe; color:#0f4c81; padding:4px 10px; border-radius:999px; font-weight:600; display:inline-flex; align-items:center; gap:6px;">
              <i class="fa-solid fa-guitar" style="font-size:0.85rem;"></i>
              <?php echo htmlspecialchars($primaryInstrument); ?>
            </span>
          <?php endif; ?>
        </h2>
        <p>Member since <?php echo date('Y'); ?></p>
        <div class="rating-summary">
          <?php if ($avgRating !== null): ?>
            <div class="rating-stars">
              <?php
                $filledStars = (int)floor($avgRating);
                $hasHalfStar = ($avgRating - $filledStars) >= 0.5;
                for ($i = 1; $i <= 5; $i++):
                  $class = 'fa-regular fa-star';
                  if ($i <= $filledStars) {
                    $class = 'fa-solid fa-star';
                  } elseif ($hasHalfStar && $i === $filledStars + 1) {
                    $class = 'fa-solid fa-star-half-stroke';
                  }
              ?>
                  <i class="<?php echo $class; ?>"></i>
              <?php endfor; ?>
            </div>
            <span><?php echo number_format($avgRating, 1); ?>/5 (<?php echo (int)$ratingCount; ?> ratings)</span>
            <span class="<?php echo $ratingBadge['class']; ?>"><?php echo $ratingBadge['label']; ?></span>
          <?php else: ?>
            <span>No ratings yet</span>
            <span class="<?php echo $ratingBadge['class']; ?>"><?php echo $ratingBadge['label']; ?></span>
          <?php endif; ?>
        </div>
        <?php if (!empty($address) || !empty($course) || !empty($yearLevel)) : ?>
          <p>
            <?php if (!empty($address)) : ?>
              <i class="fa-solid fa-location-dot" style="color:#6c757d; margin-right:6px;"></i>
              <span><?php echo htmlspecialchars($address); ?></span>
              <?php if (!empty($course) || !empty($yearLevel)) echo ' • '; ?>
            <?php endif; ?>
            <?php if (!empty($course) || !empty($yearLevel)) : ?>
              <i class="fa-solid fa-graduation-cap" style="color:#6c757d; margin-right:6px;"></i>
              <span>
                <?php 
                  $parts = [];
                  if (!empty($course)) $parts[] = htmlspecialchars($course);
                  if (!empty($yearLevel)) $parts[] = htmlspecialchars($yearLevel);
                  echo implode(' • ', $parts);
                ?>
              </span>
            <?php endif; ?>
          </p>
        <?php endif; ?>
      </div>
    </div>
    
    <div class="profile-menu">
      <a href="editprofile.php" class="menu-item">
        <i class="fas fa-pencil-alt"></i>
        <h4>Edit Profile</h4>
        <i class="fas fa-chevron-right arrow"></i>
      </a>
      
      <a href="preferences.php" class="menu-item">
        <i class="fas fa-sliders-h"></i>
        <h4>Edit Preferences</h4>
        <i class="fas fa-chevron-right arrow"></i>
      </a>
      
      <a href="details.php?tab=address" class="menu-item">
        <i class="fa-solid fa-location-dot"></i>
        <h4>Address</h4>
        <span class="arrow" style="margin-left:auto; color:#6c757d;">
          <?php echo htmlspecialchars($address ?: 'Not set'); ?>
        </span>
        <i class="fas fa-chevron-right arrow"></i>
      </a>

      <a href="details.php?tab=course" class="menu-item">
        <i class="fa-solid fa-graduation-cap"></i>
        <h4>Course</h4>
        <span class="arrow" style="margin-left:auto; color:#6c757d;">
          <?php 
            $label = 'Not set';
            if (!empty($course) || !empty($yearLevel)) {
              $parts = [];
              if (!empty($course)) $parts[] = $course;
              if (!empty($yearLevel)) $parts[] = $yearLevel;
              $label = implode(' • ', array_map('htmlspecialchars', $parts));
            }
            echo $label;
          ?>
        </span>
        <i class="fas fa-chevron-right arrow"></i>
      </a>

      
      <hr class="divider">
      
      <a href="logout.php" class="menu-item logout-item">
        <i class="fas fa-sign-out-alt"></i>
        <h4>Logout</h4>
        <i class="fas fa-chevron-right arrow"></i>
      </a>
    </div>

    <?php
      // Recent posts for this user
      $posts = [];
      if ($ps = $conn->prepare("SELECT id, content, image, created_at, instrument, like_count FROM posts WHERE username = ? ORDER BY created_at DESC LIMIT 5")){
        $ps->bind_param('s', $username);
        if ($ps->execute()){
          $res = $ps->get_result();
          while($row = $res->fetch_assoc()){ $posts[] = $row; }
        }
        $ps->close();
      }
    ?>

    <div class="section">
      <h3>Recent Posts</h3>
      <div class="card">
        <div class="post-list">
          <?php if (empty($posts)): ?>
            <div class="post-item"><div class="post-content"><div class="post-text">No recent posts.</div></div></div>
          <?php else: ?>
            <?php foreach ($posts as $p): ?>
              <div class="post-item">
                <div class="post-content">
                  <?php 
                    $pc = (string)($p['content'] ?? '');
                    $isLong = (mb_strlen($pc) > 220 || substr_count($pc, "\n") > 6);
                  ?>
                  <div class="post-text <?php echo $isLong ? 'clamped' : ''; ?>" data-post-id="p<?php echo (int)$p['id']; ?>"><?php echo nl2br(htmlspecialchars(trim($pc) !== '' ? $pc : '(no caption)')); ?></div>
                  <?php if ($isLong): ?><button class="see-more-btn" data-target="p<?php echo (int)$p['id']; ?>">See more</button><?php endif; ?>
                  <div class="post-meta">
                    <?php echo date('M d, Y h:i A', strtotime($p['created_at'])); ?>
                    <?php if (!empty($p['instrument'])): ?>
                      • <?php echo htmlspecialchars($p['instrument']); ?>
                    <?php endif; ?>
                    <?php if (isset($p['like_count'])): ?>
                      • <?php echo (int)$p['like_count']; ?> likes
                    <?php endif; ?>
                  </div>
                </div>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
  <script>
    // See more/less toggle in profile recent posts
    document.addEventListener('click', function(e){
      const btn = e.target.closest('.see-more-btn');
      if (!btn) return;
      const id = btn.getAttribute('data-target');
      const el = document.querySelector(`.post-text[data-post-id="${id}"]`);
      if (!el) return;
      const clam = el.classList.contains('clamped');
      if (clam){ el.classList.remove('clamped'); btn.textContent='See less'; }
      else { el.classList.add('clamped'); btn.textContent='See more'; }
    });
    // SweetAlert2 helper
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

    // Intercept logout click
    document.addEventListener('DOMContentLoaded', () => {
      const logoutLink = document.querySelector('.logout-item');
      if (!logoutLink) return;
      logoutLink.addEventListener('click', async (e) => {
        e.preventDefault();
        const res = await swalConfirm({
          title: 'Log out?',
          text: 'You will be signed out of your account.',
          confirmText: 'Logout',
          confirmButtonColor: '#e57373',
        });
        if (res.isConfirmed) {
          window.location.href = 'logout.php';
        }
      });
    });
  </script>
</body>
</html>