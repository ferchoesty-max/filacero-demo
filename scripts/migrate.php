<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/db.php';

$url = getenv('DATABASE_URL_UNPOOLED') ?: getenv('DATABASE_URL');
if (!is_string($url) || trim($url) === '') {
    fwrite(STDERR, "Error: DATABASE_URL_UNPOOLED o DATABASE_URL no esta configurada.\n");
    exit(1);
}

$pdo = db_connect_from_url($url);
$applied = run_migrations($pdo);

if ($applied === []) {
    echo "Migraciones al dia (0 pendientes).\n";
} else {
    echo "Migraciones aplicadas: " . implode(', ', $applied) . "\n";
}
