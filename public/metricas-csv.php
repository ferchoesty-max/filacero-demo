<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

require_admin();

$fechaPedida = input_string($_GET, 'fecha', 10);
$fecha = ($fechaPedida !== '' && fecha_valida($fechaPedida)) ? $fechaPedida : today();

$csv = build_metricas_csv($fecha);

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="metricas-' . $fecha . '.csv"');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
echo $csv;
