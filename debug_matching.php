<?php
session_start();
require_once 'connectdb.php';

if (!isset($_SESSION['username'])) {
    die('Please login first');
}

$username = $_SESSION['username'];

echo "<h2>Debug Matching Algorithm</h2>";
echo "<p>Current user: <strong>$username</strong></p>";

// Check user preferences
echo "<h3>User Preferences:</h3>";
$stmt = $conn->prepare("SELECT genres, instruments FROM user_preferences WHERE username = ?");
if ($stmt) {
    $stmt->bind_param('s', $username);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        echo "<p><strong>User Genres:</strong> " . ($row['genres'] ?: 'None') . "</p>";
        echo "<p><strong>User Instruments:</strong> " . ($row['instruments'] ?: 'None') . "</p>";
        
        $userGenres = !empty($row['genres']) ? array_map('trim', explode(',', $row['genres'])) : [];
        $userInstruments = !empty($row['instruments']) ? array_map('trim', explode(',', $row['instruments'])) : [];
    } else {
        echo "<p><strong>No preferences found!</strong> User needs to complete onboarding.</p>";
        $userGenres = [];
        $userInstruments = [];
    }
    $stmt->close();
} else {
    echo "<p>Error checking user preferences</p>";
    $userGenres = [];
    $userInstruments = [];
}

// Check all bands
echo "<h3>Available Bands:</h3>";
$stmt = $conn->prepare("SELECT id, name, genre, instruments, owner_username FROM groups_master WHERE owner_username != ?");
if ($stmt) {
    $stmt->bind_param('s', $username);
    $stmt->execute();
    $result = $stmt->get_result();
    
    while ($row = $result->fetch_assoc()) {
        echo "<div style='border:1px solid #ccc; padding:10px; margin:10px 0;'>";
        echo "<h4>" . htmlspecialchars($row['name']) . " (by " . htmlspecialchars($row['owner_username']) . ")</h4>";
        echo "<p><strong>Band Genres:</strong> " . ($row['genre'] ?: 'None') . "</p>";
        echo "<p><strong>Band Instruments:</strong> " . ($row['instruments'] ?: 'None') . "</p>";
        
        $bandGenres = !empty($row['genre']) ? array_map('trim', explode(',', $row['genre'])) : [];
        $bandInstruments = !empty($row['instruments']) ? array_map('trim', explode(',', $row['instruments'])) : [];
        
        // Check matches
        $genreMatches = array_intersect($userGenres, $bandGenres);
        $instrumentMatches = array_intersect($userInstruments, $bandInstruments);
        
        echo "<p><strong>Genre Matches:</strong> " . (empty($genreMatches) ? 'None' : implode(', ', $genreMatches)) . "</p>";
        echo "<p><strong>Instrument Matches:</strong> " . (empty($instrumentMatches) ? 'None' : implode(', ', $instrumentMatches)) . "</p>";
        
        if (!empty($genreMatches) || !empty($instrumentMatches)) {
            echo "<p style='color:green;'><strong>✅ MATCH! This band should appear in suggestions.</strong></p>";
        } else {
            echo "<p style='color:red;'><strong>❌ NO MATCH. This band won't appear in suggestions.</strong></p>";
        }
        echo "</div>";
    }
    $stmt->close();
}

echo "<h3>Solution:</h3>";
if (empty($userGenres) && empty($userInstruments)) {
    echo "<p>The user needs to complete the onboarding process to set their preferences.</p>";
    echo "<p><a href='onboarding.php'>Go to Onboarding</a></p>";
} else {
    echo "<p>User has preferences set. If no bands are matching, either:</p>";
    echo "<ul>";
    echo "<li>No bands have been created with matching genres/instruments</li>";
    echo "<li>The user needs to update their preferences to match available bands</li>";
    echo "<li>More bands need to be created with different genres/instruments</li>";
    echo "</ul>";
}
?>
