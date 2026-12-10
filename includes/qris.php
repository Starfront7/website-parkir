<?php
/**
 * Pembuat payload QRIS dinamis dari QRIS statis milik merchant.
 *
 * Cara kerja (standar EMVCo / QRIS Indonesia):
 *  - QRIS statis (tag 01 = "11") dari penyedia (bank / e-wallet) diubah menjadi dinamis (tag 01 = "12"),
 *  - nominal ditaruh di tag 54,
 *  - CRC16 (tag 63) dihitung ulang.
 * Nominal SELALU diambil dari database oleh server, tidak pernah dari input pengguna.
 *
 * CATATAN: QRIS statis tidak memberi notifikasi otomatis ke aplikasi ini. Petugas memastikan dana masuk
 * (notifikasi aplikasi bank/e-wallet merchant) lalu menekan "Konfirmasi Lunas".
 */
declare(strict_types=1);

/** CRC16/CCITT-FALSE (poly 0x1021, init 0xFFFF) -> 4 hex huruf besar. */
function qris_crc16(string $data): string
{
    $crc = 0xFFFF;
    $n = strlen($data);
    for ($i = 0; $i < $n; $i++) {
        $crc ^= ord($data[$i]) << 8;
        for ($b = 0; $b < 8; $b++) {
            $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) : ($crc << 1);
            $crc &= 0xFFFF;
        }
    }
    return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
}

/**
 * Urai TLV tingkat atas. Mengembalikan [[tag, nilai], ...] atau null jika formatnya rusak.
 * @return array<int,array{0:string,1:string}>|null
 */
function qris_urai(string $payload): ?array
{
    $hasil = [];
    $i = 0;
    $n = strlen($payload);
    while ($i < $n) {
        if ($i + 4 > $n) {
            return null;
        }
        $tag = substr($payload, $i, 2);
        $len = substr($payload, $i + 2, 2);
        if (!ctype_digit($tag) || !ctype_digit($len)) {
            return null;
        }
        $panjang = (int) $len;
        if ($i + 4 + $panjang > $n) {
            return null;
        }
        $hasil[] = [$tag, substr($payload, $i + 4, $panjang)];
        $i += 4 + $panjang;
    }
    return $hasil;
}

/** Cek apakah string adalah QRIS statis yang valid (format, CRC, negara, nama merchant). */
function qris_statis_valid(string $payload): bool
{
    $payload = trim($payload);
    if ($payload === '' || strlen($payload) > 512 || !preg_match('/^[\x20-\x7E]+$/', $payload)) {
        return false;
    }
    $tlv = qris_urai($payload);
    if (!$tlv) {
        return false;
    }
    $peta = [];
    foreach ($tlv as [$t, $v]) {
        if (isset($peta[$t])) {
            return false; // tag ganda
        }
        $peta[$t] = $v;
    }
    $akhir = $tlv[count($tlv) - 1];
    if ($akhir[0] !== '63' || strlen($akhir[1]) !== 4) {
        return false;
    }
    $tanpa_crc = substr($payload, 0, -4);
    if (!hash_equals(qris_crc16($tanpa_crc), strtoupper($akhir[1]))) {
        return false;
    }
    return ($peta['00'] ?? '') === '01'
        && in_array($peta['01'] ?? '', ['11', '12'], true)
        && ($peta['58'] ?? '') === 'ID'
        && isset($peta['59'], $peta['53']) && $peta['53'] === '360';
}

/** Ubah QRIS statis menjadi dinamis dengan nominal rupiah tertentu. */
function qris_dinamis(string $statis, int $nominal): string
{
    if ($nominal < 1 || $nominal > 999999999) {
        throw new InvalidArgumentException('Nominal QRIS di luar batas.');
    }
    $statis = trim($statis);
    if (!qris_statis_valid($statis)) {
        throw new InvalidArgumentException('QRIS statis tidak valid (periksa QRIS_STATIC_PAYLOAD di config/koneksi.php).');
    }
    $tlv = qris_urai(substr($statis, 0, -8)); // buang "6304XXXX"
    $baru = [];
    $disisipkan = false;
    $nom = (string) $nominal;
    foreach ($tlv as [$t, $v]) {
        if ($t === '01') {
            $v = '12';
        }
        if ($t === '54') {
            continue; // nominal lama dibuang
        }
        if (!$disisipkan && (int) $t > 54) {
            $baru[] = ['54', $nom];
            $disisipkan = true;
        }
        $baru[] = [$t, $v];
    }
    if (!$disisipkan) {
        $baru[] = ['54', $nom];
    }
    $isi = '';
    foreach ($baru as [$t, $v]) {
        $isi .= $t . str_pad((string) strlen($v), 2, '0', STR_PAD_LEFT) . $v;
    }
    $isi .= '6304';
    return $isi . qris_crc16($isi);
}

/** Nama merchant (tag 59) dari QRIS statis, untuk ditampilkan. */
function qris_nama_merchant(string $statis): string
{
    foreach (qris_urai(trim($statis)) ?? [] as [$t, $v]) {
        if ($t === '59') {
            return $v;
        }
    }
    return '';
}

function qris_siap(): bool
{
    return defined('QRIS_STATIC_PAYLOAD') && qris_statis_valid((string) QRIS_STATIC_PAYLOAD);
}
