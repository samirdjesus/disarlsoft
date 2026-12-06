<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Informe de traslados (despachados: en tránsito o recibidos; sin borradores ni anulados), por fecha de despacho.
 * ?agrupar=ruta (origen → destino, por defecto) | producto
 */
class ReporteTrasladosController extends Controller
{
    private const COLUMNAS = "COUNT(DISTINCT t.id_traslado) as total_traslados,
        SUM(dt.cantidad) as total_unidades,
        SUM(COALESCE(dt.cantidad_recibida, 0)) as unidades_recibidas,
        SUM(CASE WHEN t.estado = 'en_transito' THEN dt.cantidad ELSE 0 END) as unidades_en_transito,
        SUM(CASE WHEN t.estado = 'recibido' THEN dt.cantidad - COALESCE(dt.cantidad_recibida, 0) ELSE 0 END) as unidades_faltantes";

    public function general(Request $request): JsonResponse
    {
        $this->validarFiltrosInforme($request, ['agrupar' => 'nullable|in:ruta,producto']);

        $query = DB::table('detalle_traslado as dt')
            ->join('traslados as t', 't.id_traslado', '=', 'dt.id_traslado')
            ->whereIn('t.estado', ['en_transito', 'recibido']);

        if ($request->filled('fecha_desde')) {
            $query->where('t.fecha_traslado', '>=', $request->fecha_desde);
        }
        if ($request->filled('fecha_hasta')) {
            $query->where('t.fecha_traslado', '<=', $request->fecha_hasta);
        }
        if ($request->filled('id_almacen')) {
            $query->where(fn ($q) => $q->where('t.id_almacen_origen', $request->id_almacen)->orWhere('t.id_almacen_destino', $request->id_almacen));
        }

        // Un usuario ve los traslados que salen de o llegan a sus almacenes
        $ids = $request->user()->almacenesPermitidos();
        if ($ids !== null) {
            $query->where(fn ($q) => $q->whereIn('t.id_almacen_origen', $ids)->orWhereIn('t.id_almacen_destino', $ids));
        }

        if ($request->get('agrupar') === 'producto') {
            $query->join('productos as p', 'p.id_producto', '=', 'dt.id_producto')
                ->selectRaw('p.cod_producto, p.nombre_producto, '.self::COLUMNAS)
                ->groupBy('p.cod_producto', 'p.nombre_producto');
        } else {
            $query->join('almacenes as ao', 'ao.id_almacen', '=', 't.id_almacen_origen')
                ->join('almacenes as ad', 'ad.id_almacen', '=', 't.id_almacen_destino')
                ->selectRaw('ao.nombre as origen, ad.nombre as destino, '.self::COLUMNAS)
                ->groupBy('ao.nombre', 'ad.nombre');
        }

        return response()->json($query->orderByDesc('total_unidades')->limit(5000)->get());
    }
}
