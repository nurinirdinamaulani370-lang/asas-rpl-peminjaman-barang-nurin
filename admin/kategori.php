
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['id_user']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: ../login.php');
    exit;
}

$page_title = 'Kategori Barang';
$pesan = '';
$jenis_pesan = '';

/* TAMBAH KATEGORI */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah_kategori'])) {
    $nama = trim($_POST['nama_kategori'] ?? '');

    if ($nama === '') {
        $pesan = 'Nama kategori wajib diisi.';
        $jenis_pesan = 'error';
    } else {
        try {
            $cek = $pdo->prepare("SELECT COUNT(*) FROM kategori WHERE nama_kategori = ?");
            $cek->execute([$nama]);

            if ($cek->fetchColumn() > 0) {
                $pesan = 'Kategori tersebut sudah tersedia.';
                $jenis_pesan = 'error';
            } else {
                $stmt = $pdo->prepare("INSERT INTO kategori (nama_kategori) VALUES (?)");
                $stmt->execute([$nama]);

                header('Location: kategori.php?status=tambah');
                exit;
            }
        } catch (PDOException $e) {
            $pesan = 'Gagal menambahkan kategori.';
            $jenis_pesan = 'error';
        }
    }
}

/* EDIT KATEGORI */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_kategori'])) {
    $id = (int)($_POST['id_kategori'] ?? 0);
    $nama = trim($_POST['nama_kategori'] ?? '');

    if ($id <= 0 || $nama === '') {
        $pesan = 'Data kategori tidak valid.';
        $jenis_pesan = 'error';
    } else {
        try {
            $cek = $pdo->prepare("SELECT COUNT(*) FROM kategori WHERE nama_kategori = ? AND id_kategori != ?");
            $cek->execute([$nama, $id]);

            if ($cek->fetchColumn() > 0) {
                $pesan = 'Nama kategori sudah digunakan.';
                $jenis_pesan = 'error';
            } else {
                $stmt = $pdo->prepare("UPDATE kategori SET nama_kategori = ? WHERE id_kategori = ?");
                $stmt->execute([$nama, $id]);

                header('Location: kategori.php?status=edit');
                exit;
            }
        } catch (PDOException $e) {
            $pesan = 'Gagal mengubah kategori.';
            $jenis_pesan = 'error';
        }
    }
}

/* HAPUS KATEGORI */
if (isset($_GET['hapus'])) {
    $id = (int)$_GET['hapus'];

    try {
        $cek = $pdo->prepare("SELECT COUNT(*) FROM barang WHERE id_kategori = ?");
        $cek->execute([$id]);

        if ($cek->fetchColumn() > 0) {
            $pesan = 'Kategori tidak dapat dihapus karena masih digunakan oleh barang.';
            $jenis_pesan = 'error';
        } else {
            $stmt = $pdo->prepare("DELETE FROM kategori WHERE id_kategori = ?");
            $stmt->execute([$id]);

            header('Location: kategori.php?status=hapus');
            exit;
        }
    } catch (PDOException $e) {
        $pesan = 'Kategori gagal dihapus. Periksa apakah kategori masih digunakan.';
        $jenis_pesan = 'error';
    }
}

/* NOTIFIKASI */
if (isset($_GET['status'])) {
    $notifikasi = [
        'tambah' => 'Kategori berhasil ditambahkan.',
        'edit' => 'Kategori berhasil diperbarui.',
        'hapus' => 'Kategori berhasil dihapus.'
    ];

    if (isset($notifikasi[$_GET['status']])) {
        $pesan = $notifikasi[$_GET['status']];
        $jenis_pesan = 'success';
    }
}

/* PENCARIAN */
$cari = trim($_GET['cari'] ?? '');

$sql = "
    SELECT
        k.id_kategori,
        k.nama_kategori,
        COUNT(b.id_barang) AS jumlah_barang
    FROM kategori k
    LEFT JOIN barang b ON b.id_kategori = k.id_kategori
";

$params = [];

if ($cari !== '') {
    $sql .= " WHERE k.nama_kategori LIKE ?";
    $params[] = "%$cari%";
}

$sql .= "
    GROUP BY k.id_kategori, k.nama_kategori
    ORDER BY k.id_kategori DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$kategori = $stmt->fetchAll();

$totalKategori = (int)$pdo->query("SELECT COUNT(*) FROM kategori")->fetchColumn();
$totalBarang = (int)$pdo->query("SELECT COUNT(*) FROM barang")->fetchColumn();
$kategoriTerpakai = (int)$pdo->query("
    SELECT COUNT(DISTINCT id_kategori)
    FROM barang
    WHERE id_kategori IS NOT NULL
")->fetchColumn();

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<main class="main-content">
    <div class="topbar">
        <div>
            <div class="page-eyebrow">MANAJEMEN INVENTARIS</div>
            <h1>Kategori Barang</h1>
            <p>Kelola pengelompokan barang inventaris laboratorium.</p>
        </div>

        <div class="topbar-user">
            <div class="user-avatar">
                <?= strtoupper(substr($_SESSION['nama_lengkap'] ?? 'A', 0, 1)) ?>
            </div>
            <div>
                <strong><?= htmlspecialchars($_SESSION['nama_lengkap'] ?? 'Administrator') ?></strong>
                <small>Administrator</small>
            </div>
        </div>
    </div>

    <section class="content-area">

        <?php if ($pesan): ?>
            <div class="alert <?= $jenis_pesan === 'success' ? 'alert-success' : 'alert-danger' ?>">
                <?= htmlspecialchars($pesan) ?>
            </div>
        <?php endif; ?>

        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon">▤</div>
                <div>
                    <span>Total Kategori</span>
                    <h2><?= $totalKategori ?></h2>
                    <small>Seluruh kategori terdaftar</small>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon">▣</div>
                <div>
                    <span>Total Barang</span>
                    <h2><?= $totalBarang ?></h2>
                    <small>Barang dalam inventaris</small>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon">✓</div>
                <div>
                    <span>Kategori Terpakai</span>
                    <h2><?= $kategoriTerpakai ?></h2>
                    <small>Kategori yang memiliki barang</small>
                </div>
            </div>
        </div>

        <div class="content-grid">

            <div class="panel category-form-panel">
                <div class="panel-header">
                    <div>
                        <span class="section-label">FORMULIR</span>
                        <h3>Tambah Kategori</h3>
                    </div>
                    <span class="panel-icon">＋</span>
                </div>

                <form method="POST">
                    <div class="form-group">
                        <label>Nama Kategori</label>
                        <input
                            type="text"
                            name="nama_kategori"
                            placeholder="Contoh: Elektronik"
                            maxlength="100"
                            required
                        >
                    </div>

                    <button type="submit" name="tambah_kategori" class="btn-primary">
                        + Simpan Kategori
                    </button>
                </form>

                <div class="form-note">
                    <strong>Informasi</strong>
                    <p>Gunakan nama kategori yang jelas agar barang lebih mudah dikelompokkan dan ditemukan.</p>
                </div>
            </div>

            <div class="panel category-table-panel">
                <div class="panel-header">
                    <div>
                        <span class="section-label">DATA INVENTARIS</span>
                        <h3>Daftar Kategori</h3>
                    </div>
                    <span class="record-count"><?= count($kategori) ?> Data</span>
                </div>

                <form method="GET" class="search-form">
                    <input
                        type="text"
                        name="cari"
                        placeholder="Cari nama kategori..."
                        value="<?= htmlspecialchars($cari) ?>"
                    >
                    <button type="submit" class="btn-search">Cari</button>
                    <?php if ($cari !== ''): ?>
                        <a href="kategori.php" class="btn-reset">Reset</a>
                    <?php endif; ?>
                </form>

                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Nama Kategori</th>
                                <th>Jumlah Barang</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php if (count($kategori) > 0): ?>
                                <?php $no = 1; foreach ($kategori as $item): ?>
                                    <tr>
                                        <td><?= $no++ ?></td>
                                        <td>
                                            <div class="category-name">
                                                <span class="category-symbol">▤</span>
                                                <strong><?= htmlspecialchars($item['nama_kategori']) ?></strong>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="record-count">
                                                <?= (int)$item['jumlah_barang'] ?> Barang
                                            </span>
                                        </td>
                                        <td>
                                            <div class="action-buttons">
                                                <button
                                                    type="button"
                                                    class="btn-edit"
                                                    onclick="editKategori(
                                                        <?= (int)$item['id_kategori'] ?>,
                                                        <?= htmlspecialchars(json_encode($item['nama_kategori']), ENT_QUOTES, 'UTF-8') ?>
                                                    )"
                                                >Edit</button>

                                                <a
                                                    href="kategori.php?hapus=<?= (int)$item['id_kategori'] ?>"
                                                    class="btn-delete"
                                                    onclick="return confirm('Yakin ingin menghapus kategori ini?')"
                                                >Hapus</a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="4" class="empty-state">
                                        Belum ada data kategori.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        </div>
    </section>
</main>

<!-- MODAL EDIT -->
<div id="modalEditKategori" class="modal-overlay">
    <div class="modal-box">
        <div class="panel-header">
            <div>
                <span class="section-label">PERBARUI DATA</span>
                <h3>Edit Kategori</h3>
            </div>
            <button type="button" class="modal-close" onclick="tutupModal()">×</button>
        </div>

        <form method="POST">
            <input type="hidden" name="id_kategori" id="edit_id_kategori">

            <div class="form-group">
                <label>Nama Kategori</label>
                <input type="text" name="nama_kategori" id="edit_nama_kategori" maxlength="100" required>
            </div>

            <div class="modal-actions">
                <button type="button" class="btn-reset" onclick="tutupModal()">Batal</button>
                <button type="submit" name="edit_kategori" class="btn-primary">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

<style>
.content-grid {
    display: grid;
    grid-template-columns: 330px minmax(0, 1fr);
    gap: 22px;
    align-items: start;
}

.panel {
    background: #fff;
    border: 1px solid #e8eaf0;
    border-radius: 16px;
    padding: 23px;
    box-shadow: 0 5px 20px rgba(20, 30, 55, .04);
}

.panel-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-bottom: 22px;
}

.panel-header h3 {
    margin: 5px 0 0;
    color: #17233d;
    font-size: 18px;
}

.section-label {
    color: #b18b43;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.5px;
}

.panel-icon {
    width: 37px;
    height: 37px;
    display: grid;
    place-items: center;
    border-radius: 10px;
    color: #b18b43;
    background: #fbf6eb;
    font-size: 23px;
}

.form-group {
    margin-bottom: 18px;
}

.form-group label {
    display: block;
    margin-bottom: 9px;
    color: #34415b;
    font-size: 13px;
    font-weight: 700;
}

.form-group input,
.search-form input {
    width: 100%;
    box-sizing: border-box;
    border: 1px solid #dfe3eb;
    border-radius: 9px;
    padding: 12px 13px;
    outline: none;
    font-size: 13px;
    background: #fff;
}

.form-group input:focus,
.search-form input:focus {
    border-color: #b18b43;
    box-shadow: 0 0 0 3px rgba(177,139,67,.10);
}

.btn-primary,
.btn-search {
    border: none;
    border-radius: 9px;
    background: #172744;
    color: white;
    padding: 12px 17px;
    font-weight: 700;
    font-size: 12px;
    cursor: pointer;
}

.btn-primary {
    width: 100%;
}

.btn-primary:hover,
.btn-search:hover {
    background: #263d63;
}

.form-note {
    background: #faf7f0;
    border: 1px solid #eee4d1;
    border-radius: 10px;
    padding: 14px;
    margin-top: 23px;
    color: #725c35;
    font-size: 12px;
}

.form-note p {
    margin: 6px 0 0;
    line-height: 1.6;
}

.record-count {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    background: #f5f1e8;
    color: #947332;
    font-size: 11px;
    font-weight: 700;
}

.search-form {
    display: flex;
    gap: 9px;
    margin-bottom: 18px;
}

.search-form input {
    flex: 1;
    min-width: 100px;
}

.btn-reset {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border: 1px solid #dfe3eb;
    border-radius: 9px;
    background: white;
    color: #47536a;
    padding: 10px 13px;
    font-size: 12px;
    font-weight: 700;
    text-decoration: none;
    cursor: pointer;
}

.table-responsive {
    overflow-x: auto;
}

.data-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 520px;
}

.data-table th {
    padding: 13px 12px;
    text-align: left;
    color: #7b8495;
    background: #f7f8fa;
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: .5px;
}

.data-table td {
    padding: 15px 12px;
    border-bottom: 1px solid #edf0f4;
    color: #46516a;
    font-size: 12px;
}

.category-name {
    display: flex;
    align-items: center;
    gap: 10px;
    color: #202d47;
}

.category-symbol {
    display: grid;
    place-items: center;
    width: 31px;
    height: 31px;
    border-radius: 8px;
    background: #f8f2e5;
    color: #a7823d;
}

.action-buttons {
    display: flex;
    gap: 6px;
}

.btn-edit,
.btn-delete {
    display: inline-block;
    border: 0;
    border-radius: 6px;
    padding: 7px 10px;
    font-size: 11px;
    font-weight: 700;
    text-decoration: none;
    cursor: pointer;
}

.btn-edit {
    background: #edf2fa;
    color: #294b7b;
}

.btn-delete {
    background: #fff0ef;
    color: #bd4a45;
}

.empty-state {
    padding: 35px !important;
    text-align: center;
    color: #929aaa !important;
}

.alert {
    padding: 13px 16px;
    border-radius: 9px;
    margin-bottom: 18px;
    font-size: 13px;
}

.alert-success {
    background: #eaf7ef;
    color: #267446;
}

.alert-danger {
    background: #fff0ef;
    color: #b74440;
}

.modal-overlay {
    display: none;
    position: fixed;
    inset: 0;
    z-index: 9999;
    background: rgba(12, 22, 40, .55);
    align-items: center;
    justify-content: center;
    padding: 20px;
}

.modal-overlay.active {
    display: flex;
}

.modal-box {
    width: 100%;
    max-width: 440px;
    background: white;
    border-radius: 16px;
    padding: 25px;
    box-shadow: 0 20px 60px rgba(0,0,0,.2);
}

.modal-close {
    border: 0;
    background: transparent;
    font-size: 25px;
    cursor: pointer;
    color: #69758a;
}

.modal-actions {
    display: flex;
    gap: 10px;
    margin-top: 20px;
}

.modal-actions .btn-primary {
    width: auto;
    flex: 1;
}

@media(max-width: 1050px) {
    .content-grid {
        grid-template-columns: 1fr;
    }
}

@media(max-width: 600px) {
    .panel {
        padding: 16px;
    }

    .search-form {
        flex-wrap: wrap;
    }
}
</style>

<script>
function editKategori(id, nama) {
    document.getElementById('edit_id_kategori').value = id;
    document.getElementById('edit_nama_kategori').value = nama;
    document.getElementById('modalEditKategori').classList.add('active');
}

function tutupModal() {
    document.getElementById('modalEditKategori').classList.remove('active');
}

document.getElementById('modalEditKategori').addEventListener('click', function(e) {
    if (e.target === this) {
        tutupModal();
    }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
