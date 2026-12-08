<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

$user = require_user();
$pdo = database();
$method = $_SERVER['REQUEST_METHOD'] ?? '';

if ($method === 'GET') {
    $sql = "SELECT t.id_transaksi, t.kode_booking, t.jumlah_ambil, t.tanggal_pengajuan,
                   t.tanggal_penyerahan, t.status_pengajuan, t.catatan_admin,
                   m.id_mahasiswa, m.nim, m.nama_mahasiswa, m.jurusan, m.kelas,
                   s.id_stok, s.ukuran, k.nama_seragam, k.jenis_seragam, q.tahun_ajaran
            FROM transaksi_pengambilan t
            LEFT JOIN jatah_mahasiswa q ON q.id_jatah = t.id_jatah
            JOIN mahasiswa m ON m.id_mahasiswa = COALESCE(t.id_mahasiswa, q.id_mahasiswa)
            JOIN stok_seragam s ON s.id_stok = t.id_stok
            JOIN seragam_katalog k ON k.id_seragam = s.id_seragam
            ";
    if ($user['role'] === 'mahasiswa') {
        $sql .= ' WHERE m.id_mahasiswa = :student_id';
    }
    $sql .= ' ORDER BY t.tanggal_pengajuan DESC, t.id_transaksi DESC';
    $statement = $pdo->prepare($sql);
    $statement->execute($user['role'] === 'mahasiswa' ? ['student_id' => $user['id']] : []);

    $records = [];
    foreach ($statement->fetchAll() as $row) {
        $id = (int) $row['id_transaksi'];
        $records[] = [
            'id' => $id,
            'code' => $row['kode_booking'],
            'status' => $row['status_pengajuan'],
            'createdAt' => $row['tanggal_pengajuan'],
            'pickupAt' => $row['tanggal_penyerahan'],
            'note' => $row['catatan_admin'],
            'schedule' => $row['catatan_admin'] ?? '',
            'academicYear' => $row['tahun_ajaran'],
            'student' => [
                'id' => (int) $row['id_mahasiswa'],
                'nim' => $row['nim'],
                'name' => $row['nama_mahasiswa'],
                'program' => $row['jurusan'],
                'class' => $row['kelas'],
            ],
            'items' => [[
                'stockId' => (int) $row['id_stok'],
                'uniform' => $row['nama_seragam'],
                'type' => $row['jenis_seragam'],
                'size' => $row['ukuran'],
                'quantity' => (int) $row['jumlah_ambil'],
            ]],
        ];
    }
    respond(['requests' => $records]);
}

$data = request_data();
require_csrf($data);

if ($method === 'POST') {
    require_user('mahasiswa');
    $stockId = filter_var($data['stockId'] ?? null, FILTER_VALIDATE_INT);
    $quotaId = filter_var($data['quotaId'] ?? null, FILTER_VALIDATE_INT);
    $quantity = filter_var($data['quantity'] ?? 1, FILTER_VALIDATE_INT);
    if (!$stockId || !$quotaId || !$quantity || $quantity < 1 || $quantity > 5) {
        respond(['error' => 'Pilih stok dan kuota yang valid. Jumlah pengambilan harus 1 sampai 5.'], 422);
    }

    try {
        $pdo->beginTransaction();
        $quotaQuery = $pdo->prepare(
            'SELECT id_jatah, id_seragam, kuota_total, kuota_terpakai
             FROM jatah_mahasiswa
             WHERE id_jatah = :id AND id_mahasiswa = :student_id
               AND tahun_ajaran = :year
             FOR UPDATE'
        );
        $quotaQuery->execute([
            'id' => $quotaId,
            'student_id' => $user['id'],
            'year' => active_academic_year(),
        ]);
        $quota = $quotaQuery->fetch();
        if (!$quota || (int) $quota['kuota_total'] - (int) $quota['kuota_terpakai'] < $quantity) {
            $pdo->rollBack();
            respond(['error' => 'Kuota seragam tidak mencukupi.'], 409);
        }

        $activeQuery = $pdo->prepare(
            "SELECT COUNT(*) FROM transaksi_pengambilan
             WHERE id_jatah = :quota_id AND status_pengajuan IN ('Menunggu', 'Disetujui')"
        );
        $activeQuery->execute(['quota_id' => $quotaId]);
        if ((int) $activeQuery->fetchColumn() > 0) {
            $pdo->rollBack();
            respond(['error' => 'Masih ada pengajuan aktif untuk jenis seragam ini. Tunggu sampai selesai atau ditolak sebelum mengajukan lagi.'], 409);
        }

        $stockQuery = $pdo->prepare(
            'SELECT id_stok, id_seragam, jumlah_stok, status_aktif
             FROM stok_seragam WHERE id_stok = :id FOR UPDATE'
        );
        $stockQuery->execute(['id' => $stockId]);
        $stock = $stockQuery->fetch();
        $reservedQuery = $pdo->prepare(
            "SELECT COALESCE(SUM(jumlah_ambil), 0)
             FROM transaksi_pengambilan
             WHERE id_stok = :stock_id
               AND status_pengajuan IN ('Menunggu', 'Disetujui')"
        );
        $reservedQuery->execute(['stock_id' => $stockId]);
        $reservedQuantity = (int) $reservedQuery->fetchColumn();
        if (
            !$stock || (int) $stock['id_seragam'] !== (int) $quota['id_seragam'] ||
            $stock['status_aktif'] !== 'Aktif' ||
            (int) $stock['jumlah_stok'] - $reservedQuantity < $quantity
        ) {
            $pdo->rollBack();
            respond(['error' => 'Stok ukuran tidak aktif atau jumlahnya tidak mencukupi.'], 409);
        }

        $insert = $pdo->prepare(
            "INSERT INTO transaksi_pengambilan
             (kode_booking, id_jatah, id_mahasiswa, id_stok, jumlah_ambil, status_pengajuan)
             VALUES (:code, :quota_id, :student_id, :stock_id, :quantity, 'Menunggu')"
        );
        $insert->execute([
            'code' => 'TMP-' . strtoupper(bin2hex(random_bytes(6))),
            'quota_id' => $quotaId,
            'student_id' => $user['id'],
            'stock_id' => $stockId,
            'quantity' => $quantity,
        ]);
        $transactionId = (int) $pdo->lastInsertId();
        $number = str_pad((string) $transactionId, 4, '0', STR_PAD_LEFT);
        if (strlen($number) > 9) {
            $number = strtoupper(base_convert((string) $transactionId, 10, 36));
        }
        $code = 'SRG-' . (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Ym') . '-' . $number;
        $updateCode = $pdo->prepare(
            'UPDATE transaksi_pengambilan SET kode_booking = :code WHERE id_transaksi = :id'
        );
        $updateCode->execute(['code' => $code, 'id' => $transactionId]);
        $pdo->commit();
        respond(['ok' => true, 'code' => $code, 'id' => $transactionId], 201);
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('SIGAP request creation failed: ' . $error->getMessage());
        respond(['error' => 'Pengajuan belum dapat disimpan. Silakan coba kembali.'], 500);
    }
}

if ($method === 'PATCH') {
    require_user('admin');
    $transactionId = filter_var($data['requestId'] ?? null, FILTER_VALIDATE_INT);
    $newStatus = $data['status'] ?? '';
    $note = isset($data['note']) && is_string($data['note']) ? trim($data['note']) : '';
    if (!$transactionId || !in_array($newStatus, ['Disetujui', 'Ditolak', 'Diserahkan'], true)) {
        respond(['error' => 'Perubahan status tidak valid.'], 422);
    }
    if ($newStatus === 'Ditolak' && $note === '') {
        respond(['error' => 'Alasan penolakan wajib diisi.'], 422);
    }
    if (mb_strlen($note) > 2000) {
        respond(['error' => 'Catatan maksimal 2.000 karakter.'], 422);
    }

    try {
        $pdo->beginTransaction();
        $query = $pdo->prepare(
            'SELECT id_transaksi, id_jatah, id_stok, jumlah_ambil, status_pengajuan
             FROM transaksi_pengambilan WHERE id_transaksi = :id FOR UPDATE'
        );
        $query->execute(['id' => $transactionId]);
        $transaction = $query->fetch();
        if (!$transaction) {
            $pdo->rollBack();
            respond(['error' => 'Pengajuan tidak ditemukan.'], 404);
        }

        $validTransition = match ($transaction['status_pengajuan']) {
            'Menunggu' => in_array($newStatus, ['Disetujui', 'Ditolak'], true),
            'Disetujui' => $newStatus === 'Diserahkan',
            default => false,
        };
        if (!$validTransition) {
            $pdo->rollBack();
            respond(['error' => 'Status pengajuan tidak dapat diubah ke pilihan tersebut.'], 409);
        }

        if ($newStatus === 'Diserahkan') {
            if ($transaction['id_jatah'] === null) {
                $pdo->rollBack();
                respond(['error' => 'Pengajuan lama belum memiliki jatah mahasiswa dan tidak dapat diserahkan.'], 409);
            }
            $stockUpdate = $pdo->prepare(
                "UPDATE stok_seragam
                 SET jumlah_stok = jumlah_stok - :quantity
                 WHERE id_stok = :stock_id AND status_aktif = 'Aktif'
                   AND jumlah_stok >= :required"
            );
            $stockUpdate->execute([
                'quantity' => $transaction['jumlah_ambil'],
                'stock_id' => $transaction['id_stok'],
                'required' => $transaction['jumlah_ambil'],
            ]);
            if ($stockUpdate->rowCount() !== 1) {
                $pdo->rollBack();
                respond(['error' => 'Stok berubah atau tidak mencukupi. Penyerahan tidak dicatat.'], 409);
            }

            $quotaUpdate = $pdo->prepare(
                'UPDATE jatah_mahasiswa
                 SET kuota_terpakai = kuota_terpakai + :quantity
                 WHERE id_jatah = :quota_id
                   AND kuota_terpakai + :required <= kuota_total'
            );
            $quotaUpdate->execute([
                'quantity' => $transaction['jumlah_ambil'],
                'required' => $transaction['jumlah_ambil'],
                'quota_id' => $transaction['id_jatah'],
            ]);
            if ($quotaUpdate->rowCount() !== 1) {
                $pdo->rollBack();
                respond(['error' => 'Kuota tidak mencukupi. Stok dan status transaksi tidak diubah.'], 409);
            }
        }

        $update = $pdo->prepare(
            'UPDATE transaksi_pengambilan
             SET status_pengajuan = :status, id_admin = :admin_id,
                 tanggal_penyerahan = CASE WHEN :delivered = 1 THEN NOW() ELSE tanggal_penyerahan END,
                 catatan_admin = CASE WHEN :note_check <> \'\' THEN :note_value ELSE catatan_admin END
             WHERE id_transaksi = :id'
        );
        $update->execute([
            'status' => $newStatus,
            'admin_id' => $user['id'],
            'delivered' => $newStatus === 'Diserahkan' ? 1 : 0,
            'note_check' => $note,
            'note_value' => $note,
            'id' => $transactionId,
        ]);
        $pdo->commit();
        respond(['ok' => true]);
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('SIGAP request status update failed: ' . $error->getMessage());
        respond(['error' => 'Status pengajuan belum dapat diperbarui. Silakan coba lagi.'], 500);
    }
}

header('Allow: GET, POST, PATCH');
respond(['error' => 'Metode request tidak didukung.'], 405);
