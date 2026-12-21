<?php
declare(strict_types=1);

$allowed = [
    'index' => 'index.php',
    'index.php' => 'index.php',
    'ticket' => 'ticket.php',
    'ticket.php' => 'ticket.php',
    'pantalla' => 'pantalla.php',
    'pantalla.php' => 'pantalla.php',
    'pantalla-estado' => 'pantalla-estado.php',
    'pantalla-estado.php' => 'pantalla-estado.php',
    'login' => 'login.php',
    'login.php' => 'login.php',
    'logout' => 'logout.php',
    'logout.php' => 'logout.php',
    'demo-login' => 'demo-login.php',
    'demo-login.php' => 'demo-login.php',
    'panel' => 'panel.php',
    'panel.php' => 'panel.php',
    'turno-accion' => 'turno-accion.php',
    'turno-accion.php' => 'turno-accion.php',
    'servicios' => 'servicios.php',
    'servicios.php' => 'servicios.php',
    'servicio-editar' => 'servicio-editar.php',
    'servicio-editar.php' => 'servicio-editar.php',
    'servicio-estado' => 'servicio-estado.php',
    'servicio-estado.php' => 'servicio-estado.php',
    'metricas' => 'metricas.php',
    'metricas.php' => 'metricas.php',
    'metricas-csv' => 'metricas-csv.php',
    'metricas-csv.php' => 'metricas-csv.php',
    'cron-demo' => 'cron-demo.php',
    'cron-demo.php' => 'cron-demo.php',
    'health' => 'health.php',
    'health.php' => 'health.php',
];

$route = isset($_GET['__route']) && is_string($_GET['__route']) ? trim($_GET['__route'], '/') : 'index';
unset($_GET['__route']);

if (!isset($allowed[$route])) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Not Found';
    exit;
}

$target = $allowed[$route];
$_SERVER['SCRIPT_NAME'] = '/' . $target;
$_SERVER['PHP_SELF'] = '/' . $target;

require dirname(__DIR__) . '/public/' . $target;
