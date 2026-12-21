<?php
declare(strict_types=1);

const LOGIN_INTENTOS_MAXIMOS = 5;
const LOGIN_SEGUNDOS_BLOQUEO = 60;
const DUMMY_PASSWORD_HASH = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';

function find_operador_por_usuario(string $usuario): ?array
{
    $stmt = db()->prepare('SELECT * FROM operadores WHERE usuario = :usuario');
    $stmt->execute([':usuario' => $usuario]);
    return $stmt->fetch() ?: null;
}

function find_operador(int $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM operadores WHERE id = :id');
    $stmt->execute([':id' => $id]);
    return $stmt->fetch() ?: null;
}

function create_operador(
    string $nombre,
    string $usuario,
    string $password,
    string $rol,
    int $ventanilla,
    bool $esDemo = false
): int {
    if (!in_array($rol, ['operador', 'admin'], true)) {
        throw new InvalidArgumentException('Rol inválido.');
    }
    $stmt = db()->prepare(
        'INSERT INTO operadores(nombre, usuario, password_hash, rol, ventanilla, activo, es_demo, created_at)
         VALUES(:nombre, :usuario, :hash, :rol, :ventanilla, true, :es_demo, :created_at)
         RETURNING id'
    );
    $stmt->bindValue(':nombre', $nombre, PDO::PARAM_STR);
    $stmt->bindValue(':usuario', $usuario, PDO::PARAM_STR);
    $stmt->bindValue(':hash', password_hash($password, PASSWORD_DEFAULT), PDO::PARAM_STR);
    $stmt->bindValue(':rol', $rol, PDO::PARAM_STR);
    $stmt->bindValue(':ventanilla', $ventanilla, PDO::PARAM_INT);
    $stmt->bindValue(':es_demo', $esDemo, PDO::PARAM_BOOL);
    $stmt->bindValue(':created_at', now(), PDO::PARAM_STR);
    $stmt->execute();
    return (int) $stmt->fetchColumn();
}

function verificar_credenciales(string $usuario, string $password): ?array
{
    $operador = find_operador_por_usuario($usuario);
    $hash = ($operador !== null && (bool) $operador['activo'])
        ? (string) $operador['password_hash']
        : DUMMY_PASSWORD_HASH;
    $ok = password_verify($password, $hash);

    if ($operador === null || !(bool) $operador['activo'] || (bool) $operador['es_demo'] || !$ok) {
        return null;
    }

    return $operador;
}

function normalizar_usuario_intento(string $usuario): string
{
    return mb_strtolower(trim($usuario), 'UTF-8');
}

function segundos_bloqueo_restantes(string $usuario = '', string $ip = '0.0.0.0'): int
{
    $stmt = db()->prepare(
        'SELECT GREATEST(0, CEIL(EXTRACT(EPOCH FROM (bloqueado_hasta - NOW()))))::int
         FROM login_attempts
         WHERE usuario = :usuario AND ip = :ip'
    );
    $stmt->execute([
        ':usuario' => normalizar_usuario_intento($usuario),
        ':ip' => $ip,
    ]);
    $val = $stmt->fetchColumn();
    return $val === false ? 0 : max(0, (int) $val);
}

function login_bloqueado(string $usuario = '', string $ip = '0.0.0.0'): bool
{
    return segundos_bloqueo_restantes($usuario, $ip) > 0;
}

function registrar_intento_fallido(string $usuario = '', string $ip = '0.0.0.0'): void
{
    $stmt = db()->prepare(
        "INSERT INTO login_attempts (usuario, ip, intentos, bloqueado_hasta, updated_at)
         VALUES (:usuario, :ip, 1, NULL, NOW())
         ON CONFLICT (usuario, ip) DO UPDATE
         SET intentos = CASE
                 WHEN login_attempts.bloqueado_hasta IS NOT NULL AND login_attempts.bloqueado_hasta > NOW()
                     THEN login_attempts.intentos
                 WHEN login_attempts.intentos + 1 >= :max_intentos THEN 0
                 ELSE login_attempts.intentos + 1
             END,
             bloqueado_hasta = CASE
                 WHEN login_attempts.bloqueado_hasta IS NOT NULL AND login_attempts.bloqueado_hasta > NOW()
                     THEN login_attempts.bloqueado_hasta
                 WHEN login_attempts.intentos + 1 >= :max_intentos2
                     THEN NOW() + make_interval(secs => :bloqueo)
                 ELSE NULL
             END,
             updated_at = NOW()"
    );
    $stmt->bindValue(':usuario', normalizar_usuario_intento($usuario), PDO::PARAM_STR);
    $stmt->bindValue(':ip', $ip, PDO::PARAM_STR);
    $stmt->bindValue(':max_intentos', LOGIN_INTENTOS_MAXIMOS, PDO::PARAM_INT);
    $stmt->bindValue(':max_intentos2', LOGIN_INTENTOS_MAXIMOS, PDO::PARAM_INT);
    $stmt->bindValue(':bloqueo', LOGIN_SEGUNDOS_BLOQUEO, PDO::PARAM_INT);
    $stmt->execute();
}

function limpiar_intentos_login(string $usuario = '', string $ip = '0.0.0.0'): void
{
    $stmt = db()->prepare('DELETE FROM login_attempts WHERE usuario = :usuario AND ip = :ip');
    $stmt->execute([
        ':usuario' => normalizar_usuario_intento($usuario),
        ':ip' => $ip,
    ]);
}

function ensure_demo_operador(string $rol): array
{
    if (!in_array($rol, ['operador', 'admin'], true)) {
        throw new InvalidArgumentException('Rol demo invalido.');
    }
    $usuario = $rol === 'admin' ? 'demo_admin' : 'demo_operador';
    $existente = find_operador_por_usuario($usuario);
    if ($existente !== null) {
        return $existente;
    }

    $nombre = $rol === 'admin' ? 'Admin Demo' : 'Operador Demo';
    $ventanilla = $rol === 'admin' ? 1 : 2;
    $randomPassword = bin2hex(random_bytes(32));
    $id = create_operador($nombre, $usuario, $randomPassword, $rol, $ventanilla, true);
    $creado = find_operador($id);
    if ($creado === null) {
        throw new RuntimeException('No se pudo crear la cuenta demo.');
    }
    return $creado;
}

function iniciar_sesion(array $operador): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
    $_SESSION['operador'] = [
        'id' => (int) $operador['id'],
        'nombre' => (string) $operador['nombre'],
        'usuario' => (string) $operador['usuario'],
        'rol' => (string) $operador['rol'],
        'ventanilla' => (int) $operador['ventanilla'],
        'es_demo' => (bool) ($operador['es_demo'] ?? false),
    ];
    $_SESSION['_last_activity'] = time();
}

function cerrar_sesion(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

function operador_actual(): ?array
{
    return isset($_SESSION['operador']['id']) ? $_SESSION['operador'] : null;
}

function require_login(): array
{
    $operador = operador_actual();
    if ($operador === null) {
        set_flash('Inicia sesión para entrar al panel.', 'error');
        redirect('login.php');
    }
    return $operador;
}

function es_admin(): bool
{
    $operador = operador_actual();
    return $operador !== null && $operador['rol'] === 'admin';
}

function es_demo(): bool
{
    $operador = operador_actual();
    return $operador !== null && (bool) ($operador['es_demo'] ?? false);
}

function render_forbidden(string $titulo, string $mensaje): never
{
    http_response_code(403);
    $pageTitle = $titulo;
    require __DIR__ . '/views/header.php';
    ?>
    <main id="contenido-principal" class="max-w-6xl mx-auto w-full px-4 sm:px-6 py-12">
      <div class="max-w-md mx-auto bg-surface rounded-xl border border-line p-8 text-center">
        <p class="text-6xl font-extrabold text-line tabular-nums">403</p>
        <h1 class="text-xl font-bold text-ink mt-2"><?= e($titulo) ?></h1>
        <p class="text-sm text-muted mt-2"><?= e($mensaje) ?></p>
        <a
          href="panel.php"
          class="inline-flex items-center justify-center min-h-11 mt-6 bg-brand hover:bg-brand-hover text-white text-sm font-semibold px-5 rounded-lg transition">
          Volver al panel
        </a>
      </div>
    </main>
    <?php
    require __DIR__ . '/views/footer.php';
    exit;
}

function require_admin(): array
{
    $operador = require_login();
    if (es_admin()) {
        return $operador;
    }

    render_forbidden('No tienes permiso para entrar aquí', 'Sección solo disponible para administradores.');
}

function require_non_demo_admin(): array
{
    $operador = require_admin();
    if (!es_demo()) {
        return $operador;
    }

    render_forbidden('Acción restringida en modo demo', 'La cuenta de administrador demo es de solo lectura para cambios de catálogo o configuración.');
}
