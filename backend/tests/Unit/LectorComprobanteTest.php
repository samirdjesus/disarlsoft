<?php

namespace Tests\Unit;

use App\Services\LectorComprobante;
use PHPUnit\Framework\TestCase;

/**
 * Textos como los que devuelve el OCR de capturas de comprobantes. Son representativos de cada app
 * (se armaron sin capturas reales): cuando lleguen ejemplos reales, agregarlos aquí y ajustar el lector.
 */
class LectorComprobanteTest extends TestCase
{
    private const BANCOLOMBIA = <<<'TXT'
        9:41
        ¡Transferencia exitosa!
        Comprobante No. 0000012345
        07 Dic 2026 - 09:58 a. m.
        Producto origen
        Ahorros
        *****1234
        Producto destino
        DISARBEL SAS
        Ahorros Bancolombia
        *****0331
        Valor de la transferencia
        $ 299.000,00
        Costo de la transferencia $ 0,00
        TXT;

    private const NEQUI = <<<'TXT'
        Nequi
        ¡Listo! Tu plata ya va en camino
        Para
        DISARBEL SAS
        Bancolombia *0331
        ¿Cuánto?
        $ 50.000,00
        Fecha
        7 de diciembre de 2026 a las 03:15 p. m.
        Referencia
        M1234567
        ¿De dónde salió la plata?
        Disponible
        TXT;

    private const DAVIPLATA = <<<'TXT'
        DaviPlata
        Transacción exitosa
        Pasaste plata a
        DISARBEL
        Cuenta Bancolombia ***0331
        Valor
        $100.000
        Costo $0
        Fecha: 07/12/2026
        Hora: 10:05:33
        Número de aprobación: 482913
        TXT;

    private const OTRO_BANCO = <<<'TXT'
        Davivienda
        Transferencia exitosa
        Fecha y hora 2026-12-07 11:20
        Cuenta origen ****9876
        Cuenta destino ****0331 Bancolombia
        Valor transferido $ 1.250.000
        CUS 987654321
        TXT;

    public function test_comprobante_de_la_app_bancolombia(): void
    {
        $r = LectorComprobante::analizar(self::BANCOLOMBIA);

        $this->assertSame(299000.0, $r['valor']);
        $this->assertSame('2026-12-07', $r['fecha']);
        $this->assertSame('09:58', $r['hora'], 'no toma la hora del reloj del celular (9:41)');
        $this->assertSame('0000012345', $r['referencia']);
        $this->assertSame('0331', $r['cuenta_destino'], 'distingue la cuenta de origen de la de destino');
        $this->assertSame(['1234', '0331'], $r['cuentas']);
        $this->assertSame('Bancolombia', $r['app']);
    }

    public function test_comprobante_de_nequi(): void
    {
        $r = LectorComprobante::analizar(self::NEQUI);

        $this->assertSame(50000.0, $r['valor']);
        $this->assertSame('2026-12-07', $r['fecha']);
        $this->assertSame('15:15', $r['hora'], 'p. m. pasa a 24 horas');
        $this->assertSame('M1234567', $r['referencia'], 'la referencia en la línea siguiente');
        $this->assertSame('0331', $r['cuenta_destino']);
        $this->assertSame('Nequi', $r['app']);
    }

    public function test_comprobante_de_daviplata(): void
    {
        $r = LectorComprobante::analizar(self::DAVIPLATA);

        $this->assertSame(100000.0, $r['valor'], 'no toma el costo de $0');
        $this->assertSame('2026-12-07', $r['fecha']);
        $this->assertSame('10:05', $r['hora']);
        $this->assertSame('482913', $r['referencia']);
        $this->assertSame('0331', $r['cuenta_destino']);
        $this->assertSame('Daviplata', $r['app']);
    }

    public function test_comprobante_de_otro_banco_con_cus(): void
    {
        $r = LectorComprobante::analizar(self::OTRO_BANCO);

        $this->assertSame(1250000.0, $r['valor']);
        $this->assertSame('2026-12-07', $r['fecha']);
        $this->assertSame('11:20', $r['hora']);
        $this->assertSame('987654321', $r['referencia']);
        $this->assertSame('0331', $r['cuenta_destino'], 'la de la línea "destino", no la de origen');
        $this->assertSame('Davivienda', $r['app']);
    }

    public function test_no_adivina_cuando_no_es_claro(): void
    {
        $r = LectorComprobante::analizar("10:32\nPago\n$ 20.000\n$ 35.000\nGracias");

        $this->assertNull($r['valor'], 'dos valores distintos sin palabra clave');
        $this->assertNull($r['hora'], 'solo la hora del reloj del celular');
        $this->assertNull($r['fecha']);
        $this->assertNull($r['referencia']);
        $this->assertNull($r['cuenta_destino']);
        $this->assertSame([], $r['cuentas']);
    }

    public function test_un_titulo_no_es_un_numero_de_comprobante(): void
    {
        $r = LectorComprobante::analizar("COMPROBANTE DE TRANSFERENCIA\n07/12/2026\nValor $ 12.500");

        $this->assertNull($r['referencia']);
        $this->assertSame(12500.0, $r['valor']);
        $this->assertNull($r['hora'], '"12.500" no es una hora');
    }

    public function test_numeros_en_formato_colombiano_y_de_estados_unidos(): void
    {
        $this->assertSame(299000.0, LectorComprobante::aNumero('299.000'));
        $this->assertSame(299000.0, LectorComprobante::aNumero('299,000'));
        $this->assertSame(1250000.5, LectorComprobante::aNumero('1.250.000,50'));
        $this->assertSame(1250000.5, LectorComprobante::aNumero('1,250,000.50'));
        $this->assertSame(299000.0, LectorComprobante::aNumero('299 000'));
        $this->assertSame(50000.0, LectorComprobante::aNumero('50000'));
        $this->assertNull(LectorComprobante::aNumero('29,90,0'));
    }
}
