<?php
/**
 * Peta Parkir real-time per lantai.
 * Petugas: klik slot kosong untuk memarkirkan kendaraan di slot itu, klik slot terisi untuk melihat detail / proses keluar.
 * Admin  : hanya memantau.
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/peta.php';

$user  = wajib_login(['petugas', 'admin']);
$judul = 'Peta Parkir';
$bisa_aksi = $user['role'] === 'petugas';

if (slot_perlu_rapikan()) {
    slot_rapikan();
}

require __DIR__ . '/../includes/header.php';
?>
<div id="peta"
     data-url="peta_data.php"
     data-transaksi="transaksi.php"
     data-aksi="<?= $bisa_aksi ? '1' : '0' ?>"
     data-csrf="<?= e(csrf_token()) ?>">

    <div class="peta-bar">
        <div class="peta-ringkas" id="peta-ringkas" aria-live="polite"></div>
        <label class="peta-cari">Cari plat di peta
            <input id="peta-cari" type="search" maxlength="15" placeholder="mis. BP1234" autocomplete="off">
        </label>
    </div>

    <div class="peta-legenda" aria-hidden="true">
        <span><i class="slot-contoh slot-kosong"></i> Kosong</span>
        <span><i class="slot-contoh slot-motor"></i> Motor</span>
        <span><i class="slot-contoh slot-mobil"></i> Mobil</span>
        <span><i class="slot-contoh slot-lainnya"></i> Lainnya</span>
        <small id="peta-status" class="peta-status">Memuat peta...</small>
    </div>

    <div class="peta-tab" id="peta-tab" role="tablist" aria-label="Pilih lantai"></div>

    <div class="peta-tata">
        <div id="peta-lantai" class="peta-lantai"></div>
        <aside class="kartu peta-panel" id="peta-panel" aria-live="polite">
            <h2>Detail slot</h2>
            <p class="bantuan">Klik sebuah slot pada peta.</p>
        </aside>
    </div>
</div>

<script>
(function () {
    var akar     = document.getElementById('peta');
    var bisaAksi = akar.dataset.aksi === '1';
    var csrf     = akar.dataset.csrf;
    var urlData  = akar.dataset.url;
    var urlTrx   = akar.dataset.transaksi;
    var JEDA     = 5000;

    var data = null, lantaiAktif = null, terpilih = null, kataCari = '', timer = null, berhenti = false;

    var elRingkas = document.getElementById('peta-ringkas');
    var elTab     = document.getElementById('peta-tab');
    var elLantai  = document.getElementById('peta-lantai');
    var elPanel   = document.getElementById('peta-panel');
    var elStatus  = document.getElementById('peta-status');
    var elCari    = document.getElementById('peta-cari');

    try { lantaiAktif = sessionStorage.getItem('peta_lantai'); } catch (e) { lantaiAktif = null; }

    /* Semua teks dari server disisipkan lewat textContent (tidak ada innerHTML) => aman dari XSS. */
    function el(tag, kelas, teks) {
        var n = document.createElement(tag);
        if (kelas) { n.className = kelas; }
        if (teks !== undefined && teks !== null) { n.textContent = teks; }
        return n;
    }
    function kosongkan(n) { while (n.firstChild) { n.removeChild(n.firstChild); } }
    function pad2(n) { return n < 10 ? '0' + n : String(n); }
    function kelasJenis(j) { return j === 'motor' ? 'slot-motor' : (j === 'mobil' ? 'slot-mobil' : 'slot-lainnya'); }
    function cocokPlat(plat) { return kataCari !== '' && plat.indexOf(kataCari) !== -1; }

    function cariLantai(nama) {
        for (var i = 0; i < data.lantai.length; i++) { if (data.lantai[i].nama === nama) { return data.lantai[i]; } }
        return null;
    }
    function cariArea(id) {
        for (var i = 0; i < data.lantai.length; i++) {
            for (var j = 0; j < data.lantai[i].areas.length; j++) {
                if (data.lantai[i].areas[j].id === id) { return { lantai: data.lantai[i], area: data.lantai[i].areas[j] }; }
            }
        }
        return null;
    }
    function slotTerisi(area, no) {
        for (var i = 0; i < area.slot.length; i++) { if (area.slot[i].no === no) { return area.slot[i]; } }
        return null;
    }
    function jumlahCocok(lantai) {
        var n = 0;
        if (kataCari === '') { return 0; }
        lantai.areas.forEach(function (a) { a.slot.forEach(function (s) { if (cocokPlat(s.plat)) { n++; } }); });
        return n;
    }

    function gambarRingkas() {
        var kap = 0, isi = 0;
        data.lantai.forEach(function (l) { kap += l.kapasitas; isi += l.terisi; });
        kosongkan(elRingkas);
        [['Terisi', isi], ['Kosong', Math.max(0, kap - isi)], ['Total slot', kap]].forEach(function (x) {
            var k = el('div', 'peta-chip');
            k.appendChild(el('span', null, x[0]));
            k.appendChild(el('strong', null, String(x[1])));
            elRingkas.appendChild(k);
        });
    }

    function gambarTab() {
        kosongkan(elTab);
        data.lantai.forEach(function (l) {
            var b = el('button', 'peta-tab-btn' + (l.nama === lantaiAktif ? ' aktif' : ''));
            b.type = 'button';
            b.setAttribute('role', 'tab');
            b.setAttribute('aria-selected', l.nama === lantaiAktif ? 'true' : 'false');
            b.appendChild(el('span', null, l.nama));
            b.appendChild(el('small', null, l.terisi + '/' + l.kapasitas));
            var c = jumlahCocok(l);
            if (c > 0) { b.appendChild(el('em', 'peta-titik', String(c))); }
            b.addEventListener('click', function () { pilihLantai(l.nama); });
            elTab.appendChild(b);
        });
    }

    function pilihLantai(nama) {
        lantaiAktif = nama;
        try { sessionStorage.setItem('peta_lantai', nama); } catch (e) { /* abaikan */ }
        gambarTab();
        gambarLantai();
    }

    function gambarLantai() {
        kosongkan(elLantai);
        var l = cariLantai(lantaiAktif);
        if (!l) { return; }
        l.areas.forEach(function (a) {
            var kartu = el('section', 'kartu peta-area');
            var kepala = el('div', 'peta-area-kepala');
            kepala.appendChild(el('h2', null, a.nama));
            kepala.appendChild(el('span', 'peta-sisa' + (a.terisi >= a.kapasitas ? ' penuh' : ''),
                a.terisi >= a.kapasitas ? 'PENUH' : 'Sisa ' + (a.kapasitas - a.terisi) + ' / ' + a.kapasitas));
            kartu.appendChild(kepala);

            var grid = el('div', 'peta-grid');
            var tampil = Math.min(a.kapasitas, data.maks_slot);
            for (var no = 1; no <= tampil; no++) {
                grid.appendChild(gambarSlot(a, no));
            }
            kartu.appendChild(grid);
            if (a.kapasitas > tampil) {
                kartu.appendChild(el('p', 'bantuan', (a.kapasitas - tampil) + ' slot lain tidak digambar (batas tampilan ' + data.maks_slot + ').'));
            }
            elLantai.appendChild(kartu);
        });
    }

    function gambarSlot(a, no) {
        var s = slotTerisi(a, no);
        var b = el('button', 'slot ' + (s ? kelasJenis(s.jenis) : 'slot-kosong'));
        b.type = 'button';
        b.appendChild(el('span', 'slot-no', pad2(no)));
        if (s) { b.appendChild(el('span', 'slot-plat', s.plat)); }
        if (s && cocokPlat(s.plat)) { b.className += ' slot-cocok'; }
        if (terpilih && terpilih.area === a.id && terpilih.no === no) { b.className += ' slot-pilih'; }
        b.title = s ? ('Slot ' + no + ' - ' + s.plat + ' (' + s.durasi + ' jam)') : ('Slot ' + no + ' - kosong');
        b.setAttribute('aria-label', s ? ('Slot ' + no + ', terisi ' + s.plat) : ('Slot ' + no + ', kosong'));
        b.addEventListener('click', function () {
            terpilih = { area: a.id, no: no };
            gambarLantai();
            gambarPanel();
        });
        return b;
    }

    function baris(dl, label, nilai) {
        dl.appendChild(el('dt', null, label));
        dl.appendChild(el('dd', null, nilai));
    }

    function gambarPanel() {
        kosongkan(elPanel);
        elPanel.appendChild(el('h2', null, 'Detail slot'));
        if (!terpilih) {
            elPanel.appendChild(el('p', 'bantuan', 'Klik sebuah slot pada peta.'));
            return;
        }
        var ketemu = cariArea(terpilih.area);
        if (!ketemu) { terpilih = null; gambarPanel(); return; }
        var area = ketemu.area, no = terpilih.no, s = slotTerisi(area, no);

        elPanel.appendChild(el('p', 'peta-lokasi', ketemu.lantai.nama + ' · ' + area.nama + ' · Slot ' + pad2(no)));

        if (!s) {
            elPanel.appendChild(el('p', null, 'Slot ini kosong.'));
            if (bisaAksi) {
                var a = el('a', 'tombol tombol-utama penuh', 'Parkirkan kendaraan di sini');
                a.href = urlTrx + '?area=' + encodeURIComponent(area.id) + '&slot=' + encodeURIComponent(no);
                elPanel.appendChild(a);
            }
            return;
        }

        elPanel.appendChild(el('p', 'peta-plat', s.plat));
        var dl = el('dl', 'peta-detail');
        baris(dl, 'Jenis', s.jenis.charAt(0).toUpperCase() + s.jenis.slice(1) + ' / ' + s.warna);
        baris(dl, 'Pemilik', s.pemilik);
        baris(dl, 'Masuk', s.masuk);
        baris(dl, 'Durasi', s.durasi + ' jam');
        baris(dl, 'Estimasi biaya', s.biaya);
        baris(dl, 'No. karcis', '#' + s.id);
        elPanel.appendChild(dl);

        if (bisaAksi) {
            var f = el('form', 'peta-form-keluar');
            f.method = 'post';
            f.action = urlTrx;
            [['csrf', csrf], ['aksi', 'keluar'], ['id_parkir', String(s.id)]].forEach(function (p) {
                var i = document.createElement('input');
                i.type = 'hidden'; i.name = p[0]; i.value = p[1];
                f.appendChild(i);
            });
            var tb = el('button', 'tombol tombol-utama penuh', 'Proses keluar & bayar');
            tb.type = 'submit';
            f.appendChild(tb);
            f.addEventListener('submit', function (ev) {
                if (!confirm('Proses keluar kendaraan ' + s.plat + '?')) { ev.preventDefault(); }
            });
            elPanel.appendChild(f);
        }
    }

    function render() {
        if (!data || !data.lantai) { return; }
        if (!data.lantai.length) {
            kosongkan(elTab); kosongkan(elLantai); kosongkan(elRingkas);
            elLantai.appendChild(el('div', 'kartu', 'Belum ada area parkir. Admin dapat menambahkannya di menu Area Parkir.'));
            return;
        }
        if (!cariLantai(lantaiAktif)) { lantaiAktif = data.lantai[0].nama; }
        gambarRingkas();
        gambarTab();
        gambarLantai();
        gambarPanel();
    }

    function setStatus(teks, galat) {
        elStatus.textContent = teks;
        elStatus.className = 'peta-status' + (galat ? ' galat' : '');
    }

    function muat() {
        if (berhenti) { return; }
        fetch(urlData, { credentials: 'same-origin', cache: 'no-store', headers: { 'Accept': 'application/json' } })
            .then(function (r) {
                if (r.status === 401) { throw new Error('sesi'); }
                var tipe = r.headers.get('Content-Type') || '';
                if (!r.ok || tipe.indexOf('application/json') === -1) { throw new Error('galat'); }
                return r.json();
            })
            .then(function (d) {
                data = d;
                render();
                setStatus('Real-time · diperbarui ' + d.waktu, false);
            })
            .catch(function (err) {
                if (err && err.message === 'sesi') {
                    berhenti = true;
                    clearInterval(timer);
                    setStatus('Sesi berakhir. Muat ulang halaman dan login kembali.', true);
                } else {
                    setStatus('Koneksi terputus, mencoba lagi...', true);
                }
            });
    }

    elCari.addEventListener('input', function () {
        kataCari = elCari.value.toUpperCase().replace(/\s+/g, '');
        if (!data) { return; }
        if (kataCari !== '') {
            var sini = cariLantai(lantaiAktif);
            if (sini && jumlahCocok(sini) === 0) {
                for (var i = 0; i < data.lantai.length; i++) {
                    if (jumlahCocok(data.lantai[i]) > 0) { lantaiAktif = data.lantai[i].nama; break; }
                }
            }
        }
        gambarTab();
        gambarLantai();
    });

    // Polling berhenti saat tab disembunyikan dan lanjut (langsung muat) saat kembali terlihat
    document.addEventListener('visibilitychange', function () {
        if (berhenti) { return; }
        if (document.hidden) { clearInterval(timer); timer = null; }
        else { muat(); timer = setInterval(muat, JEDA); }
    });

    muat();
    timer = setInterval(muat, JEDA);
})();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
