<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

function nutrition_api_json_exit(int $code, array $body): void
{
    http_response_code($code);
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

$configPath = dirname(__DIR__) . '/config.php';
if (!is_readable($configPath)) {
    nutrition_api_json_exit(503, ['error' => 'api_config_missing', 'hint' => 'Copy api/v1/config.example.php to api/v1/config.php']);
}

require_once $configPath;

if (!defined('NUTRITION_SYNC_API_TOKEN') || NUTRITION_SYNC_API_TOKEN === '' || NUTRITION_SYNC_API_TOKEN === 'REPLACE_WITH_LONG_RANDOM_TOKEN') {
    nutrition_api_json_exit(503, ['error' => 'api_token_not_configured']);
}

$auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
if (!preg_match('/Bearer\s+(\S+)/i', $auth, $m)) {
    nutrition_api_json_exit(401, ['error' => 'unauthorized']);
}
$token = trim($m[1]);
if (!hash_equals(NUTRITION_SYNC_API_TOKEN, $token)) {
    nutrition_api_json_exit(401, ['error' => 'unauthorized']);
}

if (!defined('NUTRITION_SYNC_DB_HOST') || !defined('NUTRITION_SYNC_DB_USER')
    || !defined('NUTRITION_SYNC_DB_PASS') || !defined('NUTRITION_SYNC_DB_NAME')) {
    nutrition_api_json_exit(503, ['error' => 'database_constants_missing']);
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $con = mysqli_connect(
        NUTRITION_SYNC_DB_HOST,
        NUTRITION_SYNC_DB_USER,
        NUTRITION_SYNC_DB_PASS,
        NUTRITION_SYNC_DB_NAME
    );
} catch (mysqli_sql_exception $e) {
    nutrition_api_json_exit(500, ['error' => 'database_connect_failed']);
}

mysqli_set_charset($con, 'utf8mb4');

require_once __DIR__ . '/sync_lib.php';
