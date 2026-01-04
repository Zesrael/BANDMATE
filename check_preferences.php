<?php
require_once 'connectdb.php';

echo "Checking user_preferences table...\n";
$result = $conn->query("SELECT username, genres, instruments FROM user_preferences");
if ($result) {
    if ($result->num_rows == 0) {
        echo "No user preferences found! Users need to complete onboarding.\n";
    } else {
        while ($row = $result->fetch_assoc()) {
            echo "User: " . $row['username'] . ", Genres: " . ($row['genres'] ?: 'None') . ", Instruments: " . ($row['instruments'] ?: 'None') . "\n";
        }
    }
} else {
    echo "Error: " . $conn->error;
}
?>
