<?php
/**
 * Mengalirkan berkas suara ke pemutar (wajib login Petugas/Admin). Mendukung Range agar bisa di-seek & dimuat bertahap.
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/suara.php';

$user = wajib_login(['petugas', 'admin']);
session_write_close();   // jangan mengunci sesi selama streaming

$id = (int) ($_GET['id'] ?? 0);
$r  = $id > 0 ? db_ambil_satu('SELECT berkas, mime, bawaan, aktif FROM tb_suara WHERE id_suara = ?', [$id]) : null;
// Lagu yang disembunyikan hanya boleh didengar Admin (untuk uji coba di Pengaturan CCTV)
if ($r && (int) $r['aktif'] !== 1 && $user['role'] !== 'admin') {
    $r = null;
}
$path = $r ? suara_path($r) : null;
if ($path === null) {
    http_response_code(404);
    exit('Suara tidak ditemukan.');
}

$ukuran = (int) filesize($path);
$awal   = 0;
$akhir  = $ukuran - 1;
$status = 200;

if (isset($_SERVER['HTTP_RANGE'])) {
    if (!preg_match('/^bytes=(\d*)-(\d*)$/', trim((string) $_SERVER['HTTP_RANGE']), $m) || ($m[1] === '' && $m[2] === '')) {
        header('Content-Range: bytes */' . $ukuran);
        http_response_code(416);
        exit;
    }
    if ($m[1] === '') {                       // "-N" = N byte terakhir
        $awal = max(0, $ukuran - (int) $m[2]);
    } else {
        $awal = (int) $m[1];
        if ($m[2] !== '') {
            $akhir = min($akhir, (int) $m[2]);
        }
    }
    if ($awal > $akhir || $awal >= $ukuran) {
        header('Content-Range: bytes */' . $ukuran);
        http_response_code(416);
        exit;
    }
    $status = 206;
}

http_response_code($status);
header('Content-Type: ' . (isset(array_flip(SUARA_TIPE)[$r['mime']]) ? $r['mime'] : 'audio/mpeg'));
header('Accept-Ranges: bytes');
header('Content-Length: ' . ($akhir - $awal + 1));
if ($status === 206) {
    header('Content-Range: bytes ' . $awal . '-' . $akhir . '/' . $ukuran);
}
header('Cache-Control: private, max-age=3600');
header_remove('Pragma');
header_remove('Expires');

while (ob_get_level() > 0) {
    ob_end_clean();
}
$fh = fopen($path, 'rb');
if ($fh === false) {
    exit;
}
fseek($fh, $awal);
$sisa = $akhir - $awal + 1;
while ($sisa > 0 && !feof($fh)) {
    $potong = fread($fh, min(8192, $sisa));
    if ($potong === false || $potong === '') {
        break;
    }
    echo $potong;
    $sisa -= strlen($potong);
    flush();
}
fclose($fh);
