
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

$page_title = 'Unit Aset';
$pesan = '';
$jenisPesan = 'success';

// Ambil daftar barang
$daftarBarang = $pdo->query("
    SELECT id_barang, nama_barang, kode_barang
    FROM barang
    ORDER BY nama_barang ASC
")->fetchAll();

// Tambah unit aset
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'tambah') {
    $idBarang = (int)($_POST['id_barang'] ?? 0);
    $kodeUnit = trim($_POST['kode_unit'] ?? '');
    $status = $_POST['status'] ?? 'tersedia';

    $statusValid = ['tersedia', 'dipinjam', 'rusak'];

    if ($idBarang <= 0 || $kodeUnit === '') {
        $pesan = 'Barang dan kode unit wajib diisi.';
        $jenisPesan = 'error';
    } elseif (!in_array($status, $statusValid, true)) {
        $pesan = 'Status unit tidak valid.';
        $jenisPesan = 'error';
    } else {
        try {
            $cek = $pdo->prepare("
                SELECT COUNT(*) FROM barang WHERE id_barang = ?
            ");
            $cek->execute([$idBarang]);

            if (!$cek->fetchColumn()) {
                throw new RuntimeException('Barang tidak ditemukan.');
            }

            $kolomUnit = $pdo->query("SHOW COLUMNS FROM unit_barang")
                ->fetchAll(PDO::FETCH_COLUMN);

            if (!in_array('kode_unit', $kolomUnit)) {
                throw new RuntimeException(
                    'Kolom kode_unit belum tersedia pada tabel unit_barang.'
                );
            }

            $stmt = $pdo->prepare("
                INSERT INTO unit_barang (id_barang, kode_unit, status)
                VALUES (?, ?, ?)
            ");

            $stmt->execute([$idBarang, $kodeUnit, $status]);

            header('Location: unit_aset.php?berhasil=1');
            exit;

        } catch (RuntimeException $ex) {
            $pesan = $ex->getMessage();
            $jenisPesan = 'error';
        } catch (PDOException $ex) {
            error_log($ex->getMessage());
            $pesan = 'Gagal menyimpan unit. Pastikan kode unit belum digunakan dan struktur tabel sesuai.';
            $jenisPesan = 'error';
        }
    }
}

// Ubah status unit
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'status') {
    $idUnit = (int)($_POST['id_unit'] ?? 0);
    $statusBaru = $_POST['status_baru'] ?? '';

    $statusValid = ['tersedia', 'dipinjam', 'rusak'];

    if ($idUnit > 0 && in_array($statusBaru, $statusValid, true)) {
        try {
            $stmt = $pdo->prepare("
                UPDATE unit_barang
                SET status = ?
                WHERE id_unit = ?
            ");
            $stmt->execute([$statusBaru, $idUnit]);

            header('Location: unit_aset.php?status=berhasil');
            exit;
        } catch (PDOException $ex) {
            error_log($ex->getMessage());
            $pesan = 'Gagal mengubah status unit.';
            $jenisPesan = 'error';
        }
    }
}

// Hapus unit
if (isset($_GET['hapus'])) {
    $idUnit = (int)$_GET['hapus'];

    try {
        $stmt = $pdo->prepare("
            DELETE FROM unit_barang
            WHERE id_unit = ?
              AND status <> 'dipinjam'
        ");
        $stmt->execute([$idUnit]);

        if ($stmt->rowCount() > 0) {
            header('Location: unit_aset.php?hapus=berhasil');
            exit;
        }

        $pesan = 'Unit tidak dapat dihapus. Pastikan unit tidak sedang dipinjam.';
        $jenisPesan = 'error';

    } catch (PDOException $ex) {
        error_log($ex->getMessage());
        $pesan = 'Unit tidak dapat dihapus karena masih terkait dengan data peminjaman.';
        $jenisPesan = 'error';
    }
}

// Notifikasi
if (isset($_GET['berhasil'])) {
    $pesan = 'Unit aset berhasil ditambahkan.';
}

if (isset($_GET['status'])) {
    $pesan = 'Status unit berhasil diperbarui.';
}

if (isset($_GET['hapus'])) {
    $pesan = 'Unit aset berhasil dihapus.';
}

// Pencarian
$cari = trim($_GET['cari'] ?? '');
$statusFilter = trim($_GET['status_filter'] ?? '');

$sql = "
    SELECT
        u.id_unit,
        u.id_barang,
        u.kode_unit,
        u.status,
        b.nama_barang,
        b.kode_barang
    FROM unit_barang u
    INNER JOIN barang b ON b.id_barang = u.id_barang
    WHERE 1=1
";

$params = [];

if ($cari !== '') {
    $sql .= " AND (
        u.kode_unit LIKE ?
        OR b.nama_barang LIKE ?
        OR b.kode_barang LIKE ?
    )";

    $params[] = "%$cari%";
    $params[] = "%$cari%";
    $params[] = "%$cari%";
}

if ($statusFilter !== '') {
    $sql .= " AND u.status = ?";
    $params[] = $statusFilter;
}

$sql .= " ORDER BY u.id_unit DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$unit = $stmt->fetchAll();

// Statistik
$totalUnit = (int)$pdo->query("
    SELECT COUNT(*) FROM unit_barang
")->fetchColumn();

$totalTersedia = (int)$pdo->query("
    SELECT COUNT(*) FROM unit_barang WHERE status = 'tersedia'
")->fetchColumn();

$totalDipinjam = (int)$pdo->query("
    SELECT COUNT(*) FROM unit_barang WHERE status = 'dipinjam'
")->fetchColumn();

$totalRusak = (int)$pdo->query("
    SELECT COUNT(*) FROM unit_barang WHERE status = 'rusak'
")->fetchColumn();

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

.unit-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    margin-bottom: 27px;
}

.unit-heading small {
    color: #b18a42;
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 1.5px;
}

.unit-heading h1 {
    color: #17243b;
    font-size: 29px;
    margin: 8px 0;
}

.unit-heading p {
    color: #8993a5;
    font-size: 13px;
    margin: 0;
}

.unit-date {
    padding: 13px 17px;
    background: white;
    border: 1px solid #e8ebf1;
    border-radius: 11px;
    color: #526078;
    font-size: 12px;
}

.unit-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 17px;
    margin-bottom: 24px;
}

.unit-stat {
    background: white;
    border: 1px solid #edf0f5;
    border-radius: 16px;
    padding: 21px;
    box-shadow: 0 7px 25px rgba(25,39,64,.035);
}

.unit-stat span {
    color: #8993a5;
    font-size: 12px;
    font-weight: 600;
}

.unit-stat h2 {
    color: #17243b;
    font-size: 29px;
    margin: 12px 0 5px;
}

.unit-stat small {
    color: #a0a8b6;
    font-size: 11px;
}

.unit-panel {
    background: white;
    border: 1px solid #e9edf3;
    border-radius: 17px;
    padding: 25px;
    margin-bottom: 23px;
    box-shadow: 0 7px 25px rgba(25,39,64,.035);
}

.unit-panel h2 {
    color: #17243b;
    font-size: 17px;
    margin: 0 0 7px;
}

.unit-panel p {
    color: #9aa3b2;
    font-size: 12px;
    margin: 0 0 23px;
}

.unit-form {
    display: grid;
    grid-template-columns: repeat(2, minmax(0,1fr));
    gap: 17px;
}

.unit-field {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.unit-field label {
    font-size: 12px;
    color: #4d5a70;
    font-weight: 700;
}

.unit-field input,
.unit-field select {
    width: 100%;
    box-sizing: border-box;
    border: 1px solid #e5e9f0;
    background: #fbfcfe;
    border-radius: 10px;
    padding: 13px;
    color: #26354d;
    font-size: 13px;
    outline: none;
}

.unit-field input:focus,
.unit-field select:focus {
    border-color: #c5a35f;
    box-shadow: 0 0 0 3px rgba(197,163,95,.12);
}

.unit-full {
    grid-column: 1/-1;
}

.unit-submit {
    background: #17243b;
    color: white;
    border: 0;
    border-radius: 10px;
    padding: 14px 22px;
    cursor: pointer;
    font-size: 12px;
    font-weight: 800;
}

.unit-toolbar {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
    margin: 22px 0;
}

.unit-toolbar input,
.unit-toolbar select {
    border: 1px solid #e5e9f0;
    background: #fbfcfe;
    border-radius: 10px;
    padding: 12px 14px;
    font-size: 12px;
    color: #526078;
}

.unit-toolbar input {
    flex: 1;
    min-width: 200px;
}

.unit-toolbar button {
    background: #17243b;
    color: white;
    border: 0;
    padding: 0 20px;
    border-radius: 10px;
    cursor: pointer;
    font-weight: 700;
}

.unit-table-wrap {
    overflow-x: auto;
}

.unit-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 760px;
}

.unit-table th {
    background: #f7f8fb;
    padding: 15px 13px;
    color: #8993a5;
    text-align: left;
    font-size: 10px;
    letter-spacing: .7px;
    text-transform: uppercase;
}

.unit-table td {
    padding: 16px 13px;
    border-bottom: 1px solid #f0f2f6;
    color: #526078;
    font-size: 12px;
}

.unit-code {
    color: #26354d;
    font-weight: 800;
}

.unit-sub {
    color: #9aa3b2;
    margin-top: 5px;
    font-size: 11px;
}

.unit-badge {
    padding: 7px 11px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 800;
    display: inline-block;
}

.unit-available {
    background: #eaf5ee;
    color: #43835a;
}

.unit-borrowed {
    background: #fff3e6;
    color: #b47739;
}

.unit-broken {
    background: #fdecec;
    color: #c45b5b;
}

.unit-actions {
    display: flex;
    gap: 7px;
    align-items: center;
}

.unit-actions select {
    border: 1px solid #e5e9f0;
    padding: 8px;
    border-radius: 8px;
    font-size: 10px;
    background: #fbfcfe;
}

.unit-actions button {
    background: #17243b;
    color: white;
    border: 0;
    border-radius: 8px;
    padding: 9px 10px;
    font-size: 10px;
    cursor: pointer;
}

.unit-delete {
    background: #fff0f0;
    color: #c65d5d;
    padding: 9px 10px;
    border-radius: 8px;
    font-size: 10px;
    font-weight: 800;
    text-decoration: none;
}

.unit-alert {
    padding: 14px 17px;
    border-radius: 10px;
    margin-bottom: 20px;
    font-size: 12px;
    font-weight: 700;
}

.unit-alert.success {
    background: #eaf6ee;
    color: #398353;
}

.unit-alert.error {
    background: #fff0f0;
    color: #bd5151;
}

.unit-empty {
    text-align: center;
    padding: 40px !important;
    color: #9aa3b2 !important;
}

@media(max-width:1000px) {
    .unit-stats {
        grid-template-columns: repeat(2,1fr);
    }
}

@media(max-width:650px) {
    .main-content {
        padding: 18px;
    }

    .unit-heading {
        align-items: flex-start;
        flex-direction: column;
    }

    .unit-form {
        grid-template-columns: 1fr;
    }

    .unit-full {
        grid-column: auto;
    }

    .unit-panel {
        padding: 18px;
    }
}
</style>

<main class="main-content">

    <div class="unit-heading">
        <div>
            <small>INVENTRA / MANAJEMEN INVENTARIS</small>
            <h1>Unit Aset</h1>
            <p>Kelola setiap unit barang dan pantau status ketersediaannya.</p>
        </div>

        <div class="unit-date">
            ◷ <?= date('d F Y') ?>
        </div>
    </div>

    <?php if ($pesan): ?>
        <div class="unit-alert <?= e($jenisPesan) ?>">
            <?= e($pesan) ?>
        </div>
    <?php endif; ?>

    <section class="unit-stats">
        <div class="unit-stat">
            <span>Total Unit Aset</span>
            <h2><?= number_format($totalUnit) ?></h2>
            <small>Semua unit terdaftar</small>
        </div>

        <div class="unit-stat">
            <span>Unit Tersedia</span>
            <h2><?= number_format($totalTersedia) ?></h2>
            <small>Siap dipinjam</small>
        </div>

        <div class="unit-stat">
            <span>Unit Dipinjam</span>
            <h2><?= number_format($totalDipinjam) ?></h2>
            <small>Sedang digunakan</small>
        </div>

        <div class="unit-stat">
            <span>Unit Rusak</span>
            <h2><?= number_format($totalRusak) ?></h2>
            <small>Perlu pemeriksaan</small>
        </div>
    </section>

    <section class="unit-panel">
        <h2>Tambah Unit Aset</h2>
        <p>Tambahkan identitas unik untuk setiap unit inventaris.</p>

        <form method="POST" class="unit-form">
            <input type="hidden" name="aksi" value="tambah">

            <div class="unit-field">
                <label>Pilih Barang *</label>
                <select name="id_barang" required>
                    <option value="">Pilih barang inventaris</option>
                    <?php foreach ($daftarBarang as $b): ?>
                        <option value="<?= (int)$b['id_barang'] ?>">
                            <?= e($b['nama_barang']) ?> — <?= e($b['kode_barang']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="unit-field">
                <label>Kode Unit Aset *</label>
                <input type="text" name="kode_unit"
                    placeholder="Contoh: INV-LAP-001"
                    required>
            </div>

            <div class="unit-field">
                <label>Status Awal</label>
                <select name="status">
                    <option value="tersedia">Tersedia</option>
                    <option value="rusak">Rusak</option>
                </select>
            </div>

            <div class="unit-field unit-full">
                <button type="submit" class="unit-submit">
                    + SIMPAN UNIT ASET
                </button>
            </div>
        </form>
    </section>

    <section class="unit-panel">
        <h2>Daftar Unit Aset</h2>
        <p>Seluruh unit aset berdasarkan barang inventaris.</p>

        <form method="GET" class="unit-toolbar">
            <input type="text" name="cari"
                placeholder="Cari kode unit atau nama barang..."
                value="<?= e($cari) ?>">

            <select name="status_filter">
                <option value="">Semua Status</option>
                <option value="tersedia" <?= $statusFilter === 'tersedia' ? 'selected' : '' ?>>Tersedia</option>
                <option value="dipinjam" <?= $statusFilter === 'dipinjam' ? 'selected' : '' ?>>Dipinjam</option>
                <option value="rusak" <?= $statusFilter === 'rusak' ? 'selected' : '' ?>>Rusak</option>
            </select>

            <button type="submit">Cari Data</button>
        </form>

        <div class="unit-table-wrap">
            <table class="unit-table">
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Kode Unit</th>
                        <th>Nama Barang</th>
                        <th>Kode Barang</th>
                        <th>Status</th>
                        <th>Kelola Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>

                <tbody>
                <?php if ($unit): ?>
                    <?php foreach ($unit as $i => $u): ?>
                        <?php
                        $kelas = 'unit-available';
                        if ($u['status'] === 'dipinjam') {
                            $kelas = 'unit-borrowed';
                        } elseif ($u['status'] === 'rusak') {
                            $kelas = 'unit-broken';
                        }
                        ?>
                        <tr>
                            <td><?= $i + 1 ?></td>

                            <td class="unit-code">
                                <?= e($u['kode_unit']) ?>
                            </td>

                            <td>
                                <?= e($u['nama_barang']) ?>
                            </td>

                            <td>
                                <?= e($u['kode_barang']) ?>
                            </td>

                            <td>
                                <span class="unit-badge <?= $kelas ?>">
                                    <?= e(ucfirst($u['status'])) ?>
                                </span>
                            </td>

                            <td>
                                <form method="POST" class="unit-actions">
                                    <input type="hidden" name="aksi" value="status">
                                    <input type="hidden" name="id_unit" value="<?= (int)$u['id_unit'] ?>">

                                    <select name="status_baru">
                                        <option value="tersedia" <?= $u['status'] === 'tersedia' ? 'selected' : '' ?>>Tersedia</option>
                                        <option value="dipinjam" <?= $u['status'] === 'dipinjam' ? 'selected' : '' ?>>Dipinjam</option>
                                        <option value="rusak" <?= $u['status'] === 'rusak' ? 'selected' : '' ?>>Rusak</option>
                                    </select>

                                    <button type="submit">Simpan</button>
                                </form>
                            </td>

                            <td>
                                <a
                                    href="?hapus=<?= (int)$u['id_unit'] ?>"
                                    class="unit-delete"
                                    onclick="return confirm('Yakin ingin menghapus unit ini?')"
                                >
                                    Hapus
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="7" class="unit-empty">
                            Belum ada unit aset yang ditemukan.
                        </td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
