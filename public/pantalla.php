<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

$estado = estado_pantalla();

$pageTitle = 'Pantalla de sala';
$hideNav = false;

require dirname(__DIR__) . '/src/views/header.php';
?>
<main id="contenido-principal" class="max-w-6xl mx-auto w-full px-4 sm:px-6 py-8 flex-1">
  <section class="mb-6 flex flex-wrap items-end justify-between gap-4 pb-5 border-b border-line">
    <div>
      <p class="text-brand font-bold text-xs uppercase tracking-widest">Sala de espera</p>
      <h1 class="text-3xl md:text-4xl font-extrabold tracking-tight text-ink mt-1">Turno actual</h1>
    </div>
    <div class="flex flex-wrap items-center gap-3">
      <span id="estado-conexion" role="status" class="hidden rounded-lg bg-amber-50 border border-amber-300 text-amber-950 text-sm font-semibold px-3 py-2">
        Sin conexión, reintentando...
      </span>
      <button
        id="btn-sonido"
        type="button"
        aria-pressed="false"
        aria-label="Activar aviso sonoro"
        class="inline-flex items-center justify-center gap-2 min-h-11 px-4 rounded-lg border text-sm font-semibold transition cursor-pointer bg-surface text-ink border-line hover:border-brand">
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" class="w-5 h-5 shrink-0" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" d="M17.25 9.75 19.5 12m0 0 2.25 2.25M19.5 12l2.25-2.25M19.5 12l-2.25 2.25m-10.5-6 4.72-4.72a.75.75 0 0 1 1.28.53v15.88a.75.75 0 0 1-1.28.53l-4.72-4.72H4.51c-.88 0-1.704-.507-1.938-1.354A9.009 9.009 0 0 1 2.25 12c0-.83.112-1.633.322-2.396C2.806 8.756 3.63 8.25 4.51 8.25H6.75Z" />
        </svg>
        <span>Sonido apagado</span>
      </button>
    </div>
  </section>

  <div
    id="pantalla-contenido"
    data-endpoint="pantalla-estado.php"
    data-intervalo="3000"
    data-ids="<?= e(implode(',', $estado['turnos_ids'])) ?>">
    <?= pantalla_render_contenido($estado) ?>
  </div>
</main>
<script src="assets/js/pantalla.js" defer></script>
<?php require dirname(__DIR__) . '/src/views/footer.php'; ?>
