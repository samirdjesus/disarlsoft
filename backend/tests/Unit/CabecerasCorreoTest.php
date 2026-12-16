<?php

namespace Tests\Unit;

use App\Services\CabecerasCorreo;
use PHPUnit\Framework\TestCase;

class CabecerasCorreoTest extends TestCase
{
    public function test_cabeceras_en_varias_lineas_y_en_orden(): void
    {
        $crudo = "Delivered-To: validadorpago@gmail.com\r\n"
            ."Authentication-Results: mx.google.com;\r\n"
            ."       dkim=pass header.i=@an.notificacionesbancolombia.com;\r\n"
            ."       spf=fail\r\n"
            ."authentication-results: otro.servidor.com; dkim=none\r\n"
            ."From: Alertas y Notificaciones <alertasynotificaciones@an.notificacionesbancolombia.com>\r\n"
            ."Message-ID: <abc123@notificaciones>\r\n";

        $this->assertSame([
            'mx.google.com; dkim=pass header.i=@an.notificacionesbancolombia.com; spf=fail',
            'otro.servidor.com; dkim=none',
        ], CabecerasCorreo::valores($crudo, 'Authentication-Results'));
        $this->assertSame('<abc123@notificaciones>', CabecerasCorreo::primero($crudo, 'message-id'));
        $this->assertNull(CabecerasCorreo::primero($crudo, 'Subject'));
    }
}
