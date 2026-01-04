<?php
include 'connectdb.php';

$postId = $_GET['post_id'] ?? null;
if (!$postId) {
  echo json_encode([]);
  exit();
}

$comments = [];

$stmt = $conn -> prepare("SELECT c.id, c.comment, c.created_at, u.firstname, u.lastname, u.profile_picture, u.username, p.username AS post_owner FROM comments c JOIN users u ON c.username = u.username JOIN posts p ON c.post_id = p.id WHERE c.post_id = ? ORDER BY c.created_at ASC");
$stmt -> bind_param("i", $postId);

if ($stmt) {
  $stmt -> execute();
  $stmt -> bind_result($commentId, $commentText, $commentCreatedAt, $commentFirstName, $commentLastName, $commentProfilePicture, $commentUsername, $postOwnerUsername);

  while ($stmt -> fetch()) {
    $comments[] = [
      'id' => (int)$commentId,
      'text' => $commentText,
      'createdAt' => $commentCreatedAt,
      'firstName' => $commentFirstName ?? 'Unknown',
      'lastName' => $commentLastName ?? 'Unknown',
      'profilePicture' => $commentProfilePicture ?? 'images/default.jpg',
      'username' => $commentUsername,
      'postOwnerUsername' => $postOwnerUsername
    ];
  }
  $stmt -> close();
}

header('Content-Type: application/json');
echo json_encode($comments);
exit();

?>