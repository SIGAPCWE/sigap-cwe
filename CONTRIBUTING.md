# Kontribusi SIGAP CWE

## Mulai bekerja

1. Pastikan Anda sudah menerima undangan kolaborator GitHub atau memiliki akses read/write.
2. Clone repository dan buat konfigurasi database lokal.

   ```powershell
   git clone https://github.com/bayuekaputra004-tech/sigap-cwe.git
   cd sigap-cwe
   Copy-Item api/config.example.php api/config.php
   ```

3. Konfigurasikan akun database lokal melalui environment atau file privat. Jangan menaruh password di `api/config.php`.
4. Sinkronkan branch utama:

   ```powershell
   git switch main
   git pull --rebase
   ```

5. Buat branch untuk satu tugas:

   ```powershell
   git switch -c fitur/nama-tugas
   ```

6. Jalankan aplikasi melalui PHP dan uji perubahan.
7. Jalankan pemeriksaan yang tersedia sebelum push:

   ```powershell
   php scripts/release_check.php
   php -l api/nama-file.php
   git diff --check
   ```

8. Commit, push, lalu buka Pull Request ke `main`.
9. Jangan merge sendiri jika perubahan belum mendapat review; owner dapat meminta reviewer melalui tab Pull Request.

## Aturan commit

- Gunakan pesan singkat yang menjelaskan hasil perubahan.
- Jangan commit kredensial, konfigurasi privat, dump SQL berisi data, backup, atau file `.env`.
- Pisahkan perubahan tampilan, API, dan database bila dapat dipisahkan.
- Uji semua alur yang terdampak sebelum meminta review.

## Review Pull Request

Setiap Pull Request harus menjelaskan:

- Masalah atau fitur yang diselesaikan.
- File atau modul utama yang berubah.
- Cara pengujian yang dijalankan.
- Dampak terhadap skema atau konfigurasi database.

## Sinkronisasi branch

```powershell
git switch main
git pull --rebase
git switch -c fitur/nama-tugas
```

Selalu gunakan branch terpisah. Jika konflik muncul, selesaikan pada branch tugas dan push ulang sebelum meminta review.
