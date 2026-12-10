-- ============================================================
-- Database Aplikasi Parkir — sesuai Modul Praktikum 3
-- Import via phpMyAdmin atau: mysql -u root < db_parkir.sql
-- ============================================================

-- Untuk instal ulang dari nol: hapus dulu database 'parkir' lewat phpMyAdmin (file ini sengaja tidak memakai DROP DATABASE
-- supaya tidak menghapus data tanpa sengaja).
CREATE DATABASE IF NOT EXISTS parkir CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE parkir;

-- ------------------------------------------------------------
-- TABEL MASTER
-- ------------------------------------------------------------
CREATE TABLE tb_user (
  id_user       INT(11) NOT NULL AUTO_INCREMENT,
  nama_lengkap  VARCHAR(50)  NOT NULL,
  username      VARCHAR(50)  NOT NULL,
  password      VARCHAR(100) NOT NULL,
  role          ENUM('admin','petugas','owner') NOT NULL,
  status_aktif  TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id_user),
  UNIQUE KEY uk_username (username)
) ENGINE=InnoDB;

CREATE TABLE tb_tarif (
  id_tarif        INT(11) NOT NULL AUTO_INCREMENT,
  jenis_kendaraan ENUM('motor','mobil','lainnya') NOT NULL,
  tarif_per_jam   DECIMAL(10,0) NOT NULL,
  PRIMARY KEY (id_tarif),
  UNIQUE KEY uk_jenis (jenis_kendaraan)
) ENGINE=InnoDB;

CREATE TABLE tb_area_parkir (
  id_area    INT(11) NOT NULL AUTO_INCREMENT,
  nama_area  VARCHAR(50) NOT NULL,
  lantai     VARCHAR(30) NOT NULL DEFAULT 'Lantai 1',
  kapasitas  INT(5) NOT NULL,
  terisi     INT(5) NOT NULL DEFAULT 0,
  PRIMARY KEY (id_area)
) ENGINE=InnoDB;

CREATE TABLE tb_kendaraan (
  id_kendaraan    INT(11) NOT NULL AUTO_INCREMENT,
  plat_nomor      VARCHAR(15)  NOT NULL,
  jenis_kendaraan VARCHAR(20)  NOT NULL,
  warna           VARCHAR(20)  NOT NULL,
  pemilik         VARCHAR(100) NOT NULL,
  id_user         INT(11) NOT NULL,
  PRIMARY KEY (id_kendaraan),
  UNIQUE KEY uk_plat (plat_nomor),
  KEY fk_kendaraan_user (id_user),
  CONSTRAINT fk_kendaraan_user FOREIGN KEY (id_user) REFERENCES tb_user (id_user)
    ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE tb_transaksi (
  id_parkir     INT(11) NOT NULL AUTO_INCREMENT,
  id_kendaraan  INT(11) NOT NULL,
  waktu_masuk   DATETIME NOT NULL,
  waktu_keluar  DATETIME NULL DEFAULT NULL,
  id_tarif      INT(11) NOT NULL,
  durasi_jam    INT(5)  NULL DEFAULT NULL,
  biaya_total   DECIMAL(10,0) NULL DEFAULT NULL,
  status        ENUM('masuk','keluar') NOT NULL DEFAULT 'masuk',
  id_user       INT(11) NOT NULL,
  id_area       INT(11) NOT NULL,
  metode_bayar  ENUM('tunai','qris') NULL DEFAULT NULL,
  status_bayar  ENUM('belum','lunas') NOT NULL DEFAULT 'belum',
  waktu_bayar   DATETIME NULL DEFAULT NULL,
  ref_bayar     VARCHAR(40) NULL DEFAULT NULL,
  uang_diterima DECIMAL(10,0) NULL DEFAULT NULL,
  id_kasir      INT(11) NULL DEFAULT NULL,
  no_slot       INT(5) NULL DEFAULT NULL,
  PRIMARY KEY (id_parkir),
  KEY fk_trx_kendaraan (id_kendaraan),
  KEY fk_trx_tarif (id_tarif),
  KEY fk_trx_user (id_user),
  KEY fk_trx_area (id_area),
  UNIQUE KEY uk_ref_bayar (ref_bayar),
  KEY idx_status_bayar (status_bayar, waktu_bayar),
  KEY idx_status (status),
  KEY idx_waktu_keluar (waktu_keluar),
  KEY idx_area_status (id_area, status),
  CONSTRAINT fk_trx_kendaraan FOREIGN KEY (id_kendaraan) REFERENCES tb_kendaraan (id_kendaraan) ON UPDATE CASCADE,
  CONSTRAINT fk_trx_tarif     FOREIGN KEY (id_tarif)     REFERENCES tb_tarif (id_tarif)         ON UPDATE CASCADE,
  CONSTRAINT fk_trx_user      FOREIGN KEY (id_user)      REFERENCES tb_user (id_user)           ON UPDATE CASCADE,
  CONSTRAINT fk_trx_area      FOREIGN KEY (id_area)      REFERENCES tb_area_parkir (id_area)    ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE tb_log_aktivitas (
  id_log            INT(11) NOT NULL AUTO_INCREMENT,
  id_user           INT(11) NOT NULL,
  aktivitas         VARCHAR(100) NOT NULL,
  waktu_aktivitas   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id_log),
  KEY fk_log_user (id_user),
  KEY idx_waktu_log (waktu_aktivitas),
  CONSTRAINT fk_log_user FOREIGN KEY (id_user) REFERENCES tb_user (id_user)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- Tabel rate-limit sederhana (anti brute-force / flood)
CREATE TABLE tb_rate_limit (
  id_rl       INT(11) NOT NULL AUTO_INCREMENT,
  ip_address  VARCHAR(45) NOT NULL,
  aksi        VARCHAR(30) NOT NULL,
  percobaan   INT(11) NOT NULL DEFAULT 1,
  window_start DATETIME NOT NULL,
  PRIMARY KEY (id_rl),
  UNIQUE KEY uk_ip_aksi (ip_address, aksi),
  KEY idx_window (window_start)
) ENGINE=InnoDB;

-- CCTV online (3 kamera). Mode: sim (simulasi), auto, iframe, img, hls, mp4. URL diisi Admin di menu Pengaturan CCTV.
CREATE TABLE tb_cctv (
  id_cctv TINYINT NOT NULL,
  nama    VARCHAR(40)  NOT NULL,
  lokasi  VARCHAR(60)  NOT NULL DEFAULT '',
  mode    VARCHAR(10)  NOT NULL DEFAULT 'sim',
  url     VARCHAR(600) NOT NULL DEFAULT '',
  aktif   TINYINT(1)   NOT NULL DEFAULT 1,
  PRIMARY KEY (id_cctv)
) ENGINE=InnoDB;
INSERT INTO tb_cctv (id_cctv, nama, lokasi, mode, url, aktif) VALUES
  (1, 'Kamera 1', 'Gerbang Masuk',  'sim', '', 1),
  (2, 'Kamera 2', 'Gerbang Keluar', 'sim', '', 1),
  (3, 'Kamera 3', 'Area Parkir',    'sim', '', 1);

-- Suara/musik halaman CCTV. Baris bawaan (bawaan=1) memakai file di assets/audio; unggahan Admin disimpan di uploads/suara.
CREATE TABLE tb_suara (
  id_suara INT NOT NULL AUTO_INCREMENT,
  nama     VARCHAR(80) NOT NULL,
  berkas   VARCHAR(80) NOT NULL,
  mime     VARCHAR(20) NOT NULL DEFAULT 'audio/mpeg',
  ukuran   INT         NOT NULL DEFAULT 0,
  bawaan   TINYINT(1)  NOT NULL DEFAULT 0,
  aktif    TINYINT(1)  NOT NULL DEFAULT 1,
  dibuat   DATETIME    NOT NULL,
  id_user  INT NULL,
  PRIMARY KEY (id_suara)
) ENGINE=InnoDB;
INSERT INTO tb_suara (id_suara, nama, berkas, mime, ukuran, bawaan, aktif, dibuat) VALUES
  (1, 'Musik Santai (bawaan)',     'musik_santai.mp3',     'audio/mpeg', 607499, 1, 1, NOW()),
  (2, 'Suasana Parkiran (bawaan)', 'suasana_parkiran.mp3', 'audio/mpeg', 481359, 1, 1, NOW());

-- ------------------------------------------------------------
-- FUNCTION
-- ------------------------------------------------------------
CREATE TABLE tb_captcha_state (
  ip_address   VARCHAR(45) NOT NULL,
  gagal        INT(11) NOT NULL DEFAULT 0,
  refresh      INT(11) NOT NULL DEFAULT 0,
  window_start DATETIME NOT NULL,
  wajib        TINYINT(1) NOT NULL DEFAULT 0,
  lulus_sampai DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (ip_address),
  KEY idx_window (window_start)
) ENGINE=InnoDB;

DELIMITER $$

CREATE FUNCTION fn_hitung_durasi(p_masuk DATETIME, p_keluar DATETIME)
RETURNS INT
DETERMINISTIC
BEGIN
  DECLARE v_menit INT;
  SET v_menit = TIMESTAMPDIFF(MINUTE, p_masuk, p_keluar);
  IF v_menit <= 0 THEN
    RETURN 1;
  END IF;
  RETURN CEIL(v_menit / 60);
END$$

-- ------------------------------------------------------------
-- STORED PROCEDURES
-- ------------------------------------------------------------
CREATE PROCEDURE sp_parkir_masuk(
  IN  p_id_kendaraan INT,
  IN  p_id_tarif     INT,
  IN  p_id_area      INT,
  IN  p_id_user      INT,
  OUT p_id_parkir    INT,
  OUT p_pesan        VARCHAR(100)
)
BEGIN
  DECLARE v_kapasitas INT DEFAULT 0;
  DECLARE v_terisi    INT DEFAULT 0;
  DECLARE v_aktif     INT DEFAULT 0;

  SET p_id_parkir = 0;

  START TRANSACTION;
  SELECT kapasitas, terisi INTO v_kapasitas, v_terisi
  FROM tb_area_parkir WHERE id_area = p_id_area FOR UPDATE;

  SELECT COUNT(*) INTO v_aktif FROM tb_transaksi
  WHERE id_kendaraan = p_id_kendaraan AND status = 'masuk';

  IF v_aktif > 0 THEN
    SET p_pesan = 'Kendaraan masih tercatat parkir dan belum keluar';
    ROLLBACK;
  ELSEIF v_terisi >= v_kapasitas THEN
    SET p_pesan = 'Area parkir sudah penuh';
    ROLLBACK;
  ELSE
    INSERT INTO tb_transaksi (id_kendaraan, waktu_masuk, id_tarif, status, id_user, id_area)
    VALUES (p_id_kendaraan, NOW(), p_id_tarif, 'masuk', p_id_user, p_id_area);
    SET p_id_parkir = LAST_INSERT_ID();
    SET p_pesan = 'OK';
    COMMIT;
  END IF;
END$$

CREATE PROCEDURE sp_parkir_keluar(IN p_id_parkir INT)
BEGIN
  UPDATE tb_transaksi t
  JOIN tb_tarif tr ON tr.id_tarif = t.id_tarif
  SET t.waktu_keluar = NOW(),
      t.durasi_jam   = fn_hitung_durasi(t.waktu_masuk, NOW()),
      t.biaya_total  = fn_hitung_durasi(t.waktu_masuk, NOW()) * tr.tarif_per_jam,
      t.status       = 'keluar'
  WHERE t.id_parkir = p_id_parkir AND t.status = 'masuk';
END$$

CREATE PROCEDURE sp_rekap_transaksi(
  IN p_awal DATE,
  IN p_akhir DATE
)
BEGIN
  SELECT
    DATE(t.waktu_keluar) AS tanggal,
    COUNT(*) AS jumlah_transaksi,
    COALESCE(SUM(t.durasi_jam), 0) AS total_jam,
    COALESCE(SUM(t.biaya_total), 0) AS total_pendapatan
  FROM tb_transaksi t
  WHERE t.status = 'keluar'
    AND t.waktu_keluar >= p_awal
    AND t.waktu_keluar < DATE_ADD(p_akhir, INTERVAL 1 DAY)
  GROUP BY DATE(t.waktu_keluar)
  ORDER BY DATE(t.waktu_keluar) DESC;
END$$

-- ------------------------------------------------------------
-- TRIGGERS: jaga kolom terisi area parkir
-- ------------------------------------------------------------
CREATE TRIGGER trg_masuk_area
AFTER INSERT ON tb_transaksi
FOR EACH ROW
BEGIN
  IF NEW.status = 'masuk' THEN
    UPDATE tb_area_parkir SET terisi = terisi + 1 WHERE id_area = NEW.id_area;
  END IF;
END$$

CREATE TRIGGER trg_keluar_area
AFTER UPDATE ON tb_transaksi
FOR EACH ROW
BEGIN
  IF OLD.status = 'masuk' AND NEW.status = 'keluar' THEN
    UPDATE tb_area_parkir
    SET terisi = GREATEST(0, terisi - 1)
    WHERE id_area = NEW.id_area;
  END IF;
END$$

DELIMITER ;

-- ------------------------------------------------------------
-- DATA AWAL
-- Password: admin123 / petugas123 / owner123 (bcrypt)
-- ------------------------------------------------------------
INSERT INTO tb_user (nama_lengkap, username, password, role, status_aktif) VALUES
('Administrator', 'admin',   '$2y$10$4YA5RdPq2wYDeVGHID32.ecPIDRdUfn/zhfrarDreKJRak91yZZeC', 'admin',   1),
('Budi Petugas',  'petugas', '$2y$10$5LFGD4vrfOqaEkRSVkAvYuu.tV82HKzWfJmtzNkoCeMx6KvBQH8EC', 'petugas', 1),
('Owner Parkir',  'owner',   '$2y$10$6T1z9SmP3iFiCmKeHS.NC.abRvjG2W7NagSF7k1LZ3fZVwMGANg8a', 'owner',   1);

INSERT INTO tb_tarif (jenis_kendaraan, tarif_per_jam) VALUES
('motor', 2000),
('mobil', 5000),
('lainnya', 8000);

INSERT INTO tb_area_parkir (nama_area, lantai, kapasitas, terisi) VALUES
('Area A - Motor', 'Lantai 1', 50, 0),
('Area B - Mobil', 'Lantai 1', 30, 0),
('Area C - Campuran', 'Lantai 2', 20, 0);
