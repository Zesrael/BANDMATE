<?php
session_start();
require_once __DIR__ . '/connectdb.php';

header('Content-Type: application/json');

// Fallback default pfp
$defaultProfilePicture = 'images/default.jpg';

$topTrendingPosts = [];
$stmtTopTrending = $conn->prepare(
    "SELECT p.id, p.content, p.like_count,
            (SELECT COUNT(*) FROM comments c WHERE c.post_id = p.id) AS comment_count,
            u.firstname, u.lastname, u.profile_picture,
            GREATEST(p.like_count, (SELECT COUNT(*) FROM comments c2 WHERE c2.post_id = p.id)) AS trend_score
     FROM posts p
     JOIN users u ON p.username = u.username
     ORDER BY trend_score DESC, p.created_at DESC
     LIMIT 5"
);

if ($stmtTopTrending) {
    $stmtTopTrending->execute();
    $stmtTopTrending->bind_result($tid, $tcontent, $tlikes, $tcomments, $tfn, $tln, $tpfp, $tscore);
    while ($stmtTopTrending->fetch()) {
        $topTrendingPosts[] = [
            'id' => (int)$tid,
            'content' => (string)$tcontent,
            'likeCount' => (int)$tlikes,
            'commentCount' => (int)$tcomments,
            'author' => trim(($tfn ?: '') . ' ' . ($tln ?: '')),
            'profilePicture' => $tpfp ?: $defaultProfilePicture
        ];
    }
    $stmtTopTrending->close();
}

echo json_encode(['success' => true, 'items' => $topTrendingPosts]);
