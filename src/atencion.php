<?php
declare(strict_types=1);

const TRANSICIONES = [
    'pendiente'   => ['llamado', 'cancelado'],
    'llamado'     => ['en_atencion', 'cancelado'],
    'en_atencion' => ['atendido', 'cancelado'],
];

function transicion_permitida(string $actual, string $nuevo): bool
{
    return isset(TRANSICIONES[$actual]) && in_array($nuevo, TRANSICIONES[$actual], true);
}

function turno_activo_de(int $operadorId): ?array
{
    $sql = "SELECT t.*, s.nombre AS servicio_nombre, s.prefijo AS servicio_prefijo
            FROM turnos t
            INNER JOIN servicios s ON s.id = t.servicio_id
            WHERE t.operador_id = :operador_id
              AND t.fecha = :hoy
              AND t.estado IN ('llamado', 'en_atencion')
            ORDER BY t.llamado_en DESC, t.id DESC
            LIMIT 1";

    $stmt = db()->prepare($sql);
    $stmt->execute([
        ':operador_id' => $operadorId,
        ':hoy'         => today(),
    ]);

    $turno = $stmt->fetch(PDO::FETCH_ASSOC);
    return $turno ?: null;
}

function registrar_atencion(
    int $turnoId,
    int $operadorId,
    string $anterior,
    string $nuevo,
    ?string $nota = null
): void {
    $sql = 'INSERT INTO atenciones (turno_id, operador_id, estado_anterior, estado_nuevo, nota, creado_en)
            VALUES (:turno_id, :operador_id, :anterior, :nuevo, :nota, :creado_en)';

    $stmt = db()->prepare($sql);
    $stmt->execute([
        ':turno_id'    => $turnoId,
        ':operador_id' => $operadorId,
        ':anterior'    => $anterior,
        ':nuevo'       => $nuevo,
        ':nota'        => $nota,
        ':creado_en'   => now(),
    ]);
}

function llamar_siguiente(int $operadorId, int $ventanilla, ?int $servicioId = null): ?array
{
    return with_transaction(function (PDO $pdo) use ($operadorId, $ventanilla, $servicioId): ?array {
        // Lock the operator row so two concurrent calls by the same operator serialize.
        $opLock = $pdo->prepare('SELECT id FROM operadores WHERE id = :id FOR UPDATE');
        $opLock->execute([':id' => $operadorId]);
        if ($opLock->fetchColumn() === false) {
            throw new ReglaNegocioException('Operador no encontrado.');
        }

        if (turno_activo_de($operadorId) !== null) {
            throw new ReglaNegocioException('Ya tienes un turno activo en tu ventanilla. Termínalo o cancélalo antes de llamar otro.');
        }

        $sqlSelect = "SELECT id FROM turnos
                      WHERE fecha = :hoy AND estado = 'pendiente'";
        $paramsSelect = [':hoy' => today()];

        if ($servicioId !== null) {
            $sqlSelect .= ' AND servicio_id = :servicio_id';
            $paramsSelect[':servicio_id'] = $servicioId;
        }
        $sqlSelect .= ' ORDER BY id ASC LIMIT 1 FOR UPDATE SKIP LOCKED';

        $stmtSelect = $pdo->prepare($sqlSelect);
        $stmtSelect->execute($paramsSelect);
        $turnoId = $stmtSelect->fetchColumn();

        if ($turnoId === false) {
            return null;
        }

        $turnoIdInt = (int) $turnoId;
        $stmtUpdate = $pdo->prepare(
            "UPDATE turnos
             SET estado = 'llamado',
                 operador_id = :operador_id,
                 ventanilla = :ventanilla,
                 llamado_en = :llamado_en
             WHERE id = :id AND estado = 'pendiente'"
        );
        $stmtUpdate->execute([
            ':operador_id' => $operadorId,
            ':ventanilla'  => $ventanilla,
            ':llamado_en'  => now(),
            ':id'          => $turnoIdInt,
        ]);

        registrar_atencion($turnoIdInt, $operadorId, 'pendiente', 'llamado');

        return find_turno($turnoIdInt);
    });
}

function validar_dueno_turno(array $turno, int $operadorId, string $nuevoEstado): void
{
    $duenoId = $turno['operador_id'] === null ? null : (int) $turno['operador_id'];
    if ($duenoId === null || $duenoId === $operadorId) {
        return;
    }

    $operador = find_operador($operadorId);
    $esAdmin = $operador !== null && $operador['rol'] === 'admin';
    if ($esAdmin && $nuevoEstado === 'cancelado') {
        return;
    }

    $mensaje = 'Ese turno lo está atendiendo otro operador.';
    if ($esAdmin) {
        $mensaje .= ' Como administrador solo puedes cancelarlo.';
    }
    throw new ReglaNegocioException($mensaje);
}

function cambiar_estado(int $turnoId, string $nuevoEstado, int $operadorId, ?string $motivo = null): array
{
    return with_transaction(function (PDO $pdo) use ($turnoId, $nuevoEstado, $operadorId, $motivo): array {
        $lock = $pdo->prepare('SELECT * FROM turnos WHERE id = :id FOR UPDATE');
        $lock->execute([':id' => $turnoId]);
        $turno = $lock->fetch(PDO::FETCH_ASSOC);

        if ($turno === false) {
            throw new ReglaNegocioException('El turno no existe');
        }

        validar_dueno_turno($turno, $operadorId, $nuevoEstado);

        $estadoActual = (string) $turno['estado'];
        if (!transicion_permitida($estadoActual, $nuevoEstado)) {
            throw new ReglaNegocioException("Transición no permitida: no se puede pasar de '$estadoActual' a '$nuevoEstado'.");
        }

        $motivoLimpio = null;
        if ($nuevoEstado === 'cancelado' && $motivo !== null) {
            $recortado = trim($motivo);
            if ($recortado !== '') {
                $motivoLimpio = truncate_utf8($recortado, 120);
            }
        }

        $ahora = now();
        $camposExtra = '';
        $params = [
            ':nuevo_estado'  => $nuevoEstado,
            ':id'            => $turnoId,
            ':estado_actual' => $estadoActual,
        ];

        if ($nuevoEstado === 'en_atencion') {
            $camposExtra = ', atencion_en = :momento';
            $params[':momento'] = $ahora;
        } elseif ($nuevoEstado === 'atendido') {
            $camposExtra = ', cerrado_en = :momento';
            $params[':momento'] = $ahora;
        } elseif ($nuevoEstado === 'cancelado') {
            $camposExtra = ', cerrado_en = :momento, motivo_cancelacion = :motivo';
            $params[':momento'] = $ahora;
            $params[':motivo']  = $motivoLimpio;
        }

        $stmt = $pdo->prepare(
            "UPDATE turnos
             SET estado = :nuevo_estado{$camposExtra}
             WHERE id = :id AND estado = :estado_actual"
        );
        $stmt->execute($params);

        if ($stmt->rowCount() !== 1) {
            throw new ReglaNegocioException('No se pudo actualizar el turno porque su estado cambió recientemente.');
        }

        registrar_atencion($turnoId, $operadorId, $estadoActual, $nuevoEstado, $motivoLimpio);

        $actualizado = find_turno($turnoId);
        if ($actualizado === null) {
            throw new RuntimeException('No se pudo recuperar el turno actualizado.');
        }

        return $actualizado;
    });
}
