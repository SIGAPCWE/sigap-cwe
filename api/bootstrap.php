<?php
declare(strict_types=1);

$configuredPath = getenv('SIGAP_CONFIG_PATH');
$configPath = $configuredPath === false || $configuredPath === ''
    ? __DIR__ . '/config.php'
    : $configuredPath;
if (!is_file($configPath)) {
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "Konfigurasi belum ada. Salin api/config.example.php menjadi api/config.php.\n");
        exit(1);
    }
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Konfigurasi server belum dibuat. Salin api/config.example.php menjadi api/config.php.']);
    exit;
}

$config = require $configPath;
foreach (['db_host', 'db_name', 'db_user', 'db_password'] as $requiredKey) {
    if (!array_key_exists($requiredKey, $config) || $config[$requiredKey] === '') {
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, "Konfigurasi database SIGAP belum lengkap.\n");
            exit(1);
        }
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Konfigurasi database SIGAP belum lengkap.']);
        exit;
    }
}
ini_set('display_errors', '0');
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
if (PHP_SAPI !== 'cli') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('X-Frame-Options: DENY');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
        (($isForwardedProto = $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') !== '' &&
            strtolower(trim(explode(',', (string) $isForwardedProto)[0])) === 'https');
    $forceSecureCookies = !empty($config['force_secure_cookies']);
    if ($isHttps || $forceSecureCookies) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps || $forceSecureCookies,
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    session_start();
}

function respond(array $body, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

set_exception_handler(static function (Throwable $error): void {
    error_log('SIGAP unhandled API exception: ' . $error->getMessage());
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(500);
    }
    echo json_encode(['error' => 'Terjadi kesalahan server. Silakan coba kembali atau hubungi administrator.']);
});

function database(): PDO
{
    static $pdo = null;
    global $config;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    try {
        $pdo = new PDO(
            'mysql:host=' . $config['db_host'] . ';dbname=' . $config['db_name'] . ';charset=utf8mb4',
            $config['db_user'],
            $config['db_password'],
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
    } catch (PDOException $error) {
        error_log('SIGAP database connection failed: ' . $error->getMessage());
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, "Database tidak dapat dihubungi. Periksa konfigurasi server.\n");
            exit(1);
        }
        respond(['error' => 'Database tidak dapat dihubungi. Periksa konfigurasi server.'], 500);
    }

    return $pdo;
}

function request_data(): array
{
    $raw = file_get_contents('php://input');
    try {
        $data = json_decode($raw === false ? '' : $raw, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $error) {
        respond(['error' => 'Format data request tidak valid.'], 400);
    }
    if (!is_array($data)) {
        respond(['error' => 'Format data request tidak valid.'], 400);
    }
    return $data;
}

function require_method(string $method): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== $method) {
        header('Allow: ' . $method);
        respond(['error' => 'Metode request tidak didukung.'], 405);
    }
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function require_csrf(array $data): void
{
    $submitted = $data['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!is_string($submitted) || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $submitted)) {
        respond(['error' => 'Sesi keamanan tidak valid. Muat ulang halaman dan coba lagi.'], 403);
    }
}

function require_user(?string $role = null): array
{
    $user = $_SESSION['user'] ?? null;
    if (!is_array($user) || empty($user['id']) || empty($user['role'])) {
        respond(['error' => 'Silakan login kembali.'], 401);
    }
    if ($role !== null && $user['role'] !== $role) {
        respond(['error' => 'Akses tidak diizinkan.'], 403);
    }
    return $user;
}

function clean_text($value, int $maxLength, string $label): string
{
    if (!is_string($value)) {
        respond(['error' => $label . ' wajib diisi.'], 422);
    }
    $value = trim($value);
    if ($value === '' || mb_strlen($value) > $maxLength) {
        respond(['error' => $label . ' wajib diisi dan maksimal ' . $maxLength . ' karakter.'], 422);
    }
    return $value;
}

function active_academic_year(): string
{
    $now = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
    $startYear = (int) $now->format('Y');
    if ((int) $now->format('n') < 7) {
        $startYear--;
    }
    return $startYear . '/' . ($startYear + 1);
}
