<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

if (operador_actual() !== null) {
    redirect('panel.php');
}

$usuario = '';
$error = null;
$ip = client_ip();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ensure_post_csrf();
    $usuario = input_string($_POST, 'usuario', 40);
    $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';

    if (login_bloqueado($usuario, $ip)) {
        $error = null;
    } elseif ($usuario === '' || $password === '') {
        $error = 'Escribe tu usuario y contraseña.';
    } else {
        $operador = verificar_credenciales($usuario, $password);
        if ($operador === null) {
            registrar_intento_fallido($usuario, $ip);
            $error = login_bloqueado($usuario, $ip) ? null : 'Usuario o contraseña incorrectos.';
        } else {
            limpiar_intentos_login($usuario, $ip);
            iniciar_sesion($operador);
            set_flash('Bienvenido, ' . $operador['nombre'] . '. Estás en la Ventanilla ' . $operador['ventanilla'] . '.');
            redirect('panel.php');
        }
    }
}

$segundosBloqueo = $usuario !== '' ? segundos_bloqueo_restantes($usuario, $ip) : 0;

$pageTitle = 'Acceso de operadores';
$input = 'w-full min-h-11 rounded-lg border border-line bg-white px-4 py-2.5 text-ink placeholder:text-muted/60 focus:border-brand';
require dirname(__DIR__) . '/src/views/header.php';
?>
<main id="contenido-principal" class="max-w-md mx-auto w-full px-4 sm:px-6 py-10 sm:py-12 flex-1">
  <div class="mb-6">
    <p class="text-brand font-bold text-xs uppercase tracking-widest">Acceso de personal</p>
    <h1 class="text-3xl font-extrabold tracking-tight text-ink mt-1">Entrar al panel</h1>
    <p class="text-muted text-sm mt-2">Administra turnos en ventanilla, servicios y métricas diarias.</p>
  </div>

  <?php if ($segundosBloqueo > 0): ?>
    <div role="alert" class="rounded-xl border border-amber-300 bg-amber-50 text-amber-950 p-4 mb-5">
      <p class="font-bold text-sm">Demasiados intentos. Espera <?= e($segundosBloqueo) ?> <?= $segundosBloqueo === 1 ? 'segundo' : 'segundos' ?>.</p>
      <p class="text-xs mt-1">El acceso se pausó temporalmente por seguridad.</p>
    </div>
  <?php elseif ($error !== null): ?>
    <p role="alert" class="rounded-xl border border-rose-200 bg-rose-50 text-rose-900 font-semibold text-sm p-4 mb-5"><?= e($error) ?></p>
  <?php endif; ?>

  <section class="bg-brand-soft rounded-xl border border-brand/30 p-5 mb-6" aria-labelledby="demo-heading">
    <div class="flex items-start justify-between gap-2 mb-2">
      <h2 id="demo-heading" class="text-sm font-extrabold text-ink">Modo demostración</h2>
      <span class="shrink-0 rounded-md bg-brand text-white text-xs font-bold px-2 py-0.5">Sin clave</span>
    </div>
    <p class="text-xs text-muted leading-relaxed mb-4">
      Entorno de prueba con datos ficticios. Entra con un clic: el operador atiende la fila y el administrador demo consulta catálogo, métricas y CSV en modo lectura.
    </p>
    <div class="grid sm:grid-cols-2 gap-3">
      <form method="post" action="demo-login.php">
        <?= csrf_field() ?>
        <input type="hidden" name="rol" value="operador">
        <button
          type="submit"
          class="w-full min-h-11 bg-brand hover:bg-brand-hover text-white text-sm font-semibold px-4 py-2.5 rounded-lg transition cursor-pointer">
          Probar como operador
        </button>
      </form>
      <form method="post" action="demo-login.php">
        <?= csrf_field() ?>
        <input type="hidden" name="rol" value="admin">
        <button
          type="submit"
          class="w-full min-h-11 bg-surface hover:bg-canvas text-brand border border-brand text-sm font-semibold px-4 py-2.5 rounded-lg transition cursor-pointer">
          Probar como admin
        </button>
      </form>
    </div>
  </section>

  <form method="post" action="login.php" class="bg-surface rounded-xl border border-line p-6 space-y-4">
    <?= csrf_field() ?>
    <p class="text-xs font-bold uppercase tracking-wider text-muted">Cuenta de personal</p>
    <div>
      <label class="block font-semibold text-sm text-ink mb-1.5" for="usuario">Usuario</label>
      <input id="usuario" name="usuario" class="<?= $input ?>" value="<?= e($usuario) ?>" maxlength="40" autocomplete="username" required>
    </div>
    <div>
      <label class="block font-semibold text-sm text-ink mb-1.5" for="password">Contraseña</label>
      <input id="password" name="password" type="password" class="<?= $input ?>" autocomplete="current-password" required>
    </div>
    <button
      type="submit"
      class="w-full min-h-11 bg-board hover:bg-ink/90 text-white font-semibold px-4 py-2.5 rounded-lg transition cursor-pointer">
      Entrar
    </button>
  </form>
</main>
<?php require dirname(__DIR__) . '/src/views/footer.php'; ?>
