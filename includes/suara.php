<?php
/**
 * Suara / musik untuk halaman CCTV.
 *  - 2 suara bawaan: assets/audio/ (baris tb_suara dengan bawaan = 1, tidak bisa dihapus)
 *  - unggahan Admin: uploads/suara/ (nama acak, folder terkunci .htaccess, diputar lewat petugas/suara_file.php)
 */
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

const SUARA_MAKS_BYTE   = 8 * 1024 * 1024;   // 8 MB per berkas
const SUARA_MAKS_JUMLAH = 20;                // jumlah maksimal lagu unggahan
const SUARA_TIPE = [
    'mp3' => 'audio/mpeg',
    'ogg' => 'audio/ogg',
    'wav' => 'audio/wav',
    'm4a' => 'audio/mp4',
];

function suara_folder(): string
{
    return dirname(__DIR__) . '/uploads/suara';
}

/** Daftar suara. $semua = true juga memuat yang disembunyikan (untuk Admin). */
function suara_daftar(bool $semua = false): array
{
    return db_ambil_semua(
        'SELECT id_suara, nama, berkas, mime, ukuran, bawaan, aktif FROM tb_suara'
        . ($semua ? '' : ' WHERE aktif = 1') . ' ORDER BY bawaan DESC, id_suara'
    );
}

function suara_url(int $id): string
{
    return BASE_URL . 'petugas/suara_file.php?id=' . $id;
}

/** Data daftar suara dalam bentuk JSON (untuk atribut data-daftar pemutar di browser). */
function suara_json(array $daftar): string
{
    $out = [];
    foreach ($daftar as $r) {
        $out[] = ['id' => (int) $r['id_suara'], 'nama' => (string) $r['nama'], 'url' => suara_url((int) $r['id_suara'])];
    }
    return json_encode($out, JSON_UNESCAPED_UNICODE) ?: '[]';
}

function ukuran_baca(int $byte): string
{
    if ($byte >= 1048576) {
        return number_format($byte / 1048576, 1, ',', '.') . ' MB';
    }
    return number_format(max(1, $byte) / 1024, 0, ',', '.') . ' KB';
}

/** Lokasi berkas di disk (null bila nama tidak valid / berkas hilang). Nama divalidasi ketat agar tidak bisa keluar folder. */
function suara_path(array $r): ?string
{
    $b = (string) $r['berkas'];
    if ((int) $r['bawaan'] === 1) {
        if (!preg_match('/^[a-z0-9_]+\.(mp3|ogg|wav)$/', $b)) {
            return null;
        }
        $p = dirname(__DIR__) . '/assets/audio/' . $b;
    } else {
        if (!preg_match('/^[a-f0-9]{32}\.(mp3|ogg|wav|m4a)$/', $b)) {
            return null;
        }
        $p = suara_folder() . '/' . $b;
    }
    return is_file($p) ? $p : null;
}

/** Memeriksa isi (magic bytes) agar file yang hanya "diganti nama" tidak lolos. */
function suara_cek_isi(string $path, string $ext): bool
{
    $h = (string) file_get_contents($path, false, null, 0, 12);
    if (strlen($h) < 4) {
        return false;
    }
    return match ($ext) {
        'mp3'   => str_starts_with($h, 'ID3') || (ord($h[0]) === 0xFF && (ord($h[1]) & 0xE0) === 0xE0),
        'ogg'   => str_starts_with($h, 'OggS'),
        'wav'   => strlen($h) >= 12 && str_starts_with($h, 'RIFF') && substr($h, 8, 4) === 'WAVE',
        'm4a'   => strlen($h) >= 8 && substr($h, 4, 4) === 'ftyp',
        default => false,
    };
}

/**
 * Menyimpan musik unggahan Admin.
 * @return array{0:bool,1:string} [berhasil, pesan]
 */
function suara_simpan_unggahan(array $f, string $nama_input, int $id_user): array
{
    $err = (int) ($f['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err === UPLOAD_ERR_NO_FILE) {
        return [false, 'Pilih file musik dulu.'];
    }
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
        return [false, 'File terlalu besar untuk server. Maksimal ' . ukuran_baca(SUARA_MAKS_BYTE) . ' (cek juga upload_max_filesize & post_max_size di php.ini).'];
    }
    if ($err !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($f['tmp_name'] ?? ''))) {
        return [false, 'Upload gagal (kode ' . $err . '). Coba lagi.'];
    }
    if ((int) $f['size'] > SUARA_MAKS_BYTE) {
        return [false, 'File terlalu besar. Maksimal ' . ukuran_baca(SUARA_MAKS_BYTE) . '.'];
    }
    $asli = (string) ($f['name'] ?? '');
    $ext  = strtolower(pathinfo($asli, PATHINFO_EXTENSION));
    if (!isset(SUARA_TIPE[$ext])) {
        return [false, 'Format harus MP3, OGG, WAV, atau M4A.'];
    }
    if (!suara_cek_isi((string) $f['tmp_name'], $ext)) {
        return [false, 'Isi file tidak sesuai format ' . strtoupper($ext) . '. Pastikan itu benar-benar file audio.'];
    }
    $n = (int) (db_ambil_satu('SELECT COUNT(*) n FROM tb_suara WHERE bawaan = 0')['n'] ?? 0);
    if ($n >= SUARA_MAKS_JUMLAH) {
        return [false, 'Sudah ada ' . SUARA_MAKS_JUMLAH . ' lagu unggahan. Hapus beberapa dulu.'];
    }

    $nama = trim($nama_input) !== '' ? $nama_input : pathinfo($asli, PATHINFO_FILENAME);
    $nama = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', '', $nama));
    $nama = mb_substr($nama, 0, 80);
    if ($nama === '') {
        $nama = 'Lagu ' . date('d-m-Y H:i');
    }

    $dir = suara_folder();
    if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
        return [false, 'Folder uploads/suara tidak bisa dibuat. Periksa izin tulis folder aplikasi.'];
    }
    $berkas = bin2hex(random_bytes(16)) . '.' . $ext;
    if (!move_uploaded_file((string) $f['tmp_name'], $dir . '/' . $berkas)) {
        return [false, 'Berkas tidak bisa disimpan. Periksa izin tulis folder uploads/suara.'];
    }
    db_eksekusi(
        'INSERT INTO tb_suara (nama, berkas, mime, ukuran, bawaan, aktif, dibuat, id_user) VALUES (?, ?, ?, ?, 0, 1, NOW(), ?)',
        [$nama, $berkas, SUARA_TIPE[$ext], (int) $f['size'], $id_user]
    );
    catat_log($id_user, 'Mengunggah suara CCTV: ' . $nama);
    return [true, 'Lagu "' . $nama . '" ditambahkan.'];
}

/** Menghapus lagu unggahan (suara bawaan tidak bisa dihapus). */
function suara_hapus(int $id, int $id_user): bool
{
    $r = db_ambil_satu('SELECT nama, berkas, bawaan FROM tb_suara WHERE id_suara = ?', [$id]);
    if (!$r || (int) $r['bawaan'] === 1) {
        return false;
    }
    if (preg_match('/^[a-f0-9]{32}\.(mp3|ogg|wav|m4a)$/', (string) $r['berkas'])) {
        $p = suara_folder() . '/' . $r['berkas'];
        if (is_file($p)) {
            @unlink($p);
        }
    }
    db_eksekusi('DELETE FROM tb_suara WHERE id_suara = ?', [$id]);
    catat_log($id_user, 'Menghapus suara CCTV: ' . $r['nama']);
    return true;
}
