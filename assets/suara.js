/* Pemutar suara halaman CCTV + pemilih speaker (keluaran audio).
 *  - window.ParkirSpeaker: mengarahkan <audio>, <video>, dan AudioContext ke speaker pilihan (Chrome/Edge: setSinkId).
 *  - .suara-pemutar[data-daftar]: pemutar lagu (putar/jeda, pilih lagu, volume, mode ulang, pilih speaker, tes suara).
 * Pengaturan (lagu, volume, mode, speaker) diingat di browser yang dipakai (localStorage). */
(function () {
    'use strict';
    var KUNCI_SPEAKER = 'parkir_speaker';
    var KUNCI_PEMUTAR = 'parkir_pemutar';

    function baca(kunci) { try { return JSON.parse(localStorage.getItem(kunci) || 'null'); } catch (e) { return null; } }
    function tulis(kunci, nilai) {
        try { if (nilai === null) localStorage.removeItem(kunci); else localStorage.setItem(kunci, JSON.stringify(nilai)); } catch (e) { /* diabaikan */ }
    }

    /* ---------- Speaker ---------- */
    var Speaker = (function () {
        var tersimpan = baca(KUNCI_SPEAKER);                 // {id, label} atau null
        var daftarObj = [];
        var pernahUbah = false;

        function didukung() {
            return typeof HTMLMediaElement !== 'undefined' && 'setSinkId' in HTMLMediaElement.prototype;
        }
        function terapkan(obj) {
            if (!obj || typeof obj.setSinkId !== 'function') return Promise.resolve(false);
            var id = tersimpan ? tersimpan.id : '';
            if (!tersimpan && !pernahUbah) return Promise.resolve(false);   // belum dipilih: biarkan bawaan sistem
            return obj.setSinkId(id).then(function () { return true; }, function () { return false; });
        }
        return {
            didukung: didukung,
            amanKonteks: function () { return !!(window.isSecureContext && navigator.mediaDevices); },
            bisaPilihLangsung: function () { return !!(navigator.mediaDevices && navigator.mediaDevices.selectAudioOutput); },
            sekarang: function () { return tersimpan; },
            /* mendaftarkan elemen media / AudioContext agar ikut diarahkan ke speaker pilihan */
            daftar: function (obj) { daftarObj.push(obj); return terapkan(obj); },
            atur: function (perangkat) {
                pernahUbah = true;
                tersimpan = perangkat && perangkat.id ? { id: perangkat.id, label: perangkat.label || '' } : null;
                tulis(KUNCI_SPEAKER, tersimpan);
                return Promise.all(daftarObj.map(terapkan)).then(function () { return tersimpan; });
            },
            pilihLangsung: function () {
                var self = this;
                return navigator.mediaDevices.selectAudioOutput().then(function (d) {
                    return self.atur({ id: d.deviceId, label: d.label });
                });
            },
            perangkat: function () {
                if (!navigator.mediaDevices || !navigator.mediaDevices.enumerateDevices) return Promise.resolve([]);
                return navigator.mediaDevices.enumerateDevices().then(function (l) {
                    var n = 0;
                    return l.filter(function (d) { return d.kind === 'audiooutput'; })
                        .map(function (d) { n++; return { id: d.deviceId, label: d.label || ('Speaker ' + n) }; });
                });
            }
        };
    })();
    window.ParkirSpeaker = Speaker;

    /* ---------- Tes suara (nada pendek lewat WebAudio, ikut speaker pilihan) ---------- */
    var ctxTes = null;
    function tesSuara() {
        var AC = window.AudioContext || window.webkitAudioContext;
        if (!AC) return false;
        if (!ctxTes) { ctxTes = new AC(); Speaker.daftar(ctxTes); }
        if (ctxTes.state === 'suspended') ctxTes.resume();
        [660, 880].forEach(function (f, i) {
            var o = ctxTes.createOscillator(), g = ctxTes.createGain(), t = ctxTes.currentTime + i * 0.28;
            o.type = 'sine'; o.frequency.value = f;
            g.gain.setValueAtTime(0.0001, t);
            g.gain.exponentialRampToValueAtTime(0.25, t + 0.03);
            g.gain.exponentialRampToValueAtTime(0.0001, t + 0.24);
            o.connect(g); g.connect(ctxTes.destination); o.start(t); o.stop(t + 0.26);
        });
        return true;
    }

    /* ---------- Pemutar ---------- */
    function el(tag, atribut, teks) {
        var e = document.createElement(tag);
        if (atribut) Object.keys(atribut).forEach(function (k) { e.setAttribute(k, atribut[k]); });
        if (teks) e.textContent = teks;
        return e;
    }

    function pasangPemutar(wadah) {
        var daftar = [];
        try { daftar = JSON.parse(wadah.dataset.daftar || '[]'); } catch (e) { daftar = []; }
        if (!Array.isArray(daftar)) daftar = [];

        var simpanan = baca(KUNCI_PEMUTAR) || {};
        var audio = new Audio();
        audio.preload = 'none';
        Speaker.daftar(audio);

        var baris1 = el('div', { 'class': 'suara-baris' });
        var tbMain = el('button', { type: 'button', 'class': 'tombol tombol-utama' }, '▶ Putar');
        var pilLagu = el('select', { 'aria-label': 'Pilih lagu' });
        var lblVol = el('label', { 'class': 'suara-vol' }, 'Volume ');
        var vol = el('input', { type: 'range', min: '0', max: '100', 'aria-label': 'Volume' });
        lblVol.appendChild(vol);
        var pilMode = el('select', { 'aria-label': 'Mode putar' });
        [['satu', 'Ulangi lagu ini'], ['semua', 'Putar semua berurutan'], ['sekali', 'Sekali saja']].forEach(function (m) {
            pilMode.appendChild(el('option', { value: m[0] }, m[1]));
        });
        baris1.appendChild(tbMain); baris1.appendChild(pilLagu); baris1.appendChild(lblVol); baris1.appendChild(pilMode);

        var baris2 = el('div', { 'class': 'suara-baris' });
        var tbSpeaker = el('button', { type: 'button', 'class': 'tombol' }, 'Pilih speaker');
        var pilSpeaker = el('select', { 'aria-label': 'Pilih speaker', hidden: '' });
        var info = el('span', { 'class': 'bantuan' });
        var tbTes = el('button', { type: 'button', 'class': 'tombol' }, 'Tes suara');
        baris2.appendChild(tbSpeaker); baris2.appendChild(pilSpeaker); baris2.appendChild(info); baris2.appendChild(tbTes);

        var pesan = el('p', { 'class': 'bantuan', role: 'status' });
        wadah.appendChild(baris1); wadah.appendChild(baris2); wadah.appendChild(pesan);

        if (!daftar.length) {
            tbMain.disabled = true; pilLagu.disabled = true;
            pesan.textContent = 'Belum ada lagu yang ditampilkan. Admin bisa menambah atau menampilkan lagu di Pengaturan CCTV.';
        }
        daftar.forEach(function (l, i) { pilLagu.appendChild(el('option', { value: String(i) }, l.nama)); });

        // pulihkan pengaturan terakhir
        var idx = 0;
        daftar.forEach(function (l, i) { if (simpanan.lagu === l.id) idx = i; });
        pilLagu.value = String(idx);
        pilMode.value = simpanan.mode || 'satu';
        vol.value = String(typeof simpanan.vol === 'number' ? simpanan.vol : 70);
        audio.volume = vol.value / 100;

        function simpan() { tulis(KUNCI_PEMUTAR, { lagu: daftar[+pilLagu.value] ? daftar[+pilLagu.value].id : null, mode: pilMode.value, vol: +vol.value }); }
        function labelSpeaker() {
            var s = Speaker.sekarang();
            info.textContent = 'Speaker: ' + (s ? (s.label || 'perangkat pilihan') : 'bawaan perangkat');
        }
        function setMain(main) { tbMain.textContent = main ? '⏸ Jeda' : '▶ Putar'; tbMain.setAttribute('aria-pressed', main ? 'true' : 'false'); }
        function muat(i) {
            var l = daftar[i]; if (!l) return;
            audio.src = l.url; audio.loop = (pilMode.value === 'satu');
        }
        function putar() {
            if (!daftar.length) return;
            if (!audio.src || audio.dataset.idx !== pilLagu.value) { muat(+pilLagu.value); audio.dataset.idx = pilLagu.value; }
            audio.loop = (pilMode.value === 'satu');
            var p = audio.play();
            if (p && p.catch) p.catch(function () { pesan.textContent = 'Lagu tidak bisa diputar. Pastikan masih login dan file lagunya ada.'; setMain(false); });
        }

        tbMain.addEventListener('click', function () {
            pesan.textContent = '';
            if (audio.paused) putar(); else audio.pause();
        });
        audio.addEventListener('play', function () { setMain(true); });
        audio.addEventListener('pause', function () { setMain(false); });
        audio.addEventListener('error', function () { if (audio.src) pesan.textContent = 'Lagu gagal dimuat. Cek koneksi atau login ulang.'; setMain(false); });
        audio.addEventListener('ended', function () {
            if (pilMode.value === 'semua' && daftar.length) {
                pilLagu.value = String((+pilLagu.value + 1) % daftar.length);
                audio.dataset.idx = pilLagu.value; muat(+pilLagu.value); simpan(); putar();
            } else { setMain(false); }
        });
        pilLagu.addEventListener('change', function () {
            simpan();
            var sedangMain = !audio.paused;
            audio.dataset.idx = pilLagu.value; muat(+pilLagu.value);
            if (sedangMain) putar();
        });
        pilMode.addEventListener('change', function () { audio.loop = (pilMode.value === 'satu'); simpan(); });
        vol.addEventListener('input', function () { audio.volume = vol.value / 100; simpan(); });

        /* speaker */
        function mulaiPilihFallback() {
            Speaker.perangkat().then(function (list) {
                if (!list.length) { pesan.textContent = 'Tidak ada perangkat keluaran suara yang terdeteksi.'; return; }
                pilSpeaker.textContent = '';
                pilSpeaker.appendChild(el('option', { value: '' }, 'Bawaan perangkat'));
                list.forEach(function (d) { pilSpeaker.appendChild(el('option', { value: d.id }, d.label)); });
                var s = Speaker.sekarang(); pilSpeaker.value = s ? s.id : '';
                pilSpeaker.hidden = false;
            });
        }
        pilSpeaker.addEventListener('change', function () {
            var o = pilSpeaker.options[pilSpeaker.selectedIndex];
            Speaker.atur(pilSpeaker.value ? { id: pilSpeaker.value, label: o.textContent } : null).then(labelSpeaker);
        });
        tbSpeaker.addEventListener('click', function () {
            pesan.textContent = '';
            if (!Speaker.didukung()) {
                pesan.textContent = 'Peramban ini tidak bisa memilih speaker. Atur speaker bawaan di sistem (Pengaturan Suara Windows/Android); suara akan keluar di sana. Disarankan Chrome atau Edge.';
                return;
            }
            if (!Speaker.amanKonteks()) {
                pesan.textContent = 'Memilih speaker butuh alamat https:// atau localhost. Untuk sementara, atur speaker bawaan di sistem.';
                return;
            }
            if (Speaker.bisaPilihLangsung()) {
                Speaker.pilihLangsung().then(labelSpeaker, function (err) {
                    if (err && err.name !== 'NotAllowedError' && err.name !== 'AbortError') pesan.textContent = 'Speaker tidak bisa dipilih: ' + err.name;
                });
            } else { mulaiPilihFallback(); }
        });
        tbTes.addEventListener('click', function () {
            if (!tesSuara()) pesan.textContent = 'Peramban ini tidak mendukung tes suara.';
            else pesan.textContent = 'Tes suara dimainkan: dua nada pendek.';
        });
        if (!Speaker.didukung()) tbSpeaker.title = 'Peramban ini tidak mendukung pilih speaker; pakai speaker bawaan sistem.';
        labelSpeaker();
        setMain(false);
    }

    function init() { Array.prototype.forEach.call(document.querySelectorAll('.suara-pemutar'), pasangPemutar); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
