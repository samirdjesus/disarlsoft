<?php

namespace Tests\Unit;

use App\Services\Inventario;
use PHPUnit\Framework\TestCase;

class InventarioTest extends TestCase
{
    public function test_sumar_no_arrastra_ruido_de_coma_flotante(): void
    {
        $this->assertSame(0.3, Inventario::sumar(0.1, 0.2));
        $this->assertSame(7.5, Inventario::sumar(10, -2.5));
    }

    public function test_tipo_de_ajuste_segun_el_signo(): void
    {
        $this->assertSame('ajuste_positivo', Inventario::tipoAjuste(3));
        $this->assertSame('ajuste_negativo', Inventario::tipoAjuste(-0.5));
    }

    public function test_cierre_de_toma_sin_movimientos_intermedios_deja_lo_contado(): void
    {
        // Sistema 10 al contar, se contaron 8, nada se movió después
        $this->assertSame(['nuevo' => 8.0, 'recortado' => false], Inventario::stockAlCerrarToma(10, 10, 8));
    }

    public function test_cierre_de_toma_conserva_las_ventas_hechas_despues_del_conteo(): void
    {
        // Sistema 10 al contar, se contaron 8 (faltan 2). Luego se vendieron 3: al cierre hay 7.
        // Físicamente quedan 8 - 3 = 5, que es 7 + (8 - 10).
        $this->assertSame(['nuevo' => 5.0, 'recortado' => false], Inventario::stockAlCerrarToma(7, 10, 8));
    }

    public function test_cierre_de_toma_con_sobrante_y_compras_posteriores(): void
    {
        // Sistema 4, contados 6 (sobran 2). Llegó una compra de 10: al cierre hay 14 → 16
        $this->assertSame(['nuevo' => 16.0, 'recortado' => false], Inventario::stockAlCerrarToma(14, 4, 6));
    }

    public function test_cierre_de_toma_nunca_deja_existencias_negativas(): void
    {
        // Sistema 10, contados 5, luego se vendieron 8 (al cierre hay 2): daría -3
        $this->assertSame(['nuevo' => 0.0, 'recortado' => true], Inventario::stockAlCerrarToma(2, 10, 5));
    }

    public function test_conteo_reemplaza_o_suma(): void
    {
        $this->assertSame(4.0, Inventario::conteo(7, 4, false));
        $this->assertSame(1.0, Inventario::conteo(null, 1, true));  // primera lectura del escáner
        $this->assertSame(8.0, Inventario::conteo(7, 1, true));
        $this->assertSame(12.0, Inventario::conteo(null, 12, false));
    }

    public function test_motivos_de_ajuste_tienen_codigo_corto(): void
    {
        foreach (array_keys(Inventario::MOTIVOS_AJUSTE) as $codigo) {
            $this->assertLessThanOrEqual(30, strlen($codigo), "El código $codigo no cabe en ajustes_inventario.motivo");
        }
    }
}
