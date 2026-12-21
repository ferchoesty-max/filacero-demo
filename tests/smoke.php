<?php
declare(strict_types=1);

// Smoke test rápido contra PostgreSQL (sin contraseñas fijas).
require_once dirname(__DIR__) . '/src/bootstrap.php';

$pdo = db();
run_migrations($pdo);

$ok = 0;
$fail = 0;

function smoke_check(string $id, string $desc, callable $fn): void
{
    global $ok, $fail;
    try {
        $fn();
        echo "OK   [$id] $desc\n";
        $ok++;
    } catch (Throwable $ex) {
        echo "FAIL [$id] $desc -> {$ex->getMessage()}\n";
        $fail++;
    }
}

$pdo->exec('TRUNCATE TABLE atenciones, turnos, servicios, operadores, php_sessions, login_attempts, rate_limits RESTART IDENTITY CASCADE');

$ase = create_servicio(['prefijo' => 'ASE', 'nombre' => 'Asesoría Académica', 'descripcion' => 'Tutorías', 'activo' => true]);
$ina = create_servicio(['prefijo' => 'INA', 'nombre' => 'Inactivo', 'descripcion' => '', 'activo' => false]);
$opPass = 'Smoke_' . bin2hex(random_bytes(8));
$opId = create_operador('Operador Smoke', 'op_smoke', $opPass, 'operador', 2, false);

smoke_check('S-01', 'Emisión de folio ASE-001', function () use ($ase): void {
    $t = emitir_turno($ase);
    if ($t['folio'] !== 'ASE-001') {
        throw new RuntimeException('Folio inesperado: ' . $t['folio']);
    }
});

smoke_check('S-02', 'Rechaza servicio inactivo', function () use ($ina): void {
    try {
        emitir_turno($ina);
        throw new RuntimeException('Debió lanzar ReglaNegocioException');
    } catch (ReglaNegocioException) {
    }
});

smoke_check('S-03', 'Llamar -> en_atencion -> atendido y bitácora', function () use ($opId): void {
    $t = llamar_siguiente($opId, 2);
    if ($t === null || $t['estado'] !== 'llamado') {
        throw new RuntimeException('No llamó turno');
    }
    cambiar_estado((int) $t['id'], 'en_atencion', $opId);
    $fin = cambiar_estado((int) $t['id'], 'atendido', $opId);
    if ($fin['estado'] !== 'atendido') {
        throw new RuntimeException('No cerró turno');
    }
});

smoke_check('S-04', 'Métricas del día consistentes', function (): void {
    $m = metricas_del_dia(today());
    if ($m['emitidos'] !== 1 || $m['atendidos'] !== 1) {
        throw new RuntimeException('Conteos inválidos');
    }
});

smoke_check('S-05', 'Bloqueo de login persistente en BD', function (): void {
    $ip = '198.51.100.5';
    for ($i = 0; $i < LOGIN_INTENTOS_MAXIMOS; $i++) {
        registrar_intento_fallido('op_smoke', $ip);
    }
    if (!login_bloqueado('op_smoke', $ip)) {
        throw new RuntimeException('Debió bloquearse');
    }
    limpiar_intentos_login('op_smoke', $ip);
});

smoke_check('S-06', 'Operador demo sin contraseña conocida', function (): void {
    $demo = ensure_demo_operador('operador');
    if (!(bool) $demo['es_demo']) {
        throw new RuntimeException('Falta marca es_demo');
    }
});

echo "\nResultado: $ok OK, $fail FAIL\n";
exit($fail > 0 ? 1 : 0);
