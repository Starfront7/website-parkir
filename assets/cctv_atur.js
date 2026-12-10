/* Pembuat URL + konfigurasi gateway untuk kamera asli (RTSP -> go2rtc / MediaMTX).
 * Semuanya diproses di browser; alamat RTSP & password tidak dikirim ke server dan tidak disimpan. */
(function () {
    'use strict';
    function $(id) { return document.getElementById(id); }

    var CONTOH_RTSP = {
        hikvision: 'rtsp://USER:PASSWORD@192.168.1.64:554/Streaming/Channels/101',
        dahua:     'rtsp://USER:PASSWORD@192.168.1.108:554/cam/realmonitor?channel=1&subtype=0',
        tapo:      'rtsp://USER:PASSWORD@192.168.1.50:554/stream1',
        reolink:   'rtsp://USER:PASSWORD@192.168.1.60:554/h264Preview_01_main'
    };

    /* Asal (scheme://host:port) gateway. Tanpa port & tanpa https -> pakai port bawaan gateway. */
    function asalGateway(alamat, jenis, format) {
        var a = (alamat || '').trim();
        if (!a) return null;
        var adaSkema = /^https?:\/\//i.test(a), u;
        try { u = new URL(adaSkema ? a : 'http://' + a); } catch (e) { return null; }
        if (!u.hostname) return null;
        if (!u.port && !(adaSkema && u.protocol === 'https:')) {
            u.port = jenis === 'go2rtc' ? '1984' : (format === 'hls' ? '8888' : '8889');
        }
        return u.origin;
    }

    function buat(jenis, alamat, nama, format) {
        if (!/^[A-Za-z0-9_-]{1,30}$/.test(nama)) return { galat: 'Nama stream hanya boleh huruf, angka, _ dan - (maks 30 karakter).' };
        var b = asalGateway(alamat, jenis, format);
        if (!b) return { galat: 'Alamat gateway belum benar. Contoh: 192.168.1.10 atau https://cctv.tokoku.com' };
        if (jenis === 'go2rtc') {
            if (format === 'mjpeg') return { url: b + '/api/stream.mjpeg?src=' + nama, mode: 'img', modeNama: 'Gambar / MJPEG' };
            if (format === 'hls')   return { url: b + '/api/stream.m3u8?src=' + nama,  mode: 'hls', modeNama: 'Video HLS (.m3u8)' };
            return { url: b + '/stream.html?src=' + nama, mode: 'iframe', modeNama: 'Embed / iframe' };
        }
        if (format === 'hls') return { url: b + '/' + nama + '/index.m3u8', mode: 'hls', modeNama: 'Video HLS (.m3u8)' };
        return { url: b + '/' + nama, mode: 'iframe', modeNama: 'Embed / iframe' };
    }

    function konfigurasi(jenis, nama, rtsp, format) {
        var sumber = rtsp || 'rtsp://USER:PASSWORD@IP-KAMERA:554/...';
        if (jenis === 'go2rtc') {
            var t = 'streams:\n  ' + nama + ': ' + sumber + '\n';
            if (format !== 'iframe') t += '\napi:\n  origin: "*"   # perlu agar HLS/MJPEG boleh dimuat dari halaman aplikasi\n';
            return { berkas: 'go2rtc.yaml', teks: t };
        }
        var m = '';
        if (format === 'hls') m += "hlsAllowOrigins: ['*']   # versi lama MediaMTX menamainya hlsAllowOrigin\n\n";
        m += 'paths:\n  ' + nama + ':\n    source: ' + sumber + '\n    sourceOnDemand: yes\n';
        return { berkas: 'mediamtx.yml', teks: m };
    }

    function salin(teks, pesan, elKolom) {
        function ok() { pesan.textContent = 'Tersalin.'; }
        function cadangan() {
            try {
                var ta = document.createElement('textarea'); ta.value = teks; ta.style.position = 'fixed'; ta.style.opacity = '0';
                document.body.appendChild(ta); ta.select(); document.execCommand('copy'); document.body.removeChild(ta); ok();
            } catch (e) { pesan.textContent = 'Tidak bisa menyalin otomatis. Blok teksnya lalu salin manual (Ctrl+C).'; if (elKolom && elKolom.select) elKolom.select(); }
        }
        if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(teks).then(ok, cadangan); else cadangan();
    }

    function init() {
        var jenis = $('gw-jenis'); if (!jenis) return;
        var alamat = $('gw-alamat'), nama = $('gw-nama'), format = $('gw-format'), merek = $('gw-merek'), rtsp = $('gw-rtsp');
        var url = $('gw-url'), info = $('gw-info'), konf = $('gw-konf'), berkas = $('gw-nama-berkas'), pesan = $('gw-pesan');
        var terakhir = null;

        function hitung() {
            // MediaMTX tidak punya keluaran MJPEG: nonaktifkan pilihannya
            var mjpeg = format.querySelector('option[value="mjpeg"]');
            if (mjpeg) { mjpeg.disabled = jenis.value === 'mediamtx'; if (mjpeg.disabled && format.value === 'mjpeg') format.value = 'iframe'; }
            var h = buat(jenis.value, alamat.value, nama.value.trim(), format.value);
            terakhir = h.galat ? null : h;
            url.value = h.galat ? '' : h.url;
            info.textContent = h.galat ? h.galat : 'Pilih mode "' + h.modeNama + '" (otomatis terisi bila memakai tombol Isi ke Kamera).' +
                (h.mode === 'hls' ? ' Di Chrome/Firefox/Edge butuh file assets/hls.min.js.' : '');
            var k = konfigurasi(jenis.value, nama.value.trim() || 'kamera1', rtsp.value.trim(), format.value);
            konf.textContent = k.teks;
            berkas.textContent = '(simpan sebagai ' + k.berkas + ' di folder yang sama dengan programnya)';
        }

        [jenis, alamat, nama, format, rtsp].forEach(function (e) { e.addEventListener('input', hitung); e.addEventListener('change', hitung); });
        merek.addEventListener('change', function () { if (CONTOH_RTSP[merek.value]) { rtsp.value = CONTOH_RTSP[merek.value]; hitung(); } });

        Array.prototype.forEach.call(document.querySelectorAll('[data-isi]'), function (tb) {
            tb.addEventListener('click', function () {
                if (!terakhir) { pesan.textContent = 'Lengkapi dulu alamat gateway dan nama stream.'; return; }
                var n = tb.getAttribute('data-isi'), u = $('url_' + n), m = $('mode_' + n);
                if (!u || !m) return;
                u.value = terakhir.url; m.value = terakhir.mode;
                pesan.textContent = 'Sudah diisi ke Kamera ' + n + '. Klik tombol Simpan di bagian Kamera (di atas) agar berlaku.';
                u.scrollIntoView({ behavior: 'smooth', block: 'center' });
            });
        });
        $('gw-salin').addEventListener('click', function () { if (url.value) salin(url.value, pesan, url); else pesan.textContent = 'URL belum terbentuk.'; });
        $('gw-salin-konf').addEventListener('click', function () { salin(konf.textContent, pesan, null); });
        hitung();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
