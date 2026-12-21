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
 * Compatibility alias while callers transition to with_transaction().
 * @template T
 * @param callable(PDO): T $bloque
 * @return T
 */
function with_write_lock(callable $bloque): mixed
{
    return with_transaction($bloque);
}

/**
 * @return list<string>
 */
function run_migrations(PDO $pdo, ?string $dir = null): array
{
    $migrationsDir = $dir ?? dirname(__DIR__) . '/database/migrations';
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS schema_migrations (
            version TEXT PRIMARY KEY,
            applied_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
        )'
    );

    $applied = $pdo->query('SELECT version FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
    $appliedSet = array_fill_keys(array_map('strval', $applied), true);

    $files = glob($migrationsDir . '/*.sql');
    if ($files === false) {
        throw new RuntimeException('No se pudieron listar las migraciones.');
    }
    sort($files, SORT_STRING);

    $newlyApplied = [];
    foreach ($files as $file) {
        $version = basename($file);
        if (isset($appliedSet[$version])) {
            continue;
        }
        $sql = file_get_contents($file);
        if ($sql === false) {
            throw new RuntimeException('No se pudo leer la migracion: ' . $version);
        }

        $pdo->beginTransaction();
        try {
            $pdo->exec($sql);
            $stmt = $pdo->prepare('INSERT INTO schema_migrations (version) VALUES (:version)');
            $stmt->execute([':version' => $version]);
            $pdo->commit();
            $newlyApplied[] = $version;
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $ex;
        }
    }

    return $newlyApplied;
}
