<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\CalculadoraPrecio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Informes de inventario (informes.inventario). Incluyen costos: no los ve quien solo consulta existencias.
 */
class ReporteInventarioController extends Controller
{
    /**
     * GET reportes/inventario/valorizado?id_almacen=&agrupar=proveedor|marca|linea|producto
     * Existencias de hoy × costo de referencia sin IVA (CalculadoraPrecio::costoNeto, la misma fórmula de
     * ventas). Se valoriza almacén por almacén: una existencia negativa en uno no descuenta la mercancía
     * de otro; los negativos se cuentan aparte y no suman valor.
     */
    public function valorizado(Request $request): JsonResponse
    {
        $this->validarFiltrosInforme($request, ['agrupar' => 'nullable|in:proveedor,marca,linea,producto']);
        $agrupar = $request->get('agrupar', 'proveedor');

        $query = DB::table('inventario_almacen as ia')
            ->join('productos as p', 'p.id_producto', '=', 'ia.id_producto')
            ->leftJoin('proveedores as pr', 'pr.id_proveedor', '=', 'p.id_proveedor')
            ->leftJoin('marcas as m', 'm.id_marcas', '=', 'p.id_marca')
            ->leftJoin('linea as l', 'l.id_linea', '=', 'p.id_linea')
            ->where('ia.stock_actual', '<>', 0);

        if ($request->filled('id_almacen')) {
            $query->where('ia.id_almacen', $request->id_almacen);
        }
        $this->limitarAlmacenes($query, $request, 'ia.id_almacen');

        $filas = $query->selectRaw("p.id_producto, p.cod_producto, p.nombre_producto, p.precio_lista, p.docena, p.descuentopf, p.valor_descuento,
                COALESCE(pr.nombre_proveedor, 'Sin proveedor') as proveedor, COALESCE(m.nombre_marca, 'Sin marca') as marca,
                COALESCE(l.nombre_linea, 'Sin línea') as linea, ia.stock_actual as stock")
            ->get();

        $grupos = [];
        foreach ($filas as $f) {
            $clave = match ($agrupar) {
                'marca' => $f->marca,
                'linea' => $f->linea,
                'producto' => $f->cod_producto,
                default => $f->proveedor,
            };
            $stock = (float) $f->stock;
            $costo = round(CalculadoraPrecio::costoNeto((array) $f), 2);

            $g = $grupos[$clave] ?? [
                'grupo' => $clave,
                'nombre_producto' => $agrupar === 'producto' ? $f->nombre_producto : null,
                'costo_unitario' => $agrupar === 'producto' ? $costo : null,
                'productos' => [],
                'unidades' => 0.0,
                'valor' => 0.0,
                'productos_negativos' => 0,
            ];
            $g['productos'][$f->id_producto] = true;
            if ($stock < 0) {
                $g['productos_negativos']++;
            } else {
                $g['unidades'] = round($g['unidades'] + $stock, 2);
                $g['valor'] = round($g['valor'] + $stock * $costo, 2);
            }
            $grupos[$clave] = $g;
        }

        $grupos = array_map(fn ($g) => ['productos' => count($g['productos'])] + $g, array_values($grupos));
        usort($grupos, fn ($a, $b) => $b['valor'] <=> $a['valor']);

        return response()->json(['agrupar' => $agrupar, 'filas' => array_slice($grupos, 0, 5000)]);
    }

    /**
     * GET reportes/inventario/movimientos?fecha_desde=&fecha_hasta=&id_almacen=&agrupar=tipo|documento
     * Entradas y salidas del periodo. "documento" agrupa por el prefijo de la referencia (V, FAC, TRAS…).
     */
    public function movimientos(Request $request): JsonResponse
    {
        $this->validarFiltrosInforme($request, ['agrupar' => 'nullable|in:tipo,documento']);

        $query = DB::table('inventario_movimientos as im');

        if ($request->filled('fecha_desde')) {
            $query->where('im.created_at', '>=', $request->date('fecha_desde')->startOfDay());
        }
        if ($request->filled('fecha_hasta')) {
            $query->where('im.created_at', '<=', $request->date('fecha_hasta')->endOfDay());
        }
        if ($request->filled('id_almacen')) {
            $query->where('im.id_almacen', $request->id_almacen);
        }
        $this->limitarAlmacenes($query, $request, 'im.id_almacen');

        $grupo = $request->get('agrupar') === 'documento'
            ? "COALESCE(NULLIF(SPLIT_PART(im.referencia, '-', 1), ''), 'Sin referencia')"
            : 'im.tipo';

        return response()->json($query
            ->selectRaw("{$grupo} as grupo, COUNT(*) as movimientos,
                SUM(CASE WHEN im.stock_nuevo >= im.stock_anterior THEN im.cantidad ELSE 0 END) as unidades_entrada,
                SUM(CASE WHEN im.stock_nuevo < im.stock_anterior THEN im.cantidad ELSE 0 END) as unidades_salida")
            ->groupByRaw($grupo)
            ->orderByDesc('movimientos')
            ->get());
    }
}
