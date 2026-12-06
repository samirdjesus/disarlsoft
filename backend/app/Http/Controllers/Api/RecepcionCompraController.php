<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Factura;
use App\Models\Novedad;
use App\Models\OrdenCompra;
use App\Services\ComparadorCompra;
use App\Services\Inventario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Recibir compra: comparar la factura con su orden y procesarla.
 *
 * Al procesar (todo en una transacción, con la factura y la orden bloqueadas):
 *  - Entra al inventario lo que coincide con la orden (o todo, en compra directa), con movimientos
 *    "entrada" y referencia FAC-<id_factura>, por Services\Inventario.
 *  - Lo facturado de más y lo pedido que no llegó quedan como novedades pendientes
 *    (sobrante / faltante), que se resuelven en Novedades.
 *  - La factura queda "procesada" y la orden "cerrada".
 *
 * El comparativo y el proceso usan el mismo cálculo (ComparadorCompra), así lo que se ve es lo que se aplica.
 */
class RecepcionCompraController extends Controller
{
    // GET /facturas/{id}/comparativo
    public function comparativo(Request $request, int $id): JsonResponse
    {
        $factura = Factura::with([
            'detalles.producto:id_producto,cod_producto,tam_producto',
            'proveedor:id_proveedor,nombre_proveedor,nit',
            'almacen:id_almacen,nombre',
            'orden:id_orden,numero_orden,estado,fecha_orden,total',
            'orden.detalles.producto:id_producto,cod_producto,tam_producto',
        ])->find($id);

        abort_if(! $factura, 404, 'Factura no encontrada.');
        $this->autorizarAlmacen($request, $factura->id_almacen);

        $filas = $this->comparar($factura, $factura->orden);

        // Código y tamaño para mostrar, y existencias actuales del almacén
        $productos = $factura->detalles->pluck('producto')
            ->merge($factura->orden?->detalles->pluck('producto') ?? [])
            ->filter()->keyBy('id_producto');

        $stock = DB::table('inventario_almacen')
            ->where('id_almacen', $factura->id_almacen)
            ->whereIn('id_producto', array_column($filas, 'id_producto'))
            ->pluck('stock_actual', 'id_producto');

        $filas = array_map(fn ($f) => $f + [
            'cod_producto' => $productos[$f['id_producto']]->cod_producto ?? null,
            'tam_producto' => $productos[$f['id_producto']]->tam_producto ?? null,
            'stock_actual' => (float) ($stock[$f['id_producto']] ?? 0),
        ], $filas);

        return response()->json([
            'factura' => $factura->only([
                'id_factura', 'numero_factura', 'fecha_factura', 'tipo_compra', 'estado', 'total',
                'id_almacen', 'proveedor', 'almacen', 'orden',
            ]),
            'filas' => $filas,
            'resumen' => ComparadorCompra::resumen($filas),
        ]);
    }

    // POST /facturas/{id}/procesar
    public function procesar(Request $request, int $id): JsonResponse
    {
        $idUsuario = $request->user()->id_usuario;

        return DB::transaction(function () use ($request, $id, $idUsuario) {
            $factura = Factura::lockForUpdate()->find($id);
            abort_if(! $factura, 404, 'Factura no encontrada.');
            $this->autorizarAlmacen($request, $factura->id_almacen);

            if ($factura->estado !== 'registrada') {
                return response()->json(['message' => "La factura ya está {$factura->estado}."], 422);
            }

            $factura->load(['detalles', 'proveedor:id_proveedor,nombre_proveedor']);
            if ($factura->detalles->isEmpty()) {
                return response()->json(['message' => 'La factura no tiene productos.'], 422);
            }

            $orden = null;
            if ($factura->id_orden) {
                $orden = OrdenCompra::lockForUpdate()->find($factura->id_orden);
                if ($orden->estado !== 'abierta') {
                    return response()->json(['message' => "La orden {$orden->numero_orden} está {$orden->estado}."], 422);
                }
                $orden->load('detalles');
            }

            $filas = $this->comparar($factura, $orden);
            $detalles = $factura->detalles->keyBy('id_producto');
            $referencia = 'FAC-'.$factura->id_factura;
            $nota = "Factura {$factura->numero_factura} de {$factura->proveedor?->nombre_proveedor}";
            $novedades = 0;

            // Orden fijo de bloqueo (por producto) para no cruzarse con otras transacciones
            usort($filas, fn ($a, $b) => $a['id_producto'] <=> $b['id_producto']);

            foreach ($filas as $f) {
                if ($f['a_ingresar'] > 0) {
                    Inventario::mover($factura->id_almacen, $f['id_producto'], $f['a_ingresar'], 'entrada', $idUsuario, $referencia, $nota);
                }

                $detalles->get($f['id_producto'])?->update(['ingresado' => true, 'cantidad_ingresada' => $f['a_ingresar']]);

                foreach (['sobrante', 'faltante'] as $tipo) {
                    if ($f[$tipo] > 0) {
                        Novedad::create([
                            'id_factura' => $factura->id_factura,
                            'id_orden' => $orden?->id_orden,
                            'id_producto' => $f['id_producto'],
                            'tipo' => $tipo,
                            'cantidad' => $f[$tipo],
                            'estado' => 'pendiente',
                            'id_usuario_genera' => $idUsuario,
                        ]);
                        $novedades++;
                    }
                }
            }

            $orden?->update(['estado' => 'cerrada']);
            $factura->update([
                'estado' => 'procesada',
                'id_usuario_procesa' => $idUsuario,
                'fecha_procesada' => now(),
            ]);

            return response()->json([
                'message' => 'Factura procesada.',
                'resumen' => ComparadorCompra::resumen($filas),
                'novedades' => $novedades,
                'referencia' => $referencia,
            ]);
        });
    }

    /** @return list<array<string, mixed>> */
    private function comparar(Factura $factura, ?OrdenCompra $orden): array
    {
        $aRenglones = fn ($detalles, string $cantidad, string $precio) => $detalles
            ->mapWithKeys(fn ($d) => [$d->id_producto => [
                'nombre' => $d->nombre_producto,
                'cantidad' => (float) $d->{$cantidad},
                'precio' => (float) $d->{$precio},
            ]])->all();

        return ComparadorCompra::comparar(
            $orden ? $aRenglones($orden->detalles, 'cantidad_pedida', 'precio_cotizado') : null,
            $aRenglones($factura->detalles, 'cantidad_facturada', 'precio_compra'),
        );
    }
}
