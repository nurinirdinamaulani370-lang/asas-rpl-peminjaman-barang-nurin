
<?php
session_start();
require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['id_user']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: ../login.php');
    exit;
}

$page_title = 'Dashboard Admin';

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$totalBarang = 0;
$totalUnit = 0;
$totalPeminjaman = 0;
$totalPengguna = 0;
$menunggu = 0;
$disetujui = 0;
$ditolak = 0;
$selesai = 0;
$riwayatTerbaru = [];
$error = '';

try {
    $totalBarang = (int)$pdo->query("
        SELECT COUNT(*) FROM barang
    ")->fetchColumn();

    $totalUnit = (int)$pdo->query("
        SELECT COUNT(*) FROM unit_barang
    ")->fetchColumn();

    $totalPeminjaman = (int)$pdo->query("
        SELECT COUNT(*) FROM peminjaman
    ")->fetchColumn();

    $totalPengguna = (int)$pdo->query("
        SELECT COUNT(*) FROM users
    ")->fetchColumn();

    $stmt = $pdo->query("
        SELECT
            SUM(CASE WHEN status = 'menunggu' THEN 1 ELSE 0 END) AS menunggu,
            SUM(CASE WHEN status = 'disetujui' THEN 1 ELSE 0 END) AS disetujui,
            SUM(CASE WHEN status = 'ditolak' THEN 1 ELSE 0 END) AS ditolak,
            SUM(CASE WHEN status IN ('dikembalikan', 'selesai') THEN 1 ELSE 0 END) AS selesai
        FROM peminjaman
    ");

    $statusData = $stmt->fetch(PDO::FETCH_ASSOC);

    $menunggu = (int)($statusData['menunggu'] ?? 0);
    $disetujui = (int)($statusData['disetujui'] ?? 0);
    $ditolak = (int)($statusData['ditolak'] ?? 0);
    $selesai = (int)($statusData['selesai'] ?? 0);

    $stmt = $pdo->query("
        SELECT
            p.id_peminjaman,
            p.id_user,
            p.status,
            p.tgl_pengajuan,
            u.nama_lengkap
        FROM peminjaman p
        LEFT JOIN users u ON u.id_user = p.id_user
        ORDER BY p.id_peminjaman DESC
        LIMIT 5
    ");

    $riwayatTerbaru = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $error = 'Beberapa data dashboard belum dapat ditampilkan. Periksa struktur tabel database.';
}

function statusAdmin($status) {
    $status = strtolower(trim((string)$status));

    $statusList = [
        'menunggu' => ['Menunggu', 'waiting'],
        'disetujui' => ['Disetujui', 'approved'],
        'ditolak' => ['Ditolak', 'rejected'],
        'dikembalikan' => ['Dikembalikan', 'done'],
        'selesai' => ['Selesai', 'done'],
    ];

    return $statusList[$status] ?? [
        ucwords(str_replace('_', ' ', $status)),
        'waiting'
    ];
}

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<main class="main-content">

<style>
.admin-dashboard {
    width: 100%;
    max-width: 1250px;
    margin: auto;
}
.admin-breadcrumb {
    color: #b08d4b;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.5px;
    margin-bottom: 12px;
}
.admin-title {
    color: #101d35;
    font-size: 28px;
    font-weight: 800;
    margin: 0;
}
.admin-subtitle {
    color: #8792a3;
    font-size: 11px;
    margin-top: 9px;
}
.admin-welcome {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    background: linear-gradient(110deg,#101d35,#2b4365);
    border-radius: 13px;
    padding: 27px 30px;
    margin: 25px 0;
    color: white;
}
.admin-welcome h2 {
    color: white;
    font-size: 18px;
    font-weight: 800;
    margin-bottom: 8px;
}
.admin-welcome p {
    color: #c7d0df;
    font-size: 10px;
    line-height: 1.8;
}
.admin-welcome-mark {
    width: 62px;
    height: 62px;
    flex-shrink: 0;
    border: 1px solid rgba(220,190,130,.5);
    color: #e1c58e;
    border-radius: 15px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 29px;
    font-weight: 800;
}
.admin-stats {
    display: grid;
    grid-template-columns: repeat(4,1fr);
    gap: 16px;
    margin-bottom: 25px;
}
.admin-stat {
    background: white;
    border: 1px solid #e9edf3;
    border-radius: 12px;
    padding: 20px;
    box-shadow: 0 6px 20px rgba(16,29,53,.035);
}
.admin-stat-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 17px;
}
.admin-stat-icon {
    width: 38px;
    height: 38px;
    display: flex;
    justify-content: center;
    align-items: center;
    border-radius: 10px;
    background: #f7f3e9;
    color: #a48345;
    font-size: 17px;
}
.admin-stat-label {
    color: #929cad;
    font-size: 10px;
    font-weight: 700;
}
.admin-stat-number {
    color: #14223b;
    font-size: 27px;
    font-weight: 800;
}
.admin-stat-caption {
    color: #a0a9b7;
    font-size: 9px;
    margin-top: 5px;
}
.admin-section {
    background: white;
    border: 1px solid #e9edf3;
    border-radius: 13px;
    padding: 23px;
    box-shadow: 0 6px 20px rgba(16,29,53,.035);
    margin-bottom: 22px;
}
.admin-section-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-bottom: 20px;
}
.admin-section-heading h2 {
    color: #14223b;
    font-size: 14px;
    font-weight: 800;
}
.admin-section-heading span {
    color: #a48345;
    font-size: 9px;
    font-weight: 800;
}
.admin-status-grid {
    display: grid;
    grid-template-columns: repeat(4,1fr);
    gap: 13px;
}
.admin-status-box {
    padding: 17px;
    border: 1px solid #edf0f4;
    border-radius: 9px;
}
.admin-status-box small {
    display: block;
    color: #929cad;
    font-size: 9px;
    margin-bottom: 10px;
}
.admin-status-box strong {
    color: #17243b;
    font-size: 22px;
}
.admin-table-wrap {
    overflow-x: auto;
}
.admin-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 570px;
}
.admin-table th {
    background: #f8f9fb;
    color: #8c97a7;
    font-size: 9px;
    font-weight: 800;
    text-align: left;
    padding: 13px;
}
.admin-table td {
    color: #45536a;
    font-size: 10px;
    padding: 15px 13px;
    border-bottom: 1px solid #edf0f4;
}
.admin-table tr:last-child td {
    border-bottom: 0;
}
.admin-status {
    display: inline-block;
    padding: 7px 10px;
    border-radius: 20px;
    font-size: 9px;
    font-weight: 800;
}
.admin-status.waiting {
    color: #98732d;
    background: #fbf3df;
}
.admin-status.approved {
    color: #34734d;
    background: #eaf5ed;
}
.admin-status.rejected {
    color: #a34444;
    background: #fbeeee;
}
.admin-status.done {
    color: #315f9a;
    background: #eaf1fa;
}
.admin-empty {
    text-align: center;
    padding: 30px;
    color: #929cad;
    font-size: 11px;
}
.admin-error {
    padding: 14px;
    border-radius: 8px;
    background: #fff1f1;
    color: #a34444;
    font-size: 10px;
    margin-bottom: 20px;
}
.admin-quick-links {
    display: grid;
    grid-template-columns: repeat(3,1fr);
    gap: 13px;
}
.admin-quick-link {
    text-decoration: none;
    border: 1px solid #edf0f4;
    border-radius: 9px;
    padding: 17px;
    transition: .2s;
}
.admin-quick-link:hover {
    border-color: #c4a66c;
    background: #fdfbf6;
}
.admin-quick-link strong {
    display: block;
    color: #17243b;
    font-size: 11px;
    margin-bottom: 7px;
}
.admin-quick-link span {
    color: #929cad;
    font-size: 9px;
}
@media(max-width:900px) {
    .admin-stats {
        grid-template-columns: repeat(2,1fr);
    }
    .admin-status-grid {
        grid-template-columns: repeat(2,1fr);
    }
}
@media(max-width:600px) {
    .admin-title {
        font-size: 23px;
    }
    .admin-welcome {
        padding: 21px;
    }
    .admin-quick-links {
        grid-template-columns: 1fr;
    }
}
</style>

<div class="admin-dashboard">

    <div class="admin-breadcrumb">
        INVENTRA / ADMINISTRATOR
    </div>

    <h1 class="admin-title">Dashboard Admin</h1>

    <p class="admin-subtitle">
        Ringkasan dan pusat pengelolaan sistem inventaris INVENTRA.
    </p>

    <section class="admin-welcome">
        <div>
            <h2>Selamat Datang, <?= e($_SESSION['nama_lengkap'] ?? 'Administrator') ?></h2>
            <p>
                Kelola data inventaris, pantau peminjaman, dan awasi
                aktivitas pengguna melalui satu dashboard.
            </p>
        </div>

        <div class="admin-welcome-mark">I</div>
    </section>

    <?php if ($error): ?>
        <div class="admin-error"><?= e($error) ?></div>
    <?php endif; ?>

    <section class="admin-stats">

        <div class="admin-stat">
            <div class="admin-stat-top">
                <span class="admin-stat-label">TOTAL BARANG</span>
                <span class="admin-stat-icon">▤</span>
            </div>
            <div class="admin-stat-number"><?= $totalBarang ?></div>
            <div class="admin-stat-caption">Jenis barang inventaris</div>
        </div>

        <div class="admin-stat">
            <div class="admin-stat-top">
                <span class="admin-stat-label">TOTAL UNIT ASET</span>
                <span class="admin-stat-icon">▣</span>
            </div>
            <div class="admin-stat-number"><?= $totalUnit ?></div>
            <div class="admin-stat-caption">Seluruh unit inventaris</div>
        </div>

        <div class="admin-stat">
            <div class="admin-stat-top">
                <span class="admin-stat-label">PEMINJAMAN</span>
                <span class="admin-stat-icon">⇄</span>
            </div>
            <div class="admin-stat-number"><?= $totalPeminjaman ?></div>
            <div class="admin-stat-caption">Total pengajuan tercatat</div>
        </div>

        <div class="admin-stat">
            <div class="admin-stat-top">
                <span class="admin-stat-label">PENGGUNA</span>
                <span class="admin-stat-icon">♙</span>
            </div>
            <div class="admin-stat-number"><?= $totalPengguna ?></div>
            <div class="admin-stat-caption">Akun terdaftar dalam sistem</div>
        </div>

    </section>

    <section class="admin-section">

        <div class="admin-section-heading">
            <h2>Ringkasan Status Peminjaman</h2>
            <span>STATISTIK SISTEM</span>
        </div>

        <div class="admin-status-grid">

            <div class="admin-status-box">
                <small>MENUNGGU PERSETUJUAN</small>
                <strong><?= $menunggu ?></strong>
            </div>

            <div class="admin-status-box">
                <small>DISETUJUI</small>
                <strong><?= $disetujui ?></strong>
            </div>

            <div class="admin-status-box">
                <small>DITOLAK</small>
                <strong><?= $ditolak ?></strong>
            </div>

            <div class="admin-status-box">
                <small>SELESAI / DIKEMBALIKAN</small>
                <strong><?= $selesai ?></strong>
            </div>

        </div>

    </section>

    <section class="admin-section">

        <div class="admin-section-heading">
            <h2>Pengajuan Peminjaman Terbaru</h2>
            <span>5 DATA TERAKHIR</span>
        </div>

        <div class="admin-table-wrap">

            <table class="admin-table">
                <thead>
                    <tr>
                        <th>ID PENGAJUAN</th>
                        <th>NAMA PEMINJAM</th>
                        <th>TANGGAL PENGAJUAN</th>
                        <th>STATUS</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if ($riwayatTerbaru): ?>

                        <?php foreach ($riwayatTerbaru as $item): ?>
                            <?php
                            [$label, $class] = statusAdmin($item['status']);
                            ?>

                            <tr>
                                <td>
                                    <strong>
                                        #<?= (int)$item['id_peminjaman'] ?>
                                    </strong>
                                </td>

                                <td>
                                    <?= e($item['nama_lengkap'] ?? 'Pengguna') ?>
                                </td>

                                <td>
                                    <?= !empty($item['tgl_pengajuan'])
                                        ? date('d/m/Y', strtotime($item['tgl_pengajuan']))
                                        : '-' ?>
                                </td>

                                <td>
                                    <span class="admin-status <?= e($class) ?>">
                                        <?= e($label) ?>
                                    </span>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="4" class="admin-empty">
                                Belum ada data pengajuan peminjaman.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>
            </table>

        </div>

    </section>

    <section class="admin-section">

        <div class="admin-section-heading">
            <h2>Akses Cepat</h2>
            <span>MENU PENGELOLAAN</span>
        </div>

        <div class="admin-quick-links">

            <a href="barang.php" class="admin-quick-link">
                <strong>▤ Data Barang</strong>
                <span>Kelola informasi barang inventaris</span>
            </a>

            <a href="unit_aset.php" class="admin-quick-link">
                <strong>▣ Unit Aset</strong>
                <span>Kelola unit dan ketersediaan aset</span>
            </a>

            <a href="peminjaman.php" class="admin-quick-link">
                <strong>⇄ Data Peminjaman</strong>
                <span>Pantau pengajuan peminjaman</span>
            </a>

        </div>

    </section>

</div>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
