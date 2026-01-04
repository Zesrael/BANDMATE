<?php
session_start();

if (!isset($_SESSION['username'])) {
    header('Location: login.php');
    exit();
}

include 'connectdb.php';
include_once 'require_verified.php';
require_once __DIR__ . '/rating_utils.php';

ensure_user_ratings_table($conn);

$defaultProfilePicture = 'images/default.jpg';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    http_response_code(400);
    echo 'Bad request: invalid post id';
    exit();
}

// Detect if posts.genre exists for safe selects
$hasPostGenreCol = false;
$__col = $conn->prepare("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'posts' AND COLUMN_NAME = 'genre'");
if ($__col) { $__col->execute(); $__col->store_result(); $hasPostGenreCol = $__col->num_rows > 0; $__col->close(); }

// Fetch post with author
if ($hasPostGenreCol) {
    $sql = "SELECT p.id, p.content, p.created_at, p.instrument, p.image, p.genre,
                   u.id AS author_id, u.unique_id AS author_unique_id, u.username as author_username, u.firstname, u.lastname, u.profile_picture,
                   p.like_count,
                   (SELECT COUNT(*) FROM comments c WHERE c.post_id = p.id) AS comment_count,
                   EXISTS(SELECT 1 FROM likes l WHERE l.post_id = p.id AND l.username = ?) AS liked
            FROM posts p JOIN users u ON p.username = u.username WHERE p.id = ?";
} else {
    $sql = "SELECT p.id, p.content, p.created_at, p.instrument, p.image,
                   u.id AS author_id, u.unique_id AS author_unique_id, u.username as author_username, u.firstname, u.lastname, u.profile_picture,
                   p.like_count,
                   (SELECT COUNT(*) FROM comments c WHERE c.post_id = p.id) AS comment_count,
                   EXISTS(SELECT 1 FROM likes l WHERE l.post_id = p.id AND l.username = ?) AS liked
            FROM posts p JOIN users u ON p.username = u.username WHERE p.id = ?";
}

$stmt = $conn->prepare($sql);
$me = $_SESSION['username'];
$stmt->bind_param('si', $me, $id);
$stmt->execute();
if ($hasPostGenreCol) {
    $stmt->bind_result($postId, $content, $createdAt, $instrument, $image, $genre,
        $authorId, $authorUniqueId, $authorUsername, $firstName, $lastName, $profilePicture, $likeCount, $commentCount, $liked);
} else {
    $stmt->bind_result($postId, $content, $createdAt, $instrument, $image,
        $authorId, $authorUniqueId, $authorUsername, $firstName, $lastName, $profilePicture, $likeCount, $commentCount, $liked);
    $genre = null;
}
$found = $stmt->fetch();
$stmt->close();

if (!$found) {
    http_response_code(404);
    echo 'Post not found';
    exit();
}

// Ensure groups_master exists (no UNIQUE on owner_username) and add safe non-unique index
$conn->query("CREATE TABLE IF NOT EXISTS groups_master (
  id INT AUTO_INCREMENT PRIMARY KEY,
  owner_username VARCHAR(255) NOT NULL,
  name VARCHAR(200) NOT NULL,
  description TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
// Drop any legacy UNIQUE index on owner_username safely
$__idx = $conn->query("SELECT INDEX_NAME FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME='groups_master' AND COLUMN_NAME='owner_username' AND NON_UNIQUE = 0");
if ($__idx && $__idx->num_rows > 0) {
  while($ir = $__idx->fetch_assoc()){
    $iname = $ir['INDEX_NAME']; if ($iname && $iname !== 'PRIMARY') { @$conn->query("ALTER TABLE groups_master DROP INDEX `".$conn->real_escape_string($iname)."`"); }
  }
}
// Ensure idx_owner exists
$__has = false;
if ($r = $conn->query("SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME='groups_master' AND INDEX_NAME='idx_owner' LIMIT 1")) { $__has = $r->num_rows>0; $r->close(); }
if (!$__has) { @$conn->query("ALTER TABLE groups_master ADD INDEX idx_owner (owner_username)"); }

// NEW: Check if the author of this post owns a band and capture its ID for Join button.
$authorHasGroup = false;
$authorGroupId = null;
$__ag = $conn->prepare("SELECT id FROM groups_master WHERE owner_username=? ORDER BY created_at DESC LIMIT 1");
if ($__ag) {
    $__ag->bind_param('s', $authorUsername);
    $__ag->execute();
    $__ag->bind_result($authorGroupId);
    if ($__ag->fetch()) {
        $authorHasGroup = true;
    }
    $__ag->close();
}

function getInstrumentImageUrl($instrument) {
    $instruments = [
        'Violinist' => 'https://img.icons8.com/color/48/violin.png',
        'Drummer' => 'https://img.icons8.com/emoji/48/drum-emoji.png',
        'Guitarist' => 'https://img.icons8.com/emoji/48/guitar-emoji.png',
        'Trumpeter' => 'https://img.icons8.com/fluency/48/trumpet.png',
        'Pianist' => 'https://img.icons8.com/fluency/48/electronic-music.png',
        'Bassist' => 'https://img.icons8.com/color/48/bass-guitar.png',
        'Harpist' => 'https://img.icons8.com/fluency/48/harp.png',
        'Cellist' => 'https://img.icons8.com/fluency/48/cello.png',
        'Flautist' => 'https://img.icons8.com/fluency/48/flute.png',
        'Trombonist' => 'https://img.icons8.com/fluency/48/trombone.png',
        'Saxophonist' => 'https://img.icons8.com/color/48/saxophone.png',
        'Thereminist' => 'https://img.icons8.com/color/48/theremin.png',
    ];
    return $instruments[$instrument] ?? 'default-image-url.png';
}

$profilePicture = $profilePicture ?: $defaultProfilePicture;
$fullName = trim(($firstName ?: 'Unknown') . ' ' . ($lastName ?: 'User'));
// For message deep-link using user_id (more reliable)
$messageUrl = 'message.php?user_id=' . urlencode($authorId);
$authorProfileUrl = ($authorUsername === $_SESSION['username']) ? 'profile.php' : ('userprofile.php?username=' . urlencode($authorUsername));

$avgRating = null;
$ratingCount = 0;
$ratingSum = null;
if (!empty($authorUniqueId)) {
    $ratingMeta = get_rating_meta($conn, (int)$authorUniqueId);
    $avgRating = $ratingMeta['weighted'];
    $ratingCount = (int)$ratingMeta['count'];
    $ratingSum = $ratingMeta['sum'] ?? null;
}

$badgeMeta = get_rating_badge_meta($avgRating, $ratingCount, $ratingSum);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Post Detail - BandMate</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: #6c757d;
            --secondary-color: #2A9D8F;
            --dark-color: #264653;
            --light-color: #E9F5F2;
            --text-color: #333333;
            --text-light: #777777;
            --white: #FFFFFF;
            --gray-light: #F5F5F5;
            --gray-medium: #E0E0E0;
            --shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
            --border-radius: 12px;
            --border-radius-sm: 8px;
        }
        body { font-family: 'Poppins', sans-serif; background:#f6f7fb; color:var(--text-color); margin:0; }
        .container { max-width: 1100px; margin: 20px auto; padding: 0 16px; }
        .card { background:#fff; border-radius: var(--border-radius); box-shadow: var(--shadow); padding: 20px; }
        .header { display:flex; align-items:center; gap:12px; }
        .header img { width:56px; height:56px; border-radius:50%; object-fit:cover; border:2px solid #9aa3ae; }
        .header .meta small { color: var(--text-light); }
        .title { font-size: 28px; font-weight: 700; margin: 10px 0; }
        .chips { display:flex; gap:8px; flex-wrap:wrap; margin: 8px 0; }
        .chip { background: var(--gray-light); border: 1px solid var(--gray-medium); color: var(--text-light); padding: 4px 10px; border-radius: 16px; font-size: 12px; }
        .rating-badge { padding:4px 10px; border-radius:999px; font-size:12px; font-weight:600; text-transform:uppercase; }
        .rating-badge--newbie { background:#e2e8f0; color:#475569; }
        .rating-badge--beginner { background:#fee2e2; color:#b91c1c; }
        .rating-badge--intermediate { background:#fef3c7; color:#b45309; }
        .rating-badge--advanced { background:#dcfce7; color:#15803d; }
        .rating-badge--professional { background:#dbeafe; color:#1d4ed8; }
        .content { margin: 16px 0; white-space: pre-wrap; }
        .hero img { width:100%; max-height: 420px; object-fit:cover; border-radius: var(--border-radius-sm); }
        .actions { display:flex; align-items:center; gap:14px; padding-top: 14px; border-top:1px solid var(--gray-medium); }
        .actions i { font-size:20px; color: var(--text-light); cursor:pointer; }
        .actions i.liked { color:#FF4D4D; }
        .counts { font-size: 14px; color: var(--text-light); }
        .sidebar { margin-top: 16px; }
        .btn { display:inline-block; padding: 10px 16px; border:none; border-radius:10px; cursor:pointer; font-weight:600; text-decoration:none; }
        .btn-primary { background: var(--primary-color); color:#fff; }
        .btn-primary:hover { filter: brightness(0.92); }
        .btn-dark { background:#5b636a; color:#fff; }
        .btn-dark:hover { filter: brightness(0.92); }
        .btn-accent { background: var(--secondary-color); color:#fff; }
        .btn-accent:hover { filter: brightness(0.92); }
        .btn-secondary { background: #eef3f3; color:#173136; text-decoration:none; }
        .layout { display:grid; grid-template-columns: 2fr 1fr; gap:20px; }
        .alert-success { background:#E8FFF6; color:#0F5132; border:1px solid #B7F0DA; padding:10px 12px; border-radius:10px; margin-bottom:12px; }
        @media(max-width: 900px){ .layout{ grid-template-columns: 1fr; } }
        /* Apply modal */
        .apply-popup { display:none; position:fixed; top:50%; left:50%; transform:translate(-50%,-50%); background:#fff; width:92%; max-width:720px; max-height:85vh; border-radius:12px; overflow:hidden; box-shadow:0 0 20px rgba(0,0,0,.2); z-index:1003; }
        .apply-header { padding:16px; border-bottom:1px solid var(--gray-medium); display:flex; justify-content:space-between; align-items:center; }
        .apply-content { padding:16px; overflow-y:auto; overflow-x:hidden; max-height:65vh; }
        .form-row { display:grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap:14px; }
        .form-row > div { min-width:0 !important; }
        .form-control { width:100%; border:1px solid var(--gray-medium); border-radius:8px; padding:12px; font-family:inherit; box-sizing:border-box; min-width:0; }
        .label { font-size:13px; color:#555; margin-bottom:6px; display:block; font-weight:600; }
        .apply-actions { padding:16px; border-top:1px solid var(--gray-medium); display:flex; justify-content:flex-end; gap:10px; }
    </style>
</head>
<body>
    <?php include_once 'component/navs.php'; ?>

    <div class="container">
        <?php if (isset($_GET['applied'])): ?>
            <?php $flag = $_GET['applied']; ?>
            <?php if ($flag === '1'): ?>
                <div class="alert-success"><i class="fa-solid fa-circle-check"></i> Your application has been submitted.</div>
            <?php elseif ($flag === 'owner'): ?>
                <div class="alert-success" style="background:#ffe8e8;color:#842029;border-color:#f5c2c7;"><i class="fa-solid fa-circle-info"></i> You cannot apply to your own post.</div>
            <?php elseif ($flag === 'no_author_group'): ?>
                <div class="alert-success" style="background:#fff3cd;color:#664d03;border-color:#ffecb5;"><i class="fa-solid fa-triangle-exclamation"></i> The author has not created a band yet. Applications are unavailable.</div>
            <?php elseif ($flag === 'db_prepare' || $flag === 'db_exec'): ?>
                <div class="alert-success" style="background:#ffe8e8;color:#842029;border-color:#f5c2c7;"><i class="fa-solid fa-circle-xmark"></i> Application failed due to a server error. Please try again.</div>
            <?php else: ?>
                <div class="alert-success" style="background:#ffe8e8;color:#842029;border-color:#f5c2c7;"><i class="fa-solid fa-circle-xmark"></i> Application failed. Please try again.</div>
            <?php endif; ?>
        <?php endif; ?>
        <div class="layout">
            <div>
                <div class="card">
                    <div class="header" style="justify-content:space-between;">
                        <div style="display:flex; align-items:center; gap:12px;">
                            <a href="<?php echo $authorProfileUrl; ?>">
                                <img src="<?php echo htmlspecialchars($profilePicture); ?>" alt="Profile">
                            </a>
                            <div class="meta">
                                <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                                    <a href="<?php echo $authorProfileUrl; ?>" style="text-decoration:none;color:inherit;font-weight:600;">&nbsp;<?php echo htmlspecialchars($fullName); ?></a>
                                    <span class="<?php echo $badgeMeta['class']; ?>" style="font-size:11px; padding:2px 8px;"><?php echo $badgeMeta['label']; ?></span>
                                </div>
                                <small><?php echo date('F j, Y, g:i a', strtotime($createdAt)); ?></small>
                            </div>
                        </div>
                        <button type="button" title="Report" onclick="openReportModal('Post', <?php echo $postId; ?>)" style="background:transparent; border:none; color:#6c757d; cursor:pointer; font-size:18px; padding:6px; border-radius:8px;">
                            <i class="fa-solid fa-flag"></i>
                        </button>
                    </div>

                    <div class="title">
                        <?php if (!empty($instrument)): ?>
                            <?php echo htmlspecialchars($fullName); ?> is looking for <img src="<?php echo getInstrumentImageUrl($instrument); ?>" alt="<?php echo htmlspecialchars($instrument); ?>" style="width:22px;height:22px;vertical-align:middle;"> <?php echo htmlspecialchars($instrument); ?>
                        <?php else: ?>
                            Post Details
                        <?php endif; ?>
                    </div>

                    <div class="chips">
                        <?php if (!empty($genre)): ?><span class="chip"><?php echo htmlspecialchars($genre); ?></span><?php endif; ?>
                    </div>

                    <div class="content"><?php echo nl2br(htmlspecialchars($content)); ?></div>

                    <?php if (!empty($image)): ?>
                        <div class="hero"><img src="<?php echo htmlspecialchars($image); ?>" alt="Post image"></div>
                    <?php endif; ?>

                    <div class="actions">
                        <i class="fa-regular fa-heart like-button <?php echo $liked ? 'liked fa-solid' : ''; ?>" id="likeBtn" data-post-id="<?php echo $postId; ?>"></i>
                        <span class="counts" id="likeCount"><?php echo (int)($likeCount ?: 0); ?></span>
                        <i class="fa-regular fa-comment comment-button" onclick="openCommentPopup(<?php echo $postId; ?>)"></i>
                        <span class="counts" id="commentCount"><?php echo (int)($commentCount ?: 0); ?></span>
                    </div>
                </div>

                <!-- Comments popup reused from dashboard -->
                <div class="comment-popup" id="commentPopup" style="display:none; position:fixed; top:50%; left:50%; transform:translate(-50%,-50%); background:#fff; width:90%; max-width:500px; max-height:80vh; border-radius:12px; overflow:hidden; box-shadow:0 0 20px rgba(0,0,0,.2); z-index:1002;">
                    <div class="popup-header" style="padding:16px; border-bottom:1px solid var(--gray-medium); display:flex; justify-content:space-between; align-items:center;">
                        <h3 style="margin:0;">Comments</h3>
                        <i class="fa-solid fa-circle-xmark close-popup" onclick="closeCommentPopup()" style="cursor:pointer;"></i>
                    </div>
                    <div class="popup-content" style="padding:16px; overflow:auto; max-height:60vh;">
                        <div id="commentList"></div>
                    </div>
                    <div class="comment-input-container" style="border-top:1px solid var(--gray-medium); padding:16px;">
                        <form id="commentForm"><div class="input-with-icon" style="display:flex; gap:12px; align-items:center;">
                            <textarea name="comment" id="commentInput" class="comment-input" placeholder="Write a comment..." required style="flex:1; border:1px solid var(--gray-medium); border-radius:25px; padding:10px 16px;"></textarea>
                            <button type="submit" class="comment-submit-btn" style="background:none;border:none;cursor:pointer;"><i class="fa-solid fa-paper-plane" style="color:var(--primary-color);"></i></button>
                        </div>
                        <input type="hidden" name="post_id" id="postIdInput" value="<?php echo $postId; ?>">
                        </form>
                    </div>
                </div>
            </div>

            <div class="sidebar">
                <div class="card">
                    <div style="display:flex; gap:10px; flex-wrap:wrap;">
                        <a class="btn btn-primary" href="<?php echo htmlspecialchars($messageUrl); ?>">Contact</a>
                        <?php if ($authorHasGroup && $authorUsername !== $_SESSION['username']): ?>
                          <button class="btn btn-dark" type="button" onclick="openApplyPopup()">Apply</button>
                        <?php else: ?>
                          <!-- Author has no band; hide Apply and optionally inform viewers -->
                          <span class="btn btn-dark" style="opacity:.6; cursor:not-allowed;" title="This band is not set up yet">Apply</span>
                        <?php endif; ?>
                    </div>
                    <?php if (!$authorHasGroup): ?>
                      <div class="meta" style="margin-top:8px;color:#777;">The author has not created a band yet. Applications are unavailable.</div>
                    <?php endif; ?>
                    <hr style="margin:16px 0;">
                    <div style="font-weight:600; margin-bottom:8px;">Posted By</div>
                    <div style="display:flex; gap:10px; align-items:center;">
                        <img src="<?php echo htmlspecialchars($profilePicture); ?>" alt="" style="width:50px; height:50px; border-radius:50%; object-fit:cover;">
                        <div>
                            <div style="font-weight:600; display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                                <span>&nbsp;<?php echo htmlspecialchars($fullName); ?></span>
                                <span class="<?php echo $badgeMeta['class']; ?>" style="font-size:11px; padding:2px 8px;"><?php echo $badgeMeta['label']; ?></span>
                            </div>
                            <a href="<?php echo $authorProfileUrl; ?>" style="font-size:13px; color:var(--secondary-color); text-decoration:none;">View profile</a>
                        </div>
                    </div>
                    <hr style="margin:16px 0;">
                    <div style="font-weight:600; margin-bottom:8px;">Share</div>
                    <div style="display:flex; gap:8px; flex-wrap:wrap;">
                        <a class="btn btn-secondary" href="#" onclick="copyLink(event)"><i class="fa-solid fa-link"></i> Copy Link</a>
                    </div>
                </div>
                <!-- Apply popup -->
                <div class="apply-popup" id="applyPopup">
                    <div class="apply-header">
                        <h3 style="margin:0;">Apply to this Band</h3>
                        <i class="fa-solid fa-circle-xmark" onclick="closeApplyPopup()" style="cursor:pointer;"></i>
                    </div>
                    <form id="applyForm">
                        <div class="apply-content">
                            <input type="hidden" name="post_id" value="<?php echo $postId; ?>">
                            <div class="form-row">
                                <div style="flex:1; min-width:160px;">
                                    <label class="label" for="desiredRole">Desired role</label>
                                    <select class="form-control" id="desiredRole" name="desired_role" required>
                                        <option value="">Select a role</option>
                                        <option>Vocalist</option>
                                        <option>Guitarist</option>
                                        <option>Bassist</option>
                                        <option>Drummer</option>
                                        <option>Keyboardist</option>
                                        <option>Pianist</option>
                                        <option>Violinist</option>
                                        <option>Saxophonist</option>
                                        <option>Trumpeter</option>
                                        <option>Other</option>
                                    </select>
                                </div>
                                <div style="flex:1; min-width:160px;">
                                    <label class="label" for="availability_day">Availability day</label>
                                    <select class="form-control" id="availability_day">
                                        <option value="">Select day</option>
                                        <option value="Monday">Monday</option>
                                        <option value="Tuesday">Tuesday</option>
                                        <option value="Wednesday">Wednesday</option>
                                        <option value="Thursday">Thursday</option>
                                        <option value="Friday">Friday</option>
                                        <option value="Saturday">Saturday</option>
                                        <option value="Sunday">Sunday</option>
                                    </select>
                                </div>
                                <div style="flex:1; min-width:140px;">
                                    <label class="label" for="availability_start">Start time</label>
                                    <input class="form-control" type="time" id="availability_start">
                                </div>
                                <div style="flex:1; min-width:140px;">
                                    <label class="label" for="availability_end">End time</label>
                                    <input class="form-control" type="time" id="availability_end">
                                </div>
                                <div style="flex:1; min-width:120px; display:flex; flex-direction:column; justify-content:flex-end;">
                                    <button type="button" class="btn btn-dark" style="width:100%;" id="addAvailabilitySlot">Add</button>
                                </div>
                            </div>
                            <div id="availabilitySummary" style="display:none; margin-top:12px; padding:12px; border:1px solid #dbe4ea; border-radius:10px; background:#f0f4f8;">
                                <div style="font-weight:600; font-size:14px; color:#173136; margin-bottom:8px;">Availability slots</div>
                                <div id="availabilityList" style="display:flex; flex-direction:column; gap:8px;"></div>
                            </div>
                            <div style="margin-top:12px;">
                                <label class="label" for="coverNote">Short note</label>
                                <textarea class="form-control" id="coverNote" name="note" rows="4" placeholder="Tell the band a bit about your background and why you're a good fit..." required></textarea>
                            </div>
                            <input type="hidden" name="availability_slots" id="availabilitySlotsInput" value="">
                        </div>
                        <div class="apply-actions">
                            <button type="button" class="btn" onclick="closeApplyPopup()">Cancel</button>
                            <button type="submit" class="btn btn-dark">Submit Application</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

<script>
// Logged-in username for permission checks
const currentUsername = <?php echo json_encode($_SESSION['username'] ?? ''); ?>;
// Like handler
const likeBtn = document.getElementById('likeBtn');
const likeCountSpan = document.getElementById('likeCount');
if (likeBtn) {
    likeBtn.addEventListener('click', function(e){
        e.stopPropagation();
        const postId = this.getAttribute('data-post-id');
        const current = parseInt(likeCountSpan.textContent) || 0;
        fetch('like.php', {
            method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: `post_id=${postId}`
        }).then(r=>r.json()).then(data=>{
            if (data.success) {
                if (data.action === 'liked') {
                    likeCountSpan.textContent = current + 1;
                    this.classList.add('liked','fa-solid');
                    this.classList.remove('fa-regular');
                } else {
                    likeCountSpan.textContent = Math.max(0, current - 1);
                    this.classList.remove('liked','fa-solid');
                    this.classList.add('fa-regular');
                }
            }
        }).catch(console.error);
    });
}

// Comments (reuse endpoints)
function openCommentPopup(postId){
    const popup = document.getElementById('commentPopup');
    const list = document.getElementById('commentList');
    list.innerHTML = '';
    fetch(`fetch_comments.php?post_id=${postId}&t=${Date.now()}`, { cache: 'no-store' }).then(r=>r.json()).then(arr=>{
        if (Array.isArray(arr) && arr.length) {
            arr.forEach(c=>{
                const div = document.createElement('div');
                const pic = c.profilePicture ? c.profilePicture : '<?php echo $defaultProfilePicture; ?>';
                div.className = 'comment-container';
                div.style = 'background:#f5f5f5;border-radius:8px;padding:12px;margin-bottom:12px;';
                const canDelete = (
                    (c.username && currentUsername && c.username === currentUsername) ||
                    (c.postOwnerUsername && currentUsername && c.postOwnerUsername === currentUsername)
                );
                const canEdit = (c.username && currentUsername && c.username === currentUsername);
                div.innerHTML = `
                    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px;position:relative;">
                        <div style="display:flex;align-items:center;">
                            <img src="${pic}" style="width:40px;height:40px;border-radius:50%;object-fit:cover;margin-right:10px;border:1px solid #e0e0e0;">
                            <div>
                                <strong style="font-size:14px;">${(c.firstName||'')+' '+(c.lastName||'')}</strong>
                                <div style="font-size:12px;color:#777;">${new Date(c.createdAt).toLocaleString()}</div>
                            </div>
                        </div>
                        <button class="comment-menu-btn" aria-label="More" style="background:transparent;border:none;color:#6c757d;cursor:pointer;"><i class="fa-solid fa-ellipsis"></i></button>
                        <div class="comment-menu" style="display:none; position:absolute; top:28px; right:0; background:#fff; border:1px solid #e9ecef; border-radius:8px; box-shadow:0 8px 20px rgba(0,0,0,.12); min-width:140px; z-index:10003;">
                            <button type="button" class="menu-item" style="width:100%; text-align:left; background:none; border:none; padding:8px 12px; cursor:pointer;" onclick="openReportModal('Comment', ${c.id})">Report</button>
                            ${canEdit ? `<button type="button" class="menu-item" style="width:100%; text-align:left; background:none; border:none; padding:8px 12px; cursor:pointer;" onclick="openEditCommentFromMenu(this, ${c.id})">Edit</button>` : ''}
                            ${canDelete ? `<button type="button" class="menu-item" style="width:100%; text-align:left; background:none; border:none; padding:8px 12px; cursor:pointer; color:#c0392b;" onclick="deleteComment(${c.id})">Delete</button>` : ''}
                        </div>
                    </div>
                    <div style="font-size:14px;">${(c.text||'')}</div>
                `;
                const btn = div.querySelector('.comment-menu-btn');
                const menu = div.querySelector('.comment-menu');
                btn.addEventListener('click', (e)=>{ e.stopPropagation(); toggleCommentMenu(menu); });
                list.appendChild(div);
            });
        } else {
            list.innerHTML = '<p style="text-align:center;color:#777;">No comments yet.</p>';
        }
    }).catch(console.error);
    popup.style.display = 'block';
}
function closeCommentPopup(){ document.getElementById('commentPopup').style.display='none'; }

document.getElementById('commentForm').addEventListener('submit', function(e){
    e.preventDefault();
    const fd = new FormData(this);
    const commentCount = document.getElementById('commentCount');
    fetch('submit_comment.php', { method:'POST', body: fd }).then(r=>r.json()).then(data=>{
        if (data.success) {
            const list = document.getElementById('commentList');
            const div = document.createElement('div');
            const pic = (data.comment && data.comment.profilePicture) ? data.comment.profilePicture : '<?php echo $defaultProfilePicture; ?>';
            div.className = 'comment-container';
            div.style = 'background:#f5f5f5;border-radius:8px;padding:12px;margin-bottom:12px;';
            const cid = data.comment && data.comment.id ? Number(data.comment.id) : 0;
            div.innerHTML = `
                <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px;position:relative;">
                    <div style="display:flex;align-items:center;">
                        <img src="${pic}" style="width:40px;height:40px;border-radius:50%;object-fit:cover;margin-right:10px;border:1px solid #e0e0e0;">
                        <div>
                            <strong style="font-size:14px;">${(data.comment.firstName||'')+' '+(data.comment.lastName||'')}</strong>
                            <div style=\"font-size:12px;color:#777;\">Just now</div>
                        </div>
                    </div>
                    <button class="comment-menu-btn" aria-label="More" style="background:transparent;border:none;color:#6c757d;cursor:pointer;"><i class="fa-solid fa-ellipsis"></i></button>
                    <div class="comment-menu" style="display:none; position:absolute; top:28px; right:0; background:#fff; border:1px solid #e9ecef; border-radius:8px; box-shadow:0 8px 20px rgba(0,0,0,.12); min-width:140px; z-index:10003;">
                        <button type="button" class="menu-item" style="width:100%; text-align:left; background:none; border:none; padding:8px 12px; cursor:pointer;" onclick="openReportModal('Comment', ${cid})">Report</button>
                        ${cid ? `<button type=\"button\" class=\"menu-item\" style=\"width:100%; text-align:left; background:none; border:none; padding:8px 12px; cursor:pointer;\" onclick=\"openEditCommentFromMenu(this, ${cid})\">Edit</button>` : ''}
                        ${cid ? `<button type=\"button\" class=\"menu-item\" style=\"width:100%; text-align:left; background:none; border:none; padding:8px 12px; cursor:pointer; color:#c0392b;\" onclick=\"deleteComment(${cid})\">Delete</button>` : ''}
                    </div>
                </div>
                <div style="font-size:14px;">${(data.comment.text||'')}</div>
            `;
            const btn2 = div.querySelector('.comment-menu-btn');
            const menu2 = div.querySelector('.comment-menu');
            btn2.addEventListener('click', (e)=>{ e.stopPropagation(); toggleCommentMenu(menu2); });
            list.prepend(div);
            // increment count
            const cur = parseInt(commentCount.textContent)||0; commentCount.textContent = cur+1;
            document.getElementById('commentInput').value = '';
            // optionally refresh from server later if needed
        } else {
            alert('Failed to submit comment');
        }
    }).catch(console.error);
});

// Toggle a specific comment menu and close others
function toggleCommentMenu(menuEl){
    document.querySelectorAll('#commentList .comment-menu').forEach(m => { if (m !== menuEl) m.style.display = 'none'; });
    menuEl.style.display = (menuEl.style.display === 'block') ? 'none' : 'block';
    const handler = (ev)=>{
        if (!menuEl.contains(ev.target)) { menuEl.style.display = 'none'; document.removeEventListener('click', handler); }
    };
    setTimeout(()=> document.addEventListener('click', handler), 0);
}

// Delete comment using shared backend (author or post owner)
function deleteComment(commentId){
    if (!confirm('Delete this comment?')) return;
    fetch('delete_comment.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `comment_id=${encodeURIComponent(commentId)}`
    })
    .then(r=>r.text()).then(t=>{ try{ return JSON.parse(t);}catch(e){ throw new Error('Invalid JSON: '+t);} })
    .then(out => {
        if (out && out.success) {
            const container = Array.from(document.querySelectorAll('#commentList .comment-container'))
                .find(div => div.querySelector(`.comment-menu button[onclick*="${commentId}"]`));
            if (container) container.remove();
            const commentCount = document.getElementById('commentCount');
            if (commentCount) { const cur = parseInt(commentCount.textContent)||0; commentCount.textContent = Math.max(0, cur-1); }
        } else {
            alert('Failed to delete comment.');
        }
    })
    .catch(err => alert('Network error: ' + err.message));
}

// Edit Comment (Post Detail)
let __pd_editTargetEl = null;
function openEditCommentFromMenu(btn, commentId){
    const container = btn.closest('.comment-container');
    const textEl = container ? container.querySelector('div[style*="font-size:14px;"]') || container.querySelector('.comment-text') : null;
    if (!textEl) return;
    __pd_editTargetEl = textEl;
    document.getElementById('pd_editCommentId').value = String(commentId);
    document.getElementById('pd_editCommentText').value = (textEl.textContent || '').trim();
    document.getElementById('pd_editCommentModal').style.display = 'flex';
}
function closePdEditCommentModal(){
    document.getElementById('pd_editCommentModal').style.display = 'none';
    __pd_editTargetEl = null;
}
document.addEventListener('DOMContentLoaded', ()=>{
    const form = document.getElementById('pd_editCommentForm');
    if (form){
        form.addEventListener('submit', function(e){
            e.preventDefault();
            const fd = new FormData(this);
            fetch('update_comment.php', { method:'POST', body: fd })
                .then(r=>r.text()).then(t=>{ try{ return JSON.parse(t);}catch(e){ throw new Error('Invalid JSON: '+t);} })
                .then(out=>{
                    if (out && out.success){
                        if (__pd_editTargetEl) __pd_editTargetEl.textContent = out.text || '';
                        closePdEditCommentModal();
                    } else {
                        alert(out && out.message ? out.message : 'Failed to update comment.');
                    }
                })
                .catch(err=> alert('Network error: ' + err.message));
        });
    }
});

// Apply flow
const applyPopupEl = document.getElementById('applyPopup');
const availabilityDaySelect = document.getElementById('availability_day');
const availabilityStartInput = document.getElementById('availability_start');
const availabilityEndInput = document.getElementById('availability_end');
const addAvailabilityBtn = document.getElementById('addAvailabilitySlot');
const availabilitySummaryBox = document.getElementById('availabilitySummary');
const availabilityListBox = document.getElementById('availabilityList');
const availabilitySlotsInput = document.getElementById('availabilitySlotsInput');
let availabilitySlots = [];

function formatAvailabilityTime(value){
    if (!value) return '';
    const [hourStr, minute] = value.split(':');
    let hour = parseInt(hourStr, 10);
    const suffix = hour >= 12 ? 'PM' : 'AM';
    hour = hour % 12;
    if (hour === 0) hour = 12;
    return `${hour}:${minute} ${suffix}`;
}

function renderAvailabilitySlots(){
    if (!availabilitySummaryBox || !availabilityListBox) return;
    if (!availabilitySlots.length){
        availabilitySummaryBox.style.display = 'none';
        availabilityListBox.innerHTML = '';
        if (availabilitySlotsInput) availabilitySlotsInput.value = '';
        return;
    }
    availabilitySummaryBox.style.display = 'block';
    availabilityListBox.innerHTML = '';
    availabilitySlots.forEach((slot, index) => {
        const row = document.createElement('div');
        row.style.display = 'flex';
        row.style.justifyContent = 'space-between';
        row.style.alignItems = 'center';
        const label = document.createElement('div');
        label.textContent = `${slot.day} • ${formatAvailabilityTime(slot.start)} - ${formatAvailabilityTime(slot.end)}`;
        const remove = document.createElement('button');
        remove.type = 'button';
        remove.textContent = 'Remove';
        remove.style.background = '#eef1f3';
        remove.style.border = '1px solid #d0d8dc';
        remove.style.borderRadius = '999px';
        remove.style.padding = '4px 12px';
        remove.style.fontSize = '12px';
        remove.style.cursor = 'pointer';
        remove.addEventListener('click', () => {
            availabilitySlots.splice(index, 1);
            renderAvailabilitySlots();
        });
        row.appendChild(label);
        row.appendChild(remove);
        availabilityListBox.appendChild(row);
    });
    if (availabilitySlotsInput) {
        availabilitySlotsInput.value = JSON.stringify(availabilitySlots);
    }
}

function clearAvailabilityInputs(){
    if (availabilityDaySelect) availabilityDaySelect.value = '';
    if (availabilityStartInput) availabilityStartInput.value = '';
    if (availabilityEndInput) availabilityEndInput.value = '';
}

function addAvailabilitySlot(){
    const day = availabilityDaySelect ? availabilityDaySelect.value : '';
    const start = availabilityStartInput ? availabilityStartInput.value : '';
    const end = availabilityEndInput ? availabilityEndInput.value : '';
    if (!day || !start || !end){
        alert('Please select a day and both start/end times.');
        return;
    }
    if (start >= end){
        alert('End time must be later than start time.');
        return;
    }
    availabilitySlots.push({ day, start, end });
    renderAvailabilitySlots();
    clearAvailabilityInputs();
}

function resetAvailabilityUI(){
    availabilitySlots = [];
    clearAvailabilityInputs();
    renderAvailabilitySlots();
}

if (addAvailabilityBtn){
    addAvailabilityBtn.addEventListener('click', addAvailabilitySlot);
}

function openApplyPopup(){
    resetAvailabilityUI();
    if (applyPopupEl) applyPopupEl.style.display = 'block';
}
function closeApplyPopup(){
    if (applyPopupEl) applyPopupEl.style.display = 'none';
}

const applyFormEl = document.getElementById('applyForm');
if (applyFormEl){
    applyFormEl.addEventListener('submit', function(e){
        if (!availabilitySlots.length){
            e.preventDefault();
            alert('Please add at least one availability slot.');
            return;
        }
        if (availabilitySlotsInput) {
            availabilitySlotsInput.value = JSON.stringify(availabilitySlots);
        }

        e.preventDefault();
        const form = e.target;
        const data = new FormData(form);
        fetch('apply_to_group.php', { method: 'POST', body: data, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(async r => { try { return await r.json(); } catch { return { success:false }; } })
            .then(res => {
                const base = 'post_detail.php?id=' + encodeURIComponent(<?php echo $postId; ?>);
                if (res && res.success) {
                    window.location.href = base + '&applied=1';
                } else if (res && res.error) {
                    window.location.href = base + '&applied=' + encodeURIComponent(res.error);
                } else {
                    window.location.href = base + '&applied=0';
                }
            })
            .catch(() => { window.location.href = 'post_detail.php?id=' + encodeURIComponent(<?php echo $postId; ?>) + '&applied=0'; });
    });
}

// Share copy link
function copyLink(e){
    e.preventDefault();
    const url = window.location.href;
    navigator.clipboard.writeText(url).then(()=>{
        alert('Link copied to clipboard');
    });
}

// Global Report Modal handlers
function openReportModal(type, targetId){
    const m = document.getElementById('globalReportModal');
    if (!m) return;
    document.getElementById('reportType').value = String(type||'Post');
    document.getElementById('reportTargetId').value = String(targetId||'0');
    document.getElementById('globalReportCategory').value = 'Spam';
    document.getElementById('globalReportReason').value = '';
    m.style.display = 'flex';
}
function closeReportModal(){
    const m = document.getElementById('globalReportModal');
    if (m) m.style.display = 'none';
}
function submitGlobalReport(){
    const type = document.getElementById('reportType').value;
    const targetId = document.getElementById('reportTargetId').value;
    const category = document.getElementById('globalReportCategory').value || 'Other';
    const reason = document.getElementById('globalReportReason').value.trim();
    if (!reason){ alert('Reason is required.'); return; }
    const fullReason = category ? `${category}: ${reason}` : reason;
    const form = new URLSearchParams();
    form.append('type', type);
    form.append('target_id', String(targetId));
    form.append('reason', fullReason);
    fetch('create_report.php', { method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body: form.toString() })
      .then(r=>r.text()).then(t=>{ try{ return JSON.parse(t);}catch(e){ throw new Error('Invalid JSON: '+t);} })
      .then(out=>{
        if(out && out.ok){ closeReportModal(); alert('Report submitted. Thank you.'); }
        else { alert('Report failed: '+ (out && out.error ? out.error : 'Unknown error')); }
      })
      .catch(err=> alert('Network error: ' + err.message));
}
</script>

<!-- Edit Comment Modal (Post Detail) -->
<div id="pd_editCommentModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,.35); z-index:10051; align-items:center; justify-content:center;">
  <div style="background:#fff; width:min(520px, 92vw); border-radius:12px; box-shadow:0 16px 40px rgba(0,0,0,.2); overflow:hidden;">
    <div style="display:flex; align-items:center; justify-content:space-between; padding:12px 16px; border-bottom:1px solid #eee;">
      <h3 style="margin:0; font-size:18px;">Edit Comment</h3>
      <button onclick="closePdEditCommentModal()" style="background:none;border:none;font-size:20px;cursor:pointer;color:#666">×</button>
    </div>
    <div style="padding:16px;">
      <form id="pd_editCommentForm">
        <textarea id="pd_editCommentText" name="text" rows="4" style="width:100%; resize:vertical; padding:10px; border:1px solid #e0e0e0; border-radius:8px;" required></textarea>
        <input type="hidden" name="comment_id" id="pd_editCommentId">
        <div style="display:flex; gap:8px; justify-content:flex-end; margin-top:12px;">
          <button type="button" onclick="closePdEditCommentModal()" style="background:#f0f2f5; border:1px solid #e0e0e0; padding:8px 12px; border-radius:8px; cursor:pointer;">Cancel</button>
          <button type="submit" style="background:#222; color:#fff; border:none; padding:8px 14px; border-radius:8px; cursor:pointer;">Save</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Global Report Modal -->
<div id="globalReportModal" style="display:none; position:fixed; inset:0; z-index:10000; align-items:center; justify-content:center;">
  <div style="position:absolute; inset:0; background:rgba(0,0,0,.35);" onclick="closeReportModal()"></div>
  <div style="position:relative; background:#fff; width:100%; max-width:520px; border-radius:14px; box-shadow:0 10px 30px rgba(0,0,0,.15); overflow:hidden; z-index:10001;">
    <div style="display:flex; align-items:center; justify-content:space-between; padding:14px 16px; border-bottom:1px solid #eef3f3;">
      <h4 style="margin:0; font-size:18px;">Report</h4>
      <button onclick="closeReportModal()" style="background:transparent; border:none; cursor:pointer; color:#6c757d; font-size:18px;"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <div style="padding:16px; display:flex; flex-direction:column; gap:10px;">
      <input type="hidden" id="reportType" value="Post">
      <input type="hidden" id="reportTargetId" value="0">
      <label style="font-size:13px; color:#6b7b7e;" for="globalReportCategory">Category</label>
      <select id="globalReportCategory" style="width:100%; padding:10px 12px; border:1px solid #e9ecef; border-radius:10px; background:#f8f9fa; font-size:14px; color:#173136;">
        <option value="Spam">Spam</option>
        <option value="Harassment">Harassment</option>
        <option value="Inappropriate Content">Inappropriate Content</option>
        <option value="Fake Account">Fake Account</option>
        <option value="Other">Other</option>
      </select>
      <label style="font-size:13px; color:#6b7b7e;" for="globalReportReason">Reason</label>
      <textarea id="globalReportReason" rows="4" placeholder="Please describe the issue" style="width:100%; padding:10px 12px; border:1px solid #e9ecef; border-radius:10px; background:#f8f9fa; font-size:14px; color:#173136; resize:vertical;"></textarea>
    </div>
    <div style="padding:12px 16px; display:flex; justify-content:flex-end; gap:10px; border-top:1px solid #eef3f3;">
      <button class="btn" style="background:#eef3f3;color:#173136;" onclick="closeReportModal()">Cancel</button>
      <button class="btn btn-dark" onclick="submitGlobalReport()">Submit</button>
    </div>
  </div>
</div>
</body>
</html>
