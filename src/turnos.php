<?php
declare(strict_types=1);

function emitir_turno(int $servicioId, ?string $momento = null): array
{
    $ts = strtotime($momento ?? now());
    if ($ts === false) {
        throw new InvalidArgumentException('El momento indicado no es una fecha válida.');
    }
    $creadoEn = date('Y-m-d H:i:s', $ts);
    $fecha = date('Y-m-d', $ts);

    return with_transaction(function (PDO $pdo) use ($servicioId, $fecha, $creadoEn): array {
        $lock = $pdo->prepare('SELECT pg_advisory_xact_lock(hashtext(:key))');
        $lock->execute([':key' => 'folio:' . $servicioId . ':' . $fecha]);

        $servicio = find_servicio($servicioId);
        if ($servicio === null) {
            throw new ReglaNegocioException('El servicio no existe.');
        }
        if (!(bool) $servicio['activo']) {
            throw new ReglaNegocioException('Ese servicio no está disponible en este momento.');
        }

        $stmt = $pdo->prepare(
            'SELECT COALESCE(MAX(consecutivo), 0) + 1
               FROM turnos
              WHERE servicio_id = :servicio_id AND fecha = :fecha'
        );
        $stmt->execute([':servicio_id' => $servicioId, ':fecha' => $fecha]);
        $consecutivo = (int) $stmt->fetchColumn();

        $usado = $pdo->prepare('SELECT COUNT(*) FROM turnos WHERE fecha = :fecha AND folio = :folio');
        $folio = sprintf('%s-%03d', $servicio['prefijo'], $consecutivo);
        $usado->execute([':fecha' => $fecha, ':folio' => $folio]);
        while ((int) $usado->fetchColumn() > 0) {
            $consecutivo++;
            $folio = sprintf('%s-%03d', $servicio['prefijo'], $consecutivo);
            $usado->execute([':fecha' => $fecha, ':folio' => $folio]);
        }

        $trackingToken = bin2hex(random_bytes(12));
        $insert = $pdo->prepare(
            'INSERT INTO turnos(servicio_id, fecha, consecutivo, folio, estado, creado_en, tracking_token)
             VALUES(:servicio_id, :fecha, :consecutivo, :folio, :estado, :creado_en, :tracking_token)
             RETURNING id'
        );
        $insert->execute([
            ':servicio_id'    => $servicioId,
            ':fecha'          => $fecha,
            ':consecutivo'    => $consecutivo,
            ':folio'          => $folio,
            ':estado'         => 'pendiente',
            ':creado_en'      => $creadoEn,
            ':tracking_token' => $trackingToken,
        ]);

        $turno = find_turno((int) $insert->fetchColumn());
        if ($turno === null) {
            throw new RuntimeException('No se pudo recuperar el turno emitido.');
        }
        return $turno;
    });
}

function find_turno(int $id): ?array
{
    $stmt = db()->prepare(
        'SELECT t.*, s.nombre AS servicio_nombre, s.prefijo AS servicio_prefijo
           FROM turnos t
           JOIN servicios s ON s.id = t.servicio_id
          WHERE t.id = :id'
    );
    $stmt->execute([':id' => $id]);
    return $stmt->fetch() ?: null;
}

function find_turno_by_token(string $token): ?array
{
    if (preg_match('/^[a-f0-9]{24}$/', $token) !== 1) {
        return null;
    }
    $stmt = db()->prepare(
        'SELECT t.*, s.nombre AS servicio_nombre, s.prefijo AS servicio_prefijo
           FROM turnos t
           JOIN servicios s ON s.id = t.servicio_id
          WHERE t.tracking_token = :token'
    );
    $stmt->execute([':token' => $token]);
    return $stmt->fetch() ?: null;
}

function personas_antes(array $turno): int
{
    if ($turno['estado'] !== 'pendiente') {
        return 0;
    }

    $stmt = db()->prepare(
        'SELECT COUNT(*)
           FROM turnos
          WHERE servicio_id = :servicio_id
            AND fecha = :fecha
            AND estado = :estado
            AND id < :id'
    );
    $stmt->execute([
        ':servicio_id' => $turno['servicio_id'],
        ':fecha'       => $turno['fecha'],
        ':estado'      => 'pendiente',
        ':id'          => $turno['id'],
    ]);
    return (int) $stmt->fetchColumn();
}

function cola_pendiente(?int $servicioId = null): array
{
    $sql = "SELECT t.*,
                   s.nombre  AS servicio_nombre,
                   s.prefijo AS servicio_prefijo
            FROM turnos t
            INNER JOIN servicios s ON s.id = t.servicio_id
            WHERE t.fecha = :fecha
              AND t.estado = 'pendiente'";

    $params = [':fecha' => today()];

    if ($servicioId !== null) {
        $sql .= ' AND t.servicio_id = :servicio_id';
        $params[':servicio_id'] = $servicioId;
    }

    $sql .= ' ORDER BY t.id ASC';

    $stmt = db()->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
