<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/functions.php';
$user  = wajib_login(['admin']);
$judul = 'Tarif Parkir';
const JENIS_VALID = ['motor', 'mobil', 'lainnya'];

function simpan_tarif(int $id, array $in, int $id_admin): string
{
    $jenis = (string) ($in['jenis_kendaraan'] ?? '');
    $tarif = (int) ($in['tarif_per_jam'] ?? 0);
    if (!in_array($jenis, JENIS_VALID, true) || $tarif <= 0 || $tarif > 1000000) {
        return 'Jenis kendaraan wajib dipilih dan tarif harus 1 - 1.000.000.';
    }
    if (db_ambil_satu('SELECT id_tarif FROM tb_tarif WHERE jenis_kendaraan = ? AND id_tarif <> ?', [$jenis, $id])) {
        return "Tarif untuk jenis {$jenis} sudah ada. Ubah data yang ada.";
    }
    if ($id === 0) {
        db_eksekusi('INSERT INTO tb_tarif (jenis_kendaraan, tarif_per_jam) VALUES (?, ?)', [$jenis, $tarif]);
    } else {
        db_eksekusi('UPDATE tb_tarif SET jenis_kendaraan = ?, tarif_per_jam = ? WHERE id_tarif = ?', [$jenis, $tarif, $id]);
    }
    catat_log($id_admin, "Menyimpan tarif {$jenis}: {$tarif}/jam");
    return '';
}

function hapus_tarif(int $id, int $id_admin): string
{
    try {
        db_eksekusi('DELETE FROM tb_tarif WHERE id_tarif = ?', [$id]);
    } catch (mysqli_sql_exception) {
        return 'Tarif sudah dipakai pada transaksi, tidak dapat dihapus.';
    }
    catat_log($id_admin, "Menghapus tarif id {$id}");
    return '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cek_csrf();
    $id    = (int) ($_POST['id_tarif'] ?? 0);
    $error = ($_POST['aksi'] ?? '') === 'hapus'
        ? hapus_tarif($id, (int) $user['id_user'])
        : simpan_tarif($id, $_POST, (int) $user['id_user']);
    set_flash($error ? 'danger' : 'success', $error ?: 'Data tarif berhasil disimpan.');
    arahkan('tarif.php');
}

$edit = isset($_GET['edit']) ? db_ambil_satu('SELECT * FROM tb_tarif WHERE id_tarif = ?', [(int) $_GET['edit']]) : null;
$data = db_ambil_semua('SELECT * FROM tb_tarif ORDER BY id_tarif LIMIT 50');

require __DIR__ . '/../includes/header.php';
?>
<div class="dua-kolom">
    <form method="post" class="kartu">
        <h2><?= $edit ? 'Ubah Tarif' : 'Tambah Tarif' ?></h2>
        <?= csrf_input() ?>
        <input type="hidden" name="id_tarif" value="<?= (int) ($edit['id_tarif'] ?? 0) ?>">
        <label>Jenis kendaraan
            <select name="jenis_kendaraan" required>
                <?php foreach (JENIS_VALID as $j): ?>
                    <option value="<?= e($j) ?>" <?= ($edit['jenis_kendaraan'] ?? '') === $j ? 'selected' : '' ?>><?= e(ucfirst($j)) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Tarif per jam (Rp) <input type="number" name="tarif_per_jam" min="1" step="500" required value="<?= e($edit['tarif_per_jam'] ?? '') ?>"></label>
        <button class="tombol tombol-utama">Simpan</button>
        <?php if ($edit): ?><a href="tarif.php" class="tombol">Batal</a><?php endif; ?>
    </form>

    <div class="kartu">
        <table>
            <thead><tr><th>No</th><th>Jenis Kendaraan</th><th>Tarif / Jam</th><th>Aksi</th></tr></thead>
            <tbody>
            <?php foreach ($data as $i => $t): ?>
                <tr>
                    <td><?= $i + 1 ?></td>
                    <td><?= e(ucfirst($t['jenis_kendaraan'])) ?></td>
                    <td><?= rupiah($t['tarif_per_jam']) ?></td>
                    <td class="aksi">
                        <a href="?edit=<?= (int) $t['id_tarif'] ?>" class="tombol kecil">Ubah</a>
                        <form method="post" data-konfirmasi="Hapus tarif ini?">
                            <?= csrf_input() ?>
                            <input type="hidden" name="aksi" value="hapus">
                            <input type="hidden" name="id_tarif" value="<?= (int) $t['id_tarif'] ?>">
                            <button class="tombol kecil bahaya">Hapus</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$data): ?><tr><td colspan="4" class="kosong">Belum ada tarif.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
