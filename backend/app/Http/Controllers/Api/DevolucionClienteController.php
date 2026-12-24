<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\StockInsuficienteException;
use App\Http\Controllers\Controller;
use App\Models\DevolucionCliente;
use App\Models\Producto;
use App\Models\VentaCabecera;
use App\Services\CalculadoraPrecio;
use App\Services\DevolucionCliente as CalculoDevolucion;
use App\Services\Inventario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Devoluciones de cliente, siempre ligadas a una venta pagada del almacén donde se registra.
 *
 * El navegador envía solo QUÉ se devuelve (línea de la venta, cantidad, si vuelve a la venta) y QUÉ se
 * entrega a cambio (producto, cantidad). Todos los valores los calcula el servidor:
 *  - lo devuelto, a lo que el cliente pagó (App\Services\DevolucionCliente::valorLinea);
 *  - lo de cambio, al precio de hoy (CalculadoraPrecio);
 *  - la compensación (dinero, cambio, combinado, o cobro si el cambio vale más).
 *
 * Al registrar: la venta queda bloqueada (no se cruza con una anulación ni con otra devolución);
 * lo devuelto en buen estado entra (entrada) y lo de cambio sale (salida, sin dejar negativos),
 * con la referencia DEVCLI-<id>. Una venta con devoluciones ya no se puede anular.
 */
class DevolucionClienteController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'id_almacen' => 'nullable|integer',
            'tipo_compensacion' => 'nullable|in:cambio,dinero,combinado',
            'doc_venta' => 'nullable|integer',
            'fecha_desde' => 'nullable|date',
            'fecha_hasta' => 'nullable|date',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        $query = DevolucionCliente::with([
            'venta:id_venta,doc_venta,id_cliente,fecha_venta',
            'venta.cliente:id_cliente,nombre_cliente',
            'almacen:id_almacen,nombre',
            'usuario:id_usuario,nombre',
        ])->withCount(['detalles', 'cambios']);

        if ($request->filled('id_almacen')) {
            $query->where('id_almacen', $request->id_almacen);
        }
        if ($request->filled('tipo_compensacion')) {
            $query->where('tipo_compensacion', $request->tipo_compensacion);
        }
        if ($request->filled('doc_venta')) {
            $query->whereHas('venta', fn ($q) => $q->where('doc_venta', $request->doc_venta));
        }
        if ($request->filled('fecha_desde')) {
            $query->where('fecha_devolucion', '>=', $request->fecha_desde);
        }
        if ($request->filled('fecha_hasta')) {
            $query->where('fecha_devolucion', '<=', $request->fecha_hasta);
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

    /**
     * GET /devoluciones-cliente/venta?doc_venta=N: la venta con lo que aún se puede devolver de cada
     * línea y lo que el cliente pagó por unidad. Sin costos ni utilidades.
     */
    public function venta(Request $request): JsonResponse
    {
        $request->validate(['doc_venta' => 'required|integer|min:1']);

        $venta = VentaCabecera::with([
            'detalles' => fn ($q) => $q->orderBy('id_detalle'),
            'detalles.producto:id_producto,cod_producto,tam_producto',
            'cliente:id_cliente,nombre_cliente,identificacion',
            'almacen:id_almacen,nombre',
            'devoluciones' => fn ($q) => $q->orderBy('id_devolucion'),
        ])->where('doc_venta', $request->doc_venta)->first();

        if (! $venta) {
            return response()->json(['message' => "No hay una venta con el número {$request->doc_venta}."], 404);
        }
        $this->autorizarAlmacen($request, $venta->id_almacen);

        if ($venta->estado !== 'pagada') {
            return response()->json(['message' => "La venta {$venta->doc_venta} está {$venta->estado}; no admite devoluciones."], 422);
        }

        return response()->json([
            'id_venta' => $venta->id_venta,
            'doc_venta' => $venta->doc_venta,
            'fecha_venta' => $venta->fecha_venta,
            'total' => $venta->total,
            'cliente' => $venta->cliente,
            'almacen' => $venta->almacen?->only(['id_almacen', 'nombre']),
            'devoluciones' => $venta->devoluciones->map->only(['id_devolucion', 'fecha_devolucion', 'tipo_compensacion', 'valor_devuelto']),
            'lineas' => $venta->detalles->map(fn ($d) => [
                'id_venta_detalle' => $d->id_detalle,
                'id_producto' => $d->id_producto,
                'nombre_producto' => $d->nombre_producto,
                'cod_producto' => $d->producto?->cod_producto,
                'tam_producto' => $d->producto?->tam_producto,
                'cantidad' => (float) $d->cantidad,
                'cantidad_devuelta' => (float) $d->cantidad_devuelta,
                'disponible' => Inventario::sumar((float) $d->cantidad, -(float) $d->cantidad_devuelta),
                'total_linea' => (float) $d->total_linea,
                'valor_unitario' => (float) $d->cantidad > 0 ? round((float) $d->total_linea / (float) $d->cantidad, 2) : 0,
            ])->values(),
        ]);
    }

    // POST /devoluciones-cliente/calcular: los valores sin registrar nada (vista previa)
    public function calcular(Request $request): JsonResponse
    {
        $datos = $this->validar($request);
        if ($datos instanceof JsonResponse) {
            return $datos;
        }

        $venta = VentaCabecera::with('detalles')->find($datos['id_venta']);
        $this->autorizarAlmacen($request, $venta->id_almacen);

        $calculo = $this->calcularDevolucion($venta, $datos);

        return $calculo instanceof JsonResponse ? $calculo : response()->json($this->paraMostrar($calculo));
    }

    public function store(Request $request): JsonResponse
    {
        $datos = $this->validar($request, registrar: true);
        if ($datos instanceof JsonResponse) {
            return $datos;
        }

        $idUsuario = $request->user()->id_usuario;

        try {
            return DB::transaction(function () use ($request, $datos, $idUsuario) {
                // La venta bloqueada: ni una anulación ni otra devolución se cruzan con esta
                $venta = VentaCabecera::lockForUpdate()->find($datos['id_venta']);
                $this->autorizarAlmacen($request, $venta->id_almacen);

                if ($venta->estado !== 'pagada') {
                    return response()->json(['message' => "La venta está {$venta->estado}; no admite devoluciones."], 422);
                }

                // Se vuelve a calcular con las cantidades ya devueltas leídas bajo el bloqueo
                $venta->load('detalles');
                $c = $this->calcularDevolucion($venta, $datos);
                if ($c instanceof JsonResponse) {
                    return $c;
                }

                $devolucion = DevolucionCliente::create($c['totales'] + [
                    'id_venta' => $venta->id_venta,
                    'id_almacen' => $venta->id_almacen,
                    'id_usuario' => $idUsuario,
                    'fecha_devolucion' => now()->toDateString(),
                    'observaciones' => trim($datos['observaciones']),
                ]);

                $referencia = 'DEVCLI-'.$devolucion->id_devolucion;
                $movimientos = []; // [id_producto, delta, nota, nombre]

                foreach ($c['devueltos'] as $d) {
                    $devolucion->detalles()->create($d['registro']);
                    $d['linea']->update(['cantidad_devuelta' => Inventario::sumar((float) $d['linea']->cantidad_devuelta, $d['registro']['cantidad'])]);

                    if ($d['registro']['reingresa']) {
                        $movimientos[] = [$d['registro']['id_producto'], $d['registro']['cantidad'], "Devolución de cliente (venta {$venta->doc_venta})", $d['registro']['nombre_producto']];
                    }
                }

                foreach ($c['cambios'] as $cambio) {
                    $devolucion->cambios()->create($cambio);
                    $movimientos[] = [$cambio['id_producto'], -$cambio['cantidad'], "Entregado en cambio (venta {$venta->doc_venta})", $cambio['nombre_producto']];
                }

                usort($movimientos, fn ($a, $b) => $a[0] <=> $b[0]); // orden fijo de bloqueo
                foreach ($movimientos as [$idProducto, $delta, $nota, $nombre]) {
                    try {
                        Inventario::mover($venta->id_almacen, $idProducto, $delta, $delta > 0 ? 'entrada' : 'salida', $idUsuario, $referencia, $nota);
                    } catch (StockInsuficienteException $e) {
                        throw new StockInsuficienteException("«{$nombre}»: ".lcfirst($e->getMessage()));
                    }
                }

                return response()->json($this->cargarDetalle($devolucion->id_devolucion), 201);
            });
        } catch (StockInsuficienteException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    // ── Apoyo ────────────────────────────────────────────────────────

    /** @return array<string, mixed>|JsonResponse */
    private function validar(Request $request, bool $registrar = false): array|JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'id_venta' => 'required|integer|exists:ventas_cabecera,id_venta',
            'devueltos' => 'required|array|min:1|max:200',
            'devueltos.*.id_venta_detalle' => 'required|integer|distinct',
            // Como en ventas, las cantidades son enteras
            'devueltos.*.cantidad' => 'required|integer|min:1|max:9999999',
            'devueltos.*.reingresa' => 'boolean',
            'cambios' => 'nullable|array|max:200',
            'cambios.*.id_producto' => 'required|integer|distinct',
            'cambios.*.cantidad' => 'required|integer|min:1|max:9999999',
            'observaciones' => ($registrar ? 'required|string|min:5' : 'nullable|string').'|max:300',
        ], [
            'devueltos.required' => 'Indica qué productos devuelve el cliente.',
            'devueltos.*.cantidad.integer' => 'Las cantidades van sin decimales.',
            'cambios.*.cantidad.integer' => 'Las cantidades van sin decimales.',
            'devueltos.*.id_venta_detalle.distinct' => 'Un producto de la venta aparece dos veces.',
            'cambios.*.id_producto.distinct' => 'Un producto de cambio aparece dos veces; deja un solo renglón.',
            'observaciones.required' => 'Escribe el motivo de la devolución.',
            'observaciones.min' => 'El motivo debe tener al menos 5 caracteres.',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        return $validator->validated() + ['cambios' => [], 'observaciones' => ''];
    }

    /**
     * @return array{devueltos: list<array>, cambios: list<array>, totales: array<string, mixed>}|JsonResponse
     */
    private function calcularDevolucion(VentaCabecera $venta, array $datos): array|JsonResponse
    {
        $lineas = $venta->detalles->keyBy('id_detalle');

        // Lo ya devuelto de cada línea, en valor, para cerrar exacto la última devolución
        $valorYaDevuelto = DB::table('devoluciones_cliente_detalle')
            ->whereIn('id_venta_detalle', $lineas->keys())
            ->groupBy('id_venta_detalle')
            ->selectRaw('id_venta_detalle, SUM(valor_total) as valor')
            ->pluck('valor', 'id_venta_detalle');

        $devueltos = [];
        $valorDevuelto = 0.0;
        foreach ($datos['devueltos'] as $d) {
            $linea = $lineas->get((int) $d['id_venta_detalle']);
            if (! $linea) {
                return response()->json(['message' => 'Uno de los productos no pertenece a esta venta.'], 422);
            }

            $cantidad = round((float) $d['cantidad'], 2);
            try {
                $valor = CalculoDevolucion::valorLinea((float) $linea->total_linea, (float) $linea->cantidad,
                    (float) $linea->cantidad_devuelta, (float) ($valorYaDevuelto[$linea->id_detalle] ?? 0), $cantidad);
            } catch (\InvalidArgumentException $e) {
                return response()->json(['message' => "«{$linea->nombre_producto}»: ".lcfirst($e->getMessage())], 422);
            }

            $valorDevuelto += $valor;
            $devueltos[] = [
                'linea' => $linea,
                'registro' => [
                    'id_venta_detalle' => $linea->id_detalle,
                    'id_producto' => $linea->id_producto,
                    'nombre_producto' => $linea->nombre_producto,
                    'cantidad' => $cantidad,
                    'valor_total' => $valor,
                    'reingresa' => (bool) ($d['reingresa'] ?? true),
                ],
            ];
        }

        $cambios = [];
        $valorCambio = 0.0;
        if ($datos['cambios']) {
            $productos = Producto::whereIn('id_producto', array_column($datos['cambios'], 'id_producto'))->get()->keyBy('id_producto');
            foreach ($datos['cambios'] as $c) {
                $p = $productos->get((int) $c['id_producto']);
                if (! $p || ! $p->estado) {
                    return response()->json(['message' => 'Uno de los productos de cambio no existe o está inactivo.'], 422);
                }

                $cantidad = round((float) $c['cantidad'], 2);
                $precio = round(CalculadoraPrecio::precioUnitario($p->toArray()), 2);
                $total = round(CalculadoraPrecio::linea($p->toArray(), $cantidad)['total'], 2);
                $valorCambio += $total;
                $cambios[] = [
                    'id_producto' => $p->id_producto,
                    'nombre_producto' => $p->nombre_producto,
                    'cantidad' => $cantidad,
                    'precio_unitario' => $precio,
                    'total' => $total,
                ];
            }
        }

        // Como en una venta, lo que se entrega a cambio se redondea al peso
        return [
            'devueltos' => $devueltos,
            'cambios' => $cambios,
            'totales' => CalculoDevolucion::compensacion($valorDevuelto, round($valorCambio)),
        ];
    }

    private function paraMostrar(array $c): array
    {
        return [
            'devueltos' => array_map(fn ($d) => $d['registro'], $c['devueltos']),
            'cambios' => $c['cambios'],
        ] + $c['totales'];
    }

    private function cargarDetalle(int $id): DevolucionCliente
    {
        $devolucion = DevolucionCliente::with([
            'detalles' => fn ($q) => $q->orderBy('id_detalle'),
            'detalles.producto:id_producto,cod_producto,tam_producto',
            'cambios' => fn ($q) => $q->orderBy('id_cambio'),
            'cambios.producto:id_producto,cod_producto,tam_producto',
            'venta:id_venta,doc_venta,id_cliente,fecha_venta,total',
            'venta.cliente:id_cliente,nombre_cliente,identificacion',
            'almacen:id_almacen,nombre',
            'usuario:id_usuario,nombre',
        ])->find($id);

        abort_if(! $devolucion, 404, 'Devolución no encontrada.');

        return $devolucion;
    }
}
