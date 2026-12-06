<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DetalleFactura;
use App\Models\Factura;
use App\Models\OrdenCompra;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Services\CalculadoraPrecio;
use App\Services\ComparadorCompra;
use App\Services\Inventario;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Facturas de compra (la factura física del proveedor), con o sin orden de compra.
 *
 * 1. Se registra el encabezado (proveedor, almacén, número, fecha y, si la hay, la orden).
 * 2. Se cargan los productos: con el lector (cada lectura suma) o escribiendo la cantidad (reemplaza).
 *    Cada cambio se guarda de inmediato, así un corte de luz no pierde lo digitado.
 * 3. En "Recibir compra" se compara con la orden y se procesa (RecepcionCompraController).
 *
 * Mientras está "registrada" todo se puede corregir o anular; procesada ya no cambia.
 * Los totales los calcula el servidor.
 */
class FacturaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'id_almacen' => 'nullable|integer',
            'id_proveedor' => 'nullable|integer',
            'estado' => 'nullable|in:registrada,comparada,procesada,anulada',
            'tipo_compra' => 'nullable|in:con_orden,directa',
            'buscar' => 'nullable|string|max:60',
            'fecha_desde' => 'nullable|date',
            'fecha_hasta' => 'nullable|date',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        $query = Factura::with([
            'proveedor:id_proveedor,nombre_proveedor,nit',
            'almacen:id_almacen,nombre',
            'orden:id_orden,numero_orden',
            'usuario:id_usuario,nombre',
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
        if ($request->filled('tipo_compra')) {
            $query->where('tipo_compra', $request->tipo_compra);
        }
        if ($request->filled('fecha_desde')) {
            $query->where('fecha_factura', '>=', $request->fecha_desde);
        }
        if ($request->filled('fecha_hasta')) {
            $query->where('fecha_factura', '<=', $request->fecha_hasta);
        }
        if ($request->filled('buscar')) {
            $query->where('numero_factura', 'ilike', '%'.addcslashes($request->buscar, '%_\\').'%');
        }

        $this->limitarAlmacenes($query, $request);

        $porPagina = max(1, min(100, (int) $request->get('per_page', 20)));

        return response()->json($query->orderByDesc('id_factura')->paginate($porPagina));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $factura = $this->cargarDetalle($id);
        $this->autorizarAlmacen($request, $factura->id_almacen);

        return response()->json($factura);
    }

    // POST /facturas: el encabezado. Con id_orden es "con_orden"; sin ella, compra directa.
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'numero_factura' => 'required|string|max:60',
            'id_orden' => 'nullable|integer|exists:ordenes_compra,id_orden',
            'id_proveedor' => 'required|integer|exists:proveedores,id_proveedor',
            'id_almacen' => 'required|integer|exists:almacenes,id_almacen',
            'fecha_factura' => 'required|date|before_or_equal:today',
            'observaciones' => 'nullable|string|max:300',
        ], [
            'fecha_factura.before_or_equal' => 'La fecha de la factura no puede ser futura.',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        $idAlmacen = (int) $request->id_almacen;
        $this->autorizarAlmacen($request, $idAlmacen);

        if (! Proveedor::where('id_proveedor', $request->id_proveedor)->value('activo')) {
            return response()->json(['message' => 'El proveedor está inactivo.'], 422);
        }

        $numero = trim($request->numero_factura);

        try {
            $factura = DB::transaction(function () use ($request, $idAlmacen, $numero) {
                if ($request->filled('id_orden')) {
                    $orden = OrdenCompra::lockForUpdate()->find($request->id_orden);

                    if ($orden->estado !== 'abierta') {
                        abort(422, "La orden {$orden->numero_orden} está {$orden->estado}.");
                    }
                    if ((int) $orden->id_proveedor !== (int) $request->id_proveedor || (int) $orden->id_almacen !== $idAlmacen) {
                        abort(422, 'La orden es de otro proveedor o de otro almacén.');
                    }
                    if ($existente = $orden->facturaVigente()->first()) {
                        abort(422, "La orden {$orden->numero_orden} ya tiene la factura {$existente->numero_factura}.");
                    }
                }

                if ($this->numeroRepetido((int) $request->id_proveedor, $numero)) {
                    abort(422, 'Ya hay una factura con ese número para este proveedor.');
                }

                return Factura::create([
                    'numero_factura' => $numero,
                    'id_orden' => $request->id_orden,
                    'id_proveedor' => $request->id_proveedor,
                    'id_almacen' => $idAlmacen,
                    'id_usuario' => $request->user()->id_usuario,
                    'fecha_factura' => $request->fecha_factura,
                    'tipo_compra' => $request->filled('id_orden') ? 'con_orden' : 'directa',
                    'subtotal' => 0,
                    'total' => 0,
                    'estado' => 'registrada',
                    'observaciones' => $request->observaciones,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            // Otra persona registró la misma factura (o la misma orden) en ese instante
            return response()->json(['message' => 'Esa factura u orden acaba de ser registrada por otra persona.'], 422);
        }

        return response()->json($this->cargarDetalle($factura->id_factura), 201);
    }

    // PUT /facturas/{id}: datos generales de una factura registrada
    public function update(Request $request, int $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'numero_factura' => 'sometimes|required|string|max:60',
            'fecha_factura' => 'sometimes|required|date|before_or_equal:today',
            'observaciones' => 'nullable|string|max:300',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        try {
            return $this->conFacturaRegistrada($request, $id, function (Factura $factura) use ($validator) {
                $datos = $validator->validated();

                if (isset($datos['numero_factura'])) {
                    $datos['numero_factura'] = trim($datos['numero_factura']);
                    if ($this->numeroRepetido($factura->id_proveedor, $datos['numero_factura'], $factura->id_factura)) {
                        return response()->json(['message' => 'Ya hay una factura con ese número para este proveedor.'], 422);
                    }
                }

                $factura->update($datos);

                return response()->json($this->cargarDetalle($factura->id_factura));
            });
        } catch (UniqueConstraintViolationException) {
            return response()->json(['message' => 'Ya hay una factura con ese número para este proveedor.'], 422);
        }
    }

    // POST /facturas/{id}/anular: solo registradas (lo procesado ya movió el inventario)
    public function anular(Request $request, int $id): JsonResponse
    {
        $request->validate(
            ['motivo' => 'required|string|min:5|max:300'],
            ['motivo.required' => 'Indica por qué se anula la factura.', 'motivo.min' => 'El motivo debe tener al menos 5 caracteres.'],
        );

        return $this->conFacturaRegistrada($request, $id, function (Factura $factura) use ($request) {
            $factura->update([
                'estado' => 'anulada',
                'id_usuario_anula' => $request->user()->id_usuario,
                'motivo_anulacion' => trim($request->motivo),
                'fecha_anulacion' => now(),
            ]);

            return response()->json($this->cargarDetalle($factura->id_factura));
        });
    }

    /**
     * POST /facturas/{id}/detalles: agrega un producto o cambia su cantidad.
     * Por id_producto o por cod_producto (lector). Con sumar=true la cantidad se suma a lo que ya
     * había (cada lectura del lector); si no, la reemplaza. El precio, si no llega, es el del renglón,
     * el cotizado en la orden o el costo de referencia del producto, en ese orden.
     */
    public function guardarDetalle(Request $request, int $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'id_producto' => 'required_without:cod_producto|nullable|integer',
            'cod_producto' => 'required_without:id_producto|nullable|string|max:50',
            'cantidad_facturada' => 'required|numeric|min:0.01|max:9999999',
            'precio_compra' => 'nullable|numeric|min:0|max:999999999',
            'sumar' => 'boolean',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        return $this->conFacturaRegistrada($request, $id, function (Factura $factura) use ($request) {
            $producto = Producto::query()
                ->when($request->filled('id_producto'),
                    fn ($q) => $q->where('id_producto', $request->id_producto),
                    fn ($q) => $q->where('cod_producto', trim($request->cod_producto)))
                ->first();

            if (! $producto) {
                return response()->json(['message' => 'No hay un producto con ese código.'], 422);
            }
            if (! $producto->estado) {
                return response()->json(['message' => "«{$producto->nombre_producto}» está inactivo."], 422);
            }
            if ((int) $producto->id_proveedor !== (int) $factura->id_proveedor) {
                return response()->json(['message' => "«{$producto->nombre_producto}» no es de este proveedor."], 422);
            }

            $detalle = $factura->detalles()->where('id_producto', $producto->id_producto)->first();
            $cantidad = round((float) $request->cantidad_facturada, 2);

            if ($detalle && $request->boolean('sumar')) {
                $cantidad = Inventario::sumar((float) $detalle->cantidad_facturada, $cantidad);
            }
            if ($cantidad > 9999999) {
                return response()->json(['message' => 'La cantidad es demasiado grande.'], 422);
            }

            $precio = $request->filled('precio_compra')
                ? round((float) $request->precio_compra, 2)
                : ($detalle ? (float) $detalle->precio_compra : $this->precioSugerido($factura, $producto));

            $valores = [
                'precio_compra' => $precio,
                'cantidad_facturada' => $cantidad,
                'total_linea' => ComparadorCompra::totalLinea($precio, $cantidad),
            ];

            $agregado = ! $detalle;
            $detalle = $detalle
                ? tap($detalle)->update($valores)
                : $factura->detalles()->create($valores + [
                    'id_producto' => $producto->id_producto,
                    'nombre_producto' => $producto->nombre_producto,
                    'ingresado' => false,
                ]);

            $this->recalcularTotales($factura);

            return response()->json($this->respuestaDetalle($factura, $detalle, $producto) + ['agregado' => $agregado], $agregado ? 201 : 200);
        });
    }

    // PUT /facturas/{id}/detalles/{idDetalle}: precio o cantidad de un renglón
    public function actualizarDetalle(Request $request, int $id, int $idDetalle): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'precio_compra' => 'sometimes|required|numeric|min:0|max:999999999',
            'cantidad_facturada' => 'sometimes|required|numeric|min:0.01|max:9999999',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        return $this->conFacturaRegistrada($request, $id, function (Factura $factura) use ($request, $idDetalle) {
            $detalle = $factura->detalles()->find($idDetalle);
            if (! $detalle) {
                return response()->json(['message' => 'Ese producto no está en la factura.'], 404);
            }

            $precio = $request->has('precio_compra') ? round((float) $request->precio_compra, 2) : (float) $detalle->precio_compra;
            $cantidad = $request->has('cantidad_facturada') ? round((float) $request->cantidad_facturada, 2) : (float) $detalle->cantidad_facturada;

            $detalle->update([
                'precio_compra' => $precio,
                'cantidad_facturada' => $cantidad,
                'total_linea' => ComparadorCompra::totalLinea($precio, $cantidad),
            ]);

            $this->recalcularTotales($factura);

            return response()->json($this->respuestaDetalle($factura, $detalle));
        });
    }

    // DELETE /facturas/{id}/detalles/{idDetalle}: quitar un producto de una factura registrada
    public function eliminarDetalle(Request $request, int $id, int $idDetalle): JsonResponse
    {
        return $this->conFacturaRegistrada($request, $id, function (Factura $factura) use ($idDetalle) {
            $detalle = $factura->detalles()->find($idDetalle);
            if (! $detalle) {
                return response()->json(['message' => 'Ese producto no está en la factura.'], 404);
            }

            $detalle->delete();
            $this->recalcularTotales($factura);

            return response()->json(['message' => 'Producto quitado de la factura.', 'factura' => $factura->only(['subtotal', 'total'])]);
        });
    }

    /**
     * POST /facturas/{id}/copiar-orden: trae los productos de la orden que aún no están en la factura,
     * con lo pedido y el precio cotizado, para corregirlos después según lo que dice la factura física.
     */
    public function copiarOrden(Request $request, int $id): JsonResponse
    {
        return $this->conFacturaRegistrada($request, $id, function (Factura $factura) {
            if (! $factura->id_orden) {
                return response()->json(['message' => 'Esta factura es de compra directa; no tiene orden.'], 422);
            }

            $yaEstan = $factura->detalles()->pluck('id_producto')->all();
            $nuevos = $factura->orden->detalles()->whereNotIn('id_producto', $yaEstan)->get();

            foreach ($nuevos as $d) {
                $factura->detalles()->create([
                    'id_producto' => $d->id_producto,
                    'nombre_producto' => $d->nombre_producto,
                    'precio_compra' => $d->precio_cotizado,
                    'cantidad_facturada' => $d->cantidad_pedida,
                    'total_linea' => ComparadorCompra::totalLinea((float) $d->precio_cotizado, (float) $d->cantidad_pedida),
                    'ingresado' => false,
                ]);
            }

            $this->recalcularTotales($factura);

            return response()->json(['copiados' => $nuevos->count()] + $this->cargarDetalle($factura->id_factura)->toArray());
        });
    }

    // ── Apoyo ────────────────────────────────────────────────────────

    private function cargarDetalle(int $id): Factura
    {
        $factura = Factura::with([
            'detalles' => fn ($q) => $q->orderBy('id_detalle'),
            'detalles.producto:id_producto,cod_producto,tam_producto',
            'proveedor:id_proveedor,nombre_proveedor,nit',
            'almacen:id_almacen,nombre',
            'orden:id_orden,numero_orden,estado,fecha_orden,total',
            'usuario:id_usuario,nombre',
            'proceso:id_usuario,nombre',
            'anulo:id_usuario,nombre',
        ])->withCount('novedades')->find($id);

        abort_if(! $factura, 404, 'Factura no encontrada.');

        return $factura;
    }

    /**
     * Bloquea la factura, comprueba el almacén y que siga registrada, y ejecuta la acción en la misma
     * transacción. Así no se puede editar una factura mientras otra persona la procesa.
     */
    private function conFacturaRegistrada(Request $request, int $id, callable $accion): JsonResponse
    {
        return DB::transaction(function () use ($request, $id, $accion) {
            $factura = Factura::lockForUpdate()->find($id);
            abort_if(! $factura, 404, 'Factura no encontrada.');
            $this->autorizarAlmacen($request, $factura->id_almacen);

            if ($factura->estado !== 'registrada') {
                return response()->json(['message' => "La factura está {$factura->estado}; ya no se puede cambiar."], 422);
            }

            return $accion($factura);
        });
    }

    private function numeroRepetido(int $idProveedor, string $numero, ?int $excepto = null): bool
    {
        return Factura::where('id_proveedor', $idProveedor)
            ->whereRaw('lower(numero_factura) = lower(?)', [$numero])
            ->where('estado', '<>', 'anulada')
            ->when($excepto, fn ($q) => $q->where('id_factura', '<>', $excepto))
            ->exists();
    }

    private function precioSugerido(Factura $factura, Producto $producto): float
    {
        if ($factura->id_orden) {
            $cotizado = DB::table('detalle_orden_compra')
                ->where('id_orden', $factura->id_orden)
                ->where('id_producto', $producto->id_producto)
                ->value('precio_cotizado');

            if ($cotizado !== null) {
                return (float) $cotizado;
            }
        }

        return round(CalculadoraPrecio::costoNeto($producto->toArray()), 2);
    }

    private function recalcularTotales(Factura $factura): void
    {
        $total = round((float) $factura->detalles()->sum('total_linea'), 2);
        $factura->update(['subtotal' => $total, 'total' => $total]);
    }

    private function respuestaDetalle(Factura $factura, DetalleFactura $detalle, ?Producto $producto = null): array
    {
        $producto ??= $detalle->producto;

        return $detalle->toArray() + [
            'cod_producto' => $producto?->cod_producto,
            'tam_producto' => $producto?->tam_producto,
            'factura' => $factura->only(['subtotal', 'total']),
        ];
    }
}
