<?php
/**
 * CRUD User (khusus Admin).
 * Input  : nama_lengkap, username, password, role, status_aktif
 * Proses : simpan_user() / hapus_user(), password di-hash dengan password_hash()
 * Output : daftar user (dengan pencarian & LIMIT) + pesan berhasil/gagal
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/functions.php';
$user  = wajib_login(['admin']);
$judul = 'Data User';
const ROLE_VALID = ['admin', 'petugas', 'owner'];

/** Validasi & simpan user baru (id = 0) atau ubah user (id > 0). */
function simpan_user(int $id, array $in, int $id_admin): string
{
    $nama     = trim((string) ($in['nama_lengkap'] ?? ''));
    $username = trim((string) ($in['username'] ?? ''));
    $password = (string) ($in['password'] ?? '');
    $role     = (string) ($in['role'] ?? '');
    $aktif    = isset($in['status_aktif']) ? 1 : 0;

    if ($nama === '' || $username === '' || !in_array($role, ROLE_VALID, true)) {
        return 'Nama, username, dan role wajib diisi dengan benar.';
    }
    if (mb_strlen($nama) > 50 || mb_strlen($username) > 50 || !preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
        return 'Username 3-50 karakter (huruf, angka, titik, strip, garis bawah); nama maksimal 50 karakter.';
    }
    if (($id === 0 || $password !== '') && (strlen($password) < 8 || strlen($password) > 72)) {
        return 'Password 8-72 karakter.';
    }
    if ($password !== '' && strcasecmp($password, $username) === 0) {
        return 'Password tidak boleh sama dengan username.';
    }
    $ganda = db_ambil_satu('SELECT id_user FROM tb_user WHERE username = ? AND id_user <> ? LIMIT 1', [$username, $id]);
    if ($ganda) {
        return 'Username sudah dipakai.';
    }
    if ($id === $id_admin && ($role !== 'admin' || $aktif === 0)) {
        return 'Anda tidak dapat menurunkan role / menonaktifkan akun sendiri.';
    }

    if ($id === 0) {
        db_eksekusi(
            'INSERT INTO tb_user (nama_lengkap, username, password, role, status_aktif) VALUES (?,?,?,?,?)',
            [$nama, $username, password_hash($password, PASSWORD_DEFAULT), $role, $aktif]
        );
        catat_log($id_admin, "Menambah user {$username}");
    } elseif ($password !== '') {
        db_eksekusi(
            'UPDATE tb_user SET nama_lengkap=?, username=?, password=?, role=?, status_aktif=? WHERE id_user=?',
            [$nama, $username, password_hash($password, PASSWORD_DEFAULT), $role, $aktif, $id]
        );
        catat_log($id_admin, "Mengubah user {$username} (termasuk password)");
    } else {
        db_eksekusi(
            'UPDATE tb_user SET nama_lengkap=?, username=?, role=?, status_aktif=? WHERE id_user=?',
            [$nama, $username, $role, $aktif, $id]
        );
        catat_log($id_admin, "Mengubah user {$username}");
    }
    return '';
}

/** Hapus user; ditolak jika user masih punya data transaksi/kendaraan. */
function hapus_user(int $id, int $id_admin): string
{
    if ($id === $id_admin) {
        return 'Tidak dapat menghapus akun sendiri.';
    }
    try {
        db_eksekusi('DELETE FROM tb_user WHERE id_user = ?', [$id]);
    } catch (mysqli_sql_exception) {
        return 'User masih memiliki data transaksi/kendaraan. Nonaktifkan saja akunnya.';
    }
    catat_log($id_admin, "Menghapus user id {$id}");
    return '';
}

// ---------- Kontrol aksi ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cek_csrf();
    $id    = (int) ($_POST['id_user'] ?? 0);
    $error = ($_POST['aksi'] ?? '') === 'hapus'
        ? hapus_user($id, (int) $user['id_user'])
        : simpan_user($id, $_POST, (int) $user['id_user']);
    set_flash($error ? 'danger' : 'success', $error ?: 'Data user berhasil disimpan.');
    arahkan('user.php' . ($error && ($_POST['aksi'] ?? '') !== 'hapus' && $id ? "?edit={$id}" : ''));
}

$edit = isset($_GET['edit'])
    ? db_ambil_satu('SELECT id_user, nama_lengkap, username, role, status_aktif FROM tb_user WHERE id_user = ?', [(int) $_GET['edit']])
    : null;

// ---------- Data tabel dengan pencarian + LIMIT ----------
$cari  = trim((string) ($_GET['cari'] ?? ''));
$cari  = mb_substr($cari, 0, 50);
$like  = '%' . addcslashes($cari, '%_\\') . '%';
$total = (int) db_ambil_satu('SELECT COUNT(*) n FROM tb_user WHERE nama_lengkap LIKE ? OR username LIKE ?', [$like, $like])['n'];
$pg    = paginasi($total);
$data  = db_ambil_semua(
    'SELECT id_user, nama_lengkap, username, role, status_aktif FROM tb_user
      WHERE nama_lengkap LIKE ? OR username LIKE ? ORDER BY id_user LIMIT ? OFFSET ?',
    [$like, $like, $pg['limit'], $pg['offset']]
);

require __DIR__ . '/../includes/header.php';
?>
<div class="dua-kolom">
    <form method="post" class="kartu">
        <h2><?= $edit ? 'Ubah User' : 'Tambah User' ?></h2>
        <?= csrf_input() ?>
        <input type="hidden" name="id_user" value="<?= (int) ($edit['id_user'] ?? 0) ?>">
        <label>Nama lengkap <input name="nama_lengkap" maxlength="50" required value="<?= e($edit['nama_lengkap'] ?? '') ?>"></label>
        <label>Username <input name="username" maxlength="50" pattern="[A-Za-z0-9._-]{3,50}" required value="<?= e($edit['username'] ?? '') ?>"></label>
        <label>Password <?= $edit ? '<small>(kosongkan jika tidak diganti)</small>' : '' ?>
            <input type="password" name="password" minlength="8" maxlength="72" autocomplete="new-password" <?= $edit ? '' : 'required' ?>></label>
        <label>Role
            <select name="role" required>
                <?php foreach (ROLE_VALID as $r): ?>
                    <option value="<?= $r ?>" <?= ($edit['role'] ?? '') === $r ? 'selected' : '' ?>><?= ucfirst($r) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="cek"><input type="checkbox" name="status_aktif" <?= !$edit || $edit['status_aktif'] ? 'checked' : '' ?>> Akun aktif</label>
        <button class="tombol tombol-utama">Simpan</button>
        <?php if ($edit): ?><a href="user.php" class="tombol">Batal</a><?php endif; ?>
    </form>

    <div class="kartu">
        <form method="get" class="baris-cari">
            <input name="cari" placeholder="Cari nama / username" value="<?= e($cari) ?>">
            <button class="tombol">Cari</button>
        </form>
        <table>
            <thead><tr><th>No</th><th>Nama</th><th>Username</th><th>Role</th><th>Status</th><th>Aksi</th></tr></thead>
            <tbody>
            <?php foreach ($data as $i => $u): ?>
                <tr>
                    <td><?= $pg['offset'] + $i + 1 ?></td>
                    <td><?= e($u['nama_lengkap']) ?></td>
                    <td><?= e($u['username']) ?></td>
                    <td><span class="lencana lencana-<?= e($u['role']) ?>"><?= e($u['role']) ?></span></td>
                    <td><?= $u['status_aktif'] ? 'Aktif' : 'Nonaktif' ?></td>
                    <td class="aksi">
                        <a href="?edit=<?= (int) $u['id_user'] ?>" class="tombol kecil">Ubah</a>
                        <form method="post" data-konfirmasi="Hapus user <?= e($u['username']) ?>?">
                            <?= csrf_input() ?>
                            <input type="hidden" name="aksi" value="hapus">
                            <input type="hidden" name="id_user" value="<?= (int) $u['id_user'] ?>">
                            <button class="tombol kecil bahaya">Hapus</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$data): ?><tr><td colspan="6" class="kosong">Data tidak ditemukan.</td></tr><?php endif; ?>
            </tbody>
        </table>
        <?= tampil_paginasi($pg) ?>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
