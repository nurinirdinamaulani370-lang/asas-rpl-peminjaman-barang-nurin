
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['id_user']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: ../login.php');
    exit;
}

$page_title = 'Data Peminjaman';
$pesan = '';
$receiptId = 0;
$receiptType = '';

/* PROSES PERUBAHAN STATUS */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ubah_status'])) {
    $id = (int)($_POST['id_peminjaman'] ?? 0);
    $status = $_POST['status'] ?? '';

    $statusValid = ['menunggu', 'disetujui', 'ditolak', 'dikembalikan'];

    if ($id > 0 && in_array($status, $statusValid, true)) {
        try {
            $pdo->beginTransaction();

            $cek = $pdo->prepare("
                SELECT status, tgl_kembali_rencana
                FROM peminjaman
                WHERE id_peminjaman = ?
                FOR UPDATE
            ");
            $cek->execute([$id]);
            $data = $cek->fetch();

            if (!$data) {
                throw new Exception('Data peminjaman tidak ditemukan.');
            }

            $statusLama = $data['status'];

            if ($statusLama === 'dikembalikan') {
                throw new Exception('Peminjaman yang sudah dikembalikan tidak dapat diubah.');
            }

            if ($status === 'disetujui' && $statusLama !== 'menunggu') {
                throw new Exception('Hanya pengajuan yang menunggu yang dapat disetujui.');
            }

            if ($status === 'ditolak' && $statusLama !== 'menunggu') {
                throw new Exception('Hanya pengajuan yang menunggu yang dapat ditolak.');
            }

            if ($status === 'dikembalikan' && $statusLama !== 'disetujui') {
                throw new Exception('Hanya peminjaman yang disetujui yang dapat dikembalikan.');
            }

            $update = $pdo->prepare("
                UPDATE peminjaman
                SET status = ?, id_petugas = ?
                WHERE id_peminjaman = ?
            ");
            $update->execute([$status, $_SESSION['id_user'], $id]);

            /*
             * Unit baru berstatus dipinjam ketika pengajuan disetujui.
             * Unit dikembalikan menjadi tersedia ketika pengembalian dicatat.
             */
            if ($status === 'disetujui') {
                $unit = $pdo->prepare("
                    UPDATE unit_barang ub
                    JOIN detail_peminjaman dp ON dp.id_unit = ub.id_unit
                    SET ub.status = 'dipinjam'
                    WHERE dp.id_peminjaman = ?
                ");
                $unit->execute([$id]);
            }

            if ($status === 'dikembalikan') {
                $unit = $pdo->prepare("
                    UPDATE unit_barang ub
                    JOIN detail_peminjaman dp ON dp.id_unit = ub.id_unit
                    SET ub.status = 'tersedia'
                    WHERE dp.id_peminjaman = ?
                ");
                $unit->execute([$id]);

                $detail = $pdo->prepare("
                    SELECT id_detail
                    FROM detail_peminjaman
                    WHERE id_peminjaman = ?
                ");
                $detail->execute([$id]);
                $detailIds = $detail->fetchAll(PDO::FETCH_COLUMN);
                $hariTerlambat = max(
                    0,
                    (int)((strtotime(date('Y-m-d')) - strtotime($data['tgl_kembali_rencana'])) / 86400)
                );
                $simpanPengembalian = $pdo->prepare("
                    INSERT INTO pengembalian
                        (id_detail, id_petugas, tgl_kembali, kondisi_kembali, hari_terlambat, denda, catatan)
                    VALUES (?, ?, CURRENT_DATE, 'baik', ?, 0, ?)
                ");

                foreach ($detailIds as $idDetail) {
                    $simpanPengembalian->execute([
                        $idDetail,
                        $_SESSION['id_user'],
                        $hariTerlambat,
                        'Pengembalian dicatat melalui Data Peminjaman.'
                    ]);
                }
            }

            if ($status === 'ditolak') {
                $unit = $pdo->prepare("
                    UPDATE unit_barang ub
                    JOIN detail_peminjaman dp ON dp.id_unit = ub.id_unit
                    SET ub.status = 'tersedia'
                    WHERE dp.id_peminjaman = ?
                    AND ub.status = 'dipinjam'
                ");
                $unit->execute([$id]);
            }

            $pdo->commit();

            $jenisStruk = $status === 'dikembalikan' ? 'kembali' : 'pinjam';
            $query = http_build_query([
                'status' => 'berhasil',
                'struk' => in_array($status, ['disetujui', 'dikembalikan'], true) ? $id : null,
                'jenis' => in_array($status, ['disetujui', 'dikembalikan'], true) ? $jenisStruk : null
            ]);
            header('Location: peminjaman.php?' . $query);
            exit;

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $pesan = $e instanceof PDOException
                ? 'Gagal memperbarui status. Periksa kembali data peminjaman.'
                : $e->getMessage();
        }
    } else {
        $pesan = 'Data perubahan status tidak valid.';
    }
}

if (isset($_GET['status']) && $_GET['status'] === 'berhasil') {
    $pesan = 'Status peminjaman berhasil diperbarui.';
    $receiptId = (int)($_GET['struk'] ?? 0);
    $receiptType = $_GET['jenis'] ?? '';
    if (!in_array($receiptType, ['pinjam', 'kembali'], true)) {
        $receiptId = 0;
        $receiptType = '';
    }
}

/* PENCARIAN DAN FILTER */
$cari = trim($_GET['cari'] ?? '');
$filter = $_GET['filter'] ?? '';

$where = [];
$params = [];

if ($cari !== '') {
    $where[] = "(
        u.nama_lengkap LIKE ?
        OR p.catatan LIKE ?
        OR CAST(p.id_peminjaman AS CHAR) LIKE ?
    )";

    $params[] = "%$cari%";
    $params[] = "%$cari%";
    $params[] = "%$cari%";
}

if (in_array($filter, ['menunggu', 'disetujui', 'ditolak', 'dikembalikan'], true)) {
    $where[] = "p.status = ?";
    $params[] = $filter;
}

$sql = "
    SELECT
        p.id_peminjaman,
        p.id_user,
        p.tgl_pengajuan,
        p.tgl_pinjam,
        p.tgl_kembali_rencana,
        p.status,
        p.catatan,
        u.nama_lengkap,
        COUNT(dp.id_detail) AS jumlah_unit,
        GROUP_CONCAT(
            DISTINCT b.nama_barang
            ORDER BY b.nama_barang
            SEPARATOR ', '
        ) AS daftar_barang
    FROM peminjaman p
    LEFT JOIN users u ON u.id_user = p.id_user
    LEFT JOIN detail_peminjaman dp ON dp.id_peminjaman = p.id_peminjaman
    LEFT JOIN unit_barang ub ON ub.id_unit = dp.id_unit
    LEFT JOIN barang b ON b.id_barang = ub.id_barang
";

if ($where) {
    $sql .= " WHERE " . implode(' AND ', $where);
}

$sql .= "
    GROUP BY
        p.id_peminjaman,
        p.id_user,
        p.tgl_pengajuan,
        p.tgl_pinjam,
        p.tgl_kembali_rencana,
        p.status,
        p.catatan,
        u.nama_lengkap
    ORDER BY p.id_peminjaman DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$dataPeminjaman = $stmt->fetchAll();

/* STATISTIK */
$total = (int)$pdo->query("SELECT COUNT(*) FROM peminjaman")->fetchColumn();

$menunggu = (int)$pdo->query("
    SELECT COUNT(*) FROM peminjaman WHERE status = 'menunggu'
")->fetchColumn();

$disetujui = (int)$pdo->query("
    SELECT COUNT(*) FROM peminjaman WHERE status = 'disetujui'
")->fetchColumn();

$dikembalikan = (int)$pdo->query("
    SELECT COUNT(*) FROM peminjaman WHERE status = 'dikembalikan'
")->fetchColumn();

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<main class="main-content">
    <div class="topbar">
        <div>
            <div class="page-eyebrow">MANAJEMEN INVENTARIS</div>
            <h1>Data Peminjaman</h1>
            <p>Pantau dan kelola seluruh pengajuan peminjaman barang.</p>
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
            <div class="alert <?= isset($_GET['status']) ? 'alert-success' : 'alert-danger' ?>">
                <?= htmlspecialchars($pesan) ?>
            </div>
            <?php if ($receiptId > 0): ?>
                <a class="receipt-action" href="../struk_peminjaman.php?id=<?= $receiptId ?>&amp;jenis=<?= htmlspecialchars($receiptType) ?>">
                    Cetak struk <?= $receiptType === 'kembali' ? 'pengembalian' : 'peminjaman' ?>
                </a>
            <?php endif; ?>
        <?php endif; ?>

        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon">▤</div>
                <div>
                    <span>Total Peminjaman</span>
                    <h2><?= $total ?></h2>
                    <small>Seluruh pengajuan</small>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon">◷</div>
                <div>
                    <span>Menunggu</span>
                    <h2><?= $menunggu ?></h2>
                    <small>Perlu diperiksa</small>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon">✓</div>
                <div>
                    <span>Disetujui</span>
                    <h2><?= $disetujui ?></h2>
                    <small>Sedang dipinjam</small>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon">↩</div>
                <div>
                    <span>Dikembalikan</span>
                    <h2><?= $dikembalikan ?></h2>
                    <small>Sudah selesai</small>
                </div>
            </div>
        </div>

        <div class="panel">
            <div class="panel-header">
                <div>
                    <span class="section-label">DATA TRANSAKSI</span>
                    <h3>Daftar Peminjaman Barang</h3>
                </div>
                <span class="record-count"><?= count($dataPeminjaman) ?> Data</span>
            </div>

            <form method="GET" class="search-form">
                <input
                    type="text"
                    name="cari"
                    placeholder="Cari nama peminjam atau ID..."
                    value="<?= htmlspecialchars($cari) ?>"
                >

                <select name="filter">
                    <option value="">Semua Status</option>
                    <?php foreach (['menunggu', 'disetujui', 'ditolak', 'dikembalikan'] as $s): ?>
                        <option value="<?= $s ?>" <?= $filter === $s ? 'selected' : '' ?>>
                            <?= ucfirst($s) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <button type="submit" class="btn-search">Cari</button>
                <a href="peminjaman.php" class="btn-reset">Reset</a>
            </form>

            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Peminjam</th>
                            <th>Barang</th>
                            <th>Tanggal Pinjam</th>
                            <th>Rencana Kembali</th>
                            <th>Status</th>
                            <th>Kelola</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php if ($dataPeminjaman): ?>
                            <?php foreach ($dataPeminjaman as $item): ?>
                                <?php
                                $statusClass = [
                                    'menunggu' => 'badge-wait',
                                    'disetujui' => 'badge-approved',
                                    'ditolak' => 'badge-rejected',
                                    'dikembalikan' => 'badge-returned'
                                ][$item['status']] ?? 'badge-wait';
                                ?>
                                <tr>
                                    <td>
                                        <strong>#<?= (int)$item['id_peminjaman'] ?></strong>
                                    </td>

                                    <td>
                                        <strong><?= htmlspecialchars($item['nama_lengkap'] ?? 'Pengguna') ?></strong>
                                        <small class="sub-text">
                                            <?= (int)$item['jumlah_unit'] ?> Unit
                                        </small>
                                    </td>

                                    <td class="barang-cell">
                                        <?= htmlspecialchars($item['daftar_barang'] ?? '-') ?>
                                    </td>

                                    <td>
                                        <?= !empty($item['tgl_pinjam'])
                                            ? date('d/m/Y', strtotime($item['tgl_pinjam']))
                                            : '-' ?>
                                    </td>

                                    <td>
                                        <?= !empty($item['tgl_kembali_rencana'])
                                            ? date('d/m/Y', strtotime($item['tgl_kembali_rencana']))
                                            : '-' ?>
                                    </td>

                                    <td>
                                        <span class="status-badge <?= $statusClass ?>">
                                            <?= htmlspecialchars(ucfirst($item['status'])) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?php if ($item['status'] !== 'dikembalikan'): ?>
                                            <form method="POST" class="status-form"
                                                onsubmit="return confirm('Yakin ingin memperbarui status peminjaman ini?')">

                                                <input type="hidden" name="id_peminjaman"
                                                    value="<?= (int)$item['id_peminjaman'] ?>">

                                                <select name="status" required>
                                                    <?php if ($item['status'] === 'menunggu'): ?>
                                                        <option value="menunggu">Menunggu</option>
                                                        <option value="disetujui">Setujui</option>
                                                        <option value="ditolak">Tolak</option>
                                                    <?php elseif ($item['status'] === 'disetujui'): ?>
                                                        <option value="disetujui">Disetujui</option>
                                                        <option value="dikembalikan">Dikembalikan</option>
                                                    <?php elseif ($item['status'] === 'ditolak'): ?>
                                                        <option value="ditolak">Ditolak</option>
                                                    <?php endif; ?>
                                                </select>

                                                <button type="submit" name="ubah_status" class="btn-update">
                                                    Simpan
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <span class="finished-label">Selesai</span>
                                        <?php endif; ?>
                                        <?php if (in_array($item['status'], ['disetujui', 'dikembalikan'], true)): ?>
                                            <a class="receipt-action" href="../struk_peminjaman.php?id=<?= (int)$item['id_peminjaman'] ?>&amp;jenis=<?= $item['status'] === 'dikembalikan' ? 'kembali' : 'pinjam' ?>">
                                                Cetak struk
                                            </a>
                                        <?php endif; ?>
                                    </td>
                                </tr>

                                <?php if (!empty($item['catatan'])): ?>
                                    <tr class="note-row">
                                        <td colspan="7">
                                            <strong>Catatan:</strong>
                                            <?= htmlspecialchars($item['catatan']) ?>
                                        </td>
                                    </tr>
                                <?php endif; ?>

                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="empty-state">
                                    Belum ada data peminjaman.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>
</main>

<style>
.main-content {
    padding: 28px 34px 20px;
}

.topbar {
    width: 100%;
    max-width: 1250px;
    margin: 0 auto 24px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
}

.topbar h1 {
    margin: 4px 0 5px;
    color: #17233d;
    font-size: 27px;
    line-height: 1.2;
}

.topbar p {
    color: #8993a3;
    font-size: 12px;
}

.page-eyebrow {
    color: #b18b43;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.5px;
}

.topbar-user {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-shrink: 0;
}

.topbar-user strong,
.topbar-user small {
    display: block;
}

.topbar-user strong {
    color: #26344f;
    font-size: 12px;
}

.topbar-user small {
    margin-top: 3px;
    color: #939daa;
    font-size: 10px;
}

.user-avatar {
    width: 40px;
    height: 40px;
    display: grid;
    place-items: center;
    border-radius: 50%;
    background: #f4ecd9;
    color: #9a7a3a;
    font-weight: 800;
}

.content-area {
    width: 100%;
    max-width: 1250px;
    margin: 0 auto;
}

.stats-grid {
    margin-bottom: 22px;
}

.stat-card span {
    display: block;
    color: #8993a3;
    font-size: 11px;
    font-weight: 700;
}

.stat-card h2 {
    margin: 7px 0 5px;
}

.stat-card small {
    color: #a1a8b4;
    font-size: 10px;
}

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
.search-form select,
.status-form select {
    border: 1px solid #dfe3eb;
    border-radius: 8px;
    padding: 10px 12px;
    color: #34415b;
    background: white;
    font-size: 12px;
}

.search-form input {
    flex: 1;
    min-width: 240px;
    max-width: 620px;
}

.btn-search,
.btn-update {
    border: 0;
    border-radius: 8px;
    background: #172744;
    color: white;
    padding: 10px 15px;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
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
    vertical-align: middle;
}

.sub-text {
    display: block;
    margin-top: 5px;
    color: #929aaa;
    font-size: 11px;
}

.barang-cell {
    max-width: 220px;
    line-height: 1.6;
}

.status-badge {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 800;
}

.badge-wait {
    background: #fff5df;
    color: #a7791e;
}

.badge-approved {
    background: #e9f5ed;
    color: #267447;
}

.badge-rejected {
    background: #fff0ef;
    color: #bd4a45;
}

.badge-returned {
    background: #edf2fa;
    color: #385b89;
}

.status-form {
    display: flex;
    flex-direction: column;
    gap: 6px;
    min-width: 115px;
}

.status-form select {
    width: 100%;
}

.btn-update {
    background: #b18b43;
}

.btn-update:hover {
    background: #967234;
}

.finished-label {
    color: #267447;
    font-weight: 700;
    font-size: 11px;
}

.note-row td {
    padding-top: 0;
    color: #8992a2;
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

@media(max-width: 650px) {
    .main-content {
        padding: 18px 12px;
    }

    .topbar {
        align-items: flex-start;
    }

    .topbar-user {
        display: none;
    }

    .topbar h1 {
        font-size: 22px;
    }

    .stats-grid {
        grid-template-columns: 1fr;
    }

    .panel {
        padding: 15px;
    }

    .search-form input,
    .search-form select,
    .btn-search,
    .btn-reset {
        width: 100%;
        max-width: none;
        flex: none;
        justify-content: center;
    }

    .panel-header {
        align-items: flex-start;
    }
}
</style>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
