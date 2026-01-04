<?php
session_start();
require_once 'connectdb.php';

// Only allow admin access
if (!isset($_SESSION['role']) || strtolower($_SESSION['role']) !== 'admin') {
    die('Access denied. Admin only.');
}

echo "<h2>Database Cleanup - Removing Orphaned Data</h2>";
echo "<p>This will remove all bands and posts that belong to deleted users.</p>";

if (isset($_POST['confirm_cleanup'])) {
    echo "<h3>Starting cleanup...</h3>";
    
    // Get list of existing usernames
    $existingUsers = [];
    $result = $conn->query("SELECT username FROM users");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $existingUsers[] = $row['username'];
        }
        $result->close();
    }
    
    $deletedBands = 0;
    $deletedPosts = 0;
    $deletedApplications = 0;
    $deletedConversations = 0;
    $deletedMessages = 0;
    
    // Clean up orphaned bands (groups_master)
    echo "<p>Cleaning up orphaned bands...</p>";
    if (empty($existingUsers)) {
        // If no users exist, delete all bands
        $result = $conn->query("DELETE FROM groups_master");
        $deletedBands = $conn->affected_rows;
    } else {
        $placeholders = str_repeat('?,', count($existingUsers) - 1) . '?';
        $stmt = $conn->prepare("DELETE FROM groups_master WHERE owner_username NOT IN ($placeholders)");
        if ($stmt) {
            $stmt->bind_param(str_repeat('s', count($existingUsers)), ...$existingUsers);
            $stmt->execute();
            $deletedBands = $stmt->affected_rows;
            $stmt->close();
        }
    }
    
    // Clean up orphaned posts
    echo "<p>Cleaning up orphaned posts...</p>";
    if (empty($existingUsers)) {
        $result = $conn->query("DELETE FROM posts");
        $deletedPosts = $conn->affected_rows;
    } else {
        $stmt = $conn->prepare("DELETE FROM posts WHERE username NOT IN ($placeholders)");
        if ($stmt) {
            $stmt->bind_param(str_repeat('s', count($existingUsers)), ...$existingUsers);
            $stmt->execute();
            $deletedPosts = $stmt->affected_rows;
            $stmt->close();
        }
    }
    
    // Clean up orphaned group applications
    echo "<p>Cleaning up orphaned group applications...</p>";
    if (empty($existingUsers)) {
        $result = $conn->query("DELETE FROM group_applications");
        $deletedApplications = $conn->affected_rows;
    } else {
        $stmt = $conn->prepare("DELETE FROM group_applications WHERE applicant_username NOT IN ($placeholders)");
        if ($stmt) {
            $stmt->bind_param(str_repeat('s', count($existingUsers)), ...$existingUsers);
            $stmt->execute();
            $deletedApplications = $stmt->affected_rows;
            $stmt->close();
        }
    }
    
    // Clean up orphaned group conversations and members
    echo "<p>Cleaning up orphaned group conversations...</p>";
    if (empty($existingUsers)) {
        $conn->query("DELETE FROM group_messages");
        $conn->query("DELETE FROM group_conversation_members");
        $result = $conn->query("DELETE FROM group_conversations");
        $deletedConversations = $conn->affected_rows;
    } else {
        // Delete conversation members for non-existing users
        $stmt = $conn->prepare("DELETE FROM group_conversation_members WHERE member_username NOT IN ($placeholders)");
        if ($stmt) {
            $stmt->bind_param(str_repeat('s', count($existingUsers)), ...$existingUsers);
            $stmt->execute();
            $stmt->close();
        }
        
        // Delete messages from non-existing users
        $stmt = $conn->prepare("DELETE FROM group_messages WHERE sender_username NOT IN ($placeholders)");
        if ($stmt) {
            $stmt->bind_param(str_repeat('s', count($existingUsers)), ...$existingUsers);
            $stmt->execute();
            $deletedMessages = $stmt->affected_rows;
            $stmt->close();
        }
        
        // Delete conversations that have no members left
        $conn->query("DELETE gc FROM group_conversations gc 
                     LEFT JOIN group_conversation_members gcm ON gc.id = gcm.conversation_id 
                     WHERE gcm.conversation_id IS NULL");
        $deletedConversations = $conn->affected_rows;
    }
    
    echo "<h3>Cleanup Complete!</h3>";
    echo "<ul>";
    echo "<li>Deleted Bands: $deletedBands</li>";
    echo "<li>Deleted Posts: $deletedPosts</li>";
    echo "<li>Deleted Applications: $deletedApplications</li>";
    echo "<li>Deleted Messages: $deletedMessages</li>";
    echo "<li>Deleted Conversations: $deletedConversations</li>";
    echo "</ul>";
    
    echo "<p><a href='admin_dashboard.php'>Back to Admin Dashboard</a></p>";
    
} else {
    // Show confirmation form
    echo "<form method='POST'>";
    echo "<p><strong>Warning:</strong> This will permanently delete all bands, posts, and related data that belong to users who no longer exist in the system.</p>";
    echo "<p>Are you sure you want to proceed?</p>";
    echo "<button type='submit' name='confirm_cleanup' style='background:#dc3545; color:white; padding:10px 20px; border:none; border-radius:5px; cursor:pointer;'>Yes, Clean Up Database</button>";
    echo " <a href='admin_dashboard.php' style='margin-left:10px; padding:10px 20px; background:#6c757d; color:white; text-decoration:none; border-radius:5px;'>Cancel</a>";
    echo "</form>";
}
?>
