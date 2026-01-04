<?php
require_once 'connectdb.php';

echo "Checking groups_master table structure...\n";
$result = $conn->query("DESCRIBE groups_master");
if ($result) {
    while ($row = $result->fetch_assoc()) {
        echo $row['Field'] . " - " . $row['Type'] . "\n";
    }
} else {
    echo "Error: " . $conn->error;
}

echo "\nChecking current user's bands...\n";
session_start();
if (isset($_SESSION['username'])) {
    $username = $_SESSION['username'];
    echo "Current user: " . $username . "\n";
    
    $stmt = $conn->prepare("SELECT id, name, owner_username FROM groups_master WHERE owner_username = ?");
    if ($stmt) {
        $stmt->bind_param('s', $username);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            echo "Band: " . $row['name'] . " (ID: " . $row['id'] . ", Owner: " . $row['owner_username'] . ")\n";
        }
        $stmt->close();
    }
}
?>
