
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$base_url = $base_url ?? '/peminjaman_barang';

$nama_user = $_SESSION['nama_lengkap'] ?? 'Pengguna';
$role_user = $_SESSION['role'] ?? 'peminjam';

$current_page = basename($_SERVER['PHP_SELF']);

$menus = [
    'admin' => [
        [
            'judul' => 'MENU UTAMA',
            'items' => [
                ['dashboard.php', 'Dashboard', '▦'],
                ['barang.php', 'Data Barang', '▤'],
                ['unit_aset.php', 'Unit Aset', '▣'],
                ['kategori.php', 'Kategori Barang', '▧'],
            ]
        ],
        [
            'judul' => 'MANAJEMEN',
            'items' => [
                ['peminjaman.php', 'Data Peminjaman', '⇄'],
                ['pengembalian.php', 'Pengembalian', '↩'],
                ['opname.php', 'Stock Opname', '▥'],
                ['pengguna.php', 'Data Pengguna', '♙'],
                ['laporan.php', 'Laporan', '▤'],
            ]
        ],
    ],

    'petugas' => [
        [
            'judul' => 'MENU UTAMA',
            'items' => [
                ['dashboard.php', 'Dashboard', '▦'],
                ['peminjaman.php', 'Data Peminjaman', '⇄'],
                ['barcode.php', 'Barcode & PDF', '▤'],
                ['persetujuan.php', 'Persetujuan', '✓'],
                ['pengembalian.php', 'Pengembalian', '↩'],
                ['opname.php', 'Stock Opname', '▥'],
            ]
        ],
    ],

    'peminjam' => [
        [
            'judul' => 'MENU PEMINJAM',
            'items' => [
                ['dashboard.php', 'Dashboard', '▦'],
                ['daftar_barang.php', 'Daftar Barang', '▤'],
                ['scan_barcode.php', 'Scan Barcode', '▥'],
                ['ajukan_peminjaman.php', 'Ajukan Peminjaman', '＋'],
                ['riwayat.php', 'Riwayat Peminjaman', '◷'],
            ]
        ],
    ],
];

$folder_role = in_array($role_user, ['admin', 'petugas', 'peminjam'], true)
    ? $role_user
    : 'peminjam';

$menu_role = $menus[$folder_role] ?? $menus['peminjam'];
?>

<aside class="sidebar" id="sidebar">

    <!-- BRAND -->
    <div class="sidebar-brand">
        <div class="brand-symbol">I</div>

        <div class="brand-text">
            <strong>INVENTRA</strong>
            <span>ASSET MANAGEMENT</span>
        </div>
    </div>

    <div class="sidebar-divider"></div>

    <!-- MENU -->
    <div class="sidebar-section-title">
        NAVIGASI <?= strtoupper($folder_role) ?>
    </div>

    <nav class="sidebar-menu">

        <?php foreach ($menu_role as $group): ?>

            <div class="sidebar-section-title">
                <?= htmlspecialchars($group['judul']) ?>
            </div>

            <?php foreach ($group['items'] as $item): ?>

                <?php
                    $file = $item[0];
                    $label = $item[1];
                    $icon = $item[2];

                    $active = ($current_page === $file);
                ?>

                <a
                    href="<?= htmlspecialchars($base_url . '/' . $folder_role . '/' . $file) ?>"
                    class="sidebar-link <?= $active ? 'active' : '' ?>"
                >
                    <span class="sidebar-icon">
                        <?= htmlspecialchars($icon) ?>
                    </span>

                    <span class="sidebar-link-text">
                        <?= htmlspecialchars($label) ?>
                    </span>

                    <?php if ($active): ?>
                        <span class="active-indicator"></span>
                    <?php endif; ?>
                </a>

            <?php endforeach; ?>

        <?php endforeach; ?>

    </nav>

    <!-- BAGIAN BAWAH -->
    <div class="sidebar-bottom">

        <div class="sidebar-bottom-line"></div>

        <div class="sidebar-user">

            <div class="sidebar-user-avatar">
                <?= htmlspecialchars(strtoupper(substr($nama_user, 0, 1))) ?>
            </div>

            <div class="sidebar-user-info">
                <strong>
                    <?= htmlspecialchars($nama_user) ?>
                </strong>

                <span>
                    <?= htmlspecialchars($role_user) ?>
                </span>
            </div>

        </div>

        <a
            href="<?= htmlspecialchars($base_url . '/logout.php') ?>"
            class="sidebar-logout"
            onclick="return confirm('Apakah kamu yakin ingin keluar?')"
        >
            <span>↪</span>
            <span>Keluar dari Sistem</span>
        </a>

    </div>

</aside>
