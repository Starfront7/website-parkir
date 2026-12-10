<?php
/**
 * Data peta parkir (JSON) untuk pembaruan real-time di petugas/peta.php.
 * Permintaan ini TIDAK memperpanjang masa aktif sesi, jadi peta yang dibiarkan terbuka tetap
 * mengikuti batas tidak-aktif 30 menit.
 */
declare(strict_types=1);
define('SESI_TANPA_PERPANJANG', true);
require_once __DIR__ . '/../includes/peta.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (!user_login()) {
    http_response_code(401);
    echo json_encode(['error' => 'sesi_berakhir']);
    exit;
}
wajib_login(['petugas', 'admin']);

echo json_encode(peta_data(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
