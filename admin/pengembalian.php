
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['id_user']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: ../login.php');
    exit;
}

$page_title = 'Pengembalian Barang';
$pesan = '';
$jenisPesan = 'error';

/* PROSES PENGEMBALIAN */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['proses_pengembalian'])) {
    $id = (int)($_POST['id_peminjaman'] ?? 0);
    $kondisi = $_POST['kondisi'] ?? '';
    $catatan = trim($_POST['catatan'] ?? '');

    $kondisiValid = ['baik', 'rusak_ringan', 'rusak_berat'];

    if ($id <= 0 || !in_array($kondisi, $kondisiValid, true)) {
        $pesan = 'Data pengembalian tidak valid.';
    } else {
        try {
            $pdo->beginTransaction();

            $cek = $pdo->prepare("
                SELECT id_peminjaman, status, tgl_kembali_rencana
                FROM peminjaman
                WHERE id_peminjaman = ?
                FOR UPDATE
            ");
            $cek->execute([$id]);
            $pinjaman = $cek->fetch();

            if (!$pinjaman || $pinjaman['status'] !== 'disetujui') {
                throw new Exception('Peminjaman tidak ditemukan atau belum disetujui.');
            }

            $detail = $pdo->prepare("
                SELECT dp.id_detail, ub.id_unit, ub.id_barang
                FROM detail_peminjaman dp
                JOIN unit_barang ub ON ub.id_unit = dp.id_unit
                WHERE dp.id_peminjaman = ?
                FOR UPDATE
            ");
            $detail->execute([$id]);
            $units = $detail->fetchAll();

            if (!$units) {
                throw new Exception('Detail unit barang tidak ditemukan.');
            }

            foreach ($units as $unit) {
                if ($kondisi === 'baik') {
                    $statusUnit = 'tersedia';
                } else {
                    $statusUnit = 'perbaikan';
                }

                $updateUnit = $pdo->prepare("
                    UPDATE unit_barang
                    SET status = ?
                    WHERE id_unit = ?
                ");
                $updateUnit->execute([$statusUnit, $unit['id_unit']]);

                $updateBarang = $pdo->prepare("
                    UPDATE barang
                    SET kondisi = ?
                    WHERE id_barang = ?
                ");

                $labelKondisi = [
                    'baik' => 'baik',
                    'rusak_ringan' => 'rusak ringan',
                    'rusak_berat' => 'rusak berat'
                ][$kondisi];

                $updateBarang->execute([$labelKondisi, $unit['id_barang']]);
            }

            $kondisiKembali = [
                'baik' => 'baik',
                'rusak_ringan' => 'rusak ringan',
                'rusak_berat' => 'rusak berat'
            ][$kondisi];
            $hariTerlambat = max(
                0,
                (int)((strtotime(date('Y-m-d')) - strtotime($pinjaman['tgl_kembali_rencana'])) / 86400)
            );
            $simpanPengembalian = $pdo->prepare("
                INSERT INTO pengembalian
                    (id_detail, id_petugas, tgl_kembali, kondisi_kembali, hari_terlambat, denda, catatan)
                VALUES (?, ?, CURRENT_DATE, ?, ?, 0, ?)
            ");
            foreach ($units as $unit) {
                $simpanPengembalian->execute([
                    $unit['id_detail'],
                    $_SESSION['id_user'],
                    $kondisiKembali,
                    $hariTerlambat,
                    $catatan !== '' ? $catatan : null
                ]);
            }

            $updatePinjaman = $pdo->prepare("
                UPDATE peminjaman
                SET status = 'dikembalikan'
                WHERE id_peminjaman = ?
            ");
            $updatePinjaman->execute([$id]);

            $pdo->commit();

            header('Location: pengembalian.php?status=berhasil&struk=' . $id);
            exit;

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $pesan = $e instanceof PDOException
                ? 'Terjadi kesalahan database saat menyimpan pengembalian.'
                : $e->getMessage();
        }
    }
}

if (isset($_GET['status']) && $_GET['status'] === 'berhasil') {
    $pesan = 'Pengembalian berhasil dicatat.';
    $jenisPesan = 'success';
}

/* DATA PEMINJAMAN YANG BELUM DIKEMBALIKAN */
$cari = trim($_GET['cari'] ?? '');

$sql = "
    SELECT
        p.id_peminjaman,
        p.tgl_pinjam,
        p.tgl_kembali_rencana,
        p.status,
        p.catatan,
        u.nama_lengkap,
        COUNT(dp.id_detail) AS jumlah_unit,
        GROUP_CONCAT(
            DISTINCT b.nama_barang
            ORDER BY b.nama_barang
            SEPARATOR ', '
        ) AS daftar_barang
    FROM peminjaman p
    LEFT JOIN users u ON u.id_user = p.id_user
    LEFT JOIN detail_peminjaman dp ON dp.id_peminjaman = p.id_peminjaman
    LEFT JOIN unit_barang ub ON ub.id_unit = dp.id_unit
    LEFT JOIN barang b ON b.id_barang = ub.id_barang
    WHERE p.status = 'disetujui'
";

$params = [];

if ($cari !== '') {
    $sql .= " AND (
        u.nama_lengkap LIKE ?
        OR CAST(p.id_peminjaman AS CHAR) LIKE ?
        OR b.nama_barang LIKE ?
    )";

    $params = ["%$cari%", "%$cari%", "%$cari%"];
}

$sql .= "
    GROUP BY
        p.id_peminjaman,
        p.tgl_pinjam,
        p.tgl_kembali_rencana,
        p.status,
        p.catatan,
        u.nama_lengkap
    ORDER BY p.tgl_kembali_rencana ASC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$data = $stmt->fetchAll();

/* STATISTIK */
$totalAktif = (int)$pdo->query("
    SELECT COUNT(*) FROM peminjaman WHERE status = 'disetujui'
")->fetchColumn();

$totalSelesai = (int)$pdo->query("
    SELECT COUNT(*) FROM peminjaman WHERE status = 'dikembalikan'
")->fetchColumn();

$totalMenunggu = (int)$pdo->query("
    SELECT COUNT(*) FROM peminjaman WHERE status = 'menunggu'
")->fetchColumn();

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<main class="main-content">
    <div class="topbar">
        <div>
            <div class="page-eyebrow">MANAJEMEN INVENTARIS</div>
            <h1>Pengembalian Barang</h1>
            <p>Catat pengembalian dan kondisi barang inventaris laboratorium.</p>
        </div>

        <div class="topbar-user">
            <div class="user-avatar">
                <?= strtoupper(substr($_SESSION['nama_lengkap'] ?? 'A', 0, 1)) ?>
            </div>
            <div>
                <strong><?= htmlspecialchars($_SESSION['nama_lengkap'] ?? 'Administrator') ?></strong>
                <small>Administrator</small>
            </div>
        </div>
    </div>

    <section class="content-area">

        <?php if ($pesan): ?>
            <div class="alert <?= $jenisPesan === 'success' ? 'alert-success' : 'alert-danger' ?>">
                <?= htmlspecialchars($pesan) ?>
            </div>
            <?php if ($jenisPesan === 'success' && !empty($_GET['struk'])): ?>
                <a class="receipt-action" href="../struk_peminjaman.php?id=<?= (int)$_GET['struk'] ?>&amp;jenis=kembali">
                    Cetak struk pengembalian
                </a>
            <?php endif; ?>
        <?php endif; ?>

        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon">◷</div>
                <div>
                    <span>Sedang Dipinjam</span>
                    <h2><?= $totalAktif ?></h2>
                    <small>Belum dikembalikan</small>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon">✓</div>
                <div>
                    <span>Sudah Kembali</span>
                    <h2><?= $totalSelesai ?></h2>
                    <small>Pengembalian selesai</small>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon">▤</div>
                <div>
                    <span>Pengajuan Menunggu</span>
                    <h2><?= $totalMenunggu ?></h2>
                    <small>Belum disetujui</small>
                </div>
            </div>
        </div>

        <div class="panel">
            <div class="panel-header">
                <div>
                    <span class="section-label">TRANSAKSI AKTIF</span>
                    <h3>Daftar Barang yang Dipinjam</h3>
                </div>
                <span class="record-count"><?= count($data) ?> Data</span>
            </div>

            <form method="GET" class="search-form">
                <input
                    type="text"
                    name="cari"
                    placeholder="Cari nama peminjam, barang, atau ID..."
                    value="<?= htmlspecialchars($cari) ?>"
                >
                <button type="submit" class="btn-search">Cari</button>
                <a href="pengembalian.php" class="btn-reset">Reset</a>
            </form>

            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>ID Peminjaman</th>
                            <th>Nama Peminjam</th>
                            <th>Barang</th>
                            <th>Tanggal Pinjam</th>
                            <th>Rencana Kembali</th>
                            <th>Jumlah Unit</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>

                    <tbody>
                    <?php if ($data): ?>
                        <?php foreach ($data as $item): ?>
                            <?php
                            $terlambat = !empty($item['tgl_kembali_rencana'])
                                && strtotime($item['tgl_kembali_rencana']) < strtotime(date('Y-m-d'));
                            ?>
                            <tr>
                                <td><strong>#<?= (int)$item['id_peminjaman'] ?></strong></td>

                                <td>
                                    <strong><?= htmlspecialchars($item['nama_lengkap'] ?? 'Pengguna') ?></strong>
                                </td>

                                <td class="barang-cell">
                                    <?= htmlspecialchars($item['daftar_barang'] ?? '-') ?>
                                </td>

                                <td>
                                    <?= !empty($item['tgl_pinjam'])
                                        ? date('d/m/Y', strtotime($item['tgl_pinjam']))
                                        : '-' ?>
                                </td>

                                <td>
                                    <?= !empty($item['tgl_kembali_rencana'])
                                        ? date('d/m/Y', strtotime($item['tgl_kembali_rencana']))
                                        : '-' ?>

                                    <?php if ($terlambat): ?>
                                        <span class="late-badge">Terlambat</span>
                                    <?php endif; ?>
                                </td>

                                <td><?= (int)$item['jumlah_unit'] ?> Unit</td>

                                <td>
                                    <button
                                        type="button"
                                        class="btn-return"
                                        onclick="bukaPengembalian(<?= (int)$item['id_peminjaman'] ?>)"
                                    >
                                        Proses Kembali
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" class="empty-state">
                                Tidak ada barang yang sedang dipinjam.
                            </td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>
</main>

<!-- MODAL PENGEMBALIAN -->
<div class="modal-overlay" id="modalPengembalian">
    <div class="modal-box">
        <div class="panel-header">
            <div>
                <span class="section-label">FORMULIR TRANSAKSI</span>
                <h3>Proses Pengembalian</h3>
            </div>
            <button type="button" class="modal-close" onclick="tutupPengembalian()">×</button>
        </div>

        <form method="POST" onsubmit="return confirm('Simpan data pengembalian ini?')">
            <input type="hidden" name="id_peminjaman" id="id_peminjaman">

            <div class="form-group">
                <label>Kondisi Barang Saat Dikembalikan</label>
                <select name="kondisi" required>
                    <option value="">-- Pilih Kondisi --</option>
                    <option value="baik">Baik</option>
                    <option value="rusak_ringan">Rusak Ringan</option>
                    <option value="rusak_berat">Rusak Berat</option>
                </select>
            </div>

            <div class="form-group">
                <label>Catatan Pengembalian</label>
                <textarea name="catatan" rows="3" maxlength="255" placeholder="Catatan tambahan (opsional)"></textarea>
            </div>

            <div class="return-warning">
                Pastikan kondisi barang sudah diperiksa sebelum menyimpan pengembalian.
            </div>

            <div class="modal-actions">
                <button type="button" class="btn-reset" onclick="tutupPengembalian()">Batal</button>
                <button type="submit" name="proses_pengembalian" class="btn-primary">
                    Simpan Pengembalian
                </button>
            </div>
        </form>
    </div>
</div>

<style>
.panel {
    background: #fff;
    border: 1px solid #e8eaf0;
    border-radius: 16px;
    padding: 23px;
    box-shadow: 0 5px 20px rgba(20,30,55,.04);
}

.panel-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-bottom: 22px;
}

.panel-header h3 {
    margin: 5px 0 0;
    color: #17233d;
    font-size: 18px;
}

.section-label {
    color: #b18b43;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.5px;
}

.record-count {
    padding: 7px 11px;
    border-radius: 20px;
    background: #f5f1e8;
    color: #947332;
    font-size: 11px;
    font-weight: 700;
}

.search-form {
    display: flex;
    flex-wrap: wrap;
    gap: 9px;
    margin-bottom: 18px;
}

.search-form input {
    flex: 1;
    min-width: 180px;
    border: 1px solid #dfe3eb;
    border-radius: 8px;
    padding: 11px 13px;
    outline: none;
    font-size: 12px;
}

.btn-search, .btn-return, .btn-primary {
    border: 0;
    border-radius: 8px;
    background: #172744;
    color: white;
    padding: 10px 15px;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
}

.btn-return {
    background: #b18b43;
}

.btn-return:hover {
    background: #967234;
}

.btn-reset {
    display: inline-flex;
    align-items: center;
    border: 1px solid #dfe3eb;
    border-radius: 8px;
    background: white;
    color: #47536a;
    padding: 9px 13px;
    font-size: 12px;
    font-weight: 700;
    text-decoration: none;
}

.table-responsive {
    overflow-x: auto;
}

.data-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 1000px;
}

.data-table th {
    padding: 13px 12px;
    text-align: left;
    color: #7b8495;
    background: #f7f8fa;
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: .5px;
}

.data-table td {
    padding: 15px 12px;
    border-bottom: 1px solid #edf0f4;
    color: #46516a;
    font-size: 12px;
    vertical-align: middle;
}

.barang-cell {
    max-width: 230px;
    line-height: 1.6;
}

.late-badge {
    display: block;
    width: max-content;
    margin-top: 5px;
    padding: 4px 7px;
    border-radius: 5px;
    background: #fff0ef;
    color: #bd4a45;
    font-size: 10px;
    font-weight: 800;
}

.empty-state {
    text-align: center;
    padding: 35px !important;
    color: #929aaa !important;
}

.alert {
    padding: 13px 16px;
    border-radius: 9px;
    margin-bottom: 18px;
    font-size: 13px;
}

.alert-success {
    background: #eaf7ef;
    color: #267446;
}

.alert-danger {
    background: #fff0ef;
    color: #b74440;
}

.modal-overlay {
    display: none;
    position: fixed;
    inset: 0;
    z-index: 9999;
    background: rgba(12,22,40,.58);
    align-items: center;
    justify-content: center;
    padding: 20px;
}

.modal-overlay.active {
    display: flex;
}

.modal-box {
    width: 100%;
    max-width: 460px;
    background: white;
    border-radius: 16px;
    padding: 25px;
    box-shadow: 0 20px 60px rgba(0,0,0,.2);
}

.modal-close {
    border: 0;
    background: transparent;
    font-size: 25px;
    cursor: pointer;
    color: #69758a;
}

.form-group {
    margin-bottom: 17px;
}

.form-group label {
    display: block;
    margin-bottom: 8px;
    color: #34415b;
    font-size: 12px;
    font-weight: 700;
}

.form-group select,
.form-group textarea {
    box-sizing: border-box;
    width: 100%;
    border: 1px solid #dfe3eb;
    border-radius: 9px;
    padding: 12px;
    font-size: 12px;
    outline: none;
    background: white;
}

.return-warning {
    padding: 12px;
    border-radius: 8px;
    background: #faf6eb;
    color: #8a6d35;
    font-size: 11px;
    line-height: 1.6;
}

.modal-actions {
    display: flex;
    gap: 10px;
    margin-top: 20px;
}

.modal-actions .btn-primary {
    flex: 1;
}

@media(max-width: 650px) {
    .panel {
        padding: 15px;
    }
}
</style>

<script>
function bukaPengembalian(id) {
    document.getElementById('id_peminjaman').value = id;
    document.getElementById('modalPengembalian').classList.add('active');
}

function tutupPengembalian() {
    document.getElementById('modalPengembalian').classList.remove('active');
}

document.getElementById('modalPengembalian').addEventListener('click', function(e) {
    if (e.target === this) {
        tutupPengembalian();
    }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
