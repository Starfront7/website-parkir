<?php
/**
 * Dashboard Pendapatan Harian - Owner.
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/pendapatan.php';

$user  = wajib_login(['owner']);
$judul = 'Pendapatan Harian';

$hari = (int) ($_GET['hari'] ?? 14);
if (!in_array($hari, [7, 14, 30, 90], true)) {
    $hari = 14;
}
$akhir = date('Y-m-d');
$awal  = date('Y-m-d', strtotime("-" . ($hari - 1) . " days"));
$awal_sblm  = date('Y-m-d', strtotime("-" . (2 * $hari - 1) . " days"));
$akhir_sblm = date('Y-m-d', strtotime("-{$hari} days"));

$harian = pendapatan_harian($awal, $akhir);

$total = $tunai = $qris = $trx = 0.0;
$terbaik_tgl = null; $terbaik_nilai = 0.0;
foreach ($harian as $tgl => $h) {
    $total += $h['total']; $tunai += $h['tunai']; $qris += $h['qris']; $trx += $h['n'];
    if ($h['total'] > $terbaik_nilai) {
        $terbaik_nilai = $h['total']; $terbaik_tgl = $tgl;
    }
}
$rata       = $total / $hari;
$total_sblm = pendapatan_total($awal_sblm, $akhir_sblm);
$hari_ini   = $harian[$akhir]['total'] ?? 0.0;
$kemarin    = $harian[date('Y-m-d', strtotime('-1 day'))]['total'] ?? pendapatan_total(date('Y-m-d', strtotime('-1 day')), date('Y-m-d', strtotime('-1 day')));

// Tagihan sudah keluar tetapi belum dibayar (seluruh waktu): uang yang masih harus ditagih
$belum = db_ambil_satu(
    "SELECT COUNT(*) n, COALESCE(SUM(biaya_total), 0) total FROM tb_transaksi WHERE status = 'keluar' AND status_bayar = 'belum'"
) ?? ['n' => 0, 'total' => 0];

$tabel = array_reverse($harian, true);   // terbaru di atas
$urut_tgl = array_keys($harian);

require __DIR__ . '/../includes/header.php';
?>
<nav class="rentang tanpa-cetak" aria-label="Rentang hari">
    <?php foreach ([7, 14, 30, 90] as $h): ?>
        <a href="?hari=<?= $h ?>" class="<?= $h === $hari ? 'aktif' : '' ?>"><?= $h ?> hari</a>
    <?php endforeach; ?>
    <a href="rekap.php">Rekap lengkap</a>
    <a href="export.php?awal=<?= e(rawurlencode($awal)) ?>&amp;akhir=<?= e(rawurlencode($akhir)) ?>">Export Excel</a>
</nav>

<div class="grid-statistik">
    <div class="statistik">
        <span>Pendapatan hari ini</span>
        <strong><?= rupiah($hari_ini) ?></strong>
        <small>dibanding kemarin <?= tampil_ubah(persen_ubah($hari_ini, (float) $kemarin)) ?></small>
    </div>
    <div class="statistik">
        <span>Total <?= $hari ?> hari terakhir</span>
        <strong><?= rupiah($total) ?></strong>
        <small>dibanding periode lalu <?= tampil_ubah(persen_ubah($total, $total_sblm)) ?></small>
    </div>
    <div class="statistik">
        <span>Rata-rata per hari</span>
        <strong><?= rupiah($rata) ?></strong>
        <small><?= (int) $trx ?> transaksi lunas</small>
    </div>
    <div class="statistik">
        <span>Hari terbaik</span>
        <strong><?= $terbaik_tgl ? rupiah($terbaik_nilai) : '-' ?></strong>
        <small><?= $terbaik_tgl ? e(HARI_SINGKAT[(int) date('w', strtotime($terbaik_tgl))] . ', ' . date('d-m-Y', strtotime($terbaik_tgl))) : 'Belum ada data' ?></small>
    </div>
    <div class="statistik">
        <span>Tunai</span>
        <strong><?= rupiah($tunai) ?></strong>
        <small><?= $total > 0 ? number_format($tunai / $total * 100, 0) : 0 ?>% dari total</small>
    </div>
    <div class="statistik">
        <span>QRIS</span>
        <strong><?= rupiah($qris) ?></strong>
        <small><?= $total > 0 ? number_format($qris / $total * 100, 0) : 0 ?>% dari total</small>
    </div>
    <?php if ((int) $belum['n'] > 0): ?>
    <div class="statistik" style="border-left-color: var(--bahaya)">
        <span>Belum dibayar (belum dihitung)</span>
        <strong><?= rupiah($belum['total']) ?></strong>
        <small><?= (int) $belum['n'] ?> transaksi sudah keluar, belum lunas</small>
    </div>
    <?php endif; ?>
</div>

<div class="kartu">
    <h2>Pendapatan per hari</h2>
    <div class="legenda-grafik">
        <span><i style="background: var(--utama)"></i>Tunai</span>
        <span><i style="background: #2e86c1"></i>QRIS</span>
        <?php if ($hari >= 14): ?><span><i style="background: var(--aksen)"></i>Rata-rata 7 hari</span><?php endif; ?>
        <span>Sorot batang untuk melihat rincian hari itu.</span>
    </div>
    <?= grafik_pendapatan_svg($harian, 'Pendapatan harian ' . $hari . ' hari terakhir') ?>
</div>

<div class="kartu">
    <h2>Rincian harian</h2>
    <table>
        <thead><tr><th>Tanggal</th><th class="angka-kanan">Transaksi</th><th class="angka-kanan">Tunai</th><th class="angka-kanan">QRIS</th><th class="angka-kanan">Total</th><th class="angka-kanan">vs hari sebelumnya</th></tr></thead>
        <tbody>
        <?php foreach ($tabel as $tgl => $h):
            $pos  = array_search($tgl, $urut_tgl, true);
            $sblm = $pos > 0 ? $harian[$urut_tgl[$pos - 1]]['total'] : null; ?>
            <tr>
                <td><?= e(HARI_SINGKAT[(int) date('w', strtotime($tgl))] . ', ' . date('d-m-Y', strtotime($tgl))) ?></td>
                <td class="angka-kanan"><?= (int) $h['n'] ?></td>
                <td class="angka-kanan"><?= rupiah($h['tunai']) ?></td>
                <td class="angka-kanan"><?= rupiah($h['qris']) ?></td>
                <td class="angka-kanan"><strong><?= rupiah($h['total']) ?></strong></td>
                <td class="angka-kanan"><?= $sblm !== null ? tampil_ubah(persen_ubah($h['total'], (float) $sblm)) : '<span class="bantuan">-</span>' ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <p class="bantuan">Pendapatan = transaksi yang sudah lunas, dihitung pada tanggal pembayaran. Tagihan yang belum dibayar tidak termasuk.</p>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
