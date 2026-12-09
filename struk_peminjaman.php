<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/config/database.php';

if (!isset($_SESSION['id_user']) || !in_array($_SESSION['role'] ?? '', ['admin', 'petugas'], true)) {
    header('Location: login.php');
    exit;
}

$id = (int)($_GET['id'] ?? 0);
$jenis = $_GET['jenis'] ?? '';

if ($id <= 0 || !in_array($jenis, ['pinjam', 'kembali'], true)) {
    http_response_code(404);
    exit('Struk tidak ditemukan.');
}

$kolomUnit = $pdo->query('SHOW COLUMNS FROM unit_barang')->fetchAll(PDO::FETCH_COLUMN);
$kodeUnitColumn = in_array('kode_unit', $kolomUnit, true)
    ? 'kode_unit'
    : (in_array('kode_aset', $kolomUnit, true) ? 'kode_aset' : null);
$kodeUnitExpression = $kodeUnitColumn
    ? 'ub.' . $kodeUnitColumn
    : 'CAST(ub.id_unit AS CHAR)';

$stmt = $pdo->prepare("
    SELECT
        p.id_peminjaman,
        p.tgl_pengajuan,
        p.tgl_pinjam,
        p.tgl_kembali_rencana,
        p.status,
        p.catatan,
        peminjam.nama_lengkap AS nama_peminjam,
        penyetuju.nama_lengkap AS nama_penyetuju,
        dp.id_detail,
        b.nama_barang,
        b.kode_barang,
        {$kodeUnitExpression} AS kode_aset,
        k.tgl_kembali,
        k.kondisi_kembali,
        k.hari_terlambat,
        k.denda,
        k.catatan AS catatan_kembali,
        pengembali.nama_lengkap AS nama_pengembali
    FROM peminjaman p
    JOIN users peminjam ON peminjam.id_user = p.id_user
    LEFT JOIN users penyetuju ON penyetuju.id_user = p.id_petugas
    JOIN detail_peminjaman dp ON dp.id_peminjaman = p.id_peminjaman
    JOIN unit_barang ub ON ub.id_unit = dp.id_unit
    JOIN barang b ON b.id_barang = ub.id_barang
    LEFT JOIN pengembalian k ON k.id_detail = dp.id_detail
    LEFT JOIN users pengembali ON pengembali.id_user = k.id_petugas
    WHERE p.id_peminjaman = ?
    ORDER BY b.nama_barang, ub.id_unit
");
$stmt->execute([$id]);
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (!$items || ($jenis === 'pinjam' && !in_array($items[0]['status'], ['disetujui', 'dikembalikan'], true))
    || ($jenis === 'kembali' && $items[0]['status'] !== 'dikembalikan')) {
    http_response_code(404);
    exit('Struk tidak ditemukan atau status transaksi belum sesuai.');
}

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function tanggalStruk($tanggal, $denganWaktu = false) {
    if (!$tanggal) {
        return '-';
    }

    $waktu = strtotime($tanggal);
    return $waktu ? date($denganWaktu ? 'd/m/Y H:i' : 'd/m/Y', $waktu) : '-';
}

$transaksi = $items[0];
$judul = $jenis === 'pinjam' ? 'BUKTI PEMINJAMAN BARANG' : 'BUKTI PENGEMBALIAN BARANG';
$kembaliUrl = ($_SESSION['role'] === 'admin' ? 'admin' : 'petugas') . '/peminjaman.php';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= h($judul) ?> #<?= (int)$transaksi['id_peminjaman'] ?> | INVENTRA</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 32px 16px;
            background: #f2f4f7;
            color: #1b2940;
            font: 14px Arial, sans-serif;
        }
        .receipt {
            width: 100%;
            max-width: 800px;
            margin: 0 auto;
            padding: 38px;
            background: #fff;
            border: 1px solid #e4e8ee;
            border-radius: 12px;
            box-shadow: 0 8px 28px rgba(16, 29, 53, .08);
        }
        .brand {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding-bottom: 20px;
            border-bottom: 2px solid #d5b36a;
        }
        .brand-name { font-size: 22px; font-weight: 800; letter-spacing: 2px; }
        .brand-caption { margin-top: 4px; color: #788397; font-size: 10px; letter-spacing: 1px; }
        .receipt-title { margin: 28px 0 6px; font-size: 19px; text-align: center; }
        .receipt-number { margin-bottom: 25px; color: #788397; text-align: center; }
        .details {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px 28px;
            margin-bottom: 24px;
        }
        .detail-label { display: block; margin-bottom: 4px; color: #788397; font-size: 11px; }
        .detail-value { font-weight: 700; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 11px 9px; border-bottom: 1px solid #e9edf3; text-align: left; vertical-align: top; }
        th { background: #f6f7f9; color: #647087; font-size: 10px; text-transform: uppercase; }
        td { font-size: 12px; }
        .note { margin-top: 22px; padding: 13px; background: #f7f8fa; border-radius: 7px; color: #59667b; line-height: 1.6; }
        .signature { display: flex; justify-content: space-between; gap: 30px; margin: 38px 10px 0; text-align: center; }
        .signature > div { width: 42%; }
        .signature-space { height: 65px; }
        .actions { display: flex; justify-content: center; gap: 10px; margin-top: 28px; }
        .actions a, .actions button { padding: 10px 16px; border: 0; border-radius: 7px; background: #101d35; color: white; font: inherit; text-decoration: none; cursor: pointer; }
        .actions a { background: #eef1f5; color: #26344b; }
        @media (max-width: 600px) {
            .receipt { padding: 23px 16px; }
            .details { grid-template-columns: 1fr; gap: 11px; }
            .table-wrap { overflow-x: auto; }
            table { min-width: 520px; }
        }
        @media print {
            body { padding: 0; background: #fff; }
            .receipt { max-width: none; padding: 12mm; border: 0; border-radius: 0; box-shadow: none; }
            .actions { display: none; }
        }
    </style>
</head>
<body>
    <main class="receipt">
        <header class="brand">
            <div>
                <div class="brand-name">INVENTRA</div>
                <div class="brand-caption">ASSET MANAGEMENT</div>
            </div>
            <strong>LABORATORY INVENTORY</strong>
        </header>

        <h1 class="receipt-title"><?= h($judul) ?></h1>
        <p class="receipt-number">Nomor transaksi: <strong>#<?= (int)$transaksi['id_peminjaman'] ?></strong></p>

        <section class="details">
            <div><span class="detail-label">Nama peminjam</span><span class="detail-value"><?= h($transaksi['nama_peminjam']) ?></span></div>
            <div><span class="detail-label">Status</span><span class="detail-value"><?= h(ucfirst($transaksi['status'])) ?></span></div>
            <div><span class="detail-label">Tanggal pengajuan</span><span class="detail-value"><?= h(tanggalStruk($transaksi['tgl_pengajuan'], true)) ?></span></div>
            <div><span class="detail-label">Tanggal pinjam</span><span class="detail-value"><?= h(tanggalStruk($transaksi['tgl_pinjam'])) ?></span></div>
            <div><span class="detail-label">Rencana kembali</span><span class="detail-value"><?= h(tanggalStruk($transaksi['tgl_kembali_rencana'])) ?></span></div>
            <?php if ($jenis === 'pinjam'): ?>
                <div><span class="detail-label">Disetujui oleh</span><span class="detail-value"><?= h($transaksi['nama_penyetuju'] ?: 'Administrator') ?></span></div>
            <?php else: ?>
                <div><span class="detail-label">Tanggal pengembalian</span><span class="detail-value"><?= h(tanggalStruk($transaksi['tgl_kembali'])) ?></span></div>
                <div><span class="detail-label">Diproses oleh</span><span class="detail-value"><?= h($transaksi['nama_pengembali'] ?: '-') ?></span></div>
            <?php endif; ?>
            <div><span class="detail-label">Dicetak pada</span><span class="detail-value"><?= date('d/m/Y H:i') ?></span></div>
        </section>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>No.</th>
                        <th>Kode aset</th>
                        <th>Kode barang</th>
                        <th>Nama barang</th>
                        <?php if ($jenis === 'kembali'): ?>
                            <th>Kondisi kembali</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $index => $item): ?>
                        <tr>
                            <td><?= $index + 1 ?></td>
                            <td><?= h($item['kode_aset'] ?: '-') ?></td>
                            <td><?= h($item['kode_barang'] ?: '-') ?></td>
                            <td><?= h($item['nama_barang']) ?></td>
                            <?php if ($jenis === 'kembali'): ?>
                                <td><?= h($item['kondisi_kembali'] ?: '-') ?></td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($jenis === 'pinjam' && $transaksi['catatan']): ?>
            <div class="note"><strong>Catatan peminjam:</strong> <?= h($transaksi['catatan']) ?></div>
        <?php elseif ($jenis === 'kembali'): ?>
            <div class="note">
                <strong>Catatan pengembalian:</strong>
                <?= h($transaksi['catatan_kembali'] ?: 'Tidak ada catatan.') ?>
                <?php if ($transaksi['hari_terlambat'] !== null): ?>
                    <br><strong>Hari terlambat:</strong> <?= (int)$transaksi['hari_terlambat'] ?>
                    <br><strong>Denda:</strong> Rp <?= number_format((float)$transaksi['denda'], 0, ',', '.') ?>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <section class="signature">
            <div>
                <div>Peminjam</div>
                <div class="signature-space"></div>
                <strong><?= h($transaksi['nama_peminjam']) ?></strong>
            </div>
            <div>
                <div><?= $jenis === 'pinjam' ? 'Petugas' : 'Petugas penerima' ?></div>
                <div class="signature-space"></div>
                <strong><?= h($jenis === 'pinjam' ? ($transaksi['nama_penyetuju'] ?: 'Administrator') : ($transaksi['nama_pengembali'] ?: '-')) ?></strong>
            </div>
        </section>

        <div class="actions">
            <a href="<?= h($kembaliUrl) ?>">Kembali</a>
            <button type="button" onclick="window.print()">Cetak struk</button>
        </div>
    </main>
</body>
</html>
