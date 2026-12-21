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
    <main class="max-w-6xl mx-auto w-full px-4 py-8">
      <div class="max-w-md mx-auto bg-white rounded-2xl shadow-sm border border-slate-200 p-8 text-center">
        <p class="text-6xl font-extrabold text-slate-300">404</p>
        <h1 class="text-xl font-bold mt-2">El turno no existe</h1>
        <p class="text-slate-500 mt-2">Revisa tu folio o pide un turno nuevo en el kiosco.</p>
        <a href="index.php" class="inline-block mt-6 bg-indigo-600 hover:bg-indigo-700 text-white font-semibold px-4 py-2.5 rounded-xl transition">
          Pedir turno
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
<main class="max-w-6xl mx-auto w-full px-4 py-8">
  <div class="max-w-md mx-auto bg-white rounded-2xl shadow-sm border border-slate-200 p-8 text-center">
    <p class="text-indigo-600 font-bold text-xs uppercase tracking-widest">Tu turno</p>
    <p class="text-6xl md:text-7xl font-extrabold tracking-tight mt-3"><?= e($turno['folio']) ?></p>
    <p class="text-lg font-semibold text-slate-700 mt-3"><?= e($turno['servicio_nombre']) ?></p>

    <div class="mt-6" role="status">
      <?php if ($estado === 'pendiente' && !$esDeHoy): ?>
        <div class="rounded-xl bg-slate-50 border border-slate-200 p-5">
          <p class="font-bold text-slate-700">Este turno es de otro día</p>
          <p class="text-slate-500 text-sm mt-1">Pide un turno nuevo en el kiosco.</p>
        </div>
      <?php elseif ($estado === 'pendiente'): ?>
        <div class="rounded-xl bg-amber-50 border border-amber-200 p-5 text-amber-800">
          <p class="text-xl font-extrabold">Personas antes que tú: <?= e($personasAntes) ?></p>
          <p class="text-sm mt-1">
            <?= $personasAntes === 0 ? 'Eres la siguiente persona en la fila de este servicio.' : 'Espera a que tu folio aparezca en la pantalla de la sala.' ?>
          </p>
        </div>
      <?php elseif ($estado === 'llamado'): ?>
        <div class="rounded-xl bg-blue-50 border border-blue-200 p-5 text-blue-800">
          <p class="text-2xl font-extrabold">Pasa a Ventanilla <?= e($turno['ventanilla']) ?></p>
          <p class="text-sm mt-1">Ya te están llamando.</p>
        </div>
      <?php elseif ($estado === 'en_atencion'): ?>
        <div class="rounded-xl bg-indigo-50 border border-indigo-200 p-5 text-indigo-800">
          <p class="text-xl font-extrabold">Te atienden en Ventanilla <?= e($turno['ventanilla']) ?></p>
        </div>
      <?php elseif ($estado === 'atendido'): ?>
        <div class="rounded-xl bg-emerald-50 border border-emerald-200 p-5 text-emerald-800">
          <p class="text-xl font-extrabold">Tu turno ya fue atendido</p>
          <p class="text-sm mt-1">Gracias por tu visita.</p>
        </div>
      <?php else: ?>
        <div class="rounded-xl bg-rose-50 border border-rose-200 p-5 text-rose-800">
          <p class="text-xl font-extrabold">Tu turno fue cancelado</p>
          <p class="text-sm mt-1">Si aún necesitas atención, pide un turno nuevo en el kiosco.</p>
        </div>
      <?php endif; ?>
    </div>

    <dl class="grid grid-cols-2 gap-4 mt-6 text-left">
      <div class="bg-slate-50 rounded-xl p-4">
        <dt class="text-xs font-semibold text-slate-500 uppercase">Estado</dt>
        <dd class="mt-1"><?php require dirname(__DIR__) . '/src/views/estado-badge.php'; ?></dd>
      </div>
      <div class="bg-slate-50 rounded-xl p-4">
        <dt class="text-xs font-semibold text-slate-500 uppercase">Hora de emisión</dt>
        <dd class="font-bold mt-1"><?= e(hora($turno['creado_en'])) ?></dd>
      </div>
    </dl>

    <div class="mt-6 pt-6 border-t border-slate-200 flex flex-col items-center">
      <img src="<?= e($qrDataUri) ?>" alt="Código QR para seguir el turno <?= e($turno['folio']) ?>" class="w-36 h-36 rounded-lg border border-slate-200 bg-white p-1.5">
      <p class="text-xs text-slate-500 mt-2">Escanea para abrir este turno en tu celular.</p>
    </div>

    <div class="flex flex-col sm:flex-row gap-3 justify-center mt-6 no-print">
      <a href="ticket.php?t=<?= e(rawurlencode($trackingToken)) ?>" class="bg-indigo-600 hover:bg-indigo-700 text-white font-semibold px-4 py-2.5 rounded-xl transition">
        Actualizar estado
      </a>
      <a href="index.php" class="bg-slate-100 hover:bg-slate-200 text-slate-700 font-medium px-4 py-2.5 rounded-xl transition">
        Volver al kiosco
      </a>
    </div>
  </div>
</main>
<?php require dirname(__DIR__) . '/src/views/footer.php'; ?>
