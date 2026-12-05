CREATE DATABASE IF NOT EXISTS sigap
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE sigap;

CREATE TABLE IF NOT EXISTS mahasiswa (
  Id_Mahasiswa INT UNSIGNED NOT NULL AUTO_INCREMENT,
  NIM VARCHAR(15) NOT NULL,
  Nama_Mhs VARCHAR(100) NOT NULL,
  Program_Studi ENUM('TRPL', 'TPTP', 'TPHP', 'BD', 'MANLOG') NOT NULL,
  Kelas VARCHAR(30) NOT NULL,
  Angkatan CHAR(4) NOT NULL,
  Jenis_Kelamin ENUM('Laki-laki', 'Perempuan') NOT NULL,
  Email VARCHAR(30) NOT NULL,
  Password VARCHAR(255) NOT NULL,
  Dibuat_Pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (Id_Mahasiswa),
  UNIQUE KEY uq_mahasiswa_nim (NIM),
  UNIQUE KEY uq_mahasiswa_email (Email)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS admin (
  Id_Admin INT UNSIGNED NOT NULL AUTO_INCREMENT,
  Nama_Admin VARCHAR(100) NOT NULL,
  Username VARCHAR(50) NOT NULL,
  Password VARCHAR(255) NOT NULL,
  Dibuat_Pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (Id_Admin),
  UNIQUE KEY uq_admin_username (Username)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS jadwal (
  Id_Jadwal INT UNSIGNED NOT NULL AUTO_INCREMENT,
  Tanggal DATE NOT NULL,
  Jam_Mulai TIME NOT NULL,
  Jam_Selesai TIME NOT NULL,
  Kuota INT UNSIGNED NOT NULL,
  Aktif TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (Id_Jadwal),
  UNIQUE KEY uq_jadwal_sesi (Tanggal, Jam_Mulai, Jam_Selesai),
  CONSTRAINT chk_jadwal_kuota CHECK (Kuota > 0),
  CONSTRAINT chk_jadwal_jam CHECK (Jam_Selesai > Jam_Mulai)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS seragam (
  Id_Seragam INT UNSIGNED NOT NULL AUTO_INCREMENT,
  Nama_Seragam VARCHAR(100) NOT NULL,
  Jenis_Seragam VARCHAR(50) NOT NULL,
  Jenis_Kelamin ENUM('Laki-laki', 'Perempuan', 'Semua') NOT NULL DEFAULT 'Semua',
  PRIMARY KEY (Id_Seragam),
  UNIQUE KEY uq_nama_seragam (Nama_Seragam)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS jatah_mahasiswa (
  Id_Jatah INT UNSIGNED NOT NULL AUTO_INCREMENT,
  Id_Mahasiswa INT UNSIGNED NOT NULL,
  Id_Seragam INT UNSIGNED NOT NULL,
  Kuota_Total INT UNSIGNED NOT NULL,
  Kuota_Terpakai INT UNSIGNED NOT NULL DEFAULT 0,
  Tahun_Ajaran VARCHAR(9) NOT NULL,
  PRIMARY KEY (Id_Jatah),
  UNIQUE KEY uq_jatah_mahasiswa_seragam_tahun (Id_Mahasiswa, Id_Seragam, Tahun_Ajaran),
  KEY idx_jatah_tahun (Tahun_Ajaran),
  CONSTRAINT chk_jatah_total CHECK (Kuota_Total > 0),
  CONSTRAINT chk_jatah_terpakai CHECK (Kuota_Terpakai <= Kuota_Total),
  CONSTRAINT fk_jatah_mahasiswa
    FOREIGN KEY (Id_Mahasiswa) REFERENCES mahasiswa(Id_Mahasiswa)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_jatah_seragam
    FOREIGN KEY (Id_Seragam) REFERENCES seragam(Id_Seragam)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS stok_seragam (
  Id_Stok INT UNSIGNED NOT NULL AUTO_INCREMENT,
  Id_Seragam INT UNSIGNED NOT NULL,
  Ukuran VARCHAR(5) NOT NULL,
  Jumlah_Stok INT UNSIGNED NOT NULL DEFAULT 0,
  Status_Aktif TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (Id_Stok),
  UNIQUE KEY uq_seragam_ukuran (Id_Seragam, Ukuran),
  CONSTRAINT fk_stok_seragam
    FOREIGN KEY (Id_Seragam) REFERENCES seragam(Id_Seragam)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS bukti_transaksi_pengambilan (
  Id_Pengambilan INT UNSIGNED NOT NULL AUTO_INCREMENT,
  Id_Mahasiswa INT UNSIGNED NOT NULL,
  Id_Jadwal INT UNSIGNED NOT NULL,
  Id_Jatah INT UNSIGNED NULL,
  Id_Admin INT UNSIGNED NULL,
  Kode_Pengambilan VARCHAR(20) NOT NULL,
  Status ENUM('menunggu', 'siap', 'selesai', 'dibatalkan') NOT NULL DEFAULT 'menunggu',
  Stok_Dikurangi TINYINT(1) NOT NULL DEFAULT 0,
  Tanggal_Pengambilan DATETIME NULL,
  File_BuktiTransaksi VARCHAR(255) NULL,
  Dibuat_Pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (Id_Pengambilan),
  UNIQUE KEY uq_kode_pengambilan (Kode_Pengambilan),
  KEY idx_pengambilan_mahasiswa (Id_Mahasiswa),
  KEY idx_pengambilan_jadwal_status (Id_Jadwal, Status),
  CONSTRAINT fk_pengambilan_mahasiswa
    FOREIGN KEY (Id_Mahasiswa) REFERENCES mahasiswa(Id_Mahasiswa)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_pengambilan_jadwal
    FOREIGN KEY (Id_Jadwal) REFERENCES jadwal(Id_Jadwal)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_pengambilan_jatah
    FOREIGN KEY (Id_Jatah) REFERENCES jatah_mahasiswa(Id_Jatah)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_pengambilan_admin
    FOREIGN KEY (Id_Admin) REFERENCES admin(Id_Admin)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS detail_pengambilan (
  Id_Detail INT UNSIGNED NOT NULL AUTO_INCREMENT,
  Id_Pengambilan INT UNSIGNED NOT NULL,
  Id_Stok INT UNSIGNED NOT NULL,
  Jumlah INT UNSIGNED NOT NULL DEFAULT 1,
  PRIMARY KEY (Id_Detail),
  UNIQUE KEY uq_detail_item (Id_Pengambilan, Id_Stok),
  KEY idx_detail_stok (Id_Stok),
  CONSTRAINT chk_detail_jumlah CHECK (Jumlah > 0),
  CONSTRAINT fk_detail_pengambilan
    FOREIGN KEY (Id_Pengambilan) REFERENCES bukti_transaksi_pengambilan(Id_Pengambilan)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_detail_stok
    FOREIGN KEY (Id_Stok) REFERENCES stok_seragam(Id_Stok)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

INSERT IGNORE INTO jadwal (Tanggal, Jam_Mulai, Jam_Selesai, Kuota) VALUES
  (DATE_ADD(CURRENT_DATE(), INTERVAL 4 DAY), '08:00:00', '12:00:00', 40),
  (DATE_ADD(CURRENT_DATE(), INTERVAL 5 DAY), '08:00:00', '12:00:00', 40),
  (DATE_ADD(CURRENT_DATE(), INTERVAL 6 DAY), '13:00:00', '16:00:00', 30);

INSERT IGNORE INTO seragam (Nama_Seragam, Jenis_Seragam) VALUES
  ('Almamater', 'Jaket'),
  ('PDH', 'Kemeja'),
  ('Seragam Praktikum', 'Kaos');

INSERT IGNORE INTO stok_seragam (Id_Seragam, Ukuran, Jumlah_Stok)
SELECT s.Id_Seragam, sizes.Ukuran, sizes.Jumlah
FROM seragam s
JOIN (
  SELECT 'Almamater' AS Nama, 'S' AS Ukuran, 30 AS Jumlah UNION ALL
  SELECT 'Almamater', 'M', 50 UNION ALL
  SELECT 'Almamater', 'L', 50 UNION ALL
  SELECT 'Almamater', 'XL', 40 UNION ALL
  SELECT 'Almamater', 'XLL', 20 UNION ALL
  SELECT 'Almamater', 'XXXL', 10 UNION ALL
  SELECT 'PDH', 'S', 30 UNION ALL
  SELECT 'PDH', 'M', 50 UNION ALL
  SELECT 'PDH', 'L', 50 UNION ALL
  SELECT 'PDH', 'XL', 40 UNION ALL
  SELECT 'PDH', 'XLL', 20 UNION ALL
  SELECT 'Seragam Praktikum', 'S', 40 UNION ALL
  SELECT 'Seragam Praktikum', 'M', 60 UNION ALL
  SELECT 'Seragam Praktikum', 'L', 60 UNION ALL
  SELECT 'Seragam Praktikum', 'XL', 50 UNION ALL
  SELECT 'Seragam Praktikum', 'XLL', 30
) AS sizes ON sizes.Nama = s.Nama_Seragam;
