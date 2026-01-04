<?php
// Centralized login guard (also starts session and sets no-cache headers)
require_once __DIR__ . '/require_login.php';
require_once __DIR__ . '/require_user.php';
require_once __DIR__ . '/rating_utils.php';

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

include 'connectdb.php';
// Enforce verification flow: unverified users are redirected to step1/waiting
include_once 'require_verified.php';

ensure_user_ratings_table($conn);

$username = $_SESSION['username'];

// Optional focus instrument after posting to prioritize matching posts
$focusInstrument = isset($_GET['focus_instrument']) ? trim($_GET['focus_instrument']) : '';
// If no focus instrument was passed, try to use the current user's latest post instrument
if ($focusInstrument === '') {
    $__lp = $conn->prepare("SELECT instrument FROM posts WHERE username = ? AND instrument IS NOT NULL AND instrument <> '' ORDER BY created_at DESC LIMIT 1");
    if ($__lp) {
        $__lp->bind_param('s', $username);
        $__lp->execute();
        $__lp->bind_result($___inst);
        if ($__lp->fetch() && !empty($___inst)) { $focusInstrument = $___inst; }
        $__lp->close();
    }
}

// Check if posts.genre and posts.video columns exist (must be after DB include)
$hasPostGenreCol = false;
$hasPostVideoCol = false;
$__col = $conn->prepare("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'posts' AND COLUMN_NAME = 'genre'");
if ($__col) {
    $__col->execute();
    $__col->store_result();
    $hasPostGenreCol = $__col->num_rows > 0;
    $__col->close();
}

$__col2 = $conn->prepare("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'posts' AND COLUMN_NAME = 'video'");
if ($__col2) {
    $__col2->execute();
    $__col2->store_result();
    $hasPostVideoCol = $__col2->num_rows > 0;
    $__col2->close();
}
// If video column is missing, create it once to enable uploads
if (!$hasPostVideoCol) {
    @$conn->query("ALTER TABLE posts ADD COLUMN video VARCHAR(255) NULL");
    // Re-check
    $chk = $conn->query("SHOW COLUMNS FROM `posts` LIKE 'video'");
    if ($chk && $chk->num_rows > 0) { $hasPostVideoCol = true; }
}

// get user details
$stmt = $conn->prepare("SELECT firstname, lastname, profile_picture FROM users WHERE username = ?");
$stmt->bind_param("s", $username);
$stmt->execute();
$stmt->bind_result($firstName, $lastName, $profilePicture);
$stmt->fetch();
$stmt->close();

// Check if user has created a team (owns a group)
$hasTeam = false;
$tstmt = $conn->prepare("SELECT 1 FROM groups_master WHERE owner_username = ? LIMIT 1");
if ($tstmt) {
    $tstmt->bind_param("s", $username);
    $tstmt->execute();
    $tstmt->store_result();
    $hasTeam = $tstmt->num_rows > 0;
    $tstmt->close();
}

// default pfp
$defaultProfilePicture = "images/default.jpg";
$profilePicture = $profilePicture ? $profilePicture : $defaultProfilePicture;

if (!$firstName || !$lastName){
    $firstName = "Unknown";
    $lastName = "Unknown";
}

// Load user's default preferences from onboarding (if columns exist)
$defaultInstrument = '';
$userInstruments = [];
$userGenres = [];
$prefStmt = $conn->prepare("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME IN ('genres','instruments')");
if ($prefStmt) {
    $prefStmt->execute();
    $prefStmt->store_result();
    $hasPrefCols = $prefStmt->num_rows > 0;
    $prefStmt->close();

    if ($hasPrefCols) {
        $uStmt = $conn->prepare("SELECT instruments, genres FROM users WHERE username = ?");
        if ($uStmt) {
            $uStmt->bind_param("s", $username);
            $uStmt->execute();
            $uStmt->bind_result($uInstrumentsCsv, $uGenresCsv);
            if ($uStmt->fetch()) {
                if (!empty($uInstrumentsCsv)) {
                    $userInstruments = array_values(array_filter(array_map('trim', explode(',', $uInstrumentsCsv))));
                    if (!empty($userInstruments)) {
                        $defaultInstrument = $userInstruments[0];
                    }
                }
                if (!empty($uGenresCsv)) {
                    $userGenres = array_values(array_filter(array_map('trim', explode(',', $uGenresCsv))));
                }
            }
            $uStmt->close();
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Guard: bail out early if request exceeded post_max_size (then $_POST/$_FILES are empty)
    $toBytes = function($val){
        $val = trim((string)$val);
        $last = strtolower(substr($val, -1));
        $num = (float)$val;
        switch($last){
            case 'g': $num *= 1024; // fallthrough
            case 'm': $num *= 1024; // fallthrough
            case 'k': $num *= 1024; break;
        }
        return (int)$num;
    };
    $maxPostBytes = $toBytes(ini_get('post_max_size'));
    $contentLen = isset($_SERVER['CONTENT_LENGTH']) ? (int)$_SERVER['CONTENT_LENGTH'] : 0;
    if ($maxPostBytes > 0 && $contentLen > $maxPostBytes) {
        http_response_code(413);
        echo "Upload too large. Max allowed is " . ini_get('post_max_size') . ". Please compress your video or increase the PHP limits (post_max_size and upload_max_filesize).";
        exit();
    }

    // Temporarily allow posting even without a team (requested)
    $postContent = $_POST['post_content'] ?? '';
    // Allow optional instrument/genre for now (per request)
    $selectedInstrument = isset($_POST['selected_instrument']) ? trim($_POST['selected_instrument']) : '';
    $selectedGenre = isset($_POST['selected_genre']) ? trim($_POST['selected_genre']) : '';

    if ($postContent === '' && $selectedInstrument === '' && $selectedGenre === '' && empty($_FILES['post_image']['name']) && empty($_FILES['post_video']['name'])) {
        header('Location: dashboard.php?post_err=empty');
        exit();
    }

    // Prepare media vars
    $imagePath = null;
    $videoPath = null; // ensure defined before any conditional rewrites
    // Image Upload
    if (isset($_FILES['post_image']) && $_FILES['post_image']['error'] == UPLOAD_ERR_OK) {
        $targetDir = 'uploads/';
        // Ensure the uploads directory exists
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0777, true);
        }
        $imagePath = $targetDir . basename($_FILES['post_image']['name']);
        if (!move_uploaded_file($_FILES['post_image']['tmp_name'], $imagePath)) {
            echo "Error uploading image.";
            exit();
        }
        // If user accidentally chose a video via the image picker, detect by extension and treat as video
        $tmpExt = strtolower(pathinfo($imagePath, PATHINFO_EXTENSION));
        $videoExts = ['mp4','webm','ogg','mov','mkv'];
        if (in_array($tmpExt, $videoExts, true)) {
            $videoPath = $imagePath; // reclassify
            $imagePath = null;
        }
    }

    // Video Upload (if posts.video column exists)
    if ($hasPostVideoCol && isset($_FILES['post_video']) && $_FILES['post_video']['error'] == UPLOAD_ERR_OK) {
        $targetDir = 'uploads/';
        if (!is_dir($targetDir)) { mkdir($targetDir, 0777, true); }
        $videoPath = $targetDir . basename($_FILES['post_video']['name']);
        // Basic allowlist by extension
        $ext = strtolower(pathinfo($videoPath, PATHINFO_EXTENSION));
        $allowed = ['mp4','webm','ogg','mov','mkv'];
        if (!in_array($ext, $allowed)) {
            echo "Unsupported video format.";
            exit();
        }
        if (!move_uploaded_file($_FILES['post_video']['tmp_name'], $videoPath)) {
            echo "Error uploading video.";
            exit();
        }
    }
    
    // Insert the post content into the database
    if ($hasPostGenreCol) {
        if ($hasPostVideoCol) {
            $stmt = $conn->prepare("INSERT INTO posts (username, content, instrument, image, video, genre) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("ssssss", $username, $postContent, $selectedInstrument, $imagePath, $videoPath, $selectedGenre);
        } else {
            $stmt = $conn->prepare("INSERT INTO posts (username, content, instrument, image, genre) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("sssss", $username, $postContent, $selectedInstrument, $imagePath, $selectedGenre);
        }
    } else {
        // Graceful fallback: prepend genre to content if selected
        if (!empty($selectedGenre)) {
            $postContent = "[Genre: " . $selectedGenre . "]\n" . $postContent;
        }
        if ($hasPostVideoCol) {
            $stmt = $conn->prepare("INSERT INTO posts (username, content, instrument, image, video) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("sssss", $username, $postContent, $selectedInstrument, $imagePath, $videoPath);
        } else {
            $stmt = $conn->prepare("INSERT INTO posts (username, content, instrument, image) VALUES (?, ?, ?, ?)");
            $stmt->bind_param("ssss", $username, $postContent, $selectedInstrument, $imagePath);
        }
    }

    if ($stmt->execute()) {
        // Redirect to prevent form resubmission on refresh
        $redir = 'dashboard.php';
        if (!empty($selectedInstrument)) {
            $redir .= '?focus_instrument=' . urlencode($selectedInstrument);
        }
        header('location: ' . $redir);
        exit();
    } else {
        echo "Error saving post: " . $stmt->error;
    }

    $stmt->close();
}

// Fetch posts
$posts = [];
if ($hasPostGenreCol) {
    // Build dynamic match score using user's instruments and genres
    $instPH = '';
    $genPH = '';
    $instCount = count($userInstruments);
    $genCount = count($userGenres);
    if ($instCount > 0) { $instPH = implode(',', array_fill(0, $instCount, '?')); }
    if ($genCount > 0) { $genPH = implode(',', array_fill(0, $genCount, '?')); }

    $matchScoreExpr = '('
        . ($instCount > 0 ? "CASE WHEN p.instrument IN ($instPH) THEN 1 ELSE 0 END" : '0')
        . ' + '
        . ($genCount > 0 ? "CASE WHEN p.genre IN ($genPH) THEN 1 ELSE 0 END" : '0')
        . ') AS match_score';

    // Case- and space-insensitive match for instrument focus
    $focusExpr = !empty($focusInstrument) ? "CASE WHEN LOWER(TRIM(p.instrument)) = LOWER(TRIM(?)) THEN 1 ELSE 0 END AS focus_match" : "0 AS focus_match";
    $videoSelect = $hasPostVideoCol ? ', p.video' : '';
    $sql = "SELECT 
                p.id, p.content, p.created_at, p.instrument, p.image, p.genre" . $videoSelect . ",
                u.profile_picture, u.firstname, u.lastname, u.instruments, u.unique_id AS user_id, p.username, p.like_count,
                EXISTS(SELECT 1 FROM likes WHERE likes.post_id = p.id AND likes.username = ?) AS liked,
                (SELECT COUNT(*) FROM comments WHERE comments.post_id = p.id) AS comment_count,
                (SELECT MAX(created_at) FROM comments WHERE comments.post_id = p.id) AS last_comment_at,
                $matchScoreExpr,
                CASE WHEN p.username = ? THEN 1 ELSE 0 END AS is_mine,
                $focusExpr
            FROM posts p
            JOIN users u ON p.username = u.username
            ORDER BY p.created_at DESC, focus_match DESC, is_mine DESC, match_score DESC";

    $stmt = $conn->prepare($sql);
    if ($stmt) {
        // Bind params in the same order as placeholders appear:
        // 1) username (liked check)
        // 2) username (is_mine)
        // 3) instrument list for matchScoreExpr (if any)
        // 4) genre list for matchScoreExpr (if any)
        // 5) focus instrument (if any) used in focusExpr
        $types = 'ss' . str_repeat('s', $instCount + $genCount) . (!empty($focusInstrument) ? 's' : '');
        $params = [$username, $username];
        if ($instCount > 0) { foreach ($userInstruments as $v) { $params[] = $v; } }
        if ($genCount > 0) { foreach ($userGenres as $v) { $params[] = $v; } }
        if (!empty($focusInstrument)) { $params[] = $focusInstrument; }
        $stmt->bind_param($types, ...$params);

        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $lastCommentAt = $row['last_comment_at'] ?? null;
            $posts[] = [
                'id' => (int)$row['id'],
                'content' => $row['content'],
                'createdAt' => $row['created_at'],
                'instrument' => $row['instrument'],
                'genre' => $row['genre'],
                'image' => $row['image'],
                'video' => $hasPostVideoCol ? ($row['video'] ?? null) : null,
                'profilePicture' => $row['profile_picture'],
                'firstName' => $row['firstname'],
                'lastName' => $row['lastname'],
                'username' => $row['username'],
                'rawInstruments' => $row['instruments'] ?? null,
                'user_id' => (int)$row['user_id'],
                'likeCount' => (int)$row['like_count'],
                'liked' => (int)$row['liked'] === 1,
                'commentCount' => (int)$row['comment_count'],
                'lastCommentAt' => $lastCommentAt,
                'lastActivity' => $lastCommentAt && strtotime($lastCommentAt) > strtotime($row['created_at']) ? $lastCommentAt : $row['created_at']
            ];
        }
        $stmt->close();
    } else {
        die("Error preparing the query: " . $conn->error);
    }
} else {
    // Without genre column: prioritize by instrument matches only
    $instPH = '';
    $instCount = count($userInstruments);
    if ($instCount > 0) { $instPH = implode(',', array_fill(0, $instCount, '?')); }

    $matchScoreExpr = ($instCount > 0) ? "CASE WHEN p.instrument IN ($instPH) THEN 1 ELSE 0 END AS match_score" : '0 AS match_score';

    // Case- and space-insensitive match for instrument focus (no-genre branch)
    $focusExpr = !empty($focusInstrument) ? "CASE WHEN LOWER(TRIM(p.instrument)) = LOWER(TRIM(?)) THEN 1 ELSE 0 END AS focus_match" : "0 AS focus_match";
    $videoSelect = $hasPostVideoCol ? ', p.video' : '';
    $sql = "SELECT 
                p.id, p.content, p.created_at, p.instrument, p.image" . $videoSelect . ",
                u.profile_picture, u.firstname, u.lastname, u.instruments, u.unique_id AS user_id, p.username, p.like_count,
                EXISTS(SELECT 1 FROM likes WHERE likes.post_id = p.id AND likes.username = ?) AS liked,
                (SELECT COUNT(*) FROM comments WHERE comments.post_id = p.id) AS comment_count,
                (SELECT MAX(created_at) FROM comments WHERE comments.post_id = p.id) AS last_comment_at,
                (SELECT ROUND(AVG(r.rating), 1) FROM user_ratings r WHERE r.rated_user_id = u.unique_id) AS avg_rating,
                (SELECT COUNT(*) FROM user_ratings r2 WHERE r2.rated_user_id = u.unique_id) AS rating_count,
                $matchScoreExpr,
                CASE WHEN p.username = ? THEN 1 ELSE 0 END AS is_mine,
                $focusExpr
            FROM posts p
            JOIN users u ON p.username = u.username
            ORDER BY p.created_at DESC, focus_match DESC, is_mine DESC, match_score DESC";

    $stmt = $conn->prepare($sql);
    if ($stmt) {
        // Order of placeholders: liked username, is_mine username, instrument list, focus instrument (if any)
        $types = 'ss' . str_repeat('s', $instCount) . (!empty($focusInstrument) ? 's' : '');
        $params = [$username, $username];
        if ($instCount > 0) { foreach ($userInstruments as $v) { $params[] = $v; } }
        if (!empty($focusInstrument)) { $params[] = $focusInstrument; }
        $stmt->bind_param($types, ...$params);

        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $lastCommentAt = $row['last_comment_at'] ?? null;
            $posts[] = [
                'id' => (int)$row['id'],
                'content' => $row['content'],
                'createdAt' => $row['created_at'],
                'instrument' => $row['instrument'],
                'genre' => null,
                'image' => $row['image'],
                'video' => $hasPostVideoCol ? ($row['video'] ?? null) : null,
                'profilePicture' => $row['profile_picture'],
                'firstName' => $row['firstname'],
                'lastName' => $row['lastname'],
                'username' => $row['username'],
                'rawInstruments' => $row['instruments'] ?? null,
                'likeCount' => (int)$row['like_count'],
                'liked' => (int)$row['liked'] === 1,
                'commentCount' => (int)$row['comment_count'],
                'lastCommentAt' => $lastCommentAt,
                'lastActivity' => $lastCommentAt && strtotime($lastCommentAt) > strtotime($row['created_at']) ? $lastCommentAt : $row['created_at']
            ];
        }
        $stmt->close();
    } else {
        die("Error preparing the query: " . $conn->error);
    }
}

// Final safety sort to guarantee newest posts first, then focus matches, then my posts
if (!empty($posts)) {
    $focusKey = strtolower(trim((string)$focusInstrument));
    $me = (string)$username;
    usort($posts, function($a, $b) use ($focusKey, $me) {
        $aActivity = strtotime((string)($a['lastActivity'] ?? $a['createdAt'] ?? '')) ?: 0;
        $bActivity = strtotime((string)($b['lastActivity'] ?? $b['createdAt'] ?? '')) ?: 0;
        if ($aActivity !== $bActivity) return $bActivity <=> $aActivity; // newest activity first

        $aInstr = strtolower(trim((string)($a['instrument'] ?? '')));
        $bInstr = strtolower(trim((string)($b['instrument'] ?? '')));
        $aFocus = ($focusKey !== '' && $aInstr === $focusKey) ? 1 : 0;
        $bFocus = ($focusKey !== '' && $bInstr === $focusKey) ? 1 : 0;
        if ($aFocus !== $bFocus) return $bFocus - $aFocus; // focus match next

        $aMine = ((string)($a['username'] ?? '') === $me) ? 1 : 0;
        $bMine = ((string)($b['username'] ?? '') === $me) ? 1 : 0;
        if ($aMine !== $bMine) return $bMine - $aMine; // my posts afterwards

        return (int)($b['id'] ?? 0) <=> (int)($a['id'] ?? 0);
    });
}

// Top posts for sidebar: single box ranked by the higher of likes or comments
$topTrendingPosts = [];
$stmtTopTrending = $conn->prepare(
    "SELECT p.id, p.content, p.like_count,
            (SELECT COUNT(*) FROM comments c WHERE c.post_id = p.id) AS comment_count,
            u.firstname, u.lastname, u.profile_picture, u.instruments, u.unique_id AS user_id,
            GREATEST(p.like_count, (SELECT COUNT(*) FROM comments c2 WHERE c2.post_id = p.id)) AS trend_score
     FROM posts p
     JOIN users u ON p.username = u.username
     ORDER BY trend_score DESC, p.created_at DESC
     LIMIT 5"
);



if ($stmtTopTrending) {
    $stmtTopTrending->execute();
    $stmtTopTrending->bind_result(
        $tid,
        $tcontent,
        $tlikes,
        $tcomments,
        $tfn,
        $tln,
        $tpfp,
        $tInstruments,
        $tUserId,
        $tscore
    );
    while ($stmtTopTrending->fetch()) {
        // Determine dominant metric label
        $metric = ($tlikes >= $tcomments) ? 'likes' : 'comments';
        $value = ($metric === 'likes') ? (int)$tlikes : (int)$tcomments;
        $topTrendingPosts[] = [
            'id' => $tid,
            'content' => $tcontent,
            'likeCount' => (int)$tlikes,
            'commentCount' => (int)$tcomments,
            'author' => trim(($tfn ?: '') . ' ' . ($tln ?: '')),
            'profilePicture' => $tpfp,
            'rawInstruments' => $tInstruments,
            'user_id' => (int)$tUserId,
            'metric' => $metric,
            'value' => $value
        ];
    }
    $stmtTopTrending->close();
}

$allUserIds = [];
foreach ($posts as $p) {
    if (!empty($p['user_id'])) { $allUserIds[] = (int)$p['user_id']; }
}
foreach ($topTrendingPosts as $p) {
    if (!empty($p['user_id'])) { $allUserIds[] = (int)$p['user_id']; }
}

$ratingMetaBulk = get_rating_meta_bulk($conn, $allUserIds);

function extract_primary_instrument(?string $csv): string {
    if (empty($csv)) { return ''; }
    $parts = array_filter(array_map('trim', explode(',', $csv)));
    return $parts ? (string)$parts[0] : '';
}

foreach ($posts as &$post) {
    $uid = (int)($post['user_id'] ?? 0);
    $meta = $uid && isset($ratingMetaBulk[$uid]) ? $ratingMetaBulk[$uid] : ['weighted' => null, 'count' => 0, 'sum' => 0.0];
    $post['avgRating'] = $meta['weighted'];
    $post['ratingCount'] = (int)($meta['count'] ?? 0);
    $post['badgeMeta'] = get_rating_badge_meta($post['avgRating'], $post['ratingCount'], $meta['sum'] ?? null);
    $post['primaryInstrument'] = extract_primary_instrument($post['rawInstruments'] ?? null);
}
unset($post);

foreach ($topTrendingPosts as &$post) {
    $uid = (int)($post['user_id'] ?? 0);
    $meta = $uid && isset($ratingMetaBulk[$uid]) ? $ratingMetaBulk[$uid] : ['weighted' => null, 'count' => 0, 'sum' => 0.0];
    $post['avgRating'] = $meta['weighted'];
    $post['ratingCount'] = (int)($meta['count'] ?? 0);
    $post['badgeMeta'] = get_rating_badge_meta($post['avgRating'], $post['ratingCount'], $meta['sum'] ?? null);
    $post['primaryInstrument'] = extract_primary_instrument($post['rawInstruments'] ?? null);
}
unset($post);

// Get user preferences from user_preferences table
$userPreferences = [];
$stmt = $conn->prepare("SELECT genres, instruments FROM user_preferences WHERE username = ?");
if ($stmt) {
    $stmt->bind_param('s', $username);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $userPreferences['genres'] = !empty($row['genres']) ? array_map('trim', explode(',', $row['genres'])) : [];
        $userPreferences['instruments'] = !empty($row['instruments']) ? array_map('trim', explode(',', $row['instruments'])) : [];
    } else {
        // If user has no preferences, redirect to onboarding
        header('Location: onboarding.php');
        exit();
    }
    $stmt->close();
}

// Suggested Bands based on matching genres OR instruments
$suggestedBands = [];
$hasPreferences = !empty($userPreferences['genres']) || !empty($userPreferences['instruments']);

if ($hasPreferences) {
    // Get all bands and check for matches
    $sql = "SELECT DISTINCT g.id AS group_id, g.name AS group_name, 
                   COALESCE(g.description,'') AS description,
                   COALESCE(g.genre,'') AS band_genres,
                   COALESCE(g.instruments,'') AS band_instruments,
                   COALESCE(g.profile_picture,'images/Bands.jpg') AS profile_picture,
                   g.owner_username,
                   COALESCE(u.firstname,'') AS firstname, 
                   COALESCE(u.lastname,'') AS lastname
            FROM groups_master g
            JOIN users u ON u.username = g.owner_username
            WHERE g.owner_username != ?
            ORDER BY g.created_at DESC";
    
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param('s', $username);
        $stmt->execute();
        $result = $stmt->get_result();
        
        while ($row = $result->fetch_assoc()) {
            // Double check to exclude current user's bands
            if ($row['owner_username'] === $username) {
                continue; // Skip this band if it belongs to current user
            }
            
            $bandGenres = !empty($row['band_genres']) ? array_map('trim', explode(',', $row['band_genres'])) : [];
            $bandInstruments = !empty($row['band_instruments']) ? array_map('trim', explode(',', $row['band_instruments'])) : [];
            
            // Check for genre matches
            $genreMatch = false;
            if (!empty($userPreferences['genres']) && !empty($bandGenres)) {
                $genreMatch = count(array_intersect($userPreferences['genres'], $bandGenres)) > 0;
            }
            
            // Check for instrument matches
            $instrumentMatch = false;
            if (!empty($userPreferences['instruments']) && !empty($bandInstruments)) {
                $instrumentMatch = count(array_intersect($userPreferences['instruments'], $bandInstruments)) > 0;
            }
            
            // Add band if there's at least one match (genre OR instrument)
            if ($genreMatch || $instrumentMatch) {
                $suggestedBands[] = $row;
                if (count($suggestedBands) >= 5) break; // Limit to 5 suggestions
            }
        }
        $stmt->close();
    }
} else {
    // If user has no preferences, show recent bands as suggestions
    $sql = "SELECT DISTINCT g.id AS group_id, g.name AS group_name, 
                   COALESCE(g.description,'') AS description,
                   COALESCE(g.genre,'') AS band_genres,
                   COALESCE(g.instruments,'') AS band_instruments,
                   COALESCE(g.profile_picture,'images/Bands.jpg') AS profile_picture,
                   g.owner_username,
                   COALESCE(u.firstname,'') AS firstname, 
                   COALESCE(u.lastname,'') AS lastname
            FROM groups_master g
            JOIN users u ON u.username = g.owner_username
            WHERE g.owner_username != ?
            ORDER BY g.created_at DESC
            LIMIT 5";
    
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param('s', $username);
        $stmt->execute();
        $result = $stmt->get_result();
        
        while ($row = $result->fetch_assoc()) {
            // Double check to exclude current user's bands
            if ($row['owner_username'] === $username) {
                continue; // Skip this band if it belongs to current user
            }
            $suggestedBands[] = $row;
        }
        $stmt->close();
    }
}

// Instruments (This function remains unchanged)
function getInstrumentImageUrl($instrument) {
    $instruments = [
        "Violinist" => "https://img.icons8.com/color/48/violin.png",
        "Drummer" => "https://img.icons8.com/emoji/48/drum-emoji.png",
        "Guitarist" => "https://img.icons8.com/emoji/48/guitar-emoji.png",
        "Trumpeter" => "https://img.icons8.com/fluency/48/trumpet.png",
        "Pianist" => "https://img.icons8.com/fluency/48/electronic-music.png",
        "Bassist" => "https://img.icons8.com/color/48/bass-guitar.png",
        "Harpist" => "https://img.icons8.com/fluency/48/harp.png",
        "Cellist" => "https://img.icons8.com/fluency/48/cello.png",
        "Flautist" => "https://img.icons8.com/fluency/48/flute.png",
        "Trombonist" => "https://img.icons8.com/fluency/48/trombone.png",
        "Saxophonist" => "https://img.icons8.com/color/48/saxophone.png",
        "Thereminist" => "https://img.icons8.com/color/48/theremin.png"
    ];
    return $instruments[$instrument] ?? "images/Bands.jpg";
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>BandMate</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
    <style>
        :root {
            --primary-color: #30DFAB;
            --secondary-color: #2A9D8F;
            --dark-color: #264653;
            --light-color: #E9F5F2;
            --accent-color: #F4A261;
            --text-color: #333333;
            --text-light: #777777;
            --white: #FFFFFF;
            --gray-light: #F5F5F5;
            --gray-medium: #E0E0E0;
            --shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
            --shadow-hover: 0 6px 16px rgba(0, 0, 0, 0.12);
            --border-radius: 12px;
            --border-radius-sm: 8px;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Poppins', sans-serif;
            background-color: var(--gray-light);
            color: var(--text-color);
            line-height: 1.6;
        }

        /* Header: unified via component/navs.php. Local navbar styles removed to avoid conflicts. */

        /* Main Container */
        .main-container {
            max-width: 1400px; /* widen so side cards move closer to edges */
            margin: 0 auto;
            padding: 12px 14px; /* slightly tighter side padding */
            display: grid;
            grid-template-columns: 300px 1fr 340px; /* widen side columns a bit */
            gap: 18px;
            align-items: start;
        }

        .feed-column { display: flex; flex-direction: column; gap: 20px; }

        /* Sidebar */
        .sidebar { position: sticky; top: 72px; height: fit-content; }
        .sidebar .card { background:#fff; border-radius: var(--border-radius); box-shadow: var(--shadow); padding: 14px; margin-bottom: 16px; }
        .sidebar .card h4 { margin: 0 0 10px 0; font-size: 16px; font-weight: 700; color: #222; }
        /* Left suggestions */
        .leftbar { position: sticky; top: 72px; height: fit-content; }
        .leftbar .card { background:#fff; border-radius: var(--border-radius); box-shadow: var(--shadow); padding: 14px; }
        .band-item { display:flex; gap:10px; align-items:center; padding:10px; border:1px solid var(--gray-medium); border-radius:10px; margin-bottom:10px; background:#fafafa; text-decoration:none; color:inherit; }
        .band-item:hover { background:#f3f3f3; }
        .band-item .avatar { width:34px; height:34px; border-radius:50%; object-fit:cover; border:1px solid var(--gray-medium); }
        .band-item .title { font-size:14px; font-weight:600; color:#333; }
        .band-item .meta { font-size:12px; color: var(--text-light); }
        .no-suggestions { padding:20px; text-align:center; color: var(--text-light); font-size:14px; }
        .top-post { display:flex; gap:10px; align-items:center; padding:10px; border:1px solid var(--gray-medium); border-radius:10px; margin-bottom:10px; background:#fafafa; text-decoration:none; color:inherit; }
        .top-post:hover { background:#f3f3f3; }
        .top-post .counts { margin-left:auto; display:flex; gap:10px; color: var(--text-light); font-size:12px; align-items:center; }
        .top-post .title { font-size:14px; font-weight:600; color:#333; margin-bottom:2px; }
        .top-post .meta { font-size:12px; color: var(--text-light); display:flex; gap:8px; align-items:center; }
        .top-post .avatar { width:28px; height:28px; border-radius:50%; object-fit:cover; border:1px solid var(--gray-medium); }

        /* Create Post */
        .create-post {
            width: 100%;
            display: flex;
            justify-content: center;
        }

        .context {
            width: 100%;
            max-width: 600px;
            background-color: var(--white);
            padding: 16px;
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            transition: box-shadow 0.3s;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .context:hover {
            box-shadow: var(--shadow-hover);
        }

        .context img {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid #9aa3ae; /* dark grey ring */
        }

        .txt-card {
            flex-grow: 1;
            background: var(--gray-medium);
            padding: 12px 16px;
            border-radius: 25px;
            cursor: pointer;
            transition: background 0.2s;
        }

        .txt-card:hover {
            background: #CCCCCC;
        }

        .whatsonmind h3 {
            font-size: 16px;
            font-weight: 500;
            color: var(--text-color);
        }

        /* Post Container */
        .post-item {
            background-color: var(--white);
            border-radius: var(--border-radius);
            padding: 16px;
            margin-bottom: 20px;
            box-shadow: var(--shadow);
            transition: box-shadow 0.3s;
            width: 100%;
            max-width: 600px;
            margin: 0 auto 20px;
            position: relative;
        }

        .post-item:hover {
            box-shadow: var(--shadow-hover);
        }

        /* Make whole card clickable */
        .post-item.clickable {
            cursor: pointer;
        }

        .user-info {
            display: flex;
            align-items: flex-start;
            margin-bottom: 12px;
        }

        .post-profile-picture {
            width: 48px;
            height: 48px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid #9aa3ae; /* dark grey ring */
            margin-right: 12px;
        }

        .post-header-details {
            display: flex;
            flex-direction: column;
            flex-grow: 1; /* Allow details to take available space */
        }

        .post-name-and-instrument {
            display: flex;
            align-items: center;
            flex-wrap: wrap; /* Allow wrapping on small screens */
            gap: 6px;
        }

        .post-name-and-instrument a {
            font-weight: 600;
            font-size: 16px;
            text-decoration: none;
            color: var(--text-color);
            transition: color 0.2s;
            margin-right: 5px; /* Space between name and "is looking for" */
        }

        .post-name-and-instrument a:hover {
            color: var(--secondary-color);
        }

        .post-name-and-instrument span:not(.post-badge) {
            font-size: 16px;
            color: var(--text-color);
        }

        .post-primary-instrument {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 4px 10px;
            border-radius: 999px;
            background: #e0f2fe;
            color: #0f4c81;
            font-size: 13px !important;
            font-weight: 600;
        }

        .post-badge {
            font-size: 12px;
            padding: 0 4px;
            border-radius: 999px;
            text-transform: uppercase;
            font-weight: 600;
        }

        .rating-badge--newbie { background:#e2e8f0; color:#475569; }
        .rating-badge--beginner { background:#fee2e2; color:#b91c1c; }
        .rating-badge--intermediate { background:#fef3c7; color:#b45309; }
        .rating-badge--advanced { background:#dcfce7; color:#15803d; }
        .rating-badge--professional { background:#dbeafe; color:#1d4ed8; }

        .post-time {
            font-size: 12px;
            color: var(--text-light);
            margin-top: 2px; /* Space between name and time */
        }

        /* The post content, image and actions are in their correct places below */
        .post-content {
            margin: 12px 0;
            font-size: 15px;
            line-height: 1.6;
            white-space: pre-wrap;
            word-wrap: break-word;
        }
        /* See more/less clamp */
        .post-content.clamped {
            display: -webkit-box;
            -webkit-line-clamp: 8; /* show first ~8 lines */
            -webkit-box-orient: vertical;
            overflow: hidden;
            position: relative;
        }
        .see-more-btn {
            background: transparent;
            color: #6c63ff;
            border: none;
            font-weight: 600;
            cursor: pointer;
            padding: 0;
        }

        .post-image img {
            width: 100%;
            max-height: 400px;
            border-radius: var(--border-radius-sm);
            object-fit: cover;
            margin: 12px 0;
        }

        .post-actions {
            display: flex;
            align-items: center;
            gap: 20px;
            margin-top: 12px;
            padding-top: 12px;
            border-top: 1px solid var(--gray-medium);
        }

        .post-actions i {
            font-size: 20px;
            cursor: pointer;
            color: var(--text-light);
            transition: color 0.2s;
        }

        .post-actions i:hover {
            color: var(--secondary-color);
        }

        .post-actions i.liked {
            color: #FF4D4D;
        }

        .post-actions i.liked:hover {
            color: #FF4D4D;
        }

        .like-count, .comment-count {
            font-size: 14px;
            color: var(--text-light);
            margin-left: -15px; /* Adjust to bring count closer to icon */
            margin-right: 5px; /* Space between count and next icon/button */
        }

        .delete-button-inline {
            background-color: #FF4D4D;
            color: var(--white);
            border: none;
            border-radius: var(--border-radius-sm);
            padding: 5px 10px; /* Smaller padding for inline button */
            cursor: pointer;
            font-family: 'Poppins', sans-serif;
            font-size: 14px;
            transition: background-color 0.2s;
            margin-left: auto; /* Push delete button to the right */
        }

        .delete-button-inline:hover {
            background-color: #E60000;
        }

        /* Create Post Popup */
        .create-post-container {
            display: none;
            position: fixed;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            background-color: var(--white);
            padding: 20px;
            border-radius: var(--border-radius);
            box-shadow: 0 0 20px rgba(0, 0, 0, 0.2);
            width: 90%;
            max-width: 600px;
            max-height: 90vh;
            overflow-y: auto;
            z-index: 1001;
        }

        .create-post-container h3 {
            color: var(--text-color);
            margin-bottom: 16px;
            font-weight: 600;
        }

        .xmark-icon {
            position: absolute;
            top: 16px;
            right: 16px;
            font-size: 24px;
            color: var(--text-light);
            cursor: pointer;
            transition: color 0.2s;
        }

        .xmark-icon:hover {
            color: var(--text-color);
        }

        .profile-info {
            display: flex;
            align-items: center;
            margin-bottom: 16px;
        }

        .picture {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid #9aa3ae; /* dark grey ring */
        }

        .name {
            margin-left: 12px;
            font-weight: 600;
        }

        .create-post-container textarea {
            width: 100%;
            height: 120px;
            padding: 12px;
            border: 1px solid var(--gray-medium);
            border-radius: var(--border-radius-sm);
            resize: none;
            font-family: 'Poppins', sans-serif;
            margin-bottom: 12px;
        }

        .create-post-container textarea:focus {
            outline: none;
            border-color: var(--primary-color);
        }

        #image-preview-container {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 12px;
        }

        .img-wrapper {
            position: relative;
            width: 100px;
            height: 100px;
        }

        .preview-image {
            width: 100%;
            height: 100%;
            object-fit: cover;
            border-radius: var(--border-radius-sm);
        }

        .remove-btn {
            position: absolute;
            top: 5px;
            right: 5px;
            background: rgba(0, 0, 0, 0.7);
            color: var(--white);
            border: none;
            border-radius: 50%;
            width: 24px;
            height: 24px;
            font-size: 12px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .add-post {
            padding: 12px;
            border: 1px dashed var(--gray-medium);
            border-radius: var(--border-radius-sm);
            margin-bottom: 16px;
        }

        .addpost-text {
            display: flex;
            align-items: center;
            gap: 16px;
        }

        .addpost-text h4 {
            font-size: 14px;
            font-weight: 500;
            color: var(--text-light);
        }

        .addpost-text i {
            font-size: 20px;
            cursor: pointer;
            transition: transform 0.2s;
        }

        .addpost-text i:hover {
            transform: scale(1.1);
        }

        .addpost-text .image {
            color: #F7374F;
        }

        .addpost-text .guitar {
            color: #059212;
        }

        .post-button {
            width: 100%;
            padding: 12px;
            background-color: var(--primary-color);
            color: var(--white);
            border: none;
            border-radius: var(--border-radius-sm);
            font-weight: 600;
            cursor: pointer;
            transition: background-color 0.2s;
        }

        .post-button:hover {
            background-color: var(--secondary-color);
        }

        /* Chips for user genres */
        .genre-chips {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            margin-top: 6px;
        }
        .genre-chip {
            background: var(--gray-light);
            border: 1px solid var(--gray-medium);
            color: var(--text-light);
            border-radius: 12px;
            padding: 2px 8px;
            font-size: 12px;
        }

        /* Instrument Popup */
        .looking-popup-wrapper {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
            z-index: 1002;
            justify-content: center;
            align-items: center;
        }

        .looking-popup {
            background-color: var(--white);
            border-radius: var(--border-radius);
            width: 90%;
            max-width: 500px;
            max-height: 80vh;
            overflow-y: auto;
            padding: 20px;
            box-shadow: 0 0 20px rgba(0, 0, 0, 0.2);
        }

        .looking-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 16px;
        }

        .looking-header h3 {
            font-weight: 600;
            color: var(--text-color);
        }

        .looking-header i {
            font-size: 20px;
            cursor: pointer;
            color: var(--text-light);
            transition: color 0.2s;
        }

        .looking-header i:hover {
            color: var(--text-color);
        }

        .search-input-wrapper {
            position: relative;
            margin-bottom: 16px;
        }

        .search-input-wrapper i {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--text-light);
        }

        .search-input-wrapper input {
            width: 100%;
            padding: 10px 10px 10px 40px;
            border: 1px solid var(--gray-medium);
            border-radius: var(--border-radius-sm);
            font-family: 'Poppins', sans-serif;
        }

        .search-input-wrapper input:focus {
            outline: none;
            border-color: var(--primary-color);
        }

        .instrument {
            display: flex;
            align-items: center;
            padding: 12px;
            border-radius: var(--border-radius-sm);
            margin-bottom: 8px;
            cursor: pointer;
            transition: background-color 0.2s;
        }

        .instrument:hover {
            background-color: var(--gray-light);
        }

        .instrument img {
            width: 32px;
            height: 32px;
            margin-right: 12px;
        }

        /* Preferred instrument highlight */
        .instrument.preferred {
            background-color: #f0f2f5; /* light grey bg */
            border: 1px solid #b6bdc7; /* grey border */
        }

        /* Genre list items (similar to instrument) */
        .genre {
            display: flex;
            align-items: center;
            padding: 12px;
            border-radius: var(--border-radius-sm);
            margin-bottom: 8px;
            cursor: pointer;
            transition: background-color 0.2s;
        }
        .genre:hover { background-color: var(--gray-light); }
        .genre.preferred {
            background-color: #f0f2f5; /* light grey bg */
            border: 1px solid #b6bdc7; /* grey border */
        }

        /* Comment Popup */
        .comment-popup {
            display: none;
            position: fixed;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            background-color: var(--white);
            border-radius: var(--border-radius);
            box-shadow: 0 0 20px rgba(0, 0, 0, 0.2);
            width: 90%;
            max-width: 500px;
            max-height: 80vh;
            overflow: hidden;
            z-index: 1002;
            flex-direction: column;
        }

        .popup-header {
            padding: 16px;
            border-bottom: 1px solid var(--gray-medium);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .popup-header h3 {
            font-weight: 600;
            color: var(--text-color);
        }

        .close-popup {
            font-size: 24px;
            color: var(--text-light);
            cursor: pointer;
            transition: color 0.2s;
        }

        .close-popup:hover {
            color: var(--text-color);
        }

        .popup-content {
            flex-grow: 1;
            overflow-y: auto;
            padding: 16px;
        }

        .comment-container {
            background-color: var(--gray-light);
            border-radius: var(--border-radius-sm);
            padding: 12px;
            margin-bottom: 12px;
        }

        .comment-header {
            display: flex;
            align-items: center;
            margin-bottom: 8px;
        }

        .comment-profile-picture {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            object-fit: cover;
            margin-right: 12px;
            border: 1px solid var(--gray-medium);
        }

        .comment-author strong {
            font-size: 14px;
            font-weight: 600;
            display: block;
        }

        .comment-author small {
            font-size: 12px;
            color: var(--text-light);
        }

        .comment-text {
            font-size: 14px;
            color: var(--text-color);
        }

        .comment-input-container {
            padding: 16px;
            border-top: 1px solid var(--gray-medium);
            background-color: var(--white);
        }

        .input-with-icon {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .comment-input {
            flex-grow: 1;
            padding: 10px 16px;
            border: 1px solid var(--gray-medium);
            border-radius: 25px;
            resize: none;
            font-family: 'Poppins', sans-serif;
        }

        .comment-input:focus {
            outline: none;
            border-color: var(--primary-color);
        }

        .comment-submit-btn {
            background: none;
            border: none;
            cursor: pointer;
        }

        .comment-submit-btn i {
            font-size: 24px;
            color: var(--primary-color);
            transition: color 0.2s;
        }

        .comment-submit-btn i:hover {
            color: var(--secondary-color);
        }

        /* Responsive Design */
        @media (max-width: 1200px) {
            .main-container { grid-template-columns: 1fr 320px; }
            .leftbar { display:none; }
        }
        @media (max-width: 992px) {
            .main-container { grid-template-columns: 1fr; }
            .sidebar { position: static; }
        }
        @media (max-width: 768px) {
            .post-item {
                padding: 12px;
            }

            .post-actions {
                gap: 15px;
            }

            .create-post-container,
            .looking-popup,
            .comment-popup {
                width: 95%;
            }
        }

        @media (max-width: 480px) {
            .context {
                padding: 12px;
            }

            .context img {
                width: 45px;
                height: 45px;
            }

            .whatsonmind h3 {
                font-size: 14px;
            }

            .post-profile-picture {
                width: 42px;
                height: 42px;
            }

            .post-name {
                font-size: 15px;
            }

            .post-content {
                font-size: 14px;
            }

            .post-actions i {
                font-size: 18px;
            }
        }
    </style>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
    // Current logged-in username for comment owner checks
    const currentUsername = <?php echo json_encode($_SESSION['username'] ?? ''); ?>;
        const hasTeam = <?php echo $hasTeam ? 'true' : 'false'; ?>;

        // SweetAlert2 theme helpers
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

        const toast = Swal.mixin({
            toast: true,
            position: 'top-end',
            showConfirmButton: false,
            timer: 2000,
            timerProgressBar: true,
        });

        const showToast = (icon, title) => toast.fire({ icon, title });
        function openCreatePostIfAllowed() {
            // Open create post unconditionally (requested)
            createPostContainer.style.display = 'block';
        }
    </script>
</head>
<body>
    <?php include_once 'component/navs.php'; ?>

    <div class="main-container">
        <aside class="leftbar">
            <div class="card">
                <h4>Suggested Bands</h4>
                <?php if (!empty($suggestedBands)): ?>
                    <?php foreach ($suggestedBands as $b): ?>
                        <a class="band-item" href="group_view.php?group_id=<?php echo (int)$b['group_id']; ?>">
                            <img class="avatar" src="<?php echo htmlspecialchars($b['profile_picture']); ?>" alt="">
                            <div>
                                <div class="title"><?php echo htmlspecialchars($b['group_name']); ?></div>
                                <div class="meta">
                                    <div>Leader: <?php echo htmlspecialchars(trim(($b['firstname']?:'').' '.($b['lastname']?:'')) ?: ('@'.$b['owner_username'])); ?></div>
                                    <div>Looking for <?php echo htmlspecialchars($b['band_instruments'] ?? ''); ?></div>
                                </div>
                            </div>
                        </a>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="no-suggestions">No bands available yet.</div>
                <?php endif; ?>
            </div>

    <!-- Edit Comment Modal -->
    <div id="editCommentModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,.35); z-index:20050; align-items:center; justify-content:center;">
        <div style="background:#fff; width:min(520px, 92vw); border-radius:12px; box-shadow:0 16px 40px rgba(0,0,0,.2); overflow:hidden; position:relative; z-index:20051;">
            <div style="display:flex; align-items:center; justify-content:space-between; padding:12px 16px; border-bottom:1px solid #eee;">
                <h3 style="margin:0; font-size:18px;">Edit Comment</h3>
                <button onclick="closeEditCommentModal()" style="background:none;border:none;font-size:20px;cursor:pointer;color:#666">×</button>
            </div>
            <div style="padding:16px;">
                <form id="editCommentForm">
                    <textarea id="editCommentText" name="text" rows="4" style="width:100%; resize:vertical; padding:10px; border:1px solid #e0e0e0; border-radius:8px;" required></textarea>
                    <input type="hidden" name="comment_id" id="editCommentId">
                    <div style="display:flex; gap:8px; justify-content:flex-end; margin-top:12px;">
                        <button type="button" onclick="closeEditCommentModal()" style="background:#f0f2f5; border:1px solid #e0e0e0; padding:8px 12px; border-radius:8px; cursor:pointer;">Cancel</button>
                        <button type="submit" style="background:#222; color:#fff; border:none; padding:8px 14px; border-radius:8px; cursor:pointer;">Save</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
        </aside>

        <div class="feed-column">
            <div class="create-post">
            <div class="context" onclick="handleCreatePostClick()">
                <img src="<?php echo $profilePicture; ?>" alt="Profile Picture">
                <div class="txt-card">
                    <div class="whatsonmind">
                        <h3><?php echo "What's on your mind, " . $firstName . "?"; ?></h3>
                    </div>
                </div>
            </div>
            </div>

            <div id="posts-container">
            <?php foreach ($posts as $post): ?>
                <?php
                $profileLink = ($post['username'] === $_SESSION['username']) ? 'profile.php' : 'userprofile.php?username=' . urlencode($post['username']);
                $badgeMeta = $post['badgeMeta'] ?? get_rating_badge_meta($post['avgRating'], $post['ratingCount']);
                ?>
                <div class="post-item clickable" data-href="post_detail.php?id=<?php echo (int)$post['id']; ?>">
                    <div class="user-info" style="display:flex; align-items:center; gap:10px;">
                        <a href="<?php echo $profileLink; ?>"><img src="<?php echo $post['profilePicture'] ?: $defaultProfilePicture; ?>" alt="<?php echo $post['firstName'] . ' ' . $post['lastName']; ?>" class="post-profile-picture"></a>
                        <div class="post-header-details">
                            <div class="post-name-and-instrument">
                                <a href="<?php echo $profileLink; ?>"><?php echo htmlspecialchars($post['firstName'] . ' ' . $post['lastName']); ?></a>
                                <span class="post-badge <?php echo $badgeMeta['class']; ?>"><?php echo $badgeMeta['label']; ?></span>
                                <?php if (!empty($post['primaryInstrument'])): ?>
                                    <span class="post-primary-instrument">
                                        <i class="fa-solid fa-guitar" style="font-size:0.85rem;"></i>
                                        <?php echo htmlspecialchars($post['primaryInstrument']); ?>
                                    </span>
                                <?php endif; ?>
                                <?php if (!empty($post['instrument'])): ?>
                                    <span> is looking for </span>
                                    <img src="<?php echo getInstrumentImageUrl($post['instrument']); ?>" alt="<?php echo htmlspecialchars($post['instrument']); ?>" style="width: 20px; height: 20px; vertical-align: middle;">
                                    <span><?php echo htmlspecialchars($post['instrument']); ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="post-time">
                                <small><?php echo date("F j, Y, g:i a", strtotime($post['createdAt'])); ?></small>
                            </div>
                        </div>
                        <div class="post-more-wrapper" style="position:relative; margin-left:auto;">
                            <button class="post-more-btn" aria-label="More" style="background:transparent;border:none;cursor:pointer;padding:6px;color:#6c757d;" onclick="event.stopPropagation(); togglePostMenu(this.nextElementSibling)"><i class="fa-solid fa-ellipsis"></i></button>
                            <div class="post-menu" style="display:none; position:absolute; top:28px; right:0; background:#fff; border:1px solid #e9ecef; border-radius:8px; box-shadow:0 8px 20px rgba(0,0,0,.12); min-width:160px; z-index:10003;">
                                <button type="button" class="menu-item" style="width:100%; text-align:left; background:none; border:none; padding:8px 12px; cursor:pointer;" onclick="event.stopPropagation(); openReportModal('Post', <?php echo (int)$post['id']; ?>); hideAllPostMenus();">Report</button>
                                <?php if ($post['username'] === $_SESSION['username']): ?>
                                    <button type="button" class="menu-item" style="width:100%; text-align:left; background:none; border:none; padding:8px 12px; cursor:pointer;" onclick="event.stopPropagation(); openEditPostModal(<?php echo (int)$post['id']; ?>); hideAllPostMenus();">Edit</button>
                                    <button type="button" class="menu-item" style="width:100%; text-align:left; background:none; border:none; padding:8px 12px; cursor:pointer; color:#e57373;" onclick="event.stopPropagation(); deletePost(<?php echo (int)$post['id']; ?>); hideAllPostMenus();">Delete</button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <?php if (!empty($post['genre'])): ?>
                        <div class="genre-chips" style="margin-top:4px;">
                            <span class="genre-chip"><?php echo htmlspecialchars($post['genre']); ?></span>
                        </div>
                    <?php endif; ?>

                    <?php 
                        $rawContent = (string)($post['content'] ?? '');
                        $tooLong = (mb_strlen($rawContent) > 300 || substr_count($rawContent, "\n") > 8);
                    ?>
                    <div class="post-content <?php echo $tooLong ? 'clamped' : ''; ?>" data-post-id="<?php echo $post['id']; ?>"><?php echo nl2br(htmlspecialchars($post['content'])); ?></div>
                    <?php if ($tooLong): ?>
                        <button class="see-more-btn" data-target="<?php echo $post['id']; ?>">See more</button>
                    <?php endif; ?>

                    <?php
                        $rendered = false;
                        // 1) Prefer dedicated video column
                        if (!empty($post['video'])) {
                            $rendered = true;
                            echo '<div class="post-video">'
                               . '<video src="' . htmlspecialchars($post['video']) . '" controls style="width:100%; max-height:420px; border-radius:8px; background:#000;">'
                               . 'Your browser does not support the video tag.'
                               . '</video>'
                               . '</div>';
                        }
                        // 2) Backward-compat: if image path is actually a video file, render as video
                        if (!$rendered && !empty($post['image'])) {
                            $ext = strtolower(pathinfo($post['image'], PATHINFO_EXTENSION));
                            $isVid = in_array($ext, ['mp4','webm','ogg','mov','mkv'], true);
                            if ($isVid) {
                                $rendered = true;
                                echo '<div class="post-video">'
                                   . '<video src="' . htmlspecialchars($post['image']) . '" controls style="width:100%; max-height:420px; border-radius:8px; background:#000;">'
                                   . 'Your browser does not support the video tag.'
                                   . '</video>'
                                   . '</div>';
                            }
                        }
                        // 3) Otherwise render as image
                        if (!$rendered && !empty($post['image'])) {
                            echo '<div class="post-image">'
                               . '<img src="' . htmlspecialchars($post['image']) . '" alt="Post Image">'
                               . '</div>';
                        }
                    ?>

                    <div class="post-actions">
                        <i class="fa-regular fa-heart like-button <?php echo $post['liked'] ? 'liked' : ''; ?>" data-post-id="<?php echo $post['id']; ?>"></i>
                        <span class="like-count" id="like-count-<?php echo $post['id']; ?>"><?php echo $post['likeCount'] ?? 0; ?></span>
                        <i class="fa-regular fa-comment comment-button" onclick="openCommentPopup(<?php echo $post['id']; ?>)"></i>
                        <span class="comment-count" id="comment-count-<?php echo $post['id']; ?>"><?php echo $post['commentCount'] ?? 0; ?></span>
                    </div>
                </div>
            <?php endforeach; ?>
            </div>
        </div>

        <aside class="sidebar">
            <div class="card">
                <h4>Top Posts</h4>
                <div id="top-posts-list">
                <?php if (!empty($topTrendingPosts)): ?>
                    <?php foreach ($topTrendingPosts as $i => $p): ?>
                        <?php $topBadge = $p['badgeMeta'] ?? get_rating_badge_meta($p['avgRating'], $p['ratingCount']); ?>
                        <a class="top-post" href="post_detail.php?id=<?php echo (int)$p['id']; ?>">
                            <img class="avatar" src="<?php echo $p['profilePicture'] ?: $defaultProfilePicture; ?>" alt="">
                            <div>
                                <div class="title"><?php echo htmlspecialchars(mb_strimwidth($p['content'] ?: 'Post', 0, 80, '…')); ?></div>
                                <div class="meta">
                                    <span><?php echo htmlspecialchars($p['author'] ?: 'Someone'); ?></span>
                                    <span class="post-badge <?php echo $topBadge['class']; ?>">&nbsp;<?php echo $topBadge['label']; ?></span>
                                </div>
                            </div>
                            <div class="counts">
                                <span title="Likes"><i class="fa-regular fa-heart"></i> <?php echo (int)$p['likeCount']; ?></span>
                                <span title="Comments"><i class="fa-regular fa-comment"></i> <?php echo (int)$p['commentCount']; ?></span>
                            </div>
                        </a>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div style="color:#777;font-size:13px;">No posts yet.</div>
                <?php endif; ?>
                </div>
            </div>
        </aside>
    </div>

    <div class="create-post-container" id="createPost" style="<?php echo $hasTeam ? '' : 'display: none;'; ?>">
        <i class="fa-solid fa-circle-xmark xmark-icon" onclick="document.getElementById('createPost').style.display='none';"></i>
        <h3>Create Post</h3>
        <hr>
        <div class="profile-info">
            <img src="<?php echo htmlspecialchars($profilePicture); ?>" class="picture">
            <div>
                <h3 class="name"><?php echo htmlspecialchars($firstName . ' ' . $lastName); ?></h3>
                <span id="selectedInstrumentalist" style="color: var(--text-light); font-size: 14px; display:none;"></span>
                <div style="margin-top:6px; display:none;">
                    <span id="selectedGenreLabel"></span>
                </div>
                <?php if (!empty($userGenres)): ?>
                    <div class="genre-chips" style="display:none;">
                        <?php foreach ($userGenres as $g): ?>
                            <span class="genre-chip"><?php echo htmlspecialchars($g); ?></span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <form action="dashboard.php" method="POST" enctype="multipart/form-data">
            <textarea placeholder="What's on your mind?" name="post_content"></textarea>
            <input type="hidden" name="selected_instrument" id="selectedInstrumentInput">
            <input type="hidden" name="selected_genre" id="selectedGenreInput">

            <div id="image-preview-container"></div>

            <div class="add-post">
                <div class="addpost-text">
                    <h4>Add to your post</h4>
                    <i class="fa-regular fa-image image" id="image-icon" title="Add image"></i>
                    <i class="fa-solid fa-video" id="video-icon" title="Add video" style="color:#ff6b6b;"></i>
                    <i class="fa-solid fa-guitar guitar" id="openModal"></i>
                    <i class="fa-solid fa-tags" id="openGenreModal" style="color:#6c63ff;"></i>
                    <input type="file" name="post_image" id="file-input" style="display: none;" accept="image/*">
                    <input type="file" name="post_video" id="video-input" style="display: none;" accept="video/*">
                </div>
            </div>

            <button type="submit" name="submit_post" class="post-button">Post</button>
        </form>
    </div>

    <!-- Edit Post Modal -->
    <div id="editPostModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,.35); z-index:10050; align-items:center; justify-content:center;">
        <div style="background:#fff; width:min(560px, 92vw); border-radius:12px; box-shadow:0 16px 40px rgba(0,0,0,.2); overflow:hidden;">
            <div style="display:flex; align-items:center; justify-content:space-between; padding:12px 16px; border-bottom:1px solid #eee;">
                <h3 style="margin:0; font-size:18px;">Edit Post</h3>
                <button onclick="closeEditPostModal()" style="background:none;border:none;font-size:20px;cursor:pointer;color:#666">×</button>
            </div>
            <div style="padding:16px;">
                <form id="editPostForm">
                    <textarea id="editPostContent" name="content" rows="5" style="width:100%; resize:vertical; padding:10px; border:1px solid #e0e0e0; border-radius:8px;" required></textarea>
                    <input type="hidden" name="post_id" id="editPostId">
                    <div style="display:flex; gap:8px; justify-content:flex-end; margin-top:12px;">
                        <button type="button" onclick="closeEditPostModal()" style="background:#f0f2f5; border:1px solid #e0e0e0; padding:8px 12px; border-radius:8px; cursor:pointer;">Cancel</button>
                        <button type="submit" style="background:#222; color:#fff; border:none; padding:8px 14px; border-radius:8px; cursor:pointer;">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        // Prefill instrument from onboarding selection and reorder preferred instruments
        document.addEventListener('DOMContentLoaded', function() {
            const def = <?php echo json_encode($defaultInstrument, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT); ?>;
            const preferred = <?php echo json_encode($userInstruments, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT); ?>.map(s => (s||'').trim());
            const preferredGenres = <?php echo json_encode($userGenres, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT); ?>.map(s => (s||'').trim());

            // Reorder instruments: put preferred ones on top and highlight
            const list = document.getElementById('instrumentalistsList');
            if (list) {
                const items = Array.from(list.querySelectorAll('.instrument'));
                const isPreferred = (text) => preferred.includes(text.trim());
                const preferredItems = [];
                const otherItems = [];
                items.forEach(item => {
                    const label = item.textContent.trim();
                    if (isPreferred(label)) {
                        item.classList.add('preferred');
                        preferredItems.push(item);
                    } else {
                        otherItems.push(item);
                    }
                });
                // Append back in order
                [...preferredItems, ...otherItems].forEach(it => list.appendChild(it));
            }

            // IMPORTANT: Do not prefill instrument. User must choose explicitly.
            const input = document.getElementById('selectedInstrumentInput');
            const label = document.getElementById('selectedInstrumentalist');
            if (input) input.value = '';
            if (label) label.style.display = 'none';

            // Reorder genres list to put preferred genres first and highlight
            const gList = document.getElementById('genresList');
            if (gList) {
                const gItems = Array.from(gList.querySelectorAll('.genre'));
                const gPreferred = [];
                const gOthers = [];
                gItems.forEach(item => {
                    const label = item.textContent.trim();
                    if (preferredGenres.includes(label)) {
                        item.classList.add('preferred');
                        gPreferred.push(item);
                    } else {
                        gOthers.push(item);
                    }
                });
                [...gPreferred, ...gOthers].forEach(it => gList.appendChild(it));
            }

            // IMPORTANT: Do not prefill genre. User must choose explicitly.
            const gInput = document.getElementById('selectedGenreInput');
            const gLabel = document.getElementById('selectedGenreLabel');
            if (gInput) gInput.value = '';
            if (gLabel) gLabel.innerHTML = '';
        });

    // -------- Post Menu + Edit --------
    function hideAllPostMenus(){
        document.querySelectorAll('.post-menu').forEach(m => m.style.display = 'none');
    }
    function togglePostMenu(menuEl){
        // Close others
        document.querySelectorAll('.post-menu').forEach(m => { if (m !== menuEl) m.style.display = 'none'; });
        // Toggle current
        menuEl.style.display = (menuEl.style.display === 'block') ? 'none' : 'block';
        const handler = (ev)=>{
            if (!menuEl.contains(ev.target)) { menuEl.style.display = 'none'; document.removeEventListener('click', handler); }
        };
        setTimeout(()=> document.addEventListener('click', handler), 0);
    }

    function openEditPostModal(postId){
        // Find the post content text from the card
        const postCard = document.querySelector(`.post-item[data-href*="id=${postId}"]`);
        let existingText = '';
        if (postCard){
            const contentEl = postCard.querySelector('.post-content');
            if (contentEl) existingText = contentEl.textContent || '';
        }
        document.getElementById('editPostId').value = String(postId);
        document.getElementById('editPostContent').value = existingText.trim();
        const modal = document.getElementById('editPostModal');
        modal.style.display = 'flex';
    }
    function closeEditPostModal(){ document.getElementById('editPostModal').style.display = 'none'; }

    // Simple HTML escaper
    function escapeHTML(str){
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }
    function nl2br(str){
        return escapeHTML(str).replace(/\n/g, '<br>');
    }

    // See more/less toggle for long posts
    document.addEventListener('click', function(e){
        const btn = e.target.closest('.see-more-btn');
        if (!btn) return;
        const pid = btn.getAttribute('data-target');
        const content = document.querySelector(`.post-content[data-post-id="${pid}"]`);
        if (!content) return;
        const isClamped = content.classList.contains('clamped');
        if (isClamped){
            content.classList.remove('clamped');
            btn.textContent = 'See less';
        } else {
            content.classList.add('clamped');
            btn.textContent = 'See more';
        }
    });

    document.getElementById('editPostForm')?.addEventListener('submit', function(e){
        e.preventDefault();
        const fd = new FormData(this);
        fetch('update_post.php', { method:'POST', body: fd })
            .then(r=>r.text()).then(t=>{ try{ return JSON.parse(t);}catch(e){ throw new Error('Invalid JSON: '+t);} })
            .then(data => {
                if (data && data.success) {
                    const postId = fd.get('post_id');
                    const postCard = document.querySelector(`.post-item[data-href*="id=${postId}"]`);
                    if (postCard){
                        const contentEl = postCard.querySelector('.post-content');
                        if (contentEl) contentEl.innerHTML = nl2br(data.content || '');
                    }
                    closeEditPostModal();
                } else {
                    alert(data && data.message ? data.message : 'Failed to update post.');
                }
            })
            .catch(err => alert('Network error: ' + err.message));
    });

    </script>

    <div class="looking-popup-wrapper" id="lookingPopup">
        <div class="looking-popup">
            <div class="looking-header">
                <i id="closeLookingPopup" class="fa-solid fa-arrow-left"></i>
                <h3>What are you looking for?</h3>
            </div>
            <hr>
            <div class="search-input-wrapper">
                <i class="fa-solid fa-search"></i>
                <input type="text" placeholder="Search" id="searchBox">
            </div>
            <div class="instrumentalist-list" id="instrumentalistsList">
                <div class="instrument"><img src="https://img.icons8.com/color/48/violin.png" alt="violin"/>Violinist</div>
                <div class="instrument"><img src="https://img.icons8.com/emoji/48/drum-emoji.png" alt="drum-emoji"/>Drummer</div>
                <div class="instrument"><img src="https://img.icons8.com/emoji/48/guitar-emoji.png" alt="guitar-emoji"/>Guitarist</div>
                <div class="instrument"><img src="https://img.icons8.com/fluency/48/trumpet.png" alt="trumpet"/>Trumpeter</div>
                <div class="instrument"><img src="https://img.icons8.com/fluency/48/electronic-music.png" alt="electronic-music"/>Pianist</div>
                <div class="instrument"><img src="https://img.icons8.com/color/48/bass-guitar.png" alt="bass-guitar"/>Bassist</div>
                <div class="instrument"><img src="https://img.icons8.com/fluency/48/harp.png" alt="harp"/>Harpist</div>
                <div class="instrument"><img src="https://img.icons8.com/fluency/48/cello.png" alt="cello"/>Cellist</div>
                <div class="instrument"><img src="https://img.icons8.com/fluency/48/flute.png" alt="flute"/>Flautist</div>
                <div class="instrument"><img src="https://img.icons8.com/fluency/48/trombone.png" alt="trombone"/>Trombonist</div>
                <div class="instrument"><img src="https://img.icons8.com/color/48/saxophone.png" alt="saxophone"/>Saxophonist</div>
                <div class="instrument"><img src="https://img.icons8.com/color/48/theremin.png" alt="theremin"/>Thereminist</div>
            </div>
        </div>
    </div>

    <!-- Genre Popup -->
    <div class="looking-popup-wrapper" id="genrePopup">
        <div class="looking-popup">
            <div class="looking-header">
                <i id="closeGenrePopup" class="fa-solid fa-arrow-left"></i>
                <h3>Select a genre</h3>
            </div>
            <hr>
            <div class="search-input-wrapper">
                <i class="fa-solid fa-search"></i>
                <input type="text" placeholder="Search genre" id="genreSearchBox">
            </div>
            <div class="instrumentalist-list" id="genresList">
                <div class="genre">Rock</div>
                <div class="genre">Pop</div>
                <div class="genre">Jazz</div>
                <div class="genre">Blues</div>
                <div class="genre">Classical</div>
                <div class="genre">Hip-Hop</div>
                <div class="genre">R&B</div>
                <div class="genre">Metal</div>
                <div class="genre">Punk</div>
                <div class="genre">Country</div>
                <div class="genre">EDM</div>
                <div class="genre">Reggae</div>
                <div class="genre">Folk</div>
                <div class="genre">Soul</div>
                <div class="genre">Gospel</div>
            </div>
        </div>
    </div>

    <div class="comment-popup" id="commentPopup">
        <div class="popup-header">
            <h3>Comments</h3>
            <i class="fa-solid fa-circle-xmark close-popup" onclick="closeCommentPopup()"></i>
        </div>
        <div class="popup-content">
            <div id="commentList"></div>
        </div>
        <div class="comment-input-container">
            <form id="commentForm"> <div class="input-with-icon">
                    <img src="<?php echo htmlspecialchars($profilePicture); ?>" alt="Profile Picture" class="profile-picture" style="width: 40px; height: 40px; border-radius: 50%;">
                    <textarea name="comment" id="commentInput" class="comment-input" placeholder="Write a comment..." required></textarea>
                    <button type="submit" class="comment-submit-btn">
                        <i class="fa-solid fa-paper-plane"></i>
                    </button>
                </div>
                <input type="hidden" name="post_id" id="postIdInput" value="">
            </form>
        </div>
    </div>

<script>
    // Create Post
    document.querySelector('.txt-card').addEventListener('click', () => {
        document.getElementById('createPost').style.display = 'block';
    });

    // Image Upload open
    const imageIconEl = document.getElementById('image-icon');
    const imageInputEl = document.getElementById('file-input');
    if (imageIconEl && imageInputEl) {
        imageIconEl.addEventListener('click', () => imageInputEl.click());
    }

    // Video Upload open
    const videoIconEl = document.getElementById('video-icon');
    const videoInputEl = document.getElementById('video-input');
    if (videoIconEl && videoInputEl) {
        videoIconEl.addEventListener('click', () => videoInputEl.click());
    }

    // Show message if server blocked due to missing selection
    (function(){
        const params = new URLSearchParams(window.location.search);
        if (params.get('post_err') === 'empty') {
            Swal.fire({
                icon: 'info',
                title: 'Nothing to post',
                text: 'Add text, media, or tags before posting.',
            });
        }
    })();

    document.getElementById('file-input').addEventListener('change', function(event) {
        const previewContainer = document.getElementById('image-preview-container');
        previewContainer.innerHTML = ''; // Clear previous previews

        const files = event.target.files;
        if (files.length > 0) {
            // Only allow one image for simplicity for now
            const file = files[0];
            const reader = new FileReader();
            reader.onload = function(e) {
                const imgWrapper = document.createElement('div');
                imgWrapper.classList.add('img-wrapper');

                const img = document.createElement('img');
                img.src = e.target.result;
                img.classList.add('preview-image');

                const removeBtn = document.createElement('button');
                removeBtn.innerHTML = '×';
                removeBtn.classList.add('remove-btn');
                removeBtn.type = 'button'; // Important: Prevent form submission
                removeBtn.onclick = function() {
                    imgWrapper.remove();
                    document.getElementById('file-input').value = ''; // Clear file input
                };

                imgWrapper.appendChild(img);
                imgWrapper.appendChild(removeBtn);
                previewContainer.appendChild(imgWrapper);
            };
            reader.readAsDataURL(file);
        }
    });

    // Instrument Popup
    document.getElementById('openModal').addEventListener('click', () => {
        document.getElementById('lookingPopup').style.display = 'flex';
    });

    document.getElementById('closeLookingPopup').addEventListener('click', () => {
        document.getElementById('lookingPopup').style.display = 'none';
    });

    // Search Instruments
    document.getElementById('searchBox').addEventListener('input', function() {
        const filter = this.value.toLowerCase();
        const instruments = document.querySelectorAll('.instrument');

        instruments.forEach(item => {
            const text = item.textContent.toLowerCase();
            item.style.display = text.includes(filter) ? 'flex' : 'none';
        });
    });

    // Genre Popup
    document.getElementById('openGenreModal').addEventListener('click', () => {
        document.getElementById('genrePopup').style.display = 'flex';
    });
    document.getElementById('closeGenrePopup').addEventListener('click', () => {
        document.getElementById('genrePopup').style.display = 'none';
    });

    // Search Genres
    document.getElementById('genreSearchBox').addEventListener('input', function() {
        const filter = this.value.toLowerCase();
        const genres = document.querySelectorAll('#genresList .genre');
        genres.forEach(item => {
            const text = item.textContent.toLowerCase();
            item.style.display = text.includes(filter) ? 'flex' : 'none';
        });
    });

    // Select Genre
    document.querySelectorAll('#genresList .genre').forEach(item => {
        item.addEventListener('click', function() {
            const selectedGenre = this.textContent.trim();
            document.getElementById('selectedGenreInput').value = selectedGenre;
            const label = document.getElementById('selectedGenreLabel');
            if (label) {
                label.innerHTML = `<span class="genre-chip">${selectedGenre}</span>`;
            }
            document.getElementById('genrePopup').style.display = 'none';
        });
    });

    // Select Instrument
    document.querySelectorAll('.instrument').forEach(item => {
        item.addEventListener('click', function() {
            const selectedInstrument = this.textContent.trim();
            const selectedInstrumentImage = this.querySelector('img').src;
            document.getElementById("selectedInstrumentInput").value = selectedInstrument;

            const displayText = `Looking for ${selectedInstrument}`;
            document.getElementById("selectedInstrumentalist").innerHTML =
                `<img src="${selectedInstrumentImage}" alt="${selectedInstrument}" style="width: 20px; height: 20px; vertical-align: middle;">
                <span>${displayText}</span>`;

            document.getElementById('lookingPopup').style.display = 'none';
        });
    });

    function movePostToTop(postId){
        const container = document.getElementById('posts-container');
        if (!container) return;
        let card = container.querySelector(`.post-item .like-button[data-post-id="${postId}"]`);
        card = card ? card.closest('.post-item') : null;
        if (!card) {
            card = container.querySelector(`.post-item[data-href*="id=${postId}"]`);
        }
        if (card) {
            container.prepend(card);
        }
    }

    // Like Functionality
    document.querySelectorAll('.like-button').forEach(button => {
        button.addEventListener('click', function() {
            const postId = this.getAttribute('data-post-id');
            const likeCountSpan = document.getElementById(`like-count-${postId}`);
            const currentCount = parseInt(likeCountSpan.textContent) || 0;
            // const isLiked = this.classList.contains('liked'); // Not strictly needed for the logic, but good for understanding

            fetch('like.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `post_id=${postId}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    if (data.action === 'liked') {
                        likeCountSpan.textContent = currentCount + 1;
                        this.classList.add('liked');
                        this.classList.remove('fa-regular'); // Change to solid heart
                        this.classList.add('fa-solid');
                        refreshTopPosts();
                    } else if (data.action === 'unliked') {
                        likeCountSpan.textContent = currentCount - 1;
                        this.classList.remove('liked');
                        this.classList.remove('fa-solid'); // Change back to regular heart
                        this.classList.add('fa-regular');
                        refreshTopPosts();
                    }
                } else {
                    console.error('Like action failed:', data.message);
                }
            })
            .catch(error => console.error('Error:', error));
        });
    });

    // Refresh Top Posts sidebar
    function refreshTopPosts(){
        const container = document.getElementById('top-posts-list');
        if (!container) return;
        fetch(`get_top_posts.php?t=${Date.now()}`, { cache: 'no-store' })
            .then(r => r.text())
            .then(t => { try { return JSON.parse(t); } catch(e){ console.error('Invalid JSON from get_top_posts.php:', t); throw e; }})
            .then(out => {
                if (!out || !out.success) return;
                const items = Array.isArray(out.items) ? out.items : [];
                if (items.length === 0) {
                    container.innerHTML = '<div style="color:#777;font-size:13px;">No posts yet.</div>';
                    return;
                }
                container.innerHTML = items.map(p => {
                    const content = (p.content || 'Post');
                    const trimmed = content.length > 80 ? content.slice(0, 80) + '…' : content;
                    const author = (p.author && p.author.trim()) ? p.author : 'Someone';
                    const pfp = p.profilePicture || 'images/default.jpg';
                    return `
                        <a class="top-post" href="post_detail.php?id=${Number(p.id) || 0}">
                            <img class="avatar" src="${pfp}" alt="">
                            <div>
                                <div class="title">${escapeHtml(trimmed)}</div>
                                <div class="meta">
                                    <span>${escapeHtml(author)}</span>
                                </div>
                            </div>
                            <div class="counts">
                                <span title="Likes"><i class="fa-regular fa-heart"></i> ${Number(p.likeCount) || 0}</span>
                                <span title="Comments"><i class="fa-regular fa-comment"></i> ${Number(p.commentCount) || 0}</span>
                            </div>
                        </a>`;
                }).join('');
            })
            .catch(err => console.error('Failed to refresh top posts:', err));
    }

    // Simple HTML escaper for dynamic strings
    function escapeHtml(str){
        return String(str)
            .replaceAll('&','&amp;')
            .replaceAll('<','&lt;')
            .replaceAll('>','&gt;')
            .replaceAll('"','&quot;')
            .replaceAll("'",'&#039;');
    }

    // Fetch and render comments without toggling popup visibility
    function reloadComments(postId) {
        const commentList = document.getElementById('commentList');
        if (!commentList) return;

        // Clear previous comments
        commentList.innerHTML = '';

        // Fetch comments (no-cache + cache-busting ts)
        fetch(`fetch_comments.php?post_id=${postId}&t=${Date.now()}`, { cache: 'no-store' })
            .then(async (response) => {
                const text = await response.text();
                try { return JSON.parse(text); } catch (e) {
                    console.error('Invalid JSON from fetch_comments.php:', text);
                    throw e;
                }
            })
            .then(data => {
                if (Array.isArray(data) && data.length > 0) {
                    data.forEach(comment => {
                        const commentDiv = document.createElement('div');
                        commentDiv.classList.add('comment-container');
                        const commentProfilePic = comment.profilePicture ? comment.profilePicture : 'images/default.jpg';
                        const showDelete = (
                            (comment.username && currentUsername && comment.username === currentUsername) ||
                            (comment.postOwnerUsername && currentUsername && comment.postOwnerUsername === currentUsername)
                        );
                        const showEdit = (comment.username && currentUsername && comment.username === currentUsername);
                        commentDiv.innerHTML = `
                            <div class="comment-header" style="position:relative;">
                                <img src="${commentProfilePic}"
                                    alt="${comment.firstName || 'Unknown'} ${comment.lastName || 'Unknown'}"
                                    class="comment-profile-picture">
                                <div class="comment-author">
                                    <strong>${comment.firstName || 'Unknown'} ${comment.lastName || 'Unknown'}</strong>
                                    <small>${new Date(comment.createdAt).toLocaleString()}</small>
                                </div>
                                <button class="comment-menu-btn" aria-label="More" style="margin-left:auto; background:transparent; border:none; cursor:pointer; color:#6c757d;">
                                    <i class="fa-solid fa-ellipsis"></i>
                                </button>
                                <div class="comment-menu" style="display:none; position:absolute; top:28px; right:0; background:#fff; border:1px solid #e9ecef; border-radius:8px; box-shadow:0 8px 20px rgba(0,0,0,.12); min-width:160px; z-index:10003;">
                                    <button type="button" class="menu-item" style="width:100%; text-align:left; background:none; border:none; padding:8px 12px; cursor:pointer;" onclick="openReportModal('Comment', ${comment.id})">Report</button>
                                    ${showEdit ? `<button type="button" class="menu-item" style="width:100%; text-align:left; background:none; border:none; padding:8px 12px; cursor:pointer;" onclick="openEditCommentFromMenu(this, ${comment.id})">Edit</button>` : ''}
                                    ${showDelete ? `<button type="button" class="menu-item" style="width:100%; text-align:left; background:none; border:none; padding:8px 12px; cursor:pointer; color:#c0392b;" onclick="deleteComment(${comment.id})">Delete</button>` : ''}
                                </div>
                            </div>
                            <p class="comment-text">${comment.text || ''}</p>
                        `;
                        // wire menu toggle
                        const btn = commentDiv.querySelector('.comment-menu-btn');
                        const menu = commentDiv.querySelector('.comment-menu');
                        btn.addEventListener('click', (e)=>{ e.stopPropagation(); toggleCommentMenu(menu); });
                        commentList.appendChild(commentDiv);
                    });
                } else {
                    commentList.innerHTML = '<p class="no-comments-message" style="text-align: center; color: var(--text-light);">No comments yet. Be the first to comment!</p>';
                }
            })
            .catch(error => console.error('Error fetching comments:', error));
    }

    // Comment Popup
    function openCommentPopup(postId) {
        const popup = document.getElementById('commentPopup');
        document.getElementById('postIdInput').value = postId;
        reloadComments(postId);
        popup.style.display = 'flex';
    }

    function closeCommentPopup() {
        document.getElementById('commentPopup').style.display = 'none';
    }

    // Submit Comment (AJAX)
    document.getElementById('commentForm').addEventListener('submit', function(e) {
        e.preventDefault(); // Prevent the default form submission

        const formData = new FormData(this);
        const postId = document.getElementById('postIdInput').value;
        const commentInput = document.getElementById('commentInput');
        const commentList = document.getElementById('commentList');
        const commentCountSpan = document.getElementById(`comment-count-${postId}`);

        // Trim and validate
        const trimmed = (commentInput.value || '').trim();
        if (!trimmed) {
            return; // do nothing on empty-only whitespace
        }
        formData.set('comment', trimmed);

        // Disable submit button during request
        const submitBtn = this.querySelector('.comment-submit-btn');
        submitBtn.disabled = true;

        fetch('submit_comment.php', {
            method: 'POST',
            body: formData
        })
        .then(response => {
            if (!response.ok) {
                return response.json().then(err => { throw new Error(err.message || 'Server error'); });
            }
            return response.text().then(text => { try { return JSON.parse(text); } catch (e) { console.error('Invalid JSON from submit_comment.php:', text); throw e; } });
        })
        .then(data => {
            if (data.success) {
                // Update comment count
                const currentCount = parseInt(commentCountSpan.textContent) || 0;
                commentCountSpan.textContent = currentCount + 1;

                // Remove "No comments yet" message if present
                const noMsg = commentList.querySelector('.no-comments-message');
                if (noMsg) noMsg.remove();

                // Build the new comment block (optimistic render)
                const newDiv = document.createElement('div');
                newDiv.classList.add('comment-container');
                const pic = (data.comment && data.comment.profilePicture) ? data.comment.profilePicture : 'images/default.jpg';
                const first = (data.comment && data.comment.firstName) ? data.comment.firstName : 'Unknown';
                const last = (data.comment && data.comment.lastName) ? data.comment.lastName : 'Unknown';
                const text = (data.comment && data.comment.text) ? data.comment.text : '';
                const cid = data.comment && data.comment.id ? Number(data.comment.id) : 0;
                newDiv.innerHTML = `
                    <div class="comment-header" style="position:relative;">
                        <img src="${pic}" alt="${first} ${last}" class="comment-profile-picture">
                        <div class="comment-author">
                            <strong>${first} ${last}</strong>
                            <small>Just now</small>
                        </div>
                        <button class="comment-menu-btn" aria-label="More" style="margin-left:auto; background:transparent; border:none; cursor:pointer; color:#6c757d;">
                            <i class="fa-solid fa-ellipsis"></i>
                        </button>
                        <div class="comment-menu" style="display:none; position:absolute; top:28px; right:0; background:#fff; border:1px solid #e9ecef; border-radius:8px; box-shadow:0 8px 20px rgba(0,0,0,.12); min-width:160px; z-index:10003;">
                            <button type="button" class="menu-item" style="width:100%; text-align:left; background:none; border:none; padding:8px 12px; cursor:pointer;" onclick="openReportModal('Comment', ${cid})">Report</button>
                            ${cid ? `<button type=\"button\" class=\"menu-item\" style=\"width:100%; text-align:left; background:none; border:none; padding:8px 12px; cursor:pointer;\" onclick=\"openEditCommentFromMenu(this, ${cid})\">Edit</button>` : ''}
                            ${cid ? `<button type=\"button\" class=\"menu-item\" style=\"width:100%; text-align:left; background:none; border:none; padding:8px 12px; cursor:pointer; color:#e57373;\" onclick=\"deleteComment(${cid})\">Delete</button>` : ''}
                        </div>
                    </div>
                    <p class="comment-text">${text}</p>
                `;
                // wire menu toggle
                const btn2 = newDiv.querySelector('.comment-menu-btn');
                const menu2 = newDiv.querySelector('.comment-menu');
                btn2.addEventListener('click', (e)=>{ e.stopPropagation(); toggleCommentMenu(menu2); });
                // Prepend to top
                commentList.prepend(newDiv);

                // Clear input
                commentInput.value = '';

                // Optionally resync from server to ensure canonical order
                // reloadComments(postId);
                // Update Top Posts sidebar counts
                movePostToTop(postId);
                if (typeof refreshTopPosts === 'function') { refreshTopPosts(); }
            } else {
                alert('Error submitting comment: ' + data.message);
            }
        })
        .catch(error => console.error('Error submitting comment:', error.message))
        .finally(() => { submitBtn.disabled = false; });
    });

    // Delete Post with SweetAlert2
    async function deletePost(postId) {
        const res = await swalConfirm({ title: 'Delete this post?', text: 'This action cannot be undone.', confirmText: 'Delete', confirmButtonColor: '#e57373' });
        if (!res.isConfirmed) return;
        try {
            const r = await fetch('delete_post.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: `post_id=${postId}` });
            const data = await r.json();
            if (data.success) {
                const postElement = document.querySelector(`.post-item .like-button[data-post-id="${postId}"]`);
                if (postElement) {
                    postElement.closest('.post-item').remove();
                } else {
                    const allPosts = document.querySelectorAll('.post-item');
                    allPosts.forEach(post => { if (post.querySelector(`[data-post-id="${postId}"]`)) post.remove(); });
                }
                showToast('success', 'Post deleted');
            } else {
                Swal.fire({ icon: 'error', title: 'Delete failed', text: data.message || 'Unable to delete the post.', confirmButtonColor: '#30DFAB' });
            }
        } catch (err) {
            Swal.fire({ icon: 'error', title: 'Network error', text: String(err.message || err), confirmButtonColor: '#30DFAB' });
        }
    }

    // Close popups when clicking on overlay
    document.querySelectorAll('.looking-popup-wrapper, .comment-popup').forEach(popup => {
        popup.addEventListener('click', function(e) {
            if (e.target === this) {
                this.style.display = 'none';
            }
        });
    });

    // Toggle a specific comment menu and close others
    function toggleCommentMenu(menuEl){
        document.querySelectorAll('.comment-menu').forEach(m => { if (m !== menuEl) m.style.display = 'none'; });
        menuEl.style.display = (menuEl.style.display === 'block') ? 'none' : 'block';
        // close on outside click
        const handler = (ev)=>{
            if (!menuEl.contains(ev.target)) { menuEl.style.display = 'none'; document.removeEventListener('click', handler); }
        };
        setTimeout(()=> document.addEventListener('click', handler), 0);
    }

    // Delete comment (owner only)
    async function deleteComment(commentId){
        const res = await swalConfirm({ title: 'Delete this comment?', text: 'This action cannot be undone.', confirmText: 'Delete', confirmButtonColor: '#e57373' });
        if (!res.isConfirmed) return;
        const postId = document.getElementById('postIdInput')?.value || '';
        fetch('delete_comment.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: `comment_id=${encodeURIComponent(commentId)}`
        })
        .then(r=>r.text()).then(t=>{ try{ return JSON.parse(t);}catch(e){ throw new Error('Invalid JSON: '+t);} })
        .then(out => {
            if (out && out.success) {
                const container = Array.from(document.querySelectorAll('.comment-container'))
                    .find(div => div.querySelector(`.comment-menu button[onclick*="${commentId}"]`));
                if (container) container.remove();
                if (postId) {
                    const cnt = document.getElementById(`comment-count-${postId}`);
                    if (cnt) { const cur = parseInt(cnt.textContent)||0; cnt.textContent = Math.max(0, cur-1); }
                }
                if (typeof refreshTopPosts === 'function') { refreshTopPosts(); }
                showToast('success', 'Comment deleted');
            } else {
                Swal.fire({ icon: 'error', title: 'Delete failed', text: out && out.message ? out.message : 'Failed to delete comment.', confirmButtonColor: '#30DFAB' });
            }
        })
        .catch(err => Swal.fire({ icon: 'error', title: 'Network error', text: err.message, confirmButtonColor: '#30DFAB' }));
    }

    // Navigate when clicking a post card, but ignore interactive elements
    document.querySelectorAll('.post-item.clickable').forEach(card => {
        card.addEventListener('click', function(e) {
            // Do not navigate if click was on links, buttons, inputs, or icons inside actions
            if (e.target.closest('a, button, input, textarea, .like-button, .comment-button, .more-button')) return;
            const href = this.getAttribute('data-href');
            if (href) window.location.href = href;
        });
    });

    // Reporting helpers (modal-based)
    function reportItem(type, targetId){
        // Backward compatibility: open the new modal
        openReportModal(type, targetId);
    }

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
        if (!reason){
          Swal.fire({ icon:'info', title:'Reason required', text:'Please provide a reason for your report.', confirmButtonColor:'#30DFAB' });
          return;
        }
        const fullReason = category ? `${category}: ${reason}` : reason;
        const form = new URLSearchParams();
        form.append('type', type);
        form.append('target_id', String(targetId));
        form.append('reason', fullReason);
        fetch('create_report.php', { method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body: form.toString() })
          .then(r=>r.text()).then(t=>{ try{ return JSON.parse(t);}catch(e){ throw new Error('Invalid JSON: '+t);} })
          .then(out=>{
            if(out && out.ok){ closeReportModal(); showToast('success', 'Report submitted'); }
            else { Swal.fire({ icon:'error', title:'Report failed', text:(out && out.error ? out.error : 'Unknown error'), confirmButtonColor:'#30DFAB' }); }
          })
          .catch(err=> Swal.fire({ icon:'error', title:'Network error', text: err.message, confirmButtonColor:'#30DFAB' }));
    }
</script>

 

<script>
// ----- Edit Comment flow (Dashboard) -----
let __editCommentTargetEl = null;
function openEditCommentFromMenu(btn, commentId){
    const container = btn.closest('.comment-container');
    const textEl = container ? container.querySelector('.comment-text') : null;
    if (!textEl) return;
    openEditCommentModal(commentId, textEl.textContent || '', textEl);
    if (typeof hideAllPostMenus === 'function') hideAllPostMenus();
}

function openEditCommentModal(commentId, currentText, targetEl){
    __editCommentTargetEl = targetEl || null;
    document.getElementById('editCommentId').value = String(commentId);
    document.getElementById('editCommentText').value = (currentText || '').trim();
    // Close any open comment menus to avoid stacking overlap
    document.querySelectorAll('.comment-menu').forEach(m => m.style.display = 'none');
    const modal = document.getElementById('editCommentModal');
    // Move modal to body to escape any overflow/stacking from ancestors
    if (modal && modal.parentElement !== document.body) {
        document.body.appendChild(modal);
    }
    modal.style.display = 'flex';
    // Focus textarea for better UX
    const ta = document.getElementById('editCommentText');
    if (ta) setTimeout(()=> ta.focus(), 0);
}
function closeEditCommentModal(){
    document.getElementById('editCommentModal').style.display = 'none';
    __editCommentTargetEl = null;
}

document.addEventListener('DOMContentLoaded', ()=>{
  const form = document.getElementById('editCommentForm');
  if (form){
    form.addEventListener('submit', function(e){
      e.preventDefault();
      const fd = new FormData(this);
      fetch('update_comment.php', { method:'POST', body: fd })
        .then(r=>r.text()).then(t=>{ try{ return JSON.parse(t);}catch(e){ throw new Error('Invalid JSON: '+t);} })
        .then(out => {
          if (out && out.success) {
            if (__editCommentTargetEl) { __editCommentTargetEl.textContent = out.text || ''; }
            closeEditCommentModal();
          } else {
            Swal.fire({ icon:'error', title:'Update failed', text:(out && out.message ? out.message : 'Failed to update comment.'), confirmButtonColor:'#30DFAB' });
          }
        })
        .catch(err => Swal.fire({ icon:'error', title:'Network error', text: err.message, confirmButtonColor:'#30DFAB' }));
    });
  }
});
</script>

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
      <button class="btn btn-muted" onclick="closeReportModal()">Cancel</button>
      <button class="btn btn-dark" onclick="submitGlobalReport()">Submit</button>
    </div>
  </div>
</div>

</body>
</html>