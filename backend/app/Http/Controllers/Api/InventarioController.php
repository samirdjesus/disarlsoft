<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\InventarioAlmacen;
use App\Models\InventarioMovimiento;
use App\Services\Inventario;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Consulta de existencias, movimientos y stock mínimo.
 *
 * Nunca se envían costos ni precios: quien consulta inventario (bodeguero, encargado) no los
 * necesita. Los cambios de existencias se hacen con ajustes aprobados (AjusteInventarioController)
 * o con tomas físicas (TomaInventarioController), nunca directamente.
 */
class InventarioController extends Controller
{
    private const MAX_POR_PAGINA = 100;

    // GET inventario/stock/{id_almacen}: productos con sus existencias en ese almacén.
    // Incluye los productos activos sin registro (existencias 0) para que se vea lo agotado.
    public function stockAlmacen(Request $request, int $idAlmacen): JsonResponse
    {
        $this->autorizarAlmacen($request, $idAlmacen);

        if ($error = $this->validarFiltrosStock($request)) {
            return $error;
        }

        return response()->json(
            $this->consultaStock($request, $idAlmacen)->paginate($this->porPagina($request, 25))
        );
    }

    // GET inventario/stock/{id_almacen}/exportar: los mismos filtros, en CSV para Excel
    public function exportarStock(Request $request, int $idAlmacen): StreamedResponse|JsonResponse
    {
        $this->autorizarAlmacen($request, $idAlmacen);

        if ($error = $this->validarFiltrosStock($request)) {
            return $error;
        }

        $consulta = $this->consultaStock($request, $idAlmacen);
        $nombre = 'existencias-almacen-'.$idAlmacen.'-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($consulta) {
            $salida = fopen('php://output', 'w');
            fwrite($salida, "\xEF\xBB\xBF"); // BOM: Excel abre bien las tildes
            fputcsv($salida, ['Código', 'Producto', 'Presentación', 'Marca', 'Línea', 'Proveedor', 'Existencias', 'Stock mínimo'], ';');

            foreach ($consulta->lazy(500) as $fila) {
                $textos = array_map([self::class, 'celdaSegura'], [
                    $fila->cod_producto,
                    $fila->nombre_producto,
                    $fila->tam_producto,
                    $fila->marca,
                    $fila->linea,
                    $fila->proveedor,
                ]);
                fputcsv($salida, [
                    ...$textos,
                    number_format((float) $fila->stock_actual, 2, ',', ''),
                    number_format((float) $fila->stock_minimo, 2, ',', ''),
                ], ';');
            }

            fclose($salida);
        }, $nombre, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    // GET inventario/alertas?id_almacen=: productos en o por debajo del mínimo
    public function alertas(Request $request): JsonResponse
    {
        $request->validate(['id_almacen' => 'nullable|integer']);

        $query = InventarioAlmacen::query()
            ->with(['producto:id_producto,cod_producto,nombre_producto,tam_producto', 'almacen:id_almacen,nombre'])
            ->where('stock_minimo', '>', 0)
            ->whereColumn('stock_actual', '<=', 'stock_minimo')
            ->whereHas('producto', fn ($q) => $q->where('estado', true));

        if ($request->filled('id_almacen')) {
            $query->where('id_almacen', $request->id_almacen);
        }

        $this->limitarAlmacenes($query, $request);

        return response()->json($query->orderBy('id_almacen')->limit(500)->get());
    }

    // GET inventario/movimientos: historial (kardex) con filtros
    public function movimientos(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'id_almacen' => 'nullable|integer',
            'id_producto' => 'nullable|integer',
            'producto' => 'nullable|string|max:100',
            'tipo' => ['nullable', Rule::in(Inventario::TIPOS_MOVIMIENTO)],
            'referencia' => 'nullable|string|max:60',
            'fecha_desde' => 'nullable|date',
            'fecha_hasta' => 'nullable|date',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        $query = InventarioMovimiento::with([
            'producto:id_producto,cod_producto,nombre_producto,tam_producto',
            'almacen:id_almacen,nombre',
            'usuario:id_usuario,nombre',
        ]);

        if ($request->filled('id_almacen')) {
            $query->where('id_almacen', $request->id_almacen);
        }
        if ($request->filled('id_producto')) {
            $query->where('id_producto', $request->id_producto);
        }
        if ($request->filled('tipo')) {
            $query->where('tipo', $request->tipo);
        }
        if ($request->filled('referencia')) {
            $query->where('referencia', 'ilike', self::like($request->referencia));
        }
        if ($request->filled('fecha_desde')) {
            $query->where('created_at', '>=', $request->date('fecha_desde')->startOfDay());
        }
        if ($request->filled('fecha_hasta')) {
            $query->where('created_at', '<=', $request->date('fecha_hasta')->endOfDay());
        }
        if ($request->filled('producto')) {
            $texto = self::like($request->producto);
            $query->whereHas('producto', fn ($q) => $q
                ->where('cod_producto', 'ilike', $texto)
                ->orWhere('nombre_producto', 'ilike', $texto));
        }

        $this->limitarAlmacenes($query, $request);

        return response()->json(
            $query->orderByDesc('created_at')->orderByDesc('id_movimiento')->paginate($this->porPagina($request, 30))
        );
    }

    // GET inventario/productos?buscar=&id_almacen=: buscador para tomas y ajustes (sin costos)
    public function productos(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'buscar' => 'nullable|string|max:100',
            'codigo' => 'nullable|string|max:50',
            'id_almacen' => 'required|integer|exists:almacenes,id_almacen',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        $this->autorizarAlmacen($request, (int) $request->id_almacen);

        if (! $request->filled('buscar') && ! $request->filled('codigo')) {
            return response()->json([]);
        }

        $query = $this->consultaStock($request, (int) $request->id_almacen, conFiltros: false)
            ->where('p.estado', true);

        if ($request->filled('codigo')) {
            $query->where('p.cod_producto', $request->codigo);
        } else {
            $this->filtrarTexto($query, $request->buscar);
        }

        return response()->json($query->limit(15)->get());
    }

    // POST inventario/stock-minimo
    public function actualizarStockMinimo(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'id_almacen' => 'required|integer|exists:almacenes,id_almacen',
            'id_producto' => 'required|integer|exists:productos,id_producto',
            'stock_minimo' => 'required|numeric|min:0|max:9999999999',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        $this->autorizarAlmacen($request, (int) $request->id_almacen);

        $registro = DB::transaction(function () use ($request) {
            $stock = Inventario::bloquear((int) $request->id_almacen, (int) $request->id_producto);
            $stock->update(['stock_minimo' => round((float) $request->stock_minimo, 2)]);

            return $stock;
        });

        return response()->json($registro);
    }

    // ── Apoyo ────────────────────────────────────────────────────────

    private function consultaStock(Request $request, int $idAlmacen, bool $conFiltros = true): Builder
    {
        $query = DB::table('productos as p')
            ->leftJoin('inventario_almacen as ia', fn ($j) => $j
                ->on('ia.id_producto', '=', 'p.id_producto')
                ->where('ia.id_almacen', '=', $idAlmacen))
            ->leftJoin('marcas as m', 'm.id_marcas', '=', 'p.id_marca')
            ->leftJoin('linea as l', 'l.id_linea', '=', 'p.id_linea')
            ->leftJoin('proveedores as pr', 'pr.id_proveedor', '=', 'p.id_proveedor')
            ->select([
                'p.id_producto', 'p.cod_producto', 'p.nombre_producto', 'p.tam_producto', 'p.estado',
                'm.nombre_marca as marca', 'l.nombre_linea as linea', 'pr.nombre_proveedor as proveedor',
                DB::raw('COALESCE(ia.stock_actual, 0) AS stock_actual'),
                DB::raw('COALESCE(ia.stock_minimo, 0) AS stock_minimo'),
            ])
            // Los inactivos solo aparecen si todavía tienen existencias
            ->where(fn ($q) => $q->where('p.estado', true)->orWhere('ia.stock_actual', '<>', 0))
            ->orderBy('p.nombre_producto')
            ->orderBy('p.id_producto');

        if (! $conFiltros) {
            return $query;
        }

        if ($request->filled('buscar')) {
            $this->filtrarTexto($query, $request->buscar);
        }
        if ($request->filled('id_marca')) {
            $query->where('p.id_marca', $request->id_marca);
        }
        if ($request->filled('id_linea')) {
            $query->where('p.id_linea', $request->id_linea);
        }
        if ($request->filled('id_proveedor')) {
            $query->where('p.id_proveedor', $request->id_proveedor);
        }

        match ($request->input('situacion')) {
            'agotado' => $query->whereRaw('COALESCE(ia.stock_actual, 0) <= 0'),
            'bajo_minimo' => $query->whereRaw('COALESCE(ia.stock_minimo, 0) > 0 AND COALESCE(ia.stock_actual, 0) <= ia.stock_minimo'),
            'disponible' => $query->whereRaw('COALESCE(ia.stock_actual, 0) > 0'),
            default => null,
        };

        return $query;
    }

    private function validarFiltrosStock(Request $request): ?JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'buscar' => 'nullable|string|max:100',
            'id_marca' => 'nullable|integer',
            'id_linea' => 'nullable|integer',
            'id_proveedor' => 'nullable|integer',
            'situacion' => 'nullable|in:agotado,bajo_minimo,disponible',
        ]);

        return $validator->fails()
            ? response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422)
            : null;
    }

    private function filtrarTexto(Builder $query, string $buscar): void
    {
        $texto = self::like($buscar);
        $query->where(fn ($q) => $q
            ->where('p.nombre_producto', 'ilike', $texto)
            ->orWhere('p.cod_producto', 'ilike', $texto)
            ->orWhere('p.codigo_proveedor', 'ilike', $texto)
            ->orWhere('p.ref_producto', 'ilike', $texto));
    }

    private function porPagina(Request $request, int $porDefecto): int
    {
        return max(1, min(self::MAX_POR_PAGINA, (int) $request->get('per_page', $porDefecto)));
    }

    // Búsqueda "contiene", escapando los comodines que escriba el usuario
    private static function like(string $texto): string
    {
        return '%'.addcslashes($texto, '%_\\').'%';
    }

    // Evita que Excel ejecute como fórmula un texto que empiece por = + - @
    private static function celdaSegura(?string $valor): string
    {
        $valor = (string) $valor;

        return $valor !== '' && str_contains("=+-@\t\r", $valor[0]) ? "'".$valor : $valor;
    }
}
