<?php

namespace Tests\Unit;

use App\Services\DevolucionCliente;
use PHPUnit\Framework\TestCase;

class DevolucionClienteTest extends TestCase
{
    public function test_valor_proporcional_a_lo_pagado(): void
    {
        // 3 unidades por 10.000 (con descuento): cada una vale 3.333,33
        $this->assertSame(3333.33, DevolucionCliente::valorLinea(10000, 3, 0, 0, 1));
    }

    public function test_al_completar_la_linea_se_usa_el_saldo_exacto(): void
    {
        // Ya se devolvieron 2 por 6.666,66: la última vale 3.333,34 y la suma da 10.000
        $this->assertSame(3333.34, DevolucionCliente::valorLinea(10000, 3, 2, 6666.66, 1));
        $this->assertSame(10000.0, DevolucionCliente::valorLinea(10000, 3, 0, 0, 3));
    }

    public function test_no_se_devuelve_mas_de_lo_que_queda(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        DevolucionCliente::valorLinea(10000, 3, 2, 6666.66, 2);
    }

    public function test_cantidad_cero_no_es_valida(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        DevolucionCliente::valorLinea(10000, 3, 0, 0, 0);
    }

    public function test_sin_cambio_es_dinero(): void
    {
        $this->assertSame(
            ['tipo_compensacion' => 'dinero', 'valor_devuelto' => 12000.0, 'valor_cambio' => 0.0, 'valor_dinero_entregado' => 12000.0, 'valor_cobrado' => 0.0],
            DevolucionCliente::compensacion(12000, 0),
        );
    }

    public function test_cambio_igual(): void
    {
        $c = DevolucionCliente::compensacion(12000, 12000);
        $this->assertSame('cambio', $c['tipo_compensacion']);
        $this->assertSame(0.0, $c['valor_dinero_entregado']);
        $this->assertSame(0.0, $c['valor_cobrado']);
    }

    public function test_cambio_menor_es_mixto_y_se_entrega_la_diferencia(): void
    {
        $c = DevolucionCliente::compensacion(12000, 10000);
        $this->assertSame('combinado', $c['tipo_compensacion']);
        $this->assertSame(2000.0, $c['valor_dinero_entregado']);
    }

    public function test_cambio_mayor_el_cliente_paga_la_diferencia(): void
    {
        $c = DevolucionCliente::compensacion(12000, 15500.5);
        $this->assertSame('cambio', $c['tipo_compensacion']);
        $this->assertSame(0.0, $c['valor_dinero_entregado']);
        $this->assertSame(3500.5, $c['valor_cobrado']);
    }
}
