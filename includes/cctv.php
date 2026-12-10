<?php
/**
 * CCTV online (3 kamera): pengambilan data kamera, validasi URL yang ditempel Admin, dan pelebaran CSP.
 *
 * Mode kamera:
 *   sim    = simulasi (digambar di browser, tanpa internet) - bawaan sampai Admin mengisi URL asli
 *   auto   = dideteksi dari URL (.m3u8 -> hls, .mp4 -> video, .jpg/.mjpeg -> gambar, lainnya -> iframe)
 *   iframe = halaman/embed (YouTube, dashboard CCTV, dll.)
 *   img    = gambar JPG/PNG snapshot atau stream MJPEG
 *   hls    = stream HLS (.m3u8)
 *   mp4    = file video langsung (.mp4/.webm)
 */
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

const CCTV_MODE = [
    'sim'    => 'Simulasi (tanpa URL)',
    'auto'   => 'Otomatis (dideteksi dari URL)',
    'iframe' => 'Embed / iframe (YouTube, WebRTC go2rtc/MediaMTX, dll.)',
    'img'    => 'Gambar / MJPEG',
    'hls'    => 'Video HLS (.m3u8)',
    'mp4'    => 'Video MP4 / WebM',
];

/** @return array<int,array> daftar kamera (maks 3), urut nomor. */
function cctv_semua(): array
{
    return db_ambil_semua('SELECT id_cctv, nama, lokasi, mode, url, aktif FROM tb_cctv ORDER BY id_cctv LIMIT 3');
}

/** Mode efektif sebuah kamera (menyelesaikan "auto" dari URL). */
function cctv_mode_efektif(array $k): string
{
    $mode = (string) $k['mode'];
    $url  = (string) $k['url'];
    if ($mode === 'sim' || $url === '') {
        return 'sim';
    }
    if ($mode !== 'auto') {
        return isset(CCTV_MODE[$mode]) ? $mode : 'sim';
    }
    $path = strtolower((string) parse_url($url, PHP_URL_PATH));
    if (str_ends_with($path, '.m3u8')) {
        return 'hls';
    }
    if (preg_match('/\.(mp4|webm|ogv)$/', $path)) {
        return 'mp4';
    }
    if (preg_match('/\.(jpe?g|png|gif|webp|mjpe?g)$/', $path) || preg_match('/mjpe?g|snapshot/i', $url)) {
        return 'img';
    }
    return 'iframe';
}

/** Asal (https://host[:port]) dari sebuah URL, atau '' bila tidak valid. */
function cctv_asal(string $url): string
{
    $p = parse_url($url);
    if (!$p || empty($p['scheme']) || empty($p['host'])) {
        return '';
    }
    return strtolower($p['scheme']) . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
}

/**
 * Membersihkan masukan Admin: boleh tempel URL biasa ATAU seluruh kode <iframe ...>.
 * Link YouTube biasa diubah ke bentuk embed. Mengembalikan [url, pesan_error].
 */
function cctv_bersihkan_url(string $masukan): array
{
    $m = trim($masukan);
    if ($m === '') {
        return ['', ''];
    }
    if (stripos($m, '<iframe') !== false && preg_match('/\bsrc\s*=\s*["\']([^"\']+)["\']/i', $m, $x)) {
        $m = html_entity_decode(trim($x[1]), ENT_QUOTES, 'UTF-8');
    }
    if (str_starts_with($m, '//')) {
        $m = 'https:' . $m;
    }
    if (preg_match('#^(rtsps?|rtmps?)://#i', $m)) {
        return ['', 'Alamat rtsp:// / rtmp:// tidak bisa diputar langsung oleh browser. Pakai gateway (go2rtc / MediaMTX) lalu tempel URL hasilnya: lihat bagian "Kamera asli" di halaman ini.'];
    }
    if (strlen($m) > 600 || preg_match('/\s/', $m)) {
        return ['', 'URL tidak valid (terlalu panjang atau mengandung spasi).'];
    }
    $p = parse_url($m);
    if (!$p || !in_array(strtolower((string) ($p['scheme'] ?? '')), ['http', 'https'], true) || empty($p['host'])) {
        return ['', 'URL harus diawali http:// atau https://.'];
    }
    if (isset($p['user']) || isset($p['pass'])) {
        return ['', 'URL tidak boleh memuat username:password di dalamnya.'];
    }
    $host = strtolower($p['host']);
    // YouTube biasa -> embed
    if (in_array($host, ['www.youtube.com', 'youtube.com', 'm.youtube.com'], true) && ($p['path'] ?? '') === '/watch') {
        parse_str((string) ($p['query'] ?? ''), $q);
        if (!empty($q['v']) && preg_match('/^[A-Za-z0-9_-]{6,20}$/', (string) $q['v'])) {
            $m = 'https://www.youtube.com/embed/' . $q['v'] . '?autoplay=1&mute=1';
        }
    } elseif ($host === 'youtu.be') {
        $id = ltrim((string) ($p['path'] ?? ''), '/');
        if (preg_match('/^[A-Za-z0-9_-]{6,20}$/', $id)) {
            $m = 'https://www.youtube.com/embed/' . $id . '?autoplay=1&mute=1';
        }
    }
    return [$m, ''];
}

/** Kamera yang dipakai halaman tampil + header CSP yang sudah dilebarkan untuk URL luar. */
function cctv_siapkan_tampil(): array
{
    $kamera = [];
    $asal   = [];
    foreach (cctv_semua() as $k) {
        $mode = cctv_mode_efektif($k);
        $k['mode_efektif'] = $mode;
        if ($mode !== 'sim') {
            $o = cctv_asal((string) $k['url']);
            if ($o !== '' && (int) $k['aktif'] === 1) {
                $asal[$o] = $o;
            }
        }
        $kamera[] = $k;
    }
    if (!headers_sent()) {
        header(csp_bangun(array_values($asal)));   // mengganti CSP bawaan (replace = true)
    }
    return $kamera;
}
