
<?php
session_start();

require_once __DIR__ . '/../config/database.php';

// Pastikan pengguna sudah login
if (!isset($_SESSION['id_user'])) {
    header('Location: ../login.php');
    exit;
}

// Pastikan hanya peminjam yang masuk halaman ini
if (($_SESSION['role'] ?? '') !== 'peminjam') {
    header('Location: ../login.php');
    exit;
}

$page_title = 'Dashboard Peminjam';

$nama_user = $_SESSION['nama_lengkap'] ?? 'Peminjam';
$id_user = $_SESSION['id_user'];

$total_barang = 0;
$total_peminjaman = 0;
$menunggu = 0;
$disetujui = 0;
$riwayat = [];
$error_message = '';

try {
    // Total barang tersedia
    $query = $pdo->query("SELECT COUNT(*) FROM barang");
    $total_barang = (int) $query->fetchColumn();

    // Total peminjaman milik pengguna
    $query = $pdo->prepare("
        SELECT COUNT(*)
        FROM peminjaman
        WHERE id_user = ?
    ");
    $query->execute([$id_user]);
    $total_peminjaman = (int) $query->fetchColumn();

    // Peminjaman menunggu persetujuan
    $query = $pdo->prepare("
        SELECT COUNT(*)
        FROM peminjaman
        WHERE id_user = ?
        AND status = 'menunggu'
    ");
    $query->execute([$id_user]);
    $menunggu = (int) $query->fetchColumn();

    // Peminjaman disetujui
    $query = $pdo->prepare("
        SELECT COUNT(*)
        FROM peminjaman
        WHERE id_user = ?
        AND status = 'disetujui'
    ");
    $query->execute([$id_user]);
    $disetujui = (int) $query->fetchColumn();

    // Riwayat peminjaman terbaru
    $query = $pdo->prepare("
        SELECT *
        FROM peminjaman
        WHERE id_user = ?
        ORDER BY id_peminjaman DESC
        LIMIT 5
    ");
    $query->execute([$id_user]);
    $riwayat = $query->fetchAll();

} catch (PDOException $e) {
    $error_message = 'Data dashboard belum dapat dimuat. Periksa kembali struktur tabel database.';
}

function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function statusLabel($status) {
    $labels = [
        'menunggu' => 'Menunggu',
        'disetujui' => 'Disetujui',
        'ditolak' => 'Ditolak',
        'dipinjam' => 'Sedang Dipinjam',
        'dikembalikan' => 'Dikembalikan',
        'selesai' => 'Selesai'
    ];

    return $labels[$status] ?? ucfirst(str_replace('_', ' ', (string) $status));
}

function statusClass($status) {
    $classes = [
        'menunggu' => 'waiting',
        'disetujui' => 'approved',
        'ditolak' => 'rejected',
        'dipinjam' => 'borrowed',
        'dikembalikan' => 'returned',
        'selesai' => 'returned'
    ];

    return $classes[$status] ?? 'waiting';
}

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<main class="main-content">

    <style>
        .dashboard-page {
            max-width: 1500px;
            margin: 0 auto;
        }

        .dash-top {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 20px;
            margin-bottom: 30px;
        }

        .dash-breadcrumb {
            color: #b08d4b;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 1.7px;
            text-transform: uppercase;
            margin-bottom: 12px;
        }

        .dash-title {
            color: #101d35;
            font-size: 29px;
            font-weight: 800;
            letter-spacing: -.8px;
            margin: 0;
        }

        .dash-description {
            color: #8792a3;
            font-size: 12px;
            margin-top: 9px;
            line-height: 1.7;
        }

        .dash-date {
            background: white;
            border: 1px solid #e9edf3;
            border-radius: 10px;
            padding: 13px 17px;
            color: #536078;
            font-size: 11px;
            box-shadow: 0 5px 20px rgba(16,29,53,.04);
            white-space: nowrap;
        }

        .dash-date strong {
            color: #101d35;
        }

        .dash-welcome {
            position: relative;
            overflow: hidden;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 25px;
            padding: 31px 34px;
            margin-bottom: 25px;
            min-height: 175px;
            border-radius: 15px;
            color: white;
            background: linear-gradient(115deg, #101d35 0%, #1d3151 75%, #273e5e 100%);
            box-shadow: 0 12px 30px rgba(16,29,53,.13);
        }

        .dash-welcome::before {
            content: "";
            position: absolute;
            width: 270px;
            height: 270px;
            border: 1px solid rgba(213,179,106,.2);
            border-radius: 50%;
            right: 70px;
            top: -150px;
        }

        .dash-welcome::after {
            content: "";
            position: absolute;
            width: 190px;
            height: 190px;
            border: 1px solid rgba(213,179,106,.15);
            border-radius: 50%;
            right: -35px;
            bottom: -120px;
        }

        .welcome-content {
            position: relative;
            z-index: 2;
        }

        .welcome-label {
            color: #d5b36a;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 2px;
            margin-bottom: 12px;
        }

        .welcome-heading {
            color: white;
            font-size: 25px;
            font-weight: 800;
            margin-bottom: 10px;
        }

        .welcome-text {
            color: #c0cada;
            font-size: 11px;
            line-height: 1.8;
            max-width: 520px;
        }

        .welcome-decoration {
            position: relative;
            z-index: 2;
            width: 90px;
            height: 90px;
            min-width: 90px;
            display: grid;
            place-items: center;
            border: 1px solid rgba(213,179,106,.5);
            border-radius: 24px;
            color: #d5b36a;
            font-size: 43px;
            background: rgba(255,255,255,.05);
        }

        .dash-stats {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 17px;
            margin-bottom: 25px;
        }

        .dash-stat {
            background: white;
            border: 1px solid #e9edf3;
            border-radius: 12px;
            padding: 21px;
            display: flex;
            align-items: center;
            gap: 15px;
            min-height: 115px;
            box-shadow: 0 7px 25px rgba(16,29,53,.04);
            transition: .25s;
        }

        .dash-stat:hover {
            transform: translateY(-4px);
            box-shadow: 0 12px 28px rgba(16,29,53,.08);
        }

        .dash-stat-icon {
            width: 48px;
            height: 48px;
            min-width: 48px;
            display: grid;
            place-items: center;
            background: #f5efdf;
            color: #a38340;
            border-radius: 13px;
            font-size: 22px;
        }

        .dash-stat-info span {
            display: block;
            color: #8792a3;
            font-size: 10px;
            font-weight: 600;
            margin-bottom: 8px;
        }

        .dash-stat-info strong {
            display: block;
            color: #101d35;
            font-size: 27px;
            font-weight: 800;
        }

        .dash-section {
            background: white;
            border: 1px solid #e9edf3;
            border-radius: 13px;
            padding: 25px;
            box-shadow: 0 7px 25px rgba(16,29,53,.04);
            margin-bottom: 22px;
        }

        .dash-section-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 22px;
        }

        .dash-section-heading h2 {
            color: #101d35;
            font-size: 15px;
            font-weight: 800;
            margin: 0;
        }

        .dash-section-heading p {
            color: #8994a5;
            font-size: 10px;
            margin-top: 7px;
        }

        .dash-link {
            color: #a38340;
            font-size: 10px;
            font-weight: 800;
        }

        .dash-table-wrap {
            overflow-x: auto;
        }

        .dash-table {
            width: 100%;
            border-collapse: collapse;
            white-space: nowrap;
        }

        .dash-table th {
            background: #f7f8fb;
            color: #7d899c;
            font-size: 9px;
            letter-spacing: .8px;
            font-weight: 800;
            text-align: left;
            padding: 14px;
            border-bottom: 1px solid #e9edf3;
        }

        .dash-table td {
            color: #536078;
            font-size: 10px;
            padding: 16px 14px;
            border-bottom: 1px solid #edf0f4;
        }

        .dash-table tr:last-child td {
            border-bottom: none;
        }

        .dash-table tbody tr:hover {
            background: #fafbfc;
        }

        .dash-code {
            color: #101d35;
            font-weight: 800;
        }

        .dash-status {
            display: inline-block;
            padding: 6px 11px;
            border-radius: 30px;
            font-size: 9px;
            font-weight: 800;
        }

        .dash-status.waiting {
            background: #fff4dc;
            color: #a57a23;
        }

        .dash-status.approved {
            background: #e6f5ed;
            color: #27865c;
        }

        .dash-status.rejected {
            background: #fff0f0;
            color: #c44c4c;
        }

        .dash-status.borrowed {
            background: #eaf1ff;
            color: #416bb0;
        }

        .dash-status.returned {
            background: #edf1f5;
            color: #536078;
        }

        .dash-empty {
            text-align: center;
            padding: 45px 15px;
        }

        .dash-empty-icon {
            width: 62px;
            height: 62px;
            margin: 0 auto 15px;
            display: grid;
            place-items: center;
            border-radius: 18px;
            background: #f5efdf;
            color: #a38340;
            font-size: 26px;
        }

        .dash-empty h3 {
            color: #101d35;
            font-size: 14px;
            margin-bottom: 8px;
        }

        .dash-empty p {
            color: #8994a5;
            font-size: 10px;
            margin-bottom: 18px;
        }

        .dash-button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 12px 18px;
            background: #101d35;
            color: white;
            border-radius: 8px;
            font-size: 10px;
            font-weight: 800;
            transition: .2s;
        }

        .dash-button:hover {
            background: #263b5b;
            color: white;
            transform: translateY(-2px);
        }

        .dash-error {
            background: #fff1f1;
            border: 1px solid #f0d1d1;
            border-radius: 9px;
            color: #b83f3f;
            padding: 15px;
            font-size: 11px;
            margin-bottom: 20px;
        }

        @media(max-width: 1100px) {
            .dash-stats {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media(max-width: 650px) {
            .dash-top {
                flex-direction: column;
            }

            .dash-title {
                font-size: 23px;
            }

            .dash-welcome {
                padding: 25px 20px;
            }

            .welcome-heading {
                font-size: 20px;
            }

            .welcome-decoration {
                width: 60px;
                height: 60px;
                min-width: 60px;
                font-size: 28px;
            }

            .dash-stats {
                grid-template-columns: 1fr;
            }

            .dash-section {
                padding: 17px;
            }
        }
    </style>

    <div class="dashboard-page">

        <div class="dash-top">
            <div>
                <div class="dash-breadcrumb">
                    INVENTRA / SISTEM MANAJEMEN INVENTARIS
                </div>

                <h1 class="dash-title">Dashboard Peminjam</h1>

                <p class="dash-description">
                    Selamat datang di pusat informasi peminjaman barang laboratorium.
                </p>
            </div>

            <div class="dash-date">
                <strong><?= e(date('d M Y')) ?></strong>
                &nbsp; | &nbsp;
                <?= e(date('H:i')) ?> WIB
            </div>
        </div>

        <?php if ($error_message): ?>
            <div class="dash-error">
                <?= e($error_message) ?>
            </div>
        <?php endif; ?>

        <section class="dash-welcome">
            <div class="welcome-content">
                <div class="welcome-label">WELCOME TO INVENTRA</div>

                <h2 class="welcome-heading">
                    Halo, <?= e($nama_user) ?>!
                </h2>

                <p class="welcome-text">
                    Kelola kebutuhan peminjaman barang laboratorium dengan
                    mudah, cepat, dan terorganisir melalui satu sistem.
                    Pantau pengajuan dan riwayat peminjamanmu di sini.
                </p>
            </div>

            <div class="welcome-decoration">
                ♜
            </div>
        </section>

        <section class="dash-stats">

            <div class="dash-stat">
                <div class="dash-stat-icon">▤</div>
                <div class="dash-stat-info">
                    <span>Total Barang</span>
                    <strong><?= number_format($total_barang) ?></strong>
                </div>
            </div>

            <div class="dash-stat">
                <div class="dash-stat-icon">▣</div>
                <div class="dash-stat-info">
                    <span>Total Peminjaman Saya</span>
                    <strong><?= number_format($total_peminjaman) ?></strong>
                </div>
            </div>

            <div class="dash-stat">
                <div class="dash-stat-icon">◷</div>
                <div class="dash-stat-info">
                    <span>Menunggu Persetujuan</span>
                    <strong><?= number_format($menunggu) ?></strong>
                </div>
            </div>

            <div class="dash-stat">
                <div class="dash-stat-icon">✓</div>
                <div class="dash-stat-info">
                    <span>Peminjaman Disetujui</span>
                    <strong><?= number_format($disetujui) ?></strong>
                </div>
            </div>

        </section>

        <section class="dash-section">

            <div class="dash-section-heading">
                <div>
                    <h2>Riwayat Peminjaman Terbaru</h2>
                    <p>Daftar aktivitas peminjaman barang milikmu</p>
                </div>

                <a class="dash-link" href="riwayat.php">
                    LIHAT SEMUA →
                </a>
            </div>

            <?php if (!empty($riwayat)): ?>

                <div class="dash-table-wrap">
                    <table class="dash-table">
                        <thead>
                            <tr>
                                <th>NO</th>
                                <th>KODE PEMINJAMAN</th>
                                <th>TANGGAL PINJAM</th>
                                <th>STATUS</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($riwayat as $index => $data): ?>
                                <tr>
                                    <td><?= $index + 1 ?></td>

                                    <td class="dash-code">
                                        <?= e($data['kode_peminjaman'] ?? '-') ?>
                                    </td>

                                    <td>
                                        <?php
                                        $tanggal = $data['tanggal_pinjam'] ?? '';
                                        echo $tanggal
                                            ? e(date('d M Y', strtotime($tanggal)))
                                            : '-';
                                        ?>
                                    </td>

                                    <td>
                                        <?php
                                        $status = $data['status'] ?? 'menunggu';
                                        ?>
                                        <span class="dash-status <?= e(statusClass($status)) ?>">
                                            <?= e(statusLabel($status)) ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

            <?php else: ?>

                <div class="dash-empty">
                    <div class="dash-empty-icon">▤</div>

                    <h3>Belum Ada Peminjaman</h3>

                    <p>
                        Kamu belum memiliki riwayat peminjaman barang.
                        Silakan lihat daftar barang yang tersedia.
                    </p>

                    <a href="daftar_barang.php" class="dash-button">
                        Lihat Daftar Barang →
                    </a>
                </div>

            <?php endif; ?>

        </section>

        <section class="dash-section">

            <div class="dash-section-heading">
                <div>
                    <h2>Akses Cepat</h2>
                    <p>Menu yang dapat kamu gunakan</p>
                </div>
            </div>

            <a href="daftar_barang.php" class="dash-button">
                ▤ &nbsp; Daftar Barang
            </a>

            &nbsp;

            <a href="ajukan_peminjaman.php" class="dash-button">
                + &nbsp; Ajukan Peminjaman
            </a>

        </section>

    </div>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
