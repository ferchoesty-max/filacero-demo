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
$input = 'w-full rounded-xl border border-slate-300 bg-white px-4 py-3 outline-none focus:border-indigo-600 focus:ring-2 focus:ring-indigo-200';
require dirname(__DIR__) . '/src/views/header.php';
?>
<main class="max-w-md mx-auto w-full px-4 py-12">
  <p class="text-indigo-600 font-bold text-xs uppercase tracking-widest">Acceso restringido</p>
  <h1 class="text-3xl font-extrabold mt-1 mb-6">Entrar al panel</h1>

  <?php if ($segundosBloqueo > 0): ?>
    <div role="alert" class="rounded-xl border border-amber-200 bg-amber-50 text-amber-800 p-4 mb-5">
      <p class="font-semibold">Demasiados intentos. Espera <?= e($segundosBloqueo) ?> <?= $segundosBloqueo === 1 ? 'segundo' : 'segundos' ?>.</p>
      <p class="text-sm mt-1">Por seguridad el acceso se pausó un momento. Recarga la página cuando termine el tiempo.</p>
    </div>
  <?php elseif ($error !== null): ?>
    <p role="alert" class="rounded-xl border border-rose-200 bg-rose-50 text-rose-800 font-semibold p-4 mb-5"><?= e($error) ?></p>
  <?php endif; ?>

  <form method="post" action="login.php" class="bg-white rounded-2xl shadow-sm border border-slate-200 p-6 space-y-5">
    <?= csrf_field() ?>
    <div>
      <label class="block font-bold text-sm mb-2" for="usuario">Usuario</label>
      <input id="usuario" name="usuario" class="<?= $input ?>" value="<?= e($usuario) ?>" maxlength="40" autocomplete="username" required autofocus>
    </div>
    <div>
      <label class="block font-bold text-sm mb-2" for="password">Contraseña</label>
      <input id="password" name="password" type="password" class="<?= $input ?>" autocomplete="current-password" required>
    </div>
    <button
      type="submit"
      class="w-full bg-indigo-600 hover:bg-indigo-700 text-white font-semibold px-4 py-2.5 rounded-xl transition cursor-pointer">
      Entrar
    </button>
  </form>
</main>
<?php require dirname(__DIR__) . '/src/views/footer.php'; ?>
