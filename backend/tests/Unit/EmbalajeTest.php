<?php

namespace Tests\Unit;

use App\Services\Embalaje;
use PHPUnit\Framework\TestCase;

class EmbalajeTest extends TestCase
{
    public function test_desarmar_saca_padres_y_mete_hijos(): void
    {
        $this->assertSame(
            ['cantidad_padre' => 2.0, 'cantidad_hijo' => 24.0, 'delta_padre' => -2.0, 'delta_hijo' => 24.0],
            Embalaje::calcular('desarmar', 12, 2),
        );
    }

    public function test_armar_saca_hijos_y_mete_padres(): void
    {
        $this->assertSame(
            ['cantidad_padre' => 3.0, 'cantidad_hijo' => 12.0, 'delta_padre' => 3.0, 'delta_hijo' => -12.0],
            Embalaje::calcular('armar', 4, 3),
        );
    }

    public function test_factor_decimal_redondea_a_dos_decimales(): void
    {
        $this->assertSame(11.36, Embalaje::calcular('desarmar', 3.785, 3)['cantidad_hijo']);
        $this->assertSame(0.75, Embalaje::calcular('desarmar', 1.5, 0.5)['cantidad_hijo']);
    }

    public function test_rechaza_sentido_desconocido_y_valores_no_positivos(): void
    {
        foreach ([['otro', 12, 1], ['desarmar', 0, 1], ['armar', 12, 0], ['armar', 12, -1]] as [$sentido, $factor, $cantidad]) {
            try {
                Embalaje::calcular($sentido, $factor, $cantidad);
                $this->fail("Debió rechazar {$sentido}/{$factor}/{$cantidad}");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
