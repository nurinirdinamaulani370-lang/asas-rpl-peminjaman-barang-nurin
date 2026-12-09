
<?php
session_start();
require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['id_user']) || ($_SESSION['role'] ?? '') !== 'peminjam') {
    header('Location: ../login.php');
    exit;
}

$page_title = 'Detail Barang';

function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$id_barang = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id_barang) {
    header('Location: daftar_barang.php');
    exit;
}

$stmt = $pdo->prepare("
    SELECT
        b.id_barang,
        b.nama_barang,
        b.kode_barang,
        b.kondisi,
        (
            SELECT COUNT(*)
            FROM unit_barang ub
            WHERE ub.id_barang = b.id_barang
            AND ub.status = 'tersedia'
        ) AS stok_tersedia
    FROM barang b
    WHERE b.id_barang = ?
    LIMIT 1
");
$stmt->execute([$id_barang]);
$barang = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$barang) {
    header('Location: daftar_barang.php');
    exit;
}

$stok = (int) $barang['stok_tersedia'];

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<main class="main-content">

<style>
.detail-page {
    max-width: 1100px;
    margin: auto;
}
.detail-breadcrumb {
    color: #b08d4b;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.5px;
    margin-bottom: 12px;
}
.detail-heading {
    color: #101d35;
    font-size: 27px;
    font-weight: 800;
    margin: 0;
}
.detail-subheading {
    color: #8792a3;
    font-size: 11px;
    margin-top: 9px;
}
.detail-card {
    display: grid;
    grid-template-columns: 1fr 1.2fr;
    gap: 30px;
    background: white;
    border: 1px solid #e9edf3;
    border-radius: 14px;
    padding: 28px;
    margin-top: 27px;
    box-shadow: 0 7px 25px rgba(16,29,53,.045);
}
.detail-visual {
    min-height: 300px;
    border-radius: 12px;
    background: linear-gradient(145deg,#101d35,#314a6c);
    display: flex;
    justify-content: center;
    align-items: center;
    flex-direction: column;
    color: #d8bd83;
}
.detail-visual-icon {
    font-size: 75px;
    margin-bottom: 15px;
}
.detail-visual small {
    font-size: 10px;
    letter-spacing: 2px;
    font-weight: 800;
}
.detail-label {
    color: #b08d4b;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: 1.5px;
    margin-bottom: 12px;
}
.detail-name {
    color: #14223b;
    font-size: 25px;
    font-weight: 800;
    margin-bottom: 20px;
}
.detail-info {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
    margin: 20px 0;
}
.detail-info-box {
    padding: 15px;
    border: 1px solid #edf0f4;
    border-radius: 9px;
}
.detail-info-box small {
    display: block;
    color: #929cad;
    font-size: 9px;
    margin-bottom: 8px;
}
.detail-info-box strong {
    color: #263650;
    font-size: 12px;
}
.detail-stock {
    padding: 15px;
    background: #f7f5ef;
    border-radius: 9px;
    margin-bottom: 22px;
}
.detail-stock small {
    display: block;
    color: #8d7953;
    font-size: 9px;
    margin-bottom: 7px;
}
.detail-stock strong {
    color: #17243b;
    font-size: 20px;
}
.detail-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
}
.detail-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 13px 19px;
    border-radius: 8px;
    text-decoration: none;
    font-size: 10px;
    font-weight: 800;
}
.detail-primary {
    color: white;
    background: #101d35;
}
.detail-secondary {
    color: #263650;
    background: #f0f2f5;
}
.detail-note {
    color: #929cad;
    font-size: 10px;
    line-height: 1.8;
    margin-top: 20px;
}
@media(max-width:700px) {
    .detail-card {
        grid-template-columns: 1fr;
        padding: 17px;
    }
    .detail-visual {
        min-height: 220px;
    }
    .detail-heading {
        font-size: 23px;
    }
}
</style>

<div class="detail-page">

    <div class="detail-breadcrumb">
        INVENTRA / DAFTAR BARANG / DETAIL BARANG
    </div>

    <h1 class="detail-heading">Detail Barang</h1>

    <p class="detail-subheading">
        Informasi lengkap barang inventaris yang tersedia.
    </p>

    <section class="detail-card">

        <div class="detail-visual">
            <div class="detail-visual-icon">▣</div>
            <small>INVENTRA INVENTORY</small>
        </div>

        <div>

            <div class="detail-label">INFORMASI INVENTARIS</div>

            <h2 class="detail-name">
                <?= e($barang['nama_barang']) ?>
            </h2>

            <div class="detail-info">

                <div class="detail-info-box">
                    <small>KODE BARANG</small>
                    <strong><?= e($barang['kode_barang']) ?></strong>
                </div>

                <div class="detail-info-box">
                    <small>KONDISI BARANG</small>
                    <strong><?= e(ucfirst($barang['kondisi'])) ?></strong>
                </div>

            </div>

            <div class="detail-stock">
                <small>UNIT TERSEDIA</small>
                <strong><?= $stok ?> Unit</strong>
            </div>

            <div class="detail-actions">

                <?php if ($stok > 0): ?>
                    <a
                        href="ajukan_peminjaman.php?id_barang=<?= (int)$barang['id_barang'] ?>"
                        class="detail-button detail-primary"
                    >
                        AJUKAN PEMINJAMAN →
                    </a>
                <?php else: ?>
                    <span class="detail-button detail-secondary">
                        STOK SEDANG HABIS
                    </span>
                <?php endif; ?>

                <a href="daftar_barang.php" class="detail-button detail-secondary">
                    KEMBALI
                </a>

            </div>

            <p class="detail-note">
                Pastikan barang yang dipilih sesuai kebutuhan.
                Pengajuan akan diperiksa oleh petugas sebelum peminjaman disetujui.
            </p>

        </div>

    </section>

</div>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
