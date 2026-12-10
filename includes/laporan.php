<?php
/**
 * Pembuat isi laporan Excel (dipakai Owner & Admin). Semua query memakai prepared statement.
 */
declare(strict_types=1);
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/xlsx.php';

/** Validasi tanggal Y-m-d yang benar-benar ada. */
function laporan_tanggal_valid(string $s): bool
{
    $d = DateTime::createFromFormat('!Y-m-d', $s);
    return $d !== false && $d->format('Y-m-d') === $s;
}

/** @return array{0:string,1:string} [awal, akhir] yang sudah aman; default bulan berjalan. */
function laporan_rentang(string $awal, string $akhir): array
{
    if (!laporan_tanggal_valid($awal) || !laporan_tanggal_valid($akhir)) {
        return [date('Y-m-01'), date('Y-m-d')];
    }
    return $awal > $akhir ? [$akhir, $awal] : [$awal, $akhir];
}

/** Batasi unduhan per akun (anti penyalahgunaan): maks 10 per menit. */
function batasi_unduhan(array $user): void
{
    $kunci = 'x:' . (int) $user['id_user'];
    if (!rate_limit_cek('export', 10, 60, $kunci)) {
        http_response_code(429);
        exit('Terlalu banyak unduhan. Coba lagi sebentar lagi.');
    }
    rate_limit_catat('export', 60, $kunci);
}

function pastikan_xlsx(): void
{
    if (!Xlsx::tersedia()) {
        http_response_code(501);
        exit('Ekstensi zip PHP belum aktif. Buka php.ini, aktifkan "extension=zip", lalu restart Apache.');
    }
}

/** @return array<int,array> sheet: Ringkasan, Rekap Harian, Rincian Transaksi */
function laporan_transaksi_sheets(string $awal, string $akhir): array
{
    $where  = "WHERE t.status = 'keluar' AND t.waktu_keluar >= ? AND t.waktu_keluar < DATE_ADD(?, INTERVAL 1 DAY)";
    $params = [$awal, $akhir];

    $harian = db_ambil_semua(
        "SELECT DATE(t.waktu_keluar) AS tgl, COUNT(*) AS n, COALESCE(SUM(t.durasi_jam),0) AS jam,
                COALESCE(SUM(t.biaya_total),0) AS total
           FROM tb_transaksi t {$where}
          GROUP BY DATE(t.waktu_keluar) ORDER BY DATE(t.waktu_keluar)",
        $params
    );
    $jenis = db_ambil_semua(
        "SELECT k.jenis_kendaraan, COUNT(*) AS n, COALESCE(SUM(t.biaya_total),0) AS total
           FROM tb_transaksi t JOIN tb_kendaraan k ON k.id_kendaraan = t.id_kendaraan {$where}
          GROUP BY k.jenis_kendaraan ORDER BY total DESC",
        $params
    );
    $metode = db_ambil_semua(
        "SELECT COALESCE(t.metode_bayar, 'belum dibayar') AS metode, COUNT(*) AS n, COALESCE(SUM(t.biaya_total),0) AS total
           FROM tb_transaksi t {$where} GROUP BY COALESCE(t.metode_bayar, 'belum dibayar')",
        $params
    );
    $rinci = db_ambil_semua(
        "SELECT t.id_parkir, k.plat_nomor, k.jenis_kendaraan, a.nama_area, t.waktu_masuk, t.waktu_keluar,
                t.durasi_jam, t.biaya_total, COALESCE(t.metode_bayar, '-') AS metode, t.status_bayar,
                COALESCE(t.ref_bayar, '') AS ref, u.nama_lengkap AS petugas
           FROM tb_transaksi t
           JOIN tb_kendaraan k ON k.id_kendaraan = t.id_kendaraan
           JOIN tb_area_parkir a ON a.id_area = t.id_area
           JOIN tb_user u ON u.id_user = t.id_user
           {$where} ORDER BY t.waktu_keluar DESC LIMIT " . Xlsx::MAKS_BARIS,
        $params
    );

    $tot_n = 0;
    $tot_rp = 0.0;
    $tot_jam = 0;
    foreach ($harian as $h) {
        $tot_n  += (int) $h['n'];
        $tot_rp += (float) $h['total'];
        $tot_jam += (int) $h['jam'];
    }

    $ringkas = [
        ['Jumlah transaksi', $tot_n],
        ['Total jam parkir', $tot_jam],
        ['Total pendapatan (Rp)', $tot_rp],
    ];
    foreach ($metode as $m) {
        $ringkas[] = ['Metode: ' . ucfirst((string) $m['metode']) . ' (' . (int) $m['n'] . ' trx) (Rp)', (float) $m['total']];
    }
    foreach ($jenis as $j) {
        $ringkas[] = ['Jenis: ' . ucfirst((string) $j['jenis_kendaraan']) . ' (' . (int) $j['n'] . ' trx) (Rp)', (float) $j['total']];
    }

    return [
        [
            'nama'  => 'Ringkasan',
            'info'  => [[APP_NAME . ' - Rekap Transaksi', ''], ['Periode', date('d-m-Y', strtotime($awal)) . ' s.d. ' . date('d-m-Y', strtotime($akhir))],
                        ['Dibuat', date('d-m-Y H:i')]],
            'kolom' => [['h' => 'Keterangan', 'w' => 44], ['h' => 'Nilai', 'w' => 20, 't' => 'n']],
            'baris' => $ringkas,
        ],
        [
            'nama'  => 'Rekap Harian',
            'kolom' => [['h' => 'Tanggal', 'w' => 14], ['h' => 'Transaksi', 'w' => 12, 't' => 'n'],
                        ['h' => 'Total Jam', 'w' => 12, 't' => 'n'], ['h' => 'Pendapatan (Rp)', 'w' => 18, 't' => 'rp']],
            'baris' => array_map(fn($h) => [date('d-m-Y', strtotime((string) $h['tgl'])), (int) $h['n'], (int) $h['jam'], (float) $h['total']], $harian),
        ],
        [
            'nama'  => 'Rincian Transaksi',
            'kolom' => [['h' => 'Karcis', 'w' => 10], ['h' => 'Plat', 'w' => 14], ['h' => 'Jenis', 'w' => 10], ['h' => 'Area', 'w' => 18],
                        ['h' => 'Masuk', 'w' => 17], ['h' => 'Keluar', 'w' => 17], ['h' => 'Durasi (jam)', 'w' => 12, 't' => 'n'],
                        ['h' => 'Biaya (Rp)', 'w' => 14, 't' => 'rp'], ['h' => 'Metode', 'w' => 10], ['h' => 'Status Bayar', 'w' => 12],
                        ['h' => 'Ref. QRIS', 'w' => 22], ['h' => 'Petugas', 'w' => 20]],
            'baris' => array_map(fn($r) => [
                '#' . $r['id_parkir'], $r['plat_nomor'], $r['jenis_kendaraan'], $r['nama_area'],
                tgl($r['waktu_masuk']), tgl($r['waktu_keluar']), (int) $r['durasi_jam'], (float) $r['biaya_total'],
                $r['metode'], $r['status_bayar'], $r['ref'], $r['petugas'],
            ], $rinci),
        ],
    ];
}
