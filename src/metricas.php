<?php
declare(strict_types=1);

function fecha_valida(string $fecha): bool
{
    $dt = DateTime::createFromFormat('!Y-m-d', $fecha);
    return $dt !== false && $dt->format('Y-m-d') === $fecha;
}

function metricas_del_dia(string $fecha): array
{
    $pdo = db();

    $stmt = $pdo->prepare(
        "SELECT COUNT(*) AS emitidos,
                COUNT(*) FILTER (WHERE estado = 'pendiente') AS en_espera,
                COUNT(*) FILTER (WHERE estado IN ('llamado', 'en_atencion')) AS en_curso,
                COUNT(*) FILTER (WHERE estado = 'atendido') AS atendidos,
                COUNT(*) FILTER (WHERE estado = 'cancelado') AS cancelados
           FROM turnos
          WHERE fecha = :fecha"
    );
    $stmt->execute([':fecha' => $fecha]);
    $conteos = $stmt->fetch(PDO::FETCH_ASSOC);

    $stmt = $pdo->prepare(
        'SELECT AVG(EXTRACT(EPOCH FROM (llamado_en - creado_en)))
           FROM turnos
          WHERE fecha = :fecha AND llamado_en IS NOT NULL'
    );
    $stmt->execute([':fecha' => $fecha]);
    $espera = $stmt->fetchColumn();

    $stmt = $pdo->prepare(
        "SELECT AVG(EXTRACT(EPOCH FROM (cerrado_en - atencion_en)))
           FROM turnos
          WHERE fecha = :fecha AND estado = 'atendido'
            AND atencion_en IS NOT NULL AND cerrado_en IS NOT NULL"
    );
    $stmt->execute([':fecha' => $fecha]);
    $atencion = $stmt->fetchColumn();

    $stmt = $pdo->prepare(
        "SELECT t.folio, s.nombre AS servicio_nombre, t.motivo_cancelacion, t.cerrado_en
           FROM turnos t
           JOIN servicios s ON s.id = t.servicio_id
          WHERE t.fecha = :fecha AND t.estado = 'cancelado'
          ORDER BY t.id ASC"
    );
    $stmt->execute([':fecha' => $fecha]);

    return [
        'fecha'             => $fecha,
        'emitidos'          => (int) $conteos['emitidos'],
        'en_espera'         => (int) $conteos['en_espera'],
        'en_curso'          => (int) $conteos['en_curso'],
        'atendidos'         => (int) $conteos['atendidos'],
        'cancelados'        => (int) $conteos['cancelados'],
        'espera_promedio'   => $espera === null || $espera === false ? null : (int) round((float) $espera),
        'atencion_promedio' => $atencion === null || $atencion === false ? null : (int) round((float) $atencion),
        'motivos'           => $stmt->fetchAll(PDO::FETCH_ASSOC),
    ];
}

function duracion_legible(?int $segundos): string
{
    if ($segundos === null) {
        return '—';
    }
    if ($segundos < 60) {
        return $segundos . ' s';
    }
    return intdiv($segundos, 60) . ' min ' . ($segundos % 60) . ' s';
}

/**
 * @return list<array{hora: int, total: int}>
 */
function turnos_por_hora(string $fecha): array
{
    $stmt = db()->prepare(
        "SELECT EXTRACT(HOUR FROM creado_en AT TIME ZONE 'America/Mexico_City')::int AS hora,
                COUNT(*)::int AS total
           FROM turnos
          WHERE fecha = :fecha
          GROUP BY hora
          ORDER BY hora ASC"
    );
    $stmt->execute([':fecha' => $fecha]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    return array_map(static fn(array $r): array => [
        'hora' => (int) $r['hora'],
        'total' => (int) $r['total'],
    ], $rows);
}

/**
 * @return list<array{prefijo: string, nombre: string, emitidos: int, espera_promedio: int|null}>
 */
function espera_promedio_por_servicio(string $fecha): array
{
    $stmt = db()->prepare(
        "SELECT s.prefijo,
                s.nombre,
                COUNT(t.id)::int AS emitidos,
                AVG(EXTRACT(EPOCH FROM (t.llamado_en - t.creado_en))) FILTER (WHERE t.llamado_en IS NOT NULL) AS espera
           FROM servicios s
           LEFT JOIN turnos t
                  ON t.servicio_id = s.id
                 AND t.fecha = :fecha
          GROUP BY s.id, s.prefijo, s.nombre
          ORDER BY s.nombre ASC"
    );
    $stmt->execute([':fecha' => $fecha]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    return array_map(static fn(array $r): array => [
        'prefijo' => (string) $r['prefijo'],
        'nombre' => (string) $r['nombre'],
        'emitidos' => (int) $r['emitidos'],
        'espera_promedio' => ($r['espera'] === null || $r['espera'] === false) ? null : (int) round((float) $r['espera']),
    ], $rows);
}

function csv_safe_cell(mixed $value): string
{
    $str = (string) $value;
    if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        return "'" . $str;
    }
    return $str;
}

function build_metricas_csv(string $fecha): string
{
    $stmt = db()->prepare(
        'SELECT t.folio, s.nombre AS servicio, t.estado, t.ventanilla,
                t.creado_en, t.llamado_en, t.atencion_en, t.cerrado_en, t.motivo_cancelacion
           FROM turnos t
           JOIN servicios s ON s.id = t.servicio_id
          WHERE t.fecha = :fecha
          ORDER BY t.id ASC'
    );
    $stmt->execute([':fecha' => $fecha]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $fh = fopen('php://temp', 'r+');
    if ($fh === false) {
        throw new RuntimeException('No se pudo generar el CSV.');
    }

    fputcsv($fh, ['folio', 'servicio', 'estado', 'ventanilla', 'creado_en', 'llamado_en', 'atencion_en', 'cerrado_en', 'motivo_cancelacion'], ',', '"', '\\');
    foreach ($rows as $row) {
        fputcsv($fh, [
            csv_safe_cell($row['folio']),
            csv_safe_cell($row['servicio']),
            csv_safe_cell($row['estado']),
            csv_safe_cell($row['ventanilla'] ?? ''),
            csv_safe_cell($row['creado_en'] ?? ''),
            csv_safe_cell($row['llamado_en'] ?? ''),
            csv_safe_cell($row['atencion_en'] ?? ''),
            csv_safe_cell($row['cerrado_en'] ?? ''),
            csv_safe_cell($row['motivo_cancelacion'] ?? ''),
        ], ',', '"', '\\');
    }

    rewind($fh);
    $csv = (string) stream_get_contents($fh);
    fclose($fh);
    return $csv;
}
