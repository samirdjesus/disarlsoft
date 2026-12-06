<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Novedad;
use App\Services\Inventario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Novedades de compra: diferencias entre la factura y la orden que no entraron al inventario.
 *
 * - Sobrante (facturado de más): "ingresar" lo acepta y lo suma a las existencias;
 *   "descartar" lo deja por fuera (por ejemplo, se devuelve al proveedor).
 * - Faltante (pedido y no llegó): "ingresar" registra que llegó después y lo suma;
 *   "descartar" cierra el reclamo (el proveedor no lo enviará).
 *
 * En ningún caso se restan existencias: lo que no llegó nunca entró. El movimiento lleva la
 * referencia NOV-<id>. Cada resolución exige una nota y guarda quién y cuándo.
 */
class NovedadController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'estado' => 'nullable|in:pendiente,ingresada,descartada',
            'tipo' => 'nullable|in:sobrante,faltante',
            'id_almacen' => 'nullable|integer',
            'id_proveedor' => 'nullable|integer',
            'id_factura' => 'nullable|integer',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        $query = Novedad::with([
            'factura:id_factura,numero_factura,id_almacen,id_proveedor,fecha_factura',
            'factura.proveedor:id_proveedor,nombre_proveedor',
            'factura.almacen:id_almacen,nombre',
            'orden:id_orden,numero_orden',
            'producto:id_producto,cod_producto,nombre_producto,tam_producto',
            'usuarioGenera:id_usuario,nombre',
            'usuarioResuelve:id_usuario,nombre',
        ]);

        if ($request->filled('tipo')) {
            $query->where('tipo', $request->tipo);
        }
        if ($request->filled('estado')) {
            $query->where('estado', $request->estado);
        }
        if ($request->filled('id_factura')) {
            $query->where('id_factura', $request->id_factura);
        }

        // El almacén y el proveedor de una novedad son los de su factura
        $query->whereHas('factura', function ($q) use ($request) {
            if ($request->filled('id_almacen')) {
                $q->where('id_almacen', $request->id_almacen);
            }
            if ($request->filled('id_proveedor')) {
                $q->where('id_proveedor', $request->id_proveedor);
            }
            $this->limitarAlmacenes($q, $request);
        });

        $porPagina = max(1, min(100, (int) $request->get('per_page', 20)));

        return response()->json($query->orderByDesc('id_novedad')->paginate($porPagina));
    }

    // POST /novedades/{id}/resolver
    public function resolver(Request $request, int $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'accion' => 'required|in:ingresar,descartar',
            'nota' => 'required|string|min:5|max:300',
        ], [
            'nota.required' => 'Explica cómo se resolvió la novedad.',
            'nota.min' => 'La nota debe tener al menos 5 caracteres.',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        return DB::transaction(function () use ($request, $id) {
            $novedad = Novedad::with('factura:id_factura,numero_factura,id_almacen')->lockForUpdate()->find($id);
            abort_if(! $novedad, 404, 'Novedad no encontrada.');
            $this->autorizarAlmacen($request, $novedad->factura->id_almacen);

            if ($novedad->estado !== 'pendiente') {
                return response()->json(['message' => 'Esta novedad ya fue resuelta por otra persona.'], 422);
            }

            $idUsuario = $request->user()->id_usuario;
            $nota = trim($request->nota);
            $idMovimiento = null;

            if ($request->accion === 'ingresar') {
                $idMovimiento = Inventario::mover(
                    $novedad->factura->id_almacen,
                    $novedad->id_producto,
                    (float) $novedad->cantidad,
                    'entrada',
                    $idUsuario,
                    'NOV-'.$novedad->id_novedad,
                    ($novedad->tipo === 'sobrante' ? 'Sobrante aceptado' : 'Faltante recibido')
                        ." (factura {$novedad->factura->numero_factura}): {$nota}",
                )->id_movimiento;
            }

            $novedad->update([
                'estado' => $request->accion === 'ingresar' ? 'ingresada' : 'descartada',
                'id_usuario_resuelve' => $idUsuario,
                'fecha_resolucion' => now(),
                'nota' => $nota,
                'id_movimiento' => $idMovimiento,
            ]);

            return response()->json($novedad->fresh(['producto:id_producto,cod_producto,nombre_producto', 'usuarioResuelve:id_usuario,nombre']));
        });
    }
}
