<?php
/**
 * Data & grafik pendapatan harian (Owner).
 * "Pendapatan" = transaksi yang SUDAH LUNAS, dihitung per tanggal pembayaran (waktu_bayar).
 * Tagihan yang sudah keluar tetapi belum dibayar ditampilkan terpisah, tidak dihitung sebagai pendapatan.
 */
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

const HARI_SINGKAT = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];

/** @return array<string,array{n:int,total:float,tunai:float,qris:float}> satu entri per tanggal (hari tanpa transaksi = 0). */
function pendapatan_harian(string $awal, string $akhir): array
{
    $baris = db_ambil_semua(
        "SELECT DATE(waktu_bayar) AS tgl, COUNT(*) AS n,
                COALESCE(SUM(biaya_total), 0) AS total,
                COALESCE(SUM(CASE WHEN metode_bayar = 'tunai' THEN biaya_total ELSE 0 END), 0) AS tunai,
                COALESCE(SUM(CASE WHEN metode_bayar = 'qris'  THEN biaya_total ELSE 0 END), 0) AS qris
           FROM tb_transaksi
          WHERE status_bayar = 'lunas' AND waktu_bayar >= ? AND waktu_bayar < DATE_ADD(?, INTERVAL 1 DAY)
          GROUP BY DATE(waktu_bayar)",
        [$awal, $akhir]
    );
    $ada = [];
    foreach ($baris as $b) {
        $ada[$b['tgl']] = $b;
    }
    $hasil = [];
    for ($d = new DateTimeImmutable($awal), $sd = new DateTimeImmutable($akhir); $d <= $sd; $d = $d->modify('+1 day')) {
        $k = $d->format('Y-m-d');
        $hasil[$k] = [
            'n'     => (int) ($ada[$k]['n'] ?? 0),
            'total' => (float) ($ada[$k]['total'] ?? 0),
            'tunai' => (float) ($ada[$k]['tunai'] ?? 0),
            'qris'  => (float) ($ada[$k]['qris'] ?? 0),
        ];
    }
    return $hasil;
}

/** Total pendapatan lunas pada rentang tanggal (untuk pembanding periode sebelumnya). */
function pendapatan_total(string $awal, string $akhir): float
{
    $r = db_ambil_satu(
        "SELECT COALESCE(SUM(biaya_total), 0) AS t FROM tb_transaksi
          WHERE status_bayar = 'lunas' AND waktu_bayar >= ? AND waktu_bayar < DATE_ADD(?, INTERVAL 1 DAY)",
        [$awal, $akhir]
    );
    return (float) ($r['t'] ?? 0);
}

/** Selisih persen; null bila pembanding 0 (tidak bisa dihitung). */
function persen_ubah(float $sekarang, float $sebelum): ?float
{
    return $sebelum > 0 ? ($sekarang - $sebelum) / $sebelum * 100 : null;
}

/** HTML ringkas untuk selisih persen: ▲ 12,5% / ▼ 3,0% / "-". */
function tampil_ubah(?float $p): string
{
    if ($p === null) {
        return '<span class="bantuan">-</span>';
    }
    $naik = $p >= 0;
    return '<span class="' . ($naik ? 'naik' : 'turun') . '">' . ($naik ? '▲' : '▼') . ' '
        . number_format(abs($p), 1, ',', '.') . '%</span>';
}

/** Label singkat untuk sumbu: 1500000 -> "1,5 jt", 25000 -> "25 rb". */
function rupiah_singkat(float $v): string
{
    if ($v >= 1000000) {
        return rtrim(rtrim(number_format($v / 1000000, 1, ',', '.'), '0'), ',') . ' jt';
    }
    if ($v >= 1000) {
        return rtrim(rtrim(number_format($v / 1000, 1, ',', '.'), '0'), ',') . ' rb';
    }
    return (string) (int) $v;
}

/** Batas atas sumbu Y yang "bulat" (1/2/5 x 10^n). */
function batas_sumbu(float $maks): float
{
    if ($maks <= 0) {
        return 100000.0;
    }
    $p = 10 ** floor(log10($maks));
    $f = $maks / $p;
    $n = $f <= 1 ? 1 : ($f <= 2 ? 2 : ($f <= 5 ? 5 : 10));
    return (float) ($n * $p);
}

/**
 * Grafik batang bertumpuk (tunai + QRIS) + garis rata-rata bergerak 7 hari, sebagai SVG murni (tanpa library).
 * Setiap batang punya <title> sehingga muncul keterangan saat disorot kursor.
 */
function grafik_pendapatan_svg(array $harian, string $judul = 'Grafik pendapatan harian'): string
{
    $n = count($harian);
    if ($n === 0) {
        return '';
    }
    $lebar = 760; $tinggi = 280; $kiri = 58; $kanan = 12; $atas = 14; $bawah = 30;
    $pw = $lebar - $kiri - $kanan; $ph = $tinggi - $atas - $bawah;
    $maks = batas_sumbu(max(array_map(static fn(array $h): float => $h['total'], $harian)));
    $slot = $pw / $n;
    $bw   = max(3.0, min(46.0, $slot * 0.68));
    $y    = static fn(float $v): float => $atas + $ph - ($v / $maks) * $ph;

    $svg  = '<svg class="grafik" viewBox="0 0 ' . $lebar . ' ' . $tinggi . '" role="img" aria-label="' . e($judul) . '">';
    for ($i = 0; $i <= 4; $i++) {
        $v  = $maks * $i / 4;
        $yy = round($y($v), 1);
        $svg .= '<line class="grid" x1="' . $kiri . '" x2="' . ($lebar - $kanan) . '" y1="' . $yy . '" y2="' . $yy . '"/>'
              . '<text x="' . ($kiri - 6) . '" y="' . ($yy + 4) . '" text-anchor="end">' . e(rupiah_singkat($v)) . '</text>';
    }

    $langkah_label = max(1, (int) ceil($n / 12));
    $i = 0; $nilai = []; $titik = [];
    foreach ($harian as $tgl => $h) {
        $x   = $kiri + $slot * $i + ($slot - $bw) / 2;
        $ts  = strtotime($tgl);
        $ket = HARI_SINGKAT[(int) date('w', $ts)] . ', ' . date('d-m-Y', $ts) . ' · ' . $h['n'] . ' transaksi · Total ' . rupiah($h['total'])
             . ' (Tunai ' . rupiah($h['tunai']) . ', QRIS ' . rupiah($h['qris']) . ')';
        $svg .= '<g class="b-hover"><title>' . e($ket) . '</title>';
        $ht_t = $h['tunai'] / $maks * $ph; $ht_q = $h['qris'] / $maks * $ph;
        if ($ht_t > 0) {
            $svg .= '<rect class="b-tunai" x="' . round($x, 1) . '" y="' . round($atas + $ph - $ht_t, 1) . '" width="' . round($bw, 1) . '" height="' . round($ht_t, 1) . '"/>';
        }
        if ($ht_q > 0) {
            $svg .= '<rect class="b-qris" x="' . round($x, 1) . '" y="' . round($atas + $ph - $ht_t - $ht_q, 1) . '" width="' . round($bw, 1) . '" height="' . round($ht_q, 1) . '"/>';
        }
        // area sentuh penuh agar hari bernilai kecil / nol tetap bisa disorot
        $svg .= '<rect x="' . round($kiri + $slot * $i, 1) . '" y="' . $atas . '" width="' . round($slot, 1) . '" height="' . $ph . '" fill="transparent"/></g>';
        if ($i % $langkah_label === 0) {
            $svg .= '<text x="' . round($x + $bw / 2, 1) . '" y="' . ($tinggi - 10) . '" text-anchor="middle">' . e(date('d/m', $ts)) . '</text>';
        }
        $nilai[] = $h['total'];
        $jendela = array_slice($nilai, -7);
        $titik[] = [round($x + $bw / 2, 1), round($y(array_sum($jendela) / count($jendela)), 1)];
        $i++;
    }
    if ($n >= 10) {
        $svg .= '<polyline class="garis-rata" points="' . implode(' ', array_map(static fn(array $p): string => $p[0] . ',' . $p[1], $titik)) . '"/>';
    }
    return $svg . '</svg>';
}
