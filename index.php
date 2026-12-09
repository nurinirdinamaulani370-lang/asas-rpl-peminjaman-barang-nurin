
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$base_url = '/peminjaman-barang';

if (isset($_SESSION['id_user'])) {
    $role = $_SESSION['role'] ?? 'peminjam';

    if (in_array($role, ['admin', 'petugas', 'peminjam'], true)) {
        header('Location: ' . $base_url . '/' . $role . '/dashboard.php');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>INVENTRA - Sistem Manajemen Inventaris</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Arial, sans-serif;
            background: #f5f6f9;
            color: #17243b;
        }

        .navbar {
            height: 82px;
            padding: 0 8%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            background: #101d35;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 13px;
            color: white;
        }

        .brand-icon {
            width: 43px;
            height: 43px;
            border-radius: 12px;
            display: grid;
            place-items: center;
            background: #d5b36a;
            color: #101d35;
            font-size: 25px;
            font-weight: 800;
        }

        .brand strong {
            display: block;
            font-size: 21px;
            letter-spacing: 2px;
        }

        .brand small {
            color: #c3cbd8;
            font-size: 9px;
            letter-spacing: 2px;
        }

        .nav-actions {
            display: flex;
            align-items: center;
            gap: 13px;
        }

        .nav-actions a {
            text-decoration: none;
            padding: 11px 21px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
        }

        .login {
            color: white;
            border: 1px solid #8993a5;
        }

        .register {
            background: #d5b36a;
            color: #101d35;
        }

        .hero {
            min-height: 570px;
            padding: 80px 8%;
            display: flex;
            align-items: center;
            background:
                radial-gradient(circle at 85% 30%, #344563 0, transparent 35%),
                linear-gradient(120deg, #101d35, #1c2c49);
            color: white;
        }

        .hero-content {
            max-width: 720px;
        }

        .eyebrow {
            color: #e2c47f;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 3px;
            margin-bottom: 25px;
        }

        .hero h1 {
            font-size: clamp(38px, 5vw, 62px);
            line-height: 1.15;
            margin-bottom: 23px;
        }

        .hero h1 span {
            color: #e0bd70;
        }

        .hero p {
            max-width: 590px;
            color: #c6cfdd;
            font-size: 16px;
            line-height: 1.9;
            margin-bottom: 32px;
        }

        .hero-button {
            display: inline-block;
            padding: 15px 27px;
            background: #d5b36a;
            color: #101d35;
            border-radius: 9px;
            text-decoration: none;
            font-weight: 700;
        }

        .features {
            padding: 65px 8%;
            text-align: center;
        }

        .features h2 {
            font-size: 29px;
            margin-bottom: 12px;
        }

        .subtitle {
            color: #778195;
            margin-bottom: 38px;
        }

        .feature-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 22px;
        }

        .feature-card {
            background: white;
            padding: 30px 23px;
            border: 1px solid #e8eaf0;
            border-radius: 15px;
            text-align: left;
            box-shadow: 0 8px 25px rgba(20, 35, 60, .04);
        }

        .feature-icon {
            width: 48px;
            height: 48px;
            display: grid;
            place-items: center;
            border-radius: 12px;
            background: #f5efdf;
            font-size: 23px;
            margin-bottom: 20px;
        }

        .feature-card h3 {
            margin-bottom: 10px;
            font-size: 17px;
        }

        .feature-card p {
            color: #778195;
            line-height: 1.7;
            font-size: 13px;
        }

        footer {
            background: #101d35;
            color: #b9c2d0;
            padding: 24px;
            text-align: center;
            font-size: 12px;
        }

        @media (max-width: 700px) {
            .navbar {
                padding: 0 5%;
            }

            .nav-actions a {
                padding: 10px 12px;
            }

            .hero {
                padding: 65px 6%;
            }

            .feature-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>

<header class="navbar">
    <div class="brand">
        <div class="brand-icon">I</div>
        <div>
            <strong>INVENTRA</strong>
            <small>ASSET MANAGEMENT SYSTEM</small>
        </div>
    </div>

    <div class="nav-actions">
        <a class="login" href="<?= $base_url ?>/login.php">Masuk</a>
        <a class="register" href="<?= $base_url ?>/register.php">Daftar</a>
    </div>
</header>

<main>
    <section class="hero">
        <div class="hero-content">
            <div class="eyebrow">SMART INVENTORY MANAGEMENT</div>

            <h1>
                Kelola Inventaris<br>
                Lebih <span>Mudah & Teratur.</span>
            </h1>

            <p>
                INVENTRA merupakan sistem manajemen inventaris
                dan peminjaman barang yang membantu pengelolaan
                aset menjadi lebih terstruktur, efisien, dan transparan.
            </p>

            <a class="hero-button"
               href="<?= $base_url ?>/login.php">
                Mulai Sekarang &nbsp; →
            </a>
        </div>
    </section>

    <section class="features">
        <h2>Fitur INVENTRA</h2>
        <p class="subtitle">
            Pengelolaan aset dalam satu sistem terpadu.
        </p>

        <div class="feature-grid">
            <div class="feature-card">
                <div class="feature-icon">▤</div>
                <h3>Data Inventaris</h3>
                <p>
                    Mengelola informasi barang, kategori,
                    kondisi, dan ketersediaan aset.
                </p>
            </div>

            <div class="feature-card">
                <div class="feature-icon">⇄</div>
                <h3>Peminjaman Barang</h3>
                <p>
                    Mempermudah proses pengajuan,
                    persetujuan, dan pengembalian barang.
                </p>
            </div>

            <div class="feature-card">
                <div class="feature-icon">▥</div>
                <h3>Laporan Inventaris</h3>
                <p>
                    Membantu memantau aktivitas
                    inventaris dan riwayat peminjaman.
                </p>
            </div>
        </div>
    </section>
</main>

<footer>
    © <?= date('Y') ?> INVENTRA — Asset Management System
</footer>

</body>
</html>
