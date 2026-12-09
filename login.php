
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/config/database.php';

$base_url = '/peminjaman_barang';
$error = '';

if (isset($_SESSION['id_user'])) {
    $role = $_SESSION['role'] ?? 'peminjam';

    if (in_array($role, ['admin', 'petugas', 'peminjam'], true)) {
        header("Location: $base_url/$role/dashboard.php");
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {
        $error = 'Username dan password wajib diisi.';
    } else {
        try {
            $stmt = $pdo->prepare(
                "SELECT * FROM users WHERE username = :username LIMIT 1"
            );

            $stmt->execute(['username' => $username]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password'])) {
                $role = $user['role'] ?? '';

                if (!in_array($role, ['admin', 'petugas', 'peminjam'], true)) {
                    $error = 'Role akun tidak dikenali.';
                } else {
                    session_regenerate_id(true);

                    $_SESSION['id_user'] = $user['id_user'];
                    $_SESSION['nama_lengkap'] = $user['nama_lengkap'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['role'] = $role;

                    header("Location: $base_url/$role/dashboard.php");
                    exit;
                }
            } else {
                $error = 'Username atau password salah.';
            }
        } catch (PDOException $e) {
            $error = 'Terjadi kesalahan database: ' .
                     $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | INVENTRA</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Arial, sans-serif;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            background: linear-gradient(135deg, #101d35, #263b5d);
        }

        .container {
            width: 100%;
            max-width: 950px;
            min-height: 550px;
            display: grid;
            grid-template-columns: 1fr 1fr;
            overflow: hidden;
            background: white;
            border-radius: 20px;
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
            font-size: 40px;
            line-height: 1.2;
            margin-bottom: 20px;
        }

        .left h1 span {
            color: #d5b36a;
        }

        .left p {
            color: #c6cfdd;
            line-height: 1.8;
            font-size: 14px;
        }

        .left small {
            color: #aab5c6;
        }

        .right {
            padding: 60px 48px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        .right h2 {
            color: #17243b;
            font-size: 29px;
            margin-bottom: 10px;
        }

        .subtitle {
            color: #818b9d;
            font-size: 13px;
            margin-bottom: 32px;
        }

        .error {
            background: #fff0f0;
            color: #bd3535;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 13px;
            overflow-wrap: anywhere;
        }

        label {
            display: block;
            color: #29364c;
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 9px;
        }

        input {
            width: 100%;
            padding: 14px;
            border: 1px solid #dce1e9;
            border-radius: 9px;
            margin-bottom: 22px;
            outline: none;
            font-size: 14px;
        }

        input:focus {
            border-color: #c7a451;
        }

        button {
            width: 100%;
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
            text-align: center;
            margin-top: 25px;
            color: #6e7889;
            text-decoration: none;
            font-size: 13px;
        }

        @media(max-width: 700px) {
            .container {
                grid-template-columns: 1fr;
            }

            .left {
                min-height: 240px;
                padding: 30px;
            }

            .left h1 {
                font-size: 29px;
                margin-top: 35px;
            }

            .right {
                padding: 38px 28px;
            }
        }
    </style>
</head>

<body>

<div class="container">

    <section class="left">
        <div class="brand">INVEN<span>TRA</span></div>

        <div>
            <h1>Selamat Datang di <span>INVENTRA.</span></h1>
            <p>
                Sistem manajemen inventaris dan peminjaman
                barang yang membantu pengelolaan aset
                menjadi lebih mudah, teratur, dan efisien.
            </p>
        </div>

        <small>© <?= date('Y') ?> INVENTRA Asset Management</small>
    </section>

    <section class="right">
        <h2>Masuk Akun</h2>
        <p class="subtitle">
            Masukkan username dan password akun kamu.
        </p>

        <?php if ($error !== ''): ?>
            <div class="error">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST">
            <label for="username">Username</label>
            <input
                type="text"
                name="username"
                id="username"
                placeholder="Masukkan username"
                required
            >

            <label for="password">Password</label>
            <input
                type="password"
                name="password"
                id="password"
                placeholder="Masukkan password"
                required
            >

            <button type="submit">MASUK KE INVENTRA</button>
        </form>

        <a class="back" href="<?= $base_url ?>/index.php">
            ← Kembali ke halaman utama
        </a>
    </section>

</div>

</body>
</html>
