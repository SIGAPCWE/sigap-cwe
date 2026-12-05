<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../api/bootstrap.php';

function prompt(string $label): string
{
    fwrite(STDOUT, $label);
    $value = fgets(STDIN);
    return trim($value === false ? '' : $value);
}

$name = prompt('Nama admin: ');
$username = prompt('Username admin: ');
$password = prompt('Password minimal 12 karakter: ');

if ($name === '' || strlen($name) > 100 || !preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
    fwrite(STDERR, "Nama atau username tidak valid.\n");
    exit(1);
}
if (strlen($password) < 12 || strlen($password) > 72) {
    fwrite(STDERR, "Password harus 12 sampai 72 karakter.\n");
    exit(1);
}

try {
    $statement = database()->prepare(
        'INSERT INTO admin (nama_admin, username_admin, password_admin)
         VALUES (:name, :username, :password)'
    );
    $statement->execute([
        'name' => $name,
        'username' => $username,
        'password' => password_hash($password, PASSWORD_DEFAULT),
    ]);
    fwrite(STDOUT, "Akun admin berhasil dibuat.\n");
} catch (PDOException $error) {
    if ($error->getCode() === '23000') {
        fwrite(STDERR, "Username admin tersebut sudah digunakan.\n");
        exit(1);
    }
    error_log('SIGAP admin creation failed: ' . $error->getMessage());
    fwrite(STDERR, "Akun admin tidak dapat dibuat. Periksa konfigurasi database.\n");
    exit(1);
}
