<?php
// Espera la variable $estado (string)

$clasesEstado = [
    'pendiente'   => 'bg-amber-100 text-amber-900 border-amber-200',
    'llamado'     => 'bg-blue-100 text-blue-900 border-blue-200',
    'en_atencion' => 'bg-brand-soft text-brand border-brand/25',
    'atendido'    => 'bg-emerald-100 text-emerald-900 border-emerald-200',
    'cancelado'   => 'bg-rose-100 text-rose-900 border-rose-200',
];

$etiquetasEstado = [
    'pendiente'   => 'Pendiente',
    'llamado'     => 'Llamado',
    'en_atencion' => 'En atención',
    'atendido'    => 'Atendido',
    'cancelado'   => 'Cancelado',
];

$clase = $clasesEstado[$estado] ?? 'bg-canvas text-muted border-line';
$texto = $etiquetasEstado[$estado] ?? ucfirst($estado);
?>
<span class="inline-flex items-center px-2.5 py-0.5 rounded-md border text-xs font-semibold whitespace-nowrap <?= e($clase) ?>">
    <?= e($texto) ?>
</span>
