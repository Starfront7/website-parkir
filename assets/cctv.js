/* CCTV Online: simulasi 3 kamera (digambar di browser) + kendali tampilan (perbesar, layar penuh, HLS, refresh snapshot). */
(function () {
    'use strict';
    var W = 640, H = 360;
    var rnd = function (a, b) { return a + Math.random() * (b - a); };
    var pilih = function (arr) { return arr[Math.floor(Math.random() * arr.length)]; };
    var pad = function (n) { return (n < 10 ? '0' : '') + n; };
    var WARNA = ['#b03a2e', '#34495e', '#95a5a6', '#dfe6e9', '#2e86c1', '#239b56', '#ca6f1e', '#7d3c98', '#2b2b2b', '#d4ac0d'];
    var HURUF = 'ABCDEFGHJKLMNPRSTUVWXYZ';

    function platAcak() {
        return 'BP ' + Math.floor(rnd(1000, 9999)) + ' ' + pilih(HURUF.split('')) + pilih(HURUF.split(''));
    }
    function selisihSudut(a) {
        while (a > Math.PI) a -= 2 * Math.PI;
        while (a < -Math.PI) a += 2 * Math.PI;
        return a;
    }

    /* ---------- Kendaraan ---------- */
    function Kendaraan(x, y, sudut, motor) {
        this.x = x; this.y = y; this.a = sudut;
        this.motor = !!motor;
        this.warna = pilih(WARNA);
        this.plat = platAcak();
        this.vmaks = rnd(55, 80);
        this.path = [];
        this.menahan = null;
        this.hadap = null;      // sudut akhir bila sudah berhenti
        this.menunggu = false;  // sedang di titik tunggu (untuk kotak plat)
    }
    Kendaraan.prototype.bergerak = function () { return this.path.length > 0; };
    Kendaraan.prototype.update = function (dt, now) {
        if (!this.path.length) {
            if (this.hadap !== null) this.a += selisihSudut(this.hadap - this.a) * Math.min(1, dt * 5);
            this.menunggu = false;
            return;
        }
        var wp = this.path[0];
        var dx = wp.x - this.x, dy = wp.y - this.y, d = Math.sqrt(dx * dx + dy * dy);
        if (d < 2) {
            if (wp.sampaiPada === undefined) wp.sampaiPada = now + (wp.jeda || 0);
            this.menunggu = !!wp.tunggu;
            if (now >= wp.sampaiPada && (!wp.boleh || wp.boleh(this))) { this.path.shift(); this.menunggu = false; }
            return;
        }
        var arah = Math.atan2(dy, dx);
        var tujuan = wp.mundur ? arah + Math.PI : arah;
        this.a += selisihSudut(tujuan - this.a) * Math.min(1, dt * 4.5);
        if (this.menahan && this.menahan(this)) return;
        var lurus = Math.abs(selisihSudut(tujuan - this.a)) < 0.7;
        var kec = this.vmaks * (wp.mundur ? 0.45 : 1) * (lurus ? 1 : 0.3);
        var langkah = Math.min(d, kec * dt);
        this.x += Math.cos(arah) * langkah;
        this.y += Math.sin(arah) * langkah;
    };
    Kendaraan.prototype.gambar = function (c) {
        c.save();
        c.translate(this.x, this.y);
        c.rotate(this.a);
        c.fillStyle = 'rgba(0,0,0,.28)';
        if (this.motor) {
            c.fillRect(-11, -3, 24, 9);
            c.fillStyle = this.warna; c.fillRect(-12, -4, 24, 8);
            c.fillStyle = '#222'; c.fillRect(6, -6, 3, 12);               // stang
            c.fillStyle = '#e8d5b5'; c.beginPath(); c.arc(-1, 0, 4.6, 0, 6.3); c.fill();   // pengendara
            c.fillStyle = '#d63031'; c.beginPath(); c.arc(-1, 0, 3, 0, 6.3); c.fill();     // helm
        } else {
            c.fillRect(-21, -9, 46, 24);
            c.fillStyle = this.warna;
            c.fillRect(-23, -11, 46, 22);
            c.fillStyle = 'rgba(255,255,255,.14)'; c.fillRect(-23, -11, 46, 5);
            c.fillStyle = '#1b2a38'; c.fillRect(4, -8, 9, 16);             // kaca depan
            c.fillStyle = '#243746'; c.fillRect(-14, -8, 7, 16);           // kaca belakang
            c.fillStyle = 'rgba(0,0,0,.18)'; c.fillRect(-7, -9, 11, 18);   // atap
            c.fillStyle = '#ffeaa7'; c.fillRect(21, -9, 2, 5); c.fillRect(21, 4, 2, 5);   // lampu depan
            c.fillStyle = '#d63031'; c.fillRect(-23, -9, 2, 4); c.fillRect(-23, 5, 2, 4); // lampu belakang
        }
        c.restore();
    };

    /* ---------- Latar & efek CCTV ---------- */
    function buatEfek() {
        var o = document.createElement('canvas');
        o.width = W; o.height = H;
        var c = o.getContext('2d');
        c.fillStyle = 'rgba(0,0,0,.16)';
        for (var y = 0; y < H; y += 3) c.fillRect(0, y, W, 1);          // garis scan
        var g = c.createRadialGradient(W / 2, H / 2, H * 0.35, W / 2, H / 2, W * 0.62);
        g.addColorStop(0, 'rgba(0,0,0,0)'); g.addColorStop(1, 'rgba(0,0,0,.55)');
        c.fillStyle = g; c.fillRect(0, 0, W, H);                         // vinyet
        return o;
    }
    function cap(d) {
        return pad(d.getDate()) + '/' + pad(d.getMonth() + 1) + '/' + d.getFullYear() + ' ' + pad(d.getHours()) + ':' + pad(d.getMinutes()) + ':' + pad(d.getSeconds());
    }
    function overlay(c, efek, nama, now) {
        c.fillStyle = 'rgba(25,55,40,.2)'; c.fillRect(0, 0, W, H);       // warna khas CCTV
        for (var i = 0; i < 110; i++) {                                   // bintik noise
            c.fillStyle = 'rgba(255,255,255,' + (Math.random() * 0.09).toFixed(3) + ')';
            c.fillRect(Math.random() * W, Math.random() * H, 1.4, 1.4);
        }
        c.drawImage(efek, 0, 0);
        c.font = 'bold 13px "Courier New", monospace';
        c.textBaseline = 'top';
        c.fillStyle = '#fff'; c.shadowColor = '#000'; c.shadowBlur = 3;
        c.textAlign = 'left';  c.fillText(nama, 12, 10);
        c.textAlign = 'right'; c.fillText(cap(new Date()), W - 12, 10);
        c.textAlign = 'left';  c.fillText('SIMULASI', 12, H - 24);
        if (Math.floor(now / 600) % 2 === 0) { c.fillStyle = '#e74c3c'; c.beginPath(); c.arc(W - 62, H - 17, 5, 0, 6.3); c.fill(); }
        c.fillStyle = '#fff'; c.textAlign = 'right'; c.fillText('REC', W - 12, H - 24);
        c.shadowBlur = 0;
    }
    function kotakPlat(c, k) {   // efek "pembaca plat otomatis" saat kendaraan menunggu di gerbang
        var lebar = 76;
        c.strokeStyle = '#2ecc71'; c.lineWidth = 1.5;
        c.strokeRect(k.x - 28, k.y - 17, 56, 34);
        c.fillStyle = 'rgba(0,0,0,.65)'; c.fillRect(k.x - lebar / 2, k.y - 38, lebar, 16);
        c.fillStyle = '#2ecc71'; c.font = 'bold 11px "Courier New", monospace'; c.textAlign = 'center'; c.textBaseline = 'middle';
        c.fillText(k.plat, k.x, k.y - 30);
        c.textBaseline = 'top';
    }

    /* ---------- Adegan gerbang (masuk / keluar) ---------- */
    function AdeganGerbang(arah, label, jeda) {
        this.arah = arah;                 // +1 = ke kanan, -1 = ke kiri
        this.label = label;
        this.jeda = jeda;
        this.gx = W / 2 + arah * 20;      // posisi gerbang
        this.ly = 205;                    // sumbu jalur
        this.kendaraan = [];
        this.palang = 0;                  // 0 = tertutup, 1 = terbuka
        this.berikut = 800;
        this.bunyi = function () {};
    }
    AdeganGerbang.prototype.spawn = function (now) {
        var a = this.arah, motor = Math.random() < 0.4;
        var k = new Kendaraan(a > 0 ? -50 : W + 50, this.ly + (motor ? rnd(-6, 6) : 0), a > 0 ? 0 : Math.PI, motor);
        var s = this;
        k.hadap = a > 0 ? 0 : Math.PI;
        k.path = [
            { x: s.gx - a * 62, y: k.y, jeda: s.jeda, tunggu: true,
              boleh: function (kk) { kk.buka = true; return s.palang > 0.85; } },
            { x: a > 0 ? W + 60 : -60, y: k.y }
        ];
        k.menahan = function (me) {
            for (var i = 0; i < s.kendaraan.length; i++) {
                var o = s.kendaraan[i];
                if (o === me) continue;
                var jarak = a * (o.x - me.x);
                if (jarak > 0 && jarak < 58 && Math.abs(o.y - me.y) < 16) return true;
            }
            return false;
        };
        this.kendaraan.push(k);
    };
    AdeganGerbang.prototype.update = function (dt, now) {
        var a = this.arah, s = this;
        if (now >= this.berikut && this.kendaraan.length < 3) {
            var sx = a > 0 ? -50 : W + 50;
            var ujung = this.kendaraan.some(function (k) { return Math.abs(k.x - sx) < 100; });
            if (!ujung) { this.spawn(now); this.berikut = now + rnd(6000, 12000); }
        }
        this.kendaraan.forEach(function (k) { k.update(dt, now); });
        this.kendaraan = this.kendaraan.filter(function (k) { return k.x > -90 && k.x < W + 90; });
        var buka = this.kendaraan.some(function (k) { return k.buka && a * (k.x - s.gx) < 52; });
        var sebelum = this.palang;
        this.palang += ((buka ? 1 : 0) - this.palang) * Math.min(1, dt * 3.2);
        if (sebelum < 0.12 && this.palang >= 0.12) this.bunyi('buka');
        if (sebelum > 0.88 && this.palang <= 0.88) this.bunyi('tutup');
    };
    AdeganGerbang.prototype.jumlahBergerak = function () { return this.kendaraan.filter(function (k) { return k.bergerak(); }).length; };
    AdeganGerbang.prototype.gambar = function (c) {
        c.fillStyle = '#4b5249'; c.fillRect(0, 0, W, H);                       // aspal sekitar
        c.fillStyle = '#5c6159'; c.fillRect(0, 160, W, 90);                     // badan jalan
        c.fillStyle = '#7d8479'; c.fillRect(0, 150, W, 10); c.fillRect(0, 250, W, 10);   // trotoar
        c.fillStyle = 'rgba(255,255,255,.5)';
        for (var x = 10; x < W; x += 46) c.fillRect(x, 204, 24, 3);             // marka tengah
        c.fillStyle = '#3f453d'; c.fillRect(0, 262, W, H - 262);
        c.fillStyle = '#566452'; c.fillRect(0, 0, W, 148);                      // rumput
        // pos jaga
        c.fillStyle = '#d5d8cf'; c.fillRect(this.gx - 22, 108, 44, 42);
        c.fillStyle = '#2f5d8a'; c.fillRect(this.gx - 22, 108, 44, 8);
        c.fillStyle = '#fff'; c.font = 'bold 9px "Segoe UI", sans-serif'; c.textAlign = 'center'; c.textBaseline = 'middle';
        c.fillText(this.label, this.gx, 129);
        // palang (berayun dari tegak lurus jalur -> sejajar jalur)
        var sudut = (1 - this.palang) * Math.PI / 2;                            // 90deg tertutup -> 0 terbuka
        c.save(); c.translate(this.gx, 152);
        c.rotate(this.arah > 0 ? sudut : Math.PI - sudut);
        c.lineWidth = 6; c.lineCap = 'butt';
        for (var i = 0; i < 6; i++) {
            c.strokeStyle = i % 2 ? '#fff' : '#d63031';
            c.beginPath(); c.moveTo(i * 14, 0); c.lineTo((i + 1) * 14, 0); c.stroke();
        }
        c.restore();
        c.fillStyle = '#222'; c.beginPath(); c.arc(this.gx, 152, 5, 0, 6.3); c.fill();
        // lampu indikator
        c.fillStyle = this.palang > 0.5 ? '#2ecc71' : '#e74c3c';
        c.beginPath(); c.arc(this.gx + 14, 114, 3.5, 0, 6.3); c.fill();
        this.kendaraan.forEach(function (k) { k.gambar(c); });
        this.kendaraan.forEach(function (k) { if (k.menunggu) kotakPlat(c, k); });
    };

    /* ---------- Adegan area parkir ---------- */
    function AdeganParkir(okupansi) {
        this.n = 8; this.lebar = 68; this.x0 = (W - 8 * 68) / 2 + 34;
        this.yAtas = 88; this.yBawah = 272; this.yJalan = 180;
        this.slot = [];                  // 16 slot: 0..7 baris atas, 8..15 baris bawah
        this.kendaraan = [];
        this.berikut = 3000;
        this.bunyi = function () {};
        this.target = Math.max(0.12, Math.min(0.94, okupansi));
        var jumlah = Math.round(this.target * 16);
        var idx = []; for (var i = 0; i < 16; i++) idx.push(i);
        idx.sort(function () { return Math.random() - 0.5; });
        for (var j = 0; j < 16; j++) this.slot.push(null);
        for (var m = 0; m < jumlah; m++) this.parkirLangsung(idx[m]);
    }
    AdeganParkir.prototype.posisi = function (i) {
        var atas = i < 8;
        return { x: this.x0 + (i % 8) * this.lebar, y: atas ? this.yAtas : this.yBawah, a: atas ? Math.PI / 2 : -Math.PI / 2 };
    };
    AdeganParkir.prototype.parkirLangsung = function (i) {
        var p = this.posisi(i), k = new Kendaraan(p.x, p.y, p.a, Math.random() < 0.25);
        k.hadap = p.a; k.slotNo = i; this.slot[i] = k; this.kendaraan.push(k);
    };
    AdeganParkir.prototype.acara = function (now) {
        var parkir = this.slot.filter(Boolean).length;
        var kosong = []; var terisi = [];
        for (var i = 0; i < 16; i++) { (this.slot[i] ? terisi : kosong).push(i); }
        var masuk = Math.random() < (parkir / 16 < this.target ? 0.7 : 0.3);
        if ((masuk && kosong.length) || !terisi.length) {
            if (!kosong.length) return;
            var si = pilih(kosong), p = this.posisi(si), moto = Math.random() < 0.25;
            var k = new Kendaraan(-45, this.yJalan, 0, moto);
            k.slotNo = si; this.slot[si] = k; k.hadap = p.a;
            var arahMundur = si < 8 ? this.yAtas : this.yBawah;
            k.path = [{ x: p.x, y: this.yJalan }, { x: p.x, y: arahMundur, mundur: true }];
            this.kendaraan.push(k);
        } else {
            var sk = this.slot[pilih(terisi)];
            this.slot[sk.slotNo] = null;
            var px = sk.x;
            sk.hadap = null;
            sk.path = [{ x: px, y: this.yJalan }, { x: W + 60, y: this.yJalan }];
            sk.keluar = true;
        }
    };
    AdeganParkir.prototype.update = function (dt, now) {
        var bergerak = this.kendaraan.some(function (k) { return k.bergerak(); });
        if (!bergerak && now >= this.berikut) { this.bunyi('pintu'); this.acara(now); this.berikut = now + rnd(3500, 7500); }
        this.kendaraan.forEach(function (k) { k.update(dt, now); });
        this.kendaraan = this.kendaraan.filter(function (k) { return !(k.keluar && k.x > W + 50); });
    };
    AdeganParkir.prototype.jumlahBergerak = function () { return this.kendaraan.filter(function (k) { return k.bergerak(); }).length; };
    AdeganParkir.prototype.gambar = function (c) {
        c.fillStyle = '#565c54'; c.fillRect(0, 0, W, H);
        c.fillStyle = '#4a5048'; c.fillRect(0, 140, W, 80);                      // jalur
        c.fillStyle = 'rgba(255,255,255,.35)';
        for (var x = 12; x < W; x += 50) c.fillRect(x, 179, 26, 2);
        c.strokeStyle = 'rgba(255,255,255,.55)'; c.lineWidth = 2;
        for (var i = 0; i < 16; i++) {
            var p = this.posisi(i), atas = i < 8, y0 = atas ? 48 : 232;
            c.strokeRect(p.x - 32, y0, 64, 80);
            c.fillStyle = 'rgba(255,255,255,.45)'; c.font = '10px "Segoe UI", sans-serif'; c.textAlign = 'center'; c.textBaseline = 'middle';
            c.fillText(String(i + 1), p.x, atas ? 58 : 302);
        }
        c.fillStyle = 'rgba(255,255,255,.4)'; c.font = 'bold 11px "Segoe UI", sans-serif';
        c.fillText('MASUK >', 40, 156); c.fillText('> KELUAR', W - 44, 204);
        this.kendaraan.forEach(function (k) { k.gambar(c); });
    };

    /* ---------- Suara simulasi (WebAudio, disintesis; hanya aktif bila tombol Suara ditekan) ---------- */
    var Aud = { ctx: null, derau: null };
    function ctxAudio() {
        var AC = window.AudioContext || window.webkitAudioContext;
        if (!AC) return null;
        if (!Aud.ctx) {
            Aud.ctx = new AC();
            if (window.ParkirSpeaker) window.ParkirSpeaker.daftar(Aud.ctx);   // ikut speaker pilihan
        }
        if (Aud.ctx.state === 'suspended') Aud.ctx.resume();
        return Aud.ctx;
    }
    function bufDerau(c) {
        if (!Aud.derau) {
            var n = c.sampleRate * 2, b = c.createBuffer(1, n, c.sampleRate), d = b.getChannelData(0);
            for (var i = 0; i < n; i++) d[i] = Math.random() * 2 - 1;
            Aud.derau = b;
        }
        return Aud.derau;
    }
    function SuaraSim(c) {
        this.c = c; this.nyala = false;
        this.master = c.createGain(); this.master.gain.value = 0; this.master.connect(c.destination);
        // dengung mesin (naik turun mengikuti jumlah kendaraan bergerak) + lalu lintas jauh
        this.mesin = c.createGain(); this.mesin.gain.value = 0.03;
        var a = c.createBufferSource(); a.buffer = bufDerau(c); a.loop = true;
        var fa = c.createBiquadFilter(); fa.type = 'lowpass'; fa.frequency.value = 170;
        a.connect(fa); fa.connect(this.mesin); this.mesin.connect(this.master); a.start();
        var latar = c.createGain(); latar.gain.value = 0.05;
        var b = c.createBufferSource(); b.buffer = bufDerau(c); b.loop = true; b.playbackRate.value = 0.7;
        var fb = c.createBiquadFilter(); fb.type = 'lowpass'; fb.frequency.value = 420;
        b.connect(fb); fb.connect(latar); latar.connect(this.master); b.start();
    }
    SuaraSim.prototype.set = function (on) {
        this.nyala = on;
        this.master.gain.setTargetAtTime(on ? 0.9 : 0, this.c.currentTime, 0.06);
    };
    SuaraSim.prototype.perbarui = function (jumlah) {
        this.mesin.gain.setTargetAtTime(Math.min(0.5, 0.04 + jumlah * 0.16), this.c.currentTime, 0.25);
    };
    SuaraSim.prototype.bip = function (frek, dur) {
        var c = this.c, o = c.createOscillator(), g = c.createGain(), t = c.currentTime;
        o.type = 'square'; o.frequency.value = frek;
        g.gain.setValueAtTime(0.0001, t); g.gain.exponentialRampToValueAtTime(0.1, t + 0.01); g.gain.exponentialRampToValueAtTime(0.0001, t + dur);
        o.connect(g); g.connect(this.master); o.start(t); o.stop(t + dur + 0.02);
    };
    SuaraSim.prototype.gedebuk = function () {
        var c = this.c, s = c.createBufferSource(), f = c.createBiquadFilter(), g = c.createGain(), t = c.currentTime;
        s.buffer = bufDerau(c); f.type = 'lowpass'; f.frequency.value = 520;
        g.gain.setValueAtTime(0.5, t); g.gain.exponentialRampToValueAtTime(0.0001, t + 0.22);
        s.connect(f); f.connect(g); g.connect(this.master); s.start(t, Math.random()); s.stop(t + 0.25);
    };
    SuaraSim.prototype.bunyikan = function (jenis) {
        if (!this.nyala) return;
        if (jenis === 'buka')  { this.bip(1250, 0.12); var s = this; setTimeout(function () { s.bip(1250, 0.12); }, 190); }
        else if (jenis === 'tutup') this.bip(820, 0.22);
        else if (jenis === 'pintu') this.gedebuk();
    };

    /* ---------- Penjalan simulasi ---------- */
    function jalankanSimulasi(kanvas, okupansi) {
        var c = kanvas.getContext('2d');
        var jenis = kanvas.dataset.adegan;
        var adegan = jenis === 'gerbang_masuk' ? new AdeganGerbang(1, 'MASUK', 2200)
                   : jenis === 'gerbang_keluar' ? new AdeganGerbang(-1, 'KELUAR', 3200)
                   : new AdeganParkir(okupansi);
        var ref = { suara: null };
        kanvas.parkirRef = ref;
        adegan.bunyi = function (j) { if (ref.suara) ref.suara.bunyikan(j); };
        var efek = buatEfek(), nama = kanvas.dataset.nama || 'CAM', terakhir = 0;
        function bingkai(t) {
            requestAnimationFrame(bingkai);
            if (t - terakhir < 40) return;                       // ~24 fps, hemat CPU untuk 3 kamera
            var dt = Math.min(0.1, (t - terakhir) / 1000); if (!terakhir) dt = 0.04;
            terakhir = t;
            adegan.update(dt, t);
            if (ref.suara && ref.suara.nyala) ref.suara.perbarui(adegan.jumlahBergerak());
            adegan.gambar(c);
            overlay(c, efek, nama, t);
        }
        requestAnimationFrame(bingkai);
    }

    /* ---------- Kamera nyata: HLS, snapshot, galat ---------- */
    function tampilkanGalat(layar, pesan) {
        var g = layar.querySelector('.cctv-galat');
        if (g) { if (pesan) g.textContent = pesan; g.hidden = false; }
    }
    function mulaiHls(video, layar, urlLib) {
        var src = video.dataset.hlsSrc;
        if (video.canPlayType('application/vnd.apple.mpegurl')) { video.src = src; return; }
        function pasang() {
            if (!window.Hls || !window.Hls.isSupported()) { tampilkanGalat(layar, 'Peramban ini tidak mendukung HLS.'); return; }
            var h = new window.Hls();
            h.on(window.Hls.Events.ERROR, function (ev, d) { if (d && d.fatal) tampilkanGalat(layar); });
            h.loadSource(src); h.attachMedia(video);
        }
        if (window.Hls) { pasang(); return; }
        if (!urlLib) { tampilkanGalat(layar, 'Stream HLS butuh file assets/hls.min.js (lihat Pengaturan CCTV).'); return; }
        var s = document.createElement('script');
        s.src = urlLib; s.onload = pasang; s.onerror = function () { tampilkanGalat(layar); };
        document.head.appendChild(s);
    }

    function init() {
        var grid = document.getElementById('cctv-grid');
        if (!grid) return;
        var okupansi = parseFloat(grid.dataset.okupansi || '0.4');
        var urlHls = grid.dataset.hls || '';

        Array.prototype.forEach.call(grid.querySelectorAll('canvas.cctv-sim'), function (k) { jalankanSimulasi(k, okupansi); });
        Array.prototype.forEach.call(grid.querySelectorAll('video[data-hls-src]'), function (v) { mulaiHls(v, v.parentNode, urlHls); });
        Array.prototype.forEach.call(grid.querySelectorAll('video'), function (v) { if (window.ParkirSpeaker) window.ParkirSpeaker.daftar(v); });
        Array.prototype.forEach.call(grid.querySelectorAll('video[src]'), function (v) { v.addEventListener('error', function () { tampilkanGalat(v.parentNode); }); });
        Array.prototype.forEach.call(grid.querySelectorAll('img.cctv-img'), function (im) {
            var asli = im.getAttribute('src');
            im.addEventListener('error', function () { tampilkanGalat(im.parentNode); });
            im.addEventListener('load', function () { var g = im.parentNode.querySelector('.cctv-galat'); if (g) g.hidden = true; });
            if (im.dataset.segar === '1') {                       // snapshot: muat ulang tiap 3 detik
                setInterval(function () {
                    if (document.hidden) return;
                    im.src = asli + (asli.indexOf('?') < 0 ? '?' : '&') + '_=' + Date.now();
                }, 3000);
            }
        });

        function aturSuara(kotak, nyala) {
            var tb = kotak.querySelector('button[data-aksi="suara"]');
            var kanvas = kotak.querySelector('canvas.cctv-sim');
            var video = kotak.querySelector('video');
            if (kanvas && kanvas.parkirRef) {
                if (nyala && !kanvas.parkirRef.suara) {
                    var c = ctxAudio();
                    if (!c) { if (tb) tb.textContent = 'Suara tidak didukung'; return; }
                    kanvas.parkirRef.suara = new SuaraSim(c);
                }
                if (kanvas.parkirRef.suara) kanvas.parkirRef.suara.set(nyala);
            }
            if (video) {
                video.muted = !nyala;
                if (nyala) { video.volume = 1; var p = video.play(); if (p && p.catch) p.catch(function () { /* diabaikan */ }); }
            }
            if (tb) { tb.textContent = 'Suara: ' + (nyala ? 'nyala' : 'mati'); tb.setAttribute('aria-pressed', nyala ? 'true' : 'false'); }
        }

        grid.addEventListener('click', function (ev) {
            var tb = ev.target.closest('button[data-aksi]');
            if (!tb) return;
            var kotak = tb.closest('.cctv-kotak');
            if (tb.dataset.aksi === 'suara') {
                var nyalakan = tb.getAttribute('aria-pressed') !== 'true';
                if (nyalakan) Array.prototype.forEach.call(grid.querySelectorAll('.cctv-kotak'), function (o) { if (o !== kotak) aturSuara(o, false); });   // satu kamera bersuara pada satu waktu
                aturSuara(kotak, nyalakan);
            } else if (tb.dataset.aksi === 'perbesar') {
                var besar = kotak.classList.toggle('besar');
                grid.classList.toggle('fokus', besar);
                Array.prototype.forEach.call(grid.querySelectorAll('.cctv-kotak'), function (o) { if (o !== kotak) o.classList.remove('besar'); });
                Array.prototype.forEach.call(grid.querySelectorAll('button[data-aksi="perbesar"]'), function (b) { b.textContent = 'Perbesar'; });
                if (besar) tb.textContent = 'Kecilkan';
            } else if (tb.dataset.aksi === 'layar-penuh') {
                var el = kotak.querySelector('.cctv-layar');
                var minta = el.requestFullscreen || el.webkitRequestFullscreen;
                if (minta) minta.call(el);
            }
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
