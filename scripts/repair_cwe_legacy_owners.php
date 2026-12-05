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
    fwrite(STDERR, "Tidak dapat terhubung ke database sumber/target. Periksa konfigurasi dan izin.\n");
    exit(1);
}

$column = $target->prepare(
    'SELECT IS_NULLABLE FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = :schema AND TABLE_NAME = \'transaksi_pengambilan\'
       AND COLUMN_NAME = \'id_mahasiswa\''
);
$column->execute(['schema' => $targetDatabase]);
$columnNullable = $column->fetchColumn();
if ($columnNullable === false) {
    $target->exec(
        'ALTER TABLE transaksi_pengambilan
         ADD COLUMN id_mahasiswa INT UNSIGNED NULL AFTER id_jatah'
    );
    $columnNullable = 'YES';
}

$updated = 0;
try {
    if ($columnNullable === 'YES') {
        $studentQuery = $legacy->query('SELECT Id_Mahasiswa, NIM FROM mahasiswa');
        $findStudent = $target->prepare(
            'SELECT id_mahasiswa FROM mahasiswa WHERE nim = :nim'
        );
        $studentIds = [];
        foreach ($studentQuery as $student) {
            $findStudent->execute(['nim' => $student['NIM']]);
            $targetId = $findStudent->fetchColumn();
            if ($targetId !== false) {
                $studentIds[(int) $student['Id_Mahasiswa']] = (int) $targetId;
            }
        }

        $details = $legacy->query(
            'SELECT p.Id_Pengambilan, p.Id_Mahasiswa, p.Kode_Pengambilan, d.Id_Detail,
                    (SELECT COUNT(*) FROM detail_pengambilan d2
                     WHERE d2.Id_Pengambilan = p.Id_Pengambilan) AS Detail_Count
             FROM bukti_transaksi_pengambilan p
             JOIN detail_pengambilan d ON d.Id_Pengambilan = p.Id_Pengambilan
             ORDER BY p.Id_Pengambilan, d.Id_Detail'
        );
        $updateOwner = $target->prepare(
            'UPDATE transaksi_pengambilan
             SET id_mahasiswa = :student_id
             WHERE kode_booking = :code AND id_mahasiswa IS NULL'
        );

        $target->beginTransaction();
        foreach ($details as $row) {
            $legacyStudentId = (int) $row['Id_Mahasiswa'];
            if (!isset($studentIds[$legacyStudentId])) {
                continue;
            }
            $code = (int) $row['Detail_Count'] === 1
                ? $row['Kode_Pengambilan']
                : sprintf('LEG-%08d-%04d', $row['Id_Pengambilan'], $row['Id_Detail']);
            $updateOwner->execute([
                'student_id' => $studentIds[$legacyStudentId],
                'code' => $code,
            ]);
            $updated += $updateOwner->rowCount();
        }

        $unlinked = (int) $target->query(
            'SELECT COUNT(*) FROM transaksi_pengambilan WHERE id_mahasiswa IS NULL'
        )->fetchColumn();
        if ($unlinked > 0) {
            throw new RuntimeException(
                'Ada transaksi target yang tidak dapat dipasangkan dengan data mahasiswa sumber.'
            );
        }
        $target->commit();
    }

    $column->execute(['schema' => $targetDatabase]);
    $columnNullable = $column->fetchColumn();
    if ($columnNullable === 'YES') {
        $target->exec(
            'ALTER TABLE transaksi_pengambilan
             MODIFY COLUMN id_mahasiswa INT UNSIGNED NOT NULL'
        );
    }

    $index = $target->prepare(
        'SELECT COUNT(*) FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = :schema AND TABLE_NAME = \'transaksi_pengambilan\'
           AND INDEX_NAME = \'idx_transaksi_mahasiswa_tanggal\''
    );
    $index->execute(['schema' => $targetDatabase]);
    if ((int) $index->fetchColumn() === 0) {
        $target->exec(
            'ALTER TABLE transaksi_pengambilan
             ADD KEY idx_transaksi_mahasiswa_tanggal (id_mahasiswa, tanggal_pengajuan)'
        );
    }

    $foreignKey = $target->prepare(
        'SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
         WHERE CONSTRAINT_SCHEMA = :schema AND TABLE_NAME = \'transaksi_pengambilan\'
           AND CONSTRAINT_NAME = \'fk_transaksi_mahasiswa\' AND CONSTRAINT_TYPE = \'FOREIGN KEY\''
    );
    $foreignKey->execute(['schema' => $targetDatabase]);
    if ((int) $foreignKey->fetchColumn() === 0) {
        $target->exec(
            'ALTER TABLE transaksi_pengambilan
             ADD CONSTRAINT fk_transaksi_mahasiswa FOREIGN KEY (id_mahasiswa)
             REFERENCES mahasiswa (id_mahasiswa)
             ON UPDATE CASCADE ON DELETE RESTRICT'
        );
    }
    fwrite(STDOUT, "Relasi mahasiswa transaksi sudah terpasang. Pemilik transaksi yang dipulihkan: {$updated}.\n");
} catch (Throwable $error) {
    if ($target->inTransaction()) {
        $target->rollBack();
    }
    error_log('SIGAP legacy transaction owner repair failed: ' . $error->getMessage());
    fwrite(STDERR, "Relasi transaksi belum dapat dipulihkan. Target dapat diperbaiki dan dicoba ulang.\n");
    exit(1);
}
