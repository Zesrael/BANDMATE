<?php
// require_user.php - blocks admin accounts from accessing user-only pages
// Usage: include this AFTER require_login.php

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$role = isset($_SESSION['role']) ? strtolower((string)$_SESSION['role']) : 'user';
if ($role === 'admin') {
    // Send 403 Forbidden and a simple error page in English
    http_response_code(403);
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Access Denied</title>';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1.0" />';
    echo '<style>body{font-family: Poppins, Arial, sans-serif; background:#f5f5f5; color:#333; display:flex; align-items:center; justify-content:center; height:100vh; margin:0;} .card{background:#fff; padding:24px; border-radius:12px; box-shadow:0 6px 16px rgba(0,0,0,0.1); max-width:520px; text-align:center;} h1{margin:0 0 10px;} .btn{display:inline-block; margin-top:14px; padding:10px 16px; background:#30DFAB; color:#fff; text-decoration:none; border-radius:8px;}</style>';
    echo '</head><body><div class="card">';
    echo '<h1>Access Denied</h1>';
    echo '<p>This page is for user accounts only. Please use the Admin Dashboard.</p>';
    echo '<a class="btn" href="admin_dashboard.php">Go to Admin Dashboard</a>';
    echo '</div></body></html>';
    exit();
}
