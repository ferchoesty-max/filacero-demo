<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class DemoAndCronTest extends TestCase
{
    /** @var resource|null */
    private static $serverProc = null;
    private static string $baseUrl = '';
    private static string $cronSecret = '';

    public static function setUpBeforeClass(): void
    {
        self::$cronSecret = bin2hex(random_bytes(24));
        $port = random_int(18910, 19500);
        self::$baseUrl = 'http://127.0.0.1:' . $port;
        $publicDir = dirname(__DIR__) . '/public';
        $cmd = [PHP_BINARY, '-d', 'expose_php=0', '-S', '127.0.0.1:' . $port, '-t', $publicDir];
        $env = array_merge(getenv(), ['CRON_SECRET' => self::$cronSecret]);
        $spec = [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']];
        $proc = proc_open($cmd, $spec, $pipes, null, $env);
        if (!is_resource($proc)) {
            throw new RuntimeException('No se pudo iniciar php -S para pruebas de cron');
        }
        fclose($pipes[0]);
        self::$serverProc = $proc;

        for ($i = 0; $i < 30; $i++) {
            $fp = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
            if ($fp !== false) {
                fclose($fp);
                return;
            }
            usleep(100000);
        }
        throw new RuntimeException('Servidor de cron no respondio a tiempo');
    }

    public static function tearDownAfterClass(): void
    {
        if (is_resource(self::$serverProc)) {
            proc_terminate(self::$serverProc);
            proc_close(self::$serverProc);
            self::$serverProc = null;
        }
    }

    protected function setUp(): void
    {
        reset_test_db();
        reset_demo_cache();
        create_servicio(['prefijo' => 'ASE', 'nombre' => 'Asesoría Académica', 'descripcion' => 'Tutorías', 'activo' => true]);
        create_servicio(['prefijo' => 'CON', 'nombre' => 'Constancias y Kardex', 'descripcion' => 'Kardex', 'activo' => true]);
        create_servicio(['prefijo' => 'BEC', 'nombre' => 'Becas y Apoyos', 'descripcion' => 'Becas', 'activo' => true]);
        create_servicio(['prefijo' => 'INS', 'nombre' => 'Inscripciones', 'descripcion' => 'Altas y bajas', 'activo' => true]);
        create_servicio(['prefijo' => 'INA', 'nombre' => 'Servicio Inactivo', 'descripcion' => 'Pausado', 'activo' => false]);
    }

    public function testGenerarJornadaDemoCreatesBelievableSpreadAndPreservesRealData(): void
    {
        $realAdminId = create_operador('Admin Real', 'admin_real', 'Pass_' . bin2hex(random_bytes(8)), 'admin', 3, false);
        $demoOp = ensure_demo_operador('operador');
        $demoAdmin = ensure_demo_operador('admin');

        $handler = new PgSessionHandler(db(), 1800);
        $activeSid = 'active_sid_' . bin2hex(random_bytes(6));
        $handler->write($activeSid, 'operador|a:1:{s:2:"id";i:' . $demoOp['id'] . ';}');

        $expiredSid = 'expired_sid_' . bin2hex(random_bytes(6));
        db()->prepare(
            "INSERT INTO php_sessions (id, data, expires_at, updated_at)
             VALUES (:id, 'old', NOW() - INTERVAL '1 hour', NOW() - INTERVAL '1 hour')"
        )->execute([':id' => $expiredSid]);

        $tz = new DateTimeZone('America/Mexico_City');
        $ahora = new DateTimeImmutable(today() . ' 14:20:00', $tz);
        $resumen = generar_jornada_demo(true, $ahora);

        $this->assertSame(today(), $resumen['fecha']);
        $this->assertGreaterThanOrEqual(16, $resumen['total']);
        $this->assertGreaterThanOrEqual(8, $resumen['por_estado']['atendido']);
        $this->assertSame(1, $resumen['por_estado']['en_atencion']);
        $this->assertGreaterThanOrEqual(4, $resumen['por_estado']['pendiente']);
        $this->assertGreaterThanOrEqual(2, $resumen['por_estado']['cancelado']);

        // Preserves all 5 services (including inactive) and non-demo + existing demo operator IDs.
        $this->assertSame(5, (int) db()->query('SELECT COUNT(*) FROM servicios')->fetchColumn());
        $this->assertNotNull(find_operador($realAdminId));
        $this->assertSame($demoOp['id'], ensure_demo_operador('operador')['id']);
        $this->assertSame($demoAdmin['id'], ensure_demo_operador('admin')['id']);

        // Preserves active session, removes expired session.
        $this->assertNotSame('', $handler->read($activeSid));
        $this->assertSame('', $handler->read($expiredSid));

        // Demo operator ventanilla stays free so "Llamar siguiente" is ready immediately.
        $this->assertNull(turno_activo_de((int) $demoOp['id']));
        $this->assertNotNull(turno_activo_de((int) $demoAdmin['id']));

        // Spread across multiple hours in America/Mexico_City, none in the future.
        $porHora = turnos_por_hora(today());
        $this->assertGreaterThanOrEqual(4, count($porHora));

        $maxTs = $ahora->getTimestamp();
        $tokens = [];
        $rows = db()->query('SELECT * FROM turnos')->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $token = (string) $row['tracking_token'];
            $this->assertMatchesRegularExpression('/^[a-f0-9]{24}$/', $token);
            $tokens[$token] = true;

            $creadoTs = (new DateTimeImmutable((string) $row['creado_en']))->getTimestamp();
            $this->assertLessThanOrEqual($maxTs, $creadoTs);

            if ($row['llamado_en'] !== null) {
                $llamadoTs = (new DateTimeImmutable((string) $row['llamado_en']))->getTimestamp();
                $this->assertGreaterThan($creadoTs, $llamadoTs);
                $this->assertLessThanOrEqual($maxTs, $llamadoTs);
            }
            if ($row['estado'] === 'cancelado') {
                $this->assertNotSame('', trim((string) $row['motivo_cancelacion']));
            }
        }
        $this->assertCount(count($rows), $tokens);

        // Audit trail populated.
        $this->assertGreaterThanOrEqual(10, (int) db()->query('SELECT COUNT(*) FROM atenciones')->fetchColumn());
    }

    public function testGenerarJornadaDemoEarlyMorningStaysWithinSameDayAndPast(): void
    {
        $tz = new DateTimeZone('America/Mexico_City');
        $ahora = new DateTimeImmutable(today() . ' 06:15:00', $tz);
        $resumen = generar_jornada_demo(true, $ahora);

        $this->assertGreaterThanOrEqual(10, $resumen['total']);
        $rows = db()->query('SELECT fecha, creado_en, llamado_en, atencion_en, cerrado_en FROM turnos')->fetchAll(PDO::FETCH_ASSOC);
        $maxTs = $ahora->getTimestamp();
        foreach ($rows as $row) {
            $this->assertSame(today(), $row['fecha']);
            foreach (['creado_en', 'llamado_en', 'atencion_en', 'cerrado_en'] as $col) {
                if ($row[$col] !== null) {
                    $ts = (new DateTimeImmutable((string) $row[$col]))->getTimestamp();
                    $this->assertLessThanOrEqual($maxTs, $ts, "{$col} no debe estar en el futuro");
                }
            }
        }
    }

    public function testEnsureJornadaDemoHoyRunsOnceAndHandlesConcurrency(): void
    {
        $bootstrapFile = dirname(__DIR__) . '/src/bootstrap.php';
        $runner = sys_get_temp_dir() . '/filacero_demo_runner_' . bin2hex(random_bytes(4)) . '.php';
        file_put_contents(
            $runner,
            "<?php\nrequire_once " . var_export($bootstrapFile, true) . ";\n"
            . "echo json_encode(['created' => ensure_jornada_demo_hoy()]);\n"
        );

        try {
            $spec = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
            $p1 = proc_open([PHP_BINARY, $runner], $spec, $pipes1);
            $p2 = proc_open([PHP_BINARY, $runner], $spec, $pipes2);
            $this->assertIsResource($p1);
            $this->assertIsResource($p2);
            fclose($pipes1[0]);
            fclose($pipes2[0]);

            $out1 = (string) stream_get_contents($pipes1[1]);
            $err1 = (string) stream_get_contents($pipes1[2]);
            fclose($pipes1[1]);
            fclose($pipes1[2]);

            $out2 = (string) stream_get_contents($pipes2[1]);
            $err2 = (string) stream_get_contents($pipes2[2]);
            fclose($pipes2[1]);
            fclose($pipes2[2]);

            $this->assertSame(0, proc_close($p1), $err1);
            $this->assertSame(0, proc_close($p2), $err2);

            $r1 = json_decode($out1, true);
            $r2 = json_decode($out2, true);
            $this->assertIsArray($r1);
            $this->assertIsArray($r2);

            $createdCount = (int) ($r1['created'] ?? false) + (int) ($r2['created'] ?? false);
            $this->assertSame(1, $createdCount, 'Solo uno de los dos procesos debe generar la jornada');

            $totalAfterFirst = (int) db()->query('SELECT COUNT(*) FROM turnos')->fetchColumn();
            $this->assertGreaterThan(0, $totalAfterFirst);

            // Clearing cache and calling again still does nothing because today already has data.
            reset_demo_cache();
            $this->assertFalse(ensure_jornada_demo_hoy());
            $this->assertSame($totalAfterFirst, (int) db()->query('SELECT COUNT(*) FROM turnos')->fetchColumn());
        } finally {
            @unlink($runner);
        }
    }

    public function testCronSecretValidoRequiresBearerAndExactMatch(): void
    {
        $secret = bin2hex(random_bytes(16));
        $this->assertTrue(cron_secret_valido('Bearer ' . $secret, $secret));
        $this->assertTrue(cron_secret_valido('bearer ' . $secret, $secret));
        $this->assertFalse(cron_secret_valido(null, $secret));
        $this->assertFalse(cron_secret_valido('', $secret));
        $this->assertFalse(cron_secret_valido($secret, $secret));
        $this->assertFalse(cron_secret_valido('Bearer wrong', $secret));
        $this->assertFalse(cron_secret_valido('Bearer ' . $secret, ''));
        $this->assertFalse(cron_secret_valido('Bearer short', 'short'));
    }

    public function testCronEndpointAuthProtectionAndExecution(): void
    {
        $noAuth = $this->http('GET', '/cron-demo.php');
        $this->assertSame(401, $noAuth['status']);

        $badAuth = $this->http('GET', '/cron-demo.php', ['Authorization: Bearer invalido']);
        $this->assertSame(401, $badAuth['status']);

        $noBearer = $this->http('GET', '/cron-demo.php', ['Authorization: ' . self::$cronSecret]);
        $this->assertSame(401, $noBearer['status']);

        $badMethod = $this->http('DELETE', '/cron-demo.php', ['Authorization: Bearer ' . self::$cronSecret]);
        $this->assertSame(405, $badMethod['status']);

        // Ensure unauthorized calls did not generate any turnos.
        $this->assertSame(0, (int) db()->query('SELECT COUNT(*) FROM turnos')->fetchColumn());

        $ok = $this->http('GET', '/cron-demo.php', ['Authorization: Bearer ' . self::$cronSecret]);
        $this->assertSame(200, $ok['status']);
        $json = json_decode($ok['body'], true);
        $this->assertIsArray($json);
        $this->assertSame('ok', $json['status'] ?? null);
        $this->assertSame(today(), $json['fecha'] ?? null);
        $this->assertGreaterThan(0, (int) ($json['total'] ?? 0));
        $this->assertArrayHasKey('por_estado', $json);
        $this->assertGreaterThan(0, (int) db()->query('SELECT COUNT(*) FROM turnos')->fetchColumn());
    }

    public function testKioscoLazilyGeneratesDemoDayWhenEmpty(): void
    {
        $this->assertSame(0, (int) db()->query('SELECT COUNT(*) FROM turnos')->fetchColumn());
        $res = $this->http('GET', '/index.php');
        $this->assertSame(200, $res['status']);
        $this->assertGreaterThan(0, (int) db()->query('SELECT COUNT(*) FROM turnos WHERE fecha = CURRENT_DATE')->fetchColumn());
    }

    /**
     * @param list<string> $headers
     * @return array{status: int, headers: array<string, string>, body: string}
     */
    private function http(string $method, string $path, array $headers = []): array
    {
        $ctx = stream_context_create([
            'http' => [
                'method' => $method,
                'header' => implode("\r\n", $headers),
                'follow_location' => 0,
                'ignore_errors' => true,
                'timeout' => 5,
            ],
        ]);
        $body = (string) file_get_contents(self::$baseUrl . $path, false, $ctx);
        /** @var list<string> $rawHeaders */
        $rawHeaders = http_get_last_response_headers() ?? [];

        $status = 0;
        $parsed = [];
        foreach ($rawHeaders as $line) {
            if (preg_match('/^HTTP\/\S+\s+(\d+)/', $line, $m) === 1) {
                $status = (int) $m[1];
                continue;
            }
            $pos = strpos($line, ':');
            if ($pos !== false) {
                $parsed[strtolower(trim(substr($line, 0, $pos)))] = trim(substr($line, $pos + 1));
            }
        }
        return ['status' => $status, 'headers' => $parsed, 'body' => $body];
    }
}
