<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

$user = require_user('admin');
$pdo = database();
$method = $_SERVER['REQUEST_METHOD'] ?? '';

function manage_id(array $data, string $key, string $label): int
{
    $value = filter_var($data[$key] ?? null, FILTER_VALIDATE_INT);
    if ($value === false || $value < 1) {
        respond(['error' => $label . ' tidak valid.'], 422);
    }
    return $value;
}

function manage_failure(PDOException $error): void
{
    if ($error->getCode() === '23000') {
        respond(['error' => 'Data masih digunakan atau melanggar aturan unik. Periksa kembali isian.'], 409);
    }
    error_log('SIGAP admin data operation failed: ' . $error->getMessage());
    respond(['error' => 'Data belum dapat disimpan. Silakan coba kembali.'], 500);
}

if ($method === 'GET') {
    $students = $pdo->query(
        'SELECT id_mahasiswa AS id, nim, nama_mahasiswa AS name, jurusan AS program,
                kelas AS class, angkatan AS cohort, jenis_kelamin AS gender
         FROM mahasiswa ORDER BY nama_mahasiswa, nim'
    )->fetchAll();
    $uniforms = $pdo->query(
        'SELECT id_seragam AS id, nama_seragam AS name, jenis_seragam AS type,
                jenis_kelamin AS gender, deskripsi AS description
         FROM seragam_katalog ORDER BY nama_seragam'
    )->fetchAll();
    $stocks = $pdo->query(
        'SELECT s.id_stok AS id, s.id_seragam AS uniformId, k.nama_seragam AS uniform,
                s.ukuran AS size, s.jumlah_stok AS quantity, s.status_aktif AS status,
                (s.jumlah_stok < 5) AS lowStock
         FROM stok_seragam s JOIN seragam_katalog k ON k.id_seragam = s.id_seragam
         ORDER BY k.nama_seragam, s.ukuran'
    )->fetchAll();
    $quotas = $pdo->query(
        "SELECT q.id_jatah AS id, q.id_mahasiswa AS studentId, m.nim,
                m.nama_mahasiswa AS student, m.jurusan AS program, m.kelas AS class,
                m.angkatan AS cohort, q.id_seragam AS uniformId, k.nama_seragam AS uniform,
                q.kuota_total AS total, q.kuota_terpakai AS used,
                COALESCE(SUM(CASE WHEN t.status_pengajuan IN ('Menunggu', 'Disetujui')
                                  THEN t.jumlah_ambil ELSE 0 END), 0) AS reserved,
                q.tahun_ajaran AS year
         FROM jatah_mahasiswa q
         JOIN mahasiswa m ON m.id_mahasiswa = q.id_mahasiswa
         JOIN seragam_katalog k ON k.id_seragam = q.id_seragam
         LEFT JOIN transaksi_pengambilan t ON t.id_jatah = q.id_jatah
         GROUP BY q.id_jatah, q.id_mahasiswa, m.nim, m.nama_mahasiswa, m.jurusan,
                  m.kelas, m.angkatan, q.id_seragam, k.nama_seragam,
                  q.kuota_total, q.kuota_terpakai, q.tahun_ajaran
         ORDER BY q.tahun_ajaran DESC, m.nama_mahasiswa, k.nama_seragam"
    )->fetchAll();
    $summary = $pdo->query(
        "SELECT
           COALESCE(SUM(CASE WHEN status_aktif = 'Aktif' THEN jumlah_stok ELSE 0 END), 0) AS availableStock,
           (SELECT COUNT(*) FROM transaksi_pengambilan WHERE status_pengajuan = 'Menunggu') AS waiting,
           (SELECT COUNT(*) FROM transaksi_pengambilan WHERE status_pengajuan = 'Disetujui') AS approved,
           (SELECT COALESCE(SUM(jumlah_ambil), 0) FROM transaksi_pengambilan
            WHERE status_pengajuan = 'Diserahkan') AS delivered,
           (SELECT COUNT(*) FROM stok_seragam
            WHERE status_aktif = 'Aktif' AND jumlah_stok < 5) AS lowStockCount
         FROM stok_seragam"
    )->fetch();

    foreach ($stocks as &$stock) {
        $stock['id'] = (int) $stock['id'];
        $stock['uniformId'] = (int) $stock['uniformId'];
        $stock['quantity'] = (int) $stock['quantity'];
        $stock['lowStock'] = (bool) $stock['lowStock'];
    }
    unset($stock);
    foreach ($quotas as &$quota) {
        foreach (['id', 'studentId', 'uniformId', 'total', 'used', 'reserved'] as $field) {
            $quota[$field] = (int) $quota[$field];
        }
    }
    unset($quota);
    foreach ($summary as &$value) {
        $value = (int) $value;
    }
    unset($value);

    respond([
        'academicYear' => active_academic_year(),
        'students' => $students,
        'uniforms' => $uniforms,
        'stocks' => $stocks,
        'quotas' => $quotas,
        'summary' => $summary,
    ]);
}

if ($method !== 'POST') {
    header('Allow: GET, POST');
    respond(['error' => 'Metode request tidak didukung.'], 405);
}

$data = request_data();
require_csrf($data);
$action = $data['action'] ?? '';

try {
    if ($action === 'student.save') {
        $id = isset($data['id']) && $data['id'] !== '' ? manage_id($data, 'id', 'ID mahasiswa') : null;
        $nim = clean_text($data['nim'] ?? null, 20, 'NIM');
        $name = clean_text($data['name'] ?? null, 100, 'Nama');
        $program = clean_text($data['program'] ?? null, 100, 'Jurusan');
        $class = clean_text($data['class'] ?? null, 20, 'Kelas');
        $cohort = clean_text($data['cohort'] ?? null, 4, 'Angkatan');
        $gender = $data['gender'] ?? '';
        $password = $data['password'] ?? '';
        if (!preg_match('/^[A-Za-z0-9._-]{3,20}$/', $nim)) {
            respond(['error' => 'Format NIM tidak valid.'], 422);
        }
        if (!preg_match('/^(19|20|21)\d{2}$/', $cohort)) {
            respond(['error' => 'Angkatan harus berupa tahun empat digit.'], 422);
        }
        if (!in_array($gender, ['L', 'P'], true)) {
            respond(['error' => 'Jenis kelamin tidak valid.'], 422);
        }
        if (!is_string($password) ||
            (($id === null || $password !== '') && (strlen($password) < 8 || strlen($password) > 72))) {
            respond(['error' => 'Password wajib minimal 8 karakter untuk akun baru.'], 422);
        }

        if ($id === null) {
            $statement = $pdo->prepare(
                'INSERT INTO mahasiswa
                 (nim, nama_mahasiswa, jurusan, kelas, angkatan, jenis_kelamin, password)
                 VALUES (:nim, :name, :program, :class, :cohort, :gender, :password)'
            );
            $values = [
                'nim' => $nim, 'name' => $name, 'program' => $program, 'class' => $class,
                'cohort' => $cohort, 'gender' => $gender,
                'password' => password_hash($password, PASSWORD_DEFAULT),
            ];
        } else {
            $sql = 'UPDATE mahasiswa SET nim = :nim, nama_mahasiswa = :name, jurusan = :program,
                    kelas = :class, angkatan = :cohort, jenis_kelamin = :gender';
            $values = [
                'nim' => $nim, 'name' => $name, 'program' => $program, 'class' => $class,
                'cohort' => $cohort, 'gender' => $gender, 'id' => $id,
            ];
            if ($password !== '') {
                $sql .= ', password = :password';
                $values['password'] = password_hash($password, PASSWORD_DEFAULT);
            }
            $sql .= ' WHERE id_mahasiswa = :id';
            $statement = $pdo->prepare($sql);
        }
        $statement->execute($values);
        respond(['ok' => true]);
    }

    if ($action === 'uniform.save') {
        $id = isset($data['id']) && $data['id'] !== '' ? manage_id($data, 'id', 'ID seragam') : null;
        $name = clean_text($data['name'] ?? null, 100, 'Nama seragam');
        $type = clean_text($data['type'] ?? null, 50, 'Jenis seragam');
        $gender = $data['gender'] ?? '';
        $description = isset($data['description']) && is_string($data['description'])
            ? trim($data['description']) : '';
        if (!in_array($gender, ['L', 'P', 'Unisex'], true)) {
            respond(['error' => 'Kategori pemakai seragam tidak valid.'], 422);
        }
        if (mb_strlen($description) > 2000) {
            respond(['error' => 'Deskripsi maksimal 2.000 karakter.'], 422);
        }
        if ($id === null) {
            $statement = $pdo->prepare(
                'INSERT INTO seragam_katalog (nama_seragam, jenis_seragam, jenis_kelamin, deskripsi)
                 VALUES (:name, :type, :gender, :description)'
            );
        } else {
            $statement = $pdo->prepare(
                'UPDATE seragam_katalog SET nama_seragam = :name, jenis_seragam = :type,
                 jenis_kelamin = :gender, deskripsi = :description WHERE id_seragam = :id'
            );
        }
        $values = ['name' => $name, 'type' => $type, 'gender' => $gender, 'description' => $description];
        if ($id !== null) {
            $values['id'] = $id;
        }
        $statement->execute($values);
        respond(['ok' => true]);
    }

    if ($action === 'stock.save') {
        $id = isset($data['id']) && $data['id'] !== '' ? manage_id($data, 'id', 'ID stok') : null;
        $uniformId = manage_id($data, 'uniformId', 'Seragam');
        $size = strtoupper(clean_text($data['size'] ?? null, 5, 'Ukuran'));
        $quantity = filter_var($data['quantity'] ?? null, FILTER_VALIDATE_INT);
        $active = filter_var($data['active'] ?? true, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if (!in_array($size, ['S', 'M', 'L', 'XL', 'XXL', 'XXXL'], true)) {
            respond(['error' => 'Ukuran harus S, M, L, XL, XXL, atau XXXL.'], 422);
        }
        if ($quantity === false || $quantity < 0 || $active === null) {
            respond(['error' => 'Jumlah stok atau status tidak valid.'], 422);
        }
        if ($id === null) {
            $statement = $pdo->prepare(
                'INSERT INTO stok_seragam (id_seragam, ukuran, jumlah_stok, status_aktif)
                 VALUES (:uniform_id, :size, :quantity, :active)'
            );
        } else {
            $statement = $pdo->prepare(
                'UPDATE stok_seragam SET id_seragam = :uniform_id, ukuran = :size,
                 jumlah_stok = :quantity, status_aktif = :active WHERE id_stok = :id'
            );
        }
        $values = [
            'uniform_id' => $uniformId, 'size' => $size, 'quantity' => $quantity,
            'active' => $active ? 'Aktif' : 'Nonaktif',
        ];
        if ($id !== null) {
            $values['id'] = $id;
        }
        $statement->execute($values);
        respond(['ok' => true]);
    }

    if ($action === 'stock.restock') {
        $stockId = manage_id($data, 'id', 'ID stok');
        $amount = filter_var($data['amount'] ?? null, FILTER_VALIDATE_INT);
        if ($amount === false || $amount < 1 || $amount > 100000) {
            respond(['error' => 'Jumlah restock harus antara 1 dan 100.000.'], 422);
        }
        $statement = $pdo->prepare(
            "UPDATE stok_seragam SET jumlah_stok = jumlah_stok + :amount
             WHERE id_stok = :id AND status_aktif = 'Aktif'"
        );
        $statement->execute(['amount' => $amount, 'id' => $stockId]);
        if ($statement->rowCount() !== 1) {
            respond(['error' => 'Stok tidak ditemukan atau sedang nonaktif.'], 409);
        }
        respond(['ok' => true]);
    }

    if ($action === 'quota.save') {
        $id = isset($data['id']) && $data['id'] !== '' ? manage_id($data, 'id', 'ID jatah') : null;
        $studentId = manage_id($data, 'studentId', 'Mahasiswa');
        $uniformId = manage_id($data, 'uniformId', 'Seragam');
        $total = filter_var($data['total'] ?? null, FILTER_VALIDATE_INT);
        $year = clean_text($data['year'] ?? null, 20, 'Tahun ajaran');
        if ($total === false || $total < 1 || !preg_match('/^\d{4}\/\d{4}$/', $year) ||
            (int) substr($year, 5, 4) !== (int) substr($year, 0, 4) + 1) {
            respond(['error' => 'Kuota atau tahun ajaran tidak valid.'], 422);
        }
        $pdo->beginTransaction();
        $used = 0;
        $activeQuantity = 0;
        if ($id !== null) {
            $existing = $pdo->prepare(
                'SELECT kuota_terpakai FROM jatah_mahasiswa WHERE id_jatah = :id FOR UPDATE'
            );
            $existing->execute(['id' => $id]);
            $usedValue = $existing->fetchColumn();
            if ($usedValue === false) {
                $pdo->rollBack();
                respond(['error' => 'Jatah tidak ditemukan.'], 404);
            }
            $used = (int) $usedValue;
            $active = $pdo->prepare(
                "SELECT COALESCE(SUM(jumlah_ambil), 0) FROM transaksi_pengambilan
                 WHERE id_jatah = :id AND status_pengajuan IN ('Menunggu', 'Disetujui')"
            );
            $active->execute(['id' => $id]);
            $activeQuantity = (int) $active->fetchColumn();
        }
        if ($total < $used + $activeQuantity) {
            $pdo->rollBack();
            respond(['error' => 'Kuota tidak boleh lebih kecil dari kuota terpakai dan pengajuan aktif.'], 409);
        }
        if ($id === null) {
            $statement = $pdo->prepare(
                'INSERT INTO jatah_mahasiswa
                 (id_mahasiswa, id_seragam, kuota_total, tahun_ajaran)
                 VALUES (:student_id, :uniform_id, :total, :year)'
            );
        } else {
            $statement = $pdo->prepare(
                'UPDATE jatah_mahasiswa SET id_mahasiswa = :student_id, id_seragam = :uniform_id,
                 kuota_total = :total, tahun_ajaran = :year WHERE id_jatah = :id'
            );
        }
        $values = [
            'student_id' => $studentId, 'uniform_id' => $uniformId,
            'total' => $total, 'year' => $year,
        ];
        if ($id !== null) {
            $values['id'] = $id;
        }
        $statement->execute($values);
        $pdo->commit();
        respond(['ok' => true]);
    }

    if ($action === 'quota.generate') {
        $uniformId = manage_id($data, 'uniformId', 'Seragam');
        $total = filter_var($data['total'] ?? null, FILTER_VALIDATE_INT);
        $year = clean_text($data['year'] ?? null, 20, 'Tahun ajaran');
        if ($total === false || $total < 1 || !preg_match('/^\d{4}\/\d{4}$/', $year) ||
            (int) substr($year, 5, 4) !== (int) substr($year, 0, 4) + 1) {
            respond(['error' => 'Kuota atau tahun ajaran tidak valid.'], 422);
        }
        $filters = [];
        $params = [];
        foreach (['program' => 'jurusan', 'class' => 'kelas', 'cohort' => 'angkatan'] as $key => $column) {
            if (isset($data[$key]) && trim((string) $data[$key]) !== '') {
                $filters[] = $column . ' = :' . $key;
                $params[$key] = clean_text($data[$key], $key === 'class' ? 20 : 100, $key);
            }
        }
        $query = 'SELECT id_mahasiswa FROM mahasiswa';
        if ($filters) {
            $query .= ' WHERE ' . implode(' AND ', $filters);
        }
        $students = $pdo->prepare($query);
        $students->execute($params);
        $studentIds = array_map('intval', $students->fetchAll(PDO::FETCH_COLUMN));
        if (!$studentIds) {
            respond(['created' => 0, 'skipped' => 0, 'message' => 'Tidak ada mahasiswa yang cocok dengan filter.']);
        }

        $pdo->beginTransaction();
        $insert = $pdo->prepare(
            'INSERT IGNORE INTO jatah_mahasiswa
             (id_mahasiswa, id_seragam, kuota_total, tahun_ajaran)
             VALUES (:student_id, :uniform_id, :total, :year)'
        );
        $created = 0;
        foreach ($studentIds as $studentId) {
            $insert->execute([
                'student_id' => $studentId, 'uniform_id' => $uniformId,
                'total' => $total, 'year' => $year,
            ]);
            $created += $insert->rowCount();
        }
        $pdo->commit();
        respond([
            'created' => $created,
            'skipped' => count($studentIds) - $created,
            'message' => 'Kuota massal selesai.',
        ]);
    }

    if ($action === 'delete') {
        $resource = $data['resource'] ?? '';
        $id = manage_id($data, 'id', 'ID');
        $tables = [
            'student' => ['mahasiswa', 'id_mahasiswa'],
            'uniform' => ['seragam_katalog', 'id_seragam'],
            'stock' => ['stok_seragam', 'id_stok'],
            'quota' => ['jatah_mahasiswa', 'id_jatah'],
        ];
        if (!isset($tables[$resource])) {
            respond(['error' => 'Jenis data yang akan dihapus tidak valid.'], 422);
        }
        [$table, $column] = $tables[$resource];
        $statement = $pdo->prepare("DELETE FROM {$table} WHERE {$column} = :id");
        $statement->execute(['id' => $id]);
        if ($statement->rowCount() !== 1) {
            respond(['error' => 'Data tidak ditemukan.'], 404);
        }
        respond(['ok' => true]);
    }
} catch (PDOException $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    manage_failure($error);
}

respond(['error' => 'Aksi pengelolaan tidak dikenal.'], 400);
