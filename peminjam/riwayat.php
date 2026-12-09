
<?php
session_start();
require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['id_user']) || ($_SESSION['role'] ?? '') !== 'peminjam') {
    header('Location: ../login.php');
    exit;
}

$page_title = 'Riwayat Peminjaman';
$id_user = (int) $_SESSION['id_user'];

function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function kolomAda(PDO $pdo, string $tabel, string $kolom): bool {
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = ?
        AND COLUMN_NAME = ?
    ");
    $stmt->execute([$tabel, $kolom]);
    return (int) $stmt->fetchColumn() > 0;
}

$riwayat = [];
$error = '';

try {
    $kolomTanggal = kolomAda($pdo, 'peminjaman', 'tgl_pinjam')
        ? 'tgl_pinjam'
        : 'tanggal_pinjam';

    $kolomKembali = kolomAda($pdo, 'peminjaman', 'tgl_kembali_rencana')
        ? 'tgl_kembali_rencana'
        : null;

    $kolomPengajuan = kolomAda($pdo, 'peminjaman', 'tgl_pengajuan')
        ? 'tgl_pengajuan'
        : null;

    $kolomKode = kolomAda($pdo, 'peminjaman', 'kode_peminjaman')
        ? 'kode_peminjaman'
        : null;

    $select = "
        SELECT
            p.id_peminjaman,
            p.status,
            p.$kolomTanggal AS tanggal_pinjam
    ";

    $select .= $kolomKembali
        ? ", p.$kolomKembali AS tanggal_kembali"
        : ", NULL AS tanggal_kembali";

    $select .= $kolomPengajuan
        ? ", p.$kolomPengajuan AS tanggal_pengajuan"
        : ", NULL AS tanggal_pengajuan";

    $select .= $kolomKode
        ? ", p.$kolomKode AS kode_peminjaman"
        : ", NULL AS kode_peminjaman";

    $select .= "
        FROM peminjaman p
        WHERE p.id_user = ?
        ORDER BY p.id_peminjaman DESC
    ";

    $stmt = $pdo->prepare($select);
    $stmt->execute([$id_user]);
    $riwayat = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Ambil rincian barang untuk setiap pengajuan
    $detailTersedia =
        kolomAda($pdo, 'detail_peminjaman', 'id_peminjaman') &&
        kolomAda($pdo, 'detail_peminjaman', 'id_unit') &&
        kolomAda($pdo, 'unit_barang', 'id_unit') &&
        kolomAda($pdo, 'unit_barang', 'id_barang');

    if ($detailTersedia) {
        $stmtDetail = $pdo->prepare("
            SELECT
                b.nama_barang,
                b.kode_barang,
                COUNT(dp.id_unit) AS jumlah
            FROM detail_peminjaman dp
            INNER JOIN unit_barang ub ON ub.id_unit = dp.id_unit
            INNER JOIN barang b ON b.id_barang = ub.id_barang
            WHERE dp.id_peminjaman = ?
            GROUP BY b.id_barang, b.nama_barang, b.kode_barang
            ORDER BY b.nama_barang ASC
        ");

        foreach ($riwayat as &$item) {
            $stmtDetail->execute([$item['id_peminjaman']]);
            $item['detail'] = $stmtDetail->fetchAll(PDO::FETCH_ASSOC);
        }
        unset($item);
    }

} catch (PDOException $e) {
    $error = 'Data riwayat belum dapat ditampilkan. Periksa struktur tabel peminjaman dan detail peminjaman.';
}

function statusTampilan($status) {
    $status = strtolower(trim((string) $status));

    $daftar = [
        'menunggu' => ['Menunggu Persetujuan', 'waiting'],
        'menunggu_verifikasi' => ['Menunggu Verifikasi', 'waiting'],
        'disetujui' => ['Disetujui', 'approved'],
        'diproses' => ['Diproses', 'approved'],
        'selesai' => ['Selesai', 'done'],
        'dikembalikan' => ['Dikembalikan', 'done'],
        'ditolak' => ['Ditolak', 'rejected'],
        'dibatalkan' => ['Dibatalkan', 'rejected'],
    ];

    return $daftar[$status] ?? [ucwords(str_replace('_', ' ', $status)), 'waiting'];
}

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<main class="main-content">

<style>
.history-page {
    max-width: 1150px;
    margin: auto;
}
.history-breadcrumb {
    color: #b08d4b;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.6px;
    margin-bottom: 12px;
}
.history-title {
    color: #101d35;
    font-size: 28px;
    font-weight: 800;
    margin: 0;
}
.history-subtitle {
    color: #8792a3;
    font-size: 11px;
    margin-top: 9px;
}
.history-banner {
    margin: 25px 0;
    padding: 25px 28px;
    border-radius: 13px;
    color: white;
    background: linear-gradient(110deg, #101d35, #263e60);
}
.history-banner h2 {
    color: white;
    font-size: 17px;
    margin-bottom: 8px;
}
.history-banner p {
    color: #c4cede;
    font-size: 10px;
    line-height: 1.8;
}
.history-card {
    background: white;
    border: 1px solid #e9edf3;
    border-radius: 13px;
    padding: 25px;
    box-shadow: 0 7px 25px rgba(16,29,53,.045);
}
.history-card-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    padding-bottom: 19px;
    margin-bottom: 20px;
    border-bottom: 1px solid #edf0f4;
}
.history-card-heading h2 {
    color: #101d35;
    font-size: 15px;
    font-weight: 800;
}
.history-count {
    color: #9b7a3d;
    background: #f8f4e9;
    border-radius: 20px;
    padding: 7px 12px;
    font-size: 10px;
    font-weight: 800;
}
.history-item {
    border: 1px solid #edf0f4;
    border-radius: 10px;
    padding: 20px;
    margin-bottom: 15px;
}
.history-item:last-child {
    margin-bottom: 0;
}
.history-item-top {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
    margin-bottom: 16px;
}
.history-code {
    color: #b08d4b;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: 1px;
    margin-bottom: 7px;
}
.history-item h3 {
    color: #17243b;
    font-size: 13px;
    font-weight: 800;
}
.history-status {
    display: inline-block;
    border-radius: 20px;
    padding: 7px 11px;
    font-size: 9px;
    font-weight: 800;
    white-space: nowrap;
}
.history-status.waiting {
    color: #98732d;
    background: #fbf3df;
}
.history-status.approved {
    color: #34734d;
    background: #eaf5ed;
}
.history-status.done {
    color: #315f9a;
    background: #eaf1fa;
}
.history-status.rejected {
    color: #a34444;
    background: #fbeeee;
}
.history-info-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 12px;
    padding: 14px 0;
    border-top: 1px solid #f0f2f5;
    border-bottom: 1px solid #f0f2f5;
}
.history-info-label {
    color: #929cad;
    font-size: 9px;
    margin-bottom: 7px;
}
.history-info-value {
    color: #29374e;
    font-size: 10px;
    font-weight: 800;
}
.history-detail {
    padding-top: 14px;
}
.history-detail-title {
    color: #7d899b;
    font-size: 9px;
    font-weight: 800;
    margin-bottom: 10px;
}
.history-product {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    padding: 8px 0;
    color: #435169;
    font-size: 10px;
    border-bottom: 1px dashed #edf0f4;
}
.history-product:last-child {
    border-bottom: 0;
}
.history-empty {
    text-align: center;
    padding: 55px 15px;
}
.history-empty-icon {
    width: 55px;
    height: 55px;
    display: flex;
    justify-content: center;
    align-items: center;
    margin: 0 auto 16px;
    background: #f7f4eb;
    color: #b08d4b;
    border-radius: 15px;
    font-size: 23px;
}
.history-empty h3 {
    color: #17243b;
    font-size: 14px;
    margin-bottom: 8px;
}
.history-empty p {
    color: #929cad;
    font-size: 10px;
    line-height: 1.8;
    margin-bottom: 18px;
}
.history-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 12px 18px;
    border-radius: 8px;
    background: #101d35;
    color: white;
    text-decoration: none;
    font-size: 10px;
    font-weight: 800;
}
.history-alert {
    padding: 14px 16px;
    margin-bottom: 20px;
    border-radius: 8px;
    background: #eaf5ed;
    border: 1px solid #d1e8d7;
    color: #34734d;
    font-size: 11px;
}
.history-error {
    padding: 14px 16px;
    margin-bottom: 20px;
    border-radius: 8px;
    background: #fff1f1;
    border: 1px solid #f0d1d1;
    color: #b83f3f;
    font-size: 11px;
}
@media(max-width:650px) {
    .history-card { padding: 17px; }
    .history-title { font-size: 23px; }
    .history-item-top { flex-direction: column; }
    .history-info-grid { grid-template-columns: 1fr 1fr; }
}
</style>

<div class="history-page">

    <div class="history-breadcrumb">
        INVENTRA / AKTIVITAS PEMINJAMAN
    </div>

    <h1 class="history-title">Riwayat Peminjaman</h1>

    <p class="history-subtitle">
        Pantau seluruh pengajuan dan status peminjaman barang Anda.
    </p>

    <section class="history-banner">
        <h2>Riwayat Aktivitas Anda</h2>
        <p>
            Semua pengajuan peminjaman tersimpan di sini.
            Periksa status secara berkala untuk mengetahui perkembangan pengajuan.
        </p>
    </section>

    <?php if (isset($_GET['berhasil'])): ?>
        <div class="history-alert">
            Pengajuan peminjaman berhasil dikirim. Silakan tunggu pemeriksaan petugas.
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="history-error"><?= e($error) ?></div>
    <?php else: ?>

        <section class="history-card">

            <div class="history-card-heading">
                <h2>Daftar Pengajuan</h2>
                <span class="history-count">
                    <?= count($riwayat) ?> Pengajuan
                </span>
            </div>

            <?php if (count($riwayat) > 0): ?>

                <?php foreach ($riwayat as $item): ?>
                    <?php
                    [$labelStatus, $classStatus] = statusTampilan($item['status']);
                    $kode = $item['kode_peminjaman'] ?: 'INV-' . str_pad(
                        $item['id_peminjaman'],
                        5,
                        '0',
                        STR_PAD_LEFT
                    );
                    ?>

                    <article class="history-item">

                        <div class="history-item-top">
                            <div>
                                <div class="history-code">
                                    <?= e($kode) ?>
                                </div>
                                <h3>Pengajuan Peminjaman Barang</h3>
                            </div>

                            <span class="history-status <?= e($classStatus) ?>">
                                <?= e($labelStatus) ?>
                            </span>
                        </div>

                        <div class="history-info-grid">

                            <div>
                                <div class="history-info-label">Tanggal Pinjam</div>
                                <div class="history-info-value">
                                    <?= $item['tanggal_pinjam']
                                        ? date('d/m/Y', strtotime($item['tanggal_pinjam']))
                                        : '-' ?>
                                </div>
                            </div>

                            <div>
                                <div class="history-info-label">Rencana Kembali</div>
                                <div class="history-info-value">
                                    <?= !empty($item['tanggal_kembali'])
                                        ? date('d/m/Y', strtotime($item['tanggal_kembali']))
                                        : '-' ?>
                                </div>
                            </div>

                            <div>
                                <div class="history-info-label">Tanggal Pengajuan</div>
                                <div class="history-info-value">
                                    <?= !empty($item['tanggal_pengajuan'])
                                        ? date('d/m/Y', strtotime($item['tanggal_pengajuan']))
                                        : '-' ?>
                                </div>
                            </div>

                        </div>

                        <div class="history-detail">
                            <div class="history-detail-title">
                                RINCIAN BARANG
                            </div>

                            <?php if (!empty($item['detail'])): ?>

                                <?php foreach ($item['detail'] as $barang): ?>
                                    <div class="history-product">
                                        <span>
                                            <?= e($barang['nama_barang']) ?>
                                            (<?= e($barang['kode_barang'] ?? '-') ?>)
                                        </span>
                                        <strong>
                                            <?= (int)$barang['jumlah'] ?> unit
                                        </strong>
                                    </div>
                                <?php endforeach; ?>

                            <?php else: ?>

                                <div class="history-product">
                                    <span>Rincian barang belum tersedia.</span>
                                </div>

                            <?php endif; ?>
                        </div>

                    </article>

                <?php endforeach; ?>

            <?php else: ?>

                <div class="history-empty">
                    <div class="history-empty-icon">▤</div>
                    <h3>Belum Ada Riwayat Peminjaman</h3>
                    <p>
                        Anda belum pernah mengajukan peminjaman barang.
                        Silakan lihat daftar barang untuk memulai pengajuan.
                    </p>
                    <a href="daftar_barang.php" class="history-button">
                        LIHAT DAFTAR BARANG →
                    </a>
                </div>

            <?php endif; ?>

        </section>

    <?php endif; ?>

</div>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
