<?php
// Quick cleanup script - removes all orphaned data
require_once 'connectdb.php';

echo "Starting database cleanup...\n";

// Delete all bands
$result = $conn->query("DELETE FROM groups_master");
$deletedBands = $conn->affected_rows;
echo "Deleted $deletedBands bands\n";

// Delete all posts
$result = $conn->query("DELETE FROM posts");
$deletedPosts = $conn->affected_rows;
echo "Deleted $deletedPosts posts\n";

// Delete all group applications
$result = $conn->query("DELETE FROM group_applications");
$deletedApps = $conn->affected_rows;
echo "Deleted $deletedApps applications\n";

// Delete all group messages
$result = $conn->query("DELETE FROM group_messages");
$deletedMessages = $conn->affected_rows;
echo "Deleted $deletedMessages messages\n";

// Delete all group conversation members
$result = $conn->query("DELETE FROM group_conversation_members");
$deletedMembers = $conn->affected_rows;
echo "Deleted $deletedMembers conversation members\n";

// Delete all group conversations
$result = $conn->query("DELETE FROM group_conversations");
$deletedConversations = $conn->affected_rows;
echo "Deleted $deletedConversations conversations\n";

// Reset auto increment counters
$conn->query("ALTER TABLE groups_master AUTO_INCREMENT = 1");
$conn->query("ALTER TABLE posts AUTO_INCREMENT = 1");
$conn->query("ALTER TABLE group_applications AUTO_INCREMENT = 1");
$conn->query("ALTER TABLE group_messages AUTO_INCREMENT = 1");
$conn->query("ALTER TABLE group_conversation_members AUTO_INCREMENT = 1");
$conn->query("ALTER TABLE group_conversations AUTO_INCREMENT = 1");

echo "Database cleanup complete!\n";
echo "All orphaned data has been removed.\n";
?>
