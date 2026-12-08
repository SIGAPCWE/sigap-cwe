<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require_method('GET');
$user = require_user('mahasiswa');
$pdo = database();
$year = active_academic_year();

$quotaQuery = $pdo->prepare(
    "SELECT q.id_jatah, q.id_seragam, k.nama_seragam, q.kuota_total, q.kuota_terpakai,
            COALESCE(SUM(CASE WHEN t.status_pengajuan IN ('Menunggu', 'Disetujui')
                              THEN t.jumlah_ambil ELSE 0 END), 0) AS dipesan
     FROM jatah_mahasiswa q
     JOIN seragam_katalog k ON k.id_seragam = q.id_seragam
     LEFT JOIN transaksi_pengambilan t ON t.id_jatah = q.id_jatah
     WHERE q.id_mahasiswa = :student_id AND q.tahun_ajaran = :year
     GROUP BY q.id_jatah, q.id_seragam, k.nama_seragam, q.kuota_total, q.kuota_terpakai
     ORDER BY k.nama_seragam"
);
$quotaQuery->execute(['student_id' => $user['id'], 'year' => $year]);
$quotaRows = $quotaQuery->fetchAll();
$quotas = [];
foreach ($quotaRows as $row) {
    $reserved = (int) $row['dipesan'];
    $used = (int) $row['kuota_terpakai'];
    $quotas[] = [
        'id' => (int) $row['id_jatah'],
        'uniform' => $row['nama_seragam'],
        'total' => (int) $row['kuota_total'],
        'used' => $used,
        'reserved' => $reserved,
        'remaining' => max(0, (int) $row['kuota_total'] - $used - $reserved),
    ];
}

$stockQuery = $pdo->prepare(
    "SELECT s.id_stok, s.id_seragam, s.ukuran, s.jumlah_stok, s.status_aktif,
            k.nama_seragam, k.jenis_seragam, q.id_jatah,
            COALESCE((
              SELECT SUM(t.jumlah_ambil)
              FROM transaksi_pengambilan t
              WHERE t.id_stok = s.id_stok
                AND t.status_pengajuan IN ('Menunggu', 'Disetujui')
            ), 0) AS reserved_quantity,
            EXISTS (
              SELECT 1 FROM transaksi_pengambilan t
              WHERE t.id_jatah = q.id_jatah
                AND t.status_pengajuan IN ('Menunggu', 'Disetujui')
            ) AS has_active_request
     FROM jatah_mahasiswa q
     JOIN seragam_katalog k ON k.id_seragam = q.id_seragam
     LEFT JOIN stok_seragam s ON s.id_seragam = k.id_seragam
     WHERE q.id_mahasiswa = :student_id AND q.tahun_ajaran = :year
       AND (k.jenis_kelamin = 'Unisex' OR k.jenis_kelamin = :gender)
     ORDER BY k.nama_seragam, s.ukuran"
);
$stockQuery->execute([
    'student_id' => $user['id'],
    'year' => $year,
    'gender' => $user['gender'],
]);
$uniforms = [];
foreach ($stockQuery->fetchAll() as $row) {
    $uniforms[] = [
        'stockId' => $row['id_stok'] === null ? null : (int) $row['id_stok'],
        'quotaId' => (int) $row['id_jatah'],
        'name' => $row['nama_seragam'],
        'type' => $row['jenis_seragam'],
        'size' => $row['ukuran'],
        'available' => $row['jumlah_stok'] === null
            ? 0
            : max(0, (int) $row['jumlah_stok'] - (int) $row['reserved_quantity']),
        'active' => $row['status_aktif'] === 'Aktif',
        'hasActiveRequest' => (bool) $row['has_active_request'],
    ];
}

respond([
    'academicYear' => $year,
    'uniforms' => $uniforms,
    'quotas' => $quotas,
]);
