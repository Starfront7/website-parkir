<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/functions.php';
$user = wajib_login(['petugas']);

/** Mengambil semua data yang diperlukan struk dalam satu query. */
function ambil_data_struk(int $id_parkir): ?array
{
    return db_ambil_satu(
        'SELECT t.*, k.plat_nomor, k.jenis_kendaraan, k.warna, a.nama_area, a.lantai,
                tr.tarif_per_jam, u.nama_lengkap AS petugas
           FROM tb_transaksi t
           JOIN tb_kendaraan   k  ON k.id_kendaraan = t.id_kendaraan
           JOIN tb_area_parkir a  ON a.id_area      = t.id_area
           JOIN tb_tarif       tr ON tr.id_tarif    = t.id_tarif
           JOIN tb_user        u  ON u.id_user      = t.id_user
          WHERE t.id_parkir = ? LIMIT 1',
        [$id_parkir]
    );
}

$s = ambil_data_struk((int) ($_GET['id'] ?? 0));
if (!$s) {
    set_flash('danger', 'Data struk tidak ditemukan.');
    arahkan('transaksi.php');
}
$keluar = $s['status'] === 'keluar';
$lunas  = $keluar && ($s['status_bayar'] ?? 'belum') === 'lunas';
catat_log((int) $user['id_user'], ($keluar ? 'Cetak struk keluar' : 'Cetak karcis masuk') . " #{$s['id_parkir']}");

// Notifikasi "pembayaran diterima" (sekali tampil, hanya jika id cocok dengan transaksi yang baru dibayar)
$notif = null;
if ($lunas && isset($_SESSION['bayar_notif']) && (int) ($_SESSION['bayar_notif']['id'] ?? 0) === (int) $s['id_parkir']) {
    $notif = $_SESSION['bayar_notif'];
}
unset($_SESSION['bayar_notif']);

$baris = [
    'No. Karcis' => '#' . str_pad((string) $s['id_parkir'], 6, '0', STR_PAD_LEFT),
    'Plat'       => $s['plat_nomor'],
    'Jenis'      => ucfirst($s['jenis_kendaraan']) . ' / ' . $s['warna'],
    'Area'       => $s['nama_area'],
    'Masuk'      => tgl($s['waktu_masuk']),
];
if ($s['no_slot'] !== null) {
    // Lokasi parkir: membantu pengunjung menemukan kendaraannya
    $baris = array_slice($baris, 0, 4, true)
        + ['Lokasi' => $s['lantai'] . ' / Slot ' . str_pad((string) $s['no_slot'], 2, '0', STR_PAD_LEFT)]
        + array_slice($baris, 4, null, true);
}
if ($keluar) {
    $baris += [
        'Keluar' => tgl($s['waktu_keluar']),
        'Durasi' => $s['durasi_jam'] . ' jam',
        'Tarif'  => rupiah($s['tarif_per_jam']) . '/jam',
    ];
    if ($lunas) {
        $baris['Bayar'] = $s['metode_bayar'] === 'qris' ? 'QRIS' : 'Tunai';
        if ($s['metode_bayar'] === 'qris' && !empty($s['ref_bayar'])) {
            $baris['Ref. QRIS'] = $s['ref_bayar'];
        }
        if ($s['metode_bayar'] === 'tunai' && $s['uang_diterima'] !== null) {
            $baris['Diterima'] = rupiah($s['uang_diterima']);
            $baris['Kembali']  = rupiah(max(0, (float) $s['uang_diterima'] - (float) $s['biaya_total']));
        }
    }
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title><?= $keluar ? 'Struk Parkir' : 'Karcis Parkir' ?> #<?= (int) $s['id_parkir'] ?></title>
    <link rel="stylesheet" href="<?= e(BASE_URL) ?>assets/style.css">
</head>
<body class="halaman-struk">
<?php if ($notif): ?>
<aside class="notif-bayar tanpa-cetak" id="notif-bayar" role="status" aria-live="polite">
    <button type="button" class="notif-tutup" id="notif-tutup" aria-label="Tutup">&times;</button>
    <div class="notif-ikon">&#10003;</div>
    <div class="notif-isi">
        <strong>Pembayaran Diterima</strong>
        <span class="notif-jumlah"><?= rupiah($notif['jumlah']) ?></span>
        <small><?= $notif['metode'] === 'qris' ? 'via QRIS' : 'via Tunai' ?> &middot; <?= e($notif['plat']) ?></small>
    </div>
</aside>
<?php endif; ?>
<div class="struk">
    <h2><?= e(APP_NAME) ?></h2>
    <p class="tengah"><?= $keluar ? ($lunas ? 'STRUK PEMBAYARAN' : 'BELUM DIBAYAR') : 'KARCIS MASUK' ?></p>
    <hr>
    <table>
        <?php foreach ($baris as $label => $nilai): ?>
            <tr><td><?= e($label) ?></td><td>: <?= e($nilai) ?></td></tr>
        <?php endforeach; ?>
    </table>
    <hr>
    <?php if ($keluar): ?>
        <p class="total">TOTAL <span><?= rupiah($s['biaya_total']) ?></span></p>
        <hr>
        <p class="tengah"><?= $lunas ? 'LUNAS. Terima kasih. Hati-hati di jalan.' : 'Pembayaran belum dicatat.' ?></p>
    <?php else: ?>
        <p class="tengah">Simpan karcis ini.<br>Tarif <?= rupiah($s['tarif_per_jam']) ?>/jam</p>
    <?php endif; ?>
    <p class="tengah kecil">Petugas: <?= e($s['petugas']) ?> · Dicetak <?= date('d-m-Y H:i') ?></p>
</div>
<div class="tanpa-cetak tengah">
    <button onclick="window.print()" class="tombol tombol-utama">Cetak</button>
    <?php if ($keluar && !$lunas): ?><a href="bayar.php?id=<?= (int) $s['id_parkir'] ?>" class="tombol tombol-utama">Bayar</a><?php endif; ?>
    <a href="transaksi.php" class="tombol">Kembali</a>
</div>
<?php if ($notif): ?>
<script>
(function () {
    var panel = document.getElementById('notif-bayar');
    document.getElementById('notif-tutup').addEventListener('click', function () { panel.classList.add('notif-hilang'); });
    setTimeout(function () { panel.classList.add('notif-hilang'); }, 7000);

    // Bunyi "ting" 3 nada (dibuat dengan WebAudio, tanpa berkas suara)
    var sudah = false;
    function bunyi() {
        if (sudah) return;
        try {
            var C = window.AudioContext || window.webkitAudioContext;
            var ctx = new C();
            if (ctx.state === 'suspended') { ctx.resume(); }
            if (ctx.state !== 'running') { return; }   // diblokir browser: coba lagi saat user berinteraksi
            sudah = true;
            var t0 = ctx.currentTime;
            [[1318.5, 0], [1760, 0.13], [2093, 0.26]].forEach(function (n) {
                var o = ctx.createOscillator(), g = ctx.createGain();
                o.type = 'sine'; o.frequency.value = n[0];
                g.gain.setValueAtTime(0.0001, t0 + n[1]);
                g.gain.exponentialRampToValueAtTime(0.35, t0 + n[1] + 0.02);
                g.gain.exponentialRampToValueAtTime(0.0001, t0 + n[1] + 0.9);
                o.connect(g); g.connect(ctx.destination);
                o.start(t0 + n[1]); o.stop(t0 + n[1] + 1);
            });
        } catch (e) { /* tanpa suara bila perangkat tidak mendukung */ }
    }
    bunyi();
    ['click', 'keydown', 'touchstart'].forEach(function (ev) { document.addEventListener(ev, bunyi, { once: true }); });

    // Beri waktu panel & suara tampil dulu sebelum dialog cetak
    window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 2500); });
})();
</script>
<?php elseif (!$keluar || $lunas): ?><script>window.addEventListener('load', function () { window.print(); });</script><?php endif; ?>
</body>
</html>
