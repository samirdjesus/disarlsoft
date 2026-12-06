<?php

namespace Tests\Unit;

use App\Services\RecepcionTraslado;
use PHPUnit\Framework\TestCase;

class RecepcionTrasladoTest extends TestCase
{
    public function test_sin_cantidades_se_recibe_todo_lo_enviado(): void
    {
        $r = RecepcionTraslado::evaluar([1 => 5, 2 => 2.5], []);

        $this->assertSame([], $r['errores']);
        $this->assertSame(0, $r['con_diferencia']);
        $this->assertSame([5.0, 2.5], array_column($r['filas'], 'recibida'));
    }

    public function test_recibir_menos_deja_faltante(): void
    {
        $r = RecepcionTraslado::evaluar([1 => 10, 2 => 0.3], [1 => 7, 2 => '0.1']);

        $this->assertSame(2, $r['con_diferencia']);
        $this->assertSame(3.2, $r['unidades_faltantes']);
        $this->assertSame(0.2, $r['filas'][1]['faltante']);
    }

    public function test_recibir_cero_es_valido(): void
    {
        $r = RecepcionTraslado::evaluar([1 => 4], [1 => 0]);

        $this->assertSame([], $r['errores']);
        $this->assertSame(4.0, $r['filas'][0]['faltante']);
    }

    public function test_no_se_recibe_mas_de_lo_enviado_ni_negativo_ni_productos_ajenos(): void
    {
        $r = RecepcionTraslado::evaluar([1 => 4, 2 => 1], [1 => 5, 2 => -1, 9 => 1]);

        $this->assertCount(3, $r['errores']);
        $this->assertStringContainsString('más de lo enviado', implode(' ', $r['errores']));
    }

    public function test_texto_no_numerico_es_error(): void
    {
        $this->assertCount(1, RecepcionTraslado::evaluar([1 => 4], [1 => 'abc'])['errores']);
    }
}
