<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$configuredPath = getenv('SIGAP_CONFIG_PATH');
$configPath = $configuredPath === false || $configuredPath === ''
    ? __DIR__ . '/../api/config.php'
    : $configuredPath;
if (!is_file($configPath)) {
    fwrite(STDERR, "Buat api/config.php terlebih dahulu.\n");
    exit(1);
}

$config = require $configPath;
$legacyDatabase = $config['legacy_db_name'] ?? 'sigap';
$targetDatabase = $config['target_db_name'] ?? 'sigap_cwe';
$dsn = 'mysql:host=' . $config['db_host'] . ';charset=utf8mb4';

try {
    $legacy = new PDO(
        $dsn . ';dbname=' . $legacyDatabase,
        $config['db_user'],
        $config['db_password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    $target = new PDO(
        $dsn . ';dbname=' . $targetDatabase,
        $config['db_user'],
        $config['db_password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
} catch (PDOException $error) {
    fwrite(STDERR, "Tidak dapat terhubung ke database lama/baru. Periksa nama database dan hak akses.\n");
    exit(1);
}

$migrationName = 'legacy_sigap_to_cwe_v1';
$alreadyRun = $target->prepare('SELECT COUNT(*) FROM migrasi_log WHERE nama_migrasi = ?');
$alreadyRun->execute([$migrationName]);
if ((int) $alreadyRun->fetchColumn() > 0) {
    fwrite(STDERR, "Migrasi sudah pernah dijalankan; tidak ada data yang diubah.\n");
    exit(1);
}

$programs = [
    'TRPL' => 'Teknologi Rekayasa Perangkat Lunak',
    'TPTP' => 'Teknologi Produksi Tanaman Perkebunan',
    'TPHP' => 'Teknologi Pengolahan Hasil Perkebunan',
    'BD' => 'Budidaya Perkebunan Kelapa Sawit',
    'MANLOG' => 'Manajemen Logistik',
];
$uniformNames = [
    'PDH' => 'Kemeja PDH Kampus',
    'Seragam Praktikum' => 'Wearpack Praktikum',
    'Almamater' => 'Jas Almamater',
];
$studentIds = [];
$adminIds = [];
$uniformIds = [];
$stockIds = [];

try {
    $target->beginTransaction();

    foreach ($legacy->query('SELECT Id_Admin, Nama_Admin, Username, Password FROM admin') as $row) {
        $find = $target->prepare('SELECT id_admin FROM admin WHERE username_admin = ?');
        $find->execute([$row['Username']]);
        $id = $find->fetchColumn();
        if ($id === false) {
            $insert = $target->prepare(
                'INSERT INTO admin (id_admin, nama_admin, username_admin, password_admin) VALUES (?, ?, ?, ?)'
            );
            $insert->execute([$row['Id_Admin'], $row['Nama_Admin'], $row['Username'], $row['Password']]);
            $id = $row['Id_Admin'];
        }
        $adminIds[(int) $row['Id_Admin']] = (int) $id;
    }

    foreach ($legacy->query(
        'SELECT Id_Mahasiswa, NIM, Nama_Mhs, Program_Studi, Kelas, Angkatan, Jenis_Kelamin, Password
         FROM mahasiswa'
    ) as $row) {
        $find = $target->prepare('SELECT id_mahasiswa FROM mahasiswa WHERE nim = ?');
        $find->execute([$row['NIM']]);
        $id = $find->fetchColumn();
        if ($id === false) {
            $insert = $target->prepare(
                'INSERT INTO mahasiswa
                 (id_mahasiswa, nim, nama_mahasiswa, jurusan, kelas, angkatan, jenis_kelamin, password)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $insert->execute([
                $row['Id_Mahasiswa'],
                $row['NIM'],
                $row['Nama_Mhs'],
                $programs[$row['Program_Studi']] ?? $row['Program_Studi'],
                $row['Kelas'],
                $row['Angkatan'],
                $row['Jenis_Kelamin'] === 'Laki-laki' ? 'L' : 'P',
                $row['Password'],
            ]);
            $id = $row['Id_Mahasiswa'];
        }
        $studentIds[(int) $row['Id_Mahasiswa']] = (int) $id;
    }

    foreach ($legacy->query(
        'SELECT Id_Seragam, Nama_Seragam, Jenis_Seragam, Jenis_Kelamin FROM seragam'
    ) as $row) {
        $name = $uniformNames[$row['Nama_Seragam']] ?? $row['Nama_Seragam'];
        $gender = match ($row['Jenis_Kelamin']) {
            'Laki-laki' => 'L',
            'Perempuan' => 'P',
            default => 'Unisex',
        };
        $find = $target->prepare('SELECT id_seragam FROM seragam_katalog WHERE nama_seragam = ?');
        $find->execute([$name]);
        $id = $find->fetchColumn();
        if ($id === false) {
            $insert = $target->prepare(
                'INSERT INTO seragam_katalog (nama_seragam, jenis_seragam, jenis_kelamin)
                 VALUES (?, ?, ?)'
            );
            $insert->execute([$name, $row['Jenis_Seragam'], $gender]);
            $id = $target->lastInsertId();
        } else {
            $update = $target->prepare(
                'UPDATE seragam_katalog SET jenis_seragam = ?, jenis_kelamin = ? WHERE id_seragam = ?'
            );
            $update->execute([$row['Jenis_Seragam'], $gender, $id]);
        }
        $uniformIds[(int) $row['Id_Seragam']] = (int) $id;
    }

    foreach ($legacy->query(
        'SELECT Id_Stok, Id_Seragam, Ukuran, Jumlah_Stok, Status_Aktif FROM stok_seragam'
    ) as $row) {
        if (!isset($uniformIds[(int) $row['Id_Seragam']])) {
            continue;
        }
        $size = $row['Ukuran'] === 'XLL' ? 'XXL' : strtoupper($row['Ukuran']);
        $find = $target->prepare(
            'SELECT id_stok FROM stok_seragam WHERE id_seragam = ? AND ukuran = ?'
        );
        $find->execute([$uniformIds[(int) $row['Id_Seragam']], $size]);
        $id = $find->fetchColumn();
        if ($id === false) {
            $insert = $target->prepare(
                'INSERT INTO stok_seragam (id_seragam, ukuran, jumlah_stok, status_aktif)
                 VALUES (?, ?, ?, ?)'
            );
            $insert->execute([
                $uniformIds[(int) $row['Id_Seragam']],
                $size,
                $row['Jumlah_Stok'],
                (int) $row['Status_Aktif'] === 1 ? 'Aktif' : 'Nonaktif',
            ]);
            $id = $target->lastInsertId();
        } else {
            $update = $target->prepare(
                'UPDATE stok_seragam SET jumlah_stok = ?, status_aktif = ? WHERE id_stok = ?'
            );
            $update->execute([
                $row['Jumlah_Stok'],
                (int) $row['Status_Aktif'] === 1 ? 'Aktif' : 'Nonaktif',
                $id,
            ]);
        }
        $stockIds[(int) $row['Id_Stok']] = (int) $id;
    }

    foreach ($legacy->query(
        'SELECT Id_Jatah, Id_Mahasiswa, Id_Seragam, Kuota_Total, Kuota_Terpakai, Tahun_Ajaran
         FROM jatah_mahasiswa'
    ) as $row) {
        if (!isset($studentIds[(int) $row['Id_Mahasiswa']], $uniformIds[(int) $row['Id_Seragam']])) {
            continue;
        }
        $insert = $target->prepare(
            'INSERT INTO jatah_mahasiswa
             (id_jatah, id_mahasiswa, id_seragam, kuota_total, kuota_terpakai, tahun_ajaran)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $insert->execute([
            $row['Id_Jatah'],
            $studentIds[(int) $row['Id_Mahasiswa']],
            $uniformIds[(int) $row['Id_Seragam']],
            $row['Kuota_Total'],
            $row['Kuota_Terpakai'],
            $row['Tahun_Ajaran'],
        ]);
    }

    $detailQuery = $legacy->query(
        'SELECT p.Id_Pengambilan, p.Id_Mahasiswa, p.Id_Jatah, p.Id_Admin,
                p.Kode_Pengambilan, p.Status, p.Stok_Dikurangi, p.Tanggal_Pengambilan,
                p.Dibuat_Pada, j.Tanggal AS Jadwal_Tanggal, j.Jam_Mulai, j.Jam_Selesai,
                d.Id_Detail, d.Id_Stok, d.Jumlah,
                (SELECT COUNT(*) FROM detail_pengambilan d2
                 WHERE d2.Id_Pengambilan = p.Id_Pengambilan) AS Detail_Count
         FROM bukti_transaksi_pengambilan p
         JOIN jadwal j ON j.Id_Jadwal = p.Id_Jadwal
         JOIN detail_pengambilan d ON d.Id_Pengambilan = p.Id_Pengambilan
         ORDER BY p.Id_Pengambilan, d.Id_Detail'
    );
    $insertTransaction = $target->prepare(
        'INSERT INTO transaksi_pengambilan
         (kode_booking, id_jatah, id_mahasiswa, id_stok, id_admin, jumlah_ambil,
          tanggal_pengajuan, tanggal_penyerahan, status_pengajuan, catatan_admin)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $restoreStock = $target->prepare(
        'UPDATE stok_seragam SET jumlah_stok = jumlah_stok + ? WHERE id_stok = ?'
    );
    $migratedTransactions = 0;
    foreach ($detailQuery as $row) {
        if (!isset($studentIds[(int) $row['Id_Mahasiswa']], $stockIds[(int) $row['Id_Stok']])) {
            continue;
        }
        $quotaId = $row['Id_Jatah'] === null ? null : (int) $row['Id_Jatah'];
        $adminId = $row['Id_Admin'] === null ? null : ($adminIds[(int) $row['Id_Admin']] ?? null);
        $status = match ($row['Status']) {
            'siap' => 'Disetujui',
            'selesai' => 'Diserahkan',
            'dibatalkan' => 'Ditolak',
            default => 'Menunggu',
        };
        $note = 'Jadwal lama: ' . $row['Jadwal_Tanggal'] . ' ' .
            substr($row['Jam_Mulai'], 0, 5) . '–' . substr($row['Jam_Selesai'], 0, 5);
        if ($row['Status'] === 'dibatalkan') {
            $note .= '. Status lama: dibatalkan.';
        }
        $code = (int) $row['Detail_Count'] === 1
            ? $row['Kode_Pengambilan']
            : sprintf('LEG-%08d-%04d', $row['Id_Pengambilan'], $row['Id_Detail']);
        $values = [
            $code,
            $quotaId,
            $studentIds[(int) $row['Id_Mahasiswa']],
            $stockIds[(int) $row['Id_Stok']],
            $adminId,
            $row['Jumlah'],
            $row['Dibuat_Pada'],
            $row['Tanggal_Pengambilan'],
            $status,
            $note,
        ];
        $insertTransaction->execute($values);
        if ($row['Status'] === 'siap' && (int) $row['Stok_Dikurangi'] === 1) {
            $restoreStock->execute([$row['Jumlah'], $stockIds[(int) $row['Id_Stok']]]);
        }
        $migratedTransactions++;
    }

    $log = $target->prepare('INSERT INTO migrasi_log (nama_migrasi) VALUES (?)');
    $log->execute([$migrationName]);
    $target->commit();
    fwrite(STDOUT, "Migrasi selesai. Mahasiswa, admin, katalog, stok, jatah, dan transaksi lama dipertahankan.\n");
    fwrite(STDOUT, "Transaksi yang dipindahkan: {$migratedTransactions}. Database lama tidak diubah.\n");
} catch (Throwable $error) {
    if ($target->inTransaction()) {
        $target->rollBack();
    }
    error_log('SIGAP CWE migration failed: ' . $error->getMessage());
    fwrite(STDERR, "Migrasi dibatalkan; data pada database lama tidak diubah. Periksa log PHP untuk detail teknis.\n");
    exit(1);
}
