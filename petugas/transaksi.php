
<?php

/**
 * Transaksi Parkir (Khusus Petugas).
 */

require_once __DIR__ . '/../includes/peta.php';

$user  = wajib_login(['petugas']);
$judul = 'Transaksi Parkir';

$jenis_valid = daftar_jenis_kendaraan();

/**
 * Mencari atau mendaftarkan kendaraan.
 */
function cari_atau_daftar_kendaraan(
    array $in,
    array $jenis_valid,
    int $id_petugas
): array {

    $plat = normalisasi_plat(
        (string) ($in['plat_nomor'] ?? '')
    );

    if (!preg_match('/^[A-Z]{1,2}[0-9]{1,4}[A-Z]{0,3}$/', $plat)) {
        return [0, 'Format plat nomor tidak valid.'];
    }

    $ada = db_ambil_satu(
        'SELECT id_kendaraan, jenis_kendaraan
         FROM tb_kendaraan
         WHERE plat_nomor = ?
         LIMIT 1',
        [$plat]
    );

    if ($ada) {
        return [
            (int) $ada['id_kendaraan'],
            $ada['jenis_kendaraan']
        ];
    }

    $jenis   = (string) ($in['jenis_kendaraan'] ?? '');
    $warna   = trim((string) ($in['warna'] ?? ''));
    $pemilik = trim((string) ($in['pemilik'] ?? ''));

    if (
        !in_array($jenis, $jenis_valid, true) ||
        $warna === '' ||
        $pemilik === '' ||
        mb_strlen($warna) > 20 ||
        mb_strlen($pemilik) > 100
    ) {
        return [
            0,
            'Jenis kendaraan, warna, dan pemilik wajib diisi.'
        ];
    }

    db_eksekusi(
        'INSERT INTO tb_kendaraan
        (plat_nomor, jenis_kendaraan, warna, pemilik, id_user)
        VALUES (?, ?, ?, ?, ?)',
        [$plat, $jenis, $warna, $pemilik, $id_petugas]
    );

    return [db_id_terakhir(), $jenis];
}

/**
 * Proses kendaraan masuk.
 */
function proses_masuk(
    array $in,
    array $jenis_valid,
    int $id_petugas
): array {

    [$id_kendaraan, $info] = cari_atau_daftar_kendaraan(
        $in,
        $jenis_valid,
        $id_petugas
    );

    if ($id_kendaraan === 0) {
        return [0, $info];
    }

    $tarif = db_ambil_satu(
        'SELECT id_tarif
         FROM tb_tarif
         WHERE jenis_kendaraan = ?
         LIMIT 1',
        [$info]
    );

    if (!$tarif) {
        return [0, "Tarif untuk jenis {$info} belum diatur Admin."];
    }

    $id_area = (int) ($in['id_area'] ?? 0);

    db_eksekusi(
        'CALL sp_parkir_masuk(?, ?, ?, ?, @id_parkir, @pesan)',
        [
            $id_kendaraan,
            (int) $tarif['id_tarif'],
            $id_area,
            $id_petugas
        ]
    );

    $hasil = db_ambil_satu(
        'SELECT @id_parkir AS id_parkir, @pesan AS pesan'
    );

    if (!$hasil || $hasil['pesan'] !== 'OK') {
        return [
            0,
            (string) ($hasil['pesan'] ?? 'Gagal memproses kendaraan masuk.')
        ];
    }

    $plat = normalisasi_plat(
        (string) $in['plat_nomor']
    );

    // Tempatkan di slot pilihan petugas dari peta (hanya bila slot itu memang untuk area yang dipilih),
    // atau otomatis di slot kosong pertama.
    $diminta = ((int) ($in['slot_area'] ?? 0) === $id_area) ? (int) ($in['no_slot'] ?? 0) : 0;
    [$slot] = slot_tetapkan((int) $hasil['id_parkir'], $id_area, $diminta);

    catat_log(
        $id_petugas,
        "Kendaraan masuk {$plat} (karcis #{$hasil['id_parkir']})" . ($slot > 0 ? " slot {$slot}" : '')
    );

    return [
        (int) $hasil['id_parkir'],
        'OK'
    ];
}

/**
 * Proses kendaraan keluar.
 */
function proses_keluar(
    int $id_parkir,
    int $id_petugas
): string {

    if ($id_parkir <= 0) {
        return 'ID transaksi tidak valid.';
    }

    db_eksekusi(
        'CALL sp_parkir_keluar(?)',
        [$id_parkir]
    );

    $cek = db_ambil_satu(
        'SELECT status
         FROM tb_transaksi
         WHERE id_parkir = ?',
        [$id_parkir]
    );

    if (!$cek || $cek['status'] !== 'keluar') {
        return 'Transaksi tidak ditemukan atau sudah diproses.';
    }

    catat_log(
        $id_petugas,
        "Kendaraan keluar, karcis #{$id_parkir}"
    );

    return '';
}

// ========================================
// KONTROL AKSI
// ========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    cek_csrf();

    $id_petugas = (int) $user['id_user'];

    if (($_POST['aksi'] ?? '') === 'keluar') {

        $id_parkir = (int) ($_POST['id_parkir'] ?? 0);

        $error = proses_keluar(
            $id_parkir,
            $id_petugas
        );

        if ($error === '') {
            arahkan("bayar.php?id={$id_parkir}");   // lanjut ke pembayaran (tunai / QRIS)
        }

        set_flash('danger', $error);

    } else {

        [$id_parkir, $pesan] = proses_masuk(
            $_POST,
            $jenis_valid,
            $id_petugas
        );

        if ($id_parkir > 0) {
            arahkan("struk.php?id={$id_parkir}");
        }

        set_flash('danger', $pesan);
    }

    arahkan('transaksi.php');
}

// ========================================
// DATA UNTUK TAMPILAN
// ========================================

// Mengambil area parkir
$area = db_ambil_semua(
    'SELECT id_area, nama_area, lantai, kapasitas, terisi
     FROM tb_area_parkir
     ORDER BY id_area
     LIMIT 50'
);

if (!is_array($area)) {
    $area = [];
}

// Pencarian plat nomor
$cari = normalisasi_plat(
    (string) ($_GET['cari'] ?? '')
);

$like = "%{$cari}%";

// Menghitung total transaksi aktif
$data_total = db_ambil_satu(
    "SELECT COUNT(*) AS n
     FROM tb_transaksi t
     JOIN tb_kendaraan k
     ON k.id_kendaraan = t.id_kendaraan
     WHERE t.status = 'masuk'
     AND k.plat_nomor LIKE ?",
    [$like]
);

$total = (int) ($data_total['n'] ?? 0);

// Pagination
$pg = paginasi($total);

// Mengambil kendaraan yang sedang parkir
$aktif = db_ambil_semua(
    "SELECT
        t.id_parkir,
        t.waktu_masuk,
        k.plat_nomor,
        k.jenis_kendaraan,
        a.nama_area,
        a.lantai,
        t.no_slot,
        tr.tarif_per_jam
     FROM tb_transaksi t
     JOIN tb_kendaraan k
        ON k.id_kendaraan = t.id_kendaraan
     JOIN tb_area_parkir a
        ON a.id_area = t.id_area
     JOIN tb_tarif tr
        ON tr.id_tarif = t.id_tarif
     WHERE t.status = 'masuk'
     AND k.plat_nomor LIKE ?
     ORDER BY t.waktu_masuk ASC
     LIMIT ? OFFSET ?",
    [
        $like,
        $pg['limit'],
        $pg['offset']
    ]
);

// Memastikan foreach menerima array
if (!is_array($aktif)) {
    $aktif = [];
}

$sekarang = date('Y-m-d H:i:s');

// Slot yang dipilih dari peta (petugas/peta.php?...), hanya dipakai bila masih kosong dan valid
$pra_area = (int) ($_GET['area'] ?? 0);
$pra_slot = (int) ($_GET['slot'] ?? 0);
$pra_info = null;
if ($pra_area > 0 && $pra_slot > 0) {
    $a_pra = db_ambil_satu('SELECT nama_area, lantai, kapasitas FROM tb_area_parkir WHERE id_area = ?', [$pra_area]);
    if ($a_pra && $pra_slot <= (int) $a_pra['kapasitas'] && !isset(slot_terpakai($pra_area)[$pra_slot])) {
        $pra_info = $a_pra['lantai'] . ' · ' . $a_pra['nama_area'] . ' · Slot ' . str_pad((string) $pra_slot, 2, '0', STR_PAD_LEFT);
    } else {
        $pra_area = $pra_slot = 0;
    }
}

// ========================================
// TAMPILAN
// ========================================

require __DIR__ . '/../includes/header.php';
?>

<p class="sub">
    Lebih mudah memilih slot lewat
    <a href="peta.php">Peta Parkir</a> &mdash; klik slot kosong, lalu isi data kendaraan di sini.
</p>

<div class="dua-kolom">

    <!-- FORM KENDARAAN MASUK -->

    <form method="post" class="kartu">

        <h2>Kendaraan Masuk</h2>

        <?= csrf_input() ?>

        <input type="hidden" name="aksi" value="masuk">
        <input type="hidden" name="slot_area" id="slot-area" value="<?= $pra_info ? $pra_area : 0 ?>">
        <input type="hidden" name="no_slot" id="no-slot" value="<?= $pra_info ? $pra_slot : 0 ?>">

        <?php if ($pra_info): ?>
            <div class="info-slot" id="info-slot">
                <span>Slot dipilih: <?= e($pra_info) ?></span>
                <a href="transaksi.php">batal</a>
            </div>
        <?php endif; ?>

        <label>
            Plat nomor
            <input
                name="plat_nomor"
                maxlength="15"
                required
                placeholder="BP1234AB"
                autofocus
            >
        </label>

        <p class="bantuan">
            Jika plat sudah terdaftar, data kendaraan
            tidak perlu diisi kembali.
        </p>

        <label>
            Jenis kendaraan

            <select name="jenis_kendaraan">
                <?php foreach ($jenis_valid as $j): ?>
                    <option value="<?= e($j) ?>">
                        <?= e(ucfirst($j)) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <label>
            Warna
            <input name="warna" maxlength="20">
        </label>

        <label>
            Pemilik
            <input name="pemilik" maxlength="100">
        </label>

        <label>
            Area parkir

            <select name="id_area" id="pilih-area" required>

                <?php foreach ($area as $a): ?>

                    <?php
                    $sisa = (int) $a['kapasitas']
                          - (int) $a['terisi'];
                    ?>

                    <option
                        value="<?= (int) $a['id_area'] ?>"
                        <?= $sisa <= 0 ? 'disabled' : '' ?>
                        <?= $pra_info && $pra_area === (int) $a['id_area'] ? 'selected' : '' ?>
                    >
                        <?= e($a['lantai']) ?> ·
                        <?= e($a['nama_area']) ?>
                        — sisa <?= max(0, $sisa) ?>
                        <?= $sisa <= 0 ? '(PENUH)' : '' ?>
                    </option>

                <?php endforeach; ?>

            </select>
        </label>

        <button class="tombol tombol-utama">
            Simpan &amp; Cetak Karcis
        </button>

    </form>

    <!-- DAFTAR KENDARAAN AKTIF -->

    <div class="kartu">

        <h2>
            Kendaraan Sedang Parkir (<?= $total ?>)
        </h2>

        <form method="get" class="baris-cari">

            <input
                name="cari"
                placeholder="Cari plat nomor"
                value="<?= e($cari) ?>"
            >

            <button class="tombol">
                Cari
            </button>

        </form>

        <table>

            <thead>
                <tr>
                    <th>Karcis</th>
                    <th>Plat</th>
                    <th>Jenis</th>
                    <th>Area</th>
                    <th>Masuk</th>
                    <th>Estimasi</th>
                    <th>Aksi</th>
                </tr>
            </thead>

            <tbody>

                <?php if (!empty($aktif)): ?>

                    <?php foreach ($aktif as $t): ?>

                        <?php
                        $durasi = hitung_durasi(
                            $t['waktu_masuk'],
                            $sekarang
                        );
                        ?>

                        <tr>

                            <td>
                                #<?= (int) $t['id_parkir'] ?>
                            </td>

                            <td>
                                <strong>
                                    <?= e($t['plat_nomor']) ?>
                                </strong>
                            </td>

                            <td>
                                <?= e(ucfirst($t['jenis_kendaraan'])) ?>
                            </td>

                            <td>
                                <?= e($t['nama_area']) ?>
                                <br>
                                <small class="bantuan">
                                    <?= e($t['lantai']) ?><?= $t['no_slot'] !== null ? ' · slot ' . (int) $t['no_slot'] : '' ?>
                                </small>
                            </td>

                            <td>
                                <?= tgl($t['waktu_masuk']) ?>
                            </td>

                            <td>
                                <?= $durasi ?> jam ·
                                <?= rupiah(
                                    hitung_biaya(
                                        $durasi,
                                        (float) $t['tarif_per_jam']
                                    )
                                ) ?>
                            </td>

                            <td class="aksi">

                                <form
                                    method="post"
                                    data-konfirmasi="Proses keluar kendaraan <?= e($t['plat_nomor']) ?>?"
                                >

                                    <?= csrf_input() ?>

                                    <input
                                        type="hidden"
                                        name="aksi"
                                        value="keluar"
                                    >

                                    <input
                                        type="hidden"
                                        name="id_parkir"
                                        value="<?= (int) $t['id_parkir'] ?>"
                                    >

                                    <button class="tombol kecil tombol-utama">
                                        Keluar
                                    </button>

                                </form>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="7" class="kosong">
                            Tidak ada kendaraan yang sedang parkir.
                        </td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

        <?= tampil_paginasi($pg) ?>

    </div>

</div>

<script>
// Bila petugas mengganti area setelah memilih slot dari peta, pilihan slot dibatalkan (slot milik area lain).
(function () {
    var pilih = document.getElementById('pilih-area');
    if (!pilih) { return; }
    var awal = pilih.value;
    pilih.addEventListener('change', function () {
        if (pilih.value === awal) { return; }
        var a = document.getElementById('slot-area'), n = document.getElementById('no-slot'), i = document.getElementById('info-slot');
        if (a) { a.value = '0'; }
        if (n) { n.value = '0'; }
        if (i) { i.style.display = 'none'; }
    });
})();
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
