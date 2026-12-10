APLIKASI PARKIRKU V2 - PHP + MYSQL
Copy folder ke C:\xampp\htdocs\
Import database.sql melalui phpMyAdmin.
Buka http://localhost/aplikasi_parkir_v2/
Akun: admin/admin123 | petugas/petugas123 | owner/owner123

VERSI 2:
- UI dashboard modern + sidebar
- Dashboard statistik
- CRUD user/tarif/area/kendaraan
- Transaksi masuk/keluar
- Pencarian transaksi
- Cetak struk parkir
- Rekap owner dan pendapatan

VERSI 3:
- Peta Parkir real-time per lantai (menu Peta Parkir, petugas & admin)
- reCAPTCHA adaptif (muncul setelah 10x salah/refresh, lolos 24 jam) - lihat PANDUAN_FITUR_BARU.txt

VERSI 4:
- Petugas > Riwayat & Cetak Struk: status pembayaran jelas (Lunas / Belum bayar / Masih parkir), kartu ringkasan yang bisa diklik
  sebagai filter, baris belum bayar diberi warna, dan pengingat bila ada tagihan belum bayar di tanggal lain.
- Owner > Pendapatan Harian: grafik pendapatan per hari (tunai + QRIS), perbandingan dengan kemarin / periode lalu, hari terbaik.
- CCTV Online 3 kamera (Admin & Petugas). Bawaan: simulasi. Admin menempel URL asli di menu Pengaturan CCTV.

VERSI 5:
- CCTV Online: suara & speaker (2 suara bawaan + unggah musik sendiri), tombol Suara per kamera (kamera asli & simulasi).
- Pengaturan CCTV: panduan "Kamera asli" + pembuat URL/konfigurasi gateway (go2rtc / MediaMTX) untuk kamera RTSP.
