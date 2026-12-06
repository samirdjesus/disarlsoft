<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Informes de compras: facturas ya recibidas (procesadas), por fecha de la factura.
 * Lo facturado es lo que cobró el proveedor; lo ingresado, lo que entró al inventario
 * (el resto quedó como novedad).
 */
class ReporteComprasController extends Controller
{
    private const COLUMNAS = 'COUNT(DISTINCT f.id_factura) as total_facturas,
        SUM(df.cantidad_facturada) as total_unidades,
        SUM(COALESCE(df.cantidad_ingresada, df.cantidad_facturada)) as unidades_ingresadas,
        SUM(df.total_linea) as total_valor';

    private function baseQuery(Request $request)
    {
        $this->validarFiltrosInforme($request, ['id_proveedor' => 'nullable|integer']);

        $query = DB::table('detalle_factura as df')
            ->join('facturas as f', 'f.id_factura', '=', 'df.id_factura')
            ->where('f.estado', 'procesada');

        if ($request->filled('fecha_desde')) {
            $query->where('f.fecha_factura', '>=', $request->fecha_desde);
        }
        if ($request->filled('fecha_hasta')) {
            $query->where('f.fecha_factura', '<=', $request->fecha_hasta);
        }
        if ($request->filled('id_almacen')) {
            $query->where('f.id_almacen', $request->id_almacen);
        }
        if ($request->filled('id_proveedor')) {
            $query->where('f.id_proveedor', $request->id_proveedor);
        }

        $this->limitarAlmacenes($query, $request, 'f.id_almacen');

        return $query;
    }

    public function general(Request $request): JsonResponse
    {
        return response()->json($this->baseQuery($request)->selectRaw(self::COLUMNAS)->first());
    }

    public function porProveedor(Request $request): JsonResponse
    {
        return response()->json($this->baseQuery($request)
            ->join('proveedores as pr', 'pr.id_proveedor', '=', 'f.id_proveedor')
            ->selectRaw('pr.id_proveedor, pr.nombre_proveedor, '.self::COLUMNAS)
            ->groupBy('pr.id_proveedor', 'pr.nombre_proveedor')
            ->orderByDesc('total_valor')
            ->get());
    }

    public function porTipoCompra(Request $request): JsonResponse
    {
        return response()->json($this->baseQuery($request)
            ->selectRaw('f.tipo_compra, '.self::COLUMNAS)
            ->groupBy('f.tipo_compra')
            ->orderByDesc('total_valor')
            ->get());
    }

    public function porProducto(Request $request): JsonResponse
    {
        return response()->json($this->baseQuery($request)
            ->join('productos as p', 'p.id_producto', '=', 'df.id_producto')
            ->selectRaw('p.cod_producto, p.nombre_producto, '.self::COLUMNAS.',
                ROUND(SUM(df.total_linea) / NULLIF(SUM(df.cantidad_facturada), 0), 2) as precio_promedio')
            ->groupBy('p.cod_producto', 'p.nombre_producto')
            ->orderByDesc('total_valor')
            ->limit(5000)
            ->get());
    }
}
