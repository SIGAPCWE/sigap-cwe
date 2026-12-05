USE sigap;

-- Jalankan satu kali setelah membuat backup database SIGAP.
ALTER TABLE mahasiswa
  ADD COLUMN Kelas VARCHAR(30) NOT NULL DEFAULT '' AFTER Program_Studi;

ALTER TABLE seragam
  ADD COLUMN Jenis_Kelamin ENUM('Laki-laki', 'Perempuan', 'Semua')
    NOT NULL DEFAULT 'Semua' AFTER Jenis_Seragam;

ALTER TABLE stok_seragam
  ADD COLUMN Status_Aktif TINYINT(1) NOT NULL DEFAULT 1 AFTER Jumlah_Stok;

CREATE TABLE jatah_mahasiswa (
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

ALTER TABLE bukti_transaksi_pengambilan
  ADD COLUMN Id_Jatah INT UNSIGNED NULL AFTER Id_Jadwal,
  ADD COLUMN Stok_Dikurangi TINYINT(1) NOT NULL DEFAULT 0 AFTER Status,
  ADD CONSTRAINT fk_pengambilan_jatah
    FOREIGN KEY (Id_Jatah) REFERENCES jatah_mahasiswa(Id_Jatah)
    ON UPDATE CASCADE ON DELETE RESTRICT;

-- Instalasi lama mengurangi stok saat pengajuan dibuat; tandai riwayat yang masih
-- berjalan supaya stok bisa dikembalikan tepat saat penolakan/pembatalan.
UPDATE bukti_transaksi_pengambilan
SET Stok_Dikurangi = 1
WHERE Status IN ('menunggu', 'siap', 'selesai');
