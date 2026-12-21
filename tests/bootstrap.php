<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

function reset_test_db(): void
{
    $pdo = db();
    $pdo->exec('TRUNCATE TABLE atenciones, turnos, servicios, operadores, php_sessions, login_attempts, rate_limits RESTART IDENTITY CASCADE');
}
