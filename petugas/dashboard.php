
<?php
session_start();
require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['id_user']) || ($_SESSION['role'] ?? '') !== 'petugas') {
    header('Location: ../login.php');
    exit;
}

$page_title = 'Dashboard Petugas';

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// STATISTIK PEMINJAMAN
$total = (int)$pdo->query("
    SELECT COUNT(*) FROM peminjaman
")->fetchColumn();

$menunggu = (int)$pdo->query("
    SELECT COUNT(*) FROM peminjaman WHERE status = 'menunggu'
")->fetchColumn();

$disetujui = (int)$pdo->query("
    SELECT COUNT(*) FROM peminjaman WHERE status = 'disetujui'
")->fetchColumn();

$dikembalikan = (int)$pdo->query("
    SELECT COUNT(*) FROM peminjaman WHERE status = 'dikembalikan'
")->fetchColumn();

// TOTAL BARANG DAN UNIT
$total_barang = (int)$pdo->query("
    SELECT COUNT(*) FROM barang
")->fetchColumn();

$total_unit = (int)$pdo->query("
    SELECT COUNT(*) FROM unit_barang
")->fetchColumn();

// PENGAJUAN TERBARU
$stmt = $pdo->query("
    SELECT
        p.id_peminjaman,
        p.tgl_pengajuan,
        p.tgl_pinjam,
        p.tgl_kembali_rencana,
        p.status,
        u.nama_lengkap,
        COUNT(DISTINCT d.id_detail) AS jumlah_barang,
        GROUP_CONCAT(
            DISTINCT b.nama_barang
            ORDER BY b.nama_barang
            SEPARATOR ', '
        ) AS daftar_barang
    FROM peminjaman p
    LEFT JOIN users u ON u.id_user = p.id_user
    LEFT JOIN detail_peminjaman d ON d.id_peminjaman = p.id_peminjaman
    LEFT JOIN unit_barang ub ON ub.id_unit = d.id_unit
    LEFT JOIN barang b ON b.id_barang = ub.id_barang
    GROUP BY
        p.id_peminjaman,
        p.tgl_pengajuan,
        p.tgl_pinjam,
        p.tgl_kembali_rencana,
        p.status,
        u.nama_lengkap
    ORDER BY p.tgl_pengajuan DESC
    LIMIT 7
");

$pengajuan = $stmt->fetchAll();

function tanggalPetugas($tanggal) {
    if (!$tanggal) return '-';
    $waktu = strtotime($tanggal);
    return $waktu ? date('d/m/Y', $waktu) : '-';
}

function labelStatusPetugas($status) {
    $daftar = [
        'menunggu' => 'Menunggu',
        'disetujui' => 'Disetujui',
        'ditolak' => 'Ditolak',
        'dikembalikan' => 'Dikembalikan'
    ];

    return $daftar[$status] ?? ucfirst($status);
}

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<style>
.petugas-dashboard {
    padding: 18px 20px;
    width: 100%;
    min-width: 0;
    box-sizing: border-box;
    color: #17243b;
}

.petugas-dashboard * {
    box-sizing: border-box;
}

.petugas-heading {
    margin-bottom: 18px;
}

.petugas-heading h1 {
    font-size: 22px;
    font-weight: 800;
    margin: 0;
}

.petugas-heading p {
    font-size: 11px;
    color: #8993a3;
    margin: 5px 0 0;
}

.petugas-welcome {
    background: linear-gradient(115deg, #17243b, #263c5d);
    border-radius: 11px;
    padding: 20px 22px;
    color: white;
    margin-bottom: 17px;
    position: relative;
    overflow: hidden;
}

.petugas-welcome:after {
    content: "";
    position: absolute;
    width: 150px;
    height: 150px;
    border: 1px solid rgba(255,255,255,.12);
    border-radius: 50%;
    right: 35px;
    top: -75px;
}

.petugas-welcome span {
    font-size: 10px;
    color: #d8c18d;
    letter-spacing: 1px;
    font-weight: 700;
}

.petugas-welcome h2 {
    font-size: 19px;
    margin: 8px 0 5px;
}

.petugas-welcome p {
    font-size: 11px;
    color: #d5dce7;
    margin: 0;
}

.petugas-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 11px;
    margin-bottom: 17px;
}

.petugas-stat {
    background: white;
    border: 1px solid #e9edf3;
    border-radius: 10px;
    padding: 14px;
    box-shadow: 0 3px 12px rgba(25,39,60,.035);
}

.petugas-stat span {
    font-size: 10px;
    color: #8490a1;
}

.petugas-stat strong {
    display: block;
    font-size: 22px;
    margin-top: 6px;
    color: #17243b;
}

.petugas-stat small {
    display: block;
    font-size: 9px;
    color: #a0a9b6;
    margin-top: 3px;
}

.petugas-panel {
    background: white;
    border: 1px solid #e9edf3;
    border-radius: 10px;
    padding: 16px;
    box-shadow: 0 3px 12px rgba(25,39,60,.035);
    margin-bottom: 15px;
}

.petugas-panel h3 {
    font-size: 14px;
    margin: 0 0 13px;
}

.petugas-table-wrap {
    width: 100%;
    overflow-x: auto;
}

.petugas-table {
    width: 100%;
    min-width: 700px;
    border-collapse: collapse;
}

.petugas-table th {
    padding: 10px;
    background: #f5f7fa;
    color: #68758a;
    font-size: 10px;
    text-align: left;
    white-space: nowrap;
}

.petugas-table td {
    padding: 10px;
    border-bottom: 1px solid #edf0f4;
    font-size: 10px;
    color: #354157;
    vertical-align: middle;
}

.petugas-status {
    display: inline-block;
    padding: 4px 8px;
    border-radius: 15px;
    font-size: 9px;
    font-weight: 700;
    white-space: nowrap;
}

.petugas-status.menunggu {
    background: #fff3d9;
    color: #946b19;
}

.petugas-status.disetujui {
    background: #e5efff;
    color: #315b9c;
}

.petugas-status.ditolak {
    background: #ffe8e8;
    color: #b53b3b;
}

.petugas-status.dikembalikan {
    background: #e5f6ed;
    color: #28734b;
}

.petugas-empty {
    text-align: center;
    color: #8993a3 !important;
    padding: 25px !important;
}

.petugas-link {
    display: inline-block;
    text-decoration: none;
    background: #17243b;
    color: white;
    padding: 7px 11px;
    border-radius: 6px;
    font-size: 10px;
    font-weight: 700;
}

.petugas-link:hover {
    background: #c69b45;
    color: white;
}

.petugas-shortcuts {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 11px;
}

.petugas-shortcut {
    display: block;
    text-decoration: none;
    padding: 14px;
    background: white;
    border: 1px solid #e9edf3;
    border-radius: 9px;
    color: #17243b;
}

.petugas-shortcut strong {
    display: block;
    font-size: 11px;
    margin-bottom: 5px;
}

.petugas-shortcut span {
    font-size: 10px;
    color: #8993a3;
}

@media(max-width: 850px) {
    .petugas-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media(max-width: 550px) {
    .petugas-dashboard {
        padding: 13px;
    }

    .petugas-shortcuts {
        grid-template-columns: 1fr;
    }
}
</style>

<div class="petugas-dashboard">

    <div class="petugas-heading">
        <h1>Dashboard Petugas</h1>
        <p>Ringkasan aktivitas dan pengelolaan peminjaman INVENTRA.</p>
    </div>

    <div class="petugas-welcome">
        <span>INVENTRA • PETUGAS</span>
        <h2>Selamat datang, <?= e($_SESSION['nama_lengkap'] ?? 'Petugas') ?>!</h2>
        <p>Kelola pengajuan, persetujuan, dan pengembalian barang dengan mudah.</p>
    </div>

    <div class="petugas-stats">
        <div class="petugas-stat">
            <span>Total Peminjaman</span>
            <strong><?= $total ?></strong>
            <small>Seluruh pengajuan</small>
        </div>

        <div class="petugas-stat">
            <span>Menunggu Persetujuan</span>
            <strong><?= $menunggu ?></strong>
            <small>Perlu diperiksa</small>
        </div>

        <div class="petugas-stat">
            <span>Disetujui</span>
            <strong><?= $disetujui ?></strong>
            <small>Peminjaman aktif</small>
        </div>

        <div class="petugas-stat">
            <span>Dikembalikan</span>
            <strong><?= $dikembalikan ?></strong>
            <small>Sudah selesai</small>
        </div>
    </div>

    <div class="petugas-panel">
        <h3>Pengajuan Peminjaman Terbaru</h3>

        <div class="petugas-table-wrap">
            <table class="petugas-table">
                <thead>
                    <tr>
                        <th>No.</th>
                        <th>Nama Peminjam</th>
                        <th>Barang</th>
                        <th>Jumlah</th>
                        <th>Tanggal Pengajuan</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>
                <?php if (empty($pengajuan)): ?>
                    <tr>
                        <td colspan="6" class="petugas-empty">
                            Belum ada pengajuan peminjaman.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($pengajuan as $i => $item): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td><?= e($item['nama_lengkap'] ?? '-') ?></td>
                            <td><?= e($item['daftar_barang'] ?: '-') ?></td>
                            <td><?= (int)$item['jumlah_barang'] ?></td>
                            <td><?= tanggalPetugas($item['tgl_pengajuan']) ?></td>
                            <td>
                                <span class="petugas-status <?= e($item['status']) ?>">
                                    <?= e(labelStatusPetugas($item['status'])) ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="petugas-panel">
        <h3>Menu Pengelolaan</h3>

        <div class="petugas-shortcuts">
            <a href="peminjaman.php" class="petugas-shortcut">
                <strong>Data Peminjaman</strong>
                <span>Lihat seluruh pengajuan peminjaman.</span>
            </a>

            <a href="barcode.php" class="petugas-shortcut">
                <strong>Barcode &amp; PDF</strong>
                <span>Cetak label barcode barang atau simpan sebagai PDF.</span>
            </a>

            <a href="persetujuan.php" class="petugas-shortcut">
                <strong>Persetujuan Peminjaman</strong>
                <span>Periksa dan proses pengajuan.</span>
            </a>

            <a href="pengembalian.php" class="petugas-shortcut">
                <strong>Pengembalian Barang</strong>
                <span>Kelola proses pengembalian barang.</span>
            </a>
        </div>
    </div>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
                        