<?php
session_start();
require_once 'connectdb.php';

$isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

if (!isset($_SESSION['username'])) {
    if ($isAjax) { header('Content-Type: application/json'); echo json_encode(['success'=>false,'error'=>'auth_required']); exit(); }
    header('Location: login.php');
    exit();
}

$postId = isset($_POST['post_id']) ? intval($_POST['post_id']) : (isset($_GET['post_id']) ? intval($_GET['post_id']) : 0);
if ($postId <= 0) {
    if ($isAjax) { header('Content-Type: application/json'); echo json_encode(['success'=>false,'error'=>'invalid_post']); exit(); }
    http_response_code(400);
    echo 'Invalid post id';
    exit();
}

// Ensure tables exist
$conn->query("CREATE TABLE IF NOT EXISTS group_applications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    post_id INT NOT NULL,
    applicant_username VARCHAR(255) NOT NULL,
    desired_role VARCHAR(100) NULL,
    experience_level VARCHAR(50) NULL,
    availability VARCHAR(50) NULL,
    years_experience INT NULL,
    note TEXT NULL,
    status ENUM('pending','accepted','declined') NOT NULL DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_app (post_id, applicant_username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Ensure new columns exist (if table was created earlier without them)
$cols = ['desired_role','experience_level','availability','years_experience','note'];
foreach ($cols as $c) {
    $check = $conn->prepare("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'group_applications' AND COLUMN_NAME = ?");
    if ($check) {
        $check->bind_param('s', $c);
        $check->execute();
        $check->store_result();
        if ($check->num_rows === 0) {
            if ($c === 'years_experience') {
                $conn->query("ALTER TABLE group_applications ADD COLUMN years_experience INT NULL");
            } elseif ($c === 'note') {
                $conn->query("ALTER TABLE group_applications ADD COLUMN note TEXT NULL");
            } elseif ($c === 'experience_level') {
                $conn->query("ALTER TABLE group_applications ADD COLUMN experience_level VARCHAR(50) NULL");
            } elseif ($c === 'availability') {
                $conn->query("ALTER TABLE group_applications ADD COLUMN availability VARCHAR(50) NULL");
            } else { // desired_role
                $conn->query("ALTER TABLE group_applications ADD COLUMN desired_role VARCHAR(100) NULL");
            }
        }
        $check->close();
    }
}

$conn->query("CREATE TABLE IF NOT EXISTS group_members (
    id INT AUTO_INCREMENT PRIMARY KEY,
    post_id INT NOT NULL,
    member_username VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_mem (post_id, member_username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Ensure groups_master exists
// Allow multiple groups per owner (no UNIQUE on owner_username)
$conn->query("CREATE TABLE IF NOT EXISTS groups_master (
  id INT AUTO_INCREMENT PRIMARY KEY,
  owner_username VARCHAR(255) NOT NULL,
  name VARCHAR(200) NOT NULL,
  description TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
// Drop legacy UNIQUE and ensure non-unique idx_owner safely
$__idx = $conn->query("SELECT INDEX_NAME, NON_UNIQUE FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME='groups_master' AND COLUMN_NAME='owner_username'");
if ($__idx) {
  while($ir = $__idx->fetch_assoc()){
    if ((int)$ir['NON_UNIQUE'] === 0) { @$conn->query("ALTER TABLE groups_master DROP INDEX `".$conn->real_escape_string($ir['INDEX_NAME'])."`"); }
  }
  $__idx->close();
}
$__has = false;
if ($r = $conn->query("SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME='groups_master' AND INDEX_NAME='idx_owner' LIMIT 1")) { $__has = $r->num_rows>0; $r->close(); }
if (!$__has) { @$conn->query("ALTER TABLE groups_master ADD INDEX idx_owner (owner_username)"); }

$applicant = $_SESSION['username'];

// Allow applying even if applicant already owns one or more groups

// Prevent applying to own post
$owner = null;
$stmt = $conn->prepare("SELECT username FROM posts WHERE id = ?");
if ($stmt) {
    $stmt->bind_param('i', $postId);
    $stmt->execute();
    $stmt->bind_result($owner);
    $stmt->fetch();
    $stmt->close();
}
if (!$owner) {
    if ($isAjax) { header('Content-Type: application/json'); echo json_encode(['success'=>false,'error'=>'post_not_found']); exit(); }
    header('Location: post_detail.php?id=' . $postId . '&applied=0');
    exit();
}
if ($owner === $applicant) {
    if ($isAjax) { header('Content-Type: application/json'); echo json_encode(['success'=>false,'error'=>'own_post']); exit(); }
    header('Location: post_detail.php?id=' . $postId . '&applied=owner');
    exit();
}

// NEW: Ensure the post owner actually has a band; if none, disable applying
$ownerHasGroup = false;
$chk = $conn->prepare("SELECT 1 FROM groups_master WHERE owner_username = ?");
if ($chk) {
    $chk->bind_param('s', $owner);
    $chk->execute();
    $chk->store_result();
    $ownerHasGroup = $chk->num_rows > 0;
    $chk->close();
}
if (!$ownerHasGroup) {
    if ($isAjax) { header('Content-Type: application/json'); echo json_encode(['success'=>false,'error'=>'no_author_group']); exit(); }
    header('Location: post_detail.php?id=' . $postId . '&applied=0');
    exit();
}

// Collect optional fields from POST
$desiredRole = isset($_POST['desired_role']) ? trim($_POST['desired_role']) : null;
$experienceLevel = isset($_POST['experience_level']) ? trim($_POST['experience_level']) : null;
$availability = null;
$rawSlots = isset($_POST['availability_slots']) ? trim((string)$_POST['availability_slots']) : '';
if ($rawSlots !== '') {
    $decoded = json_decode($rawSlots, true);
    if (is_array($decoded)) {
        $formatted = [];
        foreach ($decoded as $slot) {
            $day = isset($slot['day']) ? trim((string)$slot['day']) : '';
            $start = isset($slot['start']) ? trim((string)$slot['start']) : '';
            $end = isset($slot['end']) ? trim((string)$slot['end']) : '';
            if ($day === '' || $start === '' || $end === '') {
                continue;
            }
            $startDt = DateTime::createFromFormat('H:i', $start);
            $endDt = DateTime::createFromFormat('H:i', $end);
            if (!$startDt || !$endDt) {
                continue;
            }
            $formatted[] = sprintf(
                '%s (%s - %s)',
                $day,
                $startDt->format('g:i A'),
                $endDt->format('g:i A')
            );
        }
        if (!empty($formatted)) {
            $availability = implode("; ", $formatted);
        }
    }
}
// New optional experience inputs: years + months. Store as total months in years_experience.
$expYears = isset($_POST['exp_years']) && $_POST['exp_years'] !== '' ? max(0, intval($_POST['exp_years'])) : null;
$expMonths = isset($_POST['exp_months']) && $_POST['exp_months'] !== '' ? max(0, min(11, intval($_POST['exp_months']))) : null;
$years = null; // keep variable name used by existing bind
if ($expYears !== null || $expMonths !== null) {
    $y = $expYears ?: 0;
    $m = $expMonths ?: 0;
    $years = ($y * 12) + $m; // store total months in INT column
}
$note = isset($_POST['note']) ? trim($_POST['note']) : null;

// Insert or update application with details; if previously declined, set back to pending
$stmt = $conn->prepare("INSERT INTO group_applications (post_id, applicant_username, desired_role, experience_level, availability, years_experience, note, status)
                        VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')
                        ON DUPLICATE KEY UPDATE 
                            desired_role = VALUES(desired_role),
                            experience_level = VALUES(experience_level),
                            availability = VALUES(availability),
                            years_experience = VALUES(years_experience),
                            note = VALUES(note),
                            status = IF(status='declined','pending',status)");
if ($stmt) {
    $stmt->bind_param('issssis', $postId, $applicant, $desiredRole, $experienceLevel, $availability, $years, $note);
    if (!$stmt->execute()) {
        if ($isAjax) { header('Content-Type: application/json'); echo json_encode(['success'=>false,'error'=>'db_exec','message'=>$stmt->error ?: $conn->error]); exit(); }
        header('Location: post_detail.php?id=' . $postId . '&applied=0'); exit();
    }
    $stmt->close();
} else {
    if ($isAjax) { header('Content-Type: application/json'); echo json_encode(['success'=>false,'error'=>'db_prepare','message'=>$conn->error]); exit(); }
    header('Location: post_detail.php?id=' . $postId . '&applied=0'); exit();
}

// If this was an AJAX request, return minimal response; else redirect
if ($isAjax) { header('Content-Type: application/json'); echo json_encode(['success' => true]); exit(); }
header('Location: post_detail.php?id=' . $postId . '&applied=1');
exit();
