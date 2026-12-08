# SIGAP CWE — Sistem Informasi Pengelolaan Seragam

[![PHP CI](https://github.com/bayuekaputra004-tech/sigap-cwe/actions/workflows/php-ci.yml/badge.svg)](https://github.com/bayuekaputra004-tech/sigap-cwe/actions/workflows/php-ci.yml)

SIGAP mengelola pengajuan, kuota tahunan, stok ukuran, verifikasi, dan penyerahan seragam Politeknik Kelapa Sawit Citra Widya Edukasi. Mahasiswa memakai portal layanan dan kode booking; Admin Logistik mengelola data kampus, memproses pengajuan, mengonfirmasi serah terima, serta mencetak atau mengekspor laporan.

## Teknologi dan kebutuhan

- PHP 8.1+ dengan `PDO`, `pdo_mysql`, dan `mbstring`.
- MySQL 8+ atau MariaDB/InnoDB yang mendukung foreign key dan `CHECK`.
- Apache + PHP atau server PHP untuk uji lokal.
- Browser modern. Bootstrap 5, SweetAlert2, dan DataTables dimuat dari CDN; antarmuka dasar tetap menggunakan CSS proyek.
- XLSX memerlukan ekstensi PHP `zip` dan SimpleXML. CSV dapat digunakan tanpa ekstensi tersebut.

## Kolaborasi tim melalui GitHub

Repository tim: <https://github.com/bayuekaputra004-tech/sigap-cwe>

Repository bersifat privat. Tambahkan anggota tim melalui **GitHub → Settings → Collaborators** atau organisasi pemilik repository, lalu kirim undangan dari akun masing-masing.

### Persiapan laptop anggota tim

1. Pasang Git, PHP 8.1+, MySQL/MariaDB, dan VS Code.
2. Install ekstensi VS Code yang membantu: `PHP Intelephense`, `PHP Debug`, dan `GitLens` bila diperlukan.
3. Clone repository:

   ```powershell
   git clone https://github.com/bayuekaputra004-tech/sigap-cwe.git
   cd sigap-cwe
   code .
   ```

4. Salin `api/config.private.example.php` ke lokasi privat di luar document root. Jangan commit file berisi username/password database.
5. Buat database staging bersama atau database lokal masing-masing:

   ```sql
   CREATE DATABASE sigap_cwe CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```

   Impor `database.sql` dan tambahkan satu admin lokal menggunakan `scripts/create_admin.php`.
6. Jalankan aplikasi dari terminal VS Code:

   ```powershell
   & 'C:\xampp\php\php.exe' -S 127.0.0.1:8000 -t 'C:\path\ke\sigap-cwe'
   ```

   Buka `http://127.0.0.1:8000/sigap.html`.

### Alur branch dan sinkronisasi

- Jangan commit langsung ke branch utama.
- Buat branch per tugas, misalnya `fitur/laporan-bulanan` atau `perbaikan/login-mobile`.
- Sebelum memulai pekerjaan, jalankan `git pull --rebase`.
- Saat selesai, commit perubahan, push branch, lalu buat Pull Request di GitHub.
- Jangan upload kredensial, dump database berisi data mahasiswa, file `.env`, backup, atau konfigurasi privat.
- Uji perubahan secara lokal lalu lakukan review sebelum merge ke branch utama.

### Menyiapkan anggota tim

Pemilik repository dapat mengundang anggota dari GitHub CLI:

```powershell
gh auth login
gh api repos/bayuekaputra004-tech/sigap-cwe/collaborators/USERNAME -X PUT -f permission=push
```

Ganti `USERNAME` dengan username GitHub anggota tim. Undangan harus diterima oleh anggota sebelum repository dapat dikloning sebagai kolaborator. Anggota yang hanya perlu mereview dapat diberi hak `pull`.

### VS Code Live Share

Ekstensi Live Share sudah disiapkan pada perangkat pemilik proyek. Di VS Code:

1. Buka proyek SIGAP.
2. Pilih **Live Share** pada status bar atau Command Palette.
3. Login menggunakan Microsoft atau GitHub.
4. Pilih **Share** untuk membuat sesi dan kirim tautan Live Share kepada anggota tim.

Live Share cocok untuk debugging atau pairing singkat. Gunakan GitHub untuk perubahan berkelanjutan, review, dan riwayat kode.

## Instalasi baru / XAMPP

1. **Backup terlebih dahulu** jika server sudah mempunyai data SIGAP. Jangan mengimpor skema baru ke database operasional lama.
2. Buat database target `sigap_cwe`, lalu impor [database.sql](./database.sql) melalui phpMyAdmin atau MySQL CLI. File tersebut tidak membuat akun admin ber-password bawaan; data stok awal bernilai nol dan harus diisi Admin Logistik.
3. Pada XAMPP, konfigurasi privat di `C:\xampp\private\sigap-config.php` dibaca otomatis oleh `api/config.php`; isi menggunakan akun database khusus aplikasi yang berhak minimum. Pada lingkungan lain, atur `SIGAP_CONFIG_PATH` ke file konfigurasi privat berdasarkan `api/config.example.php`. Jangan bagikan atau unggah konfigurasi berisi kredensial.
4. Dari folder proyek, jalankan server uji lokal:

   ```powershell
   & 'C:\xampp\php\php.exe' -S 127.0.0.1:8000 -t 'C:\path\ke\folder\proyek'
   ```

   Buka `http://127.0.0.1:8000/sigap.html`; jangan membuka halaman langsung melalui `file://`.
5. Buat admin dengan skrip interaktif berikut. Gunakan password unik minimal 12 karakter dan jalankan hanya pada perangkat/terminal tepercaya:

   ```powershell
   & 'C:\xampp\php\php.exe' scripts/create_admin.php
   ```

6. Login sebagai Admin Logistik. Periksa katalog, masukkan stok aktual per ukuran, tambahkan atau impor mahasiswa, lalu buat kuota tahun ajaran yang benar sebelum mahasiswa mengajukan.

## Memindahkan data instalasi lama

Migrasi hanya menyalin data; database `sigap` lama tidak ditulis atau dihapus oleh skrip.

1. Buat backup database lama yang dapat dipulihkan. Uji pemulihan backup lebih dahulu.
2. Buat database target `sigap_cwe` dan impor [database.sql](./database.sql).
3. Pada `api/config.php`, pastikan `db_name` menunjuk target, serta `legacy_db_name` dan `target_db_name` menunjuk database sumber dan target yang benar. Akun database perlu akses baca ke database lama dan baca/tulis ke target.
4. Audit struktur serta jumlah data lama dan periksa skrip [migrate_cwe.php](./scripts/migrate_cwe.php) sebelum menjalankannya. Uji migrasi terhadap salinan backup di staging terlebih dahulu:

   ```powershell
   & 'C:\xampp\php\php.exe' scripts/migrate_cwe.php
   ```

5. Untuk target yang dibuat dengan skema CWE sebelum relasi pemilik transaksi ditambahkan, jalankan `php scripts/repair_cwe_legacy_owners.php`. Skrip hanya memperbaiki database target dan memastikan transaksi lama tetap terhubung ke mahasiswa walaupun belum memiliki jatah.
6. Bandingkan jumlah mahasiswa, katalog, stok, jatah, dan transaksi di sumber dengan target; telusuri data yang tidak terpetakan. Pastikan khususnya kecocokan kolom legacy, status, ukuran, kode booking, kuota, serta pemulihan stok reservasi lama. Jangan melakukan cutover apabila pemeriksaan ini belum selesai.
7. Setelah uji alur dan persetujuan pemilik data, arahkan aplikasi ke target dan pertahankan backup serta database lama sebagai rollback sampai operasional target dinyatakan benar.

**Jangan jalankan migrasi terhadap instalasi operasional tanpa backup dan uji staging.** Skrip melakukan perubahan pada database target dalam satu transaksi dan menolak dijalankan ulang jika catatan migrasi telah ada.

## Pembaruan keamanan untuk instalasi lokal

1. Buat backup database sebelum perubahan dan simpan di lokasi yang tidak dapat diakses web.
2. Pada instalasi XAMPP lokal yang memakai skema SIGAP CWE, jalankan [database-security-upgrade.sql](./database-security-upgrade.sql) satu kali melalui MySQL/phpMyAdmin untuk menambahkan tabel pencatatan percobaan login.
3. API membatasi login menjadi lima percobaan gagal per pasangan akun dan alamat IP dalam 15 menit. Akun yang berhasil login akan menghapus catatan kegagalan pasangan tersebut.
4. Konfigurasi lokal dibaca dari `C:\xampp\private\sigap-config.php`. File credential dan dump backup lokal disimpan di `C:\xampp\private\` dan `C:\xampp\backups\`; jangan unggah atau commit file tersebut.
5. Untuk hosting, jangan gunakan path XAMPP lokal. Tetapkan `SIGAP_CONFIG_PATH` ke file konfigurasi privat di luar document root atau atur environment database lewat panel hosting.

## Alur operasional

1. Admin membuat atau mengimpor data mahasiswa, membuat katalog bila perlu, mengisi jumlah stok, dan menetapkan kuota mahasiswa untuk tahun ajaran aktif.
2. Mahasiswa masuk menggunakan NIM dan password; katalog hanya menampilkan seragam yang sesuai gender dan kuota. Ukuran yang stoknya habis/nonaktif atau mempunyai pengajuan aktif tidak dapat dipilih.
3. Mahasiswa mengajukan jumlah seragam dan menyimpan kode booking `SRG-YYYYMM-...`.
4. Admin mengubah status `Menunggu` menjadi `Disetujui` atau `Ditolak` (alasan wajib). Mahasiswa dapat melihat status, catatan, riwayat, dan mencetak slip untuk pengajuan yang disetujui.
5. Petugas memeriksa kode booking dan barang secara fisik, kemudian mengonfirmasi `Diserahkan`. Pengurangan stok, penambahan kuota terpakai, pencatatan waktu, admin, dan perubahan status dilakukan atomik dalam transaksi database.
6. Admin menyaring laporan menurut tanggal, jurusan, kelas, seragam, dan status. Laporan dapat diekspor CSV atau dicetak/disimpan sebagai PDF dari dialog cetak browser.

CSV impor mahasiswa memakai header berikut (baris pertama), dengan password sementara unik yang disampaikan melalui kanal aman:

```text
nim,nama_mahasiswa,jurusan,kelas,angkatan,jenis_kelamin,password
```

Unggahan maksimal 5 MB dan 1.000 mahasiswa per berkas. Nilai `jenis_kelamin` adalah `L` atau `P` (teks `Laki-laki`/`Perempuan` juga diterima). Impor bersifat satu transaksi: jika ada kesalahan atau NIM duplikat, seluruh batch dibatalkan.

## Hosting dan publikasi

1. Gunakan hosting dengan PHP 8.1+, ekstensi `pdo_mysql` dan `mbstring`, MySQL/MariaDB, HTTPS aktif, serta Apache 2.4 yang mengizinkan `.htaccess`. Jika hosting memakai Nginx, terapkan aturan blokir setara pada konfigurasi Nginx—`.htaccess` tidak dibaca oleh Nginx.
2. Buat database baru dan user database khusus aplikasi. Impor `database.sql`, lalu atur hak minimum user hanya pada schema aplikasi. Jangan mengimpor dump database lama ke hosting publik.
3. Unggah file aplikasi (HTML, `src/`, `api/`, `scripts/`, dan aset gambar) ke document root aplikasi. Sertakan `api/config.php`, yaitu loader tanpa kredensial; jangan unggah dump/backup atau konfigurasi privat. Atur `SIGAP_CONFIG_PATH` ke file konfigurasi PHP di luar document root jika panel mendukung environment variables. Jika tidak, letakkan `sigap-config.php` satu tingkat di atas document root; loader mendeteksinya otomatis. Isi file privat berdasarkan `api/config.private.example.php`.
4. Set `SIGAP_FORCE_SECURE_COOKIES=true` setelah HTTPS sudah aktif. Biarkan `SIGAP_ALLOW_SELF_REGISTRATION=false` untuk produksi kampus; admin membuat akun mahasiswa terverifikasi melalui data master/impor.
5. Buat admin pertama dari CLI tepercaya menggunakan `scripts/create_admin.php` setelah aplikasi membaca konfigurasi privat. Gunakan password acak unik minimal 12 karakter. Jangan membuka skrip administrasi atau menyimpan password awal di chat.
6. Jalankan pemeriksaan pra-publikasi dari CLI: `php scripts/release_check.php`. Nilai pemakaian lokal harus diperbaiki bila ada indikator `[GAGAL]`; pemeriksaan ini membutuhkan konfigurasi database yang aktif.
7. Sebelum DNS/publikasi, uji login admin dan mahasiswa, izin akses, impor, stok/kuota, persetujuan/penolakan, penyerahan atomik, laporan, HTTPS/cookie, backup dan pemulihan pada staging. Isi stok serta kuota operasional kampus sesudah verifikasi data.

### Instalasi khusus cPanel

1. Buat database dan user database khusus melalui cPanel **MySQL Databases**.
2. Berikan seluruh hak aplikasi hanya pada database SIGAP tersebut.
3. Di phpMyAdmin, pilih database SIGAP, kemudian impor `database-cpanel.sql`. File ini tidak berisi `CREATE DATABASE` atau `USE`, sehingga cocok untuk pembatasan akun cPanel.
4. Salin [api/config.private.example.php](./api/config.private.example.php) ke folder privat di luar `public_html`, misalnya `~/private/sigap-config.php`, lalu isi database hosting dan letakkan password unik.
5. Set environment `SIGAP_CONFIG_PATH` ke path absolut tersebut melalui Terminal atau panel environment hosting. Jika panel tidak mendukung environment aplikasi, letakkan file privat yang berisi konfigurasi lengkap di luar document root dan set variable tersebut pada proses PHP yang tersedia.
6. Aktifkan SSL melalui cPanel AutoSSL dan set `SIGAP_FORCE_SECURE_COOKIES=true`.
7. Uji `https://domain-anda/api/health.php`. Respons produksi yang benar adalah `{"status":"ok"}`.

### Instalasi khusus Hostinger

1. Pastikan paket hosting mengaktifkan PHP 8.1+, ekstensi `pdo_mysql` dan `mbstring`, serta database MySQL/MariaDB.
2. Buat database dan user aplikasi dari hPanel. Impor `database-cpanel.sql` melalui phpMyAdmin; berikan user aplikasi akses hanya ke database SIGAP.
3. Unggah paket aplikasi ke document root domain. `api/config.php` adalah loader konfigurasi, bukan file berisi password. Jangan unggah file konfigurasi privat atau backup.
4. Buat `sigap-config.php` di luar document root melalui File Manager hPanel. Jika document root adalah `domains/nama-domain/public_html`, lokasi file yang diharapkan loader adalah `domains/nama-domain/sigap-config.php`. Isi dengan konfigurasi database dari `api/config.private.example.php`.
5. Aktifkan SSL/HTTPS melalui hPanel. Gunakan `force_secure_cookies => true` pada konfigurasi privat setelah SSL aktif.
6. Buat akun Admin pertama melalui SSH/Terminal dengan `php scripts/create_admin.php` dari folder aplikasi. Jika paket hosting tidak menyediakan CLI, jalankan skrip pada mesin tepercaya yang terhubung ke database hosting, lalu hapus skrip admin sementara setelah digunakan.
7. Uji `https://nama-domain/api/health.php`, login admin, dan setiap alur utama sebelum mengarahkan pengguna kampus.

Endpoint pemeriksaan: `api/health.php` mengembalikan status `200` bila konfigurasi dan database dapat digunakan, serta `503` bila tidak dapat digunakan. Gunakan untuk health check hosting; jangan tampilkan endpoint ini untuk data sensitif (respons tidak memuat detail database).

Belum ada target hosting/domain yang dikonfigurasi untuk sesi ini. Karena itu tidak ada perubahan DNS, deployment, atau publikasi internet yang dilakukan.

## Keamanan dan kesiapan publikasi

- PDO menggunakan prepared statement; password disimpan dengan `password_hash()`.
- Session diperbarui saat login, cookie HttpOnly/SameSite, token CSRF untuk perubahan data, dan endpoint memeriksa role.
- Tabel transaksi menyimpan relasi langsung ke mahasiswa sebagai tambahan kompatibilitas migrasi, sehingga transaksi lama yang belum mempunyai jatah tetap dapat ditampilkan dan direkap.
- Akses publik harus menggunakan HTTPS. Pisahkan akun DB aplikasi, batasi haknya pada schema target, simpan konfigurasi di luar document root, lindungi file SQL/backup di web server, serta siapkan backup terjadwal.
- Pendaftaran mandiri dinonaktifkan secara default dan API menolak pembuatan akun publik. Jangan aktifkan `SIGAP_ALLOW_SELF_REGISTRATION` pada layanan kampus kecuali verifikasi keanggotaan mahasiswa sudah tersedia.
- Uji semua alur di staging: login setiap role, izin role, impor, kuota, stok kosong/nonaktif, pengajuan ganda, penolakan dengan alasan, persetujuan, penyerahan dan rollback stok/kuota, pencetakan, ekspor, backup, serta pemulihan.

Jangan menganggap sistem siap produksi hanya karena dapat dibuka di browser. Migrasi, akun admin produksi, HTTPS, backup teruji, stok dan kuota aktual, serta uji penerimaan kampus harus diselesaikan oleh administrator kampus sebelum layanan dibuka.
