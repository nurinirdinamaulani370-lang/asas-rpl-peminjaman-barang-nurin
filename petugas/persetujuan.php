
<?php
session_start();
require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['id_user']) || ($_SESSION['role'] ?? '') !== 'petugas') {
    header('Location: ../login.php');
    exit;
}

$page_title = 'Persetujuan Peminjaman';

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$pesan = '';
$jenis_pesan = 'success';
$receiptId = 0;

// PROSES PERSETUJUAN
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)($_POST['id_peminjaman'] ?? 0);
    $aksi = $_POST['aksi'] ?? '';

    if ($id <= 0 || !in_array($aksi, ['disetujui', 'ditolak'], true)) {
        $pesan = 'Data pengajuan tidak valid.';
        $jenis_pesan = 'error';
    } else {
        try {
            $pdo->beginTransaction();

            // Kunci data peminjaman agar tidak diproses bersamaan.
            $stmt = $pdo->prepare("
                SELECT id_peminjaman, status
                FROM peminjaman
                WHERE id_peminjaman = ?
                FOR UPDATE
            ");
            $stmt->execute([$id]);
            $peminjaman = $stmt->fetch();

            if (!$peminjaman) {
                throw new Exception('Data peminjaman tidak ditemukan.');
            }

            if ($peminjaman['status'] !== 'menunggu') {
                throw new Exception('Pengajuan ini sudah pernah diproses.');
            }

            // Ambil unit yang diajukan.
            $stmtUnit = $pdo->prepare("
                SELECT ub.id_unit, ub.status
                FROM detail_peminjaman d
                INNER JOIN unit_barang ub ON ub.id_unit = d.id_unit
                WHERE d.id_peminjaman = ?
                FOR UPDATE
            ");
            $stmtUnit->execute([$id]);
            $units = $stmtUnit->fetchAll();

            if (empty($units)) {
                throw new Exception('Detail unit barang pada pengajuan ini tidak ditemukan.');
            }

            if ($aksi === 'disetujui') {
                foreach ($units as $unit) {
                    if ($unit['status'] !== 'tersedia') {
                        throw new Exception('Ada unit barang yang sudah tidak tersedia. Pengajuan tidak dapat disetujui.');
                    }
                }

                $updateUnit = $pdo->prepare("
                    UPDATE unit_barang
                    SET status = 'dipinjam'
                    WHERE id_unit = ? AND status = 'tersedia'
                ");

                foreach ($units as $unit) {
                    $updateUnit->execute([$unit['id_unit']]);

                    if ($updateUnit->rowCount() !== 1) {
                        throw new Exception('Gagal memperbarui status salah satu unit barang.');
                    }
                }
            }

            // Perbarui status pengajuan.
            $update = $pdo->prepare("
                UPDATE peminjaman
                SET status = ?, id_petugas = ?
                WHERE id_peminjaman = ? AND status = 'menunggu'
            ");

            $update->execute([
                $aksi,
                $_SESSION['id_user'],
                $id
            ]);

            if ($update->rowCount() !== 1) {
                throw new Exception('Status pengajuan gagal diperbarui.');
            }

            $pdo->commit();

            $pesan = $aksi === 'disetujui'
                ? 'Pengajuan berhasil disetujui dan unit barang ditandai sedang dipinjam.'
                : 'Pengajuan berhasil ditolak.';
            if ($aksi === 'disetujui') {
                $receiptId = $id;
            }

        } catch (Exception $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $pesan = $ex->getMessage();
            $jenis_pesan = 'error';

        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $pesan = 'Terjadi kesalahan database saat memproses pengajuan.';
            $jenis_pesan = 'error';
        }
    }
}

// AMBIL PENGAJUAN YANG MENUNGGU
$stmt = $pdo->query("
    SELECT
        p.id_peminjaman,
        p.tgl_pengajuan,
        p.tgl_pinjam,
        p.tgl_kembali_rencana,
        p.catatan,
        u.nama_lengkap,
        COUNT(DISTINCT d.id_detail) AS jumlah_barang,
        GROUP_CONCAT(
            DISTINCT b.nama_barang
            ORDER BY b.nama_barang
            SEPARATOR ', '
        ) AS daftar_barang,
        GROUP_CONCAT(
            DISTINCT ub.kode_unit
            ORDER BY ub.kode_unit
            SEPARATOR ', '
        ) AS daftar_unit
    FROM peminjaman p
    LEFT JOIN users u ON u.id_user = p.id_user
    LEFT JOIN detail_peminjaman d ON d.id_peminjaman = p.id_peminjaman
    LEFT JOIN unit_barang ub ON ub.id_unit = d.id_unit
    LEFT JOIN barang b ON b.id_barang = ub.id_barang
    WHERE p.status = 'menunggu'
    GROUP BY
        p.id_peminjaman,
        p.tgl_pengajuan,
        p.tgl_pinjam,
        p.tgl_kembali_rencana,
        p.catatan,
        u.nama_lengkap
    ORDER BY p.tgl_pengajuan ASC
");

$pengajuan = $stmt->fetchAll();

$total_menunggu = count($pengajuan);

function tanggalPersetujuan($tanggal) {
    if (!$tanggal) return '-';

    $waktu = strtotime($tanggal);
    return $waktu ? date('d/m/Y', $waktu) : '-';
}

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<style>
.persetujuan-page {
    width: 100%;
    min-width: 0;
    padding: 17px 20px;
    box-sizing: border-box;
    color: #17243b;
}

.persetujuan-page * {
    box-sizing: border-box;
}

.persetujuan-heading {
    margin-bottom: 17px;
}

.persetujuan-heading h1 {
    font-size: 21px;
    margin: 0;
    font-weight: 800;
}

.persetujuan-heading p {
    font-size: 11px;
    color: #8993a3;
    margin: 5px 0 0;
}

.persetujuan-summary {
    background: white;
    border: 1px solid #e9edf3;
    border-radius: 10px;
    padding: 14px 16px;
    margin-bottom: 16px;
    box-shadow: 0 3px 12px rgba(25,39,60,.035);
}

.persetujuan-summary span {
    font-size: 10px;
    color: #8490a1;
}

.persetujuan-summary strong {
    display: block;
    font-size: 23px;
    margin-top: 5px;
    color: #17243b;
}

.persetujuan-alert {
    padding: 10px 13px;
    border-radius: 7px;
    font-size: 11px;
    margin-bottom: 14px;
}

.persetujuan-alert.success {
    background: #e8f7ee;
    color: #28734b;
}

.persetujuan-alert.error {
    background: #ffeded;
    color: #b53b3b;
}

.persetujuan-list {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 13px;
}

.persetujuan-card {
    background: white;
    border: 1px solid #e9edf3;
    border-radius: 10px;
    padding: 16px;
    box-shadow: 0 3px 12px rgba(25,39,60,.035);
    min-width: 0;
}

.persetujuan-card-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 8px;
    margin-bottom: 12px;
}

.persetujuan-card-top strong {
    font-size: 12px;
    color: #17243b;
}

.badge-menunggu {
    background: #fff3d9;
    color: #946b19;
    border-radius: 15px;
    padding: 4px 8px;
    font-size: 9px;
    font-weight: 700;
}

.persetujuan-info {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 11px;
    margin-bottom: 12px;
}

.persetujuan-info div {
    min-width: 0;
}

.persetujuan-info span {
    display: block;
    font-size: 9px;
    color: #8993a3;
    margin-bottom: 4px;
}

.persetujuan-info strong {
    font-size: 10px;
    color: #354157;
    overflow-wrap: anywhere;
}

.persetujuan-barang {
    background: #f7f8fa;
    border-radius: 7px;
    padding: 10px;
    margin-bottom: 10px;
}

.persetujuan-barang span {
    font-size: 9px;
    color: #8993a3;
}

.persetujuan-barang p {
    margin: 5px 0 0;
    font-size: 10px;
    color: #354157;
    line-height: 1.6;
    overflow-wrap: anywhere;
}

.persetujuan-catatan {
    font-size: 10px;
    color: #68758a;
    margin-bottom: 13px;
    line-height: 1.6;
}

.persetujuan-actions {
    display: flex;
    gap: 8px;
    padding-top: 11px;
    border-top: 1px solid #edf0f4;
}

.persetujuan-actions form {
    flex: 1;
}

.btn-setujui,
.btn-tolak {
    width: 100%;
    border: none;
    border-radius: 6px;
    padding: 9px 8px;
    font-size: 10px;
    font-weight: 700;
    cursor: pointer;
}

.btn-setujui {
    background: #e5f6ed;
    color: #28734b;
}

.btn-tolak {
    background: #ffe8e8;
    color: #b53b3b;
}

.persetujuan-empty {
    grid-column: 1 / -1;
    background: white;
    border: 1px solid #e9edf3;
    border-radius: 10px;
    text-align: center;
    padding: 35px 15px;
    color: #8993a3;
    font-size: 11px;
}

@media(max-width: 750px) {
    .persetujuan-list {
        grid-template-columns: 1fr;
    }
}

@media(max-width: 550px) {
    .persetujuan-page {
        padding: 13px;
    }
}
</style>

<div class="persetujuan-page">

    <div class="persetujuan-heading">
        <h1>Persetujuan Peminjaman</h1>
        <p>Periksa pengajuan dan tentukan persetujuan peminjaman barang.</p>
    </div>

    <?php if ($pesan !== ''): ?>
        <div class="persetujuan-alert <?= $jenis_pesan ?>">
            <?= e($pesan) ?>
        </div>
        <?php if ($receiptId > 0): ?>
            <a class="receipt-action" href="../struk_peminjaman.php?id=<?= $receiptId ?>&amp;jenis=pinjam">
                Cetak struk peminjaman
            </a>
        <?php endif; ?>
    <?php endif; ?>

    <div class="persetujuan-summary">
        <span>Pengajuan Menunggu Persetujuan</span>
        <strong><?= $total_menunggu ?></strong>
    </div>

    <div class="persetujuan-list">

        <?php if (empty($pengajuan)): ?>
            <div class="persetujuan-empty">
                <strong>Tidak ada pengajuan baru.</strong>
                <p>Semua pengajuan peminjaman sudah diproses.</p>
            </div>
        <?php else: ?>

            <?php foreach ($pengajuan as $item): ?>
                <div class="persetujuan-card">

                    <div class="persetujuan-card-top">
                        <strong>Pengajuan #<?= (int)$item['id_peminjaman'] ?></strong>
                        <span class="badge-menunggu">Menunggu</span>
                    </div>

                    <div class="persetujuan-info">
                        <div>
                            <span>Nama Peminjam</span>
                            <strong><?= e($item['nama_lengkap'] ?? '-') ?></strong>
                        </div>

                        <div>
                            <span>Jumlah Unit</span>
                            <strong><?= (int)$item['jumlah_barang'] ?> unit</strong>
                        </div>

                        <div>
                            <span>Tanggal Pengajuan</span>
                            <strong><?= tanggalPersetujuan($item['tgl_pengajuan']) ?></strong>
                        </div>

                        <div>
                            <span>Tanggal Pinjam</span>
                            <strong><?= tanggalPersetujuan($item['tgl_pinjam']) ?></strong>
                        </div>

                        <div>
                            <span>Rencana Kembali</span>
                            <strong><?= tanggalPersetujuan($item['tgl_kembali_rencana']) ?></strong>
                        </div>
                    </div>

                    <div class="persetujuan-barang">
                        <span>Barang yang Diajukan</span>
                        <p><?= e($item['daftar_barang'] ?: '-') ?></p>
                    </div>

                    <div class="persetujuan-barang">
                        <span>Kode Unit</span>
                        <p><?= e($item['daftar_unit'] ?: '-') ?></p>
                    </div>

                    <div class="persetujuan-catatan">
                        <strong>Catatan:</strong>
                        <?= e($item['catatan'] ?: 'Tidak ada catatan.') ?>
                    </div>

                    <div class="persetujuan-actions">
                        <form method="POST"
                            onsubmit="return confirm('Setujui pengajuan ini? Pastikan barang tersedia.')">
                            <input type="hidden" name="id_peminjaman" value="<?= (int)$item['id_peminjaman'] ?>">
                            <input type="hidden" name="aksi" value="disetujui">
                            <button type="submit" class="btn-setujui">Setujui</button>
                        </form>

                        <form method="POST"
                            onsubmit="return confirm('Yakin ingin menolak pengajuan ini?')">
                            <input type="hidden" name="id_peminjaman" value="<?= (int)$item['id_peminjaman'] ?>">
                            <input type="hidden" name="aksi" value="ditolak">
                            <button type="submit" class="btn-tolak">Tolak</button>
                        </form>
                    </div>

                </div>
            <?php endforeach; ?>

        <?php endif; ?>

    </div>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
