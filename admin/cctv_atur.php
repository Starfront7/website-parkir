<?php
/**
 * Pengaturan CCTV (Admin):
 *  1) 3 kamera: tempel URL / kode embed (atau Simulasi)
 *  2) Panduan + pembuat URL untuk kamera asli (RTSP lewat gateway)
 *  3) Suara & speaker: 2 suara bawaan + unggah musik sendiri
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/cctv.php';
require_once __DIR__ . '/../includes/suara.php';

$user  = wajib_login(['admin']);
$judul = 'Pengaturan CCTV';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Unggahan yang melewati post_max_size membuat $_POST kosong: beri pesan yang jelas, bukan "token kedaluwarsa"
    if (!$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        set_flash('danger', 'Unggahan melebihi batas server (post_max_size di php.ini). Maksimal ' . ukuran_baca(SUARA_MAKS_BYTE) . ' per lagu.');
        arahkan('cctv_atur.php#suara');
    }
    cek_csrf();
    $aksi = (string) ($_POST['aksi'] ?? 'kamera');

    if ($aksi === 'suara_unggah') {
        [$ok, $pesan] = suara_simpan_unggahan($_FILES['berkas'] ?? [], (string) ($_POST['nama'] ?? ''), (int) $user['id_user']);
        set_flash($ok ? 'success' : 'danger', $pesan);
        arahkan('cctv_atur.php#suara');
    }
    if ($aksi === 'suara_hapus') {
        $ok = suara_hapus((int) ($_POST['id'] ?? 0), (int) $user['id_user']);
        set_flash($ok ? 'success' : 'danger', $ok ? 'Lagu dihapus.' : 'Lagu tidak ditemukan atau merupakan suara bawaan (tidak bisa dihapus).');
        arahkan('cctv_atur.php#suara');
    }
    if ($aksi === 'suara_aktif') {
        $id = (int) ($_POST['id'] ?? 0);
        if (db_eksekusi('UPDATE tb_suara SET aktif = 1 - aktif WHERE id_suara = ?', [$id]) > 0) {
            catat_log((int) $user['id_user'], 'Mengubah tampil/sembunyi suara CCTV #' . $id);
            set_flash('success', 'Pengaturan suara disimpan.');
        }
        arahkan('cctv_atur.php#suara');
    }

    // ----- Simpan 3 kamera (perilaku lama, tidak berubah) -----
    $galat = [];
    $simpan = [];
    foreach ([1, 2, 3] as $i) {
        $nama   = trim((string) ($_POST["nama_{$i}"] ?? ''));
        $lokasi = trim((string) ($_POST["lokasi_{$i}"] ?? ''));
        $mode   = (string) ($_POST["mode_{$i}"] ?? 'sim');
        $aktif  = isset($_POST["aktif_{$i}"]) ? 1 : 0;
        if ($nama === '' || mb_strlen($nama) > 40 || mb_strlen($lokasi) > 60) {
            $galat[] = "Kamera {$i}: nama wajib diisi (maks 40 karakter), lokasi maks 60 karakter.";
            continue;
        }
        if (!isset(CCTV_MODE[$mode])) {
            $mode = 'sim';
        }
        [$url, $pesan] = cctv_bersihkan_url((string) ($_POST["url_{$i}"] ?? ''));
        if ($pesan !== '') {
            $galat[] = "Kamera {$i}: {$pesan}";
            continue;
        }
        if ($mode !== 'sim' && $url === '') {
            $galat[] = "Kamera {$i}: isi URL, atau pilih mode Simulasi.";
            continue;
        }
        $simpan[$i] = [$nama, $lokasi, $mode, $url, $aktif];
    }
    if ($galat) {
        set_flash('danger', implode(' ', $galat));
    } else {
        foreach ($simpan as $i => [$nama, $lokasi, $mode, $url, $aktif]) {
            db_eksekusi(
                'UPDATE tb_cctv SET nama = ?, lokasi = ?, mode = ?, url = ?, aktif = ? WHERE id_cctv = ?',
                [$nama, $lokasi, $mode, $url, $aktif, $i]
            );
        }
        catat_log((int) $user['id_user'], 'Mengubah pengaturan CCTV');
        set_flash('success', 'Pengaturan CCTV disimpan.');
    }
    arahkan('cctv_atur.php');
}

$kamera = cctv_semua();
$lagu   = suara_daftar(true);
require __DIR__ . '/../includes/header.php';
?>
<nav class="rentang tanpa-cetak" aria-label="Bagian halaman">
    <a href="#kamera">Kamera</a>
    <a href="#kamera-asli">Kamera asli</a>
    <a href="#suara">Suara &amp; speaker</a>
    <a href="<?= e(BASE_URL) ?>petugas/cctv.php">Lihat CCTV</a>
</nav>

<form method="post" class="kartu" id="kamera">
    <?= csrf_input() ?>
    <input type="hidden" name="aksi" value="kamera">
    <p class="bantuan">
        Tempel <strong>URL</strong> atau seluruh <strong>kode embed &lt;iframe&gt;</strong> dari penyedia CCTV online.
        Selama URL kosong / mode <em>Simulasi</em>, kamera menampilkan simulasi. Ganti ke URL asli kapan saja.
        Punya kamera/DVR sendiri (RTSP)? Lihat bagian <a href="#kamera-asli">Kamera asli</a>.
    </p>
    <div class="cctv-atur">
    <?php foreach ($kamera as $k): $i = (int) $k['id_cctv']; ?>
        <fieldset class="cctv-atur-kotak">
            <legend>Kamera <?= $i ?></legend>
            <label>Nama
                <input name="nama_<?= $i ?>" maxlength="40" required value="<?= e($k['nama']) ?>">
            </label>
            <label>Lokasi
                <input name="lokasi_<?= $i ?>" maxlength="60" value="<?= e($k['lokasi']) ?>" placeholder="mis. Gerbang Masuk">
            </label>
            <label>Mode
                <select name="mode_<?= $i ?>" id="mode_<?= $i ?>">
                    <?php foreach (CCTV_MODE as $kode => $label): ?>
                        <option value="<?= e($kode) ?>" <?= $k['mode'] === $kode ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>URL / kode embed
                <input name="url_<?= $i ?>" id="url_<?= $i ?>" maxlength="900" value="<?= e($k['url']) ?>" placeholder="https://... atau &lt;iframe src=&quot;...&quot;&gt;" autocomplete="off">
            </label>
            <label class="cek"><input type="checkbox" name="aktif_<?= $i ?>" value="1" <?= (int) $k['aktif'] === 1 ? 'checked' : '' ?>> Tampilkan kamera ini</label>
        </fieldset>
    <?php endforeach; ?>
    </div>
    <button class="tombol tombol-utama">Simpan</button>
    <a class="tombol" href="<?= e(BASE_URL) ?>petugas/cctv.php">Lihat CCTV</a>
</form>

<div class="kartu">
    <h2>Catatan</h2>
    <ul class="bantuan">
        <li>Hanya alamat <code>http://</code> / <code>https://</code> yang diterima. Domain stream otomatis diizinkan di halaman CCTV saja.</li>
        <li>Link YouTube biasa (<code>watch?v=</code> / <code>youtu.be</code>) otomatis diubah ke bentuk embed.</li>
        <li>Mode <em>HLS (.m3u8)</em> langsung jalan di Safari/iOS. Untuk Chrome/Firefox/Edge, taruh file <code>hls.min.js</code> (dari proyek hls.js) di folder <code>assets/</code>.</li>
        <li>Penyedia yang melarang ditanam (X-Frame-Options) tidak akan tampil di mode iframe; pakai link embed resminya.</li>
        <li>URL stream bisa terlihat oleh Admin dan Petugas. Jangan pakai URL yang memuat password.</li>
    </ul>
</div>

<section class="kartu" id="kamera-asli">
    <h2>Kamera asli: apa yang perlu disiapkan</h2>
    <p class="bantuan">
        Browser <strong>tidak bisa memutar alamat <code>rtsp://</code></strong> secara langsung, padahal hampir semua kamera IP / DVR / NVR
        hanya menyediakan RTSP. Solusinya satu program kecil di komputer server sebagai <em>penerjemah</em> (gateway) yang mengubah RTSP
        menjadi video yang bisa dibuka browser. Pilih situasi Anda:
    </p>

    <details class="panduan" open>
        <summary>A. Saya sudah punya link siap tonton (YouTube, embed, HLS, MJPEG, MP4)</summary>
        <p>Tidak ada yang perlu disiapkan. Tempel linknya di kotak <em>URL / kode embed</em> Kamera 1/2/3 di atas, pilih mode <em>Otomatis</em>, lalu <strong>Simpan</strong>.</p>
    </details>

    <details class="panduan">
        <summary>B. Kamera IP / DVR / NVR di jaringan sendiri (RTSP), disarankan</summary>
        <ol>
            <li><strong>Jaringan sama.</strong> Kamera/DVR dan komputer server di Wi-Fi/LAN yang sama. Catat IP kamera dan buat tetap (DHCP reservation di router) supaya tidak berganti.</li>
            <li><strong>Aktifkan RTSP</strong> di pengaturan kamera, dan buat user khusus <em>hanya lihat</em> (bukan akun admin kamera). Set video ke <strong>H.264</strong> (H.265 sering tidak tampil di browser).</li>
            <li><strong>Tes di VLC dulu</strong> (Media &rarr; Open Network Stream &rarr; tempel alamat RTSP). Kalau tampil di VLC, alamatnya benar.</li>
            <li><strong>Pasang gateway</strong> di komputer server: <em>go2rtc</em> (satu file program, disarankan) atau <em>MediaMTX</em>. Unduh dari halaman rilis resminya di GitHub, simpan konfigurasi dari pembuat di bawah, lalu jalankan.</li>
            <li><strong>Buat URL</strong> dengan alat di bawah, klik <em>Isi ke Kamera</em>, lalu <strong>Simpan</strong> di atas.</li>
        </ol>
        <p class="bantuan"><strong>Keamanan:</strong> jangan buka port gateway ke internet tanpa proteksi. API go2rtc tidak berpassword. Cukup akses dari LAN, atau lewat VPN (mis. Tailscale).</p>
        <p class="bantuan">Password yang mengandung simbol harus di-<em>encode</em> di alamat RTSP (mis. <code>@</code> menjadi <code>%40</code>, <code>#</code> menjadi <code>%23</code>).</p>
    </details>

    <details class="panduan">
        <summary>C. Kamera di lokasi lain / dibuka dari luar jaringan kamera</summary>
        <ul>
            <li>Stream dimuat langsung oleh <strong>browser petugas</strong>, bukan oleh server aplikasi. Jadi alamat LAN (<code>192.168.x.x</code>) hanya tampil di perangkat yang berada di jaringan itu juga (atau tersambung VPN).</li>
            <li>Untuk dibuka dari mana saja, beri gateway alamat <strong>HTTPS publik</strong> yang diproteksi (Cloudflare Tunnel atau reverse proxy dengan login), lalu tulis alamat lengkapnya di pembuat URL.</li>
            <li>Kalau aplikasi ini dibuka lewat <code>https://</code>, stream juga harus <code>https://</code> (browser memblokir campuran http/https).</li>
        </ul>
    </details>

    <div class="pembuat" id="pembuat-url">
        <h3>Pembuat URL &amp; konfigurasi gateway</h3>
        <p class="bantuan">Semua diproses di browser Anda: alamat RTSP dan password <strong>tidak dikirim ke server</strong> dan tidak disimpan.</p>
        <div class="pembuat-grid">
            <label>Gateway
                <select id="gw-jenis">
                    <option value="go2rtc">go2rtc (disarankan)</option>
                    <option value="mediamtx">MediaMTX</option>
                </select>
            </label>
            <label>Alamat komputer gateway
                <input id="gw-alamat" value="192.168.1.10" placeholder="192.168.1.10 atau https://cctv.tokoku.com" autocomplete="off">
            </label>
            <label>Nama stream
                <input id="gw-nama" value="kamera1" maxlength="30" placeholder="kamera1" autocomplete="off">
            </label>
            <label>Cara tampil di browser
                <select id="gw-format">
                    <option value="iframe">Pemutar siap pakai (WebRTC/MSE), tanpa tambahan</option>
                    <option value="mjpeg">MJPEG (gambar bergerak, ringan)</option>
                    <option value="hls">HLS (butuh hls.min.js di Chrome/Firefox)</option>
                </select>
            </label>
            <label>Merek kamera (contoh alamat RTSP)
                <select id="gw-merek">
                    <option value="">- pilih -</option>
                    <option value="hikvision">Hikvision</option>
                    <option value="dahua">Dahua / Imou</option>
                    <option value="tapo">TP-Link Tapo</option>
                    <option value="reolink">Reolink</option>
                </select>
            </label>
            <label>Alamat RTSP kamera (opsional, untuk membuat konfigurasi)
                <input id="gw-rtsp" placeholder="rtsp://USER:PASSWORD@192.168.1.64:554/..." autocomplete="off" spellcheck="false">
            </label>
        </div>

        <p class="pembuat-hasil"><strong>URL untuk ditempel:</strong></p>
        <input id="gw-url" class="pembuat-url" readonly aria-label="URL hasil">
        <p class="bantuan" id="gw-info"></p>
        <div class="pembuat-aksi">
            <button type="button" class="tombol kecil" data-isi="1">Isi ke Kamera 1</button>
            <button type="button" class="tombol kecil" data-isi="2">Isi ke Kamera 2</button>
            <button type="button" class="tombol kecil" data-isi="3">Isi ke Kamera 3</button>
            <button type="button" class="tombol kecil" id="gw-salin">Salin URL</button>
        </div>
        <p class="pembuat-hasil"><strong>Isi file konfigurasi gateway</strong> <span class="bantuan" id="gw-nama-berkas"></span></p>
        <pre class="pembuat-konf" id="gw-konf"></pre>
        <button type="button" class="tombol kecil" id="gw-salin-konf">Salin konfigurasi</button>
        <p class="bantuan" id="gw-pesan" role="status"></p>
    </div>
</section>

<section class="kartu" id="suara">
    <h2>Suara &amp; speaker</h2>
    <p class="bantuan">
        Suara ini diputar di halaman <strong>CCTV Online</strong> (Admin &amp; Petugas). Ada <strong>2 suara bawaan</strong>; Anda bisa mengunggah musik sendiri.
        Coba putar dan pilih speaker di sini dulu.
    </p>
    <div class="suara-pemutar" data-daftar="<?= e(suara_json($lagu)) ?>"></div>

    <table>
        <thead><tr><th>Nama</th><th>Jenis</th><th>Ukuran</th><th>Di halaman CCTV</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php foreach ($lagu as $l): ?>
            <tr>
                <td><strong><?= e($l['nama']) ?></strong></td>
                <td><?= (int) $l['bawaan'] === 1 ? 'Bawaan' : 'Unggahan' ?></td>
                <td><?= e(ukuran_baca((int) $l['ukuran'])) ?></td>
                <td><span class="lencana <?= (int) $l['aktif'] === 1 ? 'lencana-lunas' : 'lencana-belum' ?>"><?= (int) $l['aktif'] === 1 ? 'Tampil' : 'Disembunyikan' ?></span></td>
                <td class="aksi-baris">
                    <form method="post" class="satu-baris">
                        <?= csrf_input() ?><input type="hidden" name="aksi" value="suara_aktif"><input type="hidden" name="id" value="<?= (int) $l['id_suara'] ?>">
                        <button class="tombol kecil"><?= (int) $l['aktif'] === 1 ? 'Sembunyikan' : 'Tampilkan' ?></button>
                    </form>
                    <?php if ((int) $l['bawaan'] === 0): ?>
                    <form method="post" class="satu-baris" onsubmit="return confirm('Hapus lagu ini?');">
                        <?= csrf_input() ?><input type="hidden" name="aksi" value="suara_hapus"><input type="hidden" name="id" value="<?= (int) $l['id_suara'] ?>">
                        <button class="tombol kecil bahaya">Hapus</button>
                    </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <form method="post" enctype="multipart/form-data" class="suara-unggah">
        <?= csrf_input() ?>
        <input type="hidden" name="aksi" value="suara_unggah">
        <h3>Unggah musik sendiri</h3>
        <label>File musik (MP3, OGG, WAV, M4A; maks <?= e(ukuran_baca(SUARA_MAKS_BYTE)) ?>)
            <input type="file" name="berkas" accept=".mp3,.ogg,.wav,.m4a,audio/*" required>
        </label>
        <label>Nama lagu (opsional)
            <input name="nama" maxlength="80" placeholder="Kosongkan untuk memakai nama file">
        </label>
        <button class="tombol tombol-utama">Unggah</button>
        <p class="bantuan">Unggah hanya musik/suara yang Anda punya haknya. Berkas disimpan di folder <code>uploads/suara</code> (tidak bisa dibuka langsung dari browser, hanya lewat aplikasi setelah login).</p>
    </form>

    <h3>Menyambungkan ke speaker</h3>
    <ul class="bantuan">
        <li>Suara keluar dari <strong>perangkat yang membuka halaman CCTV</strong> (komputer / HP / TV box). Sambungkan speaker ke perangkat itu lewat kabel audio, USB, atau Bluetooth.</li>
        <li>Klik <strong>Pilih speaker</strong> pada pemutar untuk memilih perangkat suara tertentu (Chrome / Edge, dan butuh <code>https://</code> atau <code>localhost</code>). Pilihannya diingat di browser itu.</li>
        <li>Kalau tombol itu tidak tersedia (Firefox / Safari / alamat <code>http://</code> biasa), atur speaker bawaan di sistem (Pengaturan Suara Windows / Android), suara otomatis keluar ke sana.</li>
        <li>Musik berhenti kalau halaman CCTV ditutup atau pindah menu. Biarkan halamannya terbuka, atau buka di tab sendiri.</li>
        <li>Browser melarang suara langsung otomatis: petugas perlu menekan tombol <strong>Putar</strong> sekali setelah halaman dibuka.</li>
    </ul>
</section>

<script src="<?= e(BASE_URL) ?>assets/suara.js"></script>
<script src="<?= e(BASE_URL) ?>assets/cctv_atur.js"></script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
