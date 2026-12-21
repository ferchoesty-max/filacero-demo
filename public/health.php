<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/functions.php';
require_once dirname(__DIR__) . '/src/db.php';

header_remove('X-Powered-By');
foreach (security_headers_list(is_https_request()) as $name => $value) {
    header($name . ': ' . $value);
}
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

try {
    $pdo = db();
    ensure_migrations($pdo);
    $ok = (int) $pdo->query('SELECT 1')->fetchColumn() === 1;
    if (!$ok) {
        throw new RuntimeException('Health check inesperado');
    }
    http_response_code(200);
    echo json_encode(['status' => 'ok', 'db' => 'ok']);
} catch (Throwable $ex) {
    error_log('health check error: ' . $ex->getMessage());
    http_response_code(503);
    echo json_encode(['status' => 'error', 'db' => 'unavailable']);
}
