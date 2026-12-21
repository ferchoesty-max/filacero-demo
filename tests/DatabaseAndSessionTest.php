<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class DatabaseAndSessionTest extends TestCase
{
    public function testBuildPgDsnAddsNeonEndpointIdWithoutPoolerSuffix(): void
    {
        $cfg = parse_database_url('postgresql://u:p@ep-cool-river-123456-pooler.c-2.us-east-1.aws.neon.tech:5432/neondb?sslmode=require');
        $this->assertStringContainsString('host=ep-cool-river-123456-pooler.c-2.us-east-1.aws.neon.tech', $cfg['dsn']);
        $this->assertStringContainsString('port=5432', $cfg['dsn']);
        $this->assertStringContainsString('dbname=neondb', $cfg['dsn']);
        $this->assertStringContainsString('sslmode=require', $cfg['dsn']);
        $this->assertStringContainsString('options=endpoint=ep-cool-river-123456', $cfg['dsn']);
    }

    public function testBuildPgDsnRespectsLocalSslModeDisable(): void
    {
        $cfg = parse_database_url('postgresql://ci_user@127.0.0.1:5432/filacero_test?sslmode=disable');
        $this->assertStringContainsString('sslmode=disable', $cfg['dsn']);
        $this->assertStringNotContainsString('options=endpoint=', $cfg['dsn']);
    }

    public function testMigrationsAreIdempotentAndCreateExpectedTables(): void
    {
        $applied = run_migrations(db());
        $this->assertIsArray($applied);

        $secondRun = run_migrations(db());
        $this->assertSame([], $secondRun);

        $tables = db()->query(
            "SELECT tablename FROM pg_tables WHERE schemaname = 'public'"
        )->fetchAll(PDO::FETCH_COLUMN);

        foreach (['servicios', 'operadores', 'turnos', 'atenciones', 'php_sessions', 'login_attempts', 'rate_limits', 'schema_migrations'] as $table) {
            $this->assertContains($table, $tables);
        }
    }

    public function testPgSessionHandlerPersistsUpdatesAndDestroys(): void
    {
        $pdo = db();
        $handlerA = new PgSessionHandler($pdo, 300);
        $handlerB = new PgSessionHandler($pdo, 300);
        $id = 'test_sid_' . bin2hex(random_bytes(8));

        $this->assertSame('', $handlerA->read($id));
        $this->assertTrue($handlerA->write($id, 'hits|i:1;'));
        $this->assertSame('hits|i:1;', $handlerB->read($id));

        $this->assertTrue($handlerB->write($id, 'hits|i:2;'));
        $this->assertSame('hits|i:2;', $handlerA->read($id));

        $this->assertTrue($handlerA->destroy($id));
        $this->assertSame('', $handlerB->read($id));
    }

    public function testEnsureMigrationsCachesInMemoryAndAppliesPending(): void
    {
        $tmpDir = sys_get_temp_dir() . '/filacero_mig_cache_' . bin2hex(random_bytes(4));
        mkdir($tmpDir, 0777, true);
        $version = '998_cache_test.sql';
        $table = 'tmp_mig_cache_' . bin2hex(random_bytes(3));
        file_put_contents($tmpDir . '/' . $version, "CREATE TABLE {$table} (id INT PRIMARY KEY);");

        try {
            reset_migrations_cache();
            $first = ensure_migrations(db(), $tmpDir);
            $this->assertSame([$version], $first);

            // Second call uses the in-memory cache and returns immediately.
            $second = ensure_migrations(db(), $tmpDir);
            $this->assertSame([], $second);

            // Even after clearing cache, schema_migrations prevents re-running.
            reset_migrations_cache();
            $third = ensure_migrations(db(), $tmpDir);
            $this->assertSame([], $third);
        } finally {
            db()->exec("DROP TABLE IF EXISTS {$table}");
            $stmt = db()->prepare('DELETE FROM schema_migrations WHERE version = :v');
            $stmt->execute([':v' => $version]);
            @unlink($tmpDir . '/' . $version);
            @rmdir($tmpDir);
            reset_migrations_cache();
        }
    }

    public function testRunMigrationsHandlesTwoConcurrentExecutionsWithoutCollision(): void
    {
        $tmpDir = sys_get_temp_dir() . '/filacero_mig_conc_' . bin2hex(random_bytes(4));
        mkdir($tmpDir, 0777, true);
        $version = '999_conc_test.sql';
        $table = 'tmp_mig_conc_' . bin2hex(random_bytes(3));
        // Without pg_advisory_xact_lock + re-check inside the transaction, the second process fails on INSERT.
        $sql = "SELECT pg_sleep(0.25); CREATE TABLE {$table} (id INT PRIMARY KEY); INSERT INTO {$table} (id) VALUES (1);";
        file_put_contents($tmpDir . '/' . $version, $sql);

        $runner = sys_get_temp_dir() . '/filacero_mig_runner_' . bin2hex(random_bytes(4)) . '.php';
        $dbFile = dirname(__DIR__) . '/src/db.php';
        file_put_contents(
            $runner,
            "<?php\nrequire_once " . var_export($dbFile, true) . ";\n"
            . '$applied = run_migrations(db(), ' . var_export($tmpDir, true) . ");\n"
            . "echo json_encode(\$applied);\n"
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

            $code1 = proc_close($p1);
            $code2 = proc_close($p2);

            $this->assertSame(0, $code1, 'Proceso 1 fallo: ' . $err1);
            $this->assertSame(0, $code2, 'Proceso 2 fallo: ' . $err2);

            $a1 = json_decode($out1, true);
            $a2 = json_decode($out2, true);
            $this->assertIsArray($a1);
            $this->assertIsArray($a2);

            // Exactly one process applied the migration, the other saw it already applied.
            $merged = array_merge($a1, $a2);
            $this->assertSame([$version], $merged);

            $rows = (int) db()->query("SELECT COUNT(*) FROM {$table}")->fetchColumn();
            $this->assertSame(1, $rows);

            $stmt = db()->prepare('SELECT COUNT(*) FROM schema_migrations WHERE version = :v');
            $stmt->execute([':v' => $version]);
            $this->assertSame(1, (int) $stmt->fetchColumn());
        } finally {
            db()->exec("DROP TABLE IF EXISTS {$table}");
            $stmt = db()->prepare('DELETE FROM schema_migrations WHERE version = :v');
            $stmt->execute([':v' => $version]);
            @unlink($runner);
            @unlink($tmpDir . '/' . $version);
            @rmdir($tmpDir);
            reset_migrations_cache();
        }
    }

    public function testPgSessionHandlerGarbageCollectsExpiredRows(): void
    {
        $pdo = db();
        $id = 'expired_sid_' . bin2hex(random_bytes(8));
        $stmt = $pdo->prepare(
            "INSERT INTO php_sessions (id, data, expires_at, updated_at)
             VALUES (:id, 'old', NOW() - INTERVAL '10 minutes', NOW() - INTERVAL '10 minutes')"
        );
        $stmt->execute([':id' => $id]);

        $handler = new PgSessionHandler($pdo, 300);
        $deleted = $handler->gc(300);
        $this->assertGreaterThanOrEqual(1, $deleted);
        $this->assertSame('', $handler->read($id));
    }
}
