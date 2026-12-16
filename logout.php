<?php
declare(strict_types=1);

/**
 * GunplaStock IMS - Logout
 * Menghancurkan sesi aktif lalu mengarahkan pengguna kembali ke halaman login.
 */

require_once __DIR__ . '/config.php';
start_secure_session();

if (!empty($_SESSION['id_user'])) {
    try {
        log_audit($pdo, (int) $_SESSION['id_user'], 'LOGOUT', 'Pengguna keluar dari aplikasi.');
    } catch (Throwable $exception) {
        // Logout tetap dilanjutkan meskipun pencatatan audit gagal.
        error_log('[GunplaStock] Audit logout gagal: ' . $exception->getMessage());
    }
}

destroy_session();
redirect('index.php?logged_out=1');
