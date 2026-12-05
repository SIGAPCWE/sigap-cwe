<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function respond(array $body, int $status): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    echo json_encode(['status' => 'method_not_allowed']);
    exit;
}

$configuredPath = getenv('SIGAP_CONFIG_PATH');
$configPath = $configuredPath === false || $configuredPath === ''
    ? __DIR__ . '/config.php'
    : $configuredPath;

if (!is_file($configPath)) {
    http_response_code(503);
    echo json_encode(['status' => 'unavailable']);
    exit;
}

$config = require $configPath;
foreach (['db_host', 'db_name', 'db_user', 'db_password'] as $requiredKey) {
    if (!array_key_exists($requiredKey, $config) || $config[$requiredKey] === '') {
        http_response_code(503);
        echo json_encode(['status' => 'unavailable']);
        exit;
    }
}

try {
    $pdo = new PDO(
        'mysql:host=' . $config['db_host'] . ';dbname=' . $config['db_name'] . ';charset=utf8mb4',
        $config['db_user'],
        $config['db_password'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => 3,
        ]
    );
    $pdo->query('SELECT 1')->fetchColumn();
    respond(['status' => 'ok'], 200);
} catch (Throwable $error) {
    error_log('SIGAP health check failed: ' . $error->getMessage());
    respond(['status' => 'unavailable'], 503);
}
