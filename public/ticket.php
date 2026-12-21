<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

$token = input_string($_GET, 't', 64);
$turno = $token !== '' ? find_turno_by_token($token) : null;

if ($turno === null) {
    http_response_code(404);
    $pageTitle = 'Turno no encontrado';
    require dirname(__DIR__) . '/src/views/header.php';
    ?>
    <main id="contenido-principal" class="max-w-6xl mx-auto w-full px-4 sm:px-6 py-12 flex-1">
      <div class="max-w-md mx-auto bg-surface rounded-xl border border-line p-8 text-center">
        <p class="text-6xl font-extrabold text-muted/40 tabular-nums">404</p>
        <h1 class="text-xl font-bold text-ink mt-2">Turno no encontrado</h1>
        <p class="text-muted text-sm mt-2">Verifica el enlace de tu ticket o solicita un turno nuevo en el kiosco.</p>
        <a href="index.php" class="inline-flex items-center justify-center min-h-11 mt-6 bg-brand hover:bg-brand-hover text-white font-semibold px-5 py-2.5 rounded-lg transition">
          Ir al kiosco
        </a>
      </div>
    </main>
    <?php
    require dirname(__DIR__) . '/src/views/footer.php';
    exit;
}

$estado = $turno['estado'];
$esDeHoy = $turno['fecha'] === today();
$personasAntes = personas_antes($turno);
$trackingToken = (string) ($turno['tracking_token'] ?? '');
$trackingUrl = ticket_tracking_url($trackingToken);
$qrDataUri = qr_svg_data_uri($trackingUrl);

$pageTitle = 'Tu turno ' . $turno['folio'];
require dirname(__DIR__) . '/src/views/header.php';
?>
<main id="contenido-principal" class="max-w-6xl mx-auto w-full px-4 sm:px-6 py-8 sm:py-10 flex-1">
  <article class="max-w-md mx-auto bg-surface rounded-xl border border-line overflow-hidden">
    <div class="bg-board text-white px-6 py-7 text-center">
      <p class="text-xs font-bold uppercase tracking-widest text-white/65">Tu turno</p>
      <p class="text-6xl sm:text-7xl font-extrabold tracking-tight mt-2 tabular-nums leading-none"><?= e($turno['folio']) ?></p>
      <p class="text-base font-semibold text-white/90 mt-3"><?= e($turno['servicio_nombre']) ?></p>
    </div>

    <div class="p-6 sm:p-7 text-center">
      <div role="status">
        <?php if ($estado === 'pendiente' && !$esDeHoy): ?>
          <div class="rounded-lg bg-canvas border border-line p-4">
            <p class="font-bold text-ink">Este turno es de otra fecha</p>
            <p class="text-muted text-sm mt-1">Pide un turno nuevo en el kiosco.</p>
          </div>
        <?php elseif ($estado === 'pendiente'): ?>
          <div class="rounded-lg bg-amber-50 border border-amber-200 p-4 text-amber-950">
            <p class="text-lg font-extrabold tabular-nums">
              <?= $personasAntes === 0 ? 'Siguiente en fila' : 'Personas antes que tú: ' . e($personasAntes) ?>
            </p>
            <p class="text-sm mt-1">
              <?= $personasAntes === 0 ? 'Atiende al tablero de la sala cuando se libere una ventanilla.' : 'Espera a que tu folio aparezca en la pantalla de sala.' ?>
            </p>
          </div>
        <?php elseif ($estado === 'llamado'): ?>
          <div class="rounded-lg bg-sky-50 border border-sky-200 p-4 text-sky-950">
            <p class="text-2xl font-extrabold tabular-nums">Pasa a Ventanilla <?= e($turno['ventanilla']) ?></p>
            <p class="text-sm mt-1">Ya te están llamando.</p>
          </div>
        <?php elseif ($estado === 'en_atencion'): ?>
          <div class="rounded-lg bg-brand-soft border border-brand/30 p-4 text-ink">
            <p class="text-xl font-extrabold tabular-nums">En atención, Ventanilla <?= e($turno['ventanilla']) ?></p>
          </div>
        <?php elseif ($estado === 'atendido'): ?>
          <div class="rounded-lg bg-emerald-50 border border-emerald-200 p-4 text-emerald-950">
            <p class="text-xl font-extrabold">Turno atendido</p>
            <p class="text-sm mt-1">Gracias por tu visita.</p>
          </div>
        <?php else: ?>
          <div class="rounded-lg bg-rose-50 border border-rose-200 p-4 text-rose-950">
            <p class="text-xl font-extrabold">Turno cancelado</p>
            <p class="text-sm mt-1">Si aún necesitas atención, solicita un nuevo folio en el kiosco.</p>
          </div>
        <?php endif; ?>
      </div>

      <dl class="grid grid-cols-2 gap-3 mt-5 text-left">
        <div class="bg-canvas border border-line rounded-lg p-3.5">
          <dt class="text-xs font-semibold text-muted uppercase tracking-wide">Estado</dt>
          <dd class="mt-1.5"><?php require dirname(__DIR__) . '/src/views/estado-badge.php'; ?></dd>
        </div>
        <div class="bg-canvas border border-line rounded-lg p-3.5">
          <dt class="text-xs font-semibold text-muted uppercase tracking-wide">Hora de emisión</dt>
          <dd class="font-bold text-ink mt-1.5 tabular-nums"><?= e(hora($turno['creado_en'])) ?></dd>
        </div>
      </dl>

      <div class="mt-6 pt-6 border-t border-dashed border-line flex flex-col items-center">
        <img
          src="<?= e($qrDataUri) ?>"
          alt="Código QR para seguir el turno <?= e($turno['folio']) ?>"
          width="148"
          height="148"
          class="w-36 h-36 rounded-lg border border-line bg-white p-2">
        <p class="text-xs text-muted mt-2.5">Escanea el código para abrir este ticket en tu celular.</p>
      </div>

      <div class="flex flex-col sm:flex-row gap-3 justify-center mt-6 no-print">
        <a
          href="ticket.php?t=<?= e(rawurlencode($trackingToken)) ?>"
          class="inline-flex items-center justify-center min-h-11 bg-brand hover:bg-brand-hover text-white font-semibold px-4 py-2.5 rounded-lg transition">
          Actualizar estado
        </a>
        <a
          href="index.php"
          class="inline-flex items-center justify-center min-h-11 bg-surface hover:bg-canvas text-ink border border-line font-semibold px-4 py-2.5 rounded-lg transition">
          Volver al kiosco
        </a>
      </div>
    </div>
  </article>
</main>
<?php require dirname(__DIR__) . '/src/views/footer.php'; ?>
