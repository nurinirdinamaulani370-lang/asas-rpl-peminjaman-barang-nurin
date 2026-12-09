<?php
session_start();
require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['id_user']) || ($_SESSION['role'] ?? '') !== 'petugas') {
    header('Location: ../login.php');
    exit;
}

$page_title = 'Barcode Barang';

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function barcodeCode39($value) {
    static $patterns = [
        '0' => 0x034, '1' => 0x121, '2' => 0x061, '3' => 0x160, '4' => 0x031,
        '5' => 0x130, '6' => 0x070, '7' => 0x025, '8' => 0x124, '9' => 0x064,
        'A' => 0x109, 'B' => 0x049, 'C' => 0x148, 'D' => 0x019, 'E' => 0x118,
        'F' => 0x058, 'G' => 0x00D, 'H' => 0x10C, 'I' => 0x04C, 'J' => 0x01C,
        'K' => 0x103, 'L' => 0x043, 'M' => 0x142, 'N' => 0x013, 'O' => 0x112,
        'P' => 0x052, 'Q' => 0x007, 'R' => 0x106, 'S' => 0x046, 'T' => 0x016,
        'U' => 0x181, 'V' => 0x0C1, 'W' => 0x1C0, 'X' => 0x091, 'Y' => 0x190,
        'Z' => 0x0D0, '-' => 0x085, '.' => 0x184, ' ' => 0x0C4, '$' => 0x0A8,
        '/' => 0x0A2, '+' => 0x08A, '%' => 0x02A, '*' => 0x094
    ];

    $value = strtoupper((string)$value);
    $modules = '';
    $x = 10;

    foreach (str_split('*' . $value . '*') as $character) {
        $pattern = $patterns[$character] ?? null;
        if ($pattern === null) {
            return '';
        }

        for ($index = 0; $index < 9; $index++) {
            $wide = ($pattern & (1 << (8 - $index))) !== 0;
            $width = $wide ? 6 : 2;

            if ($index % 2 === 0) {
                $modules .= '<rect x="' . $x . '" y="5" width="' . $width . '" height="38"/>';
            }

            $x += $width;
        }

        $x += 2;
    }

    $svgWidth = $x + 8;
    $labelX = (int)($svgWidth / 2);

    return '<svg class="barcode-svg" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $svgWidth . ' 62" role="img" aria-label="Barcode ' . e($value) . '">'
        . '<rect width="100%" height="100%" fill="#fff"/>'
        . $modules
        . '<text x="' . $labelX . '" y="58" text-anchor="middle" font-family="Arial,sans-serif" font-size="10">' . e($value) . '</text>'
        . '</svg>';
}

$kolomUnit = $pdo->query('SHOW COLUMNS FROM unit_barang')->fetchAll(PDO::FETCH_COLUMN);
$kodeUnitColumn = in_array('kode_unit', $kolomUnit, true)
    ? 'kode_unit'
    : (in_array('kode_aset', $kolomUnit, true) ? 'kode_aset' : null);
$kodeUnitExpression = $kodeUnitColumn
    ? 'ub.' . $kodeUnitColumn
    : 'CAST(ub.id_unit AS CHAR)';

$stmt = $pdo->query("
    SELECT
        b.id_barang,
        b.kode_barang,
        b.nama_barang,
        ub.id_unit,
        {$kodeUnitExpression} AS kode_unit,
        ub.status AS status_unit
    FROM barang b
    INNER JOIN unit_barang ub ON ub.id_barang = b.id_barang
    ORDER BY b.nama_barang, ub.id_unit
");
$units = $stmt->fetchAll(PDO::FETCH_ASSOC);

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<main class="main-content">
    <style>
        .barcode-page { width: 100%; max-width: 1250px; margin: 0 auto; }
        .barcode-heading { display: flex; justify-content: space-between; align-items: center; gap: 16px; margin-bottom: 20px; }
        .barcode-heading h1 { margin: 0; color: #17243b; font-size: 25px; }
        .barcode-heading p { margin-top: 6px; color: #8993a3; font-size: 12px; }
        .barcode-actions { display: flex; gap: 9px; }
        .barcode-actions button, .barcode-actions a { display: inline-flex; align-items: center; justify-content: center; min-height: 40px; padding: 0 15px; border: 0; border-radius: 7px; background: #101d35; color: #fff; font: inherit; font-size: 11px; font-weight: 700; text-decoration: none; cursor: pointer; }
        .barcode-actions a { background: #e9edf3; color: #344158; }
        .barcode-info { margin-bottom: 18px; padding: 13px 15px; border: 1px solid #eee5d1; border-radius: 8px; background: #f8f6ef; color: #806b3f; font-size: 11px; line-height: 1.6; }
        .barcode-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; }
        .barcode-label { min-width: 0; padding: 17px; border: 1px dashed #cfd5df; border-radius: 9px; background: #fff; text-align: center; break-inside: avoid; }
        .barcode-label strong { display: block; color: #17243b; font-size: 12px; }
        .barcode-label small { display: block; margin-top: 4px; color: #8993a3; font-size: 10px; }
        .barcode-svg { display: block; width: 100%; max-width: 250px; height: auto; margin: 12px auto 0; }
        .barcode-empty { grid-column: 1 / -1; padding: 30px; border-radius: 9px; background: #fff; color: #8993a3; text-align: center; }
        @media (max-width: 900px) { .barcode-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 600px) {
            .barcode-heading { align-items: flex-start; flex-direction: column; }
            .barcode-actions { width: 100%; }
            .barcode-actions button, .barcode-actions a { flex: 1; }
            .barcode-grid { grid-template-columns: 1fr; }
        }
        @media print {
            body { background: #fff; }
            .sidebar, .app-footer, .barcode-actions, .barcode-info { display: none !important; }
            .main-content { width: 100% !important; max-width: none !important; margin: 0 !important; padding: 0 !important; overflow: visible !important; }
            .barcode-page { max-width: none; }
            .barcode-heading { margin-bottom: 12px; }
            .barcode-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px; }
            .barcode-label { padding: 10px; }
        }
    </style>

    <section class="barcode-page">
        <div class="barcode-heading">
            <div>
                <h1>Barcode Barang</h1>
                <p>Cetak label untuk dipindai melalui menu Scan Barcode.</p>
            </div>
            <div class="barcode-actions">
                <a href="dashboard.php">Kembali</a>
                <button type="button" onclick="window.print()">Cetak / Simpan PDF</button>
            </div>
        </div>

        <div class="barcode-info">
            Satu label dibuat untuk setiap unit aset yang terdaftar (<?= count($units) ?> label).
            Kode barcode setiap unit berbeda. Di dialog cetak, pilih tujuan
            <strong>Save as PDF / Simpan sebagai PDF</strong> untuk mengekspor lembar label.
        </div>

        <div class="barcode-grid">
            <?php if (!$units): ?>
                <div class="barcode-empty">Belum ada unit barang untuk dibuatkan barcode.</div>
            <?php else: ?>
                <?php foreach ($units as $unit): ?>
                    <?php
                    $kodeBarcodeUnit = strtoupper(trim((string)$unit['kode_unit']));
                    $kodeBarcode = preg_match('/^[0-9A-Z .\-$\/+%]+$/', $kodeBarcodeUnit)
                        ? $kodeBarcodeUnit
                        : 'UNIT' . str_pad((string)$unit['id_unit'], 8, '0', STR_PAD_LEFT);
                    ?>
                    <article class="barcode-label">
                        <strong><?= e($unit['nama_barang']) ?></strong>
                        <small>Kode barang: <?= e($unit['kode_barang']) ?></small>
                        <small>Kode unit: <?= e($unit['kode_unit'] ?: '-') ?> · <?= e(ucfirst($unit['status_unit'])) ?></small>
                        <?= barcodeCode39($kodeBarcode) ?>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </section>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
