<?php

namespace App\Services;

use App\Models\NotificacionBanco;
use App\Models\PagoTransferencia;
use App\Models\VentaCabecera;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Validación de pagos por transferencia contra las notificaciones del banco.
 *
 * - registrarNotificacion(): guarda un correo leído (una sola vez por Message-ID) con lo que dice y si
 *   su firma es del banco. Lo que no es una transferencia recibida en la cuenta configurada queda
 *   "ignorada"; lo que no tiene firma válida, "sospechosa" (nunca valida sola).
 * - procesar(): vence los pagos con más de N horas, cruza pendientes y dudosos con las notificaciones
 *   (CruceTransferencias) y cierra las ventas validadas (CierreVenta). Serializado con un bloqueo de
 *   PostgreSQL: dos procesos nunca usan la misma notificación.
 * - validarManual() / rechazar() / cancelar(): acciones de las personas, con su nota y su nombre.
 */
final class ValidadorTransferencias
{
    private const LLAVE = 51001;

    public static function registrarNotificacion(string $messageId, string $cabeceras, string $cuerpo): ?NotificacionBanco
    {
        $messageId = mb_substr(trim($messageId), 0, 255);
        if ($messageId === '' || NotificacionBanco::where('message_id', $messageId)->exists()) {
            return null; // ya estaba
        }

        $remitente = (string) CabecerasCorreo::primero($cabeceras, 'From');
        $firma = FirmaCorreo::evaluar(CabecerasCorreo::valores($cabeceras, 'Authentication-Results'), $remitente, config('transferencias.dominios_firma'));
        $datos = NotificacionBancolombia::leer($cuerpo);
        $cuenta = (string) config('transferencias.cuenta');

        $estado = match (true) {
            $datos === null => 'ignorada',
            $cuenta !== '' && $datos['cuenta'] !== $cuenta => 'ignorada',
            ! $firma['valida'] => 'sospechosa',
            default => 'disponible',
        };

        $fechaCorreo = CabecerasCorreo::primero($cabeceras, 'Date');

        return NotificacionBanco::create([
            'message_id' => $messageId,
            'remitente' => mb_substr($remitente, 0, 255),
            'recibido_at' => $fechaCorreo ? rescue(fn () => Carbon::parse($fechaCorreo)->setTimezone(config('app.timezone')), null, false) : null,
            'firma_valida' => $firma['valida'],
            'firma_detalle' => mb_substr($firma['detalle'], 0, 300),
            'valor' => $datos['valor'] ?? null,
            'pagador' => $datos['pagador'] ?? null,
            'cuenta' => $datos['cuenta'] ?? null,
            'transferencia_at' => $datos['fecha_hora'] ?? null,
            'estado' => $estado,
            // Texto plano del correo: ahí se busca el número que muestre el comprobante
            'texto' => mb_substr(trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($cuerpo), ENT_QUOTES | ENT_HTML5, 'UTF-8'))), 0, 5000),
        ]);
    }

    /** @return array{validados: int, dudosos: int, vencidos: int} */
    public static function procesar(): array
    {
        return DB::transaction(function () {
            DB::statement('SELECT pg_advisory_xact_lock(?)', [self::LLAVE]);
            $conteo = ['validados' => 0, 'dudosos' => 0, 'vencidos' => 0];

            $vencidos = fn () => PagoTransferencia::whereIn('estado', ['pendiente', 'dudoso'])->where('vence_at', '<', now());
            $conteo['vencidos'] = $vencidos()->whereIn('banco', PagoTransferencia::CANALES_AUTOMATICOS)->update([
                'estado' => 'no_validado',
                'motivo' => 'Pasó el plazo sin una notificación del banco que lo valide.',
                'updated_at' => now(),
            ]) + $vencidos()->whereNotIn('banco', PagoTransferencia::CANALES_AUTOMATICOS)->update([
                'estado' => 'no_validado',
                'motivo' => 'Pasó el plazo sin que una persona lo validara.',
                'updated_at' => now(),
            ]);

            // Solo los canales con notificación del banco se cruzan; los demás esperan a una persona
            $pagos = PagoTransferencia::whereIn('estado', ['pendiente', 'dudoso'])
                ->whereIn('banco', PagoTransferencia::CANALES_AUTOMATICOS)
                ->lockForUpdate()->get();
            if ($pagos->isEmpty()) {
                return $conteo;
            }

            $desde = $pagos->min('created_at')->copy()->subMinutes((int) config('transferencias.minutos_antes'));
            $notificaciones = NotificacionBanco::whereIn('estado', ['disponible', 'sospechosa'])
                ->whereNotNull('valor')
                ->where('transferencia_at', '>=', $desde)
                ->get();

            $cruce = CruceTransferencias::cruzar(
                $pagos->map(fn ($p) => [
                    'id' => $p->id_pago, 'valor' => (float) $p->valor,
                    'registrado' => $p->created_at->getTimestamp(), 'vence' => $p->vence_at->getTimestamp(),
                ])->all(),
                $notificaciones->map(fn ($n) => [
                    'id' => $n->id_notificacion, 'valor' => (float) $n->valor,
                    'transferencia' => $n->transferencia_at->getTimestamp(), 'firma_valida' => $n->estado === 'disponible',
                ])->all(),
                (int) config('transferencias.minutos_antes'),
            );

            foreach ($pagos as $pago) {
                $r = $cruce[$pago->id_pago] ?? ['estado' => 'pendiente'];

                if ($r['estado'] === 'validado' && ! $pago->comprobante) {
                    // La foto del comprobante es obligatoria: se valida en cuanto el cajero la suba
                    $pago->update(['estado' => 'pendiente', 'motivo' => 'Llegó la notificación del banco: falta subir la foto del comprobante para validar.']);
                } elseif ($r['estado'] === 'validado') {
                    self::aprobar($pago, NotificacionBanco::lockForUpdate()->find($r['id_notificacion']), 'automatica', null, null);
                    $conteo['validados']++;
                } elseif ($r['estado'] === 'dudoso') {
                    $pago->update(['estado' => 'dudoso', 'motivo' => $r['motivo']]);
                    $conteo['dudosos']++;
                } elseif ($pago->estado === 'dudoso' || $pago->motivo) {
                    $pago->update(['estado' => 'pendiente', 'motivo' => null]); // la causa de la duda (o el aviso de la foto) ya no está
                }
            }

            return $conteo;
        });
    }

    /**
     * Validación manual: quien revisó la cuenta en el banco confirma el pago. Puede indicar la
     * notificación que lo respalda. Nadie valida un pago que registró él mismo, salvo un administrador.
     */
    public static function validarManual(int $idPago, int $idUsuario, bool $esAdmin, string $nota, ?int $idNotificacion): PagoTransferencia
    {
        return DB::transaction(function () use ($idPago, $idUsuario, $esAdmin, $nota, $idNotificacion) {
            DB::statement('SELECT pg_advisory_xact_lock(?)', [self::LLAVE]);
            $pago = self::pagoParaResolver($idPago, $idUsuario, $esAdmin, ['pendiente', 'dudoso', 'no_validado']);
            abort_unless($pago->comprobante, 422, 'Falta la foto del comprobante: el cajero debe subirla antes de validar el pago.');

            $notificacion = null;
            if ($idNotificacion) {
                abort_unless(PagoTransferencia::validaSolo((string) $pago->banco), 422,
                    'Este pago fue por '.(PagoTransferencia::CANALES[$pago->banco] ?? $pago->banco).': las notificaciones son de Bancolombia y no lo respaldan.');
                $notificacion = NotificacionBanco::lockForUpdate()->find($idNotificacion);
                abort_if(! $notificacion || ! in_array($notificacion->estado, ['disponible', 'sospechosa'], true), 422,
                    'Esa notificación no existe o ya respaldó otro pago.');
                abort_if(round((float) $notificacion->valor, 2) !== round((float) $pago->valor, 2), 422,
                    'La notificación es por un valor distinto al del pago.');
            }

            self::aprobar($pago, $notificacion, 'manual', $idUsuario, $nota);

            return $pago->fresh();
        });
    }

    public static function rechazar(int $idPago, int $idUsuario, bool $esAdmin, string $nota): PagoTransferencia
    {
        return DB::transaction(function () use ($idPago, $idUsuario, $esAdmin, $nota) {
            $pago = self::pagoParaResolver($idPago, $idUsuario, $esAdmin, ['pendiente', 'dudoso']);
            $pago->update([
                'estado' => 'no_validado', 'forma_validacion' => 'manual', 'motivo' => 'Rechazado al revisar la cuenta.',
                'id_usuario_valida' => $idUsuario, 'nota_validacion' => $nota, 'fecha_validacion' => now(),
            ]);

            return $pago->fresh();
        });
    }

    /**
     * El cajero cambia la forma de pago (el cliente paga en efectivo, o se arrepintió): el pago queda
     * cancelado y la venta vuelve a ser un borrador editable. Solo si el pago no se validó.
     */
    public static function cancelar(int $idPago, int $idUsuario, bool $esAdmin): VentaCabecera
    {
        return DB::transaction(function () use ($idPago, $idUsuario, $esAdmin) {
            DB::statement('SELECT pg_advisory_xact_lock(?)', [self::LLAVE]);
            $pago = PagoTransferencia::lockForUpdate()->find($idPago);
            abort_if(! $pago, 404, 'Pago no encontrado.');

            $venta = VentaCabecera::lockForUpdate()->find($pago->id_venta);
            abort_unless($esAdmin || (int) $venta->id_usuario === $idUsuario, 403, 'Esta venta es de otro usuario.');
            abort_if(! in_array($pago->estado, ['pendiente', 'dudoso', 'no_validado'], true) || $venta->estado !== 'por_validar', 422,
                'El pago ya se validó: la venta está cerrada.');

            $pago->update(['estado' => 'cancelado', 'motivo' => 'El cajero cambió la forma de pago.']);
            $venta->update(['estado' => 'borrador', 'medio_pago' => 'efectivo', 'valor_transferencia' => 0, 'pago' => null]);

            return $venta->fresh();
        });
    }

    // ── Apoyo ────────────────────────────────────────────────────────

    private static function aprobar(PagoTransferencia $pago, ?NotificacionBanco $notificacion, string $forma, ?int $idUsuario, ?string $nota): void
    {
        $notificacion?->update(['estado' => 'usada']);

        $pago->update([
            'estado' => 'validado',
            'forma_validacion' => $forma,
            'motivo' => null,
            'id_notificacion' => $notificacion?->id_notificacion,
            'id_usuario_valida' => $idUsuario,
            'nota_validacion' => $nota,
            'fecha_validacion' => now(),
        ]);

        $venta = VentaCabecera::lockForUpdate()->find($pago->id_venta);
        if ($venta && $venta->estado === 'por_validar') {
            CierreVenta::cerrar($venta, (int) $pago->id_usuario_solicita);
        }
    }

    private static function pagoParaResolver(int $idPago, int $idUsuario, bool $esAdmin, array $estados): PagoTransferencia
    {
        $pago = PagoTransferencia::lockForUpdate()->find($idPago);
        abort_if(! $pago, 404, 'Pago no encontrado.');
        abort_if(! in_array($pago->estado, $estados, true), 422, "El pago ya está {$pago->estado}.");
        abort_if(! $esAdmin && (int) $pago->id_usuario_solicita === $idUsuario, 403,
            'No puedes validar ni rechazar un pago que registraste tú: debe revisarlo otra persona.');

        return $pago;
    }
}
