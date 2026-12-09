
<?php
session_start();
require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['id_user']) || ($_SESSION['role'] ?? '') !== 'petugas') {
    header('Location: ../login.php');
    exit;
}

$page_title = 'Data Peminjaman';

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$cari = trim($_GET['cari'] ?? '');
$status = $_GET['status'] ?? '';

$status_valid = ['menunggu', 'disetujui', 'ditolak', 'dikembalikan'];

$sql = "
    SELECT
        p.id_peminjaman,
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
    WHERE 1=1
";

$params = [];

if ($cari !== '') {
    $sql .= " AND (
        u.nama_lengkap LIKE ?
        OR b.nama_barang LIKE ?
        OR CAST(p.id_peminjaman AS CHAR) LIKE ?
    )";

    $params[] = "%$cari%";
    $params[] = "%$cari%";
    $params[] = "%$cari%";
}

if (in_array($status, $status_valid, true)) {
    $sql .= " AND p.status = ?";
    $params[] = $status;
}

$sql .= "
    GROUP BY
        p.id_peminjaman,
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
$data_peminjaman = $stmt->fetchAll();

$jumlah_menunggu = (int)$pdo->query("
    SELECT COUNT(*) FROM peminjaman WHERE status='menunggu'
")->fetchColumn();

$jumlah_disetujui = (int)$pdo->query("
    SELECT COUNT(*) FROM peminjaman WHERE status='disetujui'
")->fetchColumn();

$jumlah_ditolak = (int)$pdo->query("
    SELECT COUNT(*) FROM peminjaman WHERE status='ditolak'
")->fetchColumn();

$jumlah_dikembalikan = (int)$pdo->query("
    SELECT COUNT(*) FROM peminjaman WHERE status='dikembalikan'
")->fetchColumn();

function tanggalPeminjaman($tanggal) {
    if (!$tanggal) return '-';

    $waktu = strtotime($tanggal);
    return $waktu ? date('d/m/Y', $waktu) : '-';
}

function namaStatus($status) {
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
.peminjaman-page {
    width: 100%;
    min-width: 0;
    padding: 17px 20px;
    box-sizing: border-box;
    color: #17243b;
}

.peminjaman-page * {
    box-sizing: border-box;
}

.peminjaman-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 17px;
}

.peminjaman-heading h1 {
    font-size: 21px;
    margin: 0;
    font-weight: 800;
}

.peminjaman-heading p {
    color: #8993a3;
    font-size: 11px;
    margin: 5px 0 0;
}

.peminjaman-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 11px;
    margin-bottom: 16px;
}

.peminjaman-stat {
    background: white;
    border: 1px solid #e9edf3;
    border-radius: 10px;
    padding: 13px 15px;
    box-shadow: 0 3px 12px rgba(25,39,60,.035);
}

.peminjaman-stat span {
    font-size: 10px;
    color: #8490a1;
}

.peminjaman-stat strong {
    display: block;
    font-size: 21px;
    margin-top: 5px;
    color: #17243b;
}

.peminjaman-panel {
    background: white;
    border: 1px solid #e9edf3;
    border-radius: 10px;
    padding: 16px;
    box-shadow: 0 3px 12px rgba(25,39,60,.035);
}

.peminjaman-panel h3 {
    font-size: 14px;
    margin: 0 0 13px;
}

.filter-peminjaman {
    display: flex;
    gap: 8px;
    margin-bottom: 14px;
}

.filter-peminjaman input,
.filter-peminjaman select {
    height: 34px;
    border: 1px solid #dce2eb;
    border-radius: 7px;
    padding: 0 10px;
    font-size: 11px;
    background: white;
}

.filter-peminjaman input {
    flex: 1;
    min-width: 100px;
}

.filter-peminjaman select {
    width: 145px;
}

.filter-peminjaman button {
    height: 34px;
    padding: 0 14px;
    border: none;
    border-radius: 7px;
    background: #17243b;
    color: white;
    font-size: 11px;
    cursor: pointer;
}

.tabel-peminjaman-wrap {
    width: 100%;
    overflow-x: auto;
}

.tabel-peminjaman {
    width: 100%;
    min-width: 850px;
    border-collapse: collapse;
}

.tabel-peminjaman th {
    padding: 10px;
    background: #f5f7fa;
    color: #68758a;
    font-size: 10px;
    text-align: left;
    white-space: nowrap;
}

.tabel-peminjaman td {
    padding: 10px;
    border-bottom: 1px solid #edf0f4;
    font-size: 10px;
    color: #354157;
    vertical-align: middle;
}

.status-peminjaman {
    display: inline-block;
    padding: 4px 8px;
    border-radius: 15px;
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

.tabel-kosong {
    text-align: center;
    color: #8993a3 !important;
    padding: 25px !important;
}

.catatan-peminjaman {
    max-width: 180px;
    white-space: normal;
    color: #8993a3 !important;
}

@media(max-width: 750px) {
    .peminjaman-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media(max-width: 550px) {
    .peminjaman-page {
        padding: 13px;
    }

    .filter-peminjaman {
        flex-direction: column;
    }

    .filter-peminjaman input,
    .filter-peminjaman select,
    .filter-peminjaman button {
        width: 100%;
    }
}
</style>

<div class="peminjaman-page">

    <div class="peminjaman-heading">
        <div>
            <h1>Data Peminjaman</h1>
            <p>Kelola dan pantau seluruh pengajuan peminjaman barang.</p>
        </div>
    </div>

    <div class="peminjaman-stats">
        <div class="peminjaman-stat">
            <span>Menunggu</span>
            <strong><?= $jumlah_menunggu ?></strong>
        </div>

        <div class="peminjaman-stat">
            <span>Disetujui</span>
            <strong><?= $jumlah_disetujui ?></strong>
        </div>

        <div class="peminjaman-stat">
            <span>Ditolak</span>
            <strong><?= $jumlah_ditolak ?></strong>
        </div>

        <div class="peminjaman-stat">
            <span>Dikembalikan</span>
            <strong><?= $jumlah_dikembalikan ?></strong>
        </div>
    </div>

    <div class="peminjaman-panel">
        <h3>Daftar Pengajuan Peminjaman</h3>

        <form method="GET" class="filter-peminjaman">
            <input
                type="text"
                name="cari"
                placeholder="Cari peminjam, barang, atau ID..."
                value="<?= e($cari) ?>"
            >

            <select name="status">
                <option value="">Semua Status</option>
                <option value="menunggu" <?= $status === 'menunggu' ? 'selected' : '' ?>>Menunggu</option>
                <option value="disetujui" <?= $status === 'disetujui' ? 'selected' : '' ?>>Disetujui</option>
                <option value="ditolak" <?= $status === 'ditolak' ? 'selected' : '' ?>>Ditolak</option>
                <option value="dikembalikan" <?= $status === 'dikembalikan' ? 'selected' : '' ?>>Dikembalikan</option>
            </select>

            <button type="submit">Cari</button>
        </form>

        <div class="tabel-peminjaman-wrap">
            <table class="tabel-peminjaman">
                <thead>
                    <tr>
                        <th>No.</th>
                        <th>ID</th>
                        <th>Nama Peminjam</th>
                        <th>Nama Barang</th>
                        <th>Jumlah</th>
                        <th>Tanggal Pengajuan</th>
                        <th>Tanggal Pinjam</th>
                        <th>Rencana Kembali</th>
                        <th>Status</th>
                        <th>Struk</th>
                    </tr>
                </thead>

                <tbody>
                <?php if (empty($data_peminjaman)): ?>
                    <tr>
                        <td colspan="10" class="tabel-kosong">
                            Belum ada data peminjaman.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($data_peminjaman as $i => $item): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td>#<?= (int)$item['id_peminjaman'] ?></td>
                            <td><strong><?= e($item['nama_lengkap'] ?? '-') ?></strong></td>
                            <td><?= e($item['daftar_barang'] ?: '-') ?></td>
                            <td><?= (int)$item['jumlah_barang'] ?></td>
                            <td><?= tanggalPeminjaman($item['tgl_pengajuan']) ?></td>
                            <td><?= tanggalPeminjaman($item['tgl_pinjam']) ?></td>
                            <td><?= tanggalPeminjaman($item['tgl_kembali_rencana']) ?></td>
                            <td>
                                <span class="status-peminjaman status-<?= e($item['status']) ?>">
                                    <?= e(namaStatus($item['status'])) ?>
                                </span>
                            </td>
                            <td>
                                <?php if (in_array($item['status'], ['disetujui', 'dikembalikan'], true)): ?>
                                    <a class="receipt-action" href="../struk_peminjaman.php?id=<?= (int)$item['id_peminjaman'] ?>&amp;jenis=<?= $item['status'] === 'dikembalikan' ? 'kembali' : 'pinjam' ?>">
                                        Cetak
                                    </a>
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
