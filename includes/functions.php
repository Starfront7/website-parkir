<?php
/**
 * Kumpulan fungsi bantu (helper) yang dipakai di semua halaman.
 */
declare(strict_types=1);

require_once __DIR__ . '/../config/koneksi.php';

/* ---------- KEAMANAN OUTPUT & FORMAT ---------- */

/** Mengamankan teks sebelum ditampilkan di HTML (mencegah XSS). */
function e(mixed $teks): string
{
    return htmlspecialchars((string) $teks, ENT_QUOTES, 'UTF-8');
}

/** Format angka menjadi Rupiah, contoh 25000 -> "Rp 25.000". */
function rupiah(float|int|string|null $angka): string
{
    return 'Rp ' . number_format((float) $angka, 0, ',', '.');
}

/** Format datetime database menjadi "19-10-2026 08:15". */
function tgl(?string $datetime): string
{
    return $datetime ? date('d-m-Y H:i', strtotime($datetime)) : '-';
}

/** Menormalkan plat nomor: "bp 1234 ab" -> "BP1234AB". */
function normalisasi_plat(string $plat): string
{
    return strtoupper(preg_replace('/\s+/', '', trim($plat)) ?? '');
}

/** IP klien (REMOTE_ADDR saja; header proxy mudah dipalsukan sehingga tidak dipercaya). */
function ip_klien(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
}

/* ---------- RATE LIMIT (anti brute-force) ---------- */

/** Membuat tabel rate-limit bila belum ada (aman dipanggil berulang). */
function rate_limit_siapkan(): void
{
    static $siap = false;
    if ($siap) {
        return;
    }
    global $db;
    $db->query(
        'CREATE TABLE IF NOT EXISTS tb_rate_limit (
            id_rl        INT(11) NOT NULL AUTO_INCREMENT,
            ip_address   VARCHAR(45) NOT NULL,
            aksi         VARCHAR(30) NOT NULL,
            percobaan    INT(11) NOT NULL DEFAULT 1,
            window_start DATETIME NOT NULL,
            PRIMARY KEY (id_rl),
            UNIQUE KEY uk_ip_aksi (ip_address, aksi),
            KEY idx_window (window_start)
        ) ENGINE=InnoDB'
    );
    $siap = true;
}

/** true = boleh lanjut, false = sudah melewati batas. $kunci default: IP klien. */
function rate_limit_cek(string $aksi, int $max = LOGIN_MAX_ATTEMPTS, int $window = LOGIN_WINDOW_SECONDS, ?string $kunci = null): bool
{
    rate_limit_siapkan();
    $row = db_ambil_satu(
        'SELECT percobaan FROM tb_rate_limit
          WHERE ip_address = ? AND aksi = ? AND window_start > DATE_SUB(NOW(), INTERVAL ? SECOND) LIMIT 1',
        [$kunci ?? ip_klien(), $aksi, $window]
    );
    return !$row || (int) $row['percobaan'] < $max;
}

/** Catat satu percobaan gagal (atomik, aman untuk request paralel). */
function rate_limit_catat(string $aksi, int $window = LOGIN_WINDOW_SECONDS, ?string $kunci = null): void
{
    rate_limit_siapkan();
    db_eksekusi(
        'INSERT INTO tb_rate_limit (ip_address, aksi, percobaan, window_start) VALUES (?, ?, 1, NOW())
         ON DUPLICATE KEY UPDATE
            percobaan    = IF(window_start <= DATE_SUB(NOW(), INTERVAL ? SECOND), 1, percobaan + 1),
            window_start = IF(window_start <= DATE_SUB(NOW(), INTERVAL ? SECOND), NOW(), window_start)',
        [$kunci ?? ip_klien(), $aksi, $window, $window]
    );
}

function rate_limit_reset(string $aksi, ?string $kunci = null): void
{
    rate_limit_siapkan();
    db_eksekusi('DELETE FROM tb_rate_limit WHERE ip_address = ? AND aksi = ?', [$kunci ?? ip_klien(), $aksi]);
}

/** Kunci pembatas per-username (hash, agar tidak menyimpan username mentah). */
function kunci_username(string $username): string
{
    return 'u:' . substr(sha1(strtolower($username)), 0, 40);
}

/* ---------- GOOGLE reCAPTCHA v2 ---------- */

function recaptcha_aktif(): bool
{
    return RECAPTCHA_SITE_KEY !== '' && RECAPTCHA_SECRET_KEY !== '';
}

/** Verifikasi token ke Google. Gagal/tidak terjangkau = DITOLAK (fail-closed). */
function recaptcha_verifikasi(string $token): bool
{
    if (!recaptcha_aktif()) {
        return true;
    }
    if ($token === '' || strlen($token) > 4096) {
        return false;
    }
    $url  = 'https://www.google.com/recaptcha/api/siteverify';
    $data = http_build_query([
        'secret'   => RECAPTCHA_SECRET_KEY,
        'response' => $token,
        'remoteip' => ip_klien(),
    ]);
    $hasil = false;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $data,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 6,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $hasil = curl_exec($ch);
        curl_close($ch);
    } else {
        $hasil = @file_get_contents($url, false, stream_context_create([
            'http' => ['method' => 'POST', 'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
                       'content' => $data, 'timeout' => 6],
            'ssl'  => ['verify_peer' => true, 'verify_peer_name' => true],
        ]));
    }
    if (!is_string($hasil)) {
        error_log('reCAPTCHA: tidak dapat menghubungi server Google (cek internet / ekstensi curl/openssl).');
        return false;
    }
    $json = json_decode($hasil, true);
    return is_array($json) && ($json['success'] ?? false) === true;
}

/* ---------- reCAPTCHA ADAPTIF (muncul hanya bila dicurigai, lolos 24 jam) ---------- */

/** Membuat tabel status captcha per IP bila belum ada (aman dipanggil berulang). */
function captcha_siapkan(): void
{
    static $siap = false;
    if ($siap) {
        return;
    }
    global $db;
    $db->query(
        'CREATE TABLE IF NOT EXISTS tb_captcha_state (
            ip_address   VARCHAR(45) NOT NULL,
            gagal        INT(11) NOT NULL DEFAULT 0,
            refresh      INT(11) NOT NULL DEFAULT 0,
            window_start DATETIME NOT NULL,
            wajib        TINYINT(1) NOT NULL DEFAULT 0,
            lulus_sampai DATETIME NULL DEFAULT NULL,
            PRIMARY KEY (ip_address),
            KEY idx_window (window_start)
        ) ENGINE=InnoDB'
    );
    $siap = true;
}

/** Baris status captcha untuk IP klien (atau null bila belum pernah tercatat). */
function captcha_status(): ?array
{
    captcha_siapkan();
    return db_ambil_satu(
        'SELECT gagal, refresh, wajib, lulus_sampai, (lulus_sampai IS NOT NULL AND lulus_sampai > NOW()) AS sedang_lulus
           FROM tb_captcha_state WHERE ip_address = ? LIMIT 1',
        [ip_klien()]
    );
}

/**
 * Catat satu kejadian: 'gagal' (salah login) atau 'refresh' (membuka halaman login).
 * Bila ambang tercapai, IP ditandai wajib captcha (tetap wajib sampai diselesaikan).
 * Selama masa lolos 24 jam kejadian diabaikan.
 */
function captcha_catat(string $jenis): void
{
    if (!recaptcha_aktif() || !in_array($jenis, ['gagal', 'refresh'], true)) {
        return;
    }
    captcha_siapkan();
    $st = captcha_status();
    if ($st && (int) $st['sedang_lulus'] === 1) {
        return;
    }
    $kol = $jenis;   // nama kolom berasal dari daftar putih di atas, bukan dari input pengguna
    // 1) Jendela hitung sudah lewat? mulai hitungan baru (status wajib/lolos tidak tersentuh)
    db_eksekusi(
        'UPDATE tb_captcha_state SET gagal = 0, refresh = 0, window_start = NOW()
          WHERE ip_address = ? AND window_start <= DATE_SUB(NOW(), INTERVAL ? SECOND)',
        [ip_klien(), CAPTCHA_WINDOW_DETIK]
    );
    // 2) Tambah hitungan (baris baru bila IP belum pernah tercatat)
    db_eksekusi(
        "INSERT INTO tb_captcha_state (ip_address, {$kol}, window_start) VALUES (?, 1, NOW())
         ON DUPLICATE KEY UPDATE {$kol} = {$kol} + 1",
        [ip_klien()]
    );
    db_eksekusi(
        'UPDATE tb_captcha_state SET wajib = 1
          WHERE ip_address = ? AND (gagal >= ? OR refresh >= ?)',
        [ip_klien(), CAPTCHA_PEMICU_GAGAL, CAPTCHA_PEMICU_REFRESH]
    );
    // Pembersihan sesekali: buang catatan lama yang tidak berstatus wajib / lolos
    if (random_int(1, 100) === 1) {
        db_eksekusi(
            'DELETE FROM tb_captcha_state
              WHERE wajib = 0 AND lulus_sampai IS NULL AND window_start < DATE_SUB(NOW(), INTERVAL ? SECOND)',
            [CAPTCHA_WINDOW_DETIK * 2]
        );
    }
}

/** true = login saat ini harus menyelesaikan reCAPTCHA. */
function captcha_wajib(): bool
{
    if (!recaptcha_aktif()) {
        return false;
    }
    $st = captcha_status();
    if (!$st) {
        return false;
    }
    if ((int) $st['sedang_lulus'] === 1) {
        return false;                      // masih dalam masa bebas captcha 24 jam
    }
    if ($st['lulus_sampai'] !== null && CAPTCHA_WAJIB_SETELAH_KEDALUWARSA) {
        return true;                       // masa 24 jam habis: captcha muncul lagi
    }
    return (int) $st['wajib'] === 1;
}

/** Captcha berhasil: bebas captcha selama 24 jam, hitungan pemicu di-reset. */
function captcha_lulus(): void
{
    captcha_siapkan();
    db_eksekusi(
        'INSERT INTO tb_captcha_state (ip_address, gagal, refresh, window_start, wajib, lulus_sampai)
         VALUES (?, 0, 0, NOW(), 0, DATE_ADD(NOW(), INTERVAL ? SECOND))
         ON DUPLICATE KEY UPDATE gagal = 0, refresh = 0, window_start = NOW(), wajib = 0,
                                 lulus_sampai = DATE_ADD(NOW(), INTERVAL ? SECOND)',
        [ip_klien(), CAPTCHA_LULUS_DETIK, CAPTCHA_LULUS_DETIK]
    );
}

/* ---------- SKEMA TAMBAHAN (pembayaran) ---------- */

/** Cek apakah sebuah kolom sudah ada di database aktif. */
function kolom_ada(string $tabel, string $kolom): bool
{
    global $db;
    $stmt = $db->prepare(
        'SELECT COUNT(*) FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
    );
    $stmt->bind_param('ss', $tabel, $kolom);
    $stmt->execute();
    $stmt->bind_result($n);
    $stmt->fetch();
    $stmt->close();
    return (int) $n > 0;
}

/**
 * Menyiapkan kolom/tabel tambahan secara otomatis (idempotent, hanya jalan sekali per sesi).
 * Butuh hak ALTER/CREATE (user root XAMPP sudah punya). Padanannya ada di database.sql.
 */
function skema_siapkan(): void
{
    global $db;
    if (php_sapi_name() === 'cli' || !empty($_SESSION['skema_v5'])) {
        return;
    }
    try {
        $r = $db->query(
            "SELECT COUNT(*) n FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tb_transaksi' AND COLUMN_NAME = 'metode_bayar'"
        )->fetch_assoc();
        if ((int) ($r['n'] ?? 0) === 0) {
            $db->query(
                "ALTER TABLE tb_transaksi
                   ADD COLUMN metode_bayar  ENUM('tunai','qris') NULL DEFAULT NULL,
                   ADD COLUMN status_bayar  ENUM('belum','lunas') NOT NULL DEFAULT 'belum',
                   ADD COLUMN waktu_bayar   DATETIME NULL DEFAULT NULL,
                   ADD COLUMN ref_bayar     VARCHAR(40) NULL DEFAULT NULL,
                   ADD COLUMN uang_diterima DECIMAL(10,0) NULL DEFAULT NULL,
                   ADD COLUMN id_kasir      INT(11) NULL DEFAULT NULL,
                   ADD UNIQUE KEY uk_ref_bayar (ref_bayar),
                   ADD KEY idx_status_bayar (status_bayar, waktu_bayar)"
            );
            // Transaksi lama yang sudah keluar dianggap lunas tunai
            $db->query(
                "UPDATE tb_transaksi SET metode_bayar = 'tunai', status_bayar = 'lunas',
                        waktu_bayar = waktu_keluar, uang_diterima = biaya_total
                  WHERE status = 'keluar'"
            );
        }

        // Peta parkir: lantai pada area + nomor slot pada transaksi
        if (!kolom_ada('tb_area_parkir', 'lantai')) {
            $db->query("ALTER TABLE tb_area_parkir ADD COLUMN lantai VARCHAR(30) NOT NULL DEFAULT 'Lantai 1' AFTER nama_area");
        }
        if (!kolom_ada('tb_transaksi', 'no_slot')) {
            $db->query('ALTER TABLE tb_transaksi ADD COLUMN no_slot INT(5) NULL DEFAULT NULL, ADD KEY idx_area_status (id_area, status)');
        }
        // CCTV online: 3 kamera (pengaturan disimpan di database, diisi Admin lewat menu Pengaturan CCTV)
        $db->query(
            "CREATE TABLE IF NOT EXISTS tb_cctv (
               id_cctv TINYINT NOT NULL,
               nama    VARCHAR(40)  NOT NULL,
               lokasi  VARCHAR(60)  NOT NULL DEFAULT '',
               mode    VARCHAR(10)  NOT NULL DEFAULT 'sim',
               url     VARCHAR(600) NOT NULL DEFAULT '',
               aktif   TINYINT(1)   NOT NULL DEFAULT 1,
               PRIMARY KEY (id_cctv)
             ) ENGINE=InnoDB"
        );
        $db->query(
            "INSERT IGNORE INTO tb_cctv (id_cctv, nama, lokasi, mode, url, aktif) VALUES
               (1, 'Kamera 1', 'Gerbang Masuk',  'sim', '', 1),
               (2, 'Kamera 2', 'Gerbang Keluar', 'sim', '', 1),
               (3, 'Kamera 3', 'Area Parkir',    'sim', '', 1)"
        );
        // Suara/musik untuk halaman CCTV (2 suara bawaan di assets/audio + unggahan Admin di uploads/suara)
        $db->query(
            "CREATE TABLE IF NOT EXISTS tb_suara (
               id_suara INT NOT NULL AUTO_INCREMENT,
               nama     VARCHAR(80) NOT NULL,
               berkas   VARCHAR(80) NOT NULL,
               mime     VARCHAR(20) NOT NULL DEFAULT 'audio/mpeg',
               ukuran   INT         NOT NULL DEFAULT 0,
               bawaan   TINYINT(1)  NOT NULL DEFAULT 0,
               aktif    TINYINT(1)  NOT NULL DEFAULT 1,
               dibuat   DATETIME    NOT NULL,
               id_user  INT NULL,
               PRIMARY KEY (id_suara)
             ) ENGINE=InnoDB"
        );
        $db->query(
            "INSERT IGNORE INTO tb_suara (id_suara, nama, berkas, mime, ukuran, bawaan, aktif, dibuat) VALUES
               (1, 'Musik Santai (bawaan)',     'musik_santai.mp3',     'audio/mpeg', 607499, 1, 1, NOW()),
               (2, 'Suasana Parkiran (bawaan)', 'suasana_parkiran.mp3', 'audio/mpeg', 481359, 1, 1, NOW())"
        );
        $_SESSION['skema_v5'] = true;
    } catch (mysqli_sql_exception $e) {
        error_log('skema_siapkan: ' . $e->getMessage());
    }
}

/* ---------- AKSES DATABASE (prepared statement) ---------- */

/** Menjalankan query dengan parameter tanda tanya (?). */
function db_query(string $sql, array $params = []): mysqli_stmt
{
    global $db;
    $stmt = $db->prepare($sql);
    if ($params) {
        $tipe = '';
        foreach ($params as $p) {
            $tipe .= is_int($p) ? 'i' : (is_float($p) ? 'd' : 's');
        }
        $stmt->bind_param($tipe, ...$params);
    }
    $stmt->execute();
    return $stmt;
}

/** Mengambil semua baris hasil query sebagai array asosiatif. */
function db_ambil_semua(string $sql, array $params = []): array
{
    $stmt  = db_query($sql, $params);
    $hasil = $stmt->get_result();
    $data  = $hasil ? $hasil->fetch_all(MYSQLI_ASSOC) : [];
    // CALL procedure dapat mengembalikan lebih dari satu result set; habiskan sisanya.
    while ($stmt->more_results() && $stmt->next_result()) {
    }
    $stmt->close();
    return $data;
}

/** Mengambil satu baris saja (atau null jika tidak ada). */
function db_ambil_satu(string $sql, array $params = []): ?array
{
    $data = db_ambil_semua($sql, $params);
    return $data[0] ?? null;
}

/** Menjalankan INSERT/UPDATE/DELETE, mengembalikan jumlah baris terdampak. */
function db_eksekusi(string $sql, array $params = []): int
{
    $stmt   = db_query($sql, $params);
    $jumlah = $stmt->affected_rows;
    $stmt->close();
    return $jumlah;
}

/** ID dari INSERT terakhir. */
function db_id_terakhir(): int
{
    global $db;
    return (int) $db->insert_id;
}

/* ---------- AUTENTIKASI & HAK AKSES ---------- */

function user_login(): ?array
{
    return $_SESSION['user'] ?? null;
}

/** Memastikan user sudah login dan role-nya diizinkan, contoh wajib_login(['admin']). */
function wajib_login(array $role_diizinkan = []): array
{
    $user = user_login();
    if ($user) {
        // Cek ulang ke database: akun yang dihapus / dinonaktifkan / diubah role-nya langsung berlaku.
        $baru = db_ambil_satu(
            'SELECT id_user, nama_lengkap, username, role, status_aktif FROM tb_user WHERE id_user = ? LIMIT 1',
            [(int) ($user['id_user'] ?? 0)]
        );
        if (!$baru || (int) $baru['status_aktif'] !== 1) {
            $_SESSION = [];
            session_regenerate_id(true);
            $user = null;
        } else {
            $user = $_SESSION['user'] = $baru;
        }
    }
    if (!$user) {
        set_flash('danger', 'Silakan login terlebih dahulu.');
        header('Location: ' . BASE_URL . 'index.php');
        exit;
    }
    // Halaman setelah login tidak boleh disimpan cache (tombol Back setelah logout)
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');
    if ($role_diizinkan && !in_array($user['role'], $role_diizinkan, true)) {
        http_response_code(403);
        exit('Akses ditolak: halaman ini bukan untuk role ' . e($user['role']) . '.');
    }
    return $user;
}

/** Proses login. Mengembalikan pesan error, atau null jika berhasil. */
function proses_login(string $username, string $password, string $captcha = ''): ?string
{
    if ($username === '' || $password === '') {
        return 'Username dan password wajib diisi.';
    }
    if (strlen($username) > 50 || strlen($password) > 128) {
        rate_limit_catat('login');
        captcha_catat('gagal');
        return 'Username atau password salah.';
    }

    // Anti brute-force: per IP dan per username
    $ku = kunci_username($username);
    if (!rate_limit_cek('login') || !rate_limit_cek('login_user', 10, LOGIN_WINDOW_SECONDS, $ku)) {
        return 'Terlalu banyak percobaan login. Coba lagi dalam beberapa menit.';
    }

    // Verifikasi manusia (Google reCAPTCHA) SEBELUM password diperiksa.
    // Hanya diminta bila IP ini sudah dicurigai (10x salah / 10x refresh) atau masa lolos 24 jam habis.
    if (captcha_wajib()) {
        if (!recaptcha_verifikasi($captcha)) {
            rate_limit_catat('login');
            captcha_catat('gagal');
            return 'Verifikasi reCAPTCHA gagal. Centang "Saya bukan robot" lalu coba lagi.';
        }
        captcha_lulus();   // bebas captcha 24 jam ke depan
    }

    $user = db_ambil_satu(
        'SELECT id_user, nama_lengkap, username, password, role, status_aktif
           FROM tb_user WHERE username = ? LIMIT 1',
        [$username]
    );
    // Hash tiruan agar waktu respons sama baik user ada maupun tidak (anti user-enumeration)
    $hash = $user['password'] ?? '$2y$10$qRrtIM5CVGZ2FWdRxj5MruURfAjxNk/Uu.G9h0MqzuXX9qswSnWhC';
    if (!password_verify($password, $hash) || !$user) {
        rate_limit_catat('login');
        rate_limit_catat('login_user', LOGIN_WINDOW_SECONDS, $ku);
        captcha_catat('gagal');
        return 'Username atau password salah.';
    }
    if ((int) $user['status_aktif'] !== 1) {
        rate_limit_catat('login');
        captcha_catat('gagal');
        return 'Akun Anda tidak aktif. Hubungi Admin.';
    }

    // Perbarui hash bila algoritma bawaan PHP sudah lebih baru
    if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
        db_eksekusi('UPDATE tb_user SET password = ? WHERE id_user = ?',
            [password_hash($password, PASSWORD_DEFAULT), (int) $user['id_user']]);
    }

    rate_limit_reset('login');
    rate_limit_reset('login_user', $ku);
    session_regenerate_id(true);
    unset($user['password']);
    $_SESSION['user'] = $user;
    $_SESSION['aktif_terakhir'] = time();
    catat_log((int) $user['id_user'], 'Login ke sistem');
    return null;
}

/* ---------- LOG AKTIVITAS ---------- */

function catat_log(int $id_user, string $aktivitas): void
{
    db_eksekusi(
        'INSERT INTO tb_log_aktivitas (id_user, aktivitas, waktu_aktivitas) VALUES (?, ?, NOW())',
        [$id_user, mb_substr($aktivitas, 0, 100)]
    );
}

/* ---------- PESAN FLASH & CSRF ---------- */

function set_flash(string $jenis, string $pesan): void
{
    $_SESSION['flash'] = ['jenis' => $jenis, 'pesan' => $pesan];
}

function ambil_flash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $flash;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_input(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

/** Menolak request POST yang tidak membawa token CSRF yang benar. */
function cek_csrf(): void
{
    if (!hash_equals(csrf_token(), (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('Permintaan tidak valid (token kedaluwarsa). Muat ulang halaman.');
    }
}

function arahkan(string $url): never
{
    header('Location: ' . $url);
    exit;
}

/* ---------- PERHITUNGAN PARKIR ---------- */

/** Durasi parkir dalam jam, dibulatkan ke atas, minimal 1 jam. */
function hitung_durasi(string $waktu_masuk, string $waktu_keluar): int
{
    $menit = intdiv(strtotime($waktu_keluar) - strtotime($waktu_masuk), 60);
    return $menit <= 0 ? 1 : (int) ceil($menit / 60);
}

function hitung_biaya(int $durasi_jam, float $tarif_per_jam): float
{
    return $durasi_jam * $tarif_per_jam;
}

/* ---------- PAGINASI (LIMIT ... OFFSET ...) ---------- */

function paginasi(int $total_data, int $per_halaman = DATA_PER_HALAMAN): array
{
    $total_halaman = max(1, (int) ceil($total_data / $per_halaman));
    $halaman       = min($total_halaman, max(1, (int) ($_GET['hal'] ?? 1)));
    return [
        'halaman'       => $halaman,
        'total_halaman' => $total_halaman,
        'limit'         => $per_halaman,
        'offset'        => ($halaman - 1) * $per_halaman,
    ];
}

function tampil_paginasi(array $pg): string
{
    if ($pg['total_halaman'] <= 1) {
        return '';
    }
    $html = '<nav class="paginasi">';
    for ($i = 1; $i <= $pg['total_halaman']; $i++) {
        $query = http_build_query(array_merge($_GET, ['hal' => $i]));
        $aktif = $i === $pg['halaman'] ? ' class="aktif"' : '';
        $html .= '<a href="?' . e($query) . '"' . $aktif . '>' . $i . '</a>';
    }
    return $html . '</nav>';
}

/** Daftar jenis kendaraan diambil dari tb_tarif (untuk dropdown). */
function daftar_jenis_kendaraan(): array
{
    return array_column(
        db_ambil_semua('SELECT jenis_kendaraan FROM tb_tarif ORDER BY id_tarif'),
        'jenis_kendaraan'
    );
}

skema_siapkan();
