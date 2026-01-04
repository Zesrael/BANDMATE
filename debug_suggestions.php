<?php
require_once 'connectdb.php';

echo "Debugging Suggested Bands...\n";

// Check all bands in the database
echo "\nAll bands in database:\n";
$result = $conn->query("SELECT id, name, owner_username FROM groups_master ORDER BY created_at DESC");
if ($result) {
    while ($row = $result->fetch_assoc()) {
        echo "Band: " . $row['name'] . " (ID: " . $row['id'] . ", Owner: " . $row['owner_username'] . ")\n";
    }
}

// Check if there's a session
if (isset($_COOKIE['PHPSESSID'])) {
    echo "\nSession cookie exists\n";
} else {
    echo "\nNo session cookie found\n";
}
?>
