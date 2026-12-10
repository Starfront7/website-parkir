<?php
/**
 * Konfigurasi koneksi database & pengaturan dasar aplikasi.
 * Sesuaikan DB_USER / DB_PASS dengan pengaturan XAMPP masing-masing.
 */
declare(strict_types=1);

const DB_HOST = 'localhost';
const DB_USER = 'root';
const DB_PASS = '';
const DB_NAME = 'parkir';
const APP_NAME = 'Aplikasi Parkir';
const DATA_PER_HALAMAN = 10;   // dipakai untuk LIMIT pada tabel data

// Mode debug: HARUS false saat dipakai/di-hosting (kalau true, detail error tampil ke browser).
const APP_DEBUG = false;

// Set true hanya setelah HTTPS aktif di server (ada sertifikat SSL).
const FORCE_HTTPS = false;

// Batas percobaan login per IP (anti brute-force)
const LOGIN_MAX_ATTEMPTS   = 5;
const LOGIN_WINDOW_SECONDS = 300;   // 5 menit

// Sesi otomatis berakhir bila tidak ada aktivitas sekian detik
const SESSION_IDLE_SECONDS = 1800;  // 30 menit

// Google reCAPTCHA v2 ("Saya bukan robot") untuk halaman login.
// Daftarkan situs di https://www.google.com/recaptcha/admin (pilih reCAPTCHA v2 > Checkbox),
// lalu isi kedua kunci di bawah. Selama KEDUANYA masih kosong, captcha belum aktif.
// Catatan: Google hanya menerima nama domain/"localhost" (bukan alamat IP seperti 172.x.x.x).
const RECAPTCHA_SITE_KEY   = '6Le7WB4uAAAAAJLZe1L-KbZPIiGfvF8576swtENt';
const RECAPTCHA_SECRET_KEY = '6Le7WB4uAAAAAF7OXJQixswSbKp2J4ADCQsWh3jY';

// reCAPTCHA ADAPTIF: captcha TIDAK tampil untuk pengunjung biasa. Captcha baru diwajibkan bila satu IP
//  - salah login sebanyak CAPTCHA_PEMICU_GAGAL kali, ATAU
//  - membuka/me-refresh halaman login sebanyak CAPTCHA_PEMICU_REFRESH kali
// dalam CAPTCHA_WINDOW_DETIK. Setelah captcha berhasil, IP itu bebas captcha selama CAPTCHA_LULUS_DETIK
// (24 jam). Setelah 24 jam habis, captcha wajib lagi sampai diselesaikan.
const CAPTCHA_PEMICU_GAGAL    = 10;
const CAPTCHA_PEMICU_REFRESH  = 10;
const CAPTCHA_WINDOW_DETIK    = 3600;    // jendela hitung pemicu (1 jam)
const CAPTCHA_LULUS_DETIK     = 86400;   // masa bebas captcha setelah lolos (24 jam)
const CAPTCHA_WAJIB_SETELAH_KEDALUWARSA = true;  // true: setelah 24 jam, captcha muncul lagi

// QRIS: tempel string QRIS STATIS milik merchant (isi hasil scan/decode QRIS dari bank / e-wallet Anda,
// diawali "000201..."). Nominal dibuat otomatis per transaksi (QRIS dinamis). Kosongkan = QRIS nonaktif.
const QRIS_STATIC_PAYLOAD = '00020101021126570011ID.DANA.WWW011893600915301959688502090195968850303UMI51440014ID.CO.QRIS.WWW0215ID10254584031650303UMI5204654053033605802ID5910MAXX STORE60043892610529458630463C5';

date_default_timezone_set('Asia/Jakarta');

// Jangan tampilkan error teknis ke pengunjung; cukup catat di log server.
error_reporting(E_ALL);
ini_set('display_errors', APP_DEBUG ? '1' : '0');
ini_set('log_errors', '1');

set_exception_handler(static function (Throwable $e): void {
    http_response_code(500);
    error_log('Uncaught: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    echo APP_DEBUG
        ? '<pre>' . htmlspecialchars((string) $e) . '</pre>'
        : 'Terjadi kesalahan pada server. Silakan coba lagi nanti.';
});

// Deteksi HTTPS (termasuk di belakang reverse proxy)
define('APP_HTTPS',
    (($_SERVER['HTTPS'] ?? '') !== '' && ($_SERVER['HTTPS'] ?? '') !== 'off')
    || (($_SERVER['SERVER_PORT'] ?? '') === '443')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
);
if (FORCE_HTTPS && !APP_HTTPS && php_sapi_name() !== 'cli') {
    header('Location: https://' . ($_SERVER['HTTP_HOST'] ?? '') . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
    exit;
}

// Alamat dasar aplikasi, dihitung otomatis dari lokasi folder proyek di htdocs.
$root    = str_replace('\\', '/', rtrim((string) realpath($_SERVER['DOCUMENT_ROOT'] ?? ''), '/'));
$proyek  = str_replace('\\', '/', dirname(__DIR__));
$base    = ($root !== '' && str_starts_with($proyek, $root)) ? substr($proyek, strlen($root)) : '';
define('BASE_URL', rtrim($base, '/') . '/');

// Laporkan error mysqli sebagai exception agar mudah di-debug dan ditangani.
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $db = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    $db->set_charset('utf8mb4');
    $db->query("SET time_zone = '+07:00'");
} catch (mysqli_sql_exception $e) {
    http_response_code(500);
    error_log('Koneksi database gagal: ' . $e->getMessage());
    exit('Koneksi database gagal. Pastikan MySQL di XAMPP sudah berjalan dan database "'
        . DB_NAME . '" sudah di-import.'
        . (APP_DEBUG ? ' Detail: ' . htmlspecialchars($e->getMessage()) : ''));
}

if (session_status() === PHP_SESSION_NONE) {
    session_name('PARKIRSESSID');
    session_start([
        'cookie_httponly'  => true,
        'cookie_samesite'  => 'Lax',
        'cookie_secure'    => APP_HTTPS,
        'use_strict_mode'  => true,
        'use_only_cookies' => true,
        'cookie_lifetime'  => 0,
    ]);
}

// Sesi kedaluwarsa bila tidak aktif terlalu lama
if (isset($_SESSION['user'])) {
    $terakhir = (int) ($_SESSION['aktif_terakhir'] ?? 0);
    if ($terakhir > 0 && (time() - $terakhir) > SESSION_IDLE_SECONDS) {
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['flash'] = ['jenis' => 'danger', 'pesan' => 'Sesi berakhir karena tidak aktif. Silakan login lagi.'];
    } elseif (!defined('SESI_TANPA_PERPANJANG')) {
        // Permintaan latar belakang (polling peta) mendefinisikan konstanta ini agar tidak memperpanjang sesi
        $_SESSION['aktif_terakhir'] = time();
    }
}

/**
 * Menyusun header Content-Security-Policy.
 * $asal_luar = daftar asal (origin) tambahan, mis. ["https://cctv.contoh.com"], yang diizinkan untuk
 * iframe / gambar / video / koneksi. Dipakai halaman CCTV agar stream online dari luar bisa tampil.
 */
function csp_bangun(array $asal_luar = []): string
{
    $rc  = (RECAPTCHA_SITE_KEY !== '' && RECAPTCHA_SECRET_KEY !== '');   // reCAPTCHA hanya bila kunci diisi
    $luar = $asal_luar ? ' ' . implode(' ', $asal_luar) : '';
    return "Content-Security-Policy: default-src 'self'; "
        . "style-src 'self' 'unsafe-inline'; "
        . "script-src 'self' 'unsafe-inline'" . ($rc ? ' https://www.google.com/recaptcha/ https://www.gstatic.com/recaptcha/' : '') . "; "
        . "frame-src " . ($rc ? 'https://www.google.com/recaptcha/ https://recaptcha.google.com/recaptcha/' : ($luar === '' ? "'none'" : '')) . $luar . "; "
        . "img-src 'self' data:" . $luar . "; "
        . "media-src 'self' blob:" . $luar . "; "
        . "connect-src 'self'" . $luar . "; worker-src 'self' blob:; object-src 'none'; "
        . "frame-ancestors 'self'; base-uri 'self'; form-action 'self'";
}

// Header keamanan (semua halaman yang memuat konfigurasi ini)
if (!headers_sent()) {
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('X-XSS-Protection: 0');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=(), accelerometer=(), gyroscope=(), magnetometer=(), interest-cohort=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Cross-Origin-Resource-Policy: same-origin');
    header('X-Permitted-Cross-Domain-Policies: none');
    header(csp_bangun());
    header_remove('X-Powered-By');
    if (APP_HTTPS) {
        header('Strict-Transport-Security: max-age=15552000; includeSubDomains');
    }
}