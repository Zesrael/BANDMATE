<?php
// Ensure this endpoint only outputs JSON (no PHP warnings/notices)
@ini_set('display_errors', 0);
@error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
// Buffer output; on fatal errors, return JSON instead of empty/HTML
ob_start();
register_shutdown_function(function(){
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        while (ob_get_level()) { ob_end_clean(); }
        header('Content-Type: application/json');
        // Include minimal diagnostics to find the root cause quickly
        $detail = [
            'type' => $e['type'] ?? null,
            'message' => isset($e['message']) ? substr($e['message'], 0, 300) : null,
            'file' => $e['file'] ?? null,
            'line' => $e['line'] ?? null,
        ];
        echo json_encode(['ok'=>false,'error'=>'server_fatal','detail'=>$detail]);
        return;
    }
    // If nothing was printed for some reason, ensure valid JSON
    $buf = ob_get_contents();
    if ($buf === '' || $buf === false) {
        while (ob_get_level()) { ob_end_clean(); }
        header('Content-Type: application/json');
        echo json_encode(['ok'=>false,'error'=>'empty_response']);
        return;
    }
});

session_start();
header('Content-Type: application/json');

require_once 'connectdb.php';

// Ensure mysqli does NOT throw exceptions so we can handle errors gracefully
if (function_exists('mysqli_report')) { @mysqli_report(MYSQLI_REPORT_OFF); }

// Require admin
if (!isset($_SESSION['role']) || strtolower($_SESSION['role']) !== 'admin') {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'forbidden']);
    exit;
}

// Ensure a column exists helper (simple check+alter)
function ensure_column($conn, $table, $column, $definition) {
    $sql = "SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?";
    if ($stmt = $conn->prepare($sql)) {
        $stmt->bind_param('ss', $table, $column);
        $stmt->execute();
        $stmt->store_result();
        $exists = $stmt->num_rows > 0;
        $stmt->close();
        if (!$exists) {
            $conn->query("ALTER TABLE `".$conn->real_escape_string($table)."` ADD COLUMN `".$conn->real_escape_string($column)."` $definition");
        }
    }
}

// Make sure optional columns used by this API exist to avoid SQL warnings that break JSON
ensure_column($conn, 'users', 'role', "VARCHAR(20) NOT NULL DEFAULT 'user'");
ensure_column($conn, 'users', 'deleted_at', "TIMESTAMP NULL DEFAULT NULL");

$action = $_POST['action'] ?? '';
$userId = isset($_POST['id']) ? (int)$_POST['id'] : 0;

if (!$action) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'missing_action']);
    exit;
}

function get_user($conn, $id) {
    $stmt = $conn->prepare("SELECT id, username, email, status, IFNULL(role,'user') AS role, firstname, lastname FROM users WHERE id = ?");
    if (!$stmt) { return null; }
    $stmt->bind_param('i', $id);
    if (!@$stmt->execute()) { $stmt->close(); return null; }
    $stmt->bind_result($rid, $rusername, $remail, $rstatus, $rrole, $rfirstname, $rlastname);
    $row = null;
    if ($stmt->fetch()) {
        $row = [
            'id' => $rid,
            'username' => $rusername,
            'email' => $remail,
            'status' => $rstatus,
            'role' => $rrole,
            'firstname' => $rfirstname,
            'lastname' => $rlastname,
        ];
    }
    $stmt->close();
    return $row ?: null;
}

switch ($action) {
    case 'get':
        if ($userId <= 0) { echo json_encode(['ok'=>false,'error'=>'bad_id']); exit; }
        $u = get_user($conn, $userId);
        if (!$u) { echo json_encode(['ok'=>false,'error'=>'not_found']); exit; }
        echo json_encode(['ok'=>true, 'user'=>$u]);
        break;

    case 'toggle_status':
        if ($userId <= 0) { echo json_encode(['ok'=>false,'error'=>'bad_id']); exit; }
        $u = get_user($conn, $userId);
        if (!$u) { echo json_encode(['ok'=>false,'error'=>'not_found']); exit; }
        $current = trim((string)($u['status'] ?? ''));
        $next = ($current === 'Suspended') ? 'Active now' : 'Suspended';
        $stmt = $conn->prepare("UPDATE users SET status = ? WHERE id = ?");
        if (!$stmt) { echo json_encode(['ok'=>false,'error'=>'db_prepare']); break; }
        $stmt->bind_param('si', $next, $userId);
        $ok = @$stmt->execute();
        $err = $stmt->error;
        $stmt->close();
        echo json_encode(['ok'=>$ok, 'status'=>$next, 'error'=>$ok?null:($err?:'db_error')]);
        break;

    case 'set_status':
        if ($userId <= 0) { echo json_encode(['ok'=>false,'error'=>'bad_id']); exit; }
        $value = trim((string)($_POST['value'] ?? ''));
        // Allow only these two values
        if ($value !== 'Active now' && $value !== 'Suspended') {
            echo json_encode(['ok'=>false,'error'=>'invalid_status']);
            exit;
        }
        $stmt = $conn->prepare("UPDATE users SET status = ? WHERE id = ?");
        if (!$stmt) { echo json_encode(['ok'=>false,'error'=>'db_prepare']); break; }
        $stmt->bind_param('si', $value, $userId);
        $ok = @$stmt->execute();
        $err = $stmt->error;
        $stmt->close();
        echo json_encode(['ok'=>$ok, 'status'=>$value, 'error'=>$ok?null:($err?:'db_error')]);
        break;

    case 'delete':
        if ($userId <= 0) { echo json_encode(['ok'=>false,'error'=>'bad_id']); exit; }
        // prevent deleting yourself
        if (isset($_SESSION['user_id']) && (int)$_SESSION['user_id'] === $userId) {
            echo json_encode(['ok'=>false,'error'=>'cannot_delete_self']);
            exit;
        }
        $stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
        if (!$stmt) { echo json_encode(['ok'=>false,'error'=>'db_prepare']); break; }
        $stmt->bind_param('i', $userId);
        $ok = false; $err = ''; $errno = 0;
        try {
            $ok = @$stmt->execute();
            $err = $stmt->error;
            $errno = $stmt->errno;
        } catch (Throwable $t) {
            $ok = false;
            $err = substr($t->getMessage(), 0, 300);
            $errno = method_exists($t, 'getCode') ? (int)$t->getCode() : 0;
        }
        $stmt->close();
        if ($ok) {
            echo json_encode(['ok'=>true]);
            break;
        }
        // If hard delete failed (e.g., foreign key constraint), do soft delete
        $fkLikely = ($errno === 1451) || stripos($err, 'foreign key') !== false;
        if ($fkLikely) {
            // ensure deleted_at exists
            ensure_column($conn, 'users', 'deleted_at', "TIMESTAMP NULL DEFAULT NULL");
            $stmt2 = $conn->prepare("UPDATE users SET deleted_at = NOW() WHERE id = ?");
            if ($stmt2) {
                $stmt2->bind_param('i', $userId);
                $ok2 = @$stmt2->execute();
                $e2 = $stmt2->error;
                $stmt2->close();
                echo json_encode(['ok'=>$ok2, 'softDeleted'=>true, 'error'=>$ok2?null:($e2?:'db_error')]);
                break;
            }
        }
        echo json_encode(['ok'=>false, 'error'=>$err?:'db_error']);
        break;

    case 'update':
        if ($userId <= 0) { echo json_encode(['ok'=>false,'error'=>'bad_id']); exit; }
        $username = trim($_POST['username'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $roleProvided = array_key_exists('role', $_POST);
        $role = trim($_POST['role'] ?? '');
        if ($roleProvided) {
            if ($role !== 'admin' && $role !== 'user') { $role = 'user'; }
        }
        if ($username === '') { echo json_encode(['ok'=>false,'error'=>'username_required']); exit; }
        // Check duplicate username (other user having same username)
        $stmt = $conn->prepare("SELECT COUNT(*) FROM users WHERE username = ? AND id <> ?");
        if (!$stmt) { echo json_encode(['ok'=>false,'error'=>'db_prepare']); break; }
        $stmt->bind_param('si', $username, $userId);
        if (!@$stmt->execute()) { $stmt->close(); echo json_encode(['ok'=>false,'error'=>'db_error']); break; }
        $stmt->bind_result($dup);
        $stmt->fetch();
        $stmt->close();
        if ((int)$dup > 0) { echo json_encode(['ok'=>false,'error'=>'username_taken']); break; }
        if ($roleProvided) {
            $stmt = $conn->prepare("UPDATE users SET username = ?, email = ?, role = ? WHERE id = ?");
            if (!$stmt) { echo json_encode(['ok'=>false,'error'=>'db_prepare']); break; }
            $stmt->bind_param('sssi', $username, $email, $role, $userId);
        } else {
            $stmt = $conn->prepare("UPDATE users SET username = ?, email = ? WHERE id = ?");
            if (!$stmt) { echo json_encode(['ok'=>false,'error'=>'db_prepare']); break; }
            $stmt->bind_param('ssi', $username, $email, $userId);
        }
        $ok = @$stmt->execute();
        $err = $stmt->error;
        $stmt->close();
        echo json_encode(['ok'=>$ok, 'error' => $ok ? null : ($err ?: 'db_error')]);
        break;

    // Verification: get details
    case 'get_verification':
        if ($userId <= 0) { echo json_encode(['ok'=>false,'error'=>'bad_id']); exit; }
        // Ensure birthday column exists
        ensure_column($conn, 'users', 'birthday', 'DATE NULL');
        // Try to select verification_status and optional verification_file(s) if exist
        $sql = "SELECT id, username, email, firstname, lastname, birthday,
                (SELECT IFNULL(COLUMN_NAME, '') FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME='verification_status') AS has_vs
                FROM users WHERE id = ?";
        $stmt = $conn->prepare($sql);
        if (!$stmt) { echo json_encode(['ok'=>false,'error'=>'db_prepare']); break; }
        $stmt->bind_param('i', $userId);
        if (!@$stmt->execute()) { $stmt->close(); echo json_encode(['ok'=>false,'error'=>'db_error']); break; }
        $stmt->bind_result($rid, $rusername, $remail, $rfirstname, $rlastname, $rbirthday, $rhas_vs);
        $u = null;
        if ($stmt->fetch()) {
            $u = [
                'id' => $rid,
                'username' => $rusername,
                'email' => $remail,
                'firstname' => $rfirstname,
                'lastname' => $rlastname,
                'birthday' => $rbirthday,
                'has_vs' => $rhas_vs,
            ];
        }
        $stmt->close();
        if (!$u) { echo json_encode(['ok'=>false,'error'=>'not_found']); exit; }
        // Read verification_status and any attachment columns if present
        $status = 'Pending';
        $front = null; $back = null; $cor = null;
        // Build dynamic select to avoid errors if columns don't exist
        $colCheckSql = "SELECT 
              MAX(CASE WHEN COLUMN_NAME='verification_status' THEN 1 ELSE 0 END) as has_vs,
              MAX(CASE WHEN COLUMN_NAME='verification_id_front' THEN 1 ELSE 0 END) as has_front,
              MAX(CASE WHEN COLUMN_NAME='verification_id_back' THEN 1 ELSE 0 END) as has_back,
              MAX(CASE WHEN COLUMN_NAME='verification_cor' THEN 1 ELSE 0 END) as has_cor
            FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME='users'";
        $cc = $conn->query($colCheckSql);
        $flags = $cc ? $cc->fetch_assoc() : ['has_vs'=>0,'has_front'=>0,'has_back'=>0,'has_cor'=>0];
        if ($cc) { $cc->close(); }

        $parts = ['id'];
        if (!empty($flags['has_vs'])) $parts[] = 'verification_status';
        if (!empty($flags['has_front'])) $parts[] = 'verification_id_front';
        if (!empty($flags['has_back'])) $parts[] = 'verification_id_back';
        if (!empty($flags['has_cor'])) $parts[] = 'verification_cor';
        $sel = 'SELECT '.implode(',', $parts).' FROM users WHERE id = ?';
        if ($stmt = $conn->prepare($sel)) {
            $stmt->bind_param('i', $userId);
            if (@$stmt->execute()) {
                $result = $stmt->get_result();
                if ($row = $result->fetch_assoc()) {
                    $status = isset($row['verification_status']) && $row['verification_status'] !== '' ? $row['verification_status'] : 'Pending';
                    $front = $row['verification_id_front'] ?? null;
                    $back = $row['verification_id_back'] ?? null;
                    $cor = $row['verification_cor'] ?? null;
                }
            }
            $stmt->close();
        }

        $attachments = [];
        if ($front) { $attachments[] = ['name' => 'ID Front', 'url' => $front]; }
        if ($back) { $attachments[] = ['name' => 'ID Back', 'url' => $back]; }
        if ($cor)   { $attachments[] = ['name' => 'COR', 'url' => $cor]; }

        echo json_encode(['ok'=>true, 'user'=>[
            'id'=>$userId,
            'username'=>$u['username'] ?? '',
            'email'=>$u['email'] ?? '',
            'firstname'=>$u['firstname'] ?? '',
            'lastname'=>$u['lastname'] ?? '',
            'birthday'=>$u['birthday'] ?? '',
            'verification_status'=>$status,
            'attachments'=>$attachments
        ]]);
        break;

    // Verification: set status (Pending/Verified/Declined)
    case 'set_verification_status':
        if ($userId <= 0) { echo json_encode(['ok'=>false,'error'=>'bad_id']); exit; }
        $value = trim((string)($_POST['value'] ?? ''));
        $allowed = ['Pending','Verified','Declined'];
        if (!in_array($value, $allowed, true)) { echo json_encode(['ok'=>false,'error'=>'invalid_status']); exit; }
        // Ensure column exists and update
        ensure_column($conn, 'users', 'verification_status', "VARCHAR(20) NOT NULL DEFAULT 'Pending'");
        $stmt = $conn->prepare("UPDATE users SET verification_status = ? WHERE id = ?");
        if (!$stmt) { echo json_encode(['ok'=>false,'error'=>'db_prepare']); break; }
        $stmt->bind_param('si', $value, $userId);
        $ok = @$stmt->execute();
        $err = $stmt->error;
        $stmt->close();
        echo json_encode(['ok'=>$ok, 'verification_status'=>$value, 'error'=>$ok?null:($err?:'db_error')]);
        break;

    default:
        http_response_code(400);
        echo json_encode(['ok'=>false,'error'=>'unknown_action']);
}
