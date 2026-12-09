
<?php
session_start();

require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['id_user'])) {
    header('Location: ../login.php');
    exit;
}

if (($_SESSION['role'] ?? '') !== 'peminjam') {
    header('Location: ../login.php');
    exit;
}

$page_title = 'Daftar Barang';

$cari = trim($_GET['cari'] ?? '');
$kategori_filter = $_GET['kategori'] ?? '';

$barang = [];
$kategori = [];
$error_message = '';

function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

try {
    // Ambil kategori barang
    $stmtKategori = $pdo->query("
        SELECT id_kategori, nama_kategori
        FROM kategori
        ORDER BY nama_kategori ASC
    ");
    $kategori = $stmtKategori->fetchAll();

    // Query daftar barang
    $sql = "
        SELECT
            b.id_barang,
            b.id_kategori,
            b.kode_barang,
            b.barcode,
            b.nama_barang,
            b.stok,
            b.kondisi,
            b.keterangan,
            b.foto,
            k.nama_kategori,
            COUNT(ub.id_unit) AS stok_tersedia
        FROM barang b
        LEFT JOIN kategori k
            ON b.id_kategori = k.id_kategori
        LEFT JOIN unit_barang ub
            ON b.id_barang = ub.id_barang
            AND ub.status = 'tersedia'
        WHERE 1=1
    ";

    $params = [];

    if ($cari !== '') {
        $sql .= "
            AND (
                b.nama_barang LIKE ?
                OR b.kode_barang LIKE ?
                OR b.barcode LIKE ?
            )
        ";

        $keyword = '%' . $cari . '%';

        $params[] = $keyword;
        $params[] = $keyword;
        $params[] = $keyword;
    }

    if ($kategori_filter !== '') {
        $sql .= " AND b.id_kategori = ?";
        $params[] = $kategori_filter;
    }

    $sql .= "
        GROUP BY
            b.id_barang,
            b.id_kategori,
            b.kode_barang,
            b.barcode,
            b.nama_barang,
            b.stok,
            b.kondisi,
            b.keterangan,
            b.foto,
            k.nama_kategori
        ORDER BY b.nama_barang ASC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $barang = $stmt->fetchAll();

} catch (PDOException $e) {
    $error_message = 'Data barang belum dapat dimuat. Periksa kembali struktur tabel database.';
}

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<main class="main-content">

<style>
    .inventory-page {
        max-width: 1500px;
        margin: 0 auto;
    }

    .inventory-heading {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 20px;
        margin-bottom: 28px;
    }

    .inventory-breadcrumb {
        color: #b08d4b;
        font-size: 10px;
        font-weight: 800;
        letter-spacing: 1.7px;
        margin-bottom: 12px;
    }

    .inventory-title {
        color: #101d35;
        font-size: 28px;
        font-weight: 800;
        margin: 0;
    }

    .inventory-subtitle {
        color: #8792a3;
        font-size: 11px;
        margin-top: 9px;
        line-height: 1.7;
    }

    .inventory-count {
        padding: 13px 18px;
        border-radius: 10px;
        border: 1px solid #e9edf3;
        background: white;
        color: #8792a3;
        font-size: 10px;
        box-shadow: 0 5px 20px rgba(16,29,53,.04);
    }

    .inventory-count strong {
        color: #a38340;
        font-size: 19px;
        margin-right: 5px;
    }

    .inventory-banner {
        position: relative;
        overflow: hidden;
        padding: 25px 29px;
        border-radius: 13px;
        margin-bottom: 23px;
        background: linear-gradient(110deg, #101d35, #263e60);
        color: white;
    }

    .inventory-banner::after {
        content: "";
        position: absolute;
        width: 180px;
        height: 180px;
        border: 1px solid rgba(213,179,106,.2);
        border-radius: 50%;
        right: 35px;
        top: -105px;
    }

    .inventory-banner h2 {
        color: white;
        font-size: 17px;
        margin-bottom: 8px;
        position: relative;
        z-index: 1;
    }

    .inventory-banner p {
        color: #c4cede;
        font-size: 10px;
        position: relative;
        z-index: 1;
    }

    .inventory-filter {
        display: grid;
        grid-template-columns: minmax(200px, 1fr) 220px auto;
        gap: 12px;
        padding: 19px;
        margin-bottom: 24px;
        background: white;
        border: 1px solid #e9edf3;
        border-radius: 12px;
        box-shadow: 0 7px 25px rgba(16,29,53,.04);
    }

    .inventory-input,
    .inventory-select {
        width: 100%;
        height: 43px;
        padding: 0 14px;
        border: 1px solid #e5e9ef;
        border-radius: 8px;
        outline: none;
        background: #fff;
        color: #344158;
        font-size: 11px;
    }

    .inventory-input:focus,
    .inventory-select:focus {
        border-color: #d5b36a;
        box-shadow: 0 0 0 3px rgba(213,179,106,.12);
    }

    .inventory-search-btn {
        height: 43px;
        padding: 0 22px;
        border: none;
        border-radius: 8px;
        background: #101d35;
        color: white;
        font-size: 10px;
        font-weight: 800;
        cursor: pointer;
        transition: .2s;
    }

    .inventory-search-btn:hover {
        background: #293e5e;
    }

    .inventory-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 19px;
    }

    .inventory-card {
        overflow: hidden;
        background: white;
        border: 1px solid #e9edf3;
        border-radius: 13px;
        box-shadow: 0 7px 25px rgba(16,29,53,.045);
        transition: .25s;
    }

    .inventory-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 14px 30px rgba(16,29,53,.1);
    }

    .inventory-photo {
        height: 190px;
        position: relative;
        overflow: hidden;
        background: #edf0f5;
    }

    .inventory-photo img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        transition: .35s;
    }

    .inventory-card:hover .inventory-photo img {
        transform: scale(1.04);
    }

    .inventory-no-photo {
        height: 100%;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-direction: column;
        gap: 9px;
        color: #a38340;
        background: linear-gradient(135deg, #f5efdf, #eef1f6);
        font-size: 35px;
    }

    .inventory-no-photo span {
        font-size: 9px;
        font-weight: 700;
        color: #8a7851;
    }

    .inventory-category {
        position: absolute;
        top: 13px;
        left: 13px;
        padding: 7px 11px;
        border-radius: 30px;
        background: rgba(16,29,53,.91);
        color: #f0d79f;
        font-size: 9px;
        font-weight: 700;
    }

    .inventory-card-body {
        padding: 19px;
    }

    .inventory-code {
        color: #a38340;
        font-size: 9px;
        font-weight: 800;
        letter-spacing: .7px;
        margin-bottom: 9px;
    }

    .inventory-name {
        color: #101d35;
        font-size: 15px;
        font-weight: 800;
        line-height: 1.5;
        min-height: 45px;
        margin-bottom: 10px;
    }

    .inventory-description {
        color: #8792a3;
        font-size: 10px;
        line-height: 1.7;
        min-height: 35px;
        margin-bottom: 17px;
    }

    .inventory-info {
        display: flex;
        justify-content: space-between;
        gap: 10px;
        padding: 13px 0;
        border-top: 1px solid #edf0f4;
        border-bottom: 1px solid #edf0f4;
    }

    .inventory-info div span {
        display: block;
        color: #929cad;
        font-size: 9px;
        margin-bottom: 6px;
    }

    .inventory-info div strong {
        display: block;
        color: #26354d;
        font-size: 11px;
    }

    .inventory-stock {
        color: #27865c !important;
    }

    .inventory-stock.empty {
        color: #c44c4c !important;
    }

    .inventory-actions {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 9px;
        margin-top: 16px;
    }

    .inventory-btn {
        min-height: 39px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 7px;
        font-size: 9px;
        font-weight: 800;
        transition: .2s;
    }

    .inventory-btn-detail {
        background: #f3f5f8;
        color: #26354d;
        border: 1px solid #e6eaf0;
    }

    .inventory-btn-detail:hover {
        background: #e8edf4;
        color: #101d35;
    }

    .inventory-btn-borrow {
        background: #101d35;
        color: white;
    }

    .inventory-btn-borrow:hover {
        background: #293e5e;
        color: white;
    }

    .inventory-btn-disabled {
        background: #e9edf2;
        color: #8994a5;
        cursor: not-allowed;
    }

    .inventory-empty {
        grid-column: 1 / -1;
        padding: 60px 20px;
        text-align: center;
        background: white;
        border: 1px solid #e9edf3;
        border-radius: 13px;
    }

    .inventory-empty-icon {
        width: 65px;
        height: 65px;
        display: grid;
        place-items: center;
        margin: 0 auto 17px;
        border-radius: 18px;
        background: #f5efdf;
        color: #a38340;
        font-size: 28px;
    }

    .inventory-empty h3 {
        color: #101d35;
        font-size: 15px;
        margin-bottom: 8px;
    }

    .inventory-empty p {
        color: #8994a5;
        font-size: 10px;
    }

    .inventory-error {
        padding: 15px;
        margin-bottom: 20px;
        border: 1px solid #f0d1d1;
        border-radius: 9px;
        background: #fff1f1;
        color: #b83f3f;
        font-size: 11px;
    }

    @media(max-width: 1100px) {
        .inventory-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @media(max-width: 700px) {
        .inventory-heading {
            flex-direction: column;
        }

        .inventory-filter {
            grid-template-columns: 1fr;
        }

        .inventory-grid {
            grid-template-columns: 1fr;
        }

        .inventory-title {
            font-size: 23px;
        }
    }
</style>

<div class="inventory-page">

    <div class="inventory-heading">
        <div>
            <div class="inventory-breadcrumb">
                INVENTRA / DATA INVENTARIS
            </div>

            <h1 class="inventory-title">Daftar Barang</h1>

            <p class="inventory-subtitle">
                Temukan dan lihat informasi barang laboratorium yang tersedia untuk dipinjam.
            </p>
        </div>

        <div class="inventory-count">
            <strong><?= count($barang) ?></strong>
            Barang ditemukan
        </div>
    </div>

    <div class="inventory-banner">
        <h2>Eksplorasi Inventaris Laboratorium</h2>
        <p>
            Pilih barang yang kamu butuhkan dan ajukan peminjaman melalui sistem INVENTRA.
        </p>
    </div>

    <?php if ($error_message): ?>
        <div class="inventory-error">
            <?= e($error_message) ?>
        </div>
    <?php endif; ?>

    <form method="GET" class="inventory-filter">

        <input
            type="text"
            name="cari"
            class="inventory-input"
            placeholder="Cari nama barang, kode, atau barcode..."
            value="<?= e($cari) ?>"
        >

        <select name="kategori" class="inventory-select">
            <option value="">Semua Kategori</option>

            <?php foreach ($kategori as $kat): ?>
                <option
                    value="<?= e($kat['id_kategori']) ?>"
                    <?= (string)$kategori_filter === (string)$kat['id_kategori'] ? 'selected' : '' ?>
                >
                    <?= e($kat['nama_kategori']) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <button type="submit" class="inventory-search-btn">
            CARI BARANG
        </button>

    </form>

    <div class="inventory-grid">

        <?php if (!empty($barang)): ?>

            <?php foreach ($barang as $item): ?>

                <?php
                $stokTersedia = (int) $item['stok_tersedia'];
                $foto = trim((string)($item['foto'] ?? ''));
                $fotoPath = '../uploads/barang/' . $foto;
                ?>

                <article class="inventory-card">

                    <div class="inventory-photo">

                        <?php if ($foto !== '' && is_file(__DIR__ . '/../uploads/barang/' . $foto)): ?>

                            <img
                                src="<?= e($fotoPath) ?>"
                                alt="<?= e($item['nama_barang']) ?>"
                            >

                        <?php else: ?>

                            <div class="inventory-no-photo">
                                ▤
                                <span>FOTO BARANG</span>
                            </div>

                        <?php endif; ?>

                        <span class="inventory-category">
                            <?= e($item['nama_kategori'] ?? 'Tanpa Kategori') ?>
                        </span>

                    </div>

                    <div class="inventory-card-body">

                        <div class="inventory-code">
                            KODE: <?= e($item['kode_barang'] ?? '-') ?>
                        </div>

                        <h3 class="inventory-name">
                            <?= e($item['nama_barang']) ?>
                        </h3>

                        <p class="inventory-description">
                            <?= e($item['keterangan'] ?: 'Tidak ada deskripsi barang.') ?>
                        </p>

                        <div class="inventory-info">

                            <div>
                                <span>STOK TERSEDIA</span>
                                <strong class="inventory-stock <?= $stokTersedia < 1 ? 'empty' : '' ?>">
                                    <?= $stokTersedia ?> Unit
                                </strong>
                            </div>

                            <div>
                                <span>KONDISI</span>
                                <strong><?= e($item['kondisi'] ?? '-') ?></strong>
                            </div>

                        </div>

                        <div class="inventory-actions">

                            <a
                                href="detail_barang.php?id=<?= (int)$item['id_barang'] ?>"
                                class="inventory-btn inventory-btn-detail"
                            >
                                DETAIL
                            </a>

                            <?php if ($stokTersedia > 0): ?>

                                <a
                                    href="ajukan_peminjaman.php?id_barang=<?= (int)$item['id_barang'] ?>"
                                    class="inventory-btn inventory-btn-borrow"
                                >
                                    + PINJAM
                                </a>

                            <?php else: ?>

                                <span class="inventory-btn inventory-btn-disabled">
                                    STOK HABIS
                                </span>

                            <?php endif; ?>

                        </div>

                    </div>

                </article>

            <?php endforeach; ?>

        <?php else: ?>

            <div class="inventory-empty">
                <div class="inventory-empty-icon">▤</div>

                <h3>Barang Tidak Ditemukan</h3>

                <p>
                    Belum ada barang yang sesuai dengan pencarianmu.
                    Coba gunakan kata kunci lain.
                </p>
            </div>

        <?php endif; ?>

    </div>

</div>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
