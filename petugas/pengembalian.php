
<?php
session_start();
require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['id_user']) || ($_SESSION['role'] ?? '') !== 'petugas') {
    header('Location: ../login.php');
    exit;
}

$page_title = 'Pengembalian Barang';

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$pesan = '';
$jenis_pesan = 'success';
$receiptId = 0;

// PROSES PENGEMBALIAN
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_peminjaman = (int)($_POST['id_peminjaman'] ?? 0);
    $kondisi = $_POST['kondisi'] ?? '';
    $catatan = trim($_POST['catatan'] ?? '');

    if ($id_peminjaman <= 0 ||
        !in_array($kondisi, ['baik', 'rusak_ringan', 'rusak_berat'], true)) {

        $pesan = 'Data pengembalian tidak valid.';
        $jenis_pesan = 'error';

    } else {
        try {
            $pdo->beginTransaction();

            // KUNCI DATA PEMINJAMAN
            $stmt = $pdo->prepare("
                SELECT id_peminjaman, status, tgl_kembali_rencana
                FROM peminjaman
                WHERE id_peminjaman = ?
                FOR UPDATE
            ");
            $stmt->execute([$id_peminjaman]);
            $peminjaman = $stmt->fetch();

            if (!$peminjaman) {
                throw new Exception('Data peminjaman tidak ditemukan.');
            }

            if ($peminjaman['status'] !== 'disetujui') {
                throw new Exception('Peminjaman ini tidak dapat diproses sebagai pengembalian.');
            }

            // AMBIL UNIT BARANG
            $stmtUnit = $pdo->prepare("
                SELECT d.id_detail, ub.id_unit, ub.status
                FROM detail_peminjaman d
                INNER JOIN unit_barang ub ON ub.id_unit = d.id_unit
                WHERE d.id_peminjaman = ?
                FOR UPDATE
            ");
            $stmtUnit->execute([$id_peminjaman]);
            $units = $stmtUnit->fetchAll();

            if (empty($units)) {
                throw new Exception('Detail unit barang tidak ditemukan.');
            }

            foreach ($units as $unit) {
                if ($unit['status'] !== 'dipinjam') {
                    throw new Exception('Ada unit yang statusnya bukan sedang dipinjam. Periksa data unit terlebih dahulu.');
                }
            }

            // BAIK = TERSEDIA, RUSAK = RUSAK
            $status_unit = $kondisi === 'baik' ? 'tersedia' : 'perbaikan';

            $updateUnit = $pdo->prepare("
                UPDATE unit_barang
                SET status = ?
                WHERE id_unit = ?
            ");

            foreach ($units as $unit) {
                $updateUnit->execute([
                    $status_unit,
                    $unit['id_unit']
                ]);
            }

            $kondisi_kembali = [
                'baik' => 'baik',
                'rusak_ringan' => 'rusak ringan',
                'rusak_berat' => 'rusak berat'
            ][$kondisi];
            $hari_terlambat = max(
                0,
                (int)((strtotime(date('Y-m-d')) - strtotime($peminjaman['tgl_kembali_rencana'])) / 86400)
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
                    $kondisi_kembali,
                    $hari_terlambat,
                    $catatan !== '' ? $catatan : null
                ]);
            }

            // SELESAIKAN PEMINJAMAN
            $updatePinjam = $pdo->prepare("
                UPDATE peminjaman
                SET status = 'dikembalikan'
                WHERE id_peminjaman = ? AND status = 'disetujui'
            ");
            $updatePinjam->execute([$id_peminjaman]);

            if ($updatePinjam->rowCount() !== 1) {
                throw new Exception('Status peminjaman gagal diperbarui.');
            }

            $pdo->commit();

            if ($kondisi === 'baik') {
                $pesan = 'Pengembalian berhasil. Unit barang kembali tersedia.';
            } else {
                $pesan = 'Pengembalian berhasil. Unit barang ditandai rusak dan tidak tersedia.';
            }
            $receiptId = $id_peminjaman;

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

            $pesan = 'Terjadi kesalahan database saat memproses pengembalian.';
            $jenis_pesan = 'error';
        }
    }
}

// DATA PEMINJAMAN YANG BELUM DIKEMBALIKAN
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
    WHERE p.status = 'disetujui'
    GROUP BY
        p.id_peminjaman,
        p.tgl_pengajuan,
        p.tgl_pinjam,
        p.tgl_kembali_rencana,
        p.catatan,
        u.nama_lengkap
    ORDER BY p.tgl_kembali_rencana ASC
");

$daftar_pengembalian = $stmt->fetchAll();

$total_pengembalian = count($daftar_pengembalian);

function tanggalKembali($tanggal) {
    if (!$tanggal) return '-';

    $waktu = strtotime($tanggal);
    return $waktu ? date('d/m/Y', $waktu) : '-';
}

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<style>
.pengembalian-page {
    width: 100%;
    min-width: 0;
    padding: 17px 20px;
    box-sizing: border-box;
    color: #17243b;
}

.pengembalian-page * {
    box-sizing: border-box;
}

.pengembalian-heading {
    margin-bottom: 17px;
}

.pengembalian-heading h1 {
    font-size: 21px;
    margin: 0;
    font-weight: 800;
}

.pengembalian-heading p {
    font-size: 11px;
    color: #8993a3;
    margin: 5px 0 0;
}

.pengembalian-summary {
    background: white;
    border: 1px solid #e9edf3;
    border-radius: 10px;
    padding: 14px 16px;
    margin-bottom: 16px;
    box-shadow: 0 3px 12px rgba(25,39,60,.035);
}

.pengembalian-summary span {
    font-size: 10px;
    color: #8490a1;
}

.pengembalian-summary strong {
    display: block;
    font-size: 23px;
    margin-top: 5px;
    color: #17243b;
}

.pengembalian-alert {
    padding: 10px 13px;
    border-radius: 7px;
    font-size: 11px;
    margin-bottom: 14px;
}

.pengembalian-alert.success {
    background: #e8f7ee;
    color: #28734b;
}

.pengembalian-alert.error {
    background: #ffeded;
    color: #b53b3b;
}

.pengembalian-list {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 13px;
}

.pengembalian-card {
    background: white;
    border: 1px solid #e9edf3;
    border-radius: 10px;
    padding: 16px;
    box-shadow: 0 3px 12px rgba(25,39,60,.035);
    min-width: 0;
}

.pengembalian-card-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    margin-bottom: 12px;
}

.pengembalian-card-top strong {
    font-size: 12px;
    color: #17243b;
}

.badge-dipinjam {
    background: #e5efff;
    color: #315b9c;
    border-radius: 15px;
    padding: 4px 8px;
    font-size: 9px;
    font-weight: 700;
}

.pengembalian-info {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 11px;
    margin-bottom: 12px;
}

.pengembalian-info div {
    min-width: 0;
}

.pengembalian-info span {
    display: block;
    font-size: 9px;
    color: #8993a3;
    margin-bottom: 4px;
}

.pengembalian-info strong {
    font-size: 10px;
    color: #354157;
    overflow-wrap: anywhere;
}

.pengembalian-barang {
    background: #f7f8fa;
    border-radius: 7px;
    padding: 10px;
    margin-bottom: 10px;
}

.pengembalian-barang span {
    font-size: 9px;
    color: #8993a3;
}

.pengembalian-barang p {
    margin: 5px 0 0;
    font-size: 10px;
    color: #354157;
    line-height: 1.6;
    overflow-wrap: anywhere;
}

.form-pengembalian {
    border-top: 1px solid #edf0f4;
    padding-top: 12px;
    margin-top: 12px;
}

.form-pengembalian label {
    display: block;
    font-size: 10px;
    color: #526078;
    font-weight: 700;
    margin-bottom: 6px;
}

.form-pengembalian select,
.form-pengembalian textarea {
    width: 100%;
    border: 1px solid #dce2eb;
    border-radius: 7px;
    padding: 9px;
    font-size: 11px;
    background: white;
    margin-bottom: 10px;
}

.form-pengembalian select {
    height: 35px;
}

.btn-proses-kembali {
    width: 100%;
    border: none;
    border-radius: 7px;
    padding: 10px;
    background: #c69b45;
    color: white;
    font-size: 10px;
    font-weight: 700;
    cursor: pointer;
}

.btn-proses-kembali:hover {
    background: #a98132;
}

.pengembalian-empty {
    grid-column: 1 / -1;
    background: white;
    border: 1px solid #e9edf3;
    border-radius: 10px;
    text-align: center;
    padding: 35px 15px;
    color: #8993a3;
    font-size: 11px;
}

.catatan-kembali {
    font-size: 10px;
    color: #68758a;
    line-height: 1.6;
}

@media(max-width: 750px) {
    .pengembalian-list {
        grid-template-columns: 1fr;
    }
}

@media(max-width: 550px) {
    .pengembalian-page {
        padding: 13px;
    }
}
</style>

<div class="pengembalian-page">

    <div class="pengembalian-heading">
        <h1>Pengembalian Barang</h1>
        <p>Proses pengembalian barang dari peminjam.</p>
    </div>

    <?php if ($pesan !== ''): ?>
        <div class="pengembalian-alert <?= $jenis_pesan ?>">
            <?= e($pesan) ?>
        </div>
        <?php if ($receiptId > 0): ?>
            <a class="receipt-action" href="../struk_peminjaman.php?id=<?= $receiptId ?>&amp;jenis=kembali">
                Cetak struk pengembalian
            </a>
        <?php endif; ?>
    <?php endif; ?>

    <div class="pengembalian-summary">
        <span>Peminjaman Belum Dikembalikan</span>
        <strong><?= $total_pengembalian ?></strong>
    </div>

    <div class="pengembalian-list">

        <?php if (empty($daftar_pengembalian)): ?>
            <div class="pengembalian-empty">
                <strong>Tidak ada pengembalian yang perlu diproses.</strong>
                <p>Peminjaman yang sudah disetujui akan muncul di halaman ini.</p>
            </div>
        <?php else: ?>

            <?php foreach ($daftar_pengembalian as $item): ?>
                <div class="pengembalian-card">

                    <div class="pengembalian-card-top">
                        <strong>Peminjaman #<?= (int)$item['id_peminjaman'] ?></strong>
                        <span class="badge-dipinjam">Sedang Dipinjam</span>
                    </div>

                    <div class="pengembalian-info">
                        <div>
                            <span>Nama Peminjam</span>
                            <strong><?= e($item['nama_lengkap'] ?? '-') ?></strong>
                        </div>

                        <div>
                            <span>Jumlah Unit</span>
                            <strong><?= (int)$item['jumlah_barang'] ?> unit</strong>
                        </div>

                        <div>
                            <span>Tanggal Pinjam</span>
                            <strong><?= tanggalKembali($item['tgl_pinjam']) ?></strong>
                        </div>

                        <div>
                            <span>Rencana Kembali</span>
                            <strong><?= tanggalKembali($item['tgl_kembali_rencana']) ?></strong>
                        </div>
                    </div>

                    <div class="pengembalian-barang">
                        <span>Barang yang Dipinjam</span>
                        <p><?= e($item['daftar_barang'] ?: '-') ?></p>
                    </div>

                    <div class="pengembalian-barang">
                        <span>Kode Unit</span>
                        <p><?= e($item['daftar_unit'] ?: '-') ?></p>
                    </div>

                    <div class="catatan-kembali">
                        <strong>Catatan Peminjam:</strong>
                        <?= e($item['catatan'] ?: 'Tidak ada catatan.') ?>
                    </div>

                    <form method="POST" class="form-pengembalian"
                        onsubmit="return confirm('Proses pengembalian untuk peminjaman ini?')">

                        <input type="hidden" name="id_peminjaman"
                            value="<?= (int)$item['id_peminjaman'] ?>">

                        <label>Kondisi Barang Saat Dikembalikan</label>

                        <select name="kondisi" required>
                            <option value="baik">Baik</option>
                            <option value="rusak_ringan">Rusak Ringan</option>
                            <option value="rusak_berat">Rusak Berat</option>
                        </select>

                        <label>Catatan Pengembalian</label>
                        <textarea name="catatan" rows="2" maxlength="255" placeholder="Catatan tambahan (opsional)"></textarea>

                        <button type="submit" class="btn-proses-kembali">
                            Proses Pengembalian
                        </button>
                    </form>

                </div>
            <?php endforeach; ?>

        <?php endif; ?>

    </div>

    <p style="font-size:10px;color:#8993a3;margin-top:13px;line-height:1.6">
        Catatan: pilihan kondisi diterapkan pada seluruh unit dalam satu pengajuan.
        Unit dengan kondisi baik menjadi tersedia, sedangkan unit yang rusak ditandai rusak.
    </p>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
