<?php
declare(strict_types=1);

$tz = getenv('APP_TZ') ?: 'America/Mexico_City';
date_default_timezone_set($tz);

ini_set('expose_php', '0');

$autoload = dirname(__DIR__) . '/vendor/autoload.php';
if (is_file($autoload)) {
    require_once $autoload;
}

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/qr.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/servicios.php';
require_once __DIR__ . '/pantalla.php';
require_once __DIR__ . '/turnos.php';
require_once __DIR__ . '/atencion.php';
require_once __DIR__ . '/metricas.php';
require_once __DIR__ . '/demo.php';

if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header_remove('X-Powered-By');
    foreach (security_headers_list(is_https_request()) as $name => $value) {
        header($name . ': ' . $value);
    }
}

const SESSION_IDLE_TIMEOUT = 1800;

if (PHP_SAPI !== 'cli') {
    ensure_migrations(db());
}

if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    session_set_save_handler(new PgSessionHandler(db(), SESSION_IDLE_TIMEOUT), true);
    session_name('FILACERO_SID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => is_https_request(),
    ]);
    session_start();

    $last = (int) ($_SESSION['_last_activity'] ?? 0);
    if ($last > 0 && (time() - $last) > SESSION_IDLE_TIMEOUT) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['_last_activity'] = time();
}
