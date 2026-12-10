<?php
/**
 * Pembayaran parkir (Petugas): Tunai atau QRIS.
 * - Nominal SELALU dari database (biaya_total), tidak pernah dari input pengguna.
 * - QRIS: QR dinamis dibuat dari QRIS statis merchant. Dana dipastikan masuk oleh petugas
 *   (notifikasi bank/e-wallet), lalu isi nomor referensi dan konfirmasi.
 * - Update bersifat atomik (WHERE status_bayar = 'belum'), jadi tidak bisa dibayar dua kali.
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/qris.php';
require_once __DIR__ . '/../includes/qrcode.php';

$user  = wajib_login(['petugas']);
$judul = 'Pembayaran Parkir';

function ambil_tagihan(int $id): ?array
{
    return db_ambil_satu(
        'SELECT t.id_parkir, t.status, t.status_bayar, t.biaya_total, t.durasi_jam, t.waktu_masuk, t.waktu_keluar,
                k.plat_nomor, k.jenis_kendaraan
           FROM tb_transaksi t JOIN tb_kendaraan k ON k.id_kendaraan = t.id_kendaraan
          WHERE t.id_parkir = ? LIMIT 1',
        [$id]
    );
}

$id = (int) ($_POST['id_parkir'] ?? $_GET['id'] ?? 0);
$t  = $id > 0 ? ambil_tagihan($id) : null;
if (!$t || $t['status'] !== 'keluar') {
    set_flash('danger', 'Transaksi tidak ditemukan atau kendaraan belum diproses keluar.');
    arahkan('transaksi.php');
}
if ($t['status_bayar'] === 'lunas') {
    arahkan('struk.php?id=' . $id);
}
$total = (int) $t['biaya_total'];

/** Tandai lunas secara atomik. Mengembalikan true bila berhasil. */
function tandai_lunas(int $id, string $metode, ?int $diterima, ?string $ref, int $id_kasir): bool
{
    return db_eksekusi(
        "UPDATE tb_transaksi
            SET metode_bayar = ?, status_bayar = 'lunas', waktu_bayar = NOW(),
                uang_diterima = ?, ref_bayar = ?, id_kasir = ?
          WHERE id_parkir = ? AND status = 'keluar' AND status_bayar = 'belum'",
        [$metode, $diterima, $ref, $id_kasir, $id]
    ) === 1;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cek_csrf();
    $aksi  = (string) ($_POST['aksi'] ?? '');
    $error = '';
    $uid   = (int) $user['id_user'];

    if ($aksi === 'tunai') {
        $uang = trim((string) ($_POST['uang'] ?? ''));
        if (!preg_match('/^\d{1,9}$/', $uang)) {
            $error = 'Jumlah uang diterima harus berupa angka.';
        } elseif ((int) $uang < $total) {
            $error = 'Uang yang diterima kurang dari total tagihan.';
        } elseif (!tandai_lunas($id, 'tunai', (int) $uang, null, $uid)) {
            $error = 'Transaksi ini sudah dibayar.';
        } else {
            catat_log($uid, "Pembayaran tunai karcis #{$id}");
        }
    } elseif ($aksi === 'qris') {
        $ref = strtoupper(trim((string) ($_POST['ref'] ?? '')));
        if (!qris_siap()) {
            $error = 'QRIS belum dikonfigurasi oleh Admin.';
        } elseif (!preg_match('/^[A-Z0-9-]{6,40}$/', $ref)) {
            $error = 'Nomor referensi 6-40 karakter (huruf, angka, strip) dari bukti pembayaran.';
        } else {
            try {
                if (!tandai_lunas($id, 'qris', null, $ref, $uid)) {
                    $error = 'Transaksi ini sudah dibayar.';
                } else {
                    catat_log($uid, "Pembayaran QRIS karcis #{$id}");
                }
            } catch (mysqli_sql_exception $e) {
                if ($e->getCode() === 1062) {
                    $error = 'Nomor referensi tersebut sudah dipakai pada transaksi lain.';
                } else {
                    throw $e;
                }
            }
        }
    } else {
        $error = 'Aksi tidak dikenal.';
    }

    if ($error === '') {
        $_SESSION['bayar_notif'] = ['id' => $id, 'metode' => $aksi, 'jumlah' => $total, 'plat' => (string) $t['plat_nomor']];
        set_flash('success', 'Pembayaran berhasil dicatat.');
        arahkan('struk.php?id=' . $id);
    }
    set_flash('danger', $error);
    arahkan('bayar.php?id=' . $id);
}

// ---- Data tampilan QRIS
$qris_svg = '';
$qris_err = '';
$qris_merchant = '';
if (!qris_siap()) {
    $qris_err = 'QRIS belum diaktifkan. Admin perlu mengisi QRIS_STATIC_PAYLOAD di config/koneksi.php.';
} elseif ($total < 1) {
    $qris_err = 'Nominal tagihan tidak valid untuk QRIS.';
} else {
    try {
        $qris_svg      = QrKode::svg(qris_dinamis((string) QRIS_STATIC_PAYLOAD, $total), 5, 'QRIS pembayaran parkir');
        $qris_merchant = qris_nama_merchant((string) QRIS_STATIC_PAYLOAD);
    } catch (Throwable $e) {
        error_log('QRIS: ' . $e->getMessage());
        $qris_err = 'QRIS tidak dapat dibuat. Hubungi Admin.';
    }
}

require __DIR__ . '/../includes/header.php';
?>
<div class="grid-statistik">
    <div class="statistik"><span>Plat</span><strong><?= e($t['plat_nomor']) ?></strong></div>
    <div class="statistik"><span>Durasi</span><strong><?= (int) $t['durasi_jam'] ?> jam</strong></div>
    <div class="statistik"><span>Total tagihan</span><strong><?= rupiah($total) ?></strong></div>
</div>

<div class="dua-kolom">
    <form method="post" class="kartu" autocomplete="off">
        <h2>Bayar Tunai</h2>
        <?= csrf_input() ?>
        <input type="hidden" name="id_parkir" value="<?= (int) $id ?>">
        <input type="hidden" name="aksi" value="tunai">
        <label>Uang diterima (Rp)
            <input type="number" name="uang" id="uang" min="<?= $total ?>" max="999999999" step="1" required inputmode="numeric" value="<?= $total ?>">
        </label>
        <p class="bantuan">Kembalian: <strong id="kembali"><?= rupiah(0) ?></strong></p>
        <button class="tombol tombol-utama">Terima Tunai &amp; Cetak Struk</button>
    </form>

    <div class="kartu">
        <h2>Bayar QRIS</h2>
        <?php if ($qris_err !== ''): ?>
            <div class="alert alert-warning"><?= e($qris_err) ?></div>
        <?php else: ?>
            <div class="tengah"><?= $qris_svg /* SVG dibuat server dari angka/path saja */ ?></div>
            <p class="bantuan tengah">
                <?= $qris_merchant !== '' ? e($qris_merchant) . ' · ' : '' ?>Scan lalu bayar <strong><?= rupiah($total) ?></strong>.
                Pastikan dana sudah masuk, lalu isi nomor referensi dari bukti pembayaran pelanggan.
            </p>
            <form method="post" autocomplete="off">
                <?= csrf_input() ?>
                <input type="hidden" name="id_parkir" value="<?= (int) $id ?>">
                <input type="hidden" name="aksi" value="qris">
                <label>Nomor referensi / ID transaksi
                    <input name="ref" required minlength="6" maxlength="40" pattern="[A-Za-z0-9-]{6,40}" placeholder="mis. 202611101234567">
                </label>
                <button class="tombol tombol-utama">Konfirmasi Lunas (QRIS)</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<script>
(function () {
    var total = <?= $total ?>;
    var inp = document.getElementById('uang'), out = document.getElementById('kembali');
    if (!inp || !out) return;
    function hitung() {
        var k = (parseInt(inp.value, 10) || 0) - total;
        out.textContent = 'Rp ' + (k > 0 ? k : 0).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    }
    inp.addEventListener('input', hitung); hitung();
})();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
