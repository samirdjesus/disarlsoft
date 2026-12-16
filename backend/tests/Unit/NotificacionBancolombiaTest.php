<?php

namespace Tests\Unit;

use App\Services\NotificacionBancolombia;
use PHPUnit\Framework\TestCase;

class NotificacionBancolombiaTest extends TestCase
{
    /** Texto real de una notificación (cuenta y nombre como vienen del banco). */
    private const EJEMPLO = 'Bancolombia: Recibiste una transferencia por $299,000 de MARTHA OSORIO ESTUDIOS SAS en tu cuenta **0331, el 07/12/2026 a las 09:58. Si tienes dudas, hablemos: 018000931987. Siempre a tu lado.';

    public function test_lee_el_ejemplo_real(): void
    {
        $this->assertSame([
            'valor' => 299000.0,
            'pagador' => 'MARTHA OSORIO ESTUDIOS SAS',
            'cuenta' => '0331',
            'fecha_hora' => '2026-12-07 09:58:00',
        ], NotificacionBancolombia::leer(self::EJEMPLO));
    }

    public function test_tolera_html_saltos_de_linea_y_entidades(): void
    {
        $html = "<p>Bancolombia: Recibiste una transferencia por $299,000 de MARTHA OSORIO ESTUDIOS\n   SAS en tu cuenta **0331, el 07/12/2026 a las&nbsp;09:58.</p>";
        $r = NotificacionBancolombia::leer($html);

        $this->assertSame('MARTHA OSORIO ESTUDIOS SAS', $r['pagador']);
        $this->assertSame('2026-12-07 09:58:00', $r['fecha_hora']);
    }

    public function test_valores_con_millones_y_decimales(): void
    {
        $texto = 'Recibiste una transferencia por $1,250,000.50 de JUAN PEREZ en tu cuenta **0331, el 1/2/2027 a las 7:05.';
        $r = NotificacionBancolombia::leer($texto);

        $this->assertSame(1250000.5, $r['valor']);
        $this->assertSame('2027-02-01 07:05:00', $r['fecha_hora']);
    }

    public function test_ignora_lo_que_no_es_una_transferencia_recibida(): void
    {
        foreach ([
            'Bancolombia: Transferiste $299,000 desde tu cuenta **0331 a la cuenta *1234 el 07/12/2026 a las 09:58.',
            'Bancolombia: Pagaste $50,000 a SERVICIOS SA desde tu cuenta **0331 el 07/12/2026 a las 09:58.',
            'Bancolombia: Compraste $80,000 en TIENDA con tu tarjeta *1234, el 07/12/2026 a las 09:58.',
            'Hola, te reenvío el comprobante de pago.',
            '',
        ] as $texto) {
            $this->assertNull(NotificacionBancolombia::leer($texto), $texto);
        }
    }

    public function test_rechaza_valores_y_fechas_mal_formados(): void
    {
        foreach ([
            'Recibiste una transferencia por $29,90 de X en tu cuenta **0331, el 07/12/2026 a las 09:58.', // coma no es de miles
            'Recibiste una transferencia por $0 de X en tu cuenta **0331, el 07/12/2026 a las 09:58.',
            'Recibiste una transferencia por $1,000 de X en tu cuenta **0331, el 31/02/2026 a las 09:58.', // fecha imposible
            'Recibiste una transferencia por $1,000 de X en tu cuenta **0331, el 07/12/2026 a las 25:10.',
        ] as $texto) {
            $this->assertNull(NotificacionBancolombia::leer($texto), $texto);
        }
    }
}
