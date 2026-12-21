<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

session_write_close();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    echo json_encode(['error' => 'Método no permitido'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $estado = estado_pantalla();
    $actual = $estado['actual'];
    $mapTurno = static fn(array $t): array => [
        'id' => (int) $t['id'],
        'folio' => (string) $t['folio'],
        'servicio_nombre' => (string) $t['servicio_nombre'],
        'ventanilla' => $t['ventanilla'] !== null ? (int) $t['ventanilla'] : null,
        'llamado_hora' => hora($t['llamado_en'] ?? null),
    ];

    echo json_encode([
        'actual_id'    => $actual !== null ? (int) $actual['id'] : null,
        'ids'          => $estado['turnos_ids'],
        'actual'       => $actual !== null ? $mapTurno($actual) : null,
        'otros'        => array_map($mapTurno, $estado['otros']),
        'espera'       => array_map(static fn(array $s): array => [
            'prefijo' => (string) $s['prefijo'],
            'nombre' => (string) $s['nombre'],
            'pendientes' => (int) $s['pendientes'],
        ], $estado['espera']),
        'total_espera' => (int) $estado['total_espera'],
        'generado'     => date('c'),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
} catch (Throwable $ex) {
    error_log('pantalla-estado error: ' . $ex->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'No se pudo obtener el estado de la pantalla.'], JSON_UNESCAPED_UNICODE);
}
