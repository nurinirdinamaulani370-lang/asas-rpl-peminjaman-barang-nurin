
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['id_user']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: ../login.php');
    exit;
}

$page_title = 'Data Barang';
$pesan = '';
$jenis_pesan = 'success';

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Deteksi kolom opsional agar kode menyesuaikan database
$kolomBarang = $pdo->query("SHOW COLUMNS FROM barang")->fetchAll(PDO::FETCH_COLUMN);

$adaBarcode = in_array('barcode', $kolomBarang);
$adaStok = in_array('stok', $kolomBarang);
$adaFoto = in_array('foto', $kolomBarang);
$adaKeterangan = in_array('keterangan', $kolomBarang);
$adaKategori = in_array('id_kategori', $kolomBarang);

$kolomWajib = ['id_barang', 'nama_barang', 'kode_barang', 'kondisi'];

foreach ($kolomWajib as $kolom) {
    if (!in_array($kolom, $kolomBarang)) {
        die('Kolom ' . e($kolom) . ' tidak ditemukan pada tabel barang.');
    }
}

// Tambah barang
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'tambah') {
    $nama = trim($_POST['nama_barang'] ?? '');
    $kode = trim($_POST['kode_barang'] ?? '');
    $kondisi = trim($_POST['kondisi'] ?? 'Baik');

    $barcode = trim($_POST['barcode'] ?? '');
    $stok = max(0, (int)($_POST['stok'] ?? 0));
    $keterangan = trim($_POST['keterangan'] ?? '');
    $idKategori = (int)($_POST['id_kategori'] ?? 0);

    if ($nama === '' || $kode === '') {
        $pesan = 'Nama dan kode barang wajib diisi.';
        $jenis_pesan = 'error';
    } else {
        try {
            $fields = ['nama_barang', 'kode_barang', 'kondisi'];
            $values = [$nama, $kode, $kondisi];

            if ($adaBarcode) {
                $fields[] = 'barcode';
                $values[] = $barcode !== '' ? $barcode : null;
            }

            if ($adaStok) {
                $fields[] = 'stok';
                $values[] = $stok;
            }

            if ($adaKeterangan) {
                $fields[] = 'keterangan';
                $values[] = $keterangan;
            }

            if ($adaKategori) {
                $fields[] = 'id_kategori';
                $values[] = $idKategori > 0 ? $idKategori : null;
            }

            $placeholders = implode(',', array_fill(0, count($fields), '?'));
            $fieldSql = implode(',', array_map(fn($f) => "`$f`", $fields));

            $sql = "INSERT INTO barang ($fieldSql) VALUES ($placeholders)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($values);

            $pesan = 'Barang berhasil ditambahkan.';
        } catch (PDOException $ex) {
            $pesan = 'Gagal menambahkan barang. Periksa kode barang atau data yang dimasukkan.';
            $jenis_pesan = 'error';
            error_log($ex->getMessage());
        }
    }
}

// Hapus barang
if (isset($_GET['hapus'])) {
    $id = (int)$_GET['hapus'];

    try {
        $stmt = $pdo->prepare("DELETE FROM barang WHERE id_barang = ?");
        $stmt->execute([$id]);

        $pesan = 'Barang berhasil dihapus.';
    } catch (PDOException $ex) {
        $pesan = 'Barang tidak dapat dihapus karena masih memiliki data terkait.';
        $jenis_pesan = 'error';
        error_log($ex->getMessage());
    }
}

// Data kategori jika tersedia
$kategori = [];

if ($adaKategori && $pdo->query("SHOW TABLES LIKE 'kategori'")->fetchColumn()) {
    $kategori = $pdo->query("
        SELECT id_kategori, nama_kategori
        FROM kategori
        ORDER BY nama_kategori
    ")->fetchAll();
}

// Pencarian dan filter
$cari = trim($_GET['cari'] ?? '');
$filterKondisi = trim($_GET['kondisi'] ?? '');

$sql = "
    SELECT b.*
    FROM barang b
    WHERE 1=1
";

$params = [];

if ($cari !== '') {
    $sql .= " AND (b.nama_barang LIKE ? OR b.kode_barang LIKE ?";
    $params[] = "%$cari%";
    $params[] = "%$cari%";

    if ($adaBarcode) {
        $sql .= " OR b.barcode LIKE ?";
        $params[] = "%$cari%";
    }

    $sql .= ")";
}

if ($filterKondisi !== '') {
    $sql .= " AND b.kondisi = ?";
    $params[] = $filterKondisi;
}

$sql .= " ORDER BY b.id_barang DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$barang = $stmt->fetchAll();

// Statistik
$totalBarang = (int)$pdo->query("SELECT COUNT(*) FROM barang")->fetchColumn();

$totalUnit = 0;
$unitTersedia = 0;
$unitDipinjam = 0;

if ($pdo->query("SHOW TABLES LIKE 'unit_barang'")->fetchColumn()) {
    $totalUnit = (int)$pdo->query("SELECT COUNT(*) FROM unit_barang")->fetchColumn();

    $unitTersedia = (int)$pdo->query("
        SELECT COUNT(*) FROM unit_barang WHERE status = 'tersedia'
    ")->fetchColumn();

    $unitDipinjam = (int)$pdo->query("
        SELECT COUNT(*) FROM unit_barang WHERE status = 'dipinjam'
    ")->fetchColumn();
}

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<style>
.main-content {
    background: #f4f6fa;
    min-height: 100vh;
    padding: 30px;
    flex: 1;
    min-width: 0;
}

.inventory-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    margin-bottom: 28px;
}

.inventory-heading h1 {
    color: #17243b;
    font-size: 29px;
    margin: 7px 0;
    font-weight: 800;
}

.inventory-heading p {
    color: #8791a3;
    margin: 0;
    font-size: 13px;
}

.inventory-breadcrumb {
    color: #b18a42;
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 1.5px;
}

.inventory-date {
    background: white;
    border: 1px solid #e8ebf1;
    padding: 13px 18px;
    border-radius: 12px;
    color: #526078;
    font-size: 12px;
}

.inventory-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 18px;
    margin-bottom: 25px;
}

.inventory-stat {
    background: white;
    border: 1px solid #edf0f5;
    border-radius: 17px;
    padding: 23px;
    box-shadow: 0 7px 25px rgba(25, 39, 64, .035);
    position: relative;
    overflow: hidden;
}

.inventory-stat:after {
    content: "";
    position: absolute;
    right: -22px;
    top: -25px;
    width: 90px;
    height: 90px;
    border-radius: 50%;
    background: rgba(193, 157, 91, .09);
}

.inventory-stat-label {
    font-size: 12px;
    color: #8993a5;
    font-weight: 600;
}

.inventory-stat-value {
    color: #17243b;
    font-size: 30px;
    font-weight: 800;
    margin: 12px 0 5px;
}

.inventory-stat-note {
    color: #a0a8b6;
    font-size: 11px;
}

.inventory-stat-icon {
    float: right;
    width: 43px;
    height: 43px;
    display: grid;
    place-items: center;
    border-radius: 13px;
    background: #f8f3e9;
    color: #b18a42;
    font-size: 20px;
}

.inventory-panel {
    background: white;
    border: 1px solid #e9edf3;
    border-radius: 17px;
    padding: 25px;
    margin-bottom: 23px;
    box-shadow: 0 7px 25px rgba(25, 39, 64, .035);
}

.inventory-panel-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 23px;
}

.inventory-panel-heading h2 {
    color: #17243b;
    font-size: 17px;
    margin: 0 0 6px;
    font-weight: 800;
}

.inventory-panel-heading p {
    color: #9aa3b2;
    font-size: 12px;
    margin: 0;
}

.inventory-tag {
    background: #f8f3e9;
    color: #a27c37;
    padding: 8px 13px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 800;
}

.inventory-form {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 18px;
}

.inventory-field {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.inventory-field label {
    color: #4d5a70;
    font-size: 12px;
    font-weight: 700;
}

.inventory-field input,
.inventory-field select,
.inventory-field textarea {
    width: 100%;
    box-sizing: border-box;
    padding: 13px 14px;
    border: 1px solid #e5e9f0;
    border-radius: 10px;
    background: #fbfcfe;
    color: #26354d;
    outline: none;
    font-size: 13px;
}

.inventory-field input:focus,
.inventory-field select:focus,
.inventory-field textarea:focus {
    border-color: #c5a35f;
    box-shadow: 0 0 0 3px rgba(197, 163, 95, .12);
}

.inventory-field textarea {
    min-height: 85px;
    resize: vertical;
}

.inventory-field.full {
    grid-column: 1 / -1;
}

.inventory-submit {
    background: #17243b;
    border: 0;
    color: white;
    padding: 14px 22px;
    border-radius: 10px;
    font-size: 12px;
    font-weight: 800;
    cursor: pointer;
    transition: .2s;
}

.inventory-submit:hover {
    background: #263b5e;
    transform: translateY(-1px);
}

.inventory-toolbar {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 20px;
}

.inventory-search {
    display: flex;
    gap: 9px;
    flex: 1;
    min-width: 220px;
}

.inventory-search input,
.inventory-toolbar select {
    border: 1px solid #e5e9f0;
    background: #fbfcfe;
    padding: 12px 14px;
    border-radius: 10px;
    font-size: 12px;
    color: #526078;
}

.inventory-search input {
    flex: 1;
    min-width: 0;
}

.inventory-search button {
    background: #17243b;
    color: white;
    border: 0;
    border-radius: 10px;
    padding: 0 19px;
    cursor: pointer;
    font-size: 12px;
    font-weight: 700;
}

.inventory-table-wrap {
    width: 100%;
    overflow-x: auto;
}

.inventory-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 720px;
}

.inventory-table th {
    background: #f7f8fb;
    color: #8993a5;
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: .7px;
    padding: 15px 13px;
    text-align: left;
    white-space: nowrap;
}

.inventory-table td {
    border-bottom: 1px solid #f0f2f6;
    padding: 17px 13px;
    color: #526078;
    font-size: 12px;
}

.inventory-table tbody tr:hover {
    background: #fcfcfd;
}

.inventory-number {
    width: 33px;
    height: 33px;
    display: grid;
    place-items: center;
    background: #f8f3e9;
    color: #a27c37;
    border-radius: 9px;
    font-weight: 800;
}

.inventory-name {
    color: #26354d;
    font-weight: 800;
}

.inventory-code {
    color: #8993a5;
    font-size: 11px;
    margin-top: 5px;
}

.inventory-condition {
    display: inline-block;
    padding: 7px 10px;
    background: #eaf5ee;
    color: #43835a;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 800;
}

.inventory-condition.bad {
    background: #fff2e7;
    color: #b47739;
}

.inventory-condition.danger {
    background: #fdecec;
    color: #c45b5b;
}

.inventory-action {
    display: inline-block;
    text-decoration: none;
    padding: 8px 11px;
    border-radius: 8px;
    font-size: 10px;
    font-weight: 800;
}

.inventory-delete {
    background: #fff0f0;
    color: #c65d5d;
}

.inventory-alert {
    padding: 14px 17px;
    border-radius: 11px;
    margin-bottom: 20px;
    font-size: 12px;
    font-weight: 700;
}

.inventory-alert.success {
    background: #eaf6ee;
    color: #398353;
}

.inventory-alert.error {
    background: #fff0f0;
    color: #bd5151;
}

.inventory-empty {
    text-align: center;
    padding: 45px 15px !important;
    color: #9aa3b2 !important;
}

.inventory-empty-icon {
    font-size: 32px;
    margin-bottom: 9px;
}

@media(max-width: 1050px) {
    .inventory-stats {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 650px) {
    .main-content {
        padding: 18px;
    }

    .inventory-heading {
        align-items: flex-start;
        flex-direction: column;
    }

    .inventory-stats {
        grid-template-columns: 1fr 1fr;
        gap: 10px;
    }

    .inventory-stat {
        padding: 16px;
    }

    .inventory-stat-value {
        font-size: 24px;
    }

    .inventory-form {
        grid-template-columns: 1fr;
    }

    .inventory-field.full {
        grid-column: auto;
    }

    .inventory-panel {
        padding: 17px;
    }
}
</style>

<main class="main-content">

    <div class="inventory-heading">
        <div>
            <div class="inventory-breadcrumb">INVENTRA / MANAJEMEN INVENTARIS / DATA BARANG</div>
            <h1>Data Barang</h1>
            <p>Kelola dan pantau seluruh inventaris laboratorium dalam satu tempat.</p>
        </div>

        <div class="inventory-date">
            ◷ <?= date('d F Y') ?>
        </div>
    </div>

    <?php if ($pesan !== ''): ?>
        <div class="inventory-alert <?= $jenis_pesan ?>">
            <?= e($pesan) ?>
        </div>
    <?php endif; ?>

    <section class="inventory-stats">

        <div class="inventory-stat">
            <div class="inventory-stat-icon">▦</div>
            <div class="inventory-stat-label">Total Jenis Barang</div>
            <div class="inventory-stat-value"><?= number_format($totalBarang) ?></div>
            <div class="inventory-stat-note">Barang terdaftar di sistem</div>
        </div>

        <div class="inventory-stat">
            <div class="inventory-stat-icon">▣</div>
            <div class="inventory-stat-label">Total Unit Aset</div>
            <div class="inventory-stat-value"><?= number_format($totalUnit) ?></div>
            <div class="inventory-stat-note">Seluruh unit inventaris</div>
        </div>

        <div class="inventory-stat">
            <div class="inventory-stat-icon">✓</div>
            <div class="inventory-stat-label">Unit Tersedia</div>
            <div class="inventory-stat-value"><?= number_format($unitTersedia) ?></div>
            <div class="inventory-stat-note">Siap untuk dipinjam</div>
        </div>

        <div class="inventory-stat">
            <div class="inventory-stat-icon">↗</div>
            <div class="inventory-stat-label">Unit Dipinjam</div>
            <div class="inventory-stat-value"><?= number_format($unitDipinjam) ?></div>
            <div class="inventory-stat-note">Sedang digunakan</div>
        </div>

    </section>

    <section class="inventory-panel">

        <div class="inventory-panel-heading">
            <div>
                <h2>Tambah Barang Baru</h2>
                <p>Lengkapi informasi inventaris yang akan dimasukkan.</p>
            </div>
            <span class="inventory-tag">FORM INVENTARIS</span>
        </div>

        <form method="POST" class="inventory-form">
            <input type="hidden" name="aksi" value="tambah">

            <div class="inventory-field">
                <label>Nama Barang *</label>
                <input type="text" name="nama_barang" placeholder="Contoh: Laptop Lenovo ThinkPad" required>
            </div>

            <div class="inventory-field">
                <label>Kode Barang *</label>
                <input type="text" name="kode_barang" placeholder="Contoh: INV-LAB-001" required>
            </div>

            <?php if ($adaBarcode): ?>
                <div class="inventory-field">
                    <label>Barcode</label>
                    <input type="text" name="barcode" placeholder="Masukkan kode barcode">
                </div>
            <?php endif; ?>

            <?php if ($adaKategori): ?>
                <div class="inventory-field">
                    <label>Kategori Barang</label>
                    <select name="id_kategori">
                        <option value="0">Pilih kategori</option>
                        <?php foreach ($kategori as $k): ?>
                            <option value="<?= (int)$k['id_kategori'] ?>">
                                <?= e($k['nama_kategori']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <div class="inventory-field">
                <label>Kondisi Barang</label>
                <select name="kondisi">
                    <option value="Baik">Baik</option>
                    <option value="Rusak Ringan">Rusak Ringan</option>
                    <option value="Rusak Berat">Rusak Berat</option>
                </select>
            </div>

            <?php if ($adaStok): ?>
                <div class="inventory-field">
                    <label>Stok Barang</label>
                    <input type="number" name="stok" min="0" value="0">
                </div>
            <?php endif; ?>

            <?php if ($adaKeterangan): ?>
                <div class="inventory-field full">
                    <label>Keterangan</label>
                    <textarea name="keterangan" placeholder="Tambahkan keterangan barang..."></textarea>
                </div>
            <?php endif; ?>

            <div class="inventory-field full">
                <button type="submit" class="inventory-submit">
                    + SIMPAN BARANG
                </button>
            </div>
        </form>

    </section>

    <section class="inventory-panel">

        <div class="inventory-panel-heading">
            <div>
                <h2>Daftar Inventaris Barang</h2>
                <p>Daftar seluruh barang yang tersimpan dalam database.</p>
            </div>
            <span class="inventory-tag"><?= count($barang) ?> DATA</span>
        </div>

        <form method="GET" class="inventory-toolbar">

            <div class="inventory-search">
                <input
                    type="text"
                    name="cari"
                    value="<?= e($cari) ?>"
                    placeholder="Cari nama, kode, atau barcode barang..."
                >
                <button type="submit">Cari</button>
            </div>

            <select name="kondisi" onchange="this.form.submit()">
                <option value="">Semua Kondisi</option>
                <option value="Baik" <?= $filterKondisi === 'Baik' ? 'selected' : '' ?>>Baik</option>
                <option value="Rusak Ringan" <?= $filterKondisi === 'Rusak Ringan' ? 'selected' : '' ?>>Rusak Ringan</option>
                <option value="Rusak Berat" <?= $filterKondisi === 'Rusak Berat' ? 'selected' : '' ?>>Rusak Berat</option>
            </select>

        </form>

        <div class="inventory-table-wrap">
            <table class="inventory-table">
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Informasi Barang</th>
                        <th>Barcode</th>
                        <th>Kondisi</th>
                        <th>Stok</th>
                        <th>Aksi</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if (count($barang) > 0): ?>
                        <?php foreach ($barang as $i => $b): ?>
                            <?php
                            $kondisi = strtolower($b['kondisi'] ?? '');
                            $kelas = 'inventory-condition';

                            if (str_contains($kondisi, 'rusak ringan')) {
                                $kelas .= ' bad';
                            } elseif (str_contains($kondisi, 'rusak berat')) {
                                $kelas .= ' danger';
                            }
                            ?>
                            <tr>
                                <td>
                                    <div class="inventory-number"><?= $i + 1 ?></div>
                                </td>

                                <td>
                                    <div class="inventory-name"><?= e($b['nama_barang']) ?></div>
                                    <div class="inventory-code"><?= e($b['kode_barang']) ?></div>
                                </td>

                                <td><?= $adaBarcode ? e($b['barcode'] ?? '-') : '-' ?></td>

                                <td>
                                    <span class="<?= $kelas ?>">
                                        <?= e($b['kondisi']) ?>
                                    </span>
                                </td>

                                <td><?= $adaStok ? (int)$b['stok'] : '-' ?></td>

                                <td>
                                    <a
                                        href="?hapus=<?= (int)$b['id_barang'] ?>"
                                        class="inventory-action inventory-delete"
                                        onclick="return confirm('Yakin ingin menghapus barang ini? Data yang masih terhubung dengan peminjaman tidak bisa dihapus.')"
                                    >
                                        Hapus
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" class="inventory-empty">
                                <div class="inventory-empty-icon">▦</div>
                                Belum ada data barang yang ditemukan.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

    </section>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
