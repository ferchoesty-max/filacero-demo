<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

require_login();

$operador    = operador_actual();
$turnoActivo = turno_activo_de((int) $operador['id']);
$cola        = cola_pendiente();
$totalEnFila = count($cola);
$servicios   = all_servicios(true);

$pageTitle = 'Panel del operador';
require __DIR__ . '/../src/views/header.php';
?>
<main id="contenido-principal" class="max-w-6xl mx-auto w-full px-4 sm:px-6 py-8 flex-1">
  <div class="mb-6 flex flex-col sm:flex-row sm:items-end justify-between gap-3 pb-5 border-b border-line">
    <div>
      <p class="text-brand font-bold text-xs uppercase tracking-widest">Atención en ventanilla</p>
      <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-ink mt-1">Panel de atención</h1>
      <p class="text-sm text-muted mt-1">
        <?= e($operador['nombre']) ?> · <span class="font-semibold text-ink tabular-nums">Ventanilla <?= e((string) $operador['ventanilla']) ?></span>
      </p>
    </div>
    <span class="inline-flex items-center self-start sm:self-auto px-3 py-1.5 rounded-lg text-xs font-bold bg-brand-soft text-brand tabular-nums">
      <?= e((string) $totalEnFila) ?> en fila
    </span>
  </div>

  <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
    <section class="lg:col-span-5" aria-labelledby="turno-activo-heading">
      <div class="bg-surface rounded-xl border border-line p-6">
        <h2 id="turno-activo-heading" class="text-base font-bold text-ink mb-4">Turno en mi ventanilla</h2>

        <?php if ($turnoActivo === null): ?>
          <div class="rounded-lg bg-canvas border border-dashed border-line p-6 text-center mb-5">
            <p class="text-sm font-semibold text-ink">Ventanilla libre</p>
            <p class="text-xs text-muted mt-1">Llama al siguiente folio pendiente cuando estés listo.</p>
          </div>

          <form method="post" action="turno-accion.php" class="space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="accion" value="llamar">

            <div>
              <label for="servicio_id" class="block text-xs font-bold uppercase tracking-wider text-muted mb-1.5">
                Filtrar por servicio
              </label>
              <select
                id="servicio_id"
                name="servicio_id"
                class="w-full min-h-11 rounded-lg border border-line bg-white px-3 py-2.5 text-sm text-ink focus:border-brand">
                <option value="">Cualquier servicio</option>
                <?php foreach ($servicios as $servicio): ?>
                  <option value="<?= e((string) $servicio['id']) ?>">
                    <?= e($servicio['prefijo']) ?> · <?= e($servicio['nombre']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <button
              type="submit"
              class="w-full min-h-11 bg-brand hover:bg-brand-hover text-white font-semibold px-4 py-2.5 rounded-lg transition cursor-pointer">
              Llamar siguiente
            </button>
          </form>
        <?php else: ?>
          <div class="rounded-xl bg-board text-white p-6 text-center mb-5">
            <p class="text-xs font-bold uppercase tracking-wider text-white/65">
              <?= e($turnoActivo['servicio_nombre']) ?>
            </p>
            <p class="text-5xl sm:text-6xl font-extrabold my-2 tracking-tight tabular-nums leading-none">
              <?= e($turnoActivo['folio']) ?>
            </p>
            <div class="mt-3">
              <?php
              $estado = $turnoActivo['estado'];
              require __DIR__ . '/../src/views/estado-badge.php';
              ?>
            </div>
          </div>

          <div class="space-y-3">
            <?php if ($turnoActivo['estado'] === 'llamado'): ?>
              <form method="post" action="turno-accion.php">
                <?= csrf_field() ?>
                <input type="hidden" name="accion" value="en_atencion">
                <input type="hidden" name="turno_id" value="<?= e((string) $turnoActivo['id']) ?>">
                <button
                  type="submit"
                  class="w-full min-h-11 bg-brand hover:bg-brand-hover text-white font-semibold px-4 py-2.5 rounded-lg transition cursor-pointer">
                  Iniciar atención
                </button>
              </form>
            <?php endif; ?>

            <?php if ($turnoActivo['estado'] === 'en_atencion'): ?>
              <form method="post" action="turno-accion.php">
                <?= csrf_field() ?>
                <input type="hidden" name="accion" value="atendido">
                <input type="hidden" name="turno_id" value="<?= e((string) $turnoActivo['id']) ?>">
                <button
                  type="submit"
                  class="w-full min-h-11 bg-emerald-700 hover:bg-emerald-800 text-white font-semibold px-4 py-2.5 rounded-lg transition cursor-pointer">
                  Marcar atendido
                </button>
              </form>
            <?php endif; ?>

            <form
              method="post"
              action="turno-accion.php"
              data-confirm="¿Seguro que deseas cancelar el turno <?= e($turnoActivo['folio']) ?>?"
              class="pt-4 border-t border-line space-y-3">
              <?= csrf_field() ?>
              <input type="hidden" name="accion" value="cancelado">
              <input type="hidden" name="turno_id" value="<?= e((string) $turnoActivo['id']) ?>">

              <div>
                <label for="motivo" class="block text-xs font-semibold text-muted mb-1">
                  Motivo de cancelación (opcional, máx. 120 caracteres)
                </label>
                <input
                  type="text"
                  id="motivo"
                  name="motivo"
                  maxlength="120"
                  placeholder="Ej. No se presentó en ventanilla"
                  class="w-full min-h-11 rounded-lg border border-line bg-white px-3 py-2 text-sm text-ink placeholder:text-muted/60 focus:border-rose-500">
              </div>

              <button
                type="submit"
                class="w-full min-h-11 bg-surface hover:bg-rose-50 text-rose-800 border border-rose-300 font-semibold px-4 py-2 rounded-lg transition cursor-pointer">
                Cancelar turno
              </button>
            </form>
          </div>
        <?php endif; ?>
      </div>
    </section>

    <section class="lg:col-span-7" aria-labelledby="cola-heading">
      <div class="bg-surface rounded-xl border border-line p-6">
        <div class="flex items-center justify-between gap-3 mb-4">
          <h2 id="cola-heading" class="text-base font-bold text-ink">Cola de pendientes</h2>
          <span class="text-xs font-semibold text-muted tabular-nums">Orden de llegada</span>
        </div>

        <?php if ($totalEnFila === 0): ?>
          <div class="rounded-lg bg-canvas border border-dashed border-line p-8 text-center">
            <p class="text-ink font-semibold">No hay turnos pendientes</p>
            <p class="text-sm text-muted mt-1">Los nuevos turnos emitidos en el kiosco aparecerán aquí.</p>
          </div>
        <?php else: ?>
          <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
              <thead>
                <tr class="border-b border-line text-xs font-bold uppercase tracking-wider text-muted">
                  <th class="py-3 px-2 whitespace-nowrap">Folio</th>
                  <th class="py-3 px-2">Servicio</th>
                  <th class="py-3 px-2 hidden sm:table-cell whitespace-nowrap">Hora</th>
                  <th class="py-3 px-2 text-right whitespace-nowrap">Estado</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-line text-sm">
                <?php foreach ($cola as $turno): ?>
                  <tr class="hover:bg-canvas/70 transition">
                    <td class="py-3 px-2 font-extrabold text-ink tabular-nums whitespace-nowrap"><?= e($turno['folio']) ?></td>
                    <td class="py-3 px-2 text-ink">
                      <span><?= e($turno['servicio_nombre']) ?></span>
                      <span class="block sm:hidden text-xs text-muted tabular-nums mt-0.5"><?= e(hora($turno['creado_en'])) ?></span>
                    </td>
                    <td class="py-3 px-2 text-muted tabular-nums hidden sm:table-cell whitespace-nowrap"><?= e(hora($turno['creado_en'])) ?></td>
                    <td class="py-3 px-2 text-right whitespace-nowrap">
                      <?php
                      $estado = $turno['estado'];
                      require __DIR__ . '/../src/views/estado-badge.php';
                      ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </section>
  </div>
</main>
<script src="assets/js/app.js"></script>
<?php require __DIR__ . '/../src/views/footer.php'; ?>
