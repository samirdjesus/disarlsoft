<?php

namespace App\Services;

use App\Models\NotificacionBanco;
use App\Models\PagoTransferencia;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Lee el comprobante de un pago (OCR con OcrComprobante + LectorComprobante, o datos escritos por una
 * persona) y lo compara con las notificaciones del banco candidatas (ComparadorComprobante).
 *
 * Nada de esto valida un pago: solo sugiere la notificación que mejor corresponde y avisa lo que no
 * cuadra. La validación sigue siendo de una persona (ValidadorTransferencias::validarManual).
 */
final class LecturaComprobante
{
    /** Lee el comprobante guardado y deja el resultado en el pago (leido · sin_datos · error). */
    public static function leer(PagoTransferencia $pago): PagoTransferencia
    {
        if (! $pago->comprobante) {
            return $pago;
        }

        $disco = Storage::disk(config('transferencias.disco_comprobantes'));
        $cambios = ['comprobante_leido_at' => now(), 'id_usuario_comprobante' => null];

        try {
            if (! $disco->exists($pago->comprobante)) {
                throw new RuntimeException('No se encontró el archivo del comprobante.');
            }
            $texto = OcrComprobante::leer($disco->path($pago->comprobante));
            $datos = LectorComprobante::analizar($texto);
            $util = $datos['valor'] !== null || $datos['referencia'] !== null || $datos['cuenta_destino'] !== null;

            $cambios += [
                'comprobante_lectura' => $util ? 'leido' : 'sin_datos',
                'comprobante_datos' => $datos,
                'comprobante_texto' => mb_substr($texto, 0, 5000),
                'comprobante_detalle' => $util ? null : 'No se reconocieron el valor, la referencia ni la cuenta. Escribe los datos a mano.',
            ];
        } catch (RuntimeException $e) {
            $cambios += [
                'comprobante_lectura' => 'error',
                'comprobante_datos' => null,
                'comprobante_texto' => null,
                'comprobante_detalle' => mb_substr($e->getMessage(), 0, 300),
            ];
        }

        $pago->update($cambios);

        return $pago;
    }

    /** Lee los comprobantes subidos que aún no se han leído (desde transferencias:revisar). */
    public static function pendientes(int $limite = 3): int
    {
        $pagos = PagoTransferencia::whereNotNull('comprobante')
            ->whereNull('comprobante_lectura')
            ->whereIn('estado', ['pendiente', 'dudoso', 'no_validado'])
            ->orderBy('id_pago')
            ->limit($limite)
            ->get();

        $pagos->each(fn ($pago) => self::leer($pago));

        return $pagos->count();
    }

    /**
     * Datos del comprobante escritos por una persona (la foto no se pudo leer, es un PDF o se leyó mal).
     *
     * @param  array{valor?: ?float, fecha?: ?string, hora?: ?string, referencia?: ?string, cuenta_destino?: ?string}  $datos
     */
    public static function guardarManual(PagoTransferencia $pago, array $datos, int $idUsuario): PagoTransferencia
    {
        $cuenta = $datos['cuenta_destino'] ?? null;
        $referencia = isset($datos['referencia']) ? strtoupper(str_replace([' ', '-'], '', $datos['referencia'])) : null;

        $pago->update([
            'comprobante_lectura' => 'manual',
            'comprobante_datos' => [
                'valor' => isset($datos['valor']) ? (float) $datos['valor'] : null,
                'fecha' => $datos['fecha'] ?? null,
                'hora' => $datos['hora'] ?? null,
                'referencia' => $referencia !== '' ? $referencia : null,
                'cuenta_destino' => $cuenta,
                'cuentas' => $cuenta ? [$cuenta] : [],
                'app' => $pago->comprobante_datos['app'] ?? null,
            ],
            'comprobante_detalle' => null,
            'comprobante_leido_at' => now(),
            'id_usuario_comprobante' => $idUsuario,
        ]);

        return $pago;
    }

    /** Notificaciones que podrían respaldar el pago: valor parecido y hechas desde 6 horas antes. */
    public static function candidatas(PagoTransferencia $pago): Collection
    {
        // Un canal fuera de CANALES_AUTOMATICOS no tiene notificación del banco con qué compararlo
        if (! PagoTransferencia::validaSolo((string) $pago->banco)) {
            return new \Illuminate\Database\Eloquent\Collection;
        }
        $valor = (float) $pago->valor;

        return NotificacionBanco::whereIn('estado', ['disponible', 'sospechosa'])
            ->whereBetween('valor', [$valor * 0.95, $valor * 1.05])
            ->where('transferencia_at', '>=', $pago->created_at->copy()->subHours(6))
            ->orderBy('transferencia_at')
            ->limit(30)
            ->get(['id_notificacion', 'valor', 'pagador', 'cuenta', 'transferencia_at', 'recibido_at', 'firma_valida', 'firma_detalle', 'estado', 'texto']);
    }

    /**
     * Lo leído del comprobante frente a cada candidata, la sugerida (si hay una sola mejor y con firma)
     * y los avisos para quien valida. Si el comprobante no se ha leído, se lee primero.
     */
    public static function comparar(PagoTransferencia $pago): array
    {
        if ($pago->comprobante && $pago->comprobante_lectura === null) {
            self::leer($pago);
        }

        $datos = $pago->comprobante_datos ?? [];
        $avisos = [];

        if (isset($datos['valor']) && abs((float) $datos['valor'] - (float) $pago->valor) >= 0.5) {
            $avisos[] = 'El comprobante dice '.self::pesos($datos['valor']).' y la venta es por '.self::pesos($pago->valor).'.';
        }
        // TRANSFERENCIAS_CUENTA es la de Bancolombia, a donde llegan las llaves de todos los canales automáticos
        $cuenta = PagoTransferencia::validaSolo((string) $pago->banco) ? (string) config('transferencias.cuenta') : '';
        if (! empty($datos['cuenta_destino']) && $cuenta !== ''
            && ! str_ends_with($cuenta, $datos['cuenta_destino']) && ! str_ends_with($datos['cuenta_destino'], $cuenta)) {
            $avisos[] = "El comprobante muestra una transferencia a la cuenta terminada en {$datos['cuenta_destino']}, no a la del negocio (terminada en {$cuenta}).";
        }

        $candidatas = self::candidatas($pago)->map(function (NotificacionBanco $n) use ($datos, $pago) {
            $comparacion = ComparadorComprobante::comparar($datos, $pago->comprobante_texto, [
                'valor' => $n->valor,
                'pagador' => $n->pagador,
                'cuenta' => $n->cuenta,
                'transferencia_at' => $n->transferencia_at?->format('Y-m-d H:i:s'),
                'texto' => $n->texto,
            ]);

            return [
                'id' => $n->id_notificacion,
                'firma_valida' => (bool) $n->firma_valida,
                'notificacion' => $n->makeHidden('texto')->toArray(),
                'comparacion' => $comparacion,
            ];
        })->values()->all();

        return [
            'canal' => $pago->banco,
            'valida_solo' => PagoTransferencia::validaSolo((string) $pago->banco),
            'lectura' => [
                'estado' => $pago->comprobante_lectura,
                'datos' => $pago->comprobante_datos,
                'detalle' => $pago->comprobante_detalle,
                'texto' => $pago->comprobante_texto,
                'leido_at' => $pago->comprobante_leido_at,
                'manual' => $pago->comprobante_lectura === 'manual',
            ],
            'candidatas' => $candidatas,
            'sugerida' => ComparadorComprobante::sugerir($candidatas),
            'avisos' => $avisos,
        ];
    }

    private static function pesos(float|string $valor): string
    {
        return '$'.number_format((float) $valor, 0, ',', '.');
    }
}
