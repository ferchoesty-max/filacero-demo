<?php
declare(strict_types=1);

$tz = getenv('APP_TZ') ?: 'America/Mexico_City';
date_default_timezone_set($tz);

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/servicios.php';
require_once __DIR__ . '/pantalla.php';
require_once __DIR__ . '/turnos.php';
require_once __DIR__ . '/atencion.php';
require_once __DIR__ . '/metricas.php';

if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header_remove('X-Powered-By');
    header('X-Frame-Options: DENY');
}

if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    $isHttps = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_set_save_handler(new PgSessionHandler(db(), 1800), true);
    session_name('FILACERO_SID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => $isHttps,
    ]);
    session_start();
}
