<?php
/**
 * CCTV Online - 3 kamera (Petugas & Admin).
 * Kamera berstatus Simulasi digambar di browser (assets/cctv.js); kamera berURL tampil sebagai iframe / gambar / video.
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/cctv.php';
require_once __DIR__ . '/../includes/suara.php';

$user  = wajib_login(['petugas', 'admin']);
$judul = 'CCTV Online';

$kamera = cctv_siapkan_tampil();   // juga melebarkan CSP untuk domain stream yang dipakai

// Tingkat keterisian dipakai simulasi Kamera 3 agar jumlah mobil mengikuti data asli
$isi = db_ambil_satu('SELECT COALESCE(SUM(terisi),0) t, COALESCE(SUM(kapasitas),0) k FROM tb_area_parkir');
$okupansi = ($isi && (int) $isi['k'] > 0) ? min(1.0, max(0.0, (int) $isi['t'] / (int) $isi['k'])) : 0.4;

$adegan = [1 => 'gerbang_masuk', 2 => 'gerbang_keluar', 3 => 'parkir'];
$aktif  = array_values(array_filter($kamera, static fn(array $k): bool => (int) $k['aktif'] === 1));
$ada_hls = file_exists(__DIR__ . '/../assets/hls.min.js');
$lagu    = suara_daftar(false);   // lagu yang ditampilkan Admin (2 bawaan + unggahan)

require __DIR__ . '/../includes/header.php';
?>
<div class="cctv-bar tanpa-cetak">
    <p class="sub">Pantau gerbang dan area parkir secara langsung. Klik <strong>Perbesar</strong> pada sebuah kamera
        untuk fokus ke satu layar.</p>
    <?php if ($user['role'] === 'admin'): ?>
    <a class="tombol" href="<?= e(BASE_URL) ?>admin/cctv_atur.php">Pengaturan CCTV</a>
    <?php endif; ?>
</div>

<section class="kartu suara-bar tanpa-cetak" aria-label="Suara dan speaker">
    <h2>Suara &amp; speaker</h2>
    <div class="suara-pemutar" data-daftar="<?= e(suara_json($lagu)) ?>"></div>
    <p class="bantuan">Tombol <strong>Suara</strong> pada kamera menyalakan suara kamera itu (kamera asli: suara dari kamera/stream, simulasi: suara gerbang &amp; mesin).
        Kamera berjenis iframe (mis. YouTube) memakai tombol suara di pemutarnya sendiri.</p>
</section>

<div class="cctv-grid" id="cctv-grid" data-okupansi="<?= e(number_format($okupansi, 3, '.', '')) ?>"
    data-hls="<?= $ada_hls ? e(BASE_URL . 'assets/hls.min.js') : '' ?>">
    <?php foreach ($aktif as $k):
    $id   = (int) $k['id_cctv'];
    $mode = $k['mode_efektif'];
    $url  = (string) $k['url'];
    $nama = (string) $k['nama'] . ($k['lokasi'] !== '' ? ' · ' . $k['lokasi'] : '');
?>
    <figure class="cctv-kotak" data-id="<?= $id ?>">
        <div class="cctv-layar">
            <?php if ($mode === 'sim'): ?>
            <canvas class="cctv-sim" width="640" height="360" data-adegan="<?= e($adegan[$id] ?? 'parkir') ?>"
                data-nama="<?= e('CAM 0' . $id . ' · ' . strtoupper((string) $k['lokasi'])) ?>"
                aria-label="Simulasi <?= e($nama) ?>"></canvas>
            <?php elseif ($mode === 'iframe'): ?>
            <iframe src="<?= e($url) ?>" title="<?= e($nama) ?>" loading="lazy" allow="autoplay; fullscreen"
                allowfullscreen referrerpolicy="strict-origin-when-cross-origin"
                sandbox="allow-scripts allow-same-origin allow-presentation"></iframe>
            <?php elseif ($mode === 'img'): ?>
            <img class="cctv-img" src="<?= e($url) ?>" alt="<?= e($nama) ?>" referrerpolicy="no-referrer"
                data-segar="<?= preg_match('/mjpe?g/i', $url) ? '0' : '1' ?>">
            <?php else: /* hls | mp4 */ ?>
            <video class="cctv-video" muted autoplay playsinline controls
                <?= $mode === 'hls' ? 'data-hls-src="' . e($url) . '"' : 'src="' . e($url) . '" loop' ?>></video>
            <?php endif; ?>
            <span class="cctv-galat" hidden>Kamera tidak dapat dimuat</span>
        </div>
        <figcaption>
            <span><span class="cctv-live <?= $mode === 'sim' ? 'sim' : '' ?>"></span> <strong><?= e($nama) ?></strong>
                <small><?= $mode === 'sim' ? 'SIMULASI' : 'LIVE' ?></small></span>
            <span class="cctv-aksi tanpa-cetak">
                <?php if ($mode === 'sim' || $mode === 'hls' || $mode === 'mp4'): ?>
                <button type="button" class="tombol kecil" data-aksi="suara" aria-pressed="false">Suara: mati</button>
                <?php endif; ?>
                <button type="button" class="tombol kecil" data-aksi="perbesar">Perbesar</button>
                <button type="button" class="tombol kecil" data-aksi="layar-penuh">Layar penuh</button>
            </span>
        </figcaption>
    </figure>
    <?php endforeach; ?>
    <?php if (!$aktif): ?>
    <div class="kartu kosong">Belum ada kamera yang
        ditampilkan.<?= $user['role'] === 'admin' ? ' Aktifkan di Pengaturan CCTV.' : ' Hubungi Admin.' ?></div>
    <?php endif; ?>
</div>

<script src="<?= e(BASE_URL) ?>assets/suara.js"></script>
<script src="<?= e(BASE_URL) ?>assets/cctv.js"></script>
<?php require __DIR__ . '/../includes/footer.php'; ?>