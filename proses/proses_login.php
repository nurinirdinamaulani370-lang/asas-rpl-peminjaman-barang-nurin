
<?php
require_once __DIR__ . '/../koneksi.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../login.php');
    exit;
}

$username = trim($_POST['username'] ?? '');
$password = $_POST['password'] ?? '';

if ($username === '' || $password === '') {
    $_SESSION['login_error'] = 'Username dan password wajib diisi.';
    header('Location: ../login.php');
    exit;
}

try {
    $stmt = $pdo->prepare("
        SELECT id_user, nama_lengkap, username, password, role, status
        FROM users
        WHERE username = :username
        LIMIT 1
    ");

    $stmt->execute(['username' => $username]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password'])) {
        $_SESSION['login_error'] = 'Username atau password salah.';
        header('Location: ../login.php');
        exit;
    }

    if ($user['status'] !== 'aktif') {
        $_SESSION['login_error'] = 'Akun tidak aktif. Hubungi administrator.';
        header('Location: ../login.php');
        exit;
    }

    if (!in_array($user['role'], ['admin', 'petugas', 'peminjam'], true)) {
        $_SESSION['login_error'] = 'Role akun tidak dikenali.';
        header('Location: ../login.php');
        exit;
    }

    session_regenerate_id(true);

    $_SESSION['id_user'] = $user['id_user'];
    $_SESSION['nama_lengkap'] = $user['nama_lengkap'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['role'] = $user['role'];

    // Catat aktivitas login
    $log = $pdo->prepare("
        INSERT INTO log_aktivitas (id_user, aktivitas, keterangan)
        VALUES (:id_user, :aktivitas, :keterangan)
    ");

    $log->execute([
        'id_user' => $user['id_user'],
        'aktivitas' => 'Login',
        'keterangan' => 'Pengguna berhasil masuk ke sistem.'
    ]);

    header('Location: ../' . $user['role'] . '/dashboard.php');
    exit;

} catch (PDOException $e) {
    error_log($e->getMessage());

    $_SESSION['login_error'] = 'Terjadi kesalahan sistem. Silakan coba lagi.';
    header('Location: ../login.php');
    exit;
}
