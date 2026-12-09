
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['id_user']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: ../login.php');
    exit;
}

$page_title = 'Stock Opname';
$pesan = '';
$jenisPesan = 'error';

/* PROSES PENYESUAIAN STATUS UNIT */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_opname'])) {
    $idUnit = (int)($_POST['id_unit'] ?? 0);
    $statusBaru = $_POST['status'] ?? '';
    $kondisiBaru = $_POST['kondisi'] ?? '';

    $statusValid = ['tersedia', 'rusak'];
    $kondisiValid = ['baik', 'rusak ringan', 'rusak berat'];

    if (
        $idUnit <= 0 ||
        !in_array($statusBaru, $statusValid, true) ||
        !in_array($kondisiBaru, $kondisiValid, true)
    ) {
        $pesan = 'Data penyesuaian tidak valid.';
    } else {
        try {
            $pdo->beginTransaction();

            $cek = $pdo->prepare("
                SELECT
                    ub.id_unit,
                    ub.id_barang,
                    ub.status,
                    b.kondisi
                FROM unit_barang ub
                JOIN barang b ON b.id_barang = ub.id_barang
                WHERE ub.id_unit = ?
                FOR UPDATE
            ");
            $cek->execute([$idUnit]);
            $unit = $cek->fetch();

            if (!$unit) {
                throw new Exception('Unit barang tidak ditemukan.');
            }

            if ($unit['status'] === 'dipinjam') {
                throw new Exception('Unit sedang dipinjam dan tidak dapat disesuaikan melalui stock opname.');
            }

            if ($statusBaru === 'rusak' && $kondisiBaru === 'baik') {
                throw new Exception('Unit berstatus rusak tidak dapat memiliki kondisi baik.');
            }

            if ($statusBaru === 'tersedia' && $kondisiBaru !== 'baik') {
                throw new Exception('Unit dengan kondisi rusak harus berstatus rusak.');
            }

            $update = $pdo->prepare("
                UPDATE unit_barang
                SET status = ?
                WHERE id_unit = ?
            ");
            $update->execute([$statusBaru, $idUnit]);

            /*
             * Kondisi pada tabel barang adalah kondisi umum.
             * Tidak diubah di sini karena satu barang dapat mempunyai
             * banyak unit dengan kondisi yang berbeda.
             */

            $pdo->commit();

            header('Location: stock_opname.php?status=berhasil');
            exit;

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $pesan = $e instanceof PDOException
                ? 'Gagal menyimpan penyesuaian stock opname.'
                : $e->getMessage();
        }
    }
}

if (isset($_GET['status']) && $_GET['status'] === 'berhasil') {
    $pesan = 'Penyesuaian stock opname berhasil disimpan.';
    $jenisPesan = 'success';
}

/* PENCARIAN */
$cari = trim($_GET['cari'] ?? '');
$statusFilter = $_GET['status_unit'] ?? '';

$sql = "
    SELECT
        ub.id_unit,
        ub.kode_unit,
        ub.status,
        b.id_barang,
        b.nama_barang,
        b.kode_barang,
        b.kondisi,
        k.nama_kategori
    FROM unit_barang ub
    JOIN barang b ON b.id_barang = ub.id_barang
    LEFT JOIN kategori k ON k.id_kategori = b.id_kategori
    WHERE 1=1
";

$params = [];

if ($cari !== '') {
    $sql .= " AND (
        b.nama_barang LIKE ?
        OR b.kode_barang LIKE ?
        OR ub.kode_unit LIKE ?
    )";

    $params[] = "%$cari%";
    $params[] = "%$cari%";
    $params[] = "%$cari%";
}

if (in_array($statusFilter, ['tersedia', 'dipinjam', 'rusak'], true)) {
    $sql .= " AND ub.status = ?";
    $params[] = $statusFilter;
}

$sql .= " ORDER BY b.nama_barang ASC, ub.id_unit DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$dataUnit = $stmt->fetchAll();

/* STATISTIK */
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

<main class="main-content">

    <div class="topbar">
        <div>
            <div class="page-eyebrow">MANAJEMEN INVENTARIS</div>
            <h1>Stock Opname</h1>
            <p>Pemeriksaan dan penyesuaian kondisi unit barang inventaris.</p>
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
            <div class="alert <?= $jenisPesan === 'success' ? 'alert-success' : 'alert-danger' ?>">
                <?= htmlspecialchars($pesan) ?>
            </div>
        <?php endif; ?>

        <div class="stats-grid">

            <div class="stat-card">
                <div class="stat-icon">▤</div>
                <div>
                    <span>Total Unit Aset</span>
                    <h2><?= $totalUnit ?></h2>
                    <small>Seluruh unit terdaftar</small>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon">✓</div>
                <div>
                    <span>Unit Tersedia</span>
                    <h2><?= $totalTersedia ?></h2>
                    <small>Siap digunakan</small>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon">◷</div>
                <div>
                    <span>Unit Dipinjam</span>
                    <h2><?= $totalDipinjam ?></h2>
                    <small>Sedang digunakan</small>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon">!</div>
                <div>
                    <span>Unit Rusak</span>
                    <h2><?= $totalRusak ?></h2>
                    <small>Perlu pemeriksaan</small>
                </div>
            </div>

        </div>

        <div class="panel">

            <div class="panel-header">
                <div>
                    <span class="section-label">PEMERIKSAAN INVENTARIS</span>
                    <h3>Daftar Unit Barang</h3>
                </div>

                <span class="record-count"><?= count($dataUnit) ?> Unit</span>
            </div>

            <form method="GET" class="search-form">

                <input
                    type="text"
                    name="cari"
                    placeholder="Cari kode unit, nama barang..."
                    value="<?= htmlspecialchars($cari) ?>"
                >

                <select name="status_unit">
                    <option value="">Semua Status</option>
                    <option value="tersedia" <?= $statusFilter === 'tersedia' ? 'selected' : '' ?>>Tersedia</option>
                    <option value="dipinjam" <?= $statusFilter === 'dipinjam' ? 'selected' : '' ?>>Dipinjam</option>
                    <option value="rusak" <?= $statusFilter === 'rusak' ? 'selected' : '' ?>>Rusak</option>
                </select>

                <button type="submit" class="btn-search">Cari</button>
                <a href="stock_opname.php" class="btn-reset">Reset</a>

            </form>

            <div class="table-responsive">

                <table class="data-table">

                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Kode Unit</th>
                            <th>Nama Barang</th>
                            <th>Kode Barang</th>
                            <th>Kategori</th>
                            <th>Status Unit</th>
                            <th>Kondisi Barang</th>
                            <th>Pemeriksaan</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if ($dataUnit): ?>

                        <?php $no = 1; foreach ($dataUnit as $item): ?>

                            <?php
                            $statusClass = [
                                'tersedia' => 'badge-available',
                                'dipinjam' => 'badge-borrowed',
                                'rusak' => 'badge-damaged'
                            ][$item['status']] ?? 'badge-available';
                            ?>

                            <tr>

                                <td><?= $no++ ?></td>

                                <td>
                                    <strong><?= htmlspecialchars($item['kode_unit']) ?></strong>
                                </td>

                                <td>
                                    <strong><?= htmlspecialchars($item['nama_barang']) ?></strong>
                                </td>

                                <td><?= htmlspecialchars($item['kode_barang'] ?? '-') ?></td>

                                <td><?= htmlspecialchars($item['nama_kategori'] ?? '-') ?></td>

                                <td>
                                    <span class="status-badge <?= $statusClass ?>">
                                        <?= htmlspecialchars(ucfirst($item['status'])) ?>
                                    </span>
                                </td>

                                <td>
                                    <?= htmlspecialchars($item['kondisi'] ?? '-') ?>
                                </td>

                                <td>
                                    <?php if ($item['status'] !== 'dipinjam'): ?>

                                        <button
                                            type="button"
                                            class="btn-check"
                                            onclick="bukaOpname(
                                                <?= (int)$item['id_unit'] ?>,
                                                <?= htmlspecialchars(json_encode($item['status']), ENT_QUOTES, 'UTF-8') ?>,
                                                <?= htmlspecialchars(json_encode($item['kondisi'] ?? 'baik'), ENT_QUOTES, 'UTF-8') ?>
                                            )"
                                        >
                                            Periksa
                                        </button>

                                    <?php else: ?>

                                        <span class="disabled-label">Sedang dipinjam</span>

                                    <?php endif; ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="8" class="empty-state">
                                Data unit barang tidak ditemukan.
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>
                </table>

            </div>

        </div>

    </section>

</main>

<!-- MODAL STOCK OPNAME -->
<div class="modal-overlay" id="modalOpname">

    <div class="modal-box">

        <div class="panel-header">
            <div>
                <span class="section-label">PEMERIKSAAN UNIT</span>
                <h3>Perbarui Data Unit</h3>
            </div>

            <button type="button" class="modal-close" onclick="tutupOpname()">×</button>
        </div>

        <form method="POST" onsubmit="return confirm('Simpan hasil pemeriksaan unit ini?')">

            <input type="hidden" name="id_unit" id="opname_id_unit">

            <div class="form-group">
                <label>Status Unit</label>

                <select name="status" id="opname_status" required>
                    <option value="tersedia">Tersedia</option>
                    <option value="rusak">Rusak</option>
                </select>
            </div>

            <div class="form-group">
                <label>Kondisi Hasil Pemeriksaan</label>

                <select name="kondisi" id="opname_kondisi" required>
                    <option value="baik">Baik</option>
                    <option value="rusak ringan">Rusak Ringan</option>
                    <option value="rusak berat">Rusak Berat</option>
                </select>
            </div>

            <div class="opname-note">
                Unit yang sedang dipinjam tidak dapat diubah melalui formulir ini.
            </div>

            <div class="modal-actions">
                <button type="button" class="btn-reset" onclick="tutupOpname()">Batal</button>

                <button type="submit" name="simpan_opname" class="btn-primary">
                    Simpan Pemeriksaan
                </button>
            </div>

        </form>

    </div>

</div>

<style>
.panel {
    background: #fff;
    border: 1px solid #e8eaf0;
    border-radius: 16px;
    padding: 23px;
    box-shadow: 0 5px 20px rgba(20,30,55,.04);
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

.record-count {
    padding: 7px 11px;
    border-radius: 20px;
    background: #f5f1e8;
    color: #947332;
    font-size: 11px;
    font-weight: 700;
}

.search-form {
    display: flex;
    flex-wrap: wrap;
    gap: 9px;
    margin-bottom: 18px;
}

.search-form input,
.search-form select {
    border: 1px solid #dfe3eb;
    border-radius: 8px;
    padding: 11px 13px;
    outline: none;
    background: white;
    font-size: 12px;
}

.search-form input {
    flex: 1;
    min-width: 180px;
}

.btn-search,
.btn-check,
.btn-primary {
    border: 0;
    border-radius: 8px;
    background: #172744;
    color: white;
    padding: 10px 15px;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
}

.btn-check {
    background: #b18b43;
}

.btn-check:hover {
    background: #967234;
}

.btn-reset {
    display: inline-flex;
    align-items: center;
    border: 1px solid #dfe3eb;
    border-radius: 8px;
    background: white;
    color: #47536a;
    padding: 9px 13px;
    font-size: 12px;
    font-weight: 700;
    text-decoration: none;
}

.table-responsive {
    overflow-x: auto;
}

.data-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 1050px;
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
    padding: 14px 12px;
    border-bottom: 1px solid #edf0f4;
    color: #46516a;
    font-size: 12px;
}

.status-badge {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 800;
}

.badge-available {
    background: #e9f5ed;
    color: #267447;
}

.badge-borrowed {
    background: #fff5df;
    color: #a7791e;
}

.badge-damaged {
    background: #fff0ef;
    color: #bd4a45;
}

.disabled-label {
    color: #9ba3b0;
    font-size: 11px;
}

.empty-state {
    text-align: center;
    padding: 35px !important;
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
    background: rgba(12,22,40,.58);
    align-items: center;
    justify-content: center;
    padding: 20px;
}

.modal-overlay.active {
    display: flex;
}

.modal-box {
    width: 100%;
    max-width: 460px;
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

.form-group {
    margin-bottom: 17px;
}

.form-group label {
    display: block;
    margin-bottom: 8px;
    color: #34415b;
    font-size: 12px;
    font-weight: 700;
}

.form-group select {
    width: 100%;
    box-sizing: border-box;
    border: 1px solid #dfe3eb;
    border-radius: 9px;
    padding: 12px;
    font-size: 12px;
    background: white;
}

.opname-note {
    padding: 12px;
    border-radius: 8px;
    background: #faf6eb;
    color: #8a6d35;
    font-size: 11px;
    line-height: 1.6;
}

.modal-actions {
    display: flex;
    gap: 10px;
    margin-top: 20px;
}

.modal-actions .btn-primary {
    flex: 1;
}

@media(max-width: 650px) {
    .panel {
        padding: 15px;
    }
}
</style>

<script>
function bukaOpname(id, status, kondisi) {
    document.getElementById('opname_id_unit').value = id;

    const statusSelect = document.getElementById('opname_status');
    const kondisiSelect = document.getElementById('opname_kondisi');

    statusSelect.value = status === 'rusak' ? 'rusak' : 'tersedia';

    const kondisiMap = {
        'baik': 'baik',
        'rusak ringan': 'rusak ringan',
        'rusak berat': 'rusak berat'
    };

    kondisiSelect.value = kondisiMap[kondisi] || 'baik';

    document.getElementById('modalOpname').classList.add('active');
}

function tutupOpname() {
    document.getElementById('modalOpname').classList.remove('active');
}

document.getElementById('modalOpname').addEventListener('click', function(e) {
    if (e.target === this) {
        tutupOpname();
    }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
