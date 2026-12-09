
<?php
session_start();
require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['id_user']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: ../login.php');
    exit;
}

$page_title = 'Laporan Peminjaman';

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$tanggal_awal = $_GET['awal'] ?? date('Y-m-01');
$tanggal_akhir = $_GET['akhir'] ?? date('Y-m-d');
$filter_status = $_GET['status'] ?? '';

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal_awal)) {
    $tanggal_awal = date('Y-m-01');
}

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal_akhir)) {
    $tanggal_akhir = date('Y-m-d');
}

$status_valid = ['menunggu', 'disetujui', 'ditolak', 'dikembalikan'];

$sql = "
    SELECT
        p.id_peminjaman,
        p.id_user,
        p.tgl_pengajuan,
        p.tgl_pinjam,
        p.tgl_kembali_rencana,
        p.status,
        p.catatan,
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
    WHERE DATE(p.tgl_pengajuan) BETWEEN ? AND ?
";

$params = [$tanggal_awal, $tanggal_akhir];

if (in_array($filter_status, $status_valid, true)) {
    $sql .= " AND p.status = ?";
    $params[] = $filter_status;
}

$sql .= "
    GROUP BY
        p.id_peminjaman,
        p.id_user,
        p.tgl_pengajuan,
        p.tgl_pinjam,
        p.tgl_kembali_rencana,
        p.status,
        p.catatan,
        u.nama_lengkap
    ORDER BY p.tgl_pengajuan DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$laporan = $stmt->fetchAll();

// STATISTIK SESUAI PERIODE
$stat = $pdo->prepare("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN status = 'menunggu' THEN 1 ELSE 0 END) AS menunggu,
        SUM(CASE WHEN status = 'disetujui' THEN 1 ELSE 0 END) AS disetujui,
        SUM(CASE WHEN status = 'ditolak' THEN 1 ELSE 0 END) AS ditolak,
        SUM(CASE WHEN status = 'dikembalikan' THEN 1 ELSE 0 END) AS dikembalikan
    FROM peminjaman
    WHERE DATE(tgl_pengajuan) BETWEEN ? AND ?
");

$stat->execute([$tanggal_awal, $tanggal_akhir]);
$statistik = $stat->fetch();

function tanggalIndo($tanggal) {
    if (!$tanggal) return '-';

    $waktu = strtotime($tanggal);
    if (!$waktu) return '-';

    return date('d/m/Y', $waktu);
}

function statusLabel($status) {
    $label = [
        'menunggu' => 'Menunggu',
        'disetujui' => 'Disetujui',
        'ditolak' => 'Ditolak',
        'dikembalikan' => 'Dikembalikan'
    ];

    return $label[$status] ?? ucfirst($status);
}

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<main class="main-content">
<style>
.laporan-page {
    padding: 17px 20px;
    width: 100%;
    min-width: 0;
    box-sizing: border-box;
    color: #17243b;
}

.laporan-page * {
    box-sizing: border-box;
}

.laporan-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 17px;
}

.laporan-heading h1 {
    margin: 0;
    font-size: 21px;
    font-weight: 800;
}

.laporan-heading p {
    margin: 4px 0 0;
    color: #8993a3;
    font-size: 11px;
}

.btn-cetak {
    border: none;
    background: #c69b45;
    color: white;
    border-radius: 7px;
    padding: 9px 13px;
    font-size: 11px;
    font-weight: 700;
    cursor: pointer;
}

.laporan-stats {
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 10px;
    margin-bottom: 16px;
}

.laporan-stat {
    background: white;
    border: 1px solid #e9edf3;
    border-radius: 9px;
    padding: 12px;
    box-shadow: 0 3px 12px rgba(25,39,60,.035);
}

.laporan-stat span {
    display: block;
    font-size: 10px;
    color: #8490a1;
}

.laporan-stat strong {
    display: block;
    font-size: 20px;
    margin-top: 5px;
    color: #17243b;
}

.laporan-panel {
    background: white;
    border: 1px solid #e9edf3;
    border-radius: 10px;
    padding: 16px;
    box-shadow: 0 3px 12px rgba(25,39,60,.035);
    margin-bottom: 15px;
}

.laporan-panel h3 {
    font-size: 14px;
    margin: 0 0 13px;
}

.filter-laporan {
    display: flex;
    align-items: end;
    gap: 9px;
    flex-wrap: wrap;
}

.filter-laporan .field {
    display: flex;
    flex-direction: column;
    gap: 5px;
}

.filter-laporan label {
    font-size: 10px;
    color: #68758a;
    font-weight: 700;
}

.filter-laporan input,
.filter-laporan select {
    height: 34px;
    border: 1px solid #dce2eb;
    border-radius: 7px;
    padding: 0 9px;
    font-size: 11px;
    background: white;
    color: #354157;
}

.btn-filter {
    height: 34px;
    border: none;
    border-radius: 7px;
    background: #17243b;
    color: white;
    padding: 0 14px;
    font-size: 11px;
    cursor: pointer;
}

.tabel-laporan-wrap {
    width: 100%;
    overflow-x: auto;
}

.tabel-laporan {
    width: 100%;
    min-width: 850px;
    border-collapse: collapse;
}

.tabel-laporan th {
    background: #f5f7fa;
    color: #68758a;
    text-align: left;
    font-size: 10px;
    padding: 11px 10px;
    white-space: nowrap;
}

.tabel-laporan td {
    border-bottom: 1px solid #edf0f4;
    padding: 10px;
    font-size: 10px;
    color: #354157;
    vertical-align: middle;
}

.status-label {
    display: inline-block;
    border-radius: 15px;
    padding: 4px 8px;
    font-size: 9px;
    font-weight: 700;
    white-space: nowrap;
}

.status-menunggu {
    background: #fff3d9;
    color: #946b19;
}

.status-disetujui {
    background: #e5efff;
    color: #315b9c;
}

.status-ditolak {
    background: #ffe8e8;
    color: #b53b3b;
}

.status-dikembalikan {
    background: #e5f6ed;
    color: #28734b;
}

.laporan-kosong {
    text-align: center;
    padding: 25px !important;
    color: #8993a3 !important;
}

.info-periode {
    font-size: 10px;
    color: #8993a3;
    margin-top: 12px;
}

@media(max-width: 950px) {
    .laporan-stats {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
}

@media(max-width: 600px) {
    .laporan-page {
        padding: 13px;
    }

    .laporan-heading {
        align-items: flex-start;
        flex-direction: column;
    }

    .laporan-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .filter-laporan .field,
    .filter-laporan input,
    .filter-laporan select,
    .btn-filter {
        width: 100%;
    }
}

/* CETAK */
@media print {
    body {
        background: white !important;
    }

    .sidebar,
    .app-sidebar,
    .topbar,
    .navbar,
    .filter-laporan,
    .btn-cetak,
    .no-print {
        display: none !important;
    }

    .app-layout,
    .main-content,
    .content,
    .laporan-page {
        width: 100% !important;
        margin: 0 !important;
        padding: 0 !important;
        display: block !important;
    }

    .laporan-panel,
    .laporan-stat {
        box-shadow: none !important;
        border: 1px solid #ddd !important;
    }

    .tabel-laporan {
        min-width: 0;
    }

    .tabel-laporan th,
    .tabel-laporan td {
        font-size: 9px;
        padding: 6px;
    }

    .laporan-stats {
        grid-template-columns: repeat(5, 1fr);
    }
}
</style>

<div class="laporan-page">

    <div class="laporan-heading">
        <div>
            <h1>Laporan Peminjaman</h1>
            <p>Rekap dan pantau seluruh aktivitas peminjaman barang.</p>
        </div>

        <button type="button" class="btn-cetak" onclick="window.print()">
            Cetak Laporan
        </button>
    </div>

    <div class="laporan-stats">
        <div class="laporan-stat">
            <span>Total Peminjaman</span>
            <strong><?= (int)($statistik['total'] ?? 0) ?></strong>
        </div>

        <div class="laporan-stat">
            <span>Menunggu</span>
            <strong><?= (int)($statistik['menunggu'] ?? 0) ?></strong>
        </div>

        <div class="laporan-stat">
            <span>Disetujui</span>
            <strong><?= (int)($statistik['disetujui'] ?? 0) ?></strong>
        </div>

        <div class="laporan-stat">
            <span>Ditolak</span>
            <strong><?= (int)($statistik['ditolak'] ?? 0) ?></strong>
        </div>

        <div class="laporan-stat">
            <span>Dikembalikan</span>
            <strong><?= (int)($statistik['dikembalikan'] ?? 0) ?></strong>
        </div>
    </div>

    <div class="laporan-panel">
        <h3>Filter Laporan</h3>

        <form method="GET" class="filter-laporan">
            <div class="field">
                <label>Tanggal Awal</label>
                <input type="date" name="awal" value="<?= e($tanggal_awal) ?>">
            </div>

            <div class="field">
                <label>Tanggal Akhir</label>
                <input type="date" name="akhir" value="<?= e($tanggal_akhir) ?>">
            </div>

            <div class="field">
                <label>Status</label>
                <select name="status">
                    <option value="">Semua Status</option>
                    <option value="menunggu" <?= $filter_status === 'menunggu' ? 'selected' : '' ?>>Menunggu</option>
                    <option value="disetujui" <?= $filter_status === 'disetujui' ? 'selected' : '' ?>>Disetujui</option>
                    <option value="ditolak" <?= $filter_status === 'ditolak' ? 'selected' : '' ?>>Ditolak</option>
                    <option value="dikembalikan" <?= $filter_status === 'dikembalikan' ? 'selected' : '' ?>>Dikembalikan</option>
                </select>
            </div>

            <button type="submit" class="btn-filter">Tampilkan</button>
        </form>

        <div class="info-periode">
            Periode laporan:
            <?= tanggalIndo($tanggal_awal) ?> sampai <?= tanggalIndo($tanggal_akhir) ?>
        </div>
    </div>

    <div class="laporan-panel">
        <h3>Detail Data Peminjaman</h3>

        <div class="tabel-laporan-wrap">
            <table class="tabel-laporan">
                <thead>
                    <tr>
                        <th>No.</th>
                        <th>Peminjam</th>
                        <th>Nama Barang</th>
                        <th>Jumlah</th>
                        <th>Tgl Pengajuan</th>
                        <th>Tgl Pinjam</th>
                        <th>Rencana Kembali</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>
                <?php if (empty($laporan)): ?>
                    <tr>
                        <td colspan="8" class="laporan-kosong">
                            Tidak ada data peminjaman pada periode ini.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($laporan as $i => $item): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td><?= e($item['nama_lengkap'] ?? '-') ?></td>
                            <td><?= e($item['daftar_barang'] ?: '-') ?></td>
                            <td><?= (int)$item['jumlah_barang'] ?></td>
                            <td><?= tanggalIndo($item['tgl_pengajuan']) ?></td>
                            <td><?= tanggalIndo($item['tgl_pinjam']) ?></td>
                            <td><?= tanggalIndo($item['tgl_kembali_rencana']) ?></td>
                            <td>
                                <span class="status-label status-<?= e($item['status']) ?>">
                                    <?= e(statusLabel($item['status'])) ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="info-periode">
            Total data ditampilkan: <?= count($laporan) ?> peminjaman.
        </div>
    </div>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
