# Kontribusi SIGAP CWE

## Mulai bekerja

1. Clone repository dan buat konfigurasi database lokal.
2. Sinkronkan branch utama:

   ```powershell
   git switch main
   git pull --rebase
   ```

3. Buat branch untuk satu tugas:

   ```powershell
   git switch -c fitur/nama-tugas
   ```

4. Jalankan aplikasi melalui PHP dan uji perubahan.
5. Commit, push, lalu buka Pull Request ke `main`.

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
