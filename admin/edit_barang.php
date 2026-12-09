
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['id_user']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: ../login.php');
    exit;
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$id = (int)($_GET['id'] ?? 0);

if ($id <= 0) {
    header('Location: barang.php');
    exit;
}

$kolomBarang = $pdo->query("SHOW COLUMNS FROM barang")->fetchAll(PDO::FETCH_COLUMN);

$opsional = ['barcode', 'stok', 'keterangan', 'id_kategori'];
$kategori = [];

$stmt = $pdo->prepare("SELECT * FROM barang WHERE id_barang = ?");
$stmt->execute([$id]);
$barang = $stmt->fetch();

if (!$barang) {
    die('Data barang tidak ditemukan.');
}

if (in_array('id_kategori', $kolomBarang) &&
    $pdo->query("SHOW TABLES LIKE 'kategori'")->fetchColumn()) {
    $kategori = $pdo->query("
        SELECT id_kategori, nama_kategori
        FROM kategori
        ORDER BY nama_kategori
    ")->fetchAll();
}

$pesan = '';
$jenisPesan = 'error';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama = trim($_POST['nama_barang'] ?? '');
    $kode = trim($_POST['kode_barang'] ?? '');
    $kondisi = trim($_POST['kondisi'] ?? 'Baik');

    if ($nama === '' || $kode === '') {
        $pesan = 'Nama dan kode barang wajib diisi.';
    } else {
        try {
            $fields = [
                'nama_barang' => $nama,
                'kode_barang' => $kode,
                'kondisi' => $kondisi
            ];

            if (in_array('barcode', $kolomBarang)) {
                $fields['barcode'] = trim($_POST['barcode'] ?? '') ?: null;
            }

            if (in_array('stok', $kolomBarang)) {
                $fields['stok'] = max(0, (int)($_POST['stok'] ?? 0));
            }

            if (in_array('keterangan', $kolomBarang)) {
                $fields['keterangan'] = trim($_POST['keterangan'] ?? '');
            }

            if (in_array('id_kategori', $kolomBarang)) {
                $kategoriId = (int)($_POST['id_kategori'] ?? 0);
                $fields['id_kategori'] = $kategoriId > 0 ? $kategoriId : null;
            }

            $set = [];
            $values = [];

            foreach ($fields as $field => $value) {
                $set[] = "`$field` = ?";
                $values[] = $value;
            }

            $values[] = $id;

            $sql = "UPDATE barang SET " . implode(', ', $set) . " WHERE id_barang = ?";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($values);

            header('Location: barang.php?edit=berhasil');
            exit;

        } catch (PDOException $ex) {
            error_log($ex->getMessage());
            $pesan = 'Gagal menyimpan perubahan. Periksa kode barang dan data yang dimasukkan.';
        }
    }
}

$page_title = 'Edit Barang';

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<style>
.main-content {
    flex: 1;
    min-width: 0;
    padding: 30px;
    background: #f4f6fa;
    min-height: 100vh;
}

.edit-heading {
    margin-bottom: 25px;
}

.edit-heading small {
    color: #b18a42;
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 1.5px;
}

.edit-heading h1 {
    color: #17243b;
    font-size: 28px;
    margin: 9px 0;
}

.edit-heading p {
    color: #8993a5;
    font-size: 13px;
}

.edit-card {
    max-width: 850px;
    background: white;
    padding: 28px;
    border-radius: 17px;
    border: 1px solid #e9edf3;
    box-shadow: 0 7px 25px rgba(25,39,64,.035);
}

.edit-card h2 {
    color: #17243b;
    font-size: 18px;
    margin: 0 0 7px;
}

.edit-card > p {
    color: #9aa3b2;
    font-size: 12px;
    margin-bottom: 25px;
}

.edit-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0,1fr));
    gap: 18px;
}

.edit-field {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.edit-field.full {
    grid-column: 1 / -1;
}

.edit-field label {
    color: #4d5a70;
    font-size: 12px;
    font-weight: 700;
}

.edit-field input,
.edit-field select,
.edit-field textarea {
    box-sizing: border-box;
    width: 100%;
    border: 1px solid #e5e9f0;
    border-radius: 10px;
    padding: 13px;
    background: #fbfcfe;
    color: #26354d;
    font-size: 13px;
    outline: none;
}

.edit-field input:focus,
.edit-field select:focus,
.edit-field textarea:focus {
    border-color: #c5a35f;
    box-shadow: 0 0 0 3px rgba(197,163,95,.12);
}

.edit-field textarea {
    min-height: 90px;
    resize: vertical;
}

.edit-actions {
    display: flex;
    gap: 12px;
    margin-top: 25px;
}

.edit-save,
.edit-back {
    display: inline-block;
    padding: 13px 21px;
    border-radius: 10px;
    font-size: 12px;
    font-weight: 800;
    text-decoration: none;
    cursor: pointer;
}

.edit-save {
    border: 0;
    background: #17243b;
    color: white;
}

.edit-back {
    background: #f0f2f6;
    color: #526078;
}

.edit-alert {
    max-width: 850px;
    padding: 13px 16px;
    margin-bottom: 18px;
    border-radius: 10px;
    background: #fff0f0;
    color: #bd5151;
    font-size: 12px;
}

@media(max-width:650px) {
    .main-content {
        padding: 18px;
    }

    .edit-card {
        padding: 19px;
    }

    .edit-grid {
        grid-template-columns: 1fr;
    }

    .edit-field.full {
        grid-column: auto;
    }
}
</style>

<main class="main-content">

    <div class="edit-heading">
        <small>INVENTRA / MANAJEMEN INVENTARIS</small>
        <h1>Edit Data Barang</h1>
        <p>Perbarui informasi barang inventaris laboratorium.</p>
    </div>

    <?php if ($pesan !== ''): ?>
        <div class="edit-alert"><?= e($pesan) ?></div>
    <?php endif; ?>

    <div class="edit-card">
        <h2>Informasi Barang</h2>
        <p>Pastikan informasi yang dimasukkan sudah benar.</p>

        <form method="POST">
            <div class="edit-grid">

                <div class="edit-field">
                    <label>Nama Barang *</label>
                    <input type="text" name="nama_barang"
                        value="<?= e($_POST['nama_barang'] ?? $barang['nama_barang']) ?>"
                        required>
                </div>

                <div class="edit-field">
                    <label>Kode Barang *</label>
                    <input type="text" name="kode_barang"
                        value="<?= e($_POST['kode_barang'] ?? $barang['kode_barang']) ?>"
                        required>
                </div>

                <?php if (in_array('barcode', $kolomBarang)): ?>
                    <div class="edit-field">
                        <label>Barcode</label>
                        <input type="text" name="barcode"
                            value="<?= e($_POST['barcode'] ?? $barang['barcode'] ?? '') ?>">
                    </div>
                <?php endif; ?>

                <?php if (in_array('id_kategori', $kolomBarang)): ?>
                    <div class="edit-field">
                        <label>Kategori</label>
                        <select name="id_kategori">
                            <option value="0">Pilih kategori</option>
                            <?php foreach ($kategori as $k): ?>
                                <?php $selected = (int)($_POST['id_kategori'] ?? $barang['id_kategori'] ?? 0) === (int)$k['id_kategori']; ?>
                                <option value="<?= (int)$k['id_kategori'] ?>" <?= $selected ? 'selected' : '' ?>>
                                    <?= e($k['nama_kategori']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>

                <div class="edit-field">
                    <label>Kondisi Barang</label>
                    <select name="kondisi">
                        <?php
                        $pilihanKondisi = ['Baik', 'Rusak Ringan', 'Rusak Berat'];
                        $kondisiSekarang = $_POST['kondisi'] ?? $barang['kondisi'];
                        ?>
                        <?php foreach ($pilihanKondisi as $kondisi): ?>
                            <option value="<?= e($kondisi) ?>" <?= $kondisiSekarang === $kondisi ? 'selected' : '' ?>>
                                <?= e($kondisi) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <?php if (in_array('stok', $kolomBarang)): ?>
                    <div class="edit-field">
                        <label>Stok</label>
                        <input type="number" min="0" name="stok"
                            value="<?= e($_POST['stok'] ?? $barang['stok'] ?? 0) ?>">
                    </div>
                <?php endif; ?>

                <?php if (in_array('keterangan', $kolomBarang)): ?>
                    <div class="edit-field full">
                        <label>Keterangan</label>
                        <textarea name="keterangan"><?= e($_POST['keterangan'] ?? $barang['keterangan'] ?? '') ?></textarea>
                    </div>
                <?php endif; ?>

            </div>

            <div class="edit-actions">
                <button type="submit" class="edit-save">SIMPAN PERUBAHAN</button>
                <a href="barang.php" class="edit-back">KEMBALI</a>
            </div>
        </form>
    </div>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
