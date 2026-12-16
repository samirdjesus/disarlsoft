<?php

namespace App\Services;

use App\Models\VentaCabecera;
use Illuminate\Support\Facades\DB;

/**
 * Cierra una venta ya registrada (con sus detalles): le da su número consecutivo, la marca pagada y
 * descuenta el inventario. Lo usan el cobro en efectivo (en el acto) y la validación de una
 * transferencia (cuando llega el pago). Debe llamarse dentro de una transacción.
 *
 * El consecutivo usa pg_advisory_xact_lock: dos cierres a la vez nunca toman el mismo número, y un
 * número nunca se reutiliza (se cuentan también los anulados).
 */
final class CierreVenta
{
    /** @return array{doc_venta: int, advertencias: list<string>} */
    public static function cerrar(VentaCabecera $venta, int $idUsuario): array
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('CierreVenta::cerrar debe llamarse dentro de una transacción.');
        }

        DB::statement('SELECT pg_advisory_xact_lock(12345)');
        $doc = (VentaCabecera::withTrashed()->whereNotNull('doc_venta')->max('doc_venta') ?? 0) + 1;

        // La fecha de la venta es la del cierre (en una transferencia, cuando se validó el pago)
        $venta->update([
            'doc_venta' => $doc,
            'estado' => 'pagada',
            'fecha_venta' => now()->toDateString(),
            'hora_venta' => now()->format('H:i:s'),
        ]);

        // Descontar inventario en orden fijo de producto (para no cruzar bloqueos); las ventas pueden dejar negativos
        $advertencias = [];
        foreach ($venta->detalles()->orderBy('id_producto')->get() as $detalle) {
            $movimiento = Inventario::mover($venta->id_almacen, (int) $detalle->id_producto, -(float) $detalle->cantidad, 'salida',
                $idUsuario, 'V-'.$doc, 'Venta POS #'.$doc, permitirNegativo: true);

            if ((float) $movimiento->stock_nuevo < 0) {
                $advertencias[] = "«{$detalle->nombre_producto}» quedó con existencias negativas ({$movimiento->stock_nuevo}).";
            }
        }

        return ['doc_venta' => $doc, 'advertencias' => $advertencias];
    }
}
