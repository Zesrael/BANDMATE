<?php
session_start();
require_once 'connectdb.php';
if (!isset($_SESSION['username'])) { header('Location: login.php'); exit(); }
$username = $_SESSION['username'];

// Ensure all columns exist
@$conn->query("ALTER TABLE groups_master ADD COLUMN IF NOT EXISTS profile_picture VARCHAR(255) NULL DEFAULT 'images/Bands.jpg'");
@$conn->query("ALTER TABLE groups_master ADD COLUMN IF NOT EXISTS instruments TEXT NULL");
@$conn->query("ALTER TABLE groups_master ADD COLUMN IF NOT EXISTS genre VARCHAR(255) NULL");

$id = isset($_POST['id']) ? (int)$_POST['id'] : 0;

// If this is just requesting the edit form
if (isset($_POST['edit']) && $_POST['edit'] == '1') {
    // Fetch band data for editing
    $stmt = $conn->prepare('SELECT name, description, instruments, genre, profile_picture FROM groups_master WHERE id=? AND owner_username=?');
    if (!$stmt) { header('Location: groups.php?cg_err=stmt'); exit(); }
    $stmt->bind_param('is', $id, $username);
    $stmt->execute();
    $result = $stmt->get_result();
    $band = $result->fetch_assoc();
    $stmt->close();
    
    if (!$band) { header('Location: groups.php?cg_err=notfound'); exit(); }
    
    // Show edit form
    include_once 'edit_band_form.php';
    exit();
}

// Handle form submission for update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['edit'])) {
    $name = trim($_POST['name'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    $instruments = trim($_POST['instruments'] ?? '');
    $genre = trim($_POST['genre'] ?? '');
    
    if ($id <= 0 || $name === '') { header('Location: groups.php?cg_err=badinput'); exit(); }
    
    // Verify ownership
    $stmt = $conn->prepare('SELECT profile_picture FROM groups_master WHERE id=? AND owner_username=?');
    if (!$stmt) { header('Location: groups.php?cg_err=stmt'); exit(); }
    $stmt->bind_param('is', $id, $username);
    $stmt->execute();
    $result = $stmt->get_result();
    $currentBand = $result->fetch_assoc();
    $stmt->close();
    
    if (!$currentBand) { header('Location: groups.php?cg_err=notowner'); exit(); }
    
    // Handle profile picture upload
    $profilePicture = $currentBand['profile_picture']; // Keep current picture by default
    if (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] == UPLOAD_ERR_OK) {
        $targetDir = 'uploads/';
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0777, true);
        }
        $fileExtension = strtolower(pathinfo($_FILES['profile_picture']['name'], PATHINFO_EXTENSION));
        $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif'];
        if (in_array($fileExtension, $allowedExtensions)) {
            $fileName = 'band_' . time() . '_' . rand(1000, 9999) . '.' . $fileExtension;
            $targetPath = $targetDir . $fileName;
            if (move_uploaded_file($_FILES['profile_picture']['tmp_name'], $targetPath)) {
                $profilePicture = $targetPath;
            }
        }
    }
    
    // Update with all fields
    $stmt = $conn->prepare('UPDATE groups_master SET name=?, description=?, instruments=?, genre=?, profile_picture=? WHERE id=? AND owner_username=?');
    if (!$stmt) { header('Location: groups.php?cg_err=stmt2'); exit(); }
    $stmt->bind_param('ssssssi', $name, $desc, $instruments, $genre, $profilePicture, $id, $username);
    $stmt->execute();
    $stmt->close();
    
    header('Location: groups.php?cg_updated=1');
    exit();
}

header('Location: groups.php');
exit();
