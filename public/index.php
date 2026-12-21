<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ensure_post_csrf();
    $bucket = 'kiosco:' . client_ip() . ':' . substr(hash('sha256', session_id()), 0, 16);
    if (!check_rate_limit($bucket, 5, 60)) {
        set_flash('Demasiados turnos solicitados en un minuto. Espera un momento antes de pedir otro.', 'error');
        redirect('index.php');
    }
    try {
        $turno = emitir_turno(input_id($_POST, 'servicio_id'));
        redirect('ticket.php?t=' . rawurlencode((string) $turno['tracking_token']));
    } catch (ReglaNegocioException $ex) {
        set_flash($ex->getMessage(), 'error');
        redirect('index.php');
    }
}

ensure_jornada_demo_hoy();

$servicios = all_servicios(true);
$esperaRows = espera_por_servicio();
$esperaPorId = [];
$totalEspera = 0;
foreach ($esperaRows as $row) {
    $pendientes = (int) $row['pendientes'];
    $esperaPorId[(int) $row['id']] = $pendientes;
    $totalEspera += $pendientes;
}
$pageTitle = 'Kiosco de turnos';
require dirname(__DIR__) . '/src/views/header.php';
?>
<main id="contenido-principal" class="max-w-6xl mx-auto w-full px-4 sm:px-6 py-8 sm:py-10 flex-1">
  <section class="mb-8 flex flex-col sm:flex-row sm:items-end justify-between gap-4 pb-6 border-b border-line">
    <div>
      <p class="text-brand font-bold text-xs uppercase tracking-widest">Kiosco de atención</p>
      <h1 class="text-3xl md:text-4xl font-extrabold tracking-tight text-ink mt-1">Selecciona tu trámite</h1>
      <p class="text-muted mt-2 text-sm sm:text-base max-w-xl">Elige un servicio para recibir tu folio con código QR y seguir tu lugar desde el celular.</p>
    </div>
    <div class="inline-flex items-center gap-2.5 self-start sm:self-auto bg-surface border border-line rounded-xl px-4 py-2.5">
      <span class="w-2.5 h-2.5 rounded-full <?= $totalEspera > 0 ? 'bg-brand' : 'bg-muted/40' ?>" aria-hidden="true"></span>
      <span class="text-sm font-semibold text-ink tabular-nums">
        <?= e($totalEspera) ?> <?= $totalEspera === 1 ? 'persona en espera' : 'personas en espera' ?>
      </span>
    </div>
  </section>

  <?php if ($servicios === []): ?>
    <div class="bg-surface rounded-xl border border-line p-10 text-center">
      <p class="text-lg font-bold text-ink">No hay servicios disponibles</p>
      <p class="text-muted text-sm mt-2">Por el momento no se pueden emitir turnos. Intenta más tarde o consulta en ventanilla.</p>
    </div>
  <?php else: ?>
    <section class="grid sm:grid-cols-2 gap-5" aria-label="Servicios disponibles">
      <?php foreach ($servicios as $servicio): ?>
        <?php $enFila = $esperaPorId[(int) $servicio['id']] ?? 0; ?>
        <article class="bg-surface rounded-xl border border-line p-6 flex flex-col justify-between gap-5">
          <div>
            <div class="flex items-center justify-between gap-3 mb-4">
              <span class="inline-flex items-center rounded-md bg-brand-soft text-brand font-extrabold text-xs tracking-wide px-2.5 py-1">
                <?= e($servicio['prefijo']) ?>
              </span>
              <span class="text-xs font-semibold tabular-nums <?= $enFila > 0 ? 'text-ink' : 'text-muted' ?>">
                <?= e($enFila) ?> en fila
              </span>
            </div>
            <h2 class="text-xl font-bold text-ink leading-snug"><?= e($servicio['nombre']) ?></h2>
            <?php if ($servicio['descripcion'] !== ''): ?>
              <p class="text-muted text-sm mt-2 leading-relaxed"><?= e($servicio['descripcion']) ?></p>
            <?php endif; ?>
          </div>
          <form method="post" action="index.php" data-confirm="¿Quieres tomar un turno para <?= e($servicio['nombre']) ?>?">
            <?= csrf_field() ?>
            <input type="hidden" name="servicio_id" value="<?= e($servicio['id']) ?>">
            <button type="submit" class="w-full min-h-11 bg-brand hover:bg-brand-hover text-white font-semibold px-4 py-2.5 rounded-lg transition cursor-pointer">
              Tomar turno
            </button>
          </form>
        </article>
      <?php endforeach; ?>
    </section>
  <?php endif; ?>
</main>
<script src="assets/js/app.js"></script>
<?php require dirname(__DIR__) . '/src/views/footer.php'; ?>
