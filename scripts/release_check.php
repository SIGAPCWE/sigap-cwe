<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$failures = [];
$passes = [];

function check(bool $condition, string $passMessage, string $failMessage): void
{
    global $failures, $passes;
    if ($condition) {
        $passes[] = $passMessage;
    } else {
        $failures[] = $failMessage;
    }
}

foreach (['mbstring', 'pdo_mysql'] as $extension) {
    check(extension_loaded($extension), 'Ekstensi ' . $extension . ' tersedia.', 'Ekstensi ' . $extension . ' belum tersedia.');
}

$config = require __DIR__ . '/../api/config.php';
foreach (['db_host', 'db_name', 'db_user', 'db_password'] as $key) {
    check(isset($config[$key]) && $config[$key] !== '', 'Konfigurasi ' . $key . ' terisi.', 'Konfigurasi ' . $key . ' belum terisi.');
}
check(empty($config['allow_self_registration']), 'Pendaftaran mandiri dinonaktifkan.', 'Pendaftaran mandiri masih aktif.');
check(!empty($config['force_secure_cookies']), 'Cookie secure dipaksa aktif.', 'Cookie secure belum dipaksa aktif.');

if (!empty($config['db_host']) && !empty($config['db_name']) && !empty($config['db_user'])) {
    try {
        $pdo = new PDO(
            'mysql:host=' . $config['db_host'] . ';dbname=' . $config['db_name'] . ';charset=utf8mb4',
            $config['db_user'],
            $config['db_password'],
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_TIMEOUT => 3,
            ]
        );
        $pdo->query('SELECT 1')->fetchColumn();
        $passes[] = 'Koneksi database berhasil.';

        $requiredTables = [
            'admin',
            'mahasiswa',
            'seragam_katalog',
            'stok_seragam',
            'jatah_mahasiswa',
            'transaksi_pengambilan',
            'login_attempt',
        ];
        foreach ($requiredTables as $table) {
            $exists = $pdo->prepare(
                'SELECT COUNT(*) FROM information_schema.tables
                 WHERE table_schema = :database_name AND table_name = :table_name'
            );
            $exists->execute(['database_name' => $config['db_name'], 'table_name' => $table]);
            check((int) $exists->fetchColumn() === 1, 'Tabel ' . $table . ' tersedia.', 'Tabel ' . $table . ' tidak ditemukan.');
        }

        $adminCount = $pdo->query('SELECT COUNT(*) FROM admin')->fetchColumn();
        check((int) $adminCount > 0, 'Akun admin produksi tersedia.', 'Belum ada akun admin.');

        $stockViolation = $pdo->query(
            "SELECT COUNT(*)
             FROM stok_seragam s
             LEFT JOIN (
               SELECT id_stok, SUM(jumlah_ambil) AS reserved_quantity
               FROM transaksi_pengambilan
               WHERE status_pengajuan IN ('Menunggu', 'Disetujui')
               GROUP BY id_stok
             ) r ON r.id_stok = s.id_stok
             WHERE COALESCE(r.reserved_quantity, 0) > s.jumlah_stok"
        )->fetchColumn();
        check((int) $stockViolation === 0, 'Tidak ada pengajuan aktif yang melewati stok.', 'Ada pengajuan aktif yang melewati stok fisik.');

        $quotaViolation = $pdo->query(
            "SELECT COUNT(*)
             FROM jatah_mahasiswa q
             LEFT JOIN (
               SELECT id_jatah, SUM(jumlah_ambil) AS reserved_quantity
               FROM transaksi_pengambilan
               WHERE status_pengajuan IN ('Menunggu', 'Disetujui')
               GROUP BY id_jatah
             ) r ON r.id_jatah = q.id_jatah
             WHERE q.kuota_terpakai + COALESCE(r.reserved_quantity, 0) > q.kuota_total"
        )->fetchColumn();
        check((int) $quotaViolation === 0, 'Tidak ada kuota aktif yang melewati batas kuota.', 'Ada kuota aktif yang melewati batas kuota.');
    } catch (Throwable $error) {
        $failures[] = 'Database tidak dapat digunakan: ' . $error->getMessage();
    }
}

foreach ($passes as $message) {
    fwrite(STDOUT, "[OK] {$message}\n");
}
foreach ($failures as $message) {
    fwrite(STDERR, "[GAGAL] {$message}\n");
}

exit($failures ? 1 : 0);
