
<?php
require_once __DIR__ . '/../koneksi.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../register.php');
    exit;
}

$nama = trim($_POST['nama_lengkap'] ?? '');
$username = trim($_POST['username'] ?? '');
$no_telp = trim($_POST['no_telp'] ?? '');
$password = $_POST['password'] ?? '';
$konfirmasi = $_POST['konfirmasi_password'] ?? '';

if ($nama === '' || $username === '' || $password === '') {
    $_SESSION['register_error'] = 'Semua kolom wajib diisi kecuali nomor telepon.';
    header('Location: ../register.php');
    exit;
}

if (strlen($nama) > 100 || strlen($username) > 50 || strlen($no_telp) > 20) {
    $_SESSION['register_error'] = 'Panjang data melebihi batas.';
    header('Location: ../register.php');
    exit;
}

if (!preg_match('/^[a-zA-Z0-9_.-]{3,50}$/', $username)) {
    $_SESSION['register_error'] = 'Username minimal 3 karakter dan hanya boleh berisi huruf, angka, titik, garis bawah, atau tanda hubung.';
    header('Location: ../register.php');
    exit;
}

if (strlen($password) < 8) {
    $_SESSION['register_error'] = 'Password minimal 8 karakter.';
    header('Location: ../register.php');
    exit;
}

if ($password !== $konfirmasi) {
    $_SESSION['register_error'] = 'Konfirmasi password tidak sama.';
    header('Location: ../register.php');
    exit;
}

try {
    // Periksa apakah username sudah digunakan
    $cek = $pdo->prepare("
        SELECT id_user
        FROM users
        WHERE username = ?
        LIMIT 1
    ");

    $cek->execute([$username]);

    if ($cek->fetch()) {
        $_SESSION['register_error'] = 'Username sudah digunakan. Silakan pilih username lain.';
        header('Location: ../register.php');
        exit;
    }

    $password_hash = password_hash($password, PASSWORD_DEFAULT);

    // Role pendaftar otomatis menjadi peminjam
    $stmt = $pdo->prepare("
        INSERT INTO users
        (nama_lengkap, username, password, role, no_telp, status)
        VALUES (?, ?, ?, 'peminjam', ?, 'aktif')
    ");

    $stmt->execute([
        $nama,
        $username,
        $password_hash,
        $no_telp !== '' ? $no_telp : null
    ]);

    $id_user = $pdo->lastInsertId();

    // Catat aktivitas pendaftaran
    $log = $pdo->prepare("
        INSERT INTO log_aktivitas
        (id_user, aktivitas, keterangan)
        VALUES (?, ?, ?)
    ");

    $log->execute([
        $id_user,
        'Registrasi',
        'Pengguna baru membuat akun peminjam.'
    ]);

    $_SESSION['login_error'] = '';
    $_SESSION['register_success'] = 'Pendaftaran berhasil! Silakan masuk menggunakan akun baru.';

    header('Location: ../register.php');
    exit;

} catch (PDOException $e) {
    error_log($e->getMessage());

    $_SESSION['register_error'] = 'Pendaftaran gagal karena terjadi kesalahan database. Periksa struktur tabel users.';
    header('Location: ../register.php');
    exit;
}
