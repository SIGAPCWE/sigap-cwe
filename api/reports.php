<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require_user('admin');
require_method('GET');

function report_date(string $value, string $label): ?string
{
    if ($value === '') {
        return null;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    if (!$date || $date->format('Y-m-d') !== $value) {
        respond(['error' => 'Format ' . $label . ' harus YYYY-MM-DD.'], 422);
    }
    return $value;
}

$from = report_date((string) ($_GET['from'] ?? ''), 'tanggal awal');
$to = report_date((string) ($_GET['to'] ?? ''), 'tanggal akhir');
if ($from !== null && $to !== null && $from > $to) {
    respond(['error' => 'Tanggal awal tidak boleh melewati tanggal akhir.'], 422);
}

$conditions = [];
$params = [];
if ($from !== null) {
    $conditions[] = 't.tanggal_pengajuan >= :from_date';
    $params['from_date'] = $from . ' 00:00:00';
}
if ($to !== null) {
    $conditions[] = 't.tanggal_pengajuan < DATE_ADD(:to_date, INTERVAL 1 DAY)';
    $params['to_date'] = $to;
}
foreach ([
    'uniformId' => ['s.id_seragam', 'uniform_id'],
    'program' => ['m.jurusan', 'program'],
    'class' => ['m.kelas', 'class'],
] as $input => [$column, $parameter]) {
    if (isset($_GET[$input]) && trim((string) $_GET[$input]) !== '') {
        $value = trim((string) $_GET[$input]);
        if ($input === 'uniformId') {
            $value = filter_var($value, FILTER_VALIDATE_INT);
            if (!$value || $value < 1) {
                respond(['error' => 'Filter seragam tidak valid.'], 422);
            }
        } else {
            $value = clean_text($value, $input === 'class' ? 20 : 100, $input);
        }
        $conditions[] = $column . ' = :' . $parameter;
        $params[$parameter] = $value;
    }
}
$status = trim((string) ($_GET['status'] ?? ''));
if ($status !== '') {
    if (!in_array($status, ['Menunggu', 'Disetujui', 'Ditolak', 'Diserahkan'], true)) {
        respond(['error' => 'Filter status tidak valid.'], 422);
    }
    $conditions[] = 't.status_pengajuan = :status';
    $params['status'] = $status;
}

$sql = "SELECT t.kode_booking AS code, t.status_pengajuan AS status,
               t.tanggal_pengajuan AS createdAt, t.tanggal_penyerahan AS handedOverAt,
               t.catatan_admin AS note, m.nim, m.nama_mahasiswa AS student,
               m.jurusan AS program, m.kelas AS class, k.nama_seragam AS uniform,
               s.ukuran AS size, t.jumlah_ambil AS quantity
        FROM transaksi_pengambilan t
        LEFT JOIN jatah_mahasiswa q ON q.id_jatah = t.id_jatah
        JOIN mahasiswa m ON m.id_mahasiswa = COALESCE(t.id_mahasiswa, q.id_mahasiswa)
        JOIN stok_seragam s ON s.id_stok = t.id_stok
        JOIN seragam_katalog k ON k.id_seragam = s.id_seragam";
if ($conditions) {
    $sql .= ' WHERE ' . implode(' AND ', $conditions);
}
$sql .= ' ORDER BY t.tanggal_pengajuan DESC, t.id_transaksi DESC';
$statement = database()->prepare($sql);
$statement->execute($params);
$rows = $statement->fetchAll();

$summary = ['total' => count($rows), 'Menunggu' => 0, 'Disetujui' => 0, 'Ditolak' => 0, 'Diserahkan' => 0];
foreach ($rows as &$row) {
    $row['quantity'] = (int) $row['quantity'];
    $summary[$row['status']]++;
}
unset($row);

$stocks = database()->query(
    "SELECT k.nama_seragam AS uniform, s.ukuran AS size, s.jumlah_stok AS quantity,
            s.status_aktif AS status
     FROM stok_seragam s
     JOIN seragam_katalog k ON k.id_seragam = s.id_seragam
     ORDER BY k.nama_seragam, s.ukuran"
)->fetchAll();
foreach ($stocks as &$stock) {
    $stock['quantity'] = (int) $stock['quantity'];
    $stock['low'] = $stock['quantity'] < 5;
}
unset($stock);

respond(['summary' => $summary, 'rows' => $rows, 'stocks' => $stocks]);
