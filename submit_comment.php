<?php
session_start();

include 'connectdb.php';

// Ensure clean JSON: don't echo PHP warnings/notices to the response
@ini_set('display_errors', '0');

if (!isset($_SESSION['username'])) {
    header("Location: login.php"); 
    exit();
}

header('Content-Type: application/json');

$username = $_SESSION['username'];
$comment = trim($_POST['comment']);
$postId = intval($_POST['post_id']);

if (empty($postId) || empty($comment)) {
    echo json_encode(['success' => false, 'message' => 'Invalid input: post_id or comment is missing.']);
    exit();
}

// Insert the comment into the database
$insertStmt = $conn->prepare("INSERT INTO comments (post_id, username, comment) VALUES (?, ?, ?)");
if (!$insertStmt) {
    echo json_encode(['success' => false, 'message' => 'Prepare failed: ' . $conn->error]);
    exit();
}
$insertStmt->bind_param("iss", $postId, $username, $comment);

if ($insertStmt->execute()) {
    $commentId = $insertStmt->insert_id;
    $insertStmt->close();

    $selectStmt = $conn->prepare("SELECT c.comment, c.created_at, u.firstname, u.lastname, u.profile_picture 
                            FROM comments c 
                            JOIN users u ON c.username = u.username 
                            WHERE c.id = ?");
    if (!$selectStmt) {
        echo json_encode(['success' => false, 'message' => 'Prepare failed: ' . $conn->error]);
        exit();
    }
    $selectStmt->bind_param("i", $commentId);
    $selectStmt->execute();
    $selectStmt->bind_result($commentText, $commentCreatedAt, $commentFirstName, $commentLastName, $commentProfilePicture);

    if ($selectStmt->fetch()) {
        $selectStmt->close();
        $commentProfilePicture = $commentProfilePicture ?: 'images/default.jpg';
        echo json_encode([
            'success' => true,
            'comment' => [
                'id' => (int)$commentId,
                'text' => htmlspecialchars($commentText),
                'createdAt' => $commentCreatedAt,
                'firstName' => $commentFirstName ?: 'Unknown',
                'lastName' => $commentLastName ?: 'Unknown',
                'profilePicture' => $commentProfilePicture
            ]
        ]);
        exit();
    } else {
        // Fallback: fetch user details and return constructed comment
        $selectStmt->close();
        $fallback = $conn->prepare("SELECT firstname, lastname, profile_picture FROM users WHERE username = ?");
        if ($fallback) {
            $fallback->bind_param("s", $username);
            $fallback->execute();
            $fallback->bind_result($fn, $ln, $pp);
            $fallback->fetch();
            $fallback->close();
        }
        $pp = $pp ?: 'images/default.jpg';
        echo json_encode([
            'success' => true,
            'comment' => [
                'id' => (int)$commentId,
                'text' => htmlspecialchars($comment),
                'createdAt' => date('Y-m-d H:i:s'),
                'firstName' => $fn ?: 'Unknown',
                'lastName' => $ln ?: 'Unknown',
                'profilePicture' => $pp
            ]
        ]);
        exit();
    }
} else {
    $errorMsg = $insertStmt ? $insertStmt->error : $conn->error;
    if ($insertStmt) { $insertStmt->close(); }
    echo json_encode(['success' => false, 'message' => 'Error saving comment: ' . $errorMsg]);
    exit();
}

?>
