<?php
$bodyClasses = $bodyClass ?? 'min-h-screen flex flex-col bg-canvas text-ink';
$flash = pull_flash();

$operadorNav = function_exists('operador_actual') ? operador_actual() : null;
$paginaActual = basename($_SERVER['SCRIPT_NAME'] ?? '');

$enlacesNav = [
    [
        'url' => 'index.php',
        'texto' => 'Kiosco',
        'paginas' => ['index.php', 'ticket.php'],
        'icono' => 'M16.5 6v.75m0 3v.75m0 3v.75m0 3V18m-9-5.25h5.25M7.5 15h3M3.375 5.25c-.621 0-1.125.504-1.125 1.125v3.026a2.999 2.999 0 0 1 0 5.198v3.026c0 .621.504 1.125 1.125 1.125h17.25c.621 0 1.125-.504 1.125-1.125v-3.026a2.999 2.999 0 0 1 0-5.198V6.375c0-.621-.504-1.125-1.125-1.125H3.375Z',
    ],
    [
        'url' => 'pantalla.php',
        'texto' => 'Pantalla',
        'paginas' => ['pantalla.php'],
        'icono' => 'M6 20.25h12m-7.5-3v3m3-3v3m-10.125-3h17.25c.621 0 1.125-.504 1.125-1.125V4.875c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125Z',
    ],
];

if ($operadorNav !== null) {
    $enlacesNav[] = [
        'url' => 'panel.php',
        'texto' => 'Panel',
        'paginas' => ['panel.php'],
        'icono' => 'M3.75 6A2.25 2.25 0 0 1 6 3.75h2.25A2.25 2.25 0 0 1 10.5 6v2.25a2.25 2.25 0 0 1-2.25 2.25H6a2.25 2.25 0 0 1-2.25-2.25V6ZM3.75 15.75A2.25 2.25 0 0 1 6 13.5h2.25a2.25 2.25 0 0 1 2.25 2.25V18a2.25 2.25 0 0 1-2.25 2.25H6A2.25 2.25 0 0 1 3.75 18v-2.25ZM13.5 6a2.25 2.25 0 0 1 2.25-2.25H18A2.25 2.25 0 0 1 20.25 6v2.25A2.25 2.25 0 0 1 18 10.5h-2.25a2.25 2.25 0 0 1-2.25-2.25V6ZM13.5 15.75a2.25 2.25 0 0 1 2.25-2.25H18a2.25 2.25 0 0 1 2.25 2.25V18A2.25 2.25 0 0 1 18 20.25h-2.25A2.25 2.25 0 0 1 13.5 18v-2.25Z',
    ];
    if (es_admin()) {
        $enlacesNav[] = [
            'url' => 'servicios.php',
            'texto' => 'Servicios',
            'paginas' => ['servicios.php', 'servicio-editar.php'],
            'icono' => 'M10.5 6h9.75M10.5 6a1.5 1.5 0 1 1-3 0m3 0a1.5 1.5 0 1 0-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-9.75 0h9.75',
        ];
        $enlacesNav[] = [
            'url' => 'metricas.php',
            'texto' => 'Métricas',
            'paginas' => ['metricas.php'],
            'icono' => 'M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 0 1 3 19.875v-6.75ZM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V8.625ZM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V4.125Z',
        ];
    }

    preg_match_all('/(?<!\p{L})\p{L}/u', (string) $operadorNav['nombre'], $navLetras);
    $inicialesNav = strtoupper(implode('', array_slice($navLetras[0], 0, 2)));
    $rolNav = $operadorNav['rol'] === 'admin' ? 'Administrador' : 'Operador';
    if (!empty($operadorNav['es_demo'])) {
        $rolNav .= ' demo';
    }
}
?>
<!doctype html>
<html lang="es">
  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="FilaCero: gestión de turnos y ventanillas de atención con folio seguro, QR de seguimiento y métricas diarias.">
    <meta name="theme-color" content="#0f6e5e">
    <title><?= e($pageTitle ?? 'Inicio') ?> | FilaCero</title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 28 28'%3E%3Crect x='2' y='4' width='24' height='20' rx='5' fill='%230f6e5e'/%3E%3Crect x='7' y='10' width='14' height='3' rx='1.5' fill='%23ffffff'/%3E%3Crect x='7' y='15.5' width='8.5' height='3' rx='1.5' fill='%23a7dfd4'/%3E%3C/svg%3E">
    <link rel="preload" href="assets/fonts/plus-jakarta-sans-latin-400-normal.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="assets/fonts/plus-jakarta-sans-latin-700-normal.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="assets/css/app.css">
  </head>
  <body class="<?= e($bodyClasses) ?>">
    <a href="#contenido-principal" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-lg focus:bg-brand focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-white">
      Saltar al contenido
    </a>
    <?php if (empty($hideNav)): ?>
      <header class="bg-surface border-b border-line">
        <nav aria-label="Navegación principal" class="max-w-6xl mx-auto px-4 sm:px-6 py-3 flex flex-wrap gap-3 items-center justify-between">
          <a href="index.php" class="inline-flex items-center gap-2.5 text-xl font-extrabold tracking-tight text-ink">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 28 28" class="w-7 h-7 shrink-0" aria-hidden="true">
              <rect x="2" y="4" width="24" height="20" rx="5" fill="#0f6e5e" />
              <rect x="7" y="10" width="14" height="3" rx="1.5" fill="#ffffff" />
              <rect x="7" y="15.5" width="8.5" height="3" rx="1.5" fill="#a7dfd4" />
            </svg>
            <span>Fila<span class="text-brand">Cero</span></span>
          </a>

          <div class="flex flex-wrap items-center gap-1.5 sm:gap-2 text-sm font-semibold">
            <?php foreach ($enlacesNav as $navEnlace): ?>
              <?php $navActivo = in_array($paginaActual, $navEnlace['paginas'], true); ?>
              <a
                href="<?= e($navEnlace['url']) ?>"
                title="<?= e($navEnlace['texto']) ?>"
                aria-label="<?= e($navEnlace['texto']) ?>"
                <?= $navActivo ? 'aria-current="page"' : '' ?>
                class="inline-flex items-center justify-center gap-2 min-h-11 min-w-11 px-3 rounded-lg border transition <?= $navActivo ? 'border-brand bg-brand-soft text-brand' : 'border-transparent text-muted hover:bg-canvas hover:text-ink' ?>">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" class="w-5 h-5 shrink-0" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" d="<?= $navEnlace['icono'] ?>" />
                </svg>
                <span class="hidden sm:inline"><?= e($navEnlace['texto']) ?></span>
              </a>
            <?php endforeach; ?>

            <?php if ($operadorNav !== null): ?>
              <div class="flex items-center gap-2 sm:ml-2 sm:pl-3 sm:border-l sm:border-line">
                <span class="w-9 h-9 shrink-0 rounded-full bg-ink text-white text-xs font-bold flex items-center justify-center" aria-hidden="true">
                  <?= e($inicialesNav) ?>
                </span>
                <span class="hidden md:flex flex-col leading-tight">
                  <span class="text-ink text-sm"><?= e($operadorNav['nombre']) ?></span>
                  <span class="text-xs font-medium text-muted"><?= e($rolNav) ?> · Ventanilla <?= e($operadorNav['ventanilla']) ?></span>
                </span>
                <form method="post" action="logout.php">
                  <?= csrf_field() ?>
                  <button
                    type="submit"
                    title="Cerrar sesión"
                    aria-label="Cerrar sesión"
                    class="inline-flex items-center justify-center gap-1.5 min-h-11 min-w-11 px-3 rounded-lg border border-rose-200 text-rose-800 hover:bg-rose-50 transition cursor-pointer">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" class="w-5 h-5 shrink-0" aria-hidden="true">
                      <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0 0 13.5 3h-6a2.25 2.25 0 0 0-2.25 2.25v13.5A2.25 2.25 0 0 0 7.5 21h6a2.25 2.25 0 0 0 2.25-2.25V15m3 0 3-3m0 0-3-3m3 3H9" />
                    </svg>
                    <span class="hidden sm:inline">Salir</span>
                  </button>
                </form>
              </div>
            <?php else: ?>
              <a
                href="login.php"
                class="inline-flex items-center justify-center gap-2 min-h-11 px-4 rounded-lg border transition sm:ml-2 <?= $paginaActual === 'login.php' ? 'border-brand bg-brand text-white' : 'border-brand text-brand hover:bg-brand-soft' ?>">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" class="w-5 h-5 shrink-0" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z" />
                </svg>
                <span>Operadores</span>
              </a>
            <?php endif; ?>
          </div>
        </nav>
      </header>
    <?php endif; ?>
    <?php if ($flash !== null): ?>
      <?php
        $flashType = $flash['type'] ?? 'success';
        $isError = $flashType === 'error';
        $flashStyles = match ($flashType) {
            'error' => 'bg-rose-50 border-rose-200 text-rose-900',
            'warning' => 'bg-amber-50 border-amber-300 text-amber-950',
            'info'    => 'bg-brand-soft border-brand/30 text-ink',
            default => 'bg-emerald-50 border-emerald-200 text-emerald-950',
        };
      ?>
      <div class="<?= $isError ? '' : 'aviso-temporal ' ?>max-w-6xl mx-auto w-full px-4 sm:px-6 pt-5" role="status">
        <div class="rounded-lg border px-4 py-3 text-sm font-semibold <?= $flashStyles ?>">
          <?= e($flash['message']) ?>
        </div>
      </div>
    <?php endif; ?>
