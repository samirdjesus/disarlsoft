<?php

namespace Tests\Unit;

use App\Services\ComparadorCompra;
use PHPUnit\Framework\TestCase;

class ComparadorCompraTest extends TestCase
{
    private static function renglon(float $cantidad, float $precio = 1000, string $nombre = 'Producto'): array
    {
        return ['nombre' => $nombre, 'cantidad' => $cantidad, 'precio' => $precio];
    }

    private static function porProducto(array $filas): array
    {
        return array_column($filas, null, 'id_producto');
    }

    public function test_factura_igual_a_la_orden_ingresa_todo_sin_novedades(): void
    {
        $filas = ComparadorCompra::comparar([1 => self::renglon(10)], [1 => self::renglon(10)]);

        $this->assertSame(10.0, $filas[0]['a_ingresar']);
        $this->assertSame(0.0, $filas[0]['sobrante']);
        $this->assertSame(0.0, $filas[0]['faltante']);
        $this->assertSame(1, ComparadorCompra::resumen($filas)['coinciden']);
    }

    public function test_facturado_de_mas_ingresa_lo_pedido_y_deja_sobrante(): void
    {
        $f = ComparadorCompra::comparar([1 => self::renglon(10)], [1 => self::renglon(12)])[0];

        $this->assertSame(10.0, $f['a_ingresar']);
        $this->assertSame(2.0, $f['sobrante']);
        $this->assertSame(0.0, $f['faltante']);
    }

    public function test_facturado_de_menos_ingresa_lo_facturado_y_deja_faltante(): void
    {
        $f = ComparadorCompra::comparar([1 => self::renglon(10)], [1 => self::renglon(7.5)])[0];

        $this->assertSame(7.5, $f['a_ingresar']);
        $this->assertSame(0.0, $f['sobrante']);
        $this->assertSame(2.5, $f['faltante']);
    }

    public function test_producto_no_pedido_es_sobrante_y_producto_no_facturado_es_faltante(): void
    {
        $filas = self::porProducto(ComparadorCompra::comparar(
            [1 => self::renglon(5, nombre: 'Pedido')],
            [2 => self::renglon(3, nombre: 'Extra')],
        ));

        $this->assertSame(['a_ingresar' => 0.0, 'sobrante' => 0.0, 'faltante' => 5.0, 'nombre' => 'Pedido'], [
            'a_ingresar' => $filas[1]['a_ingresar'], 'sobrante' => $filas[1]['sobrante'],
            'faltante' => $filas[1]['faltante'], 'nombre' => $filas[1]['nombre_producto'],
        ]);
        $this->assertSame(0.0, $filas[2]['a_ingresar']);
        $this->assertSame(3.0, $filas[2]['sobrante']);
        $this->assertNull($filas[2]['precio_cotizado']);
    }

    public function test_compra_directa_ingresa_todo_lo_facturado(): void
    {
        $filas = ComparadorCompra::comparar(null, [1 => self::renglon(4), 2 => self::renglon(0.5)]);
        $resumen = ComparadorCompra::resumen($filas);

        $this->assertNull($filas[0]['pedida']);
        $this->assertSame(4.5, $resumen['unidades_a_ingresar']);
        $this->assertSame(0.0, $resumen['unidades_sobrantes']);
        $this->assertSame(0.0, $resumen['unidades_faltantes']);
    }

    public function test_diferencia_de_precio_contra_lo_cotizado(): void
    {
        $f = ComparadorCompra::comparar([1 => self::renglon(1, 1000)], [1 => self::renglon(1, 1050.5)])[0];

        $this->assertSame(50.5, $f['diferencia_precio']);
        $this->assertSame(1, ComparadorCompra::resumen([$f])['con_cambio_precio']);
    }

    public function test_resumen_suma_sin_ruido_de_coma_flotante(): void
    {
        $filas = ComparadorCompra::comparar(
            [1 => self::renglon(0.1), 2 => self::renglon(0.2), 3 => self::renglon(1)],
            [1 => self::renglon(0.1), 2 => self::renglon(0.2), 4 => self::renglon(0.3)],
        );
        $r = ComparadorCompra::resumen($filas);

        $this->assertSame(0.3, $r['unidades_a_ingresar']);
        $this->assertSame(0.3, $r['unidades_sobrantes']);
        $this->assertSame(1.0, $r['unidades_faltantes']);
        $this->assertSame(2, $r['coinciden']);
    }

    public function test_total_de_linea(): void
    {
        $this->assertSame(3500.03, ComparadorCompra::totalLinea(1166.6767, 3));
    }

    public function test_consecutivo_de_la_orden(): void
    {
        $this->assertSame(1, ComparadorCompra::siguienteConsecutivo(null));
        $this->assertSame(8, ComparadorCompra::siguienteConsecutivo('OC-DIS-20261204-0007'));
        $this->assertSame(10000, ComparadorCompra::siguienteConsecutivo('OC-DIS-20261204-9999'));
    }

    public function test_codigo_del_almacen_sin_tildes(): void
    {
        $this->assertSame('ALM', ComparadorCompra::codigoAlmacen('Almacén Principal'));
        $this->assertSame('NON', ComparadorCompra::codigoAlmacen('Ñoño Norte'));
        $this->assertSame('ALM', ComparadorCompra::codigoAlmacen('123'));
    }
}
