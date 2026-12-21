<?php
declare(strict_types=1);

$tz = getenv('APP_TZ') ?: 'America/Mexico_City';
date_default_timezone_set($tz);

ini_set('expose_php', '0');

require_once dirname(__DIR__) . '/src/functions.php';
require_once dirname(__DIR__) . '/src/db.php';
require_once dirname(__DIR__) . '/src/auth.php';
require_once dirname(__DIR__) . '/src/servicios.php';
require_once dirname(__DIR__) . '/src/turnos.php';
require_once dirname(__DIR__) . '/src/atencion.php';
require_once dirname(__DIR__) . '/src/demo.php';

header_remove('X-Powered-By');
foreach (security_headers_list(is_https_request()) as $name => $value) {
    header($name . ': ' . $value);
}
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$expectedSecret = getenv('CRON_SECRET');
$authHeader = request_authorization_header();
if (!cron_secret_valido($authHeader, is_string($expectedSecret) ? $expectedSecret : null)) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if (!in_array($method, ['GET', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, POST');
    echo json_encode(['error' => 'Method Not Allowed']);
    exit;
}

try {
    ensure_migrations(db());
    $resumen = generar_jornada_demo(true);
    http_response_code(200);
    echo json_encode([
        'status' => 'ok',
        'fecha' => $resumen['fecha'],
        'total' => $resumen['total'],
        'por_estado' => $resumen['por_estado'],
    ]);
} catch (Throwable $ex) {
    error_log('cron-demo error: ' . $ex->getMessage());
    http_response_code(500);
    echo json_encode(['status' => 'error', 'error' => 'No se pudo generar la jornada demo.']);
}
