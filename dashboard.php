<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/pendapatan.php';
$user  = wajib_login();
$judul = 'Dashboard';

$ringkas = db_ambil_satu(
    "SELECT
        (SELECT COUNT(*) FROM tb_transaksi WHERE status = 'masuk') AS sedang_parkir,
        (SELECT COUNT(*) FROM tb_transaksi WHERE status = 'keluar' AND DATE(waktu_keluar) = CURDATE()) AS keluar_hari_ini,
        (SELECT COALESCE(SUM(biaya_total),0) FROM tb_transaksi
          WHERE status_bayar = 'lunas' AND waktu_bayar >= CURDATE()) AS pendapatan_hari_ini,
        (SELECT COUNT(*) FROM tb_user WHERE status_aktif = 1) AS user_aktif"
);
$area = db_ambil_semua('SELECT nama_area, kapasitas, terisi FROM tb_area_parkir ORDER BY id_area LIMIT 20');

require __DIR__ . '/includes/header.php';
?>
<p class="sub">Selamat datang, <strong><?= e($user['nama_lengkap']) ?></strong>.</p>

<div class="grid-statistik">
    <div class="statistik"><span>Sedang parkir</span><strong><?= (int) $ringkas['sedang_parkir'] ?></strong></div>
    <div class="statistik"><span>Keluar hari ini</span><strong><?= (int) $ringkas['keluar_hari_ini'] ?></strong></div>
    <?php if ($user['role'] !== 'petugas'): ?>
        <div class="statistik"><span>Pendapatan hari ini</span><strong><?= rupiah($ringkas['pendapatan_hari_ini']) ?></strong></div>
    <?php endif; ?>
    <?php if ($user['role'] === 'admin'): ?>
        <div class="statistik"><span>User aktif</span><strong><?= (int) $ringkas['user_aktif'] ?></strong></div>
    <?php endif; ?>
</div>

<?php if ($user['role'] === 'owner'):
    $mini = pendapatan_harian(date('Y-m-d', strtotime('-6 days')), date('Y-m-d')); ?>
<div class="kartu">
    <h2>Pendapatan 7 hari terakhir</h2>
    <?= grafik_pendapatan_svg($mini, 'Pendapatan 7 hari terakhir') ?>
    <p class="bantuan"><a href="<?= e(BASE_URL) ?>owner/pendapatan.php">Lihat dashboard pendapatan lengkap &rarr;</a></p>
</div>
<?php endif; ?>

<h2>Ketersediaan Area Parkir</h2>
<div class="grid-area">
    <?php foreach ($area as $a):
        $persen = $a['kapasitas'] > 0 ? min(100, round($a['terisi'] / $a['kapasitas'] * 100)) : 100; ?>
        <div class="kartu-area">
            <strong><?= e($a['nama_area']) ?></strong>
            <div class="bar"><div style="width: <?= $persen ?>%" class="<?= $persen >= 90 ? 'penuh' : '' ?>"></div></div>
            <small><?= (int) $a['terisi'] ?> / <?= (int) $a['kapasitas'] ?> terisi · sisa <?= max(0, $a['kapasitas'] - $a['terisi']) ?></small>
        </div>
    <?php endforeach; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
