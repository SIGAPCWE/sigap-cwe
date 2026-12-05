<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

$pdo = database();

function public_user(array $row, string $role): array
{
    $user = [
        'id' => (int) $row['id'],
        'role' => $role,
        'identifier' => $row['identifier'],
        'name' => $row['name'],
    ];
    if ($role === 'mahasiswa') {
        $user['program'] = $row['program'];
        $user['class'] = $row['class'];
        $user['cohort'] = $row['cohort'] ?? null;
        $user['gender'] = $row['gender'];
    }
    return $user;
}

$method = $_SERVER['REQUEST_METHOD'] ?? '';
if ($method === 'GET') {
    $sessionUser = $_SESSION['user'] ?? null;
    $user = null;
    if (is_array($sessionUser) && !empty($sessionUser['id'])) {
        if (($sessionUser['role'] ?? '') === 'admin') {
            $query = $pdo->prepare(
                'SELECT id_admin AS id, username_admin AS identifier, nama_admin AS name
                 FROM admin WHERE id_admin = :id'
            );
            $query->execute(['id' => $sessionUser['id']]);
            $row = $query->fetch();
            if ($row) {
                $user = public_user($row, 'admin');
            }
        } elseif (($sessionUser['role'] ?? '') === 'mahasiswa') {
            $query = $pdo->prepare(
                'SELECT id_mahasiswa AS id, nim AS identifier, nama_mahasiswa AS name,
                        jurusan AS program, kelas AS class, angkatan AS cohort, jenis_kelamin AS gender
                 FROM mahasiswa WHERE id_mahasiswa = :id'
            );
            $query->execute(['id' => $sessionUser['id']]);
            $row = $query->fetch();
            if ($row) {
                $user = public_user($row, 'mahasiswa');
            }
        }
    }
    if ($user === null) {
        unset($_SESSION['user']);
    } else {
        $_SESSION['user'] = $user;
    }
    global $config;
    respond([
        'authenticated' => $user !== null,
        'user' => $user,
        'csrf' => csrf_token(),
        'registrationAllowed' => !empty($config['allow_self_registration']),
    ]);
}

if ($method !== 'POST') {
    header('Allow: GET, POST');
    respond(['error' => 'Metode request tidak didukung.'], 405);
}

$data = request_data();
require_csrf($data);
$action = $data['action'] ?? '';

if ($action === 'logout') {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], '', $params['secure'], $params['httponly']);
    }
    session_destroy();
    respond(['ok' => true]);
}

if ($action === 'login') {
    $role = $data['role'] ?? '';
    $identifier = clean_text($data['identifier'] ?? null, 50, 'NIM/username');
    $password = $data['password'] ?? '';
    if (!is_string($password) || $password === '' || strlen($password) > 1024) {
        respond(['error' => 'Password wajib diisi.'], 422);
    }

    $pdo->exec('DELETE FROM login_attempt WHERE attempted_at < DATE_SUB(NOW(), INTERVAL 30 DAY)');
    $ipAddress = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    $proxyClientIp = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? '';
    if (
        in_array($ipAddress, ['127.0.0.1', '::1'], true) &&
        is_string($proxyClientIp) &&
        filter_var($proxyClientIp, FILTER_VALIDATE_IP) !== false
    ) {
        $ipAddress = $proxyClientIp;
    }
    $ipAddress = substr($ipAddress, 0, 45);
    $recentFailures = $pdo->prepare(
        "SELECT COUNT(*)
         FROM login_attempt
         WHERE identifier = :identifier
           AND ip_address = :ip_address
           AND attempted_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)"
    );
    $recentFailures->execute([
        'identifier' => $identifier,
        'ip_address' => $ipAddress,
    ]);
    if ((int) $recentFailures->fetchColumn() >= 5) {
        respond(['error' => 'Terlalu banyak percobaan login. Coba kembali setelah 15 menit.'], 429);
    }

    if ($role === 'mahasiswa') {
        $query = $pdo->prepare(
            'SELECT id_mahasiswa AS id, nim AS identifier, nama_mahasiswa AS name,
                    jurusan AS program, kelas AS class, angkatan AS cohort, jenis_kelamin AS gender,
                    password AS password_hash
             FROM mahasiswa WHERE nim = :identifier LIMIT 1'
        );
    } elseif ($role === 'admin') {
        $query = $pdo->prepare(
            'SELECT id_admin AS id, username_admin AS identifier, nama_admin AS name,
                    password_admin AS password_hash
             FROM admin WHERE username_admin = :identifier LIMIT 1'
        );
    } else {
        respond(['error' => 'Jenis akun tidak valid.'], 422);
    }

    $query->execute(['identifier' => $identifier]);
    $account = $query->fetch();
    $passwordMatches = $account && password_verify($password, $account['password_hash']);
    $legacyHash = $account ? $account['password_hash'] : '';
    if (!$passwordMatches && is_string($legacyHash) && preg_match('/^[a-f0-9]{64}$/i', $legacyHash)) {
        $passwordMatches = hash_equals(strtolower($legacyHash), hash('sha256', $password));
    }
    if (!$account || !$passwordMatches) {
        $recordFailure = $pdo->prepare(
            'INSERT INTO login_attempt (identifier, ip_address) VALUES (:identifier, :ip_address)'
        );
        $recordFailure->execute([
            'identifier' => $identifier,
            'ip_address' => $ipAddress,
        ]);
        respond(['error' => 'NIM/username atau password tidak sesuai.'], 401);
    }
    if (password_needs_rehash($account['password_hash'], PASSWORD_DEFAULT)) {
        $update = $pdo->prepare(
            $role === 'admin'
                ? 'UPDATE admin SET password_admin = :password WHERE id_admin = :id'
                : 'UPDATE mahasiswa SET password = :password WHERE id_mahasiswa = :id'
        );
        $update->execute([
            'password' => password_hash($password, PASSWORD_DEFAULT),
            'id' => $account['id'],
        ]);
    }

    $clearFailures = $pdo->prepare(
        'DELETE FROM login_attempt WHERE identifier = :identifier AND ip_address = :ip_address'
    );
    $clearFailures->execute([
        'identifier' => $identifier,
        'ip_address' => $ipAddress,
    ]);

    session_regenerate_id(true);
    $_SESSION['user'] = public_user($account, $role);
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    respond(['ok' => true, 'user' => $_SESSION['user'], 'csrf' => $_SESSION['csrf']]);
}

if ($action === 'register') {
    global $config;
    if (empty($config['allow_self_registration'])) {
        respond(['error' => 'Pendaftaran mandiri dinonaktifkan. Hubungi Admin Logistik untuk membuat akun.'], 403);
    }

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
    if (!in_array($gender, ['L', 'P'], true)) {
        respond(['error' => 'Jenis kelamin tidak valid.'], 422);
    }
    if (!preg_match('/^(19|20|21)\d{2}$/', $cohort)) {
        respond(['error' => 'Angkatan harus berupa tahun empat digit.'], 422);
    }
    if (!is_string($password) || strlen($password) < 8 || strlen($password) > 72) {
        respond(['error' => 'Password harus terdiri dari 8 sampai 72 karakter.'], 422);
    }

    try {
        $insert = $pdo->prepare(
            'INSERT INTO mahasiswa
             (nim, nama_mahasiswa, jurusan, kelas, angkatan, jenis_kelamin, password)
             VALUES (:nim, :name, :program, :class, :cohort, :gender, :password)'
        );
        $insert->execute([
            'nim' => $nim,
            'name' => $name,
            'program' => $program,
            'class' => $class,
            'cohort' => $cohort,
            'gender' => $gender,
            'password' => password_hash($password, PASSWORD_DEFAULT),
        ]);
    } catch (PDOException $error) {
        if ($error->getCode() === '23000') {
            respond(['error' => 'NIM sudah terdaftar.'], 409);
        }
        error_log('SIGAP registration failed: ' . $error->getMessage());
        respond(['error' => 'Akun belum dapat dibuat. Silakan coba lagi.'], 500);
    }

    session_regenerate_id(true);
    $_SESSION['user'] = public_user([
        'id' => (int) $pdo->lastInsertId(),
        'identifier' => $nim,
        'name' => $name,
        'program' => $program,
        'class' => $class,
        'cohort' => $cohort,
        'gender' => $gender,
    ], 'mahasiswa');
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    respond(['ok' => true, 'user' => $_SESSION['user'], 'csrf' => $_SESSION['csrf']], 201);
}

respond(['error' => 'Aksi autentikasi tidak dikenal.'], 400);
