<?php
// require_login.php - global auth guard for user-only pages
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (empty($_SESSION['username'])) {
    // Prevent caching of protected pages
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    // Log for debugging in server error log
    if (function_exists('error_log')) {
        error_log('require_login: unauthenticated access to ' . ($_SERVER['REQUEST_URI'] ?? 'unknown') . ' redirected to login.php');
    }
    // Preserve intended destination
    $next = isset($_SERVER['REQUEST_URI']) ? ('?next=' . urlencode($_SERVER['REQUEST_URI'])) : '';
    header('Location: login.php' . $next);
    exit();
}

// Optional extra security headers for protected pages
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
