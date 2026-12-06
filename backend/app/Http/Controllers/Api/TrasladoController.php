<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\StockInsuficienteException;
use App\Http\Controllers\Controller;
use App\Models\Almacen;
use App\Models\Producto;
use App\Models\Traslado;
use App\Services\Inventario;
use App\Services\RecepcionTraslado;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Traslados entre almacenes, en dos pasos.
 *
 * 0. Armar (traslados:crear): el traslado es un borrador en la base de datos que se guarda en cada cambio
 *    (sobrevive a un corte de luz). Solo lo ve quien lo creó (o un administrador). No toca existencias.
 * 1. Despachar (traslados:crear), quien opera en el origen: la mercancía sale del origen
 *    (movimiento traslado_salida, TRAS-<id>) y queda "en_transito". No puede dejar existencias negativas.
 * 2. Recibir (traslados:editar), quien opera en el destino: confirma lo que llegó por producto
 *    (nunca más de lo enviado). Entra al destino (traslado_entrada). Si llegó menos, exige una
 *    observación y la diferencia queda registrada como faltante en tránsito.
 * 3. Anular (traslados:eliminar), solo en tránsito, quien opera en el origen: lo enviado vuelve al origen.
 *
 * Todo pasa por Services\Inventario dentro de una transacción, con el traslado bloqueado.
 */
class TrasladoController extends Controller
{
    // Un usuario ve los traslados que salen de o llegan a sus almacenes
    public function index(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'id_almacen_origen' => 'nullable|integer',
            'id_almacen_destino' => 'nullable|integer',
            'estado' => 'nullable|in:en_transito,recibido,anulado',
            'por_recibir' => 'nullable|boolean',
            'fecha_desde' => 'nullable|date',
            'fecha_hasta' => 'nullable|date',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        $query = Traslado::with([
            'almacenOrigen:id_almacen,nombre',
            'almacenDestino:id_almacen,nombre',
            'usuario:id_usuario,nombre',
            'recibio:id_usuario,nombre',
        ])->withCount('detalles')
            ->withSum('detalles as unidades_enviadas', 'cantidad')
            ->withSum('detalles as unidades_recibidas', 'cantidad_recibida')
            ->where('estado', '<>', 'borrador'); // los borradores se listan aparte, solo a su dueño

        if ($request->filled('id_almacen_origen')) {
            $query->where('id_almacen_origen', $request->id_almacen_origen);
        }
        if ($request->filled('id_almacen_destino')) {
            $query->where('id_almacen_destino', $request->id_almacen_destino);
        }
        if ($request->filled('estado')) {
            $query->where('estado', $request->estado);
        }
        if ($request->filled('fecha_desde')) {
            $query->where('fecha_traslado', '>=', $request->fecha_desde);
        }
        if ($request->filled('fecha_hasta')) {
            $query->where('fecha_traslado', '<=', $request->fecha_hasta);
        }

        $ids = $request->user()->almacenesPermitidos();

        // Lo que está en camino hacia mis almacenes
        if ($request->boolean('por_recibir')) {
            $query->where('estado', 'en_transito');
            if ($ids !== null) {
                $query->whereIn('id_almacen_destino', $ids);
            }
        }

        if ($ids !== null) {
            $query->where(fn ($q) => $q->whereIn('id_almacen_origen', $ids)->orWhereIn('id_almacen_destino', $ids));
        }

        $porPagina = max(1, min(100, (int) $request->get('per_page', 20)));

        return response()->json($query->orderByDesc('id_traslado')->paginate($porPagina));
    }

    /** Almacenes activos que pueden ser destino (el usuario puede enviar a uno donde no trabaja). */
    public function almacenes(): JsonResponse
    {
        return response()->json(Almacen::where('activo', true)->orderBy('nombre')->get(['id_almacen', 'nombre']));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $traslado = $this->cargarDetalle($id);

        if ($traslado['estado'] === 'borrador') {
            // Un borrador solo lo ve quien lo creó (o un administrador), con las existencias del origen
            abort_unless($this->esDueno($request, $traslado['id_usuario']), 403, 'Este borrador pertenece a otro usuario.');

            $stock = DB::table('inventario_almacen')
                ->where('id_almacen', $traslado['id_almacen_origen'])
                ->whereIn('id_producto', array_column($traslado['detalles'], 'id_producto'))
                ->pluck('stock_actual', 'id_producto');

            foreach ($traslado['detalles'] as &$d) {
                $d['stock_actual'] = (float) ($stock[$d['id_producto']] ?? 0);
            }
            unset($d);
        } else {
            $this->autorizarAlguno($request, $traslado);
        }

        return response()->json($traslado);
    }

    // GET /traslados/borradores: los traslados que estoy armando y aún no despacho
    public function borradores(Request $request): JsonResponse
    {
        return response()->json(Traslado::with(['almacenOrigen:id_almacen,nombre', 'almacenDestino:id_almacen,nombre'])
            ->withCount('detalles')
            ->withSum('detalles as unidades', 'cantidad')
            ->where('estado', 'borrador')
            ->where('id_usuario', $request->user()->id_usuario)
            ->orderByDesc('updated_at')
            ->limit(20)
            ->get());
    }

    /**
     * POST /traslados/borrador: crea o reemplaza el borrador con lo que hay en pantalla. Se llama en cada
     * cambio (guardado automático). No toca existencias. Responde 422 sin "errors" si el borrador ya no
     * existe o ya se despachó, y 403 si es de otra persona: el guardado automático entonces se detiene.
     */
    public function guardarBorrador(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'id_traslado' => 'nullable|integer',
            'id_almacen_origen' => 'required|integer|exists:almacenes,id_almacen',
            'id_almacen_destino' => 'nullable|integer|different:id_almacen_origen|exists:almacenes,id_almacen',
            'observaciones' => 'nullable|string|max:300',
            'detalles' => 'present|array|max:500',
            'detalles.*.id_producto' => 'required|integer|distinct|exists:productos,id_producto',
            'detalles.*.cantidad' => 'nullable|numeric|min:0|max:9999999', // vacío mientras se escribe
        ], [
            'id_almacen_destino.different' => 'El almacén de destino debe ser distinto del de origen.',
            'detalles.*.id_producto.distinct' => 'Un producto aparece dos veces.',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        $origen = (int) $request->id_almacen_origen;
        $this->autorizarAlmacen($request, $origen);

        $nombres = Producto::whereIn('id_producto', array_column($request->detalles, 'id_producto'))->pluck('nombre_producto', 'id_producto');
        $datos = [
            'id_almacen_origen' => $origen,
            'id_almacen_destino' => $request->id_almacen_destino ?: null,
            'observaciones' => $request->filled('observaciones') ? trim($request->observaciones) : null,
            'fecha_traslado' => now()->toDateString(),
        ];

        return DB::transaction(function () use ($request, $datos, $nombres) {
            if ($request->filled('id_traslado')) {
                $traslado = Traslado::lockForUpdate()->find($request->id_traslado);

                if (! $traslado || $traslado->estado !== 'borrador') {
                    return response()->json(['message' => 'Este borrador ya no existe o ya fue despachado.'], 422);
                }
                if (! $this->esDueno($request, $traslado->id_usuario)) {
                    return response()->json(['message' => 'Este borrador pertenece a otro usuario.'], 403);
                }

                $traslado->update($datos);
                $traslado->detalles()->delete();
            } else {
                $traslado = Traslado::create($datos + ['estado' => 'borrador', 'id_usuario' => $request->user()->id_usuario]);
            }

            $traslado->detalles()->createMany(array_map(fn ($d) => [
                'id_producto' => (int) $d['id_producto'],
                'nombre_producto' => $nombres[(int) $d['id_producto']],
                'cantidad' => round((float) ($d['cantidad'] ?? 0), 2),
            ], $request->detalles));

            return response()->json(['id_traslado' => $traslado->id_traslado, 'guardado' => now()->toIso8601String()]);
        });
    }

    // DELETE /traslados/borrador/{id}: descartar un borrador (nunca tocó existencias)
    public function eliminarBorrador(Request $request, int $id): JsonResponse
    {
        return DB::transaction(function () use ($request, $id) {
            $traslado = Traslado::lockForUpdate()->where('estado', 'borrador')->find($id);

            if (! $traslado || ! $this->esDueno($request, $traslado->id_usuario)) {
                return response()->json(['message' => 'Borrador no encontrado.'], 404);
            }

            $traslado->detalles()->delete();
            $traslado->delete();

            return response()->json(['ok' => true]);
        });
    }

    /**
     * POST /traslados/{id}/despachar: el borrador guardado sale del origen y queda en tránsito.
     * Se despacha lo que está en la base de datos, no lo que mande el navegador.
     */
    public function despachar(Request $request, int $id): JsonResponse
    {
        $idUsuario = $request->user()->id_usuario;

        try {
            return DB::transaction(function () use ($request, $id, $idUsuario) {
                $traslado = Traslado::lockForUpdate()->find($id);
                abort_if(! $traslado, 404, 'Traslado no encontrado.');

                if ($traslado->estado !== 'borrador') {
                    return response()->json(['message' => "El traslado ya está {$traslado->estado}."], 422);
                }
                if (! $this->esDueno($request, $traslado->id_usuario)) {
                    return response()->json(['message' => 'Este borrador pertenece a otro usuario.'], 403);
                }
                $this->autorizarAlmacen($request, $traslado->id_almacen_origen);

                $destino = $traslado->id_almacen_destino ? Almacen::find($traslado->id_almacen_destino) : null;
                if (! $destino) {
                    return response()->json(['message' => 'Elige el almacén de destino.'], 422);
                }
                if (! $destino->activo) {
                    return response()->json(['message' => 'El almacén de destino está inactivo.'], 422);
                }

                $detalles = $traslado->detalles()->with('producto:id_producto,estado')->orderBy('id_producto')->get();
                if ($detalles->isEmpty()) {
                    return response()->json(['message' => 'Agrega al menos un producto.'], 422);
                }
                foreach ($detalles as $d) {
                    if ((float) $d->cantidad <= 0) {
                        return response()->json(['message' => "Escribe una cantidad mayor que cero para «{$d->nombre_producto}»."], 422);
                    }
                    if (! $d->producto?->estado) {
                        return response()->json(['message' => "«{$d->nombre_producto}» está inactivo; quítalo del traslado."], 422);
                    }
                }

                // En orden de producto, para no cruzar bloqueos con otras transacciones
                foreach ($detalles as $d) {
                    try {
                        Inventario::mover($traslado->id_almacen_origen, $d->id_producto, -(float) $d->cantidad, 'traslado_salida', $idUsuario,
                            'TRAS-'.$traslado->id_traslado, "Traslado hacia {$destino->nombre}");
                    } catch (StockInsuficienteException $e) {
                        throw new StockInsuficienteException("«{$d->nombre_producto}»: ".lcfirst($e->getMessage()));
                    }
                }

                $traslado->update([
                    'estado' => 'en_transito',
                    'fecha_traslado' => now()->toDateString(),
                    'fecha_despacho' => now(),
                ]);

                return response()->json($this->cargarDetalle($traslado->id_traslado));
            });
        } catch (StockInsuficienteException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /**
     * POST /traslados/{id}/recibir
     * recibidos: [{id_producto, cantidad_recibida}] (los que no vengan se reciben completos).
     */
    public function recibir(Request $request, int $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'recibidos' => 'nullable|array|max:500',
            'recibidos.*.id_producto' => 'required|integer|distinct',
            'recibidos.*.cantidad_recibida' => 'required|numeric|min:0|max:9999999',
            'observacion' => 'nullable|string|max:300',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        $idUsuario = $request->user()->id_usuario;

        return DB::transaction(function () use ($request, $id, $idUsuario) {
            $traslado = Traslado::lockForUpdate()->find($id);
            abort_if(! $traslado, 404, 'Traslado no encontrado.');
            $this->autorizarAlmacen($request, $traslado->id_almacen_destino);

            if ($traslado->estado !== 'en_transito') {
                return response()->json(['message' => "El traslado ya está {$traslado->estado}."], 422);
            }

            $traslado->load(['detalles', 'almacenOrigen:id_almacen,nombre']);
            $evaluacion = RecepcionTraslado::evaluar(
                $traslado->detalles->mapWithKeys(fn ($d) => [$d->id_producto => (float) $d->cantidad])->all(),
                collect($request->recibidos ?? [])->mapWithKeys(fn ($r) => [(int) $r['id_producto'] => $r['cantidad_recibida']])->all(),
                $traslado->detalles->pluck('nombre_producto', 'id_producto')->all(),
            );

            if ($evaluacion['errores']) {
                return response()->json(['message' => $evaluacion['errores'][0], 'errores' => $evaluacion['errores']], 422);
            }

            $observacion = trim((string) $request->observacion);
            if ($evaluacion['con_diferencia'] > 0 && mb_strlen($observacion) < 5) {
                return response()->json(['message' => 'Llegó menos de lo enviado: explica la diferencia en la observación.'], 422);
            }

            $detalles = $traslado->detalles->keyBy('id_producto');
            $referencia = 'TRAS-'.$traslado->id_traslado;
            $nota = "Traslado desde {$traslado->almacenOrigen?->nombre}";

            foreach ($evaluacion['filas'] as $f) { // ya vienen en el orden de los renglones
                if ($f['recibida'] > 0) {
                    Inventario::mover($traslado->id_almacen_destino, $f['id_producto'], $f['recibida'], 'traslado_entrada', $idUsuario, $referencia,
                        $f['faltante'] > 0 ? "{$nota} (faltaron {$f['faltante']})" : $nota);
                }
                $detalles[$f['id_producto']]->update(['cantidad_recibida' => $f['recibida']]);
            }

            $traslado->update([
                'estado' => 'recibido',
                'id_usuario_recibe' => $idUsuario,
                'fecha_recepcion' => now(),
                'observacion_recepcion' => $observacion ?: null,
            ]);

            return response()->json($this->cargarDetalle($traslado->id_traslado) + [
                'con_diferencia' => $evaluacion['con_diferencia'],
                'unidades_faltantes' => $evaluacion['unidades_faltantes'],
            ]);
        });
    }

    // POST /traslados/{id}/anular: solo en tránsito; devuelve lo enviado al origen
    public function anular(Request $request, int $id): JsonResponse
    {
        $request->validate(
            ['motivo' => 'required|string|min:5|max:300'],
            ['motivo.required' => 'Indica por qué se anula el traslado.', 'motivo.min' => 'El motivo debe tener al menos 5 caracteres.'],
        );

        $idUsuario = $request->user()->id_usuario;

        return DB::transaction(function () use ($request, $id, $idUsuario) {
            $traslado = Traslado::lockForUpdate()->find($id);
            abort_if(! $traslado, 404, 'Traslado no encontrado.');
            $this->autorizarAlmacen($request, $traslado->id_almacen_origen);

            if ($traslado->estado !== 'en_transito') {
                return response()->json(['message' => "El traslado ya está {$traslado->estado}; no se puede anular."], 422);
            }

            $motivo = trim($request->motivo);
            foreach ($traslado->detalles()->orderBy('id_producto')->get() as $d) {
                Inventario::mover($traslado->id_almacen_origen, $d->id_producto, (float) $d->cantidad, 'traslado_entrada', $idUsuario,
                    'TRAS-'.$traslado->id_traslado, "Anulación del traslado: {$motivo}");
            }

            $traslado->update([
                'estado' => 'anulado',
                'id_usuario_anula' => $idUsuario,
                'motivo_anulacion' => $motivo,
                'fecha_anulacion' => now(),
            ]);

            return response()->json($this->cargarDetalle($traslado->id_traslado));
        });
    }

    // ── Apoyo ────────────────────────────────────────────────────────

    private function cargarDetalle(int $id): array
    {
        $traslado = Traslado::with([
            'detalles' => fn ($q) => $q->orderBy('id_detalle'),
            'detalles.producto:id_producto,cod_producto,tam_producto',
            'almacenOrigen:id_almacen,nombre',
            'almacenDestino:id_almacen,nombre',
            'usuario:id_usuario,nombre',
            'recibio:id_usuario,nombre',
            'anulo:id_usuario,nombre',
        ])->find($id);

        abort_if(! $traslado, 404, 'Traslado no encontrado.');

        return $traslado->toArray();
    }

    private function esDueno(Request $request, int|string $idUsuario): bool
    {
        return $request->user()->esAdmin() || (int) $idUsuario === (int) $request->user()->id_usuario;
    }

    private function autorizarAlguno(Request $request, array $traslado): void
    {
        $u = $request->user();
        abort_unless(
            $u->puedeOperarEn((int) $traslado['id_almacen_origen']) || $u->puedeOperarEn((int) $traslado['id_almacen_destino']),
            403,
            'No tienes acceso a este traslado.'
        );
    }
}
