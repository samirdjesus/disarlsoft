<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Almacen;
use App\Models\OrdenCompra;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Services\ComparadorCompra;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

/**
 * Órdenes de compra.
 *
 * - Se crean para un proveedor y un almacén, solo con productos activos de ese proveedor.
 * - Los totales los calcula el servidor (precio cotizado × cantidad).
 * - Mientras estén abiertas y sin factura, se pueden editar o anular (con motivo).
 * - Se cierran al procesar su factura (RecepcionCompraController). Nada se borra.
 */
class OrdenCompraController extends Controller
{
    /** Clave del bloqueo de PostgreSQL que serializa el consecutivo de las órdenes. */
    private const LLAVE_CONSECUTIVO = 41001;

    public function index(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'id_almacen' => 'nullable|integer',
            'id_proveedor' => 'nullable|integer',
            'estado' => 'nullable|in:abierta,cerrada,anulada',
            'buscar' => 'nullable|string|max:60',
            'fecha_desde' => 'nullable|date',
            'fecha_hasta' => 'nullable|date',
            'sin_factura' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        $query = OrdenCompra::with([
            'proveedor:id_proveedor,nombre_proveedor,nit',
            'almacen:id_almacen,nombre',
            'usuario:id_usuario,nombre',
            'facturaVigente:id_factura,id_orden,numero_factura,estado',
        ])->withCount('detalles');

        if ($request->filled('id_almacen')) {
            $query->where('id_almacen', $request->id_almacen);
        }
        if ($request->filled('id_proveedor')) {
            $query->where('id_proveedor', $request->id_proveedor);
        }
        if ($request->filled('estado')) {
            $query->where('estado', $request->estado);
        }
        if ($request->filled('fecha_desde')) {
            $query->where('fecha_orden', '>=', $request->fecha_desde);
        }
        if ($request->filled('fecha_hasta')) {
            $query->where('fecha_orden', '<=', $request->fecha_hasta);
        }
        if ($request->boolean('sin_factura')) {
            $query->whereDoesntHave('facturaVigente');
        }
        if ($request->filled('buscar')) {
            $query->where('numero_orden', 'ilike', '%'.addcslashes($request->buscar, '%_\\').'%');
        }

        $this->limitarAlmacenes($query, $request);

        $porPagina = max(1, min(100, (int) $request->get('per_page', 20)));

        return response()->json($query->orderByDesc('id_orden')->paginate($porPagina));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $orden = $this->cargarDetalle($id);
        $this->autorizarAlmacen($request, $orden->id_almacen);

        return response()->json($orden);
    }

    public function store(Request $request): JsonResponse
    {
        $datos = $this->validar($request, nueva: true);
        if ($datos instanceof JsonResponse) {
            return $datos;
        }

        $idAlmacen = (int) $datos['id_almacen'];
        $this->autorizarAlmacen($request, $idAlmacen);

        $proveedor = Proveedor::find($datos['id_proveedor']);
        if (! $proveedor->activo) {
            return response()->json(['message' => 'El proveedor está inactivo; no se le pueden hacer órdenes.'], 422);
        }

        $lineas = $this->armarLineas($datos['detalles'], (int) $proveedor->id_proveedor);
        if ($lineas instanceof JsonResponse) {
            return $lineas;
        }

        $orden = DB::transaction(function () use ($request, $datos, $idAlmacen, $lineas) {
            $orden = OrdenCompra::create([
                'numero_orden' => $this->siguienteNumero($idAlmacen),
                'id_almacen' => $idAlmacen,
                'id_proveedor' => $datos['id_proveedor'],
                'id_usuario' => $request->user()->id_usuario, // del token, nunca del cuerpo
                'fecha_orden' => now()->toDateString(),
                'estado' => 'abierta',
                'observaciones' => $datos['observaciones'] ?? null,
                ...$this->totales($lineas),
            ]);

            $orden->detalles()->createMany($lineas);

            return $orden;
        });

        return response()->json($this->cargarDetalle($orden->id_orden), 201);
    }

    /** Reemplaza los productos y las observaciones de una orden abierta sin factura. */
    public function update(Request $request, int $id): JsonResponse
    {
        $datos = $this->validar($request, nueva: false);
        if ($datos instanceof JsonResponse) {
            return $datos;
        }

        return DB::transaction(function () use ($request, $id, $datos) {
            $orden = OrdenCompra::lockForUpdate()->find($id);
            abort_if(! $orden, 404, 'Orden no encontrada.');
            $this->autorizarAlmacen($request, $orden->id_almacen);

            if ($error = $this->errorSiNoEditable($orden)) {
                return $error;
            }

            $lineas = $this->armarLineas($datos['detalles'], (int) $orden->id_proveedor);
            if ($lineas instanceof JsonResponse) {
                return $lineas;
            }

            $orden->detalles()->delete();
            $orden->detalles()->createMany($lineas);
            $orden->update(['observaciones' => $datos['observaciones'] ?? null, ...$this->totales($lineas)]);

            return response()->json($this->cargarDetalle($orden->id_orden));
        });
    }

    public function anular(Request $request, int $id): JsonResponse
    {
        $request->validate(
            ['motivo' => 'required|string|min:5|max:300'],
            ['motivo.required' => 'Indica por qué se anula la orden.', 'motivo.min' => 'El motivo debe tener al menos 5 caracteres.'],
        );

        return DB::transaction(function () use ($request, $id) {
            $orden = OrdenCompra::lockForUpdate()->find($id);
            abort_if(! $orden, 404, 'Orden no encontrada.');
            $this->autorizarAlmacen($request, $orden->id_almacen);

            if ($error = $this->errorSiNoEditable($orden)) {
                return $error;
            }

            $orden->update([
                'estado' => 'anulada',
                'id_usuario_anula' => $request->user()->id_usuario,
                'motivo_anulacion' => trim($request->motivo),
                'fecha_anulacion' => now(),
            ]);

            return response()->json($this->cargarDetalle($orden->id_orden));
        });
    }

    public function pdf(Request $request, int $id): Response
    {
        $orden = $this->cargarDetalle($id);
        $this->autorizarAlmacen($request, $orden->id_almacen);

        $orden->load('proveedor');

        return Pdf::loadView('pdf.orden_compra', ['orden' => $orden])
            ->setPaper('letter')
            ->stream("{$orden->numero_orden}.pdf");
    }

    // ── Apoyo ────────────────────────────────────────────────────────

    private function cargarDetalle(int $id): OrdenCompra
    {
        $orden = OrdenCompra::with([
            'detalles' => fn ($q) => $q->orderBy('id_detalle'),
            'detalles.producto:id_producto,cod_producto,tam_producto',
            'proveedor:id_proveedor,nombre_proveedor,nit,telefono,celular,correo,direccion,ciudad,contacto_nombre',
            'almacen:id_almacen,nombre',
            'usuario:id_usuario,nombre',
            'anulo:id_usuario,nombre',
            'facturaVigente:id_factura,id_orden,numero_factura,estado',
        ])->find($id);

        abort_if(! $orden, 404, 'Orden no encontrada.');

        return $orden;
    }

    private function errorSiNoEditable(OrdenCompra $orden): ?JsonResponse
    {
        if ($orden->estado !== 'abierta') {
            return response()->json(['message' => "La orden está {$orden->estado}; ya no se puede cambiar."], 422);
        }

        $factura = $orden->facturaVigente()->first();
        if ($factura) {
            return response()->json([
                'message' => "La orden ya tiene la factura {$factura->numero_factura}. Para cambiarla, primero anula esa factura.",
            ], 422);
        }

        return null;
    }

    /** @return array<string, mixed>|JsonResponse */
    private function validar(Request $request, bool $nueva): array|JsonResponse
    {
        $reglas = [
            'observaciones' => 'nullable|string|max:300',
            'detalles' => 'required|array|min:1|max:500',
            'detalles.*.id_producto' => 'required|integer|distinct',
            'detalles.*.precio_cotizado' => 'required|numeric|min:0|max:999999999',
            'detalles.*.cantidad_pedida' => 'required|numeric|min:0.01|max:9999999',
        ];

        if ($nueva) {
            $reglas['id_almacen'] = 'required|integer|exists:almacenes,id_almacen';
            $reglas['id_proveedor'] = 'required|integer|exists:proveedores,id_proveedor';
        }

        $validator = Validator::make($request->all(), $reglas, [
            'detalles.required' => 'Agrega al menos un producto a la orden.',
            'detalles.*.id_producto.distinct' => 'Un producto aparece dos veces; deja un solo renglón con la cantidad total.',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        return $validator->validated();
    }

    /**
     * Comprueba que todos los productos estén activos y sean del proveedor, y arma los renglones
     * con el nombre del producto congelado y el total calculado aquí.
     *
     * @return list<array<string, mixed>>|JsonResponse
     */
    private function armarLineas(array $detalles, int $idProveedor): array|JsonResponse
    {
        $productos = Producto::whereIn('id_producto', array_column($detalles, 'id_producto'))
            ->get(['id_producto', 'nombre_producto', 'id_proveedor', 'estado'])
            ->keyBy('id_producto');

        $lineas = [];
        foreach ($detalles as $d) {
            $producto = $productos->get((int) $d['id_producto']);

            if (! $producto || ! $producto->estado) {
                return response()->json(['message' => 'Uno de los productos no existe o está inactivo.'], 422);
            }
            if ((int) $producto->id_proveedor !== $idProveedor) {
                return response()->json(['message' => "«{$producto->nombre_producto}» no es de este proveedor."], 422);
            }

            $precio = round((float) $d['precio_cotizado'], 2);
            $cantidad = round((float) $d['cantidad_pedida'], 2);
            $total = ComparadorCompra::totalLinea($precio, $cantidad);

            $lineas[] = [
                'id_producto' => $producto->id_producto,
                'nombre_producto' => $producto->nombre_producto,
                'precio_cotizado' => $precio,
                'cantidad_pedida' => $cantidad,
                'subtotal_linea' => $total,
                'total_linea' => $total,
            ];
        }

        return $lineas;
    }

    /** @return array{subtotal: float, total: float} */
    private function totales(array $lineas): array
    {
        $total = round(array_sum(array_column($lineas, 'total_linea')), 2);

        return ['subtotal' => $total, 'total' => $total];
    }

    /**
     * OC-{ALMACÉN}-{AAAAMMDD}-{consecutivo del día}. El bloqueo de PostgreSQL (liberado al terminar la
     * transacción) evita que dos personas obtengan el mismo número, incluso cuando aún no hay ninguna
     * orden ese día y no habría fila que bloquear.
     */
    private function siguienteNumero(int $idAlmacen): string
    {
        DB::statement('SELECT pg_advisory_xact_lock(?)', [self::LLAVE_CONSECUTIVO]);

        $prefijo = 'OC-'.ComparadorCompra::codigoAlmacen(Almacen::findOrFail($idAlmacen)->nombre)
            .'-'.now()->format('Ymd').'-';

        $ultimo = OrdenCompra::where('numero_orden', 'like', addcslashes($prefijo, '%_\\').'%')
            ->orderByRaw('length(numero_orden) desc, numero_orden desc')
            ->value('numero_orden');

        return $prefijo.str_pad((string) ComparadorCompra::siguienteConsecutivo($ultimo), 4, '0', STR_PAD_LEFT);
    }
}
