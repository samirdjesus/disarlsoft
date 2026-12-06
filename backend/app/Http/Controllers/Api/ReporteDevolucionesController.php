<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Informes de devoluciones, por fecha de la devolución. */
class ReporteDevolucionesController extends Controller
{
    // A proveedor. ?agrupar=motivo (proveedor × motivo, por defecto) | producto
    public function proveedor(Request $request): JsonResponse
    {
        $this->validarFiltrosInforme($request, ['agrupar' => 'nullable|in:motivo,producto', 'id_proveedor' => 'nullable|integer']);

        $query = DB::table('devoluciones_proveedor as dp')
            ->join('devoluciones_proveedor_detalle as dd', 'dd.id_devolucion', '=', 'dp.id_devolucion')
            ->join('proveedores as pr', 'pr.id_proveedor', '=', 'dp.id_proveedor');

        $this->filtrar($query, $request, 'dp');
        if ($request->filled('id_proveedor')) {
            $query->where('dp.id_proveedor', $request->id_proveedor);
        }

        $columnas = 'COUNT(DISTINCT dp.id_devolucion) as total_devoluciones, SUM(dd.cantidad) as total_unidades, SUM(dd.total) as total_costo';

        if ($request->get('agrupar') === 'producto') {
            $query->selectRaw("pr.nombre_proveedor, dd.nombre_producto, {$columnas}")
                ->groupBy('pr.nombre_proveedor', 'dd.nombre_producto');
        } else {
            $query->join('motivos_devolucion as m', 'm.id_motivo', '=', 'dd.id_motivo')
                ->selectRaw("pr.nombre_proveedor, m.nombre as motivo, {$columnas}")
                ->groupBy('pr.nombre_proveedor', 'm.nombre');
        }

        return response()->json($query->orderByDesc('total_unidades')->limit(5000)->get());
    }

    // De clientes. ?agrupar=tipo (compensación, por defecto) | producto
    public function cliente(Request $request): JsonResponse
    {
        $this->validarFiltrosInforme($request, ['agrupar' => 'nullable|in:tipo,producto']);

        if ($request->get('agrupar') === 'producto') {
            $query = DB::table('devoluciones_cliente as dc')
                ->join('devoluciones_cliente_detalle as d', 'd.id_devolucion', '=', 'dc.id_devolucion');
            $this->filtrar($query, $request, 'dc');

            return response()->json($query
                ->selectRaw('d.nombre_producto, COUNT(DISTINCT dc.id_devolucion) as total_devoluciones, SUM(d.cantidad) as total_unidades,
                    SUM(CASE WHEN d.reingresa THEN 0 ELSE d.cantidad END) as unidades_danadas, SUM(d.valor_total) as total_valor')
                ->groupBy('d.nombre_producto')
                ->orderByDesc('total_valor')
                ->limit(5000)
                ->get());
        }

        $query = DB::table('devoluciones_cliente as dc');
        $this->filtrar($query, $request, 'dc');

        return response()->json($query
            ->selectRaw('dc.tipo_compensacion, COUNT(*) as total_devoluciones,
                SUM((SELECT SUM(d.cantidad) FROM devoluciones_cliente_detalle d WHERE d.id_devolucion = dc.id_devolucion)) as total_unidades,
                SUM(dc.valor_devuelto) as total_valor, SUM(dc.valor_cambio) as total_cambio,
                SUM(dc.valor_dinero_entregado) as total_dinero, SUM(dc.valor_cobrado) as total_cobrado')
            ->groupBy('dc.tipo_compensacion')
            ->orderByDesc('total_valor')
            ->get());
    }

    private function filtrar($query, Request $request, string $alias): void
    {
        if ($request->filled('fecha_desde')) {
            $query->where("{$alias}.fecha_devolucion", '>=', $request->fecha_desde);
        }
        if ($request->filled('fecha_hasta')) {
            $query->where("{$alias}.fecha_devolucion", '<=', $request->fecha_hasta);
        }
        if ($request->filled('id_almacen')) {
            $query->where("{$alias}.id_almacen", $request->id_almacen);
        }

        $this->limitarAlmacenes($query, $request, "{$alias}.id_almacen");
    }
}
