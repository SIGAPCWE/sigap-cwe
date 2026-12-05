USE sigap;

-- Jalankan satu kali pada database SIGAP lama setelah membuat backup.
-- Database lama sebelumnya belum menyimpan status aktif dan waktu pembuatan pengajuan.
ALTER TABLE jadwal
  ADD COLUMN Aktif TINYINT(1) NOT NULL DEFAULT 1;

ALTER TABLE bukti_transaksi_pengambilan
  ADD COLUMN Dibuat_Pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP;

UPDATE admin
SET Username = CONCAT('disabled-', Id_Admin), Password = SHA2(UUID(), 256)
WHERE Username = 'admin' AND Password = SHA2('admin123', 256);

UPDATE mahasiswa
SET NIM = CONCAT('OLD', Id_Mahasiswa),
    Email = CONCAT('old-', Id_Mahasiswa, '@invalid.local'),
    Password = SHA2(UUID(), 256)
WHERE NIM = '2025001'
  AND Email = '2025001@student.ac.id'
  AND Password = SHA2('mahasiswa123', 256);

-- Login akan mengubah hash SHA-256 akun lama menjadi password_hash() saat
-- pemilik akun berhasil login. Akun demo lama dinonaktifkan tanpa menghapus
-- relasi pengajuan; buat akun admin produksi baru dengan scripts/create_admin.php.
