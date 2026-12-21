<?php
$actual      = $estado['actual'];
$otros       = $estado['otros'];
$espera      = $estado['espera'];
$totalEspera = (int) $estado['total_espera'];
?>
<p class="text-sm font-medium text-muted mb-4 tabular-nums">
  <?= e($totalEspera) ?> <?= $totalEspera === 1 ? 'persona en espera en sala' : 'personas en espera en sala' ?>
</p>

<?php if ($actual === null): ?>
  <section class="bg-board text-white rounded-xl p-10 sm:p-14 text-center mb-8">
    <p class="text-xs font-semibold uppercase tracking-widest text-white/60">Tablero de llamados</p>
    <p class="text-2xl sm:text-4xl font-extrabold mt-3">Sin llamados en este momento</p>
    <p class="text-white/70 text-sm sm:text-base mt-2">En cuanto una ventanilla llame al siguiente folio aparecerá aquí.</p>
  </section>
<?php else: ?>
  <section class="grid lg:grid-cols-3 gap-5 mb-8">
    <article class="lg:col-span-2 bg-board text-white rounded-xl p-8 md:p-12 flex flex-col justify-between gap-8">
      <div>
        <span class="inline-block rounded-md bg-brand px-3 py-1 text-xs font-bold text-white mb-5">
          <?= e($actual['servicio_nombre']) ?>
        </span>
        <p class="text-sm font-semibold uppercase tracking-wider text-white/65">Turno actual</p>
        <p class="text-6xl sm:text-8xl md:text-9xl font-extrabold tracking-tight leading-none mt-2 tabular-nums">
          <?= e($actual['folio']) ?>
        </p>
      </div>
      <div class="pt-6 border-t border-white/15 flex flex-wrap items-baseline justify-between gap-3">
        <p class="text-sm font-semibold uppercase tracking-wider text-white/65">Pasa a</p>
        <p class="text-3xl sm:text-5xl font-extrabold leading-tight tabular-nums text-emerald-300">
          Ventanilla <?= e($actual['ventanilla'] ?? '—') ?>
        </p>
      </div>
    </article>

    <aside class="bg-surface rounded-xl border border-line p-6">
      <h2 class="text-base font-bold text-ink mb-4">Otros en ventanilla</h2>
      <?php if ($otros === []): ?>
        <p class="text-muted text-sm">No hay otros turnos llamados en este momento.</p>
      <?php else: ?>
        <ul class="divide-y divide-line">
          <?php foreach ($otros as $turno): ?>
            <li class="py-3 flex items-center justify-between gap-3">
              <div class="min-w-0">
                <p class="text-2xl font-extrabold text-ink tabular-nums"><?= e($turno['folio']) ?></p>
                <p class="text-muted text-xs truncate"><?= e($turno['servicio_nombre']) ?> · <?= e(hora($turno['llamado_en'] ?? null)) ?></p>
              </div>
              <span class="rounded-md bg-brand-soft text-brand font-bold text-xs px-3 py-1.5 whitespace-nowrap tabular-nums">
                Vent. <?= e($turno['ventanilla'] ?? '—') ?>
              </span>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </aside>
  </section>
<?php endif; ?>

<section>
  <h2 class="text-lg font-bold text-ink mb-4">Espera por servicio</h2>
  <?php if ($espera === []): ?>
    <div class="bg-surface rounded-xl border border-line p-8 text-center">
      <p class="text-muted font-medium">No hay servicios activos en este momento.</p>
    </div>
  <?php else: ?>
    <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
      <?php foreach ($espera as $servicio): ?>
        <?php $pendientes = (int) $servicio['pendientes']; ?>
        <article class="bg-surface rounded-xl border border-line p-5">
          <div class="flex items-center justify-between gap-2 mb-3">
            <span class="inline-block rounded-md bg-brand-soft text-brand font-bold text-xs px-2.5 py-1">
              <?= e($servicio['prefijo']) ?>
            </span>
          </div>
          <h3 class="text-sm font-bold text-ink leading-snug"><?= e($servicio['nombre']) ?></h3>
          <p class="mt-3 text-4xl font-extrabold tabular-nums <?= $pendientes === 0 ? 'text-muted/50' : 'text-ink' ?>">
            <?= e($pendientes) ?>
          </p>
          <p class="text-muted text-xs font-medium mt-0.5">en espera</p>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
