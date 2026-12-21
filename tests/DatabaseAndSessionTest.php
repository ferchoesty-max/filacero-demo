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
