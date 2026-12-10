<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/functions.php';
$user  = wajib_login(['admin']);
$judul = 'Data Kendaraan';
$jenis_valid = daftar_jenis_kendaraan();

function simpan_kendaraan(int $id, array $in, array $jenis_valid, int $id_admin): string
{
    $plat    = normalisasi_plat((string) ($in['plat_nomor'] ?? ''));
    $jenis   = (string) ($in['jenis_kendaraan'] ?? '');
    $warna   = trim((string) ($in['warna'] ?? ''));
    $pemilik = trim((string) ($in['pemilik'] ?? ''));

    if (!preg_match('/^[A-Z]{1,2}[0-9]{1,4}[A-Z]{0,3}$/', $plat)) {
        return 'Format plat nomor tidak valid (contoh: BP1234AB).';
    }
    if (!in_array($jenis, $jenis_valid, true) || $warna === '' || $pemilik === ''
        || mb_strlen($warna) > 20 || mb_strlen($pemilik) > 100) {
        return 'Semua kolom wajib diisi dengan benar (warna maks 20, pemilik maks 100 karakter).';
    }
    if (db_ambil_satu('SELECT id_kendaraan FROM tb_kendaraan WHERE plat_nomor = ? AND id_kendaraan <> ?', [$plat, $id])) {
        return "Plat {$plat} sudah terdaftar.";
    }
    if ($id === 0) {
        db_eksekusi(
            'INSERT INTO tb_kendaraan (plat_nomor, jenis_kendaraan, warna, pemilik, id_user) VALUES (?,?,?,?,?)',
            [$plat, $jenis, $warna, $pemilik, $id_admin]
        );
    } else {
        db_eksekusi(
            'UPDATE tb_kendaraan SET plat_nomor=?, jenis_kendaraan=?, warna=?, pemilik=? WHERE id_kendaraan=?',
            [$plat, $jenis, $warna, $pemilik, $id]
        );
    }
    catat_log($id_admin, "Menyimpan kendaraan {$plat}");
    return '';
}

function hapus_kendaraan(int $id, int $id_admin): string
{
    try {
        db_eksekusi('DELETE FROM tb_kendaraan WHERE id_kendaraan = ?', [$id]);
    } catch (mysqli_sql_exception) {
        return 'Kendaraan memiliki riwayat transaksi, tidak dapat dihapus.';
    }
    catat_log($id_admin, "Menghapus kendaraan id {$id}");
    return '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cek_csrf();
    $id    = (int) ($_POST['id_kendaraan'] ?? 0);
    $error = ($_POST['aksi'] ?? '') === 'hapus'
        ? hapus_kendaraan($id, (int) $user['id_user'])
        : simpan_kendaraan($id, $_POST, $jenis_valid, (int) $user['id_user']);
    set_flash($error ? 'danger' : 'success', $error ?: 'Data kendaraan berhasil disimpan.');
    arahkan('kendaraan.php');
}

$edit = isset($_GET['edit']) ? db_ambil_satu('SELECT * FROM tb_kendaraan WHERE id_kendaraan = ?', [(int) $_GET['edit']]) : null;

$cari  = trim((string) ($_GET['cari'] ?? ''));
$like  = "%{$cari}%";
$total = (int) db_ambil_satu('SELECT COUNT(*) n FROM tb_kendaraan WHERE plat_nomor LIKE ? OR pemilik LIKE ?', [$like, $like])['n'];
$pg    = paginasi($total);
$data  = db_ambil_semua(
    'SELECT k.*, u.nama_lengkap AS dicatat_oleh FROM tb_kendaraan k
       JOIN tb_user u ON u.id_user = k.id_user
      WHERE k.plat_nomor LIKE ? OR k.pemilik LIKE ?
      ORDER BY k.id_kendaraan DESC LIMIT ? OFFSET ?',
    [$like, $like, $pg['limit'], $pg['offset']]
);

require __DIR__ . '/../includes/header.php';
?>
<div class="dua-kolom">
    <form method="post" class="kartu">
        <h2><?= $edit ? 'Ubah Kendaraan' : 'Tambah Kendaraan' ?></h2>
        <?= csrf_input() ?>
        <input type="hidden" name="id_kendaraan" value="<?= (int) ($edit['id_kendaraan'] ?? 0) ?>">
        <label>Plat nomor <input name="plat_nomor" maxlength="15" required placeholder="BP1234AB" value="<?= e($edit['plat_nomor'] ?? '') ?>"></label>
        <label>Jenis kendaraan
            <select name="jenis_kendaraan" required>
                <?php foreach ($jenis_valid as $j): ?>
                    <option value="<?= e($j) ?>" <?= ($edit['jenis_kendaraan'] ?? '') === $j ? 'selected' : '' ?>><?= e(ucfirst($j)) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Warna <input name="warna" maxlength="20" required value="<?= e($edit['warna'] ?? '') ?>"></label>
        <label>Pemilik <input name="pemilik" maxlength="100" required value="<?= e($edit['pemilik'] ?? '') ?>"></label>
        <button class="tombol tombol-utama">Simpan</button>
        <?php if ($edit): ?><a href="kendaraan.php" class="tombol">Batal</a><?php endif; ?>
    </form>

    <div class="kartu">
        <form method="get" class="baris-cari">
            <input name="cari" placeholder="Cari plat / pemilik" value="<?= e($cari) ?>">
            <button class="tombol">Cari</button>
        </form>
        <table>
            <thead><tr><th>No</th><th>Plat</th><th>Jenis</th><th>Warna</th><th>Pemilik</th><th>Dicatat oleh</th><th>Aksi</th></tr></thead>
            <tbody>
            <?php foreach ($data as $i => $k): ?>
                <tr>
                    <td><?= $pg['offset'] + $i + 1 ?></td>
                    <td><strong><?= e($k['plat_nomor']) ?></strong></td>
                    <td><?= e(ucfirst($k['jenis_kendaraan'])) ?></td>
                    <td><?= e($k['warna']) ?></td>
                    <td><?= e($k['pemilik']) ?></td>
                    <td><?= e($k['dicatat_oleh']) ?></td>
                    <td class="aksi">
                        <a href="?edit=<?= (int) $k['id_kendaraan'] ?>" class="tombol kecil">Ubah</a>
                        <form method="post" data-konfirmasi="Hapus kendaraan <?= e($k['plat_nomor']) ?>?">
                            <?= csrf_input() ?>
                            <input type="hidden" name="aksi" value="hapus">
                            <input type="hidden" name="id_kendaraan" value="<?= (int) $k['id_kendaraan'] ?>">
                            <button class="tombol kecil bahaya">Hapus</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$data): ?><tr><td colspan="7" class="kosong">Data tidak ditemukan.</td></tr><?php endif; ?>
            </tbody>
        </table>
        <?= tampil_paginasi($pg) ?>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
