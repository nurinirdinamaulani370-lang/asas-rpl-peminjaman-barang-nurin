
<?php
// Mulai session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Panggil koneksi database yang benar
require_once __DIR__ . '/config/database.php';

// Catat aktivitas logout sebelum session dihapus
if (isset($_SESSION['id_user'])) {
    try {
        $stmt = $pdo->prepare("
            INSERT INTO log_aktivitas
            (id_user, aktivitas, keterangan)
            VALUES (?, ?, ?)
        ");

        $stmt->execute([
            $_SESSION['id_user'],
            'Logout',
            'Pengguna keluar dari sistem.'
        ]);

    } catch (PDOException $e) {
        error_log('Gagal mencatat aktivitas logout: ' . $e->getMessage());
    }
}

// Hapus seluruh data session
$_SESSION = [];

// Hapus cookie session
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

// Hancurkan session
session_destroy();

// Arahkan kembali ke halaman login
header('Location: /peminjaman_barang/login.php');
exit;
