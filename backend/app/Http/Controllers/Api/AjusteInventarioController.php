<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\StockInsuficienteException;
use App\Http\Controllers\Controller;
use App\Models\AjusteInventario;
use App\Models\Producto;
use App\Services\Inventario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Ajustes manuales de inventario con auditoría.
 *
 * 1. Quien tiene inventario.ajustes:crear solicita el ajuste (producto, cantidad, motivo, observación).
 *    Todavía no cambia nada en las existencias.
 * 2. Quien tiene inventario.ajustes:aprobar lo aprueba (se aplica y genera el movimiento "AJ-<id>")
 *    o lo rechaza con un comentario. Nadie resuelve su propia solicitud, salvo un administrador.
 * 3. Mientras esté pendiente, quien lo pidió puede anularlo.
 *
 * Nada se borra: la solicitud conserva quién pidió, quién resolvió, cuándo, el stock antes y después
 * y el movimiento que produjo.
 */
class AjusteInventarioController extends Controller
{
    public function motivos(): JsonResponse
    {
        return response()->json(collect(Inventario::MOTIVOS_AJUSTE)
            ->map(fn ($nombre, $codigo) => ['codigo' => $codigo, 'nombre' => $nombre])
            ->values());
    }

    public function index(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'id_almacen' => 'nullable|integer',
            'estado' => 'nullable|in:pendiente,aprobado,rechazado,anulado',
            'fecha_desde' => 'nullable|date',
            'fecha_hasta' => 'nullable|date',
            'producto' => 'nullable|string|max:100',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        $query = AjusteInventario::with([
            'producto:id_producto,cod_producto,nombre_producto,tam_producto',
            'almacen:id_almacen,nombre',
            'solicitante:id_usuario,nombre',
            'resolvio:id_usuario,nombre',
        ])->select('ajustes_inventario.*')
            // Existencias de hoy, para que quien aprueba vea cómo quedaría el producto
            ->selectSub(fn ($q) => $q->from('inventario_almacen as ia')
                ->whereColumn('ia.id_almacen', 'ajustes_inventario.id_almacen')
                ->whereColumn('ia.id_producto', 'ajustes_inventario.id_producto')
                ->select('ia.stock_actual'), 'stock_actual');

        if ($request->filled('id_almacen')) {
            $query->where('id_almacen', $request->id_almacen);
        }
        if ($request->filled('estado')) {
            $query->where('estado', $request->estado);
        }
        if ($request->filled('fecha_desde')) {
            $query->where('created_at', '>=', $request->date('fecha_desde')->startOfDay());
        }
        if ($request->filled('fecha_hasta')) {
            $query->where('created_at', '<=', $request->date('fecha_hasta')->endOfDay());
        }
        if ($request->filled('producto')) {
            $texto = '%'.addcslashes($request->producto, '%_\\').'%';
            $query->whereHas('producto', fn ($q) => $q
                ->where('cod_producto', 'ilike', $texto)
                ->orWhere('nombre_producto', 'ilike', $texto));
        }

        $this->limitarAlmacenes($query, $request);

        $porPagina = max(1, min(100, (int) $request->get('per_page', 20)));

        return response()->json($query->orderByDesc('created_at')->orderByDesc('id_ajuste')->paginate($porPagina));
    }

    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'id_almacen' => 'required|integer|exists:almacenes,id_almacen',
            'id_producto' => 'required|integer|exists:productos,id_producto',
            'tipo' => 'required|in:positivo,negativo',
            'cantidad' => 'required|numeric|min:0.01|max:9999999',
            'motivo' => ['required', Rule::in(array_keys(Inventario::MOTIVOS_AJUSTE))],
            'observacion' => 'required|string|min:5|max:300',
        ], [
            'observacion.required' => 'Explica brevemente por qué se hace el ajuste.',
            'observacion.min' => 'La observación debe tener al menos 5 caracteres.',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        $idAlmacen = (int) $request->id_almacen;
        $this->autorizarAlmacen($request, $idAlmacen);

        if (! Producto::where('id_producto', $request->id_producto)->where('estado', true)->exists()) {
            return response()->json(['message' => 'El producto está inactivo; no se le pueden hacer ajustes.'], 422);
        }

        $stockActual = (float) (DB::table('inventario_almacen')
            ->where('id_almacen', $idAlmacen)
            ->where('id_producto', $request->id_producto)
            ->value('stock_actual') ?? 0);

        $cantidad = round((float) $request->cantidad, 2);

        // Aviso temprano; al aprobar se vuelve a comprobar con el stock bloqueado
        if ($request->tipo === 'negativo' && $cantidad > $stockActual) {
            return response()->json([
                'message' => "No se puede descontar {$cantidad}: en este almacén hay {$stockActual}.",
            ], 422);
        }

        $ajuste = AjusteInventario::create([
            'id_almacen' => $idAlmacen,
            'id_producto' => $request->id_producto,
            'tipo' => $request->tipo,
            'cantidad' => $cantidad,
            'motivo' => $request->motivo,
            'observacion' => trim($request->observacion),
            'estado' => 'pendiente',
            'stock_al_solicitar' => $stockActual,
            'id_usuario_solicita' => $request->user()->id_usuario,
        ]);

        return response()->json($ajuste, 201);
    }

    public function aprobar(Request $request, int $id): JsonResponse
    {
        $request->validate(['comentario' => 'nullable|string|max:300']);

        return $this->resolver($request, $id, function (AjusteInventario $ajuste) use ($request) {
            $delta = $ajuste->tipo === 'positivo' ? (float) $ajuste->cantidad : -(float) $ajuste->cantidad;

            $movimiento = Inventario::mover(
                $ajuste->id_almacen,
                $ajuste->id_producto,
                $delta,
                Inventario::tipoAjuste($delta),
                $request->user()->id_usuario,
                'AJ-'.$ajuste->id_ajuste,
                (Inventario::MOTIVOS_AJUSTE[$ajuste->motivo] ?? $ajuste->motivo).': '.$ajuste->observacion,
            );

            $ajuste->fill([
                'estado' => 'aprobado',
                'stock_anterior' => $movimiento->stock_anterior,
                'stock_nuevo' => $movimiento->stock_nuevo,
                'id_movimiento' => $movimiento->id_movimiento,
            ]);
        });
    }

    public function rechazar(Request $request, int $id): JsonResponse
    {
        $request->validate(
            ['comentario' => 'required|string|min:3|max:300'],
            ['comentario.required' => 'Indica por qué se rechaza el ajuste.'],
        );

        return $this->resolver($request, $id, fn (AjusteInventario $ajuste) => $ajuste->estado = 'rechazado');
    }

    // Quien pidió el ajuste lo retira mientras siga pendiente
    public function anular(Request $request, int $id): JsonResponse
    {
        return DB::transaction(function () use ($request, $id) {
            $ajuste = AjusteInventario::lockForUpdate()->find($id);
            abort_if(! $ajuste, 404, 'Ajuste no encontrado.');
            $this->autorizarAlmacen($request, $ajuste->id_almacen);

            $usuario = $request->user();
            if ((int) $ajuste->id_usuario_solicita !== (int) $usuario->id_usuario && ! $usuario->esAdmin()) {
                return response()->json(['message' => 'Solo quien solicitó el ajuste puede anularlo.'], 403);
            }

            if ($ajuste->estado !== 'pendiente') {
                return response()->json(['message' => 'El ajuste ya fue resuelto; no se puede anular.'], 422);
            }

            $ajuste->update([
                'estado' => 'anulado',
                'id_usuario_resuelve' => $usuario->id_usuario,
                'fecha_resolucion' => now(),
            ]);

            return response()->json($ajuste);
        });
    }

    /** Bloquea la solicitud, comprueba que siga pendiente y que no la resuelva quien la pidió. */
    private function resolver(Request $request, int $id, callable $accion): JsonResponse
    {
        try {
            return DB::transaction(function () use ($request, $id, $accion) {
                $ajuste = AjusteInventario::lockForUpdate()->find($id);
                abort_if(! $ajuste, 404, 'Ajuste no encontrado.');
                $this->autorizarAlmacen($request, $ajuste->id_almacen);

                $usuario = $request->user();

                if ($ajuste->estado !== 'pendiente') {
                    return response()->json(['message' => 'Este ajuste ya fue resuelto por otra persona.'], 422);
                }

                if ((int) $ajuste->id_usuario_solicita === (int) $usuario->id_usuario && ! $usuario->esAdmin()) {
                    return response()->json(['message' => 'No puedes aprobar ni rechazar un ajuste que tú mismo solicitaste.'], 403);
                }

                $accion($ajuste);

                $ajuste->fill([
                    'id_usuario_resuelve' => $usuario->id_usuario,
                    'fecha_resolucion' => now(),
                    'comentario_resolucion' => $request->filled('comentario') ? trim($request->comentario) : null,
                ])->save();

                return response()->json($ajuste->fresh(['producto:id_producto,cod_producto,nombre_producto', 'resolvio:id_usuario,nombre']));
            });
        } catch (StockInsuficienteException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
