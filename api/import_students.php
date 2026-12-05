<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

require_user('admin');
require_method('POST');
require_csrf($_POST);

function import_error(string $message, int $status = 422): void
{
    respond(['error' => $message], $status);
}

function xlsx_rows(string $path): array
{
    if (!class_exists(ZipArchive::class)) {
        import_error('Dukungan .xlsx memerlukan ekstensi PHP ZipArchive. Aktifkan ekstensi zip atau unggah CSV.');
    }
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        import_error('Berkas Excel tidak dapat dibuka.');
    }
    $shared = [];
    $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
    if ($sharedXml !== false) {
        $xml = simplexml_load_string($sharedXml, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        if ($xml === false) {
            $zip->close();
            import_error('Isi shared strings Excel tidak valid.');
        }
        $ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        foreach ($xml->children($ns)->si as $item) {
            $parts = [];
            foreach ($item->children($ns) as $child) {
                if ($child->getName() === 't') {
                    $parts[] = (string) $child;
                } elseif ($child->getName() === 'r') {
                    $parts[] = (string) $child->children($ns)->t;
                }
            }
            $shared[] = implode('', $parts);
        }
    }

    $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    if ($sheet === false) {
        import_error('Lembar pertama pada Excel tidak ditemukan.');
    }
    $xml = simplexml_load_string($sheet, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
    if ($xml === false) {
        import_error('Lembar Excel tidak valid.');
    }
    $ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    $rows = [];
    foreach ($xml->children($ns)->sheetData->children($ns)->row as $row) {
        $values = [];
        foreach ($row->children($ns)->c as $cell) {
            $reference = (string) $cell['r'];
            preg_match('/^[A-Z]+/', $reference, $match);
            $letters = $match[0] ?? '';
            $index = 0;
            foreach (str_split($letters) as $letter) {
                $index = $index * 26 + ord($letter) - 64;
            }
            $index--;
            $type = (string) $cell['t'];
            $cellChildren = $cell->children($ns);
            if ($type === 's') {
                $values[$index] = $shared[(int) $cellChildren->v] ?? '';
            } elseif ($type === 'inlineStr') {
                $values[$index] = (string) $cellChildren->is->t;
            } else {
                $values[$index] = (string) $cellChildren->v;
            }
        }
        if ($values) {
            ksort($values);
            $rows[] = $values;
        }
    }
    return $rows;
}

if (!isset($_FILES['file']) || !is_array($_FILES['file'])) {
    import_error('Pilih berkas CSV atau Excel.');
}
$file = $_FILES['file'];
if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
    import_error('Unggah berkas gagal. Pilih berkas kembali.');
}
if ((int) $file['size'] < 1 || (int) $file['size'] > 5 * 1024 * 1024) {
    import_error('Ukuran berkas maksimal 5 MB.');
}
$extension = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
if ($extension === 'csv') {
    $handle = fopen($file['tmp_name'], 'rb');
    if ($handle === false) {
        import_error('Berkas CSV tidak dapat dibaca.');
    }
    $rows = [];
    while (($row = fgetcsv($handle, 10000, ',')) !== false) {
        $rows[] = $row;
        if (count($rows) > 1001) {
            fclose($handle);
            import_error('Maksimal 1.000 data mahasiswa per unggahan.');
        }
    }
    fclose($handle);
} elseif ($extension === 'xlsx') {
    $rows = xlsx_rows($file['tmp_name']);
    if (count($rows) > 1001) {
        import_error('Maksimal 1.000 data mahasiswa per unggahan.');
    }
} else {
    import_error('Format berkas harus CSV atau Excel .xlsx.');
}
if (count($rows) < 2) {
    import_error('Berkas harus memiliki satu baris header dan minimal satu data.');
}

$headers = array_map(static function ($value): string {
    $value = trim((string) $value);
    return strtolower(preg_replace('/^\xEF\xBB\xBF/', '', $value));
}, $rows[0]);
$required = ['nim', 'nama_mahasiswa', 'jurusan', 'kelas', 'angkatan', 'jenis_kelamin', 'password'];
$indexes = [];
foreach ($required as $name) {
    $index = array_search($name, $headers, true);
    if ($index === false) {
        import_error('Kolom wajib tidak ditemukan: ' . $name . '.');
    }
    $indexes[$name] = $index;
}

$pdo = database();
$insert = $pdo->prepare(
    'INSERT INTO mahasiswa
     (nim, nama_mahasiswa, jurusan, kelas, angkatan, jenis_kelamin, password)
     VALUES (:nim, :name, :program, :class, :cohort, :gender, :password)'
);
$pdo->beginTransaction();
$inserted = 0;
try {
    foreach (array_slice($rows, 1) as $offset => $row) {
        $line = $offset + 2;
        $values = [];
        foreach ($required as $name) {
            $values[$name] = trim((string) ($row[$indexes[$name]] ?? ''));
        }
        if ($values['nim'] === '' && $values['nama_mahasiswa'] === '') {
            continue;
        }
        if (
            !preg_match('/^[A-Za-z0-9._-]{3,20}$/', $values['nim']) ||
            $values['nama_mahasiswa'] === '' || mb_strlen($values['nama_mahasiswa']) > 100 ||
            $values['jurusan'] === '' || mb_strlen($values['jurusan']) > 100 ||
            $values['kelas'] === '' || mb_strlen($values['kelas']) > 20 ||
            !preg_match('/^(19|20|21)\d{2}$/', $values['angkatan']) ||
            strlen($values['password']) < 8 || strlen($values['password']) > 72
        ) {
            throw new DomainException('Format atau isian tidak valid pada baris ' . $line . '.');
        }
        $gender = strtoupper($values['jenis_kelamin']);
        if (in_array($gender, ['LAKI-LAKI', 'LAKI LAKI'], true)) {
            $gender = 'L';
        } elseif (in_array($gender, ['PEREMPUAN', 'WANITA'], true)) {
            $gender = 'P';
        }
        if (!in_array($gender, ['L', 'P'], true)) {
            throw new DomainException('Jenis kelamin harus L/P pada baris ' . $line . '.');
        }
        $insert->execute([
            'nim' => $values['nim'],
            'name' => $values['nama_mahasiswa'],
            'program' => $values['jurusan'],
            'class' => $values['kelas'],
            'cohort' => $values['angkatan'],
            'gender' => $gender,
            'password' => password_hash($values['password'], PASSWORD_DEFAULT),
        ]);
        $inserted++;
    }
    if ($inserted === 0) {
        throw new DomainException('Berkas tidak berisi data mahasiswa.');
    }
    $pdo->commit();
    respond(['ok' => true, 'inserted' => $inserted]);
} catch (DomainException $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    import_error($error->getMessage());
} catch (PDOException $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($error->getCode() === '23000') {
        import_error('NIM duplikat pada basis data; tidak ada baris yang diimpor.', 409);
    }
    error_log('SIGAP student import failed: ' . $error->getMessage());
    respond(['error' => 'Impor mahasiswa gagal. Tidak ada perubahan yang disimpan.'], 500);
}
