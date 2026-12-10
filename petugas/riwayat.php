<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/functions.php';
$user  = wajib_login(['petugas']);
$judul = 'Riwayat & Cetak Struk';

/*
 * Status pembayaran per transaksi:
 *   parkir = kendaraan masih di dalam (belum keluar, belum ada tagihan)
 *   belum  = sudah keluar tetapi belum dibayar
 *   lunas  = sudah dibayar (tunai / QRIS)
 */
const EKSPR_STATUS = "CASE WHEN t.status = 'masuk' THEN 'parkir' WHEN t.status_bayar = 'lunas' THEN 'lunas' ELSE 'belum' END";

$tanggal = (string) ($_GET['tanggal'] ?? date('Y-m-d'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) || !checkdate((int) substr($tanggal, 5, 2), (int) substr($tanggal, 8, 2), (int) substr($tanggal, 0, 4))) {
    $tanggal = date('Y-m-d');
}
$semua_tgl = isset($_GET['semua']) && $_GET['semua'] === '1';   // abaikan tanggal (mis. cari yang belum bayar dari hari-hari lain)
$cari      = normalisasi_plat((string) ($_GET['cari'] ?? ''));
$filter    = (string) ($_GET['status'] ?? 'semua');
if (!in_array($filter, ['semua', 'belum', 'lunas', 'parkir'], true)) {
    $filter = 'semua';
}

// Syarat dasar (tanggal + plat), dipakai juga untuk kartu ringkasan agar angkanya konsisten dengan tabel
$syarat = ['k.plat_nomor LIKE ?'];
$params = ["%{$cari}%"];
if (!$semua_tgl) {
    $syarat[] = 't.waktu_masuk >= ? AND t.waktu_masuk < DATE_ADD(?, INTERVAL 1 DAY)';
    array_push($params, $tanggal, $tanggal);
}
$dasar = 'WHERE ' . implode(' AND ', $syarat);

$ringkas = db_ambil_satu(
    "SELECT COUNT(*) AS semua,
            COALESCE(SUM(" . EKSPR_STATUS . " = 'lunas'), 0)  AS lunas,
            COALESCE(SUM(" . EKSPR_STATUS . " = 'belum'), 0)  AS belum,
            COALESCE(SUM(" . EKSPR_STATUS . " = 'parkir'), 0) AS parkir,
            COALESCE(SUM(CASE WHEN " . EKSPR_STATUS . " = 'belum' THEN t.biaya_total ELSE 0 END), 0) AS nominal_belum
       FROM tb_transaksi t JOIN tb_kendaraan k ON k.id_kendaraan = t.id_kendaraan {$dasar}",
    $params
) ?? ['semua' => 0, 'lunas' => 0, 'belum' => 0, 'parkir' => 0, 'nominal_belum' => 0];

// Tabel: tambahkan filter status bila dipilih
$where = $dasar;
if ($filter !== 'semua') {
    $where .= ' AND ' . EKSPR_STATUS . ' = ?';
    $params[] = $filter;
}
$total = (int) db_ambil_satu(
    "SELECT COUNT(*) n FROM tb_transaksi t JOIN tb_kendaraan k ON k.id_kendaraan = t.id_kendaraan {$where}", $params)['n'];
$pg   = paginasi($total);
$data = db_ambil_semua(
    "SELECT t.id_parkir, t.waktu_masuk, t.waktu_keluar, t.durasi_jam, t.biaya_total, t.status, t.status_bayar,
            t.metode_bayar, t.waktu_bayar, k.plat_nomor, " . EKSPR_STATUS . " AS tahap
       FROM tb_transaksi t JOIN tb_kendaraan k ON k.id_kendaraan = t.id_kendaraan
       {$where} ORDER BY t.id_parkir DESC LIMIT ? OFFSET ?",
    array_merge($params, [$pg['limit'], $pg['offset']])
);

// Pengingat: transaksi belum dibayar pada tanggal lain (tidak terlihat bila hanya melihat satu hari)
$belum_lain = 0;
if (!$semua_tgl) {
    $belum_lain = (int) db_ambil_satu(
        "SELECT COUNT(*) n FROM tb_transaksi t
          WHERE t.status = 'keluar' AND t.status_bayar = 'belum'
            AND NOT (t.waktu_masuk >= ? AND t.waktu_masuk < DATE_ADD(?, INTERVAL 1 DAY))",
        [$tanggal, $tanggal]
    )['n'];
}

/** Tautan filter: mempertahankan tanggal / plat / semua-tanggal, mengganti status, kembali ke halaman 1. */
function tautan_status(string $status): string
{
    $q = array_filter([
        'tanggal' => $_GET['tanggal'] ?? null,
        'cari'    => $_GET['cari'] ?? null,
        'semua'   => ($_GET['semua'] ?? '') === '1' ? '1' : null,
        'status'  => $status === 'semua' ? null : $status,
    ], static fn($v) => $v !== null && $v !== '');
    return '?' . http_build_query($q);
}

$label_tahap = ['parkir' => 'Masih parkir', 'belum' => 'Belum bayar', 'lunas' => 'Lunas'];

require __DIR__ . '/../includes/header.php';
?>
<div class="ringkas-bayar">
    <a href="<?= e(tautan_status('semua')) ?>" class="<?= $filter === 'semua' ? 'aktif' : '' ?>">
        <span>Semua transaksi</span><strong><?= (int) $ringkas['semua'] ?></strong>
    </a>
    <a href="<?= e(tautan_status('lunas')) ?>" class="r-lunas <?= $filter === 'lunas' ? 'aktif' : '' ?>">
        <span>Sudah bayar</span><strong><?= (int) $ringkas['lunas'] ?></strong>
    </a>
    <a href="<?= e(tautan_status('belum')) ?>" class="r-belum <?= $filter === 'belum' ? 'aktif' : '' ?>">
        <span>Belum bayar</span><strong><?= (int) $ringkas['belum'] ?></strong>
        <?php if ((int) $ringkas['belum'] > 0): ?><small><?= e(rupiah($ringkas['nominal_belum'])) ?></small><?php endif; ?>
    </a>
    <a href="<?= e(tautan_status('parkir')) ?>" class="r-parkir <?= $filter === 'parkir' ? 'aktif' : '' ?>">
        <span>Masih parkir</span><strong><?= (int) $ringkas['parkir'] ?></strong>
    </a>
</div>

<?php if ($belum_lain > 0): ?>
    <div class="alert alert-warning">
        Ada <strong><?= $belum_lain ?></strong> transaksi belum dibayar pada tanggal lain.
        <a href="?status=belum&amp;semua=1">Lihat semuanya</a>
    </div>
<?php endif; ?>

<div class="kartu">
    <form method="get" class="baris-cari">
        <input type="date" name="tanggal" value="<?= e($tanggal) ?>" <?= $semua_tgl ? 'disabled' : '' ?>>
        <input name="cari" placeholder="Cari plat" value="<?= e($cari) ?>">
        <select name="status" aria-label="Status pembayaran">
            <option value="semua"  <?= $filter === 'semua'  ? 'selected' : '' ?>>Semua status</option>
            <option value="belum"  <?= $filter === 'belum'  ? 'selected' : '' ?>>Belum bayar</option>
            <option value="lunas"  <?= $filter === 'lunas'  ? 'selected' : '' ?>>Sudah bayar</option>
            <option value="parkir" <?= $filter === 'parkir' ? 'selected' : '' ?>>Masih parkir</option>
        </select>
        <label class="cek"><input type="checkbox" name="semua" value="1" <?= $semua_tgl ? 'checked' : '' ?>> Semua tanggal</label>
        <button class="tombol">Tampilkan</button>
    </form>
    <table>
        <thead><tr><th>Karcis</th><th>Plat</th><th>Masuk</th><th>Keluar</th><th>Durasi</th><th>Biaya</th><th>Pembayaran</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php foreach ($data as $t): ?>
            <tr class="<?= $t['tahap'] === 'belum' ? 'baris-belum' : '' ?>">
                <td>#<?= (int) $t['id_parkir'] ?></td>
                <td><strong><?= e($t['plat_nomor']) ?></strong></td>
                <td><?= tgl($t['waktu_masuk']) ?></td>
                <td><?= tgl($t['waktu_keluar']) ?></td>
                <td><?= $t['durasi_jam'] !== null ? (int) $t['durasi_jam'] . ' jam' : '-' ?></td>
                <td><?= $t['biaya_total'] !== null ? rupiah($t['biaya_total']) : '-' ?></td>
                <td>
                    <span class="lencana lencana-<?= e($t['tahap']) ?>"><?= e($label_tahap[$t['tahap']] ?? $t['tahap']) ?></span>
                    <?php if ($t['tahap'] === 'lunas'): ?>
                        <br><small class="bantuan"><?= e(strtoupper((string) $t['metode_bayar'])) ?> · <?= e(tgl($t['waktu_bayar'])) ?></small>
                    <?php endif; ?>
                </td>
                <td>
                    <?php if ($t['tahap'] === 'belum'): ?>
                        <a href="bayar.php?id=<?= (int) $t['id_parkir'] ?>" class="tombol kecil tombol-utama">Bayar</a>
                    <?php endif; ?>
                    <a href="struk.php?id=<?= (int) $t['id_parkir'] ?>" class="tombol kecil" target="_blank" rel="noopener">Cetak</a>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$data): ?><tr><td colspan="8" class="kosong">Tidak ada transaksi<?= $semua_tgl ? '' : ' pada tanggal ini' ?><?= $filter !== 'semua' ? ' dengan status tersebut' : '' ?>.</td></tr><?php endif; ?>
        </tbody>
    </table>
    <?= tampil_paginasi($pg) ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
