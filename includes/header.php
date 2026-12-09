
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$base_url = '/peminjaman_barang';

$page_title = $page_title ?? 'Dashboard';
$nama_user = $_SESSION['nama_lengkap'] ?? 'Pengguna';
$role_user = $_SESSION['role'] ?? 'pengunjung';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= htmlspecialchars($page_title) ?> | INVENTRA</title>

    <!-- Memanggil CSS utama -->
    <link rel="stylesheet"
          href="/peminjaman_barang/assets/css/style.css?v=6">

</head>
<body>

<div class="app-layout">
