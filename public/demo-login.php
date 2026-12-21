<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

ensure_post_csrf();

if (!check_rate_limit('demo_login:' . client_ip(), 10, 60)) {
    set_flash('Demasiados intentos de acceso demo. Espera un minuto.', 'error');
    redirect('login.php');
}

$rol = input_string($_POST, 'rol', 20);
if (!in_array($rol, ['operador', 'admin'], true)) {
    set_flash('Rol demo inválido.', 'error');
    redirect('login.php');
}

$operador = ensure_demo_operador($rol);
iniciar_sesion($operador);

$etiqueta = $rol === 'admin'
    ? 'Entraste como Admin Demo (solo lectura en configuración y catálogo).'
    : 'Entraste como Operador Demo en Ventanilla ' . $operador['ventanilla'] . '.';
set_flash($etiqueta, 'info');
redirect('panel.php');
