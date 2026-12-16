<?php

namespace Tests\Unit;

use App\Services\CruceTransferencias;
use App\Services\FirmaCorreo;
use PHPUnit\Framework\TestCase;

class ValidacionTransferenciaTest extends TestCase
{
    private const DOMINIOS = ['notificacionesbancolombia.com'];

    private const BANCO = 'Alertas y Notificaciones <alertasynotificaciones@an.notificacionesbancolombia.com>';

    // ── Firma del correo ─────────────────────────────────────────────

    public function test_firma_valida_del_banco(): void
    {
        $r = FirmaCorreo::evaluar(
            ['mx.google.com; dkim=pass header.i=@an.notificacionesbancolombia.com header.s=sel header.b=abc; spf=fail; arc=pass'],
            self::BANCO, self::DOMINIOS);

        $this->assertTrue($r['valida']);
    }

    public function test_un_correo_falso_con_su_propia_cabecera_no_pasa(): void
    {
        // Gmail anotó arriba que la firma falló; más abajo viene una cabecera inventada por el falsificador
        $r = FirmaCorreo::evaluar([
            'mx.google.com; dkim=fail header.i=@an.notificacionesbancolombia.com; spf=fail',
            'mx.google.com; dkim=pass header.i=@an.notificacionesbancolombia.com',
        ], self::BANCO, self::DOMINIOS);

        $this->assertFalse($r['valida']);
    }

    public function test_reenvio_manual_lo_firma_gmail_no_el_banco(): void
    {
        $r = FirmaCorreo::evaluar(['mx.google.com; dkim=pass header.i=@gmail.com; spf=pass'],
            'DISARBEL <disarbel2015@gmail.com>', self::DOMINIOS);

        $this->assertFalse($r['valida']);
        $this->assertStringContainsString('no es del banco', $r['detalle']);
    }

    public function test_dominio_parecido_o_firma_de_otro_dominio_no_pasa(): void
    {
        $this->assertFalse(FirmaCorreo::evaluar(['mx.google.com; dkim=pass header.i=@falsonotificacionesbancolombia.com'],
            'x@falsonotificacionesbancolombia.com', self::DOMINIOS)['valida']);
        $this->assertFalse(FirmaCorreo::evaluar(['mx.google.com; dkim=pass header.i=@otrodominio.com'],
            self::BANCO, self::DOMINIOS)['valida']);
    }

    public function test_sin_verificacion_de_gmail_no_pasa(): void
    {
        $this->assertFalse(FirmaCorreo::evaluar([], self::BANCO, self::DOMINIOS)['valida']);
        $this->assertFalse(FirmaCorreo::evaluar(['otro.servidor.com; dkim=pass header.i=@notificacionesbancolombia.com'], self::BANCO, self::DOMINIOS)['valida']);
    }

    // ── Cruce de pagos y notificaciones ──────────────────────────────

    private const AHORA = 1_765_000_000;

    private static function pago(int $id, float $valor, int $registradoHaceMin = 0): array
    {
        $registrado = self::AHORA - $registradoHaceMin * 60;

        return ['id' => $id, 'valor' => $valor, 'registrado' => $registrado, 'vence' => $registrado + 24 * 3600];
    }

    private static function noti(int $id, float $valor, int $minutosDesdeAhora = 0, bool $firma = true): array
    {
        return ['id' => $id, 'valor' => $valor, 'transferencia' => self::AHORA + $minutosDesdeAhora * 60, 'firma_valida' => $firma];
    }

    public function test_una_notificacion_firmada_del_valor_exacto_valida(): void
    {
        $r = CruceTransferencias::cruzar([self::pago(1, 299000)], [self::noti(10, 299000, 2)], 60);

        $this->assertSame(['estado' => 'validado', 'id_notificacion' => 10], $r[1]);
    }

    public function test_el_cliente_pudo_transferir_antes_de_registrar_el_pago(): void
    {
        $this->assertSame('validado', CruceTransferencias::cruzar([self::pago(1, 50000)], [self::noti(10, 50000, -30)], 60)[1]['estado']);
        // Pero no horas antes: esa transferencia no es de esta venta
        $this->assertSame('pendiente', CruceTransferencias::cruzar([self::pago(1, 50000)], [self::noti(10, 50000, -180)], 60)[1]['estado']);
    }

    public function test_sin_notificacion_queda_pendiente(): void
    {
        $this->assertSame(['estado' => 'pendiente'], CruceTransferencias::cruzar([self::pago(1, 299000)], [], 60)[1]);
    }

    public function test_dos_transferencias_del_mismo_valor_es_dudoso(): void
    {
        $r = CruceTransferencias::cruzar([self::pago(1, 299000)], [self::noti(10, 299000), self::noti(11, 299000, 5)], 60);

        $this->assertSame('dudoso', $r[1]['estado']);
        $this->assertStringContainsString('2 transferencias de $299.000', $r[1]['motivo']);
    }

    public function test_dos_ventas_esperando_el_mismo_valor_es_dudoso_para_ambas(): void
    {
        $r = CruceTransferencias::cruzar([self::pago(1, 100000), self::pago(2, 100000, 5)], [self::noti(10, 100000)], 60);

        $this->assertSame('dudoso', $r[1]['estado']);
        $this->assertSame('dudoso', $r[2]['estado']);
    }

    public function test_notificacion_sin_firma_nunca_valida(): void
    {
        $r = CruceTransferencias::cruzar([self::pago(1, 299000)], [self::noti(10, 299000, 1, false)], 60);

        $this->assertSame('dudoso', $r[1]['estado']);
        $this->assertStringContainsString('sin la firma', $r[1]['motivo']);
    }

    public function test_valor_parecido_pero_distinto_es_dudoso_y_muy_distinto_no_cuenta(): void
    {
        $r = CruceTransferencias::cruzar([self::pago(1, 299900)], [self::noti(10, 299000)], 60);
        $this->assertSame('dudoso', $r[1]['estado']);
        $this->assertStringContainsString('$299.000', $r[1]['motivo']);

        $this->assertSame('pendiente', CruceTransferencias::cruzar([self::pago(1, 299900)], [self::noti(10, 150000)], 60)[1]['estado']);
    }

    public function test_cada_pago_toma_la_suya_cuando_los_valores_difieren(): void
    {
        $r = CruceTransferencias::cruzar([self::pago(1, 80000), self::pago(2, 120000)], [self::noti(10, 120000), self::noti(11, 80000)], 60);

        $this->assertSame(11, $r[1]['id_notificacion']);
        $this->assertSame(10, $r[2]['id_notificacion']);
    }
}
