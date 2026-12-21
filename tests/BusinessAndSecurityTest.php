<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class BusinessAndSecurityTest extends TestCase
{
    private int $aseId;
    private int $conId;
    private int $inactivoId;
    private int $adminId;
    private int $op2Id;
    private int $op3Id;
    private string $adminPass;
    private string $op2Pass;

    protected function setUp(): void
    {
        reset_test_db();
        $this->aseId = create_servicio(['prefijo' => 'ASE', 'nombre' => 'Asesoria Academica', 'descripcion' => 'Tutorias', 'activo' => true]);
        $this->conId = create_servicio(['prefijo' => 'CON', 'nombre' => 'Constancias', 'descripcion' => 'Kardex', 'activo' => true]);
        $this->inactivoId = create_servicio(['prefijo' => 'INA', 'nombre' => 'Inactivo', 'descripcion' => '', 'activo' => false]);

        $this->adminPass = 'Test_' . bin2hex(random_bytes(10));
        $this->op2Pass = 'Test_' . bin2hex(random_bytes(10));
        $op3Pass = 'Test_' . bin2hex(random_bytes(10));

        $this->adminId = create_operador('Admin Test', 'admin_t', $this->adminPass, 'admin', 1, false);
        $this->op2Id = create_operador('Operador 2', 'op2_t', $this->op2Pass, 'operador', 2, false);
        $this->op3Id = create_operador('Operador 3', 'op3_t', $op3Pass, 'operador', 3, false);
    }

    public function testEmitirTurnoGeneratesSequentialUniqueFoliosPerServiceAndDay(): void
    {
        $t1 = emitir_turno($this->aseId, today() . ' 09:00:00');
        $t2 = emitir_turno($this->conId, today() . ' 09:01:00');
        $t3 = emitir_turno($this->aseId, today() . ' 09:02:00');
        $tomorrow = date('Y-m-d', strtotime('+1 day'));
        $t4 = emitir_turno($this->aseId, $tomorrow . ' 08:00:00');

        $this->assertSame('ASE-001', $t1['folio']);
        $this->assertSame('CON-001', $t2['folio']);
        $this->assertSame('ASE-002', $t3['folio']);
        $this->assertSame('ASE-001', $t4['folio']);
        $this->assertSame(1, personas_antes($t3));
    }

    public function testEmitirTurnoRejectsInactiveOrMissingService(): void
    {
        $this->expectException(ReglaNegocioException::class);
        emitir_turno($this->inactivoId);
    }

    public function testStateMachineAndOwnerPermissionsAndBitacora(): void
    {
        $t = emitir_turno($this->aseId);
        $llamado = llamar_siguiente($this->op2Id, 2);
        $this->assertNotNull($llamado);
        $this->assertSame($t['id'], $llamado['id']);
        $this->assertSame('llamado', $llamado['estado']);

        $enAtencion = cambiar_estado((int) $t['id'], 'en_atencion', $this->op2Id);
        $this->assertSame('en_atencion', $enAtencion['estado']);

        $cantSteal = false;
        try {
            cambiar_estado((int) $t['id'], 'atendido', $this->op3Id);
        } catch (ReglaNegocioException) {
            $cantSteal = true;
        }
        $this->assertTrue($cantSteal, 'Another operator must not advance owned turn');

        $atendido = cambiar_estado((int) $t['id'], 'atendido', $this->op2Id);
        $this->assertSame('atendido', $atendido['estado']);

        $logs = db()->prepare('SELECT COUNT(*) FROM atenciones WHERE turno_id = :id');
        $logs->execute([':id' => $t['id']]);
        $this->assertSame(3, (int) $logs->fetchColumn());
    }

    public function testAdminCanCancelOtherOperatorsTurnWithReason(): void
    {
        emitir_turno($this->aseId);
        $llamado = llamar_siguiente($this->op2Id, 2);
        $this->assertNotNull($llamado);

        $cancelado = cambiar_estado((int) $llamado['id'], 'cancelado', $this->adminId, 'No se presento');
        $this->assertSame('cancelado', $cancelado['estado']);
        $this->assertSame('No se presento', $cancelado['motivo_cancelacion']);
    }

    public function testServiciosSearchAndToggleActive(): void
    {
        $encontrados = buscar_servicios('aseso', 1, 10);
        $this->assertCount(1, $encontrados);
        $this->assertSame('ASE', $encontrados[0]['prefijo']);

        $this->assertTrue(set_servicio_activo($this->aseId, false));
        $activos = all_servicios(true);
        $this->assertCount(1, $activos);
        $this->assertSame('CON', $activos[0]['prefijo']);
    }

    public function testMetricasDelDiaCountsAveragesAndInvalidDate(): void
    {
        $t1 = emitir_turno($this->aseId, today() . ' 10:00:00');
        $t2 = emitir_turno($this->conId, today() . ' 10:05:00');
        llamar_siguiente($this->op2Id, 2);
        db()->prepare("UPDATE turnos SET llamado_en = :l, atencion_en = :a, cerrado_en = :c, estado = 'atendido' WHERE id = :id")
            ->execute([
                ':l' => today() . ' 10:02:00',
                ':a' => today() . ' 10:02:30',
                ':c' => today() . ' 10:07:30',
                ':id' => $t1['id'],
            ]);
        cambiar_estado((int) $t2['id'], 'cancelado', $this->adminId, 'Prueba');

        $m = metricas_del_dia(today());
        $this->assertSame(2, $m['emitidos']);
        $this->assertSame(1, $m['atendidos']);
        $this->assertSame(1, $m['cancelados']);
        $this->assertSame(120, $m['espera_promedio']);
        $this->assertSame(300, $m['atencion_promedio']);
        $this->assertCount(1, $m['motivos']);
        $this->assertFalse(fecha_valida('2026-02-30'));
    }

    public function testLoginLockoutPersistsInDatabaseAcrossSessions(): void
    {
        $ip = '203.0.113.10';
        for ($i = 0; $i < LOGIN_INTENTOS_MAXIMOS; $i++) {
            $_SESSION = [];
            $this->assertNull(verificar_credenciales('op2_t', 'wrong_' . $i));
            registrar_intento_fallido('op2_t', $ip);
        }

        $_SESSION = [];
        $this->assertTrue(login_bloqueado('op2_t', $ip));
        $this->assertGreaterThan(0, segundos_bloqueo_restantes('op2_t', $ip));
        $this->assertFalse(login_bloqueado('op2_t', '203.0.113.99'));

        limpiar_intentos_login('op2_t', $ip);
        $this->assertFalse(login_bloqueado('op2_t', $ip));
    }

    public function testCheckRateLimitBlocksAfterThreshold(): void
    {
        $bucket = 'kiosco:test:' . bin2hex(random_bytes(4));
        $this->assertTrue(check_rate_limit($bucket, 3, 60));
        $this->assertTrue(check_rate_limit($bucket, 3, 60));
        $this->assertTrue(check_rate_limit($bucket, 3, 60));
        $this->assertFalse(check_rate_limit($bucket, 3, 60));
    }

    public function testSecurityHeadersIncludeRequiredProtections(): void
    {
        $httpHeaders = security_headers_list(false);
        $this->assertArrayHasKey('X-Content-Type-Options', $httpHeaders);
        $this->assertSame('nosniff', $httpHeaders['X-Content-Type-Options']);
        $this->assertArrayHasKey('X-Frame-Options', $httpHeaders);
        $this->assertArrayHasKey('Referrer-Policy', $httpHeaders);
        $this->assertArrayHasKey('Permissions-Policy', $httpHeaders);
        $this->assertArrayHasKey('Content-Security-Policy', $httpHeaders);
        $csp = $httpHeaders['Content-Security-Policy'];
        $this->assertStringNotContainsString('cdn.jsdelivr.net', $csp);
        $this->assertStringNotContainsString('fonts.googleapis.com', $csp);
        $this->assertStringNotContainsString('fonts.gstatic.com', $csp);
        $this->assertStringNotContainsString('unsafe-eval', $csp);
        $this->assertStringNotContainsString('unsafe-inline', $csp);
        $this->assertArrayNotHasKey('Strict-Transport-Security', $httpHeaders);

        $httpsHeaders = security_headers_list(true);
        $this->assertArrayHasKey('Strict-Transport-Security', $httpsHeaders);
    }

    public function testConcurrentSameOperatorOnlyGetsOneTurn(): void
    {
        emitir_turno($this->aseId);
        emitir_turno($this->aseId);

        $script = sprintf(
            'require %s; try { $t = llamar_siguiente(%d, 2); echo json_encode(["ok" => true, "id" => $t["id"] ?? null]); } catch (ReglaNegocioException $e) { echo json_encode(["ok" => false, "err" => $e->getMessage()]); }',
            var_export(dirname(__DIR__) . '/src/bootstrap.php', true),
            $this->op2Id
        );

        $results = $this->runParallelPhp([$script, $script]);
        $ok = array_values(array_filter($results, static fn(array $r): bool => $r['ok'] === true));
        $err = array_values(array_filter($results, static fn(array $r): bool => $r['ok'] === false));

        $this->assertCount(1, $ok, 'Only one call from the same operator should succeed');
        $this->assertCount(1, $err, 'Second concurrent call must be rejected');
    }

    public function testConcurrentDifferentOperatorsGetDistinctTurnsWithoutErrors(): void
    {
        $t1 = emitir_turno($this->aseId);
        $t2 = emitir_turno($this->aseId);

        $s1 = sprintf(
            'require %s; $t = llamar_siguiente(%d, 2); echo json_encode(["ok" => $t !== null, "id" => $t["id"] ?? null]);',
            var_export(dirname(__DIR__) . '/src/bootstrap.php', true),
            $this->op2Id
        );
        $s2 = sprintf(
            'require %s; $t = llamar_siguiente(%d, 3); echo json_encode(["ok" => $t !== null, "id" => $t["id"] ?? null]);',
            var_export(dirname(__DIR__) . '/src/bootstrap.php', true),
            $this->op3Id
        );

        $results = $this->runParallelPhp([$s1, $s2]);
        $this->assertTrue($results[0]['ok']);
        $this->assertTrue($results[1]['ok']);
        $ids = [(int) $results[0]['id'], (int) $results[1]['id']];
        sort($ids);
        $expected = [(int) $t1['id'], (int) $t2['id']];
        sort($expected);
        $this->assertSame($expected, $ids);
    }

    /**
     * @param list<string> $scripts
     * @return list<array<string, mixed>>
     */
    private function runParallelPhp(array $scripts): array
    {
        $procs = [];
        $pipesList = [];
        foreach ($scripts as $code) {
            $spec = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
            $proc = proc_open([PHP_BINARY, '-r', $code], $spec, $pipes);
            $this->assertIsResource($proc);
            fclose($pipes[0]);
            $procs[] = $proc;
            $pipesList[] = $pipes;
        }

        $out = [];
        foreach ($procs as $i => $proc) {
            $stdout = stream_get_contents($pipesList[$i][1]);
            $stderr = stream_get_contents($pipesList[$i][2]);
            fclose($pipesList[$i][1]);
            fclose($pipesList[$i][2]);
            $exit = proc_close($proc);
            $this->assertSame(0, $exit, 'Child failed: ' . $stderr);
            $decoded = json_decode((string) $stdout, true);
            $this->assertIsArray($decoded, 'Invalid JSON from child: ' . $stdout . ' stderr: ' . $stderr);
            $out[] = $decoded;
        }
        return $out;
    }
}
