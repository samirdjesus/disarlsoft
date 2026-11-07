<?php

namespace Tests\Unit;

use App\Services\CalculadoraPrecio;
use PHPUnit\Framework\TestCase;

class CalculadoraPrecioTest extends TestCase
{
    // Los mismos casos los usa el frontend (frontend/tests/precios.test.js):
    // si alguna de las dos copias de la fórmula cambia, una de las dos pruebas falla.
    private function casos(): array
    {
        return json_decode(
            file_get_contents(__DIR__ . '/../fixtures/precios.json'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
    }

    public function test_calcula_cada_caso_compartido_con_el_frontend(): void
    {
        foreach ($this->casos() as $caso) {
            $resultado = CalculadoraPrecio::venta($caso['items'], $caso['carrito']['pct'], $caso['carrito']['valor']);
            $nombre = $caso['nombre'];

            $this->assertEqualsWithDelta($caso['esperado']['total'], $resultado['total'], 0.01, "$nombre: total del carrito");

            foreach ($caso['esperado']['lineas'] as $i => $esperada) {
                $obtenida = $resultado['lineas'][$i];
                $this->assertEqualsWithDelta($esperada['total_final'], $obtenida['total_final'], 0.01, "$nombre: total de la línea $i");
                $this->assertEqualsWithDelta($esperada['iva'], $obtenida['iva'], 0.01, "$nombre: IVA de la línea $i");
                $this->assertEqualsWithDelta($esperada['utilidad'], $obtenida['utilidad'], 0.01, "$nombre: utilidad de la línea $i");
                $this->assertSame($esperada['bajo_minimo'], $obtenida['bajo_minimo'], "$nombre: valor mínimo de la línea $i");
            }
        }
    }

    public function test_la_suma_de_las_lineas_es_el_total_del_carrito(): void
    {
        foreach ($this->casos() as $caso) {
            $resultado = CalculadoraPrecio::venta($caso['items'], $caso['carrito']['pct'], $caso['carrito']['valor']);
            $suma = array_sum(array_column($resultado['lineas'], 'total_final'));

            $this->assertEqualsWithDelta($resultado['total'], $suma, 0.01, $caso['nombre'] . ': la suma de líneas no cuadra con el total');
        }
    }

    public function test_el_producto_de_prueba_vale_14820(): void
    {
        $producto = [
            'precio_lista' => 12000, 'impuesto' => 0.19, 'utilidad' => 0.30,
            'descuentopf' => 0.05, 'valor_descuento' => 0, 'docena' => 12,
        ];

        $this->assertEqualsWithDelta(11400, CalculadoraPrecio::costoNeto($producto), 0.001);
        $this->assertEqualsWithDelta(14820, CalculadoraPrecio::precioUnitario($producto), 0.001);
    }

    public function test_la_utilidad_no_incluye_el_iva(): void
    {
        $producto = [
            'precio_lista' => 12000, 'impuesto' => 0.19, 'utilidad' => 0.30,
            'descuentopf' => 0.05, 'valor_descuento' => 0, 'docena' => 12,
        ];

        $d = CalculadoraPrecio::desglose($producto, 14820, 1);

        $this->assertEqualsWithDelta(2366.22, $d['iva'], 0.01);
        $this->assertEqualsWithDelta(1053.78, $d['utilidad'], 0.01); // no 3.420: el IVA cobrado no es ganancia
    }
}