<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DetalleTomaInventario;
use App\Models\Producto;
use App\Models\TomaInventario;
use App\Services\Inventario;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Tomas físicas de inventario.
 *
 * - Abrir: toma una foto de los productos con registro en el almacén. Solo una toma abierta por almacén.
 * - Contar: con el escáner cada lectura suma (modo "sumar"); a mano se escribe la cantidad total.
 *   Un producto que no estaba en la foto se agrega al contarlo. Al contar se guarda lo que el
 *   sistema tenía en ese momento (stock_sistema), y la diferencia se mide contra eso.
 * - Cerrar: aplica cada diferencia sobre el stock del momento del cierre (ver
 *   Inventario::stockAlCerrarToma), así no se pierden las ventas hechas con la toma abierta.
 * - Anular: descarta la toma sin tocar existencias.
 */
class TomaInventarioController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'id_almacen' => 'nullable|integer',
            'estado' => 'nullable|in:abierta,cerrada,anulada',
        ]);

        $query = TomaInventario::with(['almacen:id_almacen,nombre', 'usuarioApertura:id_usuario,nombre', 'usuarioCierre:id_usuario,nombre', 'linea:id_linea,nombre_linea', 'marca:id_marcas,nombre_marca', 'proveedor:id_proveedor,nombre_proveedor'])
            ->withCount([
                'detalles as total_productos',
                'detalles as contados' => fn ($q) => $q->whereNotNull('stock_contado'),
            ]);

        if ($request->filled('id_almacen')) {
            $query->where('id_almacen', $request->id_almacen);
        }
        if ($request->filled('estado')) {
            $query->where('estado', $request->estado);
        }

        $this->limitarAlmacenes($query, $request);

        return response()->json($query->orderByDesc('fecha_apertura')->orderByDesc('id_toma')->paginate(20));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $toma = $this->tomaAutorizada($request, $id);
        $toma->load(['almacen:id_almacen,nombre', 'usuarioApertura:id_usuario,nombre', 'usuarioCierre:id_usuario,nombre', 'usuarioAnula:id_usuario,nombre', 'linea:id_linea,nombre_linea', 'marca:id_marcas,nombre_marca', 'proveedor:id_proveedor,nombre_proveedor']);

        return response()->json([...$toma->toArray(), 'resumen' => $this->resumen($id)]);
    }

    // GET inventario/tomas/alcances: líneas, marcas y proveedores para limitar una toma parcial
    public function alcances(): JsonResponse
    {
        return response()->json([
            'lineas' => DB::table('linea')->orderBy('nombre_linea')->get(['id_linea', 'nombre_linea']),
            'marcas' => DB::table('marcas')->orderBy('nombre_marca')->get(['id_marcas', 'nombre_marca']),
            'proveedores' => DB::table('proveedores')->where('activo', true)->orderBy('nombre_proveedor')->get(['id_proveedor', 'nombre_proveedor']),
        ]);
    }

    // POST inventario/tomas  (con id_linea, id_marca y/o id_proveedor es una toma parcial)
    public function abrir(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'id_almacen' => 'required|integer|exists:almacenes,id_almacen',
            'periodo' => 'nullable|string|max:20',
            'observaciones' => 'nullable|string|max:300',
            'id_linea' => 'nullable|integer|exists:linea,id_linea',
            'id_marca' => 'nullable|integer|exists:marcas,id_marcas',
            'id_proveedor' => 'nullable|integer|exists:proveedores,id_proveedor',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        $idAlmacen = (int) $request->id_almacen;
        $this->autorizarAlmacen($request, $idAlmacen);

        try {
            $toma = DB::transaction(function () use ($request, $idAlmacen) {
                // Dos personas abriendo a la vez en el mismo almacén: la segunda espera y ve la primera
                DB::statement('SELECT pg_advisory_xact_lock(?, ?)', [2001, $idAlmacen]);

                if (TomaInventario::where('id_almacen', $idAlmacen)->where('estado', 'abierta')->exists()) {
                    return null;
                }

                $toma = TomaInventario::create([
                    'id_almacen' => $idAlmacen,
                    'periodo' => $request->periodo,
                    'fecha_apertura' => now(),
                    'estado' => 'abierta',
                    'id_usuario_apertura' => $request->user()->id_usuario,
                    'observaciones' => $request->observaciones,
                    'id_linea' => $request->id_linea ?: null,
                    'id_marca' => $request->id_marca ?: null,
                    'id_proveedor' => $request->id_proveedor ?: null,
                ]);

                // Alcance de la toma parcial (vacío: todo el almacén)
                $alcance = '';
                $valores = [$toma->id_toma, $idAlmacen];
                foreach (['id_linea', 'id_marca', 'id_proveedor'] as $campo) {
                    if ($toma->{$campo}) {
                        $alcance .= " AND p.{$campo} = ?";
                        $valores[] = $toma->{$campo};
                    }
                }

                // Foto de existencias en una sola sentencia (puede haber miles de productos)
                DB::insert(
                    'INSERT INTO detalle_toma_inventario (id_toma, id_producto, stock_sistema)
                     SELECT ?, ia.id_producto, ia.stock_actual
                     FROM inventario_almacen ia
                     JOIN productos p ON p.id_producto = ia.id_producto
                     WHERE ia.id_almacen = ? AND (p.estado = true OR ia.stock_actual <> 0)'.$alcance,
                    $valores,
                );

                return $toma;
            });
        } catch (QueryException $e) {
            if ($e->getCode() !== '23505') {
                throw $e;
            } // índice "una toma abierta por almacén"
            $toma = null;
        }

        if (! $toma) {
            return response()->json(['message' => 'Ya hay una toma de inventario abierta en este almacén. Ciérrala o anúlala antes de abrir otra.'], 422);
        }

        return response()->json([...$toma->toArray(), 'resumen' => $this->resumen($toma->id_toma)], 201);
    }

    // GET inventario/tomas/{id}/detalles?estado=pendiente|contado|diferencia&buscar=
    public function detalles(Request $request, int $id): JsonResponse
    {
        $this->tomaAutorizada($request, $id);

        $request->validate([
            'estado' => 'nullable|in:pendiente,contado,diferencia',
            'buscar' => 'nullable|string|max:100',
        ]);

        $query = DetalleTomaInventario::query()
            ->join('productos as p', 'p.id_producto', '=', 'detalle_toma_inventario.id_producto')
            ->leftJoin('usuario as u', 'u.id_usuario', '=', 'detalle_toma_inventario.id_usuario_conteo')
            ->where('detalle_toma_inventario.id_toma', $id)
            ->select([
                'detalle_toma_inventario.*',
                'p.cod_producto', 'p.nombre_producto', 'p.tam_producto',
                'u.nombre as contado_por',
            ]);

        match ($request->input('estado')) {
            'pendiente' => $query->whereNull('stock_contado'),
            'contado' => $query->whereNotNull('stock_contado'),
            'diferencia' => $query->whereNotNull('diferencia')->where('diferencia', '<>', 0),
            default => null,
        };

        if ($request->filled('buscar')) {
            $texto = '%'.addcslashes($request->buscar, '%_\\').'%';
            $query->where(fn ($q) => $q->where('p.nombre_producto', 'ilike', $texto)->orWhere('p.cod_producto', 'ilike', $texto));
        }

        $porPagina = max(1, min(100, (int) $request->get('per_page', 50)));

        return response()->json($query->orderBy('p.nombre_producto')->orderBy('detalle_toma_inventario.id_detalle')->paginate($porPagina));
    }

    // GET inventario/tomas/{id}/detalles/buscar/{cod}
    public function buscarDetalle(Request $request, int $id, string $cod): JsonResponse
    {
        $this->tomaAutorizada($request, $id);

        $detalle = DetalleTomaInventario::with('producto:id_producto,cod_producto,nombre_producto,tam_producto')
            ->where('id_toma', $id)
            ->whereHas('producto', fn ($q) => $q->where('cod_producto', $cod))
            ->first();

        if (! $detalle) {
            return response()->json(['message' => 'Este producto no está en la toma (o el código no existe).'], 404);
        }

        return response()->json($detalle);
    }

    // POST inventario/tomas/{id}/conteo  { id_producto | cod_producto, cantidad, sumar?, observaciones? }
    public function registrarConteo(Request $request, int $id): JsonResponse
    {
        // Compatibilidad: antes la cantidad llegaba como stock_contado
        if (! $request->has('cantidad') && $request->has('stock_contado')) {
            $request->merge(['cantidad' => $request->stock_contado]);
        }

        $validator = Validator::make($request->all(), [
            'id_producto' => 'required_without:cod_producto|nullable|integer',
            'cod_producto' => 'required_without:id_producto|nullable|string|max:50',
            'cantidad' => 'required|numeric|min:0|max:9999999',
            'sumar' => 'nullable|boolean',
            'observaciones' => 'nullable|string|max:200',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        $sumar = $request->boolean('sumar');
        if ($sumar && (float) $request->cantidad <= 0) {
            return response()->json(['message' => 'La cantidad a sumar debe ser mayor que cero.'], 422);
        }

        $producto = $request->filled('id_producto')
            ? Producto::find($request->id_producto, ['id_producto', 'cod_producto', 'nombre_producto', 'tam_producto', 'estado', 'id_linea', 'id_marca', 'id_proveedor'])
            : Producto::where('cod_producto', $request->cod_producto)->first(['id_producto', 'cod_producto', 'nombre_producto', 'tam_producto', 'estado', 'id_linea', 'id_marca', 'id_proveedor']);

        if (! $producto) {
            return response()->json(['message' => 'No hay ningún producto con ese código.'], 404);
        }

        return DB::transaction(function () use ($request, $id, $producto, $sumar) {
            // Bloqueo compartido: varios pueden contar a la vez, pero nadie cierra mientras tanto
            $toma = TomaInventario::sharedLock()->find($id);
            abort_if(! $toma, 404, 'Toma no encontrada.');
            $this->autorizarAlmacen($request, $toma->id_almacen);

            if ($toma->estado !== 'abierta') {
                return response()->json(['message' => 'La toma ya no está abierta; no se pueden registrar conteos.'], 422);
            }

            $existe = DetalleTomaInventario::where('id_toma', $id)->where('id_producto', $producto->id_producto)->exists();
            if (! $existe && ! $producto->estado) {
                return response()->json(['message' => 'El producto está inactivo y no hace parte de la toma.'], 422);
            }
            // En una toma parcial no se agregan productos de otra línea, marca o proveedor:
            // el cierre ajustaría algo que nadie pidió contar
            if (! $existe && ! $toma->incluye($producto)) {
                return response()->json(['message' => "«{$producto->nombre_producto}» no pertenece al alcance de esta toma parcial."], 422);
            }

            $stockAhora = (float) (DB::table('inventario_almacen')
                ->where('id_almacen', $toma->id_almacen)
                ->where('id_producto', $producto->id_producto)
                ->value('stock_actual') ?? 0);

            if (! $existe) {
                // Apareció en la bodega un producto que no estaba en la foto: se agrega
                DB::table('detalle_toma_inventario')->insertOrIgnore([
                    'id_toma' => $id, 'id_producto' => $producto->id_producto, 'stock_sistema' => $stockAhora,
                ]);
            }

            $detalle = DetalleTomaInventario::where('id_toma', $id)
                ->where('id_producto', $producto->id_producto)
                ->lockForUpdate()
                ->first();

            $contado = Inventario::conteo(
                $detalle->stock_contado === null ? null : (float) $detalle->stock_contado,
                (float) $request->cantidad,
                $sumar,
            );

            $detalle->update([
                'stock_sistema' => $stockAhora,
                'stock_contado' => $contado,
                'diferencia' => Inventario::sumar($contado, -$stockAhora),
                'id_usuario_conteo' => $request->user()->id_usuario,
                'fecha_conteo' => now(),
                'observaciones' => $request->filled('observaciones') ? $request->observaciones : $detalle->observaciones,
            ]);

            return response()->json([
                ...$detalle->toArray(),
                'cod_producto' => $producto->cod_producto,
                'nombre_producto' => $producto->nombre_producto,
                'tam_producto' => $producto->tam_producto,
                'agregado' => ! $existe,
            ]);
        });
    }

    // GET inventario/tomas/{id}/comparativo: resumen antes de cerrar
    public function comparativo(Request $request, int $id): JsonResponse
    {
        $this->tomaAutorizada($request, $id);

        return response()->json($this->resumen($id));
    }

    // POST inventario/tomas/{id}/cerrar
    public function cerrar(Request $request, int $id): JsonResponse
    {
        return DB::transaction(function () use ($request, $id) {
            // Bloqueo exclusivo: espera a los conteos en curso y evita un doble cierre
            $toma = TomaInventario::lockForUpdate()->find($id);
            abort_if(! $toma, 404, 'Toma no encontrada.');
            $this->autorizarAlmacen($request, $toma->id_almacen);

            if ($toma->estado !== 'abierta') {
                return response()->json(['message' => 'La toma ya está cerrada o anulada.'], 422);
            }

            $pendientes = DetalleTomaInventario::where('id_toma', $id)->whereNull('stock_contado')->count();
            if ($pendientes > 0) {
                return response()->json([
                    'message' => "Hay {$pendientes} producto(s) sin contar. Registra el conteo de todos (cero si no hay) antes de cerrar.",
                ], 422);
            }

            $idUsuario = $request->user()->id_usuario;
            $ajustados = 0;

            // En orden de producto, para bloquear siempre en el mismo orden y evitar interbloqueos
            $detalles = DetalleTomaInventario::where('id_toma', $id)
                ->where('diferencia', '<>', 0)
                ->orderBy('id_producto')
                ->get();

            foreach ($detalles as $detalle) {
                $stock = Inventario::bloquear($toma->id_almacen, $detalle->id_producto);
                $actual = (float) $stock->stock_actual;
                $calculo = Inventario::stockAlCerrarToma($actual, (float) $detalle->stock_sistema, (float) $detalle->stock_contado);

                if ($calculo['nuevo'] == $actual) {
                    continue;
                }

                Inventario::registrar(
                    $stock,
                    $actual,
                    $calculo['nuevo'],
                    Inventario::tipoAjuste($calculo['nuevo'] - $actual),
                    $idUsuario,
                    'TOMA-'.$toma->id_toma,
                    'Ajuste por toma física'.($calculo['recortado'] ? ' (quedaba negativo: se dejó en 0)' : ''),
                );
                $ajustados++;
            }

            $toma->update([
                'estado' => 'cerrada',
                'fecha_cierre' => now(),
                'id_usuario_cierre' => $idUsuario,
            ]);

            return response()->json([...$toma->toArray(), 'resumen' => $this->resumen($id), 'productos_ajustados' => $ajustados]);
        });
    }

    // POST inventario/tomas/{id}/anular { motivo }
    public function anular(Request $request, int $id): JsonResponse
    {
        $request->validate(
            ['motivo' => 'required|string|min:5|max:300'],
            ['motivo.required' => 'Indica por qué se anula la toma.'],
        );

        return DB::transaction(function () use ($request, $id) {
            $toma = TomaInventario::lockForUpdate()->find($id);
            abort_if(! $toma, 404, 'Toma no encontrada.');
            $this->autorizarAlmacen($request, $toma->id_almacen);

            if ($toma->estado !== 'abierta') {
                return response()->json(['message' => 'Solo se puede anular una toma abierta.'], 422);
            }

            $toma->update([
                'estado' => 'anulada',
                'fecha_cierre' => now(),
                'id_usuario_anula' => $request->user()->id_usuario,
                'motivo_anulacion' => trim($request->motivo),
            ]);

            return response()->json($toma);
        });
    }

    // ── Apoyo ────────────────────────────────────────────────────────

    private function tomaAutorizada(Request $request, int $id): TomaInventario
    {
        $toma = TomaInventario::find($id);
        abort_if(! $toma, 404, 'Toma no encontrada.');
        $this->autorizarAlmacen($request, $toma->id_almacen);

        return $toma;
    }

    private function resumen(int $idToma): array
    {
        $r = DB::table('detalle_toma_inventario')
            ->where('id_toma', $idToma)
            ->selectRaw('COUNT(*) AS total_productos')
            ->selectRaw('COUNT(stock_contado) AS contados')
            ->selectRaw('COUNT(*) FILTER (WHERE diferencia > 0) AS sobrantes')
            ->selectRaw('COUNT(*) FILTER (WHERE diferencia < 0) AS faltantes')
            ->selectRaw('COALESCE(SUM(diferencia) FILTER (WHERE diferencia > 0), 0) AS unidades_sobrantes')
            ->selectRaw('COALESCE(SUM(-diferencia) FILTER (WHERE diferencia < 0), 0) AS unidades_faltantes')
            ->first();

        return [
            'total_productos' => (int) $r->total_productos,
            'contados' => (int) $r->contados,
            'pendientes' => (int) $r->total_productos - (int) $r->contados,
            'sobrantes' => (int) $r->sobrantes,
            'faltantes' => (int) $r->faltantes,
            'con_diferencia' => (int) $r->sobrantes + (int) $r->faltantes,
            'unidades_sobrantes' => (float) $r->unidades_sobrantes,
            'unidades_faltantes' => (float) $r->unidades_faltantes,
        ];
    }
}
