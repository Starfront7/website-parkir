
<?php
/**
 * Rekap Transaksi Parkir - Owner
 */

require_once __DIR__ . '/../includes/functions.php';

$user  = wajib_login(['owner']);
$judul = 'Rekap Transaksi';

// Validasi rentang tanggal
function validasi_rentang(string $awal, string $akhir): array
{
    $default_awal  = date('Y-m-01');
    $default_akhir = date('Y-m-d');

    $valid_awal = DateTime::createFromFormat('!Y-m-d', $awal);
    $valid_akhir = DateTime::createFromFormat('!Y-m-d', $akhir);

    if (
        !$valid_awal ||
        !$valid_akhir ||
        $valid_awal->format('Y-m-d') !== $awal ||
        $valid_akhir->format('Y-m-d') !== $akhir
    ) {
        return [
            $default_awal,
            $default_akhir,
            'Format tanggal tidak valid.'
        ];
    }

    if ($awal > $akhir) {
        return [
            $akhir,
            $awal,
            'Tanggal awal dan akhir ditukar otomatis.'
        ];
    }

    return [$awal, $akhir, ''];
}

[$awal, $akhir, $peringatan] = validasi_rentang(
    (string) ($_GET['awal'] ?? date('Y-m-01')),
    (string) ($_GET['akhir'] ?? date('Y-m-d'))
);

// Filter transaksi yang sudah keluar
$where = "WHERE t.status = 'keluar'
          AND t.waktu_keluar >= ?
          AND t.waktu_keluar < DATE_ADD(?, INTERVAL 1 DAY)";

$params = [$awal, $akhir];

// Rekap harian tanpa Stored Procedure
$rekap = db_ambil_semua(
    "SELECT
        DATE(t.waktu_keluar) AS tanggal,
        COUNT(*) AS jumlah_transaksi,
        COALESCE(SUM(t.durasi_jam), 0) AS total_jam,
        COALESCE(SUM(t.biaya_total), 0) AS total_pendapatan
     FROM tb_transaksi t
     {$where}
     GROUP BY DATE(t.waktu_keluar)
     ORDER BY DATE(t.waktu_keluar) DESC",
    $params
);

// Hitung ringkasan dari rekap harian
$total_transaksi = 0;
$total_pendapatan = 0;
$total_jam = 0;

foreach ($rekap as $r) {
    $total_transaksi += (int) $r['jumlah_transaksi'];
    $total_pendapatan += (float) $r['total_pendapatan'];
    $total_jam += (int) $r['total_jam'];
}

// Rekap per metode pembayaran (tunai / QRIS / belum dibayar)
$per_metode = db_ambil_semua(
    "SELECT COALESCE(t.metode_bayar, 'belum') AS metode, COUNT(*) AS jumlah,
            COALESCE(SUM(t.biaya_total), 0) AS total
       FROM tb_transaksi t {$where}
      GROUP BY COALESCE(t.metode_bayar, 'belum')",
    $params
);
$bayar = ['tunai' => 0.0, 'qris' => 0.0, 'belum' => 0.0];
foreach ($per_metode as $m) {
    if (isset($bayar[$m['metode']])) {
        $bayar[$m['metode']] = (float) $m['total'];
    }
}

// Pagination rincian transaksi
$pg = paginasi($total_transaksi, 15);

$rinci = db_ambil_semua(
    "SELECT
        t.id_parkir,
        t.waktu_masuk,
        t.waktu_keluar,
        t.durasi_jam,
        t.biaya_total,
        k.plat_nomor,
        k.jenis_kendaraan,
        a.nama_area
     FROM tb_transaksi t
     JOIN tb_kendaraan k
       ON k.id_kendaraan = t.id_kendaraan
     JOIN tb_area_parkir a
       ON a.id_area = t.id_area
     {$where}
     ORDER BY t.waktu_keluar DESC
     LIMIT ? OFFSET ?",
    array_merge($params, [
        (int) $pg['limit'],
        (int) $pg['offset']
    ])
);

// Rekap berdasarkan jenis kendaraan
$per_jenis = db_ambil_semua(
    "SELECT
        k.jenis_kendaraan,
        COUNT(*) AS jumlah,
        COALESCE(SUM(t.biaya_total), 0) AS pendapatan
     FROM tb_transaksi t
     JOIN tb_kendaraan k
       ON k.id_kendaraan = t.id_kendaraan
     {$where}
     GROUP BY k.jenis_kendaraan
     ORDER BY pendapatan DESC",
    $params
);

catat_log(
    (int) $user['id_user'],
    "Melihat rekap {$awal} s.d. {$akhir}"
);

require __DIR__ . '/../includes/header.php';
?>

<?php if ($peringatan !== ''): ?>
    <div class="alert alert-warning">
        <?= e($peringatan) ?>
    </div>
<?php endif; ?>

<form method="get" class="kartu baris-cari tanpa-cetak">
    <label>
        Dari
        <input type="date" name="awal"
               value="<?= e($awal) ?>" required>
    </label>

    <label>
        Sampai
        <input type="date" name="akhir"
               value="<?= e($akhir) ?>" required>
    </label>

    <button type="submit" class="tombol tombol-utama">
        Tampilkan
    </button>

    <button type="button" class="tombol"
            onclick="window.print()">
        Cetak Rekap
    </button>

    <a class="tombol"
       href="export.php?awal=<?= e(rawurlencode($awal)) ?>&amp;akhir=<?= e(rawurlencode($akhir)) ?>">
        Export Excel
    </a>
</form>

<p class="sub">
    Periode
    <strong><?= e(date('d-m-Y', strtotime($awal))) ?></strong>
    s.d.
    <strong><?= e(date('d-m-Y', strtotime($akhir))) ?></strong>
</p>

<div class="grid-statistik">
    <div class="statistik">
        <span>Jumlah transaksi</span>
        <strong><?= $total_transaksi ?></strong>
    </div>

    <div class="statistik">
        <span>Total jam parkir</span>
        <strong><?= $total_jam ?></strong>
    </div>

    <div class="statistik">
        <span>Total pendapatan</span>
        <strong><?= rupiah($total_pendapatan) ?></strong>
    </div>

    <div class="statistik">
        <span>Tunai</span>
        <strong><?= rupiah($bayar['tunai']) ?></strong>
    </div>

    <div class="statistik">
        <span>QRIS</span>
        <strong><?= rupiah($bayar['qris']) ?></strong>
    </div>

    <?php if ($bayar['belum'] > 0): ?>
    <div class="statistik">
        <span>Belum dibayar</span>
        <strong><?= rupiah($bayar['belum']) ?></strong>
    </div>
    <?php endif; ?>
</div>

<div class="dua-kolom">
    <div class="kartu">
        <h2>Rekap Harian</h2>

        <table>
            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>Transaksi</th>
                    <th>Jam</th>
                    <th>Pendapatan</th>
                </tr>
            </thead>

            <tbody>
                <?php foreach ($rekap as $r): ?>
                    <tr>
                        <td>
                            <?= e(date(
                                'd-m-Y',
                                strtotime($r['tanggal'])
                            )) ?>
                        </td>
                        <td><?= (int) $r['jumlah_transaksi'] ?></td>
                        <td><?= (int) $r['total_jam'] ?></td>
                        <td><?= rupiah($r['total_pendapatan']) ?></td>
                    </tr>
                <?php endforeach; ?>

                <?php if (empty($rekap)): ?>
                    <tr>
                        <td colspan="4" class="kosong">
                            Tidak ada transaksi pada periode ini.
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <h2>Per Jenis Kendaraan</h2>

        <table>
            <thead>
                <tr>
                    <th>Jenis</th>
                    <th>Transaksi</th>
                    <th>Pendapatan</th>
                </tr>
            </thead>

            <tbody>
                <?php foreach ($per_jenis as $j): ?>
                    <tr>
                        <td><?= e(ucfirst($j['jenis_kendaraan'])) ?></td>
                        <td><?= (int) $j['jumlah'] ?></td>
                        <td><?= rupiah($j['pendapatan']) ?></td>
                    </tr>
                <?php endforeach; ?>

                <?php if (empty($per_jenis)): ?>
                    <tr>
                        <td colspan="3" class="kosong">
                            Belum ada data kendaraan.
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="kartu">
        <h2>Rincian Transaksi</h2>

        <table>
            <thead>
                <tr>
                    <th>Karcis</th>
                    <th>Plat</th>
                    <th>Area</th>
                    <th>Keluar</th>
                    <th>Durasi</th>
                    <th>Biaya</th>
                </tr>
            </thead>

            <tbody>
                <?php foreach ($rinci as $t): ?>
                    <tr>
                        <td>#<?= (int) $t['id_parkir'] ?></td>
                        <td>
                            <?= e($t['plat_nomor']) ?>
                            <small>
                                (<?= e($t['jenis_kendaraan']) ?>)
                            </small>
                        </td>
                        <td><?= e($t['nama_area']) ?></td>
                        <td><?= e(tgl($t['waktu_keluar'])) ?></td>
                        <td><?= (int) $t['durasi_jam'] ?> jam</td>
                        <td><?= rupiah($t['biaya_total']) ?></td>
                    </tr>
                <?php endforeach; ?>

                <?php if (empty($rinci)): ?>
                    <tr>
                        <td colspan="6" class="kosong">
                            Tidak ada rincian transaksi.
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <?= tampil_paginasi($pg) ?>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
