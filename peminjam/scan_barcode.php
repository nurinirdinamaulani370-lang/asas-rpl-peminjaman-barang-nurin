
<?php
session_start();
require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['id_user']) || ($_SESSION['role'] ?? '') !== 'peminjam') {
    header('Location: ../login.php');
    exit;
}

$page_title = 'Scan Barcode';

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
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
    return (int)$stmt->fetchColumn() > 0;
}

/* Pencarian barcode melalui AJAX */
if (isset($_GET['ajax']) && $_GET['ajax'] === '1') {
    header('Content-Type: application/json; charset=utf-8');

    try {
        $kode = trim($_GET['kode'] ?? '');

        if ($kode === '') {
            throw new Exception('Kode barcode belum diisi.');
        }

        $kolomBarcode = kolomAda($pdo, 'barang', 'barcode');
        $kolomUnit = kolomAda($pdo, 'unit_barang', 'kode_unit')
            ? 'kode_unit'
            : (kolomAda($pdo, 'unit_barang', 'kode_aset') ? 'kode_aset' : null);
        $kodeUnitExpression = $kolomUnit
            ? 'ub.' . $kolomUnit
            : 'CAST(ub.id_unit AS CHAR)';
        $barcodeBarangCondition = $kolomBarcode ? 'b.barcode = ? OR ' : '';
        $barcodeBarangParam = $kolomBarcode ? [$kode] : [];
        $sql = "
            SELECT
                b.id_barang,
                b.nama_barang,
                b.kode_barang,
                b.kondisi,
                ub.id_unit,
                {$kodeUnitExpression} AS kode_unit,
                ub.status AS status_unit,
                CASE
                    WHEN {$kodeUnitExpression} = ?
                      OR CONCAT('UNIT', LPAD(ub.id_unit, 8, '0')) = ?
                    THEN 1
                    ELSE 0
                END AS unit_scan,
                (
                    SELECT COUNT(*)
                    FROM unit_barang tersedia
                    WHERE tersedia.id_barang = b.id_barang
                    AND tersedia.status = 'tersedia'
                ) AS stok_tersedia
            FROM barang b
            LEFT JOIN unit_barang ub ON ub.id_barang = b.id_barang
            WHERE {$barcodeBarangCondition}
                b.kode_barang = ?
                OR CONCAT('INV', LPAD(b.id_barang, 8, '0')) = ?
                OR {$kodeUnitExpression} = ?
                OR CONCAT('UNIT', LPAD(ub.id_unit, 8, '0')) = ?
            LIMIT 1
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->execute(array_merge([$kode, $kode], $barcodeBarangParam, [$kode, $kode, $kode, $kode]));

        $barang = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$barang) {
            throw new Exception('Barang dengan kode tersebut tidak ditemukan.');
        }

        echo json_encode([
            'success' => true,
            'barang' => $barang
        ]);
    } catch (Throwable $e) {
        http_response_code(200);
        echo json_encode([
            'success' => false,
            'message' => $e instanceof PDOException
                ? 'Terjadi kesalahan saat mencari barang.'
                : $e->getMessage()
        ]);
    }

    exit;
}

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<main class="main-content">

<style>
.scan-page {
    max-width: 1100px;
    margin: auto;
}
.scan-breadcrumb {
    color: #b08d4b;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.5px;
    margin-bottom: 12px;
}
.scan-title {
    color: #101d35;
    font-size: 27px;
    font-weight: 800;
    margin: 0;
}
.scan-subtitle {
    color: #8792a3;
    font-size: 11px;
    margin-top: 9px;
}
.scan-layout {
    display: grid;
    grid-template-columns: 1.2fr .8fr;
    gap: 22px;
    margin-top: 27px;
}
.scan-card {
    background: white;
    border: 1px solid #e9edf3;
    border-radius: 13px;
    padding: 23px;
    box-shadow: 0 7px 25px rgba(16,29,53,.045);
}
.scan-card-title {
    color: #14223b;
    font-size: 14px;
    font-weight: 800;
    margin-bottom: 7px;
}
.scan-card-desc {
    color: #929cad;
    font-size: 10px;
    line-height: 1.8;
    margin-bottom: 18px;
}
#reader {
    width: 100%;
    overflow: hidden;
    border-radius: 10px;
    border: 1px solid #e5e9ef;
    background: #101d35;
}
#reader video {
    border-radius: 10px;
}
.scan-controls {
    display: flex;
    flex-wrap: wrap;
    gap: 9px;
    margin-top: 15px;
}
.scan-btn {
    border: 0;
    border-radius: 8px;
    padding: 12px 17px;
    font-size: 10px;
    font-weight: 800;
    cursor: pointer;
}
.scan-btn-primary {
    background: #101d35;
    color: white;
}
.scan-btn-secondary {
    background: #f0f2f5;
    color: #263650;
}
.scan-input-label {
    display: block;
    color: #526078;
    font-size: 10px;
    font-weight: 800;
    margin: 20px 0 8px;
}
.scan-input {
    width: 100%;
    padding: 13px;
    border: 1px solid #e0e5ed;
    border-radius: 8px;
    outline: none;
    color: #263650;
    font-size: 11px;
}
.scan-input:focus {
    border-color: #b08d4b;
}
.scan-message {
    display: none;
    margin-top: 14px;
    padding: 12px;
    border-radius: 8px;
    font-size: 10px;
    line-height: 1.7;
}
.scan-message.error {
    display: block;
    background: #fff0f0;
    color: #a83e3e;
}
.scan-message.success {
    display: block;
    background: #eaf5ed;
    color: #34734d;
}
.scan-result {
    display: none;
    margin-top: 20px;
    border: 1px solid #e9edf3;
    border-radius: 10px;
    padding: 17px;
}
.scan-result h3 {
    color: #17243b;
    font-size: 14px;
    font-weight: 800;
    margin-bottom: 14px;
}
.scan-result-row {
    display: flex;
    justify-content: space-between;
    gap: 10px;
    padding: 10px 0;
    border-bottom: 1px solid #f0f2f5;
    font-size: 10px;
}
.scan-result-row span {
    color: #929cad;
}
.scan-result-row strong {
    color: #263650;
    text-align: right;
}
.scan-result-link {
    display: block;
    text-align: center;
    background: #101d35;
    color: white;
    text-decoration: none;
    border-radius: 8px;
    padding: 13px;
    margin-top: 15px;
    font-size: 10px;
    font-weight: 800;
}
.scan-guide {
    background: linear-gradient(145deg,#101d35,#2a4161);
    border-radius: 12px;
    padding: 22px;
    color: white;
    margin-bottom: 18px;
}
.scan-guide h3 {
    color: #e4ca91;
    font-size: 14px;
    margin-bottom: 12px;
}
.scan-guide p {
    color: #c8d1df;
    font-size: 10px;
    line-height: 1.9;
}
.scan-steps {
    display: flex;
    flex-direction: column;
    gap: 17px;
}
.scan-step {
    display: flex;
    gap: 12px;
    align-items: flex-start;
}
.scan-step-number {
    min-width: 27px;
    height: 27px;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #f7f2e6;
    color: #a17e3d;
    font-size: 10px;
    font-weight: 800;
}
.scan-step strong {
    display: block;
    color: #263650;
    font-size: 10px;
    margin-bottom: 5px;
}
.scan-step small {
    color: #929cad;
    font-size: 9px;
    line-height: 1.7;
}
@media(max-width:750px) {
    .scan-layout {
        grid-template-columns: 1fr;
    }
    .scan-title {
        font-size: 23px;
    }
}
</style>

<div class="scan-page">

    <div class="scan-breadcrumb">
        INVENTRA / FITUR SCAN BARCODE
    </div>

    <h1 class="scan-title">Scan Barcode Barang</h1>

    <p class="scan-subtitle">
        Temukan informasi barang inventaris dengan memindai barcode.
    </p>

    <div class="scan-layout">

        <section class="scan-card">

            <h2 class="scan-card-title">Pemindai Barcode</h2>

            <p class="scan-card-desc">
                Izinkan akses kamera, lalu arahkan barcode ke dalam area pemindaian.
            </p>

            <div id="reader"></div>

            <div class="scan-controls">
                <button type="button" class="scan-btn scan-btn-primary" id="startScan">
                    AKTIFKAN KAMERA
                </button>

                <button type="button" class="scan-btn scan-btn-secondary" id="stopScan">
                    MATIKAN KAMERA
                </button>
            </div>

            <label class="scan-input-label" for="kodeManual">
                ATAU MASUKKAN KODE BARANG SECARA MANUAL
            </label>

            <input
                type="text"
                id="kodeManual"
                class="scan-input"
                placeholder="Contoh: INV-001"
            >

            <div class="scan-controls">
                <button type="button" class="scan-btn scan-btn-primary" id="searchManual">
                    CARI BARANG
                </button>
            </div>

            <div id="scanMessage" class="scan-message"></div>

            <div id="scanResult" class="scan-result">
                <h3>Barang Ditemukan</h3>

                <div class="scan-result-row">
                    <span>Nama Barang</span>
                    <strong id="resultNama">-</strong>
                </div>

                <div class="scan-result-row">
                    <span>Kode Barang</span>
                    <strong id="resultKode">-</strong>
                </div>

                <div class="scan-result-row" id="resultUnitRow" style="display:none">
                    <span>Kode Unit</span>
                    <strong id="resultUnit">-</strong>
                </div>

                <div class="scan-result-row" id="resultUnitStatusRow" style="display:none">
                    <span>Status Unit</span>
                    <strong id="resultUnitStatus">-</strong>
                </div>

                <div class="scan-result-row">
                    <span>Kondisi</span>
                    <strong id="resultKondisi">-</strong>
                </div>

                <div class="scan-result-row">
                    <span>Unit Tersedia</span>
                    <strong id="resultStok">-</strong>
                </div>

                <a href="#" id="detailLink" class="scan-result-link">
                    LIHAT DETAIL BARANG →
                </a>
            </div>

        </section>

        <aside>

            <div class="scan-guide">
                <h3>PANDUAN PEMINDAIAN</h3>
                <p>
                    Gunakan kamera perangkat untuk membaca barcode.
                    Pastikan barcode terlihat jelas dan pencahayaan cukup.
                </p>
            </div>

            <section class="scan-card">

                <h2 class="scan-card-title">Cara Menggunakan</h2>

                <p class="scan-card-desc">
                    Ikuti langkah berikut untuk melakukan pemindaian.
                </p>

                <div class="scan-steps">

                    <div class="scan-step">
                        <div class="scan-step-number">01</div>
                        <div>
                            <strong>Aktifkan Kamera</strong>
                            <small>Tekan tombol aktifkan kamera dan izinkan akses kamera.</small>
                        </div>
                    </div>

                    <div class="scan-step">
                        <div class="scan-step-number">02</div>
                        <div>
                            <strong>Arahkan Barcode</strong>
                            <small>Posisikan barcode di depan kamera hingga terbaca.</small>
                        </div>
                    </div>

                    <div class="scan-step">
                        <div class="scan-step-number">03</div>
                        <div>
                            <strong>Lihat Hasil</strong>
                            <small>Informasi barang akan muncul secara otomatis.</small>
                        </div>
                    </div>

                    <div class="scan-step">
                        <div class="scan-step-number">04</div>
                        <div>
                            <strong>Lihat Detail</strong>
                            <small>Buka detail barang untuk melanjutkan pengajuan peminjaman.</small>
                        </div>
                    </div>

                </div>

            </section>

        </aside>

    </div>

</div>

</main>

<script src="https://unpkg.com/html5-qrcode"></script>

<script>
let scanner = null;
let sedangScan = false;
let sedangMencari = false;

const reader = document.getElementById('reader');
const message = document.getElementById('scanMessage');
const result = document.getElementById('scanResult');

function tampilPesan(teks, tipe) {
    message.textContent = teks;
    message.className = 'scan-message ' + tipe;
}

async function cariBarang(kode) {
    kode = String(kode || '').trim();

    if (!kode || sedangMencari) return;

    sedangMencari = true;
    result.style.display = 'none';
    tampilPesan('Sedang mencari data barang...', 'success');

    try {
        const response = await fetch(
            'scan_barcode.php?ajax=1&kode=' + encodeURIComponent(kode)
        );

        const data = await response.json();

        if (!data.success) {
            throw new Error(data.message || 'Barang tidak ditemukan.');
        }

        const barang = data.barang;

        document.getElementById('resultNama').textContent = barang.nama_barang;
        document.getElementById('resultKode').textContent = barang.kode_barang;
        const unitRow = document.getElementById('resultUnitRow');
        const unitStatusRow = document.getElementById('resultUnitStatusRow');
        unitRow.style.display = barang.unit_scan ? 'flex' : 'none';
        unitStatusRow.style.display = barang.unit_scan ? 'flex' : 'none';
        document.getElementById('resultUnit').textContent = barang.kode_unit || '-';
        document.getElementById('resultUnitStatus').textContent = barang.status_unit || '-';
        document.getElementById('resultKondisi').textContent = barang.kondisi;
        document.getElementById('resultStok').textContent =
            barang.stok_tersedia + ' unit';

        document.getElementById('detailLink').href =
            'detail_barang.php?id=' + encodeURIComponent(barang.id_barang);

        result.style.display = 'block';
        tampilPesan('Barang berhasil ditemukan.', 'success');

        if (sedangScan && scanner) {
            await scanner.stop();
            sedangScan = false;
        }

    } catch (error) {
        tampilPesan(error.message, 'error');
    } finally {
        sedangMencari = false;
    }
}

document.getElementById('startScan').addEventListener('click', async function() {
    if (sedangScan) return;

    try {
        if (typeof Html5Qrcode === 'undefined') {
            throw new Error('Library pemindai belum berhasil dimuat. Periksa koneksi internet.');
        }

        scanner = new Html5Qrcode('reader');

        await scanner.start(
            { facingMode: 'environment' },
            {
                fps: 10,
                qrbox: { width: 230, height: 150 },
                aspectRatio: 1.5
            },
            async function(decodedText) {
                if (sedangMencari) return;
                document.getElementById('kodeManual').value = decodedText;
                await cariBarang(decodedText);
            },
            function() {}
        );

        sedangScan = true;
        tampilPesan('Kamera aktif. Arahkan ke barcode barang.', 'success');

    } catch (error) {
        tampilPesan(
            'Kamera tidak dapat diaktifkan. Pastikan izin kamera diberikan dan gunakan localhost.',
            'error'
        );
    }
});

document.getElementById('stopScan').addEventListener('click', async function() {
    if (scanner && sedangScan) {
        try {
            await scanner.stop();
            sedangScan = false;
            tampilPesan('Kamera berhasil dimatikan.', 'success');
        } catch (error) {
            tampilPesan('Kamera tidak dapat dimatikan.', 'error');
        }
    }
});

document.getElementById('searchManual').addEventListener('click', function() {
    cariBarang(document.getElementById('kodeManual').value);
});

document.getElementById('kodeManual').addEventListener('keydown', function(event) {
    if (event.key === 'Enter') {
        cariBarang(this.value);
    }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
