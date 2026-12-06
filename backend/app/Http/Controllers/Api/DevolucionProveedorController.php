<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\StockInsuficienteException;
use App\Http\Controllers\Controller;
use App\Models\DevolucionProveedor;
use App\Models\MotivoDevolucion;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Services\CalculadoraPrecio;
use App\Services\Inventario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Devolución de mercancía a un proveedor (devoluciones.proveedor:crear), quien opera en el almacén.
 * Un documento con varios productos del proveedor, cada uno con su motivo. Las existencias salen en
 * el momento (movimiento "salida", referencia DEVPROV-<id>) y nunca quedan negativas. Se guarda el
 * costo de referencia de cada producto para los informes.
 */
class DevolucionProveedorController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'id_proveedor' => 'nullable|integer',
            'id_almacen' => 'nullable|integer',
            'id_motivo' => 'nullable|integer',
            'fecha_desde' => 'nullable|date',
            'fecha_hasta' => 'nullable|date',
            'producto' => 'nullable|string|max:100',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        $query = DevolucionProveedor::with([
            'proveedor:id_proveedor,nombre_proveedor',
            'almacen:id_almacen,nombre',
            'usuario:id_usuario,nombre',
        ])->withCount('detalles')->withSum('detalles as unidades', 'cantidad');

        if ($request->filled('id_proveedor')) {
            $query->where('id_proveedor', $request->id_proveedor);
        }
        if ($request->filled('id_almacen')) {
            $query->where('id_almacen', $request->id_almacen);
        }
        if ($request->filled('fecha_desde')) {
            $query->where('fecha_devolucion', '>=', $request->fecha_desde);
        }
        if ($request->filled('fecha_hasta')) {
            $query->where('fecha_devolucion', '<=', $request->fecha_hasta);
        }
        if ($request->filled('id_motivo')) {
            $query->whereHas('detalles', fn ($q) => $q->where('id_motivo', $request->id_motivo));
        }
        if ($request->filled('producto')) {
            $texto = '%'.addcslashes($request->producto, '%_\\').'%';
            $query->whereHas('detalles', fn ($q) => $q->where('nombre_producto', 'ilike', $texto));
        }

        $this->limitarAlmacenes($query, $request);

        $porPagina = max(1, min(100, (int) $request->get('per_page', 20)));

        return response()->json($query->orderByDesc('id_devolucion')->paginate($porPagina));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $devolucion = $this->cargarDetalle($id);
        $this->autorizarAlmacen($request, $devolucion->id_almacen);

        return response()->json($devolucion);
    }

    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'id_proveedor' => 'required|integer|exists:proveedores,id_proveedor',
            'id_almacen' => 'required|integer|exists:almacenes,id_almacen',
            'observaciones' => 'nullable|string|max:300',
            'detalles' => 'required|array|min:1|max:500',
            'detalles.*.id_producto' => 'required|integer|distinct',
            'detalles.*.cantidad' => 'required|numeric|min:0.01|max:9999999',
            'detalles.*.id_motivo' => 'required|integer',
        ], [
            'detalles.required' => 'Agrega al menos un producto.',
            'detalles.*.id_producto.distinct' => 'Un producto aparece dos veces; deja un solo renglón con la cantidad total.',
            'detalles.*.id_motivo.required' => 'Elige el motivo de cada producto.',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        $idAlmacen = (int) $request->id_almacen;
        $idProveedor = (int) $request->id_proveedor;
        $this->autorizarAlmacen($request, $idAlmacen);

        $productos = Producto::whereIn('id_producto', array_column($request->detalles, 'id_producto'))->get()->keyBy('id_producto');
        $motivos = MotivoDevolucion::where('activo', true)->pluck('nombre', 'id_motivo');

        foreach ($request->detalles as $d) {
            $p = $productos->get((int) $d['id_producto']);
            if (! $p) {
                return response()->json(['message' => 'Uno de los productos no existe.'], 422);
            }
            if ((int) $p->id_proveedor !== $idProveedor) {
                return response()->json(['message' => "«{$p->nombre_producto}» no es de este proveedor."], 422);
            }
            if (! isset($motivos[(int) $d['id_motivo']])) {
                return response()->json(['message' => "El motivo de «{$p->nombre_producto}» no existe o está inactivo."], 422);
            }
        }

        $idUsuario = $request->user()->id_usuario;
        $proveedor = Proveedor::find($idProveedor);
        $detalles = collect($request->detalles)->sortBy('id_producto')->values(); // orden fijo de bloqueo

        try {
            $devolucion = DB::transaction(function () use ($request, $idAlmacen, $idProveedor, $idUsuario, $proveedor, $productos, $motivos, $detalles) {
                $devolucion = DevolucionProveedor::create([
                    'id_proveedor' => $idProveedor,
                    'id_almacen' => $idAlmacen,
                    'id_usuario' => $idUsuario,
                    'fecha_devolucion' => now()->toDateString(),
                    'observaciones' => $request->filled('observaciones') ? trim($request->observaciones) : null,
                ]);

                $total = 0.0;
                foreach ($detalles as $d) {
                    $p = $productos->get((int) $d['id_producto']);
                    $cantidad = round((float) $d['cantidad'], 2);
                    $costo = round(CalculadoraPrecio::costoNeto($p->toArray()), 2);
                    $linea = round($costo * $cantidad, 2);
                    $total += $linea;

                    try {
                        Inventario::mover($idAlmacen, $p->id_producto, -$cantidad, 'salida', $idUsuario,
                            'DEVPROV-'.$devolucion->id_devolucion,
                            "Devolución a {$proveedor->nombre_proveedor}: {$motivos[(int) $d['id_motivo']]}");
                    } catch (StockInsuficienteException $e) {
                        throw new StockInsuficienteException("«{$p->nombre_producto}»: ".lcfirst($e->getMessage()));
                    }

                    $devolucion->detalles()->create([
                        'id_producto' => $p->id_producto,
                        'nombre_producto' => $p->nombre_producto,
                        'id_motivo' => (int) $d['id_motivo'],
                        'cantidad' => $cantidad,
                        'costo_unitario' => $costo,
                        'total' => $linea,
                    ]);
                }

                $devolucion->update(['total' => round($total, 2)]);

                return $devolucion;
            });
        } catch (StockInsuficienteException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($this->cargarDetalle($devolucion->id_devolucion), 201);
    }

    private function cargarDetalle(int $id): DevolucionProveedor
    {
        $devolucion = DevolucionProveedor::with([
            'detalles' => fn ($q) => $q->orderBy('id_detalle'),
            'detalles.producto:id_producto,cod_producto,tam_producto',
            'detalles.motivo:id_motivo,nombre',
            'proveedor:id_proveedor,nombre_proveedor,nit',
            'almacen:id_almacen,nombre',
            'usuario:id_usuario,nombre',
        ])->find($id);

        abort_if(! $devolucion, 404, 'Devolución no encontrada.');

        return $devolucion;
    }
}
