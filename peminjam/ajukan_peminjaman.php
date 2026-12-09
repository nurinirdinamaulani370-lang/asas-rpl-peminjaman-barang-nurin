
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

$page_title = 'Ajukan Peminjaman';

$id_user = (int) $_SESSION['id_user'];
$nama_user = $_SESSION['nama_lengkap'] ?? 'Peminjam';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$pesan_error = '';
$daftar_barang = [];
$barang_terpilih = (int) ($_GET['id_barang'] ?? 0);
$jumlahUnitAktif = 0;

function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// Proses pengajuan
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $pesan_error = 'Permintaan tidak valid. Silakan muat ulang halaman.';
    } else {

        $id_barang = (int) ($_POST['id_barang'] ?? 0);
        $jumlah = (int) ($_POST['jumlah'] ?? 0);
        $tgl_pinjam = $_POST['tgl_pinjam'] ?? '';
        $tgl_kembali = $_POST['tgl_kembali_rencana'] ?? '';
        $catatan = trim($_POST['catatan'] ?? '');

        $tanggal_pinjam = DateTime::createFromFormat('Y-m-d', $tgl_pinjam);
        $tanggal_kembali = DateTime::createFromFormat('Y-m-d', $tgl_kembali);

        if ($id_barang < 1 || $jumlah < 1) {
            $pesan_error = 'Silakan pilih barang dan jumlah yang benar.';
        } elseif (!$tanggal_pinjam || $tanggal_pinjam->format('Y-m-d') !== $tgl_pinjam ||
            !$tanggal_kembali || $tanggal_kembali->format('Y-m-d') !== $tgl_kembali) {
            $pesan_error = 'Tanggal peminjaman tidak valid.';
        } elseif ($tgl_pinjam < date('Y-m-d')) {
            $pesan_error = 'Tanggal peminjaman tidak boleh sebelum hari ini.';
        } elseif ($tgl_kembali <= $tgl_pinjam) {
            $pesan_error = 'Tanggal pengembalian harus setelah tanggal peminjaman.';
        } elseif (strlen($catatan) > 1000) {
            $pesan_error = 'Catatan maksimal 1000 karakter.';
        } else {

            try {
                $pdo->beginTransaction();

                // Pastikan barang benar-benar ada
                $stmtBarang = $pdo->prepare("
                    SELECT id_barang, nama_barang
                    FROM barang
                    WHERE id_barang = ?
                    LIMIT 1
                ");
                $stmtBarang->execute([$id_barang]);
                $dataBarang = $stmtBarang->fetch();

                if (!$dataBarang) {
                    throw new Exception('Barang tidak ditemukan.');
                }

                $kunciPeminjam = $pdo->prepare("
                    SELECT id_user
                    FROM users
                    WHERE id_user = ?
                    FOR UPDATE
                ");
                $kunciPeminjam->execute([$id_user]);

                if (!$kunciPeminjam->fetchColumn()) {
                    throw new Exception('Akun peminjam tidak ditemukan.');
                }

                $hitungUnitAktif = $pdo->prepare("
                    SELECT COUNT(*)
                    FROM detail_peminjaman dp
                    INNER JOIN peminjaman p ON p.id_peminjaman = dp.id_peminjaman
                    WHERE p.id_user = ?
                    AND p.status IN ('menunggu', 'disetujui')
                ");
                $hitungUnitAktif->execute([$id_user]);
                $jumlahUnitAktif = (int) $hitungUnitAktif->fetchColumn();

                if ($jumlahUnitAktif + $jumlah > 3) {
                    throw new Exception(
                        'Batas maksimal 3 unit dalam pengajuan menunggu atau peminjaman aktif. ' .
                        'Saat ini Anda menggunakan ' . $jumlahUnitAktif . ' unit.'
                    );
                }

                // Ambil unit yang tersedia dan belum masuk pengajuan aktif
                $sqlUnit = "
                    SELECT ub.id_unit
                    FROM unit_barang ub
                    WHERE ub.id_barang = ?
                    AND ub.status = 'tersedia'
                    AND NOT EXISTS (
                        SELECT 1
                        FROM detail_peminjaman dp
                        INNER JOIN peminjaman p
                            ON p.id_peminjaman = dp.id_peminjaman
                        WHERE dp.id_unit = ub.id_unit
                        AND p.status IN ('menunggu', 'disetujui')
                    )
                    ORDER BY ub.id_unit ASC
                    LIMIT " . (int) $jumlah . "
                    FOR UPDATE
                ";

                $stmtUnit = $pdo->prepare($sqlUnit);
                $stmtUnit->execute([$id_barang]);
                $unitTersedia = $stmtUnit->fetchAll(PDO::FETCH_COLUMN);

                if (count($unitTersedia) < $jumlah) {
                    throw new Exception(
                        'Stok yang tersedia tidak mencukupi. Silakan kurangi jumlah peminjaman.'
                    );
                }

                // Simpan data pengajuan
                $stmtPinjam = $pdo->prepare("
                    INSERT INTO peminjaman
                    (
                        id_user,
                        id_petugas,
                        tgl_pengajuan,
                        tgl_pinjam,
                        tgl_kembali_rencana,
                        status,
                        catatan
                    )
                    VALUES (?, NULL, NOW(), ?, ?, 'menunggu', ?)
                ");

                $stmtPinjam->execute([
                    $id_user,
                    $tgl_pinjam,
                    $tgl_kembali,
                    $catatan
                ]);

                $id_peminjaman = (int) $pdo->lastInsertId();

                // Simpan unit barang yang diajukan
                $stmtDetail = $pdo->prepare("
                    INSERT INTO detail_peminjaman
                    (id_peminjaman, id_unit)
                    VALUES (?, ?)
                ");

                foreach ($unitTersedia as $id_unit) {
                    $stmtDetail->execute([
                        $id_peminjaman,
                        $id_unit
                    ]);
                }

                $pdo->commit();

                unset($_SESSION['csrf_token']);
                header('Location: riwayat.php?berhasil=1');
                exit;

            } catch (Throwable $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                $pesan_error = $e instanceof PDOException
                    ? 'Pengajuan belum berhasil disimpan. Periksa kembali struktur database.'
                    : $e->getMessage();
            }
        }
    }
}

$hitungUnitAktif = $pdo->prepare("
    SELECT COUNT(*)
    FROM detail_peminjaman dp
    INNER JOIN peminjaman p ON p.id_peminjaman = dp.id_peminjaman
    WHERE p.id_user = ?
    AND p.status IN ('menunggu', 'disetujui')
");
$hitungUnitAktif->execute([$id_user]);
$jumlahUnitAktif = (int) $hitungUnitAktif->fetchColumn();
$sisaKuota = max(0, 3 - $jumlahUnitAktif);

// Ambil barang beserta jumlah unit yang dapat diajukan
try {
    $stmtBarang = $pdo->query("
        SELECT
            b.id_barang,
            b.kode_barang,
            b.nama_barang,
            b.kondisi,
            COUNT(ub.id_unit) AS stok_tersedia
        FROM barang b
        LEFT JOIN unit_barang ub
            ON ub.id_barang = b.id_barang
            AND ub.status = 'tersedia'
            AND NOT EXISTS (
                SELECT 1
                FROM detail_peminjaman dp
                INNER JOIN peminjaman p
                    ON p.id_peminjaman = dp.id_peminjaman
                WHERE dp.id_unit = ub.id_unit
                AND p.status IN ('menunggu', 'disetujui')
            )
        GROUP BY
            b.id_barang,
            b.kode_barang,
            b.nama_barang,
            b.kondisi
        ORDER BY b.nama_barang ASC
    ");

    $daftar_barang = $stmtBarang->fetchAll();

} catch (PDOException $e) {
    $pesan_error = 'Daftar barang gagal dimuat. Periksa tabel barang dan unit_barang.';
}

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<main class="main-content">

<style>
    .loan-page {
        max-width: 1150px;
        margin: auto;
    }

    .loan-breadcrumb {
        color: #b08d4b;
        font-size: 10px;
        font-weight: 800;
        letter-spacing: 1.6px;
        margin-bottom: 12px;
    }

    .loan-title {
        color: #101d35;
        font-size: 28px;
        font-weight: 800;
        margin: 0;
    }

    .loan-subtitle {
        color: #8792a3;
        font-size: 11px;
        margin-top: 9px;
        line-height: 1.7;
    }

    .loan-banner {
        margin: 25px 0;
        padding: 25px 28px;
        background: linear-gradient(110deg, #101d35, #263e60);
        border-radius: 13px;
        color: white;
    }

    .loan-banner h2 {
        color: white;
        font-size: 17px;
        margin-bottom: 8px;
    }

    .loan-banner p {
        color: #c4cede;
        font-size: 10px;
        line-height: 1.8;
    }

    .loan-card {
        background: white;
        border: 1px solid #e9edf3;
        border-radius: 13px;
        padding: 28px;
        box-shadow: 0 7px 25px rgba(16,29,53,.045);
    }

    .loan-card-heading {
        padding-bottom: 20px;
        margin-bottom: 24px;
        border-bottom: 1px solid #edf0f4;
    }

    .loan-card-heading h2 {
        color: #101d35;
        font-size: 16px;
        font-weight: 800;
    }

    .loan-card-heading p {
        color: #8792a3;
        font-size: 10px;
        margin-top: 7px;
    }

    .loan-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 20px;
    }

    .loan-field {
        margin-bottom: 20px;
    }

    .loan-field.full {
        grid-column: 1 / -1;
    }

    .loan-field label {
        display: block;
        color: #26354d;
        font-size: 10px;
        font-weight: 800;
        margin-bottom: 9px;
    }

    .loan-field input,
    .loan-field select,
    .loan-field textarea {
        width: 100%;
        min-height: 45px;
        padding: 12px 14px;
        background: #fff;
        color: #344158;
        border: 1px solid #e5e9ef;
        border-radius: 8px;
        outline: none;
        font-size: 11px;
        font-family: inherit;
    }

    .loan-field textarea {
        min-height: 105px;
        resize: vertical;
    }

    .loan-field input:focus,
    .loan-field select:focus,
    .loan-field textarea:focus {
        border-color: #d5b36a;
        box-shadow: 0 0 0 3px rgba(213,179,106,.12);
    }

    .loan-help {
        color: #929cad;
        font-size: 9px;
        margin-top: 7px;
        line-height: 1.6;
    }

    .loan-alert {
        padding: 14px 16px;
        margin-bottom: 20px;
        border-radius: 8px;
        background: #fff1f1;
        border: 1px solid #f0d1d1;
        color: #b83f3f;
        font-size: 11px;
    }

    .loan-info {
        padding: 15px;
        background: #f8f6ef;
        border: 1px solid #eee5d1;
        border-radius: 9px;
        color: #806b3f;
        font-size: 10px;
        line-height: 1.8;
        margin-bottom: 23px;
    }

    .loan-actions {
        display: flex;
        justify-content: flex-end;
        gap: 10px;
        padding-top: 20px;
        border-top: 1px solid #edf0f4;
    }

    .loan-btn {
        min-height: 43px;
        padding: 0 20px;
        border: none;
        border-radius: 8px;
        display: inline-flex;
        justify-content: center;
        align-items: center;
        font-size: 10px;
        font-weight: 800;
        cursor: pointer;
        text-decoration: none;
    }

    .loan-btn-cancel {
        background: #f0f2f5;
        color: #536078;
    }

    .loan-btn-submit {
        background: #101d35;
        color: white;
    }

    .loan-btn-submit:hover {
        background: #293e5e;
        color: white;
    }

    @media(max-width: 650px) {
        .loan-grid {
            grid-template-columns: 1fr;
            gap: 0;
        }

        .loan-card {
            padding: 19px;
        }

        .loan-title {
            font-size: 23px;
        }

        .loan-actions {
            flex-direction: column-reverse;
        }

        .loan-btn {
            width: 100%;
        }
    }
</style>

<div class="loan-page">

    <div class="loan-breadcrumb">
        INVENTRA / TRANSAKSI PEMINJAMAN
    </div>

    <h1 class="loan-title">Ajukan Peminjaman</h1>

    <p class="loan-subtitle">
        Lengkapi formulir untuk mengajukan peminjaman barang laboratorium.
    </p>

    <section class="loan-banner">
        <h2>Formulir Pengajuan Peminjaman</h2>
        <p>
            Pastikan barang, jumlah unit, dan tanggal peminjaman sudah benar
            sebelum mengirim pengajuan.
        </p>
    </section>

    <?php if ($pesan_error !== ''): ?>
        <div class="loan-alert">
            <?= e($pesan_error) ?>
        </div>
    <?php endif; ?>

    <section class="loan-card">

        <div class="loan-card-heading">
            <h2>Informasi Peminjaman</h2>
            <p>Isi seluruh informasi yang diperlukan di bawah ini.</p>
        </div>

        <div class="loan-info">
            <strong>Informasi:</strong>
            Pengajuan akan masuk ke status menunggu sampai diperiksa oleh petugas.
            Unit yang sudah masuk pengajuan aktif tidak ditawarkan kembali.
            Batas setiap peminjam adalah 3 unit yang masih menunggu persetujuan atau sedang dipinjam
            (terpakai <?= $jumlahUnitAktif ?>/3).
        </div>

        <?php if ($sisaKuota === 0): ?>
            <div class="loan-alert">
                Batas maksimal 3 unit sudah tercapai. Selesaikan atau tunggu proses peminjaman aktif sebelum mengajukan lagi.
            </div>
        <?php endif; ?>

        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($_SESSION['csrf_token']) ?>"
            >

            <div class="loan-grid">

                <div class="loan-field full">
                    <label>Nama Peminjam</label>
                    <input
                        type="text"
                        value="<?= e($nama_user) ?>"
                        readonly
                    >
                </div>

                <div class="loan-field full">
                    <label for="id_barang">Pilih Barang *</label>

                    <select name="id_barang" id="id_barang" required>
                        <option value="">-- Pilih Barang --</option>

                        <?php foreach ($daftar_barang as $item): ?>

                            <?php
                            $stok = (int) $item['stok_tersedia'];
                            $selected = $barang_terpilih === (int)$item['id_barang'];
                            ?>

                            <option
                                value="<?= (int)$item['id_barang'] ?>"
                                data-stok="<?= $stok ?>"
                                <?= $selected ? 'selected' : '' ?>
                                <?= $stok < 1 ? 'disabled' : '' ?>
                            >
                                <?= e($item['nama_barang']) ?>
                                (<?= e($item['kode_barang'] ?? '-') ?>)
                                - Stok: <?= $stok ?>
                                <?= $stok < 1 ? '- HABIS' : '' ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                    <p class="loan-help" id="stok-info">
                        Pilih barang untuk melihat stok yang tersedia.
                    </p>
                </div>

                <div class="loan-field">
                    <label for="jumlah">Jumlah Unit *</label>
                    <input
                        type="number"
                        name="jumlah"
                        id="jumlah"
                        min="1"
                        max="<?= $sisaKuota ?>"
                        value="1"
                        required
                        <?= $sisaKuota === 0 ? 'disabled' : '' ?>
                    >
                    <p class="loan-help">Masukkan jumlah barang yang ingin dipinjam. Sisa kuota: <?= $sisaKuota ?> unit.</p>
                </div>

                <div class="loan-field">
                    <label for="tgl_pinjam">Tanggal Peminjaman *</label>
                    <input
                        type="date"
                        name="tgl_pinjam"
                        id="tgl_pinjam"
                        min="<?= date('Y-m-d') ?>"
                        value="<?= date('Y-m-d') ?>"
                        required
                    >
                </div>

                <div class="loan-field">
                    <label for="tgl_kembali_rencana">Rencana Pengembalian *</label>
                    <input
                        type="date"
                        name="tgl_kembali_rencana"
                        id="tgl_kembali_rencana"
                        min="<?= date('Y-m-d', strtotime('+1 day')) ?>"
                        value="<?= date('Y-m-d', strtotime('+1 day')) ?>"
                        required
                    >
                </div>

                <div class="loan-field full">
                    <label for="catatan">Tujuan / Catatan Peminjaman</label>
                    <textarea
                        name="catatan"
                        id="catatan"
                        maxlength="1000"
                        placeholder="Tuliskan tujuan penggunaan barang..."
                    ></textarea>
                </div>

            </div>

            <div class="loan-actions">
                <a href="daftar_barang.php" class="loan-btn loan-btn-cancel">
                    BATAL
                </a>

                <button type="submit" class="loan-btn loan-btn-submit" <?= $sisaKuota === 0 ? 'disabled' : '' ?>>
                    KIRIM PENGAJUAN →
                </button>
            </div>

        </form>

    </section>

</div>

<script>
const pilihanBarang = document.getElementById('id_barang');
const jumlahInput = document.getElementById('jumlah');
const stokInfo = document.getElementById('stok-info');
const kuotaSisa = <?= $sisaKuota ?>;

function perbaruiStok() {
    const option = pilihanBarang.options[pilihanBarang.selectedIndex];

    if (!option || !option.value) {
        stokInfo.textContent = 'Pilih barang untuk melihat stok yang tersedia.';
        jumlahInput.max = kuotaSisa;
        return;
    }

    const stok = parseInt(option.dataset.stok || '0', 10);
    const maksimum = Math.min(stok, kuotaSisa);

    stokInfo.textContent = 'Stok tersedia: ' + stok + ' unit. Maksimal sesuai kuota: ' + maksimum + ' unit.';
    jumlahInput.max = maksimum;

    if (parseInt(jumlahInput.value || '1', 10) > maksimum && maksimum > 0) {
        jumlahInput.value = maksimum;
    }
}

pilihanBarang.addEventListener('change', perbaruiStok);

perbaruiStok();

document.querySelector('form').addEventListener('submit', function(event) {
    const option = pilihanBarang.options[pilihanBarang.selectedIndex];

    if (!option || !option.value) {
        event.preventDefault();
        alert('Silakan pilih barang terlebih dahulu.');
        return;
    }

    const stok = parseInt(option.dataset.stok || '0', 10);
    const jumlah = parseInt(jumlahInput.value || '0', 10);

    if (jumlah < 1 || jumlah > stok) {
        event.preventDefault();
        alert('Jumlah peminjaman melebihi stok yang tersedia.');
    }
});
</script>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
