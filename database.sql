CREATE DATABASE IF NOT EXISTS sigap_cwe
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE sigap_cwe;

CREATE TABLE IF NOT EXISTS admin (
  id_admin INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nama_admin VARCHAR(100) NOT NULL,
  username_admin VARCHAR(50) NOT NULL,
  password_admin VARCHAR(255) NOT NULL,
  dibuat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id_admin),
  UNIQUE KEY uq_admin_username (username_admin)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS mahasiswa (
  id_mahasiswa INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nim VARCHAR(20) NOT NULL,
  nama_mahasiswa VARCHAR(100) NOT NULL,
  jurusan VARCHAR(100) NOT NULL,
  kelas VARCHAR(20) NOT NULL,
  angkatan CHAR(4) NULL,
  jenis_kelamin ENUM('L', 'P') NOT NULL,
  password VARCHAR(255) NOT NULL,
  dibuat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id_mahasiswa),
  UNIQUE KEY uq_mahasiswa_nim (nim),
  KEY idx_mahasiswa_jurusan_kelas (jurusan, kelas)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS seragam_katalog (
  id_seragam INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nama_seragam VARCHAR(100) NOT NULL,
  jenis_seragam VARCHAR(50) NOT NULL,
  jenis_kelamin ENUM('L', 'P', 'Unisex') NOT NULL DEFAULT 'Unisex',
  deskripsi TEXT NULL,
  PRIMARY KEY (id_seragam),
  UNIQUE KEY uq_seragam_nama (nama_seragam)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS stok_seragam (
  id_stok INT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_seragam INT UNSIGNED NOT NULL,
  ukuran VARCHAR(5) NOT NULL,
  jumlah_stok INT UNSIGNED NOT NULL DEFAULT 0,
  status_aktif ENUM('Aktif', 'Nonaktif') NOT NULL DEFAULT 'Aktif',
  PRIMARY KEY (id_stok),
  UNIQUE KEY uq_stok_seragam_ukuran (id_seragam, ukuran),
  CONSTRAINT chk_stok_ukuran CHECK (ukuran IN ('S', 'M', 'L', 'XL', 'XXL', 'XXXL')),
  CONSTRAINT fk_stok_katalog FOREIGN KEY (id_seragam)
    REFERENCES seragam_katalog (id_seragam)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS jatah_mahasiswa (
  id_jatah INT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_mahasiswa INT UNSIGNED NOT NULL,
  id_seragam INT UNSIGNED NOT NULL,
  kuota_total INT UNSIGNED NOT NULL,
  kuota_terpakai INT UNSIGNED NOT NULL DEFAULT 0,
  tahun_ajaran VARCHAR(20) NOT NULL,
  PRIMARY KEY (id_jatah),
  UNIQUE KEY uq_jatah_mahasiswa_seragam_tahun (id_mahasiswa, id_seragam, tahun_ajaran),
  KEY idx_jatah_tahun_ajaran (tahun_ajaran),
  CONSTRAINT chk_jatah_total CHECK (kuota_total > 0),
  CONSTRAINT chk_jatah_terpakai CHECK (kuota_terpakai <= kuota_total),
  CONSTRAINT fk_jatah_mahasiswa FOREIGN KEY (id_mahasiswa)
    REFERENCES mahasiswa (id_mahasiswa)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_jatah_katalog FOREIGN KEY (id_seragam)
    REFERENCES seragam_katalog (id_seragam)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS transaksi_pengambilan (
  id_transaksi INT UNSIGNED NOT NULL AUTO_INCREMENT,
  kode_booking VARCHAR(20) NOT NULL,
  id_jatah INT UNSIGNED NULL,
  id_mahasiswa INT UNSIGNED NOT NULL,
  id_stok INT UNSIGNED NOT NULL,
  id_admin INT UNSIGNED NULL,
  jumlah_ambil INT UNSIGNED NOT NULL DEFAULT 1,
  tanggal_pengajuan DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  tanggal_penyerahan DATETIME NULL,
  status_pengajuan ENUM('Menunggu', 'Disetujui', 'Ditolak', 'Diserahkan')
    NOT NULL DEFAULT 'Menunggu',
  catatan_admin TEXT NULL,
  PRIMARY KEY (id_transaksi),
  UNIQUE KEY uq_transaksi_kode_booking (kode_booking),
  KEY idx_transaksi_status_tanggal (status_pengajuan, tanggal_pengajuan),
  KEY idx_transaksi_jatah_status (id_jatah, status_pengajuan),
  KEY idx_transaksi_mahasiswa_tanggal (id_mahasiswa, tanggal_pengajuan),
  KEY idx_transaksi_admin (id_admin),
  CONSTRAINT chk_transaksi_jumlah CHECK (jumlah_ambil > 0),
  CONSTRAINT fk_transaksi_jatah FOREIGN KEY (id_jatah)
    REFERENCES jatah_mahasiswa (id_jatah)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_transaksi_mahasiswa FOREIGN KEY (id_mahasiswa)
    REFERENCES mahasiswa (id_mahasiswa)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_transaksi_stok FOREIGN KEY (id_stok)
    REFERENCES stok_seragam (id_stok)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_transaksi_admin FOREIGN KEY (id_admin)
    REFERENCES admin (id_admin)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS migrasi_log (
  nama_migrasi VARCHAR(100) NOT NULL,
  dijalankan_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (nama_migrasi)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS login_attempt (
  id_attempt BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  identifier VARCHAR(50) NOT NULL,
  ip_address VARCHAR(45) NOT NULL,
  attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id_attempt),
  KEY idx_login_attempt_lookup (identifier, ip_address, attempted_at)
) ENGINE=InnoDB;

INSERT IGNORE INTO seragam_katalog (nama_seragam, jenis_seragam, jenis_kelamin, deskripsi) VALUES
  ('Kemeja PDH Kampus', 'Kemeja', 'Unisex', 'Seragam dinas harian kampus'),
  ('Wearpack Praktikum', 'Wearpack', 'Unisex', 'Seragam kegiatan praktikum'),
  ('Kaos Olahraga', 'Kaos', 'Unisex', 'Seragam kegiatan olahraga'),
  ('Jas Almamater', 'Jas', 'Unisex', 'Jas almamater Politeknik Kelapa Sawit CWE');

INSERT IGNORE INTO stok_seragam (id_seragam, ukuran, jumlah_stok)
SELECT k.id_seragam, ukuran.ukuran, 0
FROM seragam_katalog k
JOIN (
  SELECT 'Kemeja PDH Kampus' AS nama_seragam, 'S' AS ukuran UNION ALL
  SELECT 'Kemeja PDH Kampus', 'M' UNION ALL
  SELECT 'Kemeja PDH Kampus', 'L' UNION ALL
  SELECT 'Kemeja PDH Kampus', 'XL' UNION ALL
  SELECT 'Kemeja PDH Kampus', 'XXL' UNION ALL
  SELECT 'Kemeja PDH Kampus', 'XXXL' UNION ALL
  SELECT 'Wearpack Praktikum', 'S' UNION ALL
  SELECT 'Wearpack Praktikum', 'M' UNION ALL
  SELECT 'Wearpack Praktikum', 'L' UNION ALL
  SELECT 'Wearpack Praktikum', 'XL' UNION ALL
  SELECT 'Wearpack Praktikum', 'XXL' UNION ALL
  SELECT 'Wearpack Praktikum', 'XXXL' UNION ALL
  SELECT 'Kaos Olahraga', 'S' UNION ALL
  SELECT 'Kaos Olahraga', 'M' UNION ALL
  SELECT 'Kaos Olahraga', 'L' UNION ALL
  SELECT 'Kaos Olahraga', 'XL' UNION ALL
  SELECT 'Kaos Olahraga', 'XXL' UNION ALL
  SELECT 'Kaos Olahraga', 'XXXL' UNION ALL
  SELECT 'Jas Almamater', 'S' UNION ALL
  SELECT 'Jas Almamater', 'M' UNION ALL
  SELECT 'Jas Almamater', 'L' UNION ALL
  SELECT 'Jas Almamater', 'XL' UNION ALL
  SELECT 'Jas Almamater', 'XXL' UNION ALL
  SELECT 'Jas Almamater', 'XXXL'
) ukuran ON ukuran.nama_seragam = k.nama_seragam;
