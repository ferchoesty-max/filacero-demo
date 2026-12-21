<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

require_admin();

$fechaPedida = input_string($_GET, 'fecha', 10);
$fecha = today();

if ($fechaPedida !== '') {
    if (fecha_valida($fechaPedida)) {
        $fecha = $fechaPedida;
    } else {
        set_flash('La fecha indicada no es válida. Se muestran las métricas de hoy.', 'warning');
    }
}

if ($fecha === today()) {
    ensure_jornada_demo_hoy();
}

$m = metricas_del_dia($fecha);
$porHora = turnos_por_hora($fecha);
$porServicio = espera_promedio_por_servicio($fecha);

$maxHora = 1;
foreach ($porHora as $h) {
    if ($h['total'] > $maxHora) {
        $maxHora = $h['total'];
    }
}

$maxEspera = 0;
foreach ($porServicio as $s) {
    if ($s['espera_promedio'] !== null && $s['espera_promedio'] > $maxEspera) {
        $maxEspera = $s['espera_promedio'];
    }
}

$pageTitle = 'Métricas del día';
require __DIR__ . '/../src/views/header.php';
?>
<main id="contenido-principal" class="max-w-6xl mx-auto w-full px-4 sm:px-6 py-8 flex-1">
  <div class="mb-6 flex flex-col md:flex-row md:items-end justify-between gap-4 pb-5 border-b border-line">
    <div>
      <p class="text-brand font-bold text-xs uppercase tracking-widest">Reporte diario</p>
      <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-ink mt-1">Métricas del día</h1>
      <p class="text-sm text-muted mt-1">
        Fecha consultada: <span class="font-semibold text-ink tabular-nums"><?= e($m['fecha']) ?></span>
      </p>
    </div>

    <div class="flex flex-wrap items-end gap-2.5">
      <form method="get" action="metricas.php" class="flex flex-wrap items-end gap-2">
        <div>
          <label for="fecha" class="block text-xs font-bold uppercase tracking-wider text-muted mb-1">
            Elegir fecha
          </label>
          <input
            type="date"
            id="fecha"
            name="fecha"
            value="<?= e($m['fecha']) ?>"
            class="min-h-11 rounded-lg border border-line bg-white px-3 py-2 text-sm text-ink focus:border-brand">
        </div>
        <button
          type="submit"
          class="min-h-11 bg-brand hover:bg-brand-hover text-white font-semibold px-4 py-2 rounded-lg transition cursor-pointer">
          Ver
        </button>
        <?php if ($m['fecha'] !== today()): ?>
          <a
            href="metricas.php"
            class="inline-flex items-center justify-center min-h-11 px-4 py-2 rounded-lg border border-line bg-surface text-sm font-semibold text-ink hover:bg-canvas transition">
            Hoy
          </a>
        <?php endif; ?>
      </form>

      <a
        href="metricas-csv.php?fecha=<?= e(rawurlencode($m['fecha'])) ?>"
        class="inline-flex items-center justify-center gap-2 min-h-11 px-4 py-2 rounded-lg border border-brand bg-brand-soft hover:bg-brand text-brand hover:text-white text-sm font-semibold transition">
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" class="w-4 h-4 shrink-0" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
        </svg>
        <span>Exportar CSV</span>
      </a>
    </div>
  </div>

  <?php if ($m['emitidos'] === 0): ?>
    <div class="bg-surface rounded-xl border border-line p-10 text-center">
      <p class="text-ink font-bold text-lg">No hay turnos en esta fecha</p>
      <p class="text-sm text-muted mt-1">Selecciona otro día o espera a que se emitan turnos en el kiosco.</p>
    </div>
  <?php else: ?>
    <?php
    $tarjetas = [
        ['Emitidos',          (string) $m['emitidos'],                    'text-ink'],
        ['En espera',         (string) $m['en_espera'],                   'text-amber-800'],
        ['Atendidos',         (string) $m['atendidos'],                   'text-emerald-800'],
        ['Cancelados',        (string) $m['cancelados'],                  'text-rose-800'],
        ['Espera promedio',   duracion_legible($m['espera_promedio']),    'text-brand'],
        ['Atención promedio', duracion_legible($m['atencion_promedio']),  'text-brand'],
    ];
    ?>
    <section class="grid grid-cols-2 lg:grid-cols-3 gap-4 mb-6" aria-label="Resumen numérico">
      <?php foreach ($tarjetas as [$etiqueta, $valor, $color]): ?>
        <div class="bg-surface rounded-xl border border-line p-5">
          <p class="text-xs font-bold uppercase tracking-wider text-muted"><?= e($etiqueta) ?></p>
          <p class="mt-2 text-2xl sm:text-3xl font-extrabold tracking-tight tabular-nums <?= e($color) ?>"><?= e($valor) ?></p>
        </div>
      <?php endforeach; ?>
    </section>

    <?php if ($m['en_curso'] > 0): ?>
      <p class="text-sm text-muted mb-6 tabular-nums">
        Además, <span class="font-semibold text-ink"><?= e((string) $m['en_curso']) ?></span>
        <?= $m['en_curso'] === 1 ? 'turno está llamado o en atención' : 'turnos están llamados o en atención' ?> en este momento.
      </p>
    <?php endif; ?>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
      <section class="bg-surface rounded-xl border border-line p-6" aria-labelledby="chart-horas-heading">
        <div class="mb-4">
          <h2 id="chart-horas-heading" class="text-base font-bold text-ink">Turnos por hora</h2>
          <p class="text-xs text-muted mt-0.5">Cantidad de folios emitidos en horario local.</p>
        </div>

        <?php
        $horaCount = count($porHora);
        $svgW = 520;
        $svgH = 220;
        $padL = 36;
        $padR = 16;
        $padT = 26;
        $padB = 34;
        $plotW = $svgW - $padL - $padR;
        $plotH = $svgH - $padT - $padB;
        $slotW = $horaCount > 0 ? $plotW / $horaCount : $plotW;
        $barW = min(56, max(16, (int) round($slotW * 0.56)));
        ?>
        <svg viewBox="0 0 <?= $svgW ?> <?= $svgH ?>" role="img" aria-labelledby="title-horas desc-horas" class="w-full h-auto">
          <title id="title-horas">Turnos emitidos por hora</title>
          <desc id="desc-horas">
            <?php
            $descHoras = [];
            foreach ($porHora as $h) {
                $descHoras[] = sprintf('%02d:00 con %d turnos', $h['hora'], $h['total']);
            }
            echo e(implode(', ', $descHoras));
            ?>
          </desc>
          <line x1="<?= $padL ?>" y1="<?= $padT + $plotH ?>" x2="<?= $svgW - $padR ?>" y2="<?= $padT + $plotH ?>" stroke="#dde1dc" stroke-width="1" />
          <line x1="<?= $padL ?>" y1="<?= $padT ?>" x2="<?= $svgW - $padR ?>" y2="<?= $padT ?>" stroke="#eef0ec" stroke-width="1" />
          <text x="<?= $padL - 8 ?>" y="<?= $padT + 4 ?>" text-anchor="end" font-size="11" fill="#4b5754"><?= e((string) $maxHora) ?></text>
          <text x="<?= $padL - 8 ?>" y="<?= $padT + $plotH + 4 ?>" text-anchor="end" font-size="11" fill="#4b5754">0</text>
          <?php foreach ($porHora as $i => $h): ?>
            <?php
            $barH = (int) round(($h['total'] / $maxHora) * $plotH);
            $barH = max(4, $barH);
            $cx = $padL + ($slotW * $i) + ($slotW / 2);
            $x = (int) round($cx - ($barW / 2));
            $y = $padT + $plotH - $barH;
            $labelHora = sprintf('%02d h', $h['hora']);
            ?>
            <rect x="<?= $x ?>" y="<?= $y ?>" width="<?= $barW ?>" height="<?= $barH ?>" rx="5" fill="#0f6e5e">
              <title><?= e($labelHora . ': ' . $h['total'] . ' turnos') ?></title>
            </rect>
            <text x="<?= (int) round($cx) ?>" y="<?= max(14, $y - 6) ?>" text-anchor="middle" font-size="12" font-weight="700" fill="#141c1b"><?= e((string) $h['total']) ?></text>
            <text x="<?= (int) round($cx) ?>" y="<?= $padT + $plotH + 20 ?>" text-anchor="middle" font-size="11" fill="#4b5754"><?= e($labelHora) ?></text>
          <?php endforeach; ?>
        </svg>

        <details class="mt-3 text-xs text-muted">
          <summary class="cursor-pointer font-semibold text-ink hover:text-brand">Ver tabla de datos</summary>
          <div class="overflow-x-auto mt-2">
            <table class="w-full text-left border-collapse">
              <thead>
                <tr class="border-b border-line text-muted uppercase">
                  <th class="py-1.5 px-2">Hora</th>
                  <th class="py-1.5 px-2 text-right">Turnos</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-line">
                <?php foreach ($porHora as $h): ?>
                  <tr>
                    <td class="py-1.5 px-2 tabular-nums"><?= e(sprintf('%02d:00', $h['hora'])) ?></td>
                    <td class="py-1.5 px-2 text-right font-semibold text-ink tabular-nums"><?= e((string) $h['total']) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </details>
      </section>

      <section class="bg-surface rounded-xl border border-line p-6" aria-labelledby="chart-espera-heading">
        <div class="mb-4">
          <h2 id="chart-espera-heading" class="text-base font-bold text-ink">Espera promedio por servicio</h2>
          <p class="text-xs text-muted mt-0.5">Tiempo desde la emisión hasta el primer llamado.</p>
        </div>

        <?php if ($maxEspera === 0): ?>
          <div class="rounded-lg bg-canvas border border-dashed border-line p-8 text-center">
            <p class="text-sm font-semibold text-ink">Aún sin llamados registrados</p>
            <p class="text-xs text-muted mt-1">La gráfica aparecerá cuando un operador llame al menos un turno de esta fecha.</p>
          </div>
        <?php else: ?>
          <?php
          $rowCount = count($porServicio);
          $eSvgW = 520;
          $rowH = 44;
          $ePadT = 10;
          $ePadB = 10;
          $ePadL = 62;
          $ePadR = 86;
          $ePlotW = $eSvgW - $ePadL - $ePadR;
          $eSvgH = max(140, $ePadT + $ePadB + ($rowCount * $rowH));
          ?>
          <svg viewBox="0 0 <?= $eSvgW ?> <?= $eSvgH ?>" role="img" aria-labelledby="title-espera desc-espera" class="w-full h-auto">
            <title id="title-espera">Tiempo promedio de espera por servicio</title>
            <desc id="desc-espera">
              <?php
              $descEspera = [];
              foreach ($porServicio as $s) {
                  $descEspera[] = $s['nombre'] . ': ' . ($s['espera_promedio'] === null ? 'sin llamados' : duracion_legible($s['espera_promedio']));
              }
              echo e(implode(', ', $descEspera));
              ?>
            </desc>
            <?php foreach ($porServicio as $idx => $s): ?>
              <?php
              $cy = $ePadT + ($idx * $rowH) + 12;
              $seg = $s['espera_promedio'];
              $barLen = $seg === null ? 0 : max(8, (int) round(($seg / $maxEspera) * $ePlotW));
              $texto = $seg === null ? 'Sin datos' : duracion_legible($seg);
              ?>
              <text x="<?= $ePadL - 10 ?>" y="<?= $cy + 13 ?>" text-anchor="end" font-size="12" font-weight="700" fill="#141c1b"><?= e($s['prefijo']) ?></text>
              <rect x="<?= $ePadL ?>" y="<?= $cy ?>" width="<?= $ePlotW ?>" height="18" rx="4" fill="#eef0ec" />
              <?php if ($barLen > 0): ?>
                <rect x="<?= $ePadL ?>" y="<?= $cy ?>" width="<?= $barLen ?>" height="18" rx="4" fill="#0f6e5e">
                  <title><?= e($s['nombre'] . ': ' . $texto) ?></title>
                </rect>
              <?php endif; ?>
              <text x="<?= $ePadL + $ePlotW + 8 ?>" y="<?= $cy + 13 ?>" text-anchor="start" font-size="11" font-weight="600" fill="#4b5754"><?= e($texto) ?></text>
            <?php endforeach; ?>
          </svg>
        <?php endif; ?>

        <details class="mt-3 text-xs text-muted">
          <summary class="cursor-pointer font-semibold text-ink hover:text-brand">Ver tabla de datos</summary>
          <div class="overflow-x-auto mt-2">
            <table class="w-full text-left border-collapse">
              <thead>
                <tr class="border-b border-line text-muted uppercase">
                  <th class="py-1.5 px-2">Servicio</th>
                  <th class="py-1.5 px-2 text-right">Emitidos</th>
                  <th class="py-1.5 px-2 text-right">Espera promedio</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-line">
                <?php foreach ($porServicio as $s): ?>
                  <tr>
                    <td class="py-1.5 px-2 text-ink"><?= e($s['prefijo']) ?> · <?= e($s['nombre']) ?></td>
                    <td class="py-1.5 px-2 text-right tabular-nums"><?= e((string) $s['emitidos']) ?></td>
                    <td class="py-1.5 px-2 text-right font-semibold text-ink tabular-nums">
                      <?= e($s['espera_promedio'] === null ? 'Sin datos' : duracion_legible($s['espera_promedio'])) ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </details>
      </section>
    </div>

    <section class="bg-surface rounded-xl border border-line p-6" aria-labelledby="cancelaciones-heading">
      <h2 id="cancelaciones-heading" class="text-base font-bold text-ink mb-4">Cancelaciones y motivos</h2>

      <?php if ($m['motivos'] === []): ?>
        <div class="rounded-lg bg-canvas border border-dashed border-line p-6 text-center">
          <p class="text-sm text-muted">No hubo cancelaciones en esta fecha.</p>
        </div>
      <?php else: ?>
        <div class="overflow-x-auto">
          <table class="w-full text-left border-collapse">
            <thead>
              <tr class="border-b border-line text-xs font-bold uppercase tracking-wider text-muted">
                <th class="py-3 px-2">Folio</th>
                <th class="py-3 px-2">Servicio</th>
                <th class="py-3 px-2">Hora</th>
                <th class="py-3 px-2">Motivo</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-line text-sm">
              <?php foreach ($m['motivos'] as $c): ?>
                <?php $motivo = trim((string) ($c['motivo_cancelacion'] ?? '')); ?>
                <tr class="hover:bg-canvas/70 transition">
                  <td class="py-3 px-2 font-extrabold text-ink tabular-nums"><?= e($c['folio']) ?></td>
                  <td class="py-3 px-2 text-ink"><?= e($c['servicio_nombre']) ?></td>
                  <td class="py-3 px-2 text-muted tabular-nums"><?= e(hora($c['cerrado_en'])) ?></td>
                  <td class="py-3 px-2 <?= $motivo === '' ? 'text-muted italic' : 'text-ink' ?>">
                    <?= e($motivo === '' ? 'Sin motivo' : $motivo) ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>
  <?php endif; ?>
</main>
<?php require __DIR__ . '/../src/views/footer.php'; ?>
