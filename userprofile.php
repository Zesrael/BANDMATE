<?php
session_start();
include 'connectdb.php'; // Your database connection file
require_once __DIR__ . '/rating_utils.php';
ensure_user_ratings_table($conn);

// Ensure current user is logged in
$current_user_id = isset($_SESSION['unique_id']) ? $_SESSION['unique_id'] : null;
$current_username = isset($_SESSION['username']) ? $_SESSION['username'] : null;

// Determine the username of the profile being viewed
// If no username in GET, it's the current user's own profile.
$profile_username = isset($_GET['username']) ? $_GET['username'] : $current_username;

// If profile_username is still null (e.g., not logged in and no username in GET)
if (!$profile_username) {
    echo "No profile specified and not logged in.";
    exit();
}

// Helper: check if a column exists (defensive)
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

$hasGenresCol = column_exists($conn, 'users', 'genres');
$hasInstrumentsCol = column_exists($conn, 'users', 'instruments');
$hasBioCol = column_exists($conn, 'users', 'bio');
// New optional columns for profile details
$hasAddressCol = column_exists($conn, 'users', 'address');
$hasCourseCol = column_exists($conn, 'users', 'course');
$hasContactCol = column_exists($conn, 'users', 'contact_number');
$hasGmailCol = column_exists($conn, 'users', 'gmail');

// Create columns if missing (safe no-ops otherwise)
if (!$hasAddressCol) { @mysqli_query($conn, "ALTER TABLE users ADD COLUMN address VARCHAR(255) DEFAULT NULL"); $hasAddressCol = column_exists($conn, 'users', 'address'); }
if (!$hasCourseCol) { @mysqli_query($conn, "ALTER TABLE users ADD COLUMN course VARCHAR(255) DEFAULT NULL"); $hasCourseCol = column_exists($conn, 'users', 'course'); }
if (!$hasContactCol) { @mysqli_query($conn, "ALTER TABLE users ADD COLUMN contact_number VARCHAR(50) DEFAULT NULL"); $hasContactCol = column_exists($conn, 'users', 'contact_number'); }
if (!$hasGmailCol) { @mysqli_query($conn, "ALTER TABLE users ADD COLUMN gmail VARCHAR(255) DEFAULT NULL"); $hasGmailCol = column_exists($conn, 'users', 'gmail'); }

// Fetch details of the profile being viewed (optionally include genres/instruments)
if ($hasGenresCol || $hasInstrumentsCol || $hasBioCol || $hasAddressCol || $hasCourseCol || $hasContactCol || $hasGmailCol) {
    $cols = ['unique_id','firstname','lastname','profile_picture'];
    if ($hasGenresCol) $cols[] = 'genres';
    if ($hasInstrumentsCol) $cols[] = 'instruments';
    if ($hasBioCol) $cols[] = 'bio';
    if ($hasAddressCol) $cols[] = 'address';
    if ($hasCourseCol) $cols[] = 'course';
    if ($hasContactCol) $cols[] = 'contact_number';
    if ($hasGmailCol) $cols[] = 'gmail';
    $sql = 'SELECT ' . implode(',', $cols) . ' FROM users WHERE username = ? LIMIT 1';
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('s', $profile_username);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res->fetch_assoc();
    $stmt->close();
    $target_user_id = $row['unique_id'] ?? null;
    $firstname = $row['firstname'] ?? '';
    $lastname = $row['lastname'] ?? '';
    $profilePicture = $row['profile_picture'] ?? null;
    $userGenres = $hasGenresCol && isset($row['genres']) ? array_filter(array_map('trim', explode(',', (string)$row['genres']))) : [];
    $userInstruments = $hasInstrumentsCol && isset($row['instruments']) ? array_filter(array_map('trim', explode(',', (string)$row['instruments']))) : [];
    $userBio = $hasBioCol && isset($row['bio']) ? trim((string)$row['bio']) : '';
    $userAddress = $hasAddressCol && isset($row['address']) ? trim((string)$row['address']) : '';
    $userCourse = $hasCourseCol && isset($row['course']) ? trim((string)$row['course']) : '';
    $userContact = $hasContactCol && isset($row['contact_number']) ? trim((string)$row['contact_number']) : '';
    $userGmail = $hasGmailCol && isset($row['gmail']) ? trim((string)$row['gmail']) : '';
} else {
    $stmt = $conn->prepare("SELECT unique_id, firstname, lastname, profile_picture FROM users WHERE username = ?");
    $stmt->bind_param("s", $profile_username);
    $stmt->execute();
    $stmt->bind_result($target_user_id, $firstname, $lastname, $profilePicture);
    $stmt->fetch();
    $stmt->close();
    $userGenres = [];
    $userInstruments = [];
    $userBio = '';
    $userAddress = '';
    $userCourse = '';
    $userContact = '';
    $userGmail = '';
}

// Handle case where target user is not found
if (!$target_user_id) {
    echo "User not found!";
    exit();
}

// Default profile picture
$defaultProfilePicture = "images/default.jpg";
$profilePicture = $profilePicture ? $profilePicture : $defaultProfilePicture;

// --- Follow Status Logic for the Button ---
$follow_button_text = 'Follow'; // Default text
$is_own_profile = ($current_user_id === $target_user_id); // Check if viewing own profile

if ($current_user_id) { // Only check follow status if a user is logged in
    // Check if the CURRENT USER is FOLLOWING the TARGET USER
    $stmt_current_follows_target = $conn->prepare("SELECT status FROM follow_users WHERE follower_id = ? AND following_id = ?");
    $stmt_current_follows_target->bind_param("ii", $current_user_id, $target_user_id);
    $stmt_current_follows_target->execute();
    $stmt_current_follows_target->bind_result($current_follows_target_status);
    $stmt_current_follows_target->fetch();
    $stmt_current_follows_target->close();

    // Check if the TARGET USER is FOLLOWING the CURRENT USER (i.e., current user HAS A PENDING REQUEST FROM target user)
    $stmt_target_follows_current = $conn->prepare("SELECT status FROM follow_users WHERE follower_id = ? AND following_id = ?");
    $stmt_target_follows_current->bind_param("ii", $target_user_id, $current_user_id);
    $stmt_target_follows_current->execute();
    $stmt_target_follows_current->bind_result($target_follows_current_status);
    $stmt_target_follows_current->fetch();
    $stmt_target_follows_current->close();

    if ($current_follows_target_status !== null) {
        // Current user has an outgoing relationship to target user
        if ($current_follows_target_status == 1) {
            // Current user follows target, and it's mutual/accepted
            $follow_button_text = 'Following';
        } else { // $current_follows_target_status == 0
            // Current user has sent a follow request, but it's pending
            $follow_button_text = 'Pending';
        }
    } else {
        // Current user does NOT have an outgoing follow to target user
        if ($target_follows_current_status !== null && $target_follows_current_status == 0) {
            // Target user has sent a follow request to current user, and it's pending
            $follow_button_text = 'Accept Follow';
        } else {
            // No direct relationship from current to target, and no pending request from target to current
            $follow_button_text = 'Follow'; // Default: current user can initiate a follow
        }
    }
}
// If not logged in ($current_user_id is null) AND NOT viewing own profile (since own profile logic is above)
// the button text will remain 'Follow' (default)

// --- Followers/Following counts (accepted relationships only) ---
$followers_count = 0; // people who follow target
$following_count = 0; // people target follows
if ($target_user_id) {
    // Followers: following_id = target, status=1
    if ($stmt = $conn->prepare("SELECT COUNT(*) FROM follow_users WHERE following_id=? AND status=1 AND follower_id <> following_id")) {
        $stmt->bind_param('i', $target_user_id);
        $stmt->execute();
        $stmt->bind_result($followers_count);
        $stmt->fetch();
        $stmt->close();
    }
    // Following: follower_id = target, status=1
    if ($stmt = $conn->prepare("SELECT COUNT(*) FROM follow_users WHERE follower_id=? AND status=1 AND follower_id <> following_id")) {
        $stmt->bind_param('i', $target_user_id);
        $stmt->execute();
        $stmt->bind_result($following_count);
        $stmt->fetch();
        $stmt->close();
    }
}

$avg_rating = null;
$rating_count = 0;
$user_rating = null;
if ($target_user_id) {
    $ratingMeta = get_rating_meta($conn, (int)$target_user_id);
    $avg_rating = $ratingMeta['weighted'];
    $rating_count = $ratingMeta['count'];
    if ($current_user_id && $current_user_id !== $target_user_id) {
        if ($stmt = $conn->prepare("SELECT rating FROM user_ratings WHERE rated_user_id = ? AND rater_user_id = ? LIMIT 1")) {
            $stmt->bind_param('ii', $target_user_id, $current_user_id);
            $stmt->execute();
            $stmt->bind_result($user_rating);
            $stmt->fetch();
            $stmt->close();
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap">
    <title>BandMate - <?php echo htmlspecialchars($firstname . ' ' . $lastname); ?></title>

    <style>
        /* Your existing CSS here */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Poppins', sans-serif;
            background:#f5f7fa;
            color:#173136;
        }

        

        /* profile, name */
        .container {
            max-width: 900px;
            margin: 30px auto;
            padding: 0 16px;
        }

        .card{
            background:#fff;
            border-radius:14px;
            box-shadow:0 10px 30px rgba(0,0,0,.06);
            padding:20px;
        }

        .prof { display:flex; flex-direction:column; align-items:center; text-align:center; gap:10px; }

        .prof img{
            border-radius: 50%;
            width: 120px;
            height: 120px;
            object-fit: cover;
            margin: 10px 20px 10px 10px;
            border:4px solid #eef3f3;
            background:#f1f3f5;
        }

        .prof .details {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .prof .details .header { display:flex; align-items:center; gap:20px; justify-content:center; }

        .prof .details h1 { font-size: 40px; margin-top: 10px; font-weight:800; letter-spacing:.5px; }

        .prof .details .full-name {
            font-size: 18px;
        }

        .prof .details .buttons { display:flex; gap:10px; margin-top:16px; }

        :root{ --primary-color:#6c757d; }
        .btn{ display:inline-flex; align-items:center; gap:8px; padding:10px 16px; border:none; border-radius:10px; font-weight:600; cursor:pointer; text-decoration:none; font-size:14px; }
        .btn-primary{ background:var(--primary-color); color:#fff; }
        .btn-primary:hover{ filter:brightness(0.95); }
        .btn-dark{ background:#5b636a; color:#fff; }
        .btn-dark:hover{ filter:brightness(0.95); }
        .btn-muted{ background:#eef3f3; color:#173136; }
        .btn-muted:hover{ filter:brightness(0.97); }

        /* handle + stats */
        .handle { color:#6b7b7e; font-size:14px; margin-top:4px; }
        .stats { display:flex; gap:10px; margin-top:10px; color:#173136; flex-wrap:wrap; }
        .stat { background:#eef3f3; padding:6px 10px; border-radius:999px; font-size:12px; border:1px solid #e1eeee; }

        .rating-row { margin-top:8px; display:flex; flex-direction:column; align-items:center; gap:4px; }
        .rating-stars { display:flex; gap:4px; font-size:18px; color:#f6b817; cursor:pointer; }
        .rating-stars.readonly { cursor:default; opacity:0.7; }
        .rating-stars i { transition: transform 0.1s ease; }
        .rating-stars i.active { transform: scale(1.05); }
        .rating-text { font-size:12px; color:#6b7b7e; }

        /* chips for preferences */
        .chips { display:flex; flex-wrap:wrap; gap:8px; margin-top:12px; }
        .chip { padding:6px 10px; border-radius:999px; background:#f1f3f5; border:1px solid #e9ecef; font-size:12px; color:#173136; }

        .muted { color:#6b7b7e; font-size:13px; }
    </style>

</head>
<body>

<?php include_once "component/navs.php" ?>

<div class="container">
    <div class="card">
    <div class="prof">
        <img src="<?php echo htmlspecialchars($profilePicture); ?>" alt="Profile Picture">
        <div class="details">
            <div class="header">
                <div class="buttons">
                    <?php if ($current_user_id): // Always show follow button when logged in ?>
                        <button class="btn btn-dark" id="followButton" data-target-user-id="<?php echo $target_user_id; ?>" data-profile-username="<?php echo htmlspecialchars($profile_username, ENT_QUOTES); ?>">
                            <?php echo htmlspecialchars($follow_button_text ?: 'Follow'); ?>
                        </button>
                    <?php endif; ?>

                    <button type="button" class="btn btn-muted" onclick="window.location.href='message.php?username=<?php echo urlencode($profile_username); ?>'">Message</button>

                    <?php if ($current_user_id && !$is_own_profile): ?>
                        <button type="button" class="btn btn-muted" onclick="openReportModal(<?php echo (int)$target_user_id; ?>)">
                            Report
                        </button>
                    <?php endif; ?>
                </div>
            </div>
            <div class="full-name">
                <h3 class="fullname"><?php echo htmlspecialchars($firstname . ' ' . $lastname); ?></h3>
                <div class="handle">@<?php echo htmlspecialchars($profile_username); ?></div>
                <div class="rating-row">
                    <div class="rating-stars" data-current-user-id="<?php echo (int)$current_user_id; ?>" data-target-user-id="<?php echo (int)$target_user_id; ?>" data-user-rating="<?php echo $user_rating !== null ? (int)$user_rating : 0; ?>" data-is-own-profile="<?php echo $is_own_profile ? '1' : '0'; ?>">
                        <?php for ($i = 1; $i <= 5; $i++): ?>
                            <i class="<?php echo $user_rating !== null && $user_rating >= $i ? 'fa-solid fa-star active' : 'fa-regular fa-star'; ?>" data-star-value="<?php echo $i; ?>"></i>
                        <?php endfor; ?>
                    </div>
                    <div class="rating-text">
                        <?php if ($avg_rating !== null): ?>
                            <?php echo number_format($avg_rating, 1); ?>/5 (<?php echo (int)$rating_count; ?> ratings)
                        <?php else: ?>
                            No ratings yet
                        <?php endif; ?>
                    </div>
                </div>
                <div class="stats">
                    <a href="contact.php?username=<?php echo urlencode($profile_username); ?>" style="text-decoration:none; color:inherit;">
                        <div class="stat"><strong><?php echo (int)$followers_count; ?></strong> Followers</div>
                    </a>
                    <a href="contactfollowing.php?username=<?php echo urlencode($profile_username); ?>" style="text-decoration:none; color:inherit;">
                        <div class="stat"><strong><?php echo (int)$following_count; ?></strong> Following</div>
                    </a>
                </div>
                <?php if (!empty($userGenres) || !empty($userInstruments)): ?>
                <div class="chips">
                    <?php foreach ($userGenres as $g): ?>
                        <div class="chip"><?php echo htmlspecialchars($g); ?></div>
                    <?php endforeach; ?>
                    <?php foreach ($userInstruments as $i): ?>
                        <div class="chip"><?php echo htmlspecialchars($i); ?></div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <?php if (!empty($userAddress) || !empty($userCourse) || !empty($userContact) || !empty($userGmail)): ?>
                <div class="card" style="margin-top:14px; text-align:left;">
                    <div style="display:grid; grid-template-columns:1fr; gap:8px;">
                        <?php if (!empty($userAddress)): ?>
                            <div class="muted"><i class="fa-solid fa-location-dot"></i> <strong>Address:</strong> <?php echo htmlspecialchars($userAddress); ?></div>
                        <?php endif; ?>
                        <?php if (!empty($userCourse)): ?>
                            <div class="muted"><i class="fa-solid fa-graduation-cap"></i> <strong>Course:</strong> <?php echo htmlspecialchars($userCourse); ?></div>
                        <?php endif; ?>
                        <?php if (!empty($userContact)): ?>
                            <div class="muted"><i class="fa-solid fa-phone"></i> <strong>Contact:</strong> <a href="tel:<?php echo htmlspecialchars(preg_replace('/[^0-9+]/','',$userContact)); ?>" style="color:inherit; text-decoration:none;">
                                <?php echo htmlspecialchars($userContact); ?></a></div>
                        <?php endif; ?>
                        <?php if (!empty($userGmail)): ?>
                            <div class="muted"><i class="fa-solid fa-envelope"></i> <strong>Email:</strong> <a href="mailto:<?php echo htmlspecialchars($userGmail); ?>" style="color:inherit; text-decoration:none;">
                                <?php echo htmlspecialchars($userGmail); ?></a></div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
            </div>
    </div>
    </div>
    </div>
</div>
<!-- Report Modal -->
<div id="reportModal" class="report-modal" style="display:none;">
  <div class="report-modal__dialog">
    <div class="report-modal__header">
      <h4>Report User</h4>
      <button class="report-modal__close" onclick="closeReportModal()"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <div class="report-modal__body">
      <input type="hidden" id="reportTargetUserId" value="">
      <label class="report-label" for="reportCategory">Category</label>
      <select id="reportCategory" class="report-input">
        <option value="Spam">Spam</option>
        <option value="Harassment">Harassment</option>
        <option value="Inappropriate Content">Inappropriate Content</option>
        <option value="Fake Account">Fake Account</option>
        <option value="Other">Other</option>
      </select>

      <label class="report-label" for="reportReason">Reason</label>
      <textarea id="reportReason" class="report-textarea" rows="4" placeholder="Please describe the issue"></textarea>
    </div>
    <div class="report-modal__footer">
      <button class="btn btn-muted" onclick="closeReportModal()">Cancel</button>
      <button class="btn btn-dark" onclick="submitReport()">Submit</button>
    </div>
  </div>
  <div class="report-modal__backdrop" onclick="closeReportModal()"></div>
  <style>
    .report-modal{ position:fixed; inset:0; display:flex; align-items:center; justify-content:center; z-index:1000; }
    .report-modal__backdrop{ position:absolute; inset:0; background:rgba(0,0,0,.35); }
    .report-modal__dialog{ position:relative; width:100%; max-width:520px; background:#fff; border-radius:14px; box-shadow:0 10px 30px rgba(0,0,0,.15); z-index:1001; overflow:hidden; }
    .report-modal__header{ display:flex; align-items:center; justify-content:space-between; padding:14px 16px; border-bottom:1px solid #eef3f3; }
    .report-modal__header h4{ margin:0; font-size:18px; }
    .report-modal__close{ background:transparent; border:none; cursor:pointer; color:#6c757d; font-size:18px; }
    .report-modal__body{ padding:16px; display:flex; flex-direction:column; gap:10px; }
    .report-modal__footer{ padding:12px 16px; display:flex; justify-content:flex-end; gap:10px; border-top:1px solid #eef3f3; }
    .report-label{ font-size:13px; color:#6b7b7e; }
    .report-input{ width:100%; padding:10px 12px; border:1px solid #e9ecef; border-radius:10px; background:#f8f9fa; font-size:14px; color:#173136; }
    .report-textarea{ width:100%; padding:10px 12px; border:1px solid #e9ecef; border-radius:10px; background:#f8f9fa; font-size:14px; color:#173136; resize:vertical; }
  </style>
</div>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const followButton = document.getElementById('followButton');

    if (followButton) {
        followButton.addEventListener('click', async function() {
            const targetUserId = this.getAttribute('data-target-user-id');
            const profileUsername = this.getAttribute('data-profile-username');
            const currentButtonText = this.textContent.trim();
            let action;

            if (currentButtonText === 'Follow') {
                action = 'follow';
            } else if (currentButtonText === 'Accept Follow') {
                action = 'accept_follow'; // New action for accepting a follow request
            } else if (currentButtonText === 'Following' || currentButtonText === 'Pending') {
                action = 'unfollow';
                // Optional: Add a confirmation dialog for unfollow
                if (!confirm('Are you sure you want to unfollow?')) {
                    return;
                }
            } else {
                return; // Should not happen if button text is one of the expected values
            }

            try {
                const formData = new FormData();
                formData.append('target_user_id', targetUserId);
                formData.append('action', action);

                const response = await fetch('handle_follow.php', {
                    method: 'POST',
                    body: formData
                });

                const data = await response.json();

                if (data.success) {
                    // Update button label in place (no redirect)
                    followButton.textContent = data.buttonText;

                    // Try to update the visible Followers count locally
                    // Followers count element is inside the first stats link to contact.php?username=...
                    const followersCountEl = document.querySelector(`a[href^="contact.php?username="] .stat strong`);
                    if (followersCountEl) {
                        const current = parseInt(followersCountEl.textContent.trim(), 10) || 0;
                        if (action === 'follow' && data.status === 1) {
                            followersCountEl.textContent = String(current + 1);
                        } else if (action === 'unfollow' && data.status === 0 && current > 0) {
                            followersCountEl.textContent = String(current - 1);
                        }
                    }
                } else {
                    alert('Error: ' + data.message);
                }
            } catch (error) {
                console.error('Error:', error);
                alert('An error occurred during the follow action.');
            }
        });
    }

    const ratingContainer = document.querySelector('.rating-stars');
    if (ratingContainer) {
        const isOwnProfile = ratingContainer.getAttribute('data-is-own-profile') === '1';
        const currentUserId = parseInt(ratingContainer.getAttribute('data-current-user-id'), 10) || 0;
        const targetUserId = parseInt(ratingContainer.getAttribute('data-target-user-id'), 10) || 0;
        let userRating = parseInt(ratingContainer.getAttribute('data-user-rating'), 10) || 0;
        const stars = Array.prototype.slice.call(ratingContainer.querySelectorAll('i'));
        const textEl = document.querySelector('.rating-text');

        function renderStars(activeValue) {
            const value = activeValue || userRating;
            stars.forEach(function(star) {
                const starValue = parseInt(star.getAttribute('data-star-value'), 10) || 0;
                if (value >= starValue) {
                    star.classList.add('fa-solid', 'active');
                    star.classList.remove('fa-regular');
                } else {
                    star.classList.add('fa-regular');
                    star.classList.remove('fa-solid', 'active');
                }
            });
        }

        renderStars(0);

        if (!isOwnProfile && currentUserId && targetUserId && currentUserId !== targetUserId) {
            ratingContainer.addEventListener('mouseover', function(e) {
                const star = e.target.closest('i[data-star-value]');
                if (!star) return;
                const value = parseInt(star.getAttribute('data-star-value'), 10) || 0;
                if (!value) return;
                renderStars(value);
            });

            ratingContainer.addEventListener('mouseout', function() {
                renderStars(0);
            });

            ratingContainer.addEventListener('click', function(e) {
                const star = e.target.closest('i[data-star-value]');
                if (!star) return;
                const value = parseInt(star.getAttribute('data-star-value'), 10) || 0;
                if (!value) return;

                const form = new URLSearchParams();
                form.append('rated_user_id', String(targetUserId));
                form.append('rating', String(value));

                fetch('rate_user.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: form.toString()
                })
                    .then(function(r) { return r.text(); })
                    .then(function(t) {
                        var data;
                        try { data = JSON.parse(t); } catch (e) { throw new Error('Invalid server response: ' + t); }
                        if (!data || !data.success) {
                            alert(data && data.message ? data.message : 'Unable to save rating.');
                            renderStars(0);
                            return;
                        }
                        userRating = parseInt(data.user_rating, 10) || value;
                        ratingContainer.setAttribute('data-user-rating', String(userRating));
                        if (textEl && data.avg_rating !== null && data.avg_rating !== undefined) {
                            var avg = parseFloat(data.avg_rating);
                            var count = parseInt(data.rating_count, 10) || 0;
                            if (!isNaN(avg)) {
                                textEl.textContent = avg.toFixed(1) + '/5 (' + count + ' ratings)';
                            }
                        }
                        renderStars(0);
                    })
                    .catch(function(err) {
                        console.error(err);
                        alert('Network error while saving rating.');
                        renderStars(0);
                    });
            });
        } else {
            ratingContainer.classList.add('readonly');
        }
    }
});

// Copy link
document.getElementById('copyLinkBtn')?.addEventListener('click', function(){
    const text = document.getElementById('profileLink')?.textContent || '';
    navigator.clipboard.writeText(text.trim()).then(()=>{
        this.textContent = 'Copied!';
        setTimeout(()=> this.textContent='Copy', 1200);
    }).catch(()=>{
        alert('Unable to copy link.');
    });
});

// Report modal helpers
function openReportModal(targetUserId){
    document.getElementById('reportTargetUserId').value = String(targetUserId || '');
    document.getElementById('reportCategory').value = 'Spam';
    document.getElementById('reportReason').value = '';
    document.getElementById('reportModal').style.display = 'flex';
}
function closeReportModal(){
    document.getElementById('reportModal').style.display = 'none';
}
function submitReport(){
    const targetId = document.getElementById('reportTargetUserId').value;
    const category = document.getElementById('reportCategory').value || 'Other';
    const reason = document.getElementById('reportReason').value.trim();
    if (!reason){ alert('Reason is required.'); return; }
    const fullReason = category ? `${category}: ${reason}` : reason;
    const form = new URLSearchParams();
    form.append('type','User');
    form.append('target_id', String(targetId));
    form.append('reason', fullReason);
    fetch('create_report.php', { method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body: form.toString() })
      .then(r=>r.text()).then(t=>{ try{ return JSON.parse(t);}catch(e){ throw new Error('Invalid server response: '+t);} })
      .then(out=>{
        if(out && out.ok){
          closeReportModal();
          alert('Your report has been submitted. Thank you.');
        } else {
          alert('Failed to submit report: ' + (out && out.error ? out.error : 'Unknown error'));
        }
      })
      .catch(err=> alert('Network error: ' + err.message));
}
</script>

</body>
</html>