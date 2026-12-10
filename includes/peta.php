<?php
/**
 * Peta parkir: pengelolaan slot per area/lantai.
 *
 * Konsep:
 *  - Lantai  = kolom tb_area_parkir.lantai (teks bebas, contoh "Lantai 1", "Basement").
 *  - Zona    = satu baris tb_area_parkir (nama_area + kapasitas).
 *  - Slot    = nomor 1..kapasitas di dalam sebuah area. Slot yang terisi dicatat di
 *              tb_transaksi.no_slot pada transaksi berstatus 'masuk'. Slot kosong = tidak ada transaksi aktif.
 *              Jadi slot otomatis bebas lagi saat kendaraan keluar, tanpa tabel tambahan.
 */
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

/** Jumlah slot maksimum yang digambar per area di peta (melindungi browser bila kapasitas sangat besar). */
const PETA_MAKS_SLOT = 500;

/**
 * Slot yang sedang terpakai di satu area: [no_slot => id_parkir].
 * $kecuali_parkir dipakai agar transaksi itu sendiri tidak dihitung saat menetapkan slotnya.
 */
function slot_terpakai(int $id_area, int $kecuali_parkir = 0): array
{
    $baris = db_ambil_semua(
        "SELECT id_parkir, no_slot FROM tb_transaksi
          WHERE id_area = ? AND status = 'masuk' AND no_slot IS NOT NULL AND id_parkir <> ?",
        [$id_area, $kecuali_parkir]
    );
    $hasil = [];
    foreach ($baris as $b) {
        $hasil[(int) $b['no_slot']] = (int) $b['id_parkir'];
    }
    return $hasil;
}

/** Nomor slot kosong pertama (1..$kapasitas) atau 0 bila penuh. */
function slot_kosong_pertama(int $kapasitas, array $terpakai): int
{
    for ($n = 1; $n <= $kapasitas; $n++) {
        if (!isset($terpakai[$n])) {
            return $n;
        }
    }
    return 0;
}

/** Kunci per area agar dua petugas tidak mengambil slot yang sama pada saat bersamaan. */
function slot_kunci_ambil(int $id_area): bool
{
    $r = db_ambil_satu('SELECT GET_LOCK(?, 3) AS k', ['parkir_slot_' . $id_area]);
    return (int) ($r['k'] ?? 0) === 1;
}

function slot_kunci_lepas(int $id_area): void
{
    db_ambil_satu('SELECT RELEASE_LOCK(?) AS r', ['parkir_slot_' . $id_area]);
}

/**
 * Menetapkan slot untuk transaksi masuk yang baru dibuat.
 * $diminta = slot pilihan petugas dari peta (0 = otomatis, ambil slot kosong pertama).
 * Mengembalikan [slot_terpakai, diganti]; diganti = true bila slot pilihan ternyata sudah terisi/tidak valid.
 */
function slot_tetapkan(int $id_parkir, int $id_area, int $diminta = 0): array
{
    $dapat_kunci = slot_kunci_ambil($id_area);
    try {
        $area = db_ambil_satu('SELECT kapasitas FROM tb_area_parkir WHERE id_area = ?', [$id_area]);
        if (!$area) {
            return [0, false];
        }
        $kapasitas = (int) $area['kapasitas'];
        $terpakai  = slot_terpakai($id_area, $id_parkir);

        $diganti = false;
        if ($diminta >= 1 && $diminta <= $kapasitas && !isset($terpakai[$diminta])) {
            $slot = $diminta;
        } else {
            $slot    = slot_kosong_pertama($kapasitas, $terpakai);
            $diganti = $diminta > 0;
        }
        if ($slot > 0) {
            db_eksekusi(
                "UPDATE tb_transaksi SET no_slot = ? WHERE id_parkir = ? AND status = 'masuk'",
                [$slot, $id_parkir]
            );
        }
        return [$slot, $diganti];
    } finally {
        if ($dapat_kunci) {
            slot_kunci_lepas($id_area);
        }
    }
}

/** Cepat: adakah kendaraan aktif tanpa slot / dengan slot di luar kapasitas (data lama atau kapasitas diperkecil)? */
function slot_perlu_rapikan(): bool
{
    $r = db_ambil_satu(
        "SELECT COUNT(*) n FROM tb_transaksi t
           JOIN tb_area_parkir a ON a.id_area = t.id_area
          WHERE t.status = 'masuk' AND (t.no_slot IS NULL OR t.no_slot < 1 OR t.no_slot > a.kapasitas)"
    );
    return (int) ($r['n'] ?? 0) > 0;
}

/**
 * Merapikan penempatan: kendaraan aktif yang belum punya slot (data sebelum fitur peta)
 * atau slotnya di luar kapasitas / bentrok diberi slot kosong terdekat. Aman dipanggil berulang.
 */
function slot_rapikan(): void
{
    foreach (db_ambil_semua('SELECT id_area, kapasitas FROM tb_area_parkir') as $a) {
        $id_area   = (int) $a['id_area'];
        $kapasitas = (int) $a['kapasitas'];
        $dapat_kunci = slot_kunci_ambil($id_area);
        try {
            $aktif = db_ambil_semua(
                "SELECT id_parkir, no_slot FROM tb_transaksi
                  WHERE id_area = ? AND status = 'masuk' ORDER BY waktu_masuk, id_parkir",
                [$id_area]
            );
            $dipakai = [];
            $perlu   = [];
            foreach ($aktif as $t) {
                $n = (int) ($t['no_slot'] ?? 0);
                if ($n >= 1 && $n <= $kapasitas && !isset($dipakai[$n])) {
                    $dipakai[$n] = (int) $t['id_parkir'];
                } else {
                    $perlu[] = (int) $t['id_parkir'];
                }
            }
            foreach ($perlu as $id_parkir) {
                $n = slot_kosong_pertama($kapasitas, $dipakai);
                if ($n === 0) {
                    break;   // data tidak konsisten (aktif > kapasitas): biarkan, jangan menimpa slot lain
                }
                $dipakai[$n] = $id_parkir;
                db_eksekusi('UPDATE tb_transaksi SET no_slot = ? WHERE id_parkir = ?', [$n, $id_parkir]);
            }
        } finally {
            if ($dapat_kunci) {
                slot_kunci_lepas($id_area);
            }
        }
    }
}

/**
 * Data lengkap peta untuk JSON: lantai -> area -> slot terisi.
 * Slot kosong tidak dikirim; browser menggambar 1..kapasitas lalu menandai yang terisi.
 */
function peta_data(): array
{
    if (slot_perlu_rapikan()) {
        slot_rapikan();
    }

    $area = db_ambil_semua('SELECT id_area, nama_area, lantai, kapasitas FROM tb_area_parkir ORDER BY id_area');
    $aktif = db_ambil_semua(
        "SELECT t.id_parkir, t.id_area, t.no_slot, t.waktu_masuk,
                k.plat_nomor, k.jenis_kendaraan, k.warna, k.pemilik, tr.tarif_per_jam
           FROM tb_transaksi t
           JOIN tb_kendaraan k ON k.id_kendaraan = t.id_kendaraan
           JOIN tb_tarif tr    ON tr.id_tarif    = t.id_tarif
          WHERE t.status = 'masuk' AND t.no_slot IS NOT NULL
          ORDER BY t.no_slot"
    );

    $sekarang = date('Y-m-d H:i:s');
    $per_area = [];
    foreach ($aktif as $t) {
        $durasi = hitung_durasi($t['waktu_masuk'], $sekarang);
        $per_area[(int) $t['id_area']][] = [
            'no'     => (int) $t['no_slot'],
            'id'     => (int) $t['id_parkir'],
            'plat'   => $t['plat_nomor'],
            'jenis'  => $t['jenis_kendaraan'],
            'warna'  => $t['warna'],
            'pemilik' => $t['pemilik'],
            'masuk'  => tgl($t['waktu_masuk']),
            'durasi' => $durasi,
            'biaya'  => rupiah(hitung_biaya($durasi, (float) $t['tarif_per_jam'])),
        ];
    }

    $lantai = [];
    foreach ($area as $a) {
        $nama_lantai = trim((string) $a['lantai']) !== '' ? (string) $a['lantai'] : 'Lantai 1';
        $slot        = $per_area[(int) $a['id_area']] ?? [];
        $lantai[$nama_lantai]['nama']      = $nama_lantai;
        $lantai[$nama_lantai]['areas'][]   = [
            'id'        => (int) $a['id_area'],
            'nama'      => $a['nama_area'],
            'kapasitas' => (int) $a['kapasitas'],
            'terisi'    => count($slot),
            'slot'      => $slot,
        ];
    }
    $lantai = array_values($lantai);
    usort($lantai, static fn(array $x, array $y): int => strnatcasecmp($x['nama'], $y['nama']));
    foreach ($lantai as &$l) {
        $l['kapasitas'] = array_sum(array_column($l['areas'], 'kapasitas'));
        $l['terisi']    = array_sum(array_column($l['areas'], 'terisi'));
    }
    unset($l);

    return ['waktu' => date('H:i:s'), 'maks_slot' => PETA_MAKS_SLOT, 'lantai' => $lantai];
}
