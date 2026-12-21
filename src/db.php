<?php
declare(strict_types=1);

/**
 * @return array{dsn: string, user: string, password: string}
 */
function parse_database_url(string $databaseUrl): array
{
    $parts = parse_url($databaseUrl);
    if ($parts === false || empty($parts['host']) || empty($parts['user'])) {
        throw new InvalidArgumentException('DATABASE_URL invalida.');
    }

    $host = $parts['host'];
    $port = isset($parts['port']) ? (int) $parts['port'] : 5432;
    $dbName = ltrim($parts['path'] ?? 'postgres', '/');
    if ($dbName === '') {
        $dbName = 'postgres';
    }
    $user = rawurldecode($parts['user']);
    $password = isset($parts['pass']) ? rawurldecode($parts['pass']) : '';

    $query = [];
    if (!empty($parts['query'])) {
        parse_str($parts['query'], $query);
    }
    $sslMode = isset($query['sslmode']) && is_string($query['sslmode']) ? $query['sslmode'] : 'require';

    $endpointOpt = '';
    $firstLabel = explode('.', $host)[0];
    if (str_ends_with($host, '.neon.tech') && str_starts_with($firstLabel, 'ep-')) {
        // Neon pooler needs explicit endpoint ID when libpq does not send SNI.
        $endpointId = preg_replace('/-pooler$/', '', $firstLabel) ?? $firstLabel;
        $endpointOpt = ';options=endpoint=' . $endpointId;
    }

    $dsn = sprintf(
        'pgsql:host=%s;port=%d;dbname=%s;sslmode=%s%s',
        $host,
        $port,
        $dbName,
        $sslMode,
        $endpointOpt
    );

    return [
        'dsn' => $dsn,
        'user' => $user,
        'password' => $password,
    ];
}

function db(): PDO
{
    if (($GLOBALS['__filacero_db'] ?? null) instanceof PDO) {
        return $GLOBALS['__filacero_db'];
    }
    if (!in_array('pgsql', PDO::getAvailableDrivers(), true)) {
        throw new RuntimeException('Falta la extension pdo_pgsql.');
    }
    $url = getenv('DATABASE_URL');
    if (!is_string($url) || trim($url) === '') {
        throw new RuntimeException('DATABASE_URL no esta configurada.');
    }

    $cfg = parse_database_url($url);
    $connection = new PDO($cfg['dsn'], $cfg['user'], $cfg['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_TIMEOUT => 5,
    ]);
    $connection->exec("SET TIME ZONE 'America/Mexico_City'");
    $GLOBALS['__filacero_db'] = $connection;

    return $connection;
}

function db_connect_from_url(string $databaseUrl): PDO
{
    $cfg = parse_database_url($databaseUrl);
    $connection = new PDO($cfg['dsn'], $cfg['user'], $cfg['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_TIMEOUT => 10,
    ]);
    $connection->exec("SET TIME ZONE 'America/Mexico_City'");
    return $connection;
}

function db_close(): void
{
    $GLOBALS['__filacero_db'] = null;
    reset_migrations_cache();
}

function reset_migrations_cache(): void
{
    $GLOBALS['__filacero_migrations_checked'] = [];
}

/**
 * @template T
 * @param callable(PDO): T $bloque
 * @return T
 */
function with_transaction(callable $bloque): mixed
{
    $pdo = db();
    if ($pdo->inTransaction()) {
        return $bloque($pdo);
    }
    $pdo->beginTransaction();
    try {
        $resultado = $bloque($pdo);
        $pdo->commit();
        return $resultado;
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}

/**
 * @return list<string>
 */
function list_migration_files(string $migrationsDir): array
{
    $files = glob($migrationsDir . '/*.sql');
    if ($files === false) {
        throw new RuntimeException('No se pudieron listar las migraciones.');
    }
    sort($files, SORT_STRING);
    return $files;
}

/**
 * Cheap per-instance check that only acquires the advisory lock when migrations are pending.
 *
 * @return list<string>
 */
function ensure_migrations(PDO $pdo, ?string $dir = null): array
{
    $migrationsDir = $dir ?? dirname(__DIR__) . '/database/migrations';
    $cacheKey = realpath($migrationsDir) ?: $migrationsDir;

    /** @var array<string, bool> $checked */
    $checked = $GLOBALS['__filacero_migrations_checked'] ?? [];
    if (!empty($checked[$cacheKey])) {
        return [];
    }

    $files = list_migration_files($migrationsDir);
    if ($files === []) {
        $checked[$cacheKey] = true;
        $GLOBALS['__filacero_migrations_checked'] = $checked;
        return [];
    }

    $needsRun = false;
    try {
        $applied = $pdo->query('SELECT version FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
        $appliedSet = array_fill_keys(array_map('strval', $applied), true);
        foreach ($files as $file) {
            if (!isset($appliedSet[basename($file)])) {
                $needsRun = true;
                break;
            }
        }
    } catch (PDOException $ex) {
        if ($ex->getCode() === '42P01') {
            $needsRun = true;
        } else {
            throw $ex;
        }
    }

    if (!$needsRun) {
        $checked[$cacheKey] = true;
        $GLOBALS['__filacero_migrations_checked'] = $checked;
        return [];
    }

    return run_migrations($pdo, $migrationsDir);
}

/**
 * Applies pending migrations inside a transaction guarded by pg_advisory_xact_lock.
 *
 * @return list<string>
 */
function run_migrations(PDO $pdo, ?string $dir = null): array
{
    $migrationsDir = $dir ?? dirname(__DIR__) . '/database/migrations';
    $cacheKey = realpath($migrationsDir) ?: $migrationsDir;
    $files = list_migration_files($migrationsDir);

    $startedTx = !$pdo->inTransaction();
    if ($startedTx) {
        $pdo->beginTransaction();
    }

    $newlyApplied = [];
    try {
        $pdo->exec("SELECT pg_advisory_xact_lock(hashtext('filacero:schema_migrations'))");

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS schema_migrations (
                version TEXT PRIMARY KEY,
                applied_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
            )'
        );

        $applied = $pdo->query('SELECT version FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
        $appliedSet = array_fill_keys(array_map('strval', $applied), true);

        $insertStmt = $pdo->prepare('INSERT INTO schema_migrations (version) VALUES (:version)');
        foreach ($files as $file) {
            $version = basename($file);
            if (isset($appliedSet[$version])) {
                continue;
            }
            $sql = file_get_contents($file);
            if ($sql === false) {
                throw new RuntimeException('No se pudo leer la migracion: ' . $version);
            }

            $pdo->exec($sql);
            $insertStmt->execute([':version' => $version]);
            $newlyApplied[] = $version;
        }

        if ($startedTx) {
            $pdo->commit();
        }
    } catch (Throwable $ex) {
        if ($startedTx) {
            try {
                $pdo->rollBack();
            } catch (Throwable) {
                // Transaction may already be closed if connection dropped.
            }
        }
        throw $ex;
    }

    /** @var array<string, bool> $checked */
    $checked = $GLOBALS['__filacero_migrations_checked'] ?? [];
    $checked[$cacheKey] = true;
    $GLOBALS['__filacero_migrations_checked'] = $checked;

    return $newlyApplied;
}
