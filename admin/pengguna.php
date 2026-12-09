
<?php
session_start();
require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['id_user']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: ../login.php');
    exit;
}

$page_title = 'Data Pengguna';

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$pesan = '';
$jenis_pesan = 'success';

// PROSES FORM
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';

    try {
        if ($aksi === 'tambah') {
            $nama = trim($_POST['nama_lengkap'] ?? '');
            $username = trim($_POST['username'] ?? '');
            $password = $_POST['password'] ?? '';
            $role = $_POST['role'] ?? '';

            if ($nama === '' || $username === '' || $password === '') {
                throw new Exception('Semua kolom wajib diisi.');
            }

            if (!in_array($role, ['admin', 'petugas', 'peminjam'], true)) {
                throw new Exception('Role tidak valid.');
            }

            if (strlen($password) < 6) {
                throw new Exception('Password minimal 6 karakter.');
            }

            $cek = $pdo->prepare("SELECT id_user FROM users WHERE username = ?");
            $cek->execute([$username]);

            if ($cek->fetch()) {
                throw new Exception('Username sudah digunakan.');
            }

            $stmt = $pdo->prepare("
                INSERT INTO users (nama_lengkap, username, password, role)
                VALUES (?, ?, ?, ?)
            ");

            $stmt->execute([
                $nama,
                $username,
                password_hash($password, PASSWORD_DEFAULT),
                $role
            ]);

            $pesan = 'Pengguna berhasil ditambahkan.';
        }

        elseif ($aksi === 'edit') {
            $id = (int)($_POST['id_user'] ?? 0);
            $nama = trim($_POST['nama_lengkap'] ?? '');
            $username = trim($_POST['username'] ?? '');
            $password = $_POST['password'] ?? '';
            $role = $_POST['role'] ?? '';

            if ($id <= 0 || $nama === '' || $username === '') {
                throw new Exception('Data pengguna belum lengkap.');
            }

            if (!in_array($role, ['admin', 'petugas', 'peminjam'], true)) {
                throw new Exception('Role tidak valid.');
            }

            $cek = $pdo->prepare("
                SELECT id_user FROM users
                WHERE username = ? AND id_user != ?
            ");
            $cek->execute([$username, $id]);

            if ($cek->fetch()) {
                throw new Exception('Username sudah digunakan.');
            }

            if ($password !== '') {
                if (strlen($password) < 6) {
                    throw new Exception('Password minimal 6 karakter.');
                }

                $stmt = $pdo->prepare("
                    UPDATE users
                    SET nama_lengkap = ?, username = ?, password = ?, role = ?
                    WHERE id_user = ?
                ");

                $stmt->execute([
                    $nama,
                    $username,
                    password_hash($password, PASSWORD_DEFAULT),
                    $role,
                    $id
                ]);
            } else {
                $stmt = $pdo->prepare("
                    UPDATE users
                    SET nama_lengkap = ?, username = ?, role = ?
                    WHERE id_user = ?
                ");

                $stmt->execute([$nama, $username, $role, $id]);
            }

            $pesan = 'Data pengguna berhasil diperbarui.';
        }

        elseif ($aksi === 'hapus') {
            $id = (int)($_POST['id_user'] ?? 0);

            if ($id === (int)$_SESSION['id_user']) {
                throw new Exception('Akun yang sedang digunakan tidak boleh dihapus.');
            }

            $stmt = $pdo->prepare("DELETE FROM users WHERE id_user = ?");
            $stmt->execute([$id]);

            $pesan = 'Pengguna berhasil dihapus.';
        }

    } catch (Exception $ex) {
        $pesan = $ex->getMessage();
        $jenis_pesan = 'error';
    } catch (PDOException $ex) {
        $pesan = 'Data tidak dapat diproses karena masih memiliki hubungan dengan data lain.';
        $jenis_pesan = 'error';
    }
}

// PENCARIAN
$cari = trim($_GET['cari'] ?? '');
$filter_role = $_GET['role'] ?? '';

$sql = "SELECT id_user, nama_lengkap, username, role FROM users WHERE 1=1";
$params = [];

if ($cari !== '') {
    $sql .= " AND (nama_lengkap LIKE ? OR username LIKE ?)";
    $params[] = "%$cari%";
    $params[] = "%$cari%";
}

if (in_array($filter_role, ['admin', 'petugas', 'peminjam'], true)) {
    $sql .= " AND role = ?";
    $params[] = $filter_role;
}

$sql .= " ORDER BY id_user DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$pengguna = $stmt->fetchAll();

// STATISTIK
$total = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
$total_admin = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='admin'")->fetchColumn();
$total_petugas = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='petugas'")->fetchColumn();
$total_peminjam = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='peminjam'")->fetchColumn();

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<main class="main-content">
<style>
/* HALAMAN UTAMA */
.pengguna-page {
    width: 100%;
    max-width: 100%;
    min-width: 0;
    padding: 17px 20px;
    box-sizing: border-box;
    color: #17243b;
    overflow: hidden;
}

.pengguna-page * {
    box-sizing: border-box;
}

/* JUDUL */
.page-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-bottom: 17px;
}

.page-heading h1 {
    font-size: 21px;
    font-weight: 800;
    margin: 0;
    color: #17243b;
}

.page-heading p {
    font-size: 11px;
    color: #8993a3;
    margin: 4px 0 0;
}

/* TOMBOL TAMBAH */
.gold-btn {
    background: #c69b45;
    color: white;
    border: none;
    padding: 9px 13px;
    border-radius: 7px;
    font-size: 11px;
    font-weight: 700;
    cursor: pointer;
}

/* STATISTIK */
.user-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 11px;
    margin-bottom: 16px;
}

.user-stat {
    background: white;
    border: 1px solid #e9edf3;
    border-radius: 10px;
    padding: 13px 15px;
    min-width: 0;
    box-shadow: 0 3px 12px rgba(25,39,60,.035);
}

.user-stat span {
    font-size: 10px;
    color: #8490a1;
}

.user-stat strong {
    display: block;
    font-size: 21px;
    margin-top: 5px;
    color: #17243b;
}

/* PANEL */
.user-panel {
    width: 100%;
    min-width: 0;
    background: white;
    border: 1px solid #e9edf3;
    border-radius: 10px;
    padding: 16px;
    box-shadow: 0 3px 12px rgba(25,39,60,.035);
}

.user-panel h3 {
    font-size: 14px;
    margin: 0 0 13px;
    color: #17243b;
}

/* FILTER */
.user-filter {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 13px;
}

.user-filter input,
.user-filter select {
    height: 34px;
    border: 1px solid #dce2eb;
    border-radius: 7px;
    padding: 0 10px;
    font-size: 11px;
    outline: none;
    background: white;
}

.user-filter input {
    flex: 1;
    min-width: 100px;
}

.user-filter select {
    width: 135px;
}

.user-filter button {
    height: 34px;
    padding: 0 13px;
    border: none;
    border-radius: 7px;
    background: #17243b;
    color: white;
    font-size: 11px;
    cursor: pointer;
}

/* TABEL */
.user-table-wrap {
    width: 100%;
    max-width: 100%;
    overflow-x: auto;
    padding-left: 8px;
}

.user-table {
    width: 100%;
    min-width: 580px;
    table-layout: fixed;
    border-collapse: collapse;
}

.user-table th {
    padding: 10px 11px;
    background: #f5f7fa;
    color: #68758a;
    font-size: 10px;
    text-align: left;
    font-weight: 700;
}

.user-table td {
    padding: 10px 11px;
    border-bottom: 1px solid #edf0f4;
    font-size: 11px;
    color: #354157;
    overflow-wrap: break-word;
}

/* KOLOM NOMOR */
.user-table th:first-child,
.user-table td:first-child {
    width: 55px;
    min-width: 55px;
    text-align: center;
    padding-left: 12px;
    padding-right: 12px;
    white-space: nowrap;
}

/* LEBAR KOLOM */
.user-table th:nth-child(2),
.user-table td:nth-child(2) {
    width: 25%;
}

.user-table th:nth-child(3),
.user-table td:nth-child(3) {
    width: 20%;
}

.user-table th:nth-child(4),
.user-table td:nth-child(4) {
    width: 16%;
}

.user-table th:nth-child(5),
.user-table td:nth-child(5) {
    width: 25%;
    white-space: nowrap;
}

/* ROLE */
.role-label {
    display: inline-block;
    padding: 4px 8px;
    border-radius: 15px;
    font-size: 9px;
    font-weight: 700;
}

.role-admin {
    background: #fff1d5;
    color: #936817;
}

.role-petugas {
    background: #e7efff;
    color: #315b9c;
}

.role-peminjam {
    background: #e5f6ed;
    color: #28734b;
}

/* AKSI */
.action-btn {
    border: none;
    border-radius: 5px;
    padding: 6px 9px;
    font-size: 10px;
    font-weight: 700;
    cursor: pointer;
    margin: 1px;
}

.edit-btn {
    background: #e8efff;
    color: #315b9c;
}

.delete-btn {
    background: #ffe9e9;
    color: #bd3c3c;
}

.empty-user {
    text-align: center;
    padding: 25px !important;
    color: #8791a1 !important;
}

/* PESAN */
.alert-user {
    padding: 10px 13px;
    border-radius: 7px;
    font-size: 11px;
    margin-bottom: 14px;
}

.alert-success {
    background: #e8f7ee;
    color: #28734b;
}

.alert-error {
    background: #ffeded;
    color: #b53b3b;
}

/* MODAL */
.modal-user {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(12,22,40,.6);
    z-index: 9999;
    align-items: center;
    justify-content: center;
    padding: 12px;
}

.modal-user.active {
    display: flex;
}

.modal-content-user {
    width: 100%;
    max-width: 390px;
    background: white;
    padding: 20px;
    border-radius: 12px;
    max-height: 90vh;
    overflow-y: auto;
}

.modal-content-user h3 {
    margin: 0 0 15px;
    font-size: 16px;
    color: #17243b;
}

.user-form label {
    display: block;
    font-size: 11px;
    font-weight: 700;
    color: #526078;
    margin: 11px 0 5px;
}

.user-form input,
.user-form select {
    width: 100%;
    height: 36px;
    padding: 0 10px;
    border: 1px solid #dce2eb;
    border-radius: 7px;
    font-size: 11px;
}

.modal-actions {
    display: flex;
    justify-content: flex-end;
    gap: 8px;
    margin-top: 18px;
}

.cancel-btn {
    border: none;
    background: #edf0f4;
    color: #526078;
    padding: 9px 13px;
    border-radius: 7px;
    font-size: 11px;
    cursor: pointer;
}

/* RESPONSIVE */
@media(max-width: 850px) {
    .user-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media(max-width: 550px) {
    .pengguna-page {
        padding: 13px;
    }

    .page-heading {
        align-items: flex-start;
        flex-direction: column;
    }

    .user-panel {
        padding: 12px;
    }

    .user-filter {
        flex-wrap: wrap;
    }

    .user-filter input,
    .user-filter select,
    .user-filter button {
        width: 100%;
    }
}
</style>

<div class="pengguna-page">

    <div class="page-heading">
        <div>
            <h1>Data Pengguna</h1>
            <p>Kelola data akun pengguna INVENTRA.</p>
        </div>

        <button type="button" class="gold-btn" onclick="bukaTambah()">
            + Tambah Pengguna
        </button>
    </div>

    <?php if ($pesan !== ''): ?>
        <div class="alert-user <?= $jenis_pesan === 'success' ? 'alert-success' : 'alert-error' ?>">
            <?= e($pesan) ?>
        </div>
    <?php endif; ?>

    <div class="user-stats">
        <div class="user-stat">
            <span>Total Pengguna</span>
            <strong><?= $total ?></strong>
        </div>

        <div class="user-stat">
            <span>Administrator</span>
            <strong><?= $total_admin ?></strong>
        </div>

        <div class="user-stat">
            <span>Petugas</span>
            <strong><?= $total_petugas ?></strong>
        </div>

        <div class="user-stat">
            <span>Peminjam</span>
            <strong><?= $total_peminjam ?></strong>
        </div>
    </div>

    <div class="user-panel">
        <h3>Daftar Pengguna</h3>

        <form method="GET" class="user-filter">
            <input
                type="text"
                name="cari"
                placeholder="Cari nama atau username..."
                value="<?= e($cari) ?>"
            >

            <select name="role">
                <option value="">Semua Role</option>
                <option value="admin" <?= $filter_role === 'admin' ? 'selected' : '' ?>>Admin</option>
                <option value="petugas" <?= $filter_role === 'petugas' ? 'selected' : '' ?>>Petugas</option>
                <option value="peminjam" <?= $filter_role === 'peminjam' ? 'selected' : '' ?>>Peminjam</option>
            </select>

            <button type="submit">Cari</button>
        </form>

        <div class="user-table-wrap">
            <table class="user-table">
                <thead>
                    <tr>
                        <th>No.</th>
                        <th>Nama Lengkap</th>
                        <th>Username</th>
                        <th>Role</th>
                        <th>Aksi</th>
                    </tr>
                </thead>

                <tbody>
                <?php if (empty($pengguna)): ?>
                    <tr>
                        <td colspan="5" class="empty-user">Belum ada data pengguna.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($pengguna as $i => $u): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td><strong><?= e($u['nama_lengkap']) ?></strong></td>
                            <td><?= e($u['username']) ?></td>
                            <td>
                                <span class="role-label role-<?= e($u['role']) ?>">
                                    <?= ucfirst(e($u['role'])) ?>
                                </span>
                            </td>
                            <td>
                                <button
                                    type="button"
                                    class="action-btn edit-btn"
                                    onclick='bukaEdit(<?= json_encode([
                                        "id_user" => $u["id_user"],
                                        "nama_lengkap" => $u["nama_lengkap"],
                                        "username" => $u["username"],
                                        "role" => $u["role"]
                                    ], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'
                                >Edit</button>

                                <?php if ((int)$u['id_user'] !== (int)$_SESSION['id_user']): ?>
                                    <form method="POST" style="display:inline"
                                        onsubmit="return confirm('Yakin ingin menghapus pengguna ini?')">
                                        <input type="hidden" name="aksi" value="hapus">
                                        <input type="hidden" name="id_user" value="<?= (int)$u['id_user'] ?>">
                                        <button type="submit" class="action-btn delete-btn">Hapus</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<!-- MODAL TAMBAH DAN EDIT -->
<div class="modal-user" id="modalPengguna">
    <div class="modal-content-user">
        <h3 id="judulModal">Tambah Pengguna</h3>

        <form method="POST" class="user-form">
            <input type="hidden" name="aksi" id="aksiForm" value="tambah">
            <input type="hidden" name="id_user" id="idUser">

            <label>Nama Lengkap</label>
            <input type="text" name="nama_lengkap" id="namaLengkap" required>

            <label>Username</label>
            <input type="text" name="username" id="username" required>

            <label>Password</label>
            <input type="password" name="password" id="password" minlength="6">

            <small id="petunjukPassword" style="font-size:10px;color:#8791a1">
                Minimal 6 karakter.
            </small>

            <label>Role Pengguna</label>
            <select name="role" id="role" required>
                <option value="admin">Admin</option>
                <option value="petugas">Petugas</option>
                <option value="peminjam">Peminjam</option>
            </select>

            <div class="modal-actions">
                <button type="button" class="cancel-btn" onclick="tutupModal()">Batal</button>
                <button type="submit" class="gold-btn">Simpan</button>
            </div>
        </form>
    </div>
</div>

<script>
const modalPengguna = document.getElementById('modalPengguna');

function bukaTambah() {
    document.getElementById('judulModal').textContent = 'Tambah Pengguna';
    document.getElementById('aksiForm').value = 'tambah';
    document.getElementById('idUser').value = '';
    document.getElementById('namaLengkap').value = '';
    document.getElementById('username').value = '';
    document.getElementById('password').value = '';
    document.getElementById('password').required = true;
    document.getElementById('petunjukPassword').textContent = 'Minimal 6 karakter.';
    document.getElementById('role').value = 'peminjam';

    modalPengguna.classList.add('active');
}

function bukaEdit(data) {
    document.getElementById('judulModal').textContent = 'Edit Pengguna';
    document.getElementById('aksiForm').value = 'edit';
    document.getElementById('idUser').value = data.id_user;
    document.getElementById('namaLengkap').value = data.nama_lengkap;
    document.getElementById('username').value = data.username;
    document.getElementById('password').value = '';
    document.getElementById('password').required = false;
    document.getElementById('petunjukPassword').textContent =
        'Kosongkan jika password tidak ingin diubah.';
    document.getElementById('role').value = data.role;

    modalPengguna.classList.add('active');
}

function tutupModal() {
    modalPengguna.classList.remove('active');
}

modalPengguna.addEventListener('click', function(event) {
    if (event.target === modalPengguna) {
        tutupModal();
    }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
