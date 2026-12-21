<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

$pdo = db();

if ((int) $pdo->query('SELECT COUNT(*) FROM servicios')->fetchColumn() === 0) {
    $serviciosIniciales = [
        ['ASE', 'Asesoría Académica', 'Orientación sobre materias, cargas y tutorías.'],
        ['CON', 'Constancias y Kardex', 'Emisión de constancias de estudio e historial académico.'],
        ['BEC', 'Becas y Apoyos', 'Información y seguimiento de becas institucionales.'],
        ['INS', 'Inscripciones', 'Trámites de inscripción, reinscripción y bajas.'],
    ];
    foreach ($serviciosIniciales as [$prefijo, $nombre, $descripcion]) {
        create_servicio([
            'prefijo' => $prefijo,
            'nombre' => $nombre,
            'descripcion' => $descripcion,
            'activo' => true,
        ]);
    }
    echo "Servicios iniciales creados (4).\n";
} else {
    echo "Servicios ya existentes: se conservaron.\n";
}

$adminUser = trim((string) (getenv('FILACERO_ADMIN_USER') ?: ''));
$adminPass = (string) (getenv('FILACERO_ADMIN_PASSWORD') ?: '');
if ($adminUser !== '' && $adminPass !== '') {
    if (strlen($adminPass) < 12) {
        fwrite(STDERR, "FILACERO_ADMIN_PASSWORD debe tener al menos 12 caracteres.\n");
        exit(1);
    }
    if (find_operador_por_usuario($adminUser) === null) {
        create_operador('Administrador', $adminUser, $adminPass, 'admin', 1, false);
        echo "Administrador inicial creado desde variables de entorno.\n";
    } else {
        echo "El usuario administrador ya existe: sin cambios.\n";
    }
}

if (in_array('--demo-data', $argv ?? [], true)) {
    if ((int) $pdo->query('SELECT COUNT(*) FROM turnos')->fetchColumn() === 0) {
        $servicios = all_servicios(true);
        if ($servicios !== []) {
            $opDemo = ensure_demo_operador('operador');
            $adminDemo = ensure_demo_operador('admin');

            $t1 = emitir_turno((int) $servicios[0]['id']);
            emitir_turno((int) ($servicios[1]['id'] ?? $servicios[0]['id']));
            emitir_turno((int) $servicios[0]['id']);
            emitir_turno((int) ($servicios[2]['id'] ?? $servicios[0]['id']));
            emitir_turno((int) ($servicios[3]['id'] ?? $servicios[0]['id']));
            $t6 = emitir_turno((int) ($servicios[1]['id'] ?? $servicios[0]['id']));

            llamar_siguiente((int) $opDemo['id'], (int) $opDemo['ventanilla']);
            cambiar_estado((int) $t1['id'], 'en_atencion', (int) $opDemo['id']);
            cambiar_estado((int) $t1['id'], 'atendido', (int) $opDemo['id']);
            cambiar_estado((int) $t6['id'], 'cancelado', (int) $adminDemo['id'], 'El visitante reprogramó su cita');
            llamar_siguiente((int) $opDemo['id'], (int) $opDemo['ventanilla']);

            echo "Turnos de muestra y cuentas demo (sin contraseña conocida) creados.\n";
        }
    } else {
        echo "Ya existen turnos: no se agregaron turnos de muestra.\n";
    }
}
