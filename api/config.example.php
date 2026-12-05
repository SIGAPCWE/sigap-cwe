<?php
declare(strict_types=1);

$environment = static function (string $name, string $fallback): string {
    $value = getenv($name);
    return $value === false || $value === '' ? $fallback : $value;
};

return [
    'db_host' => $environment('SIGAP_DB_HOST', 'localhost'),
    'db_name' => $environment('SIGAP_DB_NAME', 'sigap_cwe'),
    'db_user' => $environment('SIGAP_DB_USER', ''),
    'db_password' => $environment('SIGAP_DB_PASSWORD', ''),
    'legacy_db_name' => $environment('SIGAP_LEGACY_DB_NAME', 'sigap'),
    'target_db_name' => $environment('SIGAP_TARGET_DB_NAME', 'sigap_cwe'),
    'allow_self_registration' => filter_var(
        $environment('SIGAP_ALLOW_SELF_REGISTRATION', 'false'),
        FILTER_VALIDATE_BOOLEAN
    ),
    'force_secure_cookies' => filter_var(
        $environment('SIGAP_FORCE_SECURE_COOKIES', 'false'),
        FILTER_VALIDATE_BOOLEAN
    ),
];
