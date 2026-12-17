<?php

namespace Tests\Unit;

use App\Services\ComparadorComprobante;
use PHPUnit\Framework\TestCase;

class ComparadorComprobanteTest extends TestCase
{
    // Lo que se leyó de un comprobante de la app Bancolombia (ver LectorComprobanteTest)
    private const COMPROBANTE = [
        'valor' => 299000.0, 'fecha' => '2026-12-07', 'hora' => '09:58', 'referencia' => '0000012345',
        'cuenta_destino' => '0331', 'cuentas' => ['1234', '0331'],
    ];

    private const TEXTO_COMPROBANTE = "Transferencia exitosa\nProducto destino DISARBEL SAS\nValor $ 299.000";

    // Notificación real de Bancolombia (no trae número de comprobante)
    private const NOTIFICACION = [
        'valor' => '299000.00', 'pagador' => 'MARTHA OSORIO ESTUDIOS SAS', 'cuenta' => '0331',
        'transferencia_at' => '2026-12-07 09:58:00',
        'texto' => 'Bancolombia: Recibiste una transferencia por $299,000 de MARTHA OSORIO ESTUDIOS SAS en tu cuenta **0331, el 07/12/2026 a las 09:58.',
    ];

    private function comparar(array $comprobante = [], array $notificacion = [], ?string $texto = self::TEXTO_COMPROBANTE): array
    {
        return ComparadorComprobante::comparar($comprobante + self::COMPROBANTE, $texto, $notificacion + self::NOTIFICACION);
    }

    public function test_comprobante_que_coincide_con_la_notificacion(): void
    {
        $r = $this->comparar();

        $this->assertSame('coincide', $r['campos']['valor']['estado']);
        $this->assertSame('coincide', $r['campos']['hora']['estado']);
        $this->assertSame('coincide', $r['campos']['cuenta']['estado']);
        $this->assertSame('sin_dato', $r['campos']['referencia']['estado'], 'Bancolombia no manda el número: no es una contradicción');
        $this->assertSame('sin_dato', $r['campos']['pagador']['estado']);
        $this->assertSame('consistente', $r['resultado']);
        $this->assertSame(2, $r['puntaje']);
    }

    public function test_valor_distinto_es_inconsistente(): void
    {
        $r = $this->comparar(['valor' => 290000.0]);

        $this->assertSame('no_coincide', $r['campos']['valor']['estado']);
        $this->assertSame('inconsistente', $r['resultado']);
        $this->assertSame(0, $r['puntaje']);
    }

    public function test_transferencia_a_otra_cuenta_es_inconsistente(): void
    {
        $r = $this->comparar(['cuenta_destino' => '7788']);

        $this->assertSame('no_coincide', $r['campos']['cuenta']['estado']);
        $this->assertStringContainsString('7788', $r['campos']['cuenta']['detalle']);
        $this->assertSame('inconsistente', $r['resultado']);
    }

    public function test_la_hora_distinta_solo_avisa(): void
    {
        $r = $this->comparar(['hora' => '13:10']);

        $this->assertSame('no_coincide', $r['campos']['hora']['estado']);
        $this->assertSame('consistente', $r['resultado'], 'una transferencia desde otro banco puede llegar tarde');
        $this->assertCount(1, $r['avisos']);

        $this->assertSame('sin_dato', $this->comparar(['hora' => '10:15'])['campos']['hora']['estado'], '17 minutos: ni coincide ni difiere');
        $this->assertSame('no_coincide', $this->comparar(['fecha' => '2026-12-06'])['campos']['hora']['estado']);
    }

    public function test_el_numero_de_comprobante_en_la_notificacion_pesa_doble(): void
    {
        $texto = self::NOTIFICACION['texto'].' Comprobante 0000012345.';
        $r = $this->comparar([], ['texto' => $texto]);

        $this->assertSame('coincide', $r['campos']['referencia']['estado']);
        $this->assertSame(4, $r['puntaje']);

        $otro = $this->comparar([], ['texto' => self::NOTIFICACION['texto'].' Comprobante No. 99887766.']);
        $this->assertSame('no_coincide', $otro['campos']['referencia']['estado']);
        $this->assertSame('inconsistente', $otro['resultado']);

        $sinTexto = $this->comparar([], ['texto' => null]);
        $this->assertSame('sin_dato', $sinTexto['campos']['referencia']['estado'], 'notificaciones anteriores sin texto guardado');
    }

    public function test_el_nombre_de_quien_paga_en_el_comprobante(): void
    {
        $r = $this->comparar([], [], "Enviaste a DISARBEL\nDesde: Martha Osorio\nValor $ 299.000");
        $this->assertSame('coincide', $r['campos']['pagador']['estado'], 'basta con dos palabras del nombre, sin SAS ni tildes');

        $otro = $this->comparar([], [], "Desde: Martha Gómez\nValor $ 299.000");
        $this->assertSame('sin_dato', $otro['campos']['pagador']['estado'], 'una sola palabra no basta');
    }

    public function test_sin_datos_del_comprobante_no_dice_nada(): void
    {
        $r = ComparadorComprobante::comparar([], null, self::NOTIFICACION);

        $this->assertSame('insuficiente', $r['resultado']);
        $this->assertSame(0, $r['puntaje']);
        foreach ($r['campos'] as $campo) {
            $this->assertSame('sin_dato', $campo['estado']);
        }
    }

    public function test_sugiere_solo_una_notificacion_firmada_y_sin_empate(): void
    {
        $c = fn (int $id, bool $firma, string $resultado, int $puntaje) => ['id' => $id, 'firma_valida' => $firma, 'comparacion' => ['resultado' => $resultado, 'puntaje' => $puntaje]];

        $this->assertSame(1, ComparadorComprobante::sugerir([$c(1, true, 'consistente', 2), $c(2, true, 'consistente', 1)]));
        $this->assertNull(ComparadorComprobante::sugerir([$c(1, true, 'consistente', 2), $c(2, true, 'consistente', 2)]), 'empate: no se adivina');
        $this->assertNull(ComparadorComprobante::sugerir([$c(1, false, 'consistente', 4)]), 'sin firma del banco nunca se sugiere');
        $this->assertSame(2, ComparadorComprobante::sugerir([$c(1, false, 'consistente', 4), $c(2, true, 'consistente', 1)]));
        $this->assertNull(ComparadorComprobante::sugerir([$c(1, true, 'inconsistente', 0), $c(2, true, 'insuficiente', 0)]));
        $this->assertNull(ComparadorComprobante::sugerir([]));
    }
}
