
<?php
session_start();
require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['id_user']) || ($_SESSION['role'] ?? '') !== 'petugas') {
    header('Location: ../login.php');
    exit;
}

$page_title = 'Stock Opname';

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$pesan = '';
$jenis_pesan = 'success';

// PROSES UPDATE STATUS UNIT
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_unit = (int)($_POST['id_unit'] ?? 0);
    $status_baru = $_POST['status'] ?? '';

    $status_valid = ['tersedia', 'rusak'];

    if ($id_unit <= 0 || !in_array($status_baru, $status_valid, true)) {
        $pesan = 'Data pemeriksaan tidak valid.';
        $jenis_pesan = 'error';
    } else {
        try {
            $stmt = $pdo->prepare("
                UPDATE unit_barang
                SET status = ?
                WHERE id_unit = ? AND status <> 'dipinjam'
            ");

            $stmt->execute([$status_baru, $id_unit]);

            if ($stmt->rowCount() > 0) {
                $pesan = 'Status unit berhasil diperbarui.';
            } else {
                $cek = $pdo->prepare("
                    SELECT status FROM unit_barang WHERE id_unit = ?
                ");
                $cek->execute([$id_unit]);
                $unit = $cek->fetch();

                if (!$unit) {
                    throw new Exception('Unit barang tidak ditemukan.');
                }

                if ($unit['status'] === 'dipinjam') {
                    throw new Exception('Unit sedang dipinjam dan tidak dapat diubah.');
                }

                $pesan = 'Status unit tidak mengalami perubahan.';
            }

        } catch (Exception $ex) {
            $pesan = $ex->getMessage();
            $jenis_pesan = 'error';
        } catch (PDOException $ex) {
            $pesan = 'Terjadi kesalahan saat memperbarui database.';
            $jenis_pesan = 'error';
        }
    }
}

// PENCARIAN DAN FILTER
$cari = trim($_GET['cari'] ?? '');
$filter = $_GET['status'] ?? '';

$where = [];
$params = [];

if ($cari !== '') {
    $where[] = "(
        ub.kode_unit LIKE ?
        OR b.nama_barang LIKE ?
        OR b.kode_barang LIKE ?
    )";

    $keyword = "%{$cari}%";
    $params[] = $keyword;
    $params[] = $keyword;
    $params[] = $keyword;
}

if (in_array($filter, ['tersedia', 'dipinjam', 'rusak'], true)) {
    $where[] = "ub.status = ?";
    $params[] = $filter;
}

$where_sql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// STATISTIK
$total_unit = (int)$pdo->query("
    SELECT COUNT(*) FROM unit_barang
")->fetchColumn();

$total_tersedia = (int)$pdo->query("
    SELECT COUNT(*) FROM unit_barang WHERE status = 'tersedia'
")->fetchColumn();

$total_dipinjam = (int)$pdo->query("
    SELECT COUNT(*) FROM unit_barang WHERE status = 'dipinjam'
")->fetchColumn();

$total_rusak = (int)$pdo->query("
    SELECT COUNT(*) FROM unit_barang WHERE status = 'rusak'
")->fetchColumn();

// DATA UNIT
$sql = "
    SELECT
        ub.id_unit,
        ub.kode_unit,
        ub.status,
        b.nama_barang,
        b.kode_barang,
        k.nama_kategori
    FROM unit_barang ub
    LEFT JOIN barang b ON b.id_barang = ub.id_barang
    LEFT JOIN kategori k ON k.id_kategori = b.id_kategori
    $where_sql
    ORDER BY ub.id_unit DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$daftar_unit = $stmt->fetchAll();

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<style>
.opname-page {
    width: 100%;
    min-width: 0;
    padding: 17px 20px;
    box-sizing: border-box;
    color: #17243b;
}

.opname-page * {
    box-sizing: border-box;
}

.opname-heading {
    margin-bottom: 17px;
}

.opname-heading h1 {
    font-size: 21px;
    font-weight: 800;
    margin: 0;
}

.opname-heading p {
    color: #8993a3;
    font-size: 11px;
    margin: 5px 0 0;
}

.opname-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 11px;
    margin-bottom: 15px;
}

.opname-stat {
    background: white;
    border: 1px solid #e9edf3;
    border-radius: 9px;
    padding: 13px;
    box-shadow: 0 3px 12px rgba(25,39,60,.035);
}

.opname-stat span {
    display: block;
    font-size: 10px;
    color: #8993a3;
}

.opname-stat strong {
    display: block;
    font-size: 21px;
    color: #17243b;
    margin-top: 5px;
}

.opname-alert {
    padding: 10px 13px;
    border-radius: 7px;
    font-size: 11px;
    margin-bottom: 13px;
}

.opname-alert.success {
    background: #e8f7ee;
    color: #28734b;
}

.opname-alert.error {
    background: #ffeded;
    color: #b53b3b;
}

.opname-toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    flex-wrap: wrap;
    background: white;
    border: 1px solid #e9edf3;
    border-radius: 9px;
    padding: 12px;
    margin-bottom: 12px;
}

.opname-search {
    display: flex;
    gap: 7px;
    flex: 1;
    min-width: 220px;
}

.opname-search input,
.opname-search select {
    height: 34px;
    border: 1px solid #dce2eb;
    border-radius: 6px;
    padding: 0 9px;
    font-size: 10px;
    outline: none;
    background: white;
}

.opname-search input {
    flex: 1;
    min-width: 80px;
}

.opname-search button {
    height: 34px;
    border: none;
    border-radius: 6px;
    padding: 0 14px;
    background: #c69b45;
    color: white;
    font-size: 10px;
    font-weight: 700;
    cursor: pointer;
}

.opname-table-wrap {
    background: white;
    border: 1px solid #e9edf3;
    border-radius: 9px;
    overflow-x: auto;
    box-shadow: 0 3px 12px rgba(25,39,60,.035);
}

.opname-table {
    width: 100%;
    min-width: 700px;
    border-collapse: collapse;
}

.opname-table th {
    background: #f7f8fa;
    color: #68758a;
    font-size: 9px;
    font-weight: 700;
    text-align: left;
    padding: 12px 10px;
    white-space: nowrap;
}

.opname-table td {
    padding: 11px 10px;
    border-top: 1px solid #edf0f4;
    font-size: 10px;
    color: #354157;
    vertical-align: middle;
}

.opname-table tr:hover td {
    background: #fcfcfd;
}

.opname-code {
    font-weight: 700;
    color: #17243b;
}

.opname-status {
    display: inline-block;
    padding: 4px 8px;
    border-radius: 15px;
    font-size: 9px;
    font-weight: 700;
}

.status-tersedia {
    background: #e8f7ee;
    color: #28734b;
}

.status-dipinjam {
    background: #e5efff;
    color: #315b9c;
}

.status-rusak {
    background: #ffeded;
    color: #b53b3b;
}

.opname-form {
    display: flex;
    align-items: center;
    gap: 5px;
}

.opname-form select {
    height: 29px;
    border: 1px solid #dce2eb;
    border-radius: 5px;
    padding: 0 6px;
    font-size: 9px;
    background: white;
}

.opname-form button {
    height: 29px;
    border: none;
    border-radius: 5px;
    padding: 0 9px;
    background: #17243b;
    color: white;
    font-size: 9px;
    cursor: pointer;
}

.opname-disabled {
    color: #8993a3;
    font-size: 9px;
}

.opname-empty {
    text-align: center;
    padding: 30px !important;
    color: #8993a3 !important;
}

.opname-note {
    margin-top: 12px;
    color: #8993a3;
    font-size: 10px;
    line-height: 1.6;
}

@media(max-width: 850px) {
    .opname-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media(max-width: 550px) {
    .opname-page {
        padding: 13px;
    }

    .opname-toolbar {
        align-items: stretch;
    }

    .opname-search {
        min-width: 100%;
    }
}
</style>

<div class="opname-page">

    <div class="opname-heading">
        <h1>Stock Opname</h1>
        <p>Pemeriksaan dan pemantauan kondisi unit inventaris.</p>
    </div>

    <?php if ($pesan !== ''): ?>
        <div class="opname-alert <?= $jenis_pesan ?>">
            <?= e($pesan) ?>
        </div>
    <?php endif; ?>

    <div class="opname-stats">
        <div class="opname-stat">
            <span>Total Unit</span>
            <strong><?= $total_unit ?></strong>
        </div>

        <div class="opname-stat">
            <span>Unit Tersedia</span>
            <strong><?= $total_tersedia ?></strong>
        </div>

        <div class="opname-stat">
            <span>Sedang Dipinjam</span>
            <strong><?= $total_dipinjam ?></strong>
        </div>

        <div class="opname-stat">
            <span>Unit Rusak</span>
            <strong><?= $total_rusak ?></strong>
        </div>
    </div>

    <div class="opname-toolbar">
        <form method="GET" class="opname-search">

            <input
                type="text"
                name="cari"
                placeholder="Cari nama barang atau kode unit..."
                value="<?= e($cari) ?>"
            >

            <select name="status">
                <option value="">Semua Status</option>
                <option value="tersedia" <?= $filter === 'tersedia' ? 'selected' : '' ?>>Tersedia</option>
                <option value="dipinjam" <?= $filter === 'dipinjam' ? 'selected' : '' ?>>Dipinjam</option>
                <option value="rusak" <?= $filter === 'rusak' ? 'selected' : '' ?>>Rusak</option>
            </select>

            <button type="submit">Cari</button>
        </form>
    </div>

    <div class="opname-table-wrap">
        <table class="opname-table">
            <thead>
                <tr>
                    <th>No.</th>
                    <th>Kode Unit</th>
                    <th>Nama Barang</th>
                    <th>Kode Barang</th>
                    <th>Kategori</th>
                    <th>Status</th>
                    <th>Pemeriksaan</th>
                </tr>
            </thead>

            <tbody>
                <?php if (empty($daftar_unit)): ?>
                    <tr>
                        <td colspan="7" class="opname-empty">
                            Data unit barang tidak ditemukan.
                        </td>
                    </tr>
                <?php else: ?>

                    <?php $no = 1; ?>
                    <?php foreach ($daftar_unit as $unit): ?>

                        <tr>
                            <td><?= $no++ ?></td>

                            <td class="opname-code">
                                <?= e($unit['kode_unit']) ?>
                            </td>

                            <td><?= e($unit['nama_barang'] ?? '-') ?></td>

                            <td><?= e($unit['kode_barang'] ?? '-') ?></td>

                            <td><?= e($unit['nama_kategori'] ?? '-') ?></td>

                            <td>
                                <span class="opname-status status-<?= e($unit['status']) ?>">
                                    <?= ucfirst(e($unit['status'])) ?>
                                </span>
                            </td>

                            <td>
                                <?php if ($unit['status'] === 'dipinjam'): ?>
                                    <span class="opname-disabled">Tidak dapat diubah</span>
                                <?php else: ?>

                                    <form method="POST" class="opname-form"
                                        onsubmit="return confirm('Simpan perubahan status unit ini?')">

                                        <input type="hidden" name="id_unit"
                                            value="<?= (int)$unit['id_unit'] ?>">

                                        <select name="status" required>
                                            <option value="tersedia"
                                                <?= $unit['status'] === 'tersedia' ? 'selected' : '' ?>>
                                                Tersedia
                                            </option>

                                            <option value="rusak"
                                                <?= $unit['status'] === 'rusak' ? 'selected' : '' ?>>
                                                Rusak
                                            </option>
                                        </select>

                                        <button type="submit">Simpan</button>
                                    </form>

                                <?php endif; ?>
                            </td>
                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <p class="opname-note">
        Catatan: unit yang sedang dipinjam tidak dapat diubah melalui Stock Opname.
        Jika unit rusak, ubah status menjadi Rusak agar tidak dihitung sebagai unit tersedia.
    </p>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
