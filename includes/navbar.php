
<?php
// Alamat dasar aplikasi
$base_url = $base_url ?? '/peminjaman_barang';

$nama_user = $_SESSION['nama_lengkap'] ?? 'Pengguna';
$role_user = $_SESSION['role'] ?? 'pengunjung';

$inisial = strtoupper(substr($nama_user, 0, 1));
?>

<header class="topbar">

    <div class="topbar-left">

        <button class="mobile-menu" onclick="toggleSidebar()">
            ☰
        </button>

        <div>
            <div class="topbar-title">
                <?= htmlspecialchars($page_title ?? 'Dashboard') ?>
            </div>

            <div class="topbar-subtitle">
                INVENTRA / Sistem Manajemen Inventaris
            </div>
        </div>

    </div>

    <div class="profile">

        <div class="profile-avatar">
            <?= htmlspecialchars($inisial) ?>
        </div>

        <div>
            <div class="profile-name">
                <?= htmlspecialchars($nama_user) ?>
            </div>

            <div class="profile-role">
                <?= htmlspecialchars($role_user) ?>
            </div>
        </div>

        <a href="<?= htmlspecialchars($base_url) ?>/logout.php"
           class="btn btn-outline">
            Keluar
        </a>

    </div>

</header>
