<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Almacen;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Almacenes. No se borran: se desactivan, y solo si no dejan nada a medias (existencias, traslados
 * en camino o sin despachar, tomas abiertas, órdenes o facturas pendientes, ventas sin cobrar,
 * ajustes por aprobar). En un almacén desactivado no se registran operaciones (VerificarAlmacen).
 */
class AlmacenController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate(['solo_activos' => 'nullable|boolean']);

        $almacenes = Almacen::query()
            ->when($request->boolean('solo_activos'), fn ($q) => $q->where('activo', true))
            ->withCount(['usuarios as usuarios_activos' => fn ($q) => $q->where('usuario.estado', true)])
            ->addSelect([
                'productos_con_existencias' => DB::table('inventario_almacen as ia')->selectRaw('COUNT(*)')
                    ->whereColumn('ia.id_almacen', 'almacenes.id_almacen')->where('ia.stock_actual', '<>', 0),
                'unidades' => DB::table('inventario_almacen as ia')->selectRaw('COALESCE(SUM(ia.stock_actual), 0)')
                    ->whereColumn('ia.id_almacen', 'almacenes.id_almacen'),
            ])
            ->orderByDesc('activo')
            ->orderBy('nombre')
            ->get();

        return response()->json($almacenes);
    }

    public function store(Request $request): JsonResponse
    {
        $request->merge(['nombre' => trim((string) $request->nombre)]);
        $validator = Validator::make($request->all(), $this->reglas(), $this->mensajes());

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        return response()->json(Almacen::create([...$validator->validated(), 'activo' => true]), 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        if ($request->has('nombre')) {
            $request->merge(['nombre' => trim((string) $request->nombre)]);
        }
        $validator = Validator::make($request->all(), [
            ...$this->reglas($id),
            'activo' => 'sometimes|required|boolean',
        ], $this->mensajes());

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        return DB::transaction(function () use ($validator, $id) {
            $almacen = Almacen::lockForUpdate()->find($id);
            abort_if(! $almacen, 404, 'Almacén no encontrado.');

            $datos = $validator->validated();
            if (array_key_exists('activo', $datos) && ! $datos['activo'] && $almacen->activo) {
                $pendientes = $this->pendientes($almacen->id_almacen);
                if ($pendientes) {
                    return response()->json([
                        'message' => "No se puede desactivar {$almacen->nombre}: ".implode('; ', $pendientes).'.',
                        'pendientes' => $pendientes,
                    ], 422);
                }
            }

            $almacen->update($datos);

            return response()->json($almacen);
        });
    }

    /** Lo que quedaría a medias si se desactiva el almacén. */
    private function pendientes(int $id): array
    {
        $contar = fn (string $tabla, callable $filtro) => $filtro(DB::table($tabla))->count();

        $revisar = [
            'productos con existencias (trasládalos o ajústalos a cero)' => $contar('inventario_almacen', fn ($q) => $q->where('id_almacen', $id)->where('stock_actual', '<>', 0)),
            'traslados en tránsito' => $contar('traslados', fn ($q) => $q->where('estado', 'en_transito')->where(fn ($w) => $w->where('id_almacen_origen', $id)->orWhere('id_almacen_destino', $id))),
            'traslados sin despachar' => $contar('traslados', fn ($q) => $q->where('estado', 'borrador')->where(fn ($w) => $w->where('id_almacen_origen', $id)->orWhere('id_almacen_destino', $id))),
            'tomas de inventario abiertas' => $contar('tomas_inventario', fn ($q) => $q->where('id_almacen', $id)->where('estado', 'abierta')),
            'órdenes de compra abiertas' => $contar('ordenes_compra', fn ($q) => $q->where('id_almacen', $id)->where('estado', 'abierta')),
            'facturas por recibir' => $contar('facturas', fn ($q) => $q->where('id_almacen', $id)->where('estado', 'registrada')),
            'ventas sin cobrar o esperando transferencia' => $contar('ventas_cabecera', fn ($q) => $q->where('id_almacen', $id)->whereIn('estado', ['borrador', 'por_validar'])->whereNull('deleted_at')),
            'ajustes por aprobar' => $contar('ajustes_inventario', fn ($q) => $q->where('id_almacen', $id)->where('estado', 'pendiente')),
        ];

        return collect($revisar)->filter()->map(fn ($n, $texto) => "{$n} {$texto}")->values()->all();
    }

    private function reglas(?int $id = null): array
    {
        $requerido = $id === null ? 'required' : 'sometimes|required';

        return [
            // Sin distinguir mayúsculas: "Bodega Norte" y "bodega norte" serían el mismo
            'nombre' => [$requerido, 'string', 'min:3', 'max:100', function ($atributo, $valor, $falla) use ($id) {
                $existe = DB::table('almacenes')->whereRaw('lower(nombre) = lower(?)', [$valor])
                    ->when($id, fn ($q) => $q->where('id_almacen', '<>', $id))->exists();
                if ($existe) {
                    $falla('Ya existe un almacén con ese nombre.');
                }
            }],
            'descripcion' => 'nullable|string|max:200',
        ];
    }

    private function mensajes(): array
    {
        return ['nombre.min' => 'El nombre debe tener al menos 3 caracteres.'];
    }
}
