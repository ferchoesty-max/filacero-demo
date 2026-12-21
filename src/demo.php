<?php
declare(strict_types=1);

const DEMO_LOCK_KEY = 'filacero:demo_jornada';

function reset_demo_cache(): void
{
    $GLOBALS['__filacero_demo_checked_date'] = null;
}

function cron_secret_valido(?string $authHeader, ?string $expectedSecret): bool
{
    if (!is_string($expectedSecret)) {
        return false;
    }
    $expected = trim($expectedSecret);
    if (strlen($expected) < 16) {
        return false;
    }
    if (!is_string($authHeader)) {
        return false;
    }
    if (preg_match('/^Bearer\s+(\S+)$/i', trim($authHeader), $m) !== 1) {
        return false;
    }
    return hash_equals($expected, $m[1]);
}

function request_authorization_header(): ?string
{
    if (isset($_SERVER['HTTP_AUTHORIZATION']) && is_string($_SERVER['HTTP_AUTHORIZATION'])) {
        return $_SERVER['HTTP_AUTHORIZATION'];
    }
    if (isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION']) && is_string($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        return $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
    }
    if (function_exists('getallheaders')) {
        foreach (getallheaders() as $name => $value) {
            if (strcasecmp((string) $name, 'Authorization') === 0 && is_string($value)) {
                return $value;
            }
        }
    }
    return null;
}

/**
 * @return array{espera_min: int, espera_max: int, atencion_min: int, atencion_max: int}
 */
function perfil_tiempos_servicio(string $prefijo): array
{
    return match (strtoupper($prefijo)) {
        'ASE' => ['espera_min' => 240, 'espera_max' => 660, 'atencion_min' => 480, 'atencion_max' => 900],
        'CON' => ['espera_min' => 120, 'espera_max' => 360, 'atencion_min' => 180, 'atencion_max' => 420],
        'BEC' => ['espera_min' => 360, 'espera_max' => 840, 'atencion_min' => 420, 'atencion_max' => 780],
        'INS' => ['espera_min' => 300, 'espera_max' => 780, 'atencion_min' => 360, 'atencion_max' => 720],
        default => ['espera_min' => 180, 'espera_max' => 540, 'atencion_min' => 240, 'atencion_max' => 600],
    };
}

/**
 * @return list<array<string, mixed>>
 */
function ensure_default_servicios_demo(): array
{
    $total = (int) db()->query('SELECT COUNT(*) FROM servicios')->fetchColumn();
    if ($total === 0) {
        $defaults = [
            ['ASE', 'Asesoría Académica', 'Orientación sobre materias, cargas y tutorías.'],
            ['CON', 'Constancias y Kardex', 'Emisión de constancias de estudio e historial académico.'],
            ['BEC', 'Becas y Apoyos', 'Información y seguimiento de becas institucionales.'],
            ['INS', 'Inscripciones', 'Trámites de inscripción, reinscripción y bajas.'],
        ];
        foreach ($defaults as [$prefijo, $nombre, $descripcion]) {
            create_servicio([
                'prefijo' => $prefijo,
                'nombre' => $nombre,
                'descripcion' => $descripcion,
                'activo' => true,
            ]);
        }
    }

    return all_servicios(true);
}

/**
 * @return array{fecha: string, total: int, por_estado: array<string, int>}
 */
function insertar_jornada_demo_en_tx(PDO $pdo, DateTimeImmutable $ahora): array
{
    $tz = new DateTimeZone('America/Mexico_City');
    $nowDt = $ahora->setTimezone($tz);
    $fecha = $nowDt->format('Y-m-d');
    $nowTs = $nowDt->getTimestamp();

    $servicios = ensure_default_servicios_demo();
    if ($servicios === []) {
        return ['fecha' => $fecha, 'total' => 0, 'por_estado' => []];
    }

    $demoOp = ensure_demo_operador('operador');
    $demoAdmin = ensure_demo_operador('admin');
    $demoOpId = (int) $demoOp['id'];
    $demoOpVent = (int) $demoOp['ventanilla'];
    $demoAdminId = (int) $demoAdmin['id'];
    $demoAdminVent = (int) $demoAdmin['ventanilla'];

    $openTs = (new DateTimeImmutable($fecha . ' 08:00:00', $tz))->getTimestamp();
    $closeTs = (new DateTimeImmutable($fecha . ' 19:00:00', $tz))->getTimestamp();
    $dayStartTs = (new DateTimeImmutable($fecha . ' 00:05:00', $tz))->getTimestamp();

    if ($nowTs >= $openTs + 3600) {
        $startTs = $openTs;
        $endTs = min($nowTs, $closeTs);
        $elapsedHours = max(1, (int) floor(($endTs - $startTs) / 3600));
        $numAtendidos = min(13, max(9, 8 + $elapsedHours));
        $numCancelados = $elapsedHours >= 3 ? 3 : 2;
        $numPendientes = 5;
    } else {
        $endTs = max($dayStartTs + 600, $nowTs);
        $startTs = max($dayStartTs, $endTs - 10800);
        $numAtendidos = 7;
        $numCancelados = 2;
        $numPendientes = 4;
    }

    $plan = [];
    for ($i = 0; $i < $numAtendidos; $i++) {
        $plan[] = 'atendido';
    }
    for ($i = 0; $i < $numCancelados; $i++) {
        $plan[] = 'cancelado';
    }
    // Distribute cancellations among completed turns instead of clustering them at the end.
    shuffle($plan);
    $plan[] = 'en_atencion';
    for ($i = 0; $i < $numPendientes; $i++) {
        $plan[] = 'pendiente';
    }

    $motivos = [
        'El visitante se retiró antes de pasar',
        'Faltaban documentos para el trámite',
        'El visitante reprogramó su cita',
        'No se presentó al llamado en ventanilla',
    ];

    $total = count($plan);
    $span = max(600, $endTs - $startTs);
    $consecutivos = [];
    $conteos = [
        'pendiente' => 0,
        'llamado' => 0,
        'en_atencion' => 0,
        'atendido' => 0,
        'cancelado' => 0,
    ];

    $insertTurno = $pdo->prepare(
        'INSERT INTO turnos (
            servicio_id, fecha, consecutivo, folio, estado,
            operador_id, ventanilla, motivo_cancelacion,
            creado_en, llamado_en, atencion_en, cerrado_en, tracking_token
         ) VALUES (
            :servicio_id, :fecha, :consecutivo, :folio, :estado,
            :operador_id, :ventanilla, :motivo_cancelacion,
            :creado_en, :llamado_en, :atencion_en, :cerrado_en, :tracking_token
         ) RETURNING id'
    );
    $insertAtencion = $pdo->prepare(
        'INSERT INTO atenciones (turno_id, operador_id, estado_anterior, estado_nuevo, nota, creado_en)
         VALUES (:turno_id, :operador_id, :estado_anterior, :estado_nuevo, :nota, :creado_en)'
    );

    $fmt = static fn(int $ts): string => (new DateTimeImmutable('@' . $ts))->setTimezone($tz)->format('Y-m-d H:i:sP');
    $cancelIdx = 0;
    $numServicios = count($servicios);

    // Weighted slot distribution so pending turns stay close to the current time.
    $cerradosCount = $numAtendidos + $numCancelados;
    $histEndTs = max($startTs + 300, $endTs - 900);
    $histSpan = max(300, $histEndTs - $startTs);

    foreach ($plan as $idx => $estado) {
        $svc = $servicios[($idx + random_int(0, 1)) % $numServicios];
        $svcId = (int) $svc['id'];
        $prefijo = (string) $svc['prefijo'];
        $consecutivos[$svcId] = ($consecutivos[$svcId] ?? 0) + 1;
        $consecutivo = $consecutivos[$svcId];
        $folio = sprintf('%s-%03d', $prefijo, $consecutivo);
        $perfil = perfil_tiempos_servicio($prefijo);

        $maxWait = max(60, min($perfil['espera_max'], (int) floor($span / 6)));
        $minWait = min($perfil['espera_min'], $maxWait);
        $maxAttn = max(90, min($perfil['atencion_max'], (int) floor($span / 5)));
        $minAttn = min($perfil['atencion_min'], $maxAttn);

        $waitSecs = random_int($minWait, $maxWait);
        $attnSecs = random_int($minAttn, $maxAttn);

        if ($estado === 'atendido' || $estado === 'cancelado') {
            $slotStart = $startTs + (int) floor(($histSpan * $idx) / max(1, $cerradosCount));
            $slotEnd = $startTs + (int) floor(($histSpan * ($idx + 1)) / max(1, $cerradosCount));
            $creadoTs = random_int($slotStart, max($slotStart, $slotEnd - 1));
            $creadoTs = min($creadoTs, $endTs - 180);

            $llamadoTs = min($endTs - 90, $creadoTs + $waitSecs);
            if ($llamadoTs <= $creadoTs) {
                $llamadoTs = min($endTs, $creadoTs + 30);
            }

            if ($estado === 'atendido') {
                $atencionTs = min($endTs - 45, $llamadoTs + random_int(25, 90));
                if ($atencionTs <= $llamadoTs) {
                    $atencionTs = min($endTs, $llamadoTs + 15);
                }
                $cerradoTs = min($endTs, $atencionTs + $attnSecs);
                if ($cerradoTs <= $atencionTs) {
                    $cerradoTs = min($endTs, $atencionTs + 30);
                }
                $useAdmin = ($idx % 3 === 0);
                $opId = $useAdmin ? $demoAdminId : $demoOpId;
                $vent = $useAdmin ? $demoAdminVent : $demoOpVent;
                $motivo = null;
            } else {
                $atencionTs = null;
                $cerradoTs = min($endTs, $llamadoTs + random_int(30, 120));
                if ($cerradoTs <= $llamadoTs) {
                    $cerradoTs = min($endTs, $llamadoTs + 15);
                }
                $opId = $demoAdminId;
                $vent = $demoAdminVent;
                $motivo = $motivos[$cancelIdx % count($motivos)];
                $cancelIdx++;
            }
        } elseif ($estado === 'en_atencion') {
            // Assigned to demo_admin so demo_operador starts with a free window to call next.
            $creadoTs = max($startTs, $endTs - random_int(420, min(1200, max(480, $span))));
            $llamadoTs = min($endTs - 90, $creadoTs + min($waitSecs, 360));
            if ($llamadoTs <= $creadoTs) {
                $llamadoTs = min($endTs - 30, $creadoTs + 30);
            }
            $atencionTs = min($endTs - 20, $llamadoTs + random_int(20, 60));
            if ($atencionTs <= $llamadoTs) {
                $atencionTs = min($endTs, $llamadoTs + 15);
            }
            $cerradoTs = null;
            $opId = $demoAdminId;
            $vent = $demoAdminVent;
            $motivo = null;
        } else {
            // pendiente
            $pendIdx = max(0, $idx - ($cerradosCount + 1));
            $pendStart = max($startTs, $endTs - min(1800, max(300, $span)));
            $creadoTs = $pendStart + (int) floor((max(120, $endTs - $pendStart - 30) * $pendIdx) / max(1, $numPendientes));
            $creadoTs = min($creadoTs, $endTs);
            $llamadoTs = null;
            $atencionTs = null;
            $cerradoTs = null;
            $opId = null;
            $vent = null;
            $motivo = null;
        }

        $insertTurno->execute([
            ':servicio_id' => $svcId,
            ':fecha' => $fecha,
            ':consecutivo' => $consecutivo,
            ':folio' => $folio,
            ':estado' => $estado,
            ':operador_id' => $opId,
            ':ventanilla' => $vent,
            ':motivo_cancelacion' => $motivo,
            ':creado_en' => $fmt($creadoTs),
            ':llamado_en' => $llamadoTs !== null ? $fmt($llamadoTs) : null,
            ':atencion_en' => $atencionTs !== null ? $fmt($atencionTs) : null,
            ':cerrado_en' => $cerradoTs !== null ? $fmt($cerradoTs) : null,
            ':tracking_token' => bin2hex(random_bytes(12)),
        ]);
        $turnoId = (int) $insertTurno->fetchColumn();
        $conteos[$estado]++;

        if ($opId !== null) {
            $insertAtencion->execute([
                ':turno_id' => $turnoId,
                ':operador_id' => $opId,
                ':estado_anterior' => 'pendiente',
                ':estado_nuevo' => 'llamado',
                ':nota' => null,
                ':creado_en' => $fmt($llamadoTs),
            ]);
            if ($atencionTs !== null) {
                $insertAtencion->execute([
                    ':turno_id' => $turnoId,
                    ':operador_id' => $opId,
                    ':estado_anterior' => 'llamado',
                    ':estado_nuevo' => 'en_atencion',
                    ':nota' => null,
                    ':creado_en' => $fmt($atencionTs),
                ]);
            }
            if ($estado === 'atendido') {
                $insertAtencion->execute([
                    ':turno_id' => $turnoId,
                    ':operador_id' => $opId,
                    ':estado_anterior' => 'en_atencion',
                    ':estado_nuevo' => 'atendido',
                    ':nota' => null,
                    ':creado_en' => $fmt($cerradoTs),
                ]);
            } elseif ($estado === 'cancelado') {
                $insertAtencion->execute([
                    ':turno_id' => $turnoId,
                    ':operador_id' => $opId,
                    ':estado_anterior' => 'llamado',
                    ':estado_nuevo' => 'cancelado',
                    ':nota' => $motivo,
                    ':creado_en' => $fmt($cerradoTs),
                ]);
            }
        }
    }

    return [
        'fecha' => $fecha,
        'total' => $total,
        'por_estado' => $conteos,
    ];
}

/**
 * Resets demo turns and generates a fresh believable workday in America/Mexico_City.
 * Preserves services, non-demo accounts, existing demo operator IDs, and active sessions.
 *
 * @return array{fecha: string, total: int, por_estado: array<string, int>}
 */
function generar_jornada_demo(bool $reset = true, ?DateTimeImmutable $ahora = null): array
{
    $tz = new DateTimeZone('America/Mexico_City');
    $nowDt = ($ahora ?? new DateTimeImmutable('now', $tz))->setTimezone($tz);
    $fecha = $nowDt->format('Y-m-d');

    $resumen = with_transaction(function (PDO $pdo) use ($reset, $nowDt, $fecha): array {
        $lock = $pdo->prepare('SELECT pg_advisory_xact_lock(hashtext(:key))');
        $lock->execute([':key' => DEMO_LOCK_KEY]);

        if ($reset) {
            $pdo->exec('DELETE FROM atenciones');
            $pdo->exec('DELETE FROM turnos');
            // Clean only expired security/session rows so active sessions keep working.
            $pdo->exec('DELETE FROM php_sessions WHERE expires_at <= NOW()');
            $pdo->exec('DELETE FROM rate_limits WHERE window_end <= NOW()');
            $pdo->exec("DELETE FROM login_attempts WHERE (bloqueado_hasta IS NULL AND updated_at < NOW() - INTERVAL '1 day') OR (bloqueado_hasta IS NOT NULL AND bloqueado_hasta <= NOW())");
        } else {
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM turnos WHERE fecha = :fecha');
            $stmt->execute([':fecha' => $fecha]);
            if ((int) $stmt->fetchColumn() > 0) {
                return ['fecha' => $fecha, 'total' => 0, 'por_estado' => []];
            }
        }

        return insertar_jornada_demo_en_tx($pdo, $nowDt);
    });

    $GLOBALS['__filacero_demo_checked_date'] = $fecha;
    return $resumen;
}

/**
 * Lazily generates today's demo workday once if empty, guarded by the shared advisory lock.
 */
function ensure_jornada_demo_hoy(?DateTimeImmutable $ahora = null): bool
{
    $tz = new DateTimeZone('America/Mexico_City');
    $nowDt = ($ahora ?? new DateTimeImmutable('now', $tz))->setTimezone($tz);
    $fecha = $nowDt->format('Y-m-d');

    if (($GLOBALS['__filacero_demo_checked_date'] ?? null) === $fecha) {
        return false;
    }

    $stmt = db()->prepare('SELECT EXISTS (SELECT 1 FROM turnos WHERE fecha = :fecha)');
    $stmt->execute([':fecha' => $fecha]);
    if ((bool) $stmt->fetchColumn()) {
        $GLOBALS['__filacero_demo_checked_date'] = $fecha;
        return false;
    }

    $resumen = generar_jornada_demo(false, $nowDt);
    return $resumen['total'] > 0;
}
