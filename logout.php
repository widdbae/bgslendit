<?php
require_once __DIR__ . '/config/database.php';

if (isset($_SESSION['admin_id'])) {
    $actor = [
        'user_id'    => $_SESSION['admin_id'],
        'username'   => $_SESSION['username'] ?? null,
        'nama_aktor' => $_SESSION['nama_admin'] ?? 'Admin',
    ];
    log_activity(
        $conn,
        'Autentikasi',
        'LOGOUT',
        "Admin {$actor['nama_aktor']} ({$actor['username']}) keluar (logout) dari sistem.",
        $actor['username'],
        null,
        $actor
    );
}

session_unset();
session_destroy();
header('Location: login.php');
exit;
