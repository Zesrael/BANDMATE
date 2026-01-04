<?php
require_once 'connectdb.php';

echo "<h2>Checking Users Table</h2>";

// Check all users
$result = $conn->query("SELECT id, username, email, role, deleted_at, status FROM users ORDER BY id");
if ($result) {
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr><th>ID</th><th>Username</th><th>Email</th><th>Role</th><th>Deleted At</th><th>Status</th></tr>";
    
    while ($row = $result->fetch_assoc()) {
        echo "<tr>";
        echo "<td>" . $row['id'] . "</td>";
        echo "<td>" . htmlspecialchars($row['username']) . "</td>";
        echo "<td>" . htmlspecialchars($row['email']) . "</td>";
        echo "<td>" . ($row['role'] ?? 'NULL') . "</td>";
        echo "<td>" . ($row['deleted_at'] ?? 'NULL') . "</td>";
        echo "<td>" . ($row['status'] ?? 'NULL') . "</td>";
        echo "</tr>";
    }
    echo "</table>";
    
    // Count by role
    echo "<h3>Count by Role:</h3>";
    $roleResult = $conn->query("SELECT COALESCE(role, 'user') as role_name, COUNT(*) as count FROM users GROUP BY COALESCE(role, 'user')");
    if ($roleResult) {
        while ($row = $roleResult->fetch_assoc()) {
            echo "Role: " . $row['role_name'] . " - Count: " . $row['count'] . "<br>";
        }
    }
    
} else {
    echo "Error: " . $conn->error;
}
?>
