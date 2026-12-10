<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/peta.php';
$user  = wajib_login(['admin']);
$judul = 'Area Parkir';

function simpan_area(int $id, array $in, int $id_admin): string
{
    $nama      = trim((string) ($in['nama_area'] ?? ''));
    $lantai    = trim((string) ($in['lantai'] ?? ''));
    $lantai    = $lantai === '' ? 'Lantai 1' : $lantai;
    $kapasitas = (int) ($in['kapasitas'] ?? 0);
    if ($nama === '' || mb_strlen($nama) > 50 || $kapasitas <= 0 || $kapasitas > 100000) {
        return 'Nama area wajib diisi dan kapasitas 1 - 100.000 (nama maksimal 50 karakter).';
    }
    if (mb_strlen($lantai) > 30) {
        return 'Nama lantai maksimal 30 karakter.';
    }
    if ($id === 0) {
        db_eksekusi('INSERT INTO tb_area_parkir (nama_area, lantai, kapasitas, terisi) VALUES (?, ?, ?, 0)', [$nama, $lantai, $kapasitas]);
    } else {
        $lama = db_ambil_satu('SELECT terisi FROM tb_area_parkir WHERE id_area = ?', [$id]);
        if ($lama && $kapasitas < (int) $lama['terisi']) {
            return "Kapasitas tidak boleh lebih kecil dari jumlah terisi saat ini ({$lama['terisi']}).";
        }
        db_eksekusi('UPDATE tb_area_parkir SET nama_area = ?, lantai = ?, kapasitas = ? WHERE id_area = ?', [$nama, $lantai, $kapasitas, $id]);
        slot_rapikan();   // kapasitas diperkecil: kendaraan di slot yang hilang dipindah ke slot kosong
    }
    catat_log($id_admin, "Menyimpan area parkir {$nama}");
    return '';
}

function hapus_area(int $id, int $id_admin): string
{
    try {
        db_eksekusi('DELETE FROM tb_area_parkir WHERE id_area = ?', [$id]);
    } catch (mysqli_sql_exception) {
        return 'Area sudah dipakai pada transaksi, tidak dapat dihapus.';
    }
    catat_log($id_admin, "Menghapus area id {$id}");
    return '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cek_csrf();
    $id    = (int) ($_POST['id_area'] ?? 0);
    $error = ($_POST['aksi'] ?? '') === 'hapus'
        ? hapus_area($id, (int) $user['id_user'])
        : simpan_area($id, $_POST, (int) $user['id_user']);
    set_flash($error ? 'danger' : 'success', $error ?: 'Data area berhasil disimpan.');
    arahkan('area.php');
}

$edit  = isset($_GET['edit']) ? db_ambil_satu('SELECT * FROM tb_area_parkir WHERE id_area = ?', [(int) $_GET['edit']]) : null;
$total = (int) db_ambil_satu('SELECT COUNT(*) n FROM tb_area_parkir')['n'];
$pg    = paginasi($total);
$data  = db_ambil_semua('SELECT * FROM tb_area_parkir ORDER BY id_area LIMIT ? OFFSET ?', [$pg['limit'], $pg['offset']]);

require __DIR__ . '/../includes/header.php';
?>
<div class="dua-kolom">
    <form method="post" class="kartu">
        <h2><?= $edit ? 'Ubah Area' : 'Tambah Area' ?></h2>
        <?= csrf_input() ?>
        <input type="hidden" name="id_area" value="<?= (int) ($edit['id_area'] ?? 0) ?>">
        <label>Nama area <input name="nama_area" maxlength="50" required value="<?= e($edit['nama_area'] ?? '') ?>"></label>
        <label>Lantai <input name="lantai" maxlength="30" placeholder="Lantai 1" value="<?= e($edit['lantai'] ?? '') ?>"></label>
        <p class="bantuan">Area dengan nama lantai yang sama tampil dalam satu tab di Peta Parkir.</p>
        <label>Kapasitas (slot) <input type="number" name="kapasitas" min="1" max="100000" required value="<?= e($edit['kapasitas'] ?? '') ?>"></label>
        <button class="tombol tombol-utama">Simpan</button>
        <?php if ($edit): ?><a href="area.php" class="tombol">Batal</a><?php endif; ?>
    </form>

    <div class="kartu">
        <table>
            <thead><tr><th>No</th><th>Lantai</th><th>Nama Area</th><th>Kapasitas</th><th>Terisi</th><th>Sisa</th><th>Aksi</th></tr></thead>
            <tbody>
            <?php foreach ($data as $i => $a): ?>
                <tr>
                    <td><?= $pg['offset'] + $i + 1 ?></td>
                    <td><?= e($a['lantai']) ?></td>
                    <td><?= e($a['nama_area']) ?></td>
                    <td><?= (int) $a['kapasitas'] ?></td>
                    <td><?= (int) $a['terisi'] ?></td>
                    <td><?= max(0, $a['kapasitas'] - $a['terisi']) ?></td>
                    <td class="aksi">
                        <a href="?edit=<?= (int) $a['id_area'] ?>" class="tombol kecil">Ubah</a>
                        <form method="post" data-konfirmasi="Hapus area <?= e($a['nama_area']) ?>?">
                            <?= csrf_input() ?>
                            <input type="hidden" name="aksi" value="hapus">
                            <input type="hidden" name="id_area" value="<?= (int) $a['id_area'] ?>">
                            <button class="tombol kecil bahaya">Hapus</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$data): ?><tr><td colspan="7" class="kosong">Belum ada area.</td></tr><?php endif; ?>
            </tbody>
        </table>
        <?= tampil_paginasi($pg) ?>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
