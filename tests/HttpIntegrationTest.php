<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class HttpIntegrationTest extends TestCase
{
    /** @var resource|null */
    private static $serverProc = null;
    private static string $baseUrl = '';

    public static function setUpBeforeClass(): void
    {
        $port = random_int(18100, 18900);
        self::$baseUrl = 'http://127.0.0.1:' . $port;
        $publicDir = dirname(__DIR__) . '/public';
        $cmd = [PHP_BINARY, '-d', 'expose_php=0', '-S', '127.0.0.1:' . $port, '-t', $publicDir];
        $spec = [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']];
        $proc = proc_open($cmd, $spec, $pipes);
        if (!is_resource($proc)) {
            throw new RuntimeException('No se pudo iniciar php -S');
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
        throw new RuntimeException('Servidor de prueba no respondio a tiempo');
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
        create_servicio(['prefijo' => 'ASE', 'nombre' => 'Asesoria', 'descripcion' => 'Tutorias', 'activo' => true]);
    }

    public function testHealthEndpointReturnsOkWithoutSensitiveData(): void
    {
        $res = $this->http('GET', '/health.php');
        $this->assertSame(200, $res['status']);
        $this->assertSame('nosniff', $res['headers']['x-content-type-options'] ?? null);
        $this->assertSame('DENY', $res['headers']['x-frame-options'] ?? null);
        $this->assertArrayNotHasKey('x-powered-by', $res['headers']);
        $this->assertArrayHasKey('content-security-policy', $res['headers']);

        $json = json_decode($res['body'], true);
        $this->assertIsArray($json);
        $this->assertSame('ok', $json['status'] ?? null);
        $this->assertSame('ok', $json['db'] ?? null);
        $this->assertCount(2, $json);
    }

    public function testProtectedPanelRedirectsAndPostWithoutCsrfReturns403(): void
    {
        $panel = $this->http('GET', '/panel.php');
        $this->assertSame(303, $panel['status']);
        $this->assertStringContainsString('login.php', $panel['headers']['location'] ?? '');

        $kioscoPost = $this->http('POST', '/index.php', ['servicio_id' => '1']);
        $this->assertSame(403, $kioscoPost['status']);

        $demoPost = $this->http('POST', '/demo-login.php', ['rol' => 'operador']);
        $this->assertSame(403, $demoPost['status']);
        $this->assertStringContainsString('Solicitud no autorizada', $demoPost['body']);
    }

    public function testPantallaEstadoReturnsStructuredJsonWithoutHtml(): void
    {
        $res = $this->http('GET', '/pantalla-estado.php');
        $this->assertSame(200, $res['status']);
        $json = json_decode($res['body'], true);
        $this->assertIsArray($json);
        $this->assertArrayHasKey('actual', $json);
        $this->assertArrayHasKey('otros', $json);
        $this->assertArrayHasKey('espera', $json);
        $this->assertArrayHasKey('total_espera', $json);
        $this->assertArrayNotHasKey('html', $json);
    }

    public function testLoginShowsOneClickDemoButtonsWithoutPasswords(): void
    {
        $res = $this->http('GET', '/login.php');
        $this->assertSame(200, $res['status']);
        $this->assertStringContainsString('Probar como operador', $res['body']);
        $this->assertStringContainsString('Probar como admin', $res['body']);
        $this->assertStringNotContainsString('Admin' . '2026', $res['body']);
        $this->assertStringNotContainsString('Operador' . '2026', $res['body']);
    }

    public function testOneClickDemoOperatorCanAccessPanelButNotAdminPages(): void
    {
        $login = $this->http('GET', '/login.php');
        $cookie = $login['cookie'];
        $csrf = $this->extractCsrf($login['body']);

        $demo = $this->http('POST', '/demo-login.php', ['csrf_token' => $csrf, 'rol' => 'operador'], $cookie);
        $this->assertSame(303, $demo['status']);
        $cookie = $demo['cookie'] !== '' ? $demo['cookie'] : $cookie;

        $panel = $this->http('GET', '/panel.php', null, $cookie);
        $this->assertSame(200, $panel['status']);

        $servicios = $this->http('GET', '/servicios.php', null, $cookie);
        $this->assertSame(403, $servicios['status']);
    }

    public function testOneClickDemoAdminCanReadMetricsButCannotMutateServices(): void
    {
        $login = $this->http('GET', '/login.php');
        $cookie = $login['cookie'];
        $csrf = $this->extractCsrf($login['body']);

        $demo = $this->http('POST', '/demo-login.php', ['csrf_token' => $csrf, 'rol' => 'admin'], $cookie);
        $this->assertSame(303, $demo['status']);
        $cookie = $demo['cookie'] !== '' ? $demo['cookie'] : $cookie;

        $metricas = $this->http('GET', '/metricas.php', null, $cookie);
        $this->assertSame(200, $metricas['status']);

        $serviciosGet = $this->http('GET', '/servicios.php', null, $cookie);
        $this->assertSame(200, $serviciosGet['status']);
        $csrfAdmin = $this->extractCsrf($serviciosGet['body']);

        $create = $this->http('POST', '/servicios.php', [
            'csrf_token' => $csrfAdmin,
            'prefijo' => 'NEW',
            'nombre' => 'Nuevo',
            'descripcion' => 'No permitido en demo',
        ], $cookie);
        $this->assertSame(403, $create['status']);

        $csv = $this->http('GET', '/metricas-csv.php', null, $cookie);
        $this->assertSame(200, $csv['status']);
        $this->assertStringContainsString('text/csv', $csv['headers']['content-type'] ?? '');
        $this->assertStringContainsString('folio,servicio,estado', $csv['body']);
    }

    public function testTicketRejectsSequentialIdAndAcceptsTrackingToken(): void
    {
        $servicios = all_servicios(true);
        $turno = emitir_turno((int) $servicios[0]['id']);

        $byId = $this->http('GET', '/ticket.php?id=' . $turno['id']);
        $this->assertSame(404, $byId['status']);

        $byToken = $this->http('GET', '/ticket.php?t=' . $turno['tracking_token']);
        $this->assertSame(200, $byToken['status']);
        $this->assertStringContainsString((string) $turno['folio'], $byToken['body']);
        $this->assertStringContainsString('data:image/svg+xml;base64,', $byToken['body']);
    }

    private function extractCsrf(string $html): string
    {
        if (preg_match('/name="csrf_token"\s+value="([^"]+)"/', $html, $m) !== 1) {
            $this->fail('No se encontro csrf_token en el HTML');
        }
        return html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
    }

    /**
     * @param array<string, string>|null $post
     * @return array{status: int, headers: array<string, string>, body: string, cookie: string}
     */
    private function http(string $method, string $path, ?array $post = null, string $cookie = ''): array
    {
        $headers = [];
        if ($cookie !== '') {
            $headers[] = 'Cookie: ' . $cookie;
        }
        $content = '';
        if ($method === 'POST') {
            $content = http_build_query($post ?? []);
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        }

        $ctx = stream_context_create([
            'http' => [
                'method' => $method,
                'header' => implode("\r\n", $headers),
                'content' => $content,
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
        $cookies = [];
        foreach ($rawHeaders as $line) {
            if (preg_match('/^HTTP\/\S+\s+(\d+)/', $line, $m) === 1) {
                $status = (int) $m[1];
                continue;
            }
            $pos = strpos($line, ':');
            if ($pos === false) {
                continue;
            }
            $k = strtolower(trim(substr($line, 0, $pos)));
            $v = trim(substr($line, $pos + 1));
            $parsed[$k] = $v;
            if ($k === 'set-cookie') {
                $pair = explode(';', $v)[0];
                $cookies[] = trim($pair);
            }
        }

        return [
            'status' => $status,
            'headers' => $parsed,
            'body' => $body,
            'cookie' => $cookies !== [] ? end($cookies) : $cookie,
        ];
    }
}
