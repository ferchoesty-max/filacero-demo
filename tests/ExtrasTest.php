<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class ExtrasTest extends TestCase
{
    private int $aseId;
    private int $conId;
    private int $opId;

    protected function setUp(): void
    {
        reset_test_db();
        $this->aseId = create_servicio(['prefijo' => 'ASE', 'nombre' => 'Asesoria', 'descripcion' => 'Tutorias', 'activo' => true]);
        $this->conId = create_servicio(['prefijo' => 'CON', 'nombre' => 'Constancias', 'descripcion' => 'Kardex', 'activo' => true]);
        $this->opId = create_operador('Operador Extras', 'op_ext', 'Pass_' . bin2hex(random_bytes(8)), 'operador', 2, false);
    }

    public function testEmitirTurnoCreatesUnguessableTrackingToken(): void
    {
        $t1 = emitir_turno($this->aseId);
        $t2 = emitir_turno($this->aseId);

        $this->assertArrayHasKey('tracking_token', $t1);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{24}$/', (string) $t1['tracking_token']);
        $this->assertNotSame($t1['tracking_token'], $t2['tracking_token']);

        $found = find_turno_by_token((string) $t1['tracking_token']);
        $this->assertNotNull($found);
        $this->assertSame($t1['id'], $found['id']);

        $this->assertNull(find_turno_by_token('bad'));
        $this->assertNull(find_turno_by_token((string) $t1['folio']));
    }

    public function testQrSvgDataUriGeneratesValidSvgWithoutExternalCalls(): void
    {
        $uri = qr_svg_data_uri('https://filacero-demo.vercel.app/ticket.php?t=0123456789abcdef01234567');
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $uri);
        $decoded = base64_decode(substr($uri, strlen('data:image/svg+xml;base64,')), true);
        $this->assertIsString($decoded);
        $this->assertStringContainsString('<svg', $decoded);
        $this->assertStringContainsString('</svg>', $decoded);
    }

    public function testTurnosPorHoraAndEsperaPorServicioAggregateCorrectly(): void
    {
        $t1 = emitir_turno($this->aseId, today() . ' 09:15:00');
        emitir_turno($this->aseId, today() . ' 09:45:00');
        emitir_turno($this->conId, today() . ' 11:05:00');

        db()->prepare('UPDATE turnos SET llamado_en = :l WHERE id = :id')
            ->execute([':l' => today() . ' 09:20:00', ':id' => $t1['id']]);

        $porHora = turnos_por_hora(today());
        $mapHora = [];
        foreach ($porHora as $row) {
            $mapHora[(int) $row['hora']] = (int) $row['total'];
        }
        $this->assertSame(2, $mapHora[9] ?? 0);
        $this->assertSame(1, $mapHora[11] ?? 0);

        $espera = espera_promedio_por_servicio(today());
        $mapEspera = [];
        foreach ($espera as $row) {
            $mapEspera[$row['prefijo']] = $row;
        }
        $this->assertSame(2, $mapEspera['ASE']['emitidos']);
        $this->assertSame(300, $mapEspera['ASE']['espera_promedio']);
        $this->assertSame(1, $mapEspera['CON']['emitidos']);
        $this->assertNull($mapEspera['CON']['espera_promedio']);
    }

    public function testCsvSafeCellNeutralizesFormulaInjection(): void
    {
        $this->assertSame("'=SUM(A1:A2)", csv_safe_cell('=SUM(A1:A2)'));
        $this->assertSame("'+cmd|' /C calc'!A0", csv_safe_cell("+cmd|' /C calc'!A0"));
        $this->assertSame("'-1+1", csv_safe_cell('-1+1'));
        $this->assertSame("'@import", csv_safe_cell('@import'));
        $this->assertSame("'\tformula", csv_safe_cell("\tformula"));
        $this->assertSame("'\rformula", csv_safe_cell("\rformula"));
        $this->assertSame('ASE-001', csv_safe_cell('ASE-001'));
    }

    public function testBuildMetricasCsvExportsSafeHeaderAndRows(): void
    {
        $t = emitir_turno($this->aseId, today() . ' 10:00:00');
        llamar_siguiente($this->opId, 2);
        cambiar_estado((int) $t['id'], 'cancelado', $this->opId, '=HYPERLINK("http://evil")');

        $csv = build_metricas_csv(today());
        $this->assertStringContainsString('folio,servicio,estado,ventanilla,creado_en,llamado_en,atencion_en,cerrado_en,motivo_cancelacion', $csv);
        $this->assertStringContainsString('ASE-001', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
    }
}
