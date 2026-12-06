<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Informes de ventas (solo ventas pagadas, por fecha de la venta).
 *
 * Cada informe muestra lo vendido, lo que los clientes devolvieron de esas ventas y el neto.
 * El valor devuelto es el que se registró en cada devolución (lo que el cliente había pagado).
 * La utilidad (costos) está aparte, con su propio permiso: informes.utilidad.
 */
class ReporteVentasController extends Controller
{
    /** Columnas de lo vendido, lo devuelto y el neto, para cualquier agrupación. */
    private const COLUMNAS = 'SUM(vd.cantidad) as total_unidades,
        SUM(vd.cantidad_devuelta) as unidades_devueltas,
        SUM(vd.total_linea) as total_valor,
        SUM(COALESCE(dv.valor, 0)) as valor_devuelto,
        SUM(vd.total_linea - COALESCE(dv.valor, 0)) as valor_neto';

    private function baseQuery(Request $request)
    {
        $this->validarFiltrosInforme($request);

        $devuelto = DB::table('devoluciones_cliente_detalle')
            ->selectRaw('id_venta_detalle, SUM(valor_total) as valor')
            ->groupBy('id_venta_detalle');

        $query = DB::table('ventas_detalle as vd')
            ->join('ventas_cabecera as vc', 'vc.id_venta', '=', 'vd.id_venta')
            ->leftJoinSub($devuelto, 'dv', 'dv.id_venta_detalle', '=', 'vd.id_detalle')
            ->where('vc.estado', 'pagada')
            ->whereNull('vc.deleted_at');

        if ($request->filled('fecha_desde')) {
            $query->where('vc.fecha_venta', '>=', $request->fecha_desde);
        }
        if ($request->filled('fecha_hasta')) {
            $query->where('vc.fecha_venta', '<=', $request->fecha_hasta);
        }
        if ($request->filled('id_almacen')) {
            $query->where('vc.id_almacen', $request->id_almacen);
        }

        // Un usuario solo ve informes de sus almacenes
        $this->limitarAlmacenes($query, $request, 'vc.id_almacen');

        return $query;
    }

    public function general(Request $request): JsonResponse
    {
        $r = $this->baseQuery($request)
            ->selectRaw('COUNT(DISTINCT vc.id_venta) as total_documentos, '.self::COLUMNAS)
            ->first();

        $r->ticket_promedio = $r->total_documentos > 0 ? round((float) $r->total_valor / $r->total_documentos, 2) : 0;

        return response()->json($r);
    }

    public function porProveedor(Request $request): JsonResponse
    {
        return $this->agrupado($request, fn ($q) => $q
            ->join('productos as p', 'p.id_producto', '=', 'vd.id_producto')
            ->join('proveedores as pr', 'pr.id_proveedor', '=', 'p.id_proveedor')
            ->selectRaw('pr.id_proveedor, pr.nombre_proveedor, '.self::COLUMNAS)
            ->groupBy('pr.id_proveedor', 'pr.nombre_proveedor'));
    }

    public function porMarca(Request $request): JsonResponse
    {
        return $this->agrupado($request, fn ($q) => $q
            ->join('productos as p', 'p.id_producto', '=', 'vd.id_producto')
            ->leftJoin('marcas as m', 'm.id_marcas', '=', 'p.id_marca')
            ->selectRaw("COALESCE(m.id_marcas, 0) as id_marca, COALESCE(m.nombre_marca, 'Sin marca') as nombre_marca, ".self::COLUMNAS)
            ->groupBy('m.id_marcas', 'm.nombre_marca'));
    }

    public function porLinea(Request $request): JsonResponse
    {
        return $this->agrupado($request, fn ($q) => $q
            ->join('productos as p', 'p.id_producto', '=', 'vd.id_producto')
            ->leftJoin('linea as l', 'l.id_linea', '=', 'p.id_linea')
            ->selectRaw("COALESCE(l.id_linea, 0) as id_linea, COALESCE(l.nombre_linea, 'Sin línea') as nombre_linea, ".self::COLUMNAS)
            ->groupBy('l.id_linea', 'l.nombre_linea'));
    }

    public function porCodigo(Request $request): JsonResponse
    {
        return $this->agrupado($request, fn ($q) => $q
            ->join('productos as p', 'p.id_producto', '=', 'vd.id_producto')
            ->selectRaw('p.cod_producto, p.nombre_producto, '.self::COLUMNAS)
            ->groupBy('p.cod_producto', 'p.nombre_producto'));
    }

    // Quien vendió (el vendedor que eligió el cajero), no quien registró la venta
    public function porVendedor(Request $request): JsonResponse
    {
        return $this->agrupado($request, fn ($q) => $q
            ->join('usuario as u', 'u.id_usuario', '=', 'vc.id_vendedor')
            ->selectRaw('u.id_usuario, u.nombre, COUNT(DISTINCT vc.id_venta) as total_documentos, '.self::COLUMNAS)
            ->groupBy('u.id_usuario', 'u.nombre'));
    }

    // Un código desglosado por vendedor. Sin cod_producto, todas las combinaciones vendedor × código.
    public function porVendedorCodigo(Request $request): JsonResponse
    {
        $request->validate(['cod_producto' => 'nullable|string|max:50']);

        return $this->agrupado($request, function ($q) use ($request) {
            $q->join('usuario as u', 'u.id_usuario', '=', 'vc.id_vendedor')
                ->join('productos as p', 'p.id_producto', '=', 'vd.id_producto')
                ->selectRaw('u.id_usuario, u.nombre as vendedor, p.cod_producto, p.nombre_producto, '.self::COLUMNAS)
                ->groupBy('u.id_usuario', 'u.nombre', 'p.cod_producto', 'p.nombre_producto');

            if ($request->filled('cod_producto')) {
                $q->where('p.cod_producto', $request->cod_producto);
            }

            return $q;
        });
    }

    /**
     * Utilidad SIN IVA, descontando lo devuelto: el IVA cobrado no es ganancia y lo devuelto no se vendió.
     *   ventas = cobrado − devuelto;  iva y costo, en proporción a lo que no se devolvió;
     *   utilidad = (ventas − iva) − costo.
     * ?agrupar=vendedor | producto | proveedor   (sin agrupar: un solo renglón con el total)
     * Lo devuelto dañado no vuelve al inventario: esa pérdida no se resta aquí.
     */
    public function utilidad(Request $request): JsonResponse
    {
        $request->validate(['agrupar' => 'nullable|in:vendedor,producto,proveedor']);

        $vendido = '(vd.cantidad - vd.cantidad_devuelta) / NULLIF(vd.cantidad, 0)';
        $columnas = "COUNT(DISTINCT vc.id_venta) as total_documentos,
            SUM(vd.total_linea - COALESCE(dv.valor, 0)) as ventas_con_iva,
            SUM(vd.iva_valor * {$vendido}) as iva,
            SUM(vd.costo_unitario * (vd.cantidad - vd.cantidad_devuelta)) as costo,
            SUM(COALESCE(dv.valor, 0)) as valor_devuelto";

        $query = $this->baseQuery($request);
        $agrupar = $request->get('agrupar');

        match ($agrupar) {
            'vendedor' => $query->join('usuario as u', 'u.id_usuario', '=', 'vc.id_vendedor')
                ->selectRaw("u.id_usuario, u.nombre as vendedor, {$columnas}")
                ->groupBy('u.id_usuario', 'u.nombre'),
            'producto' => $query->join('productos as p', 'p.id_producto', '=', 'vd.id_producto')
                ->selectRaw("p.cod_producto, p.nombre_producto, {$columnas}")
                ->groupBy('p.cod_producto', 'p.nombre_producto'),
            'proveedor' => $query->join('productos as p', 'p.id_producto', '=', 'vd.id_producto')
                ->join('proveedores as pr', 'pr.id_proveedor', '=', 'p.id_proveedor')
                ->selectRaw("pr.id_proveedor, pr.nombre_proveedor, {$columnas}")
                ->groupBy('pr.id_proveedor', 'pr.nombre_proveedor'),
            default => $query->selectRaw($columnas),
        };

        $filas = $query->get()->map(function ($fila) {
            $fila = (array) $fila;
            foreach (['ventas_con_iva', 'iva', 'costo', 'valor_devuelto'] as $campo) {
                $fila[$campo] = round((float) $fila[$campo], 2);
            }
            $fila['ventas_netas'] = round($fila['ventas_con_iva'] - $fila['iva'], 2);
            $fila['utilidad'] = round($fila['ventas_netas'] - $fila['costo'], 2);
            $fila['margen_porcentaje'] = $fila['ventas_netas'] > 0 ? round($fila['utilidad'] / $fila['ventas_netas'] * 100, 2) : 0;

            return $fila;
        })->sortByDesc('utilidad')->values();

        return response()->json(['agrupar' => $agrupar, 'filas' => $filas]);
    }

    private function agrupado(Request $request, callable $agrupar): JsonResponse
    {
        return response()->json($agrupar($this->baseQuery($request))->orderByDesc('valor_neto')->limit(5000)->get());
    }
}
