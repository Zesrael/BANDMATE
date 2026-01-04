<?php
// require_verified.php
// Usage: include this after session_start() and after including connectdb.php.
// Ensures only verified users can access a page. Unverified users are redirected
// to verification_step1.php or verification_waiting.php accordingly.

if (!isset($_SESSION['username'])) {
    header('Location: login.php');
    exit();
}

$username = $_SESSION['username'];

// Ensure the verification columns exist (defensive if migrations didn't run)
if (isset($conn) && $conn instanceof mysqli) {
    $q = $conn->prepare("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'verification_status'");
    if ($q) {
        $q->execute();
        $q->store_result();
        $hasStatus = $q->num_rows > 0;
        $q->close();
    } else {
        $hasStatus = false;
    }

    $status = null; $cor = null; $idf = null; $idb = null;
    if ($hasStatus) {
        // Check if file columns exist
        $hasCor = $hasIdF = $hasIdB = false;
        foreach (['verification_cor' => 'hasCor', 'verification_id_front' => 'hasIdF', 'verification_id_back' => 'hasIdB'] as $colName => $flag) {
            $q2 = $conn->prepare("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = ?");
            if ($q2) { $q2->bind_param('s', $colName); $q2->execute(); $q2->store_result(); $$flag = $q2->num_rows > 0; $q2->close(); }
        }

        $sql = "SELECT verification_status" .
               ($hasCor ? ", verification_cor" : "") .
               ($hasIdF ? ", verification_id_front" : "") .
               ($hasIdB ? ", verification_id_back" : "") .
               " FROM users WHERE username = ?";
        $s = $conn->prepare($sql);
        if ($s) {
            $s->bind_param('s', $username);
            $s->execute();
            if ($hasCor || $hasIdF || $hasIdB) {
                // Bind dynamically
                $bindArgs = [&$status];
                if ($hasCor) $bindArgs[] = &$cor;
                if ($hasIdF) $bindArgs[] = &$idf;
                if ($hasIdB) $bindArgs[] = &$idb;
                $ref = new ReflectionClass('mysqli_stmt');
                $method = $ref->getMethod('bind_result');
                $method->invokeArgs($s, $bindArgs);
            } else {
                $s->bind_result($status);
            }
            $s->fetch();
            $s->close();
        }
    }

    // Normalize status
    $statusNorm = strtolower(trim((string)$status));
    $hasDocs = (!empty($cor)) || (!empty($idf) && !empty($idb));

    // If no status/empty -> force Step 1 upload
    if ($status === null || $statusNorm === '') {
        if (basename($_SERVER['PHP_SELF']) !== 'verification_step1.php') {
            header('Location: verification_step1.php');
            exit();
        }
    }

    // If pending but no docs -> go to Step 1; if pending with docs -> waiting
    if ($statusNorm === 'pending') {
        $target = $hasDocs ? 'verification_waiting.php' : 'verification_step1.php';
        if (basename($_SERVER['PHP_SELF']) !== $target) {
            header('Location: ' . $target);
            exit();
        }
    }

    // If rejected -> send back to step 1 to re-upload
    if ($statusNorm === 'rejected' || $statusNorm === 'declined') {
        if (basename($_SERVER['PHP_SELF']) !== 'verification_step1.php') {
            header('Location: verification_step1.php');
            exit();
        }
    }

    // If approved/verified -> allow access
    // accepted values: 'approved', 'verified'
}
