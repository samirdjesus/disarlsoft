<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\StockInsuficienteException;
use App\Http\Controllers\Controller;
use App\Models\ConversionEmbalaje;
use App\Models\Embalaje;
use App\Models\Producto;
use App\Services\Embalaje as CalculoEmbalaje;
use App\Services\Inventario;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Cambio de embalaje.
 *
 * - Relaciones (embalajes:editar): producto padre → producto hijo con su factor (1 caja = 12 unidades).
 *   Una sola relación por pareja de productos; sirve para los dos sentidos. Se desactiva, no se borra.
 * - Convertir (embalajes:crear), quien opera en el almacén:
 *     desarmar: salen N padres, entran N × factor hijos;
 *     armar:    salen N × factor hijos, entran N padres.
 *   Queda registrada en conversiones_embalaje con el factor usado, y sus movimientos
 *   (embalaje_salida / embalaje_entrada, referencia EMB-<id_conversion>) pasan por Services\Inventario.
 *   Nunca deja existencias negativas.
 */
class EmbalajeController extends Controller
{
    // GET /embalajes?id_almacen=&buscar=&incluir_inactivas=
    public function index(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'id_almacen' => 'nullable|integer|exists:almacenes,id_almacen',
            'buscar' => 'nullable|string|max:100',
            'incluir_inactivas' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        $query = Embalaje::with([
            'productoPadre:id_producto,cod_producto,nombre_producto,tam_producto,estado',
            'productoHijo:id_producto,cod_producto,nombre_producto,tam_producto,estado',
        ]);

        if (! $request->boolean('incluir_inactivas')) {
            $query->where('activo', true);
        }
        if ($request->filled('buscar')) {
            $texto = '%'.addcslashes($request->buscar, '%_\\').'%';
            $buscar = fn ($q) => $q->where('nombre_producto', 'ilike', $texto)->orWhere('cod_producto', 'ilike', $texto);
            $query->where(fn ($q) => $q->whereHas('productoPadre', $buscar)->orWhereHas('productoHijo', $buscar));
        }

        $relaciones = $query->orderBy('id_embalaje')->limit(500)->get();

        // Existencias de padre e hijo en el almacén elegido
        if ($request->filled('id_almacen')) {
            $idAlmacen = (int) $request->id_almacen;
            $this->autorizarAlmacen($request, $idAlmacen);

            $ids = $relaciones->flatMap(fn ($e) => [$e->id_producto_padre, $e->id_producto_hijo])->unique()->values();
            $stock = DB::table('inventario_almacen')->where('id_almacen', $idAlmacen)
                ->whereIn('id_producto', $ids)->pluck('stock_actual', 'id_producto');

            $relaciones->each(function ($e) use ($stock) {
                $e->stock_padre = (float) ($stock[$e->id_producto_padre] ?? 0);
                $e->stock_hijo = (float) ($stock[$e->id_producto_hijo] ?? 0);
            });
        }

        return response()->json($relaciones);
    }

    // POST /embalajes: nueva relación
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'id_producto_padre' => 'required|integer|exists:productos,id_producto|different:id_producto_hijo',
            'id_producto_hijo' => 'required|integer|exists:productos,id_producto',
            'factor_conversion' => 'required|numeric|min:0.01|max:99999999',
        ], [
            'id_producto_padre.different' => 'El producto que se desarma y el que resulta deben ser distintos.',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        $activos = Producto::whereIn('id_producto', [$request->id_producto_padre, $request->id_producto_hijo])->where('estado', true)->count();
        if ($activos < 2) {
            return response()->json(['message' => 'Los dos productos deben estar activos.'], 422);
        }

        $existente = Embalaje::where(fn ($q) => $q
            ->where(['id_producto_padre' => $request->id_producto_padre, 'id_producto_hijo' => $request->id_producto_hijo])
            ->orWhere(fn ($q) => $q->where(['id_producto_padre' => $request->id_producto_hijo, 'id_producto_hijo' => $request->id_producto_padre])))
            ->first();

        if ($existente) {
            return response()->json(['message' => $existente->activo
                ? 'Ya existe una relación entre estos dos productos (sirve para armar y desarmar).'
                : 'Ya existe una relación entre estos dos productos, desactivada: reactívala y ajusta su factor.'], 422);
        }

        try {
            $embalaje = Embalaje::create([
                'id_producto_padre' => $request->id_producto_padre,
                'id_producto_hijo' => $request->id_producto_hijo,
                'factor_conversion' => round((float) $request->factor_conversion, 2),
                'activo' => true,
            ]);
        } catch (UniqueConstraintViolationException) {
            return response()->json(['message' => 'Ya existe una relación entre estos dos productos.'], 422);
        }

        return response()->json($embalaje->load(['productoPadre:id_producto,cod_producto,nombre_producto,tam_producto', 'productoHijo:id_producto,cod_producto,nombre_producto,tam_producto']), 201);
    }

    // PUT /embalajes/{id}: factor y activo. Las conversiones ya hechas conservan su factor.
    public function update(Request $request, int $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'factor_conversion' => 'sometimes|required|numeric|min:0.01|max:99999999',
            'activo' => 'sometimes|required|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        return DB::transaction(function () use ($validator, $id) {
            $embalaje = Embalaje::lockForUpdate()->find($id);
            abort_if(! $embalaje, 404, 'Relación no encontrada.');

            $datos = $validator->validated();
            if (isset($datos['factor_conversion'])) {
                $datos['factor_conversion'] = round((float) $datos['factor_conversion'], 2);
            }
            $embalaje->update($datos);

            return response()->json($embalaje->fresh(['productoPadre:id_producto,cod_producto,nombre_producto,tam_producto', 'productoHijo:id_producto,cod_producto,nombre_producto,tam_producto']));
        });
    }

    // POST /embalajes/{id}/convertir
    public function convertir(Request $request, int $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'id_almacen' => 'required|integer|exists:almacenes,id_almacen',
            'sentido' => ['required', Rule::in(CalculoEmbalaje::SENTIDOS)],
            'cantidad_padre' => 'required|numeric|min:0.01|max:9999999',
            'observaciones' => 'nullable|string|max:300',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        $idAlmacen = (int) $request->id_almacen;
        $this->autorizarAlmacen($request, $idAlmacen);
        $idUsuario = $request->user()->id_usuario;

        try {
            return DB::transaction(function () use ($request, $id, $idAlmacen, $idUsuario) {
                // Bloquea la relación: nadie le cambia el factor a mitad de la conversión
                $embalaje = Embalaje::with(['productoPadre:id_producto,nombre_producto,estado', 'productoHijo:id_producto,nombre_producto,estado'])
                    ->lockForUpdate()->find($id);

                if (! $embalaje || ! $embalaje->activo) {
                    return response()->json(['message' => 'La relación de embalaje no existe o está desactivada.'], 422);
                }
                if (! $embalaje->productoPadre?->estado || ! $embalaje->productoHijo?->estado) {
                    return response()->json(['message' => 'Uno de los dos productos está inactivo.'], 422);
                }

                $c = CalculoEmbalaje::calcular($request->sentido, (float) $embalaje->factor_conversion, (float) $request->cantidad_padre);
                $observaciones = $request->filled('observaciones') ? trim($request->observaciones) : null;

                $conversion = ConversionEmbalaje::create([
                    'id_embalaje' => $embalaje->id_embalaje,
                    'id_almacen' => $idAlmacen,
                    'sentido' => $request->sentido,
                    'id_producto_padre' => $embalaje->id_producto_padre,
                    'id_producto_hijo' => $embalaje->id_producto_hijo,
                    'factor_conversion' => $embalaje->factor_conversion,
                    'cantidad_padre' => $c['cantidad_padre'],
                    'cantidad_hijo' => $c['cantidad_hijo'],
                    'id_usuario' => $idUsuario,
                    'observaciones' => $observaciones,
                ]);

                $referencia = 'EMB-'.$conversion->id_conversion;
                $nota = ($request->sentido === 'desarmar' ? 'Desarmar ' : 'Armar ')
                    ."{$c['cantidad_padre']} × {$embalaje->productoPadre->nombre_producto} ({$embalaje->factor_conversion} c/u)"
                    .($observaciones ? ": {$observaciones}" : '');

                $mover = [
                    $embalaje->id_producto_padre => [$c['delta_padre'], $embalaje->productoPadre->nombre_producto],
                    $embalaje->id_producto_hijo => [$c['delta_hijo'], $embalaje->productoHijo->nombre_producto],
                ];
                ksort($mover); // orden fijo de bloqueo

                foreach ($mover as $idProducto => [$delta, $nombre]) {
                    try {
                        Inventario::mover($idAlmacen, $idProducto, $delta, $delta < 0 ? 'embalaje_salida' : 'embalaje_entrada', $idUsuario, $referencia, $nota);
                    } catch (StockInsuficienteException $e) {
                        throw new StockInsuficienteException("«{$nombre}»: ".lcfirst($e->getMessage()));
                    }
                }

                return response()->json($this->conRelaciones(ConversionEmbalaje::query())->find($conversion->id_conversion), 201);
            });
        } catch (StockInsuficienteException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    // GET /embalajes/conversiones: historial
    public function conversiones(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'id_almacen' => 'nullable|integer',
            'sentido' => ['nullable', Rule::in(CalculoEmbalaje::SENTIDOS)],
            'fecha_desde' => 'nullable|date',
            'fecha_hasta' => 'nullable|date',
            'producto' => 'nullable|string|max:100',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        $query = $this->conRelaciones(ConversionEmbalaje::query());

        if ($request->filled('id_almacen')) {
            $query->where('id_almacen', $request->id_almacen);
        }
        if ($request->filled('sentido')) {
            $query->where('sentido', $request->sentido);
        }
        if ($request->filled('fecha_desde')) {
            $query->where('created_at', '>=', $request->date('fecha_desde')->startOfDay());
        }
        if ($request->filled('fecha_hasta')) {
            $query->where('created_at', '<=', $request->date('fecha_hasta')->endOfDay());
        }
        if ($request->filled('producto')) {
            $texto = '%'.addcslashes($request->producto, '%_\\').'%';
            $buscar = fn ($q) => $q->where('nombre_producto', 'ilike', $texto)->orWhere('cod_producto', 'ilike', $texto);
            $query->where(fn ($q) => $q->whereHas('productoPadre', $buscar)->orWhereHas('productoHijo', $buscar));
        }

        $this->limitarAlmacenes($query, $request);

        $porPagina = max(1, min(100, (int) $request->get('per_page', 20)));

        return response()->json($query->orderByDesc('id_conversion')->paginate($porPagina));
    }

    private function conRelaciones($query)
    {
        return $query->with([
            'almacen:id_almacen,nombre',
            'usuario:id_usuario,nombre',
            'productoPadre:id_producto,cod_producto,nombre_producto,tam_producto',
            'productoHijo:id_producto,cod_producto,nombre_producto,tam_producto',
        ]);
    }
}
