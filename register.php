
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/config/database.php';

$base_url = '/peminjaman_barang';

$error = '';
$success = '';

$nama = '';
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama = trim($_POST['nama_lengkap'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $konfirmasi = $_POST['konfirmasi_password'] ?? '';

    if ($nama === '' || $username === '' || $password === '' || $konfirmasi === '') {
        $error = 'Semua kolom wajib diisi.';
    } elseif (strlen($password) < 8) {
        $error = 'Password minimal 8 karakter.';
    } elseif ($password !== $konfirmasi) {
        $error = 'Konfirmasi password tidak sama.';
    } else {
        try {
            $cek = $pdo->prepare(
                "SELECT id_user FROM users WHERE username = :username LIMIT 1"
            );

            $cek->execute(['username' => $username]);

            if ($cek->fetch()) {
                $error = 'Username sudah digunakan. Silakan pilih username lain.';
            } else {
                $password_hash = password_hash($password, PASSWORD_DEFAULT);

                $stmt = $pdo->prepare(
                    "INSERT INTO users
                    (nama_lengkap, username, password, role)
                    VALUES
                    (:nama, :username, :password, 'peminjam')"
                );

                $stmt->execute([
                    'nama' => $nama,
                    'username' => $username,
                    'password' => $password_hash
                ]);

                $success = 'Pendaftaran berhasil! Silakan masuk menggunakan akun kamu.';

                $nama = '';
                $username = '';
            }
        } catch (PDOException $e) {
            $error = 'Pendaftaran gagal. Periksa struktur tabel users di database.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Akun | INVENTRA</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            min-height: 100vh;
            padding: 25px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Segoe UI', Arial, sans-serif;
            background: linear-gradient(135deg, #101d35, #263b5d);
        }

        .container {
            width: 100%;
            max-width: 950px;
            min-height: 590px;
            display: grid;
            grid-template-columns: 1fr 1fr;
            background: white;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 25px 70px rgba(0,0,0,.25);
        }

        .left {
            padding: 55px 45px;
            background: #101d35;
            color: white;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }

        .brand {
            font-size: 25px;
            font-weight: 800;
            letter-spacing: 3px;
        }

        .brand span {
            color: #d5b36a;
        }

        .left h1 {
            font-size: 39px;
            line-height: 1.2;
            margin-bottom: 20px;
        }

        .left h1 span {
            color: #d5b36a;
        }

        .left p {
            color: #c6cfdd;
            font-size: 14px;
            line-height: 1.9;
        }

        .left small {
            color: #aab5c6;
        }

        .right {
            padding: 45px 48px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        .right h2 {
            color: #17243b;
            font-size: 29px;
            margin-bottom: 9px;
        }

        .subtitle {
            color: #818b9d;
            font-size: 13px;
            margin-bottom: 25px;
        }

        .message {
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 17px;
            font-size: 12px;
            overflow-wrap: anywhere;
        }

        .error {
            background: #fff0f0;
            color: #bd3535;
        }

        .success {
            background: #eaf8ef;
            color: #237744;
        }

        .form-group {
            margin-bottom: 16px;
        }

        label {
            display: block;
            margin-bottom: 8px;
            color: #29364c;
            font-size: 13px;
            font-weight: 600;
        }

        input {
            width: 100%;
            padding: 13px 14px;
            border: 1px solid #dce1e9;
            border-radius: 9px;
            outline: none;
            font-size: 14px;
        }

        input:focus {
            border-color: #c7a451;
            box-shadow: 0 0 0 3px rgba(213,179,106,.12);
        }

        button {
            width: 100%;
            margin-top: 8px;
            padding: 15px;
            border: none;
            border-radius: 9px;
            background: #172945;
            color: white;
            font-weight: 700;
            cursor: pointer;
        }

        button:hover {
            background: #263d60;
        }

        .back {
            display: block;
            margin-top: 20px;
            text-align: center;
            color: #6e7889;
            font-size: 13px;
            text-decoration: none;
        }

        @media(max-width: 700px) {
            .container {
                grid-template-columns: 1fr;
            }

            .left {
                min-height: 230px;
                padding: 30px;
            }

            .left h1 {
                font-size: 28px;
                margin-top: 30px;
            }

            .right {
                padding: 35px 27px;
            }
        }
    </style>
</head>
<body>

<div class="container">

    <section class="left">
        <div class="brand">INVEN<span>TRA</span></div>

        <div>
            <h1>Bergabung dengan <span>INVENTRA.</span></h1>
            <p>
                Buat akun peminjam untuk melihat ketersediaan
                barang, mengajukan peminjaman, dan memantau
                riwayat peminjaman melalui satu sistem.
            </p>
        </div>

        <small>© <?= date('Y') ?> INVENTRA Asset Management</small>
    </section>

    <section class="right">
        <h2>Buat Akun</h2>
        <p class="subtitle">Lengkapi formulir pendaftaran berikut.</p>

        <?php if ($error): ?>
            <div class="message error">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="message success">
                <?= htmlspecialchars($success) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="">
            <div class="form-group">
                <label for="nama_lengkap">Nama Lengkap</label>
                <input
                    type="text"
                    name="nama_lengkap"
                    id="nama_lengkap"
                    placeholder="Masukkan nama lengkap"
                    value="<?= htmlspecialchars($nama) ?>"
                    required
                >
            </div>

            <div class="form-group">
                <label for="username">Username</label>
                <input
                    type="text"
                    name="username"
                    id="username"
                    placeholder="Buat username"
                    value="<?= htmlspecialchars($username) ?>"
                    required
                >
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input
                    type="password"
                    name="password"
                    id="password"
                    placeholder="Minimal 8 karakter"
                    minlength="8"
                    required
                >
            </div>

            <div class="form-group">
                <label for="konfirmasi_password">Konfirmasi Password</label>
                <input
                    type="password"
                    name="konfirmasi_password"
                    id="konfirmasi_password"
                    placeholder="Ulangi password"
                    minlength="8"
                    required
                >
            </div>

            <button type="submit">DAFTAR SEKARANG</button>
        </form>

        <a class="back" href="<?= $base_url ?>/login.php">
            Sudah punya akun? Masuk di sini
        </a>
    </section>

</div>

</body>
</html>
